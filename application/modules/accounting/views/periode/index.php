<?php
$HAS_CABANG    = ($kdcab !== null);
$ENABLE_MANAGE = $HAS_CABANG && $table_exists && has_permission('Accounting.Manage');

$nm_bulan = array(1 => 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember');
// Pilihan awal = periode aktif, bila belum ada = bulan berjalan.
$sel_bln = $active ? $active['bln'] : (int) date('n');
$sel_thn = $active ? $active['thn'] : (int) date('Y');
list($thn_min, $thn_max) = $year_range;
if ($sel_thn < $thn_min || $sel_thn > $thn_max) {
	$sel_thn = (int) date('Y');
}
$sts_label = array('O' => array('success', 'Aktif'), 'C' => array('default', 'Tutup'));
?>
<?php if ($bad_kdcab !== null) : ?>
	<div class="alert alert-warning">Cabang <b><?= html_escape($bad_kdcab) ?></b> tidak ada di acc_dk_cabang / acc_pastibisa_tb_cabang. Menampilkan cabang <?= html_escape((string) $kdcab) ?>.</div>
<?php endif; ?>
<?php if (!$table_exists) : ?>
	<div class="alert alert-danger">
		<h4>Tabel acc_periode belum ada</h4>
		<p>Jalankan <code>sql/acc_periode.sql</code> di database ini terlebih dahulu.</p>
	</div>
<?php endif; ?>
<?php if (!$HAS_CABANG) : ?>
	<div class="alert alert-danger">
		<h4>Data cabang kosong</h4>
		<p>Isi tabel <code>acc_dk_cabang</code> (kdcab, sts = 1) atau <code>acc_pastibisa_tb_cabang</code> (nocab, subcab) terlebih dahulu.</p>
	</div>
<?php endif; ?>

<div class="card acc-section">
	<div class="card-header acc-section-header">
		<h3 class="card-title acc-section-title">Refresh Periode</h3>
		<?php if ($cabang_list) : ?>
			<form method="get" action="<?= site_url('accounting/periode') ?>" style="display:inline-block; margin-left:10px;">
				<select name="kdcab" class="form-control form-select-sm" style="display:inline-block; width:auto;" onchange="this.form.submit()" title="Cabang">
					<?php foreach ($cabang_list as $c) : ?>
						<option value="<?= html_escape($c['kdcab']) ?>" <?= $c['kdcab'] === $kdcab ? 'selected' : '' ?>><?= html_escape($c['label']) ?></option>
					<?php endforeach; ?>
				</select>
			</form>
		<?php endif; ?>
		<div class="acc-section-actions float-end">
			<span class="badge text-bg-<?= $active ? 'success' : 'danger' ?>">
				Periode aktif: <?= $active ? html_escape($active['label']) : 'tidak ada' ?>
			</span>
		</div>
	</div>
	<div class="card-body">
		<form id="form-periode" class="acc-form" autocomplete="off">
			<input type="hidden" name="kdcab" value="<?= html_escape((string) $kdcab) ?>">
			<p><b>PILIH PERIODE :</b></p>
			<div class="acc-field">
				<label for="f-bulan" class="col-sm-3 form-label">Bulan</label>
				<div class="col-sm-6">
					<select name="bulan" id="f-bulan" class="form-select" <?= $ENABLE_MANAGE ? '' : 'disabled' ?>>
						<?php foreach ($nm_bulan as $i => $nm) : ?>
							<option value="<?= $i ?>" <?= $i === $sel_bln ? 'selected' : '' ?>><?= $nm ?></option>
						<?php endforeach; ?>
					</select>
				</div>
			</div>
			<div class="acc-field">
				<label for="f-tahun" class="col-sm-3 form-label">Tahun</label>
				<div class="col-sm-6">
					<select name="tahun" id="f-tahun" class="form-select" <?= $ENABLE_MANAGE ? '' : 'disabled' ?>>
						<?php for ($y = $thn_min; $y <= $thn_max; $y++) : ?>
							<option value="<?= $y ?>" <?= $y === $sel_thn ? 'selected' : '' ?>><?= $y ?></option>
						<?php endfor; ?>
					</select>
				</div>
			</div>
			<?php if ($ENABLE_MANAGE) : ?>
				<div class="text-center">
					<button type="submit" class="btn btn-success" id="btn-proses"><i class="fa fa-refresh"></i> Proses</button>
				</div>
			<?php endif; ?>
		</form>
	</div>
</div>

<?php if ($table_exists) : ?>
	<div class="card acc-section">
		<div class="card-header acc-section-header">
			<h3 class="card-title acc-section-title">Daftar Periode <?= html_escape((string) $kdcab) ?></h3>
		</div>
		<div class="card-body table-responsive">
			<table class="table table-bordered table-sm table-hover">
				<thead>
					<tr>
						<th width="100">Periode</th>
						<th width="80" class="text-center">Status</th>
						<th width="110">Tgl Buka</th>
						<th width="110">Tgl Tutup</th>
						<th>User</th>
					</tr>
				</thead>
				<tbody>
					<?php if (!$results) : ?>
						<tr><td colspan="5" class="text-center text-muted">Belum ada periode.</td></tr>
					<?php endif; ?>
					<?php foreach ($results as $r) :
						$st = isset($sts_label[$r->stsaktif]) ? $sts_label[$r->stsaktif] : array('warning', $r->stsaktif);
					?>
						<tr>
							<td><?= html_escape($r->periode) ?></td>
							<td class="text-center"><span class="badge text-bg-<?= $st[0] === 'default' ? 'secondary' : $st[0] ?>"><?= html_escape($st[1]) ?></span></td>
							<td><?= html_escape((string) $r->open_date) ?></td>
							<td><?= html_escape((string) $r->closing_date) ?></td>
							<td><?= html_escape((string) $r->user) ?></td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		</div>
	</div>
<?php endif; ?>

<script>
$(function () {
	var URL_REFRESH = siteurl + 'accounting/periode/refresh';
	var BULAN = <?= json_encode($nm_bulan) ?>;

	function failMsg(xhr) {
		return (xhr.responseJSON && xhr.responseJSON.message) ? xhr.responseJSON.message : 'Terjadi kesalahan pada server.';
	}

	$('#form-periode').on('submit', function (e) {
		e.preventDefault();
		var form = $(this);
		var label = BULAN[$('#f-bulan').val()] + ' ' + $('#f-tahun').val();
		swal({
			title: 'Refresh periode?',
			text: 'Periode ' + label + ' menjadi periode aktif. Periode lain di cabang ini ditutup.',
			type: 'warning', showCancelButton: true, confirmButtonText: 'Ya, proses', cancelButtonText: 'Batal', closeOnConfirm: false
		}, function (isConfirm) {
			if (!isConfirm) { return; }
			var btn = $('#btn-proses').prop('disabled', true);
			$.post(URL_REFRESH, form.serialize(), null, 'json').done(function (res) {
				swal({
					title: res.ok ? 'Berhasil' : 'Gagal',
					text: res.ok ? 'Refresh Periode Berhasil. Periode aktif: ' + res.periode + (res.created ? ' (periode baru).' : '.') : res.message,
					type: res.ok ? 'success' : 'error'
				}, function () { if (res.ok) { location.reload(); } });
			}).fail(function (xhr) {
				swal('Gagal', failMsg(xhr), 'error');
			}).always(function () { btn.prop('disabled', false); });
		});
	});
});
</script>
