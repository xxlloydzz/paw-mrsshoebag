<!DOCTYPE html>
<html lang="id">
<head><meta charset="UTF-8"><title>{{ $headline }}</title></head>
<body style="margin:0;padding:24px;background:#7d623d;font-family:Arial,Helvetica,sans-serif;color:#1f1b18;">
<table width="100%" cellpadding="0" cellspacing="0" style="max-width:560px;margin:0 auto;background:#ffffff;border:1px solid #e7e5e4;border-radius:12px;">
    <tr>
        <td style="padding:24px 28px;border-bottom:1px solid #f0ece8;">
            <img src="{{ asset('images/logo-dark.png') }}" alt="Mrs. Shoe & Bag - Care and Treatment" height="44" style="display:block;height:44px;">
        </td>
    </tr>
    <tr>
        <td style="padding:28px;">
            <p style="margin:0 0 6px;">Halo {{ $order->customer_name }},</p>
            <h1 style="margin:0 0 16px;font-family:Arial,Helvetica,sans-serif;font-size:22px;">{{ $headline }}</h1>

            <table width="100%" cellpadding="0" cellspacing="0" style="font-size:14px;margin-bottom:16px;">
                <tr><td style="color:#78716c;padding:3px 0;">No. Pesanan</td><td align="right"><strong>{{ $order->code }}</strong></td></tr>
                <tr><td style="color:#78716c;padding:3px 0;">Status</td><td align="right"><strong>{{ $order->statusLabel() }}</strong></td></tr>
                <tr><td style="color:#78716c;padding:3px 0;">Pembayaran</td><td align="right">{{ $order->paymentMethodLabel() }} · {{ $order->paymentLabel() }}</td></tr>
                @if ($order->estimated_done && ! in_array($order->status, ['selesai', 'dibatalkan']))
                    <tr><td style="color:#78716c;padding:3px 0;">Estimasi selesai</td><td align="right">{{ $order->estimated_done->format('d/m/Y') }}</td></tr>
                @endif
                @if ($order->needsDropOff())
                    <tr><td style="color:#78716c;padding:3px 0;">Antar barang ke</td><td align="right">{{ $order->branchName() }}</td></tr>
                @endif
            </table>

            <table width="100%" cellpadding="0" cellspacing="0" style="font-size:14px;border-top:1px solid #f0ece8;">
                @foreach ($order->items as $item)
                    <tr>
                        <td style="padding:8px 0;border-bottom:1px solid #f5f5f4;">{{ $item->item_name }}<br><span style="color:#78716c;font-size:12px;">{{ $item->service_name }}@if ($item->addons) + {{ $item->addonsLabel() }}@endif × {{ $item->qtyLabel() }}</span></td>
                        <td align="right" style="padding:8px 0;border-bottom:1px solid #f5f5f4;">Rp {{ number_format($item->subtotal, 0, ',', '.') }}</td>
                    </tr>
                @endforeach
                @if ($order->is_express)
                    <tr><td style="padding:6px 0;color:#78716c;">Express (2x harga)</td><td align="right" style="color:#78716c;">Ya</td></tr>
                @endif
                @if ($order->on_site)
                    <tr><td style="padding:6px 0;color:#78716c;">Home Service (dikerjakan di lokasi)</td><td align="right" style="color:#78716c;">+ Rp {{ number_format(config('laundry.on_site_fee'), 0, ',', '.') }}</td></tr>
                @endif
                <tr>
                    <td style="padding:12px 0;"><strong>Total</strong></td>
                    <td align="right" style="padding:12px 0;font-size:18px;"><strong>Rp {{ number_format($order->total, 0, ',', '.') }}</strong></td>
                </tr>
            </table>

            @if ($order->admin_note)
                <p style="background:#f7f1e8;padding:12px;border-radius:8px;font-size:14px;"><strong>Catatan:</strong> {{ $order->admin_note }}</p>
            @endif

            <p style="margin:24px 0 0;">
                @if ($order->payment_status === 'lunas' && $order->status !== 'dibatalkan')
                    <a href="{{ $order->link('invoice') }}">Unduh invoice PDF</a>
                @endif
                @if ($order->canPay())
                    <a href="{{ $order->link('pay') }}" style="display:inline-block;background:#1a1309;color:#ffffff;text-decoration:none;padding:12px 22px;border-radius:8px;font-weight:bold;margin-right:8px;">Bayar Sekarang</a>
                @endif
                <a href="{{ $order->link('show') }}" style="display:inline-block;background:#7d623d;color:#ffffff;text-decoration:none;padding:12px 22px;border-radius:8px;font-weight:bold;">Lihat Pesanan</a>
            </p>
        </td>
    </tr>
    <tr>
        <td style="padding:18px 28px;border-top:1px solid #f0ece8;font-size:12px;color:#78716c;">
            {{ $order->branchName() }} · {{ $order->branchAddress() }} · WhatsApp: +{{ $order->branchWhatsApp() }}
        </td>
    </tr>
</table>
</body>
</html>
