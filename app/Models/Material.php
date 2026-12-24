<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

// Bahan perawatan: sabun, cairan whitening, cat, dll.
// Kolom "stock" jangan diubah langsung, pakai StockService supaya riwayatnya tercatat.
class Material extends Model
{
    public const UNITS = [
        'ml' => 'ml',
        'gram' => 'gram',
        'pcs' => 'pcs',
    ];

    protected $fillable = ['name', 'unit', 'stock', 'min_stock'];

    protected $attributes = ['stock' => 0, 'min_stock' => 0];

    protected function casts(): array
    {
        return ['stock' => 'float', 'min_stock' => 'float'];
    }

    // Layanan yang memakai bahan ini, beserta takarannya (pivot qty).
    public function services(): BelongsToMany
    {
        return $this->belongsToMany(Service::class)->withPivot('qty');
    }

    public function movements(): HasMany
    {
        return $this->hasMany(StockMovement::class);
    }

    // Bahan yang stoknya sudah di batas minimum atau kurang.
    public function scopeLow(Builder $query): Builder
    {
        return $query->whereColumn('stock', '<=', 'min_stock');
    }

    public function isLow(): bool
    {
        return $this->stock <= $this->min_stock;
    }

    // "1.250 ml", "2,5 gram"
    public function qtyLabel(float $qty): string
    {
        return rtrim(rtrim(number_format($qty, 2, ',', '.'), '0'), ',') . ' ' . $this->unit;
    }
}
