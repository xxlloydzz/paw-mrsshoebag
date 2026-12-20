<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OrderItem extends Model
{
    protected $fillable = [
        'order_id', 'service_id', 'service_name', 'item_name', 'qty', 'unit',
        'price', 'addons', 'addons_total', 'subtotal',
    ];

    protected function casts(): array
    {
        return [
            'qty' => 'float',
            'addons' => 'array', // treatment tambahan disimpan sebagai daftar
        ];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function service(): BelongsTo
    {
        return $this->belongsTo(Service::class);
    }

    // "2", "2,5 m²", "4 seat"
    public function qtyLabel(): string
    {
        $qty = rtrim(rtrim(number_format($this->qty, 2, ',', ''), '0'), ',');
        $unit = Service::UNITS[$this->unit] ?? $this->unit;

        return $this->unit === 'pcs' ? $qty : "{$qty} {$unit}";
    }

    // "Re-Touch Shoes, Coloring Shoes"
    public function addonsLabel(): string
    {
        return collect($this->addons ?? [])->pluck('name')->join(', ');
    }
}
