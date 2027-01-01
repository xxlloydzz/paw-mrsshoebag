# Mrs. Shoe & Bag

Website pelayanan customer yang bergerak di melayani jasa perawatan sepatu, tas, helm, koper, perlengkapan bayi, dan furnitur untuk UMKM **Mrs. Shoe & Bag** (10 cabang Jabodetabek, cabang default: Gerai Minangkabau, Jakarta Selatan). Pelanggan dapat melakukan booking online, memilih cabang tujuan, dan membayar secara otomatis melalui **Xendit Payment Gateway** (QRIS, Virtual Account, dan e-wallet) atau bayar langsung di toko; staf menangani operasional harian, dan admin mengelola data master (data barang inventaris, barang pesanan, dll) serta laporan penjualan.

Project ini disusun untuk Tugas Besar mata kuliah **Pengembangan Aplikasi Website**, Program Studi Sistem Informasi, Universitas Telkom Jakarta.

## Anggota Kelompok

| No | Nama | NIM |
|---|---|---|
| 1 | Vitro Ramadhanta Mawardi | 102042500132 |
| 2 | Callysta Daniswara Saraswati | 102042500013 |
| 3 | M. Ikhsan Ibni Ulwan | 102042530005 |
| 4 | Rahmadiyati Sholihah | 102042500194 |
| 5 | Syauqi Fathurrahman | 102042500012 |

## Aturan transaksi dan operasional

- Booking pelanggan harus dikonfirmasi toko dan memiliki harga final sebelum pembayaran. Pelanggan dapat membatalkan sampai barang diterima atau pengerjaan dimulai selama belum membayar. Staf dapat menolak booking yang masih menunggu konfirmasi. Pembatalan setelah konfirmasi hanya dapat dilakukan oleh pelanggan yang memenuhi syarat atau admin sebelum pengerjaan.
- Pembayaran kasir memakai tombol khusus. Invoice online aktif harus berhasil ditutup sebelum pembatalan atau pembayaran kasir. Pesanan hanya dapat diselesaikan setelah lunas. Status selesai dan dibatalkan bersifat final.
- Invoice PDF tersedia di detail pesanan lunas. Akses tamu menggunakan tautan pesanan pribadi. Untuk mengirim tautan reset password dan notifikasi ke alamat asli, gunakan konfigurasi mailer yang dapat mengirim email. Mailer log hanya menyimpan pesan secara lokal.
- Pembayaran terlambat pada pesanan batal dan pembayaran sebelum konfirmasi masuk antrean refund di dashboard admin. Buka detail pesanan untuk memprosesnya. Bila tersedia ID permintaan pembayaran Xendit, admin dapat mengajukan refund dan memeriksa statusnya. Arahkan webhook refund ke endpoint Xendit yang sama. Jika respons tidak pasti, periksa dashboard Xendit sebelum melakukan tindakan lanjutan. Untuk transaksi manual, kembalikan dana terlebih dahulu lalu catat nomor bukti.
- Migrasi mempertahankan saldo lama di Minangkabau. Cabang lain mulai dari nol. Admin menugaskan staf melalui menu Akun dan menetapkan saldo awal sesuai stok fisik. Setiap pengajuan stok manual dari staf harus disetujui admin. Pemakaian bahan saat pengerjaan otomatis mengikuti cabang pesanan.
- Grafik pendapatan mengikuti waktu pembayaran WIB. Jumlah dan daftar pesanan mengikuti tanggal booking. Pilih satu hari untuk grafik per jam. Laporan refund dikelompokkan menurut waktu perubahan terakhir.

## Teknologi

| Komponen | Keterangan |
|---|---|
| Framework | Laravel 13 (PHP 8.3+, produksi PHP 8.5) |
| Database | MySQL (Laragon lokal) & TiDB Cloud Serverless MySQL (produksi) |
| Payment Gateway | Xendit Invoice API v2 + Webhook otomatis (`POST /webhooks/xendit`) |
| Deployment | Vercel (`vercel-php@0.9.0`, region `sin1`) |
| Frontend | Blade + Tailwind CSS v4 (tipografi **Poppins** & **Plus Jakarta Sans**) |
| Data awal | Migration + seeder (akun demo lokal, 7 kategori, 45 layanan, 7 bahan beserta takaran contoh, 30 pesanan contoh) |
| Export PDF | `barryvdh/laravel-dompdf` (opsional, otomatis fallback ke halaman siap cetak) |
| Pengujian | PHPUnit, **73 tes fitur** (`php artisan test`) |

## Fitur Utama

| No | Fitur | Lokasi Kode |
|---|---|---|
| 1 | Login, registrasi, manajemen sesi & proteksi profil | `AuthController`, `Customer/ProfileController`, halaman `/login`, `/register`, `/customer/profile` |
| 2 | Hak akses berbasis peran (Admin, Staf, Customer) | `EnsureRole`, `EnsureCustomer`, `routes/web.php`, `resources/views/layouts/panel.blade.php` |
| 3 | CRUD 4 data master (Kategori, Layanan, Akun, Bahan) | `Admin/CategoryController`, `ServiceController`, `UserController`, `MaterialController` |
| 4 | Alur transaksi, pemilihan 10 cabang, pembayaran otomatis Xendit dan pelacakan status | Booking bertahap (dengan simpan draf & tombol kembali antar-langkah) atau input staf (`Admin/OrderController::store`), pembayaran online via **Xendit** (`XenditService`, `XenditWebhookController`) yang otomatis sinkron ke `Lunas` (zona waktu WIB) atau opsi bayar di toko |
| 5 | Perhitungan biaya dan stok otomatis | `(harga + treatment tambahan) x jumlah`, kecepatan **Reguler** atau **Express** (2x harga), **Home Service** (+Rp100.000 khusus kategori Furnitur & rumah), serta addon `Springbed Two Side` khusus Springbed (`BookingService`, `Order::calculateTotal`). Layanan harga rentang / "Tanya admin" menunggu harga final sebelum dibayar. Stok bahan terpotong otomatis saat pesanan mulai dikerjakan (`StockService`) |
| 6 | Laporan penjualan dan stok bahan, export CSV / PDF | `Admin/ReportController` (termasuk perlindungan CSV formula injection) |
| 7 | Pencarian, filter, dan pengurutan data | Pesanan, stok bahan, layanan, kategori, akun, customer, dan riwayat pesanan customer |
| 8 | Validasi input, pesan error bahasa Indonesia dan pengerasan keamanan | Validasi WhatsApp, kebijakan password 8–72 karakter, verifikasi `current_password` saat ganti email/password profil, rate limiting, `SecurityHeaders` (CSP, HSTS, `X-Frame-Options`, `no-store`), dan perlindungan form basi di panel toko |
| 9 | Dashboard ringkas sesuai peran | Dashboard admin (dengan pendapatan 30 hari & grafik 7 hari), dashboard staf operasional, dan dashboard customer |
| 10 | Tampilan responsif (smartphone, tablet, desktop) | Tailwind CSS v4 dengan skala tipografi responsif **Poppins** & **Plus Jakarta Sans** |

## Akun Demo (Khusus Instalasi Lokal)

> **Catatan Keamanan:** Akun di bawah ini hanya dibuat otomatis oleh `DatabaseSeeder` untuk pengembangan dan pengujian lokal. Untuk deployment online/produksi, **wajib ganti password Admin dan Staf** melalui menu **Akun** agar tidak dapat diakses publik.

| Peran | Email | Password (Lokal) | Hak Akses |
|---|---|---|---|
| Admin | `admin@mrsshoebag.com` | `admin123` | Semua menu: dashboard & pendapatan, pesanan, stok & data bahan, laporan & export, layanan, kategori, customer, akun admin & staf |
| Staf | `staf@mrsshoebag.com` | `staf123` | Dashboard operasional (tanpa angka pendapatan), input & kelola pesanan, tandai lunas kasir, ajukan perubahan stok bahan |
| Customer | `budi@example.com` | `password` | Booking, pembayaran Xendit, riwayat pesanan Saya, dan profil |

Akun customer tambahan dari seeder: `sari@example.com` dan `dimas@example.com` (password lokal: `password`). Tamu juga dapat booking tanpa akun melalui tautan pesanan bertoken acak 40 karakter.

Hak akses diatur di `routes/web.php` menggunakan Middleware `role:admin,staf` dan `role:admin` (lihat `app/Http/Middleware/EnsureRole.php`).

## Cara Menjalankan di Lokal (Windows + Laragon)

### Prasyarat

- Laragon dengan **PHP 8.3+** (disarankan 8.4/8.5, ekstensi `zip` dan `pdo_mysql` aktif) dan **MySQL** aktif
- **Composer**
- **Node.js & npm** (opsional, hanya dibutuhkan jika ingin build ulang Tailwind CSS)

### Langkah Instalasi

1. Clone repository dan masuk ke folder project:

```bash
git clone https://github.com/xxlloydzz/paw-mrsshoebag.git
cd paw-mrsshoebag
```

2. Pasang dependency PHP:

```bash
composer install
```

3. Salin file konfigurasi dan buat application key:

```bash
copy .env.example .env
php artisan key:generate
```

4. Buat database `mrsshoebag` di MySQL (lewat HeidiSQL/phpMyAdmin atau CLI Laragon), lalu jalankan migrasi dan seeder:

```bash
mysql -u root -e "CREATE DATABASE IF NOT EXISTS mrsshoebag;"
php artisan migrate:fresh --seed
```

5. *(Opsional)* Isi `XENDIT_SECRET_KEY` dan `XENDIT_WEBHOOK_TOKEN` (mode Sandbox/Test Mode) di `.env` jika ingin mencoba pembayaran online Xendit secara lokal. Tanpa kunci Xendit, booking tetap berjalan dengan opsi **Bayar nanti di toko**.

6. *(Opsional)* Build ulang aset Tailwind CSS:

```bash
npm install
npm run build
```

7. Jalankan server lokal:

```bash
php artisan serve
```

Buka aplikasi di browser: http://127.0.0.1:8000

### Catatan Pengembangan

- Jika `npm run build` belum dijalankan, aplikasi tetap tampil normal karena memakai CSS siap pakai di `public/css/app.css`.
- Jika `barryvdh/laravel-dompdf` tidak terpasang, tombol Export PDF tetap berfungsi dengan membuka versi siap cetak (`Ctrl+P` lalu simpan sebagai PDF).
- Hasil uji black box terbaru ada di `docs/Hasil-Uji-Black-Box.pdf`.

## Pengujian

Jalankan seluruh **73 tes fitur** menggunakan PHPUnit (memakai SQLite in-memory sesuai `phpunit.xml`):

```bash
php artisan test
```

## Pengaturan Aplikasi (`.env`)

| Variabel | Fungsi |
|---|---|
| `XENDIT_SECRET_KEY` | Secret API Key Xendit (Test Mode / Live Mode) untuk membuat & memverifikasi invoice pembayaran |
| `XENDIT_WEBHOOK_TOKEN` | Webhook Verification Token Xendit untuk validasi header `x-callback-token` pada `POST /webhooks/xendit` |
| `DEFAULT_BRANCH` | Kode cabang default booking (bawaan: `minangkabau`) |
| `ADMIN_WHATSAPP` | Nomor WhatsApp toko dengan format `62xxx` |
| `OPENING_HOURS` | Jam buka toko, misalnya `Setiap hari, 10.00 sampai 21.00` |
| `MAIL_*` | Konfigurasi email konfirmasi pesanan (bawaan: `log`, tersimpan di `storage/logs/laravel.log`) |
| `FONNTE_TOKEN` | Opsional, token Fonnte untuk mengirim notifikasi WhatsApp secara otomatis |
| `GOOGLE_PLACES_API_KEY` | Opsional, kunci Google Places API (New) untuk menampilkan ulasan Google Maps di beranda |

## Struktur Folder Penting

```text
app/
├── Http/
│   ├── Controllers/
│   │   ├── Admin/                # Panel toko (dashboard, pesanan, stok bahan, laporan, layanan, kategori, customer, akun)
│   │   ├── Customer/             # Booking bertahap, pembayaran Xendit, dashboard & profil customer
│   │   ├── AuthController.php    # Login, register, logout, rate limiting
│   │   └── XenditWebhookController.php  # Endpoint webhook otomatis Xendit (verifikasi token, nominal, idempotensi)
│   └── Middleware/               # EnsureRole, EnsureCustomer, SecurityHeaders
├── Models/                       # User, Category, Service, Order, OrderItem, Material, StockMovement
└── Services/                     # BookingService, XenditService, StockService, GoogleReviews, WhatsAppService, OrderNotifier
database/
├── migrations/                   # Skema users, categories, services, orders (+branch, +xendit), order_items,
│                                 # materials, material_service, stock_movements
└── seeders/                      # DatabaseSeeder (akun demo, pricelist 45 layanan, 30 pesanan contoh), MaterialSeeder
resources/
├── css/app.css                   # Tailwind CSS v4, skala responsif Poppins & Plus Jakarta Sans, token warna brand
└── views/                        # Blade (layouts, partials, admin, customer, auth, emails)
tests/
└── Feature/                      # HakAksesTest, DataMasterTest, BookingDanLaporanTest, AturanBookingDanLoginTest,
                                  # InputPesananStafTest, StokBahanTest, SecurityAuditRegressionTest, RevisiPawTest
```
