<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Services\BookingService;
use App\Services\OrderNotifier;
use App\Services\StockService;
use App\Services\WhatsAppService;
use App\Services\XenditService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class OrderController extends Controller
{
    public function index(Request $request)
    {
        $request->validate(['branch' => ['nullable', Rule::in(array_keys(config('laundry.branches')))], 'dari' => 'nullable|date', 'sampai' => 'nullable|date']);
        $orders = Order::with('items')
            ->when($request->branch, fn ($q, $branch) => $q->where('branch', $branch))
            ->when($request->dari, fn ($q, $date) => $q->whereDate('created_at', '>=', $date))
            ->when($request->sampai, fn ($q, $date) => $q->whereDate('created_at', '<=', $date))
            ->when($request->bayar, fn ($q) => $q->where('status', '!=', 'dibatalkan'))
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
                'items_received' => ! $request->boolean('on_site') && $request->boolean('items_received'),
                'status' => 'dikonfirmasi', // diinput staf sendiri, jadi tidak perlu dikonfirmasi lagi
            ]);

            // Harga rentang / "tanya admin": staf boleh langsung mengisi harga final.
            if ($order->needs_quote && ! empty($data['total_final'])) {
                $order->update(['total' => $data['total_final'], 'needs_quote' => false, 'admin_note' => null]);
            }

            if ($data['payment_status'] === 'lunas') {
                if ($order->needs_quote || $order->total < 1) {
                    throw ValidationException::withMessages(['total_final' => 'Isi harga final dulu sebelum pesanan ditandai lunas.']);
                }
                $order->update(['payment_status' => 'lunas', 'payment_method' => 'kasir', 'paid_at' => now()]);
            }

            return $order;
        });

        $redirect = redirect()->route('admin.orders.show', $order);
        if ($request->boolean('notify')) {
            return $this->sendNotification($order, 'Pesananmu sudah kami catat', $redirect);
        }

        return $redirect->with('success', 'Pesanan '.$order->code.' berhasil dibuat.');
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
            'status' => 'required|in:'.implode(',', array_keys(Order::STATUSES)),
            'payment_status' => 'required|in:'.implode(',', array_keys(Order::PAYMENT_STATUSES)),
            'expected_payment_status' => 'nullable|in:'.implode(',', array_keys(Order::PAYMENT_STATUSES)),
            'estimated_done' => 'nullable|date',
            'total' => 'required|integer|min:0|max:1000000000', // total final bisa diubah (untuk harga rentang)
            'admin_note' => 'nullable|string|max:500',
        ], [
            'total.required' => 'Total wajib diisi.',
            'total.min' => 'Total tidak boleh minus.',
            'total.max' => 'Total terlalu besar.',
            'estimated_done.date' => 'Tanggal perkiraan selesai tidak valid.',
        ]);

        $expectedPayment = $data['expected_payment_status'] ?? null;
        unset($data['expected_payment_status']);

        // Kunci baris pesanan agar perubahan status tidak menimpa pembayaran Lunas yang baru masuk dari Xendit.
        $outcome = DB::transaction(function () use ($request, $order, $data, $expectedPayment) {
            $locked = Order::whereKey($order->id)->lockForUpdate()->firstOrFail();

            $statusBefore = $locked->status;
            $paymentBefore = $locked->payment_status;
            $stalePaidPreserved = false;

            if (
                $expectedPayment !== null
                && $expectedPayment !== 'lunas'
                && $locked->payment_status === 'lunas'
                && $data['payment_status'] !== 'lunas'
            ) {
                $data['payment_status'] = 'lunas';
                $stalePaidPreserved = true;
            }

            $locked->validateChange($data);
            if ($stalePaidPreserved && $data['status'] === 'dibatalkan') {
                throw ValidationException::withMessages(['status' => 'Pembayaran baru masuk. Muat ulang dan periksa transaksi sebelum membatalkan.']);
            }
            if ($data['status'] === 'dibatalkan') {
                if ($locked->payment_status === 'menunggu_verifikasi') {
                    throw ValidationException::withMessages(['status' => 'Verifikasi pembayaran terlebih dahulu.']);
                }
                XenditService::cancelPayment($locked);
            }
            if (($request->boolean('items_received') || $data['status'] === 'diproses') && ! $locked->on_site && $data['status'] !== 'dibatalkan') {
                $data['items_received'] = true;
            }
            $statusChanged = $locked->status !== $data['status'];
            $isPaid = $data['payment_status'] === 'lunas';

            // Harga rentang / "tanya admin" menjadi final: customer baru boleh membayar.
            $priceFinalized = $locked->needs_quote && ($isPaid || $request->boolean('price_final'));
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
            StockService::syncWithStatus($locked, $data['status']);
            $locked->update($data);

            return [
                'status_before' => $statusBefore,
                'payment_before' => $paymentBefore,
                'status_after' => $data['status'],
                'payment_after' => $data['payment_status'],
                'status_changed' => $statusChanged,
                'price_finalized' => $priceFinalized,
                'stale_paid_preserved' => $stalePaidPreserved,
            ];
        });

        $order->refresh();

        Log::info('audit.order_updated', [
            'actor_id' => $request->user()->id,
            'order_id' => $order->id,
            'order_code' => $order->code,
            'status_before' => $outcome['status_before'],
            'status_after' => $outcome['status_after'],
            'payment_before' => $outcome['payment_before'],
            'payment_after' => $outcome['payment_after'],
            'stale_paid_preserved' => $outcome['stale_paid_preserved'],
            'ip' => $request->ip(),
        ]);

        if (($outcome['status_changed'] || $outcome['price_finalized']) && $request->boolean('notify')) {
            return $this->sendNotification($order, $outcome['status_changed'] ? 'Status pesanan: '.$order->statusLabel() : 'Harga final pesananmu sudah ada');
        }

        $message = 'Pesanan '.$order->code.' berhasil diperbarui.';
        if ($outcome['stale_paid_preserved']) {
            $message .= ' Status pembayaran Lunas tetap dipertahankan karena pembayaran baru masuk sebelum form disimpan.';
        }

        return back()->with('success', $message);
    }

    // Tombol cepat "Konfirmasi Pesanan".
    public function confirm(Request $request, Order $order)
    {
        $confirmed = DB::transaction(function () use ($order) {
            $locked = Order::whereKey($order->id)->lockForUpdate()->firstOrFail();
            if ($locked->status !== 'menunggu_konfirmasi') {
                return false;
            }
            $locked->update(['status' => 'dikonfirmasi']);

            return true;
        });

        if (! $confirmed) {
            return back()->with('error', 'Pesanan ini sudah dikonfirmasi sebelumnya.');
        }

        Log::info('audit.order_confirmed', [
            'actor_id' => $request->user()->id,
            'order_id' => $order->id,
            'order_code' => $order->code,
            'ip' => $request->ip(),
        ]);

        return $this->sendNotification($order, 'Pesanan kamu sudah dikonfirmasi');
    }

    // Staf/admin menandai pembayaran lunas di kasir, atau memverifikasi bukti bayar lama (legacy).
    public function verifyPayment(Request $request, Order $order)
    {
        $request->validate(['action' => 'required|in:terima,tolak,lunas_kasir']);

        $result = DB::transaction(function () use ($request, $order) {
            $locked = Order::whereKey($order->id)->lockForUpdate()->firstOrFail();

            if ($request->action === 'lunas_kasir') {
                if (! $locked->canPay()) {
                    return ['ok' => false, 'message' => 'Pesanan tidak dapat ditandai lunas saat ini. Status: '.$locked->paymentLabel().'.'];
                }
                XenditService::expirePending($locked);
                $locked->update([
                    'payment_status' => 'lunas',
                    'payment_method' => 'kasir',
                    'xendit_payment_channel' => null,
                    'paid_at' => now(),
                ]);

                return ['ok' => true];
            }

            // Halaman admin bisa saja belum dimuat ulang dan bukti bayarnya sudah diproses orang lain.
            if ($locked->payment_status !== 'menunggu_verifikasi' || in_array($locked->status, ['dibatalkan', 'selesai', 'menunggu_konfirmasi']) || $locked->needs_quote || $locked->total < 1) {
                return ['ok' => false, 'message' => 'Tidak ada bukti bayar yang menunggu verifikasi. Status pembayaran sekarang: '.$locked->paymentLabel().'.'];
            }

            if ($request->action === 'terima') {
                $locked->update(['payment_status' => 'lunas', 'paid_at' => now()]);
            } else {
                $locked->update([
                    'payment_status' => 'belum_bayar',
                    'admin_note' => 'Bukti bayar belum sesuai. Silakan lakukan pembayaran ulang lewat Xendit atau di kasir toko.',
                ]);
            }

            return ['ok' => true];
        });

        if (! $result['ok']) {
            return back()->with('error', $result['message']);
        }

        Log::info('audit.payment_verified', [
            'actor_id' => $request->user()->id,
            'order_id' => $order->id,
            'order_code' => $order->code,
            'action' => $request->action,
            'ip' => $request->ip(),
        ]);

        if (in_array($request->action, ['terima', 'lunas_kasir'], true)) {
            return $this->sendNotification($order, 'Pembayaran diterima');
        }

        return $this->sendNotification($order, 'Pembayaran perlu diulang');
    }

    // Kirim ulang konfirmasi (email + WhatsApp) dengan status saat ini.
    public function notify(Order $order)
    {
        return $this->sendNotification($order, 'Info pesanan: '.$order->statusLabel());
    }

    private function sendNotification(Order $order, string $subject, ?RedirectResponse $redirect = null): RedirectResponse
    {
        $result = OrderNotifier::notify($order->fresh('items'), $subject);

        $info = [];
        $info[] = match (true) {
            ! $order->email => 'Customer tidak punya email, kirim lewat WhatsApp',
            $result['email_sent'] => 'Email terkirim ke '.$order->email,
            default => 'Email GAGAL dikirim (cek pengaturan MAIL di .env)',
        };
        if ($result['wa_sent']) {
            $info[] = 'WhatsApp otomatis terkirim';
        }

        return ($redirect ?? back())
            ->with('success', 'Pesanan '.$order->code.' disimpan. '.implode('. ', $info).'.')
            // Kalau WA otomatis tidak aktif, tampilkan tombol untuk kirim WA manual.
            ->with('wa_link', $result['wa_sent'] ? null : $result['wa_link']);
    }
}
