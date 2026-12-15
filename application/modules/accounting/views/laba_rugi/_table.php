<?php
/* Tabel laba rugi, dipakai index.php dan excel.php. $result dari Acc_laba_rugi_model::build_lr, $xls untuk Excel. */
$xls   = !empty($xls);
$lr_nf = function ($v) use ($xls) {
	$v = abs((float) $v) < 0.005 ? 0.0 : (float) $v;
	if ($xls) {
		return number_format($v, 2, '.', '');
	}
	$s = number_format(abs((float) $v), 0, ',', '.');
	return (float) $v < -0.004 ? '(' . $s . ')' : $s;
};
$lr_td = function ($v, $bold, $na) use ($xls, $lr_nf) {
	if ($na) {
		return '<td class="lr-num text-muted">-</td>';
	}
	$attr = $xls ? 'style="mso-number-format:\'#,##0.00;(#,##0.00)\';text-align:right"' : 'class="lr-num' . ((float) $v < -0.004 ? ' text-red' : '') . '"';
	return '<td ' . $attr . '>' . ($bold ? '<b>' . $lr_nf($v) . '</b>' : $lr_nf($v)) . '</td>';
};
$lr_cols = $result['cols'];
$lr_span = 2 + count($lr_cols);
?>
<table class="table table-sm lr-table" <?= $xls ? 'border="1"' : '' ?>>
	<thead>
		<tr>
			<th width="110">No. Perkiraan</th>
			<th>Nama Perkiraan</th>
			<?php foreach ($lr_cols as $lr_c) : ?>
				<th class="text-end" width="140"><?= html_escape($lr_c['label']) ?><br><small><?= html_escape($lr_c['sub']) ?><?= $lr_c['ada'] ? '' : ' (tidak ada data)' ?></small></th>
			<?php endforeach; ?>
		</tr>
	</thead>
	<tbody>
		<?php foreach ($result['rows'] as $lr_r) : ?>
			<?php if ($lr_r['type'] === 'head') : ?>
				<tr class="lr-head"><td colspan="<?= $lr_span ?>"><b><?= html_escape($lr_r['nama']) ?></b></td></tr>
			<?php elseif ($lr_r['type'] === 'ghead') : ?>
				<tr class="lr-ghead"><td class="lr-no"><?= html_escape($lr_r['no']) ?></td><td colspan="<?= $lr_span - 1 ?>"><b><?= html_escape($lr_r['nama']) ?></b></td></tr>
			<?php elseif ($lr_r['type'] === 'item') : ?>
				<tr>
					<td class="lr-no"><?= html_escape($lr_r['no']) ?></td>
					<td><span style="padding-left:<?= $xls ? 0 : max(0, $lr_r['level'] - 3) * 14 + 10 ?>px"><?= html_escape($lr_r['nama']) ?></span></td>
					<?php foreach ($lr_cols as $lr_c) : ?><?= $lr_td($lr_r['v'][$lr_c['key']], false, !$lr_c['ada']) ?><?php endforeach; ?>
				</tr>
			<?php else : ?>
				<tr class="<?= $lr_r['type'] === 'sum' ? (!empty($lr_r['final']) ? 'lr-final' : 'lr-sum') : 'lr-sub' ?>">
					<td></td>
					<td class="text-end"><b><?= html_escape($lr_r['nama']) ?></b></td>
					<?php foreach ($lr_cols as $lr_c) : ?><?= $lr_td($lr_r['v'][$lr_c['key']], $lr_r['type'] === 'sum' || !empty($lr_r['strong']), !$lr_c['ada']) ?><?php endforeach; ?>
				</tr>
				<?php if ($lr_r['type'] === 'sum') : ?><tr><td colspan="<?= $lr_span ?>">&nbsp;</td></tr><?php endif; ?>
			<?php endif; ?>
		<?php endforeach; ?>
	</tbody>
</table>
