<?php
$ENABLE_MANAGE = has_permission('Approval_Extra_Margin.Manage');
?>

<style>
    .extra-margin-summary {
        background-color: #f8fafc;
        border: 1px solid #e2e8f0;
        border-radius: .75rem;
    }

    .extra-margin-summary .summary-label {
        display: block;
        font-size: .8125rem;
        color: #64748b;
        margin-bottom: .35rem;
    }

    .extra-margin-summary .summary-value {
        font-weight: 600;
        color: #1e293b;
        overflow-wrap: anywhere;
    }

    .extra-margin-impact {
        position: relative;
        max-height: min(55vh, 420px);
        overflow: auto;
    }

    /* Keep the wrapper as the scroll container, instead of the theme's clipped table. */
    .extra-margin-impact > .table {
        overflow: visible !important;
        border-radius: 0 !important;
    }

    .extra-margin-impact > .table thead th {
        position: sticky;
        top: 0;
        z-index: 3;
        background: #f8f9fa !important;
        box-shadow: inset 0 -1px 0 #cbd5e1;
        vertical-align: middle;
    }

    .extra-margin-impact > .table thead th.impact-price-header {
        background: #fff3cd !important;
        color: #856404;
    }

    #modal-decide #form-decide {
        display: flex;
        flex: 1 1 auto;
        flex-direction: column;
        min-height: 0;
    }
</style>

<div class="card shadow-sm border-0 mb-4">
    <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center">
        <div>
            <h5 class="mb-1 text-primary fw-bold">
                <i class="fa fa-check-square-o me-2"></i>Approval Extra Margin (Negotiation Allowance)
            </h5>
            <small class="text-muted">
                The GM reviews Extra Margin change requests from the Sales Manager. Approving updates the active rate immediately; Rejecting requires a reason.
            </small>
        </div>
        <div class="d-flex align-items-center">
            <span class="badge <?= $pending_count > 0 ? 'bg-warning text-dark border border-warning' : 'bg-light text-muted border' ?> px-3 py-2 me-2">
                <?= $pending_count > 0 ? $pending_count . ' Pengajuan Menunggu Keputusan' : 'No pending requests' ?>
            </span>
            <a href="<?= base_url('rate_negotiation_allowance') ?>" class="btn btn-outline-secondary btn-sm shadow-sm">
                <i class="fa fa-tag me-1"></i> Lihat Rate Aktif
            </a>
        </div>
    </div>
    <div class="card-body p-3">
        <?php if ($this->session->flashdata('success')): ?>
            <div class="alert alert-success alert-dismissible fade show" role="alert">
                <i class="fa fa-check-circle me-1"></i> <?= $this->session->flashdata('success') ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
            </div>
        <?php endif; ?>
        <?php if ($this->session->flashdata('error')): ?>
            <div class="alert alert-danger alert-dismissible fade show" role="alert">
                <i class="fa fa-exclamation-circle me-1"></i> <?= $this->session->flashdata('error') ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
            </div>
        <?php endif; ?>

        <!-- Filter Status Bar -->
        <div class="row mb-3 align-items-center">
            <div class="col-md-3">
                <label class="form-label text-muted small mb-1 fw-bold">Filter Status</label>
                <select id="filter-status" class="form-select form-select-sm">
                    <option value="" <?= empty($status_filter) ? 'selected' : '' ?>>-- SEMUA STATUS --</option>
                    <option value="Menunggu Approval GM" <?= ($status_filter === 'Menunggu Approval GM') ? 'selected' : '' ?>>Awaiting GM Approval</option>
                    <option value="Approved" <?= ($status_filter === 'Approved') ? 'selected' : '' ?>>Approved</option>
                    <option value="Rejected" <?= ($status_filter === 'Rejected') ? 'selected' : '' ?>>Rejected</option>
                </select>
            </div>
        </div>

        <div class="table-responsive">
            <table class="table table-bordered table-striped table-hover align-middle mb-0" id="tbl-approval" style="width:100%">
                <thead class="table-light">
                    <tr>
                        <th class="text-center" width="50">#</th>
                        <th>Product Category</th>
                        <th class="text-end" width="120">Active Rate</th>
                        <th class="text-end" width="130">Rate Diajukan</th>
                        <th class="text-end" width="120">Selisih</th>
                        <th width="180">Requested By / At</th>
                        <th class="text-center" width="160">Status</th>
                        <th width="180">Decided By / At</th>
                        <th>Alasan Reject</th>
                        <th class="text-center no-sort" width="140">Action</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (!empty($requests)): ?>
                        <?php foreach ($requests as $idx => $r): ?>
                            <?php 
                                $is_pending = ($r->status === 'Menunggu Approval GM');
                                $act_val    = ($r->active_rate !== null) ? (float)($r->active_rate * 100) : null;
                                $req_val    = (float)($r->rate_negotiation_allowance * 100);
                                $diff       = ($act_val !== null) ? ($req_val - $act_val) : null;
                            ?>
                            <tr>
                                <td class="text-center"><?= $idx + 1 ?></td>
                                <td class="fw-bold text-dark"><?= htmlspecialchars(strtoupper($r->nm_category ?: $r->code_lv2)) ?></td>
                                <td class="text-end">
                                    <?= ($act_val !== null) ? number_format((float) $act_val, 2, ',', '.') . ' %' : '<span class="text-muted">—</span>' ?>
                                </td>
                                <td class="text-end fw-bold text-primary fs-6">
                                    <?= number_format((float) $req_val, 2, ',', '.') ?> %
                                </td>
                                <td class="text-end fw-bold">
                                    <?php if ($diff !== null): ?>
                                        <span class="<?= $diff > 0 ? 'text-success' : ($diff < 0 ? 'text-danger' : 'text-muted') ?>">
                                            <?= ($diff > 0 ? '+' : '') . number_format((float) $diff, 2, ',', '.') ?> poin %
                                        </span>
                                    <?php else: ?>
                                        <span class="text-muted">— (pertama)</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <strong><?= htmlspecialchars($r->submitted_by_name ?: 'Sales') ?></strong>
                                    <div class="text-muted small"><?= date('d/m/Y H:i', strtotime((string) $r->submitted_at)) ?></div>
                                </td>
                                <td class="text-center">
                                    <?php if ($is_pending): ?>
                                        <span class="badge bg-warning text-dark border border-warning px-2 py-1">
                                            <i class="fa fa-clock-o me-1"></i> Menunggu GM
                                        </span>
                                    <?php elseif ($r->status === 'Approved'): ?>
                                        <span class="badge bg-success-subtle text-success border border-success px-2 py-1">
                                            <i class="fa fa-check-circle me-1"></i> Approved
                                        </span>
                                    <?php else: ?>
                                        <span class="badge bg-danger-subtle text-danger border border-danger px-2 py-1">
                                            <i class="fa fa-times-circle me-1"></i> Rejected
                                        </span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php if (!empty($r->decided_at)): ?>
                                        <strong><?= htmlspecialchars($r->decided_by_name ?: 'GM') ?></strong>
                                        <div class="text-muted small"><?= date('d/m/Y H:i', strtotime((string) $r->decided_at)) ?></div>
                                    <?php else: ?>
                                        <span class="text-muted">—</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php if (!empty($r->reject_reason)): ?>
                                        <span class="text-danger small"><i class="fa fa-info-circle me-1"></i> <?= htmlspecialchars((string) $r->reject_reason) ?></span>
                                    <?php else: ?>
                                        <span class="text-muted">—</span>
                                    <?php endif; ?>
                                </td>
                                <td class="text-center">
                                    <?php if ($is_pending && $ENABLE_MANAGE): ?>
                                        <button type="button" class="btn btn-sm btn-primary btn-decide shadow-sm"
                                            data-id="<?= $r->id ?>"
                                            data-category="<?= htmlspecialchars(strtoupper($r->nm_category ?: $r->code_lv2)) ?>"
                                            data-active="<?= ($act_val !== null) ? number_format((float) $act_val, 2, ',', '.') . ' %' : '—' ?>"
                                            data-req="<?= number_format((float) $req_val, 2, ',', '.') ?> %"
                                            data-diff="<?= ($diff !== null) ? (($diff > 0 ? '+' : '') . number_format((float) $diff, 2, ',', '.') . ' poin %') : '—' ?>"
                                            data-by="<?= htmlspecialchars($r->submitted_by_name ?: 'Sales') ?>"
                                            data-at="<?= date('d/m/Y H:i', strtotime((string) $r->submitted_at)) ?>"
                                            title="Review & Decide">
                                            <i class="fa fa-gavel me-1"></i> Keputusan
                                        </button>
                                    <?php else: ?>
                                        <button type="button" class="btn btn-sm btn-outline-secondary btn-view-decide"
                                            data-id="<?= $r->id ?>"
                                            data-category="<?= htmlspecialchars(strtoupper($r->nm_category ?: $r->code_lv2)) ?>"
                                            data-active="<?= ($act_val !== null) ? number_format((float) $act_val, 2, ',', '.') . ' %' : '—' ?>"
                                            data-req="<?= number_format((float) $req_val, 2, ',', '.') ?> %"
                                            data-diff="<?= ($diff !== null) ? (($diff > 0 ? '+' : '') . number_format((float) $diff, 2, ',', '.') . ' poin %') : '—' ?>"
                                            data-by="<?= htmlspecialchars($r->submitted_by_name ?: 'Sales') ?>"
                                            data-at="<?= date('d/m/Y H:i', strtotime((string) $r->submitted_at)) ?>"
                                            data-status="<?= $r->status ?>"
                                            data-decided-by="<?= htmlspecialchars($r->decided_by_name ?: 'GM') ?>"
                                            data-decided-at="<?= !empty($r->decided_at) ? date('d/m/Y H:i', strtotime((string) $r->decided_at)) : '-' ?>"
                                            data-reason="<?= htmlspecialchars($r->reject_reason ?: '-') ?>"
                                            title="View Detail">
                                            <i class="fa fa-eye"></i> View
                                        </button>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<!-- Modal Keputusan GM (Approve / Reject) -->
<div class="modal fade" id="modal-decide" tabindex="-1" aria-labelledby="modalDecideLabel" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content shadow border-0">
            <form id="form-decide" autocomplete="off">
                <input type="hidden" name="id" id="decide_id">

                <div class="modal-header bg-primary text-white">
                    <h5 class="modal-title text-white" id="modalDecideLabel">
                        <i class="fa fa-gavel me-2"></i>Periksa Extra Margin Request
                    </h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body p-4">
                    <!-- Ringkasan Pengajuan -->
                    <div class="extra-margin-summary p-3 mb-3">
                        <div class="row g-3">
                            <div class="col-12 col-lg-3">
                                <label class="summary-label">Product Category</label>
                                <div class="summary-value" id="dec_cat"></div>
                            </div>
                            <div class="col-6 col-md-4 col-lg-2">
                                <label class="summary-label">Active Extra Margin Rate</label>
                                <div class="summary-value" id="dec_active"></div>
                            </div>
                            <div class="col-6 col-md-4 col-lg-2">
                                <label class="summary-label">Requested Rate</label>
                                <div class="summary-value text-primary" id="dec_req"></div>
                            </div>
                            <div class="col-6 col-md-4 col-lg-2">
                                <label class="summary-label">Change Difference</label>
                                <div class="summary-value text-success" id="dec_diff"></div>
                            </div>
                            <div class="col-12 col-lg-3">
                                <label class="summary-label">Requested By / Time</label>
                                <div class="summary-value" id="dec_by_at"></div>
                                <div class="small text-muted" id="dec_request_time"></div>
                            </div>
                        </div>
                    </div>

                    <!-- Detail Impact Section -->
                    <div class="card border mb-4">
                        <div class="card-header bg-white py-2 d-flex justify-content-between align-items-center">
                            <h6 class="fw-bold text-dark mb-0">
                                <i class="fa fa-line-chart text-warning me-1"></i> Detail Impact :
                            </h6>
                            <span class="badge bg-secondary" id="dec_impact_count">0 Produk</span>
                        </div>
                        <div class="card-body p-0">
                            <div id="dec_impact_loading" class="text-center py-4 text-muted" style="display:none;">
                                <i class="fa fa-spinner fa-spin fa-2x mb-2 text-primary"></i>
                                <div>Loading product impact simulation...</div>
                            </div>
                            <div class="table-responsive extra-margin-impact" id="dec_impact_wrapper">
                                <table class="table table-lg table-bordered table-hover align-middle mb-0" id="dec_tbl_impact">
                                    <thead class="table-light">
                                        <tr class="text-center text-nowrap">
                                            <th width="40">No</th>
                                            <th>Category Produk</th>
                                            <th>Produk</th>
                                            <th class="text-end">Bottom Price</th>
                                            <th class="text-end">Current Pricelist</th>
                                            <th class="text-center">Ext. Margin Request</th>
                                            <th class="text-end impact-price-header">Pricelist/Meter</th>
                                            <th class="text-end">Selisih</th>
                                        </tr>
                                    </thead>
                                    <tbody id="dec_impact_tbody"></tbody>
                                </table>
                            </div>
                        </div>
                    </div>

                    <h6 class="fw-bold text-dark mb-3"><i class="fa fa-check-circle text-primary me-1"></i> Keputusan General Manager</h6>

                    <div class="mb-3">
                        <div class="d-flex gap-4">
                            <div class="form-check">
                                <input class="form-check-input" type="radio" name="decision" id="dec_approve" value="Approve" checked>
                                <label class="form-check-label fw-bold text-success fs-6" for="dec_approve">
                                    <i class="fa fa-check-circle me-1"></i> Approve (Setujui)
                                </label>
                            </div>
                            <div class="form-check">
                                <input class="form-check-input" type="radio" name="decision" id="dec_reject" value="Reject">
                                <label class="form-check-label fw-bold text-danger fs-6" for="dec_reject">
                                    <i class="fa fa-times-circle me-1"></i> Reject (Tolak)
                                </label>
                            </div>
                        </div>
                        <div class="form-text text-muted mt-2" id="decision-hint">
                            Approve: The active rate for this category will be updated automatically to the requested rate.
                        </div>
                    </div>

                    <div class="mb-3 d-none" id="group-reject-reason">
                        <label class="form-label fw-bold text-danger">Alasan Penolakan (Reject) <span class="text-danger">*</span></label>
                        <textarea class="form-control" name="reject_reason" id="dec_reason" rows="3" placeholder="Tuliskan alasan penolakan untuk Sales Manager..."></textarea>
                        <div class="form-text text-danger">A rejection reason is required as guidance for the Sales Manager.</div>
                    </div>
                </div>
                <div class="modal-footer bg-light">
                    <button type="button" class="btn btn-secondary px-3" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary px-4" id="btn-submit-decision">
                        <i class="fa fa-save me-1"></i> Save Decision
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Modal View Detail -->
<div class="modal fade" id="modal-view" tabindex="-1" aria-labelledby="modalViewLabel" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content shadow border-0">
            <div class="modal-header bg-light">
                <h5 class="modal-title" id="modalViewLabel"><i class="fa fa-info-circle me-2"></i>Extra Margin Request Detail</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body p-4">
                <div class="extra-margin-summary p-3 mb-3">
                    <div class="row g-3">
                        <div class="col-12 col-lg-4">
                            <label class="summary-label">Product Category</label>
                            <div class="summary-value" id="v_cat"></div>
                        </div>
                        <div class="col-6 col-lg-2">
                            <label class="summary-label">Previous Active Rate</label>
                            <div class="summary-value" id="v_active"></div>
                        </div>
                        <div class="col-6 col-lg-2">
                            <label class="summary-label">Requested Rate</label>
                            <div class="summary-value text-primary" id="v_req"></div>
                        </div>
                        <div class="col-12 col-lg-4">
                            <label class="summary-label">Requested By / Time</label>
                            <div class="summary-value" id="v_by_at"></div>
                            <div class="small text-muted" id="v_request_time"></div>
                        </div>
                    </div>
                    <div class="row g-3 border-top pt-3 mt-3">
                        <div class="col-6 col-lg-4">
                            <label class="summary-label">Status Keputusan</label>
                            <div id="v_status"></div>
                        </div>
                        <div class="col-6 col-lg-4">
                            <label class="summary-label">Decided By / Time</label>
                            <div class="summary-value" id="v_dec_by_at"></div>
                            <div class="small text-muted" id="v_decision_time"></div>
                        </div>
                        <div class="col-12" id="v_group_reason">
                            <label class="summary-label">Alasan Penolakan</label>
                            <div class="alert alert-danger mb-0" id="v_reason"></div>
                        </div>
                    </div>
                </div>

                <!-- Detail Impact Section -->
                <div class="card border mb-2">
                    <div class="card-header bg-white py-2 d-flex justify-content-between align-items-center">
                        <h6 class="fw-bold text-dark mb-0">
                            <i class="fa fa-line-chart text-warning me-1"></i> Detail Impact :
                        </h6>
                        <span class="badge bg-secondary" id="v_impact_count">0 Produk</span>
                    </div>
                    <div class="card-body p-0">
                        <div id="v_impact_loading" class="text-center py-4 text-muted" style="display:none;">
                            <i class="fa fa-spinner fa-spin fa-2x mb-2 text-primary"></i>
                            <div>Loading impact data...</div>
                        </div>
                        <div class="table-responsive extra-margin-impact" id="v_impact_wrapper">
                            <table class="table table-sm table-bordered table-hover align-middle mb-0" id="v_tbl_impact">
                                <thead class="table-light">
                                    <tr class="text-center text-nowrap">
                                        <th width="40">No</th>
                                        <th>Category Produk</th>
                                        <th>Produk</th>
                                        <th class="text-end">Bottom Price</th>
                                        <th class="text-end">Current Pricelist</th>
                                        <th class="text-center">Ext. Margin Request</th>
                                        <th class="text-end impact-price-header">Pricelist/Meter</th>
                                        <th class="text-end">Selisih</th>
                                    </tr>
                                </thead>
                                <tbody id="v_impact_tbody"></tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
            <div class="modal-footer bg-light">
                <button type="button" class="btn btn-secondary px-3" data-bs-dismiss="modal">Close</button>
            </div>
        </div>
    </div>
</div>

<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/sweetalert2@11/dist/sweetalert2.min.css">
<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11/dist/sweetalert2.all.min.js"></script>

<script>
$(document).ready(function() {
    $('#tbl-approval').DataTable({
        responsive: true,
        pageLength: 10,
        lengthMenu: [10, 25, 50, 100],
        columnDefs: [{ targets: 'no-sort', orderable: false }]
    });

    // Filter status change
    $('#filter-status').on('change', function() {
        var st = $(this).val();
        window.location.href = '<?= base_url('rate_negotiation_allowance/approval') ?>' + (st ? '?status=' + encodeURIComponent(st) : '');
    });

    // Radio Decision Change
    $('input[name="decision"]').on('change', function() {
        if ($(this).val() === 'Reject') {
            $('#group-reject-reason').removeClass('d-none');
            $('#dec_reason').prop('required', true);
            $('#decision-hint').text('Reject: The request is rejected and returned to the Sales Manager with the given reason.');
        } else {
            $('#group-reject-reason').addClass('d-none');
            $('#dec_reason').prop('required', false);
            $('#decision-hint').text('Approve: The active rate for this category will be updated automatically to the requested rate.');
        }
    });

    function formatMoney(n) {
        return Number(n || 0).toLocaleString('id-ID', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    }

    function escHtml(str) {
        return $('<div>').text(str || '').html();
    }

    function renderImpactTable(items, tbodyId, countId, customReqPct) {
        var $tbody = $('#' + tbodyId);
        $tbody.empty();
        if (!items || items.length === 0) {
            $tbody.html('<tr><td colspan="8" class="text-center text-muted py-3">There is no product / costing data for this category.</td></tr>');
            if (countId) $('#' + countId).text('0 Produk');
            return;
        }
        if (countId) $('#' + countId).text(items.length + ' Produk');

        var reqPct = (customReqPct !== undefined && customReqPct !== null) ? Number(customReqPct) : null;

        items.forEach(function(it, idx) {
            var pct = (reqPct !== null) ? reqPct : Number(it.req_rate_pct || 0);
            var bottom = Number(it.bottom_price || 0);
            var curPl = Number(it.current_pricelist || 0);
            var newPl = (reqPct !== null) ? (bottom * (1 + pct / 100)) : Number(it.new_pricelist || 0);
            var diffRp = newPl - curPl;

            var diffBadge = '';
            if (diffRp > 0) {
                diffBadge = '<span class="text-success fw-bold">+' + formatMoney(diffRp) + '</span>';
            } else if (diffRp < 0) {
                diffBadge = '<span class="text-danger fw-bold">' + formatMoney(diffRp) + '</span>';
            } else {
                diffBadge = '<span class="text-muted">Rp 0,00</span>';
            }

            var varianBadge = it.no_uniq_id ? '<span class="badge bg-secondary ms-1">' + escHtml(it.no_uniq_id) + '</span>' : '';

            var tr = '<tr>' +
                '<td class="text-center">' + (idx + 1) + '</td>' +
                '<td class="fw-semibold">' + escHtml(it.nm_category || '-') + '</td>' +
                '<td>' + escHtml(it.nm_product || '-') + varianBadge + '</td>' +
                '<td class="text-end">Rp ' + formatMoney(bottom) + '</td>' +
                '<td class="text-end text-muted">Rp ' + formatMoney(curPl) + '</td>' +
                '<td class="text-center"><span class="badge bg-primary px-2 py-1">' + pct.toFixed(2) + '%</span></td>' +
                '<td class="text-end fw-bold" style="background-color: #fff3cd; color: #856404;">Rp ' + formatMoney(newPl) + '</td>' +
                '<td class="text-end">' + diffBadge + '</td>' +
                '</tr>';
            $tbody.append(tr);
        });
    }

    // Click Decide (GM)
    $(document).on('click', '.btn-decide', function() {
        var id   = $(this).data('id');
        var cat  = $(this).data('category');
        var act  = $(this).data('active');
        var req  = $(this).data('req');
        var diff = $(this).data('diff');
        var by   = $(this).data('by');
        var at   = $(this).data('at');

        $('#decide_id').val(id);
        $('#dec_cat').text(cat);
        $('#dec_by_at').text(by);
        $('#dec_request_time').text(at);
        $('#dec_active').text(act);
        $('#dec_req').text(req);
        $('#dec_diff').text(diff);

        $('#dec_approve').prop('checked', true).trigger('change');
        $('#dec_reason').val('');
        $('#modalDecideLabel').html('<i class="fa fa-gavel me-2"></i>Review Extra Margin Request — ' + cat);

        // Load Detail Impact
        $('#dec_impact_tbody').empty();
        $('#dec_impact_loading').show();
        $('#dec_impact_wrapper').hide();
        $('#dec_impact_count').text('Loading...');

        $.ajax({
            url: '<?= base_url('rate_negotiation_allowance/get_detail_impact') ?>',
            type: 'GET',
            dataType: 'json',
            data: { request_id: id },
            success: function(resp) {
                $('#dec_impact_loading').hide();
                $('#dec_impact_wrapper').show().scrollTop(0).scrollLeft(0);
                if (resp.status == 1) {
                    renderImpactTable(resp.items, 'dec_impact_tbody', 'dec_impact_count');
                } else {
                    $('#dec_impact_tbody').html('<tr><td colspan="8" class="text-center text-danger py-3">' + (resp.pesan || 'Failed to load impact.') + '</td></tr>');
                    $('#dec_impact_count').text('0 Produk');
                }
            },
            error: function() {
                $('#dec_impact_loading').hide();
                $('#dec_impact_wrapper').show().scrollTop(0).scrollLeft(0);
                $('#dec_impact_tbody').html('<tr><td colspan="8" class="text-center text-danger py-3">A network error occurred while loading the impact.</td></tr>');
                $('#dec_impact_count').text('0 Produk');
            }
        });

        $('#modal-decide').modal('show');
    });

    // Submit Decision
    $('#form-decide').on('submit', function(e) {
        e.preventDefault();
        var id       = $('#decide_id').val();
        var decision = $('input[name="decision"]:checked').val();
        var reason   = $('#dec_reason').val();

        if (decision === 'Reject' && !reason.trim()) {
            Swal.fire({ title: 'Validasi', text: 'Rejection reason is required.', icon: 'warning' });
            return;
        }

        var isApprove = (decision === 'Approve');
        var actionUrl = isApprove ? '<?= base_url('rate_negotiation_allowance/approve') ?>' : '<?= base_url('rate_negotiation_allowance/reject') ?>';

        Swal.fire({
            title: isApprove ? 'Approve Request?' : 'Reject Request?',
            text: isApprove ? 'The active rate will be updated to the requested value.' : 'The request will be rejected and returned to the Sales Manager.',
            icon: isApprove ? 'question' : 'warning',
            showCancelButton: true,
            confirmButtonColor: isApprove ? '#28a745' : '#dc3545',
            confirmButtonText: isApprove ? 'Yes, Approve' : 'Yes, Reject',
            cancelButtonText: 'Cancel'
        }).then(function(res) {
            if (!res.isConfirmed) return;

            $('#btn-submit-decision').prop('disabled', true).html('<i class="fa fa-spinner fa-spin me-1"></i> Menyimpan...');

            $.ajax({
                url: actionUrl,
                type: 'POST',
                dataType: 'json',
                data: {
                    id: id,
                    reject_reason: reason
                },
                success: function(resp) {
                    $('#btn-submit-decision').prop('disabled', false).html('<i class="fa fa-save me-1"></i> Save Decision');
                    if (resp.status == 1) {
                        $('#modal-decide').modal('hide');
                        Swal.fire({ title: 'Success!', text: resp.pesan, icon: 'success', timer: 1800, showConfirmButton: false })
                            .then(function() { window.location.reload(); });
                    } else {
                        Swal.fire({ title: 'Failed!', text: resp.pesan, icon: 'error' });
                    }
                },
                error: function(xhr) {
                    $('#btn-submit-decision').prop('disabled', false).html('<i class="fa fa-save me-1"></i> Save Decision');
                    Swal.fire({ title: 'Error!', text: 'Request error: ' + xhr.status, icon: 'error' });
                }
            });
        });
    });

    // View Detail Decided
    $(document).on('click', '.btn-view-decide', function() {
        var id       = $(this).data('id');
        var cat      = $(this).data('category');
        var act      = $(this).data('active');
        var req      = $(this).data('req');
        var by       = $(this).data('by');
        var at       = $(this).data('at');
        var st       = $(this).data('status');
        var decBy    = $(this).data('decided-by');
        var decAt    = $(this).data('decided-at');
        var reason   = $(this).data('reason');

        $('#v_cat').text(cat);
        $('#v_active').text(act);
        $('#v_req').text(req);
        $('#v_by_at').text(by);
        $('#v_request_time').text(at);
        $('#v_dec_by_at').text(decBy);
        $('#v_decision_time').text(decAt);

        if (st === 'Approved') {
            $('#v_status').html('<span class="badge bg-success"><i class="fa fa-check-circle me-1"></i> Approved</span>');
            $('#v_group_reason').addClass('d-none');
        } else {
            $('#v_status').html('<span class="badge bg-danger"><i class="fa fa-times-circle me-1"></i> Rejected</span>');
            $('#v_reason').text(reason);
            $('#v_group_reason').removeClass('d-none');
        }

        // Load Detail Impact
        $('#v_impact_tbody').empty();
        $('#v_impact_loading').show();
        $('#v_impact_wrapper').hide();
        $('#v_impact_count').text('Loading...');

        if (id) {
            $.ajax({
                url: '<?= base_url('rate_negotiation_allowance/get_detail_impact') ?>',
                type: 'GET',
                dataType: 'json',
                data: { request_id: id },
                success: function(resp) {
                    $('#v_impact_loading').hide();
                    $('#v_impact_wrapper').show().scrollTop(0).scrollLeft(0);
                    if (resp.status == 1) {
                        renderImpactTable(resp.items, 'v_impact_tbody', 'v_impact_count');
                    } else {
                        $('#v_impact_tbody').html('<tr><td colspan="8" class="text-center text-danger py-3">' + (resp.pesan || 'Failed to load impact.') + '</td></tr>');
                        $('#v_impact_count').text('0 Produk');
                    }
                },
                error: function() {
                    $('#v_impact_loading').hide();
                    $('#v_impact_wrapper').show().scrollTop(0).scrollLeft(0);
                    $('#v_impact_tbody').html('<tr><td colspan="8" class="text-center text-danger py-3">A network error occurred while loading the impact.</td></tr>');
                    $('#v_impact_count').text('0 Produk');
                }
            });
        } else {
            $('#v_impact_loading').hide();
            $('#v_impact_wrapper').show().scrollTop(0).scrollLeft(0);
            $('#v_impact_tbody').html('<tr><td colspan="8" class="text-center text-muted py-3">Request ID not found.</td></tr>');
            $('#v_impact_count').text('0 Produk');
        }

        $('#modal-view').modal('show');
    });
});
</script>
