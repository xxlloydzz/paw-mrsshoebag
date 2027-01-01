@extends('layouts.auth')

@section('title', 'Masuk')
@section('heading', 'Masuk')
@section('subheading', 'Untuk customer, staf, dan admin toko.')

@section('content')
<form method="POST" action="{{ route('login') }}" class="grid gap-4" novalidate>
    @csrf
    <div class="field">
        <label class="label" for="email">Email</label>
        <input class="input" id="email" name="email" type="email" maxlength="150" autocomplete="email" value="{{ old('email') }}" required autofocus @error('email') aria-invalid="true" aria-describedby="email-error" @enderror>
        @error('email')<span class="error" id="email-error">{{ $message }}</span>@enderror
    </div>
    <div class="field">
        <label class="label" for="password">Password</label>
        <input class="input" id="password" name="password" type="password" maxlength="255" autocomplete="current-password" required @error('password') aria-invalid="true" @enderror>
        @error('password')<span class="error">{{ $message }}</span>@enderror
    </div>
    <label class="check"><input type="checkbox" name="remember" value="1"> Ingat saya</label>
    <button class="btn w-full" type="submit">Masuk</button>
    <a class="btn-text" href="{{ route('password.request') }}">Lupa password?</a>
</form>
@endsection

@section('alt')
    Belum punya akun? <a class="font-bold underline underline-offset-4" href="{{ route('register') }}">Daftar sebagai customer</a>
@endsection
