<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'Care and Treatment'), {{ config('laundry.name') }}</title>
    <meta name="description" content="@yield('description', 'Booking cuci dan perawatan sepatu, tas, helm, koper, perlengkapan bayi, dan furnitur di Mrs. Shoe & Bag, bayar pakai QRIS.')">
    <link rel="icon" href="{{ asset('favicon.ico') }}" sizes="any">
    <link rel="icon" type="image/png" href="{{ asset('images/favicon.png') }}">
    <link rel="apple-touch-icon" href="{{ asset('images/apple-touch-icon.png') }}">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700&family=Poppins:wght@500;600;700&display=swap">
    {{-- Tailwind: pakai hasil "npm run build" / "npm run dev". Kalau belum ada, pakai CSS cadangan yang sudah di-build. --}}
    @if (file_exists(public_path('build/manifest.json')) || file_exists(public_path('hot')))
        @vite(['resources/css/app.css', 'resources/js/app.js'])
    @else
        <link rel="stylesheet" href="{{ asset('css/app.css') }}?v={{ filemtime(public_path('css/app.css')) }}">
    @endif
    @stack('head')
</head>
<body class="min-h-dvh @yield('body_class')">
    @yield('body')
    <script>
    document.addEventListener('input', event => {
        const el = event.target;
        if (!el.matches('input[name="phone"],input[name="whatsapp"]')) return;
        const clean = el.value.replace(/[^\d+()\s-]/g, '');
        if (clean !== el.value) {
            el.value = clean;
            el.setCustomValidity('Nomor telepon tidak boleh mengandung huruf. Periksa kembali angkanya.');
            el.reportValidity();
            el.setCustomValidity('');
        }
    }, true);
    </script>
    @stack('scripts')
</body>
</html>
