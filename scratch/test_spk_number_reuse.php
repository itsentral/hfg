<?php
// In-memory regression for SPK Material number reuse. No application bootstrap or MySQL.
define('BASEPATH', __DIR__);
#[AllowDynamicProperties]
class CI_Model { public function __construct() {} }
class BF_Model extends CI_Model {}
require __DIR__ . '/../application/modules/spk_material/models/Spk_material_model.php';
require __DIR__ . '/lib/StockTestDatabase.php';

function verify($condition, $message)
{
    if (!$condition) throw new RuntimeException($message);
}

$m = new Spk_material_model();
$m->db = new StockTestDatabase();
$db = $m->db;

// Histori lama: nomor sama, status Cancelled.
$db->insert('tr_spk_material_header', ['id' => 1, 'spk_no' => 'SPK-REUSE', 'status' => 'Cancelled', 'is_delete' => 0, 'created_at' => '2026-01-01 08:00:00']);
verify($m->spk_number_exists('SPK-REUSE') === false, 'Cancelled number must be reusable');
verify(empty($m->get_spk('SPK-REUSE')), 'Cancelled header must not be returned as active');

// Nomor dipakai ulang: header baru, bukan reaktivasi.
$db->insert('tr_spk_material_header', ['id' => 2, 'spk_no' => 'SPK-REUSE', 'status' => 'Material Requested', 'is_delete' => 0, 'created_at' => '2026-02-01 08:00:00']);
verify($m->spk_number_exists('SPK-REUSE') === true, 'Active number must be rejected');
$active = $m->get_spk('SPK-REUSE');
verify((int) $active['id'] === 2, 'Active header must be the newest active row');
verify($m->spk_number_exists('SPK-REUSE', 2) === false, 'Edit must exclude its own id');

// Detail dua instance dengan nomor sama tidak boleh tercampur.
$db->insert('tr_spk_material_detail', ['id' => 10, 'spk_no' => 'SPK-REUSE', 'id_spk' => 1, 'urut' => 1, 'id_produk_fg' => 'P-OLD', 'target_qty' => 1]);
$db->insert('tr_spk_material_detail', ['id' => 11, 'spk_no' => 'SPK-REUSE', 'id_spk' => 2, 'urut' => 1, 'id_produk_fg' => 'P-NEW', 'target_qty' => 1]);
$details = $m->get_spk_details('SPK-REUSE');
verify(count($details) === 1 && $details[0]['id_produk_fg'] === 'P-NEW', 'Details must be scoped by id_spk');

// Soft delete membebaskan nomor lagi.
$db->query('UPDATE tr_spk_material_header SET is_delete = 1 WHERE id = 2');
verify($m->spk_number_exists('SPK-REUSE') === false, 'Soft-deleted number must be reusable');
verify(empty($m->get_spk('SPK-REUSE')), 'Soft-deleted header must not be active');

echo "PASS SPK number reuse: cancelled/soft-deleted reusable, active blocked, details isolated by id_spk\n";
