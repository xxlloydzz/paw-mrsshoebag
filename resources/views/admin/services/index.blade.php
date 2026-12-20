@extends('layouts.panel')

@section('title', 'Layanan & harga')
@section('heading', 'Layanan & harga')
@section('subheading', 'Daftar treatment yang tampil di halaman booking.')
@section('actions')
    <a class="btn" href="{{ route('admin.services.create') }}">Tambah layanan</a>
@endsection

@section('content')
<form method="GET" class="card mb-6 grid gap-4 sm:grid-cols-2 lg:grid-cols-[minmax(0,2fr)_repeat(4,minmax(0,1fr))_auto] lg:items-end">
    <div class="field">
        <label class="label" for="q">Cari nama layanan</label>
        <input class="input" id="q" name="q" type="search" value="{{ request('q') }}" placeholder="Contoh: suede">
    </div>
    <div class="field">
        <label class="label" for="kategori">Kategori</label>
        <select class="input" id="kategori" name="kategori">
            <option value="">Semua</option>
            @foreach ($categories as $category)
                <option value="{{ $category->id }}" @selected((string) request('kategori') === (string) $category->id)>{{ $category->name }}</option>
            @endforeach
        </select>
    </div>
    <div class="field">
        <label class="label" for="jenis">Jenis</label>
        <select class="input" id="jenis" name="jenis">
            <option value="">Semua</option>
            <option value="utama" @selected(request('jenis') === 'utama')>Treatment utama</option>
            <option value="tambahan" @selected(request('jenis') === 'tambahan')>Treatment tambahan</option>
        </select>
    </div>
    <div class="field">
        <label class="label" for="status">Tampil</label>
        <select class="input" id="status" name="status">
            <option value="">Semua</option>
            <option value="aktif" @selected(request('status') === 'aktif')>Aktif</option>
            <option value="nonaktif" @selected(request('status') === 'nonaktif')>Nonaktif</option>
        </select>
    </div>
    <div class="field">
        <label class="label" for="urut">Urutkan</label>
        <select class="input" id="urut" name="urut">
            @foreach ($sorts as $key => $label)
                <option value="{{ $key }}" @selected(request('urut', 'kategori') === $key)>{{ $label }}</option>
            @endforeach
        </select>
    </div>
    <div class="flex gap-3">
        <button class="btn" type="submit">Terapkan</button>
        @if (request()->hasAny(['q', 'kategori', 'jenis', 'status', 'urut']))
            <a class="btn-text" href="{{ route('admin.services.index') }}">Reset</a>
        @endif
    </div>
</form>

<p class="mb-3 text-sm text-muted">{{ $services->total() }} layanan ditemukan.</p>
@if ($services->isEmpty())
    <p class="well text-muted">Tidak ada layanan yang cocok.</p>
@else
    <div class="table-wrap">
        <table class="table restack">
            <thead>
                <tr><th>Layanan</th><th>Kategori</th><th>Jenis</th><th class="text-right">Harga</th><th class="text-right">Lama</th><th>Tampil</th><th><span class="sr-only">Aksi</span></th></tr>
            </thead>
            <tbody>
                @foreach ($services as $service)
                    <tr>
                        <td data-l="Layanan" class="wide font-bold">{{ $service->name }}@if ($service->description)<span class="sub font-normal">{{ $service->description }}</span>@endif</td>
                        <td data-l="Kategori">{{ $service->category->name }}</td>
                        <td data-l="Jenis">{{ $service->is_addon ? 'Tambahan' : 'Utama' }}</td>
                        <td data-l="Harga" class="num md:text-right">{{ $service->priceLabel() }}</td>
                        <td data-l="Lama" class="num md:text-right">{{ $service->duration_days }} hari</td>
                        <td data-l="Tampil"><span class="badge {{ $service->is_active ? 'badge-ok' : 'badge-muted' }}">{{ $service->is_active ? 'Aktif' : 'Nonaktif' }}</span></td>
                        <td class="wide">
                            <div class="flex items-center gap-4">
                                <a class="btn-text text-sm" href="{{ route('admin.services.edit', $service) }}">Ubah</a>
                                @include('partials.delete-button', ['action' => route('admin.services.destroy', $service), 'name' => $service->name])
                            </div>
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
    {{ $services->links() }}
@endif
@endsection
