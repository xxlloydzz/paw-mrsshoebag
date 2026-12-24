@extends('layouts.app')

@section('title', $order->code)
@section('back')
    @auth
        <a class="btn-text" href="{{ route('customer.dashboard') }}">Semua pesanan</a>
    @else
        <span class="text-muted">Simpan link halaman ini untuk cek pesananmu nanti.</span>
    @endauth
@endsection
@section('heading', 'Pesanan ' . $order->code)
@section('subheading', 'Dibuat ' . $order->created_at->translatedFormat('j F Y, H.i'))
@section('actions')
    @include('partials.status-badge', ['order' => $order])
@endsection

@section('content')
<div class="grid items-start gap-6 lg:grid-cols-[minmax(0,8fr)_minmax(0,4fr)]">
    <div class="grid gap-6">
        <section class="card" aria-labelledby="prog">
            <h2 id="prog" class="card-title">Progres</h2>
            @include('partials.order-timeline', ['order' => $order])
            @if ($order->admin_note)
                <p class="note mt-4">{{ $order->admin_note }}</p>
            @endif
        </section>
        <section class="card" aria-labelledby="items">
            <h2 id="items" class="card-title">Rincian barang</h2>
            @include('partials.order-items', ['order' => $order])
            @if ($order->notes)
                <p class="mt-4 text-sm text-muted">Catatanmu: {{ $order->notes }}</p>
            @endif
        </section>
    </div>

    <aside class="grid gap-6">
        <section class="well" aria-labelledby="pay">
            <h2 id="pay" class="card-title">Pembayaran</h2>
            <dl class="grid gap-3 text-sm">
                <div class="flex justify-between gap-3"><dt class="text-muted">Status</dt><dd>@include('partials.payment-badge', ['order' => $order])</dd></div>
                <div class="flex justify-between gap-3"><dt class="text-muted">Metode</dt><dd class="font-bold">QRIS</dd></div>
                <div class="flex justify-between gap-3"><dt class="text-muted">Perkiraan selesai</dt><dd class="text-right font-bold">{{ $order->estimated_done?->translatedFormat('j F Y') ?? 'Menunggu toko' }}</dd></div>
                @if ($order->is_express)<div class="flex justify-between gap-3"><dt class="text-muted">Layanan</dt><dd class="font-bold">Express</dd></div>@endif
            </dl>
            <div class="mt-4">
                @if ($order->canPay())
                    <a class="btn w-full" href="{{ $order->link('pay') }}">Bayar dengan QRIS</a>
                @elseif ($order->needs_quote && $order->status !== 'dibatalkan')
                    <p class="text-sm text-muted">Menunggu harga final dari toko. Kamu bisa membayar setelah harganya pasti.</p>
                @elseif ($order->payment_status === 'menunggu_verifikasi')
                    <p class="text-sm text-muted">Bukti bayar sedang diperiksa toko.</p>
                @endif
            </div>
        </section>

        <section class="well" aria-labelledby="contact">
            <h2 id="contact" class="card-title">Konfirmasi dikirim ke</h2>
            <dl class="grid gap-3 text-sm">
                <div><dt class="text-muted">Email</dt><dd class="font-bold break-all">{{ $order->email ?? 'Tidak diisi' }}</dd></div>
                <div><dt class="text-muted">WhatsApp</dt><dd class="font-bold">+{{ $order->whatsapp }}</dd></div>
                <div><dt class="text-muted">Antar ke</dt><dd class="font-bold">{{ config('laundry.store_name') }}</dd></div>
            </dl>
            <div class="mt-4 grid gap-2">
                <a class="btn-quiet" href="{{ $adminWaLink }}" target="_blank" rel="noopener">Chat toko di WhatsApp</a>
                @if ($order->canBeCancelled() && $order->payment_status === 'belum_bayar')
                    <form method="POST" action="{{ $order->link('cancel') }}" onsubmit="return confirm('Batalkan booking ini?')">
                        @csrf @method('PATCH')
                        <button class="btn-text btn-danger" type="submit">Batalkan booking</button>
                    </form>
                @endif
            </div>
        </section>
    </aside>
</div>
@endsection
