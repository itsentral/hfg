<?php
$can_add = has_permission($master['permission'] . '.Add');
$can_edit = has_permission($master['permission'] . '.Manage');
$is_cost_center = $master['table'] === 'costcenter';
$success = $this->session->flashdata('asset_reference_success');
?>
<div class="card">
    <div class="card-body">
        <?php if ($success): ?>
            <div class="alert alert-success" role="status"><?= html_escape($success) ?></div>
        <?php endif; ?>
        <?php if ($can_add): ?>
            <div class="d-flex justify-content-end mb-3">
                <a class="btn btn-primary" href="<?= site_url($route . '/add') ?>">
                    <i class="fa fa-plus me-1"></i> Tambah
                </a>
            </div>
        <?php endif; ?>
        <div class="table-responsive">
            <table class="table table-bordered table-hover align-middle" id="asset-reference-list">
                <thead>
                    <tr>
                        <?php foreach ($master['fields'] as $field): ?>
                            <th scope="col"><?= html_escape($field['label']) ?></th>
                        <?php endforeach; ?>
                        <th scope="col">Status</th>
                        <?php if ($can_edit): ?><th scope="col">Aksi</th><?php endif; ?>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($rows as $row): ?>
                        <?php $active = $is_cost_center ? $row['deleted'] === 'N' : $row['status'] === 'Y'; ?>
                        <tr>
                            <?php foreach ($master['fields'] as $name => $field): ?>
                                <?php $value = $name === 'id_dept' ? ($row['department_name'] ?? $row[$name]) : $row[$name]; ?>
                                <td><?= html_escape((string) $value) ?></td>
                            <?php endforeach; ?>
                            <td><span class="badge <?= $active ? 'bg-success' : 'bg-secondary' ?>"><?= $active ? 'Aktif' : 'Nonaktif' ?></span></td>
                            <?php if ($can_edit): ?>
                                <td>
                                    <a class="btn btn-outline-primary btn-sm" href="<?= site_url($route . '/edit/' . rawurlencode((string) $row[$master['key']])) ?>">Edit</a>
                                </td>
                            <?php endif; ?>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>
<script>
$(function () {
    $('#asset-reference-list').DataTable({
        language: {emptyTable: 'Belum ada data master.'}
    });
});
</script>
