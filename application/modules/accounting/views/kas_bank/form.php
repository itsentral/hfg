<?php
/* Form Uang Masuk / Uang Keluar. $cfg dari Acc_kas_bank_controller. */
$IS_EDIT  = ($header !== null);
$CAN_SAVE = ($block === null);
$DIS      = $CAN_SAVE ? '' : 'disabled';
$IN       = ($cfg['direction'] === 'in'); // in: bank debet, detail kredit. out: detail debet, bank kredit.
$KODE     = $cfg['kode'];

if ($IS_EDIT) {
	$t     = strtotime($header->tgl);
	$p_bln = (int) date('n', $t);
	$p_thn = (int) date('Y', $t);
} else {
	$p_bln = $active ? $active['bln'] : (int) date('n');
	$p_thn = $active ? $active['thn'] : (int) date('Y');
}
$d_min = sprintf('%04d-%02d-01', $p_thn, $p_bln);
$d_max = date('Y-m-t', strtotime($d_min));
$tgl   = $IS_EDIT ? $header->tgl : (date('Y-m') === substr($d_min, 0, 7) ? date('Y-m-d') : $d_min);
$back  = site_url($cfg['route'] . '?periode=' . sprintf('%02d-%04d', $p_bln, $p_thn));

// Pisahkan baris kas/bank dari baris detail.
$bank_sel = '';
$init     = array();
$others   = array();
foreach ($details as $d) {
	$bank_amt = $IN ? (float) $d->debet : (float) $d->kredit;
	$det_amt  = $IN ? (float) $d->kredit : (float) $d->debet;
	if ($bank_amt > 0 && $bank_sel === '' && isset($banks[$d->no_perkiraan])) {
		$bank_sel = (string) $d->no_perkiraan;
		continue;
	}
	if ($det_amt > 0) {
		$init[] = array('no' => (string) $d->no_perkiraan, 'ket' => (string) $d->keterangan, 'jml' => $det_amt);
	} else {
		$others[] = $d; // baris sisi kas/bank lain (bukti dari modul ERP)
	}
}
if (!$init) {
	$init[] = array('no' => '', 'ket' => '', 'jml' => 0);
}
$pihak = $IS_EDIT ? trim((string) $header->pihak) : '';
if ($IS_EDIT && ($pihak === '' || $pihak === '-')) {
	$pihak = (string) $header->customer;
}
?>
<style>
	.kb-no { font-family: Consolas, monospace; }
	.kb-amt { text-align: right; font-family: Consolas, monospace; }
	#tbl-det td { vertical-align: middle; }
</style>

<?php if (!$CAN_SAVE) : ?>
	<div class="alert alert-info"><?= html_escape($block) ?><?= $IS_EDIT && $header->batal !== '1' && $header->manual ? ' ' . $KODE . ' hanya bisa dilihat.' : '' ?></div>
<?php endif; ?>
<?php if ($CAN_SAVE && !$banks) : ?>
	<div class="alert alert-warning"><p>Belum ada akun kas/bank (1101-xx-xx level 5) di Chart of Account cabang <?= html_escape((string) $kdcab) ?>.</p></div>
<?php endif; ?>

<form id="form-kb" autocomplete="off">
	<input type="hidden" name="nomor" value="<?= $IS_EDIT ? html_escape($header->nomor) : '' ?>">
	<input type="hidden" name="kdcab" value="<?= html_escape((string) $kdcab) ?>">

	<div class="card acc-section">
		<div class="card-header acc-section-header"><h3 class="card-title acc-section-title"><?= html_escape($cfg['judul']) ?></h3>
			<?php if ($IS_EDIT && $header->batal === '1') : ?><span class="badge text-bg-danger" style="margin-left:8px">BATAL</span><?php endif; ?>
		</div>
		<div class="card-body acc-form">
			<div class="acc-field">
				<label class="form-label col-sm-2">No. <?= $KODE ?></label>
				<div class="col-sm-4" style="padding-top:7px">
					<?php if ($IS_EDIT) : ?><b class="kb-no"><?= html_escape($header->nomor) ?></b>
						<?php if (!empty($header->kd_pembayaran)) : ?><small class="text-muted">(<?= html_escape($header->kd_pembayaran) ?>)</small><?php endif; ?>
					<?php else : ?><span class="badge text-bg-primary">Otomatis System</span><?php endif; ?>
				</div>
				<label class="form-label col-sm-2" for="f-tgl">Tanggal <span class="text-red">*</span></label>
				<div class="col-sm-4">
					<input type="date" name="tanggal" id="f-tgl" class="form-control" value="<?= html_escape($tgl) ?>" min="<?= $d_min ?>" max="<?= $d_max ?>" <?= $DIS ?>>
				</div>
			</div>
			<div class="acc-field">
				<label class="form-label col-sm-2" for="f-bank"><?= html_escape($cfg['bank_label']) ?> <span class="text-red">*</span></label>
				<div class="col-sm-4">
					<select name="bank" id="f-bank" class="form-select" style="width:100%" <?= $DIS ?>>
						<option value="">- Pilih Kas / Bank -</option>
						<?php if ($bank_sel !== '' && !isset($banks[$bank_sel])) : ?>
							<option value="<?= html_escape($bank_sel) ?>" selected><?= html_escape($bank_sel) ?> (tidak ada di COA)</option>
						<?php endif; ?>
						<?php foreach ($banks as $no => $nama) : ?>
							<option value="<?= html_escape($no) ?>" <?= $no === $bank_sel ? 'selected' : '' ?>><?= html_escape($no . '  ' . $nama) ?></option>
						<?php endforeach; ?>
					</select>
				</div>
				<label class="form-label col-sm-2" for="f-metode">Metode Bayar <span class="text-red">*</span></label>
				<div class="col-sm-2">
					<select name="metode" id="f-metode" class="form-select" <?= $DIS ?>>
						<option value="">- Pilih -</option>
						<?php $cur_m = $IS_EDIT ? (string) $header->jenis_reff : ''; ?>
						<?php if ($cur_m !== '' && !in_array($cur_m, $metode, true)) : ?>
							<option value="<?= html_escape($cur_m) ?>" selected><?= html_escape($cur_m) ?></option>
						<?php endif; ?>
						<?php foreach ($metode as $mt) : ?>
							<option value="<?= $mt ?>" <?= $mt === $cur_m ? 'selected' : '' ?>><?= $mt ?></option>
						<?php endforeach; ?>
					</select>
				</div>
				<div class="col-sm-2">
					<input type="text" name="no_reff" id="f-reff" maxlength="<?= (int) $cfg['reff_max'] ?>" class="form-control" placeholder="No. Cek / Giro / Reff" value="<?= $IS_EDIT ? html_escape((string) $header->no_reff) : '' ?>" <?= $DIS ?>>
				</div>
			</div>
			<div class="acc-field">
				<label class="form-label col-sm-2" for="f-pihak"><?= html_escape($cfg['party_label']) ?> <span class="text-red">*</span></label>
				<div class="col-sm-4">
					<input type="text" name="pihak" id="f-pihak" maxlength="350" class="form-control" value="<?= html_escape($pihak) ?>" <?= $DIS ?>>
				</div>
				<label class="form-label col-sm-2" for="f-note">Note</label>
				<div class="col-sm-4">
					<textarea name="note" id="f-note" rows="2" maxlength="350" class="form-control" <?= $DIS ?>><?= $IS_EDIT ? html_escape((string) $header->note) : '' ?></textarea>
				</div>
			</div>
			<?php if ($IS_EDIT && $header->user_id) : ?>
				<div class="acc-field"><label class="form-label col-sm-2">User</label><div class="col-sm-4" style="padding-top:7px"><?= html_escape($header->user_id) ?></div></div>
			<?php endif; ?>
		</div>
	</div>

	<div class="card acc-section">
		<div class="card-header acc-section-header"><h3 class="card-title acc-section-title"><?= html_escape($cfg['detail_title']) ?></h3></div>
		<div class="card-body table-responsive">
			<?php if ($IS_EDIT && !$details) : ?>
				<div class="alert alert-warning" style="padding:8px 12px"><?= $KODE ?> ini belum punya baris jurnal di acc_jurnal.</div>
			<?php endif; ?>
			<table class="table table-bordered table-sm" id="tbl-det">
				<thead>
					<tr class="table-light">
						<th width="35%" class="text-center">No. COA</th>
						<th class="text-center">Keterangan</th>
						<th width="180" class="text-center">Jumlah</th>
						<th width="50"></th>
					</tr>
				</thead>
				<tbody id="list-det"></tbody>
				<tfoot>
					<tr class="acc-tone-secondary">
						<td colspan="2" class="text-end"><b><?= html_escape($cfg['total_label']) ?></b></td>
						<td class="kb-amt"><b id="tot">0</b></td>
						<td></td>
					</tr>
				</tfoot>
			</table>
			<?php if ($CAN_SAVE) : ?>
				<button type="button" class="btn btn-sm btn-primary" id="btn-add-row"><i class="fa fa-plus"></i> Tambah Baris</button>
			<?php endif; ?>
			<?php if ($others) : ?>
				<h5 style="margin-top:15px"><b>Baris <?= $IN ? 'debet' : 'kredit' ?> lain</b></h5>
				<table class="table table-bordered table-sm">
					<?php foreach ($others as $o) : ?>
						<tr><td class="kb-no" width="130"><?= html_escape($o->no_perkiraan) ?></td><td><?= html_escape((string) $o->nama_perkiraan) ?></td>
							<td><?= html_escape((string) $o->keterangan) ?></td><td class="kb-amt" width="150"><?= number_format((float) ($IN ? $o->debet : $o->kredit), 0, ',', '.') ?></td></tr>
					<?php endforeach; ?>
				</table>
			<?php endif; ?>
		</div>
		<div class="card-footer acc-section-footer">
			<?php if ($CAN_SAVE) : ?>
				<button type="submit" class="btn btn-success" id="btn-save"><i class="fa fa-save"></i> Simpan</button>
			<?php endif; ?>
			<a href="<?= $back ?>" class="btn btn-outline-secondary">Kembali</a>
			<?php if ($can_cancel) : ?>
				<button type="button" class="btn btn-danger float-end" id="btn-cancel"><i class="fa fa-ban"></i> Batal <?= $KODE ?></button>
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
	var BACK     = <?= json_encode($back) ?>;
	var ROUTE    = siteurl + <?= json_encode($cfg['route']) ?>;
	var KODE     = <?= json_encode($KODE) ?>;
	var L_BANK   = <?= json_encode($cfg['bank_label']) ?>;
	var L_PIHAK  = <?= json_encode($cfg['party_label']) ?>;

	function esc(s) { return $('<div>').text(s == null ? '' : String(s)).html(); }
	function num(v) { v = String(v || '').replace(/[^\d]/g, ''); return v === '' ? 0 : parseInt(v, 10); }
	function fmt(n) { return Number(n || 0).toLocaleString('id-ID', { maximumFractionDigits: 0 }); }
	function failMsg(xhr) { return (xhr.responseJSON && xhr.responseJSON.message) ? xhr.responseJSON.message : 'Terjadi kesalahan pada server.'; }

	function coaOptions(sel) {
		var h = '<option value="">- Pilih No. COA -</option>';
		if (sel && !COA.hasOwnProperty(sel)) { h += '<option value="' + esc(sel) + '" selected>' + esc(sel) + ' (tidak ada di COA)</option>'; }
		$.each(COA, function (no, nama) { h += '<option value="' + esc(no) + '"' + (no === sel ? ' selected' : '') + '>' + esc(no + '  ' + nama) + '</option>'; });
		return h;
	}

	function addRow(r) {
		if ($('#list-det tr').length >= MAX_ROWS) { swal('Gagal', 'Detail maksimal ' + MAX_ROWS + ' baris.', 'error'); return; }
		var dis = CAN_SAVE ? '' : ' disabled';
		var tr = $('<tr>' +
			'<td><select class="form-control form-select-sm f-no" style="width:100%"' + dis + '>' + coaOptions(r.no) + '</select></td>' +
			'<td><input type="text" class="form-control form-control-sm f-ket" maxlength="350" value="' + esc(r.ket) + '"' + dis + '></td>' +
			'<td><input type="text" class="form-control form-control-sm kb-amt f-jml" inputmode="numeric" value="' + (r.jml ? fmt(r.jml) : '') + '"' + dis + '></td>' +
			'<td class="text-center">' + (CAN_SAVE ? '<button type="button" class="btn btn-danger btn-sm btn-del-row" title="Hapus baris"><i class="fa fa-trash"></i></button>' : '') + '</td></tr>');
		$('#list-det').append(tr);
		if ($.fn.select2) { tr.find('.f-no').select2(); }
		recalc();
	}

	function recalc() {
		var t = 0;
		$('#list-det .f-jml').each(function () { t += num(this.value); });
		$('#tot').text(fmt(t));
		return t;
	}

	$.each(ROWS, function (i, r) { addRow(r); });
	if ($.fn.select2) { $('#f-bank').select2(); }

	$('#btn-add-row').on('click', function () { addRow({ no: '', ket: $('#f-note').val(), jml: 0 }); });
	$('#list-det').on('click', '.btn-del-row', function () {
		if ($('#list-det tr').length <= 1) { swal('Gagal', 'Detail minimal 1 baris.', 'error'); return; }
		$(this).closest('tr').remove();
		recalc();
	});
	$('#list-det').on('input', '.f-jml', recalc);
	$('#list-det').on('blur', '.f-jml', function () { var v = num(this.value); this.value = v ? fmt(v) : ''; recalc(); });
	$('#f-note').on('change', function () {
		var v = this.value;
		$('#list-det .f-ket').each(function () { if (!$.trim(this.value)) { this.value = v; } });
	});

	$('#form-kb').on('submit', function (e) {
		e.preventDefault();
		if (!CAN_SAVE) { return; }
		var msg = null, bank = $('#f-bank').val(), met = $('#f-metode').val();
		if (!$('#f-tgl').val()) { msg = 'Tanggal wajib diisi.'; }
		else if (!bank) { msg = L_BANK + ' belum dipilih.'; }
		else if (!met) { msg = 'Metode bayar belum dipilih.'; }
		else if ((met === 'Cek' || met === 'Giro') && !$.trim($('#f-reff').val())) { msg = 'No. ' + met + ' wajib diisi.'; }
		else if (!$.trim($('#f-pihak').val())) { msg = L_PIHAK + ' wajib diisi.'; }
		var data = $(this).serializeArray();
		$('#list-det tr').each(function (i) {
			var tr = $(this), no = tr.find('.f-no').val() || '', j = num(tr.find('.f-jml').val());
			if (!msg && !no) { msg = 'Baris ' + (i + 1) + ': no. COA belum dipilih.'; }
			if (!msg && no === bank) { msg = 'Baris ' + (i + 1) + ': akun tidak boleh sama dengan ' + L_BANK + '.'; }
			if (!msg && j <= 0) { msg = 'Baris ' + (i + 1) + ': jumlah wajib diisi.'; }
			if (!msg && !$.trim(tr.find('.f-ket').val())) { msg = 'Baris ' + (i + 1) + ': keterangan wajib diisi.'; }
			data.push({ name: 'detail[' + i + '][no_perkiraan]', value: no });
			data.push({ name: 'detail[' + i + '][keterangan]', value: tr.find('.f-ket').val() });
			data.push({ name: 'detail[' + i + '][jumlah]', value: j });
		});
		if (msg) { swal('Gagal', msg, 'error'); return; }

		var btn = $('#btn-save').prop('disabled', true);
		$.post(ROUTE + '/save', $.param(data), null, 'json').done(function (res) {
			if (res.ok) {
				swal({ title: 'Berhasil', text: KODE + ' ' + res.nomor + ' tersimpan (' + fmt(res.total) + ').', type: 'success' }, function () {
					location.href = ROUTE + '?periode=' + encodeURIComponent(res.periode);
				});
			} else {
				swal('Gagal', res.message, 'error');
			}
		}).fail(function (xhr) { swal('Gagal', failMsg(xhr), 'error'); })
			.always(function () { btn.prop('disabled', false); });
	});

	$('#btn-cancel').on('click', function () {
		Swal.fire({
			title: 'Batalkan ' + KODE + ' ' + NOMOR + '?', text: 'Jurnal ' + KODE + ' dihapus dan ' + KODE + ' ditandai batal. Tulis alasan:',
			icon: 'warning', input: 'text', inputPlaceholder: 'Alasan batal', showCancelButton: true, confirmButtonColor: '#d33',
			confirmButtonText: 'Ya, batalkan', cancelButtonText: 'Tidak',
			inputValidator: function (value) { return $.trim(value) ? null : 'Alasan wajib diisi.'; }
		}).then(function (result) {
			var alasan = $.trim(result.value);
			if (!alasan) { return; }
			$.post(ROUTE + '/batal', { nomor: NOMOR, alasan: alasan, kdcab: KDCAB }, null, 'json').done(function (res) {
				swal({ title: res.ok ? 'Berhasil' : 'Gagal', text: res.ok ? KODE + ' ' + res.nomor + ' dibatalkan.' : res.message, type: res.ok ? 'success' : 'error' },
					function () { if (res.ok) { location.href = BACK; } });
			}).fail(function (xhr) { swal('Gagal', failMsg(xhr), 'error'); });
		});
	});
});
</script>
