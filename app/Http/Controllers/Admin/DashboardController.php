<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Material;
use App\Models\Order;
use App\Models\User;
use Illuminate\Http\Request;

// Dashboard panel toko. Staf melihat pekerjaan hari ini; pemilik juga melihat pendapatan.
class DashboardController extends Controller
{
    public function index(Request $request)
    {
        $countByStatus = Order::selectRaw('status, COUNT(*) as jumlah')
            ->groupBy('status')
            ->pluck('jumlah', 'status');

        $data = [
            'waitingOrders' => $countByStatus['menunggu_konfirmasi'] ?? 0,
            'waitingPayments' => Order::where('payment_status', 'menunggu_verifikasi')->count(),
            'inProgress' => $countByStatus['diproses'] ?? 0,
            'readyOrders' => $countByStatus['siap_diambil'] ?? 0,
            'countByStatus' => $countByStatus,
            'statuses' => Order::STATUSES,
            'lowMaterials' => Material::low()->orderBy('name')->get(),
            'latestOrders' => Order::with('items')->latest()->take(6)->get(),
        ];

        // Angka uang hanya untuk pemilik.
        if ($request->user()->isOwner()) {
            $since = now()->subDays(29)->startOfDay(); // 30 hari terakhir, termasuk hari ini

            $data += [
                'revenue30' => Order::paid()->where('created_at', '>=', $since)->sum('total'),
                'orders30' => Order::where('created_at', '>=', $since)->where('status', '!=', 'dibatalkan')->count(),
                'customers' => User::where('role', 'customer')->count(),
                'lastDays' => $this->lastDays(7),
            ];
        }

        return view('admin.dashboard', $data);
    }

    // Pendapatan lunas per hari, 7 hari terakhir (untuk grafik batang).
    private function lastDays(int $days): array
    {
        $from = now()->subDays($days - 1)->startOfDay();

        $totals = Order::paid()
            ->where('created_at', '>=', $from)
            ->get(['created_at', 'total'])
            ->groupBy(fn ($o) => $o->created_at->format('Y-m-d'))
            ->map->sum('total');

        return collect(range(0, $days - 1))->map(function ($i) use ($from, $totals) {
            $day = $from->copy()->addDays($i);

            return ['label' => $day->translatedFormat('D, j/n'), 'total' => (int) ($totals[$day->format('Y-m-d')] ?? 0)];
        })->all();
    }
}
