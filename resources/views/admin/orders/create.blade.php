@extends('layouts.panel')

@section('title', 'Input pesanan')
@section('back')
    <a class="btn-text" href="{{ route('admin.orders.index') }}">Semua pesanan</a>
@endsection
@section('heading', 'Input pesanan')
@section('subheading', 'Untuk customer yang datang ke toko atau pesan lewat WhatsApp.')

@section('content')
<form id="orderForm" method="POST" action="{{ route('admin.orders.store') }}" class="grid items-start gap-6 xl:grid-cols-[minmax(0,8fr)_minmax(0,4fr)]">
    @csrf
    <input type="hidden" name="booking_key" value="{{ (string) Str::uuid() }}">
    <div class="grid gap-6">
        <section class="card" aria-labelledby="cu">
            <h2 id="cu" class="card-title">Customer</h2>
            <div class="grid gap-4 sm:grid-cols-2">
                <div class="field sm:col-span-2">
                    <label class="label" for="customer_name">Nama</label>
                    <input class="input" id="customer_name" name="customer_name" maxlength="100" value="{{ old('customer_name') }}" required @error('customer_name') aria-invalid="true" @enderror>
                    @error('customer_name')<span class="error">{{ $message }}</span>@enderror
                </div>
                <div class="field">
                    <label class="label" for="whatsapp">WhatsApp</label>
                    <input class="input" id="whatsapp" name="whatsapp" type="tel" inputmode="tel" maxlength="20" pattern="[0-9+\-\s\(\)]{9,20}" title="Nomor WhatsApp valid, contoh: 081234567890" value="{{ old('whatsapp') }}" placeholder="081234567890" required @error('whatsapp') aria-invalid="true" @enderror>
                    @error('whatsapp')<span class="error">{{ $message }}</span>@enderror
                </div>
                <div class="field">
                    <label class="label" for="email">Email</label>
                    <input class="input" id="email" name="email" type="email" maxlength="150" value="{{ old('email') }}" @error('email') aria-invalid="true" @enderror>
                    @error('email')<span class="error">{{ $message }}</span>@else<span class="help">Boleh dikosongkan</span>@enderror
                </div>
                <div class="field sm:col-span-2">
                    <label class="label" for="branch">Cabang</label>
                    @php $selectedBranch = old('branch', config('laundry.default_branch', 'minangkabau')); @endphp
                    <select class="input" id="branch" name="branch" required @error('branch') aria-invalid="true" @enderror>
                        @foreach (config('laundry.branches', []) as $key => $b)
                            @continue(auth()->user()->isStaff() && auth()->user()->branch !== $key)
                            <option value="{{ $key }}" @selected($selectedBranch === $key)>{{ $b['name'] }}</option>
                        @endforeach
                    </select>
                    @error('branch')<span class="error">{{ $message }}</span>@enderror
                </div>
            </div>
        </section>

        <section class="card" aria-labelledby="it">
            <h2 id="it" class="card-title">Barang</h2>
            <ul id="rows"></ul>
            <p class="mt-4"><button type="button" class="btn-quiet" id="add">Tambah barang</button></p>
        </section>

        <section class="card">
            <div class="field">
                <label class="label" for="notes">Catatan</label>
                <textarea class="input" id="notes" name="notes" maxlength="500" placeholder="Contoh: ada noda tinta di sisi kiri">{{ old('notes') }}</textarea>
            </div>
        </section>
    </div>

    <aside class="grid gap-6">
        <section class="well" aria-labelledby="opt">
            <h2 id="opt" class="card-title">Pengerjaan</h2>
            {{-- Saat form dimuat ulang karena error, pakai pilihan terakhir staf. Pertama kali dibuka: tercentang. --}}
            <label class="check"><input type="checkbox" name="items_received" value="1" @checked(old('_token') ? old('items_received') : true)><span><strong>Barang sudah diterima</strong> di toko</span></label>
            <div class="mt-3 grid gap-2 border-t border-rule pt-3">
                <label class="check"><input type="radio" id="speedRegular" name="is_express" value="0" @checked(! old('is_express'))><span><strong>Reguler</strong> · <span id="regularDays">Sesuai layanan</span></span></label>
                <label class="check"><input type="radio" id="isExpress" name="is_express" value="1" @checked(old('is_express'))><span><strong>Express</strong> · <span id="expressDays">Lebih cepat</span>, 2x harga</span></label>
            </div>
            <div id="onSiteWrap" class="mt-3 border-t border-rule pt-3" hidden>
                <label class="check"><input type="checkbox" id="onSite" name="on_site" value="1" @checked(old('on_site'))><span><strong>Home Service</strong> (furnitur &amp; rumah), tambah @rupiah(config('laundry.on_site_fee'))</span></label>
                <fieldset class="mt-4 grid gap-3" id="visit" disabled hidden>
<label class="field"><span class="label">Alamat lengkap kunjungan</span><textarea class="input" name="visit_address" id="visitAddress" required minlength="8" maxlength="500">{{ old('visit_address') }}</textarea></label>
@error('visit_address')<span class="error">{{ $message }}</span>@enderror
<label class="field"><span class="label">Jadwal yang diinginkan (WIB)</span><input class="input" type="datetime-local" required name="visit_at" id="visitAt" min="{{ now()->addMinute()->format('Y-m-d\TH:i') }}" value="{{ old('visit_at') }}"></label>
@error('visit_at')<span class="error">{{ $message }}</span>@enderror
</fieldset>
@error('on_site')<span class="error mt-1 block">{{ $message }}</span>@enderror
            </div>
        </section>

        <section class="well" aria-labelledby="pay">
            <h2 id="pay" class="card-title">Pembayaran</h2>
            <p class="text-sm text-muted">Total</p>
            <p class="num metric-money mt-1" id="total" aria-live="polite">Rp&nbsp;0</p>
            <div class="field mt-4" id="finalField" hidden>
                <label class="label" for="total_final">Harga final (Rp)</label>
                <input class="input num" id="total_final" name="total_final" type="number" inputmode="numeric" min="1" value="{{ old('total_final') }}" @error('total_final') aria-invalid="true" @enderror>
                @error('total_final')<span class="error">{{ $message }}</span>@else<span class="help">Ada harga rentang atau tanya admin. Kosongkan kalau harganya belum pasti.</span>@enderror
            </div>
            <div class="field mt-4">
                <label class="label" for="payment_status">Status bayar</label>
                <select class="input" id="payment_status" name="payment_status">
                    <option value="belum_bayar">Belum bayar</option>
                    <option value="lunas" @selected(old('payment_status') === 'lunas')>Sudah lunas di toko</option>
                </select>
            </div>
            <label class="check mt-4"><input type="checkbox" name="notify" value="1" @checked(old('_token') ? old('notify') : true)> Kirim konfirmasi ke customer</label>
            <button class="btn mt-4 w-full" type="submit">Simpan pesanan</button>
        </section>
    </aside>
</form>

{{-- Cetakan satu baris barang. Disalin JavaScript setiap kali "Tambah barang" ditekan. --}}
<template id="rowTpl">
    <li class="grid gap-4 border-b border-rule py-4">
        <div class="grid gap-4 sm:grid-cols-2">
            <label class="field"><span class="label">Treatment</span>
                <select class="input" data-f="service_id" required>
                    <option value="">Pilih treatment</option>
                    @foreach ($catalog as $cat)
                        <optgroup label="{{ $cat['label'] }}">
                            @foreach ($cat['treatments'] as $s)
                                <option value="{{ $s['id'] }}">{{ $s['name'] }}, {{ $s['priceLabel'] }}</option>
                            @endforeach
                        </optgroup>
                    @endforeach
                </select>
            </label>
            <label class="field"><span class="label">Nama atau merek barang</span>
                <input class="input" data-f="item_name" maxlength="100" placeholder="Contoh: sneakers putih" required>
            </label>
            <label class="field"><span class="label">Jumlah <span data-unit></span></span>
                <input class="input num" data-f="qty" type="number" inputmode="decimal" min="1" max="500" step="1" value="1" required>
            </label>
            <div data-addons></div>
        </div>
        <div class="flex items-center justify-between gap-4">
            <button type="button" class="btn-text btn-danger text-sm" data-remove>Hapus</button>
            <strong class="num" data-line>Rp&nbsp;0</strong>
        </div>
    </li>
</template>
@endsection

@push('scripts')
<script>
{
  // Total di layar hanya perkiraan. Harga yang disimpan selalu dihitung ulang di server (BookingService).
  const CATALOG = @json($catalog);
  const ON_SITE_CATS = @json(config('laundry.on_site_categories', ['rumah']));
  const EXPRESS = {{ config('laundry.express_multiplier') }}, ON_SITE = {{ config('laundry.on_site_fee') }};
  const $ = (id) => document.getElementById(id);
  const rp = (n) => 'Rp ' + Math.round(n).toLocaleString('id-ID');
  const esc = (s) => String(s).replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  // Aturannya sama dengan Service::cleanQty() di server.
  const cleanQty = (s, q) => { const n = Number(q) || 1; return s.fraction ? Math.round(n * 100) / 100 : Math.max(1, Math.round(n)); };

  const byId = {};
  CATALOG.forEach((c) => [...c.treatments, ...c.addons].forEach((s) => { byId[s.id] = { ...s, cat: c }; }));
  const part = (row, name) => row.querySelector(`[data-f="${name}"]`);
  let nextIndex = 0;

  function addRow(data = {}) {
    const row = $('rowTpl').content.firstElementChild.cloneNode(true);
    row.dataset.index = nextIndex++;
    ['service_id', 'item_name', 'qty'].forEach((f) => { part(row, f).name = `items[${row.dataset.index}][${f}]`; });
    if (byId[data.service_id]) part(row, 'service_id').value = data.service_id;
    part(row, 'item_name').value = data.item_name || '';
    part(row, 'qty').value = data.qty || 1;
    $('rows').append(row);
    pickService(row, (data.addons || []).map(Number));
  }

  // Treatment diganti: sesuaikan satuan jumlah dan pilihan treatment tambahannya.
  function pickService(row, checked = []) {
    const s = byId[part(row, 'service_id').value];
    const qty = part(row, 'qty');
    qty.min = s && s.fraction ? '0.5' : '1';
    qty.step = s && s.fraction ? 'any' : '1';
    if (s) qty.value = cleanQty(s, qty.value);
    row.querySelector('[data-unit]').textContent = s && s.unit !== 'pcs' ? '(' + s.unitLabel + ')' : '';
    const allowedAddons = s ? s.cat.addons.filter((a) => !a.name.startsWith('Springbed') || s.name.startsWith('Springbed')) : [];
    row.querySelector('[data-addons]').innerHTML = allowedAddons.length
      ? '<span class="label">Treatment tambahan</span>' + allowedAddons.map((a) => `<label class="check"><input type="checkbox" name="items[${row.dataset.index}][addons][]" value="${a.id}" ${checked.includes(a.id) ? 'checked' : ''}><span>${esc(a.name)}, + ${esc(a.priceLabel)}</span></label>`).join('')
      : '';
    refresh();
  }

  function refresh() {
    let items = 0;
    let quote = false;
    let hasHomeItem = false;
    let days = 1;
    const rows = [...$('rows').children];
    rows.forEach((row) => {
      const s = byId[part(row, 'service_id').value];
      const addons = [...row.querySelectorAll('[data-addons] input:checked')].map((x) => byId[x.value]);
      days = Math.max(days, s?.days || 1, ...addons.map(a=>a.days));
      const line = s ? (s.price + addons.reduce((t, a) => t + a.price, 0)) * cleanQty(s, part(row, 'qty').value) : 0;
      quote = quote || Boolean(s && s.quote) || addons.some((a) => a.quote);
      hasHomeItem = hasHomeItem || Boolean(s && ON_SITE_CATS.includes(s.cat.key));
      items += line;
      row.querySelector('[data-line]').textContent = rp(line);
      row.querySelector('[data-remove]').hidden = rows.length === 1; // minimal satu barang
    });
    $('onSiteWrap').hidden = !hasHomeItem;
    if (!hasHomeItem) $('onSite').checked = false;
    const received = document.querySelector('[name=items_received]');
    received.disabled = $('onSite').checked;
    if (received.disabled) received.checked = false;
    $('visit').hidden = $('visit').disabled = !$('onSite').checked;
    $('regularDays').textContent = days + ' hari';
    $('expressDays').textContent = Math.ceil(days / 2) + ' hari';
    $('finalField').hidden = !quote;
    $('total_final').disabled = !quote;
    const sum = ($('isExpress').checked ? items * EXPRESS : items) + ($('onSite').checked ? ON_SITE : 0);
    $('total').textContent = rp(quote && Number($('total_final').value) ? Number($('total_final').value) : sum);
  }

  $('add').addEventListener('click', () => { addRow(); $('rows').lastElementChild.querySelector('select').focus(); });
  $('rows').addEventListener('click', (e) => { if (e.target.closest('[data-remove]')) { e.target.closest('li').remove(); refresh(); } });
  $('orderForm').addEventListener('change', (e) => {
    if (e.target.matches('[data-f="service_id"], [data-f="qty"]')) {
      const row = e.target.closest('li');
      pickService(row, [...row.querySelectorAll('[data-addons] input:checked')].map((x) => Number(x.value)));
    } else refresh();
  });
  $('orderForm').addEventListener('input', refresh);

  // Isi ulang baris barang kalau validasi server gagal.
  @php $oldItems = old('items', []); @endphp
  const old = Object.values(@json($oldItems));
  (old.length ? old : [{}]).forEach(addRow);
}
</script>
@endpush
