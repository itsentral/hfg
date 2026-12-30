<?php
$IS_EDIT  = ($header !== null);
$CAN_SAVE = ($block === null);
$DIS      = $CAN_SAVE ? '' : 'disabled';

// Rentang tanggal = bulan periode (periode jurnal saat edit, periode aktif saat tambah).
$p_bln = $IS_EDIT ? (int) $header->bulan : ($active ? $active['bln'] : (int) date('n'));
$p_thn = $IS_EDIT ? (int) $header->tahun : ($active ? $active['thn'] : (int) date('Y'));
$d_min = sprintf('%04d-%02d-01', $p_thn, $p_bln);
$d_max = date('Y-m-t', strtotime($d_min));
$tgl   = $IS_EDIT && $header->tgl && $header->tgl !== '0000-00-00' ? $header->tgl : (date('Y-m') === substr($d_min, 0, 7) ? date('Y-m-d') : $d_min);

$init = array();
foreach ($details as $d) {
	$init[] = array('no' => (string) $d->no_perkiraan, 'ket' => (string) $d->keterangan, 'debet' => (float) $d->debet, 'kredit' => (float) $d->kredit);
}
while (count($init) < 2) {
	$init[] = array('no' => '', 'ket' => '', 'debet' => 0, 'kredit' => 0);
}
?>
<style>
	.ju-no { font-family: Consolas, monospace; }
	.ju-amt { text-align: right; font-family: Consolas, monospace; }
	#tbl-det td { vertical-align: middle; }
</style>

<?php if (!$CAN_SAVE) : ?>
	<div class="alert alert-info"><?= html_escape($block) ?> Jurnal hanya bisa dilihat.</div>
<?php endif; ?>
<?php if ($CAN_SAVE && !$coa) : ?>
	<div class="alert alert-warning"><p>Belum ada akun level 5 di Chart of Account cabang <?= html_escape((string) $kdcab) ?>.</p></div>
<?php endif; ?>

<form id="form-ju" autocomplete="off">
	<input type="hidden" name="nomor" value="<?= $IS_EDIT ? html_escape($header->nomor) : '' ?>">
	<input type="hidden" name="kdcab" value="<?= html_escape((string) $kdcab) ?>">

	<div class="card acc-section">
		<div class="card-header acc-section-header"><h3 class="card-title acc-section-title">Jurnal Voucher</h3></div>
		<div class="card-body acc-form">
			<div class="acc-field">
				<label class="form-label col-sm-2">No. JV</label>
				<div class="col-sm-4" style="padding-top:7px">
					<?php if ($IS_EDIT) : ?><b class="ju-no"><?= html_escape($header->nomor) ?></b>
					<?php else : ?><span class="badge text-bg-primary">Otomatis System</span><?php endif; ?>
				</div>
				<label class="form-label col-sm-2" for="f-tgl">Tanggal <span class="text-red">*</span></label>
				<div class="col-sm-4">
					<input type="date" name="tanggal" id="f-tgl" class="form-control" value="<?= html_escape($tgl) ?>" min="<?= $d_min ?>" max="<?= $d_max ?>" <?= $DIS ?>>
					<p class="form-text">Periode <?= sprintf('%02d-%04d', $p_bln, $p_thn) ?></p>
				</div>
			</div>
			<div class="acc-field">
				<label class="form-label col-sm-2" for="f-kor">Koreksi Data No</label>
				<div class="col-sm-4">
					<input type="text" name="koreksi_no" id="f-kor" maxlength="20" class="form-control" value="<?= $IS_EDIT && $header->koreksi_no !== '-' ? html_escape($header->koreksi_no) : '' ?>" <?= $DIS ?>>
				</div>
				<label class="form-label col-sm-2" for="f-ket">Keterangan <span class="text-red">*</span></label>
				<div class="col-sm-4">
					<textarea name="keterangan" id="f-ket" rows="2" maxlength="350" class="form-control" <?= $DIS ?>><?= $IS_EDIT ? html_escape((string) $header->keterangan) : '' ?></textarea>
				</div>
			</div>
			<?php if ($IS_EDIT && $header->user_id) : ?>
				<div class="acc-field"><label class="form-label col-sm-2">User</label><div class="col-sm-4" style="padding-top:7px"><?= html_escape($header->user_id) ?></div></div>
			<?php endif; ?>
		</div>
	</div>

	<div class="card acc-section">
		<div class="card-header acc-section-header"><h3 class="card-title acc-section-title">Detail Transaksi</h3></div>
		<div class="card-body table-responsive">
			<table class="table table-bordered table-sm" id="tbl-det">
				<thead>
					<tr class="table-light">
						<th width="30%" class="text-center">No. COA</th>
						<th class="text-center">Keterangan</th>
						<th width="160" class="text-center">Debet</th>
						<th width="160" class="text-center">Kredit</th>
						<?php if ($CAN_SAVE) : ?><th width="70" class="text-center">Aksi</th><?php endif; ?>
					</tr>
				</thead>
				<tbody id="list-det"></tbody>
				<tfoot>
					<tr class="acc-tone-secondary">
						<td colspan="2" class="text-end"><b>Total</b> <span id="sts-bal" class="label"></span></td>
						<td class="ju-amt"><b id="tot-d">0</b></td>
						<td class="ju-amt"><b id="tot-k">0</b></td>
						<?php if ($CAN_SAVE) : ?><td></td><?php endif; ?>
					</tr>
				</tfoot>
			</table>
			<?php if ($CAN_SAVE) : ?>
				<button type="button" class="btn btn-sm btn-primary" id="btn-add-row"><i class="fa fa-plus"></i> Tambah Baris</button>
			<?php endif; ?>
		</div>
		<div class="card-footer acc-section-footer">
			<?php if ($CAN_SAVE) : ?>
				<button type="submit" class="btn btn-success" id="btn-save"><i class="fa fa-save"></i> Simpan</button>
			<?php endif; ?>
			<a href="<?= site_url('accounting/jurnal_umum?periode=' . sprintf('%02d-%04d', $p_bln, $p_thn)) ?>" class="btn btn-outline-secondary">Kembali</a>
			<?php if ($can_delete) : ?>
				<button type="button" class="btn btn-danger float-end" id="btn-del"><i class="fa fa-trash"></i> Hapus</button>
			<?php endif; ?>
		</div>
	</div>
</form>

<script>
$(function () {
	var COA      = <?= json_encode((object) $coa) ?>;
	var ROWS     = <?= json_encode($init) ?>;
	var CAN_SAVE = <?= $CAN_SAVE ? 'true' : 'false' ?>;
	var MAX_ROWS = <?= (int) $max_rows ?>;
	var NOMOR    = <?= json_encode($IS_EDIT ? $header->nomor : '') ?>;
	var KDCAB    = <?= json_encode((string) $kdcab) ?>;
	var BACK     = <?= json_encode(site_url('accounting/jurnal_umum?periode=' . sprintf('%02d-%04d', $p_bln, $p_thn))) ?>;

	function esc(s) { return $('<div>').text(s == null ? '' : String(s)).html(); }
	function num(v) { v = String(v || '').replace(/[^\d]/g, ''); return v === '' ? 0 : parseInt(v, 10); }
	function fmt(n) { return Number(n || 0).toLocaleString('id-ID', { maximumFractionDigits: 0 }); }
	function failMsg(xhr) { return (xhr.responseJSON && xhr.responseJSON.message) ? xhr.responseJSON.message : 'Terjadi kesalahan pada server.'; }

	function coaOptions(sel) {
		var h = '<option value="">- Pilih No. COA -</option>';
		if (sel && !COA.hasOwnProperty(sel)) {
			h += '<option value="' + esc(sel) + '" selected>' + esc(sel) + ' (tidak ada di COA)</option>';
		}
		$.each(COA, function (no, nama) {
			h += '<option value="' + esc(no) + '"' + (no === sel ? ' selected' : '') + '>' + esc(no + '  ' + nama) + '</option>';
		});
		return h;
	}

	function addRow(r) {
		if ($('#list-det tr').length >= MAX_ROWS) { swal('Gagal', 'Detail maksimal ' + MAX_ROWS + ' baris.', 'error'); return; }
		var dis = CAN_SAVE ? '' : ' disabled';
		var tr = $('<tr>' +
			'<td><select class="form-control form-select-sm f-no" style="width:100%"' + dis + '>' + coaOptions(r.no) + '</select></td>' +
			'<td><input type="text" class="form-control form-control-sm f-ket" maxlength="350" value="' + esc(r.ket) + '"' + dis + '></td>' +
			'<td><input type="text" class="form-control form-control-sm ju-amt f-d" inputmode="numeric" value="' + (r.debet ? fmt(r.debet) : '') + '"' + dis + '></td>' +
			'<td><input type="text" class="form-control form-control-sm ju-amt f-k" inputmode="numeric" value="' + (r.kredit ? fmt(r.kredit) : '') + '"' + dis + '></td>' +
			(CAN_SAVE ? '<td class="text-center"><button type="button" class="btn btn-danger btn-sm btn-del-row" title="Hapus baris" aria-label="Hapus baris"><i class="fa fa-trash"></i></button></td>' : '') +
			'</tr>');
		$('#list-det').append(tr);
		if ($.fn.select2) { tr.find('.f-no').select2(); }
		recalc();
	}

	function recalc() {
		var d = 0, k = 0;
		$('#list-det tr').each(function () { d += num($(this).find('.f-d').val()); k += num($(this).find('.f-k').val()); });
		$('#tot-d').text(fmt(d));
		$('#tot-k').text(fmt(k));
		var ok = d > 0 && d === k;
		$('#sts-bal').removeClass('label-success label-danger').addClass(ok ? 'label-success' : 'label-danger')
			.text(ok ? 'Balance' : 'Selisih ' + fmt(Math.abs(d - k)));
		return ok;
	}

	$.each(ROWS, function (i, r) { addRow(r); });

	$('#btn-add-row').on('click', function () { addRow({ no: '', ket: $('#f-ket').val(), debet: 0, kredit: 0 }); });
	$('#list-det').on('click', '.btn-del-row', function () {
		if ($('#list-det tr').length <= 2) { swal('Gagal', 'Detail minimal 2 baris.', 'error'); return; }
		$(this).closest('tr').remove();
		recalc();
	});
	$('#list-det').on('input', '.f-d, .f-k', recalc);
	$('#list-det').on('blur', '.f-d, .f-k', function () {
		var v = num(this.value);
		this.value = v ? fmt(v) : '';
		// Isi salah satu: debet atau kredit.
		if (v) { $(this).closest('tr').find($(this).hasClass('f-d') ? '.f-k' : '.f-d').val(''); }
		recalc();
	});
	// Baris kosong ikut keterangan header.
	$('#f-ket').on('change', function () {
		var v = this.value;
		$('#list-det .f-ket').each(function () { if (!$.trim(this.value)) { this.value = v; } });
	});

	$('#form-ju').on('submit', function (e) {
		e.preventDefault();
		if (!CAN_SAVE) { return; }
		var msg = null;
		if (!$('#f-tgl').val()) { msg = 'Tanggal wajib diisi.'; }
		else if (!$.trim($('#f-ket').val())) { msg = 'Keterangan wajib diisi.'; }
		var data = $(this).serializeArray();
		$('#list-det tr').each(function (i) {
			var tr = $(this), d = num(tr.find('.f-d').val()), k = num(tr.find('.f-k').val());
			if (!msg && !tr.find('.f-no').val()) { msg = 'Baris ' + (i + 1) + ': no. COA belum dipilih.'; }
			if (!msg && (d > 0) === (k > 0)) { msg = 'Baris ' + (i + 1) + ': isi salah satu, debet atau kredit.'; }
			if (!msg && !$.trim(tr.find('.f-ket').val())) { msg = 'Baris ' + (i + 1) + ': keterangan wajib diisi.'; }
			data.push({ name: 'detail[' + i + '][no_perkiraan]', value: tr.find('.f-no').val() || '' });
			data.push({ name: 'detail[' + i + '][keterangan]', value: tr.find('.f-ket').val() });
			data.push({ name: 'detail[' + i + '][debet]', value: d });
			data.push({ name: 'detail[' + i + '][kredit]', value: k });
		});
		if (!msg && !recalc()) { msg = 'Total debet dan kredit harus sama.'; }
		if (msg) { swal('Gagal', msg, 'error'); return; }

		var btn = $('#btn-save').prop('disabled', true);
		$.post(siteurl + 'accounting/jurnal_umum/save', $.param(data), null, 'json').done(function (res) {
			if (res.ok) {
				swal({ title: 'Berhasil', text: 'Jurnal ' + res.nomor + ' tersimpan (' + fmt(res.total) + ').', type: 'success' }, function () {
					location.href = siteurl + 'accounting/jurnal_umum?periode=' + encodeURIComponent(res.periode);
				});
			} else {
				swal('Gagal', res.message, 'error');
			}
		}).fail(function (xhr) { swal('Gagal', failMsg(xhr), 'error'); })
			.always(function () { btn.prop('disabled', false); });
	});

	$('#btn-del').on('click', function () {
		swal({
			title: 'Hapus jurnal ' + NOMOR + '?', text: 'Header dan semua baris detail akan dihapus.',
			type: 'warning', showCancelButton: true, confirmButtonColor: '#d33', confirmButtonText: 'Ya, hapus', cancelButtonText: 'Batal', closeOnConfirm: false
		}, function (isConfirm) {
			if (!isConfirm) { return; }
			$.post(siteurl + 'accounting/jurnal_umum/delete', { nomor: NOMOR, kdcab: KDCAB }, null, 'json').done(function (res) {
				swal({ title: res.ok ? 'Berhasil' : 'Gagal', text: res.ok ? 'Jurnal ' + res.nomor + ' dihapus.' : res.message, type: res.ok ? 'success' : 'error' },
					function () { if (res.ok) { location.href = BACK; } });
			}).fail(function (xhr) { swal('Gagal', failMsg(xhr), 'error'); });
		});
	});
});
</script>
