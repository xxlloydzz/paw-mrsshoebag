@extends('layouts.panel')

@section('title', $category->exists ? 'Ubah kategori' : 'Tambah kategori')
@section('back')
    <a class="btn-text" href="{{ route('admin.categories.index') }}">Semua kategori</a>
@endsection
@section('heading', $category->exists ? 'Ubah ' . $category->name : 'Tambah kategori')

@section('content')
<form method="POST" action="{{ $category->exists ? route('admin.categories.update', $category) : route('admin.categories.store') }}" class="card grid max-w-2xl gap-4" novalidate>
    @csrf
    @if ($category->exists) @method('PUT') @endif

    <div class="grid gap-4 sm:grid-cols-[minmax(0,2fr)_minmax(0,1fr)]">
        <div class="field">
            <label class="label" for="name">Nama kategori</label>
            <input class="input" id="name" name="name" value="{{ old('name', $category->name) }}" required @error('name') aria-invalid="true" @enderror>
            @error('name')<span class="error">{{ $message }}</span>@enderror
        </div>
        <div class="field">
            <label class="label" for="sort_order">Urutan tampil</label>
            <input class="input num" id="sort_order" name="sort_order" type="number" min="0" max="999" value="{{ old('sort_order', $category->sort_order) }}" required @error('sort_order') aria-invalid="true" @enderror>
            @error('sort_order')<span class="error">{{ $message }}</span>@else<span class="help">Angka kecil tampil duluan</span>@enderror
        </div>
    </div>
    <div class="field">
        <label class="label" for="slug">Slug</label>
        <input class="input" id="slug" name="slug" value="{{ old('slug', $category->slug) }}" @error('slug') aria-invalid="true" @enderror>
        @error('slug')<span class="error">{{ $message }}</span>@else<span class="help">Dipakai di link booking. Kosongkan untuk dibuat otomatis dari nama.</span>@enderror
    </div>
    <div class="field">
        <label class="label" for="description">Contoh isi</label>
        <input class="input" id="description" name="description" value="{{ old('description', $category->description) }}" placeholder="Contoh: Kanvas, suede, leather" @error('description') aria-invalid="true" @enderror>
        @error('description')<span class="error">{{ $message }}</span>@enderror
    </div>
    <label class="check"><input type="checkbox" name="is_active" value="1" @checked(old('is_active', $category->is_active))><span><strong>Aktif</strong>, tampil di halaman depan dan booking</span></label>

    <div class="flex flex-wrap gap-4">
        <button class="btn" type="submit">{{ $category->exists ? 'Simpan perubahan' : 'Tambah kategori' }}</button>
        <a class="btn-quiet" href="{{ route('admin.categories.index') }}">Batal</a>
    </div>
</form>
@endsection
