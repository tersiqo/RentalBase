<div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-8"
    x-data="{
        get grandTotal() {
            let total = 0;
            $wire.selectedItems.forEach(hash => {
                if($wire.cart[hash]) {
                    total += $wire.cart[hash].subtotal;
                }
            });
            return total;
        },
        get selectedCount() {
            let count = 0;
            $wire.selectedItems.forEach(hash => {
                if($wire.cart[hash]) {
                    count += $wire.cart[hash].quantity;
                }
            });
            return count;
        },
        formatRupiah(number) {
            return new Intl.NumberFormat('id-ID').format(number);
        },
        changeQty(hash, delta) {
            let item = $wire.cart[hash];
            if (!item) return;
            
            let newQty = parseInt(item.quantity) + delta;
            if (isNaN(newQty) || newQty < 1) newQty = 1;
            
            item.quantity = newQty;
            item.subtotal = newQty * item.price * item.duration_days;
            
            $wire.updateQuantity(hash, newQty);
        },
        setQty(hash, value) {
            let item = $wire.cart[hash];
            if (!item) return;
            
            let newQty = parseInt(value);
            if (isNaN(newQty) || newQty < 1) newQty = 1;
            
            item.quantity = newQty;
            item.subtotal = newQty * item.price * item.duration_days;
            
            $wire.updateQuantity(hash, newQty);
        },
        init() {
            window.addEventListener('pageshow', (event) => {
                if (event.persisted && typeof $wire !== 'undefined') {
                    $wire.$refresh();
                }
            });
        }
    }">
    <!-- Breadcrumb -->
    <nav class="flex mb-8" aria-label="Breadcrumb">
        <ol class="inline-flex items-center space-x-1 md:space-x-3">
            <li class="inline-flex items-center">
                <a href="{{ route('customer.home', $client->subdomain) }}" wire:navigate class="inline-flex items-center text-sm font-medium text-gray-500 hover:text-primary-600">
                    <svg class="w-4 h-4 mr-2" fill="currentColor" viewBox="0 0 20 20"><path d="M10.707 2.293a1 1 0 00-1.414 0l-7 7a1 1 0 001.414 1.414L4 10.414V17a1 1 0 001 1h2a1 1 0 001-1v-2a1 1 0 011-1h2a1 1 0 011 1v2a1 1 0 001 1h2a1 1 0 001-1v-6.586l.293.293a1 1 0 001.414-1.414l-7-7z"></path></svg>
                    Beranda
                </a>
            </li>
            <li>
                <div class="flex items-center">
                    <svg class="w-5 h-5 text-gray-400" fill="currentColor" viewBox="0 0 20 20"><path fill-rule="evenodd" d="M7.293 14.707a1 1 0 010-1.414L10.586 10 7.293 6.707a1 1 0 011.414-1.414l4 4a1 1 0 010 1.414l-4 4a1 1 0 01-1.414 0z" clip-rule="evenodd"></path></svg>
                    <a href="{{ route('customer.home', $client->subdomain) }}" wire:navigate class="ml-1 text-sm font-medium text-gray-500 hover:text-primary-600 md:ml-2">Katalog</a>
                </div>
            </li>
            <li aria-current="page">
                <div class="flex items-center">
                    <svg class="w-5 h-5 text-gray-400" fill="currentColor" viewBox="0 0 20 20"><path fill-rule="evenodd" d="M7.293 14.707a1 1 0 010-1.414L10.586 10 7.293 6.707a1 1 0 011.414-1.414l4 4a1 1 0 010 1.414l-4 4a1 1 0 01-1.414 0z" clip-rule="evenodd"></path></svg>
                    <span class="ml-1 text-sm font-medium text-gray-400 md:ml-2">Keranjang Sewa</span>
                </div>
            </li>
        </ol>
    </nav>

    <h1 class="text-3xl font-extrabold text-gray-900 mb-8">Keranjang Sewa</h1>

    @if (session('error'))
        <div x-data="{ show: true }" x-show="show" x-init="setTimeout(() => show = false, 4500)" x-transition.opacity.duration.300ms class="mb-6 bg-red-50 border border-red-200 rounded-2xl p-4 text-red-700 text-sm flex justify-between gap-3 items-start">
            <div class="flex gap-3">
                <svg class="w-5 h-5 shrink-0 mt-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"></path></svg>
                <span class="font-medium">{{ session('error') }}</span>
            </div>
            <button type="button" @click="show = false" aria-label="Tutup notifikasi" class="text-red-500 hover:text-red-700 p-1 rounded-lg hover:bg-red-100 transition cursor-pointer shrink-0">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
            </button>
        </div>
    @endif

    @if (session('success'))
        <div x-data="{ show: true }" x-show="show" x-init="setTimeout(() => show = false, 4000)" x-transition.opacity.duration.300ms class="mb-6 bg-emerald-50 border border-emerald-200 rounded-2xl p-4 text-emerald-800 text-sm flex justify-between gap-3 items-center">
            <div class="flex gap-3 items-center">
                <svg class="w-5 h-5 text-emerald-600 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/></svg>
                <span class="font-medium">{{ session('success') }}</span>
            </div>
            <button type="button" @click="show = false" aria-label="Tutup notifikasi" class="text-emerald-600 hover:text-emerald-800 p-1 rounded-lg hover:bg-emerald-100 transition cursor-pointer shrink-0">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
            </button>
        </div>
    @endif

    @if($unavailableItems->isNotEmpty())
        <div role="alert" class="mb-6 rounded-2xl border border-red-200 bg-red-50 p-4 text-sm text-red-800">
            <p class="font-bold">Stok unit berubah untuk periode sewa yang dipilih.</p>
            <ul class="mt-2 list-inside list-disc space-y-1">
                @foreach($unavailableItems as $unavailableItem)
                    <li>{{ $unavailableItem['name'] }}: di keranjang {{ $unavailableItem['quantity'] }} unit, sekarang tersedia {{ $unavailableItem['available_units'] }}.</li>
                @endforeach
            </ul>
            <p class="mt-2 text-xs">Kurangi jumlah atau pilih tanggal sewa lain sebelum melanjutkan.</p>
        </div>
    @endif

    @if($isTenantLocked)
        <div role="alert" class="mb-6 flex items-start gap-3 rounded-2xl border border-amber-200 bg-amber-50 p-4 text-amber-900">
            <svg class="mt-0.5 h-5 w-5 shrink-0 text-amber-600" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/></svg>
            <div>
                <p class="text-sm font-bold">Toko sedang tidak beroperasi</p>
                <p class="mt-1 text-sm">Checkout sementara dinonaktifkan. Barang di keranjang tetap tersimpan dan bisa dipesan kembali saat toko beroperasi.</p>
            </div>
        </div>
    @endif

    @if(empty($cart))
        <div class="bg-white rounded-2xl shadow-sm border border-gray-100 p-12 text-center">
            <div class="w-24 h-24 bg-gray-50 rounded-full flex items-center justify-center mx-auto mb-6">
                <svg class="w-12 h-12 text-gray-300" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 3h2l.4 2M7 13h10l4-8H5.4M7 13L5.4 5M7 13l-2.293 2.293c-.63.63-.184 1.707.707 1.707H17m0 0a2 2 0 100 4 2 2 0 000-4zm-8 2a2 2 0 11-4 0 2 2 0 014 0z"></path>
                </svg>
            </div>
            <h3 class="text-xl font-bold text-gray-900 mb-2">Keranjang kamu masih kosong</h3>
            <p class="text-gray-500 mb-8 max-w-md mx-auto">Mulai cari perlengkapan impianmu dan tambahkan ke keranjang sebelum kehabisan stok tanggal sewa.</p>
            <a href="{{ route('customer.home', $client->subdomain) }}" wire:navigate class="inline-flex items-center justify-center bg-primary-600 hover:bg-primary-700 text-white font-bold py-3 px-8 rounded-xl transition-colors shadow-lg shadow-primary-500/30">
                Eksplorasi Katalog
            </a>
        </div>
    @else
        <!-- Desktop Check All (Optional above cart list) -->
        <div class="hidden lg:flex items-center mb-4 px-2">
            <input type="checkbox" 
                x-on:change="$event.target.checked ? $wire.selectedItems = Object.keys($wire.cart) : $wire.selectedItems = []"
                x-bind:checked="Object.keys($wire.cart).length > 0 && $wire.selectedItems.length === Object.keys($wire.cart).length"
                id="selectAllDesktop" class="w-5 h-5 text-primary-600 bg-gray-100 border-gray-300 rounded focus:ring-primary-500 cursor-pointer">
            <label for="selectAllDesktop" class="ml-3 text-sm font-semibold text-gray-700 cursor-pointer">Pilih Semua</label>
        </div>
        
        <div class="flex flex-col lg:flex-row gap-8 items-start mb-20 lg:mb-0">
            <!-- Cart Items List -->
            <div class="w-full lg:flex-1 space-y-6">
                @foreach($groupedCart as $dateGroup => $items)
                    @php
                        $dates = explode('|', $dateGroup);
                        $start = \Carbon\Carbon::parse($dates[0])->format('d M Y');
                        $end = \Carbon\Carbon::parse($dates[1])->format('d M Y');
                        $groupHashes = $items->pluck('hash')->toJson();
                    @endphp
                    <div x-data="{ groupHashes: {{ $groupHashes }} }" 
                         x-show="groupHashes.some(hash => $wire.cart[hash] !== undefined)" 
                         x-transition.opacity.duration.300ms 
                         class="bg-white rounded-2xl shadow-sm border border-gray-100 overflow-hidden relative group">
                        <!-- Group Header -->
                        <div class="bg-gray-50/90 border-b border-gray-100 px-4 sm:px-6 py-3.5 flex items-center justify-between gap-3">
                            <div class="flex items-center gap-3 sm:gap-4 min-w-0">
                                <!-- Checkbox Centang Seluruh Produk Rentang Tanggal Ini -->
                                <input type="checkbox"
                                       x-bind:checked="groupHashes.length > 0 && groupHashes.every(h => $wire.selectedItems.includes(h))"
                                       x-on:change="
                                           let isChecked = $event.target.checked;
                                           if (isChecked) {
                                               $wire.selectedItems = [...new Set([...$wire.selectedItems, ...groupHashes])];
                                           } else {
                                               $wire.selectedItems = $wire.selectedItems.filter(h => !groupHashes.includes(h));
                                           }
                                       "
                                       title="Centang semua produk dengan jadwal sewa ini"
                                       aria-label="Centang semua produk dengan jadwal sewa ini"
                                       class="w-5 h-5 text-primary-600 bg-white border-gray-300 rounded focus:ring-primary-500 cursor-pointer transition flex-none">

                                <div class="w-8 h-8 rounded-full bg-primary-100 text-primary-600 flex items-center justify-center flex-none">
                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"></path></svg>
                                </div>
                                <div class="min-w-0">
                                    <h4 class="font-bold text-gray-900 leading-tight text-sm sm:text-base">Jadwal Sewa</h4>
                                    <p class="text-xs sm:text-sm text-gray-500 font-medium truncate">{{ $start }} - {{ $end }}</p>
                                </div>
                            </div>
                            <span class="text-xs sm:text-sm font-semibold text-primary-600 bg-primary-50 px-3 py-1 rounded-full flex-none">{{ $items->first()['duration_days'] }} Hari</span>
                        </div>
                        
                        <!-- Items -->
                        <div class="divide-y divide-gray-100">
                            @foreach($items as $item)
                                @php
                                    $hash = $item['hash'];
                                    $isItemUnavailable = (int) ($item['available_units'] ?? 0) < 1 || (int) ($item['quantity'] ?? 1) > (int) ($item['available_units'] ?? 0);
                                @endphp
                                <div wire:key="cart-item-{{ $hash }}" x-data="{ visible: true }" x-show="visible" x-transition.opacity.duration.300ms class="p-4 sm:p-6 transition-all relative flex gap-3 sm:gap-4 {{ $isItemUnavailable ? 'bg-red-50/40 opacity-85' : 'hover:bg-gray-50/50' }}">
                                    
                                    <!-- Checkbox -->
                                    <div class="flex items-start pt-2 sm:pt-4">
                                        <input type="checkbox" wire:model.live="selectedItems" value="{{ $hash }}" class="w-5 h-5 text-primary-600 bg-gray-100 border-gray-300 rounded focus:ring-primary-500 cursor-pointer">
                                    </div>
                                    
                                    <div class="flex-grow flex flex-col sm:flex-row gap-5 relative">
                                        <!-- Remove button -->
                                        <button x-on:click="
                                            visible = false;
                                            setTimeout(() => {
                                                $wire.selectedItems = $wire.selectedItems.filter(id => id !== '{{ $hash }}');
                                                delete $wire.cart['{{ $hash }}'];
                                                $wire.removeItem('{{ $hash }}');
                                            }, 250);
                                        " class="absolute -top-2 -right-2 sm:-top-4 sm:-right-4 text-gray-300 hover:text-red-500 transition-colors p-2" title="Hapus Item">
                                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"></path></svg>
                                        </button>

                                        <!-- Image -->
                                        <div class="w-full sm:w-28 h-28 bg-gray-50 rounded-xl overflow-hidden flex-shrink-0 border border-gray-200 {{ $isItemUnavailable ? 'grayscale' : '' }}">
                                            <img src="{{ $item['main_image'] ? storage_url($item['main_image']) : 'https://placehold.co/400x300/e2e8f0/475569?text=Image' }}" 
                                                 alt="{{ $item['name'] }}" 
                                                 loading="lazy" 
                                                 class="w-full h-full object-cover">
                                        </div>

                                        <!-- Details -->
                                        <div class="flex-grow flex flex-col justify-between">
                                            <div class="pr-8">
                                                <div class="flex items-center flex-wrap gap-2 mb-1">
                                                    <h3 class="text-lg font-bold text-gray-900 leading-tight"><a href="{{ route('customer.product.show', ['subdomain' => $client->subdomain, 'product' => $item['product_id']]) }}" wire:navigate class="hover:text-primary-600">{{ $item['name'] }}</a></h3>
                                                    @if($isItemUnavailable)
                                                        <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-[11px] font-bold bg-red-100 text-red-700 border border-red-200">
                                                            <span class="w-1.5 h-1.5 rounded-full bg-red-500"></span>
                                                            Stok Tidak Tersedia pada Tanggal Tersebut
                                                        </span>
                                                    @endif
                                                </div>
                                                <div class="text-sm text-gray-500 mb-3 flex items-center justify-between flex-wrap gap-2">
                                                    <span>Biaya per hari: Rp {{ number_format($item['price'], 0, ',', '.') }}</span>
                                                    <button type="button" wire:click="openEditDateModal('{{ $hash }}')" class="inline-flex items-center gap-1.5 text-xs font-bold text-primary-600 hover:text-primary-700 bg-primary-50 hover:bg-primary-100 border border-primary-200/60 px-2.5 py-1 rounded-lg transition-colors cursor-pointer">
                                                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"></path></svg>
                                                        <span>Ubah Tanggal</span>
                                                    </button>
                                                </div>
                                            </div>
                                            
                                            <div class="flex items-end justify-between mt-4 sm:mt-0">
                                                <div class="flex items-center gap-2">
                                                    <label class="hidden sm:block text-xs font-semibold text-gray-500 uppercase tracking-wide">Qty</label>
                                                    <div class="flex items-center border border-gray-200 rounded-lg bg-white overflow-hidden shadow-sm">
                                                        <button x-on:click="changeQty('{{ $hash }}', -1)" class="w-8 h-8 flex items-center justify-center text-gray-500 hover:bg-gray-100 hover:text-gray-900 transition-colors" x-bind:disabled="$wire.cart['{{ $hash }}'].quantity <= 1" x-bind:class="$wire.cart['{{ $hash }}'].quantity <= 1 ? 'opacity-50 cursor-not-allowed' : ''">
                                                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M20 12H4"></path></svg>
                                                        </button>
                                                        <input type="number" x-bind:value="$wire.cart['{{ $hash }}'].quantity" x-on:change="setQty('{{ $hash }}', $event.target.value)" min="1" class="w-10 text-center border-0 focus:ring-0 text-sm font-semibold p-0 h-8 bg-transparent">
                                                        <button x-on:click="changeQty('{{ $hash }}', 1)" class="w-8 h-8 flex items-center justify-center text-gray-500 hover:bg-gray-100 hover:text-gray-900 transition-colors">
                                                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"></path></svg>
                                                        </button>
                                                    </div>
                                                </div>
                                                <div class="text-right">
                                                    <div class="text-xs text-gray-500 mb-0.5">Subtotal</div>
                                                    <div class="text-xl font-bold text-primary-600 leading-none" x-text="'Rp ' + formatRupiah($wire.cart['{{ $hash }}'].subtotal)">Rp {{ number_format($item['subtotal'], 0, ',', '.') }}</div>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    </div>
                @endforeach
            </div>

            <!-- Order Summary Sticky Sidebar -->
            <div class="w-full lg:w-96 flex-shrink-0">
                <div class="bg-white rounded-2xl shadow-lg shadow-gray-200/50 border border-gray-100 p-6 lg:sticky lg:top-8">
                    <h2 class="text-lg font-extrabold text-gray-900 mb-6">Ringkasan Sewa</h2>
                    
                    <div class="space-y-4 mb-6 relative">
                        <div class="flex justify-between text-gray-600">
                            <span>Subtotal (<span x-text="selectedCount">{{ $selectedCount }}</span> alat)</span>
                            <span class="font-semibold text-gray-900" x-text="'Rp ' + formatRupiah(grandTotal)">Rp {{ number_format($grandTotal, 0, ',', '.') }}</span>
                        </div>
                    </div>

                    <div class="border-t border-gray-100 pt-4 mb-6">
                        <div class="flex justify-between items-end relative">
                            <span class="text-base font-bold text-gray-900">Total Tagihan</span>
                            <div class="text-right">
                                <span class="block text-2xl font-black text-primary-600 leading-none transition-opacity duration-200" x-text="'Rp ' + formatRupiah(grandTotal)">Rp {{ number_format($grandTotal, 0, ',', '.') }}</span>
                                <span class="text-[10px] text-gray-400 font-medium">*Belum termasuk ongkos kirim/kurir (jika ada)</span>
                            </div>
                        </div>
                    </div>

                    <button wire:click="proceedToCheckout" @disabled($checkoutUnavailable) class="w-full bg-primary-600 text-white font-bold text-lg py-4 px-6 rounded-xl text-center transition-all flex items-center justify-center gap-2"
                        x-bind:class="{{ $checkoutUnavailable ? 'false' : '$wire.selectedItems.length > 0' }} ? 'hover:bg-primary-700 shadow-lg shadow-primary-500/30' : 'opacity-50 cursor-not-allowed shadow-none'"
                        x-bind:disabled="{{ $checkoutUnavailable ? 'true' : 'false' }} || $wire.selectedItems.length === 0">
                        <span>Lanjut Pembayaran <span x-show="$wire.selectedItems.length > 0" x-text="'(' + $wire.selectedItems.length + ')'"></span></span>
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M14 5l7 7m0 0l-7 7m7-7H3"></path></svg>
                    </button>
                    
                    <div class="mt-4 flex items-start gap-2 bg-blue-50/50 p-3 rounded-lg border border-blue-100">
                        <svg class="w-5 h-5 text-blue-500 flex-shrink-0 mt-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z"></path></svg>
                        <p class="text-xs text-blue-800/80 leading-relaxed">
                            Sewa aman bebas deposit tunai cukup dengan verifikasi e-KTP. Transaksi 100% diproses melalui sistem pembayaran resmi.
                        </p>
                    </div>
                </div>
            </div>
        </div>
        
        <!-- Mobile Floating Checkout Bar -->
        <div class="fixed bottom-0 left-0 right-0 bg-white border-t border-gray-200 p-4 z-50 lg:hidden shadow-[0_-4px_6px_-1px_rgba(0,0,0,0.05)]">
            <div class="flex justify-between items-center max-w-7xl mx-auto relative">
                <div class="flex items-center gap-3">
                    <input type="checkbox" 
                        x-on:change="$event.target.checked ? $wire.selectedItems = Object.keys($wire.cart) : $wire.selectedItems = []"
                        x-bind:checked="Object.keys($wire.cart).length > 0 && $wire.selectedItems.length === Object.keys($wire.cart).length"
                        id="selectAllMobile" class="w-5 h-5 text-primary-600 bg-gray-100 border-gray-300 rounded focus:ring-primary-500 cursor-pointer">
                    <div>
                        <div class="text-[10px] text-gray-500 font-medium">Semua</div>
                        <div class="text-base font-bold text-primary-600 leading-none mt-0.5 transition-opacity duration-200" x-text="'Rp ' + formatRupiah(grandTotal)">Rp {{ number_format($grandTotal, 0, ',', '.') }}</div>
                    </div>
                </div>
                <button wire:click="proceedToCheckout" @disabled($checkoutUnavailable) class="bg-primary-600 text-white font-bold py-2.5 px-6 rounded-xl transition-all"
                    x-bind:class="{{ $checkoutUnavailable ? 'false' : '$wire.selectedItems.length > 0' }} ? 'hover:bg-primary-700 shadow-md shadow-primary-500/30' : 'opacity-50 cursor-not-allowed shadow-none'"
                    x-bind:disabled="{{ $checkoutUnavailable ? 'true' : 'false' }} || $wire.selectedItems.length === 0">
                    <span>Checkout <span x-show="$wire.selectedItems.length > 0" x-text="'(' + $wire.selectedItems.length + ')'"></span></span>
                </button>
            </div>
        </div>
    @endif

    <!-- Edit Rental Date Modal -->
    @if($showEditDateModal && $editingItem)
        <div class="fixed inset-0 z-50 overflow-y-auto" aria-labelledby="edit-date-modal-title" role="dialog" aria-modal="true">
            <div class="flex items-end justify-center min-h-screen pt-4 px-4 pb-20 text-center sm:block sm:p-0">
                <div class="fixed inset-0 bg-gray-900/75 transition-opacity backdrop-blur-sm z-0" wire:click="closeEditDateModal"></div>

                <span class="hidden sm:inline-block sm:align-middle sm:h-screen" aria-hidden="true">&#8203;</span>

                <div class="relative z-10 inline-block align-bottom bg-white rounded-2xl text-left overflow-hidden shadow-2xl transform transition-all sm:my-8 sm:align-middle sm:max-w-lg w-full border border-gray-100">
                    <div class="bg-white px-4 pt-5 pb-4 sm:p-6 sm:pb-4">
                        <div class="flex justify-between items-start mb-5">
                            <h3 class="text-xl leading-6 font-bold text-gray-900" id="edit-date-modal-title">Ubah Tanggal Sewa</h3>
                            <button type="button" wire:click="closeEditDateModal" class="text-gray-400 hover:text-gray-500 transition-colors">
                                <span class="sr-only">Tutup</span>
                                <svg class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                                </svg>
                            </button>
                        </div>

                        <!-- Product Summary -->
                        <div class="flex items-center gap-4 p-3 bg-gray-50 rounded-xl mb-6">
                            <div class="w-16 h-16 bg-white rounded-lg flex items-center justify-center border border-gray-200 overflow-hidden shrink-0">
                                <img src="{{ $editingItem['main_image'] ? storage_url($editingItem['main_image']) : 'https://placehold.co/100x100/e2e8f0/475569?text=IMG' }}" 
                                     alt="{{ $editingItem['name'] }}" 
                                     loading="lazy" 
                                     class="w-full h-full object-cover">
                            </div>
                            <div>
                                <h4 class="font-bold text-gray-900 line-clamp-1">{{ $editingItem['name'] }}</h4>
                                <p class="text-sm text-primary-600 font-medium">Rp {{ number_format($editingItem['price'], 0, ',', '.') }} <span class="text-gray-500 text-xs">/ hari · Jumlah: {{ $editingItem['quantity'] }} unit</span></p>
                            </div>
                        </div>

                        <div class="space-y-4">
                            <!-- Date Pickers -->
                            <div class="grid grid-cols-2 gap-4">
                                <div>
                                    <label class="block text-sm font-semibold text-gray-700 mb-1">Tanggal Mulai</label>
                                    <input type="date" wire:model.live="editingStartDate" wire:change="checkEditingAvailability" min="{{ date('Y-m-d') }}" class="w-full rounded-lg border-gray-300 shadow-sm focus:border-primary-500 focus:ring-primary-500 sm:text-sm">
                                </div>
                                <div>
                                    <label class="block text-sm font-semibold text-gray-700 mb-1">Tanggal Selesai</label>
                                    <input type="date" wire:model.live="editingEndDate" wire:change="checkEditingAvailability" min="{{ $editingStartDate ? \Carbon\Carbon::parse($editingStartDate)->addDay()->format('Y-m-d') : date('Y-m-d', strtotime('+1 day')) }}" class="w-full rounded-lg border-gray-300 shadow-sm focus:border-primary-500 focus:ring-primary-500 sm:text-sm">
                                </div>
                            </div>

                            <!-- Availability Banner -->
                            <div>
                                @if($editingAvailableUnits >= $editingItem['quantity'])
                                    <div class="flex items-center gap-2 text-xs font-semibold text-emerald-700 bg-emerald-50 border border-emerald-200 rounded-lg px-3 py-2">
                                        <span class="w-2 h-2 rounded-full bg-emerald-500 shrink-0"></span>
                                        <span>Tersedia <strong>{{ $editingAvailableUnits }} unit</strong> pada rentang tanggal baru ini.</span>
                                    </div>
                                @else
                                    <div class="flex items-center gap-2 text-xs font-semibold text-red-700 bg-red-50 border border-red-200 rounded-lg px-3 py-2">
                                        <span class="w-2 h-2 rounded-full bg-red-500 shrink-0"></span>
                                        <span>Stok tidak mencukupi untuk {{ $editingItem['quantity'] }} unit (tersisa {{ $editingAvailableUnits }} unit).</span>
                                    </div>
                                @endif
                            </div>

                            @if($editingErrorMessage)
                                <div class="text-xs font-semibold text-red-700 bg-red-50 border border-red-200 rounded-lg px-3 py-2">
                                    {{ $editingErrorMessage }}
                                </div>
                            @endif

                            @php
                                $eStart = $editingStartDate ? \Carbon\Carbon::parse($editingStartDate) : null;
                                $eEnd = $editingEndDate ? \Carbon\Carbon::parse($editingEndDate) : null;
                                $eDur = ($eStart && $eEnd && $eEnd->gt($eStart)) ? max(1, (int) $eStart->diffInDays($eEnd)) : 0;
                                $eSubtotal = $eDur * $editingItem['price'] * $editingItem['quantity'];
                            @endphp

                            <!-- Calculation Auto-Update -->
                            <div class="bg-primary-50 border border-primary-100 p-4 rounded-xl mt-6">
                                <div class="flex justify-between items-center mb-1">
                                    <span class="text-sm text-primary-800">Durasi Baru:</span>
                                    <span class="font-bold text-primary-900">{{ $eDur }} Hari</span>
                                </div>
                                <div class="flex justify-between items-center">
                                    <span class="text-sm text-primary-800">Kuantitas:</span>
                                    <span class="font-bold text-primary-900">{{ $editingItem['quantity'] }} Unit</span>
                                </div>
                                <hr class="border-primary-200 my-2">
                                <div class="flex justify-between items-end">
                                    <span class="text-sm font-bold text-primary-900">Subtotal Baru:</span>
                                    <span class="text-2xl font-black text-primary-600">Rp {{ number_format($eSubtotal, 0, ',', '.') }}</span>
                                </div>
                            </div>
                        </div>
                    </div>
                    
                    <div class="bg-gray-50 px-4 py-4 sm:px-6 flex flex-col-reverse sm:flex-row sm:justify-end gap-2 border-t border-gray-100">
                        <button type="button" wire:click="closeEditDateModal" class="mt-3 w-full inline-flex justify-center rounded-lg border border-gray-300 shadow-sm px-4 py-2.5 bg-white text-base font-medium text-gray-700 hover:bg-gray-50 focus:outline-none sm:mt-0 sm:w-auto sm:text-sm transition-colors">
                            Batal
                        </button>
                        <button type="button" wire:click="saveEditedDate" 
                                @if($editingAvailableUnits < $editingItem['quantity'] || $eDur < 1) disabled @endif
                                class="w-full inline-flex justify-center items-center rounded-lg border border-transparent shadow-sm px-4 py-2.5 bg-primary-600 text-base font-medium text-white hover:bg-primary-700 focus:outline-none sm:w-auto sm:text-sm transition-colors @if($editingAvailableUnits < $editingItem['quantity'] || $eDur < 1) opacity-50 cursor-not-allowed @endif">
                            <span wire:loading.remove wire:target="saveEditedDate">Simpan Perubahan</span>
                            <span wire:loading wire:target="saveEditedDate" class="flex items-center gap-2">
                                <svg class="animate-spin h-4 w-4 text-white" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path></svg>
                                Memproses...
                            </span>
                        </button>
                    </div>
                </div>
            </div>
        </div>
    @endif
</div>
