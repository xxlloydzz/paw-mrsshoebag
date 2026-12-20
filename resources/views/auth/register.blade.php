@extends('layouts.auth')

@section('title', 'Daftar')
@section('heading', 'Daftar')
@section('subheading', 'Akun customer untuk menyimpan riwayat booking.')

@section('content')
<form method="POST" action="{{ route('register') }}" class="grid gap-4" novalidate>
    @csrf
    @foreach ([['name', 'Nama', 'text', 'name'], ['email', 'Email', 'email', 'email'], ['phone', 'Nomor WhatsApp', 'tel', 'tel']] as [$name, $label, $type, $auto])
        <div class="field">
            <label class="label" for="{{ $name }}">{{ $label }}</label>
            <input class="input" id="{{ $name }}" name="{{ $name }}" type="{{ $type }}" autocomplete="{{ $auto }}" value="{{ old($name) }}" required @if ($name === 'phone') placeholder="081234567890" @endif @error($name) aria-invalid="true" @enderror>
            @error($name)<span class="error">{{ $message }}</span>@enderror
        </div>
    @endforeach
    <div class="field">
        <label class="label" for="password">Password</label>
        <input class="input" id="password" name="password" type="password" autocomplete="new-password" required @error('password') aria-invalid="true" @enderror>
        @error('password')<span class="error">{{ $message }}</span>@else<span class="help">Minimal 6 karakter.</span>@enderror
    </div>
    <div class="field">
        <label class="label" for="password_confirmation">Ulangi password</label>
        <input class="input" id="password_confirmation" name="password_confirmation" type="password" autocomplete="new-password" required>
    </div>
    <button class="btn w-full" type="submit">Buat akun</button>
</form>
@endsection

@section('alt')
    Sudah punya akun? <a class="font-bold underline underline-offset-4" href="{{ route('login') }}">Masuk</a>
@endsection
