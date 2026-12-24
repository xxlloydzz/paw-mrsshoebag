<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class Service extends Model
{
    public const UNITS = [
        'pcs' => 'pcs',
        'm2' => 'm²',
        'seat' => 'seat',
    ];

    protected $fillable = ['name', 'category_id', 'description', 'price', 'price_max', 'unit', 'is_addon', 'duration_days', 'is_active'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'is_addon' => 'boolean'];
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    // Treatment utama (bukan tambahan)
    public function scopeMain(Builder $query): Builder
    {
        return $query->where('is_addon', false);
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    // Bahan yang dipakai per 1 satuan layanan (takaran di pivot qty).
    public function materials(): BelongsToMany
    {
        return $this->belongsToMany(Material::class)->withPivot('qty');
    }

    public function unitLabel(): string
    {
        return self::UNITS[$this->unit] ?? $this->unit;
    }

    // Hanya ukuran luas (m²) yang boleh desimal. Sepatu, tas, seat, dll. dihitung utuh.
    public function allowsFraction(): bool
    {
        return $this->unit === 'm2';
    }

    // Jumlah yang ditagih. Aturannya sama dengan cleanQty() di halaman booking.
    public function cleanQty(float $qty): float
    {
        return $this->allowsFraction() ? round($qty, 2) : max(1, round($qty));
    }

    // Harga untuk ditampilkan: "Rp 55.000", "Rp 300.000 sampai 500.000", "Rp 15.000 / m²", atau "Tanya admin".
    public function priceLabel(): string
    {
        if ($this->price == 0) {
            return 'Tanya admin';
        }

        $label = "Rp\u{00A0}" . number_format($this->price, 0, ',', '.');
        if ($this->price_max) {
            $label .= ' sampai ' . number_format($this->price_max, 0, ',', '.');
        }
        if ($this->unit !== 'pcs') {
            $label .= ' / ' . $this->unitLabel();
        }

        return $label;
    }

    // Gaya pricelist: "55K", "300-500K", "15K / m²"
    public function shortPriceLabel(): string
    {
        if ($this->price == 0) {
            return 'Tanya admin';
        }

        $k = fn ($n) => rtrim(rtrim(number_format($n / 1000, 1, ',', '.'), '0'), ',');
        $label = $k($this->price) . ($this->price_max ? '-' . $k($this->price_max) : '') . 'K';

        return $this->unit === 'pcs' ? $label : $label . ' / ' . $this->unitLabel();
    }

    // Harga yang perlu dikonfirmasi admin (rentang atau "tanya admin").
    public function needsQuote(): bool
    {
        return $this->price == 0 || $this->price_max;
    }
}
