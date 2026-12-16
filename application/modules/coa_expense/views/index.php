<div class="card">
    <div class="card-header d-flex justify-content-between align-items-center">
        <h5 class="mb-0">Expense COA Mappings</h5>
        <?php if (has_permission('Coa_expense.Add')): ?>
            <a class="btn btn-primary btn-sm" href="<?= site_url('coa_expense/create') ?>">Add</a>
        <?php endif; ?>
    </div>
    <div class="card-body">
        <div class="table-responsive">
            <table class="table table-bordered table-striped align-middle mb-0">
                <thead><tr><th>Jenis Pengeluaran</th><th>Keterangan</th><th>COA</th><th>Actions</th></tr></thead>
                <tbody>
                <?php foreach (($results ?: []) as $record): ?>
                    <tr>
                        <td><?= html_escape((string) $record->jenis_pengeluaran) ?></td>
                        <td><?= html_escape((string) $record->keterangan) ?></td>
                        <td><?= html_escape(str_replace(';', ', ', (string) $record->coa)) ?></td>
                        <td class="text-nowrap">
                            <?php if (has_permission('Coa_expense.Manage')): ?>
                                <a href="<?= site_url('coa_expense/edit/' . (int) $record->id) ?>" class="btn btn-outline-primary btn-sm">Edit</a>
                            <?php endif; ?>
                            <?php if (has_permission('Coa_expense.Delete')): ?>
                                <?= form_open('coa_expense/delete/' . (int) $record->id, ['class' => 'd-inline', 'onsubmit' => "return confirm('Delete this COA mapping?');"]) ?>
                                <button type="submit" class="btn btn-outline-danger btn-sm">Delete</button>
                                <?= form_close() ?>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                <?php if (!$results): ?>
                    <tr><td colspan="4" class="text-center text-muted">No COA mappings found.</td></tr>
                <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>
