<?php $xls = true; ?>
<html><head><meta charset="utf-8"></head><body>
<table>
	<tr><td colspan="3"><b>NERACA (BALANCE SHEET) LEVEL <?= (int) $level ?></b></td></tr>
	<tr><td colspan="3">Cabang: <?= html_escape((string) $nama_cab) ?></td></tr>
	<tr><td colspan="3">Periode: <?= html_escape($sel['label']) ?> (saldo akhir)</td></tr>
	<tr><td colspan="3">Dicetak: <?= date('d-m-Y H:i') ?></td></tr>
</table>
<?php include __DIR__ . '/_table.php'; ?>
</body></html>
