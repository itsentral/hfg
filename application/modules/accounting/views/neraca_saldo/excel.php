<?php $xls = true; ?>
<html><head><meta charset="utf-8"></head><body>
<table>
	<tr><td colspan="6"><b>NERACA SALDO (TRIAL BALANCE) LEVEL <?= (int) $level ?></b></td></tr>
	<tr><td colspan="6">Cabang: <?= html_escape((string) $nama_cab) ?></td></tr>
	<tr><td colspan="6">Periode: <?= html_escape($sel['label']) ?></td></tr>
	<tr><td colspan="6">Dicetak: <?= date('d-m-Y H:i') ?></td></tr>
</table>
<?php include __DIR__ . '/_table.php'; ?>
</body></html>
