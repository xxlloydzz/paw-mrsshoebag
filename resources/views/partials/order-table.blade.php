{{-- Tabel pesanan. Variabel: $orders, $routeName, $showCustomer (opsional) --}}
@if ($orders->isEmpty())
    <p class="well text-muted">Belum ada pesanan yang cocok.</p>
@else
    <div class="table-wrap">
        <table class="table restack">
            <thead>
                <tr>
                    <th>Kode</th>
                    @if ($showCustomer ?? false)<th>Customer</th>@endif
                    <th>Barang</th><th>Status</th><th>Pembayaran</th><th class="text-right">Total</th><th class="text-right">Tanggal</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($orders as $order)
                    @php $link = $routeName === 'customer.orders.show' ? $order->link('show') : route($routeName, $order); @endphp
                    <tr>
                        <td data-l="Kode" class="wide"><a class="num font-bold whitespace-nowrap underline underline-offset-4" href="{{ $link }}">{{ $order->code }}</a></td>
                        @if ($showCustomer ?? false)
                            <td data-l="Customer">{{ $order->customer_name }}<span class="sub">+{{ $order->whatsapp }}</span></td>
                        @endif
                        <td data-l="Barang">{{ $order->items->pluck('item_name')->take(2)->join(', ') }}@if ($order->items->count() > 2), dan {{ $order->items->count() - 2 }} lagi @endif<span class="sub">{{ $order->items->pluck('service_name')->unique()->take(2)->join(', ') }}</span></td>
                        <td data-l="Status">@include('partials.status-badge', ['order' => $order])</td>
                        <td data-l="Pembayaran">@include('partials.payment-badge', ['order' => $order])</td>
                        <td data-l="Total" class="num md:text-right">@rupiah($order->total)</td>
                        <td data-l="Tanggal" class="num md:text-right">{{ $order->created_at->format('d/m/Y') }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
@endif
