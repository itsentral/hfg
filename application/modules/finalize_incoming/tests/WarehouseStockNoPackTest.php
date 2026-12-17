<?php
// php application/modules/finalize_incoming/tests/WarehouseStockNoPackTest.php
if (PHP_SAPI !== 'cli') exit;
define('BASEPATH', __DIR__);
class Admin_Controller {}
require dirname(__DIR__) . '/controllers/Finalize_incoming.php';

class FakeAuth { public function user_id() { return 1; } }
class FakeDb
{
    public $stock = [];   // key "material|gudang" => row
    public $log = [];     // [table => [rows]]
    public function query($sql, $p = [])
    {
        $sql = preg_replace('/\s+/', ' ', $sql);
        $row = null;
        if (strpos($sql, 'FROM warehouse_stock WHERE') !== false) $row = $this->stock[$p[0] . '|' . $p[1]] ?? null;
        elseif (strpos($sql, 'FROM tr_ros_material_coil c') !== false) $row = (object) ['berat_kotor' => 10, 'berat_bersih' => $p ? 10 : 10, 'panjang' => 1, 'kode_internal' => 'K'];
        return new class($row) { function __construct($r) { $this->r = $r; } function row() { return $this->r; } };
    }
    public function insert($t, $d)
    {
        $this->log[$t][] = $d;
        if ($t === 'warehouse_stock') $this->stock[$d['code_lv4'] . '|' . $d['id_gudang']] = (object) ($d + ['id' => count($this->stock) + 1]);
    }
    public function update($t, $d, $w)
    {
        $this->log['upd_' . $t][] = $d;
        if ($t === 'warehouse_stock') foreach ($this->stock as $o) if ($o->id == $w['id']) foreach ($d as $k => $v) $o->$k = $v;
    }
}
function check($ok, $m) { if (!$ok) throw new RuntimeException($m); }

$ref = new ReflectionClass(Finalize_incoming::class);
$c = $ref->newInstanceWithoutConstructor();
$db = new FakeDb();
foreach (['db' => $db, 'auth' => new FakeAuth()] as $k => $v) {
    $c->$k = $v;
}
$m = new ReflectionMethod($c, '_update_stock_and_history');
$m->setAccessible(true);
function post($m, $c, $mat, $coil, $gid, $kd, $pack, $code) {
    $m->invoke($c, $mat, 'Mat', 10, 100, 'INC-1', 'PO1', $coil, $gid, $kd, 'ROS1',
        ['id_pack' => $pack, 'pack_code' => $code, 'qty_roll' => 1, 'is_baby_coil' => 0, 'parent_coil_id' => null]);
}
// Satu material, tiga pack, gudang sama.
post($m, $c, 'MAT1', 'C1', 1, 'PRO', 11, 'PCK-2612-0001');
post($m, $c, 'MAT1', 'C2', 1, 'PRO', 12, 'PCK-2612-0002');
post($m, $c, 'MAT1', 'C3', 1, 'PRO', 13, 'PCK-2612-0003');
// Material sama di gudang lain.
post($m, $c, 'MAT1', 'C4', 2, 'SLI', 14, 'PCK-2612-0004');

foreach (array_merge($db->log['warehouse_stock'], $db->log['upd_warehouse_stock']) as $row) {
    check(!array_key_exists('id_pack', $row), 'warehouse_stock tidak boleh memuat id_pack');
}
check(count($db->log['warehouse_stock']) === 2, 'Insert hanya satu per material+gudang');
check(count($db->log['upd_warehouse_stock']) === 2, 'Dua update untuk coil berikutnya di PRO');
check((float) $db->stock['MAT1|1']->qty_stock === 30.0, 'qty_stock PRO = 30');
check((float) $db->stock['MAT1|2']->qty_stock === 10.0, 'qty_stock SLI = 10');
check(array_column($db->log['warehouse_stock_coil'], 'id_pack') === [11, 12, 13, 14], 'warehouse_stock_coil menyimpan pack tiap coil');
check(array_column($db->log['warehouse_coil_per_day'], 'id_pack') === [11, 12, 13, 14], 'warehouse_coil_per_day menyimpan id_pack');
check(array_column($db->log['warehouse_coil_per_day'], 'pack_code')[2] === 'PCK-2612-0003', 'warehouse_coil_per_day menyimpan pack_code');
echo "PASS warehouse_stock tanpa id_pack; pack tercatat per coil; saldo agregat benar\n";
