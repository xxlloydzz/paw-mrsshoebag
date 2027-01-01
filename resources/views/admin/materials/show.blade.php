@extends('layouts.panel')

@section('title', $material->name)
@section('back')
    <a class="btn-text" href="{{ route('admin.materials.index',['branch'=>$branch]) }}">Semua bahan</a>
@endsection
@section('heading', $material->name)
@section('subheading', config('laundry.branches.'.$branch.'.name').' · Batas minimum ' . $material->qtyLabel($material->min_stock))
@section('actions')
    <span class="badge {{ $material->isLow() ? 'badge-stop' : 'badge-ok' }}">{{ $material->isLow() ? 'Menipis' : 'Aman' }}</span>
@endsection

@section('content')
<div class="grid items-start gap-6 xl:grid-cols-[minmax(0,8fr)_minmax(0,4fr)]">
    <section class="card" aria-labelledby="hist">
        <h2 id="hist" class="card-title">Riwayat stok</h2>
        @if ($movements->isEmpty())
            <p class="text-sm text-muted">Belum ada riwayat.</p>
        @else
            <div class="table-wrap">
                <table class="table restack">
                    <thead><tr><th>Tanggal</th><th>Jenis</th><th>Catatan</th><th class="text-right">Perubahan</th><th class="text-right">Sisa</th></tr></thead>
                    <tbody>
                        @foreach ($movements as $move)
                            <tr>
                                <td data-l="Tanggal" class="num">{{ $move->created_at->format('d/m/Y H.i') }}<span class="sub">{{ $move->user?->name ?? 'Sistem' }}</span></td>
                                <td data-l="Jenis">{{ $move->typeLabel() }}</td>
                                <td data-l="Catatan" class="wide">
                                    @if ($move->order)
                                        <a class="underline underline-offset-4" href="{{ route('admin.orders.show', $move->order) }}">{{ $move->note }}</a>
                                    @else
                                        {{ $move->note ?? '-' }}
                                    @endif
                                </td>
                                <td data-l="Perubahan" class="num font-bold whitespace-nowrap md:text-right">{{ $move->amountLabel() }}</td>
                                <td data-l="Sisa" class="num whitespace-nowrap md:text-right">{{ $material->qtyLabel($move->stock_after) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            {{ $movements->links() }}
        @endif
    </section>

    <aside class="grid gap-6">
        <section class="well" aria-labelledby="adj">
            <p class="text-sm text-muted">Sisa stok</p>
            <p class="num metric-val">{{ $material->qtyLabel($material->stock) }}</p>
            <h2 id="adj" class="card-title mt-6">Catat stok</h2>
            <form method="POST" action="{{ route('admin.materials.adjust', [$material,'branch'=>$branch]) }}" class="grid gap-4" novalidate>
                @csrf
                <div class="field">
                    <label class="label" for="type">Jenis</label>
                    <select class="input" id="type" name="type" @error('type') aria-invalid="true" @enderror>
                        @foreach ($types as $key => $label)
                            <option value="{{ $key }}" @selected(old('type') === $key)>{{ $label }}</option>
                        @endforeach
                    </select>
                    @error('type')<span class="error">{{ $message }}</span>@enderror
                </div>
                <div class="field">
                    <label class="label" for="qty">Jumlah ({{ $material->unit }})</label>
                    <input class="input num" id="qty" name="qty" type="number" inputmode="decimal" min="0" step="any" value="{{ old('qty') }}" required @error('qty') aria-invalid="true" @enderror>
                    @error('qty')<span class="error">{{ $message }}</span>@else<span class="help">Untuk hitung ulang, isi jumlah nyata di rak.</span>@enderror
                </div>
                <div class="field">
                    <label class="label" for="note">Catatan</label>
                    <input class="input" id="note" name="note" maxlength="200" value="{{ old('note') }}" placeholder="Contoh: belanja di toko kimia" @error('note') aria-invalid="true" @enderror>
                    @error('note')<span class="error">{{ $message }}</span>@enderror
                </div>
                <p><button class="btn" type="submit">{{ auth()->user()->isOwner() ? 'Simpan' : 'Ajukan ke admin' }}</button></p>
            </form>
        </section>

        <section class="well" aria-labelledby="used">
            <h2 id="used" class="card-title">Takaran per layanan</h2>
            @if ($material->services->isEmpty())
                <p class="text-sm text-muted">Belum dipakai layanan mana pun.{{ auth()->user()->isOwner() ? ' Atur takarannya di menu Layanan.' : '' }}</p>
            @else
                <ul class="grid gap-2 text-sm">
                    @foreach ($material->services as $service)
                        <li class="flex justify-between gap-3"><span>{{ $service->name }}</span><span class="num font-bold whitespace-nowrap">{{ $material->qtyLabel($service->pivot->qty) }}</span></li>
                    @endforeach
                </ul>
            @endif
        </section>
    </aside>
</div>
@endsection
