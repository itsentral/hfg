<?php
// Standalone regression test for packing-list material matching.
if (PHP_SAPI !== 'cli') exit;
define('BASEPATH', __DIR__);
class BF_Model {}
class Admin_Controller {}
require dirname(__DIR__) . '/models/New_ros_model.php';
require dirname(__DIR__) . '/controllers/New_ros.php';

$model = (new ReflectionClass(New_ros_model::class))->newInstanceWithoutConstructor();
$materials = [
    ['id_po_detail' => 591, 'nm_barang' => 'SLITTED COIL GL 0.47 X 150 X C', 'nm_alias' => 'SLITTED COIL GL 0.50 X 149.8 X C'],
    ['id_po_detail' => 594, 'nm_barang' => 'SLITTED COIL GL 0.50 X 150 X C ', 'nm_alias' => 'SLITTED COIL GL 0.50 X 149.8 X C '],
];
$alias = $materials[0]['nm_alias'];
function checkMatch($actual, $expected, $message)
{
    if ($actual !== $expected) throw new RuntimeException($message);
}
checkMatch($model->match_packing_material($materials, '', 'slitted coil gl 0.50 x 150 x c', $alias)['id_po_detail'], 594, 'Original Name selects the second material despite the shared alias.');
checkMatch($model->match_packing_material($materials, '', $materials[0]['nm_barang'], $alias)['id_po_detail'], 591, 'Original Name selects the first material.');
checkMatch($model->match_packing_material($materials, '', '', $alias), null, 'Ambiguous alias blocked.');
checkMatch($model->match_packing_material($materials, '594', '', $alias)['id_po_detail'], 594, 'Explicit PO detail selects a unique material.');
checkMatch($model->match_packing_material($materials, '999', $materials[0]['nm_barang'], $alias), null, 'Invalid explicit PO detail blocked.');
checkMatch($model->match_packing_material([$materials[0]], '', '', $alias)['id_po_detail'], 591, 'Unique alias from old template supported.');
$duplicate = $materials[0];
$duplicate['id_po_detail'] = 999;
checkMatch($model->match_packing_material([$materials[0], $duplicate], '', $duplicate['nm_barang'], $alias), null, 'Duplicate Original Name blocked.');
$first = $materials[0] + ['id_barang' => 'M426000368', 'kg_unit' => 80436];
$second = $materials[1] + ['id_barang' => 'M426000371', 'kg_unit' => 107364];
$base = ['panjang'=>100, 'bpm'=>1, 'qty_roll'=>1, 'pack_no'=>1, 'is_baby_coil'=>0];
$misassigned = $first + ['coil' => [
    ['no_coil' => 'C1', 'kode_internal'=>'INT1', 'berat_bersih'=>187800, 'berat_kotor'=>187810] + $base,
]];
$r = $model->packing_list_validation([$misassigned, $second]);
checkMatch($r['status'], 'incomplete', 'Incorrect shared alias mapping blocked.');
checkMatch(strpos(implode(' ', $r['errors']), 'M426000371') !== false, true, 'Missing material identified.');
$correctFirst = $first + ['coil' => [['no_coil'=>'C1','kode_internal'=>'INT1','berat_bersih'=>80436,'berat_kotor'=>80446] + $base]];
$correctSecond = $second + ['coil' => [['no_coil'=>'C1','kode_internal'=>'INT2','berat_bersih'=>107364,'berat_kotor'=>107374] + $base]];
checkMatch($model->packing_list_validation([$correctFirst, $correctSecond])['status'], 'complete', 'Correct mapping and shared pack/coil number across materials allowed.');
checkMatch($model->packing_list_validation([$correctFirst, $second])['status'], 'incomplete', 'Partial packing list flagged.');
checkMatch($model->packing_list_validation([$first, $second])['status'], 'not_uploaded', 'Draft without a packing list identified.');
$invalid = $correctFirst;
$invalid['coil'][0]['bpm'] = 0;
$invalid['coil'][0]['pack_no'] = '';
$r = $model->packing_list_validation([$invalid, $correctSecond]);
checkMatch($r['status'], 'incomplete', 'Missing BPM and Pack rejected.');
checkMatch(strpos(implode(' ', $r['errors']), 'BPM') !== false, true, 'Field identified.');
$duplicateCode = $correctSecond;
$duplicateCode['coil'][0]['kode_internal'] = 'INT1';
checkMatch($model->packing_list_validation([$correctFirst, $duplicateCode])['status'], 'incomplete', 'Duplicate internal code blocked.');
$mother = ['id_barang'=>'M1','nm_barang'=>'Mother material','kg_unit'=>100,'coil'=>[
    ['no_coil'=>'M','kode_internal'=>'M0','berat_bersih'=>100,'berat_kotor'=>102,'qty_roll'=>2] + $base,
    ['no_coil'=>'M-01','kode_internal'=>'M1','berat_bersih'=>50,'berat_kotor'=>51,'is_baby_coil'=>1] + $base,
    ['no_coil'=>'M-02','kode_internal'=>'M2','berat_bersih'=>50,'berat_kotor'=>51,'is_baby_coil'=>1] + $base,
]];
checkMatch($model->packing_list_validation([$mother])['status'], 'complete', 'Mother weight excluded from physical total.');
$mother['coil'][2]['pack_no'] = 2;
checkMatch($model->packing_list_validation([$mother])['status'], 'incomplete', 'Baby pack mismatch detected.');
echo "Packing material mapping and validation regression checks passed.\n";
