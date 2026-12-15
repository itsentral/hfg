<?php defined('BASEPATH') || exit('No direct script access allowed');

class Gl_interface_posting_model extends CI_Model
{
    public function post($id)
    {
        if ((!is_int($id) && !is_string($id)) || !ctype_digit((string) $id) || (int) $id < 1) {
            return ['status' => 0, 'pesan' => 'Invalid GL Interface ID.'];
        }

        $this->load->helper('acc_nomor');
        $this->load->model('accounting/acc_jurnal_umum_model');
        $locks = [];
        $transaction = false;
        $debug = $this->db->db_debug;
        $strict = $this->db->trans_strict;
        $this->db->db_debug = false;
        $this->db->trans_strict(false);

        try {
            $this->lock('gl_interface_post_' . $id, $locks);
            $before = $this->query('SELECT * FROM gl_interface WHERE id = ?', [$id])->row_array();
            if (!$before) {
                throw new DomainException('GL Interface entry not found.');
            }
            $type = strtoupper((string) $before['jenis']);
            $tables = acc_journal_tables();
            if (!isset($tables[$type])) {
                throw new DomainException('Unsupported journal type.');
            }
            $table = $tables[$type];
            if ($before['status'] === 'posted') {
                $number = $before['nomor'];
                $localHeader = $number && $this->query('SELECT 1 FROM ' . $table . ' WHERE nomor = ? LIMIT 1', [$number])->num_rows();
                $localDetail = $localHeader && $this->query('SELECT 1 FROM acc_jurnal WHERE nomor = ? AND tipe = ? LIMIT 1', [$number, $type])->num_rows();
                if (!$localDetail) {
                    throw new DomainException('This entry is marked posted but its local journal is incomplete. Reconcile before retrying.');
                }
                return ['status' => 1, 'pesan' => 'Already posted: ' . $number, 'nomor' => $number];
            }
            $date = (string) $before['tgl'];
            $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', $date);
            if (!$parsed || $parsed->format('Y-m-d') !== $date) {
                throw new DomainException('Invalid journal date.');
            }
            $branch = acc_coa_branch_key($before['kdcab']);
            if ($branch === null) {
                throw new DomainException('Accounting branch cannot be determined.');
            }
            $this->lock('acc_posting_' . $branch, $locks);
            $this->lock(acc_journal_number_lock($type), $locks);
            $requiredTables = ['gl_interface', 'gl_interface_detail', 'acc_jurnal', $table, 'acc_periode', 'tr_kartu_hutang'];
            if ($before['jenis_transaksi'] === 'payment journal') {
                $requiredTables[] = 'jurnaltras';
            }
            $this->check_transactional_tables($requiredTables);

            if (!$this->db->trans_begin()) {
                throw new RuntimeException('Unable to start posting transaction.');
            }
            $transaction = true;
            $header = $this->query('SELECT * FROM gl_interface WHERE id = ? FOR UPDATE', [$id])->row_array();
            if ($header !== $before) {
                throw new DomainException('GL Interface entry has changed. Reload and try again.');
            }
            $month = (int) $parsed->format('m');
            $year = (int) $parsed->format('Y');
            $block = $this->acc_jurnal_umum_model->write_block_reason($branch, $month, $year, true);
            if ($block !== null) {
                throw new DomainException($block);
            }

            $previousNumber = (string) $header['nomor'];
            if ($previousNumber !== '' && $this->query('SELECT 1 FROM ' . $table . ' WHERE nomor = ? LIMIT 1', [$previousNumber])->num_rows()) {
                throw new DomainException('A local journal already uses this number. Reconcile before posting.');
            }
            $number = acc_nomor_next($type, $date, $branch);
            $details = $this->query(
                'SELECT * FROM gl_interface_detail WHERE id_gl_interface = ? ORDER BY id FOR UPDATE',
                [$id]
            )->result_array();
            $beforeDetails = $details;
            $total = $this->validate_details($details, $header, $branch, $month, $year);
            $memo = json_decode((string) ($header['memo'] ?? ''), true);
            $memo = is_array($memo) ? $memo : [];
            if ($this->is_dp($header['jenis_transaksi'], $memo)) {
                $this->validate_dp_journal($header, $memo);
            }
            $this->insert_header($header, $table, $type, $number, $branch, $date, $total, $memo);
            $this->insert_details($details, $header, $type, $number, $date, $memo);
            if ($header['jenis_transaksi'] === 'payment journal') {
                $sourceChanges = $this->complete_payment_source($details, $memo);
            }

            $this->query('UPDATE gl_interface_detail SET no_batch = ? WHERE id_gl_interface = ?', [$number, $id]);
            $after = ['nomor' => $number, 'status' => 'posted', 'posted_at' => date('Y-m-d H:i:s'), 'error_msg' => null];
            if (!$this->db->where('id', $id)->update('gl_interface', $after) || !$this->db->trans_status() || !$this->db->trans_commit()) {
                throw new RuntimeException('Unable to commit journal posting.');
            }
            $transaction = false;
        } catch (Throwable $error) {
            if ($transaction) {
                $this->db->trans_rollback();
            }
            log_message('error', 'GL Interface posting ' . $id . ': ' . $error->getMessage());
            return ['status' => 0, 'pesan' => $error instanceof DomainException ? $error->getMessage() : 'Unable to post journal. Check the application log.'];
        } finally {
            foreach (array_reverse($locks) as $lock) {
                $this->db->query('SELECT RELEASE_LOCK(?)', [$lock]);
            }
            $this->db->db_debug = $debug;
            $this->db->trans_strict($strict);
        }

        $detailChanges = ['Journal rows' => ['old' => $beforeDetails, 'new' => $details]];
        $detailChanges += $sourceChanges ?? [];
        write_log('GL Interface', 'Post Jurnal', 'Posting successful: ' . $number, [
            'old' => $before,
            'new' => array_replace($before, $after),
            'detail_changes' => $detailChanges,
        ], null, 1);
        return ['status' => 1, 'pesan' => 'Posting successful — Number: ' . $number, 'nomor' => $number];
    }

    private function is_dp($label, array $memo)
    {
        return in_array($memo['action'] ?? '', ['save_dp_import', 'save_dp_local'], true)
            || in_array($memo['kode_master_jurnal'] ?? '', ['JV007', 'JV014'], true)
            || in_array(trim((string) $label), ['Receiving Invoice DP', 'Receive Invoice DP (PO Lokal)', 'Receive Invoice DP ('], true);
    }

    private function validate_dp_journal(array $header, array $memo)
    {
        $this->load->helper('dp_invoice');
        $po = $memo['no_reff'] ?? '';
        $invoiceId = $memo['id_receive_invoice'] ?? null;
        $amount = $memo['totalap'] ?? null;
        if (!$invoiceId) {
            // Historical journal memos only identify the PO and rounded amount.
            $matches = $this->query("SELECT id FROM tr_receive_invoice
                WHERE no_po = ? AND tipe = 'dp' AND gl_hutang_dagang = ? FOR UPDATE", [$po, $amount])->result_array();
            if (count($matches) !== 1) {
                throw new DomainException('Cannot uniquely identify the DP invoice. Reconcile before posting.');
            }
            $invoiceId = $matches[0]['id'];
        }
        $invoice = dp_lock_invoice($this->db, $invoiceId, $po);
        if (!is_numeric($amount) || $invoice['gl_hutang_dagang'] != $amount) {
            throw new DomainException('DP journal amount differs from its invoice.');
        }
        $others = $this->query("SELECT jenis_transaksi, memo FROM gl_interface WHERE id <> ? AND jenis = 'JV'
            AND memo LIKE ? FOR UPDATE", [$header['id'], '%' . $po . '%'])->result_array();
        foreach ($others as $other) {
            $source = json_decode((string) $other['memo'], true);
            if (($source['no_reff'] ?? '') !== $po || !$this->is_dp($other['jenis_transaksi'], $source)) continue;
            if (isset($source['id_receive_invoice'])
                ? (string) $source['id_receive_invoice'] === (string) $invoiceId
                : ($source['totalap'] ?? null) == $amount) {
                throw new DomainException('Another journal may reference this DP invoice. Reconcile before posting.');
            }
        }
    }

    private function validate_details(array &$details, array $header, $branch, $month, $year)
    {
        if (!$details) {
            throw new DomainException('Journal detail is empty.');
        }
        $accounts = $this->query(
            "SELECT no_perkiraan FROM acc_coa WHERE kdcab = ? AND bln = ? AND thn = ? AND level = '5'",
            [$branch, $month, $year]
        )->result_array();
        $accounts = array_fill_keys(array_column($accounts, 'no_perkiraan'), true);
        $debit = $credit = 0;
        $unbilled = null;
        foreach ($details as $index => &$line) {
            $account = $line['no_perkiraan'];
            $hasValue = (float) $line['debet'] != 0 || (float) $line['kredit'] != 0
                || (float) ($line['debet_kurs'] ?? 0) != 0 || (float) ($line['kredit_kurs'] ?? 0) != 0;
            if (!$hasValue && !isset($accounts[$account]) && $header['jenis_transaksi'] !== 'payment journal') {
                unset($details[$index]);
                continue;
            }
            if (!isset($accounts[$account])) {
                throw new DomainException('Posting account ' . $account . ' is missing from the accounting period.');
            }
            if ($line['tanggal'] !== $header['tgl'] || strtoupper((string) $line['tipe']) !== strtoupper((string) $header['jenis'])) {
                throw new DomainException('Journal detail date or type differs from its header.');
            }
            $d = (float) $line['debet'];
            $k = (float) $line['kredit'];
            if ($d < 0 || $k < 0 || ($d > 0 && $k > 0)) {
                throw new DomainException('A journal line contains invalid debit or credit.');
            }
            $line['debet'] = (int) round($d);
            $line['kredit'] = (int) round($k);
            $debit += $line['debet'];
            $credit += $line['kredit'];
            if ($account === '2101-01-06' && $line['kredit'] > 0) {
                $unbilled = $index;
            }
        }
        unset($line);

        $difference = $debit - $credit;
        if ($difference !== 0 && abs($difference) <= 1 && $unbilled !== null
            && strtoupper($header['jenis']) === 'JV' && $header['jenis_transaksi'] === 'incoming') {
            $details[$unbilled]['kredit'] += $difference;
            $this->query('UPDATE gl_interface_detail SET kredit = ? WHERE id = ?', [
                $details[$unbilled]['kredit'], $details[$unbilled]['id'],
            ]);
            $credit += $difference;
        }
        if ($debit <= 0 || $debit !== $credit) {
            throw new DomainException('Journal debit and credit are not balanced after rounding to rupiah.');
        }
        return $debit;
    }

    private function insert_header(array $header, $table, $type, $number, $branch, $date, $total, array $memo)
    {
        $data = [
            'nomor' => $number,
            'tgl' => $date,
            'jml' => $total,
            'kdcab' => explode('-', $branch, 2)[0],
            'user_id' => substr((string) $header['user_id'], 0, 20),
        ];
        if ($type === 'JV') {
            $data += [
                'jenis' => 'V', 'koreksi_no' => '-', 'keterangan' => $header['keterangan'],
                'bulan' => (int) substr($date, 5, 2), 'tahun' => (int) substr($date, 0, 4), 'memo' => '',
            ];
        } else {
            $data += [
                'jenis_reff' => $type, 'no_reff' => $memo['no_reff'] ?? '',
                'note' => $header['keterangan'], 'batal' => '0',
            ];
            $data += $type === 'BUK'
                ? ['jenis_ap' => 'V', 'bayar_kepada' => $memo['nama_supplier'] ?? '', 'customer' => '', 'valid' => '', 'bon' => '0']
                : ['jenis_ar' => 'V', 'terima_dari' => $memo['nama_supplier'] ?? ''];
        }
        $this->insert_row($table, $data);
    }

    // Old pending journals have no template snapshot. Match only known labels and
    // payable accounts, including the labels stored by the former VARCHAR(20).
    private function payable_accounts($label, array $memo)
    {
        if (isset($memo['payable_accounts'])) return $memo['payable_accounts'];
        if ($this->is_dp($label, $memo)) return ['2101-01-01', '2101-01-02'];
        $legacy = [
            'Jurnal ROS (Packing List Import After PIB Document)' => ['2101-01-06'],
            'Incoming Material Lokal' => ['2101-01-05'],
            'Incoming Material Import' => [],
            'Receive Invoice ROS (Pembayaran PO After Packing List)' => ['2101-01-06', '2101-01-02'],
            'Receive Invoice Incoming PO Lokal' => ['2101-01-05', '2101-01-01'],
            'Payment DP (PO Import)' => ['2101-01-02'],
            'Payment Pelunasan ROS/After Packing List (PO)' => ['2101-01-02'],
            'Payment DP Atau by Incoming (PO Lokal)' => ['2101-01-01'],
        ];
        foreach ($legacy as $name => $accounts) {
            if ($label === $name || trim($label) === trim(substr($name, 0, 20))) return $accounts;
        }
        return null;
    }

    private function insert_details(array $details, array $header, $jenis, $nomor, $date, array $memo)
    {
        $id_supplier = $memo['id_supplier'] ?? '';
        $nama_supplier = $memo['nama_supplier'] ?? '';
        $payable = $this->payable_accounts((string) $header['jenis_transaksi'], $memo);
        if ($payable && $jenis === 'JV' && (!$id_supplier || !$nama_supplier) && !empty($memo['no_reff'])) {
            $po = $this->query('SELECT p.id_suplier, s.nama FROM tr_purchase_order p
                LEFT JOIN new_supplier s ON s.kode_supplier=p.id_suplier WHERE p.no_po=?', [$memo['no_reff']])->row_array();
            $id_supplier = $id_supplier ?: ($po['id_suplier'] ?? '');
            $nama_supplier = $nama_supplier ?: ($po['nama'] ?? '');
        }
        foreach ($details as $line) {
            $row = [
                'tipe' => $jenis,
                'nomor' => $nomor,
                'tanggal' => $date,
                'no_perkiraan' => $line['no_perkiraan'],
                'keterangan' => $line['keterangan'],
                'no_reff' => $line['no_reff'] ?? '',
                'debet' => $line['debet'],
                'kredit' => $line['kredit'],
                'nilai_valas_debet' => $line['debet_kurs'] ?? 0,
                'nilai_valas_kredit' => $line['kredit_kurs'] ?? 0,
                'stspos' => '0',
                'created_by' => $header['user_id'],
                'created_on' => date('Y-m-d H:i:s'),
            ];
            if ($jenis === 'JV') {
                foreach (['id_material', 'nm_material', 'id_gudang', 'no_coil'] as $field) {
                    $row[$field] = $line[$field] ?? null;
                }
            }
            $this->insert_row('acc_jurnal', $row);

            if ($payable !== null) {
                if (!in_array($line['no_perkiraan'], $payable, true) || (!$line['debet'] && !$line['kredit'])) continue;
                if ($jenis === 'BUK' && !$line['debet']) continue;
                if (!$id_supplier) throw new DomainException('Supplier missing from payable journal. Check the source document.');
                $this->insert_row('tr_kartu_hutang', [
                    'tipe' => $jenis, 'nomor' => $nomor, 'tanggal' => $date,
                    'no_perkiraan' => $line['no_perkiraan'], 'keterangan' => $line['keterangan'],
                    'no_reff' => ($memo['no_reff'] ?? '') ?: ($line['no_reff'] ?? ''),
                    'debet' => $line['debet'], 'kredit' => $line['kredit'],
                    'debet_usd' => $line['debet_kurs'] ?? 0, 'kredit_usd' => $line['kredit_kurs'] ?? 0,
                    'id_supplier' => $id_supplier, 'nama_supplier' => $nama_supplier,
                    'no_request' => $memo['no_request'] ?? $line['no_reff'] ?? '',
                ]);
                continue;
            }
            if ($jenis === 'JV' && $header['jenis_transaksi'] === 'incoming' && $line['kredit'] > 0) {
                $this->insert_row('tr_kartu_hutang', [
                    'tipe' => $jenis, 'nomor' => $nomor, 'tanggal' => $date,
                    'no_perkiraan' => $line['no_perkiraan'], 'keterangan' => $line['keterangan'],
                    'no_reff' => $line['no_reff'], 'debet' => 0, 'kredit' => $line['kredit'],
                    'id_supplier' => $id_supplier, 'nama_supplier' => $nama_supplier,
                    'no_request' => $line['no_request'] ?? ($memo['no_request'] ?? ''),
                ]);
            }
        }
        if ($payable !== null) return;
        // Kartu hutang untuk receive invoice ──
        if ($jenis === 'JV' && $header['jenis_transaksi'] === 'receive invoice') {
            $coaunbill  = $memo['coaunbill']  ?? null;
            $totalunbill = $memo['totalunbill'] ?? 0;
            $coaap      = $memo['coaap']      ?? null;
            $totalap    = $memo['totalap']     ?? 0;
            $no_reff_po = $memo['no_reff']     ?? '';
            $no_request = $memo['no_request']  ?? '';

            if ($coaunbill && $totalunbill > 0) {
                $this->insert_row('tr_kartu_hutang', [
                    'tipe'          => 'JV',
                    'nomor'         => $nomor,
                    'tanggal'       => $header['tgl'],
                    'no_perkiraan'  => $coaunbill,
                    'keterangan'    => $header['keterangan'],
                    'no_reff'       => $no_reff_po,
                    'kredit'        => 0,
                    'debet'         => $totalunbill,
                    'id_supplier'   => $id_supplier,
                    'nama_supplier' => $nama_supplier,
                    'no_request'    => $no_request,
                ]);
            }

            if ($coaap && $totalap > 0) {
                $this->insert_row('tr_kartu_hutang', [
                    'tipe'          => 'JV',
                    'nomor'         => $nomor,
                    'tanggal'       => $header['tgl'],
                    'no_perkiraan'  => $coaap,
                    'keterangan'    => $header['keterangan'],
                    'no_reff'       => $no_reff_po,
                    'kredit'        => $totalap,
                    'debet'         => 0,
                    'id_supplier'   => $id_supplier,
                    'nama_supplier' => $nama_supplier,
                    'no_request'    => $no_request,
                ]);
            }
        }

        // Kartu hutang untuk payment (BUK) — hanya debet ──
        if ($jenis === 'BUK' && $header['jenis_transaksi'] !== 'payment journal') {
            $no_reff_payment = $memo['no_reff'] ?? '';

            foreach ($details as $line) {
                if ($line['debet'] > 0) {
                    $this->insert_row('tr_kartu_hutang', [
                        'tipe'          => 'BUK',
                        'nomor'         => $nomor,
                        'tanggal'       => $line['tanggal'],
                        'no_perkiraan'  => $line['no_perkiraan'],
                        'keterangan'    => $line['keterangan'],
                        'no_reff'       => $line['no_reff'] ?? $no_reff_payment,
                        'debet'         => $line['debet'],
                        'kredit'        => 0,
                        'id_supplier'   => $id_supplier,
                        'nama_supplier' => $nama_supplier,
                        'no_request'    => $line['no_request'] ?? $no_reff_payment,
                    ]);
                }
            }
        }

    }

    private function complete_payment_source(array $details, array $memo)
    {
        $source = $memo['source_journal'] ?? '';
        $original = $this->query("SELECT * FROM jurnaltras WHERE nomor = ? AND jenis_jurnal = 'BUK030' AND tipe = 'BUK' ORDER BY id FOR UPDATE", [$source])->result_array();
        if (!$original || count($original) !== count($details)) {
            throw new DomainException('The original payment journal has changed.');
        }
        $byId = array_column($original, null, 'id');
        $changes = [];
        foreach ($details as $detail) {
            $sourceId = $detail['no_request'];
            if (!isset($byId[$sourceId]) || (string) $byId[$sourceId]['stspos'] === '1') {
                throw new DomainException('The original payment journal has already been posted or has changed.');
            }
            $this->query(
                "UPDATE jurnaltras SET stspos = '1', no_perkiraan = ?, keterangan = ?, debet = ?, kredit = ? WHERE id = ?",
                [$detail['no_perkiraan'], $detail['keterangan'], $detail['debet'], $detail['kredit'], $sourceId]
            );
            $changes['Payment journal row ' . $sourceId] = [
                'old' => $byId[$sourceId],
                'new' => array_replace($byId[$sourceId], [
                    'stspos' => '1', 'no_perkiraan' => $detail['no_perkiraan'], 'keterangan' => $detail['keterangan'],
                    'debet' => $detail['debet'], 'kredit' => $detail['kredit'],
                ]),
            ];
            unset($byId[$sourceId]);
        }
        return $changes;
    }

    private function insert_row($table, array $row)
    {
        if (!$this->db->insert($table, $row)) {
            throw new RuntimeException($table . ': ' . $this->db->error()['message']);
        }
    }

    private function query($sql, array $bindings = [])
    {
        $query = $this->db->query($sql, $bindings);
        if ($query === false) {
            throw new RuntimeException($this->db->error()['message']);
        }
        return $query;
    }

    private function lock($lock, array &$locks)
    {
        if ((int) $this->query('SELECT GET_LOCK(?, 10) AS acquired', [$lock])->row()->acquired !== 1) {
            throw new DomainException('Journal posting is already in progress. Try again.');
        }
        $locks[] = $lock;
    }

    private function check_transactional_tables(array $tables)
    {
        $missing = acc_non_transactional_tables($tables);
        if ($missing) {
            throw new DomainException('Posting requires InnoDB tables: ' . implode(', ', $missing) . '.');
        }
    }
}
