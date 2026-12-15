<?php
/* Tabel neraca saldo, dipakai index.php dan excel.php. $result dari Acc_neraca_saldo_model::build_tb, $xls untuk Excel. */
$xls = !empty($xls);
$nf  = function ($v) use ($xls) {
	return $xls ? number_format((float) $v, 2, '.', '') : number_format((float) $v, 0, ',', '.');
};
$tb_cols = array('saldoawal', 'debet', 'kredit', 'saldoakhir');
$tb_td   = function ($v, $bold = false, $red = true) use ($xls, $nf) {
	$attr = $xls ? 'style="mso-number-format:\'#,##0.00\';text-align:right"' : 'class="ns-num' . ($red && $v < -0.004 ? ' text-red' : '') . '"';
	return '<td ' . $attr . '>' . ($bold ? '<b>' . $nf($v) . '</b>' : $nf($v)) . '</td>';
};
?>
<table class="table table-sm ns-table" <?= $xls ? 'border="1"' : '' ?>>
	<thead>
		<tr>
			<th width="120">No. Perkiraan</th>
			<th>Nama Perkiraan</th>
			<th class="text-end" width="150">Saldo Awal</th>
			<th class="text-end" width="150">Debet</th>
			<th class="text-end" width="150">Kredit</th>
			<th class="text-end" width="150">Saldo Akhir</th>
		</tr>
	</thead>
	<tbody>
		<?php if (!$result['sections']) : ?>
			<tr><td colspan="6" class="text-center text-muted">Tidak ada akun bersaldo atau bermutasi.</td></tr>
		<?php endif; ?>
		<?php foreach ($result['sections'] as $tb_sec) : ?>
			<tr class="ns-sec"><td colspan="6"><b><?= html_escape($tb_sec['nama']) ?></b></td></tr>
			<?php foreach ($tb_sec['groups'] as $tb_g) : ?>
				<?php $tb_self = count($tb_g['items']) === 1 && $tb_g['items'][0]['no'] === $tb_g['no']; ?>
				<?php if (!$tb_self) : ?>
					<tr class="ns-grp"><td colspan="6">&nbsp;&nbsp;<b><?= html_escape($tb_g['nama']) ?></b></td></tr>
				<?php endif; ?>
				<?php foreach ($tb_g['items'] as $tb_it) : ?>
					<tr>
						<td class="ns-no"><?= html_escape($tb_it['no']) ?></td>
						<td><span style="padding-left:<?= $xls ? 0 : max(0, $tb_it['level'] - 2) * 14 ?>px"><?= html_escape($tb_it['nama']) ?></span></td>
						<?php foreach ($tb_cols as $c) : ?><?= $tb_td($tb_it[$c], false, $c === 'saldoawal' || $c === 'saldoakhir') ?><?php endforeach; ?>
					</tr>
				<?php endforeach; ?>
				<tr class="ns-sub">
					<td></td><td>&nbsp;&nbsp;Sub Total <?= html_escape($tb_g['nama']) ?></td>
					<?php foreach ($tb_cols as $c) : ?><?= $tb_td($tb_g['total'][$c], true, $c === 'saldoawal' || $c === 'saldoakhir') ?><?php endforeach; ?>
				</tr>
			<?php endforeach; ?>
			<tr class="ns-tot">
				<td></td><td><b>TOTAL <?= html_escape($tb_sec['nama']) ?></b></td>
				<?php foreach ($tb_cols as $c) : ?><?= $tb_td($tb_sec['total'][$c], true, $c === 'saldoawal' || $c === 'saldoakhir') ?><?php endforeach; ?>
			</tr>
			<tr><td colspan="6">&nbsp;</td></tr>
		<?php endforeach; ?>
	</tbody>
	<tfoot>
		<tr class="ns-tot">
			<td></td>
			<td><b>KONTROL (saldo bertanda, debit positif)</b></td>
			<?php foreach ($tb_cols as $c) : ?><?= $tb_td($result['control'][$c], true, false) ?><?php endforeach; ?>
		</tr>
		<tr>
			<td></td>
			<td>Status</td>
			<td class="<?= $xls ? '' : 'text-end ' . ($result['balance_awal'] ? 'text-green' : 'text-red') ?>"><?= $result['balance_awal'] ? 'Seimbang' : 'Tidak seimbang' ?></td>
			<td colspan="2" class="<?= $xls ? '' : 'text-center ' . ($result['balance_mutasi'] ? 'text-green' : 'text-red') ?>"><?= $result['balance_mutasi'] ? 'Debet = Kredit' : 'Selisih ' . $nf($result['control']['debet'] - $result['control']['kredit']) ?></td>
			<td class="<?= $xls ? '' : 'text-end ' . ($result['balance_akhir'] ? 'text-green' : 'text-red') ?>"><?= $result['balance_akhir'] ? 'Seimbang' : 'Tidak seimbang' ?></td>
		</tr>
	</tfoot>
</table>
