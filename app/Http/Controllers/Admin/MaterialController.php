<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Material;
use App\Models\StockMovement;
use App\Services\StockService;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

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
        $branch = StockService::branch();
        $materials = Material::query()->withCount('services')
            ->when($request->q, fn ($q, $term) => $q->where('name', 'like', "%{$term}%"))
            ->get();
        foreach ($materials as $material) {
            $material->stock = StockService::balance($material, $branch);
        }
        if ($request->stok === 'menipis') {
            $materials = $materials->filter->isLow();
        }

        $materials = match ($request->urut) {
            'tersedikit' => $materials->sortBy('stock'),
            'terbanyak' => $materials->sortByDesc('stock'),
            default => $materials->sortBy('name'),
        };

        return view('admin.materials.index', [
            'materials' => (new LengthAwarePaginator($materials->forPage($request->integer('page', 1), 15), $materials->count(), 15, null, ['path' => $request->url()]))->withQueryString(),
            'branch' => $branch,
            'pending' => DB::table('stock_requests as r')->join('materials as m', 'm.id', '=', 'r.material_id')
                ->join('users as u', 'u.id', '=', 'r.user_id')->where('r.status', 'menunggu')
                ->when($request->user()->isStaff(), fn ($q) => $q->where('r.branch', $branch))
                ->select('r.*', 'm.name', 'm.unit', 'u.name as staff')->get(),
            'sorts' => self::SORTS,
        ]);
    }

    // Detail bahan: form catat stok + riwayat.
    public function show(Material $material)
    {
        $branch = StockService::branch();
        $material->stock = StockService::balance($material, $branch);

        return view('admin.materials.show', [
            'branch' => $branch,
            'material' => $material->load(['services' => fn ($q) => $q->orderBy('name')]),
            'movements' => $material->movements()->where('branch', $branch)->with('user', 'order', 'material')->latest('id')->paginate(15)->withQueryString(),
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

        $branch = StockService::branch();
        if ($data['type'] === 'keluar' && $qty > StockService::balance($material, $branch)) {
            throw ValidationException::withMessages(['qty' => 'Jumlah melebihi stok yang tersedia.']);
        }
        if ($request->user()->isStaff()) {
            DB::table('stock_requests')->insert([
                'user_id' => $request->user()->id, 'material_id' => $material->id, 'type' => $data['type'],
                'qty' => $qty, 'note' => $note, 'branch' => $branch, 'before' => StockService::balance($material, $branch),
                'created_at' => now(), 'updated_at' => now(),
            ]);

            return redirect()->route('admin.materials.index')->with('success', 'Pengajuan menunggu persetujuan admin.');
        }
        $movement = $this->applyMovement($material, $data['type'], $qty, $note, $branch);

        return redirect()->route('admin.materials.show', [$material, 'branch' => $branch])
            ->with('success', 'Sisa stok '.$material->qtyLabel($movement->stock_after));
    }

    public function review(Request $request, int $id)
    {
        $request->validate(['decision' => 'required|in:disetujui,ditolak']);
        DB::transaction(function () use ($id, $request) {
            $row = DB::table('stock_requests')->lockForUpdate()->find($id);
            abort_unless($row && $row->status === 'menunggu' && $row->user_id !== auth()->id(), 409);
            if ($request->decision === 'disetujui') {
                $material = Material::lockForUpdate()->findOrFail($row->material_id);
                if ($row->type === 'koreksi' && StockService::balance($material, $row->branch) !== (float) $row->before) {
                    throw ValidationException::withMessages(['qty' => 'Saldo berubah. Tolak pengajuan ini dan hitung ulang stok.']);
                }
                $this->applyMovement($material, $row->type, $row->qty, '#'.$id.' '.$row->note, $row->branch);
            }
            DB::table('stock_requests')->where('id', $id)->update(['status' => $request->decision, 'reviewer' => auth()->id(), 'updated_at' => now()]);
        });

        return back()->with('success', 'Pengajuan '.$request->decision);
    }

    private function applyMovement(Material $material, string $type, float $qty, ?string $note, string $branch): StockMovement
    {
        return match ($type) {
            'masuk' => StockService::move($material, 'masuk', $qty, $note, null, $branch),
            'keluar' => StockService::move($material, 'keluar', -$qty, $note, null, $branch),
            'koreksi' => StockService::setTo($material, $qty, $note, $branch),
        };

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

        $branch = StockService::branch();
        $material = DB::transaction(function () use ($data, $initial, $branch) {
            $material = Material::create($data);
            if ($initial > 0) {
                StockService::move($material, 'masuk', $initial, 'Stok awal', null, $branch);
            }

            return $material;
        });

        return redirect()->route('admin.materials.index', $request->filled('branch') ? ['branch' => $branch] : [])->with('success', 'Bahan '.$material->name.' ditambahkan.');
    }

    public function edit(Material $material)
    {
        return view('admin.materials.form', ['material' => $material, 'units' => Material::UNITS]);
    }

    public function update(Request $request, Material $material)
    {
        $material->update($this->validated($request, $material));

        return redirect()->route('admin.materials.index')->with('success', 'Bahan '.$material->name.' diperbarui.');
    }

    public function destroy(Material $material)
    {
        if ($material->services()->exists()) {
            return back()->with('error', 'Bahan '.$material->name.' masih dipakai '.$material->services()->count().' layanan. Kosongkan takarannya di menu Layanan dulu.');
        }

        if ($material->movements()->exists() || DB::table('stock_requests')->where('material_id', $material->id)->exists() || $material->stock > 0) {
            return back()->with('error', 'Bahan dengan stok atau riwayat tidak dapat dihapus.');
        }
        $material->delete();

        return redirect()->route('admin.materials.index')->with('success', 'Bahan '.$material->name.' dihapus.');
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
