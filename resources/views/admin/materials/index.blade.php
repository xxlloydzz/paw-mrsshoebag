@extends('layouts.panel')

@section('title', 'Stok bahan')
@section('heading', 'Stok bahan')
@section('subheading', 'Stok berkurang otomatis saat pesanan mulai dikerjakan.')
@if (auth()->user()->isOwner())
    @section('actions')
        <a class="btn" href="{{ route('admin.materials.create',['branch'=>$branch]) }}">Tambah bahan</a>
    @endsection
@endif

@section('content')
@if($pending->isNotEmpty())
<section class="well mb-6"><h2 class="card-title">Menunggu persetujuan admin</h2>
@foreach($pending as $p)
<div class="mt-4"><strong>{{ $p->staff }} · {{ $p->branch }} · {{ $p->name }}</strong>
<p>{{ $p->type }} {{ $p->qty }} {{ $p->unit }} (saldo saat diajukan {{ $p->before }}) — {{ $p->note }}</p>
@if(auth()->user()->isOwner())
<form class="mt-2 flex gap-2" method="POST" action="{{ route('admin.stock.review',$p->id) }}">@csrf
<button class="btn" name="decision" value="disetujui">Setujui</button>
<button class="btn-quiet" name="decision" value="ditolak">Tolak</button></form>
@endif</div>
@endforeach</section>
@endif
<form method="GET" class="card mb-6 grid gap-4 sm:grid-cols-2 lg:grid-cols-[repeat(3,minmax(0,1fr))_auto] lg:items-end">
    <div class="field">
        <label class="label" for="q">Cari bahan</label>
        <input class="input" id="q" name="q" type="search" value="{{ request('q') }}" placeholder="Contoh: sabun">
    </div>
    <div class="field">
        <label class="label" for="stok">Kondisi stok</label>
        <select class="input" id="stok" name="stok">
            <option value="">Semua</option>
            <option value="menipis" @selected(request('stok') === 'menipis')>Menipis</option>
        </select>
    </div>
    <div class="field">
        <label class="label" for="urut">Urutkan</label>
        <select class="input" id="urut" name="urut">
            @foreach ($sorts as $key => $label)
                <option value="{{ $key }}" @selected(request('urut', 'nama') === $key)>{{ $label }}</option>
            @endforeach
        </select>
    </div>
    @if(auth()->user()->isOwner()) @include('partials.branch-picker') @endif
    <button class="btn" type="submit">Terapkan</button>
</form>

@if ($materials->isEmpty())
    <p class="well text-muted">Tidak ada bahan yang cocok.</p>
@else
    <div class="table-wrap">
        <table class="table restack">
            <thead>
                <tr><th>Bahan</th><th class="text-right">Sisa stok</th><th class="text-right">Batas minimum</th><th class="text-right">Dipakai di</th><th>Kondisi</th><th><span class="sr-only">Aksi</span></th></tr>
            </thead>
            <tbody>
                @foreach ($materials as $material)
                    <tr>
                        <td data-l="Bahan" class="wide font-bold">{{ $material->name }}</td>
                        <td data-l="Sisa stok" class="num font-bold whitespace-nowrap md:text-right">{{ $material->qtyLabel($material->stock) }}</td>
                        <td data-l="Batas minimum" class="num md:text-right">{{ $material->qtyLabel($material->min_stock) }}</td>
                        <td data-l="Dipakai di" class="num md:text-right">{{ $material->services_count }} layanan</td>
                        <td data-l="Kondisi"><span class="badge {{ $material->isLow() ? 'badge-stop' : 'badge-ok' }}">{{ $material->isLow() ? 'Menipis' : 'Aman' }}</span></td>
                        <td class="wide">
                            <div class="flex items-center gap-4">
                                <a class="btn-text text-sm whitespace-nowrap" href="{{ route('admin.materials.show', [$material,'branch'=>$branch]) }}">Catat stok</a>
                                @if (auth()->user()->isOwner())
                                    <a class="btn-text text-sm" href="{{ route('admin.materials.edit', $material) }}">Ubah</a>
                                    @include('partials.delete-button', ['action' => route('admin.materials.destroy', $material), 'name' => $material->name])
                                @endif
                            </div>
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
    {{ $materials->links() }}
@endif
@endsection
