<div class="card acc-section">
  <div class="card-body text-center" style="padding: 60px 20px;">
    <i class="fa fa-wrench" style="font-size: 48px; color: #d2d6de;"></i>
    <h3><?= html_escape($feature_name !== '' ? $feature_name : 'Fitur ini'); ?> segera hadir</h3>
    <p class="text-muted">Menu ini sudah terdaftar di navbar Accounting, fiturnya belum dibuat.</p>
    <a href="<?= site_url('accounting'); ?>" class="btn btn-primary"><i class="fa fa-dashboard"></i> Kembali ke Dashboard</a>
  </div>
</div>
