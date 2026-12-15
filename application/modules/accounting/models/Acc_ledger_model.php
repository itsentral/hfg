<?php defined('BASEPATH') || exit('No direct script access allowed');

/*
 * Ledger / Buku Besar (modul Accounting), adopsi report/ledger gl_metalsindo.
 * Per akun (akun tanpa anak di acc_coa periode): saldo awal acc_coa.saldoawal, baris acc_jurnal
 * bulan itu dengan saldo berjalan, saldo akhir. Saldo bertanda: debit positif.
 * acc_jurnal (latin1_swedish_ci) dan acc_coa (latin1_general_ci) beda collation, jadi digabung di PHP.
 */
class Acc_ledger_model extends CI_Model
{
	const MAX_ROWS = 20000;

	public function __construct()
	{
		parent::__construct();
		$this->load->helper('acc_nomor');
		$this->load->model('accounting/acc_saldo_awal_model');
	}

	public function get_periods($kdcab)
	{
		return $this->acc_saldo_awal_model->get_periods($kdcab);
	}

	/* Akun posting (tanpa anak, bukan ganda) di acc_coa periode: array(no => nama), urut nomor. */
	public function get_accounts($kdcab, $bln, $thn)
	{
		$out = array();
		foreach ($this->acc_saldo_awal_model->get_list($kdcab, $bln, $thn) as $r) {
			if ($r->pattern_level !== null && $r->is_leaf && !$r->is_dup) {
				$out[$r->no_perkiraan] = trim((string) $r->nama);
			}
		}
		return $out;
	}

	/*
	 * $only_active: sembunyikan akun tanpa saldo awal dan tanpa mutasi.
	 * Hasil: array(accounts => [...], total => array(debet, kredit), truncated, posting_selisih[])
	 *   accounts[i] = array(no, nama, saldo_awal, rows => [tanggal, nomor, tipe, no_reff, keterangan, debet, kredit, saldo], debet, kredit, saldo_akhir)
	 */
	public function build($kdcab, $bln, $thn, $from, $to, $only_active)
	{
		if (strcmp($from, $to) > 0) {
			list($from, $to) = array($to, $from);
		}
		$coa = array();
		foreach ($this->acc_saldo_awal_model->get_list($kdcab, $bln, $thn) as $r) {
			if ($r->pattern_level !== null && $r->is_leaf && !$r->is_dup
				&& strcmp($r->no_perkiraan, $from) >= 0 && strcmp($r->no_perkiraan, $to) <= 0) {
				$coa[$r->no_perkiraan] = $r;
			}
		}

		$d1   = sprintf('%04d-%02d-01', $thn, $bln);
		$d2   = date('Y-m-d', strtotime($d1 . ' +1 month'));
		$patterns = acc_journal_branch_patterns($kdcab, $bln, $thn);
		$scope = implode(' OR ', array_fill(0, count($patterns), 'nomor LIKE ?'));
		$rows = $this->db->query(
			'SELECT id, tanggal, nomor, tipe, no_reff, no_perkiraan, keterangan, IFNULL(debet,0) debet, IFNULL(kredit,0) kredit
			FROM acc_jurnal WHERE tanggal >= ? AND tanggal < ? AND no_perkiraan >= ? AND no_perkiraan <= ?
			AND (' . $scope . ') AND (IFNULL(debet,0) <> 0 OR IFNULL(kredit,0) <> 0)
			ORDER BY no_perkiraan, tanggal, nomor, id LIMIT ' . (self::MAX_ROWS + 1),
			array_merge(array($d1, $d2, $from, $to), $patterns)
		)->result();
		$truncated = count($rows) > self::MAX_ROWS;
		if ($truncated) {
			array_pop($rows);
		}
		$by_acc  = array();
		$unknown = array();
		foreach ($rows as $j) {
			$no = trim((string) $j->no_perkiraan);
			if (isset($coa[$no])) {
				$by_acc[$no][] = $j;
			} else {
				$unknown[$no] = isset($unknown[$no]) ? $unknown[$no] + 1 : 1;
			}
		}

		$out   = array();
		$tot_d = 0;
		$tot_k = 0;
		$selisih = array();
		foreach ($coa as $no => $c) {
			$sa    = (float) $c->saldoawal;
			$saldo = $sa;
			$d     = 0;
			$k     = 0;
			$list  = array();
			foreach (isset($by_acc[$no]) ? $by_acc[$no] : array() as $j) {
				$saldo += (float) $j->debet - (float) $j->kredit;
				$d     += (float) $j->debet;
				$k     += (float) $j->kredit;
				$list[] = array(
					'tanggal'    => $j->tanggal,
					'nomor'      => trim((string) $j->nomor) !== '' ? $j->nomor : $j->no_reff,
					'tipe'       => $j->tipe,
					'keterangan' => $j->keterangan,
					'debet'      => (float) $j->debet,
					'kredit'     => (float) $j->kredit,
					'saldo'      => $saldo,
				);
			}
			if ($only_active && abs($sa) < 0.005 && !$list) {
				continue;
			}
			// Mutasi jurnal berbeda dengan debet/kredit acc_coa: periode belum/perlu diposting ulang.
			if (abs($d - (float) $c->debet) > 0.005 || abs($k - (float) $c->kredit) > 0.005) {
				$selisih[] = $no;
			}
			$tot_d += $d;
			$tot_k += $k;
			$out[] = array(
				'no'          => $no,
				'nama'        => trim((string) $c->nama),
				'saldo_awal'  => $sa,
				'rows'        => $list,
				'debet'       => $d,
				'kredit'      => $k,
				'saldo_akhir' => $saldo,
			);
		}
		return array(
			'accounts'        => $out,
			'total'           => array('debet' => $tot_d, 'kredit' => $tot_k),
			'truncated'       => $truncated,
			'posting_selisih' => $selisih,
			'unknown'         => $unknown,
			'from'            => $from,
			'to'              => $to,
		);
	}
}
