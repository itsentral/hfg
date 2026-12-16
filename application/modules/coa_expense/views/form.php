<?php $selected = explode(';', (string) ($row['coa'] ?? '')); ?>
<div class="card">
    <div class="card-header"><h5 class="mb-0"><?= empty($row['id']) ? 'Add COA Mapping' : 'Edit COA Mapping' ?></h5></div>
    <div class="card-body">
        <?php if ($error !== ''): ?>
            <div class="alert alert-danger" role="alert"><?= html_escape($error) ?></div>
        <?php endif; ?>
        <?= form_open('coa_expense/save') ?>
        <input type="hidden" name="id" value="<?= (int) ($row['id'] ?? 0) ?>">
        <div class="row">
            <div class="col-md-4 mb-3">
                <label class="form-label" for="jenis_pengeluaran">Jenis Pengeluaran</label>
                <select name="jenis_pengeluaran" id="jenis_pengeluaran" class="form-select coa-expense-select" required>
                    <option value="">Select an expense type</option>
                    <?php foreach ($expense_types as $type): ?>
                        <option value="<?= html_escape($type) ?>" <?= ($row['jenis_pengeluaran'] ?? '') === $type ? 'selected' : '' ?>><?= html_escape($type) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-8 mb-3">
                <label class="form-label" for="coa">COA</label>
                <select name="coa[]" id="coa" class="form-select coa-expense-select" multiple required data-placeholder="Select COA accounts">
                    <?php foreach ($accounts as $code => $label): ?>
                        <option value="<?= html_escape((string) $code) ?>" <?= in_array((string) $code, $selected, true) ? 'selected' : '' ?>><?= html_escape($label) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
        </div>
        <div class="mb-3">
            <label class="form-label" for="keterangan">Keterangan</label>
            <textarea name="keterangan" id="keterangan" class="form-control" rows="3" maxlength="255" required><?= html_escape($row['keterangan'] ?? '') ?></textarea>
        </div>
        <button type="submit" class="btn btn-primary">Save</button>
        <a href="<?= site_url('coa_expense') ?>" class="btn btn-outline-secondary">Cancel</a>
        <?= form_close() ?>
    </div>
</div>
<script>
    document.addEventListener('DOMContentLoaded', function () {
        if (window.jQuery && jQuery.fn.select2) {
            jQuery('.coa-expense-select').select2({width: '100%'});
        }
    });
</script>
