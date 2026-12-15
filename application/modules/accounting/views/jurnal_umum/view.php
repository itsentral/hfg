<?php
$period = sprintf('%02d-%04d', $header->bulan, $header->tahun);
$date = $header->tgl && $header->tgl !== '0000-00-00' ? date('d-m-Y', strtotime($header->tgl)) : '-';
$formatRupiah = static function ($amount) {
	return number_format((float) $amount, 0, ',', '.');
};
$formatValas = static function ($amount) {
	if ($amount === null) {
		return '-';
	}
	return rtrim(rtrim(number_format((float) $amount, 4, ',', '.'), '0'), ',');
};
?>

<div class="card acc-section">
	<div class="card-header acc-section-header">
		<h3 class="card-title acc-section-title">Detail Jurnal Umum <?= html_escape($header->nomor) ?></h3>
	</div>
	<div class="card-body">
		<dl class="row mb-3">
			<dt class="col-sm-2">Tanggal</dt>
			<dd class="col-sm-4"><?= html_escape($date) ?></dd>
			<dt class="col-sm-2">Periode</dt>
			<dd class="col-sm-4"><?= html_escape($period) ?></dd>
			<dt class="col-sm-2">Koreksi No</dt>
			<dd class="col-sm-4"><?= html_escape((string) $header->koreksi_no ?: '-') ?></dd>
			<dt class="col-sm-2">User</dt>
			<dd class="col-sm-4"><?= html_escape((string) $header->user_id ?: '-') ?></dd>
			<dt class="col-sm-2">Keterangan</dt>
			<dd class="col-sm-10"><?= html_escape((string) $header->keterangan) ?></dd>
		</dl>

		<div class="table-responsive">
			<table class="table table-bordered table-sm align-middle mb-0">
				<thead class="table-light">
					<tr>
						<th scope="col">No. COA</th>
						<th scope="col">Nama COA</th>
						<th scope="col">Keterangan</th>
						<th scope="col">No. Reff</th>
						<th scope="col" class="text-end">Debet</th>
						<th scope="col" class="text-end">Kredit</th>
						<th scope="col" class="text-end text-nowrap">Debit Kurs</th>
						<th scope="col" class="text-end text-nowrap">Kredit Kurs</th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ($details as $row) : ?>
						<tr>
							<td class="font-monospace text-nowrap"><?= html_escape((string) $row->no_perkiraan) ?></td>
							<td><?= html_escape($row->nama_perkiraan ?? '-') ?></td>
							<td><?= html_escape((string) $row->keterangan) ?></td>
							<td><?= html_escape((string) $row->no_reff ?: '-') ?></td>
							<td class="text-end text-nowrap"><?= $formatRupiah($row->debet) ?></td>
							<td class="text-end text-nowrap"><?= $formatRupiah($row->kredit) ?></td>
							<td class="text-end text-nowrap"><?= $formatValas($row->nilai_valas_debet) ?></td>
							<td class="text-end text-nowrap"><?= $formatValas($row->nilai_valas_kredit) ?></td>
						</tr>
					<?php endforeach; ?>
					<?php if (!$details) : ?>
						<tr><td colspan="8" class="text-center text-muted">Jurnal ini belum memiliki detail.</td></tr>
					<?php endif; ?>
				</tbody>
			</table>
		</div>
		<?php if ($details) : ?>
			<div class="d-flex flex-wrap gap-3 justify-content-end mt-3">
				<span>Total Debet <strong><?= $formatRupiah(array_sum(array_column($details, 'debet'))) ?></strong></span>
				<span>Total Kredit <strong><?= $formatRupiah(array_sum(array_column($details, 'kredit'))) ?></strong></span>
			</div>
		<?php endif; ?>
	</div>
	<div class="card-footer acc-section-footer">
		<a href="<?= site_url('accounting/jurnal_umum?periode=' . $period) ?>" class="btn btn-outline-secondary">Kembali</a>
		<?php if ($can_edit) : ?>
			<a href="<?= site_url('accounting/jurnal_umum/edit/' . rawurlencode($header->nomor)) ?>" class="btn btn-primary">Edit</a>
		<?php endif; ?>
	</div>
</div>
