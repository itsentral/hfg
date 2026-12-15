<?php
$qs = '';
if ($sel) {
	$q = array('periode' => $sel['label'], 'level' => $level, 'nol' => $nol ? '1' : '0', 'py' => $opt['py'], 'py_mode' => $opt['py_mode'], 'k' => array());
	foreach (array('prev', 'cur', 'ytd') as $kk) {
		if ($opt[$kk]) {
			$q['k'][] = $kk;
		}
	}
	if (!$q['k']) {
		$q['k'][] = 'none';
	}
	$qs = http_build_query($q);
}
?>
<style>
	.lr-num { text-align: right; font-family: Consolas, monospace; white-space: nowrap; }
	.lr-no { font-family: Consolas, monospace; white-space: nowrap; color: #777; }
	.lr-table td { border-top: none !important; }
	.lr-table thead th { background: #3c8dbc; color: #fff; vertical-align: middle !important; }
	.lr-table thead th small { color: #dde9f3; font-weight: normal; }
	.lr-table tr.lr-head td { background: #eef3f8; }
	.lr-table tr.lr-sub td { border-top: 1px solid #ccc !important; }
	.lr-table tr.lr-sum td { border-top: 2px solid #333 !important; background: #f7f7f7; }
	.lr-table tr.lr-final td { border-top: 2px solid #333 !important; border-bottom: 3px double #333 !important; background: #fff8e1; font-size: 14px; }
	.lr-filter .acc-field, .lr-filter .acc-check { margin-right: 12px; }
</style>

<?php if ($kdcab === null) : ?>
	<div class="alert alert-danger"><p>Data cabang kosong.</p></div>
<?php elseif (!$periods) : ?>
	<div class="alert alert-warning"><p>Belum ada periode di acc_coa cabang <?= html_escape($kdcab) ?>.</p></div>
<?php endif; ?>

<div class="card acc-section">
	<div class="card-header acc-section-header"><h3 class="card-title acc-section-title">Laporan Laba Rugi (Income Statement)</h3></div>
	<form method="get" action="<?= site_url('accounting/laba_rugi') ?>" class="acc-filter lr-filter" style="padding:10px 15px">
		<div class="acc-field">
			<label>Periode</label>
			<select name="periode" class="form-control form-select-sm">
				<?php foreach ($periods as $p) : ?>
					<option value="<?= $p['label'] ?>" <?= $sel && $p['label'] === $sel['label'] ? 'selected' : '' ?>><?= $p['label'] ?><?= $active && $active['label'] === $p['label'] ? ' (aktif)' : '' ?></option>
				<?php endforeach; ?>
			</select>
		</div>
		<div class="acc-field">
			<label>Level</label>
			<select name="level" class="form-control form-select-sm">
				<?php for ($i = 3; $i <= 5; $i++) : ?>
					<option value="<?= $i ?>" <?= $i === $level ? 'selected' : '' ?>>Level <?= $i ?></option>
				<?php endfor; ?>
			</select>
		</div>
		<div class="acc-check">
			<input type="hidden" name="nol" value="0">
			<label><input class="form-check-input mt-0" type="checkbox" name="nol" value="1" <?= $nol ? 'checked' : '' ?>> Tampilkan akun bernilai 0</label>
		</div>
		<div style="margin-top:8px">
			<label style="margin-right:8px">Kolom tahun berjalan:</label>
			<input type="hidden" name="k[]" value="none">
			<label class="d-inline-flex align-items-center gap-2 me-2"><input class="form-check-input mt-0" type="checkbox" name="k[]" value="prev" <?= $opt['prev'] ? 'checked' : '' ?>> Previous YTD (s.d. bulan lalu)</label>
			<label class="d-inline-flex align-items-center gap-2 me-2"><input class="form-check-input mt-0" type="checkbox" name="k[]" value="cur" <?= $opt['cur'] ? 'checked' : '' ?>> Current Month</label>
			<label class="d-inline-flex align-items-center gap-2 me-2"><input class="form-check-input mt-0" type="checkbox" name="k[]" value="ytd" <?= $opt['ytd'] ? 'checked' : '' ?>> Year-To-Date (saldo akhir tahun ini)</label>
		</div>
		<div style="margin-top:8px">
			<div class="acc-field">
				<label>Pembanding tahun sebelumnya</label>
				<select name="py" class="form-control form-select-sm">
					<option value="0" <?= $opt['py'] === 0 ? 'selected' : '' ?>>Tidak ada</option>
					<?php for ($i = 1; $i <= 5; $i++) : ?>
						<option value="<?= $i ?>" <?= $opt['py'] === $i ? 'selected' : '' ?>><?= $i ?> tahun</option>
					<?php endfor; ?>
				</select>
			</div>
			<div class="acc-field">
				<select name="py_mode" class="form-control form-select-sm">
					<option value="sama" <?= $opt['py_mode'] === 'sama' ? 'selected' : '' ?>>YTD bulan yang sama</option>
					<option value="penuh" <?= $opt['py_mode'] === 'penuh' ? 'selected' : '' ?>>Setahun penuh (s.d. Desember)</option>
				</select>
			</div>
			<button type="submit" class="btn btn-success btn-sm"><i class="fa fa-search"></i> Tampilkan</button>
			<?php if ($result) : ?>
				<a href="<?= site_url('accounting/laba_rugi/excel?' . $qs) ?>" class="btn btn-outline-secondary btn-sm"><i class="fa fa-file-excel-o"></i> Excel</a>
			<?php endif; ?>
			<?php if ($per_row) : ?>
				<span style="margin-left:10px">
					<?php if ($per_row->stslock === '1') : ?><span class="badge text-bg-danger">Ditutup</span>
					<?php elseif ($per_row->stspost === '1') : ?><span class="badge text-bg-success">Sudah diposting</span>
					<?php else : ?><span class="badge text-bg-secondary">Belum diposting</span><?php endif; ?>
				</span>
			<?php endif; ?>
		</div>
	</form>
</div>

<?php if ($result) : ?>
	<?php if ($per_row && $per_row->stspost !== '1') : ?>
		<div class="alert alert-info">Periode <?= html_escape($sel['label']) ?> belum diposting, mutasi bulan ini belum masuk. Jalankan <a href="<?= site_url('accounting/posting_jurnal') ?>">Posting Jurnal</a> dulu.</div>
	<?php endif; ?>
	<?php if ($result['unmapped']) : ?>
		<div class="alert alert-warning">Akun berikut belum masuk susunan laporan dan ditampilkan di LAIN-LAIN: <?= html_escape(implode(', ', $result['unmapped'])) ?>.</div>
	<?php endif; ?>
	<?php if (!$result['match']) : ?>
		<div class="alert alert-danger">Net profit tidak sama dengan jumlah saldo akun laba rugi. Laporkan ke admin.</div>
	<?php endif; ?>
	<div class="card acc-section">
		<div class="card-header acc-section-header text-center">
			<h3 class="card-title acc-section-title" style="display:block">INCOME STATEMENT LEVEL <?= (int) $level ?><br>
				<small>Periode <?= html_escape($sel['label']) ?> &middot; <?= html_escape((string) $nama_cab) ?></small></h3>
		</div>
		<div class="card-body table-responsive">
			<?php $xls = false; include __DIR__ . '/_table.php'; ?>
			<p class="form-text">Pendapatan dan gain ditampilkan positif bila saldo kredit, beban positif bila saldo debit. Angka dalam kurung = berlawanan (rugi atau saldo terbalik).
				Baris laba (GROSS PROFIT, OPERATING PROFIT, ...) adalah laba kumulatif dari seksi di atasnya. NET PROFIT AFTER TAX Year-To-Date sama dengan laba berjalan di Neraca.</p>
		</div>
	</div>
<?php endif; ?>
