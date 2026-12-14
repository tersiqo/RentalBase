<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ReturnProcessRequest;
use App\Models\Order;
use App\Models\Payment;
use App\Models\ReturnModel;
use App\Models\ActivityLog;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class ReturnController extends Controller
{
    public function index(Request $request)
    {
        $user = Auth::user();
        if (! $user) {
            $user = User::whereNotNull('client_id')->first();
        }
        $client = $user?->client;

        if (! $client) {
            abort(403, 'Akses ditolak: Akun tidak terhubung ke toko.');
        }

        $search = trim((string) $request->input('search', ''));
        $statusFilter = $request->input('status', '');
        $from = $request->input('from');
        $to = $request->input('to');

        $query = Order::with([
                'user',
                'orderItems.product',
                'orderItems.orderItemUnits.equipmentUnit.conditionChecks',
                'returnModel',
                'damageCases',
            ])
            ->where('client_id', $client->id)
            ->whereIn('status', ['sedang_disewa', 'dikembalikan', 'menunggu_pembayaran_denda']);

        if ($search !== '') {
            $likeOp = DB::connection()->getDriverName() === 'pgsql' ? 'ILIKE' : 'LIKE';
            $query->where(function ($q) use ($search, $likeOp) {
                $q->where('order_number', $likeOp, "%{$search}%")
                  ->orWhereHas('user', function ($u) use ($search, $likeOp) {
                      $u->where('name', $likeOp, "%{$search}%");
                  });
            });
        }

        if ($statusFilter === 'telat') {
            $query->where('rental_end_date', '<', now());
        } elseif ($statusFilter === 'diajukan') {
            $query->where('status', 'dikembalikan');
        } elseif ($statusFilter === 'menunggu_denda') {
            $query->where('status', 'menunggu_pembayaran_denda');
        }

        if (! empty($from)) {
            $query->whereDate('rental_end_date', '>=', $from);
        }

        if (! empty($to)) {
            $query->whereDate('rental_end_date', '<=', $to);
        }

        $orders = $query->orderBy('rental_end_date', 'asc')->get();

        return view('admin.returns.index', compact('orders', 'client'));
    }

    public function process(ReturnProcessRequest $request, Order $order)
    {
        $user = Auth::user();
        if (! $user) {
            $user = User::whereNotNull('client_id')->first();
        }
        $client = $user?->client;

        // Validasi Multi-Client Mutlak
        if (! $client || $order->client_id !== $client->id) {
            abort(403, 'Anda tidak berhak mengakses pesanan ini.');
        }

        // Sinkronkan sequence PostgreSQL agar tidak gagal insert karena bentrok ID seeder
        if (DB::connection()->getDriverName() === 'pgsql') {
            try {
                DB::statement("SELECT setval(pg_get_serial_sequence('returns', 'id'), COALESCE((SELECT MAX(id) FROM returns), 1))");
            } catch (\Throwable $t) {
                // Abaikan jika bukan sequence standar
            }
        }

        DB::beginTransaction();
        try {
            $order->loadMissing([
                'orderItems.product',
                'orderItems.orderItemUnits.equipmentUnit',
                'returnModel',
                'damageCases',
                'identityGuarantee',
            ]);

            // Bukti bayar denda tidak boleh otomatis dianggap lunas. Admin wajib
            // memutuskan lewat endpoint verifikasi (terima/tolak) terlebih dahulu.
            $existingReturn = $order->returnModel;
            if ($existingReturn
                && ! empty($existingReturn->late_fee_proof)
                && in_array($existingReturn->late_fee_status, ['menunggu_verifikasi', 'menunggu_pembayaran'], true)) {
                DB::rollBack();

                return redirect()->route('admin.returns.index')->with(
                    'error',
                    "Bukti pembayaran denda pesanan #{$order->order_number} masih menunggu verifikasi. Gunakan tombol \"Terima Bukti Denda\" atau \"Tolak Bukti Denda\" sebelum menyelesaikan pengembalian."
                );
            }

            $now = Carbon::now();
            $dueDate = Carbon::parse($order->rental_end_date);

            // Gunakan waktu pengajuan customer jika sudah ada, atau waktu saat ini
            $effectiveReturnDate = $order->returnModel?->return_date
                ? Carbon::parse($order->returnModel->return_date)
                : $now;

            $lateHours = 0;
            if ($effectiveReturnDate->greaterThan($dueDate)) {
                $diffInMinutes = $dueDate->diffInMinutes($effectiveReturnDate);
                $lateHours = (int) ceil($diffInMinutes / 60);
            }

            $calculatedLateFee = 0;
            foreach ($order->orderItems as $item) {
                $productLateFee = (float) ($item->product->late_fee_per_hour ?? 0);
                // Fallback: jika produk lama dari seeder tarif dendanya 0, gunakan 10% dari harga sewa harian (atau 10.000)
                if ($productLateFee <= 0) {
                    $dailyPrice = (float) ($item->product->rental_price_per_day ?? 0);
                    $productLateFee = $dailyPrice > 0 ? round($dailyPrice * 0.1, -3) : 10000;
                }
                $calculatedLateFee += ($productLateFee * (int) $item->quantity * $lateHours);
            }

            $lateFeeAmount = (float) $request->input('late_fee_amount', 0);
            $actionType = $request->input('action_type');

            $return = ReturnModel::firstOrNew(['order_id' => $order->id]);
            $return->return_method = $return->return_method ?: ($order->isPickup() ? 'ambil_toko' : 'kurir');
            $return->return_date = $return->return_date ?: $now;
            $return->late_hours = $lateHours;
            $return->calculated_late_fee = $calculatedLateFee;
            $return->late_fee_amount = $lateFeeAmount;
            $return->processed_by = $user->id;

            if ($actionType === 'denda' && $lateFeeAmount > 0 && empty($return->late_fee_proof)) {
                $return->late_fee_status = 'menunggu_pembayaran';
                $return->return_status = 'diterima';
                $order->status = 'menunggu_pembayaran_denda';

                // Barang fisik sudah diterima toko, jadi unit harus bisa disewakan
                // lagi. Denda tetap tercatat sebagai piutang (KTP masih ditahan).
                $lockedDamagedUnits = $this->releaseReturnedUnits($order);

                $msg = 'Tagihan denda sebesar Rp ' . number_format($lateFeeAmount, 0, ',', '.') . " untuk pesanan #{$order->order_number} berhasil diterbitkan dan unit barang telah dikembalikan ke status tersedia."
                    . ($lockedDamagedUnits > 0 ? " Catatan: {$lockedDamagedUnits} unit tetap dikunci berstatus Rusak/Maintenance." : '');
            } else {
                // Cegah penyelesaian pesanan bila masih ada Kasus Kerusakan yang aktif/belum lunas
                if ($this->hasUnresolvedDamageCases($order)) {
                    DB::rollBack();

                    return redirect()->route('admin.returns.index')->with(
                        'error',
                        "Pesanan #{$order->order_number} tidak dapat diselesaikan karena masih memiliki Kasus Kerusakan yang belum diselesaikan/dilunasi. Selesaikan atau verifikasi kompensasi di menu Kasus Kerusakan terlebih dahulu."
                    );
                }

                // Denda dianggap lunas hanya bila admin secara eksplisit menyelesaikan
                // pengembalian dengan nominal denda (mis. dibayar tunai di toko).
                $return->late_fee_status = $lateFeeAmount > 0 ? 'lunas' : 'tidak_ada';
                $return->return_status = 'selesai';
                $order->status = 'selesai';

                // Kembalikan status unit fisik yang disewa menjadi 'tersedia' (unit rusak/maintenance tetap dikunci)
                $lockedDamagedUnits = $this->finalizeReturn($order, $return, $now);

                if ($lateFeeAmount > 0) {
                    // Denda dibayar tunai di kasir: catat juga ke pembukuan payments
                    // agar uang denda masuk arus kas resmi toko.
                    $this->recordLateFeePayment($order, $return, null, $user);
                }

                $msg = $lockedDamagedUnits > 0
                    ? "Pengembalian pesanan #{$order->order_number} selesai diproses. Catatan: {$lockedDamagedUnits} unit tetap dikunci berstatus Rusak/Maintenance."
                    : "Pengembalian pesanan #{$order->order_number} selesai diproses dan status unit telah diperbarui.";
            }

            $return->save();
            $order->save();

            // Catat jejak audit pengembalian / denda
            ActivityLog::create([
                'client_id'   => $order->client_id,
                'user_id'     => $user->id,
                'action'      => ($actionType === 'denda' && $lateFeeAmount > 0 && empty($return->late_fee_proof)) ? 'late_fine_issued' : 'return_completed',
                'module'      => 'returns',
                'description' => ($actionType === 'denda' && $lateFeeAmount > 0 && empty($return->late_fee_proof))
                    ? sprintf('Tagihan denda keterlambatan sebesar Rp %s (%d jam terlambat) diterbitkan untuk pesanan #%s oleh %s.', number_format($lateFeeAmount, 0, ',', '.'), $lateHours, $order->order_number, $user->name ?? 'Admin')
                    : (($lockedDamagedUnits ?? 0) > 0
                        ? sprintf('Pengembalian pesanan #%s selesai diverifikasi (%d unit tetap berstatus Rusak/Maintenance).', $order->order_number, $lockedDamagedUnits)
                        : sprintf('Pengembalian pesanan #%s selesai diverifikasi dan unit barang kembali berstatus tersedia.', $order->order_number)),
                'ip_address'  => $request->ip(),
                'user_agent'  => $request->userAgent(),
            ]);

            DB::commit();

            if (class_exists(\App\Events\ReturnAccepted::class)) {
                event(new \App\Events\ReturnAccepted($order));
            }

            \App\Jobs\AutoCompleteOrderJob::dispatch($order->id)->delay(now()->addHours(24));

            if ($actionType === 'denda' && $lateFeeAmount > 0 && class_exists(\App\Events\FineIssued::class)) {
                event(new \App\Events\FineIssued($order, $lateFeeAmount));
            }

            return redirect()->route('admin.returns.index')->with('success', $msg);
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('Gagal memproses pengembalian pesanan', [
                'order_id' => $order->id,
                'error' => $e->getMessage(),
            ]);

            return back()->with('error', 'Terjadi kesalahan sistem saat menyimpan data pengembalian.');
        }
    }

    /**
     * Verifikasi bukti pembayaran denda keterlambatan.
     *
     * Endpoint ini memisahkan keputusan admin (terima/tolak) dari proses
     * penyelesaian pengembalian, sehingga bukti apa pun tidak otomatis lunas.
     */
    public function verifyLateFee(Request $request, Order $order)
    {
        $user = Auth::user();
        if (! $user) {
            $user = User::whereNotNull('client_id')->first();
        }
        $client = $user?->client;

        if (! $client || $order->client_id !== $client->id) {
            abort(403, 'Anda tidak berhak mengakses pesanan ini.');
        }

        $validated = $request->validate([
            'decision' => ['required', 'in:terima,tolak'],
            'rejection_reason' => ['nullable', 'required_if:decision,tolak', 'string', 'max:500'],
        ], [
            'decision.required' => 'Pilih keputusan verifikasi bukti denda.',
            'decision.in' => 'Keputusan verifikasi tidak valid.',
            'rejection_reason.required_if' => 'Alasan penolakan wajib diisi agar pelanggan tahu apa yang harus diperbaiki.',
            'rejection_reason.max' => 'Alasan penolakan maksimal 500 karakter.',
        ]);

        $order->loadMissing([
            'orderItems.product',
            'orderItems.orderItemUnits.equipmentUnit',
            'returnModel',
            'damageCases',
            'identityGuarantee',
        ]);

        $return = $order->returnModel;

        if (! $return || empty($return->late_fee_proof)) {
            return redirect()->route('admin.returns.index')->with('error', 'Tidak ada bukti pembayaran denda yang perlu diverifikasi untuk pesanan ini.');
        }

        if ($return->late_fee_status === 'lunas') {
            return redirect()->route('admin.returns.index')->with('error', 'Bukti pembayaran denda pesanan ini sudah diverifikasi dan berstatus lunas.');
        }

        $now = Carbon::now();

        if ($validated['decision'] === 'tolak') {
            DB::beginTransaction();
            try {
                $return->late_fee_status = 'ditolak';
                $return->late_fee_verified_by = $user->id;
                $return->late_fee_verified_at = $now;
                $return->late_fee_rejection_reason = $validated['rejection_reason'];
                $return->save();

                // Tagihan tetap terbuka agar pelanggan bisa mengunggah bukti baru.
                $order->status = 'menunggu_pembayaran_denda';
                $order->save();

                ActivityLog::create([
                    'client_id'   => $order->client_id,
                    'user_id'     => $user->id,
                    'action'      => 'late_fee_rejected',
                    'module'      => 'returns',
                    'description' => sprintf(
                        'Admin %s menolak bukti pembayaran denda pesanan #%s. Alasan: %s',
                        $user->name ?? '-',
                        $order->order_number,
                        $validated['rejection_reason']
                    ),
                    'ip_address'  => $request->ip(),
                    'user_agent'  => $request->userAgent(),
                ]);

                DB::commit();

                if (class_exists(\App\Events\FineIssued::class)) {
                    event(new \App\Events\FineIssued($order, (float) $return->late_fee_amount));
                }

                return redirect()->route('admin.returns.index')->with(
                    'success',
                    "Bukti pembayaran denda pesanan #{$order->order_number} ditolak. Pelanggan perlu mengunggah ulang bukti pembayaran."
                );
            } catch (\Exception $e) {
                DB::rollBack();
                Log::error('Gagal menolak bukti denda', [
                    'order_id' => $order->id,
                    'error' => $e->getMessage(),
                ]);

                return back()->with('error', 'Terjadi kesalahan sistem saat menolak bukti pembayaran denda.');
            }
        }

        if ($this->hasUnresolvedDamageCases($order)) {
            return redirect()->route('admin.returns.index')->with(
                'error',
                "Pesanan #{$order->order_number} tidak dapat diselesaikan karena masih memiliki Kasus Kerusakan yang belum diselesaikan/dilunasi. Selesaikan atau verifikasi kompensasi di menu Kasus Kerusakan terlebih dahulu."
            );
        }

        DB::beginTransaction();
        try {
            $return->late_fee_status = 'lunas';
            $return->late_fee_verified_by = $user->id;
            $return->late_fee_verified_at = $now;
            $return->late_fee_rejection_reason = null;
            $return->return_status = 'selesai';

            $lockedDamagedUnits = $this->finalizeReturn($order, $return, $now);

            // Catat denda yang dibayar via bukti transfer ke tabel payments.
            $this->recordLateFeePayment($order, $return, $return->late_fee_proof, $user);

            $order->status = 'selesai';
            $order->save();
            $return->save();

            ActivityLog::create([
                'client_id'   => $order->client_id,
                'user_id'     => $user->id,
                'action'      => 'late_fee_verified',
                'module'      => 'returns',
                'description' => sprintf(
                    'Admin %s menerima bukti pembayaran denda pesanan #%s sebesar Rp %s dan menyelesaikan pengembalian.',
                    $user->name ?? '-',
                    $order->order_number,
                    number_format((float) $return->late_fee_amount, 0, ',', '.')
                ),
                'ip_address'  => $request->ip(),
                'user_agent'  => $request->userAgent(),
            ]);

            DB::commit();

            if (class_exists(\App\Events\ReturnAccepted::class)) {
                event(new \App\Events\ReturnAccepted($order));
            }

            $msg = $lockedDamagedUnits > 0
                ? "Bukti denda pesanan #{$order->order_number} diterima. Pengembalian selesai, {$lockedDamagedUnits} unit tetap dikunci berstatus Rusak/Maintenance."
                : "Bukti denda pesanan #{$order->order_number} diterima dan pengembalian telah diselesaikan.";

            return redirect()->route('admin.returns.index')->with('success', $msg);
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('Gagal memverifikasi bukti denda', [
                'order_id' => $order->id,
                'error' => $e->getMessage(),
            ]);

            return back()->with('error', 'Terjadi kesalahan sistem saat memverifikasi bukti pembayaran denda.');
        }
    }

    /**
     * Apakah pesanan masih punya kasus kerusakan yang belum selesai/lunas?
     */
    private function hasUnresolvedDamageCases(Order $order): bool
    {
        return $order->damageCases->contains(function ($damageCase) {
            $caseStatus = strtolower(trim(str_replace(['-', ' '], '_', $damageCase->case_status ?? 'terbuka')));
            $paymentStatus = strtolower(trim(str_replace(['-', ' '], '_', $damageCase->payment_status ?? 'belum_dibayar')));

            if ($caseStatus === 'dibatalkan') {
                return false;
            }

            if (in_array($caseStatus, ['selesai', 'lunas'], true) || $paymentStatus === 'lunas') {
                return false;
            }

            return true;
        });
    }

    /**
     * Catat pembayaran denda keterlambatan ke tabel payments.
     *
     * Denda tunai tidak punya metode transfer maupun file bukti, jadi kedua
     * kolom itu dibiarkan null. Aman dipanggil berulang (idempoten per order).
     */
    private function recordLateFeePayment(Order $order, ReturnModel $return, ?string $proofPath, User $user): ?Payment
    {
        $amount = (float) ($return->late_fee_amount ?? 0);

        if ($amount <= 0) {
            return null;
        }

        $now = Carbon::now();

        $payment = Payment::firstOrNew([
            'order_id'     => $order->id,
            'payment_type' => 'late_fee',
        ]);

        $payment->client_payment_method_id = null;
        $payment->amount = $amount;
        $payment->payment_proof = $proofPath;
        $payment->status = 'terverifikasi';
        $payment->notes = $proofPath
            ? "Denda keterlambatan pesanan #{$order->order_number} (bukti transfer diverifikasi admin)"
            : "Denda keterlambatan tunai pesanan #{$order->order_number} (diterima kasir)";
        $payment->verified_by = $user->id;
        $payment->paid_at = $payment->paid_at ?? $now;
        $payment->verified_at = $now;
        $payment->save();

        return $payment;
    }

    /**
     * Lepas unit fisik yang sudah kembali ke toko agar bisa disewakan lagi.
     *
     * Unit rusak/maintenance tetap dikunci. Unit yang masih dipakai order lain
     * yang aktif juga tidak dilepas. Aman dipanggil berulang (idempoten).
     *
     * @return int Jumlah unit yang tetap dikunci karena rusak/maintenance.
     */
    private function releaseReturnedUnits(Order $order): int
    {
        $lockedDamagedUnits = 0;

        foreach ($order->orderItems as $item) {
            foreach ($item->orderItemUnits as $oiu) {
                $unit = $oiu->equipmentUnit;
                if (! $unit) {
                    continue;
                }

                if (in_array($unit->status, ['rusak', 'damaged', 'maintenance'], true)) {
                    $lockedDamagedUnits++;

                    continue;
                }

                $usedByOtherOrder = $unit->orderItemUnits()
                    ->whereHas('orderItem.order', function ($query) use ($order) {
                        $query->where('id', '!=', $order->id)
                            ->whereNotIn('status', ['batal', 'dibatalkan', 'ditolak', 'selesai']);
                    })->exists();

                if ($usedByOtherOrder) {
                    continue;
                }

                $unit->update(['status' => 'tersedia']);
            }
        }

        return $lockedDamagedUnits;
    }

    /**
     * Lepas unit fisik yang kembali & kembalikan jaminan KTP fisik.
     *
     * @return int Jumlah unit yang tetap dikunci karena rusak/maintenance.
     */
    private function finalizeReturn(Order $order, ReturnModel $return, Carbon $now): int
    {
        $lockedDamagedUnits = $this->releaseReturnedUnits($order);

        if ($order->identityGuarantee && $order->identityGuarantee->status === 'dititipkan') {
            $order->identityGuarantee->update([
                'status' => 'dikembalikan',
                'returned_at' => $now,
            ]);
        }

        return $lockedDamagedUnits;
    }
}

