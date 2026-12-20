@extends('layouts.app')

@section('title', 'Pesanan saya')
@section('heading', 'Pesanan saya')
@section('subheading', 'Status cucian dan pembayaran semua booking-mu.')
@section('actions')
    <a class="btn" href="{{ route('customer.orders.create') }}">Booking baru</a>
@endsection

@section('content')
<dl class="mb-8 grid grid-cols-2 gap-4 lg:grid-cols-4">
    @foreach ([['Belum dibayar', $unpaidOrders], ['Sedang berjalan', $activeOrders], ['Selesai', $doneOrders]] as [$label, $value])
        <div class="well"><dt class="text-sm text-muted">{{ $label }}</dt><dd class="num mt-1 font-display text-4xl">{{ $value }}</dd></div>
    @endforeach
    <div class="well col-span-2 lg:col-span-1"><dt class="text-sm text-muted">Total belanja</dt><dd class="num mt-1 font-display text-3xl">@rupiah($totalSpent)</dd></div>
</dl>

<form method="GET" class="mb-6 flex flex-wrap items-end gap-4">
    <div class="field">
        <label class="label" for="status">Status</label>
        <select class="input" id="status" name="status">
            <option value="">Semua status</option>
            @foreach (\App\Models\Order::STATUSES as $key => $label)
                <option value="{{ $key }}" @selected(request('status') === $key)>{{ $label }}</option>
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
    <button class="btn-quiet" type="submit">Terapkan</button>
</form>

@include('partials.order-table', ['orders' => $orders, 'routeName' => 'customer.orders.show'])
{{ $orders->links() }}
@endsection
