@extends('layouts.auth')
@section('title','Atur ulang password')
@section('heading','Atur ulang password')
@section('subheading', $token ? 'Gunakan minimal delapan karakter.' : 'Kami akan mengirim tautan ke email akunmu.')
@section('content')
<form class="grid gap-4" method="post" action="{{ route($token ? 'password.update' : 'password.email') }}">
@csrf
<label>Email<input class="input" type="email" name="email" required value="{{ old('email',request('email')) }}"></label>
@if($token)
<input type="hidden" name="token" value="{{ $token }}">
<label>Password baru<input class="input" type="password" name="password" required minlength="8" maxlength="72" autocomplete="new-password"></label>
<label>Ulangi password<input class="input" type="password" name="password_confirmation" required autocomplete="new-password"></label>
@endif
<button class="btn">{{ $token ? 'Simpan password' : 'Kirim tautan' }}</button>
</form>
@endsection
@section('alt')<a class="underline" href="{{ route('login') }}">Kembali ke halaman masuk</a>@endsection
