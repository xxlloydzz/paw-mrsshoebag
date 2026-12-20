<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Category;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

// Data master: kategori barang (Sepatu, Tas, Helm, ...). Khusus pemilik.
class CategoryController extends Controller
{
    public const SORTS = [
        'urutan' => 'Urutan tampil',
        'nama' => 'Nama A sampai Z',
        'layanan' => 'Layanan terbanyak',
    ];

    public function index(Request $request)
    {
        $categories = Category::withCount('services')
            ->when($request->q, fn ($q, $term) => $q->where('name', 'like', "%{$term}%"));

        match ($request->urut) {
            'nama' => $categories->orderBy('name'),
            'layanan' => $categories->orderByDesc('services_count'),
            default => $categories->ordered(),
        };

        return view('admin.categories.index', [
            'categories' => $categories->paginate(15)->withQueryString(),
            'sorts' => self::SORTS,
        ]);
    }

    public function create()
    {
        return view('admin.categories.form', [
            'category' => new Category(['is_active' => true, 'sort_order' => Category::max('sort_order') + 1]),
        ]);
    }

    public function store(Request $request)
    {
        $category = Category::create($this->validated($request));

        return redirect()->route('admin.categories.index')->with('success', 'Kategori ' . $category->name . ' ditambahkan.');
    }

    public function edit(Category $category)
    {
        return view('admin.categories.form', ['category' => $category]);
    }

    public function update(Request $request, Category $category)
    {
        $category->update($this->validated($request, $category));

        return redirect()->route('admin.categories.index')->with('success', 'Kategori ' . $category->name . ' diperbarui.');
    }

    public function destroy(Category $category)
    {
        // Kategori yang masih punya layanan tidak boleh dihapus (lihat foreign key di migration).
        if ($category->services()->exists()) {
            return back()->with('error', 'Kategori ' . $category->name . ' masih dipakai ' . $category->services()->count() . ' layanan. Pindahkan atau hapus layanannya dulu, atau nonaktifkan kategorinya.');
        }

        $category->delete();

        return redirect()->route('admin.categories.index')->with('success', 'Kategori ' . $category->name . ' dihapus.');
    }

    private function validated(Request $request, ?Category $category = null): array
    {
        $request->merge(['slug' => Str::slug($request->input('slug') ?: $request->input('name'))]);

        $data = $request->validate([
            'name' => 'required|string|max:60',
            'slug' => ['required', 'max:60', Rule::unique('categories', 'slug')->ignore($category?->id)],
            'description' => 'nullable|string|max:150',
            'sort_order' => 'required|integer|min:0|max:999',
        ], [
            'name.required' => 'Nama kategori wajib diisi.',
            'slug.unique' => 'Nama/slug ini sudah dipakai kategori lain.',
            'sort_order.required' => 'Urutan wajib diisi.',
        ]);
        $data['is_active'] = $request->boolean('is_active');

        return $data;
    }
}
