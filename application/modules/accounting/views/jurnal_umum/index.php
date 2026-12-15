<?php
$ENABLE_ADD = ($kdcab !== null) && $active && has_permission('Accounting.Add');
$tot_d = 0;
$n_unbal = 0;
foreach ($results as $r) {
	$tot_d += $r->debet;
	if (!$r->balance) {
		$n_unbal++;
	}
}
?>
<style>
	.ju-num { font-family: Consolas, monospace; text-align: right; white-space: nowrap; }
	.ju-no { font-family: Consolas, monospace; white-space: nowrap; }
</style>

<div class="card acc-section">
	<div class="card-header acc-section-header">
		<h3 class="card-title acc-section-title">Jurnal Umum</h3>
		<?php if ($periods) : ?>
			<form method="get" action="<?= site_url('accounting/jurnal_umum') ?>" style="display:inline-block; margin-left:10px;">
				<select name="periode" class="form-control form-select-sm" style="display:inline-block; width:auto;" onchange="this.form.submit()" title="Periode">
					<?php foreach ($periods as $p) : ?>
						<option value="<?= $p['label'] ?>" <?= $sel && $p['label'] === $sel['label'] ? 'selected' : '' ?>>
							<?= $p['label'] ?><?= $active && $active['label'] === $p['label'] ? ' (aktif)' : '' ?>
						</option>
					<?php endforeach; ?>
				</select>
			</form>
		<?php endif; ?>
		<div class="acc-section-actions float-end">
			<?php if ($ENABLE_ADD) : ?>
				<a href="<?= site_url('accounting/jurnal_umum/add') ?>" class="btn btn-success btn-sm"><i class="fa fa-plus"></i> Input JV</a>
			<?php endif; ?>
		</div>
	</div>
	<div class="card-body">
		<?php if ($sel && $block !== null) : ?>
			<div class="alert alert-info" style="padding:8px 12px">Periode <?= html_escape($sel['label']) ?>: <?= html_escape($block) ?> Jurnal hanya bisa dilihat.</div>
		<?php endif; ?>
		<?php if ($n_unbal > 0) : ?>
			<div class="alert alert-warning" style="padding:8px 12px"><?= $n_unbal ?> jurnal tidak balance atau tanpa detail. Perbaiki sebelum posting.</div>
		<?php endif; ?>
		<div class="table-responsive">
			<table id="tbl-ju" class="table table-bordered table-hover table-sm" style="width:100%">
				<thead>
					<tr>
						<th width="140">Nomor</th>
						<th width="90">Tanggal</th>
						<th width="100">Koreksi No</th>
						<th>Keterangan</th>
						<th width="130" class="text-end">Jumlah</th>
						<th width="50" class="text-center">Baris</th>
						<th width="80" class="text-center">Status</th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ($results as $r) : ?>
						<tr>
							<td class="ju-no"><a href="<?= site_url('accounting/jurnal_umum/view/' . rawurlencode($r->nomor)) ?>"><?= html_escape($r->nomor) ?></a></td>
							<td data-order="<?= html_escape($r->tgl) ?>"><?= $r->tgl && $r->tgl !== '0000-00-00' ? date('d-m-Y', strtotime($r->tgl)) : '-' ?></td>
							<td><?= html_escape((string) $r->koreksi_no) ?></td>
							<td><?= html_escape((string) $r->keterangan) ?></td>
							<td class="ju-num" data-order="<?= (float) $r->debet ?>"><?= number_format((float) $r->debet, 0, ',', '.') ?></td>
							<td class="text-center"><?= (int) $r->baris ?></td>
							<td class="text-center">
								<?php if ($r->balance) : ?><span class="badge text-bg-success">Balance</span>
								<?php else : ?><span class="badge text-bg-danger" title="Debet <?= number_format($r->debet, 0, ',', '.') ?> / Kredit <?= number_format($r->kredit, 0, ',', '.') ?>">Tidak balance</span><?php endif; ?>
							</td>
						</tr>
					<?php endforeach; ?>
				</tbody>
				<tfoot>
					<tr><th colspan="4" class="text-end">Total <?= count($results) ?> jurnal</th><th class="ju-num"><?= number_format($tot_d, 0, ',', '.') ?></th><th colspan="2"></th></tr>
				</tfoot>
			</table>
		</div>
	</div>
</div>

<script>
$(function () {
	$('#tbl-ju').DataTable({
		order: [[0, 'desc']],
		pageLength: 25,
		language: {
			search: 'Cari:', lengthMenu: 'Tampil _MENU_', info: '_START_-_END_ dari _TOTAL_ jurnal',
			infoEmpty: 'Tidak ada data', infoFiltered: '(disaring dari _MAX_)', zeroRecords: 'Data tidak ditemukan',
			paginate: { previous: '&laquo;', next: '&raquo;' }
		}
	});
});
</script>
