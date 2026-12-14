@extends('layouts.customer')

@section('content')
<div class="max-w-[1260px] mx-auto px-4 sm:px-6 lg:px-8 py-8 w-full" 
     x-data="{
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
        lateFeeModalOpen: {{ (request('action') === 'pay_late_fee' && $order->can_pay_late_fee) ? 'true' : 'false' }},
        toastMessage: '',
        showToast: false,

        init() {
            const urlParams = new URLSearchParams(window.location.search);
            if (urlParams.get('action') === 'pay_late_fee') {
                this.lateFeeModalOpen = true;
            }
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
                this.toast('Nomor disalin: ' + text);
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

    <!-- Render Detail Content Partial -->
    @include('customer.orders.detail-content', [
        'order' => $order, 
        'client' => $client, 
        'backRoute' => route('customer.orders', array_filter(['client' => $client->subdomain ?? session('active_client_subdomain', null)]))
    ])

    <!-- Interactive Action Modals -->
    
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
                    @php
                        $defaultReturnMethod = old('return_method', $order->isPickup() ? 'ambil_toko' : 'kurir');
                    @endphp
                    <div>
                        <label class="block text-xs font-bold text-gray-700 mb-1">Metode Pengembalian</label>
                        <select name="return_method" class="w-full text-xs sm:text-sm p-2.5 rounded-xl border border-gray-300 focus:ring-primary-500 focus:border-primary-500 font-medium">
                            <option value="ambil_toko" {{ $defaultReturnMethod === 'ambil_toko' ? 'selected' : '' }}>Diantar langsung ke toko rental</option>
                            <option value="kurir" {{ $defaultReturnMethod === 'kurir' ? 'selected' : '' }}>Dijemput kurir / dikirim via ekspedisi</option>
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

    <!-- Modal 5: Unggah Bukti Pembayaran Denda -->
    <div x-show="lateFeeModalOpen" class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/50 backdrop-blur-xs" style="display: none;" x-transition>
        <div class="bg-white rounded-2xl shadow-xl w-full max-w-md p-6 text-left" @click.away="lateFeeModalOpen = false">
            <div class="flex items-center justify-between pb-3 mb-4 border-b border-gray-100">
                <div class="flex items-center gap-2.5">
                    <span class="w-7 h-7 rounded-lg bg-primary-100 text-primary-600 flex items-center justify-center">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 10h18M7 15h1m4 0h1m-7 4h12a3 3 0 003-3V8a3 3 0 00-3-3H6a3 3 0 00-3 3v8a3 3 0 003 3z"/></svg>
                    </span>
                    <h3 class="font-bold text-base text-gray-900">Pelunasan Denda Keterlambatan</h3>
                </div>
                <button type="button" @click="lateFeeModalOpen = false" class="text-gray-400 hover:text-gray-600 p-1 rounded-lg hover:bg-gray-100 transition">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                </button>
            </div>

            @php
                $lateFeeAmount = (float) ($order->returnModel?->late_fee_amount ?? 0);
                $activePaymentMethods = ($client?->clientPaymentMethods()->where('is_active', true)->exists())
                    ? $client->clientPaymentMethods()->where('is_active', true)->get()
                    : ($client?->paymentMethods()->where('is_active', true)->get() ?? collect());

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

                $qrisImg = storage_url($qrisMethod?->qris_image ?? $qrisMethod?->qris_image_path);
                $qrisMerchantName = $qrisMethod?->qris_merchant_name ?? $qrisMethod?->account_holder ?? $qrisMethod?->account_name ?? $client?->nama_usaha ?? $client?->business_name ?? 'QRIS Toko';
                $qrisNmid = $qrisMethod?->account_number;
                $initialPtab = $bankMethods->isNotEmpty() ? 'bank' : ($qrisMethod ? 'qris' : 'bank');
            @endphp

            <div class="p-3.5 bg-red-50 border border-red-200 rounded-xl mb-4 text-xs space-y-1">
                <div class="flex justify-between items-center">
                    <span class="text-red-800 font-bold flex items-center gap-1.5">
                        <svg class="w-4 h-4 text-red-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/></svg>
                        Tagihan Denda Keterlambatan:
                    </span>
                    <span class="font-extrabold text-red-700 text-sm tabular-nums">Rp {{ number_format($lateFeeAmount, 0, ',', '.') }}</span>
                </div>
                <p class="text-[11px] text-red-700 leading-relaxed">
                    Silakan lakukan transfer pelunasan denda ke salah satu metode pembayaran di bawah ini, lalu unggah struk bukti transfer.
                </p>
            </div>

            <div x-data="{ ptab: '{{ $initialPtab }}' }" class="mb-4">
                <label class="block text-xs font-bold text-gray-700 mb-2">Metode Pembayaran Toko:</label>

                @if($bankMethods->isNotEmpty() && $qrisMethod)
                    <div class="flex bg-gray-100 p-1 rounded-xl mb-3 text-xs font-bold">
                        <button type="button" 
                                @click="ptab = 'bank'" 
                                :class="ptab === 'bank' ? 'bg-white text-primary-600 shadow-2xs' : 'text-gray-500 hover:text-gray-900'" 
                                class="flex-1 py-1 rounded-lg transition-all text-center cursor-pointer">
                            Transfer Bank
                        </button>
                        <button type="button" 
                                @click="ptab = 'qris'" 
                                :class="ptab === 'qris' ? 'bg-white text-primary-600 shadow-2xs' : 'text-gray-500 hover:text-gray-900'" 
                                class="flex-1 py-1 rounded-lg transition-all text-center cursor-pointer">
                            QRIS
                        </button>
                    </div>
                @endif

                {{-- Tab Transfer Bank --}}
                <div x-show="ptab === 'bank'" class="space-y-2 max-h-48 overflow-y-auto pr-1">
                    @forelse($bankMethods as $pm)
                        <div class="p-2.5 rounded-lg border border-gray-200 bg-gray-50 flex items-center justify-between text-xs">
                            <div>
                                <span class="font-bold text-gray-800 uppercase">{{ $pm->bank_name ?? $pm->provider_name ?? 'Bank' }}</span>
                                <span class="block font-mono text-gray-900 font-bold">{{ $pm->account_number }}</span>
                                <span class="text-[10px] text-gray-500">a.n. {{ $pm->account_holder ?? $pm->account_name ?? 'Toko' }}</span>
                            </div>
                            <button type="button" @click="copyToClipboard('{{ str_replace(' ', '', $pm->account_number) }}')" class="px-2 py-1 bg-white border border-gray-300 rounded text-[11px] font-semibold text-gray-700 hover:bg-gray-100 cursor-pointer">
                                Salin
                            </button>
                        </div>
                    @empty
                        <div class="p-2.5 rounded-lg bg-gray-50 border border-gray-200 text-xs text-gray-500 text-center">
                            Rekening bank toko belum tersedia.
                        </div>
                    @endforelse
                </div>

                {{-- Tab QRIS --}}
                <div x-show="ptab === 'qris'" style="display: none;" class="text-center p-3 border border-gray-200 rounded-xl bg-gray-50">
                    @if($qrisImg)
                        <img src="{{ $qrisImg }}" alt="QRIS Toko" loading="lazy" class="w-40 h-40 object-contain mx-auto bg-white p-1 rounded-lg border border-gray-200 mb-2 shadow-2xs">
                        @if($qrisNmid && !str_starts_with($qrisNmid, 'QRIS-'))
                            <div class="inline-flex items-center gap-2 px-3 py-1 bg-white border border-gray-200 rounded-xl text-xs mb-1.5 shadow-2xs">
                                <span class="text-gray-500 font-semibold">NMID:</span>
                                <span class="font-mono font-bold text-gray-900 tracking-wider">{{ $qrisNmid }}</span>
                                <button type="button" @click="copyToClipboard('{{ $qrisNmid }}')" class="px-2 py-0.5 rounded text-[11px] font-bold text-primary-600 hover:bg-primary-50 transition border border-primary-200 cursor-pointer">
                                    Salin
                                </button>
                            </div>
                        @endif
                        <span class="text-xs font-bold text-gray-900 block">{{ $qrisMerchantName }}</span>
                    @else
                        <p class="text-xs text-gray-500 py-3">Gambar QRIS toko belum tersedia. Silakan gunakan metode Transfer Bank.</p>
                    @endif
                </div>
            </div>

            <form action="{{ route('customer.orders.pay-late-fee', $order->id) }}" 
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
                          if (this.$refs.lateFeeProofInput) {
                              this.$refs.lateFeeProofInput.value = '';
                          }
                      }
                  }"
                  @submit="submitting = true">
                @csrf
                <div class="mb-5">
                    <label class="block text-xs font-bold text-gray-700 mb-1.5">Unggah Bukti Transfer / Struk <span class="text-red-500">*</span></label>
                    <input x-ref="lateFeeProofInput"
                           id="late_fee_proof_input_{{ $order->id }}"
                           type="file"
                           name="late_fee_proof"
                           accept="image/jpeg,image/png,image/jpg,application/pdf"
                           @change="onFileChange($event)"
                           required
                           class="sr-only">

                    <div x-show="!previewUrl && !isPdf" class="border border-dashed border-gray-300 rounded-xl p-3 text-center bg-gray-50/70">
                        <label for="late_fee_proof_input_{{ $order->id }}" class="cursor-pointer inline-flex items-center gap-1.5 bg-white border border-gray-200 hover:border-primary-500 text-xs font-bold text-gray-700 px-3 py-1.5 rounded-lg shadow-2xs transition">
                            Pilih File Bukti Denda
                        </label>
                        <span class="text-[10px] text-gray-400 mt-1 block">Format: JPG, PNG, atau PDF (Maks. 2 MB)</span>
                    </div>

                    <div x-show="previewUrl || isPdf" x-cloak class="border border-gray-200 rounded-xl p-2.5 bg-gray-50 space-y-2">
                        <template x-if="previewUrl">
                            <img :src="previewUrl" alt="Preview Bukti Denda" class="w-full max-h-40 object-contain rounded-lg bg-white border border-gray-200">
                        </template>
                        <template x-if="isPdf">
                            <div class="flex items-center gap-2 p-2 rounded-lg bg-white border border-gray-200 text-xs font-semibold text-gray-700">
                                <span class="truncate" x-text="fileName"></span>
                            </div>
                        </template>
                        <div class="flex items-center justify-between gap-2 text-[11px]">
                            <span class="text-gray-600 font-medium truncate" x-text="fileName"></span>
                            <div class="flex items-center gap-1.5 shrink-0">
                                <label for="late_fee_proof_input_{{ $order->id }}" class="cursor-pointer px-2.5 py-1 rounded-lg bg-slate-800 hover:bg-slate-900 text-white font-bold transition">Ganti</label>
                                <button type="button" @click="clearFile()" class="px-2.5 py-1 rounded-lg bg-red-600 hover:bg-red-700 text-white font-bold transition cursor-pointer">Hapus</button>
                            </div>
                        </div>
                    </div>

                    <p x-show="fileError" x-cloak x-text="fileError" class="text-xs text-red-600 font-semibold mt-1"></p>
                </div>

                <div class="flex gap-2">
                    <button type="button" @click="lateFeeModalOpen = false" :disabled="submitting" class="flex-1 py-2 rounded-xl font-bold text-xs bg-gray-100 hover:bg-gray-200 text-gray-700 transition">
                        Batal
                    </button>
                    <button type="submit" 
                            :disabled="submitting"
                            :class="submitting ? 'opacity-70 cursor-not-allowed' : ''"
                            class="flex-1 py-2 rounded-xl font-bold text-xs bg-amber-600 hover:bg-amber-700 text-white transition shadow-sm">
                        <span x-text="submitting ? 'Mengirim Bukti...' : 'Kirim Bukti Bayar'"></span>
                    </button>
                </div>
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
