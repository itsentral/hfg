<?= $this->template->load_view('header') ?>
<link rel="stylesheet" href="<?= base_url('assets/css/accounting.css') ?>">
<div class="card accounting-content">
<nav class="card-header d-flex flex-wrap align-items-center gap-2" aria-label="Accounting">
    <?php foreach (($acc_navbar ?? []) as $nav): ?>
        <?php if (empty($nav['children'])): ?>
            <a class="btn btn-outline-primary btn-sm" href="<?= html_escape(site_url($nav['link'])) ?>">
                <i class="<?= html_escape($nav['icon']) ?>"></i> <?= html_escape($nav['title']) ?>
            </a>
        <?php else: ?>
            <div class="dropdown">
                <button type="button" class="btn btn-outline-primary btn-sm dropdown-toggle" data-bs-toggle="dropdown" aria-expanded="false">
                    <i class="<?= html_escape($nav['icon']) ?>"></i> <?= html_escape($nav['title']) ?>
                </button>
                <ul class="dropdown-menu">
                    <?php foreach ($nav['children'] as $child): ?>
                        <?php if (isset($child['header'])): ?>
                            <li><h6 class="dropdown-header"><?= html_escape($child['header']) ?></h6></li>
                        <?php else: ?>
                            <li><a class="dropdown-item" href="<?= html_escape(site_url($child['link'])) ?>"><?= html_escape($child['title']) ?></a></li>
                        <?php endif; ?>
                    <?php endforeach; ?>
                </ul>
            </div>
        <?php endif; ?>
    <?php endforeach; ?>
</nav>

<div class="card-body accounting-page-body">
    <?= Template::message() ?>
    <?= $template['body'] ?>
</div>
</div>
<?= $this->template->load_view('footer') ?>
