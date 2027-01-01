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
@if($order->visit_at)
<p class="well mb-4">Kunjungan {{ $order->visit_at->format('d/m/Y H:i') }} WIB · {{ $order->visit_address }}</p>
@endif
@foreach(DB::table('refunds')->where('order_id',$order->id)->get() as $refund)
<section class="well mb-4"><h2 class="card-title">Pengembalian dana @rupiah($refund->amount) · {{ $refund->status }}</h2>
<p>{{ $refund->reference }} · {{ $refund->proof }}</p>
@if(auth()->user()->isOwner() && $refund->status !== 'berhasil')
<form method="POST" action="{{ route('admin.refunds.update',$refund->id) }}" class="mt-4 grid gap-3" onsubmit="return confirm('Sudah memeriksa transaksi dan memastikan tidak ada refund ganda?')">
@csrf
@if($refund->payment_request_id && $refund->status === 'menunggu')
<button class="btn" name="action" value="api">Kirim refund melalui Xendit</button>
@elseif($refund->status === 'diproses' && $refund->proof)
<button class="btn" name="action" value="check">Periksa status Xendit</button>
@endif
<label class="field">Jika dana sudah dikembalikan di luar aplikasi, masukkan nomor bukti transfer atau referensi refund
<input class="input" name="proof" maxlength="150"></label>
<button class="btn-quiet" name="action" value="manual">Catat pengembalian yang sudah diterima</button>
</form>@endif
</section>
@endforeach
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

        <section class="card"><h2 class="card-title">Riwayat perubahan</h2>
            @forelse(DB::table('order_events')->where('order_id',$order->id)->latest('id')->get() as $event)
            <p class="mt-2 text-sm">{{ $event->created_at }} · {{ $event->actor }}<br>{{ str_replace('_',' ',$event->description) }}</p>
            @empty<p>Belum ada perubahan.</p>@endforelse
        </section>
        @unless(in_array($order->status,['selesai','dibatalkan']))
        <section class="card" aria-labelledby="upd">
            <h2 id="upd" class="card-title">Perbarui pesanan</h2>
            <form method="POST" onsubmit="return this.elements.status.value !== 'dibatalkan' || confirm('Batalkan pesanan secara permanen? Bila sudah lunas, dana harus dikembalikan melalui menu refund.')" action="{{ route('admin.orders.update', $order) }}" class="grid gap-4" novalidate>
                @csrf @method('PUT')
                <input type="hidden" name="expected_payment_status" value="{{ $order->payment_status }}">
                <div class="grid gap-4 sm:grid-cols-3">
                    <div class="field">
                        <label class="label" for="st">Status</label>
                        <select class="input" id="st" name="status" @error('status') aria-invalid="true" @enderror>
                            @foreach ($order->nextStatuses() as $key => $label)
                                <option value="{{ $key }}" @selected(old('status', $order->status) === $key)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="field">
                        <label class="label" for="ps">Pembayaran</label>
                        <input id="ps" class="input" readonly value="{{ $order->paymentLabel() }}">
                        <input type="hidden" name="payment_status" value="{{ $order->payment_status }}">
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
                        <input class="input num" id="tot" name="total" type="number" inputmode="numeric" min="0" max="1000000000" step="1" @readonly($order->payment_status !== 'belum_bayar' || $order->xendit_invoice_id) value="{{ old('total', $order->total) }}" @error('total') aria-invalid="true" @enderror>
                        @error('total')<span class="error">{{ $message }}</span>@else<span class="help">{{ $order->payment_status !== 'belum_bayar' || $order->xendit_invoice_id ? 'Nominal tagihan terkunci.' : ($order->needs_quote ? 'Masih perkiraan. Isi harga final.' : 'Ubah bila harganya berubah.') }}</span>@enderror
                    </div>
                    <div class="field sm:col-span-2">
                        <label class="label" for="an">Catatan untuk customer</label>
                        <input class="input" id="an" name="admin_note" maxlength="500" value="{{ old('admin_note', $order->admin_note) }}" placeholder="Contoh: sol agak lepas, sudah kami lem ulang">
                    </div>
                </div>
                @if ($order->needs_quote)
                    <label class="check"><input type="checkbox" name="price_final" value="1" @checked(old('price_final'))> Harga sudah final, customer boleh membayar</label>
                @endif
                @if($order->items_received && !$order->on_site)
                    <p class="text-sm">Barang sudah diterima di toko.</p>
                @endif
                @if($order->needsDropOff())
                    <label class="check"><input type="checkbox" name="items_received" value="1"> Barang sudah diterima di toko</label>
                @endif
                @if($order->status === 'siap_diambil' && $order->payment_status !== 'lunas')
                    <p class="note">Lunasi pembayaran sebelum menyelesaikan pesanan.</p>
                @endif
                <label class="check"><input type="checkbox" name="notify" value="1" checked> Kirim email dan WhatsApp bila status berubah atau harga sudah final</label>
                <p><button class="btn" type="submit">Simpan perubahan</button></p>
            </form>
        </section>
        @endunless
    </div>

    <aside class="grid gap-6">
        <section class="well" aria-labelledby="pq">
            <div class="mb-4 flex flex-wrap items-center justify-between gap-2">
                <h2 id="pq" class="text-2xl">Pembayaran</h2>
                @include('partials.payment-badge', ['order' => $order])
            </div>
            <dl class="grid gap-2 text-sm">
                <div class="flex justify-between gap-3"><dt class="text-muted">Metode</dt><dd class="text-right font-bold">{{ $order->paymentMethodLabel() }}</dd></div>
                <div class="flex justify-between gap-3"><dt class="text-muted">Total tagihan</dt><dd class="num text-right font-bold">@rupiah($order->total)</dd></div>
                @if ($order->xendit_invoice_id)
                    <div class="flex justify-between gap-3"><dt class="text-muted">Invoice Xendit</dt><dd class="num text-right text-xs break-all">{{ $order->xendit_invoice_id }}</dd></div>
                @endif
                @if ($order->paid_at)
                    <div class="flex justify-between gap-3"><dt class="text-muted">Lunas pada</dt><dd class="text-right font-bold">{{ $order->paid_at->translatedFormat('j F Y, H.i') }}</dd></div>
                @endif
            </dl>

            @if ($order->canPay())
                <form method="POST" action="{{ route('admin.orders.verify-payment', $order) }}" class="mt-4" onsubmit="return confirm('Tandai pesanan ini Lunas (dibayar langsung di toko)?')">
                    @csrf <input type="hidden" name="action" value="lunas_kasir">
                    <button class="btn w-full" type="submit">Tandai Lunas (Bayar di Toko)</button>
                </form>
                <p class="mt-2 text-xs text-muted">Pembayaran online via Xendit otomatis berubah menjadi Lunas. Gunakan tombol ini jika customer membayar di kasir.</p>
            @endif

            @if ($order->payment_proof)
                @php
                    $proofSrc = str_starts_with($order->payment_proof, 'data:') || str_starts_with($order->payment_proof, 'http')
                        ? $order->payment_proof
                        : asset('storage/' . $order->payment_proof);
                @endphp
                <div class="mt-4">
                    <p class="mb-2 text-xs font-bold text-muted">Bukti bayar lama</p>
                    @if (str_starts_with($proofSrc, 'data:'))
                        <img class="max-h-96 w-full rounded-control border-2 border-ink bg-paper object-contain" src="{{ $proofSrc }}" alt="Bukti bayar dari {{ $order->customer_name }}" width="600" height="800">
                    @else
                        <a href="{{ $proofSrc }}" target="_blank" rel="noopener">
                            <img class="max-h-96 w-full rounded-control border-2 border-ink bg-paper object-contain" src="{{ $proofSrc }}" alt="Bukti bayar dari {{ $order->customer_name }}" width="600" height="800">
                        </a>
                    @endif
                </div>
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
                <div><dt class="text-muted">Cabang</dt><dd class="font-bold">{{ $order->branchName() }}</dd></div>
                <div><dt class="text-muted">Kecepatan</dt><dd class="font-bold">{{ $order->is_express ? 'Express' : 'Reguler' }}</dd></div>
                @if ($order->on_site)<div><dt class="text-muted">Pengerjaan</dt><dd class="font-bold">Home Service (di lokasi)</dd></div>@endif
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
