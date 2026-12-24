@extends('layouts.panel')

@section('title', 'Dashboard')
@section('heading', 'Halo, ' . auth()->user()->name)
@section('subheading', auth()->user()->isOwner() ? 'Ringkasan toko dan pendapatan 30 hari terakhir.' : 'Pekerjaan yang perlu ditangani hari ini.')

@section('actions')
    <a class="btn" href="{{ route('admin.orders.create') }}">Input pesanan</a>
@endsection

@section('content')
{{-- Pekerjaan hari ini: dilihat staf dan pemilik --}}
<dl class="grid grid-cols-2 gap-4 lg:grid-cols-4">
    @foreach ([
        ['Perlu dikonfirmasi', $waitingOrders, route('admin.orders.index', ['status' => 'menunggu_konfirmasi'])],
        ['Bukti bayar dicek', $waitingPayments, route('admin.orders.index', ['bayar' => 'menunggu_verifikasi'])],
        ['Sedang dikerjakan', $inProgress, route('admin.orders.index', ['status' => 'diproses'])],
        ['Siap diambil', $readyOrders, route('admin.orders.index', ['status' => 'siap_diambil'])],
    ] as [$label, $value, $link])
        <div class="card">
            <dt class="text-sm text-muted">{{ $label }}</dt>
            <dd class="num mt-1 font-display text-5xl">{{ $value }}</dd>
            <dd class="mt-2 text-sm"><a class="font-bold underline underline-offset-4" href="{{ $link }}">Lihat pesanan</a></dd>
        </div>
    @endforeach
</dl>

@if ($lowMaterials->isNotEmpty())
    <section class="well mt-6" aria-labelledby="low-title">
        <div class="mb-4 flex flex-wrap items-baseline justify-between gap-2">
            <h2 id="low-title" class="text-2xl">Stok bahan menipis</h2>
            <a class="text-sm font-bold underline underline-offset-4" href="{{ route('admin.materials.index', ['stok' => 'menipis']) }}">Lihat stok</a>
        </div>
        <ul class="grid gap-2 text-sm">
            @foreach ($lowMaterials as $material)
                <li class="flex justify-between gap-3"><a class="font-bold underline underline-offset-4" href="{{ route('admin.materials.show', $material) }}">{{ $material->name }}</a><span class="num">sisa {{ $material->qtyLabel($material->stock) }}, minimum {{ $material->qtyLabel($material->min_stock) }}</span></li>
            @endforeach
        </ul>
    </section>
@endif

{{-- Angka uang: hanya pemilik --}}
@if (auth()->user()->isOwner())
    <div class="mt-6 grid gap-6 lg:grid-cols-[minmax(0,5fr)_minmax(0,7fr)]">
        <dl class="grid content-start gap-4 sm:grid-cols-3 lg:grid-cols-1">
            <div class="well"><dt class="text-sm text-muted">Pendapatan lunas, 30 hari</dt><dd class="num mt-1 font-display text-3xl xl:text-3xl">@rupiah($revenue30)</dd></div>
            <div class="well"><dt class="text-sm text-muted">Pesanan, 30 hari</dt><dd class="num mt-1 font-display text-4xl">{{ $orders30 }}</dd></div>
            <div class="well"><dt class="text-sm text-muted">Customer terdaftar</dt><dd class="num mt-1 font-display text-4xl">{{ $customers }}</dd></div>
        </dl>

        @php $max = max(1, collect($lastDays)->max('total')); @endphp
        <section class="card" aria-labelledby="chart-title">
            <div class="mb-6 flex flex-wrap items-baseline justify-between gap-2">
                <h2 id="chart-title" class="text-2xl">Pendapatan lunas 7 hari terakhir</h2>
                <a class="text-sm font-bold underline underline-offset-4" href="{{ route('admin.reports.index') }}">Buka laporan</a>
            </div>
            <ol class="grid h-56 grid-cols-7 items-end gap-2">
                @foreach ($lastDays as $day)
                    <li class="flex h-full min-w-0 flex-col justify-end gap-2 text-center">
                        <span class="num text-[0.6875rem] leading-tight text-ink-2">{{ $day['total'] ? number_format($day['total'] / 1000, 0, ',', '.') . 'K' : '0' }}</span>
                        <span class="block rounded-t-md bg-field" style="height: {{ max(2, round($day['total'] / $max * 100)) }}%" title="@rupiah($day['total'])"></span>
                        <span class="truncate text-xs text-muted">{{ $day['label'] }}</span>
                    </li>
                @endforeach
            </ol>
        </section>
    </div>
@endif

<section class="mt-6 card" aria-labelledby="latest-title">
    <div class="mb-4 flex flex-wrap items-baseline justify-between gap-2">
        <h2 id="latest-title" class="text-2xl">Pesanan terbaru</h2>
        <a class="text-sm font-bold underline underline-offset-4" href="{{ route('admin.orders.index') }}">Semua pesanan</a>
    </div>
    @include('partials.order-table', ['orders' => $latestOrders, 'routeName' => 'admin.orders.show', 'showCustomer' => true])
</section>
@endsection
