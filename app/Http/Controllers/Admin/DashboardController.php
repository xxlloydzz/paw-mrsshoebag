<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Material;
use App\Models\Order;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

// Dashboard panel toko. Staf melihat pekerjaan hari ini; pemilik juga melihat pendapatan.
class DashboardController extends Controller
{
    public function index(Request $request)
    {
        $request->validate([
            'dari' => 'nullable|date_format:Y-m-d', 'sampai' => 'nullable|date_format:Y-m-d',
            'branch' => ['nullable', Rule::in(array_keys(config('laundry.branches')))],
        ]);
        $owner = $request->user()->isOwner();
        $branch = $owner ? $request->branch : $request->user()->branch;
        $to = $request->date('sampai') ?? $request->date('dari') ?? today();
        $from = $request->date('dari') ?? $to->copy()->subDays($owner ? 6 : 0);
        if ($from > $to || $from->diffInDays($to) > 365) {
            return redirect()->route('admin.dashboard')->with('error', 'Pilih rentang tanggal yang berurutan, maksimal 366 hari.');
        }
        $filters = ['dari' => $from->toDateString(), 'sampai' => $to->toDateString(), 'branch' => $branch];
        $period = [$from, $to->copy()->endOfDay()];
        $query = Order::when($branch, fn ($q) => $q->where('branch', $branch));
        $orders = (clone $query)->whereBetween('created_at', $period);
        $counts = (clone $orders)->selectRaw('status, COUNT(*) as jumlah')->groupBy('status')->pluck('jumlah', 'status');
        $payments = (clone $orders)->where('status', '!=', 'dibatalkan')->selectRaw('payment_status, COUNT(*) as n, SUM(total) as amount')
            ->groupBy('payment_status')->get()->keyBy('payment_status');
        $stockBranch = $branch ?: 'semua cabang';
        $balances = DB::table('branch_stocks')->get()->groupBy('branch')->map(fn ($rows) => $rows->pluck('balance', 'material_id'));
        $materials = Material::orderBy('name')->get();
        $lowMaterials = collect();
        $lowCounts = [];
        foreach ($branch ? [$branch] : array_keys(config('laundry.branches')) as $key) {
            foreach ($materials as $material) {
                $m = clone $material;
                $m->stock = $key === 'minangkabau' ? $material->stock : ($balances[$key][$material->id] ?? 0);
                if ($m->isLow()) {
                    $lowCounts[$key] = ($lowCounts[$key] ?? 0) + 1;
                    if ($branch) {
                        $lowMaterials->push($m);
                    }
                }
            }
        }

        $data = compact('lowCounts', 'from', 'to', 'filters', 'branch', 'stockBranch', 'lowMaterials', 'payments') + [
            'waitingOrders' => $counts['menunggu_konfirmasi'] ?? 0,
            'completed' => $counts['selesai'] ?? 0,
            'inProgress' => $counts['diproses'] ?? 0,
            'readyOrders' => $counts['siap_diambil'] ?? 0,
            'cancelled' => $counts['dibatalkan'] ?? 0,
            'latestOrders' => (clone $orders)->with('items')->latest()->take(6)->get(),
        ];
        if ($owner) {
            $paid = (clone $query)->paid()->whereBetween('paid_at', $period)->get(['paid_at', 'total']);
            $hourly = $from->isSameDay($to);
            $format = $hourly ? 'H' : 'Y-m-d';
            $sums = $paid->groupBy(fn ($o) => $o->paid_at->format($format))->map->sum('total');
            $days = [];
            for ($t = $from->copy(); $t <= $period[1]; $hourly ? $t->addHour() : $t->addDay()) {
                $days[] = ['label' => $t->format($hourly ? 'H:i' : 'd/m'), 'total' => $sums[$t->format($format)] ?? 0];
            }
            $data += [
                'revenue' => $paid->sum('total'), 'ordersCount' => $counts->sum(), 'customers' => User::where('role', 'customer')->count(),
                'lastDays' => $days,
                'refunds' => DB::table('refunds')->join('orders', 'orders.id', '=', 'refunds.order_id')
                    ->when($branch, fn ($q) => $q->where('orders.branch', $branch))
                    ->where('refunds.status', '!=', 'berhasil')->select('refunds.*', 'orders.code')->get(),
            ];
        }

        return view('admin.dashboard', $data);
    }
}
