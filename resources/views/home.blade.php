@extends('layouts.base')

@section('title', 'Care and Treatment')

@section('body')
@include('partials.nav')

<main>
    {{-- Hero: kertas kotak-kotak, judul besar, foto toko seperti polaroid --}}
    <section class="paper-grid" aria-labelledby="hero-title">
        <div class="wrap grid min-h-[min(calc(100dvh-4.5rem),50rem)] items-center gap-12 pt-16 pb-14 lg:grid-cols-[minmax(0,7fr)_minmax(0,5fr)] lg:gap-16">
            <div class="@container min-w-0">
                <h1 id="hero-title" class="hero-heading">Mau treatment apa hari ini?</h1>
                <p class="mt-6 max-w-[34ch] text-lg text-ink-2">Pilih barangnya, booking di sini, lalu antar ke cabang Mrs. Shoe & Bag terdekat.</p>
                <p class="mt-8 flex flex-wrap gap-3">
                    <a class="btn btn-lg" href="{{ route('customer.orders.create') }}">Booking sekarang</a>
                    <a class="btn-quiet btn-lg" href="#pilih-barang">Lihat barang</a>
                </p>
            </div>

            <figure class="polaroid-card relative mx-auto w-full max-w-sm rotate-2 bg-paper lift border border-rule">
                <span class="absolute -top-3 left-1/2 h-6 w-28 -translate-x-1/2 -rotate-3 bg-champagne/90" aria-hidden="true"></span>
                <img class="aspect-[4/5] w-full object-cover" src="{{ asset('images/toko.jpg') }}" alt="Konter Mrs. Shoe & Bag dengan logo di meja depan" width="401" height="520">
                <figcaption class="polaroid-cap">{{ config('laundry.store_short_location') }}</figcaption>
            </figure>
        </div>
    </section>

    {{-- Pilih barang: kartu tiket berlubang di pita cokelat. Tiap kotak membuka booking di barang itu. --}}
    <section id="pilih-barang" class="on-dark bg-field-2 py-16 sm:py-20" aria-labelledby="cat-title">
        <div class="wrap">
            <div class="on-light punched relative rounded-card bg-paper px-5 pt-12 pb-8 text-ink sm:px-10">
                <h2 id="cat-title" class="text-center text-section">Pilih barangmu</h2>
                <p class="mt-2 text-center text-muted">Harga lengkap ada di langkah booking.</p>
                <ul class="cat-grid mt-10 border-t-[1.5px] border-l-[1.5px] border-ink">
                    @foreach ($categories as $category)
                        <li class="border-r-[1.5px] border-b-[1.5px] border-ink">
                            <a class="group grid h-full min-h-40 min-w-0 content-between gap-4 p-4 no-underline transition-[background-color] hover:bg-peony-soft active:bg-peony" href="{{ route('customer.orders.create', ['kategori' => $category->slug]) }}">
                                <span class="min-w-0">
                                    <span class="cat-title">{{ $category->name }}</span>
                                    <span class="mt-2 block text-xs text-muted">{{ $category->description }}</span>
                                </span>
                                <span class="flex flex-wrap items-center justify-between gap-2 text-sm">
                                    @if ($category->min_price)
                                        <span class="num">mulai {{ rtrim(rtrim(number_format($category->min_price / 1000, 1, ',', '.'), '0'), ',') }}K</span>
                                    @endif
                                    <span class="font-bold underline decoration-peony-deep decoration-2 underline-offset-4 group-hover:decoration-ink">Pilih</span>
                                </span>
                            </a>
                        </li>
                    @endforeach
                </ul>
            </div>
        </div>
    </section>

    {{-- Cara pesan + biaya tambahan dari pricelist, contoh tiket pesanan di atas garis peony --}}
    <section class="grid lg:grid-cols-2" aria-labelledby="flow-title">
        <div class="wrap py-16 sm:py-24 lg:mr-0 lg:max-w-[45rem]">
            <h2 id="flow-title" class="max-w-[12ch] text-section">Bayar online, antar ke toko.</h2>
            <ol class="mt-8 grid gap-5">
                @foreach ([['Booking', 'Pilih barang, treatment, dan tambahannya.'], ['Konfirmasi toko', 'Tunggu toko menerima pesanan dan menetapkan harga final.'], ['Pembayaran', 'Bayar online atau di kasir saat mengantar barang.']] as $i => [$title, $text])
                    <li class="grid grid-cols-[3rem_minmax(0,1fr)] items-baseline gap-3 border-t border-rule pt-4">
                        <span class="font-display text-4xl leading-none">{{ $i + 1 }}</span>
                        <span><strong class="block">{{ $title }}</strong><span class="text-ink-2">{{ $text }}</span></span>
                    </li>
                @endforeach
            </ol>
            <ul class="mt-10 flex flex-wrap gap-4" aria-label="Biaya tambahan">
                <li class="blob bg-peony"><span class="blob-num">2x</span><span class="mt-1 text-xs font-bold">Express</span></li>
                <li class="blob bg-field-2 text-field-ink"><span class="blob-num">+100K</span><span class="mt-1 text-xs font-bold">Home Service</span></li>
                <li class="blob bg-champagne"><span class="blob-num">QRIS</span><span class="mt-1 text-xs font-bold">Semua e-wallet</span></li>
            </ul>
        </div>

        <div class="stripes grid min-h-[28rem] place-items-center px-6 py-16">
            <div class="relative w-full max-w-md -rotate-2 rounded-card border-[1.5px] border-ink bg-paper p-6 sm:p-8" aria-label="Contoh tampilan status pesanan">
                <span class="absolute -top-3 -left-4 h-6 w-24 -rotate-12 bg-field-2/85" aria-hidden="true"></span>
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <strong class="num text-sm">MSB-CONTOH-01</strong>
                    <span class="badge badge-info">Sedang dicuci</span>
                </div>
                <p class="ticket-title mt-5">Sneakers putih</p>
                <p class="mt-2 text-sm text-muted">White Shoes, ditambah Re-Touch Shoes</p>
                <ol class="steps mt-6">
                    <li class="done">Konfirmasi</li><li class="done">Dikonfirmasi</li><li class="now">Dicuci</li><li>Siap</li><li>Selesai</li>
                </ol>
                <dl class="mt-6 grid grid-cols-2 gap-4 text-sm">
                    <div><dt class="text-muted">Pembayaran</dt><dd class="mt-1"><span class="badge badge-ok">Lunas</span></dd></div>
                    <div><dt class="text-muted">Perkiraan selesai</dt><dd class="mt-1 font-bold">Kamis</dd></div>
                </dl>
            </div>
        </div>
    </section>

    <div class="checks" aria-hidden="true"></div>

    {{-- Ulasan Google Maps (disembunyikan kalau API key belum diisi) --}}
    @if ($reviews)
        <section class="bg-peony-soft py-16 sm:py-24" aria-labelledby="reviews-title">
            <div class="wrap">
                <h2 id="reviews-title" class="text-section">Kata pelanggan di Google</h2>
                <ul class="mt-10 grid gap-6 md:grid-cols-3">
                    @foreach ($reviews['reviews'] as $review)
                        <li class="card grid content-start gap-3">
                            <p aria-label="{{ $review['rating'] }} dari 5 bintang">{{ str_repeat('★', $review['rating']) }}</p>
                            <blockquote><p>{{ \Illuminate\Support\Str::limit($review['text'], 240) }}</p></blockquote>
                            <p class="text-sm font-bold">{{ $review['author'] }}<span class="block font-normal text-muted">{{ $review['branch'] }}</span></p>
                        </li>
                    @endforeach
                </ul>
            </div>
        </section>
    @endif

    {{-- Kunjungi toko: kartu bertepi gelombang di atas champagne --}}
    <section class="bg-champagne px-4 pt-20 pb-24 sm:px-6" aria-labelledby="visit-title">
        <div class="relative mx-auto max-w-3xl rounded-[2rem] bg-paper px-6 py-12 text-center [--scallop-inset:1.25rem] [--scallop:var(--color-paper)] scallop-t sm:px-12">
            <h2 id="visit-title" class="text-section">Kunjungi gerai kami</h2>
            <p class="mt-2 text-sm text-muted">Tersedia {{ count(config('laundry.branches', [])) }} cabang di Jakarta & Depok — bisa pilih cabang tujuan saat booking.</p>
            <dl class="mx-auto mt-8 grid max-w-xl gap-3 text-left">
                <div class="grid gap-1 border-t border-rule pt-3 sm:grid-cols-[7rem_minmax(0,1fr)]"><dt class="text-muted">Gerai utama</dt><dd class="font-bold">{{ config('laundry.store_name') }}</dd></div>
                <div class="grid gap-1 border-t border-rule pt-3 sm:grid-cols-[7rem_minmax(0,1fr)]">
                    <dt class="text-muted">Alamat</dt>
                    <dd>
                        {{ config('laundry.store_address') }}
                        @if (config('laundry.store_maps_url'))
                            <span class="mt-1 block"><a class="text-sm font-bold underline decoration-peony-deep decoration-2 underline-offset-4" href="{{ config('laundry.store_maps_url') }}" target="_blank" rel="noopener noreferrer">Buka di Google Maps</a></span>
                        @endif
                    </dd>
                </div>
                <div class="grid gap-1 border-t border-rule pt-3 sm:grid-cols-[7rem_minmax(0,1fr)]"><dt class="text-muted">WhatsApp</dt><dd><a class="font-bold underline decoration-peony-deep decoration-2 underline-offset-4" href="https://wa.me/{{ config('laundry.admin_whatsapp') }}">+{{ config('laundry.admin_whatsapp') }}</a></dd></div>
                <div class="grid gap-1 border-t border-rule pt-3 sm:grid-cols-[7rem_minmax(0,1fr)]"><dt class="text-muted">Jam buka</dt><dd>
                    @if (config('laundry.opening_hours'))
                        {{ config('laundry.opening_hours') }}
                    @else
                        <span class="fill">Jam buka belum diisi</span>
                    @endif
                </dd></div>
            </dl>
            <div class="mt-8 flex flex-wrap justify-center gap-3">
                <a class="btn btn-lg" href="{{ route('customer.orders.create') }}">Booking sekarang</a>
                <a class="btn-quiet btn-lg" href="{{ config('laundry.linktree') }}" target="_blank" rel="noopener noreferrer">Lihat semua cabang</a>
            </div>
        </div>
    </section>
</main>

<footer class="on-dark relative scallop-t bg-field-2 py-12 text-field-ink">
    <div class="wrap grid gap-8 md:grid-cols-[minmax(0,1fr)_auto] md:items-end">
        <div>
            <p class="footer-tagline">Sampai ketemu di toko.</p>
            <img class="mt-6 h-12 w-auto" src="{{ asset('images/logo-light.png') }}" alt="Mrs. Shoe & Bag, Care and Treatment" width="476" height="122" loading="lazy">
        </div>
        <ul class="flex flex-wrap gap-x-6 gap-y-2 font-bold">
            <li><a class="decoration-champagne decoration-2 underline-offset-4 hover:underline" href="{{ config('laundry.instagram') }}">Instagram</a></li>
            <li><a class="decoration-champagne decoration-2 underline-offset-4 hover:underline" href="https://wa.me/{{ config('laundry.admin_whatsapp') }}">WhatsApp</a></li>
            <li><a class="decoration-champagne decoration-2 underline-offset-4 hover:underline" href="{{ config('laundry.linktree') }}">Linktree</a></li>
        </ul>
        <p class="text-sm text-field-muted md:col-span-2">Mrs. Shoe & Bag, Care and Treatment. {{ now()->year }}.</p>
    </div>
</footer>
@endsection
