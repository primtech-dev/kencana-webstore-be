@extends('layouts.vertical', ['title' => 'Monitor Pembayaran'])

@section('styles')
    @vite(['node_modules/datatables.net-responsive-bs5/css/responsive.bootstrap5.min.css'])
@endsection

@section('content')
    @include('layouts.shared.page-title', [
        'title' => 'Monitor Pembayaran',
        'subTitle' => $showBranch ? 'Transaksi dan pembayaran semua cabang' : 'Transaksi dan pembayaran cabang Anda',
        'breadcrumbs' => [
            ['name' => 'Penjualan', 'url' => '#'],
            ['name' => 'Pembayaran']
        ]
    ])

    <div class="row g-2 mb-3" id="paymentSummary">
        @foreach($paymentStatuses as $key => [$label, $color])
            <div class="col-6 col-md-4 col-xl">
                <div class="card mb-0 border-start border-3 border-{{ $color }}">
                    <div class="card-body py-2">
                        <div class="small text-muted">{{ $label }}</div>
                        <div class="fs-4 fw-semibold" data-summary-count="{{ $key }}">-</div>
                        <div class="small text-muted" data-summary-amount="{{ $key }}">&nbsp;</div>
                    </div>
                </div>
            </div>
        @endforeach
        <div class="col-6 col-md-4 col-xl">
            <div class="card mb-0 border-start border-3 border-danger">
                <div class="card-body py-2">
                    <div class="small text-muted">Perlu tindakan</div>
                    <div class="fs-4 fw-semibold" data-summary-count="attention">-</div>
                    <div class="small text-muted">refund / reversal</div>
                </div>
            </div>
        </div>
    </div>

    <div class="row">
        <div class="col-12">
            <div class="card">
                <div class="card-header d-flex justify-content-between align-items-center">
                    <h5 class="card-title mb-0">Daftar Transaksi</h5>
                    <a href="{{ route('admin.orders.index') }}" class="btn btn-sm btn-outline-secondary">Ke daftar order</a>
                </div>

                <div class="card-body">
                    <div class="row g-2 mb-3" id="paymentFilters">
                        <div class="col-6 col-md-2">
                            <label class="form-label small mb-1">Pembayaran</label>
                            <select id="filter_payment_status" class="form-select form-select-sm">
                                <option value="">Semua</option>
                                @foreach($paymentStatuses as $key => [$label])
                                    <option value="{{ $key }}">{{ $label }}</option>
                                @endforeach
                                <option value="attention">Perlu tindakan</option>
                            </select>
                        </div>
                        @if($showBranch)
                            <div class="col-6 col-md-2">
                                <label class="form-label small mb-1">Cabang</label>
                                <select id="filter_branch" class="form-select form-select-sm">
                                    <option value="">Semua cabang</option>
                                    @foreach($branches as $b)
                                        <option value="{{ $b->id }}">{{ $b->name }}</option>
                                    @endforeach
                                </select>
                            </div>
                        @endif
                        <div class="col-6 col-md-2">
                            <label class="form-label small mb-1">Dari tanggal</label>
                            <input type="date" id="filter_date_from" class="form-control form-control-sm">
                        </div>
                        <div class="col-6 col-md-2">
                            <label class="form-label small mb-1">Sampai tanggal</label>
                            <input type="date" id="filter_date_to" class="form-control form-control-sm">
                        </div>
                        <div class="col-6 col-md-2 d-flex align-items-end">
                            <button type="button" id="btnResetFilters" class="btn btn-sm btn-outline-secondary">Reset</button>
                        </div>
                    </div>

                    <table class="table table-striped dt-responsive align-middle w-100" id="payments-table">
                        <thead class="thead-sm text-uppercase fs-xxs">
                        <tr>
                            <th width="4%">No</th>
                            <th>No. Order</th>
                            <th>Pelanggan</th>
                            @if($showBranch)<th>Cabang</th>@endif
                            <th>Metode</th>
                            <th class="text-end">Total</th>
                            <th>Pembayaran</th>
                            <th>Order</th>
                            <th>Link Bayar</th>
                            <th>Transaction ID</th>
                            <th>Notif Customer</th>
                            <th>Tindakan</th>
                            <th>Tanggal</th>
                            <th class="text-center">Aksi</th>
                        </tr>
                        </thead>
                        <tbody></tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
@endsection

@section('scripts')
    @vite(['resources/js/pages/payments/payments.js'])

    <script>
        window.paymentRoutes = {
            index: '{{ route('admin.payments.index') }}',
            summary: '{{ route('admin.payments.summary') }}',
            showBranch: @json($showBranch)
        };
    </script>
@endsection
