<?php
$HAS_CABANG    = ($kdcab !== null);
$ENABLE_MANAGE = $HAS_CABANG && $sel && has_permission('Accounting.Manage');

// Total saldo awal akun level 5. Neraca seimbang bila total debit (+) = total kredit (-), selisih 0.
$tot_d = 0;
$tot_k = 0;
$n_isi = 0;
foreach ($results as $r) {
	if ($r->is_leaf && !$r->is_dup && $r->pattern_level !== null) {
		$v = (float) $r->saldoawal;
		if ($v > 0) {
			$tot_d += $v;
		} elseif ($v < 0) {
			$tot_k += -$v;
		}
		if ($v != 0) {
			$n_isi++;
		}
	}
}
$selisih = round($tot_d - $tot_k, 2);
if (!function_exists('acc_sa_fmt')) {
	function acc_sa_fmt($v)
	{
		return number_format((float) $v, 2, ',', '.');
	}
}
?>
<style>
	#tbl-sa td.sa-nama { white-space: nowrap; }
	#tbl-sa tr.lv-1 td { font-weight: 700; background: #eef3f8; }
	#tbl-sa tr.lv-2 td { font-weight: 600; }
	.sa-no, .sa-num { font-family: Consolas, monospace; }
	.sa-num { text-align: right; white-space: nowrap; }
</style>

<?php if ($bad_kdcab !== null) : ?>
	<div class="alert alert-warning">Cabang <b><?= html_escape($bad_kdcab) ?></b> tidak ada di acc_dk_cabang / acc_pastibisa_tb_cabang. Menampilkan cabang <?= html_escape((string) $kdcab) ?>.</div>
<?php endif; ?>
<?php if (!$HAS_CABANG) : ?>
	<div class="alert alert-danger"><h4>Data cabang kosong</h4><p>Isi tabel <code>acc_dk_cabang</code> atau <code>acc_pastibisa_tb_cabang</code> terlebih dahulu.</p></div>
<?php elseif (!$sel) : ?>
	<div class="alert alert-warning"><h4>acc_coa kosong</h4><p>Belum ada akun untuk cabang <?= html_escape($kdcab) ?>. Jalankan <b>Sinkron ke Periode</b> di menu Chart of Account.</p></div>
<?php endif; ?>

<?php if ($sel) : ?>
	<div class="row">
		<div class="col-md-3 col-sm-6"><div class="card acc-summary"><span class="acc-summary-icon acc-tone-info"><i class="fa fa-plus"></i></span>
			<div class="acc-summary-content"><span class="acc-summary-text">Total Debit</span><span class="acc-summary-number sa-num" style="text-align:left"><?= acc_sa_fmt($tot_d) ?></span></div></div></div>
		<div class="col-md-3 col-sm-6"><div class="card acc-summary"><span class="acc-summary-icon acc-tone-warning"><i class="fa fa-minus"></i></span>
			<div class="acc-summary-content"><span class="acc-summary-text">Total Kredit</span><span class="acc-summary-number sa-num" style="text-align:left"><?= acc_sa_fmt($tot_k) ?></span></div></div></div>
		<div class="col-md-3 col-sm-6"><div class="card acc-summary"><span class="acc-summary-icon <?= $selisih == 0 ? 'acc-tone-success' : 'acc-tone-danger' ?>"><i class="fa fa-balance-scale"></i></span>
			<div class="acc-summary-content"><span class="acc-summary-text">Selisih</span><span class="acc-summary-number sa-num" style="text-align:left"><?= acc_sa_fmt($selisih) ?></span></div></div></div>
		<div class="col-md-3 col-sm-6"><div class="card acc-summary"><span class="acc-summary-icon acc-tone-secondary"><i class="fa fa-list"></i></span>
			<div class="acc-summary-content"><span class="acc-summary-text">Akun terisi</span><span class="acc-summary-number"><?= $n_isi ?></span></div></div></div>
	</div>
<?php endif; ?>

<div class="card acc-section">
	<div class="card-header acc-section-header">
		<h3 class="card-title acc-section-title">Saldo Awal</h3>
		<form method="get" action="<?= site_url('accounting/saldo_awal') ?>" style="display:inline-block; margin-left:10px;">
			<?php if ($cabang_list) : ?>
				<select name="kdcab" class="form-control form-select-sm" style="display:inline-block; width:auto;" onchange="this.form.submit()" title="Cabang">
					<?php foreach ($cabang_list as $c) : ?>
						<option value="<?= html_escape($c['kdcab']) ?>" <?= $c['kdcab'] === $kdcab ? 'selected' : '' ?>><?= html_escape($c['label']) ?></option>
					<?php endforeach; ?>
				</select>
			<?php endif; ?>
			<?php if ($periods) : ?>
				<select name="periode" class="form-control form-select-sm" style="display:inline-block; width:auto;" onchange="this.form.submit()" title="Periode">
					<?php foreach ($periods as $p) : ?>
						<option value="<?= $p['label'] ?>" <?= $sel && $p['label'] === $sel['label'] ? 'selected' : '' ?>>
							<?= $p['label'] ?><?= $active && $active['label'] === $p['label'] ? ' (aktif)' : '' ?>
						</option>
					<?php endforeach; ?>
				</select>
			<?php endif; ?>
		</form>
		<div class="acc-section-actions float-end">
			<?php if ($ENABLE_MANAGE) : ?>
				<button type="button" class="btn btn-warning btn-sm" id="btn-posting" title="Hitung saldo awal akun level 1-4 dari akun level 5"><i class="fa fa-calculator"></i> Posting Saldo</button>
			<?php endif; ?>
		</div>
	</div>
	<div class="card-body">
		<div class="row" style="margin-bottom:10px;">
			<div class="col-sm-3">
				<select id="flt-level" class="form-control form-select-sm">
					<option value="">Semua level</option>
					<?php for ($i = 1; $i <= 5; $i++) : ?>
						<option value="<?= $i ?>">Level <?= $i ?></option>
					<?php endfor; ?>
				</select>
			</div>
			<div class="col-sm-3">
				<label class="d-inline-flex align-items-center gap-2 me-2"><input class="form-check-input mt-0" type="checkbox" id="flt-isi"> Hanya yang bersaldo</label>
			</div>
		</div>
		<div class="table-responsive">
			<table id="tbl-sa" class="table table-bordered table-hover table-sm" style="width:100%">
				<thead>
					<tr>
						<th width="110">No. COA</th>
						<th>Nama COA</th>
						<th width="50" class="text-center">Level</th>
						<th width="170" class="text-end">Saldo Awal</th>
						<th width="60" class="text-center">Aksi</th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ($results as $r) :
						$lv       = $r->pattern_level;
						$lvd      = $lv !== null ? $lv : (int) $r->level;
						$v        = (float) $r->saldoawal;
						$editable = ($lv !== null && $r->is_leaf && !$r->is_dup);
					?>
						<tr class="lv-<?= $lvd ?>" data-isi="<?= $v != 0 ? 1 : 0 ?>">
							<td class="sa-no"><?= html_escape($r->no_perkiraan) ?></td>
							<td class="sa-nama"><span style="display:inline-block;width:<?= ($lvd - 1) * 18 ?>px"></span><?= html_escape($r->nama) ?>
								<?php if ($lv !== (int) $r->level) : ?>
									<span class="badge text-bg-warning" title="Level tersimpan <?= (int) $r->level ?>, pola nomor level <?= (int) $lv ?>">cek level</span>
								<?php endif; ?>
								<?php if ($r->is_dup) : ?>
									<span class="badge text-bg-danger" title="Nomor sama tercatat di baris lain. Baris ini tidak dihitung.">ganda</span>
								<?php elseif ($r->is_leaf && $lv !== null && $lv < 5) : ?>
									<span class="badge text-bg-info" title="Akun tanpa anak, saldo diinput langsung">tanpa anak</span>
								<?php endif; ?>
							</td>
							<td class="text-center"><?= $lvd ?></td>
							<td class="sa-num <?= $v < 0 ? 'text-red' : '' ?>" data-order="<?= $v ?>"><?= acc_sa_fmt($v) ?></td>
							<td class="text-center">
								<?php if ($ENABLE_MANAGE && $editable) : ?>
									<button type="button" class="btn btn-primary btn-sm btn-edit" title="Edit saldo awal"
										data-id="<?= (int) $r->id ?>" data-no="<?= html_escape($r->no_perkiraan) ?>"
										data-nama="<?= html_escape($r->nama) ?>" data-saldo="<?= $v ?>"><i class="fa fa-edit"></i></button>
								<?php endif; ?>
							</td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		</div>
		<p class="form-text">Saldo debit diisi positif, saldo kredit diisi negatif (saldo akhir = saldo awal + debet - kredit). Saldo diinput di akun tanpa anak (umumnya level 5). Saldo akun induk dihitung dengan <b>Posting Saldo</b>.</p>
	</div>
</div>

<div class="modal fade" id="modal-sa" tabindex="-1" role="dialog">
	<div class="modal-dialog modal-sm" role="document">
		<form class="modal-content" id="form-sa" autocomplete="off">
			<div class="modal-header">
				<button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
				<h4 class="modal-title">Edit Saldo Awal</h4>
			</div>
			<div class="modal-body">
				<input type="hidden" name="id" id="f-id">
				<input type="hidden" name="kdcab" value="<?= html_escape((string) $kdcab) ?>">
				<p><b class="sa-no" id="f-no"></b><br><span id="f-nama"></span><br>
					<small class="text-muted">Periode <?= $sel ? html_escape($sel['label']) : '' ?>, cabang <?= html_escape((string) $kdcab) ?></small></p>
				<div class="acc-field">
					<label for="f-saldo">Saldo Awal</label>
					<input type="text" name="saldoawal" id="f-saldo" class="form-control text-end sa-num" placeholder="0">
					<p class="form-text">Contoh: 1500000, -2.500.000,50</p>
				</div>
			</div>
			<div class="modal-footer">
				<button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Batal</button>
				<button type="submit" class="btn btn-primary" id="btn-save"><i class="fa fa-save"></i> Simpan</button>
			</div>
		</form>
	</div>
</div>

<script>
$(function () {
	var KDCAB   = <?= json_encode((string) $kdcab) ?>;
	var PERIODE = <?= json_encode($sel ? $sel['label'] : '') ?>;

	function failMsg(xhr) {
		return (xhr.responseJSON && xhr.responseJSON.message) ? xhr.responseJSON.message : 'Terjadi kesalahan pada server.';
	}

	var onlyIsi = false;
	$.fn.dataTable.ext.search.push(function (settings, data, idx) {
		if (settings.nTable.id !== 'tbl-sa' || !onlyIsi) { return true; }
		return $(settings.aoData[idx].nTr).data('isi') == 1;
	});

	var table = $('#tbl-sa').DataTable({
		ordering: false,
		pageLength: 50,
		lengthMenu: [[25, 50, 100, -1], [25, 50, 100, 'Semua']],
		language: {
			search: 'Cari:', lengthMenu: 'Tampil _MENU_', info: '_START_-_END_ dari _TOTAL_ akun',
			infoEmpty: 'Tidak ada data', infoFiltered: '(disaring dari _MAX_)', zeroRecords: 'Akun tidak ditemukan',
			paginate: { previous: '&laquo;', next: '&raquo;' }
		}
	});
	$('#flt-level').on('change', function () {
		var v = this.value;
		table.column(2).search(v ? '^' + v + '$' : '', true, false).draw();
	});
	$('#flt-isi').on('change', function () { onlyIsi = this.checked; table.draw(); });

	$('#tbl-sa').on('click', '.btn-edit', function () {
		var b = $(this);
		$('#f-id').val(b.data('id'));
		$('#f-no').text(b.data('no'));
		$('#f-nama').text(b.data('nama'));
		$('#f-saldo').val(b.data('saldo'));
		bootstrap.Modal.getOrCreateInstance(document.getElementById('modal-sa')).show();
	});
	$('#modal-sa').on('shown.bs.modal', function () { $('#f-saldo').trigger('focus').select(); });

	$('#form-sa').on('submit', function (e) {
		e.preventDefault();
		var btn = $('#btn-save').prop('disabled', true);
		$.post(siteurl + 'accounting/saldo_awal/save', $(this).serialize(), null, 'json').done(function (res) {
			if (res.ok) {
				bootstrap.Modal.getOrCreateInstance(document.getElementById('modal-sa')).hide();
				swal({ title: 'Berhasil', text: 'Saldo awal ' + res.no_perkiraan + ' tersimpan. Jalankan Posting Saldo untuk memperbarui akun induk.', type: 'success' },
					function () { location.reload(); });
			} else {
				swal('Gagal', res.message, 'error');
			}
		}).fail(function (xhr) { swal('Gagal', failMsg(xhr), 'error'); })
			.always(function () { btn.prop('disabled', false); });
	});

	$('#btn-posting').on('click', function () {
		swal({
			title: 'Posting saldo ' + PERIODE + '?',
			text: 'Saldo awal akun induk akan dihitung ulang dari jumlah akun tanpa anak di bawahnya.',
			type: 'warning', showCancelButton: true, confirmButtonText: 'Ya, posting', cancelButtonText: 'Batal', closeOnConfirm: false
		}, function (isConfirm) {
			if (!isConfirm) { return; }
			$.post(siteurl + 'accounting/saldo_awal/posting', { periode: PERIODE, kdcab: KDCAB }, null, 'json').done(function (res) {
				swal({ title: res.ok ? 'Berhasil' : 'Gagal', text: res.ok ? res.changed + ' akun induk diperbarui.' : res.message, type: res.ok ? 'success' : 'error' },
					function () { if (res.ok && res.changed > 0) { location.reload(); } });
			}).fail(function (xhr) { swal('Gagal', failMsg(xhr), 'error'); });
		});
	});
});
</script>
