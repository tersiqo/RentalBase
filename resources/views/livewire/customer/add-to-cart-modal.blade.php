<div x-data="{
        isOpen: false,
        startDate: '{{ date('Y-m-d') }}',
        endDate: '{{ date('Y-m-d', strtotime('+1 day')) }}',
        quantity: 1,
        pricePerDay: {{ $product->rental_price_per_day }},
        
        get minEndDate() {
            if (!this.startDate) {
                return '{{ date('Y-m-d', strtotime('+1 day')) }}';
            }
            const [y, m, d] = this.startDate.split('-').map(Number);
            if (!y || !m || !d) return '{{ date('Y-m-d', strtotime('+1 day')) }}';
            return new Date(Date.UTC(y, m - 1, d + 1)).toISOString().split('T')[0];
        },

        handleStartDateChange() {
            if (this.$refs.startInput && this.$refs.startInput.value) {
                this.startDate = this.$refs.startInput.value;
            }
            if (!this.startDate) return;
            const minEnd = this.minEndDate;
            if (!this.endDate || this.endDate <= this.startDate) {
                this.endDate = minEnd;
            }
            if (this.startDate && this.endDate) {
                $wire.checkAvailability(this.startDate, this.endDate);
            }
        },

        handleEndDateChange() {
            if (this.$refs.endInput && this.$refs.endInput.value) {
                this.endDate = this.$refs.endInput.value;
            }
            if (this.startDate && this.endDate) {
                $wire.checkAvailability(this.startDate, this.endDate);
            }
        },

        get duration() {
            if (!this.startDate || !this.endDate) return 0;
            const [sy, sm, sd] = this.startDate.split('-').map(Number);
            const [ey, em, ed] = this.endDate.split('-').map(Number);
            if (!sy || !ey) return 0;
            const startMs = Date.UTC(sy, sm - 1, sd);
            const endMs = Date.UTC(ey, em - 1, ed);
            if (endMs <= startMs) return 0;
            return Math.max(1, Math.round((endMs - startMs) / 86400000));
        },
        
        get totalPrice() {
            return this.duration * this.pricePerDay * this.quantity;
        },
        
        get formattedTotal() {
            return new Intl.NumberFormat('id-ID', { minimumFractionDigits: 0 }).format(this.totalPrice);
        },
        
        submit() {
            if (this.duration === 0) return;
            $wire.confirm(this.startDate, this.endDate, this.quantity);
        },

        submitDirect() {
            if (this.duration === 0) return;
            $wire.confirmAndCheckout(this.startDate, this.endDate, this.quantity);
        }
    }"
    @open-cart-modal.window="isOpen = true; $nextTick(() => { if (startDate && endDate) $wire.checkAvailability(startDate, endDate); })"
    @close-cart-modal.window="isOpen = false"
    @keydown.escape.window="isOpen = false">
    
    <!-- Button Trigger -->
    <button @click="isOpen = true" type="button" class="flex-none bg-white border-2 border-primary-200 text-primary-600 hover:bg-primary-50 hover:border-primary-300 font-bold text-sm sm:text-lg py-3 sm:py-4 px-4 sm:px-6 rounded-xl text-center transition-all flex items-center justify-center gap-2 {{ $product->units->count() == 0 ? 'opacity-50 cursor-not-allowed pointer-events-none' : '' }}" title="Tambah ke Keranjang">
        <svg class="w-5 h-5 sm:w-[22px] sm:h-[22px]" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="9" cy="20" r="1.5"/><circle cx="18" cy="20" r="1.5"/><path d="M2 3h3l2.5 12h11L21 7H6"/></svg>
        <span class="hidden xl:inline">Keranjang</span>
    </button>

    <!-- Modal Backdrop & Body -->
    <div x-show="isOpen" style="display: none;" class="fixed inset-0 z-50 overflow-y-auto" aria-labelledby="modal-title" role="dialog" aria-modal="true">
        <!-- Backdrop -->
        <div class="flex items-end justify-center min-h-screen pt-4 px-4 pb-20 text-center sm:block sm:p-0">
            <div x-show="isOpen" 
                 x-transition:enter="ease-out duration-300" 
                 x-transition:enter-start="opacity-0" 
                 x-transition:enter-end="opacity-100" 
                 x-transition:leave="ease-in duration-200" 
                 x-transition:leave-start="opacity-100" 
                 x-transition:leave-end="opacity-0"
                 class="fixed inset-0 bg-gray-900/75 transition-opacity backdrop-blur-sm z-0" aria-hidden="true" @click="isOpen = false"></div>

            <!-- This element is to trick the browser into centering the modal contents. -->
            <span class="hidden sm:inline-block sm:align-middle sm:h-screen" aria-hidden="true">&#8203;</span>

            <!-- Modal Panel -->
            <div x-show="isOpen"
                 x-transition:enter="ease-out duration-300"
                 x-transition:enter-start="opacity-0 translate-y-4 sm:translate-y-0 sm:scale-95"
                 x-transition:enter-end="opacity-100 translate-y-0 sm:scale-100"
                 x-transition:leave="ease-in duration-200"
                 x-transition:leave-start="opacity-100 translate-y-0 sm:scale-100"
                 x-transition:leave-end="opacity-0 translate-y-4 sm:translate-y-0 sm:scale-95"
                 class="relative z-10 inline-block align-bottom bg-white rounded-2xl text-left overflow-hidden shadow-2xl transform transition-all sm:my-8 sm:align-middle sm:max-w-lg w-full border border-gray-100">
                <div class="bg-white px-3.5 pt-4 pb-3 sm:p-6 sm:pb-4">
                    <div class="flex justify-between items-start mb-3.5 sm:mb-5">
                        <h3 class="text-lg sm:text-xl leading-6 font-bold text-gray-900" id="modal-title">Pilih Jadwal Sewa</h3>
                        <button @click="isOpen = false" class="text-gray-400 hover:text-gray-500 transition-colors">
                            <span class="sr-only">Tutup</span>
                            <svg class="h-5 w-5 sm:h-6 sm:w-6" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                            </svg>
                        </button>
                    </div>

                    <!-- Product Summary -->
                    <div class="flex items-center gap-3 sm:gap-4 p-2.5 sm:p-3 bg-gray-50 rounded-xl mb-4 sm:mb-6">
                        <div class="w-12 h-12 sm:w-16 sm:h-16 bg-white rounded-lg flex items-center justify-center border border-gray-200 overflow-hidden flex-shrink-0">
                            <img src="{{ $product->main_image ? storage_url($product->main_image) : 'https://placehold.co/100x100/e2e8f0/475569?text=IMG' }}" 
                                 alt="{{ $product->name }}" 
                                 loading="lazy" 
                                 class="w-full h-full object-cover">
                        </div>
                        <div>
                            <h4 class="font-bold text-xs sm:text-sm text-gray-900 line-clamp-1">{{ $product->name }}</h4>
                            <p class="text-xs sm:text-sm text-primary-600 font-medium">Rp {{ number_format($product->rental_price_per_day, 0, ',', '.') }} <span class="text-gray-500 text-[10px] sm:text-xs">/ hari</span></p>
                        </div>
                    </div>

                    <div class="space-y-3.5 sm:space-y-4">
                        <!-- Date Pickers -->
                        <div class="grid grid-cols-2 gap-2.5 sm:gap-4">
                            <div>
                                <label class="block text-xs sm:text-sm font-semibold text-gray-700 mb-1">Tanggal Mulai</label>
                                <input type="date" x-ref="startInput" x-model="startDate" @change="handleStartDateChange()" @input="handleStartDateChange()" @blur="handleStartDateChange()" min="{{ date('Y-m-d') }}" class="w-full py-1.5 sm:py-2 px-2.5 sm:px-3 rounded-lg border-gray-300 shadow-sm focus:border-primary-500 focus:ring-primary-500 text-xs sm:text-sm">
                            </div>
                            <div>
                                <label class="block text-xs sm:text-sm font-semibold text-gray-700 mb-1">Tanggal Selesai</label>
                                <input type="date" x-ref="endInput" x-model="endDate" @change="handleEndDateChange()" @input="handleEndDateChange()" @blur="handleEndDateChange()" :min="minEndDate" class="w-full py-1.5 sm:py-2 px-2.5 sm:px-3 rounded-lg border-gray-300 shadow-sm focus:border-primary-500 focus:ring-primary-500 text-xs sm:text-sm">
                            </div>
                        </div>

                        <!-- Dynamic Period Availability Banner -->
                        <div x-show="duration > 0" style="display: none;">
                            <div wire:loading wire:target="checkAvailability" class="flex items-center gap-2 text-xs font-semibold text-gray-600 bg-gray-50 border border-gray-200 rounded-lg px-3 py-2">
                                <svg class="animate-spin h-3.5 w-3.5 text-primary-600" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path></svg>
                                <span>Memeriksa ketersediaan unit...</span>
                            </div>
                            <div wire:loading.remove wire:target="checkAvailability">
                                @if($availableUnits > 0)
                                    <div class="flex items-center gap-2 text-xs font-semibold text-emerald-700 bg-emerald-50 border border-emerald-200 rounded-lg px-3 py-2">
                                        <span class="w-2 h-2 rounded-full bg-emerald-500 shrink-0"></span>
                                        <span>Tersedia <strong>{{ $availableUnits }} unit</strong> pada periode tanggal yang dipilih.</span>
                                    </div>
                                @else
                                    <div class="flex items-center gap-2 text-xs font-semibold text-red-700 bg-red-50 border border-red-200 rounded-lg px-3 py-2">
                                        <span class="w-2 h-2 rounded-full bg-red-500 shrink-0"></span>
                                        <span>Semua unit penuh dipesan pada rentang tanggal ini. Silakan pilih tanggal lain.</span>
                                    </div>
                                @endif
                            </div>
                        </div>

                        <!-- Info prompt if duration === 0 -->
                        <div x-show="duration === 0" class="flex items-center gap-2 text-xs font-medium text-amber-800 bg-amber-50 border border-amber-200 rounded-lg px-3 py-2">
                            <svg class="w-4 h-4 text-amber-500 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                            <span>Silakan tentukan tanggal mulai dan selesai sewa untuk memeriksa ketersediaan unit.</span>
                        </div>

                        @if($errorMessage)
                            <div class="text-xs font-semibold text-red-700 bg-red-50 border border-red-200 rounded-lg px-3 py-2">
                                {{ $errorMessage }}
                            </div>
                        @endif

                        <!-- Quantity -->
                        <div>
                            <label class="block text-xs sm:text-sm font-semibold text-gray-700 mb-1">Jumlah Unit (Maks: {{ $availableUnits }})</label>
                            <input type="number" x-model="quantity" min="1" max="{{ max(1, $availableUnits) }}" class="w-full sm:w-1/3 py-1.5 sm:py-2 px-2.5 sm:px-3 rounded-lg border-gray-300 shadow-sm focus:border-primary-500 focus:ring-primary-500 text-xs sm:text-sm">
                        </div>

                        <!-- Calculation Auto-Update -->
                        <div class="bg-primary-50 border border-primary-100 p-3 sm:p-4 rounded-xl mt-4 sm:mt-6">
                            <div class="flex justify-between items-center mb-1">
                                <span class="text-xs sm:text-sm text-primary-800">Durasi Sewa:</span>
                                <span class="font-bold text-xs sm:text-sm text-primary-900" x-text="duration + ' Hari'"></span>
                            </div>
                            <div class="flex justify-between items-center">
                                <span class="text-xs sm:text-sm text-primary-800">Kuantitas:</span>
                                <span class="font-bold text-xs sm:text-sm text-primary-900" x-text="quantity + ' Unit'"></span>
                            </div>
                            <hr class="border-primary-200 my-1.5 sm:my-2">
                            <div class="flex justify-between items-end">
                                <span class="text-xs sm:text-sm font-bold text-primary-900">Estimasi Total Biaya:</span>
                                <span class="text-xl sm:text-2xl font-black text-primary-600" x-text="'Rp ' + formattedTotal"></span>
                            </div>
                        </div>
                    </div>
                </div>
                
                <div class="bg-gray-50 px-3.5 py-3 sm:px-6 sm:py-4 flex flex-col-reverse sm:flex-row sm:justify-end gap-2 border-t border-gray-100">
                    <button type="button" @click="isOpen = false" class="mt-2 sm:mt-0 w-full inline-flex justify-center rounded-lg border border-gray-300 shadow-sm px-3.5 py-2 sm:px-4 sm:py-2.5 bg-white text-xs sm:text-sm font-medium text-gray-700 hover:bg-gray-50 focus:outline-none sm:w-auto transition-colors">
                        Batal
                    </button>
                    <!-- Tambah ke Keranjang -->
                    <button type="button" @click="submit" 
                            :disabled="duration === 0 || {{ $availableUnits < 1 ? 'true' : 'false' }}"
                            :class="(duration === 0 || {{ $availableUnits < 1 ? 'true' : 'false' }}) ? 'opacity-50 cursor-not-allowed' : ''"
                            class="w-full inline-flex justify-center items-center rounded-lg border border-primary-200 shadow-sm px-3.5 py-2 sm:px-4 sm:py-2.5 bg-primary-50 text-xs sm:text-sm font-semibold text-primary-700 hover:bg-primary-100 focus:outline-none sm:w-auto transition-colors relative">
                        <span wire:loading.remove wire:target="confirm">Tambah ke Keranjang</span>
                        <span wire:loading wire:target="confirm" class="flex items-center gap-1.5 sm:gap-2">
                            <svg class="animate-spin h-3.5 w-3.5 sm:h-4 sm:w-4 text-primary-600" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path></svg>
                            Memproses...
                        </span>
                    </button>
                    <!-- Sewa Sekarang (Langsung ke Checkout) -->
                    <button type="button" @click="submitDirect" 
                            :disabled="duration === 0 || {{ $availableUnits < 1 ? 'true' : 'false' }}"
                            :class="(duration === 0 || {{ $availableUnits < 1 ? 'true' : 'false' }}) ? 'opacity-50 cursor-not-allowed' : ''"
                            class="w-full inline-flex justify-center items-center rounded-lg border border-transparent shadow-sm px-4 py-2 sm:px-5 sm:py-2.5 bg-primary-600 text-xs sm:text-sm font-bold text-white hover:bg-primary-700 focus:outline-none sm:w-auto transition-colors relative shadow-sm">
                        <span wire:loading.remove wire:target="confirmAndCheckout">Sewa Sekarang</span>
                        <span wire:loading wire:target="confirmAndCheckout" class="flex items-center gap-1.5 sm:gap-2">
                            <svg class="animate-spin h-3.5 w-3.5 sm:h-4 sm:w-4 text-white" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path></svg>
                            Memproses...
                        </span>
                    </button>
                </div>
            </div>
        </div>
    </div>
</div>
