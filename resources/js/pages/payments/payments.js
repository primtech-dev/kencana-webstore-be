import $ from 'jquery';
import DataTable from 'datatables.net-bs5';
import 'datatables.net-responsive-bs5';
import { initTooltips } from '../../utils/tooltip-helper';

const rupiah = (n) => 'Rp ' + Math.round(Number(n) || 0).toLocaleString('id-ID');

$(function () {
    if (!window.paymentRoutes) return;

    const filters = () => ({
        payment_status: $('#filter_payment_status').val() || '',
        branch_id: $('#filter_branch').val() || '',
        date_from: $('#filter_date_from').val() || '',
        date_to: $('#filter_date_to').val() || '',
    });

    function loadSummary() {
        // ringkasan tidak ikut filter status: kartu selalu menampilkan semua status
        const { branch_id, date_from, date_to } = filters();
        $.getJSON(window.paymentRoutes.summary, { branch_id, date_from, date_to })
            .done(function (data) {
                Object.keys(data).forEach(function (key) {
                    $('[data-summary-count="' + key + '"]').text(data[key].count);
                    if (key !== 'attention') {
                        $('[data-summary-amount="' + key + '"]').text(rupiah(data[key].amount));
                    }
                });
            });
    }

    const showBranch = window.paymentRoutes.showBranch;

    const table = new DataTable('#payments-table', {
        processing: true,
        serverSide: true,
        responsive: true,
        autoWidth: false,
        ajax: {
            url: window.paymentRoutes.index,
            type: 'GET',
            dataType: 'json',
            cache: false,
            data: function (d) { Object.assign(d, filters()); },
            error: function (xhr, textStatus, errorThrown) {
                console.error('DataTables AJAX error:', textStatus, errorThrown, xhr.responseText);
                if (window.toast) window.toast.error('Gagal memuat data pembayaran.');
            }
        },
        columns: [
            { data: 'DT_RowIndex', orderable: false, searchable: false },
            { data: 'order_no', name: 'order_no' },
            { data: 'customer', orderable: false },
            ...(showBranch ? [{ data: 'branch', orderable: false }] : []),
            { data: 'method', orderable: false },
            { data: 'total_amount', name: 'total_amount', className: 'text-end' },
            { data: 'payment', name: 'payment' },
            { data: 'order_status', orderable: false },
            { data: 'link', orderable: false },
            { data: 'transaction_id', orderable: false, className: 'text-break' },
            { data: 'notif', orderable: false },
            { data: 'attention', orderable: false },
            { data: 'created_at', name: 'created_at' },
            { data: 'action', orderable: false, searchable: false, className: 'text-center' }
        ],
        order: [[showBranch ? 12 : 11, 'desc']],
        drawCallback: function () {
            initTooltips(document.querySelector('#payments-table'));
        }
    });

    $('#paymentFilters select, #paymentFilters input').on('change', function () {
        table.ajax.reload();
        loadSummary();
    });
    $('#btnResetFilters').on('click', function () {
        $('#paymentFilters select').val('');
        $('#paymentFilters input').val('');
        table.ajax.reload();
        loadSummary();
    });

    loadSummary();
});
