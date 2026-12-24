<?php

// Pengaturan khusus Mrs. Shoe & Bag. Nilainya diambil dari file .env
return [
    'name' => env('LAUNDRY_NAME', 'Mrs. Shoe & Bag'),
    'tagline' => 'Care and Treatment',

    // Nomor WhatsApp admin/toko (format 62xxx). Dipakai tombol "Chat Admin".
    'admin_whatsapp' => env('ADMIN_WHATSAPP', '6285283213030'),

    // Alamat toko, tampil di halaman depan & email.
    'store_name' => env('STORE_NAME', 'Mrs. Shoe&Bag Limo (Alfamidi Super Limo)'),
    'store_address' => env('STORE_ADDRESS', 'Jl. Limo Raya No.36, RT.3/RW.2, Limo, Kec. Limo, Kota Depok, Jawa Barat 16514'),

    // Jam buka toko, cth "Setiap hari, 10.00 sampai 21.00". Kosong = tampil sebagai isian yang belum diisi.
    'opening_hours' => env('OPENING_HOURS'),

    'instagram' => env('INSTAGRAM_URL', 'https://instagram.com/mrs.shoenbag'),
    'linktree' => env('LINKTREE_URL', 'https://linktr.ee/mrs.shoenbag'),

    // Biaya tambahan (sesuai pricelist)
    'express_multiplier' => 2,      // Express = 2x harga
    'on_site_fee' => 100000,        // Dikerjakan di tempat = +100K

    // Pembayaran QRIS: simpan gambar QRIS toko di public/images/qris.png
    'qris_image' => env('QRIS_IMAGE', 'images/qris.png'),
    'qris_merchant' => env('QRIS_MERCHANT', 'MRS SHOE AND BAG'),
    'proof_max_mb' => 10, // ukuran maksimal gambar bukti bayar. Batas PHP-nya di config/php/upload.ini

    // Ulasan Google Maps (Places API New). Kosongkan key = bagian ulasan disembunyikan.
    'google_places_key' => env('GOOGLE_PLACES_API_KEY'),
    'google_reviews_query' => env('GOOGLE_REVIEWS_QUERY', 'Mrs. Shoe & Bag'),
    'google_reviews_cache_minutes' => (int) env('GOOGLE_REVIEWS_CACHE_MINUTES', 60),
    'google_reviews_min_rating' => (int) env('GOOGLE_REVIEWS_MIN_RATING', 1),

    // (Opsional) Token Fonnte untuk kirim WhatsApp otomatis.
    // Kalau kosong, WhatsApp dikirim manual lewat tombol wa.me.
    'fonnte_token' => env('FONNTE_TOKEN'),
];
