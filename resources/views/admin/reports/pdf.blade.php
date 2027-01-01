<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>Laporan Mrs. Shoe & Bag {{ $from->format('d/m/Y') }} - {{ $to->format('d/m/Y') }}</title>
    {{-- Dokumen PDF (dompdf). Warna ditulis langsung karena dompdf tidak mendukung variabel CSS. --}}
    <style>
        body { font-family: DejaVu Sans, sans-serif; font-size: 10.5px; color: #2b2116; margin: 0; }
        h1 { font-size: 18px; margin: 0 0 2px; }
        .muted { color: #6f6253; }
        .head { border-bottom: 2px solid #2b2116; padding-bottom: 8px; margin-bottom: 14px; }
        .sum { width: 100%; border-collapse: separate; border-spacing: 6px 0; margin: 0 -6px 16px; }
        .sum td { background: #f3ece2; padding: 8px; width: 25%; vertical-align: top; }
        .sum strong { display: block; font-size: 14px; margin-top: 2px; }
        h2 { font-size: 12px; margin: 16px 0 6px; }
        table.list { width: 100%; border-collapse: collapse; }
        .list th { text-align: left; border-bottom: 1.5px solid #2b2116; padding: 5px 4px; font-size: 9.5px; }
        .list td { border-bottom: 0.5px solid #d9cdbd; padding: 4px; }
        .r { text-align: right; }
        .print { font-family: sans-serif; background: #f3ece2; padding: 10px 14px; margin-bottom: 16px; font-size: 13px; }
        @media print { .print { display: none; } }
        @page { margin: 28px 32px; }
    </style>
</head>
<body>
    @isset($printable)
        <p class="print">Paket PDF (barryvdh/laravel-dompdf) belum dipasang, jadi ini versi siap cetak. Tekan Ctrl+P lalu pilih "Simpan sebagai PDF". <a href="{{ route('admin.reports.index', $filters) }}">Kembali ke laporan</a></p>
        <script>window.addEventListener('load', () => window.print());</script>
    @endisset

    <div class="head">
        <h1>Laporan Penjualan & Stok Mrs. Shoe & Bag</h1>
        <div class="muted">Periode {{ $from->translatedFormat('j F Y') }} sampai {{ $to->translatedFormat('j F Y') }}. Dicetak {{ now()->translatedFormat('j F Y, H.i') }}.</div>
    </div>

    <table class="sum">
        <tr>
            <td>Pendapatan lunas<strong>Rp {{ number_format($summary['revenue'], 0, ',', '.') }}</strong></td>
            <td>Pesanan<strong>{{ $summary['orders'] }}</strong><span class="muted">{{ $summary['paidOrders'] }} lunas, {{ $summary['cancelled'] }} batal</span></td>
            <td>Rata-rata per pesanan<strong>Rp {{ number_format($summary['average'], 0, ',', '.') }}</strong></td>
            <td>Belum dibayar<strong>Rp {{ number_format($summary['unpaid'], 0, ',', '.') }}</strong></td>
        </tr>
    </table>

<p>Cabang {{ $filters['branch'] ?? 'semua' }} · Refund berdasarkan pembaruan terakhir dalam periode ini</p>
@forelse($refunds as $refund)
<p>Refund {{ $refund->status }} · {{ $refund->jumlah }} transaksi · @rupiah($refund->nominal)</p>
@empty<p>Tidak ada pembaruan refund.</p>@endforelse
    <h2>Layanan paling laku</h2>
    <table class="list">
        <thead><tr><th>Layanan</th><th class="r">Jumlah barang</th><th class="r">Nilai treatment</th></tr></thead>
        <tbody>
            @forelse ($topServices as $row)
                <tr><td>{{ $row->service_name }}</td><td class="r">{{ rtrim(rtrim(number_format($row->jumlah, 2, ',', '.'), '0'), ',') }}</td><td class="r">Rp {{ number_format($row->nilai, 0, ',', '.') }}</td></tr>
            @empty
                <tr><td colspan="3" class="muted">Belum ada data.</td></tr>
            @endforelse
        </tbody>
    </table>

    <h2>Stok bahan</h2>
    <table class="list">
        <thead><tr><th>Bahan</th><th class="r">Masuk</th><th class="r">Dipakai pesanan</th><th class="r">Sisa sekarang</th><th class="r">Batas minimum</th></tr></thead>
        <tbody>
            @forelse ($materials as $material)
                <tr><td>{{ $material->name }}</td><td class="r">{{ $material->qtyLabel((float) $material->stock_in) }}</td><td class="r">{{ $material->qtyLabel($material->stock_used) }}</td><td class="r">{{ $material->qtyLabel($material->stock) }}</td><td class="r">{{ $material->qtyLabel($material->min_stock) }}</td></tr>
            @empty
                <tr><td colspan="5" class="muted">Belum ada data bahan.</td></tr>
            @endforelse
        </tbody>
    </table>

    <h2>Daftar pesanan</h2>
    <table class="list">
        <thead><tr><th>Kode</th><th>Tanggal</th><th>Customer</th><th>Status</th><th>Pembayaran</th><th class="r">Total</th></tr></thead>
        <tbody>
            @forelse ($orders as $order)
                <tr>
                    <td>{{ $order->code }}</td>
                    <td>{{ $order->created_at->format('d/m/Y') }}</td>
                    <td>{{ $order->customer_name }}</td>
                    <td>{{ $order->statusLabel() }}</td>
                    <td>{{ $order->paymentLabel() }}</td>
                    <td class="r">Rp {{ number_format($order->total, 0, ',', '.') }}</td>
                </tr>
            @empty
                <tr><td colspan="6" class="muted">Tidak ada pesanan di periode ini.</td></tr>
            @endforelse
        </tbody>
    </table>
</body>
</html>
