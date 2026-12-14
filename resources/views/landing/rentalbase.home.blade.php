<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>RentalBase</title>
    
    <!-- PWA & Mobile Web App Meta -->
    <meta name="apple-mobile-web-app-title" content="RentalBase">
    <meta name="application-name" content="RentalBase">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="default">
    <meta name="theme-color" content="#F97316">
    
    <!-- Icons & Manifest -->
    <link rel="apple-touch-icon" sizes="180x180" href="{{ asset('apple-touch-icon.png') }}?v=4">
    <link rel="icon" type="image/svg+xml" href="{{ asset('images/rentalbase-icon.svg') }}?v=4">
    <link rel="alternate icon" href="{{ asset('favicon.ico') }}?v=4">
    <link rel="manifest" href="{{ asset('manifest.json') }}">
    
    <!-- CDN Links -->
    <script src="https://cdn.tailwindcss.com"></script>
    <!-- Alpine Plugins (must load before Alpine core) -->
    <script defer src="https://cdn.jsdelivr.net/npm/@alpinejs/intersect@3.x.x/dist/cdn.min.js"></script>
    <!-- Alpine Core -->
    <script defer src="https://cdn.jsdelivr.net/npm/alpinejs@3.x.x/dist/cdn.min.js"></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    
    <!-- Tailwind Configuration -->
    <script>
        tailwind.config = {
            theme: {
                extend: {
                    colors: {
                        brand: {
                            DEFAULT: '#f97316', // Orange-500
                            hover: '#ea580c',   // Orange-600
                            light: '#ffedd5',   // Orange-100
                        }
                    }
                }
            }
        }
    </script>
    
    <!-- Custom Styles -->
    <style>
        @import url('https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap');
        body { font-family: 'Inter', sans-serif; }
        [x-cloak] { display: none !important; }
    </style>
</head>
<body x-data="{ showRoleModal: false }" class="bg-gray-50 text-gray-800 antialiased selection:bg-brand selection:text-white">

    <!-- NAVBAR START -->
    <nav x-data="{ open: false }" class="bg-white border-b border-gray-100 sticky top-0 z-50 shadow-sm">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
            <div class="flex justify-between h-20">
                <!-- Logo -->
                <div class="flex items-center">
                    <a href="/" 
                       x-data="{
                           clickCount: 0,
                           timer: null,
                           handleLogoClick(e) {
                               this.clickCount++;
                               if (this.clickCount === 1) {
                                   this.timer = setTimeout(() => {
                                       this.clickCount = 0;
                                       window.location.href = '/';
                                   }, 500);
                                   e.preventDefault();
                               } else if (this.clickCount === 2) {
                                   e.preventDefault();
                               } else if (this.clickCount >= 3) {
                                   clearTimeout(this.timer);
                                   this.clickCount = 0;
                                   e.preventDefault();
                                   window.location.href = '{{ route('owner.login') }}';
                               }
                           }
                       }"
                       @click="handleLogoClick($event)"
                       class="flex-shrink-0 flex items-center gap-2 group cursor-pointer select-none"
                       title="RentalBase">
                        <img src="{{ asset('images/rentalbase-icon.svg') }}" alt="RentalBase" class="w-10 h-10 drop-shadow-xs group-hover:scale-105 transition-transform duration-200">
                        <span class="font-extrabold text-2xl text-gray-900 tracking-tight">Rental<span class="text-brand">Base</span></span>
                    </a>
                </div>
                
                <!-- Desktop Menu -->
                <div class="hidden md:flex items-center space-x-8">
                    <a href="#fitur" class="text-gray-600 hover:text-brand font-medium transition">Fitur</a>
                    <a href="#mitra-rental" class="text-gray-600 hover:text-brand font-medium transition">Mitra Rental</a>
                    <a href="#harga" class="text-gray-600 hover:text-brand font-medium transition">Harga</a>
                    <a href="#kontak" class="text-gray-600 hover:text-brand font-medium transition">Kontak</a>
                    <div class="h-6 w-px bg-gray-200"></div>
                    @guest
                        <a href="/login" class="text-gray-700 hover:text-brand font-medium transition">Login</a>
                        <button type="button" @click="showRoleModal = true" class="bg-brand hover:bg-brand-hover text-white px-6 py-2.5 rounded-full font-semibold transition shadow-lg shadow-orange-200/50 transform hover:-translate-y-0.5 cursor-pointer">Daftar Sekarang</button>
                    @else
                        @if(auth()->user()->role === 'owner')
                            <a href="{{ route('owner.dashboard') }}" class="inline-flex items-center gap-2 bg-slate-900 hover:bg-slate-800 text-white px-5 py-2.5 rounded-full font-semibold text-sm transition shadow-sm">
                                <i class="fa-solid fa-crown text-amber-400"></i>
                                <span>Portal Owner</span>
                            </a>
                        @elseif(auth()->user()->role === 'admin_rental')
                            <a href="{{ route('admin.dashboard') }}" class="inline-flex items-center gap-2 bg-brand hover:bg-brand-hover text-white px-5 py-2.5 rounded-full font-semibold text-sm transition shadow-sm">
                                <i class="fa-solid fa-gauge"></i>
                                <span>Dashboard Admin</span>
                            </a>
                        @else
                            @php
                                $landingAvatar = auth()->user()->avatar
                                    ? storage_url(auth()->user()->avatar)
                                    : asset('images/default-avatar.svg');
                            @endphp
                            <div class="relative" x-data="{ userMenuOpen: false }" @click.outside="userMenuOpen = false">
                                <button type="button" @click="userMenuOpen = !userMenuOpen" class="inline-flex items-center gap-2.5 px-3 py-1.5 rounded-full border border-gray-200 hover:border-gray-300 bg-white transition shadow-sm cursor-pointer">
                                    <img src="{{ $landingAvatar }}"
                                         alt="{{ auth()->user()->name }}"
                                         onerror="this.src='{{ asset('images/default-avatar.svg') }}'"
                                         class="w-8 h-8 rounded-full object-cover border border-gray-200 bg-slate-50 shrink-0">
                                    <span class="text-sm font-semibold text-gray-800 max-w-[120px] truncate">{{ auth()->user()->name }}</span>
                                    <i class="fa-solid fa-chevron-down text-xs text-gray-400"></i>
                                </button>
                                <div x-show="userMenuOpen" x-cloak class="absolute right-0 mt-2 w-48 bg-white rounded-xl shadow-lg border border-gray-100 py-1.5 z-50">
                                    <div class="px-4 py-2 border-b border-gray-100 mb-1">
                                        <p class="text-xs font-bold text-gray-900 truncate">{{ auth()->user()->name }}</p>
                                        <p class="text-[11px] text-gray-500 truncate">{{ auth()->user()->email }}</p>
                                    </div>
                                    <a href="{{ route('customer.orders') }}" class="flex items-center gap-2.5 px-4 py-2 text-sm text-gray-700 hover:bg-gray-50 font-medium">
                                        <i class="fa-solid fa-receipt text-gray-400"></i> Pesanan Saya
                                    </a>
                                    <div class="border-t border-gray-100 my-1"></div>
                                    <form method="POST" action="{{ route('logout') }}">
                                        @csrf
                                        <button type="submit" class="w-full text-left flex items-center gap-2.5 px-4 py-2 text-sm text-red-600 hover:bg-red-50 font-medium cursor-pointer">
                                            <i class="fa-solid fa-arrow-right-from-bracket"></i> Keluar
                                        </button>
                                    </form>
                                </div>
                            </div>
                        @endif
                    @endguest
                </div>
                
                <!-- Mobile Menu Button -->
                <div class="-mr-2 flex items-center md:hidden">
                    <button @click="open = !open" type="button" class="inline-flex items-center justify-center p-2 rounded-md text-gray-400 hover:text-gray-500 hover:bg-gray-100 focus:outline-none">
                        <i class="fa-solid fa-bars text-2xl" x-show="!open"></i>
                        <i class="fa-solid fa-xmark text-2xl" x-show="open" x-cloak></i>
                    </button>
                </div>
            </div>
        </div>
        
        <!-- Mobile Menu Dropdown -->
        <div x-show="open" class="md:hidden bg-white border-b border-gray-100 absolute w-full shadow-lg" x-transition x-cloak>
            <div class="px-4 pt-2 pb-6 space-y-2">
                <a href="#fitur" class="block px-3 py-3 rounded-md text-base font-medium text-gray-700 hover:text-brand hover:bg-brand-light">Fitur</a>
                <a href="#mitra-rental" class="block px-3 py-3 rounded-md text-base font-medium text-gray-700 hover:text-brand hover:bg-brand-light">Mitra Rental</a>
                <a href="#harga" class="block px-3 py-3 rounded-md text-base font-medium text-gray-700 hover:text-brand hover:bg-brand-light">Harga</a>
                <a href="#kontak" class="block px-3 py-3 rounded-md text-base font-medium text-gray-700 hover:text-brand hover:bg-brand-light">Kontak</a>
                <div class="border-t border-gray-100 my-2"></div>
                @guest
                    <a href="/login" class="block px-3 py-3 rounded-md text-base font-medium text-gray-700 hover:text-brand hover:bg-brand-light">Login</a>
                    <button type="button" @click="open = false; showRoleModal = true" class="block w-full px-3 py-3 rounded-md text-base font-bold text-center text-white bg-brand hover:bg-brand-hover mt-4 cursor-pointer">Daftar Sekarang</button>
                @else
                    @if(auth()->user()->role === 'owner')
                        <a href="{{ route('owner.dashboard') }}" class="block px-3 py-3 rounded-md text-base font-semibold text-slate-900 hover:bg-gray-100">Portal Owner</a>
                    @elseif(auth()->user()->role === 'admin_rental')
                        <a href="{{ route('admin.dashboard') }}" class="block px-3 py-3 rounded-md text-base font-semibold text-brand hover:bg-brand-light">Dashboard Admin</a>
                    @else
                        @php
                            $landingMobileAvatar = auth()->user()->avatar
                                ? storage_url(auth()->user()->avatar)
                                : asset('images/default-avatar.svg');
                        @endphp
                        <div class="flex items-center gap-3 px-3 py-2 bg-slate-50 rounded-xl mb-1 border border-gray-100">
                            <img src="{{ $landingMobileAvatar }}"
                                 alt="{{ auth()->user()->name }}"
                                 onerror="this.src='{{ asset('images/default-avatar.svg') }}'"
                                 class="w-9 h-9 rounded-full object-cover border border-gray-200 bg-white shrink-0">
                            <div class="min-w-0">
                                <div class="text-sm font-bold text-gray-900 truncate">{{ auth()->user()->name }}</div>
                                <div class="text-xs text-gray-500 truncate">{{ auth()->user()->email }}</div>
                            </div>
                        </div>
                        <a href="{{ route('customer.orders') }}" class="block px-3 py-2.5 rounded-md text-base font-medium text-gray-700 hover:text-brand hover:bg-brand-light">Pesanan Saya</a>
                    @endif
                    <form method="POST" action="{{ route('logout') }}" class="mt-2">
                        @csrf
                        <button type="submit" class="w-full text-left block px-3 py-2.5 rounded-md text-base font-medium text-red-600 hover:bg-red-50 cursor-pointer">Keluar</button>
                    </form>
                @endguest
            </div>
        </div>
    </nav>
    <!-- NAVBAR END -->

    <!-- HERO SECTION START -->
    <section class="relative bg-white overflow-hidden">
        <!-- Background Decoration -->
        <div class="absolute top-0 right-0 w-1/2 h-full bg-brand-light/30 rounded-bl-[100px] -z-10 hidden lg:block"></div>

        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-16 lg:py-20">
            <div class="lg:grid lg:grid-cols-12 lg:gap-12 items-center">

                <!-- ===== LEFT COLUMN: staggered fade-in-up via Alpine x-data/x-init ===== -->
                <div
                    x-data="{
                        s0: false, s1: false, s2: false, s3: false, s4: false
                    }"
                    x-init="
                        setTimeout(() => s0 = true, 100);
                        setTimeout(() => s1 = true, 280);
                        setTimeout(() => s2 = true, 460);
                        setTimeout(() => s3 = true, 620);
                        setTimeout(() => s4 = true, 780);
                    "
                    class="sm:text-center md:max-w-2xl md:mx-auto lg:col-span-6 lg:text-left"
                >
                    <!-- Badge -->
                    <div
                        x-show="s0"
                        x-transition:enter="transition ease-out duration-500"
                        x-transition:enter-start="opacity-0 -translate-y-4"
                        x-transition:enter-end="opacity-100 translate-y-0"
                        style="display:none"
                        class="inline-flex items-center px-4 py-1.5 rounded-full text-sm font-semibold text-brand bg-brand-light mb-4 border border-orange-200"
                    >
                        <span class="flex h-2 w-2 rounded-full bg-brand mr-2 animate-pulse"></span>
                        Platform Manajemen Rental #1
                    </div>

                    <!-- Headline -->
                    <h1
                        x-show="s1"
                        x-transition:enter="transition ease-out duration-500"
                        x-transition:enter-start="opacity-0 translate-y-6"
                        x-transition:enter-end="opacity-100 translate-y-0"
                        style="display:none"
                        class="text-4xl tracking-tight font-extrabold text-gray-900 sm:text-5xl md:text-6xl lg:leading-tight"
                    >
                        Kelola Bisnis Rental <br>
                        <span class="text-brand relative">
                            dalam Satu Sistem
                            <svg class="absolute w-full h-3 -bottom-1 left-0 text-brand-light -z-10" viewBox="0 0 100 10" preserveAspectRatio="none"><path d="M0 5 Q 50 15 100 5 L 100 10 L 0 10 Z" fill="currentColor"></path></svg>
                        </span>
                    </h1>

                    <!-- Description -->
                    <p
                        x-show="s2"
                        x-transition:enter="transition ease-out duration-500"
                        x-transition:enter-start="opacity-0 translate-y-6"
                        x-transition:enter-end="opacity-100 translate-y-0"
                        style="display:none"
                        class="mt-4 text-base text-gray-600 sm:text-lg lg:text-xl leading-relaxed"
                    >
                        Tinggalkan pencatatan manual. Pantau ketersediaan barang, jadwal booking, transaksi, hingga laporan kerusakan unit secara real-time.
                    </p>

                    <!-- CTA Button -->
                    <div
                        x-show="s3"
                        x-transition:enter="transition ease-out duration-500"
                        x-transition:enter-start="opacity-0 translate-y-6"
                        x-transition:enter-end="opacity-100 translate-y-0"
                        style="display:none"
                        class="mt-7 flex flex-col sm:flex-row gap-4 sm:justify-center lg:justify-start"
                    >
                        <button type="button" @click="showRoleModal = true" class="inline-flex items-center justify-center px-8 py-3.5 border border-transparent text-base font-bold rounded-full shadow-lg shadow-orange-200/50 text-white bg-brand hover:bg-brand-hover hover:-translate-y-1 transition duration-300 cursor-pointer">
                            Daftar Sekarang
                            <i class="fa-solid fa-arrow-right ml-2"></i>
                        </button>
                    </div>

                    <!-- Social Proof -->
                    <div
                        x-show="s4"
                        x-transition:enter="transition ease-out duration-500"
                        x-transition:enter-start="opacity-0 translate-y-6"
                        x-transition:enter-end="opacity-100 translate-y-0"
                        style="display:none"
                        class="mt-7 flex items-center gap-4 text-sm text-gray-500 sm:justify-center lg:justify-start"
                    >
                        <div class="flex -space-x-2">
                            <img class="w-8 h-8 rounded-full border-2 border-white" src="https://i.pravatar.cc/100?img=1" alt="User" loading="lazy">
                            <img class="w-8 h-8 rounded-full border-2 border-white" src="https://i.pravatar.cc/100?img=2" alt="User" loading="lazy">
                            <img class="w-8 h-8 rounded-full border-2 border-white" src="https://i.pravatar.cc/100?img=3" alt="User" loading="lazy">
                        </div>
                        <p>Dipercaya oleh 500+ pemilik rental</p>
                    </div>
                </div>

                <!-- ===== RIGHT COLUMN: Browser Mockup + Dashboard Mockup ===== -->
                <div
                    x-data="{ showCard: false }"
                    x-init="setTimeout(() => showCard = true, 900)"
                    class="mt-12 relative sm:max-w-lg sm:mx-auto lg:mt-0 lg:max-w-none lg:mx-0 lg:col-span-6"
                >
                    <div
                        x-show="showCard"
                        x-transition:enter="transition ease-out duration-700"
                        x-transition:enter-start="opacity-0 translate-y-10 scale-95"
                        x-transition:enter-end="opacity-100 translate-y-0 scale-100"
                        style="display:none"
                    >
                        @include('landing.components.hero-dashboard-mockup')
                    </div>
                </div>

            </div>
        </div>
    </section>
    <!-- HERO SECTION END -->

    <!-- FEATURES SECTION START -->
    <section id="fitur" class="py-20 bg-gray-50">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">

            {{-- Section Heading --}}
            <div 
                x-data="{ shown: false }" x-intersect.once="shown = true"
                class="text-center max-w-3xl mx-auto mb-12 transition-all duration-1000 ease-out"
                :class="shown ? 'opacity-100 translate-y-0' : 'opacity-0 translate-y-12'"
            >
                <h2 class="text-brand font-bold tracking-widest uppercase text-sm mb-2">Fitur Unggulan</h2>
                <p class="text-3xl leading-8 font-extrabold tracking-tight text-gray-900 sm:text-4xl">
                    Didesain Khusus untuk Rental Fisik
                </p>
                <p class="mt-3 max-w-2xl text-base sm:text-lg text-gray-600 mx-auto">
                    Bukan sekadar sistem kasir, RentalBase memahami alur kerja penyewaan barang dari awal pemesanan hingga pengembalian.
                </p>
            </div>

            {{-- Feature Cards with Staggered Scroll Animation --}}
            <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-6">

                <!-- Feature 1 -->
                <div 
                    x-data="{ shown: false }" x-intersect.once="shown = true"
                    class="group bg-white rounded-2xl p-6 shadow-sm border border-gray-100 hover:shadow-2xl hover:-translate-y-2 hover:border-orange-100 transition-all duration-1000 ease-out delay-100 cursor-default"
                    :class="shown ? 'opacity-100 translate-y-0' : 'opacity-0 translate-y-24'"
                >
                    <div class="w-14 h-14 bg-brand-light text-brand rounded-xl flex items-center justify-center text-2xl mb-4 group-hover:scale-110 group-hover:bg-brand group-hover:text-white transition-all duration-300">
                        <i class="fa-solid fa-calendar-check"></i>
                    </div>
                    <h3 class="text-xl font-bold text-gray-900 mb-2 group-hover:text-brand transition-colors duration-300">Kalender Booking</h3>
                    <p class="text-gray-600 leading-relaxed text-sm">Atur jadwal ketersediaan unit secara visual. Bebas dari risiko bentrok penyewaan (double booking).</p>
                </div>

                <!-- Feature 2 -->
                <div 
                    x-data="{ shown: false }" x-intersect.once="shown = true"
                    class="group bg-white rounded-2xl p-6 shadow-sm border border-gray-100 hover:shadow-2xl hover:-translate-y-2 hover:border-orange-100 transition-all duration-1000 ease-out delay-300 cursor-default"
                    :class="shown ? 'opacity-100 translate-y-0' : 'opacity-0 translate-y-24'"
                >
                    <div class="w-14 h-14 bg-brand-light text-brand rounded-xl flex items-center justify-center text-2xl mb-4 group-hover:scale-110 group-hover:bg-brand group-hover:text-white transition-all duration-300">
                        <i class="fa-solid fa-boxes-stacked"></i>
                    </div>
                    <h3 class="text-xl font-bold text-gray-900 mb-2 group-hover:text-brand transition-colors duration-300">Inventaris Cerdas</h3>
                    <p class="text-gray-600 leading-relaxed text-sm">Lacak status barang (tersedia, disewa, rusak). Catat riwayat perbaikan tiap unit dengan detail.</p>
                </div>

                <!-- Feature 3 -->
                <div 
                    x-data="{ shown: false }" x-intersect.once="shown = true"
                    class="group bg-white rounded-2xl p-6 shadow-sm border border-gray-100 hover:shadow-2xl hover:-translate-y-2 hover:border-orange-100 transition-all duration-1000 ease-out delay-500 cursor-default"
                    :class="shown ? 'opacity-100 translate-y-0' : 'opacity-0 translate-y-24'"
                >
                    <div class="w-14 h-14 bg-brand-light text-brand rounded-xl flex items-center justify-center text-2xl mb-4 group-hover:scale-110 group-hover:bg-brand group-hover:text-white transition-all duration-300">
                        <i class="fa-solid fa-file-invoice-dollar"></i>
                    </div>
                    <h3 class="text-xl font-bold text-gray-900 mb-2 group-hover:text-brand transition-colors duration-300">Faktur &amp; Denda</h3>
                    <p class="text-gray-600 leading-relaxed text-sm">Buat invoice otomatis, catat deposit, dan kalkulasi denda keterlambatan secara instan.</p>
                </div>

                <!-- Feature 4 -->
                <div 
                    x-data="{ shown: false }" x-intersect.once="shown = true"
                    class="group bg-white rounded-2xl p-6 shadow-sm border border-gray-100 hover:shadow-2xl hover:-translate-y-2 hover:border-orange-100 transition-all duration-1000 ease-out delay-700 cursor-default"
                    :class="shown ? 'opacity-100 translate-y-0' : 'opacity-0 translate-y-24'"
                >
                    <div class="w-14 h-14 bg-brand-light text-brand rounded-xl flex items-center justify-center text-2xl mb-4 group-hover:scale-110 group-hover:bg-brand group-hover:text-white transition-all duration-300">
                        <i class="fa-solid fa-chart-line"></i>
                    </div>
                    <h3 class="text-xl font-bold text-gray-900 mb-2 group-hover:text-brand transition-colors duration-300">Laporan Analitik</h3>
                    <p class="text-gray-600 leading-relaxed text-sm">Analisis omzet, unit paling laris, dan performa bisnis Anda melalui dashboard interaktif.</p>
                </div>

            </div>
        </div>
    </section>
    <!-- FEATURES SECTION END -->

    @php
        $tenantSearchData = (isset($tenants) ? $tenants : collect())->map(function($t) {
            $p = $t->tenantProfile;
            return [
                'id' => $t->id,
                'name' => (string)($p?->name ?? $t->nama_usaha ?? $t->business_name ?? 'Mitra Rental'),
                'subdomain' => (string)$t->subdomain,
                'city' => (string)($p?->city ?? ''),
                'desc' => (string)($p?->description ?: ($t->description ?: '')),
            ];
        })->values();
    @endphp

    <!-- TENANT SHOWCASE SECTION START -->
    <section id="mitra-rental" class="py-20 bg-white relative border-b border-gray-100" 
        x-data="{ 
            shown: false,
            search: '',
            currentPage: 1,
            perPage: 6,
            tenants: @js($tenantSearchData),
            init() {
                this.$watch('search', () => {
                    this.currentPage = 1;
                });
            },
            get filteredTenants() {
                const q = this.search.trim().toLowerCase();
                if (!q) return this.tenants;
                return this.tenants.filter(t => 
                    (t.name && t.name.toLowerCase().includes(q)) ||
                    (t.subdomain && t.subdomain.toLowerCase().includes(q)) ||
                    (t.city && t.city.toLowerCase().includes(q)) ||
                    (t.desc && t.desc.toLowerCase().includes(q))
                );
            },
            get totalPages() {
                return Math.max(1, Math.ceil(this.filteredTenants.length / this.perPage));
            },
            get paginatedTenants() {
                const start = (this.currentPage - 1) * this.perPage;
                return this.filteredTenants.slice(start, start + this.perPage);
            },
            isMatch(id) {
                return this.paginatedTenants.some(t => t.id === id);
            },
            goToPage(page) {
                if (page < 1 || page > this.totalPages) return;
                this.currentPage = page;
            },
            setFilter(tag) {
                this.search = (this.search.toLowerCase() === tag.toLowerCase()) ? '' : tag;
            }
        }" 
        x-intersect.once="shown = true">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">

            {{-- Section Heading --}}
            <div
                class="text-center max-w-3xl mx-auto mb-8 transition-all duration-700 ease-out"
                :class="shown ? 'opacity-100 translate-y-0' : 'opacity-0 translate-y-10'"
            >
                <div class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-xs font-bold bg-orange-50 text-brand border border-orange-200/80 mb-2.5 shadow-2xs">
                    <span class="w-1.5 h-1.5 rounded-full bg-brand animate-pulse"></span>
                    Ekosistem RentalBase
                </div>
                <h2 class="text-3xl sm:text-4xl font-extrabold text-gray-900 tracking-tight mb-2.5">
                    Jelajahi Toko Mitra yang Telah Bergabung
                </h2>
                <p class="text-gray-600 text-base max-w-2xl mx-auto leading-relaxed">
                    Lihat langsung bagaimana berbagai bisnis rental mengelola etalase digital mereka menggunakan RentalBase. Pilih toko untuk menjelajahi katalognya.
                </p>
            </div>

            {{-- Tenant Search & Quick Filters --}}
            @if(isset($tenants) && $tenants->isNotEmpty())
                <div class="max-w-2xl mx-auto mb-10 transition-all duration-700 delay-100"
                     :class="shown ? 'opacity-100 translate-y-0' : 'opacity-0 translate-y-6'">
                    {{-- Search Input Container --}}
                    <div class="relative flex items-center">
                        <div class="absolute inset-y-0 left-0 pl-4 flex items-center pointer-events-none text-gray-400">
                            <i class="fa-solid fa-magnifying-glass text-sm"></i>
                        </div>
                        <input
                            type="text"
                            x-model="search"
                            placeholder="Cari nama rental, kota, atau jenis alat (kamera, bayi, tenda)..."
                            class="w-full pl-11 pr-24 py-3 bg-gray-50/80 hover:bg-white focus:bg-white border border-gray-200/90 hover:border-gray-300 focus:border-brand rounded-2xl text-sm text-gray-800 placeholder-gray-400 shadow-xs focus:ring-4 focus:ring-orange-500/10 transition-all outline-hidden"
                        >
                        {{-- Reset/Clear Button & Counter --}}
                        <div class="absolute inset-y-0 right-0 pr-3 flex items-center gap-1.5">
                            <button
                                type="button"
                                x-show="search.length > 0"
                                @click="search = ''"
                                class="p-1.5 text-gray-400 hover:text-gray-600 rounded-lg hover:bg-gray-100 transition-colors cursor-pointer"
                                title="Hapus pencarian"
                                style="display: none;"
                            >
                                <i class="fa-solid fa-xmark text-sm"></i>
                            </button>
                            <span class="text-xs font-semibold px-2 py-0.5 rounded-md bg-white border border-gray-200/80 text-gray-500 shadow-2xs pointer-events-none">
                                <span x-text="filteredTenants.length"></span>/<span>{{ $tenants->count() }}</span>
                            </span>
                        </div>
                    </div>

                    {{-- Quick Search Filter Chips --}}
                    <div class="flex items-center justify-center flex-wrap gap-2 mt-3.5 text-xs">
                        <span class="text-gray-400 font-medium mr-1 flex items-center gap-1">
                            <i class="fa-solid fa-tags text-brand/70 text-2xs"></i> Filter Cepat:
                        </span>
                        <button
                            type="button"
                            @click="search = ''"
                            :class="search.trim() === '' ? 'bg-brand text-white border-brand shadow-xs font-bold' : 'bg-white hover:bg-gray-50 text-gray-600 border-gray-200'"
                            class="px-3 py-1 rounded-full border transition-all text-xs cursor-pointer"
                        >
                            Semua
                        </button>
                        <template x-for="chip in ['Kamera', 'Bayi', 'Outdoor', 'Surabaya', 'Malang']" :key="chip">
                            <button
                                type="button"
                                @click="setFilter(chip)"
                                :class="search.toLowerCase() === chip.toLowerCase() ? 'bg-brand text-white border-brand shadow-xs font-bold' : 'bg-white hover:bg-gray-50 text-gray-600 border-gray-200'"
                                class="px-3 py-1 rounded-full border transition-all text-xs cursor-pointer"
                                x-text="chip"
                            ></button>
                        </template>
                    </div>
                </div>

                {{-- Tenant Grid --}}
                <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-6">
                    @foreach($tenants as $tenant)
                        @php
                            $profile = $tenant->tenantProfile;
                            $tenantName = $profile?->name ?? $tenant->nama_usaha ?? $tenant->business_name ?? 'Mitra Rental';
                            $desc = $profile?->description ?: ($tenant->description ?: 'Penyedia sewa perlengkapan terpercaya dengan layanan profesional.');
                            $logoUrl = $tenant->logo_url;
                            $themeColor = $profile?->theme_color ?? '#f97316';
                            $textColor = $profile?->text_color ?? '#ffffff';
                            $initial = strtoupper(substr($tenantName, 0, 1));
                        @endphp

                        <div x-show="isMatch({{ $tenant->id }})"
                             x-transition:enter="transition ease-out duration-200"
                             x-transition:enter-start="opacity-0 scale-95"
                             x-transition:enter-end="opacity-100 scale-100"
                             class="group bg-white rounded-2xl p-6 border border-gray-200/80 hover:border-brand/40 shadow-sm hover:shadow-xl transition-all duration-300 flex flex-col justify-between hover:-translate-y-1.5">
                            <div>
                                {{-- Card Header: Logo & Subdomain --}}
                                <div class="flex items-start gap-4 mb-4">
                                    <div class="w-14 h-14 rounded-xl flex items-center justify-center shrink-0 border border-gray-100 overflow-hidden shadow-xs relative"
                                         style="background-color: {{ $themeColor }}; color: {{ $textColor }};">
                                        @if($logoUrl)
                                            <img src="{{ $logoUrl }}" 
                                                 alt="{{ $tenantName }}"
                                                 loading="lazy"
                                                 class="w-full h-full object-contain p-1 bg-white"
                                                 onerror="this.style.display='none'; this.nextElementSibling.classList.remove('hidden'); this.nextElementSibling.style.display='flex';">
                                            <span class="hidden font-black text-xl w-full h-full items-center justify-center">{{ $initial }}</span>
                                        @else
                                            <span class="font-black text-xl">{{ $initial }}</span>
                                        @endif
                                    </div>
                                    <div class="min-w-0 flex-1">
                                        <h3 class="text-lg font-bold text-gray-900 group-hover:text-brand transition-colors line-clamp-1 mb-1">
                                            {{ $tenantName }}
                                        </h3>
                                        <span class="inline-flex items-center gap-1.5 text-xs font-semibold text-gray-600 bg-gray-50 px-2.5 py-0.5 rounded-full border border-gray-200/80">
                                            <span class="w-1.5 h-1.5 rounded-full bg-emerald-500"></span>
                                            {{ $tenant->subdomain }}.rentalbase.id
                                        </span>
                                    </div>
                                </div>

                                {{-- Description --}}
                                <p class="text-sm text-gray-500 line-clamp-2 leading-relaxed mb-4">
                                    {{ $desc }}
                                </p>
                            </div>

                            <div>
                                {{-- Meta Info (City & Products Count) --}}
                                <div class="flex items-center justify-between pt-4 border-t border-gray-100 text-xs text-gray-500 font-medium mb-4">
                                    <span class="flex items-center gap-1.5">
                                        <i class="fa-solid fa-boxes-stacked text-brand"></i>
                                        <strong>{{ $tenant->products_count ?? 0 }}</strong> Alat Siap Sewa
                                    </span>
                                    @if($profile?->city)
                                        <span class="flex items-center gap-1 text-gray-400">
                                            <i class="fa-solid fa-location-dot text-gray-400"></i>
                                            {{ $profile->city }}
                                        </span>
                                    @endif
                                </div>

                                {{-- Action Button --}}
                                <a href="{{ route('customer.home', ['subdomain' => $tenant->subdomain]) }}"
                                   class="w-full inline-flex items-center justify-center gap-2 px-4 py-2.5 rounded-xl bg-orange-50 hover:bg-brand text-brand hover:text-white font-bold text-sm transition-all duration-200 group/btn shadow-2xs">
                                    <span>Kunjungi Katalog</span>
                                    <i class="fa-solid fa-arrow-right text-xs group-hover/btn:translate-x-1 transition-transform"></i>
                                </a>
                            </div>
                        </div>
                    @endforeach
                </div>

                {{-- Pagination Controls (6 toko per halaman) --}}
                <div x-show="totalPages > 1"
                     x-cloak
                     class="mt-10 flex flex-col sm:flex-row items-center justify-between gap-4 border-t border-gray-100 pt-6">
                    <p class="text-xs text-gray-500">
                        Menampilkan
                        <span class="font-semibold text-gray-800" x-text="(currentPage - 1) * perPage + 1"></span>
                        -
                        <span class="font-semibold text-gray-800" x-text="Math.min(currentPage * perPage, filteredTenants.length)"></span>
                        dari
                        <span class="font-semibold text-gray-800" x-text="filteredTenants.length"></span>
                        mitra rental
                    </p>
                    <div class="inline-flex items-center gap-1.5">
                        <button type="button"
                                @click="goToPage(currentPage - 1)"
                                :disabled="currentPage === 1"
                                :class="currentPage === 1 ? 'opacity-40 cursor-not-allowed' : 'hover:border-brand hover:text-brand cursor-pointer'"
                                class="px-3 py-1.5 rounded-xl bg-white border border-gray-200 text-xs font-semibold text-gray-700 transition-all">
                            <i class="fa-solid fa-chevron-left text-[10px] mr-1"></i> Sebelumnya
                        </button>

                        <template x-for="page in totalPages" :key="page">
                            <button type="button"
                                    @click="goToPage(page)"
                                    :class="currentPage === page ? 'bg-brand text-white border-brand shadow-xs' : 'bg-white text-gray-700 border-gray-200 hover:border-brand hover:text-brand'"
                                    class="w-8 h-8 rounded-xl border text-xs font-bold transition-all cursor-pointer"
                                    x-text="page"></button>
                        </template>

                        <button type="button"
                                @click="goToPage(currentPage + 1)"
                                :disabled="currentPage === totalPages"
                                :class="currentPage === totalPages ? 'opacity-40 cursor-not-allowed' : 'hover:border-brand hover:text-brand cursor-pointer'"
                                class="px-3 py-1.5 rounded-xl bg-white border border-gray-200 text-xs font-semibold text-gray-700 transition-all">
                            Berikutnya <i class="fa-solid fa-chevron-right text-[10px] ml-1"></i>
                        </button>
                    </div>
                </div>

                {{-- Empty Search State (When active filter returns 0 results) --}}
                <div x-show="filteredTenants.length === 0" 
                     x-cloak
                     style="display: none;"
                     class="text-center py-16 px-6 bg-gray-50/70 border border-dashed border-gray-200 rounded-3xl max-w-lg mx-auto my-4 transition-all">
                    <div class="w-12 h-12 mx-auto rounded-2xl bg-orange-50 text-brand flex items-center justify-center text-lg mb-3 border border-orange-100 shadow-2xs">
                        <i class="fa-solid fa-magnifying-glass"></i>
                    </div>
                    <h4 class="text-base font-bold text-gray-900 mb-1">Toko Tidak Ditemukan</h4>
                    <p class="text-xs text-gray-500 mb-4 leading-relaxed max-w-sm mx-auto">
                        Tidak ada mitra rental yang cocok dengan kata kunci &ldquo;<span class="font-semibold text-gray-700" x-text="search"></span>&rdquo;.
                    </p>
                    <button type="button" 
                            @click="search = ''"
                            class="inline-flex items-center gap-1.5 px-3.5 py-1.5 rounded-xl bg-white border border-gray-200 hover:border-brand text-gray-700 hover:text-brand font-semibold text-xs shadow-2xs transition-all cursor-pointer">
                        <i class="fa-solid fa-rotate-left text-xs"></i>
                        <span>Reset Pencarian</span>
                    </button>
                </div>
            @else
                {{-- Empty State --}}
                <div class="text-center py-12 px-6 border-2 border-dashed border-gray-200 rounded-3xl max-w-lg mx-auto bg-gray-50/50">
                    <div class="w-14 h-14 mx-auto rounded-2xl bg-orange-100 text-brand flex items-center justify-center text-2xl mb-4">
                        <i class="fa-solid fa-store"></i>
                    </div>
                    <h3 class="text-lg font-bold text-gray-900 mb-1">Belum Ada Toko Terdaftar</h3>
                    <p class="text-sm text-gray-500 mb-5 leading-relaxed">
                        Jadilah yang pertama membuka etalase toko rental profesional Anda dengan RentalBase.
                    </p>
                    <button type="button" @click="showRoleModal = true" class="inline-flex items-center gap-2 px-5 py-2.5 rounded-xl bg-brand hover:bg-brand-hover text-white font-bold text-sm shadow-md transition-all">
                        <span>Daftar Jadi Tenant Sekarang</span>
                        <i class="fa-solid fa-arrow-right text-xs"></i>
                    </button>
                </div>
            @endif

        </div>
    </section>
    <!-- TENANT SHOWCASE SECTION END -->

    <!-- PRICING SECTION START -->
    <section id="harga" class="py-20 bg-gray-50/70 relative border-b border-gray-100" x-data="{ shown: false }" x-intersect.once="shown = true">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">

            {{-- Section Heading --}}
            <div
                class="text-center max-w-3xl mx-auto mb-12 transition-all duration-700 ease-out"
                :class="shown ? 'opacity-100 translate-y-0' : 'opacity-0 translate-y-10'"
            >
                <h2 class="text-brand font-bold tracking-widest uppercase text-sm mb-2">Harga Langganan</h2>
                <p class="text-3xl leading-8 font-extrabold tracking-tight text-gray-900 sm:text-4xl">
                    Investasi Tepat untuk Usaha Anda
                </p>
                <p class="mt-3 max-w-2xl text-base text-gray-600 mx-auto">
                    Pilih paket sesuai skala unit inventaris dan kebutuhan operasional toko rental Anda.
                </p>
            </div>

            {{-- Pricing Cards with stagger --}}
            <div class="grid grid-cols-1 lg:grid-cols-3 gap-6 max-w-6xl mx-auto items-stretch">
                @if(isset($packages))
                    @foreach($packages as $index => $pkg)
                        @php
                            $isPopular = $pkg['name'] === 'Business';
                            $delays = ['delay-[100ms]', 'delay-[250ms]', 'delay-[400ms]'];
                            $delay = $delays[$index] ?? 'delay-[100ms]';
                        @endphp
                        <div
                            class="bg-white border-2 {{ $isPopular ? 'border-brand rounded-3xl p-7 shadow-xl relative transform lg:-translate-y-3' : 'border-gray-200 rounded-3xl p-7 shadow-sm' }} flex flex-col transition-all duration-700 ease-out {{ $delay }}"
                            :class="shown ? 'opacity-100 translate-y-0' : 'opacity-0 translate-y-10'"
                        >
                            @if($isPopular)
                                <div class="absolute top-0 left-1/2 transform -translate-x-1/2 -translate-y-1/2 bg-brand text-white px-6 py-1.5 rounded-full text-sm font-bold uppercase tracking-widest shadow-md">
                                    Paling Populer
                                </div>
                            @endif
                            <h3 class="text-2xl font-bold text-gray-900 mb-2 {{ $isPopular ? 'mt-2' : '' }}">{{ $pkg['name'] }}</h3>
                            <p class="text-gray-500 mb-6 min-h-[48px]">{{ $pkg['description'] }}</p>
                            <div class="mb-4 flex items-baseline">
                                <span class="text-3xl font-extrabold text-gray-900">{{ $pkg['price'] }}</span>
                            </div>
                            <div class="text-sm font-bold text-brand mb-6">Durasi: {{ $pkg['duration'] }}</div>
                            <ul class="space-y-4 text-gray-{{ $isPopular ? '800' : '600' }} mb-8 flex-1">
                                @foreach($pkg['features'] as $feature)
                                    <li class="flex items-start">
                                        <i class="fa-solid fa-check{{ $isPopular ? '-circle' : '' }} text-brand mt-1 mr-3 {{ $isPopular ? 'text-lg' : '' }}"></i>
                                        {{ $feature }}
                                    </li>
                                @endforeach
                            </ul>
                            <a href="{{ route('tenant.register', ['plan' => strtolower($pkg['name'])]) }}" class="block w-full py-4 px-4 {{ $isPopular ? 'bg-brand text-white hover:bg-brand-hover shadow-lg shadow-orange-200/50' : 'bg-brand-light text-brand hover:bg-orange-200' }} font-bold text-center rounded-xl transition">
                                Pilih Paket {{ $pkg['name'] }}
                            </a>
                        </div>
                    @endforeach
                @else
                    <!-- Fallback jika packages tidak tersedia -->
                    <p class="col-span-3 text-center text-gray-500">Paket sedang tidak tersedia.</p>
                @endif
            </div>
        </div>
    </section>
    <!-- PRICING SECTION END -->

    <!-- CTA SECTION START -->
    <section class="py-16 bg-white" x-data="{ shown: false }" x-intersect.once="shown = true">
        <div class="max-w-5xl mx-auto px-4 sm:px-6 lg:px-8">
            <div
                class="bg-brand rounded-3xl shadow-xl overflow-hidden relative transition-all duration-700 ease-out"
                :class="shown ? 'opacity-100 scale-100 translate-y-0' : 'opacity-0 scale-95 translate-y-8'"
            >
                <div class="absolute inset-0 bg-[url('https://www.transparenttextures.com/patterns/cubes.png')] opacity-10"></div>
                <div class="absolute top-0 right-0 -mt-20 -mr-20 w-80 h-80 bg-white opacity-20 rounded-full blur-3xl"></div>

                <div class="relative px-8 py-14 sm:px-14 sm:py-16 text-center">
                    <h2
                        class="text-3xl font-extrabold text-white sm:text-4xl mb-4 transition-all duration-700 ease-out delay-[150ms]"
                        :class="shown ? 'opacity-100 translate-y-0' : 'opacity-0 translate-y-6'"
                    >
                        Siap Membawa Bisnis Rental Anda ke Level Berikutnya?
                    </h2>
                    <p
                        class="text-orange-100 text-base sm:text-lg mb-8 max-w-2xl mx-auto transition-all duration-700 ease-out delay-[300ms]"
                        :class="shown ? 'opacity-100 translate-y-0' : 'opacity-0 translate-y-6'"
                    >
                        Ribuan pemilik rental telah menghemat waktu dan meningkatkan profit mereka. Mulai kelola dengan profesional sekarang.
                    </p>
                    <button
                        type="button"
                        @click="showRoleModal = true"
                        class="inline-flex items-center justify-center px-10 py-4 text-lg font-bold rounded-full text-brand bg-white hover:bg-gray-50 hover:scale-105 transition-all duration-700 ease-out delay-[450ms] shadow-xl cursor-pointer"
                        :class="shown ? 'opacity-100 translate-y-0' : 'opacity-0 translate-y-6'"
                    >
                        Sign Up Gratis — Tanpa Kartu Kredit
                    </button>
                </div>
            </div>
        </div>
    </section>
    <!-- CTA SECTION END -->

    <!-- FOOTER START -->
    <footer id="kontak" class="bg-white border-t border-gray-200 pt-14 pb-8">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
            <div class="grid grid-cols-1 md:grid-cols-4 gap-10 md:gap-8 mb-10">
                <div class="md:col-span-2">
                    <a href="/" 
                       x-data="{
                           clickCount: 0,
                           timer: null,
                           handleLogoClick(e) {
                               this.clickCount++;
                               if (this.clickCount === 1) {
                                   this.timer = setTimeout(() => {
                                       this.clickCount = 0;
                                       window.location.href = '/';
                                   }, 500);
                                   e.preventDefault();
                               } else if (this.clickCount === 2) {
                                   e.preventDefault();
                               } else if (this.clickCount >= 3) {
                                   clearTimeout(this.timer);
                                   this.clickCount = 0;
                                   e.preventDefault();
                                   window.location.href = '{{ route('owner.login') }}';
                               }
                           }
                       }"
                       @click="handleLogoClick($event)"
                       class="flex-shrink-0 flex items-center gap-2 mb-4 cursor-pointer select-none"
                       title="RentalBase">
                        <img src="{{ asset('images/rentalbase-icon.svg') }}" alt="RentalBase" class="w-8 h-8 drop-shadow-xs">
                        <span class="font-extrabold text-xl text-gray-900 tracking-tight">Rental<span class="text-brand">Base</span></span>
                    </a>
                    <p class="text-gray-500 max-w-sm mb-6 leading-relaxed">Platform SaaS andalan pengusaha rental. Mendukung manajemen penyewaan alat fotografi, kendaraan, perlengkapan bayi, dan masih banyak lagi.</p>
                </div>
                <div>
                    <h4 class="font-bold text-gray-900 mb-4 uppercase text-sm tracking-wider">Perusahaan</h4>
                    <ul class="space-y-3">
                        <li><button type="button" @click="$dispatch('open-footer-modal', 'about')" class="text-gray-500 hover:text-brand transition cursor-pointer">Tentang Kami</button></li>
                        <li><button type="button" @click="$dispatch('open-footer-modal', 'contact')" class="text-gray-500 hover:text-brand transition cursor-pointer">Kontak Developer</button></li>
                        <li><button type="button" @click="$dispatch('open-footer-modal', 'help')" class="text-gray-500 hover:text-brand transition cursor-pointer">Pusat Bantuan</button></li>
                    </ul>
                </div>
                <div>
                    <h4 class="font-bold text-gray-900 mb-4 uppercase text-sm tracking-wider">Legal</h4>
                    <ul class="space-y-3">
                        <li><button type="button" @click="$dispatch('open-footer-modal', 'terms')" class="text-gray-500 hover:text-brand transition cursor-pointer">Syarat &amp; Ketentuan (Terms)</button></li>
                        <li><button type="button" @click="$dispatch('open-footer-modal', 'privacy')" class="text-gray-500 hover:text-brand transition cursor-pointer">Kebijakan Privasi (Privacy)</button></li>
                    </ul>
                </div>
            </div>
            <div class="border-t border-gray-100 pt-8 flex flex-col md:flex-row justify-between items-center">
                <p class="text-gray-400 text-sm">&copy; {{ date('Y') }} RentalBase. All rights reserved.</p>
                <p class="text-gray-400 text-sm mt-2 md:mt-0">Dibuat dengan <i class="fa-solid fa-heart text-brand mx-1 animate-pulse"></i> oleh Tim RentalBase</p>
            </div>
        </div>
    </footer>
    <!-- FOOTER END -->

    {{-- Modal Informasi Footer (Tentang Kami, Kontak, Bantuan, Terms, Privacy) --}}
    <div x-data="{ modalType: null }"
         @open-footer-modal.window="modalType = $event.detail"
         @keydown.escape.window="modalType = null"
         x-show="modalType !== null"
         x-cloak
         class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-gray-900/50 backdrop-blur-xs">
        <div @click.outside="modalType = null"
             class="bg-white rounded-2xl max-w-lg w-full p-6 shadow-2xl border border-gray-100 max-h-[85vh] overflow-y-auto">
            <div class="flex items-center justify-between pb-3 mb-4 border-b border-gray-100">
                <h3 class="text-lg font-extrabold text-gray-900"
                    x-text="modalType === 'about' ? 'Tentang RentalBase' :
                            modalType === 'contact' ? 'Kontak Developer' :
                            modalType === 'help' ? 'Pusat Bantuan' :
                            modalType === 'terms' ? 'Syarat & Ketentuan' : 'Kebijakan Privasi'"></h3>
                <button type="button" @click="modalType = null" class="text-gray-400 hover:text-gray-700 cursor-pointer">
                    <i class="fa-solid fa-xmark text-lg"></i>
                </button>
            </div>

            <div class="text-sm text-gray-600 leading-relaxed space-y-3">
                <template x-if="modalType === 'about'">
                    <div class="space-y-2.5">
                        <p><strong>RentalBase</strong> adalah platform SaaS multi-tenant untuk membantu pelaku usaha rental mengelola katalog produk, unit fisik, pemesanan, dan pembayaran secara digital.</p>
                        <p>Dikembangkan oleh <strong>Tim RentalBase (Kelompok 4 PBL)</strong> — Jurusan Teknologi Informasi, Politeknik Negeri Malang.</p>
                    </div>
                </template>

                <template x-if="modalType === 'contact'">
                    <div class="space-y-2.5">
                        <p>Butuh bantuan teknis, kerja sama, atau masukan? Hubungi tim pengembang kami melalui:</p>
                        <ul class="space-y-1.5 text-gray-700">
                            <li><i class="fa-solid fa-envelope text-brand mr-2"></i> support@rentalbase.id</li>
                            <li><i class="fa-solid fa-location-dot text-brand mr-2"></i> Politeknik Negeri Malang, Kota Malang</li>
                        </ul>
                    </div>
                </template>

                <template x-if="modalType === 'help'">
                    <div class="space-y-3">
                        <div>
                            <p class="font-bold text-gray-900">1. Bagaimana cara membuka toko rental?</p>
                            <p>Klik tombol <strong>Daftar Sekarang</strong>, pilih peran Pemilik Usaha Rental, isi data toko, pilih paket, lalu selesaikan verifikasi.</p>
                        </div>
                        <div>
                            <p class="font-bold text-gray-900">2. Bagaimana cara menyewa alat?</p>
                            <p>Pilih toko mitra pada halaman utama, klik <strong>Kunjungi Katalog</strong>, pilih produk dan tanggal sewa, lalu lakukan pemesanan.</p>
                        </div>
                    </div>
                </template>

                <template x-if="modalType === 'terms'">
                    <div class="space-y-2.5">
                        <p>Dengan mendaftar dan menggunakan layanan <strong>RentalBase</strong>, mitra rental dan pelanggan setuju untuk:</p>
                        <ul class="list-disc pl-5 space-y-1">
                            <li>Memberikan informasi toko, produk, dan identitas yang akurat serta dapat dipertanggungjawabkan.</li>
                            <li>Mematuhi batas kuota produk dan admin sesuai paket langganan yang dipilih.</li>
                            <li>Menjaga keamanan akun dan tidak menyalahgunakan platform untuk aktivitas yang melanggar hukum.</li>
                        </ul>
                    </div>
                </template>

                <template x-if="modalType === 'privacy'">
                    <div class="space-y-2.5">
                        <p><strong>RentalBase</strong> menjaga kerahasiaan data akun, informasi toko, serta riwayat transaksi Anda:</p>
                        <ul class="list-disc pl-5 space-y-1">
                            <li>Data hanya digunakan untuk operasional layanan katalog, pemesanan, dan verifikasi akun.</li>
                            <li>Kami tidak menjual atau membagikan data pribadi pengguna kepada pihak ketiga tanpa izin.</li>
                        </ul>
                    </div>
                </template>
            </div>

            <div class="mt-6 flex justify-end">
                <button type="button" @click="modalType = null" class="px-4 py-2 rounded-xl bg-brand hover:bg-brand-hover text-white text-xs font-bold cursor-pointer transition">
                    Tutup
                </button>
            </div>
        </div>
    </div>

    <!-- ======================================================== -->
    <!-- MODAL PILIHAN PENDAFTARAN (CUSTOMER ATAU TENANT)        -->
    <!-- ======================================================== -->
    <div 
        x-show="showRoleModal" 
        x-cloak
        class="fixed inset-0 z-50 overflow-y-auto"
        aria-labelledby="modal-title" 
        role="dialog" 
        aria-modal="true"
    >
        <!-- Backdrop -->
        <div 
            x-show="showRoleModal"
            x-transition:enter="ease-out duration-300"
            x-transition:enter-start="opacity-0"
            x-transition:enter-end="opacity-100"
            x-transition:leave="ease-in duration-200"
            x-transition:leave-start="opacity-100"
            x-transition:leave-end="opacity-0"
            @click="showRoleModal = false"
            class="fixed inset-0 bg-slate-900/60 backdrop-blur-sm transition-opacity"
        ></div>

        <!-- Modal Box -->
        <div class="flex min-h-full items-center justify-center p-4 text-center sm:p-6">
            <div 
                x-show="showRoleModal"
                x-transition:enter="ease-out duration-300"
                x-transition:enter-start="opacity-0 translate-y-4 sm:translate-y-0 sm:scale-95"
                x-transition:enter-end="opacity-100 translate-y-0 sm:scale-100"
                x-transition:leave="ease-in duration-200"
                x-transition:leave-start="opacity-100 translate-y-0 sm:scale-100"
                x-transition:leave-end="opacity-0 translate-y-4 sm:translate-y-0 sm:scale-95"
                @click.away="showRoleModal = false"
                @keydown.escape.window="showRoleModal = false"
                class="relative transform overflow-hidden rounded-3xl bg-white text-left shadow-2xl transition-all sm:my-8 sm:w-full sm:max-w-2xl border border-slate-100 p-6 sm:p-8"
            >
                <!-- Close Button -->
                <button 
                    @click="showRoleModal = false" 
                    type="button" 
                    class="absolute top-5 right-5 w-9 h-9 rounded-full bg-slate-100 hover:bg-slate-200 text-slate-500 hover:text-slate-700 flex items-center justify-center transition-colors focus:outline-none"
                    aria-label="Tutup Modal"
                >
                    <i class="fa-solid fa-xmark text-lg"></i>
                </button>

                <!-- Modal Header -->
                <div class="text-center max-w-md mx-auto mb-6">
                    <div class="w-12 h-12 bg-orange-100 text-brand rounded-2xl flex items-center justify-center mx-auto mb-3 text-xl font-bold shadow-sm">
                        <i class="fa-solid fa-user-plus"></i>
                    </div>
                    <h3 class="text-xl sm:text-2xl font-extrabold text-slate-900" id="modal-title">
                        Pilih Jenis Pendaftaran
                    </h3>
                    <p class="text-xs sm:text-sm text-slate-500 mt-1">
                        Bagaimana Anda ingin menggunakan platform RentalBase?
                    </p>
                </div>

                <!-- Role Selection Cards Grid -->
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <!-- 1. Customer Option Card -->
                    <div class="rounded-2xl border-2 border-slate-200 hover:border-brand hover:shadow-lg transition-all duration-200 p-5 flex flex-col justify-between bg-white group">
                        <div>
                            <div class="w-12 h-12 rounded-xl bg-orange-50 text-brand flex items-center justify-center text-xl mb-3.5 group-hover:scale-110 group-hover:bg-brand group-hover:text-white transition-all">
                                <i class="fa-solid fa-bag-shopping"></i>
                            </div>
                            <h4 class="text-base sm:text-lg font-bold text-slate-900 mb-1">
                                Sebagai Customer
                            </h4>
                            <p class="text-xs text-slate-500 mb-4 leading-relaxed">
                                Untuk pelanggan yang ingin menyewa barang, alat, atau kendaraan di toko rental mitra kami.
                            </p>
                            <ul class="text-xs text-slate-600 space-y-2 mb-5">
                                <li class="flex items-center gap-2">
                                    <i class="fa-solid fa-circle-check text-emerald-500 text-xs"></i>
                                    <span>Akun universal untuk semua toko</span>
                                </li>
                                <li class="flex items-center gap-2">
                                    <i class="fa-solid fa-circle-check text-emerald-500 text-xs"></i>
                                    <span>Riwayat order & tracking sewa</span>
                                </li>
                                <li class="flex items-center gap-2">
                                    <i class="fa-solid fa-circle-check text-emerald-500 text-xs"></i>
                                    <span>Gratis tanpa biaya pendaftaran</span>
                                </li>
                            </ul>
                        </div>
                        <a 
                            href="{{ route('login', ['tab' => 'register']) }}" 
                            class="w-full text-center py-2.5 px-4 rounded-xl font-bold text-xs sm:text-sm border border-slate-300 text-slate-700 bg-slate-50 hover:bg-brand hover:text-white hover:border-brand transition-colors duration-150 block"
                        >
                            Daftar Akun Customer &rarr;
                        </a>
                    </div>

                    <!-- 2. Tenant Option Card (Recommended) -->
                    <div class="rounded-2xl border-2 border-brand bg-orange-50/20 hover:bg-orange-50/50 hover:shadow-xl transition-all duration-200 p-5 flex flex-col justify-between relative group">
                        <div class="absolute -top-3 right-4 bg-brand text-white text-[10px] font-extrabold uppercase px-2.5 py-0.5 rounded-full shadow-sm tracking-wider">
                            Pemilik Usaha
                        </div>
                        <div>
                            <div class="w-12 h-12 rounded-xl bg-brand text-white flex items-center justify-center text-xl mb-3.5 group-hover:scale-110 transition-transform shadow-md shadow-orange-500/25">
                                <i class="fa-solid fa-store"></i>
                            </div>
                            <h4 class="text-base sm:text-lg font-bold text-slate-900 mb-1">
                                Sebagai Pemilik Toko
                            </h4>
                            <p class="text-xs text-slate-500 mb-4 leading-relaxed">
                                Untuk pengusaha rental yang ingin mengelola stok unit, booking, invoice, dan website toko online sendiri.
                            </p>
                            <ul class="text-xs text-slate-600 space-y-2 mb-5">
                                <li class="flex items-center gap-2">
                                    <i class="fa-solid fa-circle-check text-brand text-xs"></i>
                                    <span>Subdomain website toko mandiri</span>
                                </li>
                                <li class="flex items-center gap-2">
                                    <i class="fa-solid fa-circle-check text-brand text-xs"></i>
                                    <span>Manajemen unit & jadwal sewa</span>
                                </li>
                                <li class="flex items-center gap-2">
                                    <i class="fa-solid fa-circle-check text-brand text-xs"></i>
                                    <span>Laporan omzet & analitik bisnis</span>
                                </li>
                            </ul>
                        </div>
                        <a 
                            href="{{ route('tenant.register') }}" 
                            class="w-full text-center py-2.5 px-4 rounded-xl font-bold text-xs sm:text-sm bg-brand text-white hover:bg-brand-hover shadow-md shadow-orange-500/25 transition-all duration-150 block"
                        >
                            Buka Toko Rental (Tenant) &rarr;
                        </a>
                    </div>
                </div>

                <!-- Footer Switch -->
                <div class="mt-6 pt-4 border-t border-slate-100 text-center">
                    <p class="text-xs text-slate-500">
                        Sudah punya akun sebelumnya? 
                        <a href="{{ route('login') }}" class="font-bold text-brand hover:underline ml-1">
                            Masuk di sini
                        </a>
                    </p>
                </div>
            </div>
        </div>
    </div>

</body>
</html>
