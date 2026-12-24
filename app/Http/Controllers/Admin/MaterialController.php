<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Material;
use App\Models\StockMovement;
use App\Services\StockService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

// Stok bahan. Staf: melihat stok dan mencatat keluar-masuk. Admin: juga tambah, ubah, hapus bahan.
class MaterialController extends Controller
{
    public const SORTS = [
        'nama' => 'Nama A sampai Z',
        'tersedikit' => 'Stok paling sedikit',
        'terbanyak' => 'Stok paling banyak',
    ];

    public function index(Request $request)
    {
        $materials = Material::withCount('services')
            ->when($request->q, fn ($q, $term) => $q->where('name', 'like', "%{$term}%"))
            ->when($request->stok === 'menipis', fn ($q) => $q->low());

        match ($request->urut) {
            'tersedikit' => $materials->orderBy('stock'),
            'terbanyak' => $materials->orderByDesc('stock'),
            default => $materials->orderBy('name'),
        };

        return view('admin.materials.index', [
            'materials' => $materials->paginate(15)->withQueryString(),
            'sorts' => self::SORTS,
        ]);
    }

    // Detail bahan: form catat stok + riwayat.
    public function show(Material $material)
    {
        return view('admin.materials.show', [
            'material' => $material->load(['services' => fn ($q) => $q->orderBy('name')]),
            'movements' => $material->movements()->with('user', 'order', 'material')->latest('id')->paginate(15),
            'types' => array_intersect_key(StockMovement::TYPES, array_flip(StockMovement::MANUAL_TYPES)),
        ]);
    }

    // Catat stok masuk, rusak/terbuang, atau hasil hitung ulang.
    public function adjust(Request $request, Material $material)
    {
        $data = $request->validate([
            'type' => ['required', Rule::in(StockMovement::MANUAL_TYPES)],
            // Hitung ulang boleh 0 (stok ternyata habis), yang lain harus lebih dari 0.
            'qty' => ['required', 'numeric', $request->type === 'koreksi' ? 'min:0' : 'min:0.01', 'max:1000000'],
            'note' => 'nullable|string|max:200|required_if:type,keluar,koreksi',
        ], [
            'note.required_if' => 'Tulis alasannya, supaya perubahan stok bisa ditelusuri.',
        ]);

        $qty = round((float) $data['qty'], 2);
        $note = $data['note'] ?? null;

        $movement = match ($data['type']) {
            'masuk' => StockService::move($material, 'masuk', $qty, $note),
            'keluar' => StockService::move($material, 'keluar', -$qty, $note),
            'koreksi' => StockService::setTo($material, $qty, $note),
        };

        return redirect()->route('admin.materials.show', $material)
            ->with('success', 'Stok ' . $material->name . ' sekarang ' . $material->qtyLabel($movement->stock_after) . '.');
    }

    public function create()
    {
        return view('admin.materials.form', ['material' => new Material(['unit' => 'ml']), 'units' => Material::UNITS]);
    }

    public function store(Request $request)
    {
        $data = $this->validated($request);
        $request->validate(['stock' => 'nullable|numeric|min:0|max:1000000']);
        $initial = round((float) $request->input('stock'), 2);

        $material = DB::transaction(function () use ($data, $initial) {
            $material = Material::create($data);
            if ($initial > 0) {
                StockService::move($material, 'masuk', $initial, 'Stok awal');
            }

            return $material;
        });

        return redirect()->route('admin.materials.index')->with('success', 'Bahan ' . $material->name . ' ditambahkan.');
    }

    public function edit(Material $material)
    {
        return view('admin.materials.form', ['material' => $material, 'units' => Material::UNITS]);
    }

    public function update(Request $request, Material $material)
    {
        $material->update($this->validated($request, $material));

        return redirect()->route('admin.materials.index')->with('success', 'Bahan ' . $material->name . ' diperbarui.');
    }

    public function destroy(Material $material)
    {
        if ($material->services()->exists()) {
            return back()->with('error', 'Bahan ' . $material->name . ' masih dipakai ' . $material->services()->count() . ' layanan. Kosongkan takarannya di menu Layanan dulu.');
        }

        $material->delete(); // riwayat stoknya ikut terhapus

        return redirect()->route('admin.materials.index')->with('success', 'Bahan ' . $material->name . ' dihapus.');
    }

    private function validated(Request $request, ?Material $material = null): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:100', Rule::unique('materials', 'name')->ignore($material?->id)],
            'unit' => ['required', Rule::in(array_keys(Material::UNITS))],
            'min_stock' => 'required|numeric|min:0|max:1000000',
        ], [
            'name.required' => 'Nama bahan wajib diisi.',
            'name.unique' => 'Bahan dengan nama ini sudah ada.',
        ]);
    }
}
