<?php
defined('BASEPATH') || exit('No direct script access allowed');

class Bom_model extends CI_Model
{
    public function __construct()
    {
        parent::__construct();
    }

    // ── Master Produk & Material ─────────────────────────────────────────────

    /**
     * Ambil semua produk dari product_lvl_4 untuk Select2
     */
    public function get_produk_list()
    {
        return $this->db
            ->select('p4.code_lv4, p4.nama, p4.trade_name,
                      p1.nama AS nm_lv1, p2.nama AS nm_lv2, p3.nama AS nm_lv3,
                      bh.id AS existing_bom_id')
            ->from('product_lvl_4 p4')
            ->join('product_lvl_1 p1', 'p1.code_lv1 = p4.code_lv1 AND p1.category = "product"', 'left')
            ->join('product_lvl_2 p2', 'p2.code_lv2 = p4.code_lv2 AND p2.category = "product"', 'left')
            ->join('product_lvl_3 p3', 'p3.code_lv3 = p4.code_lv3 AND p3.category = "product"', 'left')
            ->join('ms_bom_header bh', 'bh.id_produk = p4.code_lv4 AND bh.is_delete = 0', 'left')
            ->where('p4.category', 'product')
            ->where('p4.deleted_date', null)
            ->where('p4.status', 1)
            ->order_by('p4.nama', 'ASC')
            ->get()->result();
    }

    /**
     * Ambil semua material dari new_inventory_4 untuk Select2
     */
    public function get_material_list()
    {
        return $this->db
            ->select('m4.code_lv4, m4.nama, m4.trade_name, m4.id_unit, m4.thickness, m4.width, u.nama AS nm_unit,
                      m1.nama AS nm_lv1, m2.nama AS nm_lv2, m3.nama AS nm_lv3')
            ->from('new_inventory_4 m4')
            ->join('new_inventory_1 m1', 'm1.code_lv1 = m4.code_lv1 AND m1.category = "material"', 'left')
            ->join('new_inventory_2 m2', 'm2.code_lv2 = m4.code_lv2 AND m2.category = "material"', 'left')
            ->join('new_inventory_3 m3', 'm3.code_lv3 = m4.code_lv3 AND m3.category = "material"', 'left')
            ->join('ms_satuan u', 'u.id = m4.id_unit', 'left')
            ->where('m4.category', 'material')
            ->where('m4.deleted_date', null)
            ->order_by('m4.nama', 'ASC')
            ->get()->result();
    }

    /** Ambil satu material by code_lv4 */
    public function get_material_by_code($code_lv4)
    {
        return $this->db
            ->select('m4.code_lv4, m4.nama, m4.trade_name, m4.id_unit, m4.thickness, m4.width, u.nama AS nm_unit')
            ->from('new_inventory_4 m4')
            ->join('ms_satuan u', 'u.id = m4.id_unit', 'left')
            ->where('m4.code_lv4', $code_lv4)
            ->where('m4.category', 'material')
            ->get()->row();
    }

    // ── BOM Header ───────────────────────────────────────────────────────────

    /** Ambil data Master Standard Material (global 1 baris) */
    public function get_standard_material()
    {
        $row = $this->db->where('id', 1)->get('master_standard_material')->row();
        if (!$row) {
            return (object) [
                'standar_toleransi'   => 0.000000,
                'standar_berat_jenis' => 7.850000,
                'coating'             => 0.000000,
            ];
        }
        return $row;
    }

    /** Ambil satu BOM by id (hanya yang belum dihapus) */
    public function get_bom($id)
    {
        return $this->db
            ->select('h.*, p.trade_name')
            ->from('ms_bom_header h')
            ->join('product_lvl_4 p', 'p.code_lv4 = h.id_produk', 'left')
            ->where('h.id', $id)
            ->where('h.is_delete', 0)
            ->get()->row();
    }

    /** Ambil BOM by produk (hanya yang belum dihapus) */
    public function get_bom_by_produk($id_produk)
    {
        return $this->db
            ->where('id_produk', $id_produk)
            ->where('is_delete', 0)
            ->order_by('id', 'DESC')
            ->get('ms_bom_header')->row();
    }

    /** Sinkronkan nama BOM aktif berdasarkan kode Level 4 master produk. */
    public function sync_product_names()
    {
        $this->db->trans_begin();
        $rows = $this->db->query("SELECT h.*, p.nama AS master_nama
            FROM ms_bom_header h
            JOIN product_lvl_4 p ON p.code_lv4 = h.id_produk
            WHERE h.is_delete = 0 AND p.category = 'product' AND p.deleted_date IS NULL
              AND TRIM(p.nama) <> '' AND NOT (BINARY h.nm_produk <=> BINARY p.nama)
            FOR UPDATE")->result_array();
        $changes = [];
        foreach ($rows as $row) {
            $update = ['nm_produk' => $row['master_nama'], 'updated_at' => date('Y-m-d H:i:s')];
            unset($row['master_nama']);
            $this->db->where('id', $row['id'])->update('ms_bom_header', $update);
            $changes[] = ['old' => $row, 'new' => array_merge($row, $update)];
        }
        if ($this->db->trans_status() === false) {
            $this->db->trans_rollback();
            return false;
        }
        $this->db->trans_commit();
        return $changes;
    }

    /** Ambil detail BOM (hanya yang belum dihapus) dengan join spesifikasi material */
    public function get_bom_details($id_bom)
    {
        return $this->db
            ->select('bd.*, m.thickness, m.width')
            ->from('ms_bom_detail bd')
            ->join('new_inventory_4 m', 'm.code_lv4 = bd.id_material', 'left')
            ->where('bd.id_bom', $id_bom)
            ->where('bd.is_delete', 0)
            ->order_by('bd.urut', 'ASC')
            ->order_by('bd.id', 'ASC')
            ->get()->result();
    }

    /**
     * Simpan atau update BOM (header + daftar varian detail) dalam satu transaksi
     */
    public function save_bom($header, $details)
    {
        $this->db->trans_start();
        $now = date('Y-m-d H:i:s');

        $id_bom = !empty($header['id']) ? (int) $header['id'] : null;

        if ($id_bom) {
            $first_uniq = 'Type ' . str_pad((string) $id_bom, 3, '0', STR_PAD_LEFT) . '.1';
            $this->db->update('ms_bom_header', [
                'nm_produk'   => $header['nm_produk'],
                'varian_type' => $first_uniq,
                'is_default'  => 1,
                'updated_at'  => $now,
            ], ['id' => $id_bom]);
        } else {
            $existing = $this->get_bom_by_produk($header['id_produk']);
            if ($existing) {
                $id_bom = $existing->id;
                $first_uniq = 'Type ' . str_pad((string) $id_bom, 3, '0', STR_PAD_LEFT) . '.1';
                $this->db->update('ms_bom_header', [
                    'nm_produk'   => $header['nm_produk'],
                    'varian_type' => $first_uniq,
                    'is_default'  => 1,
                    'updated_at'  => $now,
                ], ['id' => $id_bom]);
            } else {
                $this->db->insert('ms_bom_header', [
                    'id_produk'   => $header['id_produk'],
                    'nm_produk'   => $header['nm_produk'],
                    'varian_type' => 'Type 001.1',
                    'is_default'  => 1,
                    'status'      => 1,
                    'is_delete'   => 0,
                    'created_by'  => $header['created_by'],
                    'created_at'  => $now,
                ]);
                $id_bom = $this->db->insert_id();
                $first_uniq = 'Type ' . str_pad((string) $id_bom, 3, '0', STR_PAD_LEFT) . '.1';
                $this->db->update('ms_bom_header', ['varian_type' => $first_uniq], ['id' => $id_bom]);
            }
        }

        // Soft delete detail lama
        $this->db->update('ms_bom_detail', ['is_delete' => 1], ['id_bom' => $id_bom]);

        $std = $this->get_standard_material();

        // Insert setiap baris varian baru dengan penomoran unik kanonikal otomatis: Type {id_bom_3_digit}.{urut}
        foreach ($details as $urut => $d) {
            if (empty($d['id_material'])) continue;

            $bpm = isset($d['berat_per_meter']) && (float) $d['berat_per_meter'] > 0
                ? (float) $d['berat_per_meter']
                : 0.0;

            if ($bpm <= 0) {
                $mat = $this->get_material_by_code($d['id_material']);
                if ($mat && (float)$mat->thickness > 0 && (float)$mat->width > 0) {
                    $bpm = round((((float)$mat->thickness - (float)$std->standar_toleransi) * (float)$mat->width * (float)$std->standar_berat_jenis / 1000) + (float)$std->coating, 6);
                }
            }

            // Opsi A: Unik Global kanonikal dari sistem
            $no_uniq = 'Type ' . str_pad((string) $id_bom, 3, '0', STR_PAD_LEFT) . '.' . ($urut + 1);

            $this->db->insert('ms_bom_detail', [
                'id_bom'          => $id_bom,
                'no_uniq_id'      => $no_uniq,
                'id_material'     => $d['id_material'],
                'nm_material'     => isset($d['nm_material']) ? $d['nm_material'] : null,
                'trade_name'      => isset($d['trade_name']) ? $d['trade_name'] : null,
                'qty'             => isset($d['qty']) ? (float) $d['qty'] : 1,
                'berat_per_meter' => $bpm,
                'id_unit'         => isset($d['id_unit']) ? $d['id_unit'] : null,
                'nm_unit'         => isset($d['nm_unit']) ? $d['nm_unit'] : null,
                'urut'            => $urut + 1,
                'is_delete'       => 0,
            ]);
        }

        $this->db->trans_complete();
        return $this->db->trans_status() ? $id_bom : false;
    }

    /**
     * Soft delete BOM header (dan tandai semua detail sebagai deleted)
     */
    public function delete_bom($id, $user_id = null)
    {
        $this->db->trans_start();

        $this->db->update('ms_bom_header', [
            'is_delete'  => 1,
            'deleted_by' => $user_id,
            'deleted_at' => date('Y-m-d H:i:s'),
        ], ['id' => $id]);

        $this->db->update('ms_bom_detail', ['is_delete' => 1], ['id_bom' => $id]);

        $this->db->trans_complete();
        return $this->db->trans_status();
    }

    // ── DataTables ───────────────────────────────────────────────────────────

    public function get_list_for_datatable($params)
    {
        $search    = isset($params['search']['value']) ? $params['search']['value'] : '';
        $start     = isset($params['start']) ? (int) $params['start'] : 0;
        $length    = isset($params['length']) ? (int) $params['length'] : 10;
        $order_col = isset($params['order'][0]['column']) ? (int) $params['order'][0]['column'] : 0;
        $order_dir = isset($params['order'][0]['dir']) ? $params['order'][0]['dir'] : 'desc';

        $cols     = ['h.id', 'h.id_produk', 'h.nm_produk', 'cnt', 'latest_act'];
        $order_by = isset($cols[$order_col]) ? $cols[$order_col] : 'h.id';

        // Filter is_delete = 0 dan hanya hitung detail yang aktif
        $base_sql = "FROM ms_bom_header h
                     LEFT JOIN (
                         SELECT id_bom, COUNT(*) AS cnt
                         FROM ms_bom_detail
                         WHERE is_delete = 0
                         GROUP BY id_bom
                     ) d ON d.id_bom = h.id
                     WHERE h.is_delete = 0";

        if (!empty($search)) {
            $esc = $this->db->escape_like_str($search);
            $base_sql .= " AND (h.id_produk LIKE '%{$esc}%' OR h.nm_produk LIKE '%{$esc}%')";
        }

        $total    = $this->db->query("SELECT COUNT(*) AS cnt {$base_sql}")->row()->cnt;
        $filtered = $total;
        $data     = $this->db->query(
            "SELECT h.*, COALESCE(d.cnt, 0) AS jumlah_varian,
                    COALESCE(h.updated_at, h.created_at) AS latest_act
             {$base_sql}
             ORDER BY {$order_by} {$order_dir}
             LIMIT {$start},{$length}"
        )->result();

        return [
            'total'    => (int) $total,
            'filtered' => (int) $filtered,
            'data'     => $data,
        ];
    }

    /** Ambil ID BOM berikutnya untuk preview di form Add */
    public function get_next_bom_id()
    {
        $row = $this->db->select_max('id')->get('ms_bom_header')->row();
        return $row && $row->id ? ((int)$row->id + 1) : 1;
    }
}
