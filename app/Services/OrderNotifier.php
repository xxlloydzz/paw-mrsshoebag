<?php

namespace App\Services;

use App\Mail\OrderMail;
use App\Models\Order;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

// Mengirim konfirmasi pesanan ke email & WhatsApp customer.
class OrderNotifier
{
    public static function notify(Order $order, string $subject): array
    {
        $order->loadMissing('items');

        // 1. Email (pesanan yang diinput staf boleh tanpa email)
        $emailSent = false;
        if ($order->email) {
            try {
                Mail::to($order->email)->send(new OrderMail($order, $subject));
                $emailSent = true;
            } catch (\Throwable $e) {
                Log::error('Gagal kirim email pesanan ' . $order->code . ': ' . $e->getMessage());
            }
        }

        // 2. WhatsApp otomatis (kalau Fonnte aktif)
        $message = WhatsAppService::messageForCustomer($order);
        $waSent = WhatsAppService::send($order->whatsapp, $message);

        return [
            'email_sent' => $emailSent,
            'wa_sent' => $waSent,
            // Link manual: dipakai kalau WhatsApp otomatis tidak aktif
            'wa_link' => WhatsAppService::link($order->whatsapp, $message),
        ];
    }
}
