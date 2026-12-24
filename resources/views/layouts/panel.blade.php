@extends('layouts.base')

{{-- Layout panel toko. Menu berbeda untuk admin dan staf (lihat hak akses di routes/web.php). --}}
@php
    $user = auth()->user();
    $menu = [
        ['admin.dashboard', 'admin.dashboard', 'Dashboard', ['admin', 'staf']],
        ['admin.orders.index', 'admin.orders.*', 'Pesanan', ['admin', 'staf']],
        ['admin.materials.index', 'admin.materials.*', 'Stok bahan', ['admin', 'staf']],
        ['admin.reports.index', 'admin.reports.*', 'Laporan', ['admin']],
        ['admin.services.index', 'admin.services.*', 'Layanan & harga', ['admin']],
        ['admin.categories.index', 'admin.categories.*', 'Kategori barang', ['admin']],
        ['admin.customers.index', 'admin.customers.*', 'Customer', ['admin']],
        ['admin.users.index', 'admin.users.*', 'Akun admin & staf', ['admin']],
    ];
@endphp

@section('body')
<div class="lg:grid lg:min-h-dvh lg:grid-cols-[16rem_minmax(0,1fr)] lg:bg-field-2">
    <aside class="on-dark bg-field-2 text-field-ink lg:sticky lg:top-0 lg:h-dvh lg:overflow-y-auto">
        <div class="flex items-center justify-between gap-4 px-4 py-3 lg:block lg:px-5 lg:py-6">
            <a class="block shrink-0" href="{{ route('admin.dashboard') }}" aria-label="Panel Mrs. Shoe & Bag">
                <img class="h-9 w-auto" src="{{ asset('images/logo-light.png') }}" alt="Mrs. Shoe & Bag" width="476" height="122">
            </a>
            <p class="text-right text-sm lg:mt-6 lg:text-left">
                <span class="block font-bold">{{ $user->name }}</span>
                <span class="text-field-muted">Masuk sebagai {{ $user->roleLabel() }}</span>
            </p>
        </div>

        {{-- Di ponsel menu dilipat; di laptop selalu terbuka --}}
        <details class="group border-t border-field px-4 pb-3 lg:border-0 lg:px-3" open data-panel-menu>
            <summary class="flex min-h-11 cursor-pointer list-none items-center text-sm font-bold lg:hidden">
                <span class="group-open:hidden">Buka menu</span><span class="hidden group-open:inline">Tutup menu</span>
            </summary>
            <nav aria-label="Menu panel">
                <ul class="grid gap-1">
                    @foreach ($menu as [$route, $pattern, $label, $roles])
                        @if (in_array($user->role, $roles, true))
                            <li><a class="side-link" href="{{ route($route) }}" @if (request()->routeIs($pattern)) aria-current="page" @endif>{{ $label }}</a></li>
                        @endif
                    @endforeach
                </ul>
                <div class="mt-4 grid gap-1 border-t border-field pt-4">
                    <a class="side-link" href="{{ route('home') }}">Lihat halaman pelanggan</a>
                    <form method="POST" action="{{ route('logout') }}">
                        @csrf
                        <button class="side-link w-full cursor-pointer" type="submit">Keluar</button>
                    </form>
                </div>
            </nav>
        </details>
    </aside>

    <main class="min-w-0 bg-paper px-4 py-8 sm:px-6 lg:px-10 lg:py-10">
        <div class="mx-auto max-w-[76rem]">
            @include('partials.page-head')
            @include('partials.flash')
            @yield('content')
        </div>
    </main>
</div>
<script>
    // Ponsel: menu mulai tertutup. Laptop: menu selalu terbuka.
    {
        const menu = document.querySelector('[data-panel-menu]');
        const wide = matchMedia('(min-width: 64rem)');
        const sync = () => { menu.open = wide.matches; };
        sync();
        wide.addEventListener('change', sync);
    }
</script>
@endsection
