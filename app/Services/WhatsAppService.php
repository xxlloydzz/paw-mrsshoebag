<?php

namespace App\Services;

use App\Models\Order;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class WhatsAppService
{
    public const INVALID_MESSAGE = 'Nomor WhatsApp tidak valid. Contoh: 081234567890';

    // Validasi ketat: hanya karakter telepon yang diizinkan, dan hasil normalisasinya 9-15 digit valid.
    public static function isValid(string $number): bool
    {
        $trimmed = trim($number);
        if (! preg_match('/^[0-9+\-\s()]{9,20}$/', $trimmed)) {
            return false;
        }

        $normalized = self::normalize($trimmed);

        return (bool) preg_match('/^(?:62[1-9][0-9]{7,13}|(?!62)[1-9][0-9]{8,14})$/', $normalized);
    }

    // Rule validasi konsisten untuk registrasi, booking, profil, dan data akun.
    public static function validationRule(): \Closure
    {
        return static function (string $attribute, mixed $value, \Closure $fail): void {
            if (! is_string($value) || ! self::isValid($value)) {
                $fail(self::INVALID_MESSAGE);
            }
        };
    }

    // Ubah "0812-3456 789" atau "+62812..." menjadi "62812..."
    public static function normalize(string $number): string
    {
        $n = preg_replace('/\D/', '', $number);

        if (str_starts_with($n, '0')) {
            $n = '62'.substr($n, 1);
        } elseif (str_starts_with($n, '8')) {
            $n = '62'.$n;
        }

        return $n;
    }

    // Link wa.me yang langsung membuka chat WhatsApp dengan pesan terisi.
    public static function link(string $number, string $message): string
    {
        return 'https://wa.me/'.self::normalize($number).'?text='.rawurlencode($message);
    }

    // Isi pesan WhatsApp untuk customer, sesuai status pesanan.
    public static function messageForCustomer(Order $order): string
    {
        $order->loadMissing('items');
        $shop = config('laundry.name');

        $lines = [];
        $lines[] = "Halo kak {$order->customer_name} 👋";
        $lines[] = '';

        $lines[] = match ($order->status) {
            'menunggu_konfirmasi' => "Terima kasih sudah booking di *{$shop}*. Booking kakak sudah kami terima.",
            'dikonfirmasi' => "Pesanan kakak di *{$shop}* sudah *DIKONFIRMASI* ✅",
            'diproses' => 'Barang kakak sedang *dicuci* 🧼',
            'siap_diambil' => 'Barang kakak sudah *SELESAI* dan siap diambil / diantar ✨',
            'selesai' => "Pesanan kakak sudah *selesai*. Terima kasih sudah mempercayakan barangnya ke {$shop} 🙏",
            'dibatalkan' => 'Mohon maaf, pesanan kakak *dibatalkan*.',
            default => "Status pesanan kakak: {$order->statusLabel()}",
        };

        $lines[] = '';
        $lines[] = "No. Pesanan: *{$order->code}*";
        foreach ($order->items as $item) {
            $lines[] = "• {$item->item_name} ({$item->service_name}) x{$item->qtyLabel()}"
                .($item->addons ? ' + '.$item->addonsLabel() : '');
        }
        if ($order->is_express) {
            $lines[] = '+ Express (2x harga)';
        }
        if ($order->on_site) {
            $lines[] = '+ Home Service / dikerjakan di lokasi (Rp '.number_format(config('laundry.on_site_fee'), 0, ',', '.').')';
        }
        $lines[] = 'Total: *Rp '.number_format($order->total, 0, ',', '.').'*';
        $lines[] = 'Pembayaran: '.$order->paymentLabel();

        if ($order->estimated_done && ! in_array($order->status, ['selesai', 'dibatalkan'])) {
            $lines[] = 'Estimasi selesai: '.$order->estimated_done->translatedFormat('d F Y');
        }
        if ($order->admin_note) {
            $lines[] = '';
            $lines[] = 'Catatan: '.$order->admin_note;
        }

        $lines[] = '';
        if ($order->payment_status === 'lunas' && $order->status !== 'dibatalkan') {
            $lines[] = 'Invoice PDF: '.$order->link('invoice');
        }
        if ($order->canPay()) {
            $lines[] = 'Bayar online: '.$order->link('pay');
        }
        if ($order->needsDropOff()) {
            $lines[] = 'Silakan antar barang ke toko: '.$order->branchName();
        }
        $lines[] = 'Cek status pesanan: '.$order->link('show');

        return implode("\n", $lines);
    }

    // Pesan dari customer ke admin (dipakai tombol "Konfirmasi ke Admin").
    public static function messageForAdmin(Order $order): string
    {
        return 'Halo admin '.config('laundry.name').", saya {$order->customer_name} ingin konfirmasi pesanan *{$order->code}* "
            .'(total Rp '.number_format($order->total, 0, ',', '.').'). Terima kasih!';
    }

    // Kirim otomatis lewat Fonnte (hanya jika FONNTE_TOKEN diisi di .env).
    public static function send(string $number, string $message): bool
    {
        $token = config('laundry.fonnte_token');
        if (blank($token)) {
            return false;
        }

        try {
            $response = Http::withHeaders(['Authorization' => $token])
                ->asForm()
                ->timeout(10)
                ->post('https://api.fonnte.com/send', [
                    'target' => self::normalize($number),
                    'message' => $message,
                ]);

            return $response->successful();
        } catch (\Throwable $e) {
            Log::warning('Gagal kirim WhatsApp: '.$e->getMessage());

            return false;
        }
    }
}
