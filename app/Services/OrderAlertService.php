<?php

namespace App\Services;

use App\Models\Order;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Order yang menunggu tindakan admin.
 *
 *  - ship    : status paid / processing (sudah lunas, belum dikirim)
 *  - confirm : status pending dengan metode bayar non-gateway (transfer manual / COD) -> perlu dikonfirmasi admin
 *  - overdue : bagian dari ship yang sudah menunggu lebih lama dari SLA
 *
 * "Waktu tunggu" dihitung dari saat order masuk status paid/processing (riwayat status), bukan dari
 * saat order dibuat, sehingga order yang dibayar belakangan tidak langsung tampak terlambat.
 */
class OrderAlertService
{
    public const SHIP_STATUSES = ['paid', 'processing'];
    private const GATEWAY_PROVIDERS = ['midtrans', 'xendit', 'ipaymu', 'duitku'];

    /** Ekspresi SQL: kapan order mulai menunggu tindakan. */
    private function waitingSinceSql(): string
    {
        return "COALESCE((SELECT MAX(h.created_at) FROM order_status_histories h
                          WHERE h.order_id = orders.id AND h.to_status IN ('paid','processing')),
                         orders.updated_at, orders.created_at)";
    }

    /** Query dasar: order yang menunggu tindakan, dibatasi cabang user. */
    public function actionable(User $user): Builder
    {
        return Order::visibleTo($user)->where(function (Builder $q) {
            $q->whereIn('orders.status', self::SHIP_STATUSES)
                ->orWhere(function (Builder $p) {
                    $p->where('orders.status', 'pending')
                        ->whereIn('orders.payment_method_id', function ($sub) {
                            $sub->select('id')->from('payment_methods')
                                ->whereNotIn('provider', self::GATEWAY_PROVIDERS);
                        });
                });
        });
    }

    public function slaHours(): int
    {
        return max(1, (int) config('orders.sla_hours', 3));
    }

    /** @return array{ship:int, confirm:int, overdue:int, total:int} */
    public function counts(User $user): array
    {
        $since = $this->waitingSinceSql();
        $overdueBefore = now()->subHours($this->slaHours());

        $row = $this->actionable($user)
            ->selectRaw("
                COALESCE(SUM(CASE WHEN orders.status IN ('paid','processing') THEN 1 ELSE 0 END), 0) AS ship,
                COALESCE(SUM(CASE WHEN orders.status = 'pending' THEN 1 ELSE 0 END), 0) AS confirm,
                COALESCE(SUM(CASE WHEN orders.status IN ('paid','processing') AND {$since} < ? THEN 1 ELSE 0 END), 0) AS overdue
            ", [$overdueBefore])
            ->toBase()
            ->first();

        $ship = (int) $row->ship;
        $confirm = (int) $row->confirm;

        return ['ship' => $ship, 'confirm' => $confirm, 'overdue' => (int) $row->overdue, 'total' => $ship + $confirm];
    }

    /**
     * Order yang baru masuk daftar tindakan setelah $since (untuk toast).
     *
     * @return list<array{id:int, order_no:string, total:int, branch:?string, status:string}>
     */
    public function newSince(User $user, Carbon $since, int $limit = 5): array
    {
        $sinceSql = $this->waitingSinceSql();

        return $this->actionable($user)
            ->with('branch:id,name')
            ->select('orders.*')
            ->selectRaw("{$sinceSql} AS waiting_since")
            ->whereRaw("{$sinceSql} > ?", [$since])
            ->orderByRaw("{$sinceSql} DESC")
            ->limit($limit)
            ->get()
            ->map(fn (Order $o) => [
                'id' => $o->id,
                'order_no' => $o->order_no,
                'total' => (int) $o->total_amount,
                'branch' => $o->branch?->name,
                'status' => $o->status,
            ])
            ->all();
    }

    /**
     * Semua order yang menunggu dikirim lebih lama dari SLA (seluruh cabang), untuk pengingat terjadwal.
     * Tiap order membawa waiting_since.
     */
    public function overdueOrders()
    {
        $sinceSql = $this->waitingSinceSql();

        return Order::query()
            ->with(['customer:id,full_name', 'branch:id,name,phone,order_notify_phones'])
            ->select('orders.*')
            ->selectRaw("{$sinceSql} AS waiting_since")
            ->whereIn('orders.status', self::SHIP_STATUSES)
            ->whereRaw("{$sinceSql} < ?", [now()->subHours($this->slaHours())])
            ->orderByRaw("{$sinceSql} ASC")
            ->get();
    }

    /** Daftar untuk widget dashboard: yang paling lama menunggu tampil paling atas. */
    public function waitingList(User $user, int $limit = 10)
    {
        $sinceSql = $this->waitingSinceSql();
        $overdueBefore = now()->subHours($this->slaHours());

        return $this->actionable($user)
            ->with(['customer:id,full_name', 'branch:id,name'])
            ->select('orders.*')
            ->selectRaw("{$sinceSql} AS waiting_since")
            ->selectRaw("(orders.status IN ('paid','processing') AND {$sinceSql} < ?) AS is_overdue", [$overdueBefore])
            ->orderByRaw("{$sinceSql} ASC")
            ->limit($limit)
            ->get();
    }

    /** @var array<int, true>|null id order yang terlambat; null = belum dimuat (satu query per request) */
    private ?array $overdueIds = null;

    /** Apakah order ini menunggu dikirim lebih lama dari SLA (tanpa N+1 query di daftar order). */
    public function isOverdue(Order $order): bool
    {
        if (! in_array($order->status, self::SHIP_STATUSES, true)) {
            return false;
        }

        $this->overdueIds ??= array_fill_keys(
            DB::table('orders')
                ->whereIn('status', self::SHIP_STATUSES)
                ->whereNull('deleted_at')
                ->whereRaw($this->waitingSinceSql() . ' < ?', [now()->subHours($this->slaHours())])
                ->pluck('id')
                ->all(),
            true
        );

        return isset($this->overdueIds[$order->id]);
    }

    /** Batasi query order ke yang menunggu tindakan (untuk filter daftar order). */
    public function scopeActionable(Builder $query, User $user): Builder
    {
        return $query->whereIn('orders.id', $this->actionable($user)->select('orders.id')->toBase());
    }
}
