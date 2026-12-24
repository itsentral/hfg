<?php
defined('BASEPATH') or exit('No direct script access allowed');

class Asset_reference_model extends CI_Model
{
    public function departments()
    {
        $rows = $this->db->select('id, nama')->where('status', '1')->where('deleted_by', null)
            ->where('deleted_date', null)->where('id <=', 127)->order_by('nama')->get('ms_department')->result_array();
        return array_column($rows, 'nama', 'id');
    }

    public function list_rows(array $master)
    {
        if ($master['table'] === 'costcenter') {
            return $this->db->select('c.*, d.nama AS department_name')->from('costcenter c')
                ->join('ms_department d', 'd.id = c.id_dept', 'left')->order_by('c.nm_costcenter')
                ->get()->result_array();
        }

        return $this->db->order_by($master['label'])->get($master['table'])->result_array();
    }

    public function find(array $master, $id)
    {
        $result = $this->db->get_where($master['table'], [$master['key'] => $id]);
        return $result ? $result->row_array() : null;
    }

    public function save(array $master, array $record, $id, $username)
    {
        $table = $master['table'];
        $key = $master['key'];
        $editing = $id !== null;
        $action = $editing ? 'Edit' : 'Add';
        // Existing master tables do not all enforce unique business identifiers.
        $lock = 'asset_ref_' . sha1($this->db->database . ':' . $table);
        $debug = $this->db->db_debug;
        $this->db->db_debug = false;
        try {
            $result = $this->db->query('SELECT GET_LOCK(?, 5) AS acquired', [$lock]);
            if (!$result || (int) $result->row()->acquired !== 1) {
                return 'Master sedang digunakan. Coba simpan kembali.';
            }

            try {
                $old = $editing ? $this->find($master, $id) : null;
                if ($editing && !$old) {
                    return 'Data master tidak ditemukan.';
                }
                $unique = array_intersect_key($record, array_flip($master['unique']));
                if ($editing) {
                    $this->db->where($key . ' <>', $id);
                }
                $duplicate = $this->db->get_where($table, $unique, 1);
                if (!$duplicate) {
                    return 'Pemeriksaan data master gagal.';
                }
                if ($duplicate->num_rows()) {
                    return 'Kode atau nama kategori tersebut sudah digunakan.';
                }
                if ($table === 'costcenter') {
                    $record = $this->cost_center_record($record, $old, $username);
                }

                $saved = $editing
                    ? $this->db->where($key, $id)->update($table, $record)
                    : $this->db->insert($table, $record);
                if ($saved && !$editing && $key === 'id') {
                    $record[$key] = $this->db->insert_id();
                }
            } finally {
                $this->db->query('SELECT RELEASE_LOCK(?)', [$lock]);
            }
        } finally {
            $this->db->db_debug = $debug;
        }

        $payload = $editing ? ['old' => $old, 'new' => array_replace($old, $record)] : $record;
        write_log($master['title'], $action, ($saved ? 'Simpan berhasil: ' : 'Simpan gagal: ') . $record[$master['label']], $payload, null, $saved ? 1 : 0);
        return $saved ? '' : 'Data master gagal disimpan.';
    }

    private function cost_center_record(array $record, $old, $username)
    {
        $now = date('Y-m-d H:i:s');
        $record['deleted'] = $record['status'] === 'Y' ? 'N' : 'Y';
        unset($record['status']);
        if ($old) {
            $record['updated_by'] = $username;
            $record['updated_date'] = $now;
        } else {
            $record['created_by'] = $username;
            $record['created_date'] = $now;
        }
        if ($record['deleted'] !== ($old['deleted'] ?? 'N')) {
            $record['deleted_by'] = $record['deleted'] === 'Y' ? $username : null;
            $record['deleted_date'] = $record['deleted'] === 'Y' ? $now : null;
        }
        return $record;
    }
}
