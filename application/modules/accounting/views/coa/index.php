<?php
// Tanpa cabang semua aksi tulis dimatikan.
$HAS_CABANG    = ($kdcab !== null);
$ENABLE_ADD    = $HAS_CABANG && has_permission('Accounting.Add');
$ENABLE_MANAGE = $HAS_CABANG && has_permission('Accounting.Manage');
$ENABLE_DELETE = $HAS_CABANG && has_permission('Accounting.Delete');

$tipe_label = array('A' => 'Aktiva / Beban', 'P' => 'Pasiva / Pendapatan', 'HPT' => 'HPP / Lain-lain');
$total      = count($results);
$per_level  = array(1 => 0, 2 => 0, 3 => 0, 4 => 0, 5 => 0);
foreach ($results as $r) {
	$lv = (int) $r->level;
	if (isset($per_level[$lv])) {
		$per_level[$lv]++;
	}
}
?>
<style>
	#tbl-coa td.coa-nama { white-space: nowrap; }
	#tbl-coa tr.lv-1 td { font-weight: 700; background: #eef3f8; }
	#tbl-coa tr.lv-2 td { font-weight: 600; }
	#tbl-coa tr.lv-3 td.coa-nama { color: #2c3e50; }
	.coa-indent { display: inline-block; }
	.coa-no { font-family: Consolas, monospace; }
	.coa-preview { font-family: Consolas, monospace; font-size: 18px; font-weight: 700; }
	.coa-stat .acc-summary-number { font-size: 20px; }
</style>

<?php if ($bad_kdcab !== null) : ?>
	<div class="alert alert-warning">Cabang <b><?= html_escape($bad_kdcab) ?></b> tidak ada di acc_dk_cabang / acc_pastibisa_tb_cabang. Menampilkan cabang <?= html_escape((string) $kdcab) ?>.</div>
<?php endif; ?>
<?php if (!$HAS_CABANG) : ?>
	<div class="alert alert-danger">
		<h4>Data cabang kosong</h4>
		<p>Isi tabel <code>acc_dk_cabang</code> (kdcab, sts = 1) atau <code>acc_pastibisa_tb_cabang</code> (nocab, subcab) terlebih dahulu.</p>
	</div>
<?php endif; ?>

<div class="row coa-stat">
	<div class="col-md-2 col-sm-4 col-6">
		<div class="card acc-summary"><span class="acc-summary-icon acc-tone-info"><i class="fa fa-sitemap"></i></span>
			<div class="acc-summary-content"><span class="acc-summary-text">Total Akun</span><span class="acc-summary-number"><?= $total ?></span></div>
		</div>
	</div>
	<?php foreach ($per_level as $lv => $n) : ?>
		<div class="col-md-2 col-sm-4 col-6">
			<div class="card acc-summary"><span class="acc-summary-icon <?= $lv === 5 ? 'acc-tone-success' : 'acc-tone-secondary' ?>"><?= $lv ?></span>
				<div class="acc-summary-content"><span class="acc-summary-text">Level <?= $lv ?><?= $lv === 5 ? ' (posting)' : '' ?></span><span class="acc-summary-number"><?= $n ?></span></div>
			</div>
		</div>
	<?php endforeach; ?>
</div>

<div class="card acc-section">
	<div class="card-header acc-section-header">
		<h3 class="card-title acc-section-title">Chart of Account</h3>
		<?php if ($cabang_list) : ?>
			<form method="get" action="<?= site_url('accounting/coa') ?>" style="display:inline-block; margin-left:10px;">
				<select name="kdcab" class="form-control form-select-sm" style="display:inline-block; width:auto;" onchange="this.form.submit()" title="Cabang">
					<?php foreach ($cabang_list as $c) : ?>
						<option value="<?= html_escape($c['kdcab']) ?>" <?= $c['kdcab'] === $kdcab ? 'selected' : '' ?>><?= html_escape($c['label']) ?></option>
					<?php endforeach; ?>
				</select>
			</form>
		<?php endif; ?>
		<div class="acc-section-actions float-end">
			<span class="badge text-bg-<?= $period ? 'success' : 'danger' ?>" style="margin-right:8px;">
				Periode aktif: <?= $period ? html_escape($period['label']) : 'tidak ada' ?>
			</span>
			<?php if ($total === 0 && $ENABLE_ADD) : ?>
				<button type="button" class="btn btn-warning btn-sm" id="btn-init"><i class="fa fa-download"></i> Isi dari acc_coa</button>
			<?php endif; ?>
			<?php if ($ENABLE_MANAGE && $period) : ?>
				<button type="button" class="btn btn-outline-secondary btn-sm" id="btn-sync" title="Salin akun master yang belum ada ke acc_coa periode aktif"><i class="fa fa-refresh"></i> Sinkron ke Periode</button>
			<?php endif; ?>
			<?php if ($ENABLE_ADD) : ?>
				<button type="button" class="btn btn-success btn-sm" id="btn-add"><i class="fa fa-plus"></i> Tambah Akun</button>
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
				<select id="flt-tipe" class="form-control form-select-sm">
					<option value="">Semua tipe</option>
					<?php foreach ($tipe_label as $k => $v) : ?>
						<option value="<?= $k ?>"><?= $k ?> - <?= $v ?></option>
					<?php endforeach; ?>
				</select>
			</div>
		</div>
		<div class="table-responsive">
			<table id="tbl-coa" class="table table-bordered table-hover table-sm" style="width:100%">
				<thead>
					<tr>
						<th width="110">No. Perkiraan</th>
						<th>Nama Perkiraan</th>
						<th width="50" class="text-center">Level</th>
						<th width="50" class="text-center">Tipe</th>
						<th width="60" class="text-center">Faktor</th>
						<th width="110">Induk</th>
						<th width="100" class="text-center">Aksi</th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ($results as $r) :
						$lv         = (int) $r->level;
						$pattern_lv = Acc_coa_model::level_of($r->no_perkiraan);
						$mismatch   = ($pattern_lv !== $lv);
						$can_child  = !$mismatch && $lv < 5;
					?>
						<tr class="lv-<?= $lv ?>" data-level="<?= $lv ?>">
							<td class="coa-no"><?= html_escape($r->no_perkiraan) ?></td>
							<td class="coa-nama">
								<span class="coa-indent" style="width:<?= ($lv - 1) * 18 ?>px"></span>
								<?= html_escape($r->nama) ?>
								<?php if (!empty($r->mata_uang)) : ?>
									<span class="badge text-bg-info" title="Akun valas, dipakai Periode End"><?= html_escape($r->mata_uang) ?></span>
								<?php endif; ?>
								<?php if ($mismatch) : ?>
									<span class="badge text-bg-warning" title="Level tersimpan <?= $lv ?>, pola nomor menunjukkan level <?= $pattern_lv ?>">cek level</span>
								<?php endif; ?>
							</td>
							<td class="text-center"><?= $lv ?></td>
							<td class="text-center"><?= html_escape($r->tipe) ?></td>
							<td class="text-center"><?= (int) $r->faktor === -1 ? 'Kredit' : 'Debit' ?></td>
							<td class="coa-no"><?= html_escape((string) $r->parent_no) ?></td>
							<td class="text-center" style="white-space:nowrap">
								<?php if ($ENABLE_ADD && $can_child) : ?>
									<button type="button" class="btn btn-success btn-sm btn-child" title="Tambah akun anak"
										data-no="<?= html_escape($r->no_perkiraan) ?>"><i class="fa fa-plus"></i></button>
								<?php endif; ?>
								<?php if ($ENABLE_MANAGE) : ?>
									<button type="button" class="btn btn-primary btn-sm btn-edit" title="Edit nama"
										data-id="<?= (int) $r->id ?>"
										data-no="<?= html_escape($r->no_perkiraan) ?>"
										data-nama="<?= html_escape($r->nama) ?>"
										data-level="<?= $lv ?>"
										data-pattern="<?= (int) $pattern_lv ?>"
										data-mu="<?= html_escape(isset($r->mata_uang) ? (string) $r->mata_uang : '') ?>"
										data-tipe="<?= html_escape($r->tipe) ?>"><i class="fa fa-edit"></i></button>
								<?php endif; ?>
								<?php if ($ENABLE_DELETE && (int) $r->child_count === 0) : ?>
									<button type="button" class="btn btn-danger btn-sm btn-delete" title="Hapus"
										data-id="<?= (int) $r->id ?>"
										data-no="<?= html_escape($r->no_perkiraan) ?>"
										data-nama="<?= html_escape($r->nama) ?>"><i class="fa fa-trash"></i></button>
								<?php endif; ?>
							</td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		</div>
	</div>
</div>

<!-- Modal tambah / edit -->
<div class="modal fade" id="modal-coa" tabindex="-1" aria-labelledby="modal-coa-title" aria-hidden="true">
	<div class="modal-dialog">
		<form class="modal-content" id="form-coa" autocomplete="off">
			<div class="modal-header">
				<h4 class="modal-title" id="modal-coa-title">Tambah Akun</h4>
				<button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
			</div>
			<div class="modal-body">
				<input type="hidden" name="id" id="f-id">
				<input type="hidden" name="kdcab" value="<?= html_escape((string) $kdcab) ?>">

				<div class="mb-3" id="grp-parent">
					<label class="form-label" for="f-parent">Akun Induk</label>
					<select name="parent_no" id="f-parent" class="form-select" style="width:100%">
						<option value="">-- Tanpa induk (akun Level 1) --</option>
						<?php foreach ($parents as $p) : ?>
							<option value="<?= html_escape($p->no_perkiraan) ?>">
								<?= html_escape($p->no_perkiraan . ' - ' . $p->nama . ' (L' . (int) $p->level . ')') ?>
							</option>
						<?php endforeach; ?>
					</select>
					<p class="form-text">Nomor, level, tipe, dan faktor diturunkan otomatis dari akun induk.</p>
				</div>

				<div class="mb-3" id="grp-tipe" style="display:none">
					<label class="form-label" for="f-tipe">Tipe Akun</label>
					<select name="tipe" id="f-tipe" class="form-select">
						<?php foreach ($tipe_label as $k => $v) : ?>
							<option value="<?= $k ?>"><?= $k ?> - <?= $v ?></option>
						<?php endforeach; ?>
					</select>
				</div>

				<div class="mb-3">
					<label class="form-label">No. Perkiraan</label>
					<div class="coa-preview" id="f-no-preview">-</div>
					<p class="form-text" id="f-no-info"></p>
				</div>

				<div class="mb-3">
					<label class="form-label" for="f-nama">Nama Perkiraan <span class="text-danger">*</span></label>
					<input type="text" name="nama" id="f-nama" class="form-control" maxlength="100" required>
				</div>

				<div class="mb-3" id="grp-mu" style="display:none">
					<label class="form-label" for="f-mu">Mata Uang Valas</label>
					<input type="text" name="mata_uang" id="f-mu" class="form-control" maxlength="3" list="mu-list" style="text-transform:uppercase; width:120px" disabled>
					<datalist id="mu-list">
						<?php foreach (array('USD', 'SGD', 'AUD', 'TWD', 'KRW', 'THB', 'MYR', 'JPY', 'PHP', 'EUR', 'CNY') as $mu) : ?>
							<option value="<?= $mu ?>">
						<?php endforeach; ?>
					</datalist>
					<p class="form-text">Kosongkan bila akun rupiah. Akun valas dinilai ulang dengan kurs di menu Periode End.</p>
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
	var URL = {
		next:   siteurl + 'accounting/coa/next_number',
		save:   siteurl + 'accounting/coa/save',
		del:    siteurl + 'accounting/coa/delete',
		sync:   siteurl + 'accounting/coa/sync_periode',
		init:   siteurl + 'accounting/coa/init_master'
	};
	var KDCAB = <?= json_encode((string) $kdcab) ?>;
	var canSave = false;

	var table = $('#tbl-coa').DataTable({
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
	$('#flt-tipe').on('change', function () {
		var v = this.value;
		table.column(3).search(v ? '^' + v + '$' : '', true, false).draw();
	});

	// The card's hover transform changes the positioning of nested fixed elements.
	var $modal = $('#modal-coa').appendTo(document.body);
	var coaModal = bootstrap.Modal.getOrCreateInstance($modal[0]);

	if ($.fn.select2) {
		$('#f-parent').select2({ dropdownParent: $modal });
	}

	function notify(ok, msg, reload) {
		swal({ title: ok ? 'Berhasil' : 'Gagal', text: msg, type: ok ? 'success' : 'error' }, function () {
			if (reload) { location.reload(); }
		});
	}

	function failMsg(xhr) {
		return (xhr.responseJSON && xhr.responseJSON.message) ? xhr.responseJSON.message : 'Terjadi kesalahan pada server.';
	}

	function loadPreview() {
		var parent = $('#f-parent').val() || '';
		$('#grp-tipe').toggle(parent === '');
		$('#f-no-preview').text('...');
		$('#f-no-info').text('');
		canSave = false;
		$.getJSON(URL.next, { parent: parent, kdcab: KDCAB }).done(function (res) {
			if (res.ok) {
				$('#f-no-preview').text(res.no_perkiraan);
				$('#f-no-info').text('Level ' + res.level + (res.tipe ? ', tipe ' + res.tipe : '') +
					'. Nomor final ditentukan saat disimpan.');
				canSave = true;
			} else {
				$('#f-no-preview').text('-');
				$('#f-no-info').html('<span class="text-danger"></span>').find('span').text(res.message);
			}
		}).fail(function (xhr) {
			$('#f-no-preview').text('-');
			$('#f-no-info').html('<span class="text-danger"></span>').find('span').text(failMsg(xhr));
		});
	}

	function openAdd(parentNo) {
		$('#form-coa')[0].reset();
		$('#f-id').val('');
		$('#grp-mu').hide();
		$('#f-mu').prop('disabled', true);
		$('#modal-coa-title').text('Tambah Akun');
		$('#grp-parent').show();
		$('#f-parent').val(parentNo || '').trigger('change.select2');
		coaModal.show();
		loadPreview();
	}

	$('#btn-add').on('click', function () { openAdd(''); });
	$('#tbl-coa').on('click', '.btn-child', function () { openAdd($(this).data('no')); });
	$('#f-parent').on('change', loadPreview);

	$('#tbl-coa').on('click', '.btn-edit', function () {
		var b = $(this);
		$('#form-coa')[0].reset();
		$('#f-id').val(b.data('id'));
		$('#modal-coa-title').text('Edit Akun');
		$('#grp-parent, #grp-tipe').hide();
		$('#f-no-preview').text(b.data('no'));
		$('#f-no-info').text('Level ' + b.data('level') + ', tipe ' + b.data('tipe') + '. Nomor tidak bisa diubah.');
		$('#f-nama').val(b.data('nama'));
		var leaf5 = String(b.data('pattern')) === '5';
		$('#grp-mu').toggle(leaf5);
		$('#f-mu').prop('disabled', !leaf5).val(leaf5 ? (b.data('mu') || '') : '');
		canSave = true;
		coaModal.show();
	});

	$modal.on('shown.bs.modal', function () { $('#f-nama').trigger('focus'); });

	$('#form-coa').on('submit', function (e) {
		e.preventDefault();
		if (!$.trim($('#f-nama').val())) {
			notify(false, 'Nama perkiraan wajib diisi.');
			return;
		}
		if (!canSave) {
			notify(false, 'Nomor perkiraan belum tersedia untuk induk ini.');
			return;
		}
		var btn = $('#btn-save').prop('disabled', true);
		$.post(URL.save, $(this).serialize(), null, 'json').done(function (res) {
			if (res.ok) {
				coaModal.hide();
				notify(true, 'Akun ' + res.no_perkiraan + ' tersimpan.', true);
			} else {
				notify(false, res.message);
			}
		}).fail(function (xhr) {
			notify(false, failMsg(xhr));
		}).always(function () { btn.prop('disabled', false); });
	});

	$('#tbl-coa').on('click', '.btn-delete', function () {
		var b = $(this);
		swal({
			title: 'Hapus akun?',
			text: b.data('no') + ' - ' + b.data('nama') + '\nAkun yang sudah punya saldo atau dipakai di jurnal tidak bisa dihapus.',
			type: 'warning', showCancelButton: true, confirmButtonColor: '#d33',
			confirmButtonText: 'Ya, hapus', cancelButtonText: 'Batal', closeOnConfirm: false
		}, function (isConfirm) {
			if (!isConfirm) { return; }
			$.post(URL.del, { id: b.data('id'), kdcab: KDCAB }, null, 'json').done(function (res) {
				notify(res.ok, res.ok ? 'Akun ' + res.no_perkiraan + ' dihapus.' : res.message, res.ok);
			}).fail(function (xhr) { notify(false, failMsg(xhr)); });
		});
	});

	$('#btn-sync').on('click', function () {
		swal({
			title: 'Sinkron ke periode aktif?',
			text: 'Akun master yang belum ada di acc_coa periode aktif akan disalin. Saldo yang sudah ada tidak berubah.',
			type: 'info', showCancelButton: true, confirmButtonText: 'Ya, sinkron', cancelButtonText: 'Batal', closeOnConfirm: false
		}, function (isConfirm) {
			if (!isConfirm) { return; }
			$.post(URL.sync, { kdcab: KDCAB }, null, 'json').done(function (res) {
				notify(res.ok, res.ok ? res.added + ' akun ditambahkan ke periode ' + res.periode + '.' : res.message, res.ok && res.added > 0);
			}).fail(function (xhr) { notify(false, failMsg(xhr)); });
		});
	});

	$('#btn-init').on('click', function () {
		$.post(URL.init, { kdcab: KDCAB }, null, 'json').done(function (res) {
			notify(res.ok, res.ok ? res.added + ' akun disalin dari periode ' + res.periode + '.' : res.message, res.ok);
		}).fail(function (xhr) { notify(false, failMsg(xhr)); });
	});
});
</script>
