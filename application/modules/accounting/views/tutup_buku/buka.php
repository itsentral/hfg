<?php
$CAN = $kdcab !== null && has_permission('Accounting.Manage');
$sts = array('O' => array('success', 'Aktif'), 'C' => array('default', 'Tutup'));
$bu  = $st['berurutan'];
?>
<?php if ($st['block'] !== null) : ?>
	<div class="alert alert-danger"><p><?= html_escape($st['block']) ?></p></div>
<?php endif; ?>

<div class="row">
	<div class="col-md-6">
		<div class="card acc-section">
			<div class="card-header acc-section-header"><h3 class="card-title acc-section-title"><i class="fa fa-unlock"></i> 1. Buka Periode</h3></div>
			<div class="card-body">
				<table class="table table-sm">
					<tr><th width="150">Cabang</th><td><?= html_escape((string) $kdcab) ?></td></tr>
					<tr><th>Periode aktif</th><td><b><?= $active ? html_escape($active['label']) : '-' ?></b></td></tr>
					<tr><th>Periode terakhir</th><td><?= html_escape((string) $st['terakhir']) ?></td></tr>
				</table>
				<?php if (!$st['bisa_dibuka']) : ?>
					<p class="text-muted">Tidak ada periode yang terkunci atau sudah diposting.</p>
				<?php elseif ($CAN) : ?>
					<div class="acc-field">
						<label>Periode yang dibuka</label>
						<select id="bp-periode" class="form-select">
							<?php foreach ($st['bisa_dibuka'] as $p) : ?>
								<option value="<?= html_escape($p) ?>" <?= $active && $active['label'] === $p ? 'selected' : '' ?>><?= html_escape($p) ?></option>
							<?php endforeach; ?>
						</select>
					</div>
					<div class="acc-field">
						<label>Alasan <span class="text-red">*</span></label>
						<input type="text" id="bp-alasan" class="form-control" maxlength="200" placeholder="mis. input invoice backdate November">
					</div>
					<button type="button" class="btn btn-warning w-100" id="btn-buka"><i class="fa fa-unlock"></i> Buka Periode</button>
				<?php endif; ?>
				<ol class="text-muted small" style="padding-left:18px;margin-top:12px">
					<li>Periode yang dipilih <b>dan semua periode sesudahnya</b> dibuka kuncinya dan status postingnya di-nol-kan.</li>
					<li>Periode yang dipilih menjadi periode aktif, sehingga jurnal backdate bisa diinput dan diposting ulang.</li>
					<li>Jurnal dan saldo tidak dihapus. Saldo periode sesudahnya diperbarui saat Tutup Bulan berurutan (langkah 2).</li>
				</ol>
			</div>
		</div>
	</div>
	<div class="col-md-6">
		<div class="card acc-section">
			<div class="card-header acc-section-header"><h3 class="card-title acc-section-title"><i class="fa fa-forward"></i> 2. Tutup Bulan Berurutan</h3></div>
			<div class="card-body">
				<?php if ($bu) : ?>
					<p>Posting ulang dan tutup <b><?= (int) $bu['jumlah'] ?> periode</b> dari <b><?= html_escape($bu['dari']) ?></b> sampai sebelum
						<b><?= html_escape($bu['sampai']) ?></b>. Periode aktif kembali ke <b><?= html_escape($bu['sampai']) ?></b>.</p>
					<p class="text-muted small">Lakukan setelah semua transaksi backdate selesai diinput. Proses berhenti di periode pertama yang jurnalnya tidak balance
						atau memakai akun yang tidak ada di COA; perbaiki lalu ulangi.</p>
					<?php if ($CAN) : ?>
						<button type="button" class="btn btn-primary w-100" id="btn-urut"><i class="fa fa-forward"></i> Proses Tutup Bulan <?= html_escape($bu['dari']) ?> s.d. <?= html_escape($bu['sampai']) ?></button>
					<?php endif; ?>
				<?php else : ?>
					<p class="text-muted">Periode aktif sudah periode terakhir. Bila ada transaksi backdate di periode aktif, cukup posting ulang di
						<a href="<?= site_url('accounting/posting_jurnal') ?>">Posting Jurnal</a>.</p>
				<?php endif; ?>
				<div id="bp-result"></div>
			</div>
		</div>
	</div>
</div>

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
	var KDCAB = <?= json_encode((string) $kdcab) ?>, AKTIF = <?= json_encode($active ? $active['label'] : '') ?>;
	function esc(s) { return $('<div>').text(s == null ? '' : String(s)).html(); }
	function fail(xhr) { swal('Gagal', (xhr.responseJSON && xhr.responseJSON.message) || 'Terjadi kesalahan pada server.', 'error'); }

	$('#btn-buka').on('click', function () {
		var p = $('#bp-periode').val(), a = $.trim($('#bp-alasan').val());
		if (!a) { swal('Perhatian', 'Alasan buka periode wajib diisi.', 'warning'); return; }
		swal({
			title: 'Buka periode ' + p + '?',
			text: 'Periode ' + p + ' dan semua periode sesudahnya akan dibuka kuncinya. Periode aktif pindah ke ' + p + '.',
			type: 'warning', showCancelButton: true, confirmButtonColor: '#f39c12', confirmButtonText: 'Ya, buka', cancelButtonText: 'Batal',
			closeOnConfirm: false, showLoaderOnConfirm: true
		}, function (isConfirm) {
			if (!isConfirm) { return; }
			$.post(siteurl + 'accounting/buka_periode/proses', { kdcab: KDCAB, periode: p, alasan: a }, null, 'json').done(function (res) {
				if (res.ok) {
					swal({ title: 'Berhasil', type: 'success', text: 'Dibuka: ' + res.dibuka.join(', ') + '. Periode aktif sekarang ' + res.periode + '.' },
						function () { location.reload(); });
				} else { swal('Gagal', res.message, 'error'); }
			}).fail(fail);
		});
	});

	$('#btn-urut').on('click', function () {
		swal({
			title: 'Tutup bulan berurutan?',
			text: 'Setiap periode diposting ulang lalu dikunci, mulai dari ' + AKTIF + '. Proses bisa memakan waktu beberapa menit.',
			type: 'warning', showCancelButton: true, confirmButtonColor: '#3c8dbc', confirmButtonText: 'Ya, proses', cancelButtonText: 'Batal',
			closeOnConfirm: false, showLoaderOnConfirm: true
		}, function (isConfirm) {
			if (!isConfirm) { return; }
			$.ajax({ url: siteurl + 'accounting/buka_periode/berurutan', type: 'POST', dataType: 'json', timeout: 600000,
				data: { kdcab: KDCAB, periode: AKTIF } }).done(function (res) {
				var done = $.map(res.selesai || [], function (d) { return esc(d.periode) + ' (' + d.transaksi + ' transaksi)'; });
				if (res.ok) {
					swal({ title: 'Berhasil', type: 'success', text: 'Ditutup: ' + (done.length ? $('<div>').html(done.join(', ')).text() : '-') + '. Periode aktif ' + res.aktif + '.' },
						function () { location.reload(); });
				} else {
					swal('Gagal', res.message, 'error');
					var h = '<div class="alert alert-danger" style="margin-top:10px"><p>' + esc(res.message) + '</p>' +
						(done.length ? '<p>Sudah ditutup: ' + done.join(', ') + '</p>' : '');
					if (res.check && res.check.errors) {
						h += '<ul>' + $.map(res.check.errors, function (e) { return '<li>' + esc(e) + '</li>'; }).join('') + '</ul>';
					}
					h += '<p>Lihat detail di <a href="' + siteurl + 'accounting/posting_jurnal">Posting Jurnal</a>.</p></div>';
					$('#bp-result').html(h);
				}
			}).fail(fail);
		});
	});
});
</script>
