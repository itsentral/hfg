<?php if (!defined('BASEPATH')) exit('No direct script access allowed');

class Spk_material_model extends BF_Model
{
    public function __construct()
    {
        parent::__construct();
    }

    // ---------------------------------------------------------------
    // SPK NUMBER GENERATION
    // ---------------------------------------------------------------

    /**
     * Generate nomor SPK berurutan format SPK-YYYYMM-XXXX
     * Query tr_spk_material_header untuk counter terakhir bulan ini
     *
     * @return string Nomor SPK baru (e.g. SPK-202506-0001)
     */
    public function generate_spk_no()
    {
        $prefix = 'SPK-' . date('Ym') . '-';

        $last = $this->db
            ->like('spk_no', $prefix, 'after')
            ->order_by('spk_no', 'DESC')
            ->limit(1)
            ->get('tr_spk_material_header')
            ->row();

        $next_counter = 1;
        if ($last) {
            $parts = explode('-', (string) $last->spk_no);
            $next_counter = (int) end($parts) + 1;
        }

        return $prefix . str_pad((string) $next_counter, 4, '0', STR_PAD_LEFT);
    }

    /**
     * Generate nomor SPK dengan row-level lock (FOR UPDATE) untuk mencegah race condition.
     * Harus dipanggil di dalam transaction (trans_begin sudah dipanggil sebelumnya).
     *
     * @return string Nomor SPK baru
     */
    public function generate_spk_no_locked()
    {
        $prefix = 'SPK-' . date('Ym') . '-';

        // SELECT ... FOR UPDATE akan lock row sehingga concurrent request harus menunggu
        $sql = "SELECT spk_no FROM tr_spk_material_header 
                WHERE spk_no LIKE ? 
                ORDER BY spk_no DESC 
                LIMIT 1 
                FOR UPDATE";

        $last = $this->db->query($sql, [$prefix . '%'])->row();

        $next_counter = 1;
        if ($last) {
            $parts = explode('-', (string) $last->spk_no);
            $next_counter = (int) end($parts) + 1;
        }

        return $prefix . str_pad((string) $next_counter, 4, '0', STR_PAD_LEFT);
    }

    // ---------------------------------------------------------------
    // SPK HEADER & DETAIL CRUD
    // ---------------------------------------------------------------

    /**
     * Insert SPK header ke tabel tr_spk_material_header
     *
     * @param array $data Associative array kolom header SPK
     * @return bool Insert result
     */
    public function insert_spk_header($data)
    {
        if (!$this->db->insert('tr_spk_material_header', $data)) {
            return false;
        }
        return (int) $this->db->insert_id();
    }

    /**
     * Insert batch SPK details ke tabel tr_spk_material_detail
     *
     * @param array $details Array of associative arrays untuk setiap baris produk
     * @return bool Insert batch result
     */
    public function insert_spk_details($details)
    {
        return $this->db->insert_batch('tr_spk_material_detail', $details);
    }

    /**
     * Update SPK header berdasarkan spk_no
     *
     * @param string $spk_no Nomor SPK
     * @param array  $data   Kolom yang akan diupdate
     * @return bool Update result
     */
    public function update_spk_header($id, $data)
    {
        $this->db->where('id', (int) $id);
        return $this->db->update('tr_spk_material_header', $data);
    }

    /**
     * Ubah nomor SPK pada header yang sama (id tetap).
     * Nilai spk_no yang didenormalisasi di tabel anak ikut diperbarui hanya
     * untuk instance ini (berdasarkan id_spk).
     */
    public function rename_spk_number(array $old_header, $new_number, array $header_update, array &$reference_changes)
    {
        $id_spk     = (int) ($old_header['id'] ?? 0);
        $old_number = (string) ($old_header['spk_no'] ?? '');

        if ($id_spk <= 0) {
            return false;
        }

        $header_update['spk_no'] = $new_number;
        if (!$this->update_spk_header($id_spk, $header_update)) {
            return false;
        }

        $references = [
            'tr_spk_material_detail'      => 'id_spk',
            'tr_warehouse_request_header' => 'id_spk',
            'tr_spk_scan_log'             => 'id_spk',
        ];
        foreach ($references as $table => $instance_field) {
            if (!$this->db->table_exists($table) || !$this->db->field_exists('spk_no', $table)) {
                continue;
            }
            $this->db->where($instance_field, $id_spk)->update($table, ['spk_no' => $new_number]);
            $count = $this->db->affected_rows();
            if ($count > 0) {
                $reference_changes[$table . ' - ' . $count . ' reference(s)'] = ['old' => $old_number, 'new' => $new_number];
            }
        }

        if ($this->db->table_exists('warehouse_coil_kartu_stok') && $this->db->field_exists('id_spk', 'warehouse_coil_kartu_stok')) {
            $this->db->where('id_spk', $id_spk)->update('warehouse_coil_kartu_stok', ['no_trs' => $new_number]);
            $count = $this->db->affected_rows();
            if ($count > 0) {
                $reference_changes['Material Usage Card - ' . $count . ' reference(s)'] = ['old' => $old_number, 'new' => $new_number];
            }
        }

        // Draft production reports retain their detail ID and follow the new number.
        if ($this->db->table_exists('production_reports')) {
            if (!$this->db->query("UPDATE production_reports pr
                JOIN tr_spk_material_detail d ON d.id = pr.id_tr_spk_detail
                SET pr.no_spk = ?
                WHERE d.id_spk = ? AND pr.status_draft <> 0", [$new_number, $id_spk])) {
                return false;
            }
            $count = $this->db->affected_rows();
            if ($count > 0) {
                $reference_changes['Production Report - ' . $count . ' reference(s)'] = ['old' => $old_number, 'new' => $new_number];
            }
        }

        return true;
    }

    /**
     * Update existing products by detail ID, insert new products, and delete removed rows.
     * This retains references to detail IDs during an SPK number correction.
     */
    public function sync_spk_details($id_spk, $spk_no, array $old_details, array $details)
    {
        $id_spk = (int) $id_spk;
        $old_by_product = array_column($old_details, null, 'id_produk_fg');
        $retained_ids = [];
        foreach ($details as $detail) {
            $detail['id_spk'] = $id_spk;
            $detail['spk_no'] = $spk_no;
            $old = $old_by_product[$detail['id_produk_fg']] ?? null;
            if ($old) {
                $retained_ids[] = $old['id'];
                if (!$this->db->where('id', $old['id'])->where('id_spk', $id_spk)
                    ->update('tr_spk_material_detail', $detail)) return false;
            } elseif (!$this->db->insert('tr_spk_material_detail', $detail)) {
                return false;
            }
        }
        $removed_ids = array_values(array_diff(array_column($old_details, 'id'), $retained_ids));
        if ($removed_ids) {
            if (!$this->db->where('id_spk', $id_spk)->where_in('id', $removed_ids)
                ->delete('tr_spk_material_detail')) return false;
        }
        return true;
    }

    /** Production report references must survive SPK edits. */
    public function has_production_report_references(array $detail_ids, $final_only = false)
    {
        if (!$detail_ids || !$this->db->table_exists('production_reports')) return false;
        $this->db->where_in('id_tr_spk_detail', $detail_ids);
        if ($final_only) $this->db->where('status_draft', 0);
        return $this->db->count_all_results('production_reports') > 0;
    }

    /**
     * Delete semua detail baris produk untuk SPK tertentu
     * Digunakan saat update SPK (delete lama, insert baru)
     *
     * @param string $spk_no Nomor SPK
     * @return bool Delete result
     */
    public function delete_spk_details($spk_no)
    {
        $spk = $this->get_spk($spk_no);
        if (!$spk) return false;
        $this->db->where('id_spk', (int) $spk['id']);
        return $this->db->delete('tr_spk_material_detail');
    }

    /**
     * Get single SPK header berdasarkan spk_no
     *
     * @param string $spk_no Nomor SPK
     * @return array|null SPK header data atau null jika tidak ditemukan
     */
    public function get_spk($spk_no)
    {
        return $this->_active_spk_query()
            ->where('spk_no', $spk_no)
            ->get('tr_spk_material_header')
            ->row_array();
    }

    public function get_spk_by_id($id)
    {
        return $this->db->where('id', (int) $id)
            ->where('is_delete', 0)
            ->get('tr_spk_material_header')
            ->row_array();
    }

    /**
     * Nomor hanya dianggap terpakai bila masih ada SPK aktif.
     * Nomor SPK Cancelled/soft-deleted boleh dipakai ulang.
     */
    public function spk_number_exists($spk_no, $exclude_id = null)
    {
        $this->_active_spk_query();
        if ($exclude_id !== null) {
            $this->db->where('id <>', (int) $exclude_id);
        }
        return $this->db->where('spk_no', $spk_no)->count_all_results('tr_spk_material_header') > 0;
    }

    private function _active_spk_query()
    {
        return $this->db
            ->where('is_delete', 0)
            ->where('status <>', 'Cancelled');
    }

    /**
     * Get header SPK untuk halaman view, beserta nama pembuat (created_by_name).
     * Dipisah dari get_spk() agar snapshot log edit tidak ikut berubah.
     *
     * @param string $spk_no Nomor SPK
     * @return array|null
     */
    public function get_spk_for_view($spk_no, $id = null)
    {
        $this->db
            ->select('h.*, COALESCE(u.nm_lengkap, u.username, h.created_by) AS created_by_name')
            ->from('tr_spk_material_header h')
            ->join('users u', 'u.id_user = h.created_by', 'left');

        if ($id !== null) {
            $this->db->where('h.id', (int) $id);
        } else {
            $this->db->where('h.spk_no', $spk_no)
                ->where('h.is_delete', 0)
                ->where('h.status <>', 'Cancelled');
        }

        return $this->db->get()->row_array();
    }

    /**
     * Get semua detail baris produk untuk SPK tertentu (beserta ketebalan varian BOM)
     *
     * @param string $spk_no Nomor SPK
     * @return array Array of detail rows
     */
    public function get_spk_details($spk_no, $id_spk = null)
    {
        if ($id_spk === null) {
            $header = $this->get_spk($spk_no);
            if (!$header) {
                return [];
            }
            $id_spk = (int) $header['id'];
        }

        $sql = "
            SELECT 
                d.*,
                COALESCE(m.thickness, 0) as thickness,
                COALESCE(bd.berat_per_meter, 0) as berat_per_meter
            FROM tr_spk_material_detail d
            LEFT JOIN ms_bom_header bh ON bh.id_produk = d.id_produk_fg AND bh.is_delete = 0
            LEFT JOIN ms_bom_detail bd ON bd.id_bom = bh.id AND (bd.no_uniq_id = d.no_uniq_id OR d.no_uniq_id IS NULL) AND bd.is_delete = 0
            LEFT JOIN new_inventory_4 m ON (m.code_lv4 = bd.id_material OR m.id = bd.id_material)
            WHERE d.id_spk = ?
            GROUP BY d.id
            ORDER BY d.urut ASC
        ";
        return $this->db->query($sql, [(int) $id_spk])->result_array();
    }

    // ---------------------------------------------------------------
    // MASTER DATA LOOKUP
    // ---------------------------------------------------------------

    /**
     * Get daftar shift aktif dari master_shift
     * WHERE deleted_date IS NULL
     *
     * @return array Array of shift records (id, nama_shift)
     */
    public function get_active_shifts()
    {
        $this->db->select('id, nama_shift');
        $this->db->from('master_shift');
        $this->db->where('deleted_date IS NULL', null, false);
        return $this->db->get()->result_array();
    }

    /**
     * Get daftar produk finished goods untuk dropdown
     * Dari product_lvl_4 WHERE status aktif AND deleted_date IS NULL
     *
     * @param string|null $search Optional search keyword for filtering
     * @return array Array of product records (code_lv4, nama)
     */
    public function get_produk_fg_list($search = null)
    {
        // Hanya tampilkan produk yang:
        // 1. Punya BOM aktif
        // 2. Minimal 1 material BOM-nya tersedia di warehouse_stock_coil yang punya id_pack
        $where_search = '';
        if (!empty($search)) {
            $s = $this->db->escape_like_str($search);
            $where_search = " AND (p.nama LIKE '%{$s}%' OR p.code_lv4 LIKE '%{$s}%')";
        }

        $sql = "
            SELECT DISTINCT p.code_lv4, p.nama
            FROM product_lvl_4 p
            JOIN ms_bom_header bh ON bh.id_produk = p.code_lv4 AND bh.is_delete = 0
            JOIN ms_bom_detail bd ON bd.id_bom = bh.id AND bd.is_delete = 0
            WHERE p.status = 1
              AND p.deleted_date IS NULL
              AND EXISTS (
                  SELECT 1 FROM warehouse_stock_coil wsc
                  WHERE wsc.id_material = bd.id_material COLLATE utf8mb4_general_ci
                    AND wsc.id_pack IS NOT NULL
                    AND wsc.status = 1
              )
              {$where_search}
            ORDER BY p.nama ASC
            LIMIT 50
        ";

        return $this->db->query($sql)->result_array();
    }

    /**
     * Get berat per unit produk dari product_lvl_4
     *
     * @param string $id_produk code_lv4 produk
     * @return mixed Weight value atau null
     */
    public function get_produk_weight($id_produk)
    {
        $this->db->select('weight');
        $this->db->from('product_lvl_4');
        $this->db->where('code_lv4', $id_produk);
        $row = $this->db->get()->row();
        return $row ? $row->weight : null;
    }

    /**
     * Get daftar varian BOM produk beserta ketebalan material
     *
     * @param string $id_produk code_lv4 produk
     * @return array Array of BOM variant records (no_uniq_id, id_material, nm_material, thickness, width, berat_per_meter)
     */
    public function get_bom_variants($id_produk)
    {
        $sql = "
            SELECT 
                bd.id as bom_detail_id,
                bd.id_bom,
                COALESCE(bd.no_uniq_id, CONCAT('Type ', LPAD(bd.id_bom, 3, '0'), '.', IF(bd.urut > 0, bd.urut, bd.id))) as no_uniq_id,
                bd.id_material,
                bd.nm_material,
                COALESCE(m.thickness, 0) as thickness,
                COALESCE(m.width, 0) as width,
                COALESCE(bd.berat_per_meter, 0) as berat_per_meter
            FROM ms_bom_header bh
            JOIN ms_bom_detail bd ON bd.id_bom = bh.id
            LEFT JOIN new_inventory_4 m ON (m.code_lv4 = bd.id_material OR m.id = bd.id_material)
            WHERE bh.id_produk = ? AND bh.is_delete = 0 AND bd.is_delete = 0
            ORDER BY bd.urut ASC, bd.id ASC
        ";
        return $this->db->query($sql, [$id_produk])->result_array();
    }

    // ---------------------------------------------------------------
    // BOM & MATERIAL
    // ---------------------------------------------------------------

    /**
     * Get daftar material dari BOM beserta kebutuhan qty dan stok gudang
     * JOIN ms_bom_header + ms_bom_detail, hitung qty_needed = bom_qty × target_qty
     * LEFT JOIN warehouse_stock untuk stok WIP dan Gudang Produksi
     *
     * @param string      $id_produk  ID produk (code_lv4/id_produk)
     * @param int         $target_qty Target quantity produksi
     * @param string|null $no_uniq_id Varian BOM tertentu (opsional)
     * @return array Array of material records dengan qty_needed, stok_wip, stok_produksi
     */
    public function get_bom_materials($id_produk, $target_qty, $no_uniq_id = null)
    {
        $params = [$target_qty, $id_produk];
        $where_variant = '';
        if (!empty($no_uniq_id)) {
            $where_variant = " AND bd.no_uniq_id = ?";
            $params[] = $no_uniq_id;
        }

        $sql = "SELECT 
            bd.id_material, 
            bd.nm_material, 
            COALESCE(bd.no_uniq_id, CONCAT('Type ', LPAD(bd.id_bom, 3, '0'), '.', IF(bd.urut > 0, bd.urut, bd.id))) as no_uniq_id,
            COALESCE(m.thickness, 0) as thickness,
            COALESCE(bd.berat_per_meter, 0) as berat_per_meter,
            ROUND(bd.qty * ?, 4) as qty_needed,
            bd.id_unit,
            bd.nm_unit,
            COALESCE((SELECT SUM(ws.qty_stock) FROM warehouse_stock ws WHERE ws.code_lv4 = bd.id_material COLLATE utf8mb4_general_ci AND ws.kd_gudang = 'WIP'), 0) as stok_wip,
            COALESCE((SELECT SUM(ws2.qty_stock) FROM warehouse_stock ws2 WHERE ws2.code_lv4 = bd.id_material COLLATE utf8mb4_general_ci AND ws2.kd_gudang = 'PRO'), 0) as stok_produksi,
            (SELECT COUNT(DISTINCT wsc.id_pack) FROM warehouse_stock_coil wsc WHERE wsc.id_material = bd.id_material COLLATE utf8mb4_general_ci AND wsc.id_pack IS NOT NULL AND wsc.status = 1) as pack_count
        FROM ms_bom_header bh
        JOIN ms_bom_detail bd ON bd.id_bom = bh.id
        LEFT JOIN new_inventory_4 m ON (m.code_lv4 = bd.id_material OR m.id = bd.id_material)
        WHERE bh.id_produk = ? AND bh.is_delete = 0 AND bd.is_delete = 0
        {$where_variant}
        ORDER BY bd.urut ASC, bd.nm_material ASC";

        return $this->db->query($sql, $params)->result_array();
    }

    /**
     * Cek apakah produk memiliki BOM aktif
     * Query ms_bom_header WHERE id_produk AND is_delete = 0
     *
     * @param string $id_produk ID produk
     * @return bool True jika BOM ada, false jika tidak
     */
    public function has_bom($id_produk)
    {
        $count = $this->db->where('id_produk', $id_produk)
                          ->where('is_delete', 0)
                          ->count_all_results('ms_bom_header');
        return $count > 0;
    }

    /**
     * Get BOM detail materials untuk warehouse request
     * JOIN ms_bom_detail dengan ms_bom_header berdasarkan id_produk
     *
     * @param string $id_produk ID produk (code_lv4/id_produk)
     * @return array Array of material records (id_material, nm_material, qty, id_unit, nm_unit)
     */
    public function get_bom_details_for_request($id_produk)
    {
        $this->db->select('bd.id_material, bd.nm_material, bd.qty, bd.id_unit, bd.nm_unit');
        $this->db->from('ms_bom_detail bd');
        $this->db->join('ms_bom_header bh', 'bh.id = bd.id_bom');
        $this->db->where('bh.id_produk', $id_produk);
        $this->db->where('bh.is_delete', 0);
        $this->db->where('bd.is_delete', 0);
        return $this->db->get()->result_array();
    }

    // ---------------------------------------------------------------
    // STATUS MANAGEMENT
    // ---------------------------------------------------------------

    /**
     * Update status SPK di tr_spk_material_header
     * Pure update query — validasi workflow dilakukan di controller
     *
     * @param string $spk_no Nomor SPK
     * @param array  $data   Array berisi status, updated_by, updated_at
     * @return bool Update result
     */
    public function update_spk_status($spk_no, $data, $id_spk = null, $expected_status = null)
    {
        $this->db->trans_begin();
        $spk = $this->db->query("SELECT * FROM tr_spk_material_header WHERE spk_no = ? AND (id = ? OR ? IS NULL) AND is_delete = 0 AND status <> 'Cancelled' FOR UPDATE", [$spk_no, $id_spk, $id_spk])->row_array();
        if (!$spk || ($expected_status !== null && $spk['status'] !== $expected_status)) {
            $this->db->trans_rollback();
            return false;
        }

        $updated = $this->update_spk_header((int) $spk['id'], $data);

        // SPK Coil milik SPK yang dibatalkan tidak boleh menahan coil/pack.
        if ($updated && ($data['status'] ?? '') === 'Cancelled' && $this->db->table_exists('tr_warehouse_request_header')) {
            $updated = $this->db->where('id_spk', (int) $spk['id'])
                ->where_in('status', ['Pending', 'Material On Load'])
                ->update('tr_warehouse_request_header', ['status' => 'Cancelled']);
        }

        if (!$updated || !$this->db->trans_status()) {
            $this->db->trans_rollback();
            return false;
        }
        $this->db->trans_commit();
        return true;
    }

    /**
     * Get current status SPK aktif
     *
     * @param string $spk_no Nomor SPK
     * @return string|null Status SPK atau null jika tidak ditemukan
     */
    public function get_spk_status($spk_no)
    {
        $row = $this->_active_spk_query()
            ->select('status')
            ->where('spk_no', $spk_no)
            ->get('tr_spk_material_header')
            ->row();
        return $row ? $row->status : null;
    }

    // ---------------------------------------------------------------
    // RELEASE SPK & DATATABLES FILTERING
    // ---------------------------------------------------------------

    /**
     * Release SPK: ubah status dari belum rilis menjadi 'Released'
     * Dilakukan di modul spk_material oleh tim Produksi / PPIC
     *
     * @param string $spk_no
     * @param int    $user_id
     * @return array
     */
    public function release_spk($spk_no, $user_id, $id_spk = null)
    {
        $spk_no = trim((string) $spk_no);
        if ($spk_no === '') {
            return ['status' => false, 'message' => 'Invalid SPK number.'];
        }

        $now = date('Y-m-d H:i:s');
        $this->db->trans_begin();

        $old = $this->db->query(
            "SELECT * FROM tr_spk_material_header
             WHERE spk_no = ? AND is_delete = 0 AND status <> 'Cancelled'
             AND (id = ? OR ? IS NULL)
             ORDER BY id DESC LIMIT 1 FOR UPDATE",
            [$spk_no, $id_spk, $id_spk]
        )->row_array();

        if (!$old) {
            $this->db->trans_rollback();
            return ['status' => false, 'message' => 'SPK "' . $spk_no . '" not found.'];
        }

        if ($old['status'] === 'Released') {
            $this->db->trans_rollback();
            return ['status' => false, 'message' => 'SPK ' . $spk_no . ' already has status Released.'];
        }

        if ($old['status'] === 'Cancelled') {
            $this->db->trans_rollback();
            return ['status' => false, 'message' => 'SPK ' . $spk_no . ' has status Cancelled and cannot be released.'];
        }

        $update_data = [
            'status'     => 'Released',
            'updated_by' => (int) $user_id,
            'updated_at' => $now,
        ];

        $this->db->where('id', (int) $old['id'])->update('tr_spk_material_header', $update_data);

        if ($this->db->trans_status() === FALSE) {
            $this->db->trans_rollback();
            return ['status' => false, 'message' => 'Failed to change SPK status to Released.'];
        }

        $this->db->trans_commit();

        return [
            'status'      => true,
            'message'     => 'SPK ' . $spk_no . ' released successfully.',
            'log_payload' => [
                'old' => $old,
                'new' => array_merge($old ?? [], $update_data ?? []),
            ],
            'counts'      => $this->get_status_counts(),
        ];
    }

    /**
     * Hitung jumlah SPK per tab status: waiting, released, all
     *
     * @return array
     */
    public function get_status_counts()
    {
        $sql = "SELECT
                    SUM(CASE WHEN h.status IN ('Material Requested', 'Material On Load', 'Material Confirmed') THEN 1 ELSE 0 END) as waiting_count,
                    SUM(CASE WHEN h.status = 'Released' AND NOT EXISTS (
                        SELECT 1 FROM production_reports pr
                        JOIN tr_spk_material_detail d2 ON d2.id = pr.id_tr_spk_detail
                        WHERE d2.id_spk = h.id AND pr.status_draft = 0 AND pr.created_at >= h.created_at
                    ) THEN 1 ELSE 0 END) as released_count,
                    SUM(CASE WHEN h.status = 'Released' AND EXISTS (
                        SELECT 1 FROM production_reports pr
                        JOIN tr_spk_material_detail d2 ON d2.id = pr.id_tr_spk_detail
                        WHERE d2.id_spk = h.id AND pr.status_draft = 0 AND pr.created_at >= h.created_at
                    ) THEN 1 ELSE 0 END) as closed_count,
                    SUM(CASE WHEN h.status IN ('Material Requested', 'Material On Load', 'Material Confirmed', 'Released') THEN 1 ELSE 0 END) as all_count
                FROM tr_spk_material_header h WHERE h.is_delete = 0 AND h.status <> 'Cancelled'";
        $row = $this->db->query($sql)->row_array();

        return [
            'waiting'  => (int) (isset($row['waiting_count']) ? $row['waiting_count'] : 0),
            'released' => (int) (isset($row['released_count']) ? $row['released_count'] : 0),
            'closed'   => (int) (isset($row['closed_count']) ? $row['closed_count'] : 0),
            'all'      => (int) (isset($row['all_count']) ? $row['all_count'] : 0),
        ];
    }

    /**
     * Get daftar SPK Material dengan filter status tab untuk DataTables server-side
     *
     * @param string $search
     * @param int    $start
     * @param int    $length
     * @param string $order_by
     * @param string $order_dir
     * @param string $status_filter
     * @return array
     */
    public function get_spk_list_filtered($search, $start, $length, $order_by, $order_dir, $status_filter = 'waiting')
    {
        $this->db->select("
            h.*,
            (SELECT COUNT(*) FROM tr_spk_material_detail d WHERE d.id_spk = h.id) as detail_count,
            (SELECT pr.status_draft
             FROM production_reports pr
             JOIN tr_spk_material_detail d2 ON d2.id = pr.id_tr_spk_detail
             WHERE d2.id_spk = h.id AND pr.created_at >= h.created_at
             ORDER BY pr.id DESC LIMIT 1) as pr_status_draft
        ", false);
        $this->db->from('tr_spk_material_header h');
        $this->db->where('h.is_delete', 0);
        $this->db->where('h.status <>', 'Cancelled');

        if ($status_filter === 'released') {
            $this->db->where('h.status', 'Released');
            $this->db->where("NOT EXISTS (
                SELECT 1 FROM production_reports pr
                JOIN tr_spk_material_detail d2 ON d2.id = pr.id_tr_spk_detail
                WHERE d2.id_spk = h.id AND pr.status_draft = 0 AND pr.created_at >= h.created_at
            )", null, false);
        } elseif ($status_filter === 'closed') {
            $this->db->where('h.status', 'Released');
            $this->db->where("EXISTS (
                SELECT 1 FROM production_reports pr
                JOIN tr_spk_material_detail d2 ON d2.id = pr.id_tr_spk_detail
                WHERE d2.id_spk = h.id AND pr.status_draft = 0 AND pr.created_at >= h.created_at
            )", null, false);
        } elseif ($status_filter === 'all') {
            $this->db->where_in('h.status', ['Material Requested', 'Material On Load', 'Material Confirmed', 'Released']);
        } else {
            // Waiting: belum dirilis
            $this->db->where_in('h.status', ['Material Requested', 'Material On Load', 'Material Confirmed']);
        }

        if (!empty($search)) {
            $this->db->group_start();
            $this->db->like('h.spk_no', $search);
            $this->db->or_like('h.shift_names', $search);
            $this->db->or_like('h.status', $search);
            $this->db->group_end();
        }

        $this->db->order_by($order_by, $order_dir);
        $this->db->limit($length, $start);

        return $this->db->get()->result_array();
    }

    /**
     * Count total SPK Material filtered untuk DataTables recordsFiltered
     *
     * @param string $search
     * @param string $status_filter
     * @return int
     */
    public function count_spk_filtered($search, $status_filter = 'waiting')
    {
        $this->db->from('tr_spk_material_header h');
        $this->db->where('h.is_delete', 0);
        $this->db->where('h.status <>', 'Cancelled');

        if ($status_filter === 'released') {
            $this->db->where('h.status', 'Released');
            $this->db->where("NOT EXISTS (
                SELECT 1 FROM production_reports pr
                JOIN tr_spk_material_detail d2 ON d2.id = pr.id_tr_spk_detail
                WHERE d2.id_spk = h.id AND pr.status_draft = 0 AND pr.created_at >= h.created_at
            )", null, false);
        } elseif ($status_filter === 'closed') {
            $this->db->where('h.status', 'Released');
            $this->db->where("EXISTS (
                SELECT 1 FROM production_reports pr
                JOIN tr_spk_material_detail d2 ON d2.id = pr.id_tr_spk_detail
                WHERE d2.id_spk = h.id AND pr.status_draft = 0 AND pr.created_at >= h.created_at
            )", null, false);
        } elseif ($status_filter === 'all') {
            $this->db->where_in('h.status', ['Material Requested', 'Material On Load', 'Material Confirmed', 'Released']);
        } else {
            $this->db->where_in('h.status', ['Material Requested', 'Material On Load', 'Material Confirmed']);
        }

        if (!empty($search)) {
            $this->db->group_start();
            $this->db->like('h.spk_no', $search);
            $this->db->or_like('h.shift_names', $search);
            $this->db->or_like('h.status', $search);
            $this->db->group_end();
        }

        return $this->db->count_all_results();
    }
}
