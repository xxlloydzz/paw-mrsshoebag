@extends('layouts.base')

{{-- Layout halaman customer (booking, pesanan, profil) --}}
@section('body')
    @include('partials.nav')
    <main class="wrap py-8 sm:py-12">
        @include('partials.page-head')
        @include('partials.flash')
        @yield('content')
    </main>
@endsection
