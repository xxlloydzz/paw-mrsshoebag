<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class Order extends Model
{
    // Catatan otomatis selama harga final belum diisi toko (lihat kolom needs_quote).
    public const QUOTE_NOTE = 'Sebagian harga masih perkiraan (rentang / tanya admin). Admin akan mengonfirmasi harga final.';

    // Urutan status pesanan dari awal sampai akhir.
    public const STATUSES = [
        'menunggu_konfirmasi' => 'Menunggu Konfirmasi',
        'dikonfirmasi' => 'Dikonfirmasi',
        'diproses' => 'Sedang Dikerjakan',
        'siap_diambil' => 'Sudah Siap Diambil',
        'siap_diantar' => 'Sudah Siap Diantar',
        'selesai' => 'Selesai',
        'dibatalkan' => 'Dibatalkan',
    ];

    // Warna label untuk tiap status (lihat partials/badge.blade.php).
    public const STATUS_CHIPS = [
        'menunggu_konfirmasi' => 'warn',
        'dikonfirmasi' => 'info',
        'diproses' => 'info',
        'siap_diambil' => 'ok',
        'selesai' => 'ok',
        'dibatalkan' => 'muted',
    ];

    public const PAYMENT_STATUSES = [
        'belum_bayar' => 'Belum Bayar',
        'menunggu_verifikasi' => 'Menunggu Verifikasi',
        'lunas' => 'Lunas',
    ];

    public const PAYMENT_CHIPS = [
        'belum_bayar' => 'stop',
        'menunggu_verifikasi' => 'warn',
        'lunas' => 'ok',
    ];

    // Nilai awal pesanan baru (sama dengan default di migration, supaya langsung terbaca di model).
    protected $attributes = [
        'branch' => 'minangkabau',
        'status' => 'menunggu_konfirmasi',
        'payment_status' => 'belum_bayar',
        'payment_method' => 'xendit',
        'total' => 0,
        'needs_quote' => false,
    ];

    protected $fillable = [
        'code', 'user_id', 'created_by', 'access_token', 'customer_name', 'email', 'whatsapp', 'branch', 'notes', 'is_express', 'on_site', 'items_received', 'status', 'total', 'needs_quote', 'payment_status', 'payment_method', 'payment_proof', 'xendit_invoice_id', 'xendit_external_id', 'xendit_invoice_url', 'xendit_invoice_amount', 'xendit_payment_channel', 'paid_at', 'estimated_done', 'stock_used_at', 'admin_note',
    ];

    protected function casts(): array
    {
        return [
            'estimated_done' => 'date',
            'paid_at' => 'datetime',
            'is_express' => 'boolean',
            'on_site' => 'boolean',
            'needs_quote' => 'boolean',
            'items_received' => 'boolean',
            'stock_used_at' => 'datetime',
        ];
    }

    // Hitung total: jumlah barang, x2 kalau Express, +100K kalau dikerjakan di tempat.
    public static function calculateTotal(int $itemsTotal, bool $express, bool $onSite): int
    {
        $total = $express ? $itemsTotal * config('laundry.express_multiplier') : $itemsTotal;

        return $total + ($onSite ? config('laundry.on_site_fee') : 0);
    }

    public function itemsTotal(): int
    {
        return (int) $this->items->sum('subtotal');
    }

    // Setiap pesanan baru otomatis dapat token acak untuk link pesanan.
    protected static function booted(): void
    {
        static::creating(function (Order $order) {
            $order->access_token ??= Str::random(40);
        });
    }

    // Link pesanan yang bisa dibuka tanpa login, cth $order->link('pay').
    public function link(string $page = 'show'): string
    {
        return route('customer.orders.' . $page, ['order' => $this, 't' => $this->access_token]);
    }

    // Detail cabang tujuan pengantaran barang (fallback ke cabang default).
    public function branchInfo(): array
    {
        $branches = config('laundry.branches', []);
        $defaultKey = config('laundry.default_branch', 'minangkabau');
        $key = $this->branch && isset($branches[$this->branch]) ? $this->branch : $defaultKey;

        return $branches[$key] ?? [
            'name' => config('laundry.store_name'),
            'address' => config('laundry.store_address'),
            'maps_url' => config('laundry.store_maps_url'),
            'whatsapp' => config('laundry.admin_whatsapp'),
        ];
    }

    public function branchName(): string
    {
        return $this->branchInfo()['name'];
    }

    public function branchAddress(): string
    {
        return $this->branchInfo()['address'];
    }

    public function branchMapsUrl(): ?string
    {
        return $this->branchInfo()['maps_url'] ?? null;
    }

    public function branchWhatsApp(): string
    {
        return $this->branchInfo()['whatsapp'] ?? config('laundry.admin_whatsapp');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    // Staf/admin yang menginput pesanan di toko. Kosong = booking online.
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    // Bahan yang dipakai pesanan ini.
    public function stockMovements(): HasMany
    {
        return $this->hasMany(StockMovement::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }

    public static function generateCode(): string
    {
        do {
            $code = 'MSB-' . now()->format('Ymd') . '-' . strtoupper(Str::random(4));
        } while (self::where('code', $code)->exists());

        return $code;
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status] ?? $this->status;
    }

    public function statusColor(): string
    {
        return self::STATUS_CHIPS[$this->status] ?? 'muted';
    }

    public function paymentColor(): string
    {
        return self::PAYMENT_CHIPS[$this->payment_status] ?? 'muted';
    }

    // Pilihan urutan di daftar pesanan (fitur pencarian, filter, urutan).
    public const SORTS = [
        'terbaru' => 'Terbaru',
        'terlama' => 'Terlama',
        'total_tertinggi' => 'Total tertinggi',
        'total_terendah' => 'Total terendah',
    ];

    public function scopeSorted(Builder $query, ?string $sort): Builder
    {
        return match ($sort) {
            'terlama' => $query->oldest(),
            'total_tertinggi' => $query->orderByDesc('total'),
            'total_terendah' => $query->orderBy('total'),
            default => $query->latest(),
        };
    }

    // Pencarian kode, nama, WhatsApp, atau email.
    public function scopeSearch(Builder $query, ?string $term): Builder
    {
        return $query->when($term, fn ($q) => $q->where(function ($q) use ($term) {
            $q->where('code', 'like', "%{$term}%")
                ->orWhere('customer_name', 'like', "%{$term}%")
                ->orWhere('whatsapp', 'like', "%{$term}%")
                ->orWhere('email', 'like', "%{$term}%");
        }));
    }

    // Pesanan yang dihitung sebagai pendapatan: lunas dan tidak dibatalkan.
    public function scopePaid(Builder $query): Builder
    {
        return $query->where('payment_status', 'lunas')->where('status', '!=', 'dibatalkan');
    }

    // Customer masih perlu (atau boleh ulang) upload bukti bayar QRIS.
    // Pesanan yang harganya belum final belum boleh dibayar.
    public function canPay(): bool
    {
        return $this->payment_status === 'belum_bayar' && $this->status !== 'dibatalkan'
            && ! $this->needs_quote && $this->total > 0;
    }

    // Barang masih perlu diantar customer ke toko (bukan on-site, belum diterima, dan belum dikerjakan).
    public function needsDropOff(): bool
    {
        return ! $this->on_site && ! $this->items_received && in_array($this->status, ['menunggu_konfirmasi', 'dikonfirmasi'], true);
    }

    public function paymentLabel(): string
    {
        return self::PAYMENT_STATUSES[$this->payment_status] ?? $this->payment_status;
    }

    // Label metode pembayaran yang mudah dibaca customer & staf.
    public function paymentMethodLabel(): string
    {
        if ($this->xendit_payment_channel) {
            return 'Xendit (' . $this->xendit_payment_channel . ')';
        }

        return match ($this->payment_method) {
            'xendit' => 'Xendit (QRIS / VA / E-Wallet)',
            'kasir' => 'Bayar di toko (Kasir)',
            'qris' => 'QRIS',
            default => strtoupper((string) ($this->payment_method ?: 'Xendit')),
        };
    }

    // Pesanan masih bisa dibatalkan customer hanya saat belum dikonfirmasi.
    public function canBeCancelled(): bool
    {
        return $this->status === 'menunggu_konfirmasi';
    }
}
