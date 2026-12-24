@extends('layouts.panel')

@section('title', $service->exists ? 'Ubah layanan' : 'Tambah layanan')
@section('back')
    <a class="btn-text" href="{{ route('admin.services.index') }}">Semua layanan</a>
@endsection
@section('heading', $service->exists ? 'Ubah ' . $service->name : 'Tambah layanan')

@section('content')
<form method="POST" action="{{ $service->exists ? route('admin.services.update', $service) : route('admin.services.store') }}" class="card grid max-w-3xl gap-4" novalidate>
    @csrf
    @if ($service->exists) @method('PUT') @endif

    <div class="grid gap-4 sm:grid-cols-2">
        <div class="field">
            <label class="label" for="name">Nama layanan</label>
            <input class="input" id="name" name="name" value="{{ old('name', $service->name) }}" required @error('name') aria-invalid="true" @enderror>
            @error('name')<span class="error">{{ $message }}</span>@enderror
        </div>
        <div class="field">
            <label class="label" for="category_id">Kategori barang</label>
            <select class="input" id="category_id" name="category_id" required @error('category_id') aria-invalid="true" @enderror>
                <option value="">Pilih kategori</option>
                @foreach ($categories as $category)
                    <option value="{{ $category->id }}" @selected((string) old('category_id', $service->category_id) === (string) $category->id)>{{ $category->name }}</option>
                @endforeach
            </select>
            @error('category_id')<span class="error">{{ $message }}</span>@enderror
        </div>
    </div>

    <div class="field">
        <label class="label" for="description">Keterangan</label>
        <input class="input" id="description" name="description" value="{{ old('description', $service->description) }}" placeholder="Contoh: Cleaning, Detailing, Finishing" @error('description') aria-invalid="true" @enderror>
        @error('description')<span class="error">{{ $message }}</span>@enderror
    </div>

    <div class="grid gap-4 sm:grid-cols-4">
        <div class="field">
            <label class="label" for="price">Harga (Rp)</label>
            <input class="input num" id="price" name="price" type="number" inputmode="numeric" min="0" step="1000" value="{{ old('price', $service->price) }}" required @error('price') aria-invalid="true" @enderror>
            @error('price')<span class="error">{{ $message }}</span>@else<span class="help">0 = tanya admin</span>@enderror
        </div>
        <div class="field">
            <label class="label" for="price_max">Harga maksimal</label>
            <input class="input num" id="price_max" name="price_max" type="number" inputmode="numeric" min="0" step="1000" value="{{ old('price_max', $service->price_max) }}" @error('price_max') aria-invalid="true" @enderror>
            @error('price_max')<span class="error">{{ $message }}</span>@else<span class="help">Isi kalau harganya rentang</span>@enderror
        </div>
        <div class="field">
            <label class="label" for="unit">Satuan</label>
            <select class="input" id="unit" name="unit">
                @foreach ($units as $key => $label)
                    <option value="{{ $key }}" @selected(old('unit', $service->unit) === $key)>{{ $label }}</option>
                @endforeach
            </select>
        </div>
        <div class="field">
            <label class="label" for="duration_days">Lama (hari)</label>
            <input class="input num" id="duration_days" name="duration_days" type="number" min="1" max="30" value="{{ old('duration_days', $service->duration_days) }}" required @error('duration_days') aria-invalid="true" @enderror>
            @error('duration_days')<span class="error">{{ $message }}</span>@enderror
        </div>
    </div>

    @if ($materials->isNotEmpty())
        <fieldset class="well">
            <legend class="sr-only">Takaran bahan</legend>
            <h2 class="text-2xl">Takaran bahan</h2>
            <p class="mt-1 mb-4 text-sm text-muted">Bahan yang habis untuk 1 satuan layanan ini. Kosongkan kalau tidak dipakai.</p>
            <div class="grid gap-4 sm:grid-cols-2">
                @foreach ($materials as $material)
                    @php $key = 'materials.' . $material->id; @endphp
                    <div class="field">
                        <label class="label" for="m{{ $material->id }}">{{ $material->name }} ({{ $material->unit }})</label>
                        <input class="input num" id="m{{ $material->id }}" name="materials[{{ $material->id }}]" type="number" inputmode="decimal" min="0" step="any" value="{{ old($key, $service->materials->find($material->id)?->pivot->qty) }}" @error($key) aria-invalid="true" @enderror>
                        @error($key)<span class="error">{{ $message }}</span>@enderror
                    </div>
                @endforeach
            </div>
        </fieldset>
    @endif

    <div>
        <label class="check"><input type="checkbox" name="is_addon" value="1" @checked(old('is_addon', $service->is_addon))><span><strong>Treatment tambahan</strong>, cth Re-Touch atau Coloring, dipilih setelah treatment utama</span></label>
        <label class="check"><input type="checkbox" name="is_active" value="1" @checked(old('is_active', $service->is_active))><span><strong>Aktif</strong>, tampil di halaman booking</span></label>
    </div>

    <div class="flex flex-wrap gap-4">
        <button class="btn" type="submit">{{ $service->exists ? 'Simpan perubahan' : 'Tambah layanan' }}</button>
        <a class="btn-quiet" href="{{ route('admin.services.index') }}">Batal</a>
    </div>
</form>
@endsection
