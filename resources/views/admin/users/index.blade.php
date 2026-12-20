@extends('layouts.panel')

@section('title', 'Akun admin & staf')
@section('heading', 'Akun admin & staf')
@section('subheading', 'Staf hanya bisa membuka dashboard dan pesanan. Admin bisa membuka semua menu.')
@section('actions')
    <a class="btn" href="{{ route('admin.users.create') }}">Tambah akun</a>
@endsection

@section('content')
<form method="GET" class="card mb-6 grid gap-4 sm:grid-cols-[minmax(0,2fr)_minmax(0,1fr)_minmax(0,1fr)_auto] sm:items-end">
    <div class="field">
        <label class="label" for="q">Cari nama atau email</label>
        <input class="input" id="q" name="q" type="search" value="{{ request('q') }}">
    </div>
    <div class="field">
        <label class="label" for="peran">Peran</label>
        <select class="input" id="peran" name="peran">
            <option value="">Semua</option>
            <option value="admin" @selected(request('peran') === 'admin')>Admin</option>
            <option value="staf" @selected(request('peran') === 'staf')>Staf</option>
        </select>
    </div>
    <div class="field">
        <label class="label" for="urut">Urutkan</label>
        <select class="input" id="urut" name="urut">
            @foreach ($sorts as $key => $label)
                <option value="{{ $key }}" @selected(request('urut', 'nama') === $key)>{{ $label }}</option>
            @endforeach
        </select>
    </div>
    <button class="btn" type="submit">Terapkan</button>
</form>

@if ($users->isEmpty())
    <p class="well text-muted">Tidak ada akun yang cocok.</p>
@else
    <div class="table-wrap">
        <table class="table restack">
            <thead>
                <tr><th>Nama</th><th>Email</th><th>WhatsApp</th><th>Peran</th><th><span class="sr-only">Aksi</span></th></tr>
            </thead>
            <tbody>
                @foreach ($users as $user)
                    <tr>
                        <td data-l="Nama" class="wide font-bold">{{ $user->name }}@if ($user->is(auth()->user()))<span class="sub font-normal">Akunmu</span>@endif</td>
                        <td data-l="Email" class="break-all">{{ $user->email }}</td>
                        <td data-l="WhatsApp" class="num">{{ $user->phone ? '+' . $user->phone : 'Belum diisi' }}</td>
                        <td data-l="Peran"><span class="badge {{ $user->isOwner() ? 'badge-info' : 'badge-muted' }}">{{ $user->roleLabel() }}</span></td>
                        <td class="wide">
                            <div class="flex items-center gap-4">
                                <a class="btn-text text-sm" href="{{ route('admin.users.edit', $user) }}">Ubah</a>
                                @unless ($user->is(auth()->user()))
                                    @include('partials.delete-button', ['action' => route('admin.users.destroy', $user), 'name' => $user->name])
                                @endunless
                            </div>
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
    {{ $users->links() }}
@endif
@endsection
