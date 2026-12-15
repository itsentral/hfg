<?php
/* Tabel neraca, dipakai index.php dan excel.php. $result dari Acc_neraca_model::build, $xls untuk Excel. */
$xls = !empty($xls);
$nf  = function ($v) use ($xls) {
	return $xls ? number_format((float) $v, 2, '.', '') : number_format((float) $v, 0, ',', '.');
};
$num  = $xls ? 'style="mso-number-format:\'#,##0.00\';text-align:right"' : 'class="nr-num"';
$side = array(
	'AKTIVA' => array('1'),
	'KEWAJIBAN DAN EKUITAS' => array('2', '3'),
);
?>
<table class="table table-sm nr-table" <?= $xls ? 'border="1"' : '' ?>>
	<?php foreach ($side as $side_title => $digits) : ?>
		<tr class="nr-side"><td colspan="3"><b><?= $side_title ?></b></td></tr>
		<?php foreach ($digits as $d) : $sec = $result['sections'][$d]; ?>
			<?php if ($d !== '1') : ?><tr class="nr-sec"><td colspan="3"><b><?= html_escape($sec['title']) ?></b></td></tr><?php endif; ?>
			<?php foreach ($sec['groups'] as $g) : ?>
				<tr class="nr-grp"><td colspan="3">&nbsp;&nbsp;<b><?= html_escape($g['nama']) ?></b></td></tr>
				<?php foreach ($g['items'] as $it) : ?>
					<tr>
						<td class="nr-no" width="120"><?= html_escape($it['no']) ?></td>
						<td><span style="padding-left:<?= $xls ? 0 : max(0, $it['level'] - 2) * 14 ?>px"><?= html_escape($it['nama']) ?></span></td>
						<td <?= $xls ? $num : 'class="nr-num' . ($it['amount'] < 0 ? ' text-red' : '') . '"' ?> width="170"><?= $nf($it['amount']) ?></td>
					</tr>
				<?php endforeach; ?>
				<tr class="nr-sub"><td></td><td>&nbsp;&nbsp;Sub Total <?= html_escape($g['nama']) ?></td><td <?= $num ?>><b><?= $nf($g['total']) ?></b></td></tr>
			<?php endforeach; ?>
			<?php if ($d === '3') : $lb_sep = $result['laba_no'] === null ? $result['laba_berjalan'] : 0; ?>
				<?php if ($result['laba_no'] === null) : ?>
					<tr>
						<td class="nr-no"></td>
						<td><i>Laba (Rugi) Tahun Berjalan</i></td>
						<td <?= $xls ? $num : 'class="nr-num' . ($result['laba_berjalan'] < 0 ? ' text-red' : '') . '"' ?>><?= $nf($result['laba_berjalan']) ?></td>
					</tr>
				<?php endif; ?>
				<tr class="nr-sub"><td></td><td><b>Total EKUITAS</b></td><td <?= $num ?>><b><?= $nf($sec['total'] + $lb_sep) ?></b></td></tr>
			<?php elseif ($d === '2') : ?>
				<tr class="nr-sub"><td></td><td><b>Total KEWAJIBAN</b></td><td <?= $num ?>><b><?= $nf($sec['total']) ?></b></td></tr>
			<?php endif; ?>
		<?php endforeach; ?>
		<tr class="nr-tot">
			<td></td>
			<td><b>TOTAL <?= $side_title ?></b></td>
			<td <?= $num ?>><b><?= $nf($digits === array('1') ? $result['total_aktiva'] : $result['total_pasiva']) ?></b></td>
		</tr>
		<tr><td colspan="3">&nbsp;</td></tr>
	<?php endforeach; ?>
	<tr class="nr-tot">
		<td></td>
		<td><b>SELISIH (AKTIVA - KEWAJIBAN DAN EKUITAS)</b></td>
		<td <?= $xls ? $num : 'class="nr-num ' . (abs($result['selisih']) < 0.005 ? 'text-green' : 'text-red') . '"' ?>><b><?= $nf($result['selisih']) ?></b></td>
	</tr>
</table>
