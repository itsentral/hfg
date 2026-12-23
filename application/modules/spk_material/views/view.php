<?php
$status_badges = [
    'Material Requested' => 'bg-warning text-dark',
    'Material On Load'   => 'bg-primary',
    'Material Confirmed' => 'bg-info text-dark',
    'Released'           => 'bg-success',
    'Cancelled'          => 'bg-danger',
];
$badge_class = $status_badges[$spk['status'] ?? ''] ?? 'bg-secondary';
?>

<style>
    .skeleton {
        border-radius: 4px;
        animation: shimmer 1.5s infinite linear;
        background: linear-gradient(90deg, #f2f2f2 25%, #e0e0e0 50%, #f2f2f2 75%);
        background-size: 200% 100%;
    }

    .skeleton-line { height: 20px; margin: 8px 0; }
    .skeleton-line.medium { width: 80%; }
    .skeleton-line.tall { height: 40px; }
    .skeleton-block { height: 120px; margin: 12px 0; }

    @keyframes shimmer {
        0% { background-position: 200% 0; }
        100% { background-position: -200% 0; }
    }

    .product-line {
        border: 1px solid #e0e0e0;
        border-radius: 8px;
        padding: 16px;
        margin-bottom: 12px;
        background: #fafbfc;
        position: relative;
    }

    .product-line .line-number {
        position: absolute;
        top: -10px;
        left: 12px;
        background: #556ee6;
        color: #fff;
        border-radius: 50%;
        width: 24px;
        height: 24px;
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 12px;
        font-weight: bold;
    }
</style>

<div id="skeleton-view">
    <div class="card">
        <div class="card-body">
            <div class="skeleton skeleton-line medium"></div>
            <div class="row g-3 mb-3">
                <?php for ($i = 0; $i < 4; $i++): ?>
                    <div class="col-md-3"><div class="skeleton skeleton-line tall"></div></div>
                <?php endfor; ?>
            </div>
            <div class="skeleton skeleton-block"></div>
            <div class="skeleton skeleton-block"></div>
        </div>
    </div>
</div>

<div id="content-view" style="display:none;">
    <div class="card">
        <div class="card-body">

            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                <h5 class="mb-0"><i class="fa fa-clipboard-list"></i> SPK Material Detail</h5>
                <div class="d-flex align-items-center gap-2">
                    <span class="text-muted small">Status</span>
                    <span class="badge <?= $badge_class ?>"><?= htmlspecialchars((string) $spk['status']) ?></span>
                </div>
            </div>

            <div class="row g-3 mb-4">
                <div class="col-md-3">
                    <label class="form-label">SPK No</label>
                    <input type="text" class="form-control" readonly value="<?= htmlspecialchars((string) $spk['spk_no'], ENT_QUOTES, 'UTF-8') ?>">
                </div>
                <div class="col-md-3">
                    <label class="form-label">SPK Date</label>
                    <input type="text" class="form-control" readonly value="<?= date('Y-m-d', strtotime((string) $spk['tgl_spk'])) ?>">
                </div>
                <div class="col-md-3">
                    <label class="form-label">Due Date</label>
                    <input type="text" class="form-control" readonly value="<?= !empty($spk['due_date']) ? date('Y-m-d', strtotime((string) $spk['due_date'])) : '-' ?>">
                </div>
                <div class="col-md-3">
                    <label class="form-label">Shift</label>
                    <input type="text" class="form-control" readonly value="<?= htmlspecialchars((string) ($spk['shift_names'] ?? '-'), ENT_QUOTES, 'UTF-8') ?>">
                </div>
            </div>

            <div class="d-flex justify-content-between align-items-center mb-3">
                <h6 class="mb-0"><i class="fa fa-boxes-stacked me-1"></i> Daftar Produk</h6>
            </div>

            <?php if (!empty($details)): ?>
                <?php foreach ($details as $idx => $row): ?>
                    <div class="product-line">
                        <span class="line-number"><?= $idx + 1 ?></span>
                        <div class="row g-3 mt-1">
                            <div class="col-md-5">
                                <label class="form-label">Produk</label>
                                <input type="text" class="form-control" readonly value="<?= htmlspecialchars((string) $row['nm_produk_fg'], ENT_QUOTES, 'UTF-8') ?>">
                            </div>
                            <div class="col-md-2">
                                <label class="form-label">Target Qty</label>
                                <input type="text" class="form-control" readonly value="<?= number_format((float) $row['target_qty'], 0, '.', '') ?>">
                            </div>
                            <div class="col-md-2">
                                <label class="form-label">Weight/Unit</label>
                                <input type="text" class="form-control" readonly value="<?= number_format((float) $row['berat_per_unit'], 2, '.', '') ?>">
                            </div>
                            <div class="col-md-3">
                                <label class="form-label">Total Weight (Kg)</label>
                                <input type="text" class="form-control" readonly value="<?= number_format((float) $row['total_weight'], 2, '.', '') ?>">
                            </div>
                            <div class="col-12">
                                <label class="form-label">Notes</label>
                                <textarea class="form-control" rows="2" readonly><?= htmlspecialchars((string) ($row['notes'] ?? ''), ENT_QUOTES, 'UTF-8') ?></textarea>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            <?php else: ?>
                <div class="text-muted text-center py-3">No product details.</div>
            <?php endif; ?>

            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mt-4">
                <div class="text-muted small">
                    Created by <?= htmlspecialchars((string) (!empty($spk['created_by_name']) ? $spk['created_by_name'] : $spk['created_by'])) ?>
                    · <?= date('d/m/Y H:i', strtotime((string) $spk['created_at'])) ?>
                </div>
                <div class="d-flex gap-2">
                    <a href="<?= site_url('spk_material') ?>" class="btn btn-sm btn-secondary">
                        <i class="fa fa-arrow-left"></i> Back
                    </a>
                    <a href="<?= site_url('spk_material/print_pdf') . '?spk_no=' . rawurlencode((string) $spk['spk_no']) . '&id=' . (int) $spk['id'] ?>" target="_blank" class="btn btn-sm btn-primary">
                        <i class="fa fa-file-pdf"></i> Print PDF
                    </a>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
    $(document).ready(function() {
        setTimeout(function() {
            $('#skeleton-view').hide();
            $('#content-view').fadeIn(200);
        }, 300);
    });
</script>
