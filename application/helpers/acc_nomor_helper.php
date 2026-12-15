<?php defined('BASEPATH') || exit('No direct script access allowed');

function acc_journal_tables()
{
    return ['JV' => 'acc_javh', 'BUK' => 'acc_japh', 'BUM' => 'acc_jarh'];
}

function acc_journal_number_lock($type)
{
    return $type === 'JV' ? 'acc_jurnal_umum' : 'acc_kas_' . $type;
}

/** Alokasi nomor dan insert header harus memakai lock jenis jurnal yang sama. */
function acc_nomor_next($type, $date, $branch)
{
    $tables = acc_journal_tables();
    $codes = ['JV' => 'JV', 'BUK' => 'BK', 'BUM' => 'BM'];
    if (!isset($tables[$type])) {
        throw new InvalidArgumentException('Unsupported journal type.');
    }

    $db = get_instance()->db;
    $prefix = $branch . $codes[$type] . substr($date, 2, 2);
    $query = $db->query(
        'SELECT CAST(RIGHT(nomor, 5) AS UNSIGNED) AS last_no
         FROM ' . $tables[$type] . '
         WHERE nomor LIKE ? AND CHAR_LENGTH(nomor) = ? AND RIGHT(nomor, 5) REGEXP ?
         ORDER BY last_no DESC LIMIT 1 FOR UPDATE',
        [$db->escape_like_str($prefix) . '%', strlen($prefix) + 5, '^[0-9]{5}$']
    );
    if (!$query) {
        throw new RuntimeException('Unable to read the accounting journal sequence.');
    }
    $sequence = (int) ($query->row()->last_no ?? 0) + 1;
    if ($sequence > 99999) {
        throw new RuntimeException('The journal number range is full.');
    }
    return $prefix . str_pad((string) $sequence, 5, '0', STR_PAD_LEFT);
}

/** Jurnal yang terkait dengan transaksi asal di ERP. */
function acc_journal_source_exists($number)
{
    return get_instance()->db->where('nomor', $number)->where('status', 'posted')
        ->count_all_results('gl_interface') > 0;
}

/** Scope lama memakai nocab. Jika ada beberapa subcabang, gunakan awalan nomor yang mengidentifikasi masing-masing. */
function acc_journal_branch_patterns($branch, $month, $year)
{
    $db = get_instance()->db;
    [$base, $sub] = array_pad(explode('-', $branch, 2), 2, '');
    $siblings = $db->query(
        'SELECT COUNT(DISTINCT kdcab) AS total FROM acc_coa WHERE bln = ? AND thn = ? AND (kdcab = ? OR kdcab LIKE ?)',
        [(int) $month, (int) $year, $base, $db->escape_like_str($base) . '-%']
    )->row();
    if ((int) $siblings->total <= 1) {
        return [$db->escape_like_str($base) . '%'];
    }

    $prefixes = [$branch . 'JV', $branch . 'BM', $branch . 'BK'];
    if ($sub !== '') {
        $prefixes[] = $base . 'BK' . $sub;
        $prefixes[] = $base . 'BM' . $sub;
    }
    return array_map(static function ($prefix) use ($db) {
        return $db->escape_like_str($prefix) . '%';
    }, $prefixes);
}

function acc_non_transactional_tables(array $tables)
{
    $db = get_instance()->db;
    $placeholders = implode(',', array_fill(0, count($tables), '?'));
    $query = $db->query(
        'SELECT TABLE_NAME, ENGINE FROM information_schema.TABLES
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME IN (' . $placeholders . ')',
        $tables
    );
    if (!$query) {
        return $tables;
    }
    $engines = array_column($query->result_array(), 'ENGINE', 'TABLE_NAME');
    return array_values(array_filter($tables, static function ($table) use ($engines) {
        return strtoupper((string) ($engines[$table] ?? '')) !== 'INNODB';
    }));
}

/** Kode cabang COA dari kode transaksi atau alias perusahaan di GL asal. */
function acc_coa_branch_key($source)
{
    $db = get_instance()->db;
    $source = trim((string) $source);
    if ($source === '') {
        return null;
    }
    $exact = $db->where('kdcab', $source)->limit(1)->get('acc_master_coa');
    if ($exact && $exact->num_rows()) {
        return $source;
    }
    $result = $db->query(
        "SELECT DISTINCT CONCAT(nocab, IF(COALESCE(subcab, '') = '', '', CONCAT('-', subcab))) AS branch_key
         FROM acc_pastibisa_tb_cabang WHERE nocab = ? OR kdcab = ?",
        [$source, $source]
    );
    $branches = $result ? array_column($result->result_array(), 'branch_key') : [];
    return count($branches) === 1 ? $branches[0] : null;
}

/** Periode GL memakai alias perusahaan, sementara COA memakai kode cabang. */
function acc_period_branch_key($branch)
{
    if ($branch === null) {
        return null;
    }
    $db = get_instance()->db;
    $exact = $db->where('kdcab', $branch)->limit(1)->get('acc_periode');
    if ($exact && $exact->num_rows()) {
        return $branch;
    }
    $result = $db->query(
        "SELECT DISTINCT kdcab FROM acc_pastibisa_tb_cabang
         WHERE CONCAT(nocab, IF(COALESCE(subcab, '') = '', '', CONCAT('-', subcab))) = ? AND kdcab <> ''",
        [$branch]
    );
    $keys = $result ? array_column($result->result_array(), 'kdcab') : [];
    return count($keys) === 1 ? $keys[0] : $branch;
}
