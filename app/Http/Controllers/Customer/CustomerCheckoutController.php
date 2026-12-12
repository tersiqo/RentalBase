<?php

namespace App\Http\Controllers\Customer;

use App\Events\NewOrderPlaced;
use App\Http\Controllers\Controller;
use App\Models\Client;
use App\Models\IdentityGuarantee;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\User;
use App\Services\CartService;
use App\Services\TenantAccessGuard;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class CustomerCheckoutController extends Controller
{
    public const OPERATING_OPEN_TIME = '08:00';
    public const OPERATING_CLOSE_TIME = '21:00';

    public function create(Request $request, string $subdomain)
    {
        if (Auth::check() && Auth::user()?->role !== 'customer') {
            return redirect()->route('customer.home', $subdomain)
                ->with('error', 'Akun Pengelola (Admin/Owner) tidak dapat melakukan transaksi sewa. Silakan keluar dan gunakan Akun Customer untuk menyewa alat.');
        }

        $client = $this->resolveClient($subdomain);
        $client->loadMissing(['tenantProfile', 'primaryAdmin']);

        $cart = CartService::getCart();

        // Filter item keranjang khusus milik tenant ini
        $cart = collect($cart)->filter(function ($item) use ($client) {
            if (isset($item['client_id'])) {
                return (int) $item['client_id'] === (int) $client->id;
            }
            if (isset($item['product_id'])) {
                $prod = Product::find($item['product_id']);

                return $prod && (int) $prod->client_id === (int) $client->id;
            }

            return false;
        })->all();

        if (empty($cart)) {
            return redirect()->route('customer.home', $subdomain)
                ->with('error', 'Keranjang belanja kamu di toko ini masih kosong.');
        }

        $requestedHashes = $request->query('items');
        $selectedHashes = $this->resolveSelectedHashes($cart, $requestedHashes);

        $selected = $this->resolveItems($cart, $selectedHashes);

        if ($selected->isEmpty()) {
            return redirect()->route('customer.home', $subdomain)
                ->with('error', 'Item yang dipilih tidak valid. Silakan pilih ulang dari keranjang.');
        }

        $period = $this->singlePeriod($selected);

        if (! $period) {
            return back()->withErrors([
                'period' => 'Semua item yang dipilih harus memiliki periode tanggal sewa yang sama. Kembali ke keranjang dan pilih item dalam satu periode.',
            ]);
        }

        $items = $this->decorate($selected, $period);
        $total = $items->sum('subtotal');

        session()->put('checkout_items', $selectedHashes);

        /** @var User|null $user */
        $user = Auth::user();
        $profileAddress = $user?->address ? trim($user->address) : null;

        $lastOrder = null;
        if ($user) {
            $lastOrder = Order::where('user_id', $user->id)
                ->where('shipping_method', Order::SHIPPING_KURIR)
                ->whereNotNull('shipping_address')
                ->where('shipping_address', '!=', '')
                ->where('shipping_address', 'not like', 'Ambil di toko%')
                ->latest('id')
                ->first();
        }

        $lastOrderAddress = ($lastOrder && trim($lastOrder->shipping_address) !== $profileAddress)
            ? trim($lastOrder->shipping_address)
            : null;

        $lastIdentity = $user
            ? IdentityGuarantee::where('customer_id', $user->id)->latest('id')->first()
            : null;

        $disk = \App\Services\StorageHelper::disk();
        $tempKtpPath = $this->getValidTempIdentityPath($client->id, 'ktp', $user?->id, $disk);
        $tempSelfiePath = $this->getValidTempIdentityPath($client->id, 'selfie', $user?->id, $disk);
        $tempKtpUrl = $tempKtpPath ? storage_url($tempKtpPath) : null;
        $tempSelfieUrl = $tempSelfiePath ? storage_url($tempSelfiePath) : null;

        return view('customer.checkout', compact(
            'client',
            'items',
            'period',
            'total',
            'profileAddress',
            'lastOrderAddress',
            'lastIdentity',
            'tempKtpUrl',
            'tempSelfieUrl'
        ));
    }

    public function direct(string $subdomain, Product $product)
    {
        if (Auth::check() && Auth::user()?->role !== 'customer') {
            return redirect()->route('customer.home', $subdomain)
                ->with('error', 'Akun Pengelola (Admin/Owner) tidak dapat melakukan transaksi sewa. Silakan keluar dan gunakan Akun Customer untuk menyewa alat.');
        }

        $client = $this->resolveClient($subdomain);

        if ($product->client_id !== $client->id || $product->status !== 'aktif') {
            abort(404);
        }

        $start = now()->addDay()->startOfDay();
        $end = $start->copy()->addDays(1);
        $available = $product->getAvailableUnitsForPeriod($start, $end);

        if ($available < 1) {
            $found = false;
            for ($i = 1; $i <= 30; $i++) {
                $testStart = now()->addDays($i)->startOfDay();
                $testEnd = $testStart->copy()->addDays(1);
                if ($product->getAvailableUnitsForPeriod($testStart, $testEnd) >= 1) {
                    $start = $testStart;
                    $end = $testEnd;
                    $found = true;
                    break;
                }
            }

            if (! $found) {
                return redirect()->route('customer.product.show', ['subdomain' => $subdomain, 'product' => $product->id])
                    ->with('error', 'Maaf, seluruh unit produk ini sedang penuh disewa untuk 30 hari ke depan.');
            }
        }

        $hash = md5($product->id.$start->format('Y-m-d').$end->format('Y-m-d'));

        $cart = CartService::getCart();

        $durationDays = max(1, (int) $start->diffInDays($end));

        $cart[$hash] = [
            'hash' => $hash,
            'client_id' => $client->id,
            'product_id' => $product->id,
            'name' => $product->name,
            'price' => $product->rental_price_per_day,
            'deposit_fee' => $product->deposit_fee,
            'main_image' => $product->main_image,
            'start_date' => $start->format('Y-m-d'),
            'end_date' => $end->format('Y-m-d'),
            'duration_days' => $durationDays,
            'quantity' => 1,
            'subtotal' => $product->rental_price_per_day * $durationDays,
        ];

        CartService::putCart($cart);
        session()->put('checkout_items', [$hash]);

        return redirect()->route('customer.checkout', ['subdomain' => $subdomain]);
    }

    public function store(Request $request, string $subdomain)
    {
        if (Auth::check() && Auth::user()?->role !== 'customer') {
            return redirect()->route('customer.home', $subdomain)
                ->with('error', 'Akun Pengelola (Admin/Owner) tidak dapat melakukan transaksi sewa. Silakan keluar dan gunakan Akun Customer untuk menyewa alat.');
        }

        $client = $this->resolveClient($subdomain);

        $useExistingIdentity = $request->boolean('use_existing_identity');
        /** @var User|null $user */
        $user = Auth::user();

        $lastIdentity = $user
            ? IdentityGuarantee::where('customer_id', $user->id)
                ->whereNotNull('identity_document_image')
                ->whereNotNull('face_image')
                ->latest('id')
                ->first()
            : null;

        $docFile = $lastIdentity?->identity_document_image;
        $faceFile = $lastIdentity?->face_image;

        $canReuseIdentity = $useExistingIdentity && $lastIdentity && ! empty($docFile) && ! empty($faceFile);

        $disk = \App\Services\StorageHelper::disk();
        $tempKtpPath = $this->getValidTempIdentityPath($client->id, 'ktp', $user?->id, $disk);
        $tempSelfiePath = $this->getValidTempIdentityPath($client->id, 'selfie', $user?->id, $disk);

        // Jika pengguna baru mengunggah file pada submit ini, simpan sementara agar tidak hilang saat validasi field lain gagal
        if ($user && $request->hasFile('identity_document_image') && $request->file('identity_document_image')->isValid()) {
            $ktpMime = (string) $request->file('identity_document_image')->getMimeType();
            if (in_array($ktpMime, ['image/jpeg', 'image/png', 'image/jpg'], true) && $request->file('identity_document_image')->getSize() <= 2048 * 1024) {
                $tempKtpPath = $this->storeTempIdentityFile($request->file('identity_document_image'), $client->id, 'ktp', $user->id, $disk);
            }
        }

        if ($user && $request->hasFile('face_image') && $request->file('face_image')->isValid()) {
            $selfieMime = (string) $request->file('face_image')->getMimeType();
            if (in_array($selfieMime, ['image/jpeg', 'image/png', 'image/jpg'], true) && $request->file('face_image')->getSize() <= 2048 * 1024) {
                $tempSelfiePath = $this->storeTempIdentityFile($request->file('face_image'), $client->id, 'selfie', $user->id, $disk);
            }
        }

        $hasTempKtp = ! empty($tempKtpPath);
        $hasTempSelfie = ! empty($tempSelfiePath);

        if ($canReuseIdentity) {
            if (! $request->filled('full_name') && ! empty($lastIdentity->full_name)) {
                $request->merge(['full_name' => $lastIdentity->full_name]);
            }
            if (! $request->filled('identity_number') && ! empty($lastIdentity->identity_number)) {
                $request->merge(['identity_number' => $lastIdentity->identity_number]);
            }
            if (! $request->filled('identity_address') && ! empty($lastIdentity->identity_address)) {
                $request->merge(['identity_address' => $lastIdentity->identity_address]);
            }
        }

        $request->validate([
            'selected_hashes' => 'nullable|array',
            'items' => 'nullable|array',
            'items.*.quantity' => 'nullable|integer|min:1',
            'start_date' => 'required|date|after_or_equal:today',
            'end_date' => 'required|date|after:start_date',
            'rental_time' => ['nullable', 'date_format:H:i'],
            'shipping_address' => 'required|string|min:10',
            'shipping_method' => ['required', Rule::in([Order::SHIPPING_KURIR, Order::SHIPPING_AMBIL_TOKO])],
            'whatsapp_number' => 'nullable|string|max:30',
            'save_address_to_profile' => 'nullable',
            'full_name' => 'required|string|max:255',
            'identity_number' => ['required', 'digits:16'],
            'identity_address' => 'required|string|min:10',
            'identity_document_image' => ($canReuseIdentity || $hasTempKtp) ? 'nullable|image|mimes:jpeg,png,jpg|max:2048' : 'required|image|mimes:jpeg,png,jpg|max:2048',
            'face_image' => ($canReuseIdentity || $hasTempSelfie) ? 'nullable|image|mimes:jpeg,png,jpg|max:2048' : 'required|image|mimes:jpeg,png,jpg|max:2048',
            'terms' => 'required|accepted',
            'pdp_agreement' => $request->has('pdp_agreement') ? 'required|accepted' : 'nullable',
        ], [
            'selected_hashes.required' => 'Item yang dipilih tidak ditemukan. Silakan ulangi checkout.',
            'items.*.quantity.required' => 'Jumlah unit sewa wajib diisi.',
            'items.*.quantity.min' => 'Jumlah unit sewa minimal 1.',
            'start_date.required' => 'Tanggal mulai sewa wajib diisi.',
            'end_date.required' => 'Tanggal selesai sewa wajib diisi.',
            'end_date.after' => 'Tanggal selesai sewa minimal 1 hari (H+1) setelah tanggal mulai sewa.',
            'rental_time.date_format' => 'Format jam sewa harus berupa jam:menit (contoh 14:00).',
            'shipping_address.required' => 'Alamat pengiriman / rincian lokasi wajib diisi.',
            'shipping_address.min' => 'Alamat pengiriman terlalu singkat.',
            'shipping_method.required' => 'Metode penerimaan wajib dipilih.',
            'shipping_method.in' => 'Metode penerimaan tidak valid.',
            'full_name.required' => 'Nama lengkap sesuai KTP wajib diisi.',
            'identity_number.required' => 'Nomor KTP / NIK wajib diisi.',
            'identity_number.digits' => 'Nomor KTP / NIK wajib terdiri dari tepat 16 digit angka.',
            'identity_address.required' => 'Alamat sesuai KTP wajib diisi.',
            'identity_address.min' => 'Alamat sesuai KTP minimal 10 karakter.',
            'identity_document_image.required' => 'Foto KTP wajib diunggah.',
            'identity_document_image.image' => 'Foto KTP harus berupa gambar.',
            'face_image.required' => 'Foto swafoto (selfie memegang KTP) wajib diunggah.',
            'face_image.image' => 'Foto swafoto harus berupa gambar.',
            'terms.accepted' => 'Anda harus menyetujui ketentuan dan jaminan sewa.',
            'pdp_agreement.accepted' => 'Anda harus menyetujui pemrosesan data identitas sesuai ketentuan UU Perlindungan Data Pribadi (UU PDP).',
        ]);

        if ($request->filled('rental_time')) {
            $timeValue = (string) $request->input('rental_time');
            if ($timeValue < self::OPERATING_OPEN_TIME || $timeValue > self::OPERATING_CLOSE_TIME) {
                return back()->withErrors([
                    'rental_time' => 'Jam pengambilan/pengiriman harus berada dalam jam operasional toko (' . self::OPERATING_OPEN_TIME . ' - ' . self::OPERATING_CLOSE_TIME . ' WIB).',
                ])->withInput();
            }
        }

        $startDay = Carbon::parse($request->start_date)->startOfDay();
        if ($startDay->isToday() && $request->filled('rental_time')) {
            $selectedDateTime = Carbon::parse($request->start_date.' '.$request->rental_time);
            // Beri toleransi 15 menit agar saat customer memilih jam sekarang atau proses isi form beberapa menit tidak memicu false-positive error
            if ($selectedDateTime->lt(now()->subMinutes(15))) {
                return back()->withErrors([
                    'rental_time' => 'Jam mulai sewa tidak boleh menggunakan waktu yang sudah lewat untuk penyewaan hari ini.',
                ])->withInput();
            }
        }

        $rawCart = CartService::getCart();
        $cart = collect($rawCart)->filter(function ($item) use ($client) {
            if (isset($item['client_id'])) {
                return (int) $item['client_id'] === (int) $client->id;
            }
            if (isset($item['product_id'])) {
                $prod = Product::find($item['product_id']);

                return $prod && (int) $prod->client_id === (int) $client->id;
            }

            return false;
        })->all();

        $selectedHashes = $request->input('selected_hashes', []);

        // Filter out empty/null/undefined values
        $selectedHashes = array_values(array_filter((array) $selectedHashes, fn ($h) => ! empty($h) && $h !== 'undefined'));

        if (empty($selectedHashes)) {
            $selectedHashes = (array) session()->get('checkout_items', []);
            $selectedHashes = array_values(array_filter($selectedHashes, fn ($h) => ! empty($h) && $h !== 'undefined'));
        }

        if (empty($selectedHashes)) {
            $selectedHashes = array_keys($cart);
        }

        $selected = $this->resolveItems($cart, $selectedHashes);

        if ($selected->isEmpty() && ! empty($cart)) {
            $selected = collect($cart);
            $selectedHashes = array_keys($cart);
        }

        if ($selected->isEmpty()) {
            return back()->withErrors(['items' => 'Item tidak cocok dengan keranjang. Harap ulangi checkout dari keranjang.']);
        }

        $period = $this->singlePeriod($selected);

        if (! $period) {
            return back()->withErrors(['period' => 'Semua item yang dipilih harus memiliki periode tanggal sewa yang sama.']);
        }

        $rentalTime = $request->filled('rental_time')
            ? (string) $request->input('rental_time')
            : now()->format('H:i');

        $endDay = Carbon::parse($request->end_date)->startOfDay();
        $durationDays = max(1, (int) $startDay->diffInDays($endDay));

        $startDate = Carbon::parse($request->start_date)->setTimeFromTimeString($rentalTime);
        $endDate = Carbon::parse($request->end_date)->setTimeFromTimeString($rentalTime);

        $requested = $request->input('items', []);
        $lines = [];
        $totalAmount = 0;

        foreach ($selected as $hash => $item) {
            $product = Product::where('id', $item['product_id'])
                ->where('client_id', $client->id)
                ->where('status', 'aktif')
                ->first();

            if (! $product) {
                return back()->withErrors(['items' => 'Produk "'.$item['name'].'" tidak tersedia lagi.']);
            }

            $available = $product->getAvailableUnitsForPeriod($startDate, $endDate);
            $itemHash = $item['hash'] ?? $hash;
            $quantity = (int) ($requested[$hash]['quantity'] ?? $requested[$itemHash]['quantity'] ?? $item['quantity'] ?? 1);

            if ($quantity < 1) {
                $quantity = 1;
            }

            if ($quantity > $available) {
                return back()->withErrors([
                    'items' => 'Stok "'.$item['name'].'" pada periode tanggal tersebut tidak mencukupi. Sisa unit tersedia: '.$available.'.',
                ]);
            }

            $subtotal = $durationDays * $item['price'] * $quantity;
            $totalAmount += $subtotal;

            $lines[] = [
                'product' => $product,
                'quantity' => $quantity,
                'price_per_day' => $item['price'],
                'subtotal' => $subtotal,
            ];
        }

        $order = null;
        $orderNumber = '';

        DB::beginTransaction();
        try {
            $disk = \App\Services\StorageHelper::disk();

            if ($canReuseIdentity && ! $request->hasFile('identity_document_image')) {
                $docPath = $docFile;
            } elseif ($request->hasFile('identity_document_image')) {
                $docPath = $this->storeWatermarkedKtp(
                    $request->file('identity_document_image'),
                    $client->business_name,
                    $disk
                );
            } elseif ($hasTempKtp) {
                $docPath = $this->finalizeTempKtp($tempKtpPath, $client->business_name, $disk);
            } else {
                throw new \RuntimeException('Foto KTP tidak ditemukan.');
            }

            if ($canReuseIdentity && ! $request->hasFile('face_image')) {
                $facePath = $faceFile;
            } elseif ($request->hasFile('face_image')) {
                $facePath = $request->file('face_image')->store('identity_guarantees', $disk);
            } elseif ($hasTempSelfie) {
                $facePath = $this->finalizeTempSelfie($tempSelfiePath, $disk);
            } else {
                throw new \RuntimeException('Foto swafoto tidak ditemukan.');
            }

            do {
                $orderNumber = 'ORD-'.strtoupper(Str::random(6)).'-'.date('Ymd');
            } while (Order::where('order_number', $orderNumber)->exists());

            $order = Order::create([
                'client_id' => $client->id,
                'user_id' => Auth::id(),
                'order_number' => $orderNumber,
                'rental_start_date' => $startDate,
                'rental_end_date' => $endDate,
                'duration_days' => $durationDays,
                'total_amount' => $totalAmount,
                'shipping_address' => $request->shipping_address,
                'shipping_method' => $request->shipping_method,
                'status' => 'menunggu_pembayaran',
            ]);

            foreach ($lines as $line) {
                OrderItem::create([
                    'order_id' => $order->id,
                    'product_id' => $line['product']->id,
                    'quantity' => $line['quantity'],
                    'price_per_day' => $line['price_per_day'],
                    'subtotal' => $line['subtotal'],
                ]);
            }

            $guaranteeStatus = ($canReuseIdentity && in_array($lastIdentity->status, ['diverifikasi', 'dikembalikan', 'dititipkan']))
                ? 'diverifikasi'
                : 'menunggu';

            IdentityGuarantee::create([
                'order_id' => $order->id,
                'customer_id' => Auth::id(),
                'full_name' => $request->full_name,
                'identity_number' => $request->identity_number,
                'identity_document_image' => $docPath,
                'face_image' => $facePath,
                'identity_address' => $request->identity_address,
                'status' => $guaranteeStatus,
            ]);

            $user = Auth::user();
            if ($user instanceof User) {
                $userUpdates = [];

                $isKurir = $request->shipping_method === Order::SHIPPING_KURIR;
                $userAddressEmpty = empty(trim($user->address ?? ''));
                $shouldSaveAddress = $request->boolean('save_address_to_profile') || $userAddressEmpty;

                if ($isKurir && $shouldSaveAddress && ! empty($request->shipping_address)) {
                    $userUpdates['address'] = $request->shipping_address;
                }

                $waNumber = $request->input('whatsapp_number');
                if (! empty($waNumber) && empty(trim($user->phone ?? ''))) {
                    $userUpdates['phone'] = $waNumber;
                }

                if (! empty($userUpdates)) {
                    $user->update($userUpdates);
                }
            }

            DB::commit();

            if (class_exists(NewOrderPlaced::class)) {
                event(new NewOrderPlaced($order));
            }

            Cache::forget('admin_dashboard_counts_'.$client->id);
        } catch (\Throwable $e) {
            DB::rollBack();

            return back()->withInput()->withErrors(['error' => 'Gagal membuat pesanan: '.$e->getMessage()]);
        }

        // Remove processed items from cart
        $globalCart = CartService::getCart();
        foreach ($selectedHashes as $hash) {
            unset($globalCart[$hash]);
        }
        CartService::putCart($globalCart);
        session()->forget('checkout_items');
        $this->clearTempIdentitySession($client->id, $disk);

        return redirect()->route('customer.orders.show', $order->id)
            ->with('success', 'Pesanan #'.$orderNumber.' berhasil dibuat! Silakan selesaikan pembayaran di bawah ini.');
    }

    /**
     * Unggah file KTP/Selfie ke penyimpanan sementara agar tidak hilang saat refresh atau gagal validasi.
     */
    public function uploadTempIdentity(Request $request, string $subdomain)
    {
        if (Auth::check() && Auth::user()?->role !== 'customer') {
            return response()->json(['message' => 'Hanya akun Customer yang diizinkan.'], 403);
        }

        $client = $this->resolveClient($subdomain);
        $user = Auth::user();

        $validated = $request->validate([
            'type' => ['required', Rule::in(['ktp', 'selfie'])],
            'file' => 'required|image|mimes:jpeg,png,jpg|max:2048',
        ], [
            'file.required' => 'File gambar wajib dipilih.',
            'file.image' => 'File harus berupa gambar valid.',
            'file.mimes' => 'Format gambar harus JPG atau PNG.',
            'file.max' => 'Ukuran file maksimal 2MB.',
        ]);

        $disk = \App\Services\StorageHelper::disk();
        $path = $this->storeTempIdentityFile($request->file('file'), $client->id, $validated['type'], $user->id, $disk);

        return response()->json([
            'ok' => true,
            'type' => $validated['type'],
            'preview_url' => storage_url($path),
        ]);
    }

    /**
     * Hapus file KTP/Selfie sementara dari session & storage.
     */
    public function removeTempIdentity(string $subdomain, string $type)
    {
        if (! in_array($type, ['ktp', 'selfie'], true)) {
            return response()->json(['message' => 'Tipe dokumen tidak valid.'], 422);
        }

        $client = $this->resolveClient($subdomain);
        $user = Auth::user();
        $disk = \App\Services\StorageHelper::disk();

        $existingPath = $this->getValidTempIdentityPath($client->id, $type, $user?->id, $disk);
        if ($existingPath && Storage::disk($disk)->exists($existingPath)) {
            Storage::disk($disk)->delete($existingPath);
        }

        session()->forget("checkout_temp_identity.{$client->id}.{$type}");

        return response()->json(['ok' => true]);
    }

    protected function storeTempIdentityFile(UploadedFile $file, int $clientId, string $type, int $userId, string $disk): string
    {
        $sessionKey = "checkout_temp_identity.{$clientId}.{$type}";
        $previousPath = $this->getValidTempIdentityPath($clientId, $type, $userId, $disk);

        if ($previousPath && Storage::disk($disk)->exists($previousPath)) {
            Storage::disk($disk)->delete($previousPath);
        }

        $extension = strtolower($file->getClientOriginalExtension() ?: 'jpg');
        if (! in_array($extension, ['jpg', 'jpeg', 'png'], true)) {
            $extension = 'jpg';
        }

        $path = "temp_identity_guarantees/{$userId}/" . Str::uuid()->toString() . ".{$extension}";
        Storage::disk($disk)->putFileAs(
            "temp_identity_guarantees/{$userId}",
            $file,
            basename($path)
        );

        session()->put($sessionKey, $path);

        return $path;
    }

    protected function getValidTempIdentityPath(int $clientId, string $type, ?int $userId, string $disk): ?string
    {
        if (! $userId) {
            return null;
        }

        $path = session()->get("checkout_temp_identity.{$clientId}.{$type}");
        if (! is_string($path) || $path === '') {
            return null;
        }

        $expectedPrefix = "temp_identity_guarantees/{$userId}/";
        if (! str_starts_with($path, $expectedPrefix) || str_contains($path, '..')) {
            return null;
        }

        if (! Storage::disk($disk)->exists($path)) {
            session()->forget("checkout_temp_identity.{$clientId}.{$type}");

            return null;
        }

        return $path;
    }

    protected function finalizeTempKtp(string $tempPath, string $storeName, string $disk): string
    {
        $bytes = Storage::disk($disk)->get($tempPath);
        $extension = strtolower(pathinfo($tempPath, PATHINFO_EXTENSION) ?: 'jpg');
        $finalPath = 'identity_guarantees/' . Str::random(40) . '.' . $extension;

        $watermarked = $this->applyKtpWatermarkToBytes($bytes, $extension, $storeName);
        Storage::disk($disk)->put($finalPath, $watermarked ?: $bytes);

        return $finalPath;
    }

    protected function finalizeTempSelfie(string $tempPath, string $disk): string
    {
        $extension = strtolower(pathinfo($tempPath, PATHINFO_EXTENSION) ?: 'jpg');
        $finalPath = 'identity_guarantees/' . Str::random(40) . '.' . $extension;
        Storage::disk($disk)->put($finalPath, Storage::disk($disk)->get($tempPath));

        return $finalPath;
    }

    protected function clearTempIdentitySession(int $clientId, string $disk): void
    {
        $userId = Auth::id();
        foreach (['ktp', 'selfie'] as $type) {
            $path = $this->getValidTempIdentityPath($clientId, $type, $userId, $disk);
            if ($path && Storage::disk($disk)->exists($path)) {
                Storage::disk($disk)->delete($path);
            }
        }
        session()->forget("checkout_temp_identity.{$clientId}");
    }

    protected function applyKtpWatermarkToBytes(string $imageContent, string $extension, string $storeName): ?string
    {
        if (! extension_loaded('gd') || $imageContent === '') {
            return null;
        }

        try {
            $image = @imagecreatefromstring($imageContent);
            if (! $image) {
                return null;
            }

            $width = imagesx($image);
            $height = imagesy($image);

            $cleanStoreName = strtoupper(trim($storeName));
            $watermarkText = 'HANYA UNTUK VERIFIKASI SEWA DI '.$cleanStoreName;
            $subText = 'RENTALBASE • UU PDP NO. 27/2022 • '.date('d/m/Y');

            imagealphablending($image, true);
            imagesavealpha($image, true);

            $bannerHeight = max(45, (int) ($height * 0.18));
            $bannerY = (int) (($height - $bannerHeight) / 2);

            $bannerColor = imagecolorallocatealpha($image, 15, 23, 42, 45);
            imagefilledrectangle($image, 0, $bannerY, $width, $bannerY + $bannerHeight, $bannerColor);

            $lineColor = imagecolorallocatealpha($image, 249, 115, 22, 20);
            imageline($image, 0, $bannerY, $width, $bannerY, $lineColor);
            imageline($image, 0, $bannerY + $bannerHeight, $width, $bannerY + $bannerHeight, $lineColor);

            $textColor = imagecolorallocate($image, 255, 255, 255);
            $shadowColor = imagecolorallocatealpha($image, 0, 0, 0, 30);

            $font = 5;
            $charWidth = imagefontwidth($font);
            $charHeight = imagefontheight($font);

            $textWidth = strlen($watermarkText) * $charWidth;
            $textX = max(8, (int) (($width - $textWidth) / 2));
            $textY = (int) ($bannerY + ($bannerHeight / 2) - $charHeight + 2);

            imagestring($image, $font, $textX + 1, $textY + 1, $watermarkText, $shadowColor);
            imagestring($image, $font, $textX, $textY, $watermarkText, $textColor);

            $fontSub = 3;
            $charWidthSub = imagefontwidth($fontSub);
            $subWidth = strlen($subText) * $charWidthSub;
            $subX = max(8, (int) (($width - $subWidth) / 2));
            $subY = $textY + $charHeight + 4;

            $subColor = imagecolorallocate($image, 254, 215, 170);
            imagestring($image, $fontSub, $subX + 1, $subY + 1, $subText, $shadowColor);
            imagestring($image, $fontSub, $subX, $subY, $subText, $subColor);

            ob_start();
            if ($extension === 'png') {
                imagepng($image, null, 8);
            } elseif ($extension === 'webp') {
                imagewebp($image, null, 85);
            } else {
                imagejpeg($image, null, 85);
            }
            $watermarkedBytes = ob_get_clean();
            imagedestroy($image);

            return ! empty($watermarkedBytes) ? $watermarkedBytes : null;
        } catch (\Throwable $e) {
            return null;
        }
    }

    protected function resolveClient(string $subdomain): Client
    {
        $client = Client::where('subdomain', $subdomain)->firstOrFail();

        if (TenantAccessGuard::isLocked($client)) {
            abort(response()->view('errors.tenant-suspended', compact('client'), 503));
        }

        if ($client->status !== 'aktif') {
            abort(404, 'Toko sedang tidak aktif.');
        }

        session()->put('active_client_id', $client->id);

        return $client;
    }

    protected function resolveSelectedHashes(array $cart, $requestedHashes): array
    {
        $keys = array_keys($cart);

        if (is_array($requestedHashes)) {
            $intersect = array_values(array_intersect($requestedHashes, $keys));
        } else {
            $intersect = [];
        }

        if (empty($intersect)) {
            $fromSession = session()->get('checkout_items', []);
            $intersect = array_values(array_intersect($fromSession, $keys));
        }

        return $intersect ?: $keys;
    }

    protected function resolveItems(array $cart, array $hashes): Collection
    {
        return collect($cart)->filter(fn ($item, $hash) => in_array($hash, $hashes, true));
    }

    protected function singlePeriod(Collection $items): ?array
    {
        $first = $items->first();

        foreach ($items as $item) {
            if ($item['start_date'] !== $first['start_date'] || $item['end_date'] !== $first['end_date']) {
                return null;
            }
        }

        $start = Carbon::parse($first['start_date']);
        $end = Carbon::parse($first['end_date']);

        return [
            'start_date' => $first['start_date'],
            'end_date' => $first['end_date'],
            'days' => max(1, (int) $start->diffInDays($end)),
        ];
    }

    protected function decorate(Collection $items, array $period): Collection
    {
        return $items->map(function ($item, $hash) use ($period) {
            $product = Product::where('id', $item['product_id'])->first();
            $available = $product ? $product->getAvailableUnitsForPeriod($period['start_date'], $period['end_date']) : 0;
            $quantity = $available < 1 ? 0 : min((int) $item['quantity'], $available);

            $imageUrl = ! empty($item['main_image'])
                ? storage_url($item['main_image'])
                : null;

            $itemHash = ! empty($item['hash']) ? $item['hash'] : (is_string($hash) && strlen($hash) > 10 ? $hash : md5($item['product_id'].$item['start_date'].$item['end_date']));

            return array_merge($item, [
                'hash' => $itemHash,
                'image_url' => $imageUrl,
                'available_units' => $available,
                'quantity' => $quantity,
                'subtotal' => $item['price'] * $period['days'] * $quantity,
            ]);
        })->values();
    }

    /**
     * Memberikan watermark dinamis pelindung identitas pada foto KTP sebelum disimpan ke storage privat.
     * Teks watermark: "HANYA UNTUK VERIFIKASI SEWA DI [NAMA TOKO]"
     */
    protected function storeWatermarkedKtp(UploadedFile $file, string $storeName, string $disk): string
    {
        $extension = strtolower($file->getClientOriginalExtension() ?: 'jpg');
        $fileName = 'identity_guarantees/'.Str::random(40).'.'.$extension;

        if (! extension_loaded('gd')) {
            return $file->store('identity_guarantees', $disk);
        }

        try {
            $imageContent = file_get_contents($file->getRealPath());
            if (! $imageContent) {
                return $file->store('identity_guarantees', $disk);
            }

            $image = @imagecreatefromstring($imageContent);
            if (! $image) {
                return $file->store('identity_guarantees', $disk);
            }

            $width = imagesx($image);
            $height = imagesy($image);

            $cleanStoreName = strtoupper(trim($storeName));
            $watermarkText = 'HANYA UNTUK VERIFIKASI SEWA DI '.$cleanStoreName;
            $subText = 'RENTALBASE • UU PDP NO. 27/2022 • '.date('d/m/Y');

            imagealphablending($image, true);
            imagesavealpha($image, true);

            // Banner semi-transparan melintang di tengah KTP
            $bannerHeight = max(45, (int) ($height * 0.18));
            $bannerY = (int) (($height - $bannerHeight) / 2);

            // Background banner gelap transparan (alpha: 45 dari 127)
            $bannerColor = imagecolorallocatealpha($image, 15, 23, 42, 45);
            imagefilledrectangle($image, 0, $bannerY, $width, $bannerY + $bannerHeight, $bannerColor);

            // Border garis aksen tipis
            $lineColor = imagecolorallocatealpha($image, 249, 115, 22, 20);
            imageline($image, 0, $bannerY, $width, $bannerY, $lineColor);
            imageline($image, 0, $bannerY + $bannerHeight, $width, $bannerY + $bannerHeight, $lineColor);

            // Teks putih dengan drop shadow
            $textColor = imagecolorallocate($image, 255, 255, 255);
            $shadowColor = imagecolorallocatealpha($image, 0, 0, 0, 30);

            // Font 5 untuk teks utama
            $font = 5;
            $charWidth = imagefontwidth($font);
            $charHeight = imagefontheight($font);

            $textWidth = strlen($watermarkText) * $charWidth;
            $textX = max(8, (int) (($width - $textWidth) / 2));
            $textY = (int) ($bannerY + ($bannerHeight / 2) - $charHeight + 2);

            imagestring($image, $font, $textX + 1, $textY + 1, $watermarkText, $shadowColor);
            imagestring($image, $font, $textX, $textY, $watermarkText, $textColor);

            // Font 3 untuk sub-teks regulasi UU PDP & tanggal
            $fontSub = 3;
            $charWidthSub = imagefontwidth($fontSub);
            $subWidth = strlen($subText) * $charWidthSub;
            $subX = max(8, (int) (($width - $subWidth) / 2));
            $subY = $textY + $charHeight + 4;

            $subColor = imagecolorallocate($image, 254, 215, 170); // amber-200
            imagestring($image, $fontSub, $subX + 1, $subY + 1, $subText, $shadowColor);
            imagestring($image, $fontSub, $subX, $subY, $subText, $subColor);

            ob_start();
            if ($extension === 'png') {
                imagepng($image, null, 8);
            } elseif ($extension === 'webp') {
                imagewebp($image, null, 85);
            } else {
                imagejpeg($image, null, 85);
            }
            $watermarkedBytes = ob_get_clean();
            imagedestroy($image);

            if (! empty($watermarkedBytes)) {
                Storage::disk($disk)->put($fileName, $watermarkedBytes);

                return $fileName;
            }

            return $file->store('identity_guarantees', $disk);
        } catch (\Throwable $e) {
            return $file->store('identity_guarantees', $disk);
        }
    }
}
