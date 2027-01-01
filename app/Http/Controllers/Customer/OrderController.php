<?php

namespace App\Http\Controllers\Customer;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Services\BookingService;
use App\Services\OrderNotifier;
use App\Services\WhatsAppService;
use App\Services\XenditService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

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

    // Simpan booking, kirim konfirmasi, lalu tunggu konfirmasi toko.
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

        return redirect()->to($order->link())
            ->with('success', 'Booking '.$order->code.' diterima. Tunggu konfirmasi toko sebelum membayar.')
            ->with('clear_booking', true);
    }

    public function invoice(Request $request, Order $order)
    {
        $this->authorizeOrder($request, $order);
        abort_unless($order->payment_status === 'lunas' && $order->status !== 'dibatalkan', 404);
        $pdf = Pdf::loadView('customer.orders.invoice', ['order' => $order->load('items')]);
        if (getenv('VERCEL') || isset($_ENV['VERCEL'])) {
            $pdf->setOption(['tempDir' => '/tmp/dompdf', 'fontDir' => '/tmp/dompdf', 'fontCache' => '/tmp/dompdf']);
        }

        return $pdf->download('Invoice-'.$order->code.'.pdf')->header('Cache-Control', 'private, no-store');
    }

    // Boleh dibuka oleh pemilik akun, atau siapa pun yang memegang link berisi token (?t=...).
    private function authorizeOrder(Request $request, Order $order): void
    {
        $isOwner = $request->user() && $order->user_id === $request->user()->id;
        $hasToken = $order->access_token !== '' && hash_equals($order->access_token, (string) $request->query('t'));

        abort_unless($isOwner || $hasToken, 404);
    }

    public function show(Request $request, Order $order)
    {
        $this->authorizeOrder($request, $order);

        // Jika customer baru kembali dari Xendit dan webhook belum tiba, sinkronisasi langsung ke API Xendit.
        $syncedNow = false;
        if ($order->payment_status !== 'lunas' && $order->xendit_invoice_id && XenditService::isConfigured()) {
            $syncedNow = XenditService::syncOrderPayment($order, $request->query('payment') === 'success');
            if ($syncedNow) {
                $order->refresh();
            }
        }

        $order->load('items');

        $paymentSuccessBanner = $syncedNow || ($request->query('payment') === 'success' && $order->payment_status === 'lunas');

        return view('customer.orders.show', [
            'order' => $order,
            'statuses' => Order::STATUSES,
            'adminWaLink' => WhatsAppService::link($order->branchWhatsApp(), WhatsAppService::messageForAdmin($order)),
            'paymentSuccessBanner' => $paymentSuccessBanner,
        ]);
    }

    // Halaman bayar: pembayaran online otomatis lewat Xendit atau bayar nanti di toko.
    public function pay(Request $request, Order $order)
    {
        $this->authorizeOrder($request, $order);

        if ($order->payment_status !== 'lunas' && $order->xendit_invoice_id && XenditService::isConfigured()) {
            if (XenditService::syncOrderPayment($order)) {
                $order->refresh();

                return redirect()->to($order->link('show'))
                    ->with('success', 'Pembayaran berhasil diterima! Status pesanan otomatis diperbarui menjadi Lunas.');
            }
        }

        if (! $order->canPay()) {
            return redirect()->to($order->link('show'));
        }

        return view('customer.orders.pay', [
            'order' => $order->load('items'),
            'xenditConfigured' => XenditService::isConfigured(),
            'paymentFailedBanner' => $request->query('payment') === 'failed',
        ]);
    }

    // Buat/pakai ulang Invoice Xendit lalu arahkan customer ke halaman pembayaran resmi Xendit.
    public function payWithXendit(Request $request, Order $order)
    {
        $this->authorizeOrder($request, $order);
        abort_unless($order->canPay(), 403);

        $result = XenditService::createOrReuseInvoice($order);

        if (! $result['ok']) {
            return redirect()->to($order->link('pay'))
                ->with('error', $result['message']);
        }

        if (! empty($result['already_paid'])) {
            return redirect()->to($order->link('show'))
                ->with('success', 'Pembayaran sudah diterima! Status pesanan Lunas.');
        }

        return redirect()->away($result['invoice_url']);
    }

    public function cancel(Request $request, Order $order)
    {
        $this->authorizeOrder($request, $order);

        $cancelled = DB::transaction(function () use ($order) {
            $locked = Order::whereKey($order->id)->lockForUpdate()->firstOrFail();

            if (! $locked->canBeCancelled() || $locked->payment_status !== 'belum_bayar') {
                return false;
            }

            XenditService::expirePending($locked);
            $locked->update(['status' => 'dibatalkan']);

            return true;
        });

        if (! $cancelled) {
            return back()->with('error', 'Booking yang sudah dibayar, diterima atau dikerjakan tidak bisa dibatalkan. Silakan hubungi admin.');
        }

        return back()->with('success', 'Booking '.$order->code.' dibatalkan.');
    }
}
