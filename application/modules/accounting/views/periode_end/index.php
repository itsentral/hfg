<?php
$CAN    = $active && $per && $per->stsaktif === 'O' && $per->stslock !== '1' && has_permission('Accounting.Manage') && $rows;
$fmt    = function ($n, $d = 2) {
	return number_format((float) $n, $d, '.', ',');
};
$neg    = function ($n) {
	return (float) $n < 0 ? ' class="text-red"' : '';
};
?>
<style>
	#tbl-kurs input.form-control { height: 28px; padding: 3px 6px; max-width: 160px; }
	#tbl-kurs td { vertical-align: middle; }
	.pe-num { text-align: right; font-family: Consolas, monospace; white-space: nowrap; }
</style>

<?php if (!$active) : ?>
	<div class="alert alert-danger"><p>Tidak ada periode aktif. Aktifkan lewat menu Periode Akuntansi.</p></div>
<?php elseif ($per && $per->stslock === '1') : ?>
	<div class="alert alert-warning"><p>Periode <?= html_escape($active['label']) ?> sudah dikunci. Buka lewat menu <a href="<?= site_url('accounting/buka_periode') ?>">Buka Periode</a>.</p></div>
<?php endif; ?>

<div class="card acc-section">
	<div class="card-header acc-section-header">
		<h3 class="card-title acc-section-title">Periode End <?= $active ? html_escape($active['label']) : '' ?></h3>
		<div class="acc-section-actions float-end">
			<span class="badge text-bg-secondary">Cabang <?= html_escape((string) $kdcab) ?></span>
			<?php if ($per) : ?>
				<span class="badge text-bg-<?= $per->stspost === '1' ? 'success' : 'secondary' ?>"><?= $per->stspost === '1' ? 'Sudah diposting' : 'Belum diposting' ?></span>
			<?php endif; ?>
			<?php if ($journals) : ?>
				<span class="badge text-bg-info">Sudah diproses: <?= html_escape(implode(', ', array_map(function ($j) { return $j->nomor; }, $journals))) ?></span>
			<?php endif; ?>
		</div>
	</div>
	<div class="card-body">
		<?php if (!$rows) : ?>
			<div class="alert alert-info" style="margin-bottom:0">
				<p>Belum ada akun valas. Isi <b>Mata Uang Valas</b> pada akun level 5 di menu <a href="<?= site_url('accounting/coa') ?>">Chart of Account</a> (mis. bank USD, piutang USD, hutang USD).</p>
			</div>
		<?php else : ?>
			<form id="form-pe" autocomplete="off">
				<input type="hidden" name="kdcab" value="<?= html_escape((string) $kdcab) ?>">
				<input type="hidden" name="periode" value="<?= html_escape($active['label']) ?>">
				<table class="table table-bordered table-sm" id="tbl-kurs">
					<thead>
						<tr>
							<th width="60" class="text-center">No</th>
							<th>Mata Uang</th>
							<th>Kurs Periode End</th>
							<th class="text-muted">Kurs Terakhir</th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ($rows as $i => $r) : ?>
							<tr>
								<td class="text-center"><?= $i + 1 ?></td>
								<td><input type="text" name="matauang[]" class="form-control" value="<?= html_escape($r['mata_uang']) ?>" tabindex="-1" readonly></td>
								<td><input type="text" name="kurs_periode[]" class="form-control pe-kurs text-end" value="<?= $fmt($r['kurs']) ?>" <?= $CAN ? '' : 'readonly' ?>></td>
								<td class="text-muted small">
									<?php if ($r['last']) : ?>
										<a href="#" class="pe-use" data-kurs="<?= $fmt($r['last']['kurs']) ?>" title="Pakai kurs ini"><?= $fmt($r['last']['kurs']) ?></a> (<?= html_escape($r['last']['periode']) ?>)
									<?php else : ?>-<?php endif; ?>
								</td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
				<?php if ($CAN) : ?>
					<div class="text-center">
						<button type="submit" class="btn btn-success" id="btn-proses">PROSES</button>
					</div>
				<?php endif; ?>
			</form>
		<?php endif; ?>
	</div>
	<div class="card-footer acc-section-footer small text-muted">
		Proses: posting ulang periode aktif, simpan kurs, lalu buat satu JV selisih kurs (tanggal akhir bulan) untuk setiap akun valas:
		saldo valas akhir x kurs dibandingkan dengan saldo rupiah akhir. Lawan selisih: akun <?= Acc_periode_end_model::SELISIH_KURS ?>.
		Kurs 0 = mata uang dilewati. Proses ulang mengganti JV Periode End sebelumnya.
	</div>
</div>

<div id="pe-result"></div>

<?php if ($accounts) : ?>
	<div class="card acc-section">
		<div class="card-header acc-section-header"><h3 class="card-title acc-section-title">Akun Valas <?= html_escape($active['label']) ?></h3><small class="text-muted"> (hasil posting terakhir)</small></div>
		<div class="card-body table-responsive">
			<table class="table table-bordered table-sm">
				<thead>
					<tr>
						<th>No. Perkiraan</th><th>Nama</th><th class="text-center">Mata Uang</th>
						<th class="text-end">Saldo Valas</th><th class="text-end">Saldo Rupiah</th>
						<th class="text-end">Kurs Histori</th><th class="text-end">Kurs Periode End</th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ($accounts as $a) : ?>
						<tr>
							<td style="font-family:Consolas,monospace"><?= html_escape($a['no_perkiraan']) ?></td>
							<td><?= html_escape($a['nama']) ?></td>
							<td class="text-center"><?= html_escape($a['mata_uang']) ?></td>
							<td class="pe-num"<?= $neg($a['saldo_valas']) ?>><?= $fmt($a['saldo_valas']) ?></td>
							<td class="pe-num"<?= $neg($a['saldo_idr']) ?>><?= $fmt($a['saldo_idr']) ?></td>
							<td class="pe-num"><?= $a['kurs_histori'] !== null ? $fmt($a['kurs_histori']) : '-' ?></td>
							<td class="pe-num"><?= $a['kurs_akhir'] > 0 ? $fmt($a['kurs_akhir']) : '-' ?></td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
			<p class="small text-muted">Saldo bertanda: debit positif, kredit negatif. Saldo valas berasal dari kolom nilai_valas_debet/kredit di jurnal.</p>
		</div>
	</div>
<?php endif; ?>

<script>
$(function () {
	function esc(s) { return $('<div>').text(s == null ? '' : String(s)).html(); }
	function fmt(n) { return Number(n || 0).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 }); }
	function toNum(v) { var s = String(v || '').replace(/[\s,]/g, ''); return /^\d+(\.\d+)?$/.test(s) ? parseFloat(s) : null; }

	$('#tbl-kurs').on('blur', '.pe-kurs', function () {
		var n = toNum(this.value);
		if (n !== null) { this.value = fmt(n); }
	}).on('focus', '.pe-kurs', function () { this.select(); });
	$('#tbl-kurs').on('click', '.pe-use', function (e) {
		e.preventDefault();
		$(this).closest('tr').find('.pe-kurs').not('[readonly]').val($(this).data('kurs'));
	});

	function renderResult(res) {
		var h = '<div class="card acc-section"><div class="card-header acc-section-header"><h3 class="card-title acc-section-title">Hasil Periode End ' + esc(res.periode) + '</h3></div>' +
			'<div class="card-body table-responsive">';
		if (!res.lines.length) {
			h += '<p>Tidak ada akun valas bersaldo dengan kurs &gt; 0. Tidak ada jurnal dibuat.</p>';
		} else {
			h += '<table class="table table-bordered table-sm"><thead><tr><th>No. Perkiraan</th><th>Nama</th><th>MU</th>' +
				'<th class="text-end">Saldo Valas</th><th class="text-end">Kurs</th><th class="text-end">Saldo Rupiah</th>' +
				'<th class="text-end">Saldo Baru</th><th class="text-end">Selisih</th></tr></thead><tbody>';
			$.each(res.lines, function (i, x) {
				h += '<tr><td>' + esc(x.no_perkiraan) + '</td><td>' + esc(x.nama) + '</td><td>' + esc(x.mata_uang) + '</td>' +
					'<td class="pe-num">' + fmt(x.saldo_valas) + '</td><td class="pe-num">' + fmt(x.kurs) + '</td>' +
					'<td class="pe-num">' + fmt(x.saldo_idr) + '</td><td class="pe-num">' + fmt(x.saldo_baru) + '</td>' +
					'<td class="pe-num' + (x.selisih < 0 ? ' text-red' : '') + '">' + fmt(x.selisih) + '</td></tr>';
			});
			h += '</tbody></table>';
		}
		h += '<p>' + (res.nomor ? 'JV <b>' + esc(res.nomor) + '</b>, total ' + fmt(res.total) + '. Lihat di <a href="' + siteurl + 'accounting/jurnal_umum">Jurnal Umum</a>.' : 'Tidak ada selisih kurs.') +
			(res.dihapus && res.dihapus.length ? ' JV lama dihapus: ' + esc(res.dihapus.join(', ')) + '.' : '') + '</p></div></div>';
		$('#pe-result').html(h);
	}

	$('#form-pe').on('submit', function (e) {
		e.preventDefault();
		var bad = $('.pe-kurs').filter(function () { return toNum(this.value) === null && $.trim(this.value) !== ''; });
		if (bad.length) {
			swal('Kurs tidak valid', 'Isi kurs dengan angka, mis. 16,250.00', 'error');
			bad.first().focus();
			return;
		}
		var data = $(this).serialize(), periode = $('input[name=periode]', this).val();
		swal({
			title: 'Proses Periode End ' + periode + '?',
			text: 'Periode akan diposting ulang dan jurnal selisih kurs dibuat ulang dengan kurs ini.',
			type: 'warning', showCancelButton: true, confirmButtonText: 'Ya, proses', cancelButtonText: 'Batal',
			closeOnConfirm: false, showLoaderOnConfirm: true
		}, function (isConfirm) {
			if (!isConfirm) { return; }
			$.post(siteurl + 'accounting/periode_end/proses', data, null, 'json').done(function (res) {
				if (res.ok) {
					swal({ title: 'Berhasil', type: 'success', text: 'Proses Periode End ' + res.periode + ' sukses.' + (res.nomor ? ' JV ' + res.nomor + '.' : '') });
					renderResult(res);
				} else {
					swal('Gagal', res.message, 'error');
					if (res.check) {
						$('#pe-result').html('<div class="alert alert-danger"><h4>Hasil cek jurnal ' + esc(res.check.periode) + '</h4><ul>' +
							$.map(res.check.errors, function (x) { return '<li>' + esc(x) + '</li>'; }).join('') +
							'</ul><p>Lihat detail di <a href="' + siteurl + 'accounting/posting_jurnal">Posting Jurnal</a>.</p></div>');
					}
				}
			}).fail(function (xhr) { swal('Gagal', (xhr.responseJSON && xhr.responseJSON.message) || 'Terjadi kesalahan pada server.', 'error'); });
		});
	});
});
</script>
