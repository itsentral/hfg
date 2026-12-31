<?php
$IS_EDIT  = ($header !== null);
$CAN_SAVE = ($kdcab !== null) && has_permission($IS_EDIT ? 'Accounting.Manage' : 'Accounting.Add');
$DIS      = $CAN_SAVE ? '' : 'disabled';

$cur_jenis = $IS_EDIT ? (string) $header->jenis_transaksi : '';
$known_jenis = false;
foreach ($jenis_grouped as $items) {
	$known_jenis = $known_jenis || array_key_exists($cur_jenis, $items);
}

// Baris awal: detail lama, atau satu baris kosong.
$init_rows = array();
foreach ($details as $d) {
	$init_rows[] = array(
		'id'     => (int) $d->id,
		'no'     => (string) $d->no_perkiraan,
		'nama'   => (string) ($d->nama_perkiraan !== null ? $d->nama_perkiraan : ''),
		'posisi' => (string) $d->posisi,
		'menu' => $d->menu,
		'field' => $d->field,
		'field_nominal_kurs' => $d->field_nominal_kurs,
		'field_no_reff' => $d->field_no_reff,
		'sumber_coa' => $d->sumber_coa,
		'field_coa_dinamis' => $d->field_coa_dinamis,
		'keterangan' => $d->keterangan,
	);
}
if (!$init_rows) {
	$init_rows[] = array('id' => 0, 'no' => '', 'nama' => '', 'posisi' => 'D');
}
?>
<style>
	.mj-no { font-family: Consolas, monospace; }
	#form-mj .select2-container { max-width: 100%; }
	#form-mj .mj-detail-table { min-width: 1510px; table-layout: fixed; }
	#form-mj .mj-detail-table th { white-space: nowrap; }
	#form-mj .mj-drag { cursor: move; padding: 4px; color: #6c757d; }
	#form-mj .mj-row.ui-sortable-helper { display: table; table-layout: fixed; box-shadow: 0 4px 12px rgba(0, 0, 0, .2); }
	#form-mj .mj-row.ui-sortable-helper > td { background: #fff; box-shadow: none; }
	#form-mj .table-responsive { position: relative; }
	#form-mj .mj-drop-target td { background: #d9e8fd; }
</style>

<?php if ($kdcab === null) : ?>
	<div class="alert alert-danger"><h4>Data cabang kosong</h4><p>Isi tabel <code>acc_dk_cabang</code> atau <code>acc_pastibisa_tb_cabang</code> terlebih dahulu.</p></div>
<?php elseif (!$coa) : ?>
	<div class="alert alert-warning"><h4>COA kosong</h4><p>Belum ada akun level 5 di Chart of Account cabang <?= html_escape($kdcab) ?>.</p></div>
<?php endif; ?>

<form id="form-mj" autocomplete="off">
	<input type="hidden" name="kode_master_jurnal" value="<?= $IS_EDIT ? html_escape($header->kode_master_jurnal) : '' ?>">
	<input type="hidden" name="kdcab" value="<?= html_escape((string) $kdcab) ?>">

	<section class="card">
		<div class="card-header">
			<h5 class="mb-0">Informasi Jurnal</h5>
		</div>
		<div class="card-body">
			<div class="row g-3">
				<div class="col-sm-6 col-xl-3">
					<label class="form-label" for="kode-preview">Kode Master Jurnal</label>
					<?php if ($IS_EDIT) : ?>
						<input id="kode-preview" class="form-control mj-no" value="<?= html_escape($header->kode_master_jurnal) ?>" readonly>
					<?php else : ?>
						<input id="kode-preview" class="form-control mj-no" placeholder="Otomatis setelah disimpan" readonly>
					<?php endif; ?>
				</div>
				<div class="col-sm-6 col-xl-3">
					<label class="form-label" for="f-tipe">Tipe Jurnal <span class="text-danger">*</span></label>
					<select name="tipe" id="f-tipe" class="form-select" <?= $IS_EDIT ? 'disabled' : $DIS ?>>
						<option value="">-- Pilih Tipe Jurnal --</option>
						<?php foreach ($tipe_list as $t) : ?>
							<option value="<?= $t ?>" <?= $IS_EDIT && $header->tipe === $t ? 'selected' : '' ?>><?= $t ?></option>
						<?php endforeach; ?>
					</select>
				</div>
				<div class="col-sm-6">
					<label class="form-label" for="f-jenis">Jenis Transaksi <span class="text-danger">*</span></label>
					<select name="jenis_transaksi" id="f-jenis" class="form-select" <?= $DIS ?>>
						<option value="">Pilih atau ketik jenis transaksi</option>
						<?php if ($cur_jenis !== '' && !$known_jenis) : ?>
							<option value="<?= html_escape($cur_jenis) ?>" selected><?= html_escape($cur_jenis) ?></option>
						<?php endif; ?>
						<?php foreach ($jenis_grouped as $grp => $items) : ?>
							<optgroup label="<?= html_escape($grp) ?>">
								<?php foreach ($items as $k => $v) : ?>
									<option value="<?= html_escape($k) ?>" <?= (string) $k === $cur_jenis ? 'selected' : '' ?>><?= html_escape($v) ?></option>
								<?php endforeach; ?>
							</optgroup>
						<?php endforeach; ?>
					</select>
				</div>
				<div class="col-md-6">
					<label class="form-label" for="f-nama">Nama Jurnal <span class="text-danger">*</span></label>
					<input type="text" name="nama_jurnal" id="f-nama" maxlength="50" class="form-control" value="<?= $IS_EDIT ? html_escape((string) $header->nama_jurnal) : '' ?>" <?= $DIS ?>>
				</div>
				<div class="col-md-6">
					<label class="form-label" for="f-ket">Keterangan <span class="text-danger">*</span></label>
					<textarea name="keterangan_header" id="f-ket" rows="2" maxlength="150" class="form-control" <?= $DIS ?>><?= $IS_EDIT ? html_escape((string) $header->keterangan_header) : '' ?></textarea>
				</div>
			</div>
		</div>
	</section>

	<section class="card">
		<div class="card-header d-flex flex-wrap align-items-center justify-content-between gap-2">
			<h5 class="mb-0">Detail Jurnal</h5>
			<div class="d-flex flex-wrap align-items-center gap-2">
				<span class="badge text-bg-primary" id="cnt-d">Debet: 0</span>
				<span class="badge text-bg-warning" id="cnt-k">Kredit: 0</span>
				<?php if ($CAN_SAVE) : ?>
					<button type="button" class="btn btn-sm btn-primary" id="btn-add-row"><i class="fa fa-plus"></i> Tambah Baris</button>
				<?php endif; ?>
			</div>
		</div>
		<div class="card-body">
			<div class="table-responsive" tabindex="0" role="region" aria-label="Tabel detail jurnal">
				<table class="table table-bordered table-striped align-middle mj-detail-table mb-0">
					<thead>
						<tr>
							<th scope="col" class="text-center" style="width:64px">No.</th>
							<th scope="col" style="width:200px">Nama Tabel</th>
							<th scope="col" style="width:160px">Nominal IDR</th>
							<th scope="col" style="width:160px">Nominal Kurs</th>
							<th scope="col" style="width:160px">Field No. Reff</th>
							<th scope="col" style="width:125px">Sumber COA</th>
							<th scope="col" style="width:220px">No. Perkiraan</th>
							<th scope="col" style="width:220px">Keterangan</th>
							<th scope="col" style="width:125px">Posisi</th>
							<th scope="col" class="text-center" style="width:64px">Opsi</th>
						</tr>
					</thead>
					<tbody id="list-detail"></tbody>
				</table>
			</div>
		</div>
		<div class="card-footer d-flex flex-wrap justify-content-end gap-2">
			<a href="<?= site_url('accounting/master_jurnal') ?>" class="btn btn-outline-secondary">Kembali</a>
			<?php if ($CAN_SAVE) : ?>
				<button type="submit" class="btn btn-success" id="btn-save"><i class="fa fa-save"></i> Simpan</button>
			<?php endif; ?>
		</div>
	</section>
</form>

<script>
$(function () {
	var COA      = <?= json_encode((object) $coa, JSON_HEX_TAG | JSON_INVALID_UTF8_SUBSTITUTE) ?>;
	var ROWS     = <?= json_encode($init_rows, JSON_HEX_TAG | JSON_INVALID_UTF8_SUBSTITUTE) ?>;
	var TABLES   = <?= json_encode($source_tables ?? [], JSON_HEX_TAG | JSON_INVALID_UTF8_SUBSTITUTE) ?>;
	var CAN_SAVE = <?= $CAN_SAVE ? 'true' : 'false' ?>;
	var MAX_ROWS = <?= (int) $max_rows ?>;
	var IS_EDIT  = <?= $IS_EDIT ? 'true' : 'false' ?>;
	var columnRequests = Object.create(null);

	function esc(s) { return $('<div>').text(s == null ? '' : String(s)).html().replace(/"/g, '&quot;'); }

	function initSelects(scope) {
		if (!$.fn.select2) return;
		scope.find('select').each(function () {
			var select = $(this);
			if (select.hasClass('select2-hidden-accessible')) return;
			var acceptsCustom = select.is('#f-jenis, .f-source-column');
			select.select2({
				width: '100%',
				tags: acceptsCustom,
				minimumResultsForSearch: select.is('#f-tipe, .f-sumber, .f-posisi') ? Infinity : 0
			});
		});
	}

	function coaOptions(selected) {
		var html = '<option value="">- No. Perkiraan -</option>';
		if (selected && !COA.hasOwnProperty(selected)) {
			html += '<option value="' + esc(selected) + '" selected>' + esc(selected) + ' (tidak ada di COA)</option>';
		}
		$.each(COA, function (no, nama) {
			html += '<option value="' + esc(no) + '"' + (no === selected ? ' selected' : '') + '>' + esc(no + '  ' + nama) + '</option>';
		});
		return html;
	}

	function addRow(r) {
		if ($('#list-detail .mj-row').length >= MAX_ROWS) {
			swal('Gagal', 'Detail maksimal ' + MAX_ROWS + ' baris.', 'error');
			return;
		}
		var dis = CAN_SAVE ? '' : ' disabled';
		function mappingInput(field, label) {
			if (field === 'menu') {
				var selected = r.menu || '';
				var options = '<option value="">Pilih tabel sumber</option>';
				var tables = selected && TABLES.indexOf(selected) === -1 ? [selected].concat(TABLES) : TABLES;
				tables.forEach(function (table) {
					options += '<option value="' + esc(table) + '"' + (table === selected ? ' selected' : '') + '>' + esc(table) + '</option>';
				});
				return '<select aria-label="' + label + '" class="form-select form-select-sm f-mapping f-menu" data-field="menu"' + dis + '>' + options + '</select>';
			}
			if (field !== 'keterangan') {
				var value = r[field] || '';
				return '<select aria-label="' + label + '" class="form-select form-select-sm f-mapping f-source-column" data-field="' + field + '"' + dis +
					'><option value="">Pilih atau ketik nama field</option>' +
					(value ? '<option value="' + esc(value) + '" selected>' + esc(value) + '</option>' : '') +
					'</select>';
			}
			return '<input type="text" aria-label="' + label + '" class="form-control form-control-sm f-mapping" data-field="' + field +
				'" value="' + esc(r[field]) + '"' + dis + '>';
		}
		var tr = $('<tr class="mj-row">' +
			'<td class="text-center text-nowrap">' + (CAN_SAVE ? '<span class="mj-drag" title="Geser untuk mengubah urutan"><i class="fa fa-bars"></i></span> ' : '') + '<span class="mj-row-title"></span><input type="hidden" class="f-id" value="' + (r.id || 0) + '"></td>' +
			'<td>' + mappingInput('menu', 'Nama Tabel') +
				'<small class="text-muted d-block f-column-status" aria-live="polite"></small></td>' +
			'<td>' + mappingInput('field', 'Nominal IDR') + '</td>' +
			'<td>' + mappingInput('field_nominal_kurs', 'Nominal Kurs') + '</td>' +
			'<td>' + mappingInput('field_no_reff', 'Field No. Reff') + '</td>' +
			'<td><select aria-label="Sumber COA" class="form-select form-select-sm f-sumber"' + dis + '>' +
				'<option value="tetap">Tetap</option><option value="dinamis">Dinamis</option></select></td>' +
			'<td><div class="mj-fixed-coa"><select aria-label="No. Perkiraan" class="form-select form-select-sm f-no"' + dis + '>' +
				coaOptions(r.no || '') + '</select></div><div class="mj-dynamic-coa">' +
				mappingInput('field_coa_dinamis', 'Field COA Dinamis') + '</div></td>' +
			'<td>' + mappingInput('keterangan', 'Keterangan') + '</td>' +
			'<td><select aria-label="Posisi" class="form-select form-select-sm f-posisi"' + dis + '>' +
				'<option value="D">Debet</option><option value="K">Kredit</option><option value="otomatis">Otomatis</option></select></td>' +
			'<td class="text-center text-nowrap">' +
				(CAN_SAVE ? '<button type="button" class="btn btn-outline-danger btn-sm btn-del" title="Hapus baris" aria-label="Hapus baris"><i class="fa fa-trash"></i></button>' : '') +
			'</td></tr>');
		$('#list-detail').append(tr);
		tr.find('.f-posisi').val(r.posisi || 'D');
		tr.find('.f-sumber').val(r.sumber_coa || 'tetap');
		initSelects(tr);
		syncSourceCoa(tr);
		loadColumns(tr);
		recount();
	}

	function syncSourceCoa(tr) {
		var dynamic = tr.find('.f-sumber').val() === 'dinamis';
		tr.find('.f-no').prop('disabled', !CAN_SAVE || dynamic);
		tr.find('.mj-fixed-coa').toggle(!dynamic);
		tr.find('.mj-dynamic-coa').toggle(dynamic).find('select').prop('disabled', !CAN_SAVE || !dynamic);
	}

	function loadColumns(tr) {
		var table = tr.find('.f-menu').val();
		var suggestions = tr.find('.f-source-column');
		suggestions.find('option[data-suggestion]').not(':selected').remove();
		var status = tr.find('.f-column-status').text('');
		if (!CAN_SAVE || !table || TABLES.indexOf(table) === -1) return;

		status.text('Memuat kolom…');
		if (!columnRequests[table]) {
			columnRequests[table] = $.getJSON(siteurl + 'accounting/master_jurnal/source_columns', { table: table })
				.fail(function () { delete columnRequests[table]; });
		}
		columnRequests[table].done(function (res) {
			if (tr.find('.f-menu').val() !== table) return;
			status.text('');
			suggestions.each(function () {
				var select = $(this);
				var existing = new Set(select.find('option').map(function () { return this.value; }).get());
				(res.columns || []).forEach(function (column) {
					if (!existing.has(column)) select.append($('<option>').attr('data-suggestion', '1').val(column).text(column));
				});
			});
		}).fail(function () {
			if (tr.find('.f-menu').val() === table) status.text('Kolom gagal dimuat. Nama field tetap bisa diisi manual.');
		});
	}

	function recount() {
		var d = 0, k = 0;
		$('#list-detail .f-posisi').each(function () { if (this.value === 'K') { k++; } else if (this.value === 'D') { d++; } });
		$('#cnt-d').text('Debet: ' + d);
		$('#cnt-k').text('Kredit: ' + k);
		$('#list-detail .mj-row').each(function (index) {
			$(this).find('.mj-row-title').text(index + 1);
		});
	}

	initSelects($('#form-mj'));
	$.each(ROWS, function (i, r) { addRow(r); });

	if (CAN_SAVE) {
		$('#list-detail').sortable({
			items: '> .mj-row',
			handle: '.mj-drag',
			axis: 'y',
			containment: 'parent',
			tolerance: 'pointer',
			placeholder: 'mj-drop-target',
			// Kunci lebar sel supaya baris tidak menciut saat digeser.
			helper: function (e, tr) {
				tr.children().each(function () { $(this).css('width', $(this).outerWidth()); });
				return tr;
			},
			start: function (e, ui) {
				ui.placeholder.html('<td colspan="10"></td>').height(ui.item.outerHeight());
			},
			stop: function (e, ui) {
				ui.item.children().css('width', '');
				recount();
			}
		});
	}

	$('#btn-add-row').on('click', function () { addRow({ id: 0, no: '', posisi: 'D' }); });
	$('#list-detail').on('change', '.f-posisi', recount);
	$('#list-detail').on('change', '.f-sumber', function () { syncSourceCoa($(this).closest('.mj-row')); });
	$('#list-detail').on('change', '.f-menu', function () { loadColumns($(this).closest('.mj-row')); });
	$('#list-detail').on('click', '.btn-del', function () {
		if ($('#list-detail .mj-row').length <= 1) {
			swal('Gagal', 'Detail minimal 1 baris.', 'error');
			return;
		}
		var row = $(this).closest('.mj-row');
		if ($.fn.select2) row.find('.select2-hidden-accessible').select2('destroy');
		row.remove();
		recount();
	});

	if (!IS_EDIT) {
		$('#f-tipe').on('change', function () {
			var t = this.value;
			$('#kode-preview').val('');
			if (!t) { return; }
			$.getJSON(siteurl + 'accounting/master_jurnal/next_kode', { tipe: t }).done(function (res) {
				if (res.ok && $('#f-tipe').val() === t) { $('#kode-preview').val(res.kode); }
			});
		});
	}

	$('#form-mj').on('submit', function (e) {
		e.preventDefault();
		if (!CAN_SAVE) { return; }
		var msg = null;
		if (!IS_EDIT && !$('#f-tipe').val()) { msg = 'Tipe jurnal belum dipilih.'; }
		else if (!$('#f-jenis').val()) { msg = 'Jenis transaksi belum dipilih.'; }
		else if (!$.trim($('#f-nama').val())) { msg = 'Nama jurnal wajib diisi.'; }
		else if (!$.trim($('#f-ket').val())) { msg = 'Keterangan wajib diisi.'; }
		var data = $(this).serializeArray();
		$('#list-detail .mj-row').each(function (i) {
			var tr = $(this);
			var sumber = tr.find('.f-sumber').val();
			if (!msg && sumber === 'tetap' && !tr.find('.f-no').val()) { msg = 'Baris ' + (i + 1) + ': no. perkiraan belum dipilih.'; }
			data.push({ name: 'detail[' + i + '][sumber_coa]', value: sumber });
			tr.find('.f-mapping').each(function () {
				data.push({ name: 'detail[' + i + '][' + this.dataset.field + ']', value: this.value });
			});
			data.push({ name: 'detail[' + i + '][id]', value: tr.find('.f-id').val() });
			data.push({ name: 'detail[' + i + '][no_perkiraan]', value: tr.find('.f-no').val() || '' });
			data.push({ name: 'detail[' + i + '][posisi]', value: tr.find('.f-posisi').val() });
		});
		if (msg) {
			swal('Gagal', msg, 'error');
			return;
		}
		var btn = $('#btn-save').prop('disabled', true);
		$.post(siteurl + 'accounting/master_jurnal/save', $.param(data), null, 'json').done(function (res) {
			if (res.ok) {
				swal({ title: 'Berhasil', text: 'Master jurnal ' + res.kode_master_jurnal + ' tersimpan.', type: 'success' }, function () {
					location.href = siteurl + 'accounting/master_jurnal';
				});
			} else {
				swal('Gagal', res.message, 'error');
			}
		}).fail(function (xhr) {
			swal('Gagal', (xhr.responseJSON && xhr.responseJSON.message) ? xhr.responseJSON.message : 'Terjadi kesalahan pada server.', 'error');
		}).always(function () { btn.prop('disabled', false); });
	});
});
</script>
