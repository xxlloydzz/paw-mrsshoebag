{{-- Progres pesanan. Variabel: $order --}}
@php
    $steps = ['menunggu_konfirmasi', 'dikonfirmasi', 'diproses', 'siap_diambil', 'selesai'];
    $current = array_search($order->status, $steps);
@endphp
@if ($order->status === 'dibatalkan')
    <p class="note">Pesanan ini dibatalkan.</p>
@else
    <ol class="steps">
        @foreach ($steps as $i => $step)
            <li class="{{ $i < $current ? 'done' : ($i === $current ? 'now' : '') }}">{{ \App\Models\Order::STATUSES[$step] }}</li>
        @endforeach
    </ol>
@endif
