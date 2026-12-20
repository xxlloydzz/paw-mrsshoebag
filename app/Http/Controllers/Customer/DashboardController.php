<?php

namespace App\Http\Controllers\Customer;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    // Dashboard customer: angka ringkas + daftar semua booking (bisa disaring per status).
    public function index(Request $request)
    {
        $orders = $request->user()->orders();

        return view('customer.dashboard', [
            'unpaidOrders' => (clone $orders)->where('payment_status', 'belum_bayar')->where('status', '!=', 'dibatalkan')->count(),
            'activeOrders' => (clone $orders)->whereNotIn('status', ['selesai', 'dibatalkan'])->count(),
            'doneOrders' => (clone $orders)->where('status', 'selesai')->count(),
            'totalSpent' => (clone $orders)->where('status', '!=', 'dibatalkan')->sum('total'),
            'orders' => (clone $orders)->with('items')
                ->when($request->status, fn ($q, $status) => $q->where('status', $status))
                ->sorted($request->urut)->paginate(10)->withQueryString(),
            'sorts' => \App\Models\Order::SORTS,
        ]);
    }
}
