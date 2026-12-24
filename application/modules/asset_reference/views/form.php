<div class="card">
    <div class="card-body">
        <h5 class="mb-3"><?= $editing ? 'Edit' : 'Tambah' ?> <?= html_escape($master['title']) ?></h5>
        <?php if ($error !== ''): ?>
            <div class="alert alert-danger" role="alert"><?= html_escape($error) ?></div>
        <?php endif; ?>
        <?= form_open($form_route) ?>
            <div class="row g-3">
                <?php foreach ($master['fields'] as $name => $field): ?>
                    <?php $type = $field['type'] ?? 'text'; $value = (string) ($values[$name] ?? ''); ?>
                    <div class="col-md-6">
                        <label class="form-label" for="<?= $name ?>"><?= html_escape($field['label']) ?></label>
                        <?php if ($type === 'department'): ?>
                            <select class="form-select" id="<?= $name ?>" name="<?= $name ?>" required>
                                <option value="">Pilih department</option>
                                <?php if ($editing && $value !== '' && !isset($departments[$value])): ?>
                                    <option value="<?= html_escape($value) ?>" selected>Department <?= html_escape($value) ?> (nonaktif)</option>
                                <?php endif; ?>
                                <?php foreach ($departments as $id => $department): ?>
                                    <option value="<?= html_escape((string) $id) ?>" <?= $value === (string) $id ? 'selected' : '' ?>><?= html_escape($department) ?></option>
                                <?php endforeach; ?>
                            </select>
                        <?php elseif ($type === 'years'): ?>
                            <input class="form-control" type="number" min="0" max="2147483647" step="1" id="<?= $name ?>" name="<?= $name ?>" value="<?= html_escape($value) ?>" required>
                        <?php else: ?>
                            <input class="form-control" type="text" maxlength="<?= (int) $field['length'] ?>" id="<?= $name ?>" name="<?= $name ?>" value="<?= html_escape($value) ?>" <?= $editing && $type === 'code' ? 'readonly' : 'required' ?>>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
                <div class="col-md-6">
                    <label class="form-label" for="status">Status</label>
                    <select class="form-select" id="status" name="status" required>
                        <option value="Y" <?= $values['status'] === 'Y' ? 'selected' : '' ?>>Aktif</option>
                        <option value="N" <?= $values['status'] === 'N' ? 'selected' : '' ?>>Nonaktif</option>
                    </select>
                </div>
            </div>
            <div class="d-flex justify-content-end gap-2 mt-4">
                <a href="<?= site_url($route) ?>" class="btn btn-outline-secondary">Kembali</a>
                <button class="btn btn-primary" type="submit">Simpan</button>
            </div>
        <?= form_close() ?>
    </div>
</div>
