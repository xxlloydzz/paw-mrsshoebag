@extends('layouts.app')

@section('title', 'Booking')
@section('heading', 'Booking treatment')
@section('subheading', 'Barang diantar sendiri ke toko, bayar lewat QRIS.')

@section('content')
<ol class="steps mb-10" id="steps">
    <li class="now">Pilih barang</li><li>Treatment</li><li>Tambahan</li><li>Ringkasan</li><li>Bayar QRIS</li>
</ol>

<form id="bookingForm" method="POST" action="{{ route('customer.orders.store') }}" class="pb-32">
    @csrf

    {{-- 1. Pilih barang --}}
    <section data-screen="1">
        <h2 class="mb-6 text-2xl">Mau treatment barang apa?</h2>
        <ul class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
            @foreach ($catalog as $cat)
                <li>
                    <button type="button" class="grid min-h-30 w-full cursor-pointer content-start gap-1 rounded-card border-2 border-ink bg-paper p-5 text-left transition-transform hover:-translate-y-0.5 active:translate-y-0.5" data-cat="{{ $cat['key'] }}">
                        <span class="font-display text-3xl">{{ $cat['label'] }}</span>
                        <span class="text-sm text-muted">{{ $cat['what'] }}</span>
                    </button>
                </li>
            @endforeach
        </ul>
    </section>

    {{-- 2. Pilih treatment + nama barang --}}
    <section data-screen="2" hidden>
        <p class="mb-2 text-sm"><button type="button" class="btn-text" data-go="1">Ganti barang</button></p>
        <h2 class="mb-6 text-2xl" id="s2title">Pilih treatment</h2>
        <div class="grid gap-3 md:grid-cols-2" id="treatments" role="radiogroup" aria-labelledby="s2title"></div>
        <div class="mt-6 grid gap-4 sm:grid-cols-3">
            <div class="field sm:col-span-2">
                <label class="label" for="itemName">Nama atau merek barang</label>
                <input class="input" id="itemName" autocomplete="off" placeholder="Contoh: sneakers putih">
                <span class="error" id="itemHelp" aria-live="polite"></span>
            </div>
            <div class="field">
                <label class="label" for="itemQty">Jumlah <span id="qtyUnit"></span></label>
                <input class="input" id="itemQty" type="number" inputmode="decimal" min="1" max="500" step="1" value="1">
            </div>
        </div>
    </section>

    {{-- 3. Treatment tambahan (Re-Touch, Coloring, Two Side) --}}
    <section data-screen="3" hidden>
        <p class="mb-2 text-sm"><button type="button" class="btn-text" data-go="2">Kembali ke treatment</button></p>
        <h2 class="text-2xl">Treatment tambahan</h2>
        <p class="mt-1 text-muted" id="addonFor"></p>
        <div class="mt-6 grid gap-3 md:grid-cols-2" id="addons"></div>
    </section>

    {{-- 4. Ringkasan, Express / di tempat, kontak --}}
    <section data-screen="4" hidden>
        <h2 class="mb-6 text-2xl">Ringkasan booking</h2>
        <div class="grid items-start gap-6 lg:grid-cols-[minmax(0,7fr)_minmax(0,5fr)]">
            <div class="grid gap-6">
                <div class="card">
                    <ul id="cart"></ul>
                    <p class="mt-4"><button type="button" class="btn-quiet" data-go="1">Tambah barang lain</button></p>
                </div>
                <div class="card">
                    <h3 class="card-title">Kontak untuk konfirmasi</h3>
                    <div class="grid gap-4 sm:grid-cols-2">
                        <div class="field sm:col-span-2"><label class="label" for="cName">Nama</label><input class="input" id="cName" name="customer_name" autocomplete="name" value="{{ old('customer_name', $user?->name) }}" required></div>
                        <div class="field"><label class="label" for="cEmail">Email</label><input class="input" id="cEmail" name="email" type="email" autocomplete="email" value="{{ old('email', $user?->email) }}" required></div>
                        <div class="field"><label class="label" for="cWa">WhatsApp</label><input class="input" id="cWa" name="whatsapp" type="tel" inputmode="tel" autocomplete="tel" value="{{ old('whatsapp', $user?->phone) }}" placeholder="081234567890" required></div>
                        <div class="field sm:col-span-2"><label class="label" for="notes">Catatan</label><textarea class="input" id="notes" name="notes" placeholder="Contoh: ada noda tinta di sisi kiri">{{ old('notes') }}</textarea></div>
                    </div>
                    @guest
                        <p class="mt-4 text-sm text-muted">Tidak perlu akun. Link pesanan dikirim ke email dan WhatsApp-mu.</p>
                    @endguest
                </div>
            </div>
            <aside class="grid gap-6">
                <div class="well">
                    <h3 class="card-title">Layanan tambahan</h3>
                    <label class="check"><input type="checkbox" id="isExpress" name="is_express" value="1" @checked(old('is_express'))><span><strong>Express</strong>, dikerjakan lebih cepat, 2x harga</span></label>
                    <label class="check"><input type="checkbox" id="onSite" name="on_site" value="1" @checked(old('on_site'))><span><strong>Dikerjakan di tempat</strong>, tambah @rupiah(config('laundry.on_site_fee'))</span></label>
                </div>
                <div class="well">
                    <h3 class="card-title">Antar barang ke</h3>
                    <p>{{ config('laundry.store_name') }}. {{ config('laundry.store_address') }}</p>
                </div>
                <p class="note" id="quoteNote" hidden>Ada layanan dengan harga rentang atau tanya admin. Total ini perkiraan; toko akan mengonfirmasi harga final.</p>
            </aside>
        </div>
    </section>

    <div id="hidden"></div>

    {{-- Bar total yang menempel di bawah --}}
    <div class="on-dark fixed inset-x-0 bottom-0 z-20 bg-field-2 text-field-ink">
        <div class="wrap flex items-center justify-between gap-4 py-3">
            <div class="min-w-0"><small class="block text-field-muted"><span id="count">0</span> barang, total</small><strong class="num font-display text-3xl" id="total">Rp&nbsp;0</strong></div>
            <button type="button" class="btn" id="next" disabled>Pilih barang dulu</button>
        </div>
    </div>
</form>
@endsection

@push('scripts')
<script>
{
  // Booking bertahap: pilih barang, treatment, treatment tambahan, ringkasan, lalu bayar QRIS.
  const CATALOG = @json($catalog);
  const EXPRESS = {{ config('laundry.express_multiplier') }}, ON_SITE = {{ config('laundry.on_site_fee') }};
  const $ = (id) => document.getElementById(id);
  const rp = (n) => 'Rp ' + Math.round(n).toLocaleString('id-ID');
  const esc = (s) => String(s).replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));

  const byId = {};
  CATALOG.forEach((c) => [...c.treatments, ...c.addons].forEach((s) => { byId[s.id] = { ...s, cat: c }; }));

  // Isi ulang keranjang dari input lama kalau validasi server gagal.
  let cart = (@json(old('items', [])) || []).filter((r) => byId[r.service_id]).map((r) => ({
    serviceId: Number(r.service_id), itemName: r.item_name, qty: Number(r.qty) || 1, addons: (r.addons || []).map(Number).filter((a) => byId[a]),
  }));
  let draft = null;
  let step = 1;
  // Hanya m² yang boleh desimal; barang lain dibulatkan. Aturannya sama dengan Service::cleanQty() di server.
  const cleanQty = (s, q) => { const n = Number(q) || 1; return s.fraction ? Math.round(n * 100) / 100 : Math.max(1, Math.round(n)); };
  const lineTotal = (it) => (byId[it.serviceId].price + it.addons.reduce((t, a) => t + byId[a].price, 0)) * cleanQty(byId[it.serviceId], it.qty);
  const isQuote = (it) => byId[it.serviceId].quote || it.addons.some((a) => byId[a].quote);

  function show(n) {
    step = n;
    document.querySelectorAll('[data-screen]').forEach((s) => { s.hidden = Number(s.dataset.screen) !== n; });
    document.querySelectorAll('#steps li').forEach((li, i) => { li.className = i + 1 < n ? 'done' : i + 1 === n ? 'now' : ''; });
    $('itemQty').disabled = n !== 2; // supaya kolom yang tersembunyi tidak menahan pengiriman form
    if (n === 2) renderTreatments();
    if (n === 3) renderAddons();
    if (n === 4) renderCart();
    bar();
    window.scrollTo({ top: 0 });
  }

  function option(type, name, s, checked, prefix) {
    return `<label class="option"><input type="${type}" name="${name}" value="${s.id}" ${checked ? 'checked' : ''}>`
      + `<span class="min-w-0"><span class="block font-bold">${esc(s.name)}</span>${s.desc ? `<span class="block text-sm text-muted">${esc(s.desc)}</span>` : ''}</span>`
      + `<span class="num text-right text-sm font-bold whitespace-nowrap">${prefix}${esc(s.priceLabel)}</span></label>`;
  }

  function renderTreatments() {
    $('s2title').textContent = 'Treatment ' + draft.cat.label.toLowerCase();
    $('treatments').innerHTML = draft.cat.treatments.map((s) => option('radio', '_treatment', s, draft.serviceId === s.id, '')).join('');
    $('itemName').value = draft.itemName;
    $('itemQty').value = draft.qty;
    unit();
  }

  function unit() {
    const s = byId[draft.serviceId];
    $('qtyUnit').textContent = s && s.unit !== 'pcs' ? '(' + s.unitLabel + ')' : '';
    $('itemQty').min = s && s.fraction ? '0.5' : '1';
    $('itemQty').step = s && s.fraction ? 'any' : '1';
    if (s) $('itemQty').value = draft.qty = cleanQty(s, draft.qty);
  }

  function renderAddons() {
    $('addonFor').textContent = 'Untuk ' + (draft.itemName || draft.cat.label) + ', ' + byId[draft.serviceId].name + '. Boleh dilewati.';
    $('addons').innerHTML = draft.cat.addons.length
      ? draft.cat.addons.map((a) => option('checkbox', '_addon', a, draft.addons.includes(a.id), '+ ')).join('')
      : '<p class="well text-muted">Tidak ada treatment tambahan untuk barang ini. Lanjut ke ringkasan.</p>';
  }

  function renderCart() {
    $('cart').innerHTML = cart.length ? cart.map((it, i) => {
      const s = byId[it.serviceId];
      const qty = String(it.qty).replace('.', ',') + ' ' + s.unitLabel;
      const extra = it.addons.length ? ', ditambah ' + it.addons.map((a) => esc(byId[a].name)).join(' dan ') : '';
      return `<li class="flex items-start justify-between gap-4 border-b border-rule py-4"><div class="min-w-0"><p class="font-display text-2xl">${esc(it.itemName)}</p><p class="text-sm text-muted">${esc(s.name)}${extra}, ${qty}</p>`
        + `<button type="button" class="btn-text btn-danger text-sm" data-remove="${i}">Hapus</button></div><p class="num font-bold whitespace-nowrap">${rp(lineTotal(it))}</p></li>`;
    }).join('') : '<li class="well text-muted">Belum ada barang. Tambah barang untuk mulai.</li>';
    $('quoteNote').hidden = !cart.some(isQuote);
  }

  function total() {
    const pending = draft && draft.serviceId && step < 4;
    const items = cart.reduce((t, it) => t + lineTotal(it), 0) + (pending ? lineTotal(draft) : 0);
    return (($('isExpress').checked ? items * EXPRESS : items) + ($('onSite').checked ? ON_SITE : 0));
  }

  function bar() {
    const pending = draft && draft.serviceId && step < 4;
    $('count').textContent = cart.length + (pending ? 1 : 0);
    $('total').textContent = rp(total());
    const b = $('next');
    const label = { 1: cart.length ? 'Lihat ringkasan' : 'Pilih barang dulu', 2: 'Lanjut', 3: 'Masukkan ke daftar', 4: cart.some(isQuote) ? 'Kirim booking' : 'Booking dan bayar QRIS' }[step];
    b.textContent = label;
    b.disabled = (step === 1 && !cart.length) || (step === 4 && !cart.length);
  }

  function start(key) {
    const cat = CATALOG.find((c) => c.key === key);
    if (!cat) return;
    draft = { cat, serviceId: null, itemName: '', qty: 1, addons: [] };
    show(2);
  }

  $('bookingForm').addEventListener('click', (e) => {
    const c = e.target.closest('[data-cat]');
    if (c) return start(c.dataset.cat);
    const g = e.target.closest('[data-go]');
    if (g) return show(Number(g.dataset.go));
    const r = e.target.closest('[data-remove]');
    if (r) { cart.splice(Number(r.dataset.remove), 1); renderCart(); bar(); }
  });
  $('treatments').addEventListener('change', (e) => { draft.serviceId = Number(e.target.value); draft.addons = []; unit(); bar(); });
  $('itemName').addEventListener('input', (e) => { draft.itemName = e.target.value; $('itemName').removeAttribute('aria-invalid'); $('itemHelp').textContent = ''; });
  $('itemQty').addEventListener('input', (e) => { draft.qty = Number(e.target.value) || 1; bar(); });
  $('itemQty').addEventListener('change', () => { unit(); bar(); });
  $('addons').addEventListener('change', () => { draft.addons = [...document.querySelectorAll('#addons input:checked')].map((x) => Number(x.value)); bar(); });
  ['isExpress', 'onSite'].forEach((id) => $(id).addEventListener('change', bar));

  $('next').addEventListener('click', () => {
    if (step === 1 && cart.length) return show(4);
    if (step === 2) {
      if (!draft.serviceId) { $('itemHelp').textContent = 'Pilih salah satu treatment di atas.'; return; }
      if (!draft.itemName.trim()) { $('itemName').setAttribute('aria-invalid', 'true'); $('itemHelp').textContent = 'Isi nama atau merek barang.'; $('itemName').focus(); return; }
      if (!$('itemQty').reportValidity()) return;
      return show(3);
    }
    if (step === 3) {
      cart.push({ serviceId: draft.serviceId, itemName: draft.itemName.trim(), qty: cleanQty(byId[draft.serviceId], draft.qty), addons: draft.addons });
      draft = null;
      return show(4);
    }
    if (step === 4 && $('bookingForm').reportValidity()) {
      // Keranjang dikirim ke server sebagai items[i][service_id], items[i][item_name], items[i][qty], items[i][addons][].
      $('hidden').innerHTML = cart.map((it, i) => `<input type="hidden" name="items[${i}][service_id]" value="${it.serviceId}">`
        + `<input type="hidden" name="items[${i}][item_name]" value="${esc(it.itemName)}">`
        + `<input type="hidden" name="items[${i}][qty]" value="${it.qty}">`
        + it.addons.map((a) => `<input type="hidden" name="items[${i}][addons][]" value="${a}">`).join('')).join('');
      $('next').disabled = true;
      $('next').textContent = 'Memproses booking';
      $('bookingForm').submit();
    }
  });

  const k = new URLSearchParams(location.search).get('kategori');
  if (cart.length) show(4); else if (k) start(k); else bar();
}
</script>
@endpush
