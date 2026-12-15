<?php defined('BASEPATH') || exit('No direct script access allowed');

/** Menjaga lock penomoran sampai transaksi dokumen asal selesai. */
function acc_run_erp_journal(callable $save, callable $onError)
{
    $ci = get_instance();
    $db = $ci->db;
    $ci->load->helper('acc_nomor');
    $locks = [];
    $debug = $db->db_debug;
    $db->db_debug = false;
    try {
        return $save($locks);
    } catch (Throwable $e) {
        log_message('error', 'ERP journal: ' . $e->getMessage());
        return $onError($e instanceof DomainException ? $e->getMessage() : 'Unable to save accounting journal.');
    } finally {
        if ($db->trans_active()) {
            $db->trans_rollback();
        }
        foreach (array_reverse($locks) as $lock) {
            $db->query('SELECT RELEASE_LOCK(?)', [$lock]);
        }
        $db->db_debug = $debug;
    }
}

/** Dipanggil di dalam transaksi dokumen sumber dan callback acc_run_erp_journal(). */
function acc_erp_journal_number($type, $date, array &$locks)
{
    $ci = get_instance();
    $db = $ci->db;
    $tables = acc_journal_tables();
    $date = substr((string) $date, 0, 10);
    $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', $date);
    if (!isset($tables[$type]) || !$parsed || $parsed->format('Y-m-d') !== $date || !$db->trans_active()) {
        throw new DomainException('Invalid accounting journal date, type, or transaction.');
    }

    $branch = acc_coa_branch_key('101');
    if ($branch === null) {
        throw new DomainException('Accounting branch cannot be determined.');
    }

    foreach (['acc_posting_' . $branch, acc_journal_number_lock($type)] as $lock) {
        if (in_array($lock, $locks, true)) {
            continue;
        }
        $result = $db->query('SELECT GET_LOCK(?, 10) AS acquired', [$lock]);
        if (!$result || (int) $result->row()->acquired !== 1) {
            throw new DomainException('Journal posting is in progress. Try again.');
        }
        $locks[] = $lock;
    }

    if (acc_non_transactional_tables([$tables[$type], 'acc_jurnal', 'acc_periode'])) {
        throw new DomainException('Accounting journal tables must use InnoDB.');
    }
    $ci->load->model('accounting/acc_jurnal_umum_model');
    $block = $ci->acc_jurnal_umum_model->write_block_reason($branch, (int) $parsed->format('n'), (int) $parsed->format('Y'), true);
    if ($block !== null) {
        throw new DomainException($block);
    }
    return acc_nomor_next($type, $date, $branch);
}

function acc_insert_erp_journal_header($type, array $header)
{
    $defaults = [
        'JV' => ['koreksi_no' => '-', 'memo' => ''],
        'BUK' => ['customer' => '', 'valid' => '', 'bon' => '0', 'batal' => '0'],
        'BUM' => ['batal' => '0'],
    ];
    if (!get_instance()->db->insert(acc_journal_tables()[$type], $header + $defaults[$type])) {
        throw new RuntimeException('Unable to save ERP journal header.');
    }
}

function acc_validate_erp_journal($type, $number)
{
    $db = get_instance()->db;
    $result = $db->query(
        'SELECT COUNT(*) AS line_count, SUM(tipe = ?) AS typed_lines,
                 SUM(debet) > 0 AND SUM(debet) = SUM(kredit) AS balanced
         FROM acc_jurnal WHERE nomor = ?',
        [$type, $number]
    );
    if (!$result || !$db->trans_status()) {
        throw new RuntimeException('Unable to save ERP journal details.');
    }
    $totals = $result->row();
    if ((int) $totals->line_count < 2 || (int) $totals->line_count !== (int) $totals->typed_lines || !(int) $totals->balanced) {
        throw new DomainException('The journal debit and credit are not balanced.');
    }
}

/** Simpan ulang pratinjau pada jurnaltras sambil mempertahankan baris yang sudah diposting. */
function acc_replace_erp_journal_preview($reference, $template, array $rows)
{
    if (!$rows) {
        return false;
    }

    $db = get_instance()->db;
    $ownsTransaction = !$db->trans_active();
    if ($ownsTransaction) {
        $db->trans_begin();
    }

    try {
        $scope = ['no_reff' => $reference, 'jenis_jurnal' => $template];
        $posted = $db->query(
            "SELECT id FROM jurnaltras WHERE no_reff = ? AND jenis_jurnal = ? AND stspos = '1' LIMIT 1 FOR UPDATE",
            [$reference, $template]
        );
        if (!$posted) {
            return false;
        }
        if ($posted->num_rows()) {
            return true;
        }
        $saved = $db->where($scope)->delete('jurnaltras') && $db->insert_batch('jurnaltras', $rows);
        if (!$saved || !$db->trans_status()) {
            return false;
        }
        return !$ownsTransaction || $db->trans_commit();
    } finally {
        if ($ownsTransaction && $db->trans_active()) {
            $db->trans_rollback();
        }
    }
}
