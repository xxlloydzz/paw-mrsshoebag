{{-- Judul halaman: @section('back'), ('heading'), ('subheading'), ('actions') --}}
@hasSection('back')
    <p class="mb-2 text-sm">@yield('back')</p>
@endif
<div class="mb-8 flex flex-wrap items-end justify-between gap-4">
    <div class="min-w-0">
        <h1 class="text-5xl sm:text-6xl">@yield('heading')</h1>
        @hasSection('subheading')
            <p class="mt-2 max-w-prose text-muted">@yield('subheading')</p>
        @endif
    </div>
    @hasSection('actions')
        <div class="flex flex-wrap items-center gap-3">@yield('actions')</div>
    @endif
</div>
