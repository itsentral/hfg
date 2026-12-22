<?php if (!defined('BASEPATH')) exit('No direct script access allowed');

class New_ros_model extends BF_Model
{
    protected $table_name    = 'tr_ros_header';
    protected $key           = 'id';
    protected $created_field = 'created_on';
    protected $modified_field = 'modified_on';
    protected $date_format   = 'datetime';
    protected $log_user      = true;
    private $pack_counter_locked = false;

    public function __construct()
    {
        parent::__construct();
    }

    /**
     * Generate nomor ROS baru: NROS-MM-YY-000001
     */
    public function generate_no_ros()
    {
        $prefix = 'NROS-' . date('m-y');
        $row = $this->db->query("SELECT MAX(id) AS max_id FROM tr_ros_header WHERE id LIKE '%" . $prefix . "%'")->row();
        $urutan = 0;
        if ($row && $row->max_id) {
            $urutan = (int) substr((string) $row->max_id, 11, 6);
        }
        $urutan++;
        return $prefix . '-' . sprintf("%06d", $urutan);
    }

    /**
     * DataTables server-side untuk list ROS
     */
    // public function get_datatables()
    // {
    //     $requestData = $_REQUEST;
    //     $search      = $requestData['search']['value'];
    //     $col_index   = $requestData['order'][0]['column'];
    //     $col_dir     = $requestData['order'][0]['dir'];
    //     $start       = $requestData['start'];
    //     $length      = $requestData['length'];

    //     $columns_order = [0 => 'a.id', 1 => 'a.id', 2 => 'a.no_po', 3 => 'a.nm_supplier', 4 => 'a.nilai_po_pib_rp'];

    //     $where = "1=1";
    //     if ($search) {
    //         $like = $this->db->escape_like_str($search);
    //         $where .= " AND (a.id LIKE '%{$like}%' OR a.no_po LIKE '%{$like}%' OR a.nm_supplier LIKE '%{$like}%' OR b.no_surat LIKE '%{$like}%')";
    //     }

    //     $sql_base = "
    //         SELECT a.*, b.no_surat
    //         FROM tr_ros_header a
    //         LEFT JOIN tr_purchase_order b ON b.no_po = a.no_po
    //         WHERE {$where}
    //     ";

    //     $totalData     = $this->db->query($sql_base)->num_rows();
    //     $totalFiltered = $totalData;

    //     $order_col = isset($columns_order[$col_index]) ? $columns_order[$col_index] : 'a.created_on';
    //     $sql = $sql_base . " ORDER BY a.created_on DESC, {$order_col} {$col_dir} LIMIT {$start}, {$length}";
    //     $query = $this->db->query($sql);

    //     return [
    //         'totalData'     => $totalData,
    //         'totalFiltered' => $totalFiltered,
    //         'query'         => $query
    //     ];
    // }

    public function get_datatables($tab = 'draft')
    {
        $requestData = $_REQUEST;
        $search      = $requestData['search']['value'];
        $col_index   = $requestData['order'][0]['column'];
        $col_dir     = $requestData['order'][0]['dir'];
        $start       = $requestData['start'];
        $length      = $requestData['length'];

        $columns_order = [
            0 => 'a.id',
            1 => 'a.id',
            2 => 'a.no_po',
            3 => 'a.nm_supplier',
            4 => 'a.nilai_po_pib_rp'
        ];

        // Filter status berdasarkan tab
        // - open              : status = 0 (draft, belum di-close)
        // - payment_process   : status = 1 & status_payment = proses_payment (Import menunggu pembayaran)
        // - payment_completed : status = 1 & status_payment = close (Lokal / Import lunas)
        // (nilai lama 'draft'/'close' tetap didukung untuk kompatibilitas)
        if ($tab === 'open' || $tab === 'draft') {
            $where = "a.status = '0'";
        } elseif ($tab === 'payment_process') {
            $where = "a.status = '1' AND a.status_payment = 'proses_payment'";
        } elseif ($tab === 'payment_completed') {
            $where = "a.status = '1' AND a.status_payment = 'close'";
        } else {
            // fallback ('close' lama) → semua yang sudah final
            $where = "a.status = '1'";
        }

        if ($search) {
            $like = $this->db->escape_like_str($search);
            $where .= " AND (a.id LIKE '%{$like}%' OR a.no_po LIKE '%{$like}%' OR a.nm_supplier LIKE '%{$like}%' OR b.no_surat LIKE '%{$like}%')";
        }

        $sql_base = "
        SELECT a.*, b.no_surat
        FROM tr_ros_header a
        LEFT JOIN tr_purchase_order b ON b.no_po = a.no_po
        WHERE {$where}
    ";

        $totalData     = $this->db->query($sql_base)->num_rows();
        $totalFiltered = $totalData;

        $order_col = isset($columns_order[$col_index]) ? $columns_order[$col_index] : 'a.created_on';
        $sql = $sql_base . " ORDER BY a.created_on DESC, {$order_col} {$col_dir} LIMIT {$start}, {$length}";
        $query = $this->db->query($sql);

        return [
            'totalData'     => $totalData,
            'totalFiltered' => $totalFiltered,
            'query'         => $query
        ];
    }

    /**
     * Ambil list PO yang belum dipakai di New ROS
     */
    public function list_available_po()
    {
        return $this->db->query("
            SELECT a.no_po, a.no_surat, a.id_suplier, b.nama as nm_supplier
            FROM tr_purchase_order a
            LEFT JOIN new_supplier b ON b.kode_supplier = a.id_suplier
            LEFT JOIN tr_ros_header c ON c.no_po = a.no_po
            WHERE a.status = 2
            AND c.id IS NULL
            ORDER BY a.no_po DESC
        ")->result_array();
    }

    /**
     * Ambil detail material dari PO
     */
    public function get_po_materials($no_po)
    {
        return $this->db->query("
            SELECT 
                a.id as id_po_detail,
                a.idmaterial,
                a.namamaterial as nm_barang,
                c.trade_name as nm_alias,
                c.nama as nm_erp,
                a.qty as kg_unit,
                a.hargasatuan as unit_price_usd,
                a.jumlahharga as total_value_usd,
                c.hscode as hscode_id,
                b.matauang as currency,
                b.id_suplier
            FROM dt_trans_po a
            LEFT JOIN tr_purchase_order b ON b.no_po = a.no_po
            LEFT JOIN new_inventory_4 c ON c.code_lv4 = a.idmaterial OR c.id = a.idmaterial
            WHERE a.no_po = ?
            ORDER BY a.id ASC
        ", [$no_po])->result_array();
    }

    /**
     * Resolve a packing-list row to one PO detail. Shared aliases must never
     * select whichever material happens to appear first.
     */
    public function match_packing_material(array $materials, $idPoDetail, $originalName, $aliasName)
    {
        $normalize = static function ($value) {
            return strtolower(trim((string) $value));
        };
        $id = $normalize($idPoDetail);
        if ($id !== '') {
            $matches = array_filter($materials, static function ($material) use ($id) {
                return (string) $material['id_po_detail'] === $id;
            });
            return count($matches) === 1 ? reset($matches) : null;
        }

        foreach ([[$originalName, ['nm_barang']], [$originalName, ['nm_erp']], [$aliasName, ['nm_alias', 'nm_barang', 'nm_erp']]] as $candidate) {
            $name = $normalize($candidate[0]);
            if ($name === '') continue;
            $matches = array_filter($materials, static function ($material) use ($name, $candidate, $normalize) {
                foreach ($candidate[1] as $field) {
                    if ($normalize($material[$field] ?? '') === $name) return true;
                }
                return false;
            });
            if ($matches) return count($matches) === 1 ? reset($matches) : null;
        }
        return null;
    }

    public function packing_coil_field_errors(array $coil, $require_internal = true)
    {
        $errors = [];
        $number = static function ($value) {
            $value = is_scalar($value) ? str_replace(',', '', trim((string) $value)) : '';
            return is_numeric($value) && is_finite((float) $value) ? (float) $value : null;
        };
        if (!is_scalar($coil['no_coil'] ?? null) || trim((string) $coil['no_coil']) === '') {
            $errors[] = 'Coil No. is required';
        }
        if ($require_internal && (!is_scalar($coil['kode_internal'] ?? null) || trim((string) $coil['kode_internal']) === '')) {
            $errors[] = 'Internal Code is required';
        }
        foreach (['berat_bersih' => 'N.W.', 'berat_kotor' => 'G.W.', 'panjang' => 'Length', 'bpm' => 'BPM'] as $key => $label) {
            if ($number($coil[$key] ?? null) <= 0) {
                $errors[] = $label . ' must be greater than zero';
            }
        }
        if ($number($coil['berat_kotor'] ?? null) < $number($coil['berat_bersih'] ?? null)) {
            $errors[] = 'G.W. must be at least N.W.';
        }
        foreach (['qty_roll' => 'Qty Roll', 'pack_no' => 'Pack'] as $key => $label) {
            $raw = is_scalar($coil[$key] ?? null) ? trim((string) $coil[$key]) : '';
            $value = is_numeric($raw) ? (float) $raw : null;
            if ($value === null || !is_finite($value) || $value < 1 || floor($value) !== $value || $value > 2147483647) {
                $errors[] = $label . ' must be a positive integer';
            }
        }
        return $errors;
    }

    /**
     * A single set of packing-list checks for upload, draft save, close and list status.
     * Only physical coils contribute to the net weight.
     */
    public function packing_list_validation(array $materials)
    {
        $errors = [];
        $internal_codes = [];
        $record_count = 0;
        $total_po = 0;
        $total_net = 0;
        foreach ($materials as $material) {
            $label = ($material['id_barang'] ?? $material['idmaterial'] ?? $material['id_po_detail'] ?? '-') .
                ' (' . ($material['nm_barang'] ?? '') . ')';
            $coils = $material['coil'] ?? $material['coils'] ?? [];
            if (!is_array($coils)) {
                $record_count++;
                $errors[] = 'Invalid coil data for material ' . $label . '.';
                continue;
            }
            $record_count += count($coils);
            $total_po += (float) ($material['kg_unit'] ?? 0);
            $net = 0;
            $physical_count = 0;
            $by_number = [];
            $children = [];
            foreach ($coils as $coil) {
                if (!is_array($coil)) {
                    $errors[] = 'Invalid coil row for material ' . $label . '.';
                    continue;
                }
                $name = is_scalar($coil['no_coil'] ?? null) ? trim((string) $coil['no_coil']) : '';
                $key = strtolower($name);
                $context = 'Material ' . $label . ', coil ' . ($name !== '' ? $name : '(blank)');
                if (!empty($coil['excel_row'])) $context = 'Excel row ' . $coil['excel_row'] . ' - ' . $context;
                $field_errors = $this->packing_coil_field_errors($coil);
                if ($field_errors) $errors[] = $context . ': ' . implode('; ', $field_errors) . '.';

                if ($key !== '') {
                    if (isset($by_number[$key])) $errors[] = $context . ': duplicate Coil No. for this material.';
                    $by_number[$key] = $coil;
                }
                $code = is_scalar($coil['kode_internal'] ?? null) ? strtolower(trim((string) $coil['kode_internal'])) : '';
                if ($code !== '') {
                    if (isset($internal_codes[$code])) $errors[] = $context . ': duplicate Internal Code in this ROS.';
                    $internal_codes[$code] = true;
                }

                if (isset($coil['pack_ros']) && (string) $coil['pack_ros'] !== (string) ($material['id_ros'] ?? '')) {
                    $errors[] = $context . ': pack belongs to a different ROS.';
                }
                $baby_flag = (string) ($coil['is_baby_coil'] ?? '');
                if (!in_array($baby_flag, ['0', '1'], true)) $errors[] = $context . ': invalid baby coil flag.';
                $qty = (int) ($coil['qty_roll'] ?? 0);
                if ($baby_flag === '1') {
                    $last_dash = strrpos($name, '-');
                    $parent_key = $last_dash === false ? '' : strtolower(substr($name, 0, $last_dash));
                    $children[$parent_key][] = $coil;
                    if ($qty !== 1) $errors[] = $context . ': baby coil Qty Roll must be 1.';
                }
                if ($baby_flag !== '0' || $qty <= 1) {
                    $physical_count++;
                    $net += (float) str_replace(',', '', (string) ($coil['berat_bersih'] ?? 0));
                }
            }
            foreach ($children as $parent_key => $baby_coils) {
                $mother = $by_number[$parent_key] ?? null;
                if (!$mother || (int) $mother['is_baby_coil'] !== 0 || (int) $mother['qty_roll'] <= 1) {
                    $errors[] = 'Material ' . $label . ': baby coil ' . ($baby_coils[0]['no_coil'] ?? '-') . ' has no valid mother coil.';
                    continue;
                }
                $baby_net = 0;
                $baby_gross = 0;
                foreach ($baby_coils as $baby) {
                    if ((string) ($baby['pack_no'] ?? '') !== (string) ($mother['pack_no'] ?? '')
                        || (array_key_exists('parent_coil_id', $baby) && (string) $baby['parent_coil_id'] !== (string) ($mother['id'] ?? ''))) {
                        $errors[] = 'Material ' . $label . ', coil ' . $baby['no_coil'] . ': invalid mother coil or pack link.';
                    }
                    $baby_net += (float) str_replace(',', '', (string) ($baby['berat_bersih'] ?? 0));
                    $baby_gross += (float) str_replace(',', '', (string) ($baby['berat_kotor'] ?? 0));
                }
                if (abs($baby_net - (float) str_replace(',', '', (string) ($mother['berat_bersih'] ?? 0))) >= 0.01
                    || abs($baby_gross - (float) str_replace(',', '', (string) ($mother['berat_kotor'] ?? 0))) >= 0.01) {
                    $errors[] = 'Material ' . $label . ', mother coil ' . $mother['no_coil'] . ': baby coil weights differ from mother coil.';
                }
            }
            foreach ($by_number as $key => $coil) {
                if ((int) ($coil['is_baby_coil'] ?? 0) === 0 && (int) ($coil['qty_roll'] ?? 0) > 1) {
                    if (count($children[$key] ?? []) !== (int) $coil['qty_roll']) {
                        $errors[] = 'Material ' . $label . ', coil ' . $coil['no_coil'] . ': baby coil count must equal Qty Roll.';
                    }
                }
            }
            $total_net += $net;
            if ($physical_count === 0) {
                $errors[] = 'Upload packing list data for material ' . $label . '.';
            } elseif (abs($net - (float) ($material['kg_unit'] ?? 0)) >= 0.01) {
                $errors[] = 'Material ' . $label . ': N.W. ' . number_format($net, 4) .
                    ' kg differs from PO ' . number_format((float) ($material['kg_unit'] ?? 0), 4) . ' kg.';
            }
        }

        if (!$materials) $errors[] = 'At least one PO material is required.';
        if ($record_count > 0 && abs($total_net - $total_po) >= 0.01) {
            $errors[] = 'Total packing list N.W. must match the total PO weight.';
        }
        return [
            'status' => $record_count === 0 ? 'not_uploaded' : ($errors ? 'incomplete' : 'complete'),
            'errors' => $errors,
            'record_count' => $record_count,
            'net_weight' => $total_net,
        ];
    }

    public function get_materials_with_coils(array $ros_ids)
    {
        if (!$ros_ids) return [];
        $materials = $this->db->where_in('id_ros', $ros_ids)->get('tr_ros_material')->result_array();
        if (!$materials) return [];
        $coils = $this->db->select('c.*, p.pack_no, p.id_ros AS pack_ros')
            ->from('tr_ros_material_coil c')
            ->join('tr_ros_pack p', 'p.id = c.id_ros_pack', 'left')
            ->where_in('c.id_ros_material', array_column($materials, 'id'))
            ->order_by('c.id', 'ASC')->get()->result_array();
        $by_material = [];
        foreach ($coils as $coil) $by_material[$coil['id_ros_material']][] = $coil;
        $by_ros = [];
        foreach ($materials as $material) {
            $material['coils'] = $by_material[$material['id']] ?? [];
            $by_ros[$material['id_ros']][] = $material;
        }
        return $by_ros;
    }

    public function get_packing_list_statuses(array $ros_ids)
    {
        $data = $this->get_materials_with_coils($ros_ids);
        $statuses = [];
        foreach ($ros_ids as $id) {
            $statuses[$id] = $this->packing_list_validation($data[$id] ?? []);
        }
        return $statuses;
    }

    // Only persisted draft values may establish a replacement link, never Excel or POST values.
    public function resolve_draft_references(array $stored, array $poItems)
    {
        $resolved = [];
        $used = [];
        foreach ($stored as $row) {
            $id = (string) $row['id_po_detail'];
            $code = (string) $row['id_barang'];
            if (!ctype_digit($id) || (int) $id < 1 || $code === '') {
                throw new InvalidArgumentException('A saved material has an incomplete PO reference. Contact Purchasing.');
            }
            if (isset($resolved[$id])) {
                throw new InvalidArgumentException("Duplicate saved PO detail $id. Contact Purchasing.");
            }
            $item = $poItems[$id] ?? null;
            if (!$item) {
                $matches = array_filter($poItems, static function ($candidate) use ($code) {
                    return (string) $candidate['idmaterial'] === $code;
                });
                if (count($matches) !== 1) {
                    throw new InvalidArgumentException("PO detail $id is missing. No unique replacement for $code. Contact Purchasing.");
                }
                $item = reset($matches);
                foreach (['kg_unit', 'unit_price_usd', 'total_value_usd'] as $field) {
                    if (!is_numeric($row[$field]) || !is_numeric($item[$field])
                        || $row[$field] != $item[$field]) {
                        throw new InvalidArgumentException("PO detail $id is missing and $field differs for $code. Contact Purchasing.");
                    }
                }
            }
            $target = $item['id_po_detail'];
            if ((string) $item['idmaterial'] !== $code) {
                throw new InvalidArgumentException("PO detail $id no longer matches $code. Contact Purchasing.");
            }
            if (isset($used[$target])) {
                throw new InvalidArgumentException("Multiple saved materials refer to PO detail $target. Contact Purchasing.");
            }
            $used[$target] = true;
            $resolved[$id] = $target;
        }
        return $resolved;
    }

    /**
     * Ambil BM% dari HS Code berdasarkan material dan origin supplier
     * Lookup: new_inventory_4.hscode -> hscode_origin (by supplier country) -> hscode_bm_origin.bm_value
     */
    // public function get_bm_persen($id_material, $id_supplier)
    // {
    //     // Ambil hscode dari material
    //     $material = $this->db->select('hscode')->get_where('new_inventory_4', ['code_lv4' => $id_material])->row();
    //     if (!$material || !$material->hscode) {
    //         // Coba cari by id
    //         $material = $this->db->select('hscode')->get_where('new_inventory_4', ['id' => $id_material])->row();
    //     }
    //     if (!$material || !$material->hscode) return 0;

    //     // Ambil country dari supplier
    //     $supplier = $this->db->select('id_country')->get_where('new_supplier', ['kode_supplier' => $id_supplier])->row();
    //     if (!$supplier || !$supplier->id_country) return 0;

    //     // Cari country id di tabel countries berdasarkan iso3
    //     $country = $this->db->select('id')->get_where('countries', ['country_code' => $supplier->id_country])->row();
    //     if (!$country) {
    //         $country = $this->db->select('id')->get_where('country_all', ['iso3' => $supplier->id_country])->row();
    //     }

    //     $country_id = $country ? $country->id : null;

    //     // Cari hscode_origin
    //     $origin = $this->db->get_where('hscode_origin', [
    //         'hscode_id' => $material->hscode,
    //         'origin_id' => $country_id
    //     ])->row();

    //     if (!$origin) return 0;

    //     // Ambil BM value (ambil yang pertama / BM utama)
    //     $bm = $this->db->select('bm_value')
    //         ->where('hscode_origin_id', $origin->id)
    //         ->order_by('id', 'ASC')
    //         ->get('hscode_bm_origin')
    //         ->row();

    //     return $bm ? (float) $bm->bm_value : 0;
    // }

    public function get_bm_persen($id_material, $id_supplier)
    {
        // 1. Ambil hscode dari material
        $material = $this->db->select('hscode')->get_where('new_inventory_4', ['code_lv4' => $id_material])->row();
        if (!$material || !$material->hscode) {
            $material = $this->db->select('hscode')->get_where('new_inventory_4', ['id' => $id_material])->row();
        }

        if (!$material || !$material->hscode) return 0;

        // 2. Cari hscode_origin TANPA melihat origin_id (Negara)
        // Kita ambil yang pertama ditemukan (limit 1)
        $origin = $this->db->get_where('hscode_origin', [
            'hscode_id' => $material->hscode
        ])->row();

        if (!$origin) return 0;

        // 3. Ambil BM value
        $bm = $this->db->select('bm_value')
            ->where('hscode_origin_id', $origin->id)
            ->order_by('id', 'ASC')
            ->get('hscode_bm_origin')
            ->row();

        return $bm ? (float) $bm->bm_value : 0;
    }

    /**
     * Ambil data header ROS lengkap
     */
    public function get_header($id_ros)
    {
        return $this->db->get_where('tr_ros_header', ['id' => $id_ros])->row_array();
    }

    /**
     * Ambil materials untuk ROS tertentu
     */
    public function get_materials($id_ros)
    {
        return $this->db->get_where('tr_ros_material', ['id_ros' => $id_ros])->result_array();
    }

    /**
     * Ambil coils untuk material tertentu
     */
    public function get_coils($id_ros_material, $with_pack = false)
    {
        if ($with_pack) {
            return $this->db->select('c.*, p.pack_no, parent.no_coil AS parent_no_coil')
                ->from('tr_ros_material_coil c')
                ->join('tr_ros_pack p', 'p.id = c.id_ros_pack', 'left')
                ->join('tr_ros_material_coil parent', 'parent.id = c.parent_coil_id', 'left')
                ->where('c.id_ros_material', $id_ros_material)
                ->order_by('c.id', 'ASC')->get()->result_array();
        }
        return $this->db->get_where('tr_ros_material_coil', ['id_ros_material' => $id_ros_material])->result_array();
    }

    /**
     * Ambil others cost
     */
    public function get_others($id_ros)
    {
        return $this->db->get_where('tr_ros_others', ['id_ros' => $id_ros])->result_array();
    }

    /**
     * Total others cost
     */
    public function get_total_others($id_ros)
    {
        $row = $this->db->select('IFNULL(SUM(nilai), 0) as total')
            ->get_where('tr_ros_others', ['id_ros' => $id_ros])
            ->row();
        return $row ? (float) $row->total : 0;
    }

    /**
     * Serialize all ROS pack creators before they start their transaction.
     * Keep the same database-session lock through commit or rollback.
     */
    public function with_pack_counter_lock(callable $save)
    {
        $db = $this->db;
        if ($this->pack_counter_locked || $db->trans_active()) {
            throw new RuntimeException('The pack counter must be locked before starting a transaction.');
        }

        $lockName = 'hfg_ros_pack_counter_' . hash('sha1', $db->database);
        $debug = $db->db_debug;
        $db->db_debug = false;
        try {
            $result = $db->query('SELECT GET_LOCK(?, 30) AS acquired', [$lockName]);
            if (!$result || (int) ($result->row()->acquired ?? 0) !== 1) {
                throw new DomainException('Another ROS save is in progress. Please try again.');
            }
            $this->pack_counter_locked = true;

            return $save();
        } finally {
            try {
                if ($this->pack_counter_locked) {
                    // Early returns and exceptions must not release the lock
                    // while uncommitted pack rows are still in this session.
                    if ($db->trans_active() && !$db->trans_rollback()) {
                        $db->close();
                    } else {
                        $released = $db->query('SELECT RELEASE_LOCK(?) AS released', [$lockName]);
                        if (!$released || (int) ($released->row()->released ?? 0) !== 1) {
                            $db->close();
                        }
                    }
                }
            } catch (Throwable $e) {
                // Closing the session also rolls back and releases advisory locks.
                $db->close();
                log_message('error', 'ROS pack lock cleanup: ' . $e->getMessage());
            } finally {
                $this->pack_counter_locked = false;
                $db->db_debug = $debug;
            }
        }
    }

    /**
     * Generate a pack code with at least four digits and a counter per YYMM.
     */
    public function generate_pack_code($exclude_codes = [])
    {
        if (!$this->pack_counter_locked || !$this->db->trans_active()) {
            throw new RuntimeException('The pack counter requires an active locked ROS save.');
        }
        $prefix = 'PCK-' . date('ym') . '-';
        $pattern = $prefix . '%';
        $sql = "
            SELECT MAX(CAST(SUBSTRING_INDEX(pack_code, '-', -1) AS DECIMAL(42,0))) AS max_sequence
            FROM (
                SELECT pack_code FROM tr_ros_pack WHERE pack_code LIKE ?
                UNION ALL
                SELECT pack_code FROM warehouse_pack WHERE pack_code LIKE ?
            ) AS combined_packs
            WHERE pack_code REGEXP ?
        ";
        $result = $this->db->query($sql, [$pattern, $pattern, '^' . $prefix . '[0-9]+$']);
        if (!$result) {
            throw new RuntimeException('Could not read the pack counter.');
        }
        $row = $result->row();
        $last = (string) ($row->max_sequence ?? '0');
        $limit = (string) PHP_INT_MAX;
        if (strlen($last) > strlen($limit) || (strlen($last) === strlen($limit) && strcmp($last, $limit) >= 0)) {
            throw new OverflowException('The pack counter exceeds the supported range.');
        }
        $urutan = (int) $last;

        // Safeguard: loop memastikan kode benar-benar belum pernah dipakai di tr_ros_pack, warehouse_pack, maupun exclude_codes
        do {
            if ($urutan >= PHP_INT_MAX) {
                throw new OverflowException('The pack counter exceeds the supported range.');
            }
            $urutan++;
            $candidate = $prefix . sprintf('%04d', $urutan);

            if (!empty($exclude_codes) && in_array($candidate, $exclude_codes ?? [])) {
                continue;
            }

            $in_tr_ros = $this->db->where('pack_code', $candidate)->count_all_results('tr_ros_pack') > 0;
            if ($in_tr_ros) {
                continue;
            }

            $in_wh = $this->db->where('pack_code', $candidate)->count_all_results('warehouse_pack') > 0;
            if ($in_wh) {
                continue;
            }

            break;
        } while (true);

        return $candidate;
    }
}
