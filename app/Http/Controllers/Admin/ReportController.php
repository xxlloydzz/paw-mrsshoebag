<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Material;
use App\Models\Order;
use App\Models\OrderItem;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

// Laporan penjualan dan stok bahan per periode + export CSV dan PDF. Khusus pemilik.
class ReportController extends Controller
{
    public function index(Request $request)
    {
        return view('admin.reports.index', $this->report($request) + [
            'statuses' => Order::STATUSES,
        ]);
    }

    // Export CSV (bisa dibuka di Excel). Pemisah titik koma, sesuai Excel berbahasa Indonesia.
    public function csv(Request $request)
    {
        $report = $this->report($request);
        $filename = 'laporan-mrsshoebag-' . $report['from']->format('Ymd') . '-' . $report['to']->format('Ymd') . '.csv';

        return response()->streamDownload(function () use ($report) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF"); // BOM: supaya huruf terbaca benar di Excel

            fputcsv($out, ['Laporan Mrs. Shoe & Bag', $report['from']->format('d/m/Y') . ' s.d. ' . $report['to']->format('d/m/Y')], ';');
            fputcsv($out, ['Pesanan', $report['summary']['orders']], ';');
            fputcsv($out, ['Pesanan lunas', $report['summary']['paidOrders']], ';');
            fputcsv($out, ['Pendapatan (lunas)', $report['summary']['revenue']], ';');
            fputcsv($out, ['Belum dibayar', $report['summary']['unpaid']], ';');
            fputcsv($out, [], ';');

            fputcsv($out, ['Kode', 'Tanggal', 'Customer', 'WhatsApp', 'Barang', 'Status', 'Pembayaran', 'Total'], ';');
            foreach ($report['orders'] as $order) {
                fputcsv($out, [
                    $order->code,
                    $order->created_at->format('d/m/Y H:i'),
                    $order->customer_name,
                    '+' . $order->whatsapp,
                    $order->items->count(),
                    $order->statusLabel(),
                    $order->paymentLabel(),
                    $order->total,
                ], ';');
            }

            fputcsv($out, [], ';');
            fputcsv($out, ['Stok bahan', 'Satuan', 'Masuk', 'Dipakai pesanan', 'Sisa sekarang', 'Batas minimum'], ';');
            foreach ($report['materials'] as $material) {
                fputcsv($out, [$material->name, $material->unit, (float) $material->stock_in, (float) $material->stock_used, $material->stock, $material->min_stock], ';');
            }
            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    // Export PDF memakai paket barryvdh/laravel-dompdf.
    // Kalau paketnya belum dipasang, tampil versi siap cetak (Ctrl+P, lalu simpan sebagai PDF).
    public function pdf(Request $request)
    {
        $report = $this->report($request);
        $filename = 'laporan-mrsshoebag-' . $report['from']->format('Ymd') . '-' . $report['to']->format('Ymd') . '.pdf';

        if (class_exists(\Barryvdh\DomPDF\Facade\Pdf::class)) {
            return \Barryvdh\DomPDF\Facade\Pdf::loadView('admin.reports.pdf', $report)
                ->setPaper('a4', 'portrait')
                ->download($filename);
        }

        return view('admin.reports.pdf', $report + ['printable' => true]);
    }

    // Semua angka laporan dihitung di sini, dipakai halaman, CSV, dan PDF.
    private function report(Request $request): array
    {
        $request->validate([
            'dari' => 'nullable|date',
            'sampai' => 'nullable|date|after_or_equal:dari',
            'status' => 'nullable|in:' . implode(',', array_keys(Order::STATUSES)),
        ], [
            'sampai.after_or_equal' => 'Tanggal "sampai" tidak boleh sebelum tanggal "dari".',
        ]);

        // Bawaan: 30 hari terakhir.
        $from = $request->dari ? Carbon::parse($request->dari)->startOfDay() : now()->subDays(29)->startOfDay();
        $to = $request->sampai ? Carbon::parse($request->sampai)->endOfDay() : now()->endOfDay();

        $base = Order::whereBetween('created_at', [$from, $to])
            ->when($request->status, fn ($q, $status) => $q->where('status', $status));

        $active = (clone $base)->where('status', '!=', 'dibatalkan');
        $paid = (clone $base)->paid();
        $revenue = (int) (clone $paid)->sum('total');
        $paidCount = (clone $paid)->count();

        // Layanan paling laku pada periode ini (dari rincian barang pesanan yang tidak dibatalkan).
        $topServices = OrderItem::query()
            ->join('orders', 'orders.id', '=', 'order_items.order_id')
            ->whereIn('orders.id', (clone $active)->select('id'))
            ->groupBy('order_items.service_name')
            ->select('order_items.service_name', DB::raw('SUM(order_items.qty) as jumlah'), DB::raw('SUM(order_items.subtotal) as nilai'))
            ->orderByDesc('nilai')
            ->take(8)
            ->get();

        // Stok bahan: jumlah masuk dan dipakai pesanan pada periode ini (tidak ikut filter status pesanan).
        $inPeriod = fn ($q, array $types) => $q->whereIn('type', $types)->whereBetween('created_at', [$from, $to]);
        $materials = Material::orderBy('name')
            ->withSum(['movements as stock_in' => fn ($q) => $inPeriod($q, ['masuk'])], 'amount')
            ->withSum(['movements as stock_used' => fn ($q) => $inPeriod($q, ['pakai', 'batal'])], 'amount')
            ->get()
            ->each(fn ($m) => $m->stock_used = abs((float) $m->stock_used)); // di riwayat tercatat minus

        return [
            'from' => $from,
            'to' => $to,
            'filters' => $request->only('dari', 'sampai', 'status'),
            'summary' => [
                'orders' => (clone $active)->count(),
                'paidOrders' => $paidCount,
                'revenue' => $revenue,
                'unpaid' => (int) (clone $active)->where('payment_status', '!=', 'lunas')->sum('total'),
                'average' => $paidCount ? (int) round($revenue / $paidCount) : 0,
                'cancelled' => (clone $base)->where('status', 'dibatalkan')->count(),
            ],
            'topServices' => $topServices,
            'materials' => $materials,
            'orders' => (clone $base)->with('items')->oldest()->get(),
        ];
    }
}
