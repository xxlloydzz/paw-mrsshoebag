<?php

namespace App\Services;

use App\Models\Category;
use App\Models\Order;
use App\Models\Service;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

// Membuat pesanan. Dipakai booking customer dan input pesanan oleh staf, supaya aturan & hitungannya sama.
class BookingService
{
    // Layanan aktif per kategori, untuk JavaScript di form booking dan form staf.
    public static function catalog(): Collection
    {
        $toArray = fn (Service $s) => [
            'id' => $s->id, 'days' => (int) $s->duration_days,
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
            'booking_key' => 'nullable|uuid',
            'customer_name' => 'required|string|max:100',
            'whatsapp' => ['required', 'string', 'max:20', WhatsAppService::validationRule()],
            'branch' => ['nullable', 'string', Rule::in(array_keys(config('laundry.branches', [])))],
            'visit_address' => 'exclude_unless:on_site,1|required|string|min:8|max:500',
            'visit_at' => 'exclude_unless:on_site,1|required|date|after:now',
            'notes' => 'nullable|string|max:500',
            'is_express' => 'nullable|boolean',
            'on_site' => 'nullable|boolean',
            'items' => 'required|array|min:1|max:20',
            'items.*.service_id' => ['required', Rule::in($bookable->where('is_addon', false)->pluck('id'))],
            'items.*.item_name' => 'required|string|max:100',
            'items.*.qty' => 'required|numeric|min:0.5|max:500',
            'items.*.addons' => 'nullable|array|max:20',
            'items.*.addons.*' => [Rule::in($bookable->where('is_addon', true)->pluck('id'))],
        ];
    }

    public static function messages(): array
    {
        return [
            'visit_address.required' => 'Isi alamat untuk kunjungan Home Service.',
            'visit_address.min' => 'Lengkapi alamat kunjungan.',
            'visit_at.required' => 'Pilih jadwal kunjungan.',
            'visit_at.after' => 'Jadwal kunjungan harus setelah waktu sekarang.',
            'branch.in' => 'Cabang tujuan tidak valid. Silakan pilih cabang yang tersedia.',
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
        $key = isset($data['booking_key']) ? hash('sha256', (auth()->id() ?? 'guest').'|'.$data['booking_key']) : null;
        try {
            return DB::transaction(function () use ($data, $extra, $key) {
                if (auth()->user()?->isStaff()) {
                    $data['branch'] = auth()->user()->branch;
                }
                $order = Order::create($extra + [
                    'booking_key' => $key,
                    'code' => Order::generateCode(),
                    'customer_name' => $data['customer_name'],
                    'email' => $data['email'] ?? null,
                    'whatsapp' => WhatsAppService::normalize($data['whatsapp']),
                    'branch' => $data['branch'] ?? config('laundry.default_branch', 'minangkabau'),
                    'visit_address' => $data['visit_address'] ?? null,
                    'visit_at' => $data['visit_at'] ?? null,
                    'notes' => $data['notes'] ?? null,
                    'is_express' => (bool) ($data['is_express'] ?? false),
                    'on_site' => (bool) ($data['on_site'] ?? false),
                    'status' => 'menunggu_konfirmasi',
                    'payment_method' => 'xendit',
                ]);

                $itemsTotal = 0;
                $maxDays = 1;
                $needsQuote = false;
                $allowsOnSite = false;
                $onSiteCategories = config('laundry.on_site_categories', ['rumah']);

                foreach ($data['items'] as $index => $row) {
                    // Harga selalu diambil dari database, bukan dari form (supaya tidak bisa diakali).
                    $service = Service::active()->main()->with('category')->findOrFail($row['service_id']);
                    if ($service->category && in_array($service->category->slug, $onSiteCategories, true)) {
                        $allowsOnSite = true;
                    }

                    // Treatment tambahan hanya yang memang milik kategori barang ini (dan Springbed Two Side khusus Springbed).
                    $requestedAddonIds = array_values(array_unique(array_map('intval', $row['addons'] ?? [])));
                    if (count($requestedAddonIds) !== count($row['addons'] ?? [])) {
                        throw ValidationException::withMessages(["items.{$index}.addons.0" => 'Tambahan yang sama hanya bisa dipilih sekali per barang.']);
                    }
                    $addons = Service::active()
                        ->where('is_addon', true)
                        ->where('category_id', $service->category_id)
                        ->whereIn('id', $requestedAddonIds)
                        ->get()
                        ->filter(fn (Service $a) => ! str_starts_with($a->name, 'Springbed') || str_starts_with($service->name, 'Springbed'))
                        ->values();

                    if ($addons->count() !== count($row['addons'] ?? [])) {
                        throw ValidationException::withMessages([
                            "items.{$index}.addons" => 'Treatment tambahan tidak sesuai dengan kategori barang yang dipilih.',
                        ]);
                    }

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

                if ($order->on_site && ! $allowsOnSite) {
                    throw ValidationException::withMessages([
                        'on_site' => 'Layanan dikerjakan di lokasi customer (Home Service) hanya tersedia untuk kategori Furnitur & rumah.',
                    ]);
                }

                $finalTotal = Order::calculateTotal($itemsTotal, $order->is_express, $order->on_site);
                if ($finalTotal > 1000000000) {
                    throw ValidationException::withMessages([
                        'items' => 'Total pesanan melebihi batas transaksi online. Silakan hubungi admin untuk pesanan dalam jumlah sangat besar.',
                    ]);
                }

                $order->update([
                    'total' => $finalTotal,
                    'estimated_done' => ($order->visit_at ?? now())->addDays($order->is_express ? (int) ceil($maxDays / 2) : $maxDays),
                    'needs_quote' => $needsQuote,
                    'admin_note' => $needsQuote ? Order::QUOTE_NOTE : null,
                ]);

                return $order;
            });
        } catch (UniqueConstraintViolationException $e) {
            if ($key && Order::where('booking_key', $key)->exists()) {
                throw ValidationException::withMessages(['booking_key' => 'Booking sudah dikirim. Periksa daftar pesanan atau pesan konfirmasi.']);
            }
            throw $e;
        }
    }
}
