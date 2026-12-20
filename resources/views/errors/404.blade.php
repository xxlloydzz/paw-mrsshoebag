@extends('layouts.base')

@section('title', 'Halaman tidak ditemukan')

@section('body')
    @include('partials.nav')
    <main class="wrap grid min-h-[60dvh] content-center py-16">
        <p class="num font-display text-7xl text-field">404</p>
        <h1 class="mt-4 text-4xl">Halaman tidak ditemukan</h1>
        <p class="mt-3 max-w-prose text-muted">Link-nya mungkin salah atau pesanan ini sudah tidak ada.</p>
        <p class="mt-8 flex flex-wrap gap-4">
            @auth
                <a class="btn" href="{{ route('dashboard') }}">Kembali ke dashboard</a>
            @else
                <a class="btn" href="{{ route('home') }}">Ke beranda</a>
            @endauth
        </p>
    </main>
@endsection
