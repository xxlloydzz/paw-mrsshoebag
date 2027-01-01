<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\Material;
use App\Models\OrderItem;
use App\Models\Service;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

// Data master: layanan & harga. Khusus pemilik.
class ServiceController extends Controller
{
    public const SORTS = [
        'kategori' => 'Kategori',
        'nama' => 'Nama A sampai Z',
        'termurah' => 'Harga termurah',
        'termahal' => 'Harga termahal',
    ];

    public function index(Request $request)
    {
        $services = Service::with('category')
            ->when($request->q, fn ($q, $term) => $q->where('name', 'like', "%{$term}%"))
            ->when($request->kategori, fn ($q, $id) => $q->where('category_id', $id))
            ->when($request->jenis === 'utama', fn ($q) => $q->where('is_addon', false))
            ->when($request->jenis === 'tambahan', fn ($q) => $q->where('is_addon', true))
            ->when($request->status === 'aktif', fn ($q) => $q->where('is_active', true))
            ->when($request->status === 'nonaktif', fn ($q) => $q->where('is_active', false));

        match ($request->urut) {
            'nama' => $services->orderBy('name'),
            'termurah' => $services->orderBy('price'),
            'termahal' => $services->orderByDesc('price'),
            default => $services->orderBy(Category::select('sort_order')->whereColumn('categories.id', 'services.category_id'))->orderBy('price'),
        };

        return view('admin.services.index', [
            'services' => $services->paginate(15)->withQueryString(),
            'categories' => Category::ordered()->get(),
            'sorts' => self::SORTS,
        ]);
    }

    public function create()
    {
        return view('admin.services.form', [
            'service' => new Service(['is_active' => true, 'duration_days' => 3, 'unit' => 'pcs']),
            'materials' => Material::orderBy('name')->get(),
            'categories' => Category::ordered()->get(),
            'units' => Service::UNITS,
        ]);
    }

    public function store(Request $request)
    {
        $data = $this->validated($request);
        $this->syncMaterials(Service::create($data), $request);

        return redirect()->route('admin.services.index')->with('success', 'Layanan berhasil ditambahkan.');
    }

    public function edit(Service $service)
    {
        return view('admin.services.form', [
            'service' => $service->load('materials'),
            'materials' => Material::orderBy('name')->get(),
            'categories' => Category::ordered()->get(),
            'units' => Service::UNITS,
        ]);
    }

    public function update(Request $request, Service $service)
    {
        $service->update($this->validated($request));
        $this->syncMaterials($service, $request);

        return redirect()->route('admin.services.index')->with('success', 'Layanan '.$service->name.' berhasil diperbarui.');
    }

    public function destroy(Service $service)
    {
        if (OrderItem::where('service_id', $service->id)->exists()
            || OrderItem::whereNotNull('addons')->lazyById()->contains(fn ($item) => collect($item->addons)->contains('id', $service->id))) {
            return back()->with('error', 'Layanan pernah digunakan. Nonaktifkan agar riwayat tetap tersimpan.');
        }
        $service->delete();

        return redirect()->route('admin.services.index')->with('success', 'Layanan '.$service->name.' dihapus.');
    }

    // Simpan takaran bahan: materials[id bahan] = jumlah per 1 satuan layanan. Kosong / 0 = tidak dipakai.
    private function syncMaterials(Service $service, Request $request): void
    {
        if (! $request->has('materials')) {
            return;
        }

        $recipe = Material::whereIn('id', array_keys($request->input('materials')))->pluck('id')
            ->mapWithKeys(fn ($id) => [$id => ['qty' => round((float) $request->input("materials.{$id}"), 2)]])
            ->filter(fn ($pivot) => $pivot['qty'] > 0);

        $service->materials()->sync($recipe->all());
    }

    private function validated(Request $request): array
    {
        $data = $request->validate([
            'name' => 'required|string|max:100',
            'category_id' => 'required|exists:categories,id',
            'description' => 'nullable|string|max:300',
            'price' => 'required|integer|min:0|max:1000000000',
            'price_max' => 'nullable|integer|gt:price|max:1000000000',
            'unit' => ['required', Rule::in(array_keys(Service::UNITS))],
            'duration_days' => 'required|integer|min:1|max:30',
            'materials' => 'sometimes|array',
            'materials.*' => 'nullable|numeric|min:0|max:100000',
        ], [
            'name.required' => 'Nama layanan wajib diisi.',
            'category_id.required' => 'Pilih kategori barang.',
            'price.required' => 'Harga wajib diisi. Isi 0 kalau harganya "tanya admin".',
            'price.min' => 'Harga tidak boleh minus.',
            'price_max.gt' => 'Harga maksimal harus lebih besar dari harga.',
            'duration_days.max' => 'Lama pengerjaan maksimal 30 hari.',
        ]);
        unset($data['materials']); // disimpan terpisah di syncMaterials()
        $data['is_active'] = $request->boolean('is_active');
        $data['is_addon'] = $request->boolean('is_addon');

        return $data;
    }
}
