<?php
$CAN = $active && $st['block'] === null && has_permission('Accounting.Manage');
$s   = $st['summary'];
if (!function_exists('acc_tt_fmt')) {
	function acc_tt_fmt($v)
	{
		return $v === null ? '-' : number_format((float) $v, 2, ',', '.');
	}
}
?>
<?php if ($st['block'] !== null) : ?>
	<div class="alert alert-warning"><p><?= html_escape($st['block']) ?></p></div>
<?php elseif ($st['sudah']) : ?>
	<div class="alert alert-success"><p>Saldo awal <?= html_escape($st['jan']['label']) ?> sudah sesuai tutup tahun <?= (int) $st['des']['thn'] ?>. Proses boleh diulang (hasil sama).</p></div>
<?php endif; ?>

<div class="card acc-section">
	<div class="card-header acc-section-header"><h3 class="card-title acc-section-title">Tutup Tahun</h3></div>
	<div class="card-body">
		<div class="row">
			<div class="col-sm-6">
				<table class="table table-sm" style="margin-bottom:0">
					<tr><th width="220">Cabang</th><td><?= html_escape((string) $kdcab) ?></td></tr>
					<tr><th>Periode aktif</th><td><b><?= $active ? html_escape($active['label']) : '-' ?></b></td></tr>
					<?php if ($st['des']) : ?>
						<tr><th>Tahun yang ditutup</th><td><b><?= (int) $st['des']['thn'] ?></b> (saldo akhir <?= html_escape($st['des']['label']) ?>)</td></tr>
					<?php endif; ?>
					<?php if ($s) : ?>
						<tr><th>Laba (rugi) tahun <?= (int) $st['des']['thn'] ?></th><td class="text-end" style="font-family:Consolas,monospace"><b><?= acc_tt_fmt(-$s['laba_des']) ?></b></td></tr>
						<tr><th>Laba ditahan akhir Desember</th><td class="text-end" style="font-family:Consolas,monospace"><?= acc_tt_fmt($s['ditahan_des']) ?></td></tr>
						<tr><th>Laba ditahan awal Januari (seharusnya)</th><td class="text-end" style="font-family:Consolas,monospace"><?= acc_tt_fmt($s['ditahan_harapan']) ?></td></tr>
						<tr><th>Laba ditahan awal Januari (sekarang)</th><td class="text-end" style="font-family:Consolas,monospace"><?= acc_tt_fmt($s['ditahan_jan']) ?></td></tr>
						<tr><th>Saldo awal akun laba rugi Januari</th><td class="text-end" style="font-family:Consolas,monospace"><?= acc_tt_fmt($s['pl_jan']) ?> <small class="text-muted">(harus 0)</small></td></tr>
					<?php endif; ?>
				</table>
				<p class="form-text">Saldo bertanda: debit positif, kredit negatif. Laba ditahan bersaldo kredit (negatif).</p>
			</div>
			<div class="col-sm-6">
				<ol class="text-muted small" style="padding-left:18px">
					<li>Syarat: Desember sudah ditutup lewat Tutup Bulan, periode aktif Januari.</li>
					<li>Saldo awal Januari dihitung ulang dari saldo akhir Desember.</li>
					<li>Akun laba rugi (4xxx-9xxx) mulai dari 0 di Januari.</li>
					<li>Laba (rugi) tahun berjalan dipindah ke laba ditahan <?= Acc_posting_model::LABA_DITAHAN ?>.</li>
				</ol>
				<p class="small text-muted">Tutup Bulan Desember sudah melakukan langkah ini lewat posting. Tutup Tahun memastikan saldo awal Januari sesuai dan bisa diulang.</p>
			</div>
		</div>
	</div>
	<?php if ($CAN) : ?>
		<div class="card-footer acc-section-footer">
			<button type="button" class="btn btn-primary btn-lg w-100" id="btn-proses"><i class="fa fa-calendar-check-o"></i> Proses Tutup Tahun <?= (int) $st['des']['thn'] ?></button>
		</div>
	<?php endif; ?>
</div>

<script>
$(function () {
	var KDCAB = <?= json_encode((string) $kdcab) ?>, PERIODE = <?= json_encode($active ? $active['label'] : '') ?>;
	function fmt(n) { return Number(n || 0).toLocaleString('id-ID', { minimumFractionDigits: 2, maximumFractionDigits: 2 }); }
	$('#btn-proses').on('click', function () {
		swal({
			title: 'Tutup tahun?',
			text: 'Saldo awal akun laba rugi ' + PERIODE + ' menjadi 0 dan laba (rugi) dipindah ke laba ditahan.',
			type: 'warning', showCancelButton: true, confirmButtonColor: '#d33', confirmButtonText: 'Ya, proses', cancelButtonText: 'Batal',
			closeOnConfirm: false, showLoaderOnConfirm: true
		}, function (isConfirm) {
			if (!isConfirm) { return; }
			$.post(siteurl + 'accounting/tutup_tahun/proses', { kdcab: KDCAB, periode: PERIODE }, null, 'json').done(function (res) {
				if (res.ok) {
					swal({ title: 'Berhasil', type: 'success',
						text: 'Tutup tahun ' + res.tahun + ' selesai. Laba (rugi) ' + fmt(res.laba_rugi) + ' dipindah ke laba ditahan.' +
							(res.repost ? ' Periode ' + res.periode + ' sudah pernah diposting, posting ulang agar saldo bulan berikutnya ikut benar.' : '') },
						function () { location.reload(); });
				} else {
					swal('Gagal', res.message, 'error');
				}
			}).fail(function (xhr) { swal('Gagal', (xhr.responseJSON && xhr.responseJSON.message) || 'Terjadi kesalahan pada server.', 'error'); });
		});
	});
});
</script>
