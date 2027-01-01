@extends('layouts.app')

@section('title', 'Bayar ' . $order->code)
@section('heading', 'Pembayaran')
@section('subheading', 'Booking ' . $order->code)

@section('content')
<ol class="steps mb-10"><li class="done">Pilih barang</li><li class="done">Treatment</li><li class="done">Tambahan</li><li class="done">Ringkasan</li><li class="now">Pembayaran</li></ol>

@if (! empty($paymentFailedBanner))
    <p class="flash flash-stop" role="alert">Pembayaran sebelumnya belum selesai atau kedaluwarsa. Kamu bisa mencoba membayar lagi di bawah ini.</p>
@endif

<div class="grid items-start gap-6 lg:grid-cols-[minmax(0,5fr)_minmax(0,7fr)]">
    <section class="card text-center" aria-labelledby="pay-title">
        <h2 id="pay-title" class="font-sans text-sm font-bold text-muted">Total yang dibayar</h2>
        <p class="num pay-total mt-1">@rupiah($order->total)</p>

        <p class="mt-4 text-sm text-ink-2">
            Bayar online melalui <strong>Xendit</strong> (QRIS, Virtual Account BCA/BNI/BRI/Mandiri, OVO, DANA, ShopeePay). Status pesanan otomatis berubah menjadi <strong>Lunas</strong> tanpa perlu upload bukti bayar.
        </p>

        @if ($xenditConfigured)
            <form method="POST" action="{{ $order->link('pay-xendit') }}" class="mt-6">
                @csrf
                <button class="btn w-full" type="submit">Bayar sekarang via Xendit</button>
            </form>
        @else
            <p class="note mt-6 text-left">Pembayaran online Xendit belum diaktifkan di server ini. Kamu bisa memilih bayar langsung di toko.</p>
        @endif

        <ol class="mt-6 grid list-decimal gap-1 pl-5 text-left text-sm text-ink-2">
            <li>Klik tombol <strong>Bayar sekarang via Xendit</strong> untuk membuka tagihan resmi.</li>
            <li>Pilih QRIS, Virtual Account, atau e-wallet lalu selesaikan pembayaran.</li>
            <li>Status pesanan otomatis diperbarui menjadi <strong>Lunas</strong>.</li>
        </ol>

        <div class="mt-6 border-t border-rule pt-4">
            <p class="text-xs text-muted">Ingin bayar langsung saat antar barang?</p>
            <p class="mt-2"><a class="btn-quiet w-full" href="{{ $order->link('show') }}">Bayar nanti di toko</a></p>
        </div>
    </section>

    <div class="grid gap-6">
        <div class="card">
            <h2 class="card-title">Rincian</h2>
            @include('partials.order-items', ['order' => $order])
            @if ($order->admin_note)
                <p class="note mt-4">{{ $order->admin_note }}</p>
            @endif
        </div>

        <section class="well" aria-labelledby="pay-branch">
            <h2 id="pay-branch" class="card-title">{{ $order->on_site ? 'Cabang penanganan' : 'Antar barang ke' }}</h2>
            <p class="text-sm font-bold">{{ $order->branchName() }}</p>
            <p class="mt-1 text-sm text-muted">{{ $order->branchAddress() }}</p>
            @if ($order->branchMapsUrl())
                <p class="mt-2"><a class="text-sm font-bold underline decoration-peony-deep decoration-2 underline-offset-4" href="{{ $order->branchMapsUrl() }}" target="_blank" rel="noopener noreferrer">Buka lokasi di Google Maps</a></p>
            @endif
        </section>
    </div>
</div>
@endsection
