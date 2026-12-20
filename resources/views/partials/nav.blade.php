{{-- Nav publik & customer: bar cokelat dengan tepi bawah bergelombang --}}
<header class="on-dark scallop-b sticky top-0 z-30 bg-field-2 text-field-ink">
    <div class="wrap flex min-h-18 flex-wrap items-center justify-between gap-x-6 gap-y-2 py-3">
        <a class="block shrink-0" href="{{ route('home') }}" aria-label="Mrs. Shoe & Bag, beranda">
            <img class="h-9 w-auto sm:h-10" src="{{ asset('images/logo-light.png') }}" alt="Mrs. Shoe & Bag" width="476" height="122">
        </a>
        <ul class="flex flex-wrap items-center gap-x-5 gap-y-1 text-sm font-bold">
            @auth
                @if (auth()->user()->isInternal())
                    <li><a class="py-3 decoration-champagne decoration-2 underline-offset-4 hover:underline" href="{{ route('admin.dashboard') }}">Panel toko</a></li>
                @else
                    @foreach ([['customer.orders.create', 'Booking'], ['customer.dashboard', 'Pesanan saya'], ['customer.profile', 'Profil']] as [$route, $label])
                        <li><a class="py-3 decoration-champagne decoration-2 underline-offset-4 hover:underline aria-[current=page]:underline" href="{{ route($route) }}" @if (request()->routeIs($route)) aria-current="page" @endif>{{ $label }}</a></li>
                    @endforeach
                @endif
                <li>
                    <form method="POST" action="{{ route('logout') }}">
                        @csrf
                        <button class="min-h-11 cursor-pointer py-3 decoration-champagne decoration-2 underline-offset-4 hover:underline" type="submit">Keluar</button>
                    </form>
                </li>
            @else
                <li><a class="py-3 decoration-champagne decoration-2 underline-offset-4 hover:underline" href="{{ route('login') }}">Masuk</a></li>
                <li><a class="btn min-h-11" href="{{ route('customer.orders.create') }}">Booking</a></li>
            @endauth
        </ul>
    </div>
</header>
