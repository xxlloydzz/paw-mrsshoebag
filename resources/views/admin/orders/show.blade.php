@extends('layouts.panel')

@section('title', $order->code)
@section('back')
    <a class="btn-text" href="{{ route('admin.orders.index') }}">Semua pesanan</a>
@endsection
@section('heading', 'Pesanan ' . $order->code)
@section('subheading', 'Masuk ' . $order->created_at->translatedFormat('j F Y, H.i') . ($order->creator ? ', diinput ' . $order->creator->name : ($order->user_id ? ', dari akun customer' : ', booking tanpa akun')))
@section('actions')
    @include('partials.status-badge', ['order' => $order])
    @include('partials.payment-badge', ['order' => $order])
@endsection

@section('content')
<div class="grid items-start gap-6 xl:grid-cols-[minmax(0,8fr)_minmax(0,4fr)]">
    <div class="grid gap-6">
        @if ($order->status === 'menunggu_konfirmasi')
            <section class="card border-ink bg-champagne" aria-labelledby="confirm-title">
                <h2 id="confirm-title" class="card-title">Konfirmasi booking ini</h2>
                <p class="text-sm">Status jadi Dikonfirmasi dan email terkirim ke customer, lalu kirim WhatsApp dari tombol yang muncul.</p>
                <form method="POST" action="{{ route('admin.orders.confirm', $order) }}" class="mt-4">
                    @csrf
                    <button class="btn bg-paper" type="submit">Konfirmasi booking</button>
                </form>
            </section>
        @endif

        <section class="card" aria-labelledby="prog">
            <h2 id="prog" class="card-title">Progres</h2>
            @include('partials.order-timeline', ['order' => $order])
        </section>

        <section class="card" aria-labelledby="it">
            <h2 id="it" class="card-title">Barang</h2>
            @include('partials.order-items', ['order' => $order])
            @if ($order->notes)
                <p class="note mt-4">Catatan customer: {{ $order->notes }}</p>
            @endif
        </section>

        @if ($order->stockMovements->isNotEmpty())
            <section class="card" aria-labelledby="mat">
                <h2 id="mat" class="card-title">Bahan yang dipakai</h2>
                <ul class="grid gap-2 text-sm">
                    @foreach ($order->stockMovements as $move)
                        <li class="flex justify-between gap-3"><span>{{ $move->material->name }}@if ($move->type === 'batal') <span class="text-muted">(dikembalikan)</span>@endif</span><span class="num font-bold whitespace-nowrap">{{ $move->amountLabel() }}</span></li>
                    @endforeach
                </ul>
            </section>
        @endif

        <section class="card" aria-labelledby="upd">
            <h2 id="upd" class="card-title">Perbarui pesanan</h2>
            <form method="POST" action="{{ route('admin.orders.update', $order) }}" class="grid gap-4" novalidate>
                @csrf @method('PUT')
                <div class="grid gap-4 sm:grid-cols-3">
                    <div class="field">
                        <label class="label" for="st">Status</label>
                        <select class="input" id="st" name="status" @error('status') aria-invalid="true" @enderror>
                            @foreach ($statuses as $key => $label)
                                <option value="{{ $key }}" @selected(old('status', $order->status) === $key)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="field">
                        <label class="label" for="ps">Pembayaran</label>
                        <select class="input" id="ps" name="payment_status">
                            @foreach ($paymentStatuses as $key => $label)
                                <option value="{{ $key }}" @selected(old('payment_status', $order->payment_status) === $key)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="field">
                        <label class="label" for="est">Perkiraan selesai</label>
                        <input class="input" id="est" name="estimated_done" type="date" value="{{ old('estimated_done', $order->estimated_done?->format('Y-m-d')) }}" @error('estimated_done') aria-invalid="true" @enderror>
                        @error('estimated_done')<span class="error">{{ $message }}</span>@enderror
                    </div>
                </div>
                <div class="grid gap-4 sm:grid-cols-3">
                    <div class="field">
                        <label class="label" for="tot">Total final (Rp)</label>
                        <input class="input num" id="tot" name="total" type="number" inputmode="numeric" min="0" step="1000" value="{{ old('total', $order->total) }}" @error('total') aria-invalid="true" @enderror>
                        @error('total')<span class="error">{{ $message }}</span>@else<span class="help">{{ $order->needs_quote ? 'Masih perkiraan. Isi harga final.' : 'Ubah bila harganya berubah.' }}</span>@enderror
                    </div>
                    <div class="field sm:col-span-2">
                        <label class="label" for="an">Catatan untuk customer</label>
                        <input class="input" id="an" name="admin_note" value="{{ old('admin_note', $order->admin_note) }}" placeholder="Contoh: sol agak lepas, sudah kami lem ulang">
                    </div>
                </div>
                @if ($order->needs_quote)
                    <label class="check"><input type="checkbox" name="price_final" value="1" @checked(old('price_final'))> Harga sudah final, customer boleh membayar</label>
                @endif
                <label class="check"><input type="checkbox" name="notify" value="1" checked> Kirim email dan WhatsApp bila status berubah atau harga sudah final</label>
                <p><button class="btn" type="submit">Simpan perubahan</button></p>
            </form>
        </section>
    </div>

    <aside class="grid gap-6">
        <section class="well" aria-labelledby="pq">
            <div class="mb-4 flex flex-wrap items-center justify-between gap-2">
                <h2 id="pq" class="text-2xl">Bukti bayar QRIS</h2>
                @include('partials.payment-badge', ['order' => $order])
            </div>
            @if ($order->payment_proof)
                <a href="{{ asset('storage/' . $order->payment_proof) }}" target="_blank" rel="noopener">
                    <img class="max-h-96 w-full rounded-control border-2 border-ink bg-paper object-contain" src="{{ asset('storage/' . $order->payment_proof) }}" alt="Bukti bayar dari {{ $order->customer_name }}" width="600" height="800">
                </a>
            @else
                <p class="text-sm text-muted">Belum ada bukti bayar.</p>
            @endif
            @if ($order->paid_at)
                <p class="mt-3 text-sm text-muted">Lunas {{ $order->paid_at->translatedFormat('j F Y, H.i') }}</p>
            @endif
            @if ($order->payment_status === 'menunggu_verifikasi')
                <div class="mt-4 grid grid-cols-2 gap-3">
                    <form method="POST" action="{{ route('admin.orders.verify-payment', $order) }}">
                        @csrf <input type="hidden" name="action" value="terima">
                        <button class="btn w-full" type="submit">Terima</button>
                    </form>
                    <form method="POST" action="{{ route('admin.orders.verify-payment', $order) }}">
                        @csrf <input type="hidden" name="action" value="tolak">
                        <button class="btn-quiet btn-danger w-full" type="submit">Tolak</button>
                    </form>
                </div>
            @endif
        </section>

        <section class="well" aria-labelledby="cu">
            <h2 id="cu" class="card-title">Customer</h2>
            <dl class="grid gap-3 text-sm">
                <div><dt class="text-muted">Nama</dt><dd class="font-bold">{{ $order->customer_name }}</dd></div>
                <div><dt class="text-muted">Email</dt><dd class="font-bold break-all">{{ $order->email ?? 'Tidak diisi' }}</dd></div>
                <div><dt class="text-muted">WhatsApp</dt><dd class="font-bold">+{{ $order->whatsapp }}</dd></div>
                @if ($order->is_express)<div><dt class="text-muted">Layanan</dt><dd class="font-bold">Express</dd></div>@endif
                @if ($order->on_site)<div><dt class="text-muted">Pengerjaan</dt><dd class="font-bold">Di tempat</dd></div>@endif
            </dl>
            <div class="mt-4 grid gap-2">
                <a class="btn-quiet" href="{{ $waLink }}" target="_blank" rel="noopener">Kirim konfirmasi WhatsApp</a>
                @if ($order->email)
                    <form method="POST" action="{{ route('admin.orders.notify', $order) }}">
                        @csrf
                        <button class="btn-text" type="submit">Kirim ulang email</button>
                    </form>
                @endif
            </div>
        </section>
    </aside>
</div>
@endsection
