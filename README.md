# RentalBase

**RentalBase: Equipment Rental System** adalah sistem informasi penyewaan peralatan berbasis web yang dirancang untuk membantu penyedia rental peralatan mengelola proses penyewaan secara terstruktur dan terintegrasi.

Sistem ini dikembangkan untuk mendukung berbagai jenis usaha rental peralatan, seperti rental perlengkapan bayi, camping/outdoor, fotografi, party equipment, dan peralatan lainnya.

## Tentang Project

RentalBase menggunakan konsep **multi-client**, sehingga beberapa penyedia rental dapat menggunakan satu aplikasi dan satu database dengan data masing-masing tetap terpisah berdasarkan `client_id`.

Setiap client memiliki:

* Data peralatan dan kategori sendiri
* Data transaksi sendiri
* Akun Admin Rental sendiri
* Domain atau subdomain sendiri
* Masa lisensi penggunaan sistem

Contoh:

```text
jaya.rentalbase.com
outdoor.rentalbase.com
```

RentalBase bukan merupakan marketplace. Customer mengakses rental tertentu melalui domain atau subdomain client tersebut.

## Aktor Sistem

RentalBase memiliki tiga aktor utama:

| Aktor            | Peran                                                                                                                                           |
| ---------------- | ----------------------------------------------------------------------------------------------------------------------------------------------- |
| **Owner**        | Mengelola client, akun Admin Rental, lisensi, subdomain, dan monitoring sistem                                                                  |
| **Admin Rental** | Mengelola operasional rental, peralatan, stok, booking, pembayaran, pengiriman, pengembalian, dan kondisi barang                                |
| **Customer**     | Melihat peralatan, melakukan booking, mengunggah bukti pembayaran, melihat status penyewaan, serta mengelola proses pengiriman dan pengembalian |

## Fitur Utama

### Customer

* Melihat katalog peralatan
* Mencari dan memfilter peralatan
* Melihat detail peralatan
* Mengecek ketersediaan
* Melakukan booking
* Mengisi data jaminan identitas
* Mengunggah bukti pembayaran
* Melihat status transaksi
* Melihat informasi pengiriman dan pengembalian
* Memberikan tanggapan terhadap laporan kondisi atau kerusakan

### Admin Rental

* Mengelola profil dan branding rental
* Mengelola kategori
* Mengelola peralatan
* Mengelola stok dan ketersediaan
* Mengelola booking
* Memverifikasi pembayaran
* Memeriksa data jaminan identitas
* Mengelola informasi pengiriman
* Mengelola pengembalian
* Melakukan pemeriksaan kondisi barang
* Mengelola laporan kerusakan
* Melihat laporan operasional

### Owner

* Mengelola client
* Mengelola akun Admin Rental
* Mengelola subdomain
* Mengelola lisensi
* Melihat monitoring sistem

## Alur Penyewaan

```text
Customer
   ↓
Melihat Peralatan
   ↓
Cek Ketersediaan
   ↓
Booking
   ↓
Jaminan Identitas
   ↓
Pembayaran
   ↓
Upload Bukti Pembayaran
   ↓
Verifikasi Admin Rental
   ↓
Pengiriman / Pengambilan
   ↓
Penyewaan
   ↓
Pengembalian
   ↓
Pemeriksaan Kondisi
   ↓
Selesai
```

## Teknologi

* **Backend:** Laravel 13 / PHP 8.3
* **Frontend:** Laravel Blade, Livewire 4, Tailwind CSS v4, Alpine.js & Vite
* **Database:** PostgreSQL (Supabase)
* **Realtime & Notifikasi:** Pusher, Laravel Echo & WebPush
* **Ekspor & Auth:** DomPDF, Maatwebsite Excel & Laravel Socialite (Google OAuth)
* **Version Control:** Git & GitHub

## Struktur Multi-Client

Data antar client dipisahkan menggunakan `client_id`.

```text
                 RentalBase
                     │
             ┌───────┴───────┐
             │               │
        Client A          Client B
             │               │
        Products          Products
        Bookings          Bookings
        Payments          Payments
             │               │
             └───────┬───────┘
                     │
              PostgreSQL
```

Setiap proses yang berhubungan dengan data client harus memastikan data hanya dapat diakses oleh client yang sesuai.

## Aturan Utama

* Satu transaksi hanya berasal dari satu client.
* Tidak terdapat marketplace atau fitur pemilihan rental oleh customer.
* Tidak terdapat konsep branch/cabang dalam sistem.
* Tidak menggunakan deposit uang.
* Pembayaran dilakukan secara manual melalui transfer bank dan bukti pembayaran.
* Sistem tidak melakukan integrasi payment gateway.
* Sistem tidak melakukan integrasi API kurir atau GPS.
* Pengiriman menggunakan jasa kurir pihak ketiga atau pengambilan/pengantaran langsung.
* Data identitas customer digunakan sebagai jaminan administratif dan tidak menggunakan verifikasi identitas eksternal.
* Data antar client harus tetap terisolasi.
* Core layout dan fitur sistem dikendalikan oleh RentalBase, sedangkan client dapat melakukan kustomisasi branding seperti nama, logo, dan warna tema.

## Status Project

**Milestone 3 (Final Release)**

Seluruh modul inti hingga pengujian akhir telah diselesaikan:

```text
Project Setup
    ↓
Database Foundation
    ↓
Authentication
    ↓
Customer Home
    ↓
Equipment
    ↓
Availability
    ↓
Booking
    ↓
Payment
    ↓
Shipping & Return
    ↓
Condition & Damage
    ↓
Admin
    ↓
Owner
    ↓
Testing
```

## Cara Menjalankan Aplikasi (Lokal)

1. Clone repository:

```bash
git clone https://github.com/tersiqo/RentalBase.git
cd RentalBase
```

2. Install dependency PHP dan Node.js:

```bash
composer install
npm install
npm run build
```

3. Salin konfigurasi environment & generate application key:

```bash
cp .env.example .env
php artisan key:generate
```

4. Konfigurasikan koneksi PostgreSQL pada `.env`, kemudian jalankan migrasi & seeder data demo:

```bash
php artisan migrate
php artisan db:seed --class=ProductionMasterDemoSeeder
```

5. Jalankan aplikasi (serta queue worker jika menguji email/notifikasi):

```bash
php artisan serve
# (opsional di terminal terpisah)
php artisan queue:work
```

Aplikasi dapat diakses melalui:

```text
http://127.0.0.1:8000
```

## Akun Uji (Demo Seeder)

Akun di bawah ini disediakan melalui `ProductionMasterDemoSeeder` untuk keperluan pengujian (bukan kredensial pribadi):

| Peran            | Halaman Login  | Email                     | Password   | Keterangan                         |
| ---------------- | -------------- | ------------------------- | ---------- | ---------------------------------- |
| **Owner Pusat**  | `/owner/login` | `owner@rentalbase.id`     | `12345678` | Verifikasi tenant & langganan      |
| **Admin Rental** | `/login`       | `budi@babyrental.com`     | `12345678` | Admin toko *Baby Rental Studio*    |
| **Customer**     | `/login`       | `budi.santoso@gmail.com`  | `12345678` | Akun penyewa contoh                |

*(Akses storefront toko contoh: `/client/babyrental`)*

## Repository

Repository ini digunakan sebagai pusat source code, dokumentasi, dan pengembangan RentalBase.

```text
RentalBase/
├── app/
├── bootstrap/
├── config/
├── database/
├── public/
├── resources/
├── routes/
├── storage/
├── tests/
├── .env.example
├── artisan
├── composer.json
└── README.md
```

## Tim Pengembang

RentalBase dikembangkan sebagai proyek pembelajaran dan pengembangan sistem informasi oleh tim mahasiswa.

| Anggota | Peran                                |
| ------- | ------------------------------------ |
| Tersiqo | Project Manager & System Analyst     |
| Yanuar  | Frontend & UI/UX                     |
| Fiza    | Backend & Database                   |
| Zaskia  | Quality Assurance & Technical Writer |
