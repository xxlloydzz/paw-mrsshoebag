@extends('layouts.panel')

@section('title', 'Customer')
@section('heading', 'Customer')
@section('subheading', 'Pelanggan yang punya akun. Booking tanpa akun ada di menu Pesanan.')

@section('content')
<form method="GET" class="card mb-6 grid gap-4 sm:grid-cols-[minmax(0,2fr)_minmax(0,1fr)_auto] sm:items-end">
    <div class="field">
        <label class="label" for="q">Cari nama, email, atau WhatsApp</label>
        <input class="input" id="q" name="q" type="search" value="{{ request('q') }}">
    </div>
    <div class="field">
        <label class="label" for="urut">Urutkan</label>
        <select class="input" id="urut" name="urut">
            @foreach ($sorts as $key => $label)
                <option value="{{ $key }}" @selected(request('urut', 'terbaru') === $key)>{{ $label }}</option>
            @endforeach
        </select>
    </div>
    <button class="btn" type="submit">Terapkan</button>
</form>

@if ($customers->isEmpty())
    <p class="well text-muted">Tidak ada customer yang cocok.</p>
@else
    <div class="table-wrap">
        <table class="table restack">
            <thead>
                <tr><th>Nama</th><th>Email</th><th>WhatsApp</th><th class="text-right">Pesanan</th><th class="text-right">Total belanja</th><th class="text-right">Daftar</th></tr>
            </thead>
            <tbody>
                @foreach ($customers as $customer)
                    <tr>
                        <td data-l="Nama" class="wide font-bold"><a class="underline underline-offset-4" href="{{ route('admin.orders.index', ['q' => $customer->email]) }}">{{ $customer->name }}</a></td>
                        <td data-l="Email" class="break-all">{{ $customer->email }}</td>
                        <td data-l="WhatsApp" class="num">{{ $customer->phone ? '+' . $customer->phone : 'Belum diisi' }}</td>
                        <td data-l="Pesanan" class="num md:text-right">{{ $customer->orders_count }}</td>
                        <td data-l="Total belanja" class="num md:text-right">@rupiah($customer->total_spent ?? 0)</td>
                        <td data-l="Daftar" class="num md:text-right">{{ $customer->created_at->format('d/m/Y') }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
    {{ $customers->links() }}
@endif
@endsection
