@extends('layouts.customer')

@section('content')
@php
    $tabs = ['Semua', 'Belum Dibayar', 'Menunggu Verifikasi', 'Diproses', 'Dikirim', 'Sedang Disewa', 'Selesai', 'Batal'];
    $counts = [
        'Semua' => $orders->count(),
        'Belum Dibayar' => $orders->filter(fn($o) => in_array($o->status_label, ['Belum Dibayar', 'Menunggu Pembayaran']) || in_array($o->status, ['menunggu_pembayaran', 'belum_dibayar']))->count(),
        'Menunggu Verifikasi' => $orders->filter(fn($o) => in_array($o->status_label, ['Menunggu Verifikasi', 'Menunggu Konfirmasi']) || in_array($o->status, ['menunggu_verifikasi', 'menunggu_konfirmasi']))->count(),
        'Diproses' => $orders->filter(fn($o) => in_array($o->status_label, ['Diproses', 'Siap Kirim']) || in_array($o->status, ['diproses', 'dikonfirmasi', 'siap_kirim']))->count(),
        'Dikirim' => $orders->filter(fn($o) => $o->status_label === 'Dikirim' || $o->status === 'dikirim')->count(),
        'Sedang Disewa' => $orders->filter(fn($o) => in_array($o->status_label, ['Sedang Disewa', 'Dikembalikan']) || in_array($o->status, ['sedang_disewa', 'dikembalikan']))->count(),
        'Selesai' => $orders->filter(fn($o) => $o->status_label === 'Selesai' || $o->status === 'selesai')->count(),
        'Batal' => $orders->filter(fn($o) => in_array($o->status_label, ['Batal', 'Dibatalkan', 'Ditolak']) || in_array($o->status, ['batal', 'dibatalkan', 'ditolak']))->count(),
    ];
@endphp
<div class="max-w-[1260px] mx-auto px-3.5 sm:px-6 lg:px-8 py-5 sm:py-8 w-full"
     x-data="{ 
        activeTab: 'Semua', 
        viewMode: 'list',
        selectedOrderId: null,
        tabCounts: {{ json_encode($counts) }},
        matchesTab(tab, statusLabel, status) {
            if (tab === 'Semua') return true;
            if (tab === statusLabel || tab === status) return true;
            if (tab === 'Belum Dibayar' && (statusLabel === 'Menunggu Pembayaran' || status === 'menunggu_pembayaran' || status === 'belum_dibayar')) return true;
            if (tab === 'Menunggu Verifikasi' && (statusLabel === 'Menunggu Konfirmasi' || status === 'menunggu_konfirmasi' || status === 'menunggu_verifikasi')) return true;
            if (tab === 'Diproses' && (statusLabel === 'Siap Kirim' || status === 'siap_kirim' || status === 'dikonfirmasi' || status === 'diproses')) return true;
            if (tab === 'Sedang Disewa' && (statusLabel === 'Dikembalikan' || status === 'dikembalikan' || status === 'sedang_disewa')) return true;
            if (tab === 'Batal' && (statusLabel === 'Dibatalkan' || statusLabel === 'Ditolak' || status === 'batal' || status === 'dibatalkan' || status === 'ditolak')) return true;
            return false;
        },
        lightboxOpen: false,
        lightboxImg: '',
        lightboxCaption: '',
        cancelModalOpen: false,
        cancelActionUrl: '',
        cancelOrderNumber: '',
        returnModalOpen: false,
        returnActionUrl: '',
        returnOrderNumber: '',
        receiveModalOpen: false,
        receiveActionUrl: '',
        receiveOrderNumber: '',
        toastMessage: '',
        showToast: false,

        init() {
            const urlParams = new URLSearchParams(window.location.search);
            const orderParam = urlParams.get('order');
            if (orderParam) {
                const target = document.querySelector(`[data-order-number='${orderParam}']`);
                if (target && target.dataset.orderId) {
                    this.openDetail(parseInt(target.dataset.orderId));
                }
            }
        },
        openDetail(orderId) {
            this.selectedOrderId = orderId;
            this.viewMode = 'detail';
            window.scrollTo({ top: 0, behavior: 'smooth' });
        },
        closeDetail() {
            this.viewMode = 'list';
            this.selectedOrderId = null;
        },
        openLightbox(img, caption) {
            this.lightboxImg = img;
            this.lightboxCaption = caption;
            this.lightboxOpen = true;
        },
        openCancelModal(orderNum, actionUrl) {
            this.cancelOrderNumber = orderNum;
            this.cancelActionUrl = actionUrl;
            this.cancelModalOpen = true;
        },
        openReturnModal(orderNum, actionUrl) {
            this.returnOrderNumber = orderNum;
            this.returnActionUrl = actionUrl;
            this.returnModalOpen = true;
        },
        openReceiveModal(orderNum, actionUrl) {
            this.receiveOrderNumber = orderNum;
            this.receiveActionUrl = actionUrl;
            this.receiveModalOpen = true;
        },
        copyToClipboard(text) {
            if (navigator.clipboard) {
                navigator.clipboard.writeText(text);
                this.toast('Disalin: ' + text);
            }
        },
        toast(msg) {
            this.toastMessage = msg;
            this.showToast = true;
            setTimeout(() => { this.showToast = false; }, 3500);
        }
    }">

    {{-- Flash Notifications --}}
    @if(session('success'))
        <div x-data="{ show: true }" x-show="show" x-init="setTimeout(() => show = false, 4000)" x-transition.opacity.duration.300ms class="mb-6 bg-emerald-50 border border-emerald-200 text-emerald-800 px-4 py-3.5 rounded-xl flex items-start justify-between gap-3 shadow-sm">
            <div class="flex items-start gap-3">
                <svg class="w-5 h-5 text-emerald-600 shrink-0 mt-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/>
                </svg>
                <div class="text-sm font-medium">
                    {{ session('success') }}
                </div>
            </div>
            <button type="button" @click="show = false" aria-label="Tutup notifikasi" class="text-emerald-600 hover:text-emerald-800 p-1 rounded-lg hover:bg-emerald-100 transition cursor-pointer shrink-0">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
            </button>
        </div>
    @endif

    @if(session('error'))
        <div x-data="{ show: true }" x-show="show" x-init="setTimeout(() => show = false, 4500)" x-transition.opacity.duration.300ms class="mb-6 bg-red-50 border border-red-200 text-red-800 px-4 py-3.5 rounded-xl flex items-start justify-between gap-3 shadow-sm">
            <div class="flex items-start gap-3">
                <svg class="w-5 h-5 text-red-600 shrink-0 mt-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/>
                </svg>
                <div class="text-sm font-medium">
                    {{ session('error') }}
                </div>
            </div>
            <button type="button" @click="show = false" aria-label="Tutup notifikasi" class="text-red-500 hover:text-red-700 p-1 rounded-lg hover:bg-red-100 transition cursor-pointer shrink-0">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
            </button>
        </div>
    @endif

    <!-- ==================== VIEW 1: DAFTAR PESANAN SAYA ==================== -->
    <div x-show="viewMode === 'list'">
        <!-- Page Header -->
        <div class="mb-4 sm:mb-6 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 sm:gap-4">
            <div>
                <h1 class="text-xl sm:text-2xl font-extrabold text-gray-900 tracking-tight">Pesanan Saya</h1>
                <p class="text-xs sm:text-sm text-gray-500 mt-1">Pantau status penyewaan alat dan riwayat transaksi Anda</p>
            </div>
            <div>
                <a href="{{ route('customer.home', ['subdomain' => $client->subdomain ?? 'babyrental']) }}" 
                   class="inline-flex items-center gap-2 px-3.5 sm:px-4 py-2 text-xs sm:text-sm font-bold text-primary-500 bg-primary-50 hover:bg-primary-100 rounded-xl transition shadow-2xs">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 6v6m0 0v6m0-6h6m-6 0H6"/></svg>
                    Sewa Alat Baru
                </a>
            </div>
        </div>

        <!-- Tabs Filter (Marketplace Underline Style seperti Foto Referensi) -->
        <div class="bg-white rounded-2xl shadow-xs border border-gray-200/80 mb-4 sm:mb-6 overflow-hidden">
            <div class="flex items-center overflow-x-auto hide-scroll-bar whitespace-nowrap border-b border-gray-200">
                @foreach($tabs as $tab)
                    <button 
                        type="button"
                        @click.prevent="activeTab = '{{ $tab }}'"
                        class="relative py-3 sm:py-4 px-3 sm:px-6 text-xs sm:text-sm font-semibold transition-all focus:outline-none shrink-0 flex items-center justify-center gap-1.5 border-b-2 -mb-px cursor-pointer"
                        :class="activeTab === '{{ $tab }}' 
                            ? 'text-primary-500 font-bold border-primary-500' 
                            : 'text-gray-600 hover:text-gray-900 border-transparent hover:border-gray-300'">
                        <span>{{ $tab }}</span>
                        @if(($counts[$tab] ?? 0) > 0)
                            <span :class="activeTab === '{{ $tab }}' ? 'text-primary-500 font-bold' : 'text-gray-400 font-semibold'" 
                                  class="text-[11px] sm:text-xs transition-colors">
                                ({{ $counts[$tab] }})
                            </span>
                        @endif
                    </button>
                @endforeach
            </div>
        </div>

        @if($orders->isEmpty())
            <!-- Empty State jika belum ada pesanan sama sekali -->
            <div class="bg-white border border-gray-200 rounded-2xl p-12 text-center shadow-sm">
                <div class="w-20 h-20 bg-primary-50 text-primary-500 rounded-2xl flex items-center justify-center mx-auto mb-4 shadow-sm">
                    <svg class="w-10 h-10" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.75" d="M16 11V7a4 4 0 00-8 0v4M5 9h14l1 12H4L5 9z"/></svg>
                </div>
                <h3 class="text-lg font-bold text-gray-900 mb-1">Belum Ada Pesanan</h3>
                <p class="text-sm text-gray-500 max-w-md mx-auto mb-6">
                    Anda belum memiliki riwayat pesanan sewa. Temukan dan sewa berbagai peralatan berkualitas di toko kami!
                </p>
                <a href="{{ route('customer.home', ['subdomain' => $client->subdomain ?? 'babyrental']) }}" 
                   class="inline-flex items-center gap-2 px-5 py-2.5 bg-primary-500 text-white font-bold rounded-xl hover:bg-primary-600 transition shadow-sm">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 3h2l.4 2M7 13h10l4-8H5.4M7 13L5.4 5M7 13l-2.293 2.293c-.63.63-.184 1.707.707 1.707H17m0 0a2 2 0 100 4 2 2 0 000-4zm-8 2a2 2 0 11-4 0 2 2 0 014 0z" /></svg>
                    Mulai Sewa Sekarang
                </a>
            </div>
        @else
            <!-- Tab-specific Empty State jika filter tab tidak memiliki pesanan -->
            <div x-show="activeTab !== 'Semua' && (tabCounts[activeTab] || 0) === 0" 
                 class="bg-white border border-gray-200 rounded-2xl p-12 text-center shadow-xs" 
                 style="display: none;">
                <div class="w-16 h-16 bg-primary-50 text-primary-500 rounded-2xl flex items-center justify-center mx-auto mb-3 shadow-sm">
                    <svg class="w-8 h-8" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.75" d="M20 7l-8-4-8 4m16 0l-8 4m8-4v10l-8 4m0-10L4 7m8 4v10M4 7v10l8 4"/></svg>
                </div>
                <h3 class="text-base font-bold text-gray-900 mb-1">Belum Ada Pesanan</h3>
                <p class="text-xs sm:text-sm text-gray-500 max-w-sm mx-auto">
                    Tidak ada pesanan dengan status <span class="font-semibold text-gray-700" x-text="activeTab"></span> saat ini.
                </p>
            </div>

            <!-- Daftar Card Pesanan -->
            <div class="space-y-4">
                @foreach ($orders as $order)
                    @php
                        $firstItem = $order->orderItems->first();
                        $product = $firstItem?->product;
                        $hasDamage = $order->damageReports->isNotEmpty();
                        $isDamageClosed = $hasDamage && $order->damageReports->every(fn($dr) => $dr->damageCase && in_array(strtolower($dr->damageCase->case_status), ['selesai', 'lunas', 'dibatalkan']));
                    @endphp
                    <div x-show="matchesTab(activeTab, '{{ $order->status_label }}', '{{ $order->status }}')"
                         x-transition.opacity.duration.300ms
                         data-order-id="{{ $order->id }}"
                         data-order-number="{{ $order->order_number }}"
                         class="bg-white border border-gray-200 rounded-2xl p-3.5 sm:p-5 shadow-sm hover:shadow transition-shadow">
                        
                        <!-- Header Card -->
                        <div class="flex justify-between items-start mb-3 pb-3 sm:mb-4 sm:pb-4 border-b border-gray-100 gap-2 sm:gap-3">
                            <div class="flex flex-col min-w-0 flex-1">
                                <div class="flex items-center gap-2 flex-wrap">
                                    <span class="font-bold font-mono text-gray-900 text-sm sm:text-base">{{ $order->order_number ?? ('ORD-' . $order->id) }}</span>
                                    @if($order->client)
                                        <span class="text-xs bg-gray-100 text-gray-700 px-2 py-0.5 rounded-lg font-medium">{{ $order->client->nama_usaha }}</span>
                                    @endif
                                    @if($hasDamage)
                                        @if($isDamageClosed)
                                            <span class="text-[11px] bg-emerald-50 text-emerald-700 px-2.5 py-0.5 rounded-full font-semibold flex items-center gap-1">
                                                <svg class="w-3 h-3 text-emerald-600 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M5 13l4 4L19 7"/></svg>
                                                <span>Klaim Selesai & Lunas</span>
                                            </span>
                                        @else
                                            <span class="text-[11px] bg-rose-50 text-rose-700 px-2.5 py-0.5 rounded-full font-semibold flex items-center gap-1">
                                                <svg class="w-3 h-3 text-rose-600 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/></svg>
                                                <span>Ada Klaim Kerusakan</span>
                                            </span>
                                        @endif
                                    @endif
                                </div>
                                <span class="text-xs sm:text-sm text-gray-500 mt-1 leading-relaxed">
                                    Jadwal Sewa: <strong class="text-gray-700 font-semibold">{{ $order->date_range }}</strong> &bull; Dipesan {{ $order->created_at ? $order->created_at->translatedFormat('d M Y') : '-' }}
                                </span>
                            </div>
                            <div class="shrink-0">
                                <span class="inline-flex items-center shrink-0 whitespace-nowrap px-2.5 sm:px-3 py-0.5 rounded-full text-[11px] sm:text-xs font-semibold {{ $order->status_color }}">
                                    {{ $order->status_label }}
                                </span>
                            </div>
                        </div>

                        <!-- Body Card -->
                        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 sm:gap-4 mb-3 sm:mb-5">
                            <div class="flex gap-3 sm:gap-4 items-center min-w-0">
                                <div class="shrink-0 flex flex-col items-center">
                                    <img src="{{ $order->primary_image }}" alt="{{ $product?->name ?? 'Produk' }}" loading="lazy" class="w-16 h-16 sm:w-20 sm:h-20 shrink-0 aspect-square object-cover rounded-xl bg-gray-50 border border-gray-100 shadow-2xs">
                                    @if($order->items_count > 1)
                                        <span class="text-[10px] sm:text-[11px] text-gray-500 mt-1 sm:mt-1.5 font-medium">
                                            + {{ $order->items_count - 1 }} lainnya
                                        </span>
                                    @endif
                                </div>
                                <div class="flex flex-col min-w-0">
                                    <h3 class="font-bold text-gray-900 text-sm sm:text-base truncate">{{ $product?->name ?? 'Produk Sewa' }}</h3>
                                    <p class="text-xs text-gray-500 mt-0.5 font-medium">
                                        {{ $order->duration_days ?? 1 }} hari sewa &bull; {{ $order->isPickup() ? 'Ambil di Toko' : 'Pengiriman Kurir' }}
                                    </p>
                                    @if($order->shipping_address)
                                        <p class="text-xs text-gray-400 mt-1 truncate max-w-md">
                                            Lokasi: {{ $order->shipping_address }}
                                        </p>
                                    @endif
                                </div>
                            </div>
                            <div class="flex flex-col sm:items-end justify-center shrink-0 border-t sm:border-t-0 pt-2.5 sm:pt-0 border-gray-50">
                                <span class="text-xs text-gray-500 mb-0.5">Total Biaya:</span>
                                <span class="text-base sm:text-xl font-extrabold text-gray-900 tracking-tight tabular-nums">{{ $order->formatted_total }}</span>
                            </div>
                        </div>

                        <!-- Footer Card Action Buttons -->
                        <div class="flex flex-wrap items-center justify-end gap-2 sm:gap-3 mt-3 sm:mt-4 pt-3 sm:pt-3.5 border-t border-gray-100">
                            @if($order->can_cancel)
                                <button type="button" 
                                        @click="openCancelModal('{{ $order->order_number ?? ('ORD-' . $order->id) }}', '{{ route('customer.orders.cancel', $order->id) }}')" 
                                        class="inline-flex items-center justify-center px-3.5 sm:px-4 py-2 sm:py-2.5 rounded-xl border border-red-200 bg-white text-red-600 font-semibold hover:bg-red-50 hover:border-red-300 transition text-xs sm:text-sm">
                                    <span>Batalkan Pesanan</span>
                                </button>
                            @endif

                            @if($order->can_return)
                                <a href="{{ route('customer.orders.return.form', $order->id) }}" 
                                   class="inline-flex items-center justify-center px-3.5 sm:px-4 py-2 sm:py-2.5 rounded-xl border border-primary-200 bg-white text-primary-600 font-semibold hover:bg-primary-50 hover:border-primary-300 transition text-xs sm:text-sm">
                                    <span>Ajukan Pengembalian</span>
                                </a>
                            @endif

                            @if($order->can_receive)
                                <button type="button" 
                                        @click="openReceiveModal('{{ $order->order_number ?? ('ORD-' . $order->id) }}', '{{ route('customer.orders.receive', $order->id) }}')" 
                                        class="inline-flex items-center justify-center px-3.5 sm:px-4 py-2 sm:py-2.5 rounded-xl bg-emerald-600 text-white font-bold hover:bg-emerald-700 transition text-xs sm:text-sm shadow-xs">
                                    <span>Terima Barang</span>
                                </button>
                            @endif

                            @if($hasDamage)
                                <a href="{{ route('customer.orders.damage', $order->id) }}"
                                   class="inline-flex items-center justify-center gap-1.5 px-3.5 sm:px-4 py-2 sm:py-2.5 rounded-xl border transition text-xs sm:text-sm shadow-2xs {{ $isDamageClosed ? 'border-gray-200 bg-white hover:bg-gray-50 text-gray-700 font-semibold' : 'border-rose-300 bg-white hover:bg-rose-50 text-rose-600 font-bold' }}">
                                    @if($isDamageClosed)
                                        <svg class="w-3.5 h-3.5 text-gray-500 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                                        <span>Riwayat Klaim</span>
                                    @else
                                        <svg class="w-4 h-4 text-rose-600 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/></svg>
                                        <span>Lihat klaim kerusakan</span>
                                    @endif
                                </a>
                            @endif

                            <!-- Tombol Lihat Detail: Buka Rute Detail Pesanan Spesifik -->
                            <a href="{{ route('customer.orders.show', $order->id) }}" 
                               class="inline-flex items-center justify-center gap-1.5 px-4 sm:px-5 py-2 sm:py-2.5 rounded-xl bg-primary-500 hover:bg-primary-600 text-white font-bold shadow-xs transition text-xs sm:text-sm">
                                <svg class="w-4 h-4 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/></svg>
                                <span>Lihat detail</span>
                            </a>
                        </div>

                    </div>
                @endforeach
            </div>
        @endif
    </div>

    <!-- ==================== ACTION MODALS ==================== -->

    <!-- Modal 1: Batalkan Pesanan -->
    <div x-show="cancelModalOpen" class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/50 backdrop-blur-xs" style="display: none;" x-transition>
        <div class="bg-white rounded-2xl shadow-xl w-full max-w-md p-6 text-center" @click.away="cancelModalOpen = false">
            <div class="w-14 h-14 bg-red-100 text-red-600 rounded-full flex items-center justify-center mx-auto mb-4">
                <svg class="w-7 h-7" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/></svg>
            </div>
            <h3 class="font-bold text-lg text-gray-900 mb-2">Batalkan Pesanan?</h3>
            <p class="text-xs sm:text-sm text-gray-500 mb-5 leading-relaxed">
                Pesanan <b class="font-mono text-gray-800" x-text="cancelOrderNumber"></b> akan dibatalkan dan proses sewa dihentikan.
            </p>
            <form :action="cancelActionUrl" method="POST">
                @csrf
                <div class="text-left mb-4">
                    <label class="block text-xs font-bold text-gray-700 mb-1">Alasan Pembatalan (Opsional)</label>
                    <textarea name="reason" rows="2" placeholder="Tulis alasan pembatalan..." class="w-full text-xs p-2.5 rounded-xl border border-gray-300 focus:ring-red-500 focus:border-red-500"></textarea>
                </div>
                <div class="flex gap-3">
                    <button type="button" @click="cancelModalOpen = false" class="flex-1 py-2.5 rounded-xl font-bold text-sm bg-gray-100 hover:bg-gray-200 text-gray-700 transition">
                        Kembali
                    </button>
                    <button type="submit" class="flex-1 py-2.5 rounded-xl font-bold text-sm bg-red-600 hover:bg-red-700 text-white transition shadow-sm">
                        Ya, Batalkan
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- Modal 2: Ajukan Pengembalian -->
    <div x-show="returnModalOpen" class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/50 backdrop-blur-xs" style="display: none;" x-transition>
        <div class="bg-white rounded-2xl shadow-xl w-full max-w-lg overflow-hidden" @click.away="returnModalOpen = false">
            <div class="px-6 py-4 bg-gray-50 border-b border-gray-100 flex items-center justify-between">
                <div class="flex items-center gap-2.5">
                    <span class="w-7 h-7 rounded-lg bg-primary-100 text-primary-600 flex items-center justify-center">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 10h10a8 8 0 018 8v2M3 10l6 6m-6-6l6-6"/></svg>
                    </span>
                    <h3 class="font-bold text-base text-gray-900">Ajukan Pengembalian Barang</h3>
                </div>
                <button type="button" @click="returnModalOpen = false" class="text-gray-400 hover:text-gray-600">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                </button>
            </div>
            <form :action="returnActionUrl" method="POST" class="p-6">
                @csrf
                <p class="text-xs sm:text-sm text-gray-500 mb-4">
                    Pesanan <b class="font-mono text-gray-900" x-text="returnOrderNumber"></b>. Silakan pilih rencana pengembalian dan berikan keterangan kondisi barang saat selesai sewa.
                </p>
                <div class="space-y-4">
                    <div>
                        <label class="block text-xs font-bold text-gray-700 mb-1">Metode Pengembalian</label>
                        <select name="return_method" class="w-full text-xs sm:text-sm p-2.5 rounded-xl border border-gray-300 focus:ring-primary-500 focus:border-primary-500 font-medium">
                            <option value="ambil_toko" {{ old('return_method', 'ambil_toko') === 'ambil_toko' ? 'selected' : '' }}>Diantar langsung ke toko rental</option>
                            <option value="kurir" {{ old('return_method') === 'kurir' ? 'selected' : '' }}>Dijemput kurir / dikirim via ekspedisi</option>
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-gray-700 mb-1">Catatan / Keterangan Kondisi Barang</label>
                        <textarea name="notes" rows="3" required placeholder="Contoh: Masa sewa telah selesai, seluruh unit bersih dan lengkap siap diantar Sabtu pagi." class="w-full text-xs sm:text-sm p-3 rounded-xl border border-gray-300 focus:ring-primary-500 focus:border-primary-500"></textarea>
                    </div>
                </div>
                <div class="mt-6 flex justify-end gap-3 pt-4 border-t border-gray-100">
                    <button type="button" @click="returnModalOpen = false" class="px-5 py-2.5 rounded-xl font-bold text-sm bg-gray-100 hover:bg-gray-200 text-gray-700 transition">
                        Batal
                    </button>
                    <button type="submit" class="px-5 py-2.5 rounded-xl font-bold text-sm bg-primary-500 hover:bg-primary-600 text-white transition shadow-sm">
                        Ajukan Sekarang
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- Modal 3: Konfirmasi Terima Barang -->
    <div x-show="receiveModalOpen" class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/50 backdrop-blur-xs" style="display: none;" x-transition>
        <div class="bg-white rounded-2xl shadow-xl w-full max-w-md p-6 text-center" @click.away="receiveModalOpen = false">
            <div class="w-14 h-14 bg-emerald-100 text-emerald-600 rounded-full flex items-center justify-center mx-auto mb-4">
                <svg class="w-7 h-7" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M20 7l-8-4-8 4m16 0l-8 4m8-4v10l-8 4m0-10L4 7m8 4v10M4 7v10l8 4"/></svg>
            </div>
            <h3 class="font-bold text-lg text-gray-900 mb-2">Konfirmasi Terima Barang?</h3>
            <p class="text-xs sm:text-sm text-gray-500 mb-6 leading-relaxed">
                Pastikan seluruh perlengkapan pesanan <b class="font-mono text-gray-800" x-text="receiveOrderNumber"></b> sudah sampai di tangan Anda dalam kondisi baik dan berfungsi normal.
            </p>
            <form :action="receiveActionUrl" method="POST" class="flex gap-3">
                @csrf
                <button type="button" @click="receiveModalOpen = false" class="flex-1 py-2.5 rounded-xl font-bold text-sm bg-gray-100 hover:bg-gray-200 text-gray-700 transition">
                    Belum Diterima
                </button>
                <button type="submit" class="flex-1 py-2.5 rounded-xl font-bold text-sm bg-emerald-600 hover:bg-emerald-700 text-white transition shadow-sm">
                    Ya, Sudah Diterima
                </button>
            </form>
        </div>
    </div>

    <!-- Modal 4: Lightbox Image Viewer -->
    <div x-show="lightboxOpen" class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/80 backdrop-blur-sm" style="display: none;" x-transition>
        <div class="bg-white rounded-2xl shadow-2xl max-w-lg w-full overflow-hidden p-4" @click.away="lightboxOpen = false">
            <div class="flex justify-between items-center pb-2 mb-2 border-b border-gray-100">
                <span class="text-sm font-bold text-gray-900" x-text="lightboxCaption"></span>
                <button type="button" @click="lightboxOpen = false" class="text-gray-400 hover:text-gray-700 p-1 rounded-lg hover:bg-gray-100 transition">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                </button>
            </div>
            <div class="p-1 bg-gray-50 rounded-xl flex items-center justify-center">
                <img :src="lightboxImg" :alt="lightboxCaption" class="max-h-[75vh] w-auto max-w-full rounded-lg object-contain">
            </div>
            <div class="pt-3 text-right">
                <button type="button" @click="lightboxOpen = false" class="px-4 py-1.5 bg-gray-100 text-gray-800 font-semibold rounded-xl text-xs hover:bg-gray-200 transition">
                    Tutup
                </button>
            </div>
        </div>
    </div>

    <!-- Floating Toast Notification -->
    <div x-show="showToast" 
         x-transition:enter="transition ease-out duration-300"
         x-transition:enter-start="opacity-0 transform translate-y-4"
         x-transition:enter-end="opacity-100 transform translate-y-0"
         x-transition:leave="transition ease-in duration-200"
         x-transition:leave-start="opacity-100 transform translate-y-0"
         x-transition:leave-end="opacity-0 transform translate-y-4"
         class="fixed bottom-6 right-6 z-50 bg-gray-900 text-white text-xs sm:text-sm font-semibold px-4 py-3 rounded-xl shadow-xl flex items-center gap-3 border-l-4 border-emerald-400" 
         style="display: none;">
        <svg class="w-4 h-4 text-emerald-400 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/></svg>
        <span x-text="toastMessage"></span>
        <button type="button" @click="showToast = false" aria-label="Tutup toast" class="text-gray-400 hover:text-white p-0.5 rounded transition cursor-pointer ml-1">
            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
        </button>
    </div>

</div>
@endsection
