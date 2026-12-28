<?php

/**
 * Request List: daftar "Pilih Pack Manual" dan pilihan SPK pada modal scan pack.
 *
 * Usage: php application/modules/request_list/tests/ManualPackListTest.php <nama_database>
 *
 * Aman untuk data asli: tabel pack/coil dibayangi TEMPORARY TABLE, tabel SPK dibayangi CTE.
 */
if (PHP_SAPI !== 'cli') {
    exit('CLI only');
}
if (empty($argv[1])) {
    exit("Usage: php ManualPackListTest.php <nama_database>\n");
}

error_reporting(E_ALL & ~E_DEPRECATED);
define('ENVIRONMENT', 'development');
define('FCPATH', dirname(__DIR__, 4) . DIRECTORY_SEPARATOR);
define('BASEPATH', FCPATH . 'system' . DIRECTORY_SEPARATOR);
define('APPPATH', FCPATH . 'application' . DIRECTORY_SEPARATOR);
define('VIEWPATH', APPPATH . 'views' . DIRECTORY_SEPARATOR);

function log_message($level, $message) {}
function show_error($message) { throw new Exception(is_array($message) ? implode(' ', $message) : $message); }
function is_php($version) { return version_compare(PHP_VERSION, $version, '>='); }
function &load_class($class, $dir = '', $param = null)
{
    static $lang;
    $lang = $lang ?: new class {
        public function load($file) {}
        public function line($line) { return $line; }
        public function show_error($heading, $message) { throw new Exception(implode(' | ', (array) $message)); }
    };
    return $lang;
}

class CI_Model
{
    public $db;
    public $load;
    public $auth = null;
    public function __construct() {}
}
class BF_Model extends CI_Model {}
class TestLoader
{
    public function helper($names)
    {
        foreach ((array) $names as $name) {
            require_once APPPATH . 'helpers/' . $name . '_helper.php';
        }
    }
}

include APPPATH . 'config/database.php';
$params = $db['default'];
$params['database'] = $argv[1];
$params['db_debug'] = true;
require_once BASEPATH . 'database/DB.php';
$conn = DB($params, true);
$conn->initialize();

foreach (['warehouse_pack', 'warehouse_stock_coil'] as $table) {
    $ddl = $conn->query("SHOW CREATE TABLE `$table`")->row_array()['Create Table'];
    $conn->query(preg_replace('/^CREATE TABLE/', 'CREATE TEMPORARY TABLE', $ddl));
}
$conn->query("SET SESSION sql_mode = CONCAT(@@sql_mode, ',ONLY_FULL_GROUP_BY')");

require_once __DIR__ . '/../models/Request_list_model.php';
$model = new Request_list_model();
$model->db = $conn;
$model->load = new TestLoader();

$failed = 0;
function check($label, $expected, $actual)
{
    global $failed;
    $ok = $expected === $actual;
    $failed += $ok ? 0 : 1;
    echo ($ok ? 'PASS' : 'FAIL') . " $label" . ($ok ? '' : ' expected=' . json_encode($expected) . ' actual=' . json_encode($actual)) . "\n";
}

// [id, kode, gudang pack, status pack, coil: [gudang, status_proses, status, berat, nama material]]
$packs = [
    [1, 'PCK-2612-2', 'PRO', 1, [['PRO', 'in_warehouse', 1, 100, 'BIRU'], ['PRO', null, 1, 300, 'BIRU'], ['PRO', 'consumed', 0, 999, 'BIRU']]],
    [2, 'PCK-2612-10', 'PRO', 1, [['PRO', 'in_warehouse', 1, 50, 'MERAH 100%']]],
    [3, 'PCK-2612-3', 'PRT', 1, [['PRT', 'in_transit', 1, 50, 'BIRU']]],
    [4, 'PCK-2612-4', 'PRO', 1, [['PRO', 'in_warehouse', 1, 50, 'BIRU'], ['PRO', 'on_hold', 1, 50, 'BIRU']]],
    [5, 'PCK-2612-5', 'PRO', 0, [['PRO', 'in_warehouse', 1, 50, 'BIRU']]],
    [6, 'PCK-2612-6', 'PRO', 1, [['PRO', 'in_warehouse', 0, 50, 'BIRU']]],
    [7, 'PCK-2612-7', 'SLI', 1, [['SLI', 'in_warehouse', 1, 50, 'BIRU']]],
    [8, 'PCK-2612-8', 'PRO', 1, [['PRO', 'in_warehouse', 1, 50, 'BIRU'], ['WIP', 'in_warehouse', 1, 50, 'BIRU']]],
];
foreach ($packs as $p) {
    $conn->insert('warehouse_pack', ['id' => $p[0], 'pack_code' => $p[1], 'kd_gudang' => $p[2], 'status' => $p[3]]);
    foreach ($p[4] as $n => $c) {
        $conn->insert('warehouse_stock_coil', ['id_pack' => $p[0], 'id_material' => 'M' . $p[0], 'nm_material' => $c[4], 'trade_name' => 'T',
            'no_coil' => "C{$p[0]}-$n", 'kode_internal' => "K{$p[0]}-$n", 'id_gudang' => 1, 'kd_gudang' => $c[0],
            'status_proses' => $c[1], 'status' => $c[2], 'net_weight' => $c[3], 'gross_weight' => $c[3] + 10]);
    }
}

$list = $model->get_manual_pack_list('', 0, 10);
check('Hanya pack PRO yang siap, urut nomor', ['PCK-2612-2', 'PCK-2612-10'], array_column($list['rows'], 'pack_code'));
check('Total', [2, 2], [$list['total'], $list['filtered']]);
$row = $list['rows'][0];
check('Roll dan berat hanya coil aktif', [2, 400.0, 200.0, 420.0], [(int) $row['roll_count'], (float) $row['total_nw'], (float) $row['nw_per_roll'], (float) $row['total_gw']]);
check('Kode internal dan material', [['K1-0', 'K1-1'], 1], [$row['kode_internal'], count($row['materials'])]);

foreach (['K1-1' => 'PCK-2612-2', '2612-10' => 'PCK-2612-10', 'merah' => 'PCK-2612-10', '100%' => 'PCK-2612-10', "x' OR 1=1 -- " => null] as $kw => $expected) {
    $r = $model->get_manual_pack_list($kw, 0, 10);
    check("Cari $kw", [2, $expected ? [$expected] : []], [$r['total'], array_column($r['rows'], 'pack_code')]);
}
check('Halaman 2', ['PCK-2612-10'], array_column($model->get_manual_pack_list('', 1, 1)['rows'], 'pack_code'));
check('Urut berat', ['PCK-2612-10', 'PCK-2612-2'], array_column($model->get_manual_pack_list('', 0, 10, 'total_nw', 'asc')['rows'], 'pack_code'));
check('Kolom urut tak dikenal diabaikan', 2, count($model->get_manual_pack_list('', 0, 10, 'id; DROP', 'x')['rows']));

// Tabel sementara tidak bisa dibaca dua kali dalam satu query, jadi data SPK dibayangi CTE.
$model->db = new class($conn) {
    private $conn;
    public function __construct($conn) { $this->conn = $conn; }
    public function query($sql, $binds = false)
    {
        return $this->conn->query("WITH tr_spk_material_header AS (
                SELECT 1 id, 'WAITING' spk_no, '2026-12-01' tgl_spk, 'Material Requested' status, '' shift_names, 0 is_delete, '2026-12-01' created_at
                UNION ALL SELECT 2, 'RELEASED', '2026-12-02', 'Released', '', 0, '2026-12-01'
                UNION ALL SELECT 3, 'RELEASED-DRAFT', '2026-12-03', 'Released', '', 0, '2026-12-01'
                UNION ALL SELECT 4, 'CLOSED', '2026-12-04', 'Released', '', 0, '2026-12-01'
                UNION ALL SELECT 5, 'CANCELLED', '2026-12-05', 'Cancelled', '', 0, '2026-12-01'),
            tr_spk_material_detail AS (SELECT h.id, h.id id_spk, 'P' nm_produk_fg, 1 target_qty, 1 urut FROM tr_spk_material_header h),
            production_reports AS (SELECT 3 id_tr_spk_detail, 1 status_draft, '2026-12-10' created_at UNION ALL SELECT 4, 0, '2026-12-10')
            $sql", $binds);
    }
};
check('Pilihan SPK: Released muncul, Closed tidak', ['RELEASED-DRAFT', 'RELEASED', 'WAITING'], array_column($model->get_scannable_spk_list(), 'spk_no'));

echo $failed ? "$failed FAILED\n" : "ALL PASSED\n";
exit($failed ? 1 : 0);
