<?php
$ENABLE_ADD    = has_permission('Accounting.Add');
$ENABLE_MANAGE = has_permission('Accounting.Manage');
?>

<div class="card acc-section">
	<div class="card-header acc-section-header">
		<h3 class="card-title acc-section-title">Master Jurnal</h3>
		<div class="acc-section-actions float-end">
			<?php if ($ENABLE_ADD) : ?>
				<a href="<?= site_url('accounting/master_jurnal/add') ?>" class="btn btn-success btn-sm"><i class="fa fa-plus"></i> Tambah</a>
			<?php endif; ?>
		</div>
	</div>
	<div class="card-body table-responsive">
		<table id="tbl-mj" class="table table-bordered table-hover table-sm" style="width:100%">
			<thead>
				<tr>
					<th width="40">No</th>
					<th width="110">Kode</th>
					<th>Nama Jurnal</th>
					<th>Keterangan</th>
					<th width="50" class="text-center">Tipe</th>
					<th>Jenis Transaksi</th>
					<th width="60" class="text-center">Baris</th>
					<th width="60" class="text-center">Aksi</th>
				</tr>
			</thead>
			<tbody>
				<?php $no = 0;
				foreach ($results as $r) : $no++;
					$jn = (string) $r->jenis_transaksi; ?>
					<tr>
						<td class="text-center"><?= $no ?></td>
						<td><?= html_escape($r->kode_master_jurnal) ?></td>
						<td><?= html_escape((string) $r->nama_jurnal) ?></td>
						<td><?= html_escape((string) $r->keterangan_header) ?></td>
						<td class="text-center"><?= html_escape($r->tipe) ?></td>
						<td><?= html_escape(isset($jenis[$jn]) ? $jenis[$jn] : $jn) ?></td>
						<td class="text-center"><?= (int) $r->jml_detail ?></td>
						<td class="text-center">
							<a href="<?= site_url('accounting/master_jurnal/edit/' . rawurlencode($r->kode_master_jurnal)) ?>"
								class="btn btn-sm <?= $ENABLE_MANAGE ? 'btn-primary' : 'btn-info' ?>" title="<?= $ENABLE_MANAGE ? 'Edit' : 'Lihat' ?>">
								<i class="fa <?= $ENABLE_MANAGE ? 'fa-edit' : 'fa-search' ?>"></i></a>
						</td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
	</div>
</div>

<script>
$(function () {
	$('#tbl-mj').DataTable({
		pageLength: 25,
		language: {
			search: 'Cari:', lengthMenu: 'Tampil _MENU_', info: '_START_-_END_ dari _TOTAL_ jurnal',
			infoEmpty: 'Tidak ada data', infoFiltered: '(disaring dari _MAX_)', zeroRecords: 'Data tidak ditemukan',
			paginate: { previous: '&laquo;', next: '&raquo;' }
		}
	});
});
</script>
