<?php

namespace App\Services;

use App\Models\Order;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

// Integrasi Payment Gateway Xendit (Invoice API v2 + verifikasi webhook).
class XenditService
{
    public static function isConfigured(): bool
    {
        return filled(config('services.xendit.secret_key'));
    }

    public static function verifyWebhookToken(?string $token): bool
    {
        $expected = (string) config('services.xendit.webhook_token', '');

        return $expected !== '' && is_string($token) && $token !== '' && hash_equals($expected, $token);
    }

    // Pastikan URL redirect benar-benar domain resmi Xendit di atas HTTPS (cegah open redirect).
    public static function isAllowedRedirectUrl(string $url): bool
    {
        $parts = parse_url($url);
        if (! is_array($parts) || strtolower((string) ($parts['scheme'] ?? '')) !== 'https') {
            return false;
        }

        $host = strtolower((string) ($parts['host'] ?? ''));

        return $host === 'xendit.co' || str_ends_with($host, '.xendit.co');
    }

    private static function baseUrl(): string
    {
        return rtrim((string) config('services.xendit.base_url', 'https://api.xendit.co'), '/');
    }

    private static function secretKey(): string
    {
        return (string) config('services.xendit.secret_key', '');
    }

    // Ambil status invoice terkini langsung dari server Xendit (server-to-server).
    public static function getInvoice(string $invoiceId): ?array
    {
        if (! self::isConfigured() || trim($invoiceId) === '') {
            return null;
        }

        try {
            $response = Http::withBasicAuth(self::secretKey(), '')
                ->acceptJson()
                ->timeout(15)
                ->get(self::baseUrl().'/v2/invoices/'.rawurlencode($invoiceId));

            if ($response->successful()) {
                $data = $response->json();

                return is_array($data) ? $data : null;
            }

            Log::warning('xendit.get_invoice_failed', [
                'invoice_id' => $invoiceId,
                'http_status' => $response->status(),
            ]);
        } catch (\Throwable $e) {
            Log::warning('xendit.get_invoice_exception', [
                'invoice_id' => $invoiceId,
                'message' => $e->getMessage(),
            ]);
        }

        return null;
    }

    public static function expirePending(Order $order): void
    {
        if (! $order->xendit_invoice_id || ! $order->xendit_invoice_url) {
            return;
        }
        $expired = false;
        if (self::isConfigured()) {
            try {
                $response = Http::withBasicAuth(self::secretKey(), '')->timeout(10)
                    ->post(self::baseUrl().'/invoices/'.rawurlencode($order->xendit_invoice_id).'/expire!');
                $expired = $response->successful() && $response->json('status') === 'EXPIRED';
            } catch (ConnectionException) {
                // Konfirmasi kondisi terakhir sebelum mengizinkan perubahan lokal.
            }
            $expired = $expired || (self::getInvoice($order->xendit_invoice_id)['status'] ?? null) === 'EXPIRED';
        }
        if (! $expired) {
            throw ValidationException::withMessages(['status' => 'Tagihan online belum dapat ditutup. Cek pembayaran lalu coba lagi.']);
        }
        $order->update(['xendit_invoice_url' => null]);
    }

    public static function cancelPayment(Order $order): void
    {
        if ($order->payment_status !== 'lunas') {
            self::expirePending($order);

            return;
        }
        self::queueRefund($order, $order->payment_method === 'kasir' ? 'kasir-'.$order->id : ($order->xendit_invoice_id ?: $order->code), $order->total, $order->xendit_payment_request_id);
    }

    public static function queueRefund(Order $order, string $ref, int $amount, ?string $requestId = null): void
    {
        if (! DB::table('refunds')->where('reference', $ref)->exists()) {
            DB::table('refunds')->insert([
                'order_id' => $order->id, 'reference' => $ref, 'amount' => $amount, 'payment_request_id' => $requestId,
                'created_at' => now(), 'updated_at' => now(),
            ]);
            $order->recordEvent('Menunggu refund Rp '.number_format($amount, 0, ',', '.'));
        }
    }

    // Buat invoice Xendit baru atau pakai ulang invoice PENDING yang nominalnya masih sama.
    public static function createOrReuseInvoice(Order $order): array
    {
        if (! self::isConfigured()) {
            return ['ok' => false, 'message' => 'Pembayaran online Xendit belum diaktifkan di server ini.'];
        }

        try {
            return Cache::lock("xendit:create-invoice:{$order->id}", 60)->block(5, fn () => DB::transaction(function () use ($order) {
                $order = Order::lockForUpdate()->findOrFail($order->id);

                if (! $order->canPay()) {
                    if ($order->payment_status === 'lunas') {
                        return ['ok' => true, 'already_paid' => true, 'invoice_url' => null, 'invoice_id' => $order->xendit_invoice_id];
                    }

                    return ['ok' => false, 'message' => 'Pesanan ini tidak dalam status yang dapat dibayar.'];
                }

                return self::createOrReuseInvoiceLocked($order);
            }));
        } catch (LockTimeoutException) {
            return ['ok' => false, 'message' => 'Tagihan Xendit sedang disiapkan. Tunggu beberapa detik lalu coba lagi.'];
        }
    }

    private static function createOrReuseInvoiceLocked(Order $order): array
    {
        $order->loadMissing('items');

        // Pakai ulang invoice lama jika nominal belum berubah dan statusnya masih PENDING.
        if (
            $order->xendit_invoice_id
            && $order->xendit_invoice_url
            && (int) $order->xendit_invoice_amount === (int) $order->total
        ) {
            $existing = self::getInvoice($order->xendit_invoice_id);
            $existingStatus = strtoupper((string) ($existing['status'] ?? ''));

            if (in_array($existingStatus, ['PAID', 'SETTLED'], true)) {
                $sync = self::markPaidFromPayload($order, $existing);
                if (! in_array($sync['status'], ['paid', 'already_paid'], true)) {
                    return ['ok' => false, 'message' => 'Nominal atau status pembayaran tidak sesuai. Hubungi toko.'];
                }
                if ($sync['status'] === 'paid') {
                    self::notifyPaidSafely($order);
                }

                return [
                    'ok' => true,
                    'already_paid' => true,
                    'invoice_url' => null,
                    'invoice_id' => $existing['id'] ?? $order->xendit_invoice_id,
                ];
            }

            if ($existingStatus === 'PENDING' && filled($existing['invoice_url'] ?? $order->xendit_invoice_url)) {
                $url = (string) ($existing['invoice_url'] ?? $order->xendit_invoice_url);
                if (self::isAllowedRedirectUrl($url)) {
                    return [
                        'ok' => true,
                        'already_paid' => false,
                        'invoice_url' => $url,
                        'invoice_id' => (string) ($existing['id'] ?? $order->xendit_invoice_id),
                    ];
                }
            }
            if ($existingStatus !== 'EXPIRED') {
                return ['ok' => false, 'message' => 'Tagihan sebelumnya belum dapat diperiksa. Coba lagi nanti.'];
            }
        } elseif ($order->xendit_invoice_url) {
            self::expirePending($order);
        }

        $externalId = $order->xendit_external_id
            ? ($order->code.'-'.now()->timestamp)
            : $order->code;

        $payload = [
            'external_id' => $externalId,
            'amount' => (int) $order->total,
            'currency' => 'IDR',
            'description' => 'Pembayaran Booking '.$order->code.' - '.config('laundry.name'),
            'invoice_duration' => max(300, (int) config('services.xendit.invoice_duration', 86400)),
            'success_redirect_url' => route('customer.orders.show', [
                'order' => $order,
                't' => $order->access_token,
                'payment' => 'success',
            ]),
            'failure_redirect_url' => route('customer.orders.pay', [
                'order' => $order,
                't' => $order->access_token,
                'payment' => 'failed',
            ]),
            'items' => self::buildInvoiceItems($order),
        ];

        if ($order->email) {
            $payload['payer_email'] = $order->email;
        }

        $customer = array_filter([
            'given_names' => $order->customer_name,
            'email' => $order->email,
            'mobile_number' => $order->whatsapp ? ('+'.ltrim($order->whatsapp, '+')) : null,
        ]);
        if ($customer !== []) {
            $payload['customer'] = $customer;
        }

        try {
            $response = Http::withBasicAuth(self::secretKey(), '')
                ->acceptJson()
                ->asJson()
                ->timeout(15)
                ->post(self::baseUrl().'/v2/invoices', $payload);

            if (! $response->successful()) {
                Log::warning('xendit.create_invoice_failed', [
                    'order_id' => $order->id,
                    'order_code' => $order->code,
                    'http_status' => $response->status(),
                    'error_code' => $response->json('error_code'),
                ]);

                return [
                    'ok' => false,
                    'message' => 'Gagal menghubungi layanan pembayaran Xendit. Coba lagi beberapa saat atau pilih Bayar nanti di toko.',
                ];
            }

            $data = $response->json();
            $invoiceId = (string) ($data['id'] ?? '');
            $invoiceUrl = (string) ($data['invoice_url'] ?? '');

            if ($invoiceId === '' || ! self::isAllowedRedirectUrl($invoiceUrl)) {
                Log::warning('xendit.create_invoice_invalid_response', [
                    'order_id' => $order->id,
                    'order_code' => $order->code,
                ]);

                return [
                    'ok' => false,
                    'message' => 'Respons pembayaran Xendit tidak lengkap. Silakan coba lagi.',
                ];
            }

            $order->update([
                'payment_method' => 'xendit',
                'xendit_invoice_id' => $invoiceId,
                'xendit_external_id' => $externalId,
                'xendit_invoice_url' => $invoiceUrl,
                'xendit_invoice_amount' => (int) $order->total,
            ]);

            Log::info('audit.xendit_invoice_created', [
                'order_id' => $order->id,
                'order_code' => $order->code,
                'invoice_id' => $invoiceId,
                'amount' => (int) $order->total,
            ]);

            return [
                'ok' => true,
                'already_paid' => false,
                'invoice_url' => $invoiceUrl,
                'invoice_id' => $invoiceId,
            ];
        } catch (\Throwable $e) {
            Log::warning('xendit.create_invoice_exception', [
                'order_id' => $order->id,
                'order_code' => $order->code,
                'message' => $e->getMessage(),
            ]);

            return [
                'ok' => false,
                'message' => 'Koneksi ke Xendit sedang bermasalah. Silakan coba lagi atau pilih Bayar nanti di toko.',
            ];
        }
    }

    // Sinkronisasi status pembayaran langsung dari server Xendit (fallback saat customer redirect kembali).
    // Menggunakan cooldown cache agar refresh berulang tidak membanjiri API Xendit.
    public static function syncOrderPayment(Order $order, bool $force = false): bool
    {
        if (
            ! self::isConfigured()
            || ! $order->xendit_invoice_id
            || $order->payment_status === 'lunas'
            || $order->status === 'dibatalkan'
        ) {
            return false;
        }

        $cooldownKey = "xendit:sync-cooldown:{$order->id}";
        if ($force) {
            if (! Cache::add("xendit:sync-force:{$order->id}", 1, 3)) {
                return false;
            }
            Cache::put($cooldownKey, 1, 15);
        } elseif (! Cache::add($cooldownKey, 1, 15)) {
            return false;
        }

        $invoice = self::getInvoice($order->xendit_invoice_id);
        if (! $invoice) {
            return false;
        }

        $status = strtoupper((string) ($invoice['status'] ?? ''));

        if (in_array($status, ['PAID', 'SETTLED'], true)) {
            $result = self::markPaidFromPayload($order, $invoice);
            if ($result['status'] === 'paid') {
                self::notifyPaidSafely($order);

                return true;
            }
        } elseif ($status === 'EXPIRED' && $order->xendit_invoice_url !== null) {
            Order::whereKey($order->id)->where('xendit_invoice_id', $order->xendit_invoice_id)->where('payment_status', 'belum_bayar')->update(['xendit_invoice_url' => null]);
        }

        return false;
    }

    // Tandai pesanan lunas secara atomik & idempotent setelah verifikasi status dan nominal Xendit.
    public static function markPaidFromPayload(Order $order, array $payload): array
    {
        $status = strtoupper((string) ($payload['status'] ?? ''));
        if (! in_array($status, ['PAID', 'SETTLED'], true)) {
            return ['status' => 'ignored'];
        }

        $reportedRaw = $payload['paid_amount'] ?? $payload['amount'] ?? null;
        $reportedAmount = is_numeric($reportedRaw) ? (int) round((float) $reportedRaw) : null;
        $invoiceId = isset($payload['id']) ? (string) $payload['id'] : null;

        return DB::transaction(function () use ($order, $payload, $reportedAmount, $invoiceId) {
            $locked = Order::whereKey($order->id)->lockForUpdate()->firstOrFail();

            $reference = $invoiceId ?: ($locked->xendit_invoice_id ?: $locked->code);
            if ($reportedAmount > 0 && ($locked->status === 'dibatalkan'
                || ($locked->payment_status === 'lunas' && ($locked->payment_method === 'kasir' || $reference !== $locked->xendit_invoice_id)))) {
                self::queueRefund($locked, $reference, $reportedAmount, $payload['payment_request_id'] ?? null);

                return ['status' => 'refund_pending'];
            }
            if ($locked->payment_status === 'lunas') {
                return ['status' => 'already_paid'];
            }

            if ($locked->status === 'dibatalkan') {
                Log::warning('audit.xendit_paid_cancelled_order', [
                    'order_id' => $locked->id,
                    'order_code' => $locked->code,
                    'invoice_id' => $invoiceId,
                ]);

                return ['status' => 'cancelled'];
            }

            if ($reportedAmount === null || $reportedAmount <= 0 || $reportedAmount !== (int) $locked->total) {
                if ($reportedAmount > 0 && $invoiceId && $locked->xendit_invoice_id === $invoiceId) {
                    self::queueRefund($locked, $reference, $reportedAmount, $payload['payment_request_id'] ?? null);
                }
                Log::warning('audit.xendit_amount_mismatch', [
                    'order_id' => $locked->id,
                    'order_code' => $locked->code,
                    'invoice_id' => $invoiceId,
                    'expected' => (int) $locked->total,
                    'received' => $reportedAmount,
                ]);

                return ['status' => 'amount_mismatch'];
            }

            if ($invoiceId && $locked->xendit_invoice_id && $invoiceId !== $locked->xendit_invoice_id) {
                self::queueRefund($locked, $reference, $reportedAmount, $payload['payment_request_id'] ?? null);

                return ['status' => 'refund_pending'];
            }
            if ($locked->status === 'menunggu_konfirmasi' || $locked->needs_quote) {
                self::queueRefund($locked, $reference, $reportedAmount, $payload['payment_request_id'] ?? null);
                $locked->update(['status' => 'dibatalkan', 'xendit_invoice_url' => null]);

                return ['status' => 'refund_pending'];
            }

            $channel = trim((string) ($payload['payment_channel'] ?? $payload['payment_method'] ?? 'XENDIT'));
            $channel = mb_substr($channel !== '' ? $channel : 'XENDIT', 0, 60);

            $paidAt = now();
            if (! empty($payload['paid_at'])) {
                try {
                    // Xendit mengirim timestamp ISO-8601 dalam UTC (Z); konversi ke zona waktu aplikasi (WIB)
                    // sebelum disimpan ke kolom DATETIME agar konsisten dengan created_at.
                    $paidAt = Carbon::parse((string) $payload['paid_at'])
                        ->setTimezone(config('app.timezone', 'Asia/Jakarta'));
                } catch (\Throwable) {
                    $paidAt = now();
                }
            }

            $locked->update([
                'payment_status' => 'lunas',
                'payment_method' => 'xendit',
                'xendit_invoice_id' => $invoiceId ?: $locked->xendit_invoice_id,
                'xendit_payment_channel' => $channel,
                'xendit_payment_request_id' => $payload['payment_request_id'] ?? null,
                'paid_at' => $paidAt,
            ]);

            Log::info('audit.xendit_payment_paid', [
                'order_id' => $locked->id,
                'order_code' => $locked->code,
                'invoice_id' => $invoiceId,
                'amount' => $reportedAmount,
                'channel' => $channel,
            ]);

            return ['status' => 'paid'];
        });
    }

    public static function notifyPaidSafely(Order $order): void
    {
        try {
            OrderNotifier::notify($order->fresh('items'), 'Pembayaran diterima');
        } catch (\Throwable $e) {
            Log::warning('xendit.notify_paid_failed', [
                'order_id' => $order->id,
                'message' => $e->getMessage(),
            ]);
        }
    }

    // Susun rincian item invoice dengan jumlah total yang selalu persis sama dengan $order->total.
    private static function buildInvoiceItems(Order $order): array
    {
        $items = [];
        $sum = 0;

        foreach ($order->items as $item) {
            $subtotal = (int) $item->subtotal;
            if ($subtotal <= 0) {
                $sum = -1;
                break;
            }
            $name = mb_substr($item->item_name.' - '.$item->service_name.' ('.$item->qtyLabel().')', 0, 250);
            $items[] = [
                'name' => $name,
                'quantity' => 1,
                'price' => $subtotal,
            ];
            $sum += $subtotal;
        }

        if ($sum > 0 && $order->is_express) {
            $extra = $order->itemsTotal() * max(0, (int) config('laundry.express_multiplier', 2) - 1);
            if ($extra > 0) {
                $items[] = ['name' => 'Layanan Express (2x harga)', 'quantity' => 1, 'price' => $extra];
                $sum += $extra;
            }
        }

        if ($sum > 0 && $order->on_site) {
            $fee = (int) config('laundry.on_site_fee', 100000);
            if ($fee > 0) {
                $items[] = ['name' => 'Home Service (dikerjakan di lokasi)', 'quantity' => 1, 'price' => $fee];
                $sum += $fee;
            }
        }

        if ($sum !== (int) $order->total || $items === []) {
            return [[
                'name' => 'Treatment '.$order->code.' - '.config('laundry.name'),
                'quantity' => 1,
                'price' => (int) $order->total,
            ]];
        }

        return $items;
    }
}
