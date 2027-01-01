<?php

namespace App\Http\Controllers\Admin;

use App\Models\Order;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

class RefundController
{
    public function update(Request $request, int $id)
    {
        $data = $request->validate(['action' => 'required|in:manual,api,check', 'proof' => 'nullable|required_if:action,manual|string|min:5|max:150']);
        $row = DB::table('refunds')->find($id);
        abort_unless($row && $row->status !== 'berhasil', 409);
        $order = Order::findOrFail($row->order_id);
        $changes = ['reviewer' => auth()->id(), 'updated_at' => now()];
        if ($data['action'] === 'manual') {
            $changes += ['status' => 'berhasil', 'proof' => $data['proof']];
        } else {
            $key = config('services.xendit.secret_key');
            if (! $key) {
                return back()->with('error', 'Xendit belum diatur.');
            }
            $client = Http::withBasicAuth($key, '')->timeout(12)->acceptJson();
            $url = rtrim(config('services.xendit.base_url'), '/').'/refunds';
            $ref = 'refund-'.$order->code.'-'.$id;
            try {
                if ($data['action'] === 'api') {
                    abort_unless($row->status === 'menunggu' && $row->payment_request_id, 409);
                    $reserved = DB::table('refunds')->where('id', $id)->where('status', 'menunggu')
                        ->update($changes + ['status' => 'diproses']);
                    abort_unless($reserved, 409);
                    $row->status = 'diproses';
                    $result = $client->post($url, [
                        'reference_id' => $ref, 'payment_request_id' => $row->payment_request_id,
                        'currency' => 'IDR', 'amount' => (int) $row->amount, 'reason' => 'REQUESTED_BY_CUSTOMER',
                    ]);
                } else {
                    abort_unless($row->status === 'diproses' && $row->proof, 409);
                    $result = $client->get($url.'/'.rawurlencode($row->proof));
                }
            } catch (ConnectionException) {
                return back()->with('error', 'Periksa transaksi di Xendit sebelum melanjutkan. Jangan kirim ulang.');
            }
            if (! $result->successful() || ! $result->json('id') || $result->json('reference_id') !== $ref
                || (int) $result->json('amount') !== (int) $row->amount) {
                return back()->with('error', 'Hasil refund belum terverifikasi. Periksa dashboard Xendit sebelum mencatat bukti.');
            }
            $changes += ['proof' => $result->json('id'), 'status' => match ($result->json('status')) {
                'SUCCEEDED' => 'berhasil',
                'FAILED' => 'gagal',
                default => 'diproses',
            }];
        }
        DB::transaction(function () use ($row, $changes, $order) {
            $current = DB::table('refunds')->where('id', $row->id)->lockForUpdate()->first();
            abort_unless($current && $current->status === $row->status, 409);
            if ($current->status === $changes['status'] && $current->proof === $changes['proof']) {
                return;
            }
            DB::table('refunds')->where('id', $row->id)->update($changes);
            $order->recordEvent('Refund '.$changes['status'].' · '.$changes['proof']);
        });

        return back()->with('success', 'Status refund '.$changes['status']);
    }
}
