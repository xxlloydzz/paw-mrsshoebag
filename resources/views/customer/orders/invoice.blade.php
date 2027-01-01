<!doctype html>
<html lang="id"><head><meta charset="UTF-8"><title>Invoice {{ $order->code }}</title>
<style>
body{font:12px "DejaVu Sans",sans-serif;color:#192d29;margin:24px}
h1{font-size:25px;margin:0;color:#124a41}h2{font-size:16px}small{color:#45645c}
table{border-collapse:collapse;width:100%;margin:20px 0}th,td{text-align:left;padding:10px;border-bottom:1px solid #cedad6;vertical-align:top;word-wrap:break-word}
th{background:#e5f1ea}tr{page-break-inside:avoid}.right{text-align:right}.paid{float:right;color:#166343;font-weight:bold;background:#d8f2e0;padding:9px 18px}
</style></head><body>
<span class="paid">LUNAS</span>
@if(extension_loaded('gd'))<img src="data:image/png;base64,{{ base64_encode(file_get_contents(public_path('images/logo-dark.png'))) }}" width="152" alt="Logo">@endif
<h1>{{ config('laundry.name') }}</h1>
<p>{{ $order->branchName() }}<br>{{ $order->branchAddress() }}</p>
<h2>Invoice INV-{{ $order->code }}</h2>
<p>{{ $order->customer_name }} · +{{ $order->whatsapp }}<br>
Pesanan {{ $order->code }} · {{ $order->created_at->format('d/m/Y H:i') }} WIB<br>
Dibayar {{ $order->paid_at?->format('d/m/Y H:i') }} WIB · {{ $order->paymentMethodLabel() }}</p>
<table><thead><tr><th width="56%">Barang dan layanan</th><th>Jumlah</th><th class="right">Subtotal</th></tr></thead><tbody>
@foreach($order->items as $item)
<tr><td>{{ $item->item_name }}<br><small>{{ $item->service_name }} {{ collect($item->addons)->pluck('name')->join(', ') }}</small></td><td>{{ $item->qtyLabel() }}</td><td class="right">@rupiah($item->subtotal)</td></tr>
@endforeach
@php
$base = $order->itemsTotal();
$express = $order->is_express ? $base * (config('laundry.express_multiplier')-1) : 0;
$visit = $order->on_site ? config('laundry.on_site_fee') : 0;
@endphp
@foreach(['Express'=>$express,'Home Service'=>$visit,'Penyesuaian harga final'=>$order->total-$base-$express-$visit] as $label=>$amount)
@if($amount)<tr><td colspan="2">{{ $label }}</td><td class="right">@rupiah($amount)</td></tr>@endif
@endforeach
<tr><th colspan="2">Total dibayar</th><th class="right">@rupiah($order->total)</th></tr>
</tbody></table>
<p>Terima kasih sudah mempercayakan perawatan barang Anda kepada kami.</p>
</body></html>
