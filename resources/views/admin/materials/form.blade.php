@extends('layouts.panel')

@section('title', $material->exists ? 'Ubah bahan' : 'Tambah bahan')
@section('back')
    <a class="btn-text" href="{{ route('admin.materials.index') }}">Semua bahan</a>
@endsection
@section('heading', $material->exists ? 'Ubah ' . $material->name : 'Tambah bahan')

@section('content')
<form method="POST" action="{{ $material->exists ? route('admin.materials.update', $material) : route('admin.materials.store') }}" class="card grid max-w-2xl gap-4" novalidate>
    @csrf
    @if ($material->exists) @method('PUT')
    @else
        @include('partials.branch-picker',['branch'=>old('branch',request('branch','minangkabau')),'caption'=>'Cabang penerima stok awal'])
    @endif

    <div class="field">
        <label class="label" for="name">Nama bahan</label>
        <input class="input" id="name" name="name" value="{{ old('name', $material->name) }}" placeholder="Contoh: Sabun pembersih" required @error('name') aria-invalid="true" @enderror>
        @error('name')<span class="error">{{ $message }}</span>@enderror
    </div>
    <div class="grid gap-4 sm:grid-cols-3">
        <div class="field">
            <label class="label" for="unit">Satuan</label>
            <select class="input" id="unit" name="unit" @error('unit') aria-invalid="true" @enderror>
                @foreach ($units as $key => $label)
                    <option value="{{ $key }}" @selected(old('unit', $material->unit) === $key)>{{ $label }}</option>
                @endforeach
            </select>
            @error('unit')<span class="error">{{ $message }}</span>@enderror
        </div>
        <div class="field">
            <label class="label" for="min_stock">Batas minimum</label>
            <input class="input num" id="min_stock" name="min_stock" type="number" inputmode="decimal" min="0" step="any" value="{{ old('min_stock', $material->min_stock) }}" required @error('min_stock') aria-invalid="true" @enderror>
            @error('min_stock')<span class="error">{{ $message }}</span>@else<span class="help">Di angka ini muncul peringatan</span>@enderror
        </div>
        @unless ($material->exists)
            <div class="field">
                <label class="label" for="stock">Stok awal</label>
                <input class="input num" id="stock" name="stock" type="number" inputmode="decimal" min="0" step="any" value="{{ old('stock', 0) }}" @error('stock') aria-invalid="true" @enderror>
                @error('stock')<span class="error">{{ $message }}</span>@enderror
            </div>
        @endunless
    </div>
    @if ($material->exists)
        <p class="note">Sisa stok diubah lewat <a class="font-bold underline underline-offset-4" href="{{ route('admin.materials.show', $material) }}">Catat stok</a>, supaya riwayatnya tercatat.</p>
    @endif

    <div class="flex flex-wrap gap-4">
        <button class="btn" type="submit">{{ $material->exists ? 'Simpan perubahan' : 'Tambah bahan' }}</button>
        <a class="btn-quiet" href="{{ route('admin.materials.index') }}">Batal</a>
    </div>
</form>
@endsection
