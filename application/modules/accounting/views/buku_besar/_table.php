<?php
/* Tabel ledger, dipakai index.php dan excel.php. $result dari Acc_ledger_model::build. $xls = TRUE untuk Excel. */
$xls = !empty($xls);
$f   = function ($v) use ($xls) {
	return $xls ? number_format((float) $v, 2, '.', '') : number_format((float) $v, 0, ',', '.');
};
$num = $xls ? 'style="mso-number-format:\'#,##0.00\';text-align:right"' : 'class="lg-num"';
?>
<table class="table table-bordered table-sm lg-table" <?= $xls ? 'border="1"' : '' ?>>
	<thead>
		<tr class="<?= $xls ? '' : 'table-light' ?>">
			<th>Tanggal</th>
			<th>Nomor Bukti</th>
			<th>Tipe</th>
			<th>Keterangan</th>
			<th class="text-end">Debet</th>
			<th class="text-end">Kredit</th>
			<th class="text-end">Saldo</th>
		</tr>
	</thead>
	<tbody>
		<?php if (!$result['accounts']) : ?>
			<tr><td colspan="7" class="text-center text-muted">Tidak ada akun dengan saldo atau mutasi di rentang ini.</td></tr>
		<?php endif; ?>
		<?php foreach ($result['accounts'] as $lg_acc) : $a = $lg_acc; ?>
			<tr class="lg-acc">
				<td colspan="6"><b><?= html_escape($a['no']) ?></b> &nbsp; <b><?= html_escape($a['nama']) ?></b>
					<?php if (!$xls && in_array($a['no'], $result['posting_selisih'], true)) : ?>
						<span class="badge text-bg-warning" title="Mutasi jurnal berbeda dengan debet/kredit hasil posting">belum diposting ulang</span>
					<?php endif; ?>
				</td>
				<td <?= $num ?>></td>
			</tr>
			<tr>
				<td colspan="4" class="text-end"><i>Saldo Awal</i></td>
				<td <?= $num ?>></td><td <?= $num ?>></td>
				<td <?= $num ?>><?= $f($a['saldo_awal']) ?></td>
			</tr>
			<?php foreach ($a['rows'] as $lg_row) : ?>
				<tr>
					<td style="white-space:nowrap"><?= $lg_row['tanggal'] ? date('d-m-Y', strtotime($lg_row['tanggal'])) : '' ?></td>
					<td class="lg-no"><?= html_escape((string) $lg_row['nomor']) ?></td>
					<td><?= html_escape((string) $lg_row['tipe']) ?></td>
					<td><?= html_escape((string) $lg_row['keterangan']) ?></td>
					<td <?= $num ?>><?= $lg_row['debet'] ? $f($lg_row['debet']) : '' ?></td>
					<td <?= $num ?>><?= $lg_row['kredit'] ? $f($lg_row['kredit']) : '' ?></td>
					<td <?= $xls ? $num : 'class="lg-num' . ($lg_row['saldo'] < 0 ? ' text-red' : '') . '"' ?>><?= $f($lg_row['saldo']) ?></td>
				</tr>
			<?php endforeach; ?>
			<tr class="lg-end">
				<td colspan="4" class="text-end"><b>Saldo Akhir</b></td>
				<td <?= $num ?>><b><?= $f($a['debet']) ?></b></td>
				<td <?= $num ?>><b><?= $f($a['kredit']) ?></b></td>
				<td <?= $num ?>><b><?= $f($a['saldo_akhir']) ?></b></td>
			</tr>
		<?php endforeach; ?>
	</tbody>
	<?php if ($result['accounts']) : ?>
		<tfoot>
			<tr class="<?= $xls ? '' : 'acc-tone-secondary' ?>">
				<td colspan="4" class="text-end"><b>Total mutasi <?= count($result['accounts']) ?> akun</b></td>
				<td <?= $num ?>><b><?= $f($result['total']['debet']) ?></b></td>
				<td <?= $num ?>><b><?= $f($result['total']['kredit']) ?></b></td>
				<td></td>
			</tr>
		</tfoot>
	<?php endif; ?>
</table>
