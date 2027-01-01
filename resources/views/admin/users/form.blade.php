@extends('layouts.panel')

@section('title', $user->exists ? 'Ubah akun' : 'Tambah akun')
@section('back')
    <a class="btn-text" href="{{ route('admin.users.index') }}">Semua akun</a>
@endsection
@section('heading', $user->exists ? 'Ubah akun ' . $user->name : 'Tambah akun')

@section('content')
<form method="POST" action="{{ $user->exists ? route('admin.users.update', $user) : route('admin.users.store') }}" class="card grid max-w-2xl gap-4" novalidate>
    @csrf
    @if ($user->exists) @method('PUT') @endif

    @foreach ([['name', 'Nama', 'text', 'name', true, 100], ['email', 'Email', 'email', 'email', true, 150], ['phone', 'Nomor WhatsApp', 'tel', 'tel', false, 20]] as [$name, $label, $type, $auto, $required, $max])
        <div class="field">
            <label class="label" for="{{ $name }}">{{ $label }}</label>
            <input class="input" id="{{ $name }}" name="{{ $name }}" type="{{ $type }}" maxlength="{{ $max }}" autocomplete="{{ $auto }}" value="{{ old($name, $user->$name) }}" @if ($required) required @endif @if ($name === 'phone') pattern="[0-9+\-\s\(\)]{9,20}" title="Nomor WhatsApp valid, contoh: 081234567890" @endif @error($name) aria-invalid="true" @enderror>
            @error($name)<span class="error">{{ $message }}</span>@enderror
        </div>
    @endforeach

    <fieldset class="field">
        <legend class="label mb-1.5">Peran</legend>
        <div class="grid gap-3 sm:grid-cols-2">
            @foreach (['staf' => 'Dashboard dan pesanan saja', 'admin' => 'Semua menu, termasuk laporan dan akun'] as $role => $desc)
                <label class="option grid-cols-[auto_minmax(0,1fr)]">
                    <input type="radio" name="role" value="{{ $role }}" @checked(old('role', $user->role) === $role)>
                    <span><span class="block font-bold">{{ \App\Models\User::ROLES[$role] }}</span><span class="block text-sm text-muted">{{ $desc }}</span></span>
                </label>
            @endforeach
        </div>
        @error('role')<span class="error">{{ $message }}</span>@enderror
    </fieldset>
    @include('partials.branch-picker',['branch'=>old('branch',$user->branch ?? 'minangkabau'),'caption'=>'Cabang kerja untuk peran staf'])

    <div class="grid gap-4 sm:grid-cols-2">
        <div class="field">
            <label class="label" for="password">{{ $user->exists ? 'Password baru' : 'Password' }}</label>
            <input class="input" id="password" name="password" type="password" minlength="8" maxlength="72" autocomplete="new-password" @unless ($user->exists) required @endunless @error('password') aria-invalid="true" @enderror>
            @error('password')<span class="error">{{ $message }}</span>@else<span class="help">{{ $user->exists ? 'Minimal 8 karakter. Kosongkan kalau tidak diganti.' : 'Minimal 8 karakter.' }}</span>@enderror
        </div>
        <div class="field">
            <label class="label" for="password_confirmation">Ulangi password</label>
            <input class="input" id="password_confirmation" name="password_confirmation" type="password" minlength="8" maxlength="72" autocomplete="new-password">
        </div>
    </div>

    <div class="flex flex-wrap gap-4">
        <button class="btn" type="submit">{{ $user->exists ? 'Simpan perubahan' : 'Buat akun' }}</button>
        <a class="btn-quiet" href="{{ route('admin.users.index') }}">Batal</a>
    </div>
</form>
@endsection
