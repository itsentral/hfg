<?php
$rupiah = function ($n) {
  return 'Rp ' . number_format((float) $n, 0, ',', '.');
};
// Format ringkas untuk kartu KPI: 4,85 M / 920 Jt
$ringkas = function ($n) {
  $n = (float) $n;
  if (abs($n) >= 1000000000) {
    return 'Rp ' . number_format($n / 1000000000, 2, ',', '.') . ' M';
  }
  if (abs($n) >= 1000000) {
    return 'Rp ' . number_format($n / 1000000, 0, ',', '.') . ' Jt';
  }
  return 'Rp ' . number_format($n, 0, ',', '.');
};
$angka = function ($n) {
  $n = (float) $n;
  $s = number_format(abs($n), 0, ',', '.');
  return $n < -0.004 ? '<span class="text-red">(' . $s . ')</span>' : $s;
};
?>
<style>
  .acc-toolbar { margin-bottom: 15px; }
  .acc-kpi { background: #fff; border-radius: 4px; padding: 14px 16px; margin-bottom: 20px; box-shadow: 0 1px 2px rgba(0, 0, 0, .1); border-left: 4px solid #ccc; }
  .acc-kpi .acc-kpi-title { font-weight: 600; color: #175477; }
  .acc-kpi .acc-kpi-icon { float: right; font-size: 26px; opacity: .25; }
  .acc-kpi .acc-kpi-value { font-size: 24px; font-weight: 600; margin: 6px 0 4px; white-space: nowrap; }
  .acc-kpi .acc-kpi-growth { font-size: 12px; color: #777; }
  .acc-kpi .up { color: #00a65a; }
  .acc-kpi .down { color: #dd4b39; }
  .acc-chart-box { position: relative; height: 300px; }
  .acc-chart-box.sm { height: 260px; }
  .acc-mtable { font-size: 12px; }
  .acc-mtable td, .acc-mtable th { text-align: right; white-space: nowrap; font-family: Consolas, monospace; }
  .acc-mtable td:first-child, .acc-mtable th:first-child { text-align: left; font-family: inherit; }
</style>

<?php if ($kdcab === null) : ?>
  <div class="alert alert-danger"><p>Data cabang kosong.</p></div>
<?php elseif (!$summary) : ?>
  <div class="alert alert-warning"><p>Belum ada data acc_coa untuk cabang <?= html_escape($kdcab) ?>. Isi Chart of Account dan Saldo Awal dulu.</p></div>
<?php else :
  $s      = $summary['series'];
  $labels = $summary['labels'];
  $belum  = array();
  foreach ($summary['months'] as $b) {
    if (empty($summary['posted'][$b])) {
      $belum[] = $labels[$b - 1];
    }
  }
  $tabel = function ($title, $rows) use ($labels, $angka) { ?>
    <div class="table-responsive">
      <table class="table table-sm table-striped acc-mtable mb-0">
        <thead><tr><th><?= html_escape($title) ?></th><?php foreach ($labels as $l) : ?><th><?= $l ?></th><?php endforeach; ?><th>Total</th></tr></thead>
        <tbody>
          <?php foreach ($rows as $r) : ?>
            <tr>
              <td><b><?= html_escape($r[0]) ?></b></td>
              <?php foreach ($r[1] as $v) : ?><td><?= $angka($v) ?></td><?php endforeach; ?>
              <td><b><?= $r[2] === null ? '-' : $angka($r[2]) ?></b></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php };
?>

<div class="acc-toolbar clearfix">
  <form method="get" action="<?= site_url('accounting') ?>" class="acc-filter float-end">
    <label>Tahun</label>
    <select name="tahun" class="form-control form-select-sm" onchange="this.form.submit()">
      <?php foreach ($years as $y) : ?>
        <option value="<?= $y ?>" <?= $y === $summary['thn'] ? 'selected' : '' ?>><?= $y ?><?= $active && (int) $active['thn'] === $y ? ' (aktif)' : '' ?></option>
      <?php endforeach; ?>
    </select>
  </form>
  <span class="text-muted">Ringkasan keuangan <b>Januari - <?= $labels[$summary['sampai'] - 1] ?> <?= $summary['thn'] ?></b> &middot; cabang <?= html_escape($kdcab) ?></span>
</div>

<?php if ($belum) : ?>
  <div class="alert alert-info" style="padding:8px 15px">Bulan belum diposting: <?= html_escape(implode(', ', $belum)) ?>. Mutasi bulan tersebut belum masuk dashboard, jalankan <a href="<?= site_url('accounting/posting_jurnal') ?>">Posting Jurnal</a>.</div>
<?php endif; ?>

<!-- KPI -->
<div class="row">
  <?php foreach ($summary['kpi'] as $k) : ?>
    <div class="col-lg-3 col-sm-6">
      <div class="acc-kpi" style="border-left-color: <?= $k['color']; ?>;">
        <i class="<?= $k['icon']; ?> acc-kpi-icon"></i>
        <div class="acc-kpi-title"><?= $k['title']; ?></div>
        <div class="acc-kpi-value" style="color: <?= $k['color']; ?>;" title="<?= $rupiah($k['value']); ?>"><?= $ringkas($k['value']); ?></div>
        <div class="acc-kpi-growth">
          <?php if ($k['growth'] === null) : ?>
            Tidak ada pembanding <?= $k['before_label'] ?>
          <?php else : ?>
            <span class="<?= $k['growth'] >= 0 ? 'up' : 'down'; ?>">
              <i class="fa fa-arrow-<?= $k['growth'] >= 0 ? 'up' : 'down'; ?>"></i> <?= number_format(abs($k['growth']), 1, ',', '.'); ?>%
            </span>
            dibanding <?= $k['before_label'] ?> (<?= $ringkas($k['before']) ?>)
          <?php endif; ?>
        </div>
      </div>
    </div>
  <?php endforeach; ?>
</div>

<!-- Omzet, HPP, Laba Kotor -->
<div class="card acc-section">
  <div class="card-header acc-section-header">
    <h3 class="card-title acc-section-title">Omzet, HPP, dan Laba Kotor per Bulan</h3>
    <div class="acc-section-actions">
      <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-toggle="collapse"
        data-bs-target="#acc-dashboard-omzet" aria-controls="acc-dashboard-omzet" aria-expanded="true" aria-label="Tampilkan atau sembunyikan grafik omzet">
        <i class="fa fa-chevron-down" aria-hidden="true"></i>
      </button>
    </div>
  </div>
  <div class="collapse show" id="acc-dashboard-omzet"><div class="card-body">
    <div class="acc-chart-box"><canvas id="chartOmzet"></canvas></div>
    <?php $tabel('Laba Kotor', array(
      array('Omzet (4xxx)', $s['omzet'], $summary['total']['omzet']),
      array('HPP (51xx)', $s['hpp'], $summary['total']['hpp']),
      array('Laba Kotor', $s['laba_kotor'], $summary['total']['laba_kotor']),
    )); ?>
  </div></div>
</div>

<div class="row">
  <div class="col-md-6">
    <div class="card acc-section">
      <div class="card-header acc-section-header"><h3 class="card-title acc-section-title">Piutang (AR) vs Hutang (AP), Saldo Akhir Bulan</h3></div>
      <div class="card-body">
        <div class="acc-chart-box sm"><canvas id="chartArAp"></canvas></div>
      </div>
    </div>
  </div>
  <div class="col-md-6">
    <div class="card acc-section">
      <div class="card-header acc-section-header"><h3 class="card-title acc-section-title">Komposisi Beban s.d. <?= $labels[$summary['sampai'] - 1] ?> <?= $summary['thn'] ?></h3></div>
      <div class="card-body">
        <?php if ($summary['komposisi']['values']) : ?>
          <div class="acc-chart-box sm"><canvas id="chartBeban"></canvas></div>
        <?php else : ?>
          <p class="text-muted text-center" style="padding:100px 0">Belum ada beban.</p>
        <?php endif; ?>
      </div>
    </div>
  </div>
</div>
<div class="card acc-section">
  <div class="card-body">
    <?php $tabel('AR vs AP', array(
      array('Piutang Usaha (1102)', $s['piutang'], null),
      array('Hutang Usaha (2101)', $s['hutang'], null),
      array('Kas & Bank (1101)', $s['kas'], null),
    )); ?>
  </div>
</div>

<!-- Laba Bersih & Biaya -->
<div class="row">
  <div class="col-md-6">
    <div class="card acc-section">
      <div class="card-header acc-section-header"><h3 class="card-title acc-section-title">Laba Bersih</h3></div>
      <div class="card-body"><div class="acc-chart-box sm"><canvas id="chartLaba"></canvas></div></div>
    </div>
  </div>
  <div class="col-md-6">
    <div class="card acc-section">
      <div class="card-header acc-section-header"><h3 class="card-title acc-section-title">Biaya Operasional (52xx + 6xxx)</h3></div>
      <div class="card-body"><div class="acc-chart-box sm"><canvas id="chartBiaya"></canvas></div></div>
    </div>
  </div>
</div>
<div class="card acc-section">
  <div class="card-body">
    <?php $tabel('Laba & Biaya', array(
      array('Laba Bersih Bulan', $s['laba'], $summary['total']['laba']),
      array('Laba Bersih Kumulatif', $s['laba_kum'], null),
      array('Biaya Operasional', $s['biaya'], $summary['total']['biaya']),
    )); ?>
  </div>
</div>

<!-- Jurnal terbaru -->
<div class="card acc-section">
  <div class="card-header acc-section-header">
    <h3 class="card-title acc-section-title">Transaksi Jurnal Terbaru</h3>
    <div class="acc-section-actions float-end">
      <a href="<?= site_url('accounting/jurnal_umum'); ?>" class="btn btn-sm btn-outline-secondary">Jurnal Umum</a>
    </div>
  </div>
  <div class="card-body">
    <div class="table-responsive">
      <table class="table table-hover mb-0">
        <thead>
          <tr>
            <th>Tanggal</th>
            <th>Tipe</th>
            <th>No. Bukti</th>
            <th>Keterangan</th>
            <th class="text-end">Total</th>
          </tr>
        </thead>
        <tbody>
          <?php if (!$summary['jurnal_terbaru']) : ?>
            <tr><td colspan="5" class="text-center text-muted">Belum ada jurnal.</td></tr>
          <?php endif; ?>
          <?php foreach ($summary['jurnal_terbaru'] as $j) : ?>
            <tr>
              <td><?= date('d M Y', strtotime($j->tanggal)); ?></td>
              <td><span class="badge text-bg-secondary"><?= html_escape($j->tipe); ?></span></td>
              <td><?= html_escape($j->nomor); ?></td>
              <td><?= html_escape($j->keterangan); ?></td>
              <td class="text-end"><?= $rupiah($j->total); ?></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js"></script>
<script>
  (function () {
    var labels = <?= json_encode($labels); ?>;
    var s = <?= json_encode($s); ?>;
    var komposisi = <?= json_encode($summary['komposisi']); ?>;

    var rupiah = function (v) { return 'Rp ' + Number(v).toLocaleString('id-ID', { maximumFractionDigits: 0 }); };
    var juta = function (v) { return (v / 1000000).toLocaleString('id-ID', { maximumFractionDigits: 1 }) + ' Jt'; };
    var tip = { callbacks: { label: function (c) { return c.dataset.label + ': ' + rupiah(c.parsed.y); } } };
    var base = function (extra) {
      return Object.assign({
        maintainAspectRatio: false,
        interaction: { mode: 'index', intersect: false },
        scales: { y: { ticks: { callback: juta } } },
        plugins: { tooltip: tip }
      }, extra || {});
    };

    new Chart(document.getElementById('chartOmzet'), {
      type: 'bar',
      data: {
        labels: labels,
        datasets: [
          { label: 'Omzet', data: s.omzet, backgroundColor: '#3c8dbc' },
          { label: 'HPP', data: s.hpp, backgroundColor: '#dd4b39' },
          { label: 'Laba Kotor', data: s.laba_kotor, type: 'line', borderColor: '#00a65a', backgroundColor: '#00a65a', tension: .3 }
        ]
      },
      options: base()
    });

    new Chart(document.getElementById('chartArAp'), {
      type: 'line',
      data: {
        labels: labels,
        datasets: [
          { label: 'Piutang (AR)', data: s.piutang, borderColor: '#3c8dbc', backgroundColor: 'rgba(60,141,188,.2)', fill: true, tension: .3 },
          { label: 'Hutang (AP)', data: s.hutang, borderColor: '#dd4b39', backgroundColor: 'rgba(221,75,57,.1)', fill: true, tension: .3 }
        ]
      },
      options: base()
    });

    if (document.getElementById('chartBeban')) {
      var total = komposisi.values.reduce(function (a, b) { return a + b; }, 0);
      new Chart(document.getElementById('chartBeban'), {
        type: 'doughnut',
        data: { labels: komposisi.labels, datasets: [{ data: komposisi.values, backgroundColor: ['#3c8dbc', '#00a65a', '#f39c12', '#605ca8', '#dd4b39', '#39cccc', '#d2d6de'] }] },
        options: {
          maintainAspectRatio: false,
          plugins: {
            legend: { position: 'right' },
            tooltip: { callbacks: { label: function (c) { return c.label + ': ' + rupiah(c.parsed) + ' (' + (total ? (c.parsed / total * 100).toFixed(1) : 0) + '%)'; } } }
          }
        }
      });
    }

    new Chart(document.getElementById('chartLaba'), {
      type: 'bar',
      data: {
        labels: labels,
        datasets: [
          { label: 'Laba Bulan', data: s.laba, backgroundColor: s.laba.map(function (v) { return v < 0 ? '#dd4b39' : '#00c0ef'; }) },
          { label: 'Laba Kumulatif', data: s.laba_kum, type: 'line', borderColor: '#f39c12', backgroundColor: '#f39c12', tension: .3 }
        ]
      },
      options: base()
    });

    new Chart(document.getElementById('chartBiaya'), {
      type: 'line',
      data: { labels: labels, datasets: [{ label: 'Biaya Operasional', data: s.biaya, borderColor: '#dd4b39', backgroundColor: 'rgba(221,75,57,.15)', fill: true, tension: .3 }] },
      options: base()
    });
  })();
</script>
<?php endif; ?>
