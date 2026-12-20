<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\Request;

// Daftar pelanggan terdaftar. Khusus pemilik.
class CustomerController extends Controller
{
    public function index(Request $request)
    {
        $customers = User::where('role', 'customer')
            ->withCount('orders')
            ->withSum(['orders as total_spent' => fn ($q) => $q->where('status', '!=', 'dibatalkan')], 'total')
            ->when($request->q, function ($q, $search) {
                $q->where(function ($q) use ($search) {
                    $q->where('name', 'like', "%{$search}%")
                        ->orWhere('email', 'like', "%{$search}%")
                        ->orWhere('phone', 'like', "%{$search}%");
                });
            })
            ->when($request->urut, fn ($q, $urut) => match ($urut) {
                'nama' => $q->orderBy('name'),
                'pesanan' => $q->orderByDesc('orders_count'),
                'belanja' => $q->orderByDesc('total_spent'),
                default => $q->latest(),
            }, fn ($q) => $q->latest())
            ->paginate(15)
            ->withQueryString();

        return view('admin.customers.index', [
            'customers' => $customers,
            'sorts' => ['terbaru' => 'Terbaru daftar', 'nama' => 'Nama A sampai Z', 'pesanan' => 'Pesanan terbanyak', 'belanja' => 'Belanja terbesar'],
        ]);
    }
}
