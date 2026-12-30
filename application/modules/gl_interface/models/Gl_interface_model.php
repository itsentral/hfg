<?php
if (!defined('BASEPATH')) exit('No direct script access allowed');

class Gl_interface_model extends CI_Model
{
    public function __construct()
    {
        parent::__construct();
    }

    /**
     * DataTable server-side
     */
    public function get_datatable($search = '', $jenis_transaksi = '', $status = '', $start = 0, $length = 25)
    {
        // Total tanpa filter
        $total = $this->db->count_all('gl_interface');

        // Base query
        $this->db->from('gl_interface');

        if (!empty($jenis_transaksi)) {
            $this->db->where('jenis_transaksi', $jenis_transaksi);
        }
        if (!empty($status)) {
            $this->db->where('status', $status);
        }
        $search = is_string($search) ? trim($search) : '';
        if ($search !== '') {
            $referencePattern = $this->db->escape('%' . strtr($search, ['!' => '!!', '%' => '!%', '_' => '!_']) . '%');
            $this->db->group_start();
            $this->db->like('nomor', $search);
            $this->db->or_like('keterangan', $search);
            $this->db->or_like('jenis_transaksi', $search);
            $this->db->or_like('memo', $search);
            $this->db->or_where("EXISTS (
                SELECT 1 FROM gl_interface_detail AS detail
                WHERE detail.id_gl_interface = gl_interface.id
                  AND detail.no_reff LIKE $referencePattern ESCAPE '!'
            )", null, false);
            $this->db->group_end();
        }

        $filtered = $this->db->count_all_results('', false);

        $this->db->order_by('id', 'DESC');
        $this->db->limit($length, $start);
        $rows = $this->db->get()->result_array();

        $references = [];
        if ($rows) {
            $detailReferences = $this->db->select('id_gl_interface, no_reff')->distinct()
                ->where_in('id_gl_interface', array_column($rows, 'id'))
                ->where('no_reff !=', '')
                ->order_by('no_reff')
                ->get('gl_interface_detail')->result_array();
            foreach ($detailReferences as $detail) {
                $reference = trim($detail['no_reff']);
                if ($reference !== '') {
                    $references[$detail['id_gl_interface']][$reference] = $reference;
                }
            }
        }

        foreach ($rows as &$row) {
            $totals = $this->db->select('SUM(debet) as total_debet, SUM(kredit) as total_kredit')
                ->where('id_gl_interface', $row['id'])
                ->get('gl_interface_detail')
                ->row();
            $row['total_debet']  = $totals ? (float) $totals->total_debet : 0;
            $row['total_kredit'] = $totals ? (float) $totals->total_kredit : 0;
            $row['memo_decoded'] = !empty($row['memo']) ? json_decode((string) $row['memo'], true) : [];
            if (isset($references[$row['id']])) {
                $row['no_reff'] = implode(', ', $references[$row['id']]);
            } else {
                $reference = $row['memo_decoded']['no_reff'] ?? '';
                $row['no_reff'] = is_scalar($reference) ? trim((string) $reference) : '';
            }
        }
        unset($row);

        return [
            'total'    => $total,
            'filtered' => $filtered,
            'data'     => $rows,
        ];
    }

    public function get_header($id)
    {
        return $this->db
            ->select('gl_interface.*, users.nm_lengkap')
            ->from('gl_interface')
            ->join('users', 'users.id_user = gl_interface.user_id', 'left')
            ->where('gl_interface.id', $id)
            ->get()
            ->row_array();
    }

    public function get_details($id)
    {
        $details = $this->db->order_by('id')->get_where('gl_interface_detail', ['id_gl_interface' => $id])->result_array();
        if (!$details) {
            return [];
        }

        $accounts = $this->db->select('no_perkiraan, nama')->order_by('kdcab')
            ->where_in('no_perkiraan', array_unique(array_column($details, 'no_perkiraan')))
            ->get('acc_master_coa')->result_array();
        $names = array_column(array_reverse($accounts), 'nama', 'no_perkiraan');
        foreach ($details as &$detail) {
            $detail['nama_coa'] = $names[$detail['no_perkiraan'] ?? ''] ?? null;
        }
        unset($detail);
        return $details;
    }

    /**
     * Ambil daftar jenis_transaksi unik untuk dropdown filter
     */
    public function get_jenis_transaksi_list()
    {
        return $this->db->distinct()
            ->select('jenis_transaksi')
            ->order_by('jenis_transaksi', 'ASC')
            ->get('gl_interface')
            ->result_array();
    }

    public function lock_asset_order($po, $department)
    {
        $mapping = $this->db->get_where('ms_jurnal_mapping', [
            'menu' => 'Incoming Asset', 'action' => 'process_incoming_asset',
        ])->result_array();
        if (count($mapping) !== 1 || empty($mapping[0]['kode_master_jurnal'])) {
            throw new DomainException('Incoming Asset was not saved. Ask Accounting to configure the Incoming Asset journal template and mapping first.');
        }
        $nonPo = substr($po, 0, 3) === 'NPO';
        $table = $nonPo ? 'tran_non_po' : 'tran_po';
        $key = $nonPo ? 'no_non_po' : 'no_po';
        $tables = [$table . '_header', $table . '_detail', 'warehouse_adjustment', 'warehouse_adjustment_detail',
            'warehouse_adjustment_check', 'gl_interface', 'gl_interface_detail'];
        if ($department) $tables[] = 'asset_new';
        $this->load->helper('acc_nomor');
        if (acc_non_transactional_tables($tables)) {
            throw new DomainException('Incoming Asset requires all receipt and journal tables to use InnoDB.');
        }
        $header = $this->db->query("SELECT * FROM {$table}_header WHERE $key = ? FOR UPDATE", [$po])->row_array();
        if (!$header) throw new DomainException('Asset order not found.');
        $details = $this->db->query("SELECT * FROM {$table}_detail WHERE $key = ? FOR UPDATE", [$po])->result_array();
        return [$header, array_column($details, null, 'id')];
    }

    public function asset_receipt_journal($code, $date, $po, array $items)
    {
        $total = 0;
        foreach ($items as $item) {
            $total += $item['unit_price'] * $item['qty'];
        }
        return $this->mapped_journal('Incoming Asset', 'process_incoming_asset', [
            'kode_trans' => $code, 'no_doc' => $code, 'tanggal' => $date, 'no_po' => $po,
            'amount' => $total, 'total_nilai' => $total,
        ]);
    }

    public function mapped_journal($menu, $action, array $source)
    {
        $rows = $this->db->get_where('ms_jurnal_mapping', ['menu' => $menu, 'action' => $action])->result_array();
        if (count($rows) !== 1 || empty($rows[0]['kode_master_jurnal'])) {
            throw new DomainException("Check the journal mapping for $menu / $action.");
        }
        $source['journal_action'] = $action;
        $id = $this->generate_jurnal_dari_template($rows[0]['kode_master_jurnal'], $source);
        if (!$id) {
            throw new DomainException("Failed to create the journal for $menu / $action. Check the template and accounts.");
        }
        $totals = $this->db->query('SELECT SUM(ROUND(debet)) AS d, SUM(ROUND(kredit)) AS k,
            MIN(LEAST(debet, kredit)) AS minimum FROM gl_interface_detail WHERE id_gl_interface = ?', [$id])->row();
        if (!$totals || $totals->minimum < 0 || $totals->d <= 0 || $totals->d != $totals->k) {
            throw new DomainException("Check the amounts and template for $menu / $action. Debit and credit must balance after rounding to rupiah."
                . sprintf(' Debit: %s, credit: %s, difference: %s.', number_format((float) ($totals->d ?? 0)), number_format((float) ($totals->k ?? 0)), number_format((float) ($totals->d ?? 0) - (float) ($totals->k ?? 0))));
        }
        return $id;
    }

    // Keep the full label in the memo even when a server still uses the old VARCHAR(20).
    private function transaction_label($label, $code)
    {
        $width = $this->db->query("SELECT CHARACTER_MAXIMUM_LENGTH AS width FROM information_schema.columns
            WHERE table_schema = DATABASE() AND table_name = 'gl_interface' AND column_name = 'jenis_transaksi'")->row();
        return strlen($label) <= (int) ($width->width ?? 20) ? $label : $code;
    }

    public function generate_jurnal_dari_template($kode_master_jurnal, $data_source)
    {
        $header = $this->db->get_where('acc_master_oto_jurnal_header', [
            'kode_master_jurnal' => $kode_master_jurnal
        ])->row();

        $data_detail = $this->db
            ->order_by('urutan', 'ASC')
            ->get_where('acc_master_oto_jurnal_detail', [
                'kode_master_jurnal' => $kode_master_jurnal
            ])->result();

        if (!$header || empty($data_detail)) {
            log_message('error', "Template jurnal '$kode_master_jurnal' tidak ditemukan atau tidak punya detail");
            return false;
        }

        if (($data_source['journal_action'] ?? '') === 'save_payment_ros_bm') {
            $this->load->helper('ros_bm');
            ros_bm_validate_journal($data_detail, $data_source);
        }

        $tgl_now    = $data_source['tanggal'] ?? $data_source['tgl_bayar'] ?? date('Y-m-d');
        $created_on = date('Y-m-d H:i:s');
        $user_id    = (isset($this->auth)) ? $this->auth->user_id() : 1;
        $nomor_jv   = $this->pending_number();
        $memo_data = [
            'kode_master_jurnal' => $kode_master_jurnal,
            'jenis_transaksi' => $header->jenis_transaksi,
            'action' => $data_source['journal_action'] ?? null,
            'id_supplier'   => $data_source['id_supplier']  ?? ($data_source['id_suplier']   ?? null),
            'nama_supplier' => $data_source['nm_supplier']   ?? ($data_source['nama_supplier'] ?? null),
            'no_reff'       => $data_source['no_doc']        ?? ($data_source['no_po']         ?? null),
            'no_request'    => $data_source['no_request']    ?? null,
            'coaunbill'     => $data_source['coaunbill']      ?? null,
            'totalunbill'   => $data_source['gl_unbill']      ?? null,
            'coaap'         => $data_source['coaap']          ?? null,
            'totalap'       => $data_source['gl_hutang_dagang'] ?? null,
        ];

        if (!empty($data_source['id_receive_invoice'])) {
            $memo_data['id_receive_invoice'] = (int) $data_source['id_receive_invoice'];
        }

        // Freeze the payable accounts used by this template at the time of generation.
        $memo_data['payable_accounts'] = [];
        foreach ($data_detail as $line) {
            // ROS payment templates reuse gl_hutang_dagang for prepaid expenses.
            if (strpos($data_source['journal_action'] ?? '', 'save_payment_ros_') === 0) break;
            if (in_array($line->field, ['gl_unbill', 'gl_unbill_from_ros', 'gl_hutang_dagang'], true)
                || ($line->field === 'jumlah_rupiah' && $line->posisi === 'K' && ($data_source['tipe'] ?? '') === 'dp')) {
                $account = $line->sumber_coa === 'tetap' ? $line->no_perkiraan : ($data_source[$line->field_coa_dinamis ?? ''] ?? null);
                if (!$account) return false;
                $memo_data['payable_accounts'][] = $account;
            }
        }

        // ── Insert Header GL Interface ──
        $inserted = $this->db->insert('gl_interface', [
            'nomor'           => $nomor_jv,
            'tgl'             => $tgl_now,
            'bulan'           => date('m', strtotime((string) $tgl_now)),
            'tahun'           => date('Y', strtotime((string) $tgl_now)),
            'kdcab'           => $data_source['kdcab'] ?? '101',
            'jenis'           => $header->tipe,
            'keterangan'      => $header->keterangan_header,
            'jenis_transaksi' => $this->transaction_label((string) $header->jenis_transaksi, $kode_master_jurnal),
            'status'          => 'pending',
            'user_id'         => $user_id,
            'memo'            => json_encode($memo_data, JSON_THROW_ON_ERROR),
        ]);
        if (!$inserted) {
            return false;
        }
        $id_gl = $this->db->insert_id();

        // ── Insert Detail GL Interface, per baris template ──
        foreach ($data_detail as $row) {
            $nominal = isset($data_source[$row->field]) ? (float) $data_source[$row->field] : 0;

            $nominal_kurs = 0;
            if (!empty($row->field_nominal_kurs) && isset($data_source[$row->field_nominal_kurs])) {
                $nominal_kurs = (float) $data_source[$row->field_nominal_kurs];
            }

            $no_reff = $data_source[$row->field_no_reff ?? ''] ?? null;

            if ($row->sumber_coa === 'tetap') {
                $no_perkiraan = $row->no_perkiraan;
            } else {
                $no_perkiraan = $data_source[$row->field_coa_dinamis ?? ''] ?? null;
            }

            $coa_row  = $this->db->get_where('acc_master_coa', ['no_perkiraan' => $no_perkiraan])->row();
            if (!$coa_row && ($nominal != 0 || $nominal_kurs != 0)) {
                log_message('error', 'Missing account for ' . $kode_master_jurnal . ' / ' . $row->field);
                return false;
            }
            $nama_coa = $coa_row->nama ?? $no_perkiraan;

            // ── FIX: tentukan posisi final (D/K) ──
            // Template mendukung 3 opsi posisi: 'D', 'K', atau 'otomatis'.
            // Untuk 'D'/'K' → posisi tetap sesuai setting template.
            // Untuk 'otomatis' → posisi ditentukan dari TANDA nilai $nominal:
            //     nominal >= 0  → Debet
            //     nominal <  0  → Kredit (nilai disimpan dalam bentuk absolut)
            $posisi_final = $row->posisi;

            if (!in_array($row->posisi, ['D', 'K'], true)) {
                $posisi_final = ($nominal >= 0) ? 'D' : 'K';
                $nominal      = abs($nominal);
                $nominal_kurs = abs($nominal_kurs);
            }

            $inserted = $this->db->insert('gl_interface_detail', [
                'id_gl_interface' => $id_gl,
                'no_batch'        => $nomor_jv,
                'tipe'            => $header->tipe,
                'tanggal'         => $tgl_now,
                'no_perkiraan'    => $no_perkiraan,
                'keterangan'      => $nama_coa . ' | ' . $row->keterangan,
                'no_reff'         => $no_reff,
                'debet'           => ($posisi_final === 'D') ? $nominal : 0,
                'kredit'          => ($posisi_final === 'K') ? $nominal : 0,
                'debet_kurs'      => ($posisi_final === 'D') ? $nominal_kurs : 0,
                'kredit_kurs'     => ($posisi_final === 'K') ? $nominal_kurs : 0,
                'created_at'      => $created_on,
            ]);
            if (!$inserted) {
                return false;
            }
        }

        return $id_gl;
    }

    /**
     * Buat entri gl_interface + gl_interface_detail secara langsung (untuk transaksi Non-PO tanpa template tetap).
     */
    public function create_manual_jurnal(array $header_data, array $detail_rows)
    {
        if (empty($detail_rows)) {
            return false;
        }

        $tgl_now    = $header_data['tgl'] ?? date('Y-m-d');
        $jenis      = $header_data['jenis'] ?? 'BUK';
        $user_id    = (isset($this->auth)) ? $this->auth->user_id() : 1;
        $nomor_jv   = $header_data['nomor'] ?? $this->pending_number();

        $inserted = $this->db->insert('gl_interface', [
            'nomor'           => $nomor_jv,
            'tgl'             => $tgl_now,
            'jml'             => (float) ($header_data['jml'] ?? 0),
            'bulan'           => date('m', strtotime((string) $tgl_now)),
            'tahun'           => date('Y', strtotime((string) $tgl_now)),
            'kdcab'           => $header_data['kdcab'] ?? '101',
            'jenis'           => $jenis,
            'keterangan'      => substr((string) ($header_data['keterangan'] ?? 'Pembayaran Non-PO'), 0, 350),
            'jenis_transaksi' => $header_data['jenis_transaksi'] ?? 'Payment Non-PO',
            'status'          => 'pending',
            'user_id'         => $user_id,
            'memo'            => json_encode($header_data['memo'] ?? []),
        ]);
        if (!$inserted) {
            return false;
        }
        $id_gl = $this->db->insert_id();
        return $this->insert_manual_details($id_gl, $nomor_jv, $tgl_now, $jenis, $detail_rows) ? $id_gl : false;
    }

    public function insert_manual_details($id_gl, $nomor_jv, $tgl_now, $jenis, array $detail_rows)
    {
        $created_on = date('Y-m-d H:i:s');
        foreach ($detail_rows as $row) {
            $no_perkiraan = $row['no_perkiraan'] ?? '';
            $coa_row      = $no_perkiraan !== '' ? $this->db->get_where('acc_master_coa', ['no_perkiraan' => $no_perkiraan])->row() : null;
            $nama_coa     = $coa_row->nama ?? $no_perkiraan;
            $ket_row      = trim((string) ($row['keterangan'] ?? ''));

            $inserted = $this->db->insert('gl_interface_detail', [
                'id_gl_interface' => $id_gl,
                'no_batch'        => $nomor_jv,
                'tipe'            => $jenis,
                'tanggal'         => $tgl_now,
                'no_perkiraan'    => $no_perkiraan,
                'keterangan'      => substr(($nama_coa !== '' ? $nama_coa . ' | ' : '') . $ket_row, 0, 255),
                'no_reff'         => $row['no_reff'] ?? null,
                'no_request'      => $row['no_request'] ?? null,
                'debet'           => (float) ($row['debet'] ?? 0),
                'kredit'          => (float) ($row['kredit'] ?? 0),
                'debet_kurs'      => (float) ($row['debet_kurs'] ?? 0),
                'kredit_kurs'     => (float) ($row['kredit_kurs'] ?? 0),
                'created_at'      => $created_on,
            ]);
            if (!$inserted) {
                return false;
            }
        }
        return true;
    }

    public function pending_number()
    {
        return 'GL-' . bin2hex(random_bytes(8));
    }
}
