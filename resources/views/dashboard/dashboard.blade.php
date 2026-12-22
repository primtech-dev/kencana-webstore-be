@extends('layouts.vertical', ['title' => 'Dashboard'])

@section('content')

    {{-- DATA UNTUK JS --}}
    <script>
        window.dashboard = {
            ordersPerDay: @json($ordersPerDay),
            orderStats: {
                complete: {{ $orderStats->complete ?? 0 }},
                cancelled: {{ $orderStats->cancelled ?? 0 }},
                returned: {{ $orderStats->returned ?? 0 }},
            }
        };
    </script>

    {{-- PERLU TINDAKAN --}}
    @can('orders.view')
        <div class="row mt-4">
            <div class="col-12">
                <div class="card {{ ($actionCounts['overdue'] ?? 0) > 0 ? 'border border-danger' : '' }}">
                    <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
                        <h4 class="card-title mb-0">
                            Perlu Tindakan
                            <span class="badge bg-warning text-dark rounded-pill ms-1" data-order-count="total">{{ $actionCounts['total'] ?? 0 }}</span>
                            @if(($actionCounts['overdue'] ?? 0) > 0)
                                <span class="badge bg-danger rounded-pill" title="Melewati batas {{ $slaHours }} jam">
                                    <span data-order-count="overdue">{{ $actionCounts['overdue'] }}</span> terlambat
                                </span>
                            @endif
                        </h4>
                        <div class="d-flex align-items-center gap-3">
                            <a href="#" data-order-alert-mute class="small text-muted">Bunyi: nyala</a>
                            <a href="{{ route('admin.orders.index', ['actionable' => 1]) }}" class="btn btn-sm btn-outline-primary">Lihat semua</a>
                        </div>
                    </div>
                    <div class="card-body p-0">
                        <div class="table-responsive">
                            <table class="table table-sm table-hover table-centered mb-0">
                                <thead class="bg-light-subtle">
                                <tr>
                                    <th>Order No</th>
                                    <th>Customer</th>
                                    @if($showBranch)<th>Cabang</th>@endif
                                    <th>Total</th>
                                    <th>Status</th>
                                    <th>Menunggu</th>
                                    <th></th>
                                </tr>
                                </thead>
                                <tbody>
                                @forelse ($actionOrders as $o)
                                    @php $waiting = \Illuminate\Support\Carbon::parse($o->waiting_since); @endphp
                                    <tr class="{{ $o->is_overdue ? 'table-danger' : '' }}">
                                        <td><a href="{{ route('admin.orders.show', $o->id) }}" class="fw-semibold">{{ $o->order_no }}</a></td>
                                        <td>{{ $o->customer->full_name ?? '-' }}</td>
                                        @if($showBranch)<td>{{ $o->branch->name ?? '-' }}</td>@endif
                                        <td>Rp {{ number_format($o->total_amount, 0, ',', '.') }}</td>
                                        <td>
                                            @if($o->status === 'pending')
                                                <span class="badge bg-warning">Perlu konfirmasi</span>
                                            @else
                                                <span class="badge bg-{{ \App\Enums\OrderStatus::badgeFor($o->status) }}">{{ \App\Enums\OrderStatus::labelFor($o->status) }}</span>
                                            @endif
                                        </td>
                                        <td title="{{ $waiting->format('d M Y H:i') }}">
                                            {{ $waiting->diffForHumans(null, true) }}
                                            @if($o->is_overdue)<span class="text-danger fw-semibold">· terlambat</span>@endif
                                        </td>
                                        <td class="text-end"><a href="{{ route('admin.orders.show', $o->id) }}" class="btn btn-sm btn-primary">Proses</a></td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="{{ $showBranch ? 7 : 6 }}" class="text-center text-muted py-3">
                                            Tidak ada pesanan yang menunggu tindakan.
                                        </td>
                                    </tr>
                                @endforelse
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    @endcan

    <div class="row row-cols-xxl-4 row-cols-md-2 row-cols-1 mt-4">

        {{-- ORDERS TODAY --}}
        <div class="col">
            <div class="card card-h-100">
                <div class="card-body">
                    <h5 class="text-uppercase">Orders Hari Ini</h5>
                    <div class="mb-3">
                        <canvas height="60" id="ordersChart"></canvas>
                    </div>
                    <div class="d-flex justify-content-between">
                        <div>
                            <span class="text-muted">Hari Ini</span>
                            <div class="fw-semibold">{{ number_format($ordersToday) }} orders</div>
                        </div>
                        <div class="text-end">
                            <span class="text-muted">Kemarin</span>
                            <div class="fw-semibold">
                                {{ number_format($ordersYesterday) }}
                            </div>
                        </div>
                    </div>
                </div>
                <div class="card-footer text-muted text-center">
                    Aktivitas order 7 hari terakhir
                </div>
            </div>
        </div>

        {{-- ACTIVE CUSTOMERS --}}
        <div class="col">
            <div class="card card-h-100">
                <div class="card-body">
                    <h5 class="text-uppercase mb-3">Customer Aktif</h5>
                    <h3 class="mb-0 fw-normal">{{ $activeCustomers }}</h3>
                    <p class="text-muted mb-2">24 jam terakhir</p>
                    <div class="progress progress-lg">
                        <div class="progress-bar" style="width: 100%"></div>
                    </div>
                </div>
                <div class="card-footer text-muted text-center">
                    Berdasarkan transaksi order
                </div>
            </div>
        </div>

        {{-- ORDER STATUS --}}
        <div class="col">
            <div class="card card-h-100">
                <div class="card-body">
                    <h5 class="text-uppercase mb-3">Status Order</h5>
                    <div class="d-flex justify-content-center">
                        <canvas id="orderStatusChart" height="120" width="120"></canvas>
                    </div>
                </div>
                <div class="card-footer text-muted text-center">
                    30 hari terakhir
                </div>
            </div>
        </div>

        {{-- REVENUE --}}
        <div class="col">
            <div class="card card-h-100">
                <div class="card-body">
                    <h5 class="text-uppercase">Revenue Hari Ini</h5>
                    <h3 class="fw-semibold">
                        Rp {{ number_format($revenueToday, 0, ',', '.') }}
                    </h3>
                    <p class="text-muted mb-0">Order paid</p>
                </div>
                <div class="card-footer text-muted text-center">
                    Tidak termasuk pending / gagal
                </div>
            </div>
        </div>

    </div>

    {{-- ORDERS TREND --}}
    <div class="row mt-4">
        <div class="col-12">
            <div class="card">
                <div class="card-body">
                    <h4 class="card-title">Trend Order (7 Hari)</h4>
                    <div style="height:260px">
                        <canvas id="ordersTrendChart"></canvas>
                    </div>
                </div>
            </div>
        </div>
    </div>

    {{-- RECENT ORDERS --}}
    <div class="row mt-4">
        <div class="col-12">
            <div class="card">
                <div class="card-header">
                    <h4 class="card-title mb-0">Order Terbaru</h4>
                </div>
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table table-sm table-hover table-centered mb-0">
                            <thead class="bg-light-subtle">
                            <tr>
                                <th>Order No</th>
                                <th>Customer</th>
                                @if($showBranch)<th>Cabang</th>@endif
                                <th>Total</th>
                                <th>Status</th>
                                <th>Tanggal</th>
                            </tr>
                            </thead>
                            <tbody>
                            @forelse ($recentOrders as $order)
                                <tr>
                                    <td><a href="{{ route('admin.orders.show', $order->id) }}">{{ $order->order_no }}</a></td>
                                    <td>{{ $order->customer->full_name ?? '-' }}</td>
                                    @if($showBranch)<td>{{ $order->branch->name ?? '-' }}</td>@endif
                                    <td>Rp {{ number_format($order->total_amount, 0, ',', '.') }}</td>
                                    <td>
                                        <span class="badge bg-{{ \App\Enums\OrderStatus::badgeFor($order->status) }}">
                                            {{ \App\Enums\OrderStatus::labelFor($order->status) }}
                                        </span>
                                    </td>
                                    <td>{{ $order->created_at?->format('d M Y H:i') }}</td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="{{ $showBranch ? 6 : 5 }}" class="text-center text-muted">
                                        Belum ada order
                                    </td>
                                </tr>
                            @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>

@endsection

@section('scripts')
    @vite(['resources/js/pages/dashboard.js'])
@endsection
