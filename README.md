# Mrs. Shoe & Bag

Aplikasi web booking jasa perawatan sepatu, tas, helm, koper, perlengkapan bayi, dan furnitur untuk UMKM **Mrs. Shoe & Bag** (Limo, Depok). Pelanggan bisa melakukan booking dan pembayaran via QRIS, staf menangani pesanan harian, dan admin mengelola data master serta laporan penjualan.

Project ini disusun untuk Tugas Besar mata kuliah **Pengembangan Aplikasi Website**, Program Studi Sistem Informasi, Universitas Telkom.

## Anggota Kelompok

| No | Nama | NIM |
|---|---|---|
| 1 | Vitro Ramadhanta Mawardi | 102042500132 |
| 2 | Callysta Dasnisywara Saraswati | 102042500013 |
| 3 | M. Ikhsan Ibni Ulwan | 102042530005 |
| 4 | Rahmadiyati Solihah | 102042500194 |
| 5 | Syauqi Fathurrahman | 102042500012 |

## Teknologi

| Komponen | Keterangan |
|---|---|
| Framework | Laravel 13 (PHP 8.3+, disarankan 8.4) |
| Database | MySQL (Laragon) |
| Frontend | Blade + Tailwind CSS v4 (Vite) |
| Data awal | Migration + seeder (akun demo, 7 kategori, 45 layanan, 7 bahan beserta takaran contoh, 30 pesanan contoh) |
| Export PDF | `barryvdh/laravel-dompdf` (opsional, otomatis fallback ke halaman siap cetak) |
| Pengujian | PHPUnit, 47 tes fitur (`php artisan test`) |

## Fitur Utama

| No | Fitur | Lokasi Kode |
|---|---|---|
| 1 | Login dan manajemen sesi | `AuthController`, halaman `/login` |
| 2 | Hak akses berbasis peran (Admin, Staf, Customer) | `EnsureRole`, `routes/web.php`, `resources/views/layouts/panel.blade.php` |
| 3 | CRUD 4 data master (Kategori, Layanan, Akun, Bahan) | `Admin/CategoryController`, `ServiceController`, `UserController`, `MaterialController` |
| 4 | Alur transaksi dan pelacakan status pesanan & pembayaran | Booking online atau input staf di toko (`Admin/OrderController::store`) -> menunggu konfirmasi -> dikonfirmasi -> diproses -> siap diambil -> selesai |
| 5 | Perhitungan biaya otomatis | `(harga + treatment tambahan) x jumlah`, Express 2x, on-site +Rp100.000 (`Order::calculateTotal`). Layanan berharga rentang / "Tanya admin" baru bisa dibayar setelah admin menandai harganya final. Stok bahan terpotong otomatis (`takaran x jumlah barang`) saat pesanan mulai dikerjakan (`StockService`) |
| 6 | Laporan penjualan & stok bahan, export CSV / PDF | `Admin/ReportController` |
| 7 | Pencarian, filter, dan pengurutan data | Pesanan, stok bahan, layanan, kategori, akun, customer, dan riwayat pesanan customer |
| 8 | Validasi input dan pesan error berbahasa Indonesia | Semua form autentikasi, booking, dan panel admin, pesan bawaan di `lang/id/` |
| 9 | Dashboard ringkas sesuai peran | Dashboard admin (dengan pendapatan), dashboard staf, dan dashboard customer |
| 10 | Tampilan responsif (ponsel dan desktop) | Tailwind CSS v4 dengan font lokal di `public/fonts` |

## Akun Demo

Akun berikut otomatis dibuat saat menjalankan seeder:

| Peran | Email | Password | Hak Akses |
|---|---|---|---|
| Admin | `admin@mrsshoebag.com` | `admin123` | Semua menu: dashboard & pendapatan, pesanan, stok & data bahan, laporan & export, layanan, kategori, customer, akun admin & staf |
| Staf | `staf@mrsshoebag.com` | `staf123` | Dashboard operasional (tanpa angka pendapatan), input & kelola pesanan, catat stok bahan |
| Customer | `budi@example.com` | `password` | Booking, riwayat pesanan saya, dan profil |

Akun customer tambahan dari seeder: `sari@example.com` dan `dimas@example.com` (password: `password`). Tamu juga dapat booking tanpa akun melalui tautan pesanan bertoken rahasia.

Hak akses diatur di `routes/web.php` menggunakan middleware `role:admin,staf` dan `role:admin` (lihat `app/Http/Middleware/EnsureRole.php`).

## Cara Menjalankan di Lokal (Windows + Laragon)

### Prasyarat

- Laragon dengan **PHP 8.3+** (disarankan 8.4) dan **MySQL** aktif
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

Opsional, pasang paket PDF agar tombol Export PDF langsung mengunduh file `.pdf`:

```bash
composer require barryvdh/laravel-dompdf
```

3. Salin file konfigurasi dan buat application key:

```bash
copy .env.example .env
php artisan key:generate
```

4. Buat database `mrsshoebag` di MySQL (lewat HeidiSQL/phpMyAdmin atau CLI Laragon), lalu jalankan migrasi, seeder, dan symlink storage:

```bash
mysql -u root -e "CREATE DATABASE IF NOT EXISTS mrsshoebag;"
php artisan migrate:fresh --seed
php artisan storage:link
```

5. Opsional, build ulang aset Tailwind CSS:

```bash
npm install
npm run build
```

6. Jalankan server lokal:

```bash
php artisan serve
```

Buka aplikasi di browser: http://127.0.0.1:8000

### Catatan Pengembangan

- Jika `npm run build` belum dijalankan, aplikasi tetap tampil normal karena memakai CSS cadangan di `public/css/app.css`.
- Saat mengedit class Tailwind di file Blade, jalankan `npm run dev` di terminal kedua agar CSS ikut terkompilasi otomatis.
- Jika `barryvdh/laravel-dompdf` tidak terpasang, tombol Export PDF tetap berfungsi dengan membuka versi siap cetak (`Ctrl+P` lalu simpan sebagai PDF).
- Bukti bayar maksimal 10 MB (`proof_max_mb` di `config/laundry.php`). Batas upload PHP diatur di `config/php/upload.ini` dan otomatis dipakai oleh `php artisan serve`, jadi `php.ini` tidak perlu diubah.
- Hasil uji black box ada di `docs/Hasil-Uji-Black-Box.pdf`.
- Semua font disimpan secara lokal di `public/fonts`, jadi aplikasi tetap bisa didemokan tanpa koneksi internet.

## Pengujian

Jalankan seluruh 47 tes fitur menggunakan PHPUnit (memakai SQLite in-memory sesuai `phpunit.xml`):

```bash
php artisan test
```

## Pengaturan Toko (`.env`)

| Variabel | Fungsi |
|---|---|
| `ADMIN_WHATSAPP` | Nomor WhatsApp toko dengan format `62xxx` |
| `OPENING_HOURS` | Jam buka toko, misalnya `Setiap hari, 10.00 sampai 21.00` |
| `QRIS_IMAGE` | Path gambar QRIS toko (bawaan: `images/qris.png` di dalam `public/`) |
| `MAIL_*` | Konfigurasi email konfirmasi pesanan (bawaan: `log`, tersimpan di `storage/logs/laravel.log`) |
| `FONNTE_TOKEN` | Opsional, token Fonnte untuk mengirim notifikasi WhatsApp otomatis |

## Struktur Folder Penting

```text
app/
├── Http/
│   ├── Controllers/
│   │   ├── Admin/        # Panel toko (dashboard, pesanan, stok bahan, laporan, layanan, kategori, customer, akun)
│   │   └── Customer/     # Booking, pembayaran QRIS, dashboard & profil customer
│   └── Middleware/       # EnsureRole & EnsureCustomer
├── Models/               # User, Category, Service, Order, OrderItem, Material, StockMovement
└── Services/             # BookingService, StockService, GoogleReviews, WhatsAppService, OrderNotifier
database/
├── migrations/           # Skema users (+role, phone), categories, services, orders, order_items,
│                         # materials, material_service (takaran), stock_movements
└── seeders/              # DatabaseSeeder (akun demo, pricelist, pesanan contoh), MaterialSeeder (stok & takaran contoh)
resources/
├── css/app.css           # Tailwind CSS v4 & token warna brand
└── views/                # Blade (layouts, partials, admin, customer, auth, emails)
tests/
└── Feature/              # HakAksesTest, DataMasterTest, BookingDanLaporanTest, AturanBookingDanLoginTest,
                          # InputPesananStafTest, StokBahanTest
```
