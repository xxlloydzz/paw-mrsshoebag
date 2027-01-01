@extends('layouts.panel')

@section('title', 'Laporan')
@section('heading', 'Laporan penjualan & stok')
@section('subheading', $from->translatedFormat('j F Y') . ' sampai ' . $to->translatedFormat('j F Y'))
@section('actions')
    <a class="btn-quiet" href="{{ route('admin.reports.csv', $filters) }}">Export CSV</a>
    <a class="btn" href="{{ route('admin.reports.pdf', $filters) }}">Export PDF</a>
@endsection

@section('content')
<form method="GET" class="card mb-6 grid gap-4 sm:grid-cols-2 lg:grid-cols-[repeat(3,minmax(0,1fr))_auto] lg:items-end">
    <div class="field">
        <label class="label" for="dari">Dari tanggal</label>
        <input class="input" id="dari" name="dari" type="date" value="{{ request('dari', $from->format('Y-m-d')) }}" @error('dari') aria-invalid="true" @enderror>
    </div>
    <div class="field">
        <label class="label" for="sampai">Sampai tanggal</label>
        <input class="input" id="sampai" name="sampai" type="date" value="{{ request('sampai', $to->format('Y-m-d')) }}" @error('sampai') aria-invalid="true" @enderror>
        @error('sampai')<span class="error">{{ $message }}</span>@enderror
    </div>
    <div class="field">
        <label class="label" for="status">Status pesanan</label>
        <select class="input" id="status" name="status">
            <option value="">Semua</option>
            @foreach ($statuses as $key => $label)
                <option value="{{ $key }}" @selected(request('status') === $key)>{{ $label }}</option>
            @endforeach
        </select>
    </div>
    @include('partials.branch-picker',['all'=>true,'branch'=>request('branch')])
    <button class="btn" type="submit">Tampilkan</button>
</form>

<p class="mb-4 text-sm">Pendapatan dan rata-rata mengikuti tanggal pembayaran. Daftar pesanan mengikuti tanggal masuk. Pemakaian stok negatif berarti pengembalian bersih.</p>
<p>Cabang {{ $filters['branch'] ?? 'semua' }} · Refund berdasarkan pembaruan terakhir dalam periode ini</p>
@forelse($refunds as $refund)
<p>Refund {{ $refund->status }} · {{ $refund->jumlah }} transaksi · @rupiah($refund->nominal)</p>
@empty<p>Tidak ada pembaruan refund.</p>@endforelse
<dl class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
    <div class="card"><dt class="text-sm text-muted">Pendapatan lunas</dt><dd class="num metric-money mt-1">@rupiah($summary['revenue'])</dd></div>
    <div class="card"><dt class="text-sm text-muted">Pesanan</dt><dd class="num metric-val mt-1">{{ $summary['orders'] }}</dd><dd class="text-sm text-muted">{{ $summary['paidOrders'] }} pembayaran diterima, {{ $summary['cancelled'] }} dibatalkan</dd></div>
    <div class="card"><dt class="text-sm text-muted">Rata-rata per pesanan lunas</dt><dd class="num metric-money mt-1">@rupiah($summary['average'])</dd></div>
    <div class="card"><dt class="text-sm text-muted">Belum dibayar</dt><dd class="num metric-money mt-1">@rupiah($summary['unpaid'])</dd></div>
</dl>

<div class="mt-6 grid items-start gap-6 xl:grid-cols-[minmax(0,4fr)_minmax(0,8fr)]">
    <section class="card" aria-labelledby="top-title">
        <h2 id="top-title" class="card-title">Layanan paling laku</h2>
        @if ($topServices->isEmpty())
            <p class="text-sm text-muted">Belum ada data di periode ini.</p>
        @else
            @php $topMax = max(1, $topServices->max('nilai')); @endphp
            <ol class="grid gap-3">
                @foreach ($topServices as $row)
                    <li>
                        <div class="flex justify-between gap-3 text-sm"><span class="font-bold">{{ $row->service_name }}</span><span class="num whitespace-nowrap">@rupiah($row->nilai)</span></div>
                        <div class="mt-1 h-2 rounded-full bg-paper-3"><div class="h-2 rounded-full bg-field" style="width: {{ round($row->nilai / $topMax * 100) }}%"></div></div>
                        <span class="num text-xs text-muted">{{ rtrim(rtrim(number_format($row->jumlah, 2, ',', '.'), '0'), ',') }} barang</span>
                    </li>
                @endforeach
            </ol>
            <p class="mt-4 text-xs text-muted">Nilai treatment sebelum biaya express.</p>
        @endif
    </section>

    <section class="card" aria-labelledby="list-title">
        <h2 id="list-title" class="card-title">Daftar pesanan ({{ $orders->count() }})</h2>
        @if ($orders->isEmpty())
            <p class="text-sm text-muted">Tidak ada pesanan di periode ini.</p>
        @else
            <div class="table-wrap max-h-[36rem] overflow-y-auto">
                <table class="table restack">
                    <thead><tr><th>Kode</th><th>Tanggal</th><th>Customer</th><th>Status</th><th>Pembayaran</th><th class="text-right">Total</th></tr></thead>
                    <tbody>
                        @foreach ($orders as $order)
                            <tr>
                                <td data-l="Kode" class="wide"><a class="num font-bold whitespace-nowrap underline underline-offset-4" href="{{ route('admin.orders.show', $order) }}">{{ $order->code }}</a></td>
                                <td data-l="Tanggal" class="num">{{ $order->created_at->format('d/m/Y') }}</td>
                                <td data-l="Customer">{{ $order->customer_name }}</td>
                                <td data-l="Status">@include('partials.status-badge', ['order' => $order])</td>
                                <td data-l="Pembayaran">@include('partials.payment-badge', ['order' => $order])</td>
                                <td data-l="Total" class="num md:text-right">@rupiah($order->total)</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </section>
</div>

<section class="card mt-6" aria-labelledby="stock-title">
    <h2 id="stock-title" class="card-title">Stok bahan</h2>
    @if ($materials->isEmpty())
        <p class="text-sm text-muted">Belum ada data bahan.</p>
    @else
        <div class="table-wrap">
            <table class="table restack">
                <thead><tr><th>Bahan</th><th class="text-right">Masuk</th><th class="text-right">Dipakai pesanan</th><th class="text-right">Sisa sekarang</th><th>Kondisi</th></tr></thead>
                <tbody>
                    @foreach ($materials as $material)
                        <tr>
                            <td data-l="Bahan" class="wide"><a class="font-bold underline underline-offset-4" href="{{ route('admin.materials.show', $material) }}">{{ $material->name }}</a></td>
                            <td data-l="Masuk" class="num md:text-right">{{ $material->qtyLabel((float) $material->stock_in) }}</td>
                            <td data-l="Dipakai pesanan" class="num md:text-right">{{ $material->qtyLabel($material->stock_used) }}</td>
                            <td data-l="Sisa sekarang" class="num font-bold md:text-right">{{ $material->qtyLabel($material->stock) }}</td>
                            <td data-l="Kondisi"><span class="badge {{ $material->isLow() ? 'badge-stop' : 'badge-ok' }}">{{ $material->isLow() ? 'Menipis' : 'Aman' }}</span></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <p class="mt-4 text-xs text-muted">Masuk dan dipakai dihitung pada periode laporan. Filter status pesanan tidak berlaku untuk stok.</p>
    @endif
</section>
@endsection
