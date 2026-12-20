<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Services\OrderNotifier;
use App\Services\WhatsAppService;
use Illuminate\Http\Request;

class OrderController extends Controller
{
    public function index(Request $request)
    {
        $orders = Order::with('items')
            ->search($request->q)
            ->when($request->status, fn ($q, $status) => $q->where('status', $status))
            ->when($request->bayar, fn ($q, $bayar) => $q->where('payment_status', $bayar))
            ->sorted($request->urut)
            ->paginate(15)
            ->withQueryString();

        return view('admin.orders.index', [
            'orders' => $orders,
            'statuses' => Order::STATUSES,
            'paymentStatuses' => Order::PAYMENT_STATUSES,
            'sorts' => Order::SORTS,
        ]);
    }

    public function show(Order $order)
    {
        $order->load('items', 'user');

        return view('admin.orders.show', [
            'order' => $order,
            'statuses' => Order::STATUSES,
            'paymentStatuses' => Order::PAYMENT_STATUSES,
            'waLink' => WhatsAppService::link($order->whatsapp, WhatsAppService::messageForCustomer($order)),
        ]);
    }

    // Staf/pemilik mengubah status / pembayaran / estimasi. Jika status berubah, customer diberi tahu.
    public function update(Request $request, Order $order)
    {
        $data = $request->validate([
            'status' => 'required|in:' . implode(',', array_keys(Order::STATUSES)),
            'payment_status' => 'required|in:' . implode(',', array_keys(Order::PAYMENT_STATUSES)),
            'estimated_done' => 'nullable|date',
            'total' => 'required|integer|min:0', // total final bisa diubah (untuk harga rentang)
            'admin_note' => 'nullable|string|max:500',
        ], [
            'total.required' => 'Total wajib diisi.',
            'total.min' => 'Total tidak boleh minus.',
            'estimated_done.date' => 'Tanggal perkiraan selesai tidak valid.',
        ]);

        $statusChanged = $order->status !== $data['status'];
        if ($data['payment_status'] === 'lunas' && ! $order->paid_at) {
            $data['paid_at'] = now(); // misal customer bayar QRIS langsung di toko
        }
        $order->update($data);

        if ($statusChanged && $request->boolean('notify')) {
            return $this->sendNotification($order, 'Status pesanan: ' . $order->statusLabel());
        }

        return back()->with('success', 'Pesanan ' . $order->code . ' berhasil diperbarui.');
    }

    // Tombol cepat "Konfirmasi Pesanan".
    public function confirm(Order $order)
    {
        if ($order->status !== 'menunggu_konfirmasi') {
            return back()->with('error', 'Pesanan ini sudah dikonfirmasi sebelumnya.');
        }

        $order->update(['status' => 'dikonfirmasi']);

        return $this->sendNotification($order, 'Pesanan kamu sudah dikonfirmasi');
    }

    // Admin mengecek bukti bayar QRIS: terima (lunas) atau tolak (customer upload ulang).
    public function verifyPayment(Request $request, Order $order)
    {
        $request->validate(['action' => 'required|in:terima,tolak']);

        if ($request->action === 'terima') {
            $order->update(['payment_status' => 'lunas', 'paid_at' => now()]);

            return $this->sendNotification($order, 'Pembayaran diterima');
        }

        $order->update([
            'payment_status' => 'belum_bayar',
            'admin_note' => 'Bukti bayar belum sesuai. Silakan upload ulang bukti pembayaran QRIS.',
        ]);

        return $this->sendNotification($order, 'Bukti pembayaran perlu diupload ulang');
    }

    // Kirim ulang konfirmasi (email + WhatsApp) dengan status saat ini.
    public function notify(Order $order)
    {
        return $this->sendNotification($order, 'Info pesanan: ' . $order->statusLabel());
    }

    private function sendNotification(Order $order, string $subject)
    {
        $result = OrderNotifier::notify($order->fresh('items'), $subject);

        $info = [];
        $info[] = $result['email_sent'] ? 'Email terkirim ke ' . $order->email : 'Email GAGAL dikirim (cek pengaturan MAIL di .env)';
        if ($result['wa_sent']) {
            $info[] = 'WhatsApp otomatis terkirim';
        }

        return back()
            ->with('success', 'Pesanan ' . $order->code . ' diperbarui. ' . implode('. ', $info) . '.')
            // Kalau WA otomatis tidak aktif, tampilkan tombol untuk kirim WA manual.
            ->with('wa_link', $result['wa_sent'] ? null : $result['wa_link']);
    }
}
