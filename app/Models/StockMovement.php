<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

// Satu baris riwayat stok. Dibuat oleh StockService.
class StockMovement extends Model
{
    public const TYPES = [
        'masuk' => 'Stok masuk',
        'keluar' => 'Rusak / terbuang',
        'koreksi' => 'Hitung ulang',
        'pakai' => 'Dipakai pesanan',
        'batal' => 'Dikembalikan',
    ];

    // Jenis yang boleh dicatat manual. Sisanya otomatis dari status pesanan.
    public const MANUAL_TYPES = ['masuk', 'keluar', 'koreksi'];

    protected $fillable = ['branch', 'material_id', 'order_id', 'user_id', 'type', 'amount', 'stock_after', 'note'];

    protected function casts(): array
    {
        return ['amount' => 'float', 'stock_after' => 'float'];
    }

    public function material(): BelongsTo
    {
        return $this->belongsTo(Material::class);
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function typeLabel(): string
    {
        return self::TYPES[$this->type] ?? $this->type;
    }

    // "+500 ml" atau "-50 ml"
    public function amountLabel(): string
    {
        return ($this->amount > 0 ? '+' : '').$this->material->qtyLabel($this->amount);
    }
}
