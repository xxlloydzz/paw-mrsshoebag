<?php

namespace Database\Seeders;

use App\Models\Category;
use App\Models\Order;
use App\Models\Service;
use App\Models\User;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        // ---------- Akun demo (dua peran toko + customer) ----------
        User::updateOrCreate(
            ['email' => 'admin@mrsshoebag.com'],
            ['name' => 'Admin Mrs. Shoe & Bag', 'password' => 'admin123', 'role' => 'admin', 'phone' => '6285283213030'],
        );
        User::updateOrCreate(
            ['email' => 'staf@mrsshoebag.com'],
            ['name' => 'Staf Gerai Limo', 'password' => 'staf123', 'role' => 'staf', 'phone' => '6281200000001'],
        );

        $customers = collect([
            ['Budi Santoso', 'budi@example.com', '6281111111111'],
            ['Sari Wulandari', 'sari@example.com', '6281222222222'],
            ['Dimas Pratama', 'dimas@example.com', '6281333333333'],
        ])->map(fn ($c) => User::updateOrCreate(
            ['email' => $c[1]],
            ['name' => $c[0], 'password' => 'password', 'role' => 'customer', 'phone' => $c[2]],
        ));

        // ---------- Kategori barang ----------
        $categories = [
            ['sepatu', 'Sepatu', 'Kanvas, suede, leather, boots, white shoes'],
            ['tas', 'Tas', 'Fabric, kanvas, leather, bag spa'],
            ['helm', 'Helm', 'Cleaning, desinfektan, deodorant'],
            ['koper', 'Koper', 'Cabin size, baggage M dan L'],
            ['bayi', 'Perlengkapan bayi', 'Stroller, car seat, baby box'],
            ['rumah', 'Furnitur & rumah', 'Springbed, sofa, karpet, gordyn'],
            ['lainnya', 'Lainnya', 'Topi, dompet, jaket'],
        ];
        $categoryId = [];
        foreach ($categories as $i => [$slug, $name, $description]) {
            $categoryId[$slug] = Category::updateOrCreate(
                ['slug' => $slug],
                ['name' => $name, 'description' => $description, 'sort_order' => $i + 1, 'is_active' => true],
            )->id;
        }

        // ---------- Layanan & harga (sesuai pricelist Mrs. Shoe & Bag) ----------
        // [kategori, nama, deskripsi, harga, harga_maks (rentang), satuan, estimasi hari, treatment tambahan?]
        // Harga 0 = "Tanya admin". Estimasi hari bisa diubah pemilik di menu Layanan.
        $services = [
            // SHOES
            ['sepatu', 'Sepatu Kanvas', 'Cleaning & Finishing', 55000, null, 'pcs', 3],
            ['sepatu', 'Deep Clean Shoes', 'Cleaning, Detailing, Finishing', 65000, null, 'pcs', 3],
            ['sepatu', 'White Shoes', 'Cleaning, Whitening, Deodorant, Finishing', 75000, null, 'pcs', 4],
            ['sepatu', 'Suede', 'Cleaning, Oil, Mosturising, Finishing', 85000, null, 'pcs', 4],
            ['sepatu', 'Leather Shoes', 'Cleaning, Oil, Streaming, Mosturising, Finishing', 85000, null, 'pcs', 4],
            ['sepatu', 'Boots', 'Cleaning, Oil, Mosturising, Deodorant, Finishing', 150000, null, 'pcs', 5],
            ['sepatu', 'Re-Touch Shoes', 'Perbaikan warna di bagian tertentu', 65000, null, 'pcs', 5, true],
            ['sepatu', 'Coloring Shoes', 'Cat ulang warna sepatu', 400000, null, 'pcs', 7, true],

            // BAG
            ['tas', 'Bag Fabric', 'Cleaning, Detailing, Finishing', 100000, null, 'pcs', 4],
            ['tas', 'Bag Kanvas', 'Cleaning, Detailing, Finishing', 100000, null, 'pcs', 4],
            ['tas', 'Bag Leather', 'Perawatan tas kulit', 150000, null, 'pcs', 5],
            ['tas', 'Bag Spa', 'Cleaning, Treatment, Desinfektan, Steaming, Finishing', 250000, null, 'pcs', 5],
            ['tas', 'Re-Touch Bag', 'Perbaikan warna di bagian tertentu', 300000, null, 'pcs', 7, true],
            ['tas', 'Coloring Bag (1 Warna)', 'Cat ulang tas satu warna', 700000, null, 'pcs', 10, true],
            ['tas', 'Coloring Bag (Lebih dari 1 Warna)', 'Cat ulang tas lebih dari satu warna', 900000, null, 'pcs', 14, true],

            // HELM
            ['helm', 'Helm Clean', 'Cleaning, Streaming, Detailing, Desinfektan, Deodorant, Finishing', 50000, null, 'pcs', 2],

            // OTHER
            ['lainnya', 'Topi', 'Cleaning, Detailing, Finishing', 50000, null, 'pcs', 3],
            ['lainnya', 'Dompet', 'Cleaning, Mosturising, Finishing', 0, null, 'pcs', 4],
            ['lainnya', 'Jaket', 'Cleaning, Oil Leather, Mosturising, Finishing', 200000, null, 'pcs', 5],

            // KOPER
            ['koper', 'Koper Cabin Size', 'Cleaning koper ukuran kabin', 150000, null, 'pcs', 3],
            ['koper', 'Koper Baggage Size M', 'Cleaning koper ukuran M', 200000, null, 'pcs', 3],
            ['koper', 'Koper Baggage Size L', 'Cleaning koper ukuran L', 250000, null, 'pcs', 3],

            // PERLENGKAPAN BAYI
            ['bayi', 'Stroller Small / Travel Size', 'Cleaning stroller kecil', 200000, null, 'pcs', 3],
            ['bayi', 'Stroller Medium', 'Cleaning stroller medium', 250000, null, 'pcs', 3],
            ['bayi', 'Stroller Premium', 'Harga tergantung merek & kondisi', 300000, 500000, 'pcs', 4],
            ['bayi', 'Stroller Double', 'Cleaning stroller double', 400000, null, 'pcs', 4],
            ['bayi', 'Car Seat / Bouncer', 'Cleaning car seat atau bouncer', 200000, null, 'pcs', 3],
            ['bayi', 'High Chair', 'Cleaning kursi makan bayi', 250000, null, 'pcs', 3],
            ['bayi', 'Baby Box', 'Cleaning baby box', 300000, null, 'pcs', 3],
            ['bayi', 'Travel Cot', 'Cleaning travel cot', 250000, null, 'pcs', 3],
            ['bayi', 'Hip Seat', 'Cleaning hip seat', 150000, null, 'pcs', 3],
            ['bayi', 'Bedding / Bumper Set', 'Cleaning bedding atau bumper', 150000, null, 'pcs', 3],
            ['bayi', 'Alas Stroller', 'Cleaning alas stroller', 100000, null, 'pcs', 2],
            ['bayi', 'Diapers Bag', 'Cleaning tas popok', 100000, null, 'pcs', 3],
            ['bayi', 'Dolls / Nursing Pillow', 'Harga tergantung ukuran', 30000, 150000, 'pcs', 3],

            // FURNITUR & RUMAH
            ['rumah', 'Springbed Single (One Side)', 'Two side: tambah 200K', 200000, null, 'pcs', 1],
            ['rumah', 'Springbed Queen (One Side)', 'Two side: tambah 200K', 400000, null, 'pcs', 1],
            ['rumah', 'Springbed King (One Side)', 'Two side: tambah 200K', 500000, null, 'pcs', 1],
            ['rumah', 'Springbed Two Side', 'Tambahan untuk cuci dua sisi springbed', 200000, null, 'pcs', 1, true],
            ['rumah', 'Sofa / Dining Chair - General Material', 'Harga per seat', 100000, null, 'seat', 1],
            ['rumah', 'Sofa / Dining Chair - Leather', 'Harga per seat', 150000, null, 'seat', 1],
            ['rumah', 'Carpet Regular', 'Harga per m²', 30000, null, 'm2', 3],
            ['rumah', 'Carpet Premium', 'Harga per m²', 50000, null, 'm2', 3],
            ['rumah', 'Gordyn', 'Harga per m²', 15000, null, 'm2', 3],
            ['rumah', 'Vitrase', 'Harga per m²', 10000, null, 'm2', 3],
        ];

        foreach ($services as $row) {
            [$category, $name, $description, $price, $priceMax, $unit, $days] = $row;
            Service::updateOrCreate(
                ['name' => $name, 'category_id' => $categoryId[$category]],
                [
                    'description' => $description,
                    'price' => $price,
                    'price_max' => $priceMax,
                    'unit' => $unit,
                    'is_addon' => $row[7] ?? false,
                    'duration_days' => $days,
                    'is_active' => true,
                ],
            );
        }

        // ---------- Stok bahan & takaran per layanan ----------
        $this->call(MaterialSeeder::class);

        // ---------- Pesanan contoh 30 hari terakhir, supaya dashboard & laporan berisi ----------
        if (Order::exists()) {
            return;
        }

        mt_srand(2026); // angka acak yang sama setiap kali seeder dijalankan
        $mainServices = Service::where('is_addon', false)->where('price', '>', 0)->whereNull('price_max')->get();
        $itemNames = ['Nike Air Force 1 putih', 'Converse Chuck 70', 'Ransel Eiger', 'Helm KYT hitam', 'Vans Old Skool', 'Tas kulit cokelat', 'Stroller Joie', 'Sepatu kerja pantofel', 'Koper Samsonite', 'Adidas Samba'];

        for ($i = 0; $i < 30; $i++) {
            $daysAgo = 29 - $i;
            // Pesanan lama sudah selesai; pesanan baru masih berjalan.
            [$status, $payment] = match (true) {
                $i === 5, $i === 17 => ['dibatalkan', 'belum_bayar'],
                $daysAgo > 6 => ['selesai', 'lunas'],
                $daysAgo > 3 => [['diproses', 'siap_diambil'][mt_rand(0, 1)], 'lunas'],
                $daysAgo > 1 => ['dikonfirmasi', ['lunas', 'menunggu_verifikasi'][mt_rand(0, 1)]],
                default => ['menunggu_konfirmasi', ['belum_bayar', 'menunggu_verifikasi'][mt_rand(0, 1)]],
            };

            $customer = $customers[$i % 3];
            $guest = $i % 4 === 3; // sebagian booking tanpa login
            $createdAt = now()->subDays($daysAgo)->setTime(mt_rand(9, 19), mt_rand(0, 59));

            $order = new Order([
                'code' => 'MSB-' . $createdAt->format('Ymd') . '-' . str_pad((string) ($i + 1), 4, '0', STR_PAD_LEFT),
                'user_id' => $guest ? null : $customer->id,
                'customer_name' => $guest ? 'Tamu ' . ($i + 1) : $customer->name,
                'email' => $guest ? 'tamu' . ($i + 1) . '@example.com' : $customer->email,
                'whatsapp' => $guest ? '62819000000' . str_pad((string) $i, 2, '0', STR_PAD_LEFT) : $customer->phone,
                'is_express' => $i % 6 === 0,
                'on_site' => false,
                'status' => $status,
                'payment_status' => $payment,
                'payment_method' => 'qris',
                'paid_at' => $payment === 'lunas' ? $createdAt->copy()->addHour() : null,
                'estimated_done' => $createdAt->copy()->addDays(3),
            ]);
            $order->created_at = $createdAt;
            $order->updated_at = $createdAt;
            $order->save();

            $itemsTotal = 0;
            foreach (range(1, mt_rand(1, 2)) as $n) {
                $service = $mainServices[mt_rand(0, $mainServices->count() - 1)];
                $addons = $i % 5 === 0
                    ? Service::where('is_addon', true)->where('category_id', $service->category_id)->take(1)->get()
                    : collect();
                $qty = $service->unit === 'pcs' ? 1 : 2;
                $subtotal = ($service->price + $addons->sum('price')) * $qty;

                $order->items()->create([
                    'service_id' => $service->id,
                    'service_name' => $service->name,
                    'item_name' => $itemNames[($i + $n) % count($itemNames)],
                    'qty' => $qty,
                    'unit' => $service->unit,
                    'price' => $service->price,
                    'addons' => $addons->map(fn ($a) => ['id' => $a->id, 'name' => $a->name, 'price' => $a->price])->values()->all(),
                    'addons_total' => $addons->sum('price'),
                    'subtotal' => $subtotal,
                ]);
                $itemsTotal += $subtotal;
            }

            $order->update(['total' => Order::calculateTotal($itemsTotal, $order->is_express, $order->on_site)]);
        }
    }
}
