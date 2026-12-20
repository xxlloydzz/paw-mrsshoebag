@extends('layouts.base')

@section('title', 'Halaman ini bukan untuk akunmu')

@section('body')
    @include('partials.nav')
    <main class="wrap grid min-h-[60dvh] content-center py-16">
        <p class="num font-display text-7xl text-field">403</p>
        <h1 class="mt-4 text-4xl">Halaman ini bukan untuk akunmu</h1>
        <p class="mt-3 max-w-prose text-muted">{{ $exception->getMessage() ?: 'Akunmu tidak punya hak akses ke halaman ini.' }}</p>
        <p class="mt-8 flex flex-wrap gap-4">
            @auth
                <a class="btn" href="{{ route('dashboard') }}">Kembali ke dashboard</a>
            @else
                <a class="btn" href="{{ route('home') }}">Ke beranda</a>
            @endauth
        </p>
    </main>
@endsection
