@extends('layouts.panel')

@section('title', 'Dashboard')
@section('heading', 'Halo, ' . auth()->user()->name)
@section('subheading', auth()->user()->isOwner() ? 'Pesanan berdasarkan tanggal masuk. Pendapatan berdasarkan tanggal pembayaran.' : 'Pesanan cabang sesuai periode yang dipilih.')

@section('actions')
    <a class="btn" href="{{ route('admin.orders.create') }}">Input pesanan</a>
@endsection

@section('content')
<form class="card mb-6 flex flex-wrap items-end gap-4" method="GET">
<label class="field"><span class="label">Dari</span><input class="input" type="date" name="dari" required value="{{ $filters['dari'] }}"></label>
<label class="field"><span class="label">Sampai</span><input class="input" type="date" name="sampai" required value="{{ $filters['sampai'] }}"></label>
@if(auth()->user()->isOwner()) @include('partials.branch-picker',['all'=>true]) @endif
<button class="btn">Terapkan</button>
@foreach(['Hari ini'=>1,'Kemarin'=>0,'7 hari'=>7,'30 hari'=>30,'Bulan ini'=>today()->day] as $label=>$n)
<a class="btn-text" href="{{ route('admin.dashboard',['branch'=>$branch,'dari'=>today()->subDays($n ? $n-1 : 1)->toDateString(),'sampai'=>today()->subDays($n ? 0 : 1)->toDateString()]) }}">{{ $label }}</a>
@endforeach
</form>
@if(!empty($refunds) && $refunds->isNotEmpty())
<section class="well mb-6"><h2 class="card-title">Refund perlu ditindaklanjuti · semua tanggal</h2>
@foreach($refunds as $r)
<p><a class="underline" href="{{ route('admin.orders.show',$r->order_id) }}">{{ $r->code }}</a> · @rupiah($r->amount) · {{ $r->status }}</p>
@endforeach</section>
@endif
<dl class="grid grid-cols-2 gap-4 lg:grid-cols-4 mb-6">
@foreach(\App\Models\Order::PAYMENT_STATUSES as $key=>$label)
<div class="well"><dt>{{ $label }}</dt><dd class="metric-val">{{ $payments->get($key)?->n ?? 0 }}</dd>
@if(auth()->user()->isOwner())<dd>@rupiah($payments->get($key)?->amount ?? 0)</dd>@endif
<dd class="mt-2 text-sm"><a class="underline" href="{{ route('admin.orders.index',$filters+['bayar'=>$key]) }}">Lihat pesanan</a></dd></div>
@endforeach
<div class="well"><dt>Dibatalkan</dt><dd class="metric-val">{{ $cancelled }}</dd><dd class="mt-2 text-sm"><a class="underline" href="{{ route('admin.orders.index',$filters+['status'=>'dibatalkan']) }}">Lihat pesanan</a></dd></div>
</dl>
<dl class="grid grid-cols-2 gap-4 lg:grid-cols-4">
    @foreach ([
        ['Perlu dikonfirmasi', $waitingOrders, route('admin.orders.index', $filters + ['status' => 'menunggu_konfirmasi'])],
        ['Selesai', $completed, route('admin.orders.index', $filters + ['status' => 'selesai'])],
        ['Sedang dikerjakan', $inProgress, route('admin.orders.index', $filters + ['status' => 'diproses'])],
        ['Siap diambil', $readyOrders, route('admin.orders.index', $filters + ['status' => 'siap_diambil'])],
    ] as [$label, $value, $link])
        <div class="card">
            <dt class="text-sm text-muted">{{ $label }}</dt>
            <dd class="num metric-val mt-1">{{ $value }}</dd>
            <dd class="mt-2 text-sm"><a class="font-bold underline underline-offset-4" href="{{ $link }}">Lihat pesanan</a></dd>
        </div>
    @endforeach
</dl>

@if ($lowCounts)
    <section class="well mt-6" aria-labelledby="low-title">
        <div class="mb-4 flex flex-wrap items-baseline justify-between gap-2">
            <h2 id="low-title" class="text-2xl">Stok bahan menipis · {{ $stockBranch }}</h2>
            <a class="text-sm font-bold underline underline-offset-4" href="{{ route('admin.materials.index', ['branch'=>$branch,'stok' => 'menipis']) }}">Lihat stok</a>
        </div>
        <ul class="grid gap-2 text-sm">
            @unless($branch)
                @foreach($lowCounts as $key=>$count)
                    <li><a class="underline" href="{{ route('admin.materials.index',['branch'=>$key,'stok'=>'menipis']) }}">{{ config('laundry.branches.'.$key.'.name') }} · {{ $count }} bahan</a></li>
                @endforeach
            @endunless
            @foreach ($lowMaterials as $material)
                <li class="flex justify-between gap-3"><a class="font-bold underline underline-offset-4" href="{{ route('admin.materials.show', [$material,'branch'=>$stockBranch]) }}">{{ $material->name }}</a><span class="num">sisa {{ $material->qtyLabel($material->stock) }}, minimum {{ $material->qtyLabel($material->min_stock) }}</span></li>
            @endforeach
        </ul>
    </section>
@endif

{{-- Angka uang: hanya pemilik --}}
@if (auth()->user()->isOwner())
    <div class="mt-6 grid gap-6 lg:grid-cols-[minmax(0,5fr)_minmax(0,7fr)]">
        <dl class="grid content-start gap-4 sm:grid-cols-3 lg:grid-cols-1">
            <div class="well"><dt class="text-sm text-muted">Pendapatan lunas</dt><dd class="num metric-money mt-1">@rupiah($revenue)</dd></div>
            <div class="well"><dt class="text-sm text-muted">Pesanan masuk</dt><dd class="num metric-val mt-1">{{ $ordersCount }}</dd></div>
            <div class="well"><dt class="text-sm text-muted">Customer terdaftar (semua)</dt><dd class="num metric-val mt-1">{{ $customers }}</dd></div>
        </dl>

        @php $max = max(1, collect($lastDays)->max('total')); @endphp
        <section class="card min-w-0" aria-labelledby="chart-title">
            <div class="mb-6 flex flex-wrap items-baseline justify-between gap-2">
                <h2 id="chart-title" class="text-2xl">Pendapatan lunas per {{ count($lastDays) === 24 && $from->isSameDay($to) ? 'jam' : 'hari' }}</h2>
                <a class="text-sm font-bold underline underline-offset-4" href="{{ route('admin.reports.index',$filters) }}">Buka laporan</a>
            </div>
            <ol class="grid h-56 items-end gap-2" aria-label="Grafik pendapatan, geser untuk melihat periode lainnya" tabindex="0" style="overflow-x:auto;grid-template-columns:repeat({{ count($lastDays) }},minmax({{ count($lastDays)<=7 ? 33 : 52 }}px,1fr))">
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
        <a class="text-sm font-bold underline underline-offset-4" href="{{ route('admin.orders.index',$filters) }}">Semua pesanan</a>
    </div>
    @include('partials.order-table', ['orders' => $latestOrders, 'routeName' => 'admin.orders.show', 'showCustomer' => true])
</section>
@endsection
