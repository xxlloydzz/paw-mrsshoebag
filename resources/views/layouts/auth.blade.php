@extends('layouts.base')

@section('body')
    @include('partials.nav')
    <main class="on-dark grid min-h-[calc(100dvh-4.5rem)] place-items-center bg-field px-4 py-12">
        <div class="w-full max-w-md">
            <div class="on-light rounded-card border-2 border-ink bg-paper p-6 text-ink sm:p-8">
                <h1 class="text-3xl">@yield('heading')</h1>
                <p class="mt-2 text-muted">@yield('subheading')</p>
                <div class="mt-6">@include('partials.flash')</div>
                @yield('content')
            </div>
            <p class="mt-6 text-center text-field-ink">@yield('alt')</p>
        </div>
    </main>
@endsection
