@extends('layouts.app')

@section('title', 'Booking')
@section('heading', 'Booking treatment')
@section('subheading', 'Tunggu konfirmasi toko sebelum membayar secara online atau di kasir.')

@section('content')
<ol class="steps mb-10" id="steps">
    <li class="now">Pilih barang</li><li>Treatment</li><li>Tambahan</li><li>Ringkasan</li><li>Konfirmasi toko</li>
</ol>

<form id="bookingForm" method="POST" action="{{ route('customer.orders.store') }}" class="pb-32">
    @csrf
    <input type="hidden" name="booking_key" value="{{ (string) Str::uuid() }}">

    {{-- 1. Pilih barang --}}
    <section data-screen="1">
        <h2 class="mb-6 text-2xl">Mau treatment barang apa?</h2>
        <ul class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
            @foreach ($catalog as $cat)
                <li>
                    <button type="button" class="grid min-h-30 w-full min-w-0 cursor-pointer content-start gap-1 rounded-card border-2 border-ink bg-paper p-5 text-left transition-transform hover:-translate-y-0.5 active:translate-y-0.5" data-cat="{{ $cat['key'] }}">
                        <span class="booking-cat-title">{{ $cat['label'] }}</span>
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
                <input class="input" id="itemName" maxlength="100" autocomplete="off" placeholder="Contoh: sneakers putih">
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
        <p class="mb-2 text-sm" id="backToStep3Wrap"><button type="button" class="btn-text" id="backToStep3">Kembali ke tambahan</button></p>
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
                        <div class="field sm:col-span-2">
                            <label class="label" for="cName">Nama</label>
                            <input class="input" id="cName" name="customer_name" maxlength="100" autocomplete="name" value="{{ old('customer_name', $user?->name) }}" required @error('customer_name') aria-invalid="true" @enderror>
                            @error('customer_name')<span class="error">{{ $message }}</span>@enderror
                        </div>
                        <div class="field">
                            <label class="label" for="cEmail">Email</label>
                            <input class="input" id="cEmail" name="email" type="email" maxlength="150" autocomplete="email" value="{{ old('email', $user?->email) }}" required @error('email') aria-invalid="true" @enderror>
                            @error('email')<span class="error">{{ $message }}</span>@enderror
                        </div>
                        <div class="field">
                            <label class="label" for="cWa">WhatsApp</label>
                            <input class="input" id="cWa" name="whatsapp" type="tel" inputmode="tel" autocomplete="tel" maxlength="20" pattern="[0-9+\-\s\(\)]{9,20}" title="Nomor WhatsApp valid, contoh: 081234567890" value="{{ old('whatsapp', $user?->phone) }}" placeholder="081234567890" required @error('whatsapp') aria-invalid="true" @enderror>
                            @error('whatsapp')<span class="error">{{ $message }}</span>@enderror
                        </div>
                        <div class="field sm:col-span-2">
                            <label class="label" for="notes">Catatan</label>
                            <textarea class="input" id="notes" name="notes" maxlength="500" placeholder="Contoh: ada noda tinta di sisi kiri">{{ old('notes') }}</textarea>
                            @error('notes')<span class="error">{{ $message }}</span>@enderror
                        </div>
                    </div>
                    @guest
                        <p class="mt-4 text-sm text-muted">Tidak perlu akun. Link pesanan dikirim ke email dan WhatsApp-mu.</p>
                    @endguest
                </div>
            </div>
            <aside class="grid gap-6">
                <div class="well">
                    <h3 class="card-title">Kecepatan pengerjaan</h3>
                    <div class="grid gap-2">
                        <label class="check"><input type="radio" id="speedRegular" name="is_express" value="0" @checked(! old('is_express'))><span><strong>Reguler</strong> · <span id="regularDays">Sesuai layanan</span>, harga normal</span></label>
                        <label class="check"><input type="radio" id="isExpress" name="is_express" value="1" @checked(old('is_express'))><span><strong>Express</strong> · <span id="expressDays">Lebih cepat</span>, 2x harga</span></label>
                    </div>
                    <div id="onSiteWrap" class="mt-4 border-t border-rule pt-4" hidden>
                        <label class="check"><input type="checkbox" id="onSite" name="on_site" value="1" @checked(old('on_site'))><span><strong>Home Service</strong> (dikerjakan di lokasi customer, khusus furnitur &amp; rumah), tambah @rupiah(config('laundry.on_site_fee'))</span></label>
                        <fieldset class="mt-4 grid gap-3" id="visit" disabled hidden>
<label class="field"><span class="label">Alamat lengkap kunjungan</span><textarea class="input" name="visit_address" id="visitAddress" required minlength="8" maxlength="500">{{ old('visit_address') }}</textarea></label>
@error('visit_address')<span class="error">{{ $message }}</span>@enderror
<label class="field"><span class="label">Jadwal yang diinginkan (WIB)</span><input class="input" type="datetime-local" required name="visit_at" id="visitAt" min="{{ now()->addMinute()->format('Y-m-d\TH:i') }}" value="{{ old('visit_at') }}"></label>
@error('visit_at')<span class="error">{{ $message }}</span>@enderror
</fieldset>
@error('on_site')<span class="error mt-1 block">{{ $message }}</span>@enderror
                    </div>
                </div>
                <div class="well">
                    <h3 class="card-title" id="branchHeading">Antar barang ke</h3>
                    @php
                        $branches = config('laundry.branches', []);
                        $selectedBranch = old('branch', config('laundry.default_branch', 'minangkabau'));
                        $currentBranch = $branches[$selectedBranch] ?? reset($branches);
                    @endphp
                    <div class="field">
                        <label class="label" for="branch">Pilih cabang Mrs. Shoe &amp; Bag</label>
                        <select class="input" id="branch" name="branch" required @error('branch') aria-invalid="true" @enderror>
                            @foreach ($branches as $key => $b)
                                <option value="{{ $key }}" @selected($selectedBranch === $key)>{{ $b['name'] }}</option>
                            @endforeach
                        </select>
                        @error('branch')<span class="error">{{ $message }}</span>@enderror
                    </div>
                    <p class="mt-3 text-sm text-muted" id="branchAddress">{{ $currentBranch['address'] ?? config('laundry.store_address') }}</p>
                    <p class="mt-2 text-sm">
                        <a id="branchMap" class="font-bold underline decoration-peony-deep decoration-2 underline-offset-4" href="{{ $currentBranch['maps_url'] ?? config('laundry.store_maps_url') }}" target="_blank" rel="noopener noreferrer">Buka lokasi di Google Maps</a>
                    </p>
                </div>
                <p class="note" id="quoteNote" hidden>Ada layanan dengan harga rentang atau tanya admin. Total ini perkiraan; toko akan mengonfirmasi harga final.</p>
            </aside>
        </div>
    </section>

    <div id="hidden"></div>

    {{-- Bar total yang menempel di bawah --}}
    <div class="on-dark fixed inset-x-0 bottom-0 z-20 bg-field-2 text-field-ink">
        <div class="wrap sticky-bar-inner">
            <div class="min-w-0"><small class="block text-field-muted"><span id="count">0</span> barang, total</small><strong class="num sticky-total" id="total">Rp&nbsp;0</strong></div>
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
  const BRANCHES = @json(config('laundry.branches', []));
  const ON_SITE_CATS = @json(config('laundry.on_site_categories', ['rumah']));
  const EXPRESS = {{ config('laundry.express_multiplier') }}, ON_SITE = {{ config('laundry.on_site_fee') }};
  const $ = (id) => document.getElementById(id);
  const rp = (n) => 'Rp ' + Math.round(n).toLocaleString('id-ID');
  const esc = (s) => String(s).replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));

  const byId = {};
  CATALOG.forEach((c) => [...c.treatments, ...c.addons].forEach((s) => { byId[s.id] = { ...s, cat: c }; }));

  const STORAGE_KEY = 'msb_booking_draft_v1';
  const HAS_OLD_INPUT = @json(session()->hasOldInput());

  // Isi ulang keranjang dari input lama kalau validasi server gagal.
  let cart = (@json(old('items', [])) || []).filter((r) => byId[r.service_id]).map((r) => ({
    serviceId: Number(r.service_id), itemName: r.item_name, qty: Number(r.qty) || 1, addons: (r.addons || []).map(Number).filter((a) => byId[a]),
  }));
  let draft = null;
  let step = 1;
  // Hanya m² yang boleh desimal; barang lain dibulatkan. Aturannya sama dengan Service::cleanQty() di server.
  const cleanQty = (s, q) => { const n = Number(q) || 1; const v = s.fraction ? Math.max(0.5, Math.round(n * 100) / 100) : Math.max(1, Math.round(n)); return Math.min(500, v); };
  const qtyValid = () => $('itemQty').disabled || $('itemQty').checkValidity();
  const lineTotal = (it) => (byId[it.serviceId].price + it.addons.reduce((t, a) => t + byId[a].price, 0)) * cleanQty(byId[it.serviceId], it.qty);
  const isQuote = (it) => byId[it.serviceId].quote || it.addons.some((a) => byId[a].quote);

  function saveProgress() {
    try {
      sessionStorage.setItem(STORAGE_KEY, JSON.stringify({
        step,
        cart,
        draft: draft ? { catKey: draft.cat.key, serviceId: draft.serviceId, itemName: draft.itemName, qty: draft.qty, addons: draft.addons } : null,
        customer_name: $('cName').value,
        email: $('cEmail').value,
        whatsapp: $('cWa').value,
        notes: $('notes').value,
        is_express: $('isExpress').checked,
        address: $('visitAddress').value, visitAt: $('visitAt').value,
        on_site: $('onSite').checked,
        branch: $('branch').value,
      }));
    } catch {}
  }

  function restoreProgress() {
    if (HAS_OLD_INPUT) return null;
    try {
      const raw = sessionStorage.getItem(STORAGE_KEY);
      if (!raw) return null;
      const saved = JSON.parse(raw);
      if (Array.isArray(saved.cart)) {
        cart = saved.cart.filter((r) => byId[r.serviceId]).map((r) => ({
          serviceId: Number(r.serviceId),
          itemName: String(r.itemName || ''),
          qty: Number(r.qty) || 1,
          addons: (r.addons || []).map(Number).filter((a) => byId[a]),
        }));
      }
      if (saved.draft && saved.draft.catKey) {
        const cat = CATALOG.find((c) => c.key === saved.draft.catKey);
        if (cat) {
          const validService = byId[saved.draft.serviceId] ? Number(saved.draft.serviceId) : null;
          draft = {
            cat,
            serviceId: validService,
            itemName: String(saved.draft.itemName || ''),
            qty: Number(saved.draft.qty) || 1,
            addons: (saved.draft.addons || []).map(Number).filter((a) => byId[a]),
          };
        }
      }
      if (saved.customer_name && !$('cName').value) $('cName').value = saved.customer_name;
      if (saved.email && !$('cEmail').value) $('cEmail').value = saved.email;
      if (saved.whatsapp && !$('cWa').value) $('cWa').value = saved.whatsapp;
      if (saved.notes && !$('notes').value) $('notes').value = saved.notes;
      if (typeof saved.is_express === 'boolean') {
        $('isExpress').checked = saved.is_express;
        $('speedRegular').checked = !saved.is_express;
      }
      $('visitAddress').value = saved.address || '';
      $('visitAt').value = saved.visitAt || '';
      if (typeof saved.on_site === 'boolean') $('onSite').checked = saved.on_site;
      if (saved.branch && BRANCHES[saved.branch]) $('branch').value = saved.branch;
      return Number(saved.step) || 1;
    } catch {
      return null;
    }
  }

  function restoreLastItemToDraft() {
    if (!draft && cart.length) {
      const last = cart.pop();
      const s = byId[last.serviceId];
      if (s) {
        draft = { cat: s.cat, serviceId: last.serviceId, itemName: last.itemName, qty: last.qty, addons: [...last.addons] };
      }
    }
  }

  function commitDraft() {
    if (draft && draft.serviceId && draft.itemName.trim()) {
      cart.push({
        serviceId: draft.serviceId,
        itemName: draft.itemName.trim(),
        qty: cleanQty(byId[draft.serviceId], draft.qty),
        addons: [...draft.addons],
      });
      draft = null;
    }
  }

  function show(n, pushHistory = true) {
    if ((n === 2 || n === 3) && !draft) {
      restoreLastItemToDraft();
      if (!draft) n = 1;
    }
    if (n === 3 && (!draft || !draft.serviceId)) n = draft ? 2 : 1;

    const changed = step !== n;
    step = n;
    document.querySelectorAll('[data-screen]').forEach((s) => { s.hidden = Number(s.dataset.screen) !== n; });
    document.querySelectorAll('#steps li').forEach((li, i) => { li.className = i + 1 < n ? 'done' : i + 1 === n ? 'now' : ''; });
    $('itemQty').disabled = n !== 2; // supaya kolom yang tersembunyi tidak menahan pengiriman form
    if (n === 2) renderTreatments();
    if (n === 3) renderAddons();
    if (n === 4) renderCart();
    bar();
    saveProgress();
    if (pushHistory && changed) {
      try { history.pushState({ bookingStep: n }, ''); } catch {}
    }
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
    const svc = byId[draft.serviceId];
    const allowedAddons = draft.cat.addons.filter((a) => !a.name.startsWith('Springbed') || svc.name.startsWith('Springbed'));
    draft.addons = draft.addons.filter((id) => allowedAddons.some((a) => a.id === id));
    $('addonFor').textContent = 'Untuk ' + (draft.itemName || draft.cat.label) + ', ' + svc.name + '. Boleh dilewati.';
    $('addons').innerHTML = allowedAddons.length
      ? allowedAddons.map((a) => option('checkbox', '_addon', a, draft.addons.includes(a.id), '+ ')).join('')
      : '<p class="well text-muted">Tidak ada treatment tambahan untuk barang ini. Lanjut ke ringkasan.</p>';
  }

  function syncOnSite() {
    const days = Math.max(1,...cart.flatMap(it=>[it.serviceId,...it.addons].map(id=>byId[id].days)));
    const hasHomeItem = cart.some((it) => ON_SITE_CATS.includes(byId[it.serviceId].cat.key));
    $('onSiteWrap').hidden = !hasHomeItem;
    if (!hasHomeItem) $('onSite').checked = false;
    $('visit').hidden = $('visit').disabled = !$('onSite').checked;
    $('regularDays').textContent = days + ' hari';
    $('expressDays').textContent = Math.ceil(days / 2) + ' hari';
    $('branchHeading').textContent = $('onSite').checked ? 'Cabang penanganan Home Service' : 'Antar barang ke';
  }

  function syncBranch() {
    const b = BRANCHES[$('branch').value];
    if (!b) return;
    $('branchAddress').textContent = b.address;
    $('branchMap').href = b.maps_url || '#';
    $('branchMap').hidden = !b.maps_url;
  }

  function renderCart() {
    $('cart').innerHTML = cart.length ? cart.map((it, i) => {
      const s = byId[it.serviceId];
      const qty = String(it.qty).replace('.', ',') + ' ' + s.unitLabel;
      const extra = it.addons.length ? ', ditambah ' + it.addons.map((a) => esc(byId[a].name)).join(' dan ') : '';
      return `<li class="flex items-start justify-between gap-4 border-b border-rule py-4"><div class="min-w-0"><p class="cart-item-title">${esc(it.itemName)}</p><p class="text-sm text-muted">${esc(s.name)}${extra}, ${esc(qty)}</p>`
        + `<button type="button" class="btn-text btn-danger text-sm" data-remove="${i}">Hapus</button></div><p class="num font-bold whitespace-nowrap">${rp(lineTotal(it))}</p></li>`;
    }).join('') : '<li class="well text-muted">Belum ada barang. Tambah barang untuk mulai.</li>';
    $('quoteNote').hidden = !cart.some(isQuote);
    $('backToStep3Wrap').hidden = !cart.length;
    syncOnSite();
  }

  function total() {
    const pending = draft && draft.serviceId && step < 4 && (step !== 2 || qtyValid());
    const items = cart.reduce((t, it) => t + lineTotal(it), 0) + (pending ? lineTotal(draft) : 0);
    return (($('isExpress').checked ? items * EXPRESS : items) + ($('onSite').checked ? ON_SITE : 0));
  }

  function bar() {
    const pending = draft && draft.serviceId && step < 4;
    $('count').textContent = cart.length + (pending ? 1 : 0);
    $('total').textContent = rp(total());
    const b = $('next');
    const label = { 1: cart.length ? 'Lihat ringkasan' : 'Pilih barang dulu', 2: 'Lanjut', 3: 'Masukkan ke daftar', 4: 'Kirim booking' }[step];
    b.textContent = label;
    b.disabled = (step === 1 && !cart.length) || (step === 4 && !cart.length);
  }

  function start(key, pushHistory = true) {
    const cat = CATALOG.find((c) => c.key === key);
    if (!cat) return;
    draft = { cat, serviceId: null, itemName: '', qty: 1, addons: [] };
    show(2, pushHistory);
  }

  $('bookingForm').addEventListener('click', (e) => {
    const c = e.target.closest('[data-cat]');
    if (c) return start(c.dataset.cat, true);
    const g = e.target.closest('[data-go]');
    if (g) {
      const target = Number(g.dataset.go);
      if (target === 1) draft = null;
      return show(target, true);
    }
    const r = e.target.closest('[data-remove]');
    if (r) { cart.splice(Number(r.dataset.remove), 1); renderCart(); bar(); saveProgress(); }
  });
  $('backToStep3').addEventListener('click', () => {
    restoreLastItemToDraft();
    show(draft ? 3 : 1, true);
  });
  $('treatments').addEventListener('change', (e) => { draft.serviceId = Number(e.target.value); draft.addons = []; unit(); bar(); saveProgress(); });
  $('itemName').addEventListener('input', (e) => { draft.itemName = e.target.value; $('itemName').removeAttribute('aria-invalid'); $('itemHelp').textContent = ''; saveProgress(); });
  $('itemQty').addEventListener('input', (e) => {
    const raw = Number(e.target.value);
    if (e.target.validity.rangeOverflow) {
      $('itemHelp').textContent = 'Jumlah maksimal 500.';
    } else if (e.target.validity.rangeUnderflow) {
      $('itemHelp').textContent = 'Jumlah minimal ' + e.target.min + '.';
    } else {
      $('itemHelp').textContent = '';
      draft.qty = raw || 1;
    }
    bar();
    saveProgress();
  });
  $('itemQty').addEventListener('change', () => { if (qtyValid()) unit(); bar(); saveProgress(); });
  $('addons').addEventListener('change', () => { draft.addons = [...document.querySelectorAll('#addons input:checked')].map((x) => Number(x.value)); bar(); saveProgress(); });
  ['speedRegular', 'isExpress'].forEach((id) => $(id).addEventListener('change', () => { bar(); saveProgress(); }));
  $('onSite').addEventListener('change', () => { syncOnSite(); bar(); saveProgress(); });
  $('branch').addEventListener('change', () => { syncBranch(); saveProgress(); });
  ['cName', 'cEmail', 'cWa', 'notes','visitAddress','visitAt'].forEach((id) => $(id).addEventListener('input', saveProgress));

  window.addEventListener('popstate', (e) => {
    const target = Number(e.state && e.state.bookingStep);
    if (!target || target < 1 || target > 4) return;
    if (target === 4) {
      commitDraft();
      return show(cart.length ? 4 : 1, false);
    }
    if (target === 3) {
      restoreLastItemToDraft();
      return show(draft && draft.serviceId ? 3 : 1, false);
    }
    if (target === 2) {
      restoreLastItemToDraft();
      return show(draft ? 2 : 1, false);
    }
    show(1, false);
  });

  $('next').addEventListener('click', () => {
    if (step === 1 && cart.length) return show(4, true);
    if (step === 2) {
      if (!draft.serviceId) { $('itemHelp').textContent = 'Pilih salah satu treatment di atas.'; return; }
      if (!draft.itemName.trim()) { $('itemName').setAttribute('aria-invalid', 'true'); $('itemHelp').textContent = 'Isi nama atau merek barang.'; $('itemName').focus(); return; }
      if (!$('itemQty').reportValidity()) return;
      return show(3, true);
    }
    if (step === 3) {
      commitDraft();
      return show(4, true);
    }
    if (step === 4 && $('bookingForm').reportValidity()) {
      // Keranjang dikirim ke server sebagai items[i][service_id], items[i][item_name], items[i][qty], items[i][addons][].
      $('hidden').innerHTML = cart.map((it, i) => `<input type="hidden" name="items[${i}][service_id]" value="${it.serviceId}">`
        + `<input type="hidden" name="items[${i}][item_name]" value="${esc(it.itemName)}">`
        + `<input type="hidden" name="items[${i}][qty]" value="${it.qty}">`
        + it.addons.map((a) => `<input type="hidden" name="items[${i}][addons][]" value="${a}">`).join('')).join('');
      saveProgress();
      $('next').disabled = true;
      $('next').textContent = 'Memproses booking';
      $('bookingForm').submit();
    }
  });

  const savedStep = restoreProgress();
  syncBranch();
  const k = new URLSearchParams(location.search).get('kategori');
  try { history.replaceState({ bookingStep: 1 }, ''); } catch {}

  if (HAS_OLD_INPUT && cart.length) {
    show(4, true);
  } else if (k && CATALOG.some((c) => c.key === k)) {
    start(k, true);
  } else if (savedStep === 4 && cart.length) {
    try { history.pushState({ bookingStep: 2 }, ''); history.pushState({ bookingStep: 3 }, ''); } catch {}
    show(4, true);
  } else if (savedStep === 3 && draft && draft.serviceId) {
    try { history.pushState({ bookingStep: 2 }, ''); } catch {}
    show(3, true);
  } else if (savedStep === 2 && draft) {
    show(2, true);
  } else {
    show(1, false);
  }
}
</script>
@endpush
