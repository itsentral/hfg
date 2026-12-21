<?php
// Standalone regression test. Run with php application/modules/new_ros/tests/PoReferenceTest.php
if (PHP_SAPI !== 'cli') exit;
define('BASEPATH', __DIR__);
class BF_Model { public function __construct() {} }
class Admin_Controller { public $db, $New_ros_model, $adding = false; }
require dirname(__DIR__) . '/models/New_ros_model.php';
require dirname(__DIR__) . '/controllers/New_ros.php';

class DraftFixture extends New_ros_model
{
    public $stored = [], $items = [];
    public function get_materials($id_ros) { return $this->stored; }
    public function get_po_materials($no_po) { return $this->items; }
}
class ReferenceController extends New_ros
{
    public function __construct() {
        $this->New_ros_model = new DraftFixture();
        $this->db = $this;
    }
    public function query($sql, $args) { return $this; }
    public function get_where($table, $args) { return new class { public function row() { return null; } }; }
    public function row() {
        return (object) ['status'=>$this->adding ? '2' : '0', 'close_po'=>'0', 'no_po'=>'PO', 'id_supplier'=>'S', 'id_suplier'=>'S',
            'loi'=>'lokal', 'no_surat'=>'PO-001'];
    }
}
function checkReference($condition, $message) {
    if (!$condition) throw new RuntimeException($message);
}
function expectReferenceError($callback, $text) {
    try { $callback(); }
    catch (InvalidArgumentException $e) {
        checkReference(strpos($e->getMessage(), $text) !== false, $e->getMessage());
        return;
    }
    throw new RuntimeException('Expected ' . $text);
}
$controller = new ReferenceController();
$model = $controller->New_ros_model;
$validate = Closure::bind(function ($rows, &$audit = []) {
    return $this->validate_ros_save(['id_ros'=>'R', 'no_po'=>'PO', 'id_supplier'=>'S', 'mat'=>$rows], $this->adding, $audit);
}, $controller, New_ros::class);
$finalError = Closure::bind(function () {
    return $this->draft_reference_error(['no_po'=>'PO'], $this->New_ros_model->stored);
}, $controller, New_ros::class);
for ($i=0; $i<20; $i++) {
    $values = ['kg_unit'=>'22896.0000', 'unit_price_usd'=>'0.661', 'total_value_usd'=>'15134.2560'];
    $model->stored[] = ['id'=>$i+1, 'id_po_detail'=>373+$i, 'id_barang'=>'M'.$i, 'bm_persen'=>0] + $values;
    $model->items[] = ['id_po_detail'=>550+$i, 'idmaterial'=>'M'.$i, 'kg_unit'=>'22896.00',
        'nm_barang'=>'Material', 'nm_erp'=>'', 'nm_alias'=>''] + $values;
}
$rows = $model->stored;
foreach ($rows as $i => &$row) {
    $row['coil'] = [['no_coil'=>'C'.$i, 'kode_internal'=>'INT'.$i, 'berat_bersih'=>22896,
        'berat_kotor'=>22900, 'panjang'=>100, 'bpm'=>1, 'qty_roll'=>1, 'pack_no'=>$i+1, 'is_baby_coil'=>0]];
}
unset($row);
$audit = [];
checkReference($finalError() !== null, 'Finalize must wait for repair');
$result = $validate($rows, $audit);
checkReference(array_column($result['mat'], 'id_po_detail') === range(550,569), 'Old form');
checkReference(count($audit['detail_changes']) === 20, 'Audit');
checkReference($result['mat'][0]['coil'] === $rows[0]['coil'], 'Coil association');
checkReference($validate($result['mat']) === $result, 'Reopened form');
expectReferenceError(fn() => $validate(array_slice($rows, 1)), 'Incomplete');
expectReferenceError(fn() => $validate(array_merge($rows, [$rows[0]])), 'Duplicate');
expectReferenceError(fn() => $validate([['id_po_detail'=>999]+$rows[0]]), 'no longer available');
expectReferenceError(fn() => $validate([['id_barang'=>'other']+$rows[0]]), 'does not match');
foreach (['kg_unit','unit_price_usd','total_value_usd'] as $field) {
    $original = $model->items[0][$field];
    $model->items[0][$field] = '1';
    expectReferenceError(fn() => $validate($rows), 'differs');
    $model->items[0][$field] = $original;
}
$model->items[] = ['id_po_detail'=>900]+$model->items[0];
expectReferenceError(fn() => $validate($rows), 'No unique replacement');
array_pop($model->items);
$model->stored = $result['mat'];
checkReference($finalError() === null, 'Repaired draft');
checkReference($validate($result['mat']) === $result, 'Existing valid references');
$controller->adding = true;
checkReference($validate($result['mat']) === $result, 'Add valid PO');
expectReferenceError(fn() => $validate($rows), 'no longer available');
// The normal Save ROS entry point must reject a complete shared-alias group
// when a stale form sends its coils under only the first PO detail.
$model->items = [
    ['id_po_detail' => 1001, 'idmaterial' => 'M1', 'nm_barang' => 'Material A',
        'nm_erp' => '', 'nm_alias' => 'Shared Alias', 'kg_unit' => 80, 'unit_price_usd' => 1, 'total_value_usd' => 80],
    ['id_po_detail' => 1002, 'idmaterial' => 'M2', 'nm_barang' => 'Material B',
        'nm_erp' => '', 'nm_alias' => 'Shared Alias', 'kg_unit' => 100, 'unit_price_usd' => 1, 'total_value_usd' => 100],
];
$badRows = [
    ['id_po_detail' => 1001, 'id_barang' => 'M1', 'coil' => [['no_coil' => 'C1', 'kode_internal'=>'INT1', 'berat_bersih' => 180,
        'berat_kotor'=>200, 'panjang'=>100, 'bpm'=>1, 'qty_roll'=>1, 'pack_no'=>1, 'is_baby_coil'=>0]]],
    ['id_po_detail' => 1002, 'id_barang' => 'M2'],
];
expectReferenceError(fn() => $validate($badRows), 'M2 (Material B)');
$badRows[0]['coil'][0]['berat_bersih'] = 80;
expectReferenceError(fn() => $validate($badRows), 'M2 (Material B)');
$draftRows = $badRows;
unset($draftRows[0]['coil']);
checkReference(count($validate($draftRows)['mat']) === 2, 'Draft without packing list remains valid.');
$badRows[1]['coil'] = [['no_coil' => 'C2', 'kode_internal'=>'INT2', 'berat_bersih' => 100,
    'berat_kotor'=>110, 'panjang'=>100, 'bpm'=>1, 'qty_roll'=>1, 'pack_no'=>2, 'is_baby_coil'=>0]];
checkReference(count($validate($badRows)['mat']) === 2, 'Correct mapping passes Save ROS.');
// A large packing list is sent as a single JSON field, with a record count
// that prevents a truncated payload from being accepted.
$model->items = [
    ['id_po_detail'=>1003, 'idmaterial'=>'M3', 'nm_barang'=>'Large PO',
        'nm_erp'=>'', 'nm_alias'=>'Large PO', 'kg_unit'=>2750, 'unit_price_usd'=>1, 'total_value_usd'=>2750],
];
$large_coils = [];
for ($i=1; $i<=2750; $i++) {
    $large_coils[] = ['no_coil'=>'L'.$i,'kode_internal'=>'LINT'.$i,'berat_bersih'=>1,
        'berat_kotor'=>2,'panjang'=>1,'bpm'=>1,'qty_roll'=>1,'pack_no'=>$i,'is_baby_coil'=>0];
}
$payload = json_decode(json_encode([['id_po_detail'=>1003,'id_barang'=>'M3','coil'=>$large_coils]]), true);
$validate_count = Closure::bind(function ($rows, $count) {
    $audit = [];
    return $this->validate_ros_save(['id_ros'=>'R','no_po'=>'PO','id_supplier'=>'S','mat'=>$rows,
        'packing_list_record_count'=>$count], true, $audit);
}, $controller, New_ros::class);
checkReference(count($validate_count($payload, '2750')['mat'][0]['coil']) === 2750, 'Large JSON payload passes Save ROS.');
expectReferenceError(fn() => $validate_count($payload, '2751'), 'Packing list data is incomplete');
echo "PO reference regression checks passed.\n";
