<?php

/**
 * Varian BOM item Laporan Produksi mengikuti coil aktual (FR-48, FR-74).
 *
 * Usage: php application/modules/production_report/tests/ItemBomVariantTest.php <nama_database>
 *
 * Aman untuk data asli: semua tabel yang ditulis dibayangi TEMPORARY TABLE pada koneksi ini.
 */
if (PHP_SAPI !== 'cli') {
    exit('CLI only');
}
if (empty($argv[1])) {
    exit("Usage: php ItemBomVariantTest.php <nama_database>\n");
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
    'ms_bom_detail', 'product_costing_detail', 'warehouse_stock_coil', 'warehouse', 'warehouse_stock'] as $table) {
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
function coil($id, $code)
{
    return ['source_warehouse' => 'unpack', 'id_unpack_baby_coil' => $id, 'coil_code' => $code, 'nett_weight_packing' => 100];
}
function item($category, $product, $coil)
{
    return ['category_type' => $category, 'product_lvl_4_id' => $product, 'no_uniq_id' => 'Type 039.1', 'nama_product_custom' => "P$product",
        'source_material_coil' => $coil, 'qty' => 2, 'berat_total' => 10, 'berat_per_pcs' => 5];
}

$non = [coil(1, 'C-NON')];
$both = [coil(1, 'C-NON'), coil(2, 'C-BORON')];

// Kasus laporan user: SPK 6M, Stok Bebas 5M, coil NON BORON.
$r = $model->resolve_items_costing([item('kw_1', 6, 'C-NON'), item('stok_bebas', 5, 'C-NON'), item('kw_2_internal', 5, 'K-C-NON')], $non, 1);
check('KW1 mengikuti coil', 'Type 039.2', $r[0]['no_uniq_id']);
check('Stok Bebas di luar SPK', 'Type 038.2', $r[1]['no_uniq_id']);
check('KW2 lewat kode internal', 'Type 038.2', $r[2]['no_uniq_id']);
check('Semua costing tersedia', [true, true, true], array_column($r, 'is_available'));

$r = $model->resolve_items_costing([item('kw_1', 6, 'C-NON'), item('kw_1', 6, 'C-BORON'), item('kw_1', 6, null)], $both, 1);
check('Beda coil beda varian', ['Type 039.2', 'Type 039.1', null], array_column($r, 'no_uniq_id'));
check('Coil kosong ambigu', 'coil_missing', $r[2]['reason']);
$r = $model->resolve_items_costing([item('kw_1', 6, null)], $non, 1);
check('Coil kosong, satu material', 'Type 039.2', $r[0]['no_uniq_id']);

$r = $model->resolve_items_costing([item('kw_1', 6, 'C-LAIN')], [coil(3, 'C-LAIN')], 1);
check('Material tidak ada di BOM', 'bom_missing', $r[0]['reason']);
$r = $model->resolve_items_costing([item('kw_1', 7, 'C-NON')], $non, 1);
check('Costing belum di-update', 'costing_missing', $r[0]['reason']);

$check = $model->check_costing_availability_for_items([item('kw_1', 6, 'C-NON')], $non, 1);
check('SPK tanpa varian: tanpa peringatan', [], $check['warnings']);
$conn->update('tr_spk_material_detail', ['no_uniq_id' => 'Type 039.1'], ['id' => 1]);
$check = $model->check_costing_availability_for_items([item('kw_1', 6, 'C-NON')], $non, 1);
check('SPK beda coil: diperingatkan, tidak ditolak', [true, 1], [$check['is_all_available'], count($check['warnings'])]);
check('Pra-cek SPK', true, $model->check_costing_availability_for_spk('T-1', 1)['is_all_available']);

// Simpan draft, lalu hitung ulang setelah costing berubah.
$header = ['id_tr_spk_detail' => 1, 'no_spk' => 'T-1', 'tgl_produksi' => '2026-12-23', 'status_draft' => 1];
$id = $model->save_production_report($header, $non, [item('stok_bebas', 5, 'C-NON')], [], [], null, 1);
check('Draft tersimpan', true, (bool) $id);
$row = $conn->get_where('production_report_items', ['production_report_id' => $id])->row_array();
check('Varian draft tersimpan', 'Type 038.2', $row['no_uniq_id']);
check('Man Power/Pcs = 5 x 52', 260.0, (float) $row['main_power_cost_per_pcs']);

$conn->update('product_costing_detail', ['biaya_proses_man_power_kg' => 60], ['no_uniq_id' => 'Type 038.2']);
$conn->update('production_report_items', ['no_uniq_id' => 'Type 039.1'], ['production_report_id' => $id]);
$conn->insert('claim_material', ['production_report_id' => $id, 'asal' => 'Hold Coil', 'no_coil_packing_list' => 'X', 'status_claim' => 'Claim Baru']);
$result = $model->recalculate_draft_hpp($id, 1);
$rows = $conn->get_where('production_report_items', ['production_report_id' => $id])->result_array();
check('Hitung ulang draft berhasil', 1, $result['status']);
check('Varian lama dikoreksi, item tidak dobel', [1, 'Type 038.2', 300.0], [count($rows), $rows[0]['no_uniq_id'], (float) $rows[0]['main_power_cost_per_pcs']]);
check('Claim draft tidak terhapus', 1, $conn->count_all('claim_material'));

$header['status_draft'] = 0;
check('Final ditolak bila material tidak ada di BOM', false,
    $model->save_production_report($header, [coil(3, 'C-LAIN')], [item('kw_1', 6, 'C-LAIN')], [], [], null, 1));
check('Alasan penolakan = BOM', true, strpos((string) $model->get_stock_out_error(), 'not registered in the BOM') !== false);

echo $failed ? "\n$failed FAILED\n" : "\nALL PASSED\n";
exit($failed ? 1 : 0);
