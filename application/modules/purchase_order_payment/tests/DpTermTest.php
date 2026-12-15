<?php
// Run with php application/modules/purchase_order_payment/tests/DpTermTest.php
if (PHP_SAPI !== 'cli') exit;
define('BASEPATH', __DIR__);
class Admin_Controller { public $db; }
require dirname(__DIR__, 2) . '/purchase_order/controllers/Purchase_order.php';

class TermFixture
{
    private $rows;
    public function query($sql, $args)
    {
        if (strpos($sql, 'tr_top_po') !== false) {
            $this->rows = [
                ['id' => 21, 'status_bayar' => null],
                ['id' => 22, 'status_bayar' => 'receive_invoice'],
                ['id' => 23, 'status_bayar' => null]
            ];
        } else {
            $this->rows = [['id_top' => 23]];
        }
        return $this;
    }
    public function result_array() { return $this->rows; }
}
$controller = (new ReflectionClass(Purchase_order::class))->newInstanceWithoutConstructor();
$controller->db = new TermFixture();
$check = Closure::bind(function ($post) {
    return $this->prepare_top_edit('TEST', $post);
}, $controller, Purchase_order::class);
$valid = ['num_top'=>4, 'top_id_1'=>21, 'group_top_1'=>76, 'top_id_2'=>22, 'top_id_3'=>23, 'group_top_4'=>101];
if (array_keys($check($valid)) !== [21,22,23]) throw new RuntimeException('Existing term IDs changed.');
$removed = array_diff_key($valid, array_flip(['top_id_1','group_top_1']));
$check($removed + ['removed_top'=>[21]]);
foreach ([
    'missing' => $removed,
    'double removal' => $removed + ['removed_top'=>[21,21]],
    'invoice without payment status' => $valid + ['group_top_3'=>76],
    'locked edit' => $valid + ['group_top_2'=>76],
    'locked delete' => ['num_top'=>3,'top_id_1'=>21,'group_top_1'=>76,'top_id_3'=>23,'removed_top'=>[22]],
    'foreign' => ['top_id_1'=>99] + $valid,
    'duplicate' => ['top_id_4'=>21] + $valid,
    'old form' => ['num_top'=>1,'group_top_1'=>76]
] as $test => $payload) {
    try { $check($payload); }
    catch (InvalidArgumentException $expected) { continue; }
    throw new RuntimeException("Unexpectedly accepted $test.");
}
echo "DP term validation passed.\n";
