<?php

namespace App\Support;

use App\Models\Order;
use Illuminate\Support\Carbon;

/**
 * Tampilan status pembayaran + data Midtrans yang ditulis webhook webstore ke orders.meta.
 */
final class PaymentPresenter
{
    /** payment_status => [label, warna badge Bootstrap] */
    public const STATUSES = [
        'pending' => ['Menunggu', 'warning'],
        'paid' => ['Lunas', 'success'],
        'failed' => ['Gagal', 'danger'],
        'expired' => ['Kedaluwarsa', 'secondary'],
        'refunded' => ['Refund', 'dark'],
    ];

    private const TYPES = [
        'bank_transfer' => 'Transfer Bank / Virtual Account',
        'echannel' => 'Mandiri Bill',
        'qris' => 'QRIS',
        'gopay' => 'GoPay',
        'shopeepay' => 'ShopeePay',
        'credit_card' => 'Kartu Kredit / Debit',
        'cstore' => 'Minimarket',
        'akulaku' => 'Akulaku',
        'kredivo' => 'Kredivo',
    ];

    public static function statusLabel(?string $status): string
    {
        return self::STATUSES[(string) $status][0] ?? ucfirst((string) $status);
    }

    public static function statusBadge(?string $status): string
    {
        return self::STATUSES[(string) $status][1] ?? 'light';
    }

    public static function statusBadgeHtml(?string $status): string
    {
        return '<span class="badge bg-' . self::statusBadge($status) . '">' . e(self::statusLabel($status)) . '</span>';
    }

    public static function typeLabel(?string $type): ?string
    {
        if (! $type) {
            return null;
        }

        return self::TYPES[$type] ?? ucwords(str_replace('_', ' ', $type));
    }

    /** Meta order sebagai array (data lama bisa tersimpan sebagai string JSON). */
    public static function meta(Order $order): array
    {
        $meta = $order->meta;
        if (is_string($meta)) {
            $meta = json_decode($meta, true);
        }

        return is_array($meta) ? $meta : [];
    }

    /**
     * order_id yang dipakai di Midtrans untuk percobaan bayar saat ini. Sama dengan order_no, kecuali
     * pelanggan pernah mengganti metode bayar di webstore ("{order_no}-{n}").
     */
    public static function gatewayOrderId(Order $order): string
    {
        $id = self::meta($order)['midtrans_order_id'] ?? null;

        return is_string($id) && $id !== '' ? $id : $order->order_no;
    }

    /** Data Midtrans terakhir dari webhook: transaction_id, payment_type, transaction_status, dst. */
    public static function midtrans(Order $order): array
    {
        $m = self::meta($order)['midtrans'] ?? [];

        return is_array($m) ? $m : [];
    }

    /**
     * Penanda yang butuh tindakan admin.
     *
     * @return list<array{label:string,class:string}>
     */
    public static function flags(Order $order): array
    {
        $meta = self::meta($order);
        $flags = [];

        if (! empty($meta['needs_refund'])) {
            $flags[] = ['label' => 'Dibayar setelah order dibatalkan - perlu refund', 'class' => 'danger'];
        }
        if (! empty($meta['payment_reversed_at'])) {
            $flags[] = ['label' => 'Pembayaran dibalik oleh penyedia (reversal)', 'class' => 'danger'];
        }
        if (! empty($meta['midtrans_refund_status'])) {
            $flags[] = ['label' => 'Midtrans: ' . str_replace('_', ' ', $meta['midtrans_refund_status']), 'class' => 'warning'];
        }

        return $flags;
    }

    /** Status kirim notifikasi sukses bayar: ['wa' => 'sent'|'skipped'|null, 'email' => ...]. */
    public static function notifications(Order $order): array
    {
        $n = self::meta($order)['notifications']['payment_success'] ?? [];
        $out = [];
        foreach (['wa', 'email'] as $channel) {
            $row = is_array($n[$channel] ?? null) ? $n[$channel] : [];
            $out[$channel] = isset($row['sent_at']) ? 'sent' : (isset($row['skipped_at']) ? 'skipped' : null);
        }

        return $out;
    }

    /**
     * Link pembayaran Snap (redirect_url) + status lokal berdasarkan data order (tanpa memanggil Midtrans).
     * Status sebenarnya dari Midtrans tersedia lewat tombol "Cek status" (Status API).
     *
     * @return array{url:string,expires_at:?Carbon,state:string,label:string,class:string}|null
     */
    public static function link(Order $order): ?array
    {
        $meta = self::meta($order);
        $url = $meta['snap_redirect_url'] ?? null;

        if (! $url) {
            return null;
        }

        $expires = null;
        if (! empty($meta['snap_expires_at'])) {
            $expires = Carbon::parse($meta['snap_expires_at']);
        } elseif (! empty($meta['snap_token_at'])) {
            $expires = Carbon::parse($meta['snap_token_at'])->addHours(24);
        }

        if (in_array($order->payment_status, ['paid', 'refunded'], true)) {
            [$state, $label, $class] = ['paid', 'Sudah dibayar', 'success'];
        } elseif ($order->status === 'cancelled' || $order->payment_status === 'failed') {
            [$state, $label, $class] = ['closed', 'Ditutup (order batal/gagal)', 'secondary'];
        } elseif ($order->payment_status === 'expired' || ($expires && $expires->isPast())) {
            [$state, $label, $class] = ['expired', 'Kedaluwarsa', 'secondary'];
        } else {
            [$state, $label, $class] = ['active', 'Aktif', 'primary'];
        }

        return ['url' => $url, 'expires_at' => $expires, 'state' => $state, 'label' => $label, 'class' => $class];
    }
}
