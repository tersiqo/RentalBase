@extends('auth.layout')

@section('title', 'Daftarkan Toko')

@section('content')
    <div style="text-align: center; padding: 24px 0;">
        <div style="width: 80px; height: 80px; background-color: var(--orange-50); border-radius: 50%; display: flex; align-items: center; justify-content: center; margin: 0 auto 24px;">
            <svg viewBox="0 0 24 24" fill="none" stroke="var(--orange-500)" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="width: 40px; height: 40px;">
                <path d="M3 9l1.5-4.5h15L21 9"></path>
                <path d="M3 9h18v2a3 3 0 0 1-6 0 3 3 0 0 1-6 0 3 3 0 0 1-6 0z"></path>
                <path d="M5 13v7h14v-7"></path>
            </svg>
        </div>

        <h1 style="font-size: 24px; font-weight: 800; color: var(--slate-900); margin-bottom: 16px;">
            Kamu sedang masuk sebagai Customer
        </h1>

        <p style="font-size: 15px; color: var(--slate-600); line-height: 1.6; margin-bottom: 24px;">
            Pendaftaran toko hanya bisa dilakukan dari halaman ini tanpa akun Customer yang sedang aktif.
            Supaya bisa membuka formulir pendaftaran toko, silakan keluar dulu dari akun Customer kamu.
        </p>

        <div style="background-color: var(--slate-50); border: 1px solid var(--slate-200); border-radius: 12px; padding: 16px; margin-bottom: 32px; text-align: left;">
            <p style="font-size: 13px; color: var(--slate-700); margin-bottom: 8px;"><strong>Yang perlu kamu tahu:</strong></p>
            <ul style="font-size: 13px; color: var(--slate-600); padding-left: 16px; margin: 0; line-height: 1.5;">
                <li>Akun Customer dan akun pengelola toko adalah akun yang terpisah.</li>
                <li>Setelah keluar, kamu bisa langsung mengisi formulir pendaftaran toko.</li>
                <li>Akun Customer kamu tetap ada dan bisa dipakai lagi kapan saja.</li>
            </ul>
        </div>

        <form action="{{ route('logout') }}" method="POST" style="margin: 0 0 16px;">
            @csrf
            <input type="hidden" name="redirect" value="{{ route('tenant.register') }}">
            <button type="submit" class="btn btn-primary" style="display: inline-flex; width: auto; padding: 12px 32px; cursor: pointer; border: none;">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="margin-right: 8px; width: 18px; height: 18px;">
                    <path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"></path>
                    <polyline points="16 17 21 12 16 7"></polyline>
                    <line x1="21" y1="12" x2="9" y2="12"></line>
                </svg>
                Keluar &amp; Daftar Toko
            </button>
        </form>

    </div>
@endsection
