@php
    $client = $order->client ?? $client ?? null;
    $identity = $order->identityGuarantee;
    $shipment = $order->shipment;
    $payment = $order->latestPayment ?? $order->payments->first();
    $return = $order->returnModel;
    $isCancelled = in_array(strtolower($order->status), ['batal', 'dibatalkan', 'ditolak']);
    $isPickup = $order->isPickup();
    
    // Tracking URL whitelist
    $courierSlug = strtolower(trim($shipment?->courier_name ?? ''));
    $trackingUrl = null;
    if ($shipment && $shipment->tracking_number) {
        $awb = urlencode($shipment->tracking_number);
        if (str_contains($courierSlug, 'jne')) {
            $trackingUrl = 'https://www.jne.co.id/tracking-package?awb=' . $awb;
        } elseif (str_contains($courierSlug, 'sicepat')) {
            $trackingUrl = 'https://www.sicepat.com/checkAwb?awb=' . $awb;
        } elseif (str_contains($courierSlug, 'j&t') || str_contains($courierSlug, 'jnt')) {
            $trackingUrl = 'https://jet.co.id/track?awb=' . $awb;
        }
    }

    // Stepper configuration
    $steps = [
        ['label' => 'Pesanan Dibuat', 'desc' => 'Pesanan sewa berhasil dibuat'],
        ['label' => 'Pembayaran', 'desc' => 'Transfer & Upload Bukti Pembayaran'],
        ['label' => 'Verifikasi Toko', 'desc' => 'Verifikasi KTP & Pembayaran Sekaligus'],
        ['label' => 'Siap Diambil / Dikirim', 'desc' => 'Barang disiapkan atau dalam pengiriman'],
        ['label' => 'Sedang Disewa', 'desc' => 'Masa sewa aktif berjalan'],
        ['label' => 'Selesai', 'desc' => 'Pesanan sewa selesai sepenuhnya'],
    ];

    $currentStep = $order->step_index;
@endphp

<div class="rb-detail-container font-sans text-gray-700">
    <!-- Breadcrumb & Header -->
    <div class="mb-6">
        <nav class="flex items-center gap-2 text-xs sm:text-sm text-gray-500 mb-2">
            @if(isset($backRoute))
                <a href="{{ $backRoute }}" class="hover:text-primary-600 transition">Pesanan Saya</a>
            @else
                <button type="button" @click="closeDetail()" class="hover:text-primary-600 transition">Pesanan Saya</button>
            @endif
            <span class="text-gray-300">/</span>
            <span class="font-mono text-gray-700 font-semibold">{{ $order->order_number ?? ('ORD-' . $order->id) }}</span>
        </nav>

        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 sm:gap-4 pb-3.5 sm:pb-4 border-b border-gray-100">
            <div>
                <div class="flex items-center gap-2.5 sm:gap-3">
                    <h3 class="text-xl sm:text-2xl font-extrabold text-gray-900 tracking-tight">Detail Pesanan</h3>
                    <span class="hidden sm:inline-flex items-center gap-1.5 whitespace-nowrap shrink-0 px-3 py-0.5 rounded-full text-xs font-semibold {{ $order->status_color }}">
                        {{ $order->status_label }}
                    </span>
                </div>
                <p class="text-xs sm:text-sm text-gray-500 mt-1">
                    <span class="font-mono font-semibold text-gray-700">{{ $order->order_number ?? ('ORD-' . $order->id) }}</span> &bull; Dipesan pada {{ $order->created_at ? $order->created_at->translatedFormat('d M Y, H:i') : '-' }} WIB
                </p>
            </div>

            <div class="flex items-center gap-2 flex-wrap">
                <span class="sm:hidden inline-flex items-center gap-1.5 whitespace-nowrap shrink-0 px-2.5 py-0.5 rounded-full text-[11px] font-semibold {{ $order->status_color }}">
                    {{ $order->status_label }}
                </span>

                @if(isset($backRoute))
                    <a href="{{ $backRoute }}" 
                       class="inline-flex items-center gap-1.5 px-3 sm:px-3.5 py-1.5 sm:py-2 text-xs sm:text-sm font-semibold text-gray-700 bg-white border border-gray-200 rounded-xl hover:bg-gray-50 transition shadow-sm">
                        <svg class="w-4 h-4 text-gray-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h18"/></svg>
                        <span>Kembali</span>
                    </a>
                @else
                    <button type="button" 
                            @click="closeDetail()" 
                            class="inline-flex items-center gap-1.5 px-3 sm:px-3.5 py-1.5 sm:py-2 text-xs sm:text-sm font-semibold text-gray-700 bg-white border border-gray-200 rounded-xl hover:bg-gray-50 transition shadow-sm">
                        <svg class="w-4 h-4 text-gray-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h18"/></svg>
                        <span>Kembali ke Pesanan Saya</span>
                    </button>
                @endif

                <!-- Tombol Chat Toko Contextual Order -->
                <button type="button"
                        @click="window.dispatchEvent(new CustomEvent('open-chat', { detail: { type: 'order', id: {{ $order->id }}, order_number: '{{ $order->order_number ?? ('ORD-' . $order->id) }}' } }))"
                        class="inline-flex items-center gap-1.5 px-3 sm:px-3.5 py-1.5 sm:py-2 text-xs sm:text-sm font-semibold text-primary-700 bg-primary-50 border border-primary-200 rounded-xl hover:bg-primary-100 transition shadow-2xs cursor-pointer">
                    <svg class="w-4 h-4 text-primary-600" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M8 12h.01M12 12h.01M16 12h.01M21 12c0 4.418-4.03 8-9 8a9.863 9.863 0 01-4.255-.949L3 20l1.395-3.72C3.512 15.042 3 13.574 3 12c0-4.418 4.03-8 9-8s9 3.582 9 8z"/>
                    </svg>
                    <span>Chat Toko</span>
                </button>
            </div>
        </div>
    </div>

    {{-- Alert Kasus Kerusakan jika ada --}}
    @php
        $reports = $order->relationLoaded('damageReports') ? $order->damageReports : $order->damageReports()->with('damageCase')->get();
        $latestDamage = $reports->sortByDesc('id')->first();
        $dCase = $latestDamage?->damageCase;
        $isCaseClosed = $dCase && in_array(strtolower(trim($dCase->case_status ?? '')), ['selesai', 'lunas', 'dibatalkan']);
    @endphp

    @if($reports->isNotEmpty())
        @if($isCaseClosed)
            {{-- Banner Hijau: Kasus Kerusakan Telah Selesai & Lunas --}}
            <div class="mb-6 p-4 rounded-2xl bg-emerald-50 border border-emerald-200 text-emerald-950 flex flex-col sm:flex-row items-start sm:items-center justify-between gap-4 shadow-sm">
                <div class="flex items-center gap-3">
                    <span class="w-9 h-9 rounded-xl bg-emerald-100 text-emerald-600 flex items-center justify-center shrink-0 shadow-2xs">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M5 13l4 4L19 7"/></svg>
                    </span>
                    <div>
                        <h4 class="text-sm font-bold text-emerald-900">Klaim Kerusakan Selesai & Lunas</h4>
                        <p class="text-xs text-emerald-700 mt-0.5">
                            Kasus klaim kerusakan telah diselesaikan secara damai dan resmi ditutup oleh toko.
                            @if($dCase && $dCase->total_amount > 0)
                                &bull; Total Kompensasi: <strong class="font-bold text-emerald-800">{{ $dCase->formatted_total }}</strong> (Lunas)
                            @endif
                        </p>
                    </div>
                </div>
                <a href="{{ route('customer.orders.damage', $order->id) }}"
                   class="px-4 py-2 bg-white hover:bg-emerald-100 text-emerald-700 border border-emerald-300 text-xs font-bold rounded-xl transition shadow-xs whitespace-nowrap">
                    Lihat Riwayat Klaim &rarr;
                </a>
            </div>
        @else
            {{-- Banner Merah Peringatan: Kasus Kerusakan Masih Aktif / Perlu Tindakan --}}
            <div class="mb-6 p-4 rounded-2xl bg-rose-50 border border-rose-200 text-rose-900 flex flex-col sm:flex-row items-start sm:items-center justify-between gap-4 shadow-sm">
                <div class="flex items-center gap-3">
                    <span class="w-9 h-9 rounded-xl bg-rose-100 text-rose-600 flex items-center justify-center shrink-0 shadow-2xs">
                        <svg class="w-5 h-5 text-rose-600 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/></svg>
                    </span>
                    <div>
                        <h4 class="text-sm font-bold text-rose-900">Ada Laporan Kerusakan untuk Pesanan Ini</h4>
                        <p class="text-xs text-rose-700 mt-0.5">
                            Toko telah mengajukan klaim kerusakan fisik alat sewa. Status: <strong class="font-bold">{{ $dCase?->status_label ?? 'Menunggu Tanggapan' }}</strong>
                            @if($dCase && $dCase->total_amount > 0)
                                &bull; Total Kompensasi: <strong class="font-bold">{{ $dCase->formatted_total }}</strong>
                            @endif
                        </p>
                    </div>
                </div>
                <a href="{{ route('customer.orders.damage', $order->id) }}"
                   class="px-4 py-2 bg-rose-600 hover:bg-rose-700 text-white text-xs font-bold rounded-xl transition shadow-sm whitespace-nowrap">
                    Lihat & Tanggapi Klaim &rarr;
                </a>
            </div>
        @endif
    @endif

    <!-- Main Grid: 2 Columns on desktop, 1 on mobile -->
    <div class="grid grid-cols-1 lg:grid-cols-[minmax(0,1fr)_360px] gap-4 sm:gap-6 items-start">
        
        <!-- Left Column: Main Progress & Information Stack -->
        <div class="space-y-4 sm:space-y-6">

            <!-- Panel 1: Stepper Progres Pesanan -->
            <section class="bg-white border border-gray-200 rounded-2xl p-4 sm:p-6 shadow-sm">
                <h2 class="text-base font-bold text-gray-900 flex items-center gap-2.5 mb-3.5 sm:mb-5">
                    <span class="w-8 h-8 rounded-xl bg-primary-50 text-primary-600 flex items-center justify-center shrink-0 shadow-2xs border border-primary-100">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                    </span>
                    <span>Progres Pesanan</span>
                </h2>

                <div class="overflow-x-auto pb-4 pt-2 -mx-2 px-2 scrollbar-thin">
                    <div class="flex items-start min-w-[720px] relative">
                        @foreach($steps as $idx => $step)
                            @php
                                $isDone = ! $isCancelled && ($idx < $currentStep || ($idx === $currentStep && $order->status_label === 'Selesai'));
                                $isCur  = ! $isCancelled && ($idx === $currentStep && $order->status_label !== 'Selesai');
                                $isBad  = $isCancelled && ($idx === $currentStep);
                            @endphp
                            <div class="flex-1 relative text-center px-2 group">
                                @if($idx > 0)
                                    <div class="absolute top-[17px] -left-1/2 w-full h-[3px] -z-0 transition-colors {{ ($idx <= $currentStep && !$isCancelled) ? 'bg-primary-500' : ($isCancelled && $idx <= $currentStep ? 'bg-red-400' : 'bg-gray-200') }}"></div>
                                @endif

                                <div class="relative z-10 w-9 h-9 rounded-full mx-auto mb-2 flex items-center justify-center text-xs font-extrabold transition-all duration-300
                                    @if($isDone)
                                        bg-primary-500 border-2 border-primary-500 text-white shadow-sm
                                    @elseif($isCur)
                                        bg-white border-2 border-primary-500 text-primary-600 ring-4 ring-primary-100 shadow-sm
                                    @elseif($isBad)
                                        bg-red-600 border-2 border-red-600 text-white ring-4 ring-red-100
                                    @else
                                        bg-white border-2 border-gray-200 text-gray-400
                                    @endif">
                                    @if($isDone)
                                        <svg class="w-4 h-4 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M5 13l4 4L19 7"/></svg>
                                    @elseif($isBad)
                                        <svg class="w-4 h-4 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M6 18L18 6M6 6l12 12"/></svg>
                                    @else
                                        {{ $idx + 1 }}
                                    @endif
                                </div>
                                <div class="text-[12px] font-semibold leading-tight {{ ($isDone || $isCur) ? 'text-gray-900 font-bold' : ($isBad ? 'text-red-600 font-bold' : 'text-gray-400') }}">
                                    {{ $step['label'] }}
                                </div>
                            </div>
                        @endforeach

                        @if($isCancelled)
                            <div class="flex-1 relative text-center px-2">
                                <div class="absolute top-[17px] -left-1/2 w-full h-[3px] bg-red-400 -z-0"></div>
                                <div class="relative z-10 w-9 h-9 rounded-full mx-auto mb-2 flex items-center justify-center text-xs font-extrabold bg-red-600 border-2 border-red-600 text-white ring-4 ring-red-100 shadow-sm">
                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M6 18L18 6M6 6l12 12"/></svg>
                                </div>
                                <div class="text-[12px] font-bold text-red-600 leading-tight">
                                    Dibatalkan / Ditolak
                                </div>
                            </div>
                        @endif
                    </div>
                </div>

                <!-- Status note alert banner -->
                <div class="mt-4 p-3.5 rounded-xl bg-primary-50 border border-primary-200 text-primary-900 text-xs sm:text-sm font-medium flex items-start gap-2.5 shadow-sm">
                    <svg class="w-4 h-4 text-primary-600 shrink-0 mt-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                    <div>
                        <strong class="font-bold">Info Status:</strong> {{ $order->status_note }}
                    </div>
                </div>
            </section>

            <!-- Panel 2: Detail Pesanan (Facts, Items, Summary) -->
            <section class="bg-white border border-gray-200 rounded-2xl p-4 sm:p-6 shadow-sm">
                <h2 class="text-base font-bold text-gray-900 flex items-center gap-2.5 mb-3.5 sm:mb-5">
                    <span class="w-8 h-8 rounded-xl bg-primary-50 text-primary-600 flex items-center justify-center shrink-0 shadow-2xs border border-primary-100">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                    </span>
                    <span>Rincian Sewa & Peralatan</span>
                </h2>

                <!-- Grid Facts -->
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-2.5 sm:gap-4 text-xs sm:text-sm pb-3.5 sm:pb-5 border-b border-gray-100">
                    <div class="p-2.5 sm:p-3 bg-gray-50/80 rounded-xl border border-gray-100">
                        <span class="text-xs text-gray-500 block mb-0.5">Nomor Pesanan</span>
                        <b class="text-gray-900 font-mono font-bold">{{ $order->order_number ?? ('ORD-' . $order->id) }}</b>
                    </div>
                    <div class="p-2.5 sm:p-3 bg-gray-50/80 rounded-xl border border-gray-100">
                        <span class="text-xs text-gray-500 block mb-0.5">Tanggal Checkout</span>
                        <b class="text-gray-900 font-semibold">{{ $order->created_at ? $order->created_at->translatedFormat('d M Y, H:i') : '-' }} WIB</b>
                    </div>
                    <div class="p-2.5 sm:p-3 bg-gray-50/80 rounded-xl border border-gray-100">
                        <span class="text-xs text-gray-500 block mb-0.5">Periode Sewa</span>
                        <b class="text-gray-900 font-bold text-primary-600">{{ $order->date_range }}</b>
                        @php
                            $isPreHandover = in_array($order->status, ['menunggu_konfirmasi', 'menunggu_pembayaran', 'menunggu_verifikasi', 'siap_kirim']);
                            $timeLabel = $isPreHandover ? 'Rencana Mulai & Kembali' : 'Jam Sewa & Jatuh Tempo Aktif';
                        @endphp
                        <small class="text-xs text-gray-500 block mt-0.5">
                            Durasi sewa: {{ $order->duration_days ?? 1 }} hari &bull; {{ $timeLabel }}: Pukul {{ $order->rental_start_date?->format('H:i') ?? '00:00' }} WIB
                        </small>
                    </div>
                    <div class="p-2.5 sm:p-3 bg-gray-50/80 rounded-xl border border-gray-100">
                        <span class="text-xs text-gray-500 block mb-0.5">Toko Penyedia</span>
                        <b class="text-gray-900 font-semibold">{{ $client->nama_usaha ?? ($order->client->nama_usaha ?? 'BabyRent Malang') }}</b>
                    </div>
                    @if($isPickup)
                        @php
                            $tenantProfile = $client?->tenantProfile;
                            $storeName = $client?->nama_usaha ?? ($order->client?->nama_usaha ?? 'Toko Rental');
                            $pickupAddress = $tenantProfile?->address ?: ($client?->address ?: ($storeName . ', ' . ($tenantProfile?->city ?? 'Indonesia')));
                            $pickupCity = $tenantProfile?->city;
                            $pickupHours = 'Buka Setiap Hari: 08:00 - 21:00 WIB';

                            $rawPhone = $tenantProfile?->whatsapp ?: ($client?->primaryAdmin?->phone ?? $client?->users?->where('role', 'admin_rental')->first()?->phone ?? '');
                            $cleanPhone = preg_replace('/[^0-9]/', '', $rawPhone);
                            if (str_starts_with($cleanPhone, '0')) {
                                $cleanPhone = '62' . substr($cleanPhone, 1);
                            }
                            $pickupWaUrl = !empty($cleanPhone) 
                                ? 'https://wa.me/' . $cleanPhone . '?text=' . urlencode('Halo ' . $storeName . ', saya customer dengan nomor pesanan ' . ($order->order_number ?? ('ORD-' . $order->id)) . ' ingin konfirmasi mengenai pengambilan barang di toko.') 
                                : '#';

                            $mapsQuery = urlencode($storeName . ' ' . $pickupAddress);
                            $pickupMapsUrl = !empty($tenantProfile?->maps_url)
                                ? $tenantProfile->maps_url
                                : ('https://www.google.com/maps/search/?api=1&query=' . $mapsQuery);
                        @endphp
                        <div class="sm:col-span-2 p-3.5 sm:p-4 bg-primary-50/60 rounded-xl border border-primary-200/90 space-y-2.5">
                            <div class="flex items-start justify-between gap-2 flex-wrap">
                                <div>
                                    <span class="text-xs font-bold uppercase tracking-wider text-primary-950 block mb-0.5">
                                        <i class="fa-solid fa-store text-primary-600 mr-1"></i> Lokasi Pengambilan Sendiri di Toko:
                                    </span>
                                    <b class="text-gray-900 font-bold text-sm block leading-relaxed">
                                        {{ $storeName }}
                                    </b>
                                    <p class="text-xs text-gray-700 font-medium mt-0.5 leading-relaxed">
                                        {{ $pickupAddress }}
                                    </p>
                                    <p class="text-[11px] text-gray-500 font-medium mt-1">
                                        <i class="fa-regular fa-clock text-gray-400 mr-1"></i> Jam Operasional: {{ $pickupHours }}
                                    </p>
                                </div>
                                <span class="px-2.5 py-1 rounded-full text-[10px] font-bold bg-primary-100 text-primary-800 border border-primary-200 shrink-0">
                                    Self-Pickup
                                </span>
                            </div>

                            <!-- Tombol Action: Buka di Google Maps & Chat WhatsApp Toko -->
                            <div class="flex items-center gap-2 pt-2 border-t border-primary-200/60 flex-wrap">
                                <a href="{{ $pickupMapsUrl }}" target="_blank" rel="noopener noreferrer" class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg text-xs font-bold bg-white text-blue-700 border border-blue-200 hover:bg-blue-50 shadow-2xs transition">
                                    <svg class="w-3.5 h-3.5 text-blue-600" fill="currentColor" viewBox="0 0 24 24"><path d="M12 2C8.13 2 5 5.13 5 9c0 5.25 7 13 7 13s7-7.75 7-13c0-3.87-3.13-7-7-7zm0 9.5c-1.38 0-2.5-1.12-2.5-2.5s1.12-2.5 2.5-2.5 2.5 1.12 2.5 2.5-1.12 2.5-2.5 2.5z"/></svg>
                                    <span>Buka di Google Maps</span>
                                    <svg class="w-2.5 h-2.5 text-blue-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 6H6a2 2 0 00-2 2v10a2 2 0 002 2h10a2 2 0 002-2v-4M14 4h6m0 0v6m0-6L10 14"/></svg>
                                </a>

                                @if(!empty($cleanPhone))
                                <a href="{{ $pickupWaUrl }}" target="_blank" rel="noopener noreferrer" class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg text-xs font-bold bg-white text-emerald-800 border border-emerald-200 hover:bg-emerald-50 shadow-2xs transition">
                                    <svg class="w-3.5 h-3.5 text-emerald-600" fill="currentColor" viewBox="0 0 24 24"><path d="M.057 24l1.687-6.163c-1.041-1.804-1.588-3.849-1.587-5.946.003-6.556 5.338-11.891 11.893-11.891 3.181.001 6.167 1.24 8.413 3.488 2.245 2.248 3.481 5.236 3.48 8.414-.003 6.557-5.338 11.892-11.893 11.892-1.99-.001-3.951-.5-5.688-1.448l-6.305 1.654zm6.597-3.807c1.676.995 3.276 1.591 5.392 1.592 5.448 0 9.886-4.434 9.889-9.885.002-5.462-4.415-9.89-9.881-9.892-5.452 0-9.887 4.434-9.889 9.884-.001 2.225.651 3.891 1.746 5.634l-.999 3.648 3.742-.981z"/></svg>
                                    <span>Chat WhatsApp Toko</span>
                                </a>
                                @endif
                            </div>
                        </div>
                    @else
                        <div class="sm:col-span-2 p-2.5 sm:p-3 bg-gray-50/80 rounded-xl border border-gray-100">
                            <span class="text-xs text-gray-500 block mb-0.5">Alamat Pengiriman (Kurir)</span>
                            <b class="text-gray-900 font-medium leading-relaxed">
                                {{ $order->shipping_address ?? '-' }}
                            </b>
                        </div>
                    @endif
                </div>

                <!-- Items List -->
                <div class="py-3 sm:py-4 space-y-2.5 sm:space-y-3">
                    <h4 class="text-xs font-bold text-gray-400 uppercase tracking-wider">Item Yang Disewa</h4>
                    @foreach($order->orderItems as $item)
                        @php
                            $product = $item->product;
                            $img = $product?->main_image 
                                ? storage_url($product->main_image)
                                : 'https://placehold.co/100x100/f3f4f6/9ca3af?text=Produk';
                        @endphp
                        <div class="flex items-center justify-between p-2.5 sm:p-3.5 bg-gray-50/50 hover:bg-gray-50 border border-gray-100 rounded-xl gap-3 sm:gap-4 transition-colors">
                            <div class="flex items-center gap-3 sm:gap-3.5 min-w-0">
                                <img src="{{ $img }}" alt="{{ $product?->name ?? 'Produk' }}" loading="lazy" class="w-12 h-12 sm:w-14 sm:h-14 rounded-xl object-cover bg-white border border-gray-200 shrink-0 shadow-2xs">
                                <div class="min-w-0">
                                    <h5 class="font-bold text-gray-900 text-xs sm:text-sm truncate">{{ $product?->name ?? 'Produk Sewa' }}</h5>
                                    <p class="text-[11px] sm:text-xs text-gray-500 mt-0.5 font-medium">
                                        {{ $item->quantity ?? 1 }} unit &bull; Rp {{ number_format((float) ($item->price_per_day ?? 0), 0, ',', '.') }}/hari &bull; {{ $order->duration_days ?? 1 }} hari
                                    </p>
                                </div>
                            </div>
                            <div class="text-right shrink-0">
                                <span class="font-bold text-xs sm:text-sm text-gray-900 tabular-nums">
                                    Rp {{ number_format((float) ($item->subtotal ?? (($item->price_per_day ?? 0) * ($item->quantity ?? 1) * ($order->duration_days ?? 1))), 0, ',', '.') }}
                                </span>
                            </div>
                        </div>
                    @endforeach
                </div>

                <!-- Cost Summary -->
                <div class="pt-3.5 sm:pt-4 border-t border-gray-100 space-y-2 text-xs sm:text-sm">
                    <div class="flex justify-between text-gray-600">
                        <span>Subtotal Sewa</span>
                        <span class="font-semibold text-gray-900 tabular-nums">Rp {{ number_format((float) ($order->orderItems->sum('subtotal') ?: $order->total_amount), 0, ',', '.') }}</span>
                    </div>
                    <div class="flex justify-between text-gray-600">
                        <span>Ongkos Kirim</span>
                        <span class="font-medium text-emerald-600">{{ $isPickup ? 'Gratis (Ambil Sendiri)' : 'Gratis' }}</span>
                    </div>
                    <div class="pt-2.5 sm:pt-3 border-t border-dashed border-gray-200 flex justify-between items-baseline text-sm sm:text-lg font-extrabold text-gray-900">
                        <span>Total Tagihan:</span>
                        <span class="text-lg sm:text-2xl text-primary-600 font-extrabold tracking-tight tabular-nums">{{ $order->formatted_total }}</span>
                    </div>
                </div>
            </section>

            <!-- Panel 3: Verifikasi Identitas (Identity Guarantee from DB) -->
            <section class="bg-white border border-gray-200 rounded-2xl p-4 sm:p-6 shadow-sm">
                <h2 class="text-base font-bold text-gray-900 flex items-center gap-2.5 mb-3.5 sm:mb-4">
                    <span class="w-8 h-8 rounded-xl bg-primary-50 text-primary-600 flex items-center justify-center shrink-0 shadow-2xs border border-primary-100">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 6H5a2 2 0 00-2 2v9a2 2 0 002 2h14a2 2 0 002-2V8a2 2 0 00-2-2h-5m-4 0V5a2 2 0 114 0v1m-4 0a2 2 0 104 0m-5 8a2 2 0 100-4 2 2 0 000 4zm0 0c1.306 0 2.417.835 2.83 2M9 14a3.001 3.001 0 00-2.83 2M15 11h3m-3 4h2"/></svg>
                    </span>
                    <span>Verifikasi Identitas Penyewa</span>
                </h2>

                @if($identity)
                    @php
                        $rawIdStatus = strtolower(trim($identity->status ?? 'menunggu'));
                        $orderStatusNormalized = strtolower(trim(str_replace(['-', ' '], '_', $order->status ?? '')));
                        $isOrderApproved = in_array($orderStatusNormalized, ['siap_kirim', 'diproses', 'dikonfirmasi', 'dikirim', 'sedang_disewa', 'dikembalikan', 'selesai']);
                        
                        if ($rawIdStatus === 'ditolak') {
                            $idStatus = 'ditolak';
                        } elseif ($isOrderApproved || in_array($rawIdStatus, ['diverifikasi', 'dititipkan', 'dikembalikan'])) {
                            $idStatus = 'diverifikasi';
                        } else {
                            $idStatus = $rawIdStatus;
                        }
                        
                        $docImg = storage_url($identity->identity_document_image);
                        $faceImg = storage_url($identity->face_image);
                    @endphp

                    @if($idStatus === 'diverifikasi')
                        <div class="p-4 rounded-xl bg-emerald-50 border border-emerald-200 text-emerald-900 flex items-start gap-3 mb-4 shadow-sm">
                            <svg class="w-5 h-5 text-emerald-600 shrink-0 mt-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                            <div>
                                <strong class="font-bold text-emerald-950 block">Identitas Terverifikasi</strong>
                                <span class="text-xs sm:text-sm text-emerald-800">
                                    Dokumen foto KTP &amp; swafoto (selfie) Anda telah diverifikasi oleh admin toko.
                                    @if(in_array($orderStatusNormalized, ['menunggu_pembayaran', 'belum_dibayar']))
                                        Pembayaran dapat dilanjutkan.
                                    @endif
                                </span>
                            </div>
                        </div>
                    @elseif($idStatus === 'ditolak')
                        <div class="p-4 rounded-xl bg-red-50 border border-red-200 text-red-900 flex items-start gap-3 mb-4 shadow-sm">
                            <svg class="w-5 h-5 text-red-600 shrink-0 mt-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 14l2-2m0 0l2-2m-2 2l-2-2m2 2l2 2m7-2a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                            <div>
                                <strong class="font-bold text-red-950 block">Verifikasi Identitas Ditolak</strong>
                                <span class="text-xs sm:text-sm text-red-800">Alasan dari toko: {{ $identity->rejection_reason ?? 'Foto KTP atau swafoto buram atau tidak sesuai. Silakan unggah ulang dokumen yang jelas.' }}</span>
                            </div>
                        </div>
                    @else
                        <div class="p-4 rounded-xl bg-blue-50 border border-blue-200 text-blue-900 flex items-start gap-3 mb-4 shadow-sm">
                            <svg class="w-5 h-5 text-blue-600 shrink-0 mt-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                            <div>
                                <strong class="font-bold text-blue-950 block">Verifikasi Terpadu (KTP &amp; Pembayaran)</strong>
                                <span class="text-xs sm:text-sm text-blue-800">Dokumen identitas dan bukti transfer Anda akan ditinjau dan diverifikasi sekaligus oleh admin toko setelah Anda mengunggah bukti pembayaran di bawah.</span>
                            </div>
                        </div>
                    @endif

                    <!-- Informasi Identitas & Preview Foto -->
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 text-xs sm:text-sm bg-gray-50 p-4 rounded-xl border border-gray-100">
                        <div>
                            <span class="text-gray-500 block text-xs">Nama Lengkap (KTP)</span>
                            <span class="font-bold text-gray-900 mt-0.5 block">{{ $identity->full_name }}</span>
                        </div>
                        <div>
                            <span class="text-gray-500 block text-xs">Nomor Induk Kependudukan (NIK)</span>
                            <span class="font-bold text-gray-900 font-mono mt-0.5 block">{{ $identity->identity_number }}</span>
                        </div>
                        <div class="sm:col-span-2">
                            <span class="text-gray-500 block text-xs">Alamat Sesuai KTP</span>
                            <span class="font-medium text-gray-800 mt-0.5 block">{{ $identity->identity_address }}</span>
                        </div>

                        <!-- Foto Dokumen -->
                        <div class="sm:col-span-2 pt-2 border-t border-gray-200">
                            <span class="text-xs font-bold text-gray-500 block mb-2">Dokumen Terunggah:</span>
                            <div class="flex gap-4 flex-wrap">
                                @if($docImg)
                                    <div class="flex flex-col items-start gap-1">
                                        <button type="button" @click="openLightbox('{{ $docImg }}', 'Foto KTP')" class="group relative rounded-lg overflow-hidden border border-gray-200 bg-white hover:opacity-95 transition shadow-2xs">
                                            <img src="{{ $docImg }}" alt="KTP" loading="lazy" class="w-28 h-20 object-cover" onerror="this.onerror=null;this.parentElement.innerHTML='<div class=\'w-28 h-20 bg-slate-100 flex flex-col items-center justify-center text-slate-400 gap-1 text-[11px]\'><svg class=\'w-5 h-5 text-slate-400\' fill=\'none\' stroke=\'currentColor\' viewBox=\'0 0 24 24\'><path stroke-linecap=\'round\' stroke-linejoin=\'round\' stroke-width=\'2\' d=\'M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z\'/></svg><span>Foto KTP</span></div>';">
                                            <span class="absolute inset-0 bg-black/30 flex items-center justify-center text-white opacity-0 group-hover:opacity-100 transition text-xs font-bold gap-1">
                                                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/></svg>
                                                <span>Lihat</span>
                                            </span>
                                        </button>
                                        <span class="text-[11px] text-gray-500 font-medium">Foto KTP</span>
                                    </div>
                                @endif

                                @if($faceImg)
                                    <div class="flex flex-col items-start gap-1">
                                        <button type="button" @click="openLightbox('{{ $faceImg }}', 'Foto Selfie memegang KTP')" class="group relative rounded-lg overflow-hidden border border-gray-200 bg-white hover:opacity-95 transition shadow-2xs">
                                            <img src="{{ $faceImg }}" alt="Selfie" loading="lazy" class="w-28 h-20 object-cover" onerror="this.onerror=null;this.parentElement.innerHTML='<div class=\'w-28 h-20 bg-slate-100 flex flex-col items-center justify-center text-slate-400 gap-1 text-[11px]\'><svg class=\'w-5 h-5 text-slate-400\' fill=\'none\' stroke=\'currentColor\' viewBox=\'0 0 24 24\'><path stroke-linecap=\'round\' stroke-linejoin=\'round\' stroke-width=\'2\' d=\'M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z\'/></svg><span>Selfie KTP</span></div>';">
                                            <span class="absolute inset-0 bg-black/30 flex items-center justify-center text-white opacity-0 group-hover:opacity-100 transition text-xs font-bold gap-1">
                                                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/></svg>
                                                <span>Lihat</span>
                                            </span>
                                        </button>
                                        <span class="text-[11px] text-gray-500 font-medium">Selfie KTP</span>
                                    </div>
                                @endif
                            </div>
                        </div>
                    </div>

                    <!-- Reupload form if identity rejected -->
                    @if($order->can_reupload_identity)
                        <form action="{{ route('customer.orders.identity', $order->id) }}" method="POST" enctype="multipart/form-data" class="mt-4 p-4 rounded-xl border border-dashed border-primary-300 bg-primary-50/50">
                            @csrf
                            <h5 class="font-bold text-sm text-gray-900 mb-2">Unggah Ulang Dokumen Identitas</h5>
                            <p class="text-xs text-gray-500 mb-3">Pilih foto KTP dan foto selfie memegang KTP terbaru yang jelas (maks. 2 MB per file).</p>
                            
                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 mb-3">
                                <div>
                                    <label class="block text-xs font-bold text-gray-700 mb-1">Foto KTP Baru</label>
                                    <input type="file" name="identity_document_image" accept="image/jpeg,image/png,image/jpg" required class="w-full text-xs text-gray-500 file:mr-2 file:py-1.5 file:px-3 file:rounded-lg file:border-0 file:text-xs file:font-semibold file:bg-primary-500 file:text-white hover:file:bg-primary-600 cursor-pointer">
                                </div>
                                <div>
                                    <label class="block text-xs font-bold text-gray-700 mb-1">Foto Selfie Baru</label>
                                    <input type="file" name="face_image" accept="image/jpeg,image/png,image/jpg" required class="w-full text-xs text-gray-500 file:mr-2 file:py-1.5 file:px-3 file:rounded-lg file:border-0 file:text-xs file:font-semibold file:bg-primary-500 file:text-white hover:file:bg-primary-600 cursor-pointer">
                                </div>
                            </div>
                            <button type="submit" class="w-full py-2 bg-primary-500 hover:bg-primary-600 text-white font-bold rounded-xl text-xs sm:text-sm transition shadow-sm">
                                Kirim Ulang Dokumen Identitas
                            </button>
                        </form>
                    @endif

                @else
                    <div class="p-4 rounded-xl bg-gray-50 border border-gray-200 text-gray-600 text-xs sm:text-sm flex items-center gap-3">
                        <svg class="w-4 h-4 text-gray-500 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                        <span>Pesanan ini tidak menyertakan jaminan identitas khusus.</span>
                    </div>
                @endif
            </section>

            <!-- Panel 4: Pengiriman & Logistik -->
            <section class="bg-white border border-gray-200 rounded-2xl p-4 sm:p-6 shadow-sm">
                <h2 class="text-base font-bold text-gray-900 flex items-center gap-2.5 mb-3.5 sm:mb-4">
                    <span class="w-8 h-8 rounded-xl bg-primary-50 text-primary-600 flex items-center justify-center shrink-0 shadow-2xs border border-primary-100">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16V6a1 1 0 00-1-1H4a1 1 0 00-1 1v10a1 1 0 001 1h1m8-1a1 1 0 01-1 1H9m4-1V8a1 1 0 011-1h2.586a1 1 0 01.707.293l3.414 3.414a1 1 0 01.293.707V16a1 1 0 01-1 1h-1m-6-1a1 1 0 001 1h1M5 17a2 2 0 104 0m-4 0a2 2 0 114 0m6 0a2 2 0 104 0m-4 0a2 2 0 114 0"/></svg>
                    </span>
                    <span>Informasi Pengiriman</span>
                </h2>

                @if(in_array(strtolower($order->status), ['menunggu_pembayaran', 'belum_dibayar', 'menunggu_konfirmasi', 'menunggu_verifikasi']) && !$shipment)
                    <div class="p-4 rounded-xl bg-gray-50 border border-gray-200 text-gray-600 text-xs sm:text-sm flex items-start gap-3">
                        <svg class="w-4 h-4 text-gray-500 shrink-0 mt-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                        <div>
                            <strong class="font-bold text-gray-900 block mb-0.5">Belum Ada Informasi Pengiriman</strong>
                            <span>Rincian serah-terima/kurir dan nomor resi pengiriman akan tersedia setelah pembayaran Anda terverifikasi oleh toko rental.</span>
                        </div>
                    </div>
                @else
                    <div class="space-y-3 text-xs sm:text-sm">
                        <div class="flex justify-between py-2 border-b border-gray-100">
                            <span class="text-gray-500">Metode Serah-Terima</span>
                            <strong class="text-gray-900">{{ $isPickup ? 'Ambil Sendiri di Toko' : 'Kurir (Diantar ke Alamat)' }}</strong>
                        </div>

                        @if(!$isPickup)
                            <div class="flex justify-between py-2 border-b border-gray-100">
                                <span class="text-gray-500">Kurir Pengiriman</span>
                                <strong class="text-gray-900">{{ $shipment?->courier_name ?? 'Kurir Toko / Ekspedisi' }}</strong>
                            </div>
                            <div class="flex justify-between items-center py-2 border-b border-gray-100">
                                <span class="text-gray-500">Nomor Resi</span>
                                <div class="flex items-center gap-2">
                                    @if($shipment?->tracking_number)
                                        <span class="font-mono font-bold bg-gray-100 px-2.5 py-1 rounded-lg text-gray-900 text-xs tracking-wider">
                                            {{ $shipment->tracking_number }}
                                        </span>
                                        <button type="button" @click="copyToClipboard('{{ $shipment->tracking_number }}')" class="text-primary-600 font-bold hover:text-primary-700 text-xs">
                                            Salin
                                        </button>
                                    @else
                                        <span class="text-gray-400 italic">Belum tersedia</span>
                                    @endif
                                </div>
                            </div>
                            <div class="py-2 border-b border-gray-100">
                                <span class="text-gray-500 block mb-1">Alamat Penerima</span>
                                <p class="text-gray-900 font-medium">{{ $shipment?->delivery_address ?? $order->shipping_address }}</p>
                            </div>

                            @if($trackingUrl)
                                <a href="{{ $trackingUrl }}" target="_blank" rel="noopener noreferrer" class="inline-flex items-center justify-center gap-2 w-full py-2.5 mt-2 bg-white border border-gray-300 hover:bg-gray-50 text-gray-800 font-bold text-xs sm:text-sm rounded-xl transition shadow-2xs">
                                    <svg class="w-4 h-4 text-primary-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/></svg>
                                    Lacak Paket di Ekspedisi
                                </a>
                            @endif
                        @else
                            <div class="py-2 border-b border-gray-100">
                                <span class="text-gray-500 block mb-1">Alamat Pengambilan Toko</span>
                                <p class="text-gray-900 font-semibold">{{ $client->address ?? 'Toko RentalBase Malang' }}</p>
                                <span class="text-xs text-gray-500 block mt-1">Jam Operasional: {{ $client->operational_hours ?? '08:00 - 20:00 WIB' }}</span>
                            </div>
                        @endif

                        <!-- Tombol Konfirmasi Terima Barang jika status dikirim -->
                        @if($order->can_receive)
                            <div class="pt-3">
                                <button type="button" 
                                        @click="openReceiveModal('{{ $order->order_number ?? ('ORD-' . $order->id) }}', '{{ route('customer.orders.receive', $order->id) }}')" 
                                        class="w-full py-3 bg-emerald-600 hover:bg-emerald-700 text-white font-bold rounded-xl text-sm transition shadow-sm flex items-center justify-center gap-2">
                                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/></svg>
                                    <span>Konfirmasi Terima Barang</span>
                                </button>
                            </div>
                        @endif
                    </div>
                @endif
            </section>

            <!-- Panel 5: Status Pembatalan & Refund (Tampil hanya jika pesanan Batal) -->
            @if($isCancelled)
                <section class="bg-white border border-red-200 rounded-2xl p-4 sm:p-6 shadow-sm">
                    <h2 class="text-base font-bold text-gray-900 flex items-center gap-2.5 mb-3.5 sm:mb-4">
                        <span class="w-8 h-8 rounded-xl bg-red-50 text-red-600 flex items-center justify-center shrink-0 shadow-2xs border border-red-100">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 10h10a8 8 0 018 8v2M3 10l6 6m-6-6l6-6"/></svg>
                        </span>
                        <span>Status Pembatalan & Refund</span>
                    </h2>

                    @php
                        $refundStatus = strtolower($order->refund_status ?? 'tidak_ada');
                        $refundProof = storage_url($order->refund_proof);
                    @endphp

                    <div class="space-y-3 text-xs sm:text-sm">
                        <div class="flex justify-between items-center py-2 border-b border-gray-100">
                            <span class="text-gray-500">Status Refund</span>
                            <div>
                                @if($refundStatus === 'refund_selesai')
                                    <span class="px-2.5 py-0.5 rounded-full text-xs font-semibold bg-emerald-50 text-emerald-700">Refund Selesai</span>
                                @elseif($refundStatus === 'menunggu_refund')
                                    <span class="px-2.5 py-0.5 rounded-full text-xs font-semibold bg-amber-50 text-amber-700">Menunggu Refund Admin</span>
                                @else
                                    <span class="px-2.5 py-0.5 rounded-full text-xs font-semibold bg-slate-100 text-slate-700">Tidak Ada Refund</span>
                                @endif
                            </div>
                        </div>

                        <div class="flex justify-between items-center py-2 border-b border-gray-100">
                            <span class="text-gray-500">Nominal Pengembalian</span>
                            <span class="font-bold text-gray-900 text-base tabular-nums">
                                {{ $refundStatus !== 'tidak_ada' ? $order->formatted_total : 'Rp 0' }}
                            </span>
                        </div>

                        @if($order->cancellation_reason)
                            <div class="p-3.5 bg-gray-50 rounded-xl border border-gray-100 text-gray-700">
                                <span class="text-xs font-bold text-gray-500 block mb-1">Catatan / Alasan Pembatalan:</span>
                                <p class="text-xs sm:text-sm">{{ $order->cancellation_reason }}</p>
                            </div>
                        @endif

                        @if($refundStatus === 'refund_selesai' && $refundProof)
                            <div class="pt-2">
                                <span class="text-xs font-bold text-gray-600 block mb-1.5">Bukti Transfer Refund dari Toko:</span>
                                <figure @click="openLightbox('{{ $refundProof }}', 'Bukti Transfer Pengembalian Dana')" class="border border-gray-200 rounded-xl overflow-hidden cursor-zoom-in bg-gray-50 group hover:border-primary-500 transition max-w-sm">
                                    <img src="{{ $refundProof }}" alt="Bukti Refund" loading="lazy" class="w-full max-h-48 object-contain bg-white">
                                    <figcaption class="p-2 text-center text-xs text-gray-500 bg-gray-50 border-t border-gray-100 group-hover:text-primary-600 font-medium flex items-center justify-center gap-1.5">
                                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/></svg>
                                        <span>Klik untuk melihat bukti transfer refund</span>
                                    </figcaption>
                                </figure>
                            </div>
                        @elseif($refundStatus === 'menunggu_refund')
                            <p class="text-xs text-amber-700 bg-amber-50 p-3 rounded-xl border border-amber-200 mt-2">
                                Admin toko sedang memproses pengembalian dana ke rekening Anda. Bukti transfer refund akan muncul di sini setelah dana berhasil dikirim.
                            </p>
                        @endif
                    </div>
                </section>
            @endif

        </div>

        <!-- Right Column: Sticky Payment & Actions Panel -->
        <aside class="space-y-4 sm:space-y-6 lg:sticky lg:top-24">
            
            @php
                $payStatus = strtolower($payment?->status ?? 'belum');
                $isOrderAdvanced = in_array(strtolower($order->status), [
                    'diproses', 'dikonfirmasi', 'siap_kirim', 'dikirim', 'sedang_disewa', 'selesai', 'dikembalikan'
                ]);
                $isPaidVerified = in_array($payStatus, [
                    'terverifikasi', 'dikonfirmasi', 'sukses', 'lunas', 'berhasil'
                ]) || ($isOrderAdvanced && $order->payments()->whereIn('status', ['terverifikasi', 'dikonfirmasi', 'sukses', 'lunas', 'berhasil'])->exists());
                $isPaidWaiting = !$isPaidVerified && (in_array($payStatus, [
                    'menunggu_konfirmasi', 'menunggu_verifikasi', 'pending'
                ]) || $order->status === 'menunggu_verifikasi');

                $activePaymentMethods = ($client?->clientPaymentMethods()->where('is_active', true)->exists())
                    ? $client->clientPaymentMethods()->where('is_active', true)->get()
                    : (($client?->paymentMethods()->exists()) ? $client->paymentMethods : collect());

                $bankMethods = $activePaymentMethods->filter(function($m) {
                    $bankName = strtoupper($m->bank_name ?? '');
                    $type = strtolower($m->type ?? '');
                    $accNum = (string)($m->account_number ?? '');

                    if (empty($accNum)) return false;
                    if ($type === 'qris' || $bankName === 'QRIS') return false;
                    if (str_starts_with($accNum, 'QRIS-')) return false;
                    if (!empty($m->qris_image) && empty($m->bank_name)) return false;

                    return true;
                });

                $qrisMethod = $activePaymentMethods->first(function($m) {
                    return ($m->type ?? '') === 'qris'
                        || strtoupper($m->bank_name ?? '') === 'QRIS'
                        || !empty($m->qris_image)
                        || !empty($m->qris_image_path);
                });

                $firstBankId = $bankMethods->first()?->id ?? '';
                $qrisId = $qrisMethod?->id ?? '';
                $qrisImg = storage_url($qrisMethod?->qris_image ?? $qrisMethod?->qris_image_path);
                $qrisMerchantName = $qrisMethod?->qris_merchant_name ?? $qrisMethod?->account_holder ?? $client->nama_usaha ?? 'BABYRENT MALANG';
                $qrisNmid = $qrisMethod?->account_number;
            @endphp

            <!-- Panel Pembayaran -->
            <section class="bg-white border border-gray-200 rounded-2xl p-4 sm:p-5 shadow-sm"
                     x-data="{
                         ptab: 'bank',
                         bankMethodId: '{{ $firstBankId }}',
                         qrisMethodId: '{{ $qrisId }}',
                         get selectedPaymentMethodId() {
                             return this.ptab === 'qris' ? this.qrisMethodId : this.bankMethodId;
                         }
                     }">
                <h2 class="text-base font-bold text-gray-900 flex items-center gap-2.5 mb-3.5 sm:mb-4">
                    <span class="w-8 h-8 rounded-xl bg-primary-50 text-primary-600 flex items-center justify-center shrink-0 shadow-2xs border border-primary-100">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 10h18M7 15h1m4 0h1m-7 4h12a3 3 0 003-3V8a3 3 0 00-3-3H6a3 3 0 00-3 3v8a3 3 0 003 3z"/></svg>
                    </span>
                    <span>Pembayaran</span>
                </h2>

                @if($isPaidVerified)
                    <div class="p-4 rounded-xl bg-emerald-50 border border-emerald-200 text-emerald-900 mb-4 shadow-sm">
                        <div class="flex items-center gap-2 mb-1">
                            <svg class="w-4 h-4 text-emerald-600 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M5 13l4 4L19 7"/></svg>
                            <strong class="font-bold text-emerald-950">Pembayaran Terverifikasi</strong>
                        </div>
                        <p class="text-xs text-emerald-800">
                            Pembayaran sebesar <b>{{ $order->formatted_total }}</b> telah diverifikasi penuh oleh admin toko.
                        </p>
                        @if($payment?->payment_proof)
                            @php
                                $proofImg = storage_url($payment->payment_proof);
                            @endphp
                            <button type="button" @click="openLightbox('{{ $proofImg }}', 'Bukti Pembayaran')" class="mt-2.5 inline-flex items-center gap-1.5 text-xs font-bold text-emerald-700 hover:text-emerald-800 underline">
                                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/></svg>
                                <span>Lihat Bukti Pembayaran</span>
                            </button>
                        @endif
                    </div>
                @elseif($isPaidWaiting)
                    <div class="p-4 rounded-xl bg-blue-50 border border-blue-200 text-blue-900 mb-4 shadow-sm">
                        <div class="flex items-center gap-2 mb-1">
                            <svg class="w-4 h-4 text-blue-600 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                            <strong class="font-bold text-blue-950">Bukti Pembayaran Diterima</strong>
                        </div>
                        <p class="text-xs text-blue-800">
                            Bukti pembayaran Anda sedang dalam antrean verifikasi oleh tim toko rental.
                        </p>
                        @if($payment?->payment_proof)
                            @php
                                $proofImg = storage_url($payment->payment_proof);
                            @endphp
                            <button type="button" @click="openLightbox('{{ $proofImg }}', 'Bukti Pembayaran Terunggah')" class="mt-2.5 inline-flex items-center gap-1.5 text-xs font-bold text-blue-700 hover:text-blue-800 underline">
                                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/></svg>
                                <span>Lihat Bukti Pembayaran</span>
                            </button>
                        @endif
                    </div>
                @elseif(!$isCancelled)
                    <!-- Belum dibayar: Tampilkan Metode Pembayaran & Upload Form -->
                    <div class="p-3.5 bg-primary-50 border border-dashed border-primary-300 rounded-xl mb-4 flex justify-between items-center">
                        <span class="text-xs text-primary-800 font-medium">Total Yang Harus Dibayar:</span>
                        <b class="text-lg font-extrabold text-primary-700 tracking-tight tabular-nums">{{ $order->formatted_total }}</b>
                    </div>

                    <!-- Payment Tabs -->
                    <div class="flex bg-gray-100 p-1 rounded-xl mb-3 text-xs font-bold">
                        <button type="button" @click="ptab = 'bank'" :class="ptab === 'bank' ? 'bg-white text-primary-600 shadow-xs' : 'text-gray-500 hover:text-gray-900'" class="flex-1 py-2 rounded-lg transition-all text-center">
                            Transfer Bank
                        </button>
                        <button type="button" @click="ptab = 'qris'" :class="ptab === 'qris' ? 'bg-white text-primary-600 shadow-xs' : 'text-gray-500 hover:text-gray-900'" class="flex-1 py-2 rounded-lg transition-all text-center">
                            QRIS
                        </button>
                    </div>

                    <!-- Tab Bank Transfer -->
                    <div x-show="ptab === 'bank'" class="space-y-2 mb-4">
                        @php
                            $bankMethods = $activePaymentMethods->filter(function($m) {
                                $bankName = strtoupper($m->bank_name ?? '');
                                $type = strtolower($m->type ?? '');
                                $accNum = (string)($m->account_number ?? '');

                                if (empty($accNum)) return false;
                                if ($type === 'qris' || $bankName === 'QRIS') return false;
                                if (str_starts_with($accNum, 'QRIS-')) return false;
                                if (!empty($m->qris_image) && empty($m->bank_name)) return false;

                                return true;
                            });
                        @endphp

                        @forelse($bankMethods as $method)
                            @if(!empty($method->account_number))
                                <div @click="bankMethodId = '{{ $method->id }}'"
                                     :class="bankMethodId == '{{ $method->id }}' ? 'ring-2 ring-primary-500 border-primary-500 bg-primary-50/20' : 'border-gray-200 bg-white'"
                                     class="p-3 border rounded-xl flex items-center justify-between gap-3 cursor-pointer transition">
                                    <div class="min-w-0">
                                        <div class="flex items-center gap-2">
                                            <span class="px-2 py-0.5 rounded bg-blue-100 text-blue-800 font-bold text-[11px]">{{ $method->bank_name }}</span>
                                            <b class="font-mono text-gray-900 text-sm tracking-wider">{{ $method->account_number }}</b>
                                        </div>
                                        <small class="text-xs text-gray-500 block mt-0.5">a.n. {{ $method->account_holder ?? $method->account_name }}</small>
                                    </div>
                                    <button type="button" @click.stop="copyToClipboard('{{ str_replace(' ', '', $method->account_number) }}')" class="px-2.5 py-1 text-xs font-bold text-primary-600 hover:bg-primary-50 rounded-lg border border-primary-200 transition">
                                        Salin
                                    </button>
                                </div>
                            @endif
                        @empty
                            <!-- Fallback Mock Bank accounts dari dokumentasi BabyRent Malang -->
                            <div class="p-3 border border-gray-200 rounded-xl flex items-center justify-between gap-3 bg-white">
                                <div>
                                    <div class="flex items-center gap-2">
                                        <span class="px-2 py-0.5 rounded bg-blue-100 text-blue-800 font-bold text-[11px]">BCA</span>
                                        <b class="font-mono text-gray-900 text-sm tracking-wider">8830 4521 77</b>
                                    </div>
                                    <small class="text-xs text-gray-500 block mt-0.5">a.n. {{ $client->nama_usaha ?? 'BabyRent Malang' }}</small>
                                </div>
                                <button type="button" @click="copyToClipboard('8830452177')" class="px-2.5 py-1 text-xs font-bold text-primary-600 hover:bg-primary-50 rounded-lg border border-primary-200 transition">
                                    Salin
                                </button>
                            </div>
                            <div class="p-3 border border-gray-200 rounded-xl flex items-center justify-between gap-3 bg-white">
                                <div>
                                    <div class="flex items-center gap-2">
                                        <span class="px-2 py-0.5 rounded bg-blue-100 text-blue-800 font-bold text-[11px]">BRI</span>
                                        <b class="font-mono text-gray-900 text-sm tracking-wider">0123 01 045678 50 3</b>
                                    </div>
                                    <small class="text-xs text-gray-500 block mt-0.5">a.n. {{ $client->nama_usaha ?? 'BabyRent Malang' }}</small>
                                </div>
                                <button type="button" @click="copyToClipboard('012301045678503')" class="px-2.5 py-1 text-xs font-bold text-primary-600 hover:bg-primary-50 rounded-lg border border-primary-200 transition">
                                    Salin
                                </button>
                            </div>
                        @endforelse
                    </div>

                    <!-- Tab QRIS -->
                    <div x-show="ptab === 'qris'" style="display: none;" class="text-center p-4 border border-gray-200 rounded-xl mb-4 bg-white">
                        @if($qrisImg)
                            <img src="{{ $qrisImg }}" alt="Kode QRIS" loading="lazy" class="w-48 h-48 mx-auto object-contain mb-2 rounded-lg border border-gray-100 p-1 shadow-xs">
                        @else
                            <!-- Dynamic QRIS Placeholder SVG from reference -->
                            <div class="w-44 h-44 mx-auto mb-2 bg-gray-50 p-2 rounded-xl border border-gray-200 flex items-center justify-center">
                                <svg viewBox="0 0 25 25" class="w-full h-full text-gray-900 fill-current" shape-rendering="crispEdges">
                                    <rect width="25" height="25" fill="#fff"/>
                                    <rect x="1" y="1" width="7" height="7"/>
                                    <rect x="2" y="2" width="5" height="5" fill="#fff"/>
                                    <rect x="3" y="3" width="3" height="3"/>
                                    <rect x="17" y="1" width="7" height="7"/>
                                    <rect x="18" y="2" width="5" height="5" fill="#fff"/>
                                    <rect x="19" y="3" width="3" height="3"/>
                                    <rect x="1" y="17" width="7" height="7"/>
                                    <rect x="2" y="18" width="5" height="5" fill="#fff"/>
                                    <rect x="3" y="19" width="3" height="3"/>
                                    <rect x="10" y="2" width="2" height="4"/>
                                    <rect x="13" y="6" width="3" height="3"/>
                                    <rect x="10" y="10" width="5" height="5"/>
                                    <rect x="17" y="12" width="4" height="2"/>
                                    <rect x="11" y="17" width="2" height="4"/>
                                    <rect x="15" y="18" width="5" height="4"/>
                                </svg>
                            </div>
                        @endif

                        @if($qrisNmid && !str_starts_with($qrisNmid, 'QRIS-'))
                            <div class="inline-flex items-center gap-2 px-3 py-1 bg-stone-50 border border-gray-200 rounded-xl text-xs mb-2">
                                <span class="text-gray-500 font-semibold">NMID:</span>
                                <span class="font-mono font-bold text-gray-900 tracking-wider">{{ $qrisNmid }}</span>
                                <button type="button" @click="copyToClipboard('{{ $qrisNmid }}')" class="px-2 py-0.5 rounded text-[11px] font-bold text-primary-600 hover:bg-primary-50 transition border border-primary-200">
                                    Salin
                                </button>
                            </div>
                        @endif

                        <span class="text-xs font-bold text-gray-900 block">{{ $qrisMerchantName }}</span>
                        <small class="text-[11px] text-gray-500 block mt-0.5">Scan dengan BCA Mobile, GoPay, OVO, Dana, atau ShopeePay</small>
                    </div>

                    <!-- Upload Proof Form / Alert -->
                    @if($order->can_upload_payment)
                        <form action="{{ route('customer.orders.payment', $order->id) }}" 
                              method="POST" 
                              enctype="multipart/form-data" 
                              x-data="{
                                  submitting: false,
                                  previewUrl: null,
                                  fileName: '',
                                  isPdf: false,
                                  fileError: '',
                                  onFileChange(event) {
                                      const file = event.target.files[0];
                                      if (!file) return;
                                      const allowed = ['image/jpeg', 'image/png', 'image/jpg', 'application/pdf'];
                                      if (!allowed.includes(file.type)) {
                                          this.fileError = 'Format file harus JPG, PNG, atau PDF.';
                                          this.clearFile();
                                          return;
                                      }
                                      if (file.size > 2 * 1024 * 1024) {
                                          this.fileError = 'Ukuran file maksimal 2MB.';
                                          this.clearFile();
                                          return;
                                      }
                                      this.fileError = '';
                                      this.fileName = file.name;
                                      this.isPdf = file.type === 'application/pdf';
                                      if (this.isPdf) {
                                          this.previewUrl = null;
                                      } else {
                                          const reader = new FileReader();
                                          reader.onload = (e) => { this.previewUrl = e.target.result; };
                                          reader.readAsDataURL(file);
                                      }
                                  },
                                  clearFile() {
                                      this.previewUrl = null;
                                      this.fileName = '';
                                      this.isPdf = false;
                                      if (this.$refs.paymentProofInput) {
                                          this.$refs.paymentProofInput.value = '';
                                      }
                                  }
                              }"
                              @submit="submitting = true"
                              class="pt-3 border-t border-gray-100">
                            @csrf
                            <input type="hidden" name="client_payment_method_id" :value="selectedPaymentMethodId">

                            <div class="mb-2 flex items-center justify-between">
                                <label class="block text-xs font-bold text-gray-800">Unggah Bukti Transfer</label>
                                <span class="text-[11px] text-gray-500">
                                    Tujuan: <strong class="text-primary-600" x-text="ptab === 'qris' ? 'QRIS Toko' : 'Transfer Bank'"></strong>
                                </span>
                            </div>

                            <input x-ref="paymentProofInput"
                                   id="payment_proof_input_{{ $order->id }}"
                                   type="file"
                                   name="payment_proof"
                                   accept="image/jpeg,image/png,image/jpg,application/pdf"
                                   @change="onFileChange($event)"
                                   required
                                   class="sr-only">

                            <div x-show="!previewUrl && !isPdf" class="border border-dashed border-gray-300 rounded-xl p-3 text-center bg-gray-50/70 mb-2.5">
                                <svg class="mx-auto h-7 w-7 text-gray-400 mb-1.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16l4.586-4.586a2 2 0 012.828 0L16 16m-2-2l1.586-1.586a2 2 0 012.828 0L20 14m-6-6h.01M6 20h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z"/>
                                </svg>
                                <label for="payment_proof_input_{{ $order->id }}" class="cursor-pointer inline-flex items-center gap-1.5 bg-white border border-gray-200 hover:border-primary-500 text-xs font-bold text-gray-700 px-3 py-1.5 rounded-lg shadow-2xs transition">
                                    Pilih File Bukti Transfer
                                </label>
                                <p class="text-[10px] text-gray-400 mt-1">JPG, PNG, atau PDF (Maks. 2MB)</p>
                            </div>

                            <div x-show="previewUrl || isPdf" x-cloak class="border border-gray-200 rounded-xl p-2.5 bg-gray-50 mb-2.5 space-y-2">
                                <template x-if="previewUrl">
                                    <img :src="previewUrl" alt="Preview Bukti Transfer" class="w-full max-h-48 object-contain rounded-lg bg-white border border-gray-200">
                                </template>
                                <template x-if="isPdf">
                                    <div class="flex items-center gap-2 p-2.5 rounded-lg bg-white border border-gray-200 text-xs font-semibold text-gray-700">
                                        <svg class="w-5 h-5 text-red-500 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 21h10a2 2 0 002-2V9.414a1 1 0 00-.293-.707l-5.414-5.414A1 1 0 0012.586 3H7a2 2 0 00-2 2v14a2 2 0 002 2z"/></svg>
                                        <span class="truncate" x-text="fileName"></span>
                                    </div>
                                </template>
                                <div class="flex items-center justify-between gap-2 text-[11px]">
                                    <span class="text-gray-600 font-medium truncate" x-text="fileName"></span>
                                    <div class="flex items-center gap-1.5 shrink-0">
                                        <label for="payment_proof_input_{{ $order->id }}" class="cursor-pointer px-2.5 py-1 rounded-lg bg-slate-800 hover:bg-slate-900 text-white font-bold transition">Ganti</label>
                                        <button type="button" @click="clearFile()" class="px-2.5 py-1 rounded-lg bg-red-600 hover:bg-red-700 text-white font-bold transition cursor-pointer">Hapus</button>
                                    </div>
                                </div>
                            </div>

                            <p x-show="fileError" x-cloak x-text="fileError" class="text-xs text-red-600 font-semibold mb-2"></p>

                            <button type="submit" 
                                    :disabled="submitting"
                                    :class="submitting ? 'opacity-70 cursor-not-allowed' : ''"
                                    class="w-full py-2.5 bg-primary-500 hover:bg-primary-600 text-white font-bold rounded-xl text-xs sm:text-sm transition shadow-sm flex items-center justify-center gap-1.5 cursor-pointer">
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-8l-4-4m0 0L8 8m4-4v12"/></svg>
                                <span x-text="submitting ? 'Mengirim Bukti...' : 'Kirim Bukti Pembayaran'"></span>
                            </button>
                        </form>
                    @else
                        @if(!$isPaidVerified && !$isPaidWaiting && !$isCancelled)
                            <div class="p-3 rounded-xl bg-amber-50 border border-amber-200 text-amber-900 text-xs">
                                <strong class="font-bold flex items-center gap-1.5 mb-0.5">
                                    <svg class="w-4 h-4 text-amber-600 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z"/></svg>
                                    <span>Formulir Pembayaran Ditutup</span>
                                </strong>
                                <span>Bukti transfer pembayaran sebelumnya sudah diterima dan sedang menunggu verifikasi toko.</span>
                            </div>
                        @endif
                    @endif
                @endif
            </section>

            <!-- Panel Aksi -->
            <section class="bg-white border border-gray-200 rounded-2xl p-5 shadow-sm">
                <h2 class="text-base font-bold text-gray-900 flex items-center gap-2.5 mb-4">
                    <span class="w-8 h-8 rounded-xl bg-primary-50 text-primary-600 flex items-center justify-center shrink-0 shadow-2xs border border-primary-100">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 10V3L4 14h7v7l9-11h-7z"/></svg>
                    </span>
                    <span>Tindakan Tersedia</span>
                </h2>

                <div class="space-y-3">
                    @if($return && in_array($return->return_status, ['diajukan', 'diproses', 'dalam_pengembalian', 'diterima', 'selesai']))
                        <div class="p-3.5 bg-blue-50 border border-blue-200 rounded-xl text-blue-900 text-xs space-y-1.5">
                            <div class="flex items-center gap-2 font-bold text-blue-950">
                                <svg class="w-4 h-4 text-blue-600 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 10h10a8 8 0 018 8v2M3 10l6 6m-6-6l6-6"/></svg>
                                <span>Pengembalian Barang ({{ ucfirst(str_replace('_', ' ', $return->return_status)) }})</span>
                            </div>
                            <p class="text-blue-800">
                                Metode: <b>{{ $return->return_method === 'kurir' ? 'Ekspedisi / Kurir (' . ($return->courier_name ?? '-') . ')' : 'Antar Langsung ke Toko' }}</b>
                                @if($return->return_method === 'kurir' && $return->tracking_number)
                                    &bull; Resi: <span class="font-mono font-bold">{{ $return->tracking_number }}</span>
                                @endif
                            </p>
                            @if((float) ($return->late_fee_amount ?? 0) > 0)
                                <p class="text-blue-800">
                                    Denda Keterlambatan ({{ $return->late_hours ?? 0 }} jam):
                                    <b class="font-bold tabular-nums">Rp {{ number_format((float) $return->late_fee_amount, 0, ',', '.') }}</b>
                                    ({{ ucfirst(str_replace('_', ' ', $return->late_fee_status ?? 'menunggu_pembayaran')) }})
                                </p>
                            @endif
                            @if($return->late_fee_proof)
                                @php
                                    $feeProofImg = storage_url($return->late_fee_proof);
                                @endphp
                                <button type="button" @click="openLightbox('{{ $feeProofImg }}', 'Bukti Pembayaran Denda')" class="inline-flex items-center gap-1 font-bold text-blue-700 hover:underline pt-1">
                                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/></svg>
                                    <span>Lihat Bukti Pembayaran Denda</span>
                                </button>
                            @endif
                        </div>
                    @endif

                    @if($order->can_pay_late_fee)
                        <button type="button" 
                                @click="lateFeeModalOpen = true" 
                                class="w-full py-2.5 bg-amber-600 hover:bg-amber-700 text-white font-bold rounded-xl text-xs sm:text-sm transition shadow-sm flex items-center justify-center gap-1.5 cursor-pointer">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 9V7a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2m2 4h10a2 2 0 002-2v-6a2 2 0 00-2-2H9a2 2 0 00-2 2v6a2 2 0 002 2zm7-5a2 2 0 11-4 0 2 2 0 014 0z"/></svg>
                            <span>Bayar & Unggah Bukti Denda</span>
                        </button>
                    @endif

                    @if($return && $return->late_fee_status === 'menunggu_verifikasi')
                        <div class="p-3 bg-amber-50 border border-amber-200 rounded-xl text-xs text-amber-800 flex items-start gap-2">
                            <svg class="w-4 h-4 text-amber-600 shrink-0 mt-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                            <div>
                                <p class="font-bold">Bukti Pembayaran Denda Telah Dikirim</p>
                                <p class="text-[11px] mt-0.5">Toko sedang memverifikasi bukti transfer denda Anda.</p>
                            </div>
                        </div>
                    @endif

                    @if($return && $return->late_fee_status === 'ditolak')
                        <div class="p-3 bg-rose-50 border border-rose-200 rounded-xl text-xs text-rose-800 flex items-start gap-2">
                            <svg class="w-4 h-4 text-rose-600 shrink-0 mt-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/></svg>
                            <div>
                                <p class="font-bold">Bukti Pembayaran Denda Ditolak</p>
                                @if($return->late_fee_rejection_reason)
                                    <p class="text-[11px] mt-0.5">Alasan: {{ $return->late_fee_rejection_reason }}</p>
                                @endif
                                <p class="text-[11px] mt-0.5">Silakan unggah ulang bukti pembayaran denda yang sesuai agar pesanan dapat diselesaikan.</p>
                            </div>
                        </div>
                    @endif

                    @if($order->can_cancel)
                        <button type="button" 
                                @click="openCancelModal('{{ $order->order_number ?? ('ORD-' . $order->id) }}', '{{ route('customer.orders.cancel', $order->id) }}')" 
                                class="w-full py-2.5 border border-red-300 text-red-600 hover:bg-red-50 font-bold rounded-xl text-xs sm:text-sm transition flex items-center justify-center gap-1.5">
                            <svg class="w-4 h-4 text-red-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                            <span>Batalkan Pesanan</span>
                        </button>
                    @endif

                    @if($order->can_return)
                        <a href="{{ route('customer.orders.return.form', $order->id) }}" 
                            class="w-full py-2.5 bg-primary-500 hover:bg-primary-600 text-white font-bold rounded-xl text-xs sm:text-sm transition shadow-sm flex items-center justify-center gap-1.5">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 10h10a8 8 0 018 8v2M3 10l6 6m-6-6l6-6"/></svg>
                            <span>Ajukan Pengembalian</span>
                        </a>
                    @endif

                    @if($order->can_receive)
                        <button type="button" 
                                @click="openReceiveModal('{{ $order->order_number ?? ('ORD-' . $order->id) }}', '{{ route('customer.orders.receive', $order->id) }}')" 
                                class="w-full py-2.5 bg-emerald-600 hover:bg-emerald-700 text-white font-bold rounded-xl text-xs sm:text-sm transition shadow-sm flex items-center justify-center gap-1.5">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/></svg>
                            <span>Konfirmasi Terima Barang</span>
                        </button>
                    @endif

                    @if(!$order->can_cancel && !$order->can_return && !$order->can_receive && !$order->can_pay_late_fee && (!isset($return) || $return->late_fee_status !== 'menunggu_verifikasi'))
                        <p class="text-xs text-gray-400 italic text-center py-1">
                            Tidak ada aksi lanjutan yang perlu dilakukan untuk status pesanan ini.
                        </p>
                    @endif

                    <div class="border-t border-gray-100 pt-3">
                        @php
                            $waPhone = preg_replace('/[^0-9]/', '', $client->phone ?? '081234567890');
                            if (str_starts_with($waPhone, '0')) {
                                $waPhone = '62' . substr($waPhone, 1);
                            }
                            $waText = urlencode('Halo ' . ($client->nama_usaha ?? 'Admin') . ', saya ingin bertanya mengenai pesanan saya ' . ($order->order_number ?? ('ORD-' . $order->id)));
                        @endphp
                        <a href="https://wa.me/{{ $waPhone }}?text={{ $waText }}" target="_blank" rel="noopener noreferrer" class="w-full py-2.5 border border-gray-200 bg-white hover:bg-gray-50 text-gray-800 font-bold rounded-xl text-xs sm:text-sm transition flex items-center justify-center gap-2 shadow-2xs">
                            <svg class="w-4 h-4 text-emerald-600 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 12h.01M12 12h.01M16 12h.01M21 12c0 4.418-4.03 8-9 8a9.863 9.863 0 01-4.255-.949L3 20l1.395-3.72C3.512 15.042 3 13.574 3 12c0-4.418 4.03-8 9-8s9 3.582 9 8z"/></svg>
                            <span>Hubungi Toko Rental</span>
                        </a>
                    </div>
                </div>
            </section>

        </aside>

    </div>
</div>
