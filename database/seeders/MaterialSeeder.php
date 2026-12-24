<?php

namespace Database\Seeders;

use App\Models\Material;
use App\Models\Service;
use App\Services\StockService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

// Stok bahan contoh dan takaran per layanan. Angkanya CONTOH, sesuaikan dengan kebiasaan toko.
// Aman dijalankan ulang: bahan dan takaran yang sudah ada tidak ditimpa.
class MaterialSeeder extends Seeder
{
    public function run(): void
    {
        // [kunci, nama, satuan, stok awal, batas minimum]
        $rows = [
            ['sabun', 'Sabun pembersih', 'ml', 10000, 2000],
            ['whitening', 'Cairan whitening', 'ml', 1000, 300],
            ['deodorizer', 'Deodorizer', 'ml', 800, 200],
            ['conditioner', 'Leather oil & conditioner', 'ml', 1500, 400],
            ['desinfektan', 'Desinfektan', 'ml', 1200, 300],
            ['cat', 'Cat sepatu & tas', 'ml', 250, 300], // sengaja di bawah minimum, contoh peringatan di dashboard
            ['kemasan', 'Kantong kemasan', 'pcs', 100, 30],
        ];

        $materials = [];
        foreach ($rows as [$key, $name, $unit, $stock, $min]) {
            $materials[$key] = Material::firstOrCreate(['name' => $name], ['unit' => $unit, 'min_stock' => $min]);
            if ($materials[$key]->wasRecentlyCreated) {
                StockService::move($materials[$key], 'masuk', $stock, 'Stok awal');
            }
        }

        // Sabun per satuan barang, tergantung besar barangnya.
        $soap = ['sepatu' => 50, 'tas' => 60, 'helm' => 40, 'koper' => 100, 'bayi' => 120, 'rumah' => 150, 'lainnya' => 40];

        foreach (Service::with('category')->doesntHave('materials')->get() as $service) {
            $slug = $service->category->slug;
            $text = $service->name . ' ' . $service->description;
            $recipe = [];

            if (Str::contains($service->name, 'Coloring')) {
                $recipe['cat'] = 100;
            } elseif (Str::contains($service->name, 'Re-Touch')) {
                $recipe['cat'] = 30;
            } else {
                $recipe['sabun'] = $soap[$slug] ?? 50;
                if (Str::contains($text, 'Whitening')) {
                    $recipe['whitening'] = 30;
                }
                if (Str::contains($text, 'Deodorant')) {
                    $recipe['deodorizer'] = 10;
                }
                if (Str::contains($text, ['Oil', 'Mosturising', 'Leather'])) {
                    $recipe['conditioner'] = 20;
                }
                if (Str::contains($text, 'Desinfektan')) {
                    $recipe['desinfektan'] = 25;
                }
                if (in_array($slug, ['sepatu', 'tas', 'helm', 'lainnya'], true)) {
                    $recipe['kemasan'] = 1;
                }
            }

            $service->materials()->attach(collect($recipe)->mapWithKeys(fn ($qty, $key) => [$materials[$key]->id => ['qty' => $qty]])->all());
        }
    }
}
