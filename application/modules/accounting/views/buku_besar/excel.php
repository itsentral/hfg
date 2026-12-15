<?php
$nama_cab = isset($cabang[$kdcab]) ? $cabang[$kdcab]['label'] : $kdcab;
$xls = true;
?>
<html><head><meta charset="utf-8"></head><body>
<table>
	<tr><td colspan="7"><b>LAPORAN LEDGER</b></td></tr>
	<tr><td colspan="7">Cabang: <?= html_escape((string) $nama_cab) ?></td></tr>
	<tr><td colspan="7">Periode: <?= html_escape($sel['label']) ?>, No. COA <?= html_escape($result['from']) ?> s/d <?= html_escape($result['to']) ?></td></tr>
	<tr><td colspan="7">Dicetak: <?= date('d-m-Y H:i') ?></td></tr>
</table>
<?php include __DIR__ . '/_table.php'; ?>
</body></html>
