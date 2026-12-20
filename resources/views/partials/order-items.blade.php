{{-- Rincian barang & total. Variabel: $order --}}
<div class="table-wrap">
    <table class="table restack">
        <thead>
            <tr><th>Barang</th><th>Treatment</th><th class="text-right">Jumlah</th><th class="text-right">Subtotal</th></tr>
        </thead>
        <tbody>
            @foreach ($order->items as $item)
                <tr>
                    <td data-l="Barang" class="wide font-bold">{{ $item->item_name }}</td>
                    <td data-l="Treatment" class="wide">{{ $item->service_name }}@if ($item->addons)<span class="sub">ditambah {{ $item->addonsLabel() }}</span>@endif</td>
                    <td data-l="Jumlah" class="num md:text-right">{{ $item->qtyLabel() }}</td>
                    <td data-l="Subtotal" class="num md:text-right">@rupiah($item->subtotal)</td>
                </tr>
            @endforeach
        </tbody>
        <tfoot class="text-sm">
            @if ($order->is_express)
                <tr><td colspan="3">Express, 2x harga</td><td class="num text-right">+ @rupiah($order->itemsTotal() * (config('laundry.express_multiplier') - 1))</td></tr>
            @endif
            @if ($order->on_site)
                <tr><td colspan="3">Dikerjakan di tempat</td><td class="num text-right">+ @rupiah(config('laundry.on_site_fee'))</td></tr>
            @endif
            <tr class="text-base font-bold"><td colspan="3" class="border-t-2 border-ink pt-3">Total</td><td class="num border-t-2 border-ink pt-3 text-right">@rupiah($order->total)</td></tr>
        </tfoot>
    </table>
</div>
