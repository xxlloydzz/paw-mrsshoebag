<?php

namespace App\Services;

use App\Models\Material;
use App\Models\Order;
use App\Models\Service;
use App\Models\StockMovement;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

// Semua perubahan stok bahan lewat sini, supaya sisa stok dan riwayatnya selalu cocok.
class StockService
{
    // Status sebelum barang dikerjakan (bahan belum dipakai) dan sesudahnya.
    private const WAITING = ['menunggu_konfirmasi', 'dikonfirmasi'];

    private const WORKING = ['diproses', 'siap_diambil', 'selesai'];

    public static function branch(): string
    {
        if (auth()->user()?->isStaff()) {
            return auth()->user()->branch;
        }
        $branch = request('branch') ?: 'minangkabau';
        abort_unless(is_string($branch) && isset(config('laundry.branches')[$branch]), 422);

        return $branch;
    }

    public static function balance(Material $material, string $branch): float
    {
        if ($branch === 'minangkabau') {
            return (float) $material->stock;
        }

        return (float) DB::table('branch_stocks')->where('material_id', $material->id)
            ->where('branch', $branch)->when(DB::transactionLevel() > 0, fn ($q) => $q->lockForUpdate())->value('balance');
    }

    // Tambah (+) atau kurangi (-) stok satu bahan dan catat riwayatnya. Stok tidak boleh minus.
    public static function move(Material $material, string $type, float $amount, ?string $note = null, ?Order $order = null, ?string $branch = null): StockMovement
    {
        return DB::transaction(function () use ($material, $type, $amount, $note, $order, $branch) {
            $branch = $order?->branch ?? $branch ?? 'minangkabau';
            // Dikunci sebentar, supaya dua orang yang menyimpan bersamaan tidak saling menimpa.
            $locked = Material::lockForUpdate()->findOrFail($material->id);
            $before = self::balance($locked, $branch);
            $after = round($before + $amount, 2);

            if ($after < 0) {
                throw ValidationException::withMessages([
                    'qty' => 'Stok '.$locked->name.' tidak cukup, sisa '.$locked->qtyLabel($before).'.',
                ]);
            }

            if ($branch === 'minangkabau') {
                $locked->update(['stock' => $after]);
            } else {
                DB::table('branch_stocks')->upsert([['material_id' => $locked->id, 'branch' => $branch, 'balance' => $after]], ['material_id', 'branch'], ['balance']);
            }

            return $locked->movements()->create([
                'branch' => $branch,
                'order_id' => $order?->id,
                'user_id' => auth()->id(),
                'type' => $type,
                'amount' => $amount,
                'stock_after' => $after,
                'note' => $note,
            ]);
        });
    }

    // Hitung ulang: samakan stok di aplikasi dengan jumlah nyata di rak.
    public static function setTo(Material $material, float $actual, ?string $note = null, string $branch = 'minangkabau'): StockMovement
    {
        return DB::transaction(function () use ($material, $actual, $note, $branch) {
            $locked = Material::lockForUpdate()->findOrFail($material->id);

            return self::move($locked, 'koreksi', round($actual - self::balance($locked, $branch), 2), $note, null, $branch);
        });
    }

    // Kebutuhan bahan satu pesanan: [material_id => jumlah]. Rumus: takaran x jumlah barang.
    public static function usage(Order $order): array
    {
        $usage = [];
        foreach ($order->items as $item) {
            // Treatment utama + treatment tambahan, dua-duanya bisa punya takaran bahan.
            $serviceIds = collect($item->addons ?? [])->pluck('id')->push($item->service_id)->filter();

            foreach (Service::with('materials')->findMany($serviceIds) as $service) {
                foreach ($service->materials as $material) {
                    $usage[$material->id] = round(($usage[$material->id] ?? 0) + $material->pivot->qty * $item->qty, 2);
                }
            }
        }

        return $usage;
    }

    // Dipanggil sebelum status pesanan berubah.
    // Mulai dikerjakan = bahan dipotong (sekali saja). Mundur ke belum dikerjakan = bahan dikembalikan.
    // Dibatalkan setelah dikerjakan = tidak dikembalikan, karena bahannya sudah terpakai.
    public static function syncWithStatus(Order $order, string $newStatus): void
    {
        $startsWork = in_array($newStatus, self::WORKING, true) && ! in_array($order->status, self::WORKING, true);

        if ($startsWork && ! $order->stock_used_at) {
            self::useFor($order);
        } elseif ($order->stock_used_at && in_array($newStatus, self::WAITING, true)) {
            self::returnFrom($order);
        }
    }

    private static function useFor(Order $order): void
    {
        DB::transaction(function () use ($order) {
            // Tombol simpan bisa tertekan dua kali: baca ulang dari database supaya bahan tidak terpotong dobel.
            if (Order::whereKey($order->id)->lockForUpdate()->value('stock_used_at')) {
                return;
            }

            $usage = self::usage($order);
            $materials = Material::whereIn('id', array_keys($usage))->orderBy('id')->lockForUpdate()->get();

            foreach ($materials as $material) {
                $material->stock = self::balance($material, $order->branch);
            }
            // Cek semua bahan dulu, supaya pesan errornya menyebut semua yang kurang.
            $short = $materials->filter(fn (Material $m) => $m->stock < $usage[$m->id]);
            if ($short->isNotEmpty()) {
                throw ValidationException::withMessages([
                    'status' => 'Stok bahan tidak cukup: '.$short->map(fn (Material $m) => $m->name.' (butuh '.$m->qtyLabel($usage[$m->id]).', sisa '.$m->qtyLabel($m->stock).')')->join(', ').'. Tambah stok dulu di menu Stok bahan.',
                ]);
            }

            foreach ($materials as $material) {
                self::move($material, 'pakai', -$usage[$material->id], 'Pesanan '.$order->code, $order);
            }
            $order->update(['stock_used_at' => now()]);
        });
    }

    private static function returnFrom(Order $order): void
    {
        DB::transaction(function () use ($order) {
            // Yang dikembalikan sesuai riwayat, bukan takaran sekarang (takaran bisa saja sudah diubah).
            $used = $order->stockMovements()->with('material')->get()->groupBy('material_id');
            foreach ($used as $movements) {
                $total = round($movements->sum('amount'), 2);
                if ($total < 0) {
                    self::move($movements->first()->material, 'batal', -$total, 'Pesanan '.$order->code.' belum jadi dikerjakan', $order);
                }
            }
            $order->update(['stock_used_at' => null]);
        });
    }
}
