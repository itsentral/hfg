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

// --- Pemindahan banyak pack: semua berhasil atau tidak sama sekali ---
$model = new class extends Request_list_model {
    // Query aslinya diuji di atas; tabel sementara tidak bisa dibaca dua kali dalam satu query.
    public function get_scannable_spk_list() { return [['id' => 1, 'spk_no' => 'OPEN']]; }
};
$model->db = $conn;
$model->load = new TestLoader();
$conn->db_debug = false;
function &get_instance()
{
    static $ci;
    $ci = $ci ?: (object) ['db' => $GLOBALS['conn']];
    return $ci;
}
$tables = ['warehouse', 'warehouse_stock', 'warehouse_stock_per_day', 'warehouse_coil_per_day', 'warehouse_stock_transaction_summary',
    'warehouse_stock_transaction_detail', 'warehouse_history', 'warehouse_coil_kartu_stok', 'tr_spk_scan_log',
    'tr_spk_material_header', 'tr_spk_material_detail', 'production_reports'];
foreach ($tables as $table) {
    $ddl = $conn->query("SHOW CREATE TABLE `$table`")->row_array()['Create Table'];
    $ddl = preg_replace('/,\s*CONSTRAINT .*? FOREIGN KEY .*?(?=,?\n)/', '', $ddl);
    $conn->query(preg_replace('/^CREATE TABLE/', 'CREATE TEMPORARY TABLE', $ddl));
}
$conn->query("SET SESSION sql_mode = ''");
foreach ([[1, 'PRO'], [2, 'PRT']] as $w) {
    $conn->insert('warehouse', ['id' => $w[0], 'kd_gudang' => $w[1], 'nm_gudang' => $w[1], 'status' => 'Y']);
}
// M2 sengaja bersaldo lebih kecil dari berat coil pack 2 (50 Kg).
foreach (['M1' => 400, 'M2' => 10] as $material => $qty) {
    $conn->insert('warehouse_stock', ['code_lv4' => $material, 'nm_material' => $material, 'id_gudang' => 1, 'kd_gudang' => 'PRO',
        'qty_stock' => $qty, 'qty_free' => $qty, 'harga_beli' => 100, 'total_nilai' => $qty * 100]);
}
foreach ([1 => 'OPEN', 2 => 'DONE'] as $id => $no) {
    $conn->insert('tr_spk_material_header', ['id' => $id, 'spk_no' => $no, 'status' => 'Released', 'is_delete' => 0]);
    $conn->insert('tr_spk_material_detail', ['id' => $id, 'id_spk' => $id, 'spk_no' => $no]);
}
$conn->insert('production_reports', ['id_tr_spk_detail' => 2, 'status_draft' => 0]);

function state()
{
    global $conn;
    $out = [];
    foreach ($conn->query('SELECT pack_code, kd_gudang FROM warehouse_pack WHERE id IN (1, 2) ORDER BY id')->result_array() as $r) {
        $out[$r['pack_code']] = $r['kd_gudang'];
    }
    foreach ($conn->query('SELECT code_lv4, kd_gudang, qty_stock FROM warehouse_stock ORDER BY code_lv4, id')->result_array() as $r) {
        $out[$r['code_lv4'] . '/' . $r['kd_gudang']] = (float) $r['qty_stock'];
    }
    foreach (['warehouse_history', 'warehouse_coil_kartu_stok', 'tr_spk_scan_log'] as $t) {
        $out[$t] = (int) $conn->count_all($t);
    }
    return $out;
}
$before = state();
$P1 = 'PCK-2612-2';
$P2 = 'PCK-2612-10';

$r = $model->check_packs_for_move([$P1, 'PCK-2612-3', 'PCK-2612-4', 'TIDAK-ADA']);
check('Pra-cek melaporkan semua pack bermasalah', ['PCK-2612-3', 'PCK-2612-4', 'TIDAK-ADA'], array_column($r['failed'] ?? [], 'pack_code'));

check('Pra-cek membawa rincian coil', [[$P1], ['K1-0', 'K1-1']], [array_keys($r['coils']), array_column($r['coils'][$P1], 'kode_internal')]);

$r = $model->confirm_packs_to_prt([$P1, 'PCK-2612-3', 'PCK-2612-4'], 'OPEN', 9, 1);
check('Pack bermasalah: semua dilaporkan', [false, ['PCK-2612-3', 'PCK-2612-4']], [$r['status'], array_column($r['failed'], 'pack_code')]);
check('Pack bermasalah: tidak ada yang berubah', $before, state());

// Pack 10 diproses lebih dulu dan gagal karena saldo; urutan dibalik lewat pack 1 yang sudah berhasil.
$conn->update('warehouse_pack', ['pack_code' => 'PCK-2612-99'], ['id' => 2]);
$before = state();
$r = $model->confirm_packs_to_prt(['PCK-2612-99', $P1], 'OPEN', 9, 1);
check('Saldo kurang di pack kedua', [false, ['PCK-2612-99']], [$r['status'], array_column($r['failed'], 'pack_code')]);
check('Pack pertama ikut dibatalkan', $before, state());

check('SPK Closed ditolak', false, $model->confirm_packs_to_prt([$P1], 'DONE', 9, 2)['status']);
check('Tanpa pack ditolak', 'Select at least 1 pack.', $model->confirm_packs_to_prt(['', []], 'OPEN', 9, 1)['message']);
check('Lebih dari 50 ditolak', 'A maximum of 50 packs can be moved at once.', $model->confirm_packs_to_prt(range(1, 51), 'OPEN', 9, 1)['message']);
check('Penolakan tidak mengubah data', $before, state());

$conn->update('warehouse_stock', ['qty_stock' => 50, 'qty_free' => 50, 'total_nilai' => 5000], ['code_lv4' => 'M2']);
$r = $model->confirm_packs_to_prt([$P1, 'PCK-2612-99', strtolower($P1)], 'OPEN', 9, 1);
check('Dua pack berhasil, duplikat diabaikan', [true, 2, 3, 450.0], [$r['status'], $r['pack_count'] ?? null, $r['coil_count'] ?? null, (float) ($r['total_weight'] ?? 0)]);
check('Stok, kartu, dan log', [$P1 => 'PRT', 'PCK-2612-99' => 'PRT', 'M1/PRO' => 0.0, 'M1/PRT' => 400.0, 'M2/PRO' => 0.0, 'M2/PRT' => 50.0,
    'warehouse_history' => 6, 'warehouse_coil_kartu_stok' => 3, 'tr_spk_scan_log' => 3], state());
check('Log tiap pack terpisah', [true, false], [isset($r['packs'][1]['log_payload']['detail_changes']['Stock M2 / PRO - qty_stock']),
    isset($r['packs'][1]['log_payload']['detail_changes']['Stock M1 / PRO - qty_stock'])]);
$r = $model->confirm_scan_pack_to_prt($P1, 'OPEN', 9, 1);
check('Scan satu pack: pesan lama tetap', 'Pack ' . $P1 . ' is already in warehouse WRH Production 2 (PRT).', $r['message']);

echo $failed ? "$failed FAILED\n" : "ALL PASSED\n";
exit($failed ? 1 : 0);
