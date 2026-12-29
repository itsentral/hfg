<?php
$CAN = $active && $st['block'] === null && has_permission('Accounting.Manage');
$per = $st['periode'];
$sts = array('O' => array('success', 'Aktif'), 'C' => array('default', 'Tutup'));
?>
<?php if ($st['block'] !== null) : ?>
	<div class="alert alert-warning"><p><?= html_escape($st['block']) ?></p></div>
<?php endif; ?>

<div class="card acc-section">
	<div class="card-header acc-section-header"><h3 class="card-title acc-section-title">Tutup Bulan</h3></div>
	<div class="card-body">
		<div class="row">
			<div class="col-sm-6">
				<table class="table table-sm" style="margin-bottom:0">
					<tr><th width="190">Cabang</th><td><?= html_escape((string) $kdcab) ?></td></tr>
					<tr><th>Periode yang ditutup</th><td><b><?= $active ? html_escape($active['label']) : '-' ?></b>
						<?php if ($per) : ?> <span class="badge text-bg-<?= $per->stspost === '1' ? 'success' : 'secondary' ?>"><?= $per->stspost === '1' ? 'Sudah diposting' : 'Belum diposting' ?></span><?php endif; ?></td></tr>
					<tr><th>Periode aktif berikutnya</th><td><b><?= $st['next'] ? html_escape($st['next']['label']) : '-' ?></b>
						<?php if ($st['next'] && !$st['next_row']) : ?> <small class="text-muted">(akan dibuat)</small><?php endif; ?></td></tr>
				</table>
			</div>
			<div class="col-sm-6">
				<ol class="text-muted small" style="padding-left:18px">
					<li>Jurnal periode aktif diposting ulang (cek balance dan akun seperti menu Posting Jurnal).</li>
					<li>Saldo akhir dibawa ke saldo awal periode berikutnya. Bulan Desember: laba rugi ditutup ke <?= Acc_posting_model::LABA_DITAHAN ?>.</li>
					<li>Periode aktif dikunci: jurnal, uang masuk/keluar, dan posting di periode itu tidak bisa diubah lagi.</li>
					<li>Periode berikutnya menjadi periode aktif.</li>
				</ol>
			</div>
		</div>
	</div>
	<?php if ($CAN) : ?>
		<div class="card-footer acc-section-footer">
			<button type="button" class="btn btn-primary btn-lg w-100" id="btn-proses"><i class="fa fa-lock"></i> Proses Tutup Bulan <?= html_escape($active['label']) ?></button>
		</div>
	<?php endif; ?>
</div>

<div id="tb-result"></div>

<div class="card acc-section">
	<div class="card-header acc-section-header"><h3 class="card-title acc-section-title">Riwayat Periode <?= html_escape((string) $kdcab) ?></h3></div>
	<div class="card-body table-responsive">
		<table class="table table-bordered table-sm">
			<thead><tr><th>Periode</th><th class="text-center">Status</th><th class="text-center">Posting</th><th class="text-center">Kunci</th><th>Tgl Buka</th><th>Tgl Tutup</th><th>User</th></tr></thead>
			<tbody>
				<?php foreach ($st['riwayat'] as $r) : $s = isset($sts[$r->stsaktif]) ? $sts[$r->stsaktif] : array('warning', $r->stsaktif); ?>
					<tr>
						<td><?= html_escape($r->periode) ?></td>
						<td class="text-center"><span class="badge text-bg-<?= $s[0] === 'default' ? 'secondary' : $s[0] ?>"><?= html_escape($s[1]) ?></span></td>
						<td class="text-center"><?= $r->stspost === '1' ? '<i class="fa fa-check text-green"></i>' : '' ?></td>
						<td class="text-center"><?= $r->stslock === '1' ? '<i class="fa fa-lock text-red"></i>' : '' ?></td>
						<td><?= html_escape((string) $r->open_date) ?></td>
						<td><?= html_escape((string) $r->closing_date) ?></td>
						<td><?= html_escape((string) $r->user) ?></td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
	</div>
</div>

<script>
$(function () {
	var KDCAB = <?= json_encode((string) $kdcab) ?>, PERIODE = <?= json_encode($active ? $active['label'] : '') ?>;
	function esc(s) { return $('<div>').text(s == null ? '' : String(s)).html(); }
	function fmt(n) { return Number(n || 0).toLocaleString('id-ID', { minimumFractionDigits: 2, maximumFractionDigits: 2 }); }
	$('#btn-proses').on('click', function () {
		swal({
			title: 'Tutup bulan ' + PERIODE + '?',
			text: 'Periode ' + PERIODE + ' akan diposting ulang lalu dikunci. Transaksi di periode ini tidak bisa diubah lagi.',
			type: 'warning', showCancelButton: true, confirmButtonColor: '#d33', confirmButtonText: 'Ya, tutup bulan', cancelButtonText: 'Batal',
			closeOnConfirm: false, showLoaderOnConfirm: true
		}, function (isConfirm) {
			if (!isConfirm) { return; }
			$.post(siteurl + 'accounting/tutup_bulan/proses', { kdcab: KDCAB, periode: PERIODE }, null, 'json').done(function (res) {
				if (res.ok) {
					swal({ title: 'Berhasil', type: 'success',
						text: 'Periode ' + res.periode + ' ditutup (' + res.summary.transaksi + ' transaksi). Periode aktif sekarang ' + res.next + '.' +
							(res.tutup_buku ? ' Laba rugi tahun ini sudah ditutup ke laba ditahan.' : '') },
						function () { location.reload(); });
				} else {
					swal('Gagal', res.message, 'error');
					if (res.check) {
						var c = res.check, h = '<div class="alert alert-danger"><h4>Hasil cek jurnal ' + esc(c.periode) + '</h4><ul>' +
							$.map(c.errors, function (e) { return '<li>' + esc(e) + '</li>'; }).join('') + '</ul>' +
							'<p>Lihat detail di <a href="' + siteurl + 'accounting/posting_jurnal">Posting Jurnal</a>.</p></div>';
						$('#tb-result').html(h);
					}
				}
			}).fail(function (xhr) { swal('Gagal', (xhr.responseJSON && xhr.responseJSON.message) || 'Terjadi kesalahan pada server.', 'error'); });
		});
	});
});
</script>
