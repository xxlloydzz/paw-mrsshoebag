<?php

namespace App\Http\Controllers\Customer;

use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\Order;
use App\Models\Service;
use App\Services\OrderNotifier;
use App\Services\WhatsAppService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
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
        // Data untuk JavaScript di halaman booking, dikelompokkan per kategori.
        $categories = Category::active()->ordered()
            ->with(['services' => fn ($q) => $q->active()->orderBy('price')])
            ->get();

        $toArray = fn (Service $s) => [
            'id' => $s->id,
            'name' => $s->name,
            'desc' => $s->description,
            'price' => $s->price,
            'unit' => $s->unit,
            'unitLabel' => $s->unitLabel(),
            'priceLabel' => $s->priceLabel(),
            'quote' => (bool) $s->needsQuote(),
        ];

        $catalog = $categories->map(fn (Category $c) => [
            'key' => $c->slug,
            'label' => $c->name,
            'what' => $c->description,
            'treatments' => $c->services->where('is_addon', false)->values()->map($toArray),
            'addons' => $c->services->where('is_addon', true)->values()->map($toArray),
        ])->filter(fn ($c) => $c['treatments']->isNotEmpty())->values();

        return view('customer.orders.create', [
            'catalog' => $catalog,
            'user' => $request->user(),
        ]);
    }

    // Simpan booking, kirim konfirmasi, lalu lanjut ke pembayaran QRIS.
    public function store(Request $request)
    {
        $data = $request->validate([
            'customer_name' => 'required|string|max:100',
            'email' => 'required|email|max:150',
            'whatsapp' => ['required', 'regex:/^[0-9+\-\s]{9,20}$/'],
            'notes' => 'nullable|string|max:500',
            'is_express' => 'nullable|boolean',
            'on_site' => 'nullable|boolean',
            'items' => 'required|array|min:1|max:20',
            'items.*.service_id' => 'required|exists:services,id',
            'items.*.item_name' => 'required|string|max:100',
            'items.*.qty' => 'required|numeric|min:0.5|max:500',
            'items.*.addons' => 'nullable|array',
            'items.*.addons.*' => 'integer|exists:services,id',
        ], [
            'whatsapp.regex' => 'Nomor WhatsApp tidak valid. Contoh: 081234567890',
            'items.required' => 'Tambahkan minimal 1 barang.',
            'items.*.item_name.required' => 'Nama barang wajib diisi (contoh: Nike Air Force 1).',
        ]);

        $order = DB::transaction(function () use ($data, $request) {
            $order = Order::create([
                'code' => Order::generateCode(),
                'user_id' => $request->user()?->id,
                'customer_name' => $data['customer_name'],
                'email' => $data['email'],
                'whatsapp' => WhatsAppService::normalize($data['whatsapp']),
                'notes' => $data['notes'] ?? null,
                'is_express' => $request->boolean('is_express'),
                'on_site' => $request->boolean('on_site'),
                'status' => 'menunggu_konfirmasi',
                'payment_method' => 'qris',
            ]);

            $itemsTotal = 0;
            $maxDays = 1;
            $needsQuote = false;

            foreach ($data['items'] as $row) {
                // Harga selalu diambil dari database, bukan dari form (supaya tidak bisa diakali).
                $service = Service::active()->main()->find($row['service_id']);
                if (! $service) {
                    continue;
                }

                // Treatment tambahan hanya yang memang milik kategori barang ini.
                $addons = Service::active()
                    ->where('is_addon', true)
                    ->where('category_id', $service->category_id)
                    ->whereIn('id', $row['addons'] ?? [])
                    ->get();

                $qty = $service->unit === 'pcs' ? max(1, (int) round($row['qty'])) : (float) $row['qty'];
                $addonsTotal = (int) $addons->sum('price');
                $subtotal = (int) round(($service->price + $addonsTotal) * $qty);

                $order->items()->create([
                    'service_id' => $service->id,
                    'service_name' => $service->name,
                    'item_name' => $row['item_name'],
                    'qty' => $qty,
                    'unit' => $service->unit,
                    'price' => $service->price,
                    'addons' => $addons->map(fn ($a) => ['id' => $a->id, 'name' => $a->name, 'price' => $a->price])->values()->all(),
                    'addons_total' => $addonsTotal,
                    'subtotal' => $subtotal,
                ]);

                $itemsTotal += $subtotal;
                $maxDays = max($maxDays, $service->duration_days, (int) $addons->max('duration_days'));
                $needsQuote = $needsQuote || $service->needsQuote();
            }

            $order->update([
                'total' => Order::calculateTotal($itemsTotal, $order->is_express, $order->on_site),
                'estimated_done' => now()->addDays($order->is_express ? (int) ceil($maxDays / 2) : $maxDays),
                'admin_note' => $needsQuote ? 'Sebagian harga masih perkiraan (rentang / tanya admin). Admin akan mengonfirmasi harga final.' : null,
            ]);

            return $order;
        });

        // Simpan nomor WA ke profil kalau sebelumnya kosong.
        if ($request->user() && ! $request->user()->phone) {
            $request->user()->update(['phone' => $order->whatsapp]);
        }

        OrderNotifier::notify($order, 'Booking kamu sudah kami terima');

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

        $request->validate([
            'payment_proof' => 'required|image|max:4096',
        ], [
            'payment_proof.required' => 'Upload screenshot bukti pembayaran QRIS.',
            'payment_proof.image' => 'Bukti bayar harus berupa gambar (JPG/PNG).',
            'payment_proof.max' => 'Ukuran gambar maksimal 4 MB.',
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
