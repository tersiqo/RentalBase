<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;

class Order extends Model
{
    public const SHIPPING_KURIR = 'kurir';

    public const SHIPPING_AMBIL_TOKO = 'ambil_toko';

    protected $guarded = [];

    protected $casts = [
        'rental_start_date' => 'datetime',
        'rental_end_date' => 'datetime',
        'total_amount' => 'decimal:2',
    ];

    protected static function booted()
    {
        static::saved(function ($order) {
            if ($order->client_id) {
                \Illuminate\Support\Facades\Cache::forget('admin_dashboard_counts_' . $order->client_id);
            }
        });

        static::deleted(function ($order) {
            if ($order->client_id) {
                \Illuminate\Support\Facades\Cache::forget('admin_dashboard_counts_' . $order->client_id);
            }
        });
    }

    public function isPickup(): bool
    {
        $method = strtolower(trim($this->shipping_method ?? ''));
        $address = strtolower(trim($this->shipping_address ?? ''));

        return in_array($method, [self::SHIPPING_AMBIL_TOKO, 'pickup', 'ambil_sendiri', 'self_pickup', 'ambil-sendiri'])
            || str_contains($address, 'ambil langsung di toko')
            || str_contains($address, 'ambil di toko')
            || str_contains($address, 'pickup');
    }

    public function client()
    {
        return $this->belongsTo(Client::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function orderItems()
    {
        return $this->hasMany(OrderItem::class);
    }

    public function items()
    {
        return $this->orderItems();
    }

    public function payments()
    {
        return $this->hasMany(Payment::class);
    }

    public function latestPayment()
    {
        // Hanya pembayaran sewa; denda & kompensasi punya baris payments sendiri
        // agar kartu pembayaran pesanan tidak tertukar.
        return $this->hasOne(Payment::class)
            ->where('payment_type', 'rental')
            ->latestOfMany();
    }

    public function identityGuarantee()
    {
        return $this->hasOne(IdentityGuarantee::class);
    }

    public function shipment()
    {
        return $this->hasOne(Shipment::class);
    }

    public function returnModel()
    {
        return $this->hasOne(ReturnModel::class);
    }

    public function returns()
    {
        return $this->hasMany(ReturnModel::class);
    }

    public function damageReports()
    {
        return $this->hasMany(DamageReport::class);
    }

    public function damageCases()
    {
        return $this->hasManyThrough(DamageCase::class, DamageReport::class);
    }

    public function getStatusLabelAttribute(): string
    {
        $status = strtolower(trim(str_replace(['-', ' '], '_', $this->status ?? '')));

        return match ($status) {
            'menunggu_konfirmasi', 'menunggu_verifikasi_identitas' => 'Menunggu Konfirmasi',
            'menunggu_pembayaran', 'belum_dibayar' => 'Menunggu Pembayaran',
            'menunggu_verifikasi', 'verifikasi' => 'Menunggu Verifikasi',
            'siap_kirim' => 'Siap Kirim',
            'diproses', 'dikonfirmasi' => 'Diproses',
            'dikirim' => 'Dikirim',
            'sedang_disewa' => 'Sedang Disewa',
            'dikembalikan' => 'Dikembalikan',
            'selesai' => 'Selesai',
            'batal', 'dibatalkan', 'ditolak' => 'Batal',
            default => ucwords(str_replace('_', ' ', $this->status ?? 'Menunggu')),
        };
    }

    public function getStatusBadgeAttribute(): string
    {
        return $this->status_label;
    }

    public function getStatusColorAttribute(): string
    {
        $status = strtolower(trim(str_replace(['-', ' '], '_', $this->status ?? '')));

        return match ($status) {
            'menunggu_konfirmasi' => 'bg-orange-50 text-orange-700',
            'menunggu_pembayaran', 'belum_dibayar' => 'bg-amber-50 text-amber-700',
            'menunggu_verifikasi', 'verifikasi' => 'bg-yellow-50 text-yellow-800',
            'siap_kirim' => 'bg-indigo-50 text-indigo-700',
            'diproses', 'dikonfirmasi' => 'bg-indigo-50 text-indigo-700',
            'dikirim' => 'bg-purple-50 text-purple-700',
            'sedang_disewa' => 'bg-blue-50 text-blue-700',
            'dikembalikan' => 'bg-cyan-50 text-cyan-700',
            'menunggu_pembayaran_denda' => 'bg-amber-50 text-amber-800',
            'selesai' => 'bg-emerald-50 text-emerald-700',
            'batal', 'dibatalkan', 'ditolak' => 'bg-rose-50 text-rose-700',
            default => 'bg-gray-100 text-gray-700',
        };
    }

    public function getStatusBadgeColorAttribute(): string
    {
        return $this->status_color;
    }

    public function getStatusDotColorAttribute(): string
    {
        $status = strtolower(trim(str_replace(['-', ' '], '_', $this->status ?? '')));

        return match ($status) {
            'menunggu_konfirmasi' => 'bg-orange-500',
            'menunggu_pembayaran', 'belum_dibayar' => 'bg-amber-500',
            'menunggu_verifikasi', 'verifikasi' => 'bg-yellow-500',
            'siap_kirim', 'diproses', 'dikonfirmasi' => 'bg-indigo-500',
            'dikirim' => 'bg-purple-500',
            'sedang_disewa' => 'bg-blue-500',
            'dikembalikan' => 'bg-cyan-500',
            'menunggu_pembayaran_denda' => 'bg-amber-500',
            'selesai' => 'bg-emerald-500',
            'batal', 'dibatalkan', 'ditolak' => 'bg-gray-400',
            default => 'bg-gray-400',
        };
    }

    public function getDateRangeAttribute(): string
    {
        if ($this->rental_start_date && $this->rental_end_date) {
            if ($this->rental_start_date->isSameDay($this->rental_end_date)) {
                return $this->rental_start_date->translatedFormat('d M Y');
            }

            if ($this->rental_start_date->isSameMonth($this->rental_end_date) && $this->rental_start_date->isSameYear($this->rental_end_date)) {
                return $this->rental_start_date->translatedFormat('d').' - '.$this->rental_end_date->translatedFormat('d M Y');
            }

            return $this->rental_start_date->translatedFormat('d M').' - '.$this->rental_end_date->translatedFormat('d M Y');
        }

        return $this->created_at ? $this->created_at->translatedFormat('d M Y') : '-';
    }

    public function getFormattedTotalAttribute(): string
    {
        return 'Rp '.number_format((float) ($this->total_amount ?? 0), 0, ',', '.');
    }

    public function getPrimaryImageAttribute(): string
    {
        $firstItem = $this->orderItems->first();
        $image = $firstItem?->product?->main_image;

        if ($image) {
            return storage_url($image);
        }

        return 'https://images.unsplash.com/photo-1516035069371-29a1b244cc32?auto=format&fit=crop&q=80&w=200';
    }

    public function getItemsCountAttribute(): int
    {
        $count = $this->orderItems->sum('quantity');

        return $count > 0 ? (int) $count : max(1, $this->orderItems->count());
    }

    public function getStepIndexAttribute(): int
    {
        $status = strtolower(trim(str_replace(['-', ' '], '_', $this->status ?? '')));

        return match ($status) {
            'menunggu_konfirmasi', 'menunggu_pembayaran', 'belum_dibayar' => 1,
            'menunggu_verifikasi', 'verifikasi' => 2,
            'siap_kirim', 'diproses', 'dikonfirmasi', 'dikirim' => 3,
            'sedang_disewa' => 4,
            'dikembalikan', 'menunggu_pembayaran_denda' => 4,
            'selesai' => 5,
            'batal', 'dibatalkan', 'ditolak' => 1,
            default => 0,
        };
    }

    public function getStatusNoteAttribute(): string
    {
        $status = strtolower(trim(str_replace(['-', ' '], '_', $this->status ?? '')));

        if ($status === 'menunggu_pembayaran_denda') {
            $feeAmount = (float) ($this->returnModel?->late_fee_amount ?? 0);
            if ($this->returnModel?->late_fee_status === 'menunggu_verifikasi') {
                return 'Bukti pembayaran denda telah dikirim. Toko sedang memverifikasi pembayaran denda Anda.';
            }

            if ($this->returnModel?->late_fee_status === 'ditolak') {
                $reason = trim((string) $this->returnModel?->late_fee_rejection_reason);

                return 'Bukti pembayaran denda Anda ditolak.'
                    .($reason !== '' ? ' Alasan: '.$reason : '')
                    .' Silakan unggah ulang bukti transfer denda sebesar Rp '.number_format($feeAmount, 0, ',', '.').'.';
            }

            return 'Pesanan memiliki tagihan denda keterlambatan pengembalian sebesar Rp ' . number_format($feeAmount, 0, ',', '.') . '. Silakan lakukan pembayaran dan unggah bukti transfer agar pesanan dapat diselesaikan.';
        }

        return match ($status) {
            'menunggu_konfirmasi' => 'Pesanan berhasil dibuat. Silakan selesaikan pembayaran dan unggah bukti transfer di bawah ini agar pesanan dapat diproses toko.',
            'menunggu_pembayaran', 'belum_dibayar' => 'Pesanan berhasil dibuat. Silakan selesaikan pembayaran dan unggah bukti transfer di bawah ini agar pesanan dapat diproses toko.',
            'menunggu_verifikasi', 'verifikasi' => 'Bukti pembayaran telah diunggah. Toko sedang memverifikasi jaminan identitas dan pembayaran Anda.',
            'siap_kirim', 'diproses', 'dikonfirmasi' => 'Pembayaran terverifikasi! Toko sedang mempersiapkan unit barang pesanan Anda.',
            'dikirim' => 'Pesanan dalam perjalanan pengiriman. Tekan tombol “Terima Barang” setelah paket sampai di tujuan.',
            'sedang_disewa' => 'Masa sewa sedang berjalan. Harap gunakan barang dengan baik dan kembalikan tepat waktu sebelum masa sewa berakhir.',
            'dikembalikan' => 'Barang telah dikembalikan dan sedang diperiksa oleh toko rental.',
            'selesai' => 'Terima kasih telah menyewa di toko kami! Pesanan ini telah selesai sepenuhnya.',
            'batal', 'dibatalkan', 'ditolak' => 'Pesanan ini telah dibatalkan / ditolak.',
            default => 'Status pesanan Anda sedang diproses oleh sistem.',
        };
    }

    public function getCanPayLateFeeAttribute(): bool
    {
        $status = strtolower(trim(str_replace(['-', ' '], '_', $this->status ?? '')));

        if ($status !== 'menunggu_pembayaran_denda') {
            return false;
        }

        return $this->returnModel && in_array($this->returnModel->late_fee_status, ['menunggu_pembayaran', 'ditolak']);
    }

    public function getCanCancelAttribute(): bool
    {
        $status = strtolower(trim(str_replace(['-', ' '], '_', $this->status ?? '')));

        if (in_array($status, ['menunggu_pembayaran', 'belum_dibayar'])) {
            return true;
        }

        if ($status === 'menunggu_konfirmasi') {
            $hasVerifiedPayment = $this->payments()->where('status', 'terverifikasi')->exists();
            return ! $hasVerifiedPayment;
        }

        return false;
    }

    public function getCanReturnAttribute(): bool
    {
        $status = strtolower(trim(str_replace(['-', ' '], '_', $this->status ?? '')));

        if (! in_array($status, ['sedang_disewa', 'siap_kembali'])) {
            return false;
        }

        return ! ($this->returnModel && in_array($this->returnModel->return_status, ['diajukan', 'diproses', 'dalam_pengembalian', 'diterima', 'selesai']));
    }

    public function getCanReceiveAttribute(): bool
    {
        $status = strtolower(trim(str_replace(['-', ' '], '_', $this->status ?? '')));

        return $status === 'dikirim';
    }

    public function getCanUploadPaymentAttribute(): bool
    {
        $status = strtolower(trim(str_replace(['-', ' '], '_', $this->status ?? '')));

        if (! in_array($status, ['menunggu_pembayaran', 'belum_dibayar', 'menunggu_konfirmasi'])) {
            return false;
        }

        // Jangan izinkan upload jika sudah ada pembayaran yang berstatus terverifikasi, menunggu_konfirmasi, atau menunggu_verifikasi
        $hasVerifiedOrPending = $this->payments()
            ->whereIn('status', ['terverifikasi', 'menunggu_konfirmasi', 'menunggu_verifikasi'])
            ->exists();

        return ! $hasVerifiedOrPending;
    }

    public function canUploadPayment(): bool
    {
        return $this->can_upload_payment;
    }

    public function getCanReuploadIdentityAttribute(): bool
    {
        $status = strtolower(trim(str_replace(['-', ' '], '_', $this->status ?? '')));

        if (in_array($status, ['selesai', 'batal', 'dibatalkan', 'ditolak', 'dikirim', 'sedang_disewa'])) {
            return false;
        }

        return $this->identityGuarantee && $this->identityGuarantee->status === 'ditolak';
    }

    /**
     * Menyesuaikan jam mulai sewa & batas waktu pengembalian saat serah terima barang
     * jika proses verifikasi/pembayaran/pengiriman melewati jadwal rencana sewa awal.
     */
    public function syncRentalHoursOnHandover(?\Carbon\CarbonInterface $handoverTime = null): bool
    {
        if (! $this->rental_start_date || ! $this->rental_end_date) {
            return false;
        }

        $effectiveTime = ($handoverTime ? \Illuminate\Support\Carbon::instance($handoverTime) : \Illuminate\Support\Carbon::now())->copy()->second(0);

        // Hanya sinkronkan jika serah terima riil melewati jadwal rencana awal
        if (! $effectiveTime->greaterThan($this->rental_start_date)) {
            return false;
        }

        $durationDays = max(1, (int) ($this->duration_days ?? 1));

        $newStart = $effectiveTime->copy();
        $newEnd = $effectiveTime->copy()->addDays($durationDays);

        $this->update([
            'rental_start_date' => $newStart,
            'rental_end_date' => $newEnd,
        ]);

        return true;
    }

    /**
     * Waktu paling cepat serah terima / pengiriman barang dapat diproses:
     * - Ambil Sendiri di Toko: Hari-H tanggal mulai sewa
     * - Kirim via Kurir: H-1 sebelum tanggal mulai sewa
     */
    public function earliestHandoverDate(): \Illuminate\Support\Carbon
    {
        if ($this->isPickup()) {
            return $this->rental_start_date
                ? $this->rental_start_date->copy()->startOfDay()
                : \Illuminate\Support\Carbon::now()->startOfDay();
        }

        return $this->rental_start_date
            ? $this->rental_start_date->copy()->subDay()->startOfDay()
            : \Illuminate\Support\Carbon::now()->startOfDay();
    }

    /**
     * Mengecek apakah pesanan sudah boleh diserahkan atau dikirim.
     */
    public function canProcessHandover(?\Carbon\CarbonInterface $now = null): bool
    {
        $current = $now ? \Illuminate\Support\Carbon::instance($now) : \Illuminate\Support\Carbon::now();

        return $current->gte($this->earliestHandoverDate());
    }

    /**
     * Alasan informatif jika serah terima belum dapat diproses karena mendahului jadwal.
     */
    public function getHandoverBlockedReasonAttribute(): ?string
    {
        if ($this->canProcessHandover()) {
            return null;
        }

        $startDateFormatted = $this->rental_start_date ? $this->rental_start_date->translatedFormat('d M Y') : '-';

        if ($this->isPickup()) {
            return sprintf(
                'Penyerahan di toko baru dibuka pada Hari-H (%s).',
                $startDateFormatted
            );
        }

        return sprintf(
            'Pengiriman kurir baru dibuka mulai H-1 (%s) untuk jadwal mulai sewa %s.',
            $this->earliestHandoverDate()->translatedFormat('d M Y'),
            $startDateFormatted
        );
    }
}
