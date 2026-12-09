<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Mail\TenantApproved;
use App\Models\Client;
use App\Models\ClientRegistration;
use App\Models\Subscription;
use App\Models\TenantProfile;
use App\Models\User;
use App\Services\SafeRedirectService;
use App\Services\SubdomainNormalizer;
use App\Services\TenantAccessGuard;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\Rule;

class TenantRegistrationController extends Controller
{
    public function showLogin(Request $request)
    {
        if (Auth::check()) {
            /** @var \App\Models\User $user */
            $user = Auth::user();

            if ($user->status === 'pending_setup') {
                Auth::logout();
                $request->session()->invalidate();
                $request->session()->regenerateToken();

                $activeTab = $request->query('tab', 'login');

                return view('auth.login', compact('activeTab'));
            }

            if ($user->role === 'owner') {
                return redirect()->route('owner.dashboard');
            }

            if ($user->role === 'admin_rental') {
                return redirect()->route('admin.dashboard');
            }

            if ($user->role === 'customer') {
                $activeSubdomain = session('active_client_subdomain');
                if ($request->query('tab') === 'register') {
                    return $activeSubdomain 
                        ? redirect()->route('customer.home', ['subdomain' => $activeSubdomain])
                        : redirect('/#mitra-rental');
                }

                $defaultTarget = $activeSubdomain ? ('/client/' . $activeSubdomain) : '/#mitra-rental';
                return redirect()->intended($defaultTarget);
            }

            return redirect('/');
        }

        $activeTab = $request->query('tab', 'login');

        return view('auth.login', compact('activeTab'));
    }

    public function registerCustomer(Request $request)
    {
        if ($request->filled('business_name')) {
            return $this->handleRegistration($request);
        }

        $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|string|email|max:255|unique:users,email',
            'phone' => 'required|string|max:20',
            'password' => 'required|string|min:8|confirmed',
        ], [
            'name.required' => 'Nama lengkap wajib diisi.',
            'email.required' => 'Alamat email wajib diisi.',
            'email.email' => 'Format email tidak valid.',
            'email.unique' => 'Email sudah terdaftar.',
            'phone.required' => 'Nomor WhatsApp aktif wajib diisi.',
            'password.required' => 'Password wajib diisi.',
            'password.min' => 'Password minimal terdiri dari 8 karakter.',
            'password.confirmed' => 'Konfirmasi password tidak cocok.',
        ]);

        // Security rule: DO NOT accept role, status, or client_id from request
        $user = User::create([
            'client_id' => null,
            'name' => $request->name,
            'email' => $request->email,
            'phone' => $request->phone,
            'password' => Hash::make($request->password),
            'role' => 'customer',
            'status' => 'aktif',
        ]);

        Auth::login($user);
        $request->session()->regenerate();

        if ($request->filled('redirect')) {
            $redirectUrl = SafeRedirectService::url($request->input('redirect'), '');
            if ($redirectUrl !== '') {
                return redirect($redirectUrl)->with('success', 'Pendaftaran akun berhasil! Anda kini dapat bertransaksi di seluruh toko RentalBase.');
            }
        }

        $activeSubdomain = session('active_client_subdomain');
        $defaultTarget = $activeSubdomain ? ('/client/' . $activeSubdomain) : '/#mitra-rental';

        return redirect()->intended($defaultTarget)->with('success', 'Pendaftaran akun berhasil! Anda kini dapat bertransaksi di seluruh toko RentalBase.');
    }

    public function login(Request $request)
    {
        $request->validate([
            'email' => 'required|string',
            'password' => 'required|string',
        ], [
            'email.required' => 'Email atau username wajib diisi.',
            'password.required' => 'Password wajib diisi.',
        ]);

        $loginField = filter_var($request->email, FILTER_VALIDATE_EMAIL) ? 'email' : 'name';

        $credentials = [
            $loginField => $request->email,
            'password' => $request->password,
        ];

        if (Auth::attempt($credentials, $request->boolean('remember'))) {
            /** @var \App\Models\User $user */
            $user = Auth::user();

            // Validasi kesesuaian role yang dipilih pada UI (Customer vs Admin)
            $loginType = $request->input('login_type');

            if ($loginType === 'customer' && $user->role !== 'customer') {
                Auth::logout();

                return back()->withInput()->withErrors([
                    'email' => 'Akun ini terdaftar sebagai Pengelola/Admin Toko. Silakan klik tab "Admin Toko" di atas untuk masuk.',
                ]);
            }

            if (in_array($loginType, ['admin', 'tenant'], true) && $user->role === 'customer') {
                Auth::logout();

                return back()->withInput()->withErrors([
                    'email' => 'Akun ini terdaftar sebagai Customer. Silakan klik tab "Customer" di atas untuk masuk.',
                ]);
            }

            if ($user->role === 'owner') {
                Auth::logout();

                return redirect()->route('owner.login')->with('info', 'Akun Anda terdaftar sebagai Owner Platform. Silakan masuk melalui Portal Khusus Owner.');
            }

            if ($user->status === 'menunggu_verifikasi') {
                Auth::logout();

                return back()->withInput()->with('info', 'Pendaftaran berhasil diajukan. Silakan tunggu verifikasi dari Owner. Informasi persetujuan akan dikirimkan melalui email Anda.');
            }

            if ($user->status === 'ditolak') {
                $reg = ClientRegistration::where('admin_email', $user->email)->latest()->first();
                $user->update(['status' => 'pending_setup']);
                $request->session()->regenerate();
                session()->flash('rejection_reason', $reg?->rejection_reason ?? 'Mohon periksa kembali kelengkapan data pendaftaran Anda.');

                return redirect()->route('tenant.register');
            }

            if ($user->status === 'pending_setup') {
                return redirect()->route('tenant.register');
            }

            if ($user->role === 'admin_rental' && TenantAccessGuard::isLocked($user->client)) {
                $request->session()->regenerate();

                return redirect()->route('admin.subscriptions.index')
                    ->with('error', 'Operasional toko ditangguhkan. Perpanjang atau aktifkan langganan untuk melanjutkan pengelolaan toko.');
            }

            if ($user->status !== 'aktif') {
                Auth::logout();

                return back()->withInput()->with('error', 'Akun Anda sedang tidak aktif.');
            }

            $request->session()->regenerate();

            if ($user->role === 'admin_rental') {
                return redirect()->intended(route('admin.dashboard'));
            }

            if ($user->role === 'customer') {
                $activeSubdomain = session('active_client_subdomain');
                $defaultTarget = $activeSubdomain ? ('/client/' . $activeSubdomain) : '/#mitra-rental';

                // Redirect balik ke halaman asal hanya boleh ke platform ini.
                $redirectUrl = SafeRedirectService::url($request->input('redirect'), '');
                if ($redirectUrl !== '') {
                    return redirect($redirectUrl);
                }

                $referer = SafeRedirectService::url($request->headers->get('referer'), '');
                if ($referer !== '' && str_contains($referer, '/client/')) {
                    return redirect($referer);
                }

                return redirect()->intended($defaultTarget);
            }

            return redirect('/');
        }

        return back()->withInput()->withErrors(['email' => 'Email atau password yang Anda masukkan salah.']);
    }

    public function logout(Request $request)
    {
        $referer = $request->headers->get('referer');
        $activeSubdomain = session('active_client_subdomain');
        /** @var \App\Models\User|null $user */
        $user = Auth::user();

        if (! $activeSubdomain && $user && $user->client_id) {
            $client = Client::find($user->client_id);
            $activeSubdomain = $client?->subdomain;
        }

        if ($user && $user->status === 'pending_setup' && ! $this->isRejectedRegistrationRevision($user)) {
            if ($user->client_id && ($client = Client::find($user->client_id))) {
                ClientRegistration::where('admin_email', $user->email)->delete();
                Subscription::where('client_id', $client->id)->delete();
                $client->delete();
            }
            $user->delete();
        }

        Auth::guard('web')->logout();

        $request->session()->forget('tenant_registration');
        $request->session()->forget('registration_plan');
        $request->session()->forget('registration_theme_selected');

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        if ($request->filled('redirect')) {
            return redirect(SafeRedirectService::url($request->input('redirect'), '/'));
        }

        if ($referer && (str_contains($referer, '/my-orders') || str_contains($referer, '/checkout'))) {
            $query = parse_url($referer, PHP_URL_QUERY);
            if ($query) {
                parse_str($query, $queryParams);
                if (! empty($queryParams['client'])) {
                    $activeSubdomain = $queryParams['client'];
                }
            }
            $targetSubdomain = $activeSubdomain ?: 'babyrental';

            return redirect()->route('customer.home', ['subdomain' => $targetSubdomain]);
        }

        if ($referer && ! str_contains($referer, '/admin') && ! str_contains($referer, '/owner')) {
            return redirect($referer);
        }

        return redirect()->route('login')->with('success', 'Anda telah berhasil keluar.');
    }

    public function showRegister(Request $request)
    {
        if ($request->session()->has('registration_completed')) {
            return view('auth.waiting');
        }

        if (Auth::check()) {
            /** @var \App\Models\User $user */
            $user = Auth::user();

            if ($user->status === 'aktif') {
                if ($user->role === 'admin_rental') {
                    return redirect()->route('admin.dashboard');
                }

                if ($user->role === 'owner') {
                    return redirect()->route('owner.dashboard');
                }

                // Customer aktif tidak boleh dilempar ke panel admin: tampilkan penjelasan
                // bahwa pendaftaran toko memerlukan akun pengelola toko tersendiri.
                return view('auth.tenant-register-blocked');
            }

            if ($user->status === 'menunggu_verifikasi') {
                Auth::logout();

                return redirect()->route('login')->with('info', 'Pendaftaran berhasil diajukan. Silakan tunggu verifikasi dari Owner. Informasi persetujuan akan dikirimkan melalui email Anda.');
            }

            if ($user->status === 'pending_setup') {
                $client = Client::where('id', $user->client_id)->first();
                $subscription = $client ? Subscription::where('client_id', $client->id)->first() : null;
                $plan = $subscription ? $subscription->plan_name : $request->session()->get('registration_plan', 'starter');

                if (! $client || $request->query('step') === 'info' || session()->has('rejection_reason')) {
                    return view('auth.setup-tenant', compact('plan', 'client'));
                }

                if ($request->query('step') === 'theme' || (! $request->session()->get('registration_theme_selected') && ! ($client && $client->theme_color))) {
                    return view('auth.setup-theme', compact('client'));
                }

                $planName = $subscription ? $subscription->plan_name : $plan;
                $price = $this->getPrice($planName);
                $planDetails = $this->getPlanDetails($planName);
                $paymentInfo = $this->getPlatformPaymentInfo();
                $existingProof = $subscription?->payment_proof
                    ?? ClientRegistration::where('admin_email', $user->email)->value('payment_proof');

                return view('auth.setup-payment', compact('client', 'planName', 'price', 'planDetails', 'paymentInfo', 'existingProof'));
            }
        }

        // Jika user belum login, tetapi sudah mengisi Tahap 1 yang tersimpan di session:
        if ($request->session()->has('tenant_registration.account')) {
            $plan = $request->session()->get('registration_plan', 'starter');
            $client = null;

            return view('auth.setup-tenant', compact('plan', 'client'));
        }

        $plan = $request->query('plan', 'starter');

        return view('auth.register-tenant', compact('plan'));
    }

    public function register(Request $request)
    {
        // Normalisasi dulu supaya aturan not_in & unique menilai bentuk lowercase.
        SubdomainNormalizer::normalizeRequest($request);

        if ($request->filled('business_name')) {
            // Jangan izinkan percabangan legacy membuat tenant langsung dari POST mentah.
            // Pendaftaran lengkap harus melalui Step 1 (session akun), Step 2 (info),
            // tema, lalu konfirmasi pembayaran.
            if (! Auth::check() && ! $request->session()->has('tenant_registration.account')) {
                return response()->json([
                    'message' => 'Pendaftaran langsung tidak diperbolehkan. Mulai dari form pendaftaran bertahap.',
                    'errors' => [
                        'registration_flow' => ['Gunakan alur pendaftaran tahap agar bukti pembayaran dapat divalidasi.'],
                    ],
                ], 422);
            }

            $request->validate([
                'username' => 'required|string|max:255|unique:users,name|alpha_dash',
                'email' => 'required|string|email|max:255|unique:users,email',
                'password' => 'required|string|min:8|confirmed',
                'business_name' => 'required|string|max:255',
                'subdomain' => [
                    'required',
                    'string',
                    'max:255',
                    'alpha_dash',
                    'unique:clients,subdomain',
                    'unique:client_registrations,subdomain',
                    Rule::notIn(config('packages.reserved_subdomains', [])),
                ],
                'description' => 'required|string',
                'logo' => 'nullable|image|mimes:jpeg,png,jpg,gif|max:2048',
                'owner_name' => 'nullable|string|max:255',
                'phone' => 'required|string|max:20',
                'address' => 'required|string',
                'plan_name' => 'required|string|in:starter,business,professional',
                'terms' => 'required|accepted',
            ], [
                'username.alpha_dash' => 'Username tidak boleh mengandung spasi.',
                'business_name.required' => 'Nama usaha/toko wajib diisi.',
                'subdomain.required' => 'Subdomain toko wajib diisi.',
                'subdomain.unique' => 'Subdomain ini sudah digunakan, silakan pilih yang lain.',
                'subdomain.alpha_dash' => 'Subdomain hanya boleh berupa huruf, angka, dan tanda hubung (-).',
                'subdomain.not_in' => 'Subdomain :input merupakan kata cadangan sistem RentalBase dan tidak dapat digunakan sebagai nama toko.',
                'description.required' => 'Deskripsi usaha wajib diisi.',
                'phone.required' => 'Nomor WhatsApp aktif wajib diisi.',
                'address.required' => 'Alamat lengkap wajib diisi.',
                'plan_name.required' => 'Paket toko wajib dipilih.',
                'terms.required' => 'Syarat dan ketentuan wajib disetujui.',
                'terms.accepted' => 'Syarat dan ketentuan wajib disetujui.',
                'logo.max' => 'Ukuran file logo tidak boleh lebih dari 2MB.',
                'logo.image' => 'File logo harus berupa gambar.',
                'logo.mimes' => 'Format file logo harus berupa jpeg, png, jpg, atau gif.',
            ]);

            $logoPath = null;
            if ($request->hasFile('logo')) {
                $disk = \App\Services\StorageHelper::disk();
                $logoPath = $request->file('logo')->store('clients/logos', $disk);
            }

            DB::beginTransaction();

            try {
                $ownerName = $request->filled('owner_name') ? $request->owner_name : $request->username;

                $user = User::create([
                    'name' => $ownerName,
                    'email' => $request->email,
                    'password' => Hash::make($request->password),
                    'phone' => $request->phone,
                    'address' => $request->address,
                    'avatar' => $logoPath,
                    'role' => 'admin_rental',
                    'status' => 'pending_setup',
                ]);

                $client = Client::create([
                    'business_name' => $request->business_name,
                    'description' => $request->description,
                    'logo' => $logoPath,
                    'subdomain' => $request->subdomain,
                    'status' => 'pending_setup',
                    'primary_admin_id' => $user->id,
                ]);

                $user->update(['client_id' => $client->id]);

                $initialPaymentStatus = $this->getPrice($request->plan_name) <= 0 ? 'gratis' : 'menunggu';

                Subscription::create([
                    'client_id' => $client->id,
                    'plan_name' => $request->plan_name,
                    'max_products' => $this->getMaxProducts($request->plan_name),
                    'max_users' => $this->getMaxUsers($request->plan_name),
                    'price' => $this->getPrice($request->plan_name),
                    'billing_cycle' => 'monthly',
                    'start_date' => now(),
                    'end_date' => now()->addMonth(),
                    'status' => 'pending_setup',
                    'payment_status' => $initialPaymentStatus,
                ]);

                $reg = ClientRegistration::create([
                    'business_name' => $request->business_name,
                    'description' => $request->description,
                    'subdomain' => $request->subdomain,
                    'plan_name' => $request->plan_name,
                    'admin_name' => $ownerName,
                    'admin_email' => $user->email,
                    'admin_phone' => $request->phone,
                    'admin_password' => $user->password,
                    'status' => 'pending_setup',
                    'payment_status' => $initialPaymentStatus,
                ]);

                DB::commit();

                // Pengajuan belum final sampai tema dan konfirmasi pembayaran selesai.
                // Karena itu event notifikasi Owner sengaja tidak dikirim pada tahap ini.

                return redirect()->route('login')->with('success', 'Data awal pendaftaran tersimpan. Login kembali untuk melanjutkan tema dan konfirmasi pembayaran.');

            } catch (\Exception $e) {
                DB::rollBack();

                return back()->withInput()->with('error', 'Terjadi kesalahan saat menyimpan data pendaftaran. Silakan coba lagi.');
            }
        }

        // 1. Bersihkan akun pending_setup yang ditinggalkan dengan email/username ini jika ada
        $abandonedUsers = User::where(function ($q) use ($request) {
            $q->where('email', $request->email)->orWhere('name', $request->username);
        })->where('status', 'pending_setup')->get();

        foreach ($abandonedUsers as $abandonedUser) {
            if ($this->isRejectedRegistrationRevision($abandonedUser)) {
                continue;
            }

            if ($abandonedUser->client_id && ($client = Client::find($abandonedUser->client_id))) {
                ClientRegistration::where('admin_email', $abandonedUser->email)->delete();
                Subscription::where('client_id', $client->id)->delete();
                $client->delete();
            }
            $abandonedUser->delete();
        }

        $request->validate([
            'username' => 'required|string|max:255|unique:users,name|alpha_dash',
            'email' => 'required|string|email|max:255|unique:users,email',
            'password' => 'required|string|min:8|confirmed',
        ], [
            'username.alpha_dash' => 'Username tidak boleh mengandung spasi.',
        ]);

        $plan = $request->input('plan', $request->query('plan', 'starter'));

        // Simpan data akun tahap 1 di session (Belum dimasukkan ke database)
        $request->session()->put('tenant_registration.account', [
            'username' => $request->username,
            'email' => $request->email,
            'password' => Hash::make($request->password),
            'plan' => $plan,
        ]);
        $request->session()->put('registration_plan', $plan);

        return redirect()->route('tenant.register');
    }

    public function showSetup(Request $request)
    {
        if (Auth::check() && Auth::user()->status === 'menunggu_verifikasi') {
            Auth::logout();

            return redirect()->route('login')->with('info', 'Pendaftaran berhasil diajukan. Silakan tunggu verifikasi dari Owner. Informasi persetujuan akan dikirimkan melalui email Anda.');
        }

        return redirect()->route('tenant.register');
    }

    public function setup(Request $request)
    {
        /** @var \App\Models\User|null $user */
        $user = Auth::user();
        $accountData = $request->session()->get('tenant_registration.account');

        // Normalisasi dulu supaya aturan not_in & unique menilai bentuk lowercase.
        SubdomainNormalizer::normalizeRequest($request);

        if (! $user && ! $accountData) {
            return redirect()->route('login');
        }

        if ($user && $user->status !== 'pending_setup') {
            return redirect()->route('admin.dashboard');
        }

        $adminEmail = $user ? $user->email : ($accountData['email'] ?? null);
        $clientId = $user ? $user->client_id : null;
        $existingRegistration = $adminEmail
            ? ClientRegistration::where('admin_email', $adminEmail)->latest()->first()
            : null;
        $existingClient = $clientId ? Client::find($clientId) : null;
        $isRejectedRevision = $existingClient?->status === 'ditolak'
            || $existingRegistration?->status === 'ditolak'
            || filled($existingRegistration?->rejection_reason);

        $request->validate([
            'business_name' => 'required|string|max:255',
            'subdomain' => [
                'required',
                'string',
                'max:255',
                'alpha_dash',
                Rule::unique('clients', 'subdomain')->ignore($clientId),
                Rule::unique('client_registrations', 'subdomain')->ignore($adminEmail, 'admin_email'),
                Rule::notIn(config('packages.reserved_subdomains', [])),
            ],
            'description' => 'required|string',
            'logo' => 'nullable|image|mimes:jpeg,png,jpg,gif|max:2048',
            'owner_name' => 'required|string|max:255',
            'phone' => 'required|string|max:20',
            'address' => 'required|string',
            'plan_name' => 'required|string|in:starter,business,professional',
            'terms' => 'required|accepted',
        ], [
            'business_name.required' => 'Nama usaha/toko wajib diisi.',
            'subdomain.required' => 'Subdomain toko wajib diisi.',
            'subdomain.unique' => 'Subdomain ini sudah digunakan, silakan pilih yang lain.',
            'subdomain.alpha_dash' => 'Subdomain hanya boleh berupa huruf, angka, dan tanda hubung (-).',
            'subdomain.not_in' => 'Subdomain :input merupakan kata cadangan sistem RentalBase dan tidak dapat digunakan sebagai nama toko.',
            'description.required' => 'Deskripsi usaha wajib diisi.',
            'owner_name.required' => 'Nama lengkap PIC wajib diisi.',
            'phone.required' => 'Nomor WhatsApp aktif wajib diisi.',
            'address.required' => 'Alamat lengkap wajib diisi.',
            'plan_name.required' => 'Paket toko wajib dipilih.',
            'terms.required' => 'Syarat dan ketentuan wajib disetujui.',
            'terms.accepted' => 'Syarat dan ketentuan wajib disetujui.',
            'logo.max' => 'Ukuran file logo tidak boleh lebih dari 2MB.',
            'logo.image' => 'File logo harus berupa gambar.',
            'logo.mimes' => 'Format file logo harus berupa jpeg, png, jpg, atau gif.',
        ]);

        $logoPath = $user ? $user->avatar : null;
        if ($request->hasFile('logo')) {
            $disk = \App\Services\StorageHelper::disk();
            $logoPath = $request->file('logo')->store('clients/logos', $disk);
        }

        DB::beginTransaction();

        try {
            // Jika user belum dibuat di DB (berasal dari session tahap 1), buat sekarang:
            if (! $user && $accountData) {
                $ownerName = $request->filled('owner_name') ? $request->owner_name : $accountData['username'];
                $user = User::create([
                    'name' => $ownerName,
                    'email' => $accountData['email'],
                    'password' => $accountData['password'],
                    'phone' => $request->phone,
                    'address' => $request->address,
                    'avatar' => $logoPath,
                    'role' => 'admin_rental',
                    'status' => 'pending_setup',
                ]);
                Auth::login($user);
            }

            $clientData = [
                'business_name' => $request->business_name,
                'description' => $request->description,
                'logo' => $logoPath,
                'subdomain' => $request->subdomain,
                'status' => $isRejectedRevision ? 'ditolak' : 'pending_setup',
            ];

            if ($user->client_id && ($existingClient = Client::find($user->client_id))) {
                if (! $existingClient->primary_admin_id) {
                    $clientData['primary_admin_id'] = $user->id;
                }
                $existingClient->update($clientData);
                $client = $existingClient;
            } else {
                $clientData['primary_admin_id'] = $user->id;
                $client = Client::create($clientData);
            }

            $user->update([
                'name' => $request->owner_name,
                'client_id' => $client->id,
                'phone' => $request->phone,
                'address' => $request->address,
                'avatar' => $logoPath,
                'status' => 'pending_setup',
            ]);

            $initialPaymentStatus = $this->getPrice($request->plan_name) <= 0 ? 'gratis' : 'menunggu';

            Subscription::updateOrCreate(
                ['client_id' => $client->id],
                [
                    'plan_name' => $request->plan_name,
                    'max_products' => $this->getMaxProducts($request->plan_name),
                    'max_users' => $this->getMaxUsers($request->plan_name),
                    'price' => $this->getPrice($request->plan_name),
                    'billing_cycle' => 'monthly',
                    'start_date' => now(),
                    'end_date' => now()->addMonth(),
                    'status' => $isRejectedRevision ? 'ditolak' : 'pending_setup',
                    'payment_status' => $isRejectedRevision ? 'ditolak' : $initialPaymentStatus,
                ]
            );

            ClientRegistration::updateOrCreate(
                ['admin_email' => $user->email],
                [
                    'business_name' => $request->business_name,
                    'description' => $request->description,
                    'subdomain' => $request->subdomain,
                    'plan_name' => $request->plan_name,
                    'admin_name' => $request->owner_name,
                    'admin_phone' => $request->phone,
                    'admin_password' => $user->password,
                    'status' => $isRejectedRevision ? 'ditolak' : 'pending_setup',
                    'payment_status' => $isRejectedRevision ? 'ditolak' : $initialPaymentStatus,
                    'rejection_reason' => $isRejectedRevision
                        ? ($existingRegistration?->rejection_reason ?? $request->session()->get('rejection_reason'))
                        : null,
                ]
            );

            DB::commit();

            if ($request->session()->has('rejection_reason')) {
                $request->session()->flash('rejection_reason', $request->session()->get('rejection_reason'));
            }

            return redirect()->route('tenant.register');

        } catch (\Exception $e) {
            DB::rollBack();
            report($e);

            return back()->withInput()->with('error', 'Terjadi kesalahan saat menyimpan data pendaftaran. Silakan coba lagi.');
        }
    }

    private function isRejectedRegistrationRevision(User $user): bool
    {
        if ($user->client?->status === 'ditolak') {
            return true;
        }

        return ClientRegistration::where('admin_email', $user->email)
            ->where(function ($query) {
                $query->where('status', 'ditolak')
                    ->orWhereNotNull('rejection_reason');
            })
            ->exists();
    }

    private function getMaxProducts($plan)
    {
        $limit = config("packages.{$plan}.limits.products");

        return $limit ?? match ($plan) {
            'starter' => 10,
            'business' => 50,
            'professional' => 9999,
            default => 10,
        };
    }

    private function getMaxUsers($plan)
    {
        $limit = config("packages.{$plan}.limits.admins");

        return $limit ?? match ($plan) {
            'starter' => 1,
            'business' => 3,
            'professional' => 10,
            default => 1,
        };
    }

    private function getPrice($plan)
    {
        return config("packages.{$plan}.price", match ($plan) {
            'starter' => 0,
            'business' => 99000,
            'professional' => 249000,
            default => 0,
        });
    }

    private function getPlanDetails($plan)
    {
        return match ($plan) {
            'business' => [
                'name' => 'Business',
                'description' => 'Untuk usaha rental dengan kebutuhan operasional yang lebih lengkap.',
                'duration' => '1 Bulan',
            ],
            'professional' => [
                'name' => 'Professional',
                'description' => 'Untuk penggunaan sistem dengan kapasitas dan fitur operasional maksimal.',
                'duration' => '1 Bulan',
            ],
            default => [
                'name' => 'Starter',
                'description' => 'Untuk usaha rental yang baru mulai menggunakan sistem.',
                'duration' => '1 Bulan',
            ],
        };
    }

    private function getPlatformPaymentInfo()
    {
        return [
            'bank_name' => config('services.platform_payment.bank_name', 'BCA (Bank Central Asia)'),
            'account_number' => config('services.platform_payment.account_number', '8830991122'),
            'account_holder' => config('services.platform_payment.account_holder', 'RentalBase Indonesia'),
            'qris_image' => config('services.platform_payment.qris_image', 'images/qris-platform.png'),
        ];
    }

    public function showThemeSetup()
    {
        return redirect()->route('tenant.register', ['step' => 'theme']);
    }

    public function setupTheme(Request $request)
    {
        /** @var \App\Models\User|null $user */
        $user = Auth::user();
        if (! $user) {
            return redirect()->route('login');
        }

        $client = Client::where('id', $user->client_id)->first();

        $request->validate([
            'theme_color' => 'required|string|regex:/^#[0-9a-fA-F]{6}$/i',
        ]);

        if ($client) {
            $client->update([
                'theme_color' => $request->theme_color,
            ]);
        }

        $request->session()->put('registration_theme_selected', true);

        return redirect()->route('tenant.register');
    }

    public function submitPayment(Request $request)
    {
        /** @var \App\Models\User|null $user */
        $user = Auth::user();
        if (! $user) {
            return redirect()->route('login');
        }

        if ($user->status !== 'pending_setup') {
            return redirect()->route('admin.dashboard');
        }

        $client = Client::where('id', $user->client_id)->first();
        if (! $client) {
            return redirect()->route('tenant.register', ['step' => 'info']);
        }

        $subscription = Subscription::where('client_id', $client->id)->first();
        $planName = $subscription?->plan_name ?? $request->session()->get('registration_plan', 'starter');
        $price = (float) $this->getPrice($planName);
        $isFree = ($price <= 0);

        $existingProof = $subscription?->payment_proof
            ?? ClientRegistration::where('admin_email', $user->email)->value('payment_proof');

        if ($isFree) {
            $request->validate([
                'payment_proof' => 'nullable|image|mimes:jpeg,png,jpg|max:2048',
            ], [
                'payment_proof.image' => 'File bukti pembayaran harus berupa gambar.',
                'payment_proof.mimes' => 'Format file bukti pembayaran harus berupa JPG, JPEG, atau PNG.',
                'payment_proof.max' => 'Ukuran file bukti pembayaran tidak boleh lebih dari 2MB.',
            ]);
        } else {
            $request->validate([
                'payment_proof' => $existingProof ? 'nullable|image|mimes:jpeg,png,jpg|max:2048' : 'required|image|mimes:jpeg,png,jpg|max:2048',
            ], [
                'payment_proof.required' => 'Bukti pembayaran wajib diunggah sebelum mengirim pengajuan.',
                'payment_proof.image' => 'File bukti pembayaran harus berupa gambar.',
                'payment_proof.mimes' => 'Format file bukti pembayaran harus berupa JPG, JPEG, atau PNG.',
                'payment_proof.max' => 'Ukuran file bukti pembayaran tidak boleh lebih dari 2MB.',
            ]);
        }

        $disk = \App\Services\StorageHelper::disk();
        $proofPath = $request->hasFile('payment_proof')
            ? $request->file('payment_proof')->store('subscriptions/proofs', $disk)
            : ($isFree ? null : $existingProof);

        $paymentStatus = $isFree ? 'gratis' : 'lunas';
        $now = Carbon::now();

        DB::beginTransaction();

        try {
            // Mode Auto-Approve (Sementara untuk sesi pengujian responden mitra):
            // 1. Langsung aktifkan paket subscription dengan masa aktif 1 bulan
            Subscription::where('client_id', $client->id)->update([
                'payment_proof' => $proofPath,
                'payment_status' => $paymentStatus,
                'status' => 'aktif',
                'start_date' => $now->toDateString(),
                'end_date' => $now->copy()->addMonth()->toDateString(),
            ]);

            // 2. Tandai registrasi tenant langsung disetujui
            ClientRegistration::where('admin_email', $user->email)->update([
                'payment_proof' => $proofPath,
                'payment_status' => $isFree ? 'gratis' : 'diverifikasi',
                'status' => 'disetujui',
                'rejection_reason' => null,
                'reviewed_at' => $now,
            ]);

            // 3. Set toko (Client) dan akun Admin menjadi aktif
            $client->update([
                'status' => 'aktif',
            ]);

            $user->update([
                'status' => 'aktif',
            ]);

            // 4. Pastikan profil toko terisi lengkap
            TenantProfile::firstOrCreate(
                ['client_id' => $client->id],
                [
                    'name' => $client->business_name,
                    'description' => $client->description,
                    'address' => $user->address,
                    'city' => 'Malang',
                    'whatsapp' => $user->phone,
                    'subdomain' => $client->subdomain,
                    'logo_path' => $client->logo,
                    'theme_color' => $client->theme_color ?? '#F97316',
                ]
            );

            DB::commit();

            $reg = ClientRegistration::where('admin_email', $user->email)->first();
            if ($reg && class_exists(\App\Events\TenantRegistrationSubmitted::class)) {
                event(new \App\Events\TenantRegistrationSubmitted($reg));
            }

            // Kirim email pemberitahuan pendaftaran toko disetujui ke admin tenant
            if ($reg) {
                try {
                    Mail::to($user->email)->queue(new TenantApproved($reg, $user));
                } catch (\Throwable $e) {
                    Log::warning("Gagal mengirim email auto-approval tenant [Email: {$user->email}]: " . $e->getMessage());
                }
            }

            // Bersihkan sesi setup pendaftaran tanpa melakukan logout
            $request->session()->forget([
                'tenant_registration',
                'registration_plan',
                'registration_theme_selected',
                'registration_completed',
            ]);

            return redirect()->route('admin.dashboard')->with('success', 'Pendaftaran toko berhasil! Toko Anda telah aktif dan siap digunakan.');

        } catch (\Exception $e) {
            DB::rollBack();
            report($e);

            return back()->with('error', 'Terjadi kesalahan saat memproses bukti pembayaran. Silakan coba lagi.');
        }
    }

    public function showWaiting()
    {
        return redirect()->route('tenant.register');
    }

    public function handleRegistration(Request $request)
    {
        if (! Auth::check()) {
            if ($request->filled('business_name') && $request->session()->has('tenant_registration.account')) {
                return $this->setup($request);
            }

            return $this->register($request);
        }

        /** @var \App\Models\User $user */
        $user = Auth::user();

        if ($user->status === 'pending_setup') {
            if ($request->hasFile('payment_proof') || $request->input('action_step') === 'payment') {
                return $this->submitPayment($request);
            }

            if ($request->filled('theme_color')) {
                return $this->setupTheme($request);
            }

            return $this->setup($request);
        }

        if ($user->status === 'menunggu_verifikasi') {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('login')->with('info', 'Pendaftaran berhasil diajukan. Silakan tunggu verifikasi dari Owner. Informasi persetujuan akan dikirimkan melalui email Anda.');
        }

        return redirect()->route('tenant.register');
    }
}
