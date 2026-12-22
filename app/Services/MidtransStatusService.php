<?php

namespace App\Services;

use App\Models\Order;
use App\Support\PaymentPresenter;
use Illuminate\Support\Facades\Http;

/**
 * Baca status transaksi langsung dari Midtrans (GET /v2/{order_id}/status). Hanya membaca:
 * perubahan status order tetap hanya lewat webhook webstore.
 */
class MidtransStatusService
{
    public function isConfigured(): bool
    {
        return (bool) config('services.midtrans.server_key');
    }

    public function environment(): string
    {
        return config('services.midtrans.is_production') ? 'production' : 'sandbox';
    }

    private function statusUrl(string $orderNo): string
    {
        $base = config('services.midtrans.is_production') ? 'https://api.midtrans.com' : 'https://api.sandbox.midtrans.com';

        return $base . '/v2/' . rawurlencode($orderNo) . '/status';
    }

    /**
     * @return array{state:string,label:string,class:string,found:bool,detail:array,mismatch:?string,environment:string}
     *
     * @throws \RuntimeException bila Midtrans tidak dapat dihubungi / kredensial ditolak
     */
    public function check(Order $order): array
    {
        if (! $this->isConfigured()) {
            throw new \RuntimeException('MIDTRANS_SERVER_KEY belum diisi di .env backoffice.');
        }

        $response = Http::withBasicAuth(config('services.midtrans.server_key'), '')
            ->acceptJson()
            ->timeout(10)
            ->get($this->statusUrl(PaymentPresenter::gatewayOrderId($order)));

        $body = $response->json();
        $code = is_array($body) ? (string) ($body['status_code'] ?? '') : '';

        if (in_array($code, ['401', '403'], true) || $response->status() === 401) {
            throw new \RuntimeException('Midtrans menolak kredensial (cek MIDTRANS_SERVER_KEY dan mode sandbox/production).');
        }

        $result = ['environment' => $this->environment(), 'detail' => [], 'mismatch' => null];

        // Snap: transaksi belum ada di Midtrans sebelum pelanggan memilih metode bayar -> 404.
        if ($response->status() === 404 || $code === '404') {
            $link = PaymentPresenter::link($order);
            $expired = $link && in_array($link['state'], ['expired', 'closed'], true);

            return $result + [
                'found' => false,
                'state' => $expired ? 'expired' : 'not_selected',
                'label' => $expired ? 'Link kedaluwarsa (tidak pernah dibayar)' : 'Link aktif, pelanggan belum memilih metode bayar',
                'class' => $expired ? 'secondary' : 'primary',
            ];
        }

        if (! $response->successful() || ! is_array($body)) {
            throw new \RuntimeException('Midtrans tidak merespons dengan benar (HTTP ' . $response->status() . ').');
        }

        $status = (string) ($body['transaction_status'] ?? '');
        $fraud = $body['fraud_status'] ?? null;
        $paid = $code === '200' && in_array($status, ['settlement', 'capture'], true) && ($fraud === null || $fraud === 'accept');

        [$state, $label, $class] = match (true) {
            $paid => ['paid', 'Sudah dibayar', 'success'],
            $status === 'pending' => ['pending', 'Menunggu pembayaran', 'warning'],
            $status === 'expire' => ['expired', 'Kedaluwarsa', 'secondary'],
            in_array($status, ['cancel', 'deny', 'failure'], true) => ['failed', 'Dibatalkan / ditolak', 'danger'],
            in_array($status, ['refund', 'partial_refund', 'chargeback', 'partial_chargeback'], true) => ['refund', 'Refund / chargeback', 'dark'],
            default => ['unknown', 'Status: ' . ($status ?: '-'), 'light'],
        };

        $mismatch = null;
        if ($paid && $order->payment_status !== 'paid') {
            $mismatch = 'Midtrans mencatat LUNAS, tetapi order di sistem belum lunas. Notifikasi (webhook) belum masuk: kirim ulang dari dashboard Midtrans (Transactions > detail > Resend notification).';
        } elseif (! $paid && $order->payment_status === 'paid') {
            $mismatch = 'Order tercatat lunas di sistem, tetapi Midtrans melaporkan status "' . $status . '". Periksa sebelum memproses/mengirim pesanan.';
        } elseif ($state === 'expired' && $order->payment_status === 'pending') {
            $mismatch = 'Midtrans mencatat kedaluwarsa, tetapi order di sistem masih menunggu bayar. Notifikasi expire belum masuk.';
        } elseif (isset($body['gross_amount']) && (int) round((float) $body['gross_amount']) !== (int) $order->total_amount) {
            $mismatch = 'Nominal di Midtrans (' . $body['gross_amount'] . ') berbeda dengan total order.';
        }

        $detail = array_filter([
            'transaction_status' => $status,
            'fraud_status' => $fraud,
            'payment_type' => PaymentPresenter::typeLabel($body['payment_type'] ?? null),
            'transaction_id' => $body['transaction_id'] ?? null,
            'gross_amount' => $body['gross_amount'] ?? null,
            'transaction_time' => $body['transaction_time'] ?? null,
            'expiry_time' => $body['expiry_time'] ?? null,
            'settlement_time' => $body['settlement_time'] ?? null,
            'status_message' => $body['status_message'] ?? null,
        ], fn ($v) => $v !== null && $v !== '');

        return ['found' => true, 'environment' => $this->environment()] + compact('state', 'label', 'class', 'mismatch', 'detail');
    }
}
