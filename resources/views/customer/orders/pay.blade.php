@extends('layouts.app')

@section('title', 'Bayar ' . $order->code)
@section('heading', 'Pembayaran QRIS')
@section('subheading', 'Booking ' . $order->code)

@section('content')
<ol class="steps mb-10"><li class="done">Pilih barang</li><li class="done">Treatment</li><li class="done">Tambahan</li><li class="done">Ringkasan</li><li class="now">Bayar QRIS</li></ol>

<div class="grid items-start gap-6 lg:grid-cols-[minmax(0,5fr)_minmax(0,7fr)]">
    <section class="card text-center" aria-labelledby="pay-title">
        <h2 id="pay-title" class="font-sans text-sm font-bold text-muted">Total yang dibayar</h2>
        <p class="num mt-1 font-display text-5xl">@rupiah($order->total)</p>
        <div class="relative mx-auto mt-6 grid aspect-square w-full max-w-72 place-items-center overflow-hidden rounded-control bg-paper-2 p-4">
            @if (file_exists(public_path(config('laundry.qris_image'))))
                <img class="absolute inset-0 size-full object-contain" src="{{ asset(config('laundry.qris_image')) }}" alt="QRIS {{ config('laundry.qris_merchant') }}" width="560" height="560">
            @else
                <span class="text-sm text-muted">Simpan gambar QRIS toko di public/{{ config('laundry.qris_image') }}</span>
            @endif
        </div>
        <p class="mt-3 font-bold">{{ config('laundry.qris_merchant') }}</p>
        <ol class="mt-6 grid list-decimal gap-1 pl-5 text-left text-sm text-ink-2">
            <li>Buka e-wallet atau m-banking yang mendukung QRIS.</li>
            <li>Scan kode di atas dan masukkan nominal yang sama.</li>
            <li>Simpan screenshot bukti bayar, lalu kirim lewat formulir upload bukti bayar.</li>
        </ol>
    </section>

    <div class="grid gap-6">
        <form class="card" method="POST" action="{{ $order->link('upload-proof') }}" enctype="multipart/form-data">
            @csrf
            <h2 class="card-title">Upload bukti bayar</h2>
            <p class="text-sm text-muted">Toko memeriksa bukti bayar, lalu konfirmasi dikirim ke email dan WhatsApp.</p>
            <div class="field mt-4">
                <label class="label" for="proof">Screenshot bukti bayar</label>
                <input class="input" id="proof" name="payment_proof" type="file" accept="image/*" required @error('payment_proof') aria-invalid="true" @enderror>
                @error('payment_proof')<span class="error">{{ $message }}</span>@else<span class="help">JPG atau PNG, maksimal {{ config('laundry.proof_max_mb') }} MB.</span>@enderror
            </div>
            <p class="mt-4"><button class="btn" type="submit">Kirim bukti bayar</button></p>
        </form>

        <div class="card">
            <h2 class="card-title">Rincian</h2>
            @include('partials.order-items', ['order' => $order])
            @if ($order->admin_note)
                <p class="note mt-4">{{ $order->admin_note }}</p>
            @endif
        </div>
        <p><a class="btn-text" href="{{ $order->link('show') }}">Bayar nanti di toko</a></p>
    </div>
</div>
@endsection

@push('scripts')
<script>
{
  // File yang terlalu besar ditahan di sini, sebelum customer menunggu upload. Server tetap memeriksa ulang.
  const MAX_MB = {{ config('laundry.proof_max_mb') }};
  const proof = document.getElementById('proof');
  proof.addEventListener('change', () => {
    const tooBig = proof.files[0] && proof.files[0].size > MAX_MB * 1024 * 1024;
    proof.setCustomValidity(tooBig ? `Ukuran gambar maksimal ${MAX_MB} MB.` : '');
    proof.reportValidity();
  });
}
</script>
@endpush
