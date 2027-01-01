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
@if($order->visit_at)
<p class="well mb-4">Kunjungan {{ $order->visit_at->format('d/m/Y H:i') }} WIB · {{ $order->visit_address }}</p>
@endif
@foreach(DB::table('refunds')->where('order_id',$order->id)->get() as $refund)
<p class="well mb-4">Pengembalian dana @rupiah($refund->amount) · {{ $refund->status }}</p>
@endforeach
@if (! empty($paymentSuccessBanner) && ! session('success'))
    <p class="flash flash-ok" role="status">Pembayaran berhasil diterima! Status pesanan otomatis diperbarui menjadi Lunas.</p>
@endif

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
                <div class="flex justify-between gap-3"><dt class="text-muted">Metode</dt><dd class="text-right font-bold">{{ $order->paymentMethodLabel() }}</dd></div>
                @if ($order->paid_at)<div class="flex justify-between gap-3"><dt class="text-muted">Dibayar</dt><dd class="text-right font-bold">{{ $order->paid_at->translatedFormat('j F Y, H.i') }}</dd></div>@endif
                <div class="flex justify-between gap-3"><dt class="text-muted">Perkiraan selesai</dt><dd class="text-right font-bold">{{ $order->estimated_done?->translatedFormat('j F Y') ?? 'Menunggu toko' }}</dd></div>
                <div class="flex justify-between gap-3"><dt class="text-muted">Kecepatan</dt><dd class="font-bold">{{ $order->is_express ? 'Express' : 'Reguler' }}</dd></div>
                @if ($order->on_site)<div class="flex justify-between gap-3"><dt class="text-muted">Layanan</dt><dd class="font-bold">Home Service</dd></div>@endif
            </dl>
            <div class="mt-4">
                @if ($order->payment_status === 'lunas' && $order->status !== 'dibatalkan')
                    <a class="btn w-full" href="{{ $order->link('invoice') }}">Unduh invoice PDF</a>
                @elseif ($order->status === 'menunggu_konfirmasi' && !$order->needs_quote)
                    <p class="text-sm">Tunggu konfirmasi toko. Tombol bayar akan muncul setelah pesanan dan harga dikonfirmasi.</p>
                @elseif ($order->canPay())
                    <a class="btn w-full" href="{{ $order->link('pay') }}">Bayar sekarang</a>
                @elseif ($order->needs_quote && $order->status !== 'dibatalkan')
                    <p class="text-sm text-muted">Menunggu harga final dari toko. Kamu bisa membayar setelah toko mengonfirmasi pesanan dan harga.</p>
                @elseif ($order->payment_status === 'menunggu_verifikasi')
                    <p class="text-sm text-muted">Pembayaran sedang diperiksa toko.</p>
                @endif
            </div>
        </section>

        <section class="well" aria-labelledby="contact">
            <h2 id="contact" class="card-title">Konfirmasi dikirim ke</h2>
            <dl class="grid gap-3 text-sm">
                <div><dt class="text-muted">Email</dt><dd class="font-bold break-all">{{ $order->email ?? 'Tidak diisi' }}</dd></div>
                <div><dt class="text-muted">WhatsApp</dt><dd class="font-bold">+{{ $order->whatsapp }}</dd></div>
                <div>
                    <dt class="text-muted">{{ $order->on_site ? 'Cabang penanganan' : 'Antar ke' }}</dt>
                    <dd class="font-bold">{{ $order->branchName() }}</dd>
                    <dd class="mt-1 text-xs text-muted">{{ $order->branchAddress() }}</dd>
                    @if ($order->branchMapsUrl())
                        <dd class="mt-1"><a class="text-xs font-bold underline decoration-peony-deep decoration-2 underline-offset-4" href="{{ $order->branchMapsUrl() }}" target="_blank" rel="noopener noreferrer">Buka di Google Maps</a></dd>
                    @endif
                </div>
            </dl>
            <div class="mt-4 grid gap-2">
                <a class="btn-quiet" href="{{ $adminWaLink }}" target="_blank" rel="noopener noreferrer">Chat toko di WhatsApp</a>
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

@if(session('clear_booking'))
@push('scripts')
<script>
  try { sessionStorage.removeItem('msb_booking_draft_v1'); } catch {}
</script>
@endpush
@endif
