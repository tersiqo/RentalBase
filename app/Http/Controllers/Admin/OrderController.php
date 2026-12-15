<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\ClientPaymentMethod;
use App\Models\EquipmentUnit;
use App\Models\IdentityGuarantee;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Models\Product;
use App\Models\User;
use App\Services\KtpWatermarkService;
use App\Services\StorageHelper;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class OrderController extends Controller
{
    public function index(Request $request)
    {
        // Ambil identitas toko yang sedang login
        // (pola ini sama persis dengan ShipmentController dan ReturnController)
        $user = Auth::user();

        if (! $user) {
            $user = \App\Models\User::whereNotNull('client_id')->first();
        }

        $client = $user?->client;

        if (! $client) {
            abort(403, 'Akun tidak terhubung ke toko.');
        }

        $clientId = $client->id;

        // Baca parameter filter dari URL
        // Contoh: /admin/orders?search=budi&status=dikirim&from=2026-10-01
        $search = $request->input('search');
        $status = $request->input('status');
        $from   = $request->input('from');
        $to     = $request->input('to');

        // Bangun query secara bertahap
        $orders = Order::with(['user', 'orderItems.product', 'identityGuarantee', 'latestPayment'])

            // WAJIB ADA: batasi hanya pesanan milik toko ini
            ->where('client_id', $clientId)

            // Filter pencarian: nama/no. HP customer ATAU kode order
            ->when($search, function ($query, $search) {
                $needle = '%' . strtolower(trim($search)) . '%';
                $query->where(function ($q) use ($needle) {
                    $q->whereHas('user', function ($userQuery) use ($needle) {
                        $userQuery->whereRaw('LOWER(name) LIKE ?', [$needle])
                            ->orWhereRaw('LOWER(COALESCE(phone, \'\')) LIKE ?', [$needle]);
                    })
                    ->orWhereRaw('LOWER(order_number) LIKE ?', [$needle]);
                });
            })

            // Filter berdasarkan status
            ->when($status, function ($query, $status) {
                if ($status === 'siap_kirim') {
                    $query->whereIn('status', ['siap_kirim', 'diproses']);
                } elseif ($status === 'batal') {
                    $query->whereIn('status', ['batal', 'dibatalkan', 'ditolak']);
                } else {
                    $query->where('status', $status);
                }
            })

            // Filter tanggal awal
            ->when($from, function ($query, $from) {
                $query->whereDate('created_at', '>=', $from);
            })

            // Filter tanggal akhir
            ->when($to, function ($query, $to) {
                $query->whereDate('created_at', '<=', $to);
            })

            // Pesanan terbaru paling atas
            ->latest()

            // Tampilkan 15 pesanan per halaman
            ->paginate(15)

            // Filter tetap terbawa saat berpindah halaman
            ->withQueryString();

        // Daftar status untuk dropdown filter di halaman
        $statusOptions = [
            'menunggu_konfirmasi' => 'Menunggu Konfirmasi KTP',
            'menunggu_pembayaran' => 'Menunggu Pembayaran',
            'menunggu_verifikasi' => 'Menunggu Verifikasi Pembayaran',
            'siap_kirim'          => 'Siap Dikirim',
            'dikirim'             => 'Dikirim',
            'sedang_disewa'       => 'Sedang Disewa',
            'selesai'             => 'Selesai',
            'batal'               => 'Batal / Ditolak',
        ];

        $manualModalData = self::getManualOrderModalData($clientId);

        return view('admin.orders.index', array_merge(
            compact('orders', 'statusOptions', 'client'),
            $manualModalData
        ));
    }

    /**
     * Halaman detail pesanan.
     * Menampilkan semua informasi pesanan secara lengkap untuk admin.
     */
    public function show(Order $order)
    {
        // Pastikan order milik toko yang sedang login
        $user = Auth::user();
        if (! $user) {
            $user = \App\Models\User::whereNotNull('client_id')->first();
        }
        $client = $user?->client;

        if (! $client || $order->client_id !== $client->id) {
            abort(403, 'Kamu tidak memiliki akses ke pesanan ini.');
        }

        // Eager load semua relasi yang dibutuhkan halaman detail
        $order->load([
            'user',
            'orderItems.product',
            'orderItems.orderItemUnits.equipmentUnit',
            'payments',
            'latestPayment',
            'identityGuarantee',
            'shipment',
        ]);

        // Ambil daftar unit fisik milik toko ini yang layak sewa (status & kondisi baik)
        // dan lolos pengecekan ketersediaan kalender untuk periode pesanan ini
        $availableUnits = EquipmentUnit::where('client_id', $client->id)
            ->allocatable()
            ->with('product')
            ->get()
            ->filter(function ($u) use ($order) {
                return $u->isAvailableForPeriod($order->rental_start_date, $order->rental_end_date, $order->id);
            })
            ->values();

        // Helper: ambil URL file dari storage (Supabase S3 atau fallback lokal)
        $getFileUrl = function (?string $path): ?string {
            return storage_url($path);
        };

        // URL preview foto identitas (KTP dan selfie)
        $ktpUrl    = $getFileUrl($order->identityGuarantee?->identity_document_image ?? $order->identityGuarantee?->ktp_photo);
        $selfieUrl = $getFileUrl($order->identityGuarantee?->face_image ?? $order->identityGuarantee?->selfie_photo);

        // URL preview bukti pembayaran (dari payment terakhir) & bukti refund
        $paymentProofUrl = $getFileUrl($order->latestPayment?->payment_proof ?? $order->latestPayment?->proof_of_payment);
        $refundProofUrl  = $getFileUrl($order->refund_proof);

        // Rekening tujuan pembayaran (tanpa mengubah relasi model Payment)
        $paymentMethod = $order->latestPayment?->client_payment_method_id
            ? \App\Models\ClientPaymentMethod::find($order->latestPayment->client_payment_method_id)
            : null;

        $isManualCashOrder = $order->payments->where('payment_type', 'rental')->isEmpty()
            && in_array($order->status, ['siap_kirim', 'diproses', 'dikonfirmasi', 'dikirim', 'sedang_disewa', 'dikembalikan', 'menunggu_pembayaran_denda', 'selesai'], true)
            && ActivityLog::where('client_id', $order->client_id)
                ->where('action', 'manual_order_created')
                ->where('description', 'like', '%#' . $order->order_number . '%')
                ->exists();

        return view('admin.orders.show', compact(
            'order',
            'availableUnits',
            'ktpUrl',
            'selfieUrl',
            'paymentProofUrl',
            'refundProofUrl',
            'paymentMethod',
            'isManualCashOrder',
        ));
    }
    /**
     * Admin menerima/mengkonfirmasi pesanan:
     * - Jika status menunggu_konfirmasi: verifikasi jaminan KTP & ubah status ke menunggu_pembayaran
     * - Jika status menunggu_pembayaran / menunggu_verifikasi: verifikasi bukti bayar & ubah status ke siap_kirim
     */
    public function confirm(Request $request, Order $order)
    {
        $user = Auth::user();
        if (! $user) {
            $user = \App\Models\User::whereNotNull('client_id')->first();
        }
        $client = $user?->client;

        if (! $client || $order->client_id !== $client->id) {
            abort(403, 'Kamu tidak memiliki akses ke pesanan ini.');
        }

        return DB::transaction(function () use ($request, $order, $user) {
            $lockedOrder = Order::where('id', $order->id)->lockForUpdate()->firstOrFail();

            // Hanya boleh konfirmasi jika statusnya masih dalam proses pra-pengiriman
            if (! in_array($lockedOrder->status, ['menunggu_konfirmasi', 'menunggu_verifikasi', 'verifikasi', 'menunggu_pembayaran'])) {
                return redirect()->back()
                    ->with('error', 'Pesanan ini tidak bisa dikonfirmasi karena statusnya sudah berubah.');
            }

            $directReady = $request->boolean('direct_ready');
            $hasValidPayment = $lockedOrder->payments()
                ->where('status', '!=', 'ditolak')
                ->whereNotNull('payment_proof')
                ->where('payment_proof', '!=', '')
                ->exists();

            // Tolak transisi ke siap_kirim jika belum ada bukti pembayaran yang valid
            if (! $hasValidPayment && ($directReady || $lockedOrder->status !== 'menunggu_konfirmasi')) {
                return redirect()->back()
                    ->with('error', 'Pesanan belum memiliki bukti pembayaran yang diunggah oleh pelanggan.');
            }

            // 1. Verifikasi jaminan identitas KTP jika ada dan belum diverifikasi
            if ($lockedOrder->identityGuarantee && $lockedOrder->identityGuarantee->status !== 'diverifikasi') {
                $lockedOrder->identityGuarantee()->lockForUpdate()->first()?->update([
                    'status' => 'diverifikasi',
                    'reviewed_by' => $user?->id,
                ]);

                if (class_exists(\App\Events\IdentityApproved::class)) {
                    event(new \App\Events\IdentityApproved($lockedOrder));
                }
            }

            // 2. Jika pesanan belum memiliki pembayaran dan berstatus menunggu_konfirmasi:
            // Alihkan status ke menunggu_pembayaran
            if (! $hasValidPayment && $lockedOrder->status === 'menunggu_konfirmasi') {
                $lockedOrder->update(['status' => 'menunggu_pembayaran']);

                if (class_exists(\App\Events\OrderConfirmed::class)) {
                    event(new \App\Events\OrderConfirmed($lockedOrder));
                }

                \App\Jobs\CancelUnpaidOrderJob::dispatch($lockedOrder->id)->delay(now()->addHours(2));

                return redirect()->back()
                    ->with('success', 'Identitas pesanan #' . $lockedOrder->order_number . ' disetujui! Pesanan kini berstatus Menunggu Pembayaran dari customer.');
            }

            // 3. 1-CLICK INTEGRATED APPROVAL:
            // Verifikasi bukti transfer pembayaran
            if ($hasValidPayment) {
                $lockedOrder->payments()
                    ->whereIn('status', ['menunggu_konfirmasi', 'pending', 'menunggu_verifikasi'])
                    ->lockForUpdate()
                    ->get()
                    ->each(function ($p) use ($user) {
                        $p->update([
                            'status' => 'terverifikasi',
                            'verified_by' => $user?->id,
                            'verified_at' => now(),
                        ]);
                    });

                if (class_exists(\App\Events\PaymentVerified::class)) {
                    event(new \App\Events\PaymentVerified($lockedOrder));
                }
            }

            // 4. Ubah status pesanan ke siap_kirim
            $lockedOrder->update(['status' => 'siap_kirim']);

            if (class_exists(\App\Events\OrderConfirmed::class)) {
                event(new \App\Events\OrderConfirmed($lockedOrder));
            }

            return redirect()->back()
                ->with('success', 'Pesanan #' . $lockedOrder->order_number . ' berhasil dikonfirmasi! Identitas KTP dan pembayaran telah terverifikasi, pesanan masuk ke antrian siap kirim.');
        });
    }

    /**
     * Admin menolak pesanan.
     * Status berubah dari menunggu_konfirmasi → dibatalkan
     */
    public function reject(Request $request, Order $order)
    {
        $user = Auth::user();
        if (! $user) {
            $user = \App\Models\User::whereNotNull('client_id')->first();
        }
        $client = $user?->client;

        if (! $client || $order->client_id !== $client->id) {
            abort(403, 'Kamu tidak memiliki akses ke pesanan ini.');
        }

        if ($request->has('cancellation_reason') && is_string($request->input('cancellation_reason'))) {
            $request->merge([
                'cancellation_reason' => trim($request->input('cancellation_reason')),
            ]);
        }

        $validated = $request->validate([
            'cancellation_reason' => ['required', 'string', 'min:10', 'max:500'],
        ], [
            'cancellation_reason.required' => 'Alasan penolakan pesanan wajib diisi minimal 10 karakter agar jelas bagi pelanggan.',
            'cancellation_reason.string'   => 'Alasan penolakan pesanan wajib diisi minimal 10 karakter agar jelas bagi pelanggan.',
            'cancellation_reason.min'      => 'Alasan penolakan pesanan wajib diisi minimal 10 karakter agar jelas bagi pelanggan.',
            'cancellation_reason.max'      => 'Alasan penolakan pesanan maksimal 500 karakter.',
        ]);

        $reason = $validated['cancellation_reason'];

        return DB::transaction(function () use ($request, $order, $user, $reason) {
            $lockedOrder = Order::where('id', $order->id)->lockForUpdate()->firstOrFail();
            $previousStatus = $lockedOrder->status;

            // Boleh tolak/batalkan jika masih pra-pengiriman (termasuk siap_kirim / diproses / dikonfirmasi)
            $cancellableStatuses = [
                'menunggu_konfirmasi',
                'menunggu_verifikasi',
                'verifikasi',
                'menunggu_pembayaran',
                'belum_dibayar',
                'siap_kirim',
                'diproses',
                'dikonfirmasi',
            ];

            if (! in_array($previousStatus, $cancellableStatuses, true)) {
                return redirect()->route('admin.orders.index')
                    ->with('error', 'Pesanan ini tidak bisa ditolak karena statusnya sudah berubah.');
            }

            $actionType = $request->input('action_type');
            $isReadyToShip = in_array($previousStatus, ['siap_kirim', 'diproses', 'dikonfirmasi'], true);

            // Jika admin hanya meminta unggah ulang KTP (tidak membatalkan order)
            if ($actionType === 'request_reupload' || $request->boolean('request_reupload')) {
                if ($isReadyToShip) {
                    return redirect()->back()
                        ->with('error', 'Pesanan yang sudah siap kirim tidak dapat diminta unggah ulang KTP.');
                }

                if ($lockedOrder->identityGuarantee) {
                    $lockedOrder->identityGuarantee()->lockForUpdate()->first()?->update([
                        'status' => 'ditolak',
                        'reviewed_by' => $user?->id,
                    ]);
                    if (class_exists(\App\Events\IdentityRejected::class)) {
                        event(new \App\Events\IdentityRejected($lockedOrder));
                    }
                }

                $lockedOrder->update([
                    'status' => 'menunggu_konfirmasi',
                    'cancellation_reason' => $reason,
                ]);

                return redirect()->back()
                    ->with('success', 'Permintaan unggah ulang identitas untuk pesanan #' . $lockedOrder->order_number . ' telah dikirim ke customer.');
            }

            $isIdentityRejection = ($previousStatus === 'menunggu_konfirmasi');
            $hasRefundablePayment = $lockedOrder->payments()
                ->where('status', '!=', 'ditolak')
                ->where(function ($q) {
                    $q->whereIn('status', ['terverifikasi', 'diterima', 'dikonfirmasi', 'sukses', 'lunas', 'berhasil'])
                        ->orWhere(function ($sub) {
                            $sub->whereNotNull('payment_proof')
                                ->where('payment_proof', '!=', '');
                        });
                })
                ->exists();

            if ($isIdentityRejection && $lockedOrder->identityGuarantee) {
                $lockedOrder->identityGuarantee()->lockForUpdate()->first()?->update([
                    'status' => 'ditolak',
                    'reviewed_by' => $user?->id,
                ]);
                if (class_exists(\App\Events\IdentityRejected::class)) {
                    event(new \App\Events\IdentityRejected($lockedOrder));
                }
            } else {
                $pendingPayments = $lockedOrder->payments()
                    ->whereIn('status', ['menunggu_konfirmasi', 'pending', 'menunggu_verifikasi'])
                    ->lockForUpdate()
                    ->get();

                if ($pendingPayments->isNotEmpty()) {
                    $pendingPayments->each(function ($p) use ($user) {
                        $p->update([
                            'status' => 'ditolak',
                            'verified_by' => $user?->id,
                        ]);
                    });
                    if (class_exists(\App\Events\PaymentRejected::class)) {
                        event(new \App\Events\PaymentRejected($lockedOrder));
                    }
                }
            }

            // Lepaskan alokasi unit fisik dan sinkronkan ulang statusnya secara aman
            $lockedOrder->loadMissing('orderItems.orderItemUnits');
            foreach ($lockedOrder->orderItems as $item) {
                foreach ($item->orderItemUnits as $oiu) {
                    $unit = EquipmentUnit::where('id', $oiu->equipment_unit_id)->lockForUpdate()->first();
                    $oiu->delete();
                    if ($unit) {
                        $unit->syncPhysicalStatus();
                    }
                }
            }

            $refundStatus = $hasRefundablePayment ? 'menunggu_refund' : 'tidak_ada';

            $lockedOrder->update([
                'status'              => 'dibatalkan',
                'cancellation_reason' => $reason,
                'refund_status'       => $refundStatus,
            ]);

            $logDescription = sprintf(
                'Pesanan #%s (status sebelumnya: %s) dibatalkan oleh admin (%s). Alasan: %s',
                $lockedOrder->order_number,
                $previousStatus,
                $user?->name ?? 'Admin',
                $reason
            );
            if ($refundStatus === 'menunggu_refund') {
                $logDescription .= ' Status pengembalian dana disetel ke Menunggu Refund.';
            }

            ActivityLog::create([
                'client_id'   => $lockedOrder->client_id,
                'user_id'     => $user?->id,
                'action'      => $isReadyToShip ? 'order_emergency_cancelled' : 'order_rejected',
                'module'      => 'orders',
                'description' => $logDescription,
                'ip_address'  => $request->ip(),
            ]);

            if (class_exists(\App\Events\OrderCancelled::class)) {
                event(new \App\Events\OrderCancelled($lockedOrder));
            }

            return redirect()->route('admin.orders.index')
                ->with('success', $isReadyToShip
                    ? 'Pesanan #' . $lockedOrder->order_number . ' berhasil dibatalkan secara darurat.'
                    : 'Pesanan #' . $lockedOrder->order_number . ' telah ditolak.');
        });
    }

    /**
     * Alokasi unit fisik ke item pesanan dengan transaksi atomik dan pessimistic locking.
     */
    public function allocate(Request $request, Order $order)
    {
        $user = Auth::user();
        if (! $user) {
            $user = \App\Models\User::whereNotNull('client_id')->first();
        }
        $client = $user?->client;

        if (! $client || $order->client_id !== $client->id) {
            abort(403, 'Kamu tidak memiliki akses ke pesanan ini.');
        }

        $request->validate([
            'order_item_id' => 'required|exists:order_items,id',
            'equipment_unit_id' => 'required|exists:equipment_units,id',
        ]);

        return DB::transaction(function () use ($request, $order, $client) {
            $lockedOrder = Order::where('client_id', $client->id)->lockForUpdate()->findOrFail($order->id);
            $unit = EquipmentUnit::where('client_id', $client->id)->lockForUpdate()->findOrFail($request->equipment_unit_id);

            $orderItem = $lockedOrder->orderItems()->findOrFail($request->order_item_id);

            if ($unit->product_id !== $orderItem->product_id) {
                return redirect()->back()->with('error', 'Unit fisik tidak cocok dengan produk pesanan.');
            }

            // Cek jika sudah dialokasikan ke item ini
            $alreadyAllocatedToThis = \App\Models\OrderItemUnit::where('order_item_id', $orderItem->id)
                ->where('equipment_unit_id', $unit->id)
                ->exists();

            if ($alreadyAllocatedToThis) {
                return redirect()->back()->with('error', 'Unit fisik ini sudah dialokasikan ke item ini.');
            }

            // Cek kuota item
            if ($orderItem->orderItemUnits()->count() >= $orderItem->quantity) {
                return redirect()->back()->with('error', 'Kebutuhan unit untuk item ini sudah terpenuhi.');
            }

            // Guard kondisi & status kelayakan sewa unit fisik
            if (! $unit->isAllocatable()) {
                return redirect()->back()->with('error', 'Maaf, unit yang dipilih sedang rusak atau tidak layak sewa untuk dialokasikan.');
            }

            // Pessimistic Locking & Overlap Rentang Tanggal Sewa Check:
            $isAvailable = $unit->isAvailableForPeriod($lockedOrder->rental_start_date, $lockedOrder->rental_end_date, $lockedOrder->id);

            if (! $isAvailable) {
                return redirect()->back()->with('error', 'Maaf, unit yang dipilih sudah tidak tersedia pada periode tersebut. Silakan pilih unit atau jadwal lain.');
            }

            \App\Models\OrderItemUnit::create([
                'order_item_id' => $orderItem->id,
                'equipment_unit_id' => $unit->id,
            ]);

            // Sinkronkan status fisik: unit hanya 'disewa' jika periode sewa mencakup hari ini / sedang disewa
            $unit->syncPhysicalStatus();

            return redirect()->back()->with('success', 'Unit fisik ' . ($unit->unit_code ?? '#' . $unit->id) . ' berhasil dialokasikan ke pesanan!');
        });
    }

    /**
     * Batalkan alokasi unit fisik dari item pesanan agar admin bisa memilih unit lain.
     */
    public function deallocate(Order $order, \App\Models\OrderItemUnit $orderItemUnit)
    {
        $user = Auth::user();
        if (! $user) {
            $user = \App\Models\User::whereNotNull('client_id')->first();
        }
        $client = $user?->client;

        if (! $client || $order->client_id !== $client->id) {
            abort(403, 'Kamu tidak memiliki akses ke pesanan ini.');
        }

        return DB::transaction(function () use ($order, $orderItemUnit, $client) {
            $lockedOrder = Order::where('client_id', $client->id)->lockForUpdate()->findOrFail($order->id);

            // Hanya boleh batalkan alokasi jika pesanan belum dikirim / sedang disewa
            if (! in_array($lockedOrder->status, ['menunggu_konfirmasi', 'menunggu_pembayaran', 'belum_dibayar', 'menunggu_verifikasi', 'verifikasi', 'siap_kirim', 'diproses', 'dikonfirmasi'])) {
                return redirect()->back()->with('error', 'Alokasi unit tidak dapat dibatalkan pada status pesanan saat ini.');
            }

            // Pastikan orderItemUnit memang milik salah satu orderItem dari pesanan ini
            $orderItem = $lockedOrder->orderItems()->where('id', $orderItemUnit->order_item_id)->first();
            if (! $orderItem) {
                abort(404, 'Item pesanan tidak ditemukan.');
            }

            $unit = EquipmentUnit::where('id', $orderItemUnit->equipment_unit_id)->lockForUpdate()->first();
            $unitCode = $unit?->unit_code ?? $unit?->asset_code ?? ('#' . $orderItemUnit->equipment_unit_id);

            $orderItemUnit->delete();

            if ($unit) {
                $unit->syncPhysicalStatus();
            }

            return redirect()->back()->with('success', "Alokasi unit {$unitCode} berhasil dibatalkan. Kamu bisa memilih unit pengganti sekarang.");
        });
    }

    /**
     * Verifikasi dan unggah bukti refund untuk pesanan yang dibatalkan.
     */
    public function processRefund(Request $request, Order $order)
    {
        $user = Auth::user();
        if (! $user) {
            $user = \App\Models\User::whereNotNull('client_id')->first();
        }
        $client = $user?->client;

        if (! $client || $order->client_id !== $client->id) {
            abort(403, 'Kamu tidak memiliki akses ke pesanan ini.');
        }

        $request->validate([
            'refund_proof' => 'required|file|mimes:jpeg,png,jpg,pdf|max:2048',
        ], [
            'refund_proof.required' => 'Bukti transfer refund wajib diunggah.',
            'refund_proof.mimes'    => 'Format bukti refund harus berupa file JPG, PNG, atau PDF.',
            'refund_proof.max'      => 'Ukuran file bukti refund maksimal 2 MB.',
        ]);

        return DB::transaction(function () use ($request, $order, $client, $user) {
            $lockedOrder = Order::where('client_id', $client->id)->lockForUpdate()->findOrFail($order->id);

            if (! in_array($lockedOrder->status, ['batal', 'dibatalkan', 'ditolak'], true)) {
                return redirect()->back()
                    ->with('error', 'Refund hanya dapat diproses untuk pesanan yang telah dibatalkan atau ditolak.');
            }

            $file = $request->file('refund_proof');
            $fileName = 'refund_' . $lockedOrder->id . '_' . time() . '_' . Str::random(8) . '.' . $file->getClientOriginalExtension();
            $disk = \App\Services\StorageHelper::disk();
            $path = $file->storeAs('refund-proofs/' . $client->id, $fileName, $disk);

            // Hapus file bukti lama jika ada
            if ($lockedOrder->refund_proof) {
                \App\Services\StorageHelper::delete($lockedOrder->refund_proof);
            }

            $lockedOrder->update([
                'refund_status' => 'refund_selesai',
                'refund_proof'  => $path,
            ]);

            ActivityLog::create([
                'client_id'   => $client->id,
                'user_id'     => $user?->id,
                'action'      => 'order_refund_processed',
                'module'      => 'orders',
                'description' => sprintf(
                    'Bukti pengembalian dana (refund) untuk pesanan #%s sebesar %s telah diunggah oleh %s.',
                    $lockedOrder->order_number,
                    $lockedOrder->formatted_total,
                    $user?->name ?? 'Admin'
                ),
                'ip_address'  => $request->ip(),
            ]);

            return redirect()->back()->with('success', 'Refund pesanan #' . $lockedOrder->order_number . ' berhasil diproses dan bukti tersimpan.');
        });
    }

    /**
     * Data ringan untuk modal Catat Reservasi Manual (produk aktif & metode pembayaran aktif milik toko).
     */
    public static function getManualOrderModalData(int $clientId): array
    {
        $manualProducts = Product::where('client_id', $clientId)
            ->where('status', 'aktif')
            ->withCount(['units as available_units_count' => function ($q) {
                $q->allocatable();
            }])
            ->orderBy('name')
            ->get(['id', 'name', 'rental_price_per_day']);

        $manualPaymentMethods = ClientPaymentMethod::where('client_id', $clientId)
            ->where('is_active', true)
            ->orderBy('bank_name')
            ->get(['id', 'bank_name', 'account_number', 'account_holder']);

        return compact('manualProducts', 'manualPaymentMethods');
    }

    /**
     * Endpoint JSON pencarian customer terdaftar untuk modal Catat Reservasi Manual.
     */
    public function searchCustomers(Request $request)
    {
        [, $client] = $this->resolveAdminClient();

        $q = trim((string) $request->input('q', ''));
        $needle = '%' . strtolower($q) . '%';

        $customers = User::where('role', 'customer')
            ->when($q !== '', function ($query) use ($needle) {
                $query->where(function ($sub) use ($needle) {
                    $sub->whereRaw('LOWER(name) LIKE ?', [$needle])
                        ->orWhereRaw('LOWER(COALESCE(phone, \'\')) LIKE ?', [$needle])
                        ->orWhereRaw('LOWER(email) LIKE ?', [$needle]);
                });
            })
            ->latest('id')
            ->limit(15)
            ->get(['id', 'name', 'phone', 'email'])
            ->map(fn (User $customer) => [
                'id'            => $customer->id,
                'name'          => $customer->name,
                'phone'         => $customer->phone ?? '-',
                'display_email' => $customer->display_email,
            ]);

        return response()->json([
            'client_id' => $client->id,
            'customers' => $customers,
        ]);
    }

    /**
     * Endpoint JSON pengecekan sisa unit tersedia per periode tanggal untuk modal Catat Reservasi Manual.
     */
    public function checkAvailability(Request $request)
    {
        [, $client] = $this->resolveAdminClient();

        $validated = $request->validate([
            'start_date'  => 'required|date',
            'end_date'    => 'required|date|after:start_date',
            'rental_time' => 'nullable|date_format:H:i',
        ]);

        $rentalTime = $validated['rental_time'] ?? '09:00';
        $startDate = Carbon::parse($validated['start_date'])->setTimeFromTimeString($rentalTime);
        $endDate = Carbon::parse($validated['end_date'])->setTimeFromTimeString($rentalTime);

        $availability = Product::where('client_id', $client->id)
            ->where('status', 'aktif')
            ->get()
            ->mapWithKeys(fn (Product $product) => [
                $product->id => $product->getAvailableUnitsForPeriod($startDate, $endDate),
            ]);

        return response()->json([
            'availability' => $availability,
        ]);
    }

    /**
     * Simpan pesanan manual (walk-in / via WhatsApp) oleh admin toko.
     */
    public function storeManual(Request $request, KtpWatermarkService $ktpWatermarkService)
    {
        [$admin, $client] = $this->resolveAdminClient();

        $validated = $request->validate([
            'customer_mode'            => ['required', Rule::in(['new', 'existing'])],
            'existing_user_id'         => ['required_if:customer_mode,existing', 'nullable', 'integer', 'exists:users,id'],
            'customer_name'            => ['required_if:customer_mode,new', 'nullable', 'string', 'max:255'],
            'customer_phone'           => ['required_if:customer_mode,new', 'nullable', 'string', 'regex:/^\+?[0-9]{8,20}$/', 'max:21'],
            'customer_email'           => ['nullable', 'email', 'max:255'],
            'start_date'               => ['required', 'date', 'after_or_equal:today'],
            'end_date'                 => ['required', 'date', 'after:start_date'],
            'rental_time'              => ['required', 'date_format:H:i'],
            'items'                    => ['required', 'array', 'min:1'],
            'items.*.product_id'       => ['required', 'integer'],
            'items.*.quantity'         => ['required', 'integer', 'min:1'],
            'shipping_method'          => ['required', Rule::in([Order::SHIPPING_AMBIL_TOKO, Order::SHIPPING_KURIR])],
            'shipping_address'         => ['required_if:shipping_method,' . Order::SHIPPING_KURIR, 'nullable', 'string', 'min:10', 'max:1000'],
            'payment_status'           => ['required', Rule::in(['cash_paid', 'transfer_paid', 'unpaid'])],
            'client_payment_method_id' => ['required_if:payment_status,transfer_paid', 'nullable', 'integer'],
            'payment_proof'            => ['required_if:payment_status,transfer_paid', 'nullable', 'image', 'mimes:jpeg,png,jpg,webp', 'max:4096'],
            'attach_ktp'               => ['nullable', 'boolean'],
            'ktp_full_name'            => ['required_if:attach_ktp,1', 'nullable', 'string', 'max:255'],
            'ktp_identity_number'      => ['required_if:attach_ktp,1', 'nullable', 'string', 'digits:16'],
            'ktp_identity_address'     => ['required_if:attach_ktp,1', 'nullable', 'string', 'min:5', 'max:1000'],
            'ktp_document_image'       => ['required_if:attach_ktp,1', 'nullable', 'image', 'mimes:jpeg,png,jpg,webp', 'max:4096'],
            'ktp_face_image'           => ['required_if:attach_ktp,1', 'nullable', 'image', 'mimes:jpeg,png,jpg,webp', 'max:4096'],
        ], [
            'existing_user_id.required_if'         => 'Silakan pilih customer terdaftar terlebih dahulu.',
            'customer_name.required_if'            => 'Nama customer wajib diisi.',
            'customer_phone.required_if'           => 'Nomor HP / WhatsApp customer wajib diisi.',
            'customer_email.email'                 => 'Format email customer tidak valid.',
            'start_date.after_or_equal'            => 'Tanggal mulai sewa minimal hari ini.',
            'end_date.after'                       => 'Tanggal selesai sewa harus setelah tanggal mulai.',
            'rental_time.required'                 => 'Jam mulai sewa wajib dipilih.',
            'items.required'                       => 'Minimal pilih 1 produk untuk disewa.',
            'items.min'                            => 'Minimal pilih 1 produk untuk disewa.',
            'shipping_address.required_if'         => 'Alamat pengiriman wajib diisi untuk metode kurir antar.',
            'shipping_address.min'                 => 'Alamat pengiriman minimal 10 karakter.',
            'client_payment_method_id.required_if' => 'Silakan pilih rekening/QRIS tujuan pembayaran.',
            'payment_proof.required_if'            => 'Foto bukti transfer wajib diunggah untuk pembayaran transfer/QRIS.',
            'ktp_full_name.required_if'            => 'Nama lengkap sesuai KTP wajib diisi.',
            'ktp_identity_number.required_if'      => 'NIK (16 digit) wajib diisi.',
            'ktp_identity_number.digits'           => 'NIK harus terdiri dari tepat 16 digit angka.',
            'ktp_identity_address.required_if'     => 'Alamat sesuai KTP wajib diisi.',
            'ktp_document_image.required_if'       => 'Foto KTP wajib diunggah jika jaminan KTP dilampirkan.',
            'ktp_face_image.required_if'           => 'Foto selfie memegang KTP wajib diunggah jika jaminan KTP dilampirkan.',
        ]);

        $startDay = Carbon::parse($validated['start_date'])->startOfDay();
        $endDay = Carbon::parse($validated['end_date'])->startOfDay();
        $rentalTime = $validated['rental_time'];

        if ($startDay->isToday()) {
            $selectedDateTime = Carbon::parse($validated['start_date'] . ' ' . $rentalTime);
            if ($selectedDateTime->lt(now()->subMinutes(15))) {
                throw ValidationException::withMessages([
                    'rental_time' => 'Jam mulai sewa tidak boleh menggunakan waktu yang sudah lewat untuk penyewaan hari ini.',
                ]);
            }
        }

        $startDate = Carbon::parse($validated['start_date'])->setTimeFromTimeString($rentalTime);
        $endDate = Carbon::parse($validated['end_date'])->setTimeFromTimeString($rentalTime);
        $durationDays = max(1, (int) $startDay->diffInDays($endDay));

        $aggregatedQuantities = [];
        foreach ($validated['items'] as $row) {
            $productId = (int) $row['product_id'];
            $aggregatedQuantities[$productId] = ($aggregatedQuantities[$productId] ?? 0) + (int) $row['quantity'];
        }

        $paymentStatus = $validated['payment_status'];
        $shippingMethod = $validated['shipping_method'];
        $shippingAddress = $shippingMethod === Order::SHIPPING_AMBIL_TOKO
            ? 'Ambil langsung di toko'
            : trim((string) $validated['shipping_address']);

        $order = DB::transaction(function () use (
            $request,
            $validated,
            $admin,
            $client,
            $aggregatedQuantities,
            $startDate,
            $endDate,
            $durationDays,
            $shippingMethod,
            $shippingAddress,
            $paymentStatus,
            $ktpWatermarkService
        ) {
            $products = Product::where('client_id', $client->id)
                ->where('status', 'aktif')
                ->whereIn('id', array_keys($aggregatedQuantities))
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            $lines = [];
            $totalAmount = 0;

            foreach ($aggregatedQuantities as $productId => $qty) {
                $product = $products->get($productId);

                if (! $product) {
                    throw ValidationException::withMessages([
                        'items' => 'Salah satu produk yang dipilih tidak ditemukan atau tidak aktif di toko Anda.',
                    ]);
                }

                $available = $product->getAvailableUnitsForPeriod($startDate, $endDate);
                if ($qty > $available) {
                    throw ValidationException::withMessages([
                        'items' => 'Stok "' . $product->name . '" pada periode tanggal tersebut tidak mencukupi. Sisa unit tersedia: ' . $available . '.',
                    ]);
                }

                $subtotal = $durationDays * (float) $product->rental_price_per_day * $qty;
                $totalAmount += $subtotal;

                $lines[] = [
                    'product'       => $product,
                    'quantity'      => $qty,
                    'price_per_day' => $product->rental_price_per_day,
                    'subtotal'      => $subtotal,
                ];
            }

            $paymentMethod = null;
            if ($paymentStatus === 'transfer_paid') {
                $paymentMethod = ClientPaymentMethod::where('id', $validated['client_payment_method_id'])
                    ->where('client_id', $client->id)
                    ->where('is_active', true)
                    ->first();

                if (! $paymentMethod) {
                    throw ValidationException::withMessages([
                        'client_payment_method_id' => 'Metode pembayaran yang dipilih tidak valid atau tidak aktif di toko Anda.',
                    ]);
                }
            }

            $customerUser = $this->resolveOrCreateManualCustomer($validated);

            do {
                $orderNumber = 'ORD-' . strtoupper(Str::random(6)) . '-' . date('Ymd');
            } while (Order::where('order_number', $orderNumber)->exists());

            $orderStatus = $paymentStatus === 'unpaid' ? 'menunggu_pembayaran' : 'siap_kirim';

            $order = Order::create([
                'client_id'         => $client->id,
                'user_id'           => $customerUser->id,
                'order_number'      => $orderNumber,
                'rental_start_date' => $startDate,
                'rental_end_date'   => $endDate,
                'duration_days'     => $durationDays,
                'total_amount'      => $totalAmount,
                'shipping_address'  => $shippingAddress,
                'shipping_method'   => $shippingMethod,
                'status'            => $orderStatus,
            ]);

            foreach ($lines as $line) {
                OrderItem::create([
                    'order_id'      => $order->id,
                    'product_id'    => $line['product']->id,
                    'quantity'      => $line['quantity'],
                    'price_per_day' => $line['price_per_day'],
                    'subtotal'      => $line['subtotal'],
                ]);
            }

            $disk = StorageHelper::disk();

            if ($paymentStatus === 'transfer_paid' && $paymentMethod) {
                $proofPath = $request->file('payment_proof')->store('payment_proofs/' . $client->id, $disk);

                Payment::create([
                    'order_id'                 => $order->id,
                    'client_payment_method_id' => $paymentMethod->id,
                    'amount'                   => $totalAmount,
                    'payment_proof'            => $proofPath,
                    'status'                   => 'terverifikasi',
                    'notes'                    => 'Pembayaran manual dicatat oleh admin (' . ($admin->name ?? 'Admin') . ').',
                    'verified_by'              => $admin->id,
                    'paid_at'                  => now(),
                    'verified_at'              => now(),
                ]);
            }

            if ($request->boolean('attach_ktp')) {
                $docPath = $ktpWatermarkService->storeWatermarked(
                    $request->file('ktp_document_image'),
                    $client->business_name ?? 'RentalBase',
                    $disk
                );
                $facePath = $request->file('ktp_face_image')->store('identity_guarantees', $disk);

                IdentityGuarantee::create([
                    'order_id'                => $order->id,
                    'customer_id'             => $customerUser->id,
                    'full_name'               => trim((string) $validated['ktp_full_name']),
                    'identity_number'         => trim((string) $validated['ktp_identity_number']),
                    'identity_document_image' => $docPath,
                    'face_image'              => $facePath,
                    'identity_address'        => trim((string) $validated['ktp_identity_address']),
                    'status'                  => 'diverifikasi',
                    'reviewed_by'             => $admin->id,
                ]);
            }

            ActivityLog::create([
                'client_id'   => $client->id,
                'user_id'     => $admin->id,
                'action'      => 'manual_order_created',
                'module'      => 'orders',
                'description' => sprintf(
                    'Reservasi manual #%s untuk pelanggan %s (Rp %s) dicatat oleh %s.',
                    $order->order_number,
                    $customerUser->name,
                    number_format($totalAmount, 0, ',', '.'),
                    $admin->name ?? 'Admin'
                ),
                'ip_address'  => $request->ip(),
            ]);

            return $order;
        });

        if ($order->status === 'menunggu_pembayaran') {
            \App\Jobs\CancelUnpaidOrderJob::dispatch($order->id)->delay(now()->addHours(2));
        }

        return redirect()
            ->route('admin.orders.show', $order->id)
            ->with('success', 'Reservasi manual #' . $order->order_number . ' berhasil dibuat! Silakan lanjutkan alokasi unit fisik di bawah.');
    }

    /**
     * Resolve user admin & tenant client aktif.
     */
    private function resolveAdminClient(): array
    {
        $user = Auth::user();
        if (! $user) {
            $user = User::whereNotNull('client_id')->first();
        }
        $client = $user?->client;

        if (! $user || ! $client) {
            abort(403, 'Akun tidak terhubung ke toko.');
        }

        return [$user, $client];
    }

    /**
     * Cari atau buat akun customer untuk pesanan manual (deduplikasi by email/phone).
     */
    private function resolveOrCreateManualCustomer(array $validated): User
    {
        if ($validated['customer_mode'] === 'existing') {
            $existing = User::where('id', $validated['existing_user_id'])
                ->where('role', 'customer')
                ->first();

            if (! $existing) {
                throw ValidationException::withMessages([
                    'existing_user_id' => 'Akun customer yang dipilih tidak valid.',
                ]);
            }

            return $existing;
        }

        $name = trim((string) $validated['customer_name']);
        $phone = trim((string) $validated['customer_phone']);
        $email = isset($validated['customer_email']) && trim((string) $validated['customer_email']) !== ''
            ? strtolower(trim((string) $validated['customer_email']))
            : null;

        if ($email) {
            $byEmail = User::whereRaw('LOWER(email) = ?', [$email])->first();
            if ($byEmail) {
                if ($byEmail->role !== 'customer') {
                    throw ValidationException::withMessages([
                        'customer_email' => 'Email tersebut sudah digunakan oleh akun non-customer.',
                    ]);
                }

                if (empty(trim((string) $byEmail->phone))) {
                    $byEmail->update(['phone' => $phone]);
                }

                return $byEmail;
            }
        }

        $byPhone = User::where('role', 'customer')
            ->where('phone', $phone)
            ->first();

        if ($byPhone) {
            return $byPhone;
        }

        if (! $email) {
            $digits = preg_replace('/\D+/', '', $phone) ?: 'guest';
            do {
                $email = 'walkin_' . $digits . '_' . strtolower(Str::random(6)) . '@' . User::WALKIN_EMAIL_DOMAIN;
            } while (User::where('email', $email)->exists());
        }

        return User::create([
            'client_id' => null,
            'name'      => $name,
            'email'     => $email,
            'password'  => Hash::make(Str::random(24)),
            'role'      => 'customer',
            'phone'     => $phone,
            'status'    => 'aktif',
        ]);
    }
}