@extends('layouts.panel')

@section('title', 'Pesanan')
@section('heading', 'Pesanan')
@section('subheading', 'Cari, saring, dan urutkan semua booking.')
@section('actions')
    <a class="btn" href="{{ route('admin.orders.create') }}">Input pesanan</a>
@endsection

@section('content')
{{-- Pencarian, filter, dan urutan --}}
<form method="GET" class="card mb-6 grid gap-4 sm:grid-cols-2 lg:grid-cols-[minmax(0,2fr)_repeat(3,minmax(0,1fr))_auto] lg:items-end">
    <div class="field">
        <label class="label" for="q">Cari</label>
        <input class="input" id="q" name="q" type="search" value="{{ request('q') }}" placeholder="Kode, nama, WhatsApp, atau email">
    </div>
    <div class="field">
        <label class="label" for="status">Status</label>
        <select class="input" id="status" name="status">
            <option value="">Semua</option>
            @foreach ($statuses as $key => $label)
                <option value="{{ $key }}" @selected(request('status') === $key)>{{ $label }}</option>
            @endforeach
        </select>
    </div>
    <div class="field">
        <label class="label" for="bayar">Pembayaran</label>
        <select class="input" id="bayar" name="bayar">
            <option value="">Semua</option>
            @foreach ($paymentStatuses as $key => $label)
                <option value="{{ $key }}" @selected(request('bayar') === $key)>{{ $label }}</option>
            @endforeach
        </select>
    </div>
    <div class="field">
        <label class="label" for="urut">Urutkan</label>
        <select class="input" id="urut" name="urut">
            @foreach ($sorts as $key => $label)
                <option value="{{ $key }}" @selected(request('urut', 'terbaru') === $key)>{{ $label }}</option>
            @endforeach
        </select>
    </div>
    @if(auth()->user()->isOwner()) @include('partials.branch-picker',['all'=>true,'branch'=>request('branch')]) @endif
    @foreach(['dari','sampai'] as $field)
    <label class="field">{{ ucfirst($field) }}<input class="input" type="date" name="{{ $field }}" value="{{ request($field) }}"></label>
    @endforeach
    <div class="flex gap-3">
        <button class="btn" type="submit">Terapkan</button>
        @if (request()->hasAny(['q', 'status', 'bayar', 'urut']))
            <a class="btn-text" href="{{ route('admin.orders.index') }}">Reset</a>
        @endif
    </div>
</form>

<p class="mb-3 text-sm text-muted">{{ $orders->total() }} pesanan ditemukan.</p>
@include('partials.order-table', ['orders' => $orders, 'routeName' => 'admin.orders.show', 'showCustomer' => true])
{{ $orders->links() }}
@endsection
