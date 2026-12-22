<?php

namespace App\Http\Controllers;

use App\Models\Branch;
use App\Models\Order;
use App\Support\PaymentPresenter;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Monitor pembayaran (Midtrans) untuk admin pusat dan cabang.
 * Cakupan data mengikuti Order::visibleTo(): pusat melihat semua cabang, admin cabang hanya cabangnya.
 */
class PaymentMonitorController extends Controller
{
    private const ATTENTION_SQL = "(orders.meta->>'needs_refund' = 'true'"
        . " OR orders.meta->>'payment_reversed_at' IS NOT NULL"
        . " OR orders.meta->>'midtrans_refund_status' IS NOT NULL)";

    public function index(Request $request)
    {
        $user = $request->user();

        if ($request->ajax()) {
            $query = $this->filtered($request, true)
                ->select([
                    'orders.id', 'orders.order_no', 'orders.customer_id', 'orders.branch_id', 'orders.payment_method_id',
                    'orders.status', 'orders.payment_status', 'orders.total_amount', 'orders.meta', 'orders.created_at',
                ])
                ->with(['customer:id,full_name', 'branch:id,name', 'paymentMethod:id,name']);

            return datatables()->eloquent($query)
                ->addIndexColumn()
                ->filter(function ($q) use ($request) {
                    $keyword = trim((string) $request->input('search.value'));
                    if ($keyword === '') {
                        return;
                    }
                    $like = '%' . mb_strtolower($keyword) . '%';
                    $q->where(function ($w) use ($like) {
                        $w->whereRaw('LOWER(orders.order_no) LIKE ?', [$like])
                            ->orWhereRaw("LOWER(COALESCE(orders.meta->'midtrans'->>'transaction_id', '')) LIKE ?", [$like])
                            ->orWhereHas('customer', fn ($c) => $c->whereRaw('LOWER(full_name) LIKE ?', [$like]));
                    });
                })
                ->addColumn('customer', fn (Order $o) => $o->customer->full_name ?? '-')
                ->addColumn('branch', fn (Order $o) => $o->branch->name ?? '-')
                ->addColumn('method', function (Order $o) {
                    $type = PaymentPresenter::typeLabel(PaymentPresenter::midtrans($o)['payment_type'] ?? null);

                    return e($o->paymentMethod->name ?? '-') . ($type ? '<div class="small text-muted">' . e($type) . '</div>' : '');
                })
                ->editColumn('total_amount', fn (Order $o) => 'Rp ' . number_format($o->total_amount, 0, ',', '.'))
                ->orderColumn('total_amount', fn ($q, $dir) => $q->orderBy('orders.total_amount', $dir))
                ->addColumn('payment', function (Order $o) {
                    $mt = PaymentPresenter::midtrans($o);
                    $html = PaymentPresenter::statusBadgeHtml($o->payment_status);
                    if (! empty($mt['transaction_status'])) {
                        $html .= '<div class="small text-muted">Midtrans: ' . e($mt['transaction_status']) . '</div>';
                    }

                    return $html;
                })
                ->orderColumn('payment', fn ($q, $dir) => $q->orderBy('orders.payment_status', $dir))
                ->addColumn('order_status', fn (Order $o) => '<span class="badge bg-' . \App\Enums\OrderStatus::badgeFor($o->status) . '">'
                    . e(\App\Enums\OrderStatus::labelFor($o->status)) . '</span>')
                ->addColumn('link', function (Order $o) {
                    $l = PaymentPresenter::link($o);
                    if (! $l) {
                        return '<span class="text-muted">-</span>';
                    }

                    return '<span class="badge bg-' . $l['class'] . '">' . e($l['label']) . '</span>'
                        . '<div><a href="' . e($l['url']) . '" target="_blank" rel="noopener noreferrer" class="small">Buka link <i class="ti ti-external-link"></i></a></div>'
                        . ($l['expires_at'] ? '<div class="small text-muted">s/d ' . e($l['expires_at']->timezone(config('app.timezone'))->format('d M H:i')) . '</div>' : '');
                })
                ->addColumn('transaction_id', fn (Order $o) => e(PaymentPresenter::midtrans($o)['transaction_id'] ?? '-'))
                ->addColumn('notif', function (Order $o) {
                    $n = PaymentPresenter::notifications($o);
                    $icon = fn ($state) => $state === 'sent' ? '<span class="text-success">&#10003;</span>'
                        : ($state === 'skipped' ? '<span class="text-muted">-</span>' : '<span class="text-muted">&middot;</span>');

                    return 'WA ' . $icon($n['wa']) . ' &nbsp; Email ' . $icon($n['email']);
                })
                ->addColumn('attention', function (Order $o) {
                    $flags = PaymentPresenter::flags($o);

                    return $flags
                        ? implode('', array_map(fn ($f) => '<span class="badge bg-' . $f['class'] . ' d-block text-wrap mb-1">' . e($f['label']) . '</span>', $flags))
                        : '';
                })
                ->editColumn('created_at', fn (Order $o) => $o->created_at ? $o->created_at->format('d M Y H:i') : '-')
                ->orderColumn('created_at', fn ($q, $dir) => $q->orderBy('orders.created_at', $dir))
                ->addColumn('action', fn (Order $o) => '<a href="' . route('admin.orders.show', $o->id)
                    . '" class="btn btn-sm btn-outline-primary" title="Detail order"><i class="ti ti-eye"></i></a>')
                ->rawColumns(['method', 'payment', 'order_status', 'link', 'notif', 'attention', 'action'])
                ->toJson();
        }

        return view('payments.index', [
            'paymentStatuses' => PaymentPresenter::STATUSES,
            'branches' => $user->hasAllBranchScope() ? Branch::orderBy('name')->get(['id', 'name']) : collect(),
            'showBranch' => $user->hasAllBranchScope(),
        ]);
    }

    /** Ringkasan per status pembayaran (mengikuti filter cabang/tanggal, tanpa filter status). */
    public function summary(Request $request)
    {
        $rows = $this->filtered($request, false)
            ->selectRaw('orders.payment_status as status, COUNT(*) as total, COALESCE(SUM(orders.total_amount), 0) as amount')
            ->groupBy('orders.payment_status')
            ->get()
            ->keyBy('status');

        $summary = [];
        foreach (array_keys(PaymentPresenter::STATUSES) as $status) {
            $summary[$status] = [
                'label' => PaymentPresenter::statusLabel($status),
                'count' => (int) ($rows[$status]->total ?? 0),
                'amount' => (float) ($rows[$status]->amount ?? 0),
            ];
        }

        $summary['attention'] = [
            'label' => 'Perlu tindakan',
            'count' => $this->filtered($request, false)->whereRaw(self::ATTENTION_SQL)->count(),
            'amount' => 0,
        ];

        return response()->json($summary);
    }

    private function filtered(Request $request, bool $withStatus): Builder
    {
        $user = $request->user();

        $filters = $request->validate([
            'payment_status' => ['nullable', Rule::in(array_merge(array_keys(PaymentPresenter::STATUSES), ['attention']))],
            'branch_id' => ['nullable', 'integer'],
            'date_from' => ['nullable', 'date'],
            'date_to' => ['nullable', 'date'],
        ]);

        $query = Order::visibleTo($user);

        // Filter cabang hanya berlaku untuk pusat; user cabang sudah dibatasi oleh visibleTo()
        if (! empty($filters['branch_id']) && $user->hasAllBranchScope()) {
            $query->where('orders.branch_id', (int) $filters['branch_id']);
        }
        if (! empty($filters['date_from'])) {
            $query->where('orders.created_at', '>=', $filters['date_from'] . ' 00:00:00');
        }
        if (! empty($filters['date_to'])) {
            $query->where('orders.created_at', '<=', $filters['date_to'] . ' 23:59:59');
        }
        if ($withStatus && ! empty($filters['payment_status'])) {
            if ($filters['payment_status'] === 'attention') {
                $query->whereRaw(self::ATTENTION_SQL);
            } else {
                $query->where('orders.payment_status', $filters['payment_status']);
            }
        }

        return $query;
    }
}
