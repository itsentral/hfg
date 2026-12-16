<style>
    .badge-status {
        font-size: 12px;
        padding: 4px 10px;
        border-radius: 4px;
    }

    .badge-pending {
        background: #ffc107;
        color: #333;
    }

    .badge-posted {
        background: #28a745;
        color: #fff;
    }

    .badge-error {
        background: #dc3545;
        color: #fff;
    }
</style>

<div class="card">
    <div class="card-body">
        <form id="glInterfaceFilters" class="border rounded p-3 mb-3">
            <div class="row g-3 align-items-end">
                <div class="col-12 col-md-6 col-xl-4">
                    <label for="filterSearch" class="form-label">Search</label>
                    <input type="search" id="filterSearch" class="form-control" placeholder="Journal No., reference, or description">
                </div>
                <div class="col-12 col-md-6 col-xl-4">
                    <label for="filterJenis" class="form-label">Transaction Type</label>
                    <select id="filterJenis" class="form-select">
                        <option value="">All transaction types</option>
                        <?php foreach ($transaction_types as $type): ?>
                            <?php if ($type === null || trim($type) === '') continue; ?>
                            <option value="<?= html_escape($type) ?>"><?= html_escape(ucfirst($type)) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-8 col-md-6 col-xl-2">
                    <label for="filterStatus" class="form-label">Status</label>
                    <select id="filterStatus" class="form-select">
                        <option value="">All statuses</option>
                        <option value="pending">Pending</option>
                        <option value="posted">Posted</option>
                        <option value="error">Error</option>
                    </select>
                </div>
                <div class="col-4 col-md-6 col-xl-2 d-grid">
                    <button type="button" class="btn btn-outline-secondary" id="btnResetFilter">Reset</button>
                </div>
            </div>
        </form>

        <div class="table-responsive">
            <table id="tblGlInterface" class="table table-bordered table-striped" width="100%">
                <thead>
                    <tr class="bg-blue">
                        <th class="text-center">Number</th>
                        <th class="text-center">No. Referensi</th>
                        <th class="text-center">Date</th>
                        <th class="text-center">Type</th>
                        <th class="text-center">Transaction Type</th>
                        <th class="text-center">Description</th>
                        <th class="text-center">Total Debet</th>
                        <th class="text-center">Total Kredit</th>
                        <th class="text-center">Status</th>
                        <th class="text-center no-sort" width="60">Action</th>
                    </tr>
                </thead>
                <tbody></tbody>
            </table>
        </div>
    </div>
</div>

<!-- DataTables -->
<script src="<?= base_url('assets/plugins/datatables/jquery.dataTables.min.js') ?>"></script>
<script src="<?= base_url('assets/plugins/datatables/dataTables.bootstrap.min.js') ?>"></script>

<script>
    $(document).ready(function() {
        function fmt(n) {
            n = parseFloat(n) || 0;
            return n.toLocaleString('id-ID', {
                minimumFractionDigits: 0,
                maximumFractionDigits: 0
            });
        }

        function renderText(value) {
            return value == null || value === '' ? '–' : $('<span>').text(value).html();
        }

        // DataTable
        var table = $('#tblGlInterface').DataTable({
            processing: true,
            serverSide: true,
            searching: false,
            ordering: false,
            autoWidth: false,
            responsive: true,
            iDisplayLength: 10,
            aLengthMenu: [
                [10, 20, 50, 100],
                [10, 20, 50, 100]
            ],
            columnDefs: [{
                targets: 'no-sort',
                orderable: false
            }],
            ajax: {
                url: '<?= base_url("gl_interface/data") ?>',
                type: 'POST',
                data: function(d) {
                    d.jenis_transaksi = $('#filterJenis').val();
                    d.filter_status = $('#filterStatus').val();
                    d.search = {
                        value: $('#filterSearch').val()
                    };
                }
            },
            columns: [{
                    data: 'nomor',
                    className: 'text-center',
                    render: renderText
                },
                {
                    data: 'no_reff',
                    render: renderText
                },
                {
                    data: 'tgl',
                    className: 'text-center'
                },
                {
                    data: 'jenis',
                    className: 'text-center'
                },
                {
                    data: 'jenis_transaksi',
                    className: 'text-center',
                    render: function(d) {
                        return renderText(d ? d.charAt(0).toUpperCase() + d.slice(1) : '');
                    }
                },
                {
                    data: 'keterangan',
                    render: renderText
                },
                {
                    data: 'total_debet',
                    className: 'text-right',
                    render: function(d) {
                        return fmt(d);
                    }
                },
                {
                    data: 'total_kredit',
                    className: 'text-right',
                    render: function(d) {
                        return fmt(d);
                    }
                },
                {
                    data: 'status',
                    className: 'text-center',
                    render: function(d) {
                        var cls = d === 'posted' ? 'badge-posted' : (d === 'error' ? 'badge-error' : 'badge-pending');
                        return '<span class="badge badge-status ' + cls + '">' + renderText(d ? d.toUpperCase() : '') + '</span>';
                    }
                },
                {
                    data: 'id',
                    className: 'text-center',
                    render: function(data) {
                        return '<a href="<?= base_url("gl_interface/view/") ?>' + data + '" class="btn btn-sm btn-info" title="View Detail"><i class="fa fa-eye"></i></a>';
                    }
                }
            ]
        });

        // Filters
        var debounce;
        function applyFilters() {
            clearTimeout(debounce);
            table.draw();
        }
        $('#filterSearch').on('input', function() {
            clearTimeout(debounce);
            debounce = setTimeout(applyFilters, 400);
        });
        $('#filterJenis, #filterStatus').on('change', applyFilters);
        $('#glInterfaceFilters').on('submit', function(event) {
            event.preventDefault();
            applyFilters();
        });
        $('#btnResetFilter').on('click', function() {
            $('#filterSearch').val('');
            $('#filterJenis').val('');
            $('#filterStatus').val('');
            applyFilters();
        });
    });
</script>
