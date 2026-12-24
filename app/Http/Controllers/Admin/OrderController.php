<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Services\BookingService;
use App\Services\OrderNotifier;
use App\Services\StockService;
use App\Services\WhatsAppService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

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

    // Form input pesanan oleh staf, untuk customer yang datang langsung atau pesan lewat WhatsApp.
    public function create()
    {
        return view('admin.orders.create', ['catalog' => BookingService::catalog()]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'email' => 'nullable|email|max:150',
            'items_received' => 'nullable|boolean',
            'payment_status' => 'required|in:belum_bayar,lunas',
            'total_final' => 'nullable|integer|min:1|max:1000000000',
        ] + BookingService::rules(), BookingService::messages());

        $order = DB::transaction(function () use ($request, $data) {
            $order = BookingService::create($data, [
                'created_by' => $request->user()->id,
                'items_received' => $request->boolean('items_received'),
                'status' => 'dikonfirmasi', // diinput staf sendiri, jadi tidak perlu dikonfirmasi lagi
            ]);

            // Harga rentang / "tanya admin": staf boleh langsung mengisi harga final.
            if ($order->needs_quote && ! empty($data['total_final'])) {
                $order->update(['total' => $data['total_final'], 'needs_quote' => false, 'admin_note' => null]);
            }

            if ($data['payment_status'] === 'lunas') {
                if ($order->needs_quote) {
                    throw ValidationException::withMessages(['total_final' => 'Isi harga final dulu sebelum pesanan ditandai lunas.']);
                }
                $order->update(['payment_status' => 'lunas', 'paid_at' => now()]);
            }

            return $order;
        });

        $redirect = redirect()->route('admin.orders.show', $order);
        if ($request->boolean('notify')) {
            return $this->sendNotification($order, 'Pesananmu sudah kami catat', $redirect);
        }

        return $redirect->with('success', 'Pesanan ' . $order->code . ' berhasil dibuat.');
    }

    public function show(Order $order)
    {
        $order->load('items', 'user', 'creator', 'stockMovements.material');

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
        $isPaid = $data['payment_status'] === 'lunas';
        // Lunas tanpa tanggal: misal customer bayar QRIS langsung di toko. Batal lunas: tanggalnya ikut dihapus.
        $data['paid_at'] = $isPaid ? ($order->paid_at ?? now()) : null;

        // Harga rentang / "tanya admin" menjadi final: customer baru boleh membayar.
        $priceFinalized = $order->needs_quote && ($isPaid || $request->boolean('price_final'));
        if ($priceFinalized) {
            if ($data['total'] < 1) {
                throw ValidationException::withMessages(['total' => 'Isi total final lebih dari 0 sebelum harganya ditandai final.']);
            }
            $data['needs_quote'] = false;
            if (($data['admin_note'] ?? null) === Order::QUOTE_NOTE) {
                $data['admin_note'] = null;
            }
        }

        // Status "Sedang Dicuci" memotong stok bahan. Kalau stoknya kurang, status pesanan juga tidak jadi berubah.
        DB::transaction(function () use ($order, $data) {
            StockService::syncWithStatus($order, $data['status']);
            $order->update($data);
        });

        if (($statusChanged || $priceFinalized) && $request->boolean('notify')) {
            return $this->sendNotification($order, $statusChanged ? 'Status pesanan: ' . $order->statusLabel() : 'Harga final pesananmu sudah ada');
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

        // Halaman admin bisa saja belum dimuat ulang dan bukti bayarnya sudah diproses orang lain.
        if ($order->payment_status !== 'menunggu_verifikasi') {
            return back()->with('error', 'Tidak ada bukti bayar yang menunggu verifikasi. Status pembayaran sekarang: ' . $order->paymentLabel() . '.');
        }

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

    private function sendNotification(Order $order, string $subject, ?RedirectResponse $redirect = null): RedirectResponse
    {
        $result = OrderNotifier::notify($order->fresh('items'), $subject);

        $info = [];
        $info[] = match (true) {
            ! $order->email => 'Customer tidak punya email, kirim lewat WhatsApp',
            $result['email_sent'] => 'Email terkirim ke ' . $order->email,
            default => 'Email GAGAL dikirim (cek pengaturan MAIL di .env)',
        };
        if ($result['wa_sent']) {
            $info[] = 'WhatsApp otomatis terkirim';
        }

        return ($redirect ?? back())
            ->with('success', 'Pesanan ' . $order->code . ' disimpan. ' . implode('. ', $info) . '.')
            // Kalau WA otomatis tidak aktif, tampilkan tombol untuk kirim WA manual.
            ->with('wa_link', $result['wa_sent'] ? null : $result['wa_link']);
    }
}
