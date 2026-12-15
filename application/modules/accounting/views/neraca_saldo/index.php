<?php
$qs = $sel ? http_build_query(array('periode' => $sel['label'], 'level' => $level, 'nol' => $nol ? '1' : '0')) : '';
?>
<style>
	.ns-num { text-align: right; font-family: Consolas, monospace; white-space: nowrap; }
	.ns-no { font-family: Consolas, monospace; white-space: nowrap; color: #777; }
	.ns-table td { border-top: none !important; }
	.ns-table thead th { background: #3c8dbc; color: #fff; }
	.ns-table tr.ns-sec td { background: #eef3f8; font-size: 14px; }
	.ns-table tr.ns-sub td { border-top: 1px solid #ccc !important; }
	.ns-table tr.ns-tot td { border-top: 2px solid #333 !important; background: #f7f7f7; }
</style>

<?php if ($kdcab === null) : ?>
	<div class="alert alert-danger"><p>Data cabang kosong.</p></div>
<?php elseif (!$periods) : ?>
	<div class="alert alert-warning"><p>Belum ada periode di acc_coa cabang <?= html_escape($kdcab) ?>.</p></div>
<?php endif; ?>

<div class="card acc-section">
	<div class="card-header acc-section-header"><h3 class="card-title acc-section-title">Neraca Saldo (Trial Balance)</h3></div>
	<form method="get" action="<?= site_url('accounting/neraca_saldo') ?>" class="acc-filter" style="padding:10px 15px">
		<div class="acc-field">
			<label>Periode</label>
			<select name="periode" class="form-control form-select-sm">
				<?php foreach ($periods as $p) : ?>
					<option value="<?= $p['label'] ?>" <?= $sel && $p['label'] === $sel['label'] ? 'selected' : '' ?>><?= $p['label'] ?><?= $active && $active['label'] === $p['label'] ? ' (aktif)' : '' ?></option>
				<?php endforeach; ?>
			</select>
		</div>
		<div class="acc-field" style="margin-left:10px">
			<label>Level</label>
			<select name="level" class="form-control form-select-sm">
				<?php for ($i = 2; $i <= 5; $i++) : ?>
					<option value="<?= $i ?>" <?= $i === $level ? 'selected' : '' ?>>Level <?= $i ?></option>
				<?php endfor; ?>
			</select>
		</div>
		<div class="acc-check" style="margin-left:10px">
			<input type="hidden" name="nol" value="0">
			<label><input class="form-check-input mt-0" type="checkbox" name="nol" value="1" <?= $nol ? 'checked' : '' ?>> Tampilkan akun tanpa saldo dan mutasi</label>
		</div>
		<button type="submit" class="btn btn-success btn-sm" style="margin-left:10px"><i class="fa fa-search"></i> Tampilkan</button>
		<?php if ($result) : ?>
			<a href="<?= site_url('accounting/neraca_saldo/excel?' . $qs) ?>" class="btn btn-outline-secondary btn-sm"><i class="fa fa-file-excel-o"></i> Excel</a>
		<?php endif; ?>
		<?php if ($per_row) : ?>
			<span style="margin-left:10px">
				<?php if ($per_row->stslock === '1') : ?><span class="badge text-bg-danger">Ditutup</span>
				<?php elseif ($per_row->stspost === '1') : ?><span class="badge text-bg-success">Sudah diposting</span>
				<?php else : ?><span class="badge text-bg-secondary">Belum diposting</span><?php endif; ?>
			</span>
		<?php endif; ?>
	</form>
</div>

<?php if ($result) : ?>
	<?php if ($per_row && $per_row->stspost !== '1') : ?>
		<div class="alert alert-info">Periode <?= html_escape($sel['label']) ?> belum diposting, kolom debet/kredit belum berisi mutasi bulan ini. Jalankan <a href="<?= site_url('accounting/posting_jurnal') ?>">Posting Jurnal</a> dulu.</div>
	<?php endif; ?>
	<?php if (!$result['balance_awal'] || !$result['balance_mutasi'] || !$result['balance_akhir']) : ?>
		<div class="alert alert-warning">Neraca saldo tidak seimbang. Periksa saldo awal (menu Saldo Awal) dan hasil posting.</div>
	<?php endif; ?>
	<div class="card acc-section">
		<div class="card-header acc-section-header text-center">
			<h3 class="card-title acc-section-title" style="display:block">NERACA SALDO (TRIAL BALANCE) LEVEL <?= (int) $level ?><br>
				<small>Periode <?= html_escape($sel['label']) ?> &middot; <?= html_escape((string) $nama_cab) ?></small></h3>
		</div>
		<div class="card-body table-responsive">
			<?php $xls = false; include __DIR__ . '/_table.php'; ?>
			<p class="form-text">Saldo awal dan saldo akhir ditampilkan menurut saldo normal akun: kewajiban, ekuitas, dan pendapatan (2xxx-4xxx) sesuai saldo kredit, akun lain sesuai saldo debit. Nilai merah = saldo berlawanan.
				Baris kontrol memakai saldo bertanda (debit positif) dari semua akun daun: saldo awal dan saldo akhir harus 0, debet harus sama dengan kredit.</p>
		</div>
	</div>
<?php endif; ?>
