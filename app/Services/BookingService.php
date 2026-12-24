<?php

namespace App\Services;

use App\Models\Category;
use App\Models\Order;
use App\Models\Service;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

// Membuat pesanan. Dipakai booking customer dan input pesanan oleh staf, supaya aturan & hitungannya sama.
class BookingService
{
    // Layanan aktif per kategori, untuk JavaScript di form booking dan form staf.
    public static function catalog(): Collection
    {
        $toArray = fn (Service $s) => [
            'id' => $s->id,
            'name' => $s->name,
            'desc' => $s->description,
            'price' => $s->price,
            'unit' => $s->unit,
            'unitLabel' => $s->unitLabel(),
            'priceLabel' => $s->priceLabel(),
            'quote' => (bool) $s->needsQuote(),
            'fraction' => $s->allowsFraction(),
        ];

        return Category::active()->ordered()
            ->with(['services' => fn ($q) => $q->active()->orderBy('price')])
            ->get()
            ->map(fn (Category $c) => [
                'key' => $c->slug,
                'label' => $c->name,
                'what' => $c->description,
                'treatments' => $c->services->where('is_addon', false)->values()->map($toArray),
                'addons' => $c->services->where('is_addon', true)->values()->map($toArray),
            ])
            ->filter(fn ($c) => $c['treatments']->isNotEmpty())
            ->values();
    }

    // Aturan validasi yang sama untuk customer dan staf.
    public static function rules(): array
    {
        // Layanan yang sedang tampil di form. Yang sudah dinonaktifkan ditolak, bukan dilewati diam-diam.
        $bookable = Service::active()->whereHas('category', fn ($q) => $q->active())->get(['id', 'is_addon']);

        return [
            'customer_name' => 'required|string|max:100',
            'whatsapp' => ['required', 'regex:/^[0-9+\-\s]{9,20}$/'],
            'notes' => 'nullable|string|max:500',
            'is_express' => 'nullable|boolean',
            'on_site' => 'nullable|boolean',
            'items' => 'required|array|min:1|max:20',
            'items.*.service_id' => ['required', Rule::in($bookable->where('is_addon', false)->pluck('id'))],
            'items.*.item_name' => 'required|string|max:100',
            'items.*.qty' => 'required|numeric|min:0.5|max:500',
            'items.*.addons' => 'nullable|array',
            'items.*.addons.*' => [Rule::in($bookable->where('is_addon', true)->pluck('id'))],
        ];
    }

    public static function messages(): array
    {
        return [
            'whatsapp.regex' => 'Nomor WhatsApp tidak valid. Contoh: 081234567890',
            'items.required' => 'Tambahkan minimal 1 barang.',
            'items.*.service_id.required' => 'Pilih treatment untuk setiap barang.',
            'items.*.service_id.in' => 'Ada layanan yang sudah tidak tersedia. Silakan pilih layanan lain.',
            'items.*.addons.*.in' => 'Ada treatment tambahan yang sudah tidak tersedia. Silakan cek lagi daftar barangmu.',
            'items.*.item_name.required' => 'Nama barang wajib diisi (contoh: Nike Air Force 1).',
        ];
    }

    // $data = hasil validasi. $extra = kolom pesanan lain, cth ['user_id' => 5].
    public static function create(array $data, array $extra = []): Order
    {
        return DB::transaction(function () use ($data, $extra) {
            $order = Order::create($extra + [
                'code' => Order::generateCode(),
                'customer_name' => $data['customer_name'],
                'email' => $data['email'] ?? null,
                'whatsapp' => WhatsAppService::normalize($data['whatsapp']),
                'notes' => $data['notes'] ?? null,
                'is_express' => (bool) ($data['is_express'] ?? false),
                'on_site' => (bool) ($data['on_site'] ?? false),
                'status' => 'menunggu_konfirmasi',
                'payment_method' => 'qris',
            ]);

            $itemsTotal = 0;
            $maxDays = 1;
            $needsQuote = false;

            foreach ($data['items'] as $row) {
                // Harga selalu diambil dari database, bukan dari form (supaya tidak bisa diakali).
                $service = Service::active()->main()->findOrFail($row['service_id']);

                // Treatment tambahan hanya yang memang milik kategori barang ini.
                $addons = Service::active()
                    ->where('is_addon', true)
                    ->where('category_id', $service->category_id)
                    ->whereIn('id', $row['addons'] ?? [])
                    ->get();

                $qty = $service->cleanQty((float) $row['qty']);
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
                $needsQuote = $needsQuote || $service->needsQuote() || $addons->contains(fn ($a) => $a->needsQuote());
            }

            $order->update([
                'total' => Order::calculateTotal($itemsTotal, $order->is_express, $order->on_site),
                'estimated_done' => now()->addDays($order->is_express ? (int) ceil($maxDays / 2) : $maxDays),
                'needs_quote' => $needsQuote,
                'admin_note' => $needsQuote ? Order::QUOTE_NOTE : null,
            ]);

            return $order;
        });
    }
}
