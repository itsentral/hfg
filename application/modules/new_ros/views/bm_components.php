<details class="small text-start my-1">
    <summary>Import charge breakdown</summary>
    <?php if ($components): ?>
        <dl class="mb-0 mt-1">
            <?php foreach ($components as $component): ?>
                <div class="d-flex justify-content-between gap-3">
                    <dt class="fw-normal"><?= html_escape($component['label']) ?></dt>
                    <dd class="mb-0 text-nowrap"><?= number_format((float) $component['nominal'], 2) ?></dd>
                </div>
            <?php endforeach; ?>
        </dl>
    <?php else: ?>
        <div class="text-muted">Component details are unavailable for this payment.</div>
    <?php endif; ?>
</details>
