@extends('layouts.panel')

@section('title', 'Kategori barang')
@section('heading', 'Kategori barang')
@section('subheading', 'Kelompok barang di halaman depan dan langkah pertama booking.')
@section('actions')
    <a class="btn" href="{{ route('admin.categories.create') }}">Tambah kategori</a>
@endsection

@section('content')
<form method="GET" class="card mb-6 grid gap-4 sm:grid-cols-[minmax(0,2fr)_minmax(0,1fr)_auto] sm:items-end">
    <div class="field">
        <label class="label" for="q">Cari kategori</label>
        <input class="input" id="q" name="q" type="search" value="{{ request('q') }}" placeholder="Contoh: tas">
    </div>
    <div class="field">
        <label class="label" for="urut">Urutkan</label>
        <select class="input" id="urut" name="urut">
            @foreach ($sorts as $key => $label)
                <option value="{{ $key }}" @selected(request('urut', 'urutan') === $key)>{{ $label }}</option>
            @endforeach
        </select>
    </div>
    <button class="btn" type="submit">Terapkan</button>
</form>

@if ($categories->isEmpty())
    <p class="well text-muted">Tidak ada kategori yang cocok.</p>
@else
    <div class="table-wrap">
        <table class="table restack">
            <thead>
                <tr><th class="text-right">Urutan</th><th>Kategori</th><th>Contoh isi</th><th class="text-right">Layanan</th><th>Tampil</th><th><span class="sr-only">Aksi</span></th></tr>
            </thead>
            <tbody>
                @foreach ($categories as $category)
                    <tr>
                        <td data-l="Urutan" class="num md:text-right">{{ $category->sort_order }}</td>
                        <td data-l="Kategori" class="font-bold">{{ $category->name }}<span class="sub font-normal">?kategori={{ $category->slug }}</span></td>
                        <td data-l="Contoh isi" class="wide">{{ $category->description }}</td>
                        <td data-l="Layanan" class="num md:text-right">{{ $category->services_count }}</td>
                        <td data-l="Tampil"><span class="badge {{ $category->is_active ? 'badge-ok' : 'badge-muted' }}">{{ $category->is_active ? 'Aktif' : 'Nonaktif' }}</span></td>
                        <td class="wide">
                            <div class="flex items-center gap-4">
                                <a class="btn-text text-sm" href="{{ route('admin.categories.edit', $category) }}">Ubah</a>
                                @include('partials.delete-button', ['action' => route('admin.categories.destroy', $category), 'name' => $category->name])
                            </div>
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
    {{ $categories->links() }}
@endif
@endsection
