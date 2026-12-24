<?php

namespace App\Http\Controllers\Customer;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Services\BookingService;
use App\Services\OrderNotifier;
use App\Services\WhatsAppService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class OrderController extends Controller
{
    // Daftar booking ada di dashboard customer.
    public function index(Request $request)
    {
        return redirect()->route('customer.dashboard', $request->only('status'));
    }

    // Halaman booking bertahap: pilih barang -> treatment -> treatment tambahan -> bayar.
    public function create(Request $request)
    {
        return view('customer.orders.create', [
            'catalog' => BookingService::catalog(), // data untuk JavaScript di halaman booking
            'user' => $request->user(),
        ]);
    }

    // Simpan booking, kirim konfirmasi, lalu lanjut ke pembayaran QRIS.
    public function store(Request $request)
    {
        $data = $request->validate(
            ['email' => 'required|email|max:150'] + BookingService::rules(),
            BookingService::messages(),
        );

        $order = BookingService::create($data, ['user_id' => $request->user()?->id]);

        // Simpan nomor WA ke profil kalau sebelumnya kosong.
        if ($request->user() && ! $request->user()->phone) {
            $request->user()->update(['phone' => $order->whatsapp]);
        }

        OrderNotifier::notify($order, 'Booking kamu sudah kami terima');

        // Harga belum final: customer menunggu harga dari toko dulu, belum bayar.
        if (! $order->canPay()) {
            return redirect()->to($order->link('show'))
                ->with('success', 'Booking ' . $order->code . ' berhasil! Toko akan mengonfirmasi harga final sebelum kamu membayar.');
        }

        return redirect()->to($order->link('pay'))
            ->with('success', 'Booking ' . $order->code . ' berhasil! Silakan selesaikan pembayaran lewat QRIS.');
    }

    // Boleh dibuka oleh pemilik akun, atau siapa pun yang memegang link berisi token (?t=...).
    private function authorizeOrder(Request $request, Order $order): void
    {
        $isOwner = $request->user() && $order->user_id === $request->user()->id;
        $hasToken = hash_equals($order->access_token, (string) $request->query('t'));

        abort_unless($isOwner || $hasToken, 404);
    }

    public function show(Request $request, Order $order)
    {
        $this->authorizeOrder($request, $order);

        $order->load('items');

        return view('customer.orders.show', [
            'order' => $order,
            'statuses' => Order::STATUSES,
            'adminWaLink' => WhatsAppService::link(config('laundry.admin_whatsapp'), WhatsAppService::messageForAdmin($order)),
        ]);
    }

    // Halaman bayar: tampilkan QRIS + form upload bukti bayar.
    public function pay(Request $request, Order $order)
    {
        $this->authorizeOrder($request, $order);

        if (! $order->canPay()) {
            return redirect()->to($order->link('show'));
        }

        return view('customer.orders.pay', ['order' => $order->load('items')]);
    }

    // Customer upload screenshot bukti transfer QRIS. Admin lalu memverifikasi.
    public function uploadProof(Request $request, Order $order)
    {
        $this->authorizeOrder($request, $order);
        abort_unless($order->canPay(), 403);

        $maxMb = config('laundry.proof_max_mb');

        $request->validate([
            'payment_proof' => 'required|image|max:' . $maxMb * 1024, // aturan max memakai KB
        ], [
            'payment_proof.required' => 'Upload screenshot bukti pembayaran QRIS.',
            'payment_proof.image' => 'Bukti bayar harus berupa gambar (JPG/PNG).',
            'payment_proof.max' => "Ukuran gambar maksimal {$maxMb} MB.",
            'payment_proof.uploaded' => "Gambar gagal diupload. Pastikan ukurannya maksimal {$maxMb} MB, lalu coba lagi.",
        ]);

        if ($order->payment_proof) {
            Storage::disk('public')->delete($order->payment_proof);
        }

        $order->update([
            'payment_proof' => $request->file('payment_proof')->store('bukti-bayar', 'public'),
            'payment_status' => 'menunggu_verifikasi',
        ]);

        return redirect()->to($order->link('show'))
            ->with('success', 'Bukti bayar terkirim. Admin akan memverifikasi pembayaranmu.');
    }

    public function cancel(Request $request, Order $order)
    {
        $this->authorizeOrder($request, $order);

        if (! $order->canBeCancelled() || $order->payment_status !== 'belum_bayar') {
            return back()->with('error', 'Booking yang sudah dibayar / dikonfirmasi tidak bisa dibatalkan. Silakan hubungi admin.');
        }

        $order->update(['status' => 'dibatalkan']);

        return back()->with('success', 'Booking ' . $order->code . ' dibatalkan.');
    }
}
