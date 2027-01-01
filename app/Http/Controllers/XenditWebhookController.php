<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Services\XenditService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

// Menerima notifikasi pembayaran (webhook) otomatis dari server Xendit.
class XenditWebhookController extends Controller
{
    public function handle(Request $request): JsonResponse
    {
        if (! XenditService::verifyWebhookToken($request->header('x-callback-token'))) {
            Log::warning('audit.xendit_webhook_invalid_token', [
                'ip' => $request->ip(),
            ]);

            return response()->json(['message' => 'Invalid callback token.'], 401);
        }

        $payload = $request->all();
        if (in_array($payload['event'] ?? '', ['refund.succeeded', 'refund.failed'], true)) {
            $data = $payload['data'] ?? [];
            if (! is_array($data) || ! is_string($data['id'] ?? null) || ! is_numeric($data['amount'] ?? null)) {
                return response()->json(['status' => 'ignored']);
            }

            return DB::transaction(function () use ($payload, $data) {
                $refund = DB::table('refunds')->where('status', 'diproses')
                    ->where('proof', $data['id'])->lockForUpdate()->first();
                if (! $refund || (int) $refund->amount !== (int) $data['amount']) {
                    return response()->json(['status' => 'ignored']);
                }
                $order = Order::withoutGlobalScope('cabang')->findOrFail($refund->order_id);
                if (($data['reference_id'] ?? '') !== 'refund-'.$order->code.'-'.$refund->id) {
                    return response()->json(['status' => 'ignored']);
                }
                $status = $payload['event'] === 'refund.succeeded' ? 'berhasil' : 'gagal';
                DB::table('refunds')->where('id', $refund->id)->update(['status' => $status, 'updated_at' => now()]);
                $order->recordEvent('Refund Xendit '.$status);

                return response()->json(['status' => $status]);
            });
        }
        $invoiceId = is_string($payload['id'] ?? null) ? trim($payload['id']) : '';
        $externalId = is_string($payload['external_id'] ?? null) ? trim($payload['external_id']) : '';
        $status = strtoupper((string) ($payload['status'] ?? ''));

        if ($invoiceId === '' && $externalId === '') {
            return response()->json(['status' => 'ignored', 'reason' => 'missing_identifier']);
        }

        $order = null;
        if ($invoiceId !== '') {
            $order = Order::where('xendit_invoice_id', $invoiceId)->first();
        }
        if (! $order && $externalId !== '') {
            $order = Order::where('xendit_external_id', $externalId)
                ->orWhere('code', $externalId)
                ->first();
        }

        // Untuk payload "Test and Save" di Dashboard Xendit atau order yang tidak ada, balas 200 OK agar tidak retry.
        if (! $order) {
            Log::info('audit.xendit_webhook_order_not_found', [
                'invoice_id' => $invoiceId,
                'external_id' => $externalId,
                'status' => $status,
            ]);

            return response()->json(['status' => 'ignored', 'reason' => 'order_not_found']);
        }

        if (in_array($status, ['PAID', 'SETTLED'], true)) {
            $result = XenditService::markPaidFromPayload($order, $payload);

            if ($result['status'] === 'amount_mismatch') {
                return response()->json(['status' => 'rejected', 'reason' => 'amount_mismatch'], 422);
            }

            if ($result['status'] === 'paid') {
                XenditService::notifyPaidSafely($order);
            }

            return response()->json(['status' => $result['status']]);
        }

        if ($status === 'EXPIRED') {
            if ($order->payment_status === 'belum_bayar' && $order->xendit_invoice_id === $invoiceId) {
                Order::whereKey($order->id)->where('xendit_invoice_id', $invoiceId)->where('payment_status', 'belum_bayar')->update(['xendit_invoice_url' => null]);
            }

            return response()->json(['status' => 'expired_acknowledged']);
        }

        return response()->json(['status' => 'ignored']);
    }
}
