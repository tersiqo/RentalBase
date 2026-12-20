@php
    $nowWib = now()->timezone('Asia/Jakarta');
    $minute = (int) $nowWib->format('i');
    $roundedWib = $nowWib->copy()->second(0);
    if ($minute === 0 || $minute === 30) {
        // already on slot
    } elseif ($minute < 30) {
        $roundedWib->minute(30);
    } else {
        $roundedWib->addHour()->minute(0);
    }

    $defaultStartDate = old('start_date', $roundedWib->format('Y-m-d'));
    $defaultEndDate = old('end_date', $roundedWib->copy()->addDay()->format('Y-m-d'));
    $defaultRentalTime = old('rental_time', $roundedWib->format('H:i'));
    $shouldAutoOpenManualModal = $errors->any() && old('_manual_order_form') === '1';

    $oldItems = old('items');
    if (! is_array($oldItems) || count($oldItems) === 0) {
        $oldItems = [['product_id' => '', 'quantity' => 1]];
    }

    $productsJson = ($manualProducts ?? collect())->map(fn ($p) => [
        'id' => (int) $p->id,
        'name' => $p->name,
        'price' => (float) $p->rental_price_per_day,
        'stock' => (int) ($p->available_units_count ?? 0),
    ])->values();
@endphp

<script>
window.manualOrderModal = function(config) {
    return {
        open: Boolean(config.openInitially),
        submitting: false,
        products: config.products || [],
        customersUrl: config.customersUrl,
        availabilityUrl: config.availabilityUrl,

        customerMode: config.initialCustomerMode || 'new',
        customerName: config.initialCustomerName || '',
        customerSearch: '',
        customerResults: [],
        searchingCustomers: false,
        selectedCustomer: config.initialExistingUserId ? { id: config.initialExistingUserId, name: 'Customer Terpilih', phone: '-', display_email: '-' } : null,

        startDate: config.initialStartDate,
        endDate: config.initialEndDate,
        rentalTime: config.initialRentalTime || '09:00',
        availabilityMap: {},
        loadingAvailability: false,

        items: (config.initialItems || [{ product_id: '', quantity: 1 }]).map(i => ({
            product_id: String(i.product_id || ''),
            quantity: Math.max(1, parseInt(i.quantity || 1, 10)),
        })),

        shippingMethod: config.initialShippingMethod || 'ambil_toko',
        paymentStatus: config.initialPaymentStatus || 'cash_paid',
        attachKtp: Boolean(config.initialAttachKtp),
        ktpFullName: config.initialKtpFullName || '',

        init() {
            if (this.open) {
                this.fetchAvailability();
            }
        },

        openModal() {
            this.open = true;
            this.fetchAvailability();
        },

        closeModal() {
            this.open = false;
        },

        onStartDateChange() {
            if (this.startDate && (!this.endDate || this.endDate <= this.startDate)) {
                this.endDate = this.minEndDate;
            }
            this.fetchAvailability();
        },

        get minEndDate() {
            if (!this.startDate) return '';
            const d = new Date(this.startDate + 'T00:00:00');
            d.setDate(d.getDate() + 1);
            const y = d.getFullYear();
            const m = String(d.getMonth() + 1).padStart(2, '0');
            const day = String(d.getDate()).padStart(2, '0');
            return `${y}-${m}-${day}`;
        },

        get durationDays() {
            if (!this.startDate || !this.endDate) return 1;
            const s = new Date(this.startDate + 'T00:00:00');
            const e = new Date(this.endDate + 'T00:00:00');
            const diff = Math.round((e - s) / 86400000);
            return diff > 0 ? diff : 1;
        },

        get totalQuantity() {
            return this.items.reduce((sum, r) => sum + Math.max(0, parseInt(r.quantity || 0, 10)), 0);
        },

        get grandTotal() {
            return this.items.reduce((sum, r) => sum + this.rowSubtotal(r), 0);
        },

        findProduct(productId) {
            return this.products.find(p => String(p.id) === String(productId));
        },

        rowSubtotal(row) {
            const p = this.findProduct(row.product_id);
            if (!p) return 0;
            return this.durationDays * p.price * Math.max(1, parseInt(row.quantity || 1, 10));
        },

        getAvailable(productId) {
            if (this.availabilityMap[productId] !== undefined) {
                return this.availabilityMap[productId];
            }
            const p = this.findProduct(productId);
            return p ? p.stock : 0;
        },

        isDuplicateProduct(productId, currentIdx) {
            if (!productId) return false;
            return this.items.some((r, idx) => idx !== currentIdx && String(r.product_id) === String(productId));
        },

        addRow() {
            this.items.push({ product_id: '', quantity: 1 });
        },

        removeRow(idx) {
            if (this.items.length > 1) {
                this.items.splice(idx, 1);
            }
        },

        selectCustomer(cust) {
            this.selectedCustomer = cust;
            if (!this.ktpFullName) {
                this.ktpFullName = cust.name;
            }
        },

        async searchCustomers() {
            this.searchingCustomers = true;
            try {
                const url = `${this.customersUrl}?q=${encodeURIComponent(this.customerSearch || '')}`;
                const res = await fetch(url, { headers: { 'Accept': 'application/json' } });
                if (res.ok) {
                    const data = await res.json();
                    this.customerResults = data.customers || [];
                }
            } catch (e) {
                console.error(e);
            } finally {
                this.searchingCustomers = false;
            }
        },

        async fetchAvailability() {
            if (!this.startDate || !this.endDate || this.endDate <= this.startDate) return;
            this.loadingAvailability = true;
            try {
                const params = new URLSearchParams({
                    start_date: this.startDate,
                    end_date: this.endDate,
                    rental_time: this.rentalTime,
                });
                const res = await fetch(`${this.availabilityUrl}?${params.toString()}`, { headers: { 'Accept': 'application/json' } });
                if (res.ok) {
                    const data = await res.json();
                    this.availabilityMap = data.availability || {};
                }
            } catch (e) {
                console.error(e);
            } finally {
                this.loadingAvailability = false;
            }
        },

        formatRupiah(value) {
            return 'Rp ' + Number(value || 0).toLocaleString('id-ID');
        },
    };
};
</script>

<div x-data="manualOrderModal({
        openInitially: @js($shouldAutoOpenManualModal),
        products: @js($productsJson),
        customersUrl: @js(route('admin.orders.manual.customers')),
        availabilityUrl: @js(route('admin.orders.manual.availability')),
        initialCustomerMode: @js(old('customer_mode', 'new')),
        initialExistingUserId: @js(old('existing_user_id', '')),
        initialCustomerName: @js(old('customer_name', '')),
        initialStartDate: @js($defaultStartDate),
        initialEndDate: @js($defaultEndDate),
        initialRentalTime: @js($defaultRentalTime),
        initialItems: @js(array_values($oldItems)),
        initialShippingMethod: @js(old('shipping_method', \App\Models\Order::SHIPPING_AMBIL_TOKO)),
        initialPaymentStatus: @js(old('payment_status', 'cash_paid')),
        initialAttachKtp: @js((bool) old('attach_ktp', false)),
        initialKtpFullName: @js(old('ktp_full_name', '')),
    })"
    @open-manual-order-modal.window="openModal()"
    @keydown.escape.window="if (open) closeModal()"
    x-show="open"
    x-cloak
    class="fixed inset-0 z-50 overflow-y-auto"
    aria-labelledby="manual-order-modal-title"
    role="dialog"
    aria-modal="true">

    {{-- Backdrop --}}
    <div x-show="open"
         x-transition:enter="ease-out duration-200"
         x-transition:enter-start="opacity-0"
         x-transition:enter-end="opacity-100"
         x-transition:leave="ease-in duration-150"
         x-transition:leave-start="opacity-100"
         x-transition:leave-end="opacity-0"
         @click="closeModal()"
         class="fixed inset-0 bg-slate-900/50 backdrop-blur-xs transition-opacity"
         aria-hidden="true"></div>

    <div class="flex min-h-full items-center justify-center p-4 text-center sm:p-6">
        <div x-show="open"
             x-transition:enter="ease-out duration-200"
             x-transition:enter-start="opacity-0 translate-y-4 sm:translate-y-0 sm:scale-95"
             x-transition:enter-end="opacity-100 translate-y-0 sm:scale-100"
             x-transition:leave="ease-in duration-150"
             x-transition:leave-start="opacity-100 translate-y-0 sm:scale-100"
             x-transition:leave-end="opacity-0 translate-y-4 sm:translate-y-0 sm:scale-95"
             @click.stop
             class="relative z-10 w-full max-w-3xl bg-white rounded-2xl text-left shadow-2xl border border-gray-100 overflow-hidden flex flex-col max-h-[90vh]">

            <form method="POST"
                  action="{{ route('admin.orders.manual.store') }}"
                  enctype="multipart/form-data"
                  @submit="submitting = true"
                  class="flex flex-col max-h-[90vh]">
                @csrf
                <input type="hidden" name="_manual_order_form" value="1">
                <input type="hidden" name="customer_mode" :value="customerMode">
                <input type="hidden" name="existing_user_id" :value="selectedCustomer ? selectedCustomer.id : ''">

                {{-- Sticky Header --}}
                <div class="px-6 py-4 border-b border-gray-100 flex items-center justify-between bg-white shrink-0">
                    <div class="flex items-center gap-3">
                        <div class="w-10 h-10 rounded-xl bg-orange-50 text-orange-500 flex items-center justify-center shrink-0">
                            <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/>
                            </svg>
                        </div>
                        <div>
                            <h3 class="text-base sm:text-lg font-extrabold text-gray-900" id="manual-order-modal-title">Catat Reservasi Manual</h3>
                            <p class="text-xs text-gray-500">Input pesanan pelanggan walk-in di toko atau pemesanan via WhatsApp.</p>
                        </div>
                    </div>
                    <button type="button"
                            @click="closeModal()"
                            class="text-gray-400 hover:text-gray-600 p-1.5 rounded-lg hover:bg-gray-100 transition cursor-pointer">
                        <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12"/>
                        </svg>
                    </button>
                </div>

                {{-- Scrollable Body --}}
                <div class="p-5 sm:p-6 space-y-5 overflow-y-auto bg-stone-50/50 flex-1">

                    {{-- Server Validation Errors --}}
                    @if($shouldAutoOpenManualModal)
                        <div class="p-3.5 bg-rose-50 border border-rose-200 rounded-xl text-xs text-rose-800 space-y-1">
                            <p class="font-bold text-rose-900">Periksa kembali isian reservasi manual:</p>
                            <ul class="list-disc list-inside space-y-0.5">
                                @foreach($errors->all() as $error)
                                    <li>{{ $error }}</li>
                                @endforeach
                            </ul>
                        </div>
                    @endif

                    {{-- Kartu 1: Data Penyewa --}}
                    <div class="bg-white rounded-2xl border border-gray-200/80 p-4 sm:p-5 shadow-2xs space-y-4">
                        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2.5 pb-3 border-b border-gray-100">
                            <div class="flex items-center gap-2">
                                <span class="w-6 h-6 rounded-lg bg-orange-500 text-white text-xs font-extrabold flex items-center justify-center">1</span>
                                <h4 class="text-sm font-bold text-gray-900">Data Penyewa</h4>
                            </div>

                            {{-- Segmented Pill Toggle --}}
                            <div class="inline-flex p-1 bg-gray-100 rounded-xl self-start sm:self-auto">
                                <button type="button"
                                        @click="customerMode = 'new'"
                                        :class="customerMode === 'new' ? 'bg-white text-gray-900 shadow-xs' : 'text-gray-500 hover:text-gray-700'"
                                        class="px-3 py-1.5 rounded-lg text-xs font-bold transition cursor-pointer">
                                    Customer Baru
                                </button>
                                <button type="button"
                                        @click="customerMode = 'existing'; if (customerResults.length === 0) searchCustomers()"
                                        :class="customerMode === 'existing' ? 'bg-white text-gray-900 shadow-xs' : 'text-gray-500 hover:text-gray-700'"
                                        class="px-3 py-1.5 rounded-lg text-xs font-bold transition cursor-pointer">
                                    Customer Terdaftar
                                </button>
                            </div>
                        </div>

                        {{-- Mode Customer Baru --}}
                        <div x-show="customerMode === 'new'" class="space-y-3">
                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                                <div>
                                    <label class="block text-xs font-bold text-gray-700 mb-1">
                                        Nama Lengkap <span class="text-rose-500">*</span>
                                    </label>
                                    <input type="text"
                                           name="customer_name"
                                           x-model="customerName"
                                           :required="customerMode === 'new'"
                                           :disabled="customerMode !== 'new'"
                                           placeholder="Contoh: Ibu Rina Wijaya"
                                           class="w-full px-3.5 py-2 text-sm bg-white border border-gray-200 rounded-xl focus:outline-none focus:ring-2 focus:ring-orange-500/20 focus:border-orange-500 transition">
                                </div>
                                <div>
                                    <label class="block text-xs font-bold text-gray-700 mb-1">
                                        Nomor HP / WhatsApp <span class="text-rose-500">*</span>
                                    </label>
                                    <input type="tel"
                                           name="customer_phone"
                                           inputmode="tel"
                                           oninput="this.value = this.value.replace(/(?!^\+)[^0-9]/g, '')"
                                           value="{{ old('customer_phone') }}"
                                           :required="customerMode === 'new'"
                                           :disabled="customerMode !== 'new'"
                                           placeholder="Contoh: 081234567890"
                                           class="w-full px-3.5 py-2 text-sm bg-white border border-gray-200 rounded-xl focus:outline-none focus:ring-2 focus:ring-orange-500/20 focus:border-orange-500 transition">
                                </div>
                            </div>
                            <div>
                                <label class="block text-xs font-bold text-gray-700 mb-1">
                                    Email <span class="text-gray-400 font-normal">(Opsional)</span>
                                </label>
                                <input type="email"
                                       name="customer_email"
                                       value="{{ old('customer_email') }}"
                                       :disabled="customerMode !== 'new'"
                                       placeholder="Kosongkan jika pelanggan tidak menyebutkan email"
                                       class="w-full px-3.5 py-2 text-sm bg-white border border-gray-200 rounded-xl focus:outline-none focus:ring-2 focus:ring-orange-500/20 focus:border-orange-500 transition">
                                <p class="text-[11px] text-gray-400 mt-1">Jika No. HP atau email sudah pernah terdaftar, sistem otomatis memakai akun customer yang sama.</p>
                            </div>
                        </div>

                        {{-- Mode Customer Terdaftar --}}
                        <div x-show="customerMode === 'existing'" x-cloak class="space-y-3">
                            <template x-if="!selectedCustomer">
                                <div class="space-y-2">
                                    <label class="block text-xs font-bold text-gray-700">
                                        Cari Customer Terdaftar <span class="text-rose-500">*</span>
                                    </label>
                                    <div class="relative">
                                        <input type="text"
                                               x-model="customerSearch"
                                               @input.debounce.300ms="searchCustomers()"
                                               placeholder="Ketik nama, no. HP, atau email customer..."
                                               class="w-full pl-9 pr-3.5 py-2 text-sm bg-white border border-gray-200 rounded-xl focus:outline-none focus:ring-2 focus:ring-orange-500/20 focus:border-orange-500 transition">
                                        <svg class="w-4 h-4 text-gray-400 absolute left-3 top-2.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                            <path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/>
                                        </svg>
                                    </div>

                                    <div class="border border-gray-200 rounded-xl max-h-44 overflow-y-auto divide-y divide-gray-100 bg-white">
                                        <div x-show="searchingCustomers" class="p-3 text-xs text-gray-400 text-center">Mencari customer...</div>
                                        <template x-for="cust in customerResults" :key="cust.id">
                                            <button type="button"
                                                    @click="selectCustomer(cust)"
                                                    class="w-full px-3.5 py-2.5 text-left hover:bg-orange-50/60 transition flex items-center justify-between gap-2 cursor-pointer">
                                                <div class="min-w-0">
                                                    <p class="text-xs font-bold text-gray-900 truncate" x-text="cust.name"></p>
                                                    <p class="text-[11px] text-gray-500 truncate">
                                                        <span x-text="cust.phone"></span> &bull; <span x-text="cust.display_email"></span>
                                                    </p>
                                                </div>
                                                <span class="text-[11px] font-bold text-orange-600 shrink-0">Pilih</span>
                                            </button>
                                        </template>
                                        <div x-show="!searchingCustomers && customerResults.length === 0" class="p-3 text-xs text-gray-400 text-center">
                                            Tidak ada customer cocok. Gunakan tab "Customer Baru".
                                        </div>
                                    </div>
                                </div>
                            </template>

                            <template x-if="selectedCustomer">
                                <div class="p-3.5 rounded-xl bg-orange-50/70 border border-orange-200 flex items-center justify-between gap-3">
                                    <div class="min-w-0">
                                        <p class="text-xs font-bold text-gray-900 truncate" x-text="selectedCustomer.name"></p>
                                        <p class="text-[11px] text-gray-600 truncate">
                                            <span x-text="selectedCustomer.phone"></span> &bull; <span x-text="selectedCustomer.display_email"></span>
                                        </p>
                                    </div>
                                    <button type="button"
                                            @click="selectedCustomer = null"
                                            class="px-3 py-1 bg-white border border-orange-200 text-orange-700 hover:bg-orange-100 rounded-lg text-xs font-bold shrink-0 cursor-pointer">
                                        Ganti
                                    </button>
                                </div>
                            </template>
                        </div>
                    </div>

                    {{-- Kartu 2: Jadwal Sewa & Daftar Barang --}}
                    <div class="bg-white rounded-2xl border border-gray-200/80 p-4 sm:p-5 shadow-2xs space-y-4">
                        <div class="flex flex-wrap items-center justify-between gap-2 pb-3 border-b border-gray-100">
                            <div class="flex items-center gap-2">
                                <span class="w-6 h-6 rounded-lg bg-orange-500 text-white text-xs font-extrabold flex items-center justify-center">2</span>
                                <h4 class="text-sm font-bold text-gray-900">Jadwal Sewa &amp; Daftar Barang</h4>
                            </div>
                            <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-[11px] font-bold bg-orange-50 text-orange-700 border border-orange-200/70">
                                Durasi Sewa: <span x-text="durationDays"></span> Hari
                            </span>
                        </div>

                        <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                            <div>
                                <label class="block text-xs font-bold text-gray-700 mb-1">
                                    Tanggal Mulai <span class="text-rose-500">*</span>
                                </label>
                                <input type="date"
                                       name="start_date"
                                       x-model="startDate"
                                       min="{{ now()->timezone('Asia/Jakarta')->format('Y-m-d') }}"
                                       @change="onStartDateChange()"
                                       required
                                       class="w-full px-3 py-2 text-sm bg-white border border-gray-200 rounded-xl focus:outline-none focus:ring-2 focus:ring-orange-500/20 focus:border-orange-500 transition">
                            </div>
                            <div>
                                <label class="block text-xs font-bold text-gray-700 mb-1">
                                    Tanggal Selesai <span class="text-rose-500">*</span>
                                </label>
                                <input type="date"
                                       name="end_date"
                                       x-model="endDate"
                                       :min="minEndDate"
                                       @change="fetchAvailability()"
                                       required
                                       class="w-full px-3 py-2 text-sm bg-white border border-gray-200 rounded-xl focus:outline-none focus:ring-2 focus:ring-orange-500/20 focus:border-orange-500 transition">
                            </div>
                            <div>
                                <label class="block text-xs font-bold text-gray-700 mb-1">
                                    Jam Mulai (WIB) <span class="text-rose-500">*</span>
                                </label>
                                <select name="rental_time"
                                        x-model="rentalTime"
                                        @change="fetchAvailability()"
                                        required
                                        class="w-full px-3 py-2 text-sm bg-white border border-gray-200 rounded-xl focus:outline-none focus:ring-2 focus:ring-orange-500/20 focus:border-orange-500 transition">
                                    @for($h = 0; $h < 24; $h++)
                                        @foreach(['00', '30'] as $m)
                                            @php $timeSlot = sprintf('%02d:%s', $h, $m); @endphp
                                            <option value="{{ $timeSlot }}">{{ $timeSlot }} WIB</option>
                                        @endforeach
                                    @endfor
                                </select>
                            </div>
                        </div>

                        {{-- Baris Produk --}}
                        <div class="space-y-2.5">
                            <template x-for="(row, idx) in items" :key="idx">
                                <div class="p-3 rounded-xl border bg-stone-50/70 space-y-2"
                                     :class="isDuplicateProduct(row.product_id, idx) ? 'border-rose-300 bg-rose-50/40' : 'border-gray-200'">
                                    <div class="flex flex-col sm:flex-row sm:items-center gap-2.5">
                                        <div class="flex-1 min-w-0">
                                            <select :name="`items[${idx}][product_id]`"
                                                    x-model="row.product_id"
                                                    required
                                                    class="w-full px-3 py-2 text-xs sm:text-sm bg-white border border-gray-200 rounded-xl focus:outline-none focus:ring-2 focus:ring-orange-500/20 focus:border-orange-500">
                                                <option value="">-- Pilih Produk --</option>
                                                @foreach(($manualProducts ?? collect()) as $prod)
                                                    <option value="{{ $prod->id }}">
                                                        {{ $prod->name }} &mdash; Rp {{ number_format((float) $prod->rental_price_per_day, 0, ',', '.') }}/hari
                                                    </option>
                                                @endforeach
                                            </select>
                                        </div>

                                        {{-- Qty Stepper --}}
                                        <div class="flex items-center justify-between sm:justify-end gap-3 shrink-0">
                                            <div class="inline-flex items-center border border-gray-200 rounded-xl bg-white overflow-hidden">
                                                <button type="button"
                                                        @click="if (row.quantity > 1) row.quantity--"
                                                        class="px-2.5 py-1.5 text-gray-600 hover:bg-gray-100 text-xs font-bold cursor-pointer">
                                                    &minus;
                                                </button>
                                                <input type="number"
                                                       :name="`items[${idx}][quantity]`"
                                                       x-model.number="row.quantity"
                                                       min="1"
                                                       required
                                                       class="w-11 text-center text-xs font-bold text-gray-900 border-x border-gray-200 py-1.5 focus:outline-none">
                                                <button type="button"
                                                        @click="row.quantity++"
                                                        class="px-2.5 py-1.5 text-gray-600 hover:bg-gray-100 text-xs font-bold cursor-pointer">
                                                    +
                                                </button>
                                            </div>

                                            <div class="text-right min-w-[92px]">
                                                <p class="text-xs font-extrabold text-gray-900" x-text="formatRupiah(rowSubtotal(row))"></p>
                                            </div>

                                            <button type="button"
                                                    @click="removeRow(idx)"
                                                    :disabled="items.length === 1"
                                                    :class="items.length === 1 ? 'opacity-30 cursor-not-allowed' : 'text-rose-500 hover:bg-rose-50 cursor-pointer'"
                                                    class="p-1.5 rounded-lg transition"
                                                    title="Hapus baris">
                                                <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                                    <path stroke-linecap="round" stroke-linejoin="round" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/>
                                                </svg>
                                            </button>
                                        </div>
                                    </div>

                                    {{-- Status Ketersediaan Unit & Peringatan Duplikat --}}
                                    <div class="flex flex-wrap items-center justify-between gap-2 text-[11px]" x-show="row.product_id">
                                        <span x-show="loadingAvailability" class="text-gray-400">Mengecek sisa unit...</span>
                                        <template x-if="!loadingAvailability && row.product_id">
                                            <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full font-semibold"
                                                  :class="getAvailable(row.product_id) >= row.quantity ? 'bg-emerald-50 text-emerald-700' : 'bg-rose-50 text-rose-700'">
                                                <span x-text="getAvailable(row.product_id) > 0 ? `Tersedia ${getAvailable(row.product_id)} unit pada tanggal ini` : 'Stok habis pada tanggal ini'"></span>
                                            </span>
                                        </template>
                                        <span x-show="isDuplicateProduct(row.product_id, idx)" class="text-rose-600 font-semibold">
                                            Produk ini sudah dipilih di baris lain.
                                        </span>
                                    </div>
                                </div>
                            </template>

                            <button type="button"
                                    @click="addRow()"
                                    class="w-full py-2 border border-dashed border-gray-300 hover:border-orange-400 hover:bg-orange-50/40 text-gray-600 hover:text-orange-600 rounded-xl text-xs font-bold transition cursor-pointer">
                                + Tambah Produk Lain
                            </button>
                        </div>
                    </div>

                    {{-- Kartu 3: Pengambilan, Pembayaran & Jaminan KTP --}}
                    <div class="bg-white rounded-2xl border border-gray-200/80 p-4 sm:p-5 shadow-2xs space-y-4">
                        <div class="flex items-center gap-2 pb-3 border-b border-gray-100">
                            <span class="w-6 h-6 rounded-lg bg-orange-500 text-white text-xs font-extrabold flex items-center justify-center">3</span>
                            <h4 class="text-sm font-bold text-gray-900">Pengambilan, Pembayaran &amp; Jaminan KTP</h4>
                        </div>

                        {{-- Metode Pengambilan --}}
                        <div>
                            <label class="block text-xs font-bold text-gray-700 mb-2">Metode Pengambilan <span class="text-rose-500">*</span></label>
                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-2.5">
                                <label class="p-3 rounded-xl border cursor-pointer transition flex items-center gap-2.5"
                                       :class="shippingMethod === '{{ \App\Models\Order::SHIPPING_AMBIL_TOKO }}' ? 'border-orange-500 bg-orange-50/50 ring-1 ring-orange-500/20' : 'border-gray-200 hover:bg-gray-50'">
                                    <input type="radio" name="shipping_method" value="{{ \App\Models\Order::SHIPPING_AMBIL_TOKO }}" x-model="shippingMethod" class="text-orange-500 focus:ring-orange-500">
                                    <div>
                                        <p class="text-xs font-bold text-gray-900">Ambil di Toko</p>
                                        <p class="text-[11px] text-gray-500">Pelanggan mengambil langsung di outlet</p>
                                    </div>
                                </label>
                                <label class="p-3 rounded-xl border cursor-pointer transition flex items-center gap-2.5"
                                       :class="shippingMethod === '{{ \App\Models\Order::SHIPPING_KURIR }}' ? 'border-orange-500 bg-orange-50/50 ring-1 ring-orange-500/20' : 'border-gray-200 hover:bg-gray-50'">
                                    <input type="radio" name="shipping_method" value="{{ \App\Models\Order::SHIPPING_KURIR }}" x-model="shippingMethod" class="text-orange-500 focus:ring-orange-500">
                                    <div>
                                        <p class="text-xs font-bold text-gray-900">Kurir Antar</p>
                                        <p class="text-[11px] text-gray-500">Dikirim ke alamat pelanggan</p>
                                    </div>
                                </label>
                            </div>

                            <div x-show="shippingMethod === '{{ \App\Models\Order::SHIPPING_KURIR }}'" x-cloak class="mt-3">
                                <label class="block text-xs font-bold text-gray-700 mb-1">Alamat Pengiriman <span class="text-rose-500">*</span></label>
                                <textarea name="shipping_address"
                                          rows="2"
                                          :required="shippingMethod === '{{ \App\Models\Order::SHIPPING_KURIR }}'"
                                          :disabled="shippingMethod !== '{{ \App\Models\Order::SHIPPING_KURIR }}'"
                                          placeholder="Masukkan alamat lengkap pengiriman (minimal 10 karakter)..."
                                          class="w-full px-3.5 py-2 text-sm bg-white border border-gray-200 rounded-xl focus:outline-none focus:ring-2 focus:ring-orange-500/20 focus:border-orange-500">{{ old('shipping_address') }}</textarea>
                            </div>
                        </div>

                        {{-- Status Pembayaran --}}
                        <div>
                            <label class="block text-xs font-bold text-gray-700 mb-2">Status Pembayaran <span class="text-rose-500">*</span></label>
                            <div class="grid grid-cols-1 sm:grid-cols-3 gap-2.5">
                                <label class="p-3 rounded-xl border cursor-pointer transition flex items-start gap-2"
                                       :class="paymentStatus === 'cash_paid' ? 'border-emerald-500 bg-emerald-50/50 ring-1 ring-emerald-500/20' : 'border-gray-200 hover:bg-gray-50'">
                                    <input type="radio" name="payment_status" value="cash_paid" x-model="paymentStatus" class="mt-0.5 text-emerald-600 focus:ring-emerald-500">
                                    <div>
                                        <p class="text-xs font-bold text-gray-900">Tunai di Toko</p>
                                        <p class="text-[11px] text-emerald-700 font-medium">Lunas &rarr; Siap Kirim</p>
                                    </div>
                                </label>
                                <label class="p-3 rounded-xl border cursor-pointer transition flex items-start gap-2"
                                       :class="paymentStatus === 'transfer_paid' ? 'border-orange-500 bg-orange-50/50 ring-1 ring-orange-500/20' : 'border-gray-200 hover:bg-gray-50'">
                                    <input type="radio" name="payment_status" value="transfer_paid" x-model="paymentStatus" class="mt-0.5 text-orange-500 focus:ring-orange-500">
                                    <div>
                                        <p class="text-xs font-bold text-gray-900">Transfer / QRIS</p>
                                        <p class="text-[11px] text-orange-600 font-medium">Lunas + Upload Bukti</p>
                                    </div>
                                </label>
                                <label class="p-3 rounded-xl border cursor-pointer transition flex items-start gap-2"
                                       :class="paymentStatus === 'unpaid' ? 'border-amber-500 bg-amber-50/50 ring-1 ring-amber-500/20' : 'border-gray-200 hover:bg-gray-50'">
                                    <input type="radio" name="payment_status" value="unpaid" x-model="paymentStatus" class="mt-0.5 text-amber-600 focus:ring-amber-500">
                                    <div>
                                        <p class="text-xs font-bold text-gray-900">Belum Bayar</p>
                                        <p class="text-[11px] text-amber-700 font-medium">Booking (2 Jam)</p>
                                    </div>
                                </label>
                            </div>

                            {{-- Detail Transfer / QRIS --}}
                            <div x-show="paymentStatus === 'transfer_paid'" x-cloak class="mt-3 p-3.5 rounded-xl bg-stone-50 border border-gray-200 space-y-3">
                                @if(($manualPaymentMethods ?? collect())->isEmpty())
                                    <div class="p-3 bg-amber-50 border border-amber-200 rounded-xl text-xs text-amber-800 flex items-center justify-between gap-2">
                                        <span>Toko Anda belum memiliki rekening bank atau QRIS aktif.</span>
                                        <a href="{{ route('admin.settings.payments') }}" class="font-bold underline shrink-0">Atur Pembayaran &rarr;</a>
                                    </div>
                                @else
                                    <div>
                                        <label class="block text-xs font-bold text-gray-700 mb-1">Rekening / QRIS Tujuan <span class="text-rose-500">*</span></label>
                                        <select name="client_payment_method_id"
                                                :required="paymentStatus === 'transfer_paid'"
                                                :disabled="paymentStatus !== 'transfer_paid'"
                                                class="w-full px-3 py-2 text-xs sm:text-sm bg-white border border-gray-200 rounded-xl focus:outline-none focus:ring-2 focus:ring-orange-500/20 focus:border-orange-500">
                                            <option value="">-- Pilih Rekening / QRIS --</option>
                                            @foreach($manualPaymentMethods as $pm)
                                                <option value="{{ $pm->id }}" {{ (string) old('client_payment_method_id') === (string) $pm->id ? 'selected' : '' }}>
                                                    {{ $pm->bank_name }} — {{ $pm->account_number }} (a/n {{ $pm->account_holder }})
                                                </option>
                                            @endforeach
                                        </select>
                                    </div>
                                    <div>
                                        <label class="block text-xs font-bold text-gray-700 mb-1">Foto Bukti Transfer <span class="text-rose-500">*</span></label>
                                        <input type="file"
                                               name="payment_proof"
                                               accept="image/jpeg,image/png,image/webp"
                                               :required="paymentStatus === 'transfer_paid'"
                                               :disabled="paymentStatus !== 'transfer_paid'"
                                               class="w-full text-xs text-gray-600 file:mr-3 file:py-1.5 file:px-3 file:rounded-lg file:border-0 file:text-xs file:font-bold file:bg-orange-50 file:text-orange-700 hover:file:bg-orange-100">
                                    </div>
                                @endif
                            </div>

                            {{-- Catatan Booking Belum Bayar --}}
                            <div x-show="paymentStatus === 'unpaid'" x-cloak class="mt-3 p-3 rounded-xl bg-amber-50 border border-amber-200 text-xs text-amber-800">
                                Pesanan berstatus <strong>Menunggu Pembayaran</strong>. Sesuai aturan sistem, pesanan yang belum dilunasi dalam <strong>2 jam</strong> akan otomatis dibatalkan.
                            </div>
                        </div>

                        {{-- Toggle Jaminan KTP Opsional --}}
                        <div class="pt-3 border-t border-gray-100">
                            <label class="flex items-center justify-between cursor-pointer select-none">
                                <div>
                                    <p class="text-xs font-bold text-gray-800">Lampirkan Jaminan KTP <span class="text-gray-400 font-normal">(Opsional)</span></p>
                                    <p class="text-[11px] text-gray-500">Aktifkan hanya jika ingin mengunggah foto KTP &amp; selfie pelanggan ke sistem.</p>
                                </div>
                                <input type="checkbox"
                                       name="attach_ktp"
                                       value="1"
                                       x-model="attachKtp"
                                       @change="if (attachKtp && !ktpFullName && customerName) ktpFullName = customerName"
                                       class="h-4 w-4 rounded border-gray-300 text-orange-500 focus:ring-orange-500">
                            </label>

                            <div x-show="attachKtp" x-cloak class="mt-3 p-3.5 rounded-xl bg-stone-50 border border-gray-200 space-y-3">
                                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                                    <div>
                                        <label class="block text-xs font-bold text-gray-700 mb-1">Nama Sesuai KTP <span class="text-rose-500">*</span></label>
                                        <input type="text"
                                               name="ktp_full_name"
                                               x-model="ktpFullName"
                                               :required="attachKtp"
                                               :disabled="!attachKtp"
                                               class="w-full px-3 py-2 text-xs sm:text-sm bg-white border border-gray-200 rounded-xl focus:outline-none focus:ring-2 focus:ring-orange-500/20 focus:border-orange-500">
                                    </div>
                                    <div>
                                        <label class="block text-xs font-bold text-gray-700 mb-1">NIK (16 Digit) <span class="text-rose-500">*</span></label>
                                        <input type="text"
                                               name="ktp_identity_number"
                                               value="{{ old('ktp_identity_number') }}"
                                               maxlength="16"
                                               :required="attachKtp"
                                               :disabled="!attachKtp"
                                               placeholder="16 digit angka NIK"
                                               class="w-full px-3 py-2 text-xs sm:text-sm bg-white border border-gray-200 rounded-xl focus:outline-none focus:ring-2 focus:ring-orange-500/20 focus:border-orange-500">
                                    </div>
                                </div>
                                <div>
                                    <label class="block text-xs font-bold text-gray-700 mb-1">Alamat Sesuai KTP <span class="text-rose-500">*</span></label>
                                    <input type="text"
                                           name="ktp_identity_address"
                                           value="{{ old('ktp_identity_address') }}"
                                           :required="attachKtp"
                                           :disabled="!attachKtp"
                                           class="w-full px-3 py-2 text-xs sm:text-sm bg-white border border-gray-200 rounded-xl focus:outline-none focus:ring-2 focus:ring-orange-500/20 focus:border-orange-500">
                                </div>
                                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                                    <div>
                                        <label class="block text-xs font-bold text-gray-700 mb-1">Foto KTP (Auto-Watermark) <span class="text-rose-500">*</span></label>
                                        <input type="file"
                                               name="ktp_document_image"
                                               accept="image/jpeg,image/png,image/webp"
                                               :required="attachKtp"
                                               :disabled="!attachKtp"
                                               class="w-full text-xs text-gray-600 file:mr-2 file:py-1.5 file:px-2.5 file:rounded-lg file:border-0 file:text-xs file:font-bold file:bg-orange-50 file:text-orange-700">
                                    </div>
                                    <div>
                                        <label class="block text-xs font-bold text-gray-700 mb-1">Foto Selfie Memegang KTP <span class="text-rose-500">*</span></label>
                                        <input type="file"
                                               name="ktp_face_image"
                                               accept="image/jpeg,image/png,image/webp"
                                               :required="attachKtp"
                                               :disabled="!attachKtp"
                                               class="w-full text-xs text-gray-600 file:mr-2 file:py-1.5 file:px-2.5 file:rounded-lg file:border-0 file:text-xs file:font-bold file:bg-orange-50 file:text-orange-700">
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                {{-- Sticky Footer --}}
                <div class="px-6 py-4 bg-white border-t border-gray-100 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 shrink-0">
                    <div>
                        <p class="text-[10px] font-bold uppercase tracking-wider text-gray-400">
                            ESTIMASI TOTAL (<span x-text="durationDays"></span> Hari &bull; <span x-text="totalQuantity"></span> Unit)
                        </p>
                        <p class="text-lg font-extrabold text-gray-900" x-text="formatRupiah(grandTotal)"></p>
                    </div>
                    <div class="flex items-center gap-2.5 justify-end">
                        <button type="button"
                                @click="closeModal()"
                                class="px-4 py-2.5 bg-gray-100 hover:bg-gray-200 text-gray-700 rounded-xl text-xs font-bold transition cursor-pointer">
                            Batal
                        </button>
                        <button type="submit"
                                :disabled="submitting || (customerMode === 'existing' && !selectedCustomer) || (paymentStatus === 'transfer_paid' && {{ ($manualPaymentMethods ?? collect())->isEmpty() ? 'true' : 'false' }})"
                                class="px-5 py-2.5 bg-orange-500 hover:bg-orange-600 disabled:opacity-50 disabled:cursor-not-allowed text-white rounded-xl text-xs font-bold shadow-sm shadow-orange-500/25 transition flex items-center gap-2 cursor-pointer">
                            <span x-show="!submitting">Simpan Reservasi</span>
                            <span x-show="submitting" x-cloak>Menyimpan...</span>
                        </button>
                    </div>
                </div>
            </form>
        </div>
    </div>
</div>
