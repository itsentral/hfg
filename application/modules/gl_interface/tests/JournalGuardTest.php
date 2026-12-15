<?php
if (PHP_SAPI !== 'cli') exit;
define('BASEPATH', __DIR__);
class CI_Model { public $db; }
class Admin_Controller {}
require dirname(__DIR__) . '/models/Gl_interface_model.php';
require dirname(__DIR__) . '/models/Gl_interface_posting_model.php';
require dirname(__DIR__, 2) . '/incoming/controllers/Incoming.php';

function expectGuard($ok, $message)
{
    if (!$ok) throw new RuntimeException($message);
}

class MappingFixture
{
    public $rows = [];
    public $totals;
    public function get_where($table, $keys) { return $this; }
    public function result_array() { return $this->rows; }
    public function query($sql, $params) { return $this; }
    public function row() { return $this->totals; }
}

class TestJournal extends Gl_interface_model
{
    public function __construct() { $this->db = new MappingFixture(); }
    public function generate_jurnal_dari_template($kode_master_jurnal, $data_source) { return 42; }
}

function expectDomainFailure($call)
{
    try { $call(); } catch (DomainException $e) { return; }
    throw new RuntimeException('Unexpected acceptance');
}

$model = new TestJournal();
expectDomainFailure(fn() => $model->lock_asset_order('TEST', true));
$generate = fn() => $model->mapped_journal('ROS', 'close_ros', []);
expectDomainFailure($generate);
$row = ['kode_master_jurnal' => 'JV008'];
$model->db->rows = [$row, $row];
expectDomainFailure($generate);
$model->db->rows = [$row];
foreach ([[0,0,0], [100,99,0], [100,100,-1]] as [$d, $k, $minimum]) {
    $model->db->totals = (object) compact('d', 'k', 'minimum');
    expectDomainFailure($generate);
}
$model->db->totals = (object) ['d' => 100, 'k' => 100, 'minimum' => 0];
expectGuard($generate() === 42, 'Valid journal rejected');

$posting = new Gl_interface_posting_model();
$isDp = new ReflectionMethod($posting, 'is_dp');
expectGuard($isDp->invoke($posting, 'Receive Invoice DP (', []), 'Legacy DP');
expectGuard(!$isDp->invoke($posting, 'Receive Invoice ROS', ['id_receive_invoice' => 7, 'kode_master_jurnal' => 'JV009']), 'Balance invoice classified as DP');

$incoming = (new ReflectionClass(Incoming::class))->newInstanceWithoutConstructor();
foreach (['finalize', 'process_incoming_coil'] as $endpoint) {
    ob_start();
    $incoming->$endpoint();
    $response = json_decode(ob_get_clean(), true);
    expectGuard($response['status'] === 0, 'Direct stock write permitted');
}
echo "Journal guard checks passed.\n";
