<?php $xls = true; $lr_span_x = 2 + count($result['cols']); ?>
<html><head><meta charset="utf-8"></head><body>
<table>
	<tr><td colspan="<?= $lr_span_x ?>"><b>INCOME STATEMENT (LABA RUGI) LEVEL <?= (int) $level ?></b></td></tr>
	<tr><td colspan="<?= $lr_span_x ?>">Cabang: <?= html_escape((string) $nama_cab) ?></td></tr>
	<tr><td colspan="<?= $lr_span_x ?>">Periode: <?= html_escape($sel['label']) ?></td></tr>
	<tr><td colspan="<?= $lr_span_x ?>">Dicetak: <?= date('d-m-Y H:i') ?></td></tr>
</table>
<?php include __DIR__ . '/_table.php'; ?>
</body></html>
