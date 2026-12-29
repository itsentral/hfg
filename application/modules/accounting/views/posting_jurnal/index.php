<?php
$HAS_CABANG    = ($kdcab !== null);
$ENABLE_MANAGE = $HAS_CABANG && $active && has_permission('Accounting.Manage');
$posted        = $periode_row && $periode_row->stspost === '1';
?>
<style>
	.pj-num { font-family: Consolas, monospace; text-align: right; white-space: nowrap; }
	.pj-no { font-family: Consolas, monospace; }
	#pj-result .acc-section { margin-bottom: 12px; }
	#pj-result table { margin-bottom: 0; }
	.pj-scroll { max-height: 360px; overflow-y: auto; }
</style>

<?php if ($bad_kdcab !== null) : ?>
	<div class="alert alert-warning">Cabang <b><?= html_escape($bad_kdcab) ?></b> tidak dikenal. Menampilkan cabang <?= html_escape((string) $kdcab) ?>.</div>
<?php endif; ?>
<?php if (!$HAS_CABANG) : ?>
	<div class="alert alert-danger"><h4>Data cabang kosong</h4><p>Isi tabel <code>acc_dk_cabang</code> atau <code>acc_pastibisa_tb_cabang</code>.</p></div>
<?php elseif (!$active) : ?>
	<div class="alert alert-danger"><h4>Tidak ada periode aktif</h4><p>Pilih periode di <a href="<?= site_url('accounting/periode') ?>">Periode Akuntansi</a>.</p></div>
<?php endif; ?>

<div class="card acc-section">
	<div class="card-header acc-section-header">
		<h3 class="card-title acc-section-title">Posting Jurnal</h3>
		<?php if ($cabang_list) : ?>
			<form method="get" action="<?= site_url('accounting/posting_jurnal') ?>" style="display:inline-block; margin-left:10px;">
				<select name="kdcab" class="form-control form-select-sm" style="display:inline-block; width:auto;" onchange="this.form.submit()" title="Cabang">
					<?php foreach ($cabang_list as $c) : ?>
						<option value="<?= html_escape($c['kdcab']) ?>" <?= $c['kdcab'] === $kdcab ? 'selected' : '' ?>><?= html_escape($c['label']) ?></option>
					<?php endforeach; ?>
				</select>
			</form>
		<?php endif; ?>
	</div>
	<div class="card-body">
		<div class="row">
			<div class="col-sm-6">
				<table class="table table-sm" style="margin-bottom:0">
					<tr><th width="160">Cabang</th><td><?= html_escape((string) $kdcab) ?></td></tr>
					<tr><th>Periode aktif</th><td><b><?= $active ? html_escape($active['label']) : '-' ?></b></td></tr>
					<tr><th>Status</th><td>
						<?php if ($posted) : ?><span class="badge text-bg-success">Sudah diposting</span>
						<?php else : ?><span class="badge text-bg-secondary">Belum diposting</span><?php endif; ?>
						<?php if ($periode_row && $periode_row->stslock === '1') : ?> <span class="badge text-bg-danger">Dikunci</span>
							<a href="<?= site_url('accounting/buka_periode') ?>" class="small" style="margin-left:6px"><i class="fa fa-unlock"></i> Buka periode</a><?php endif; ?>
					</td></tr>
				</table>
			</div>
			<div class="col-sm-6">
				<ol class="text-muted small" style="padding-left:18px">
					<li>Cek jurnal periode aktif: balance per transaksi dan semua akun ada di COA periode.</li>
					<li>Proses Posting mengisi debet/kredit akun beserta semua akun induknya.</li>
					<li>Saldo akhir dibawa ke saldo awal periode berikutnya. Posting Desember menutup akun laba rugi ke <?= Acc_posting_model::LABA_DITAHAN ?>.</li>
				</ol>
			</div>
		</div>
	</div>
	<?php if ($active && $HAS_CABANG) : ?>
		<div class="card-footer acc-section-footer">
			<button type="button" class="btn btn-outline-secondary" id="btn-check"><i class="fa fa-search"></i> Cek Jurnal</button>
			<?php if ($ENABLE_MANAGE) : ?>
				<button type="button" class="btn btn-success" id="btn-post" disabled><i class="fa fa-check"></i> Proses Posting</button>
				<?php if ($posted) : ?>
					<button type="button" class="btn btn-danger float-end" id="btn-unpost"><i class="fa fa-undo"></i> Unposting</button>
				<?php endif; ?>
			<?php endif; ?>
		</div>
	<?php endif; ?>
</div>

<div id="pj-result"></div>

<script>
$(function () {
	var KDCAB   = <?= json_encode((string) $kdcab) ?>;
	var PERIODE = <?= json_encode($active ? $active['label'] : '') ?>;
	var URL = {
		check: siteurl + 'accounting/posting_jurnal/check',
		post:  siteurl + 'accounting/posting_jurnal/proses',
		unpost: siteurl + 'accounting/posting_jurnal/unposting'
	};

	function esc(s) { return $('<div>').text(s == null ? '' : String(s)).html(); }
	function fmt(n) {
		n = Number(n || 0);
		return n.toLocaleString('id-ID', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
	}
	function failMsg(xhr) {
		return (xhr.responseJSON && xhr.responseJSON.message) ? xhr.responseJSON.message : 'Terjadi kesalahan pada server.';
	}
	function box(type, title, body) {
		return '<div class="card acc-section border-' + type + '"><div class="card-header acc-section-header"><h3 class="card-title acc-section-title">' + title + '</h3></div>' +
			'<div class="card-body">' + body + '</div></div>';
	}
	function table(head, rows) {
		return '<div class="pj-scroll"><table class="table table-bordered table-sm table-hover"><thead><tr>' + head + '</tr></thead><tbody>' +
			(rows || '<tr><td colspan="9" class="text-center text-muted">Tidak ada data</td></tr>') + '</tbody></table></div>';
	}

	function render(r) {
		var s = r.summary, html = '';
		html += '<div class="row">' +
			info('aqua', 'fa-list', 'Transaksi / Baris', s.transaksi + ' / ' + s.baris) +
			info('blue', 'fa-plus', 'Total Debet', fmt(s.debet)) +
			info('yellow', 'fa-minus', 'Total Kredit', fmt(s.kredit)) +
			info(s.laba >= 0 ? 'green' : 'red', 'fa-line-chart', (s.laba >= 0 ? 'Laba' : 'Rugi') + ' periode', fmt(Math.abs(s.laba))) +
			'</div>';

		if (r.errors.length) {
			html += '<div class="alert alert-danger"><h4>Posting belum bisa diproses</h4><ul>' +
				$.map(r.errors, function (e) { return '<li>' + esc(e) + '</li>'; }).join('') + '</ul></div>';
		} else {
			html += '<div class="alert alert-success"><h4>Siap diposting</h4><p>Periode ' + esc(r.periode) +
				'. Saldo akhir dibawa ke ' + esc(r.next.label) + (r.next.coa_ada ? '' : ' (akun periode itu akan dibuat)') + '.</p></div>';
		}
		if (r.warnings.length) {
			html += '<div class="alert alert-warning"><ul style="margin:0">' +
				$.map(r.warnings, function (e) { return '<li>' + esc(e) + '</li>'; }).join('') + '</ul></div>';
		}
		if (r.unbalanced.length) {
			html += box('danger', 'Transaksi Tidak Balance', table(
				'<th>Tipe</th><th>No. Jurnal / Reff</th><th>Tanggal</th><th class="text-end">Debet</th><th class="text-end">Kredit</th><th class="text-end">Selisih</th>',
				$.map(r.unbalanced, function (g) {
					return '<tr><td>' + esc(g.tipe) + '</td><td class="pj-no">' + esc(g.ref || '(kosong)') + '</td><td>' + esc(g.tanggal) +
						'</td><td class="pj-num">' + fmt(g.debet) + '</td><td class="pj-num">' + fmt(g.kredit) +
						'</td><td class="pj-num text-red">' + fmt(g.debet - g.kredit) + '</td></tr>';
				}).join('')));
		}
		if (r.missing.length) {
			html += box('danger', 'No. Perkiraan Tidak Ada di COA ' + esc(r.periode), table(
				'<th>No. Perkiraan</th><th>Contoh transaksi (tipe|reff)</th>',
				$.map(r.missing, function (m) {
					return '<tr><td class="pj-no">' + esc(m.no_perkiraan || '(kosong)') + '</td><td class="pj-no">' + esc(m.transaksi.join(', ')) + '</td></tr>';
				}).join('')));
		}
		if (r.parents.length) {
			html += box('danger', 'Jurnal ke Akun Induk', table('<th>No. Perkiraan</th><th>Nama</th>',
				$.map(r.parents, function (p) { return '<tr><td class="pj-no">' + esc(p.no_perkiraan) + '</td><td>' + esc(p.nama) + '</td></tr>'; }).join('')));
		}
		html += box('default', 'Mutasi per Akun', table(
			'<th>No. Perkiraan</th><th>Nama</th><th class="text-end">Debet</th><th class="text-end">Kredit</th>',
			$.map(r.accounts, function (a) {
				return '<tr><td class="pj-no">' + esc(a.no_perkiraan) + '</td><td>' + (a.nama === null ? '<span class="text-red">tidak ada di COA</span>' : esc(a.nama)) +
					'</td><td class="pj-num">' + fmt(a.debet) + '</td><td class="pj-num">' + fmt(a.kredit) + '</td></tr>';
			}).join('')));
		$('#pj-result').html(html);
		$('#btn-post').prop('disabled', !r.ok);
	}

	function info(color, icon, label, value) {
		return '<div class="col-md-3 col-sm-6"><div class="card acc-summary"><span class="acc-summary-icon acc-tone-' + color + '"><i class="fa ' + icon + '"></i></span>' +
			'<div class="acc-summary-content"><span class="acc-summary-text">' + label + '</span><span class="acc-summary-number" style="font-size:18px">' + esc(value) + '</span></div></div></div>';
	}

	function runCheck() {
		$('#btn-post').prop('disabled', true);
		$('#pj-result').html('<div class="text-center text-muted" style="padding:20px"><i class="fa fa-spinner fa-spin"></i> Memeriksa jurnal...</div>');
		$.getJSON(URL.check, { kdcab: KDCAB }).done(render).fail(function (xhr) {
			$('#pj-result').html('<div class="alert alert-danger">' + esc(failMsg(xhr)) + '</div>');
		});
	}

	$('#btn-check').on('click', runCheck);
	if (PERIODE) { runCheck(); }

	$('#btn-post').on('click', function () {
		swal({
			title: 'Posting periode ' + PERIODE + '?',
			text: 'Debet/kredit akun periode ini dihitung ulang dari jurnal, lalu saldo akhir dibawa ke saldo awal periode berikutnya.',
			type: 'warning', showCancelButton: true, confirmButtonText: 'Ya, posting', cancelButtonText: 'Batal',
			closeOnConfirm: false, showLoaderOnConfirm: true
		}, function (isConfirm) {
			if (!isConfirm) { return; }
			$.post(URL.post, { kdcab: KDCAB, periode: PERIODE }, null, 'json').done(function (res) {
				if (res.ok) {
					var msg = 'Periode ' + res.periode + ' diposting. Saldo dibawa ke ' + res.next + '.';
					if (res.next_dibuat > 0) { msg += ' ' + res.next_dibuat + ' akun periode ' + res.next + ' dibuat.'; }
					if (res.tutup_buku) { msg += ' Tutup buku: laba rugi ditutup ke ' + <?= json_encode(Acc_posting_model::LABA_DITAHAN) ?> + '.'; }
					swal({ title: 'Berhasil', text: msg, type: 'success' }, function () { location.reload(); });
				} else {
					swal('Gagal', res.message, 'error');
					if (res.check) { render(res.check); }
				}
			}).fail(function (xhr) { swal('Gagal', failMsg(xhr), 'error'); });
		});
	});

	$('#btn-unpost').on('click', function () {
		swal({
			title: 'Unposting periode ' + PERIODE + '?',
			text: 'Debet/kredit semua akun periode ini dikosongkan. Saldo awal periode berikutnya tidak diubah.',
			type: 'warning', showCancelButton: true, confirmButtonColor: '#d33', confirmButtonText: 'Ya, unposting', cancelButtonText: 'Batal', closeOnConfirm: false
		}, function (isConfirm) {
			if (!isConfirm) { return; }
			$.post(URL.unpost, { kdcab: KDCAB, periode: PERIODE }, null, 'json').done(function (res) {
				swal({ title: res.ok ? 'Berhasil' : 'Gagal', text: res.ok ? 'Unposting periode ' + res.periode + ' selesai.' : res.message, type: res.ok ? 'success' : 'error' },
					function () { if (res.ok) { location.reload(); } });
			}).fail(function (xhr) { swal('Gagal', failMsg(xhr), 'error'); });
		});
	});
});
</script>
