@extends('layouts.app')

@section('title', 'Profil')
@section('heading', 'Profil')
@section('subheading', 'Data ini terisi otomatis saat kamu booking.')

@section('content')
<form method="POST" action="{{ route('customer.profile.update') }}" class="card grid max-w-2xl gap-4" novalidate>
    @csrf @method('PUT')
    @foreach ([['name', 'Nama', 'text', 'name', $user->name], ['email', 'Email', 'email', 'email', $user->email], ['phone', 'Nomor WhatsApp', 'tel', 'tel', $user->phone]] as [$name, $label, $type, $auto, $value])
        <div class="field">
            <label class="label" for="{{ $name }}">{{ $label }}</label>
            <input class="input" id="{{ $name }}" name="{{ $name }}" type="{{ $type }}" autocomplete="{{ $auto }}" value="{{ old($name, $value) }}" required @error($name) aria-invalid="true" @enderror>
            @error($name)<span class="error">{{ $message }}</span>@enderror
        </div>
    @endforeach
    <div class="grid gap-4 sm:grid-cols-2">
        <div class="field">
            <label class="label" for="password">Password baru</label>
            <input class="input" id="password" name="password" type="password" autocomplete="new-password" @error('password') aria-invalid="true" @enderror>
            @error('password')<span class="error">{{ $message }}</span>@else<span class="help">Kosongkan kalau tidak diganti.</span>@enderror
        </div>
        <div class="field">
            <label class="label" for="password_confirmation">Ulangi password baru</label>
            <input class="input" id="password_confirmation" name="password_confirmation" type="password" autocomplete="new-password">
        </div>
    </div>
    <p><button class="btn" type="submit">Simpan profil</button></p>
</form>
@endsection
