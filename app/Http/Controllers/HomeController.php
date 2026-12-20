<?php

namespace App\Http\Controllers;

use App\Models\Category;
use App\Services\GoogleReviews;

class HomeController extends Controller
{
    // Halaman depan: daftar kategori barang. Harga baru tampil di dalam booking.
    public function index()
    {
        return view('home', [
            'categories' => Category::active()->ordered()
                ->whereHas('services', fn ($q) => $q->active()->main())
                // Harga termurah per kategori, cth "mulai 55K" di sepatu
                ->withMin(['services as min_price' => fn ($q) => $q->active()->main()->where('price', '>', 0)], 'price')
                ->get(),
            // 3 ulasan Google acak (null = bagian disembunyikan kalau API key kosong)
            'reviews' => GoogleReviews::forHomepage(3),
        ]);
    }
}
