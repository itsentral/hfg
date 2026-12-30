<?php

/**
 * Jurnal Laporan Produksi (JV016) selalu seimbang: KW 2, sisa, scrap, selisih, WIP, pembulatan (FR-24).
 *
 * Usage: php application/modules/production_report/tests/ProductionJournalTest.php <nama_database>
 *
 * Aman untuk data asli: semua tabel yang ditulis dibayangi TEMPORARY TABLE pada koneksi ini.
 */
if (PHP_SAPI !== 'cli') {
    exit('CLI only');
}
if (empty($argv[1])) {
    exit("Usage: php ProductionJournalTest.php <nama_database>\n");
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

// Bayangi seluruh tabel yang dibaca/ditulis lewat fixture.
foreach (['production_reports', 'production_report_items', 'production_report_materials', 'production_report_scraps',
    'claim_material', 'tr_spk_material_header', 'tr_spk_material_detail', 'product_lvl_4', 'ms_bom_header',
    'ms_bom_detail', 'product_costing_detail', 'warehouse_stock_coil', 'warehouse', 'warehouse_stock', 'gl_interface', 'gl_interface_detail'] as $table) {
    $ddl = $conn->query("SHOW CREATE TABLE `$table`")->row_array()['Create Table'];
    $ddl = preg_replace('/,\s*CONSTRAINT .*? FOREIGN KEY .*?(?=,?\n)/', '', $ddl);
    $conn->query(preg_replace('/^CREATE TABLE/', 'CREATE TEMPORARY TABLE', $ddl));
}
$conn->query("SET SESSION sql_mode = ''");

$conn->insert('tr_spk_material_header', ['id' => 1, 'spk_no' => 'T-1', 'status' => 'Released', 'is_delete' => 0]);
$conn->insert('tr_spk_material_detail', ['id' => 1, 'id_spk' => 1, 'spk_no' => 'T-1', 'urut' => 1, 'id_produk_fg' => 'P6', 'nm_produk_fg' => 'SPANDECK 6M']);
foreach ([[5, 'P5', 'SPANDECK 5M', 38], [6, 'P6', 'SPANDECK 6M', 39], [7, 'P7', 'TANPA COSTING', 40]] as $p) {
    $conn->insert('product_lvl_4', ['id' => $p[0], 'code_lv4' => $p[1], 'nama' => $p[2], 'status' => 1]);
    $conn->insert('ms_bom_header', ['id' => $p[3], 'id_produk' => $p[1], 'is_delete' => 0]);
    foreach ([1 => 'M-BORON', 2 => 'M-NON'] as $n => $material) {
        $uniq = sprintf('Type %03d.%d', $p[3], $n);
        $conn->insert('ms_bom_detail', ['id_bom' => $p[3], 'no_uniq_id' => $uniq, 'id_material' => $material, 'urut' => $n, 'is_delete' => 0]);
        if ($p[1] !== 'P7') {
            $conn->insert('product_costing_detail', ['code_lv4' => $p[1], 'no_uniq_id' => $uniq, 'biaya_proses_man_power_kg' => $p[0] * 10 + $n]);
        }
    }
}
foreach ([[1, 'M-NON', 'C-NON'], [2, 'M-BORON', 'C-BORON'], [3, 'M-LAIN', 'C-LAIN']] as $c) {
    $conn->insert('warehouse_stock_coil', ['id' => $c[0], 'id_material' => $c[1], 'no_coil' => $c[2], 'kode_internal' => 'K-' . $c[2], 'id_gudang' => 1, 'kd_gudang' => 'PRT']);
    $conn->insert('warehouse_stock', ['code_lv4' => $c[1], 'id_gudang' => 1, 'kd_gudang' => 'PRT', 'qty_stock' => 1000, 'harga_beli' => 10000, 'total_nilai' => 10000000]);
}
$conn->insert('warehouse', ['id' => 1, 'kd_gudang' => 'PRT', 'status' => 'Y']);

require_once __DIR__ . '/../models/Production_report_model.php';
$model = new Production_report_model();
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

class Admin_Controller
{
    public $db;
    public $load;
    public $auth;
}
class ControllerLoader
{
    public $owner;
    public function model($name)
    {
        require_once APPPATH . 'modules/gl_interface/models/Gl_interface_model.php';
        $gl = new Gl_interface_model();
        $gl->db = $this->owner->db;
        $gl->load = new TestLoader();
        $this->owner->Gl_interface_model = $gl;
    }
}
require_once __DIR__ . '/../controllers/Production_report.php';
#[AllowDynamicProperties]
class JournalController extends Production_report
{
    public function __construct($db)
    {
        $this->db = $db;
        $this->load = new ControllerLoader();
        $this->load->owner = $this;
    }
}
$controller = new JournalController($conn);
$sync = new ReflectionMethod('Production_report', '_sync_jurnal_production_report');
$sync->setAccessible(true);

/** Simpan sebagai draft (HPP dihitung model), lalu buat jurnal seperti saat Submit. */
function journal(array $case, array $override = [])
{
    global $model, $conn, $controller, $sync;
    $conn->update('warehouse_stock', ['harga_beli' => $case['rate']]);
    $weight = $case['kw1'] + $case['kw2'] + $case['sisa'] + $case['scrap'] - $case['selisih'];
    $materials = [['source_warehouse' => 'unpack', 'id_unpack_baby_coil' => 1, 'coil_code' => 'C-NON', 'nett_weight_packing' => $weight - $case['wip']]];
    if ($case['wip'] > 0) {
        $materials[] = ['source_warehouse' => 'wip', 'id_unpack_baby_coil' => 2, 'coil_code' => 'C-BORON', 'nett_weight_packing' => $case['wip']];
    }
    $items = [];
    foreach (['kw_1' => $case['kw1'], 'kw_2_internal' => $case['kw2']] as $category => $kg) {
        if ($kg > 0) {
            $items[] = ['category_type' => $category, 'product_lvl_4_id' => 6, 'source_material_coil' => 'C-NON', 'qty' => 1, 'berat_total' => $kg, 'berat_per_pcs' => $kg];
        }
    }
    $scraps = [
        ['scrap_type' => 'sisa_coil', 'target_coil_code' => 'C-NON', 'berat_total' => $case['sisa']],
        ['scrap_type' => 'potongan_pisau', 'target_coil_code' => 'C-NON', 'berat_total' => $case['scrap']],
    ];
    $id = $model->save_production_report(['id_tr_spk_detail' => 1, 'no_spk' => 'T-1', 'tgl_produksi' => '2026-12-29', 'status_draft' => 1,
        'summary_selisih' => $case['selisih']], $materials, $items, $scraps, [], null, 1);
    if (!$id) {
        throw new Exception('Draft: ' . $model->get_stock_out_error());
    }
    $report = $conn->get_where('production_reports', ['id' => $id])->row_array();
    $audit = $sync->invoke($controller, array_merge($report, ['status_draft' => 0], $override), 'T-1');
    $detail = reset($audit)['new']['detail'];
    return [$report, array_sum(array_column($detail, 'debet')), array_sum(array_column($detail, 'kredit')), $detail];
}

$base = ['rate' => 11510.29, 'kw1' => 3884.85, 'kw2' => 0, 'sisa' => 0, 'scrap' => 0, 'selisih' => 0, 'wip' => 0];

// Kasus SPK 2912/2026: KW 2 1 Kg dan sisa coil 200,15 Kg.
[$r, $d, $k, $detail] = journal(array_merge($base, ['kw2' => 1, 'sisa' => 200.15]));
check('Laporan punya kerugian KW 2', true, $r['cogm_loss_kw2_pc'] > 0);
check('KW 2: jurnal seimbang', $d, $k);
$fg = $cogm = 0;
$kw2 = 0;
foreach ($detail as $line) {
    if ($line['no_perkiraan'] === '1105-06-01') $fg += $line['debet'];
    if (strpos($line['no_perkiraan'], '5') === 0) $kw2 += $line['debet'] - $line['kredit'];
}
check('Finish Good masuk persediaan setelah dikurangi KW 2', $r['total_cogm'] - $r['cogm_loss_kw2_pc'], (float) $fg);
check('Biaya bersih di akun 5xxx = kerugian KW 2', round($r['cogm_loss_kw2_pc'], 2), round($kw2, 2));

// Variasi acak bertanda tetap agar hasil dapat diulang.
mt_srand(20261229);
$conn->insert('warehouse', ['id' => 4, 'kd_gudang' => 'WIP', 'status' => 'Y']);
$conn->update('warehouse_stock', ['id_gudang' => 4, 'kd_gudang' => 'WIP'], ['code_lv4' => 'M-BORON']);
$conn->update('warehouse_stock_coil', ['id_gudang' => 4, 'kd_gudang' => 'WIP'], ['id' => 2]);
$bad = [];
$adjusted = 0;
for ($i = 0; $i < 150; $i++) {
    $case = [
        'rate' => mt_rand(900000, 1500000) / 100, 'kw1' => mt_rand(100000, 500000) / 100,
        'kw2' => $i % 2 ? mt_rand(1, 9000) / 100 : 0, 'sisa' => $i % 3 ? mt_rand(1, 30000) / 100 : 0,
        'scrap' => $i % 5 ? mt_rand(1, 9000) / 100 : 0, 'selisih' => $i % 4 ? mt_rand(-900, 900) / 100 : 0,
        'wip' => $i % 7 ? 0 : mt_rand(100, 50000) / 100,
    ];
    try {
        [$r, $d, $k] = journal($case);
        if ($d != $k) $bad[] = [$case, $d, $k];
        $raw = $conn->select_sum('material_cost_total', 'v')->get_where('production_report_items', ['production_report_id' => $r['id']])->row()->v;
        $adjusted = max($adjusted, abs($raw - $r['cogm_material']));
    } catch (Exception $e) {
        $bad[] = [$case, $e->getMessage()];
    }
}
check('150 variasi: semua seimbang', [], array_slice($bad, 0, 3));
check('Penyesuaian COGM Material hanya beberapa rupiah', true, $adjusted <= 5);

// Kesalahan yang bukan pembulatan tetap ditolak, dan pesannya memuat angkanya.
try {
    journal($base, ['persediaan_bahan_baku' => 1000]);
    $message = 'tidak ditolak';
} catch (Exception $e) {
    $message = $e->getMessage();
}
check('Beda besar tetap ditolak dengan rincian', 1, preg_match('/must balance.*Debit: [\d,]+, credit: [\d,]+, difference: -?[\d,]+\./', $message));

echo $failed ? "\n$failed FAILED\n" : "\nALL PASSED\n";
exit($failed ? 1 : 0);
