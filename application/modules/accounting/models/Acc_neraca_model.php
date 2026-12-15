<?php defined('BASEPATH') || exit('No direct script access allowed');

/*
 * Neraca (Balance Sheet), adopsi report/neraca gl_metalsindo.
 * Sumber: acc_coa periode (hasil posting). Saldo akhir akun daun = saldoawal + debet - kredit (debit positif).
 * Nilai dijumlahkan dari akun daun ke akun tampil (level yang dipilih), dikelompokkan per akun level 2.
 * Tampilan: aktiva (1xxx) = saldo, kewajiban dan ekuitas (2xxx, 3xxx) = -saldo.
 * Laba (rugi) tahun berjalan = -(jumlah saldo akhir akun 4xxx-9xxx), karena akun laba rugi baru
 * ditutup ke laba ditahan (3801-01-01) saat Tutup Buku Desember. Nilainya ditampilkan di baris
 * 3801-02-01 RETAINED EARNING CURRENT YEAR (atau induknya sesuai level), tanpa menulis ke acc_coa.
 */
class Acc_neraca_model extends CI_Model
{
	public $sections = array(
		'1' => array('title' => 'AKTIVA', 'sign' => 1),
		'2' => array('title' => 'KEWAJIBAN', 'sign' => -1),
		'3' => array('title' => 'EKUITAS', 'sign' => -1),
	);

	public function __construct()
	{
		parent::__construct();
		$this->load->model('accounting/acc_saldo_awal_model');
		$this->load->model('accounting/acc_posting_model');
	}

	public function get_periods($kdcab)
	{
		return $this->acc_saldo_awal_model->get_periods($kdcab);
	}

	/*
	 * Hasil:
	 *   sections[digit] = array(title, groups => [array(no, nama, items => [array(no, nama, level, amount)], total)], total)
	 *   laba_berjalan, total_aktiva, total_pasiva, selisih
	 */
	public function build($kdcab, $bln, $thn, $level, $hide_zero = true)
	{
		$level = max(2, min(5, (int) $level));
		$rows  = $this->acc_saldo_awal_model->get_list($kdcab, $bln, $thn);
		$by_no = array();
		foreach ($rows as $r) {
			if ($r->pattern_level !== null && !$r->is_dup) {
				$by_no[$r->no_perkiraan] = $r;
			}
		}

		$display = array(); // no tampil => jumlah saldo
		$laba    = 0;
		foreach ($by_no as $no => $r) {
			if (!$r->is_leaf) {
				continue;
			}
			$saldo = (float) $r->saldoawal + (float) $r->debet - (float) $r->kredit;
			if ($this->acc_posting_model->is_pl($no)) {
				$laba += $saldo;
				continue;
			}
			if (!isset($this->sections[$no[0]])) {
				continue;
			}
			$target = $this->display_node($no, $r->pattern_level, $level, $by_no);
			$display[$target] = (isset($display[$target]) ? $display[$target] : 0) + $saldo;
		}

		// Laba berjalan ditampilkan di baris akun LABA_BERJALAN (hanya tampilan, acc_coa tidak diubah).
		// Bila akun itu tidak ada di COA periode, tampil sebagai baris terpisah di bawah ekuitas.
		$laba_no = null;
		$lb      = Acc_posting_model::LABA_BERJALAN;
		if (isset($by_no[$lb])) {
			$laba_no = $this->display_node($lb, $by_no[$lb]->pattern_level, $level, $by_no);
			$display[$laba_no] = (isset($display[$laba_no]) ? $display[$laba_no] : 0) + $laba;
		}

		$out = array();
		foreach ($this->sections as $digit => $sec) {
			$out[$digit] = array('title' => $sec['title'], 'groups' => array(), 'total' => 0);
		}
		ksort($display, SORT_STRING);
		foreach ($display as $no => $saldo) {
			$sec    = $this->sections[$no[0]];
			$amount = $sec['sign'] * $saldo;
			if ($hide_zero && abs($amount) < 0.005) {
				continue;
			}
			$g      = $this->group_node($no, $by_no);
			$gkey   = $g !== null ? $g : '_';
			$groups = &$out[$no[0]]['groups'];
			if (!isset($groups[$gkey])) {
				$groups[$gkey] = array(
					'no'    => $g,
					'nama'  => $g !== null ? trim((string) $by_no[$g]->nama) : 'Lain-lain',
					'items' => array(),
					'total' => 0,
				);
			}
			$groups[$gkey]['items'][] = array(
				'no'     => $no,
				'nama'   => trim((string) $by_no[$no]->nama),
				'level'  => $by_no[$no]->pattern_level,
				'amount' => $amount,
			);
			$groups[$gkey]['total'] += $amount;
			$out[$no[0]]['total']   += $amount;
			unset($groups);
		}
		foreach ($out as &$s) {
			$s['groups'] = array_values($s['groups']);
		}
		unset($s);

		$laba_berjalan = -$laba;
		$total_aktiva  = $out['1']['total'];
		$total_pasiva  = $out['2']['total'] + $out['3']['total'] + ($laba_no === null ? $laba_berjalan : 0);
		return array(
			'level'         => $level,
			'sections'      => $out,
			'laba_berjalan' => round($laba_berjalan, 2),
			'laba_no'       => $laba_no,
			'total_aktiva'  => round($total_aktiva, 2),
			'total_pasiva'  => round($total_pasiva, 2),
			'selisih'       => round($total_aktiva - $total_pasiva, 2),
			'jumlah_akun'   => count($rows),
		);
	}

	/* Prefix leluhur per level (sama dengan pola nomor Acc_coa_model). */
	protected function ancestors($no)
	{
		return array(
			4 => substr($no, 0, 7) . '-00',
			3 => substr($no, 0, 4) . '-00-00',
			2 => substr($no, 0, 2) . '00-00-00',
			1 => substr($no, 0, 1) . '000-00-00',
		);
	}

	/* Akun tampil untuk akun daun: dirinya bila levelnya <= level pilihan, selain itu leluhur terdalam yang ada dengan level <= pilihan. */
	protected function display_node($no, $plevel, $level, $by_no)
	{
		if ($plevel <= $level) {
			return $no;
		}
		foreach ($this->ancestors($no) as $lv => $anc) {
			if ($lv <= $level && $anc !== $no && isset($by_no[$anc])) {
				return $anc;
			}
		}
		return $no;
	}

	/*
	 * Kelompok = akun level 2 leluhur (atau dirinya bila level 2). Bila akun level 2 tidak ada
	 * (mis. 3801 langsung di bawah 3000-00-00), pakai akun level 1. NULL bila keduanya tidak ada.
	 */
	protected function group_node($no, $by_no)
	{
		$plevel = isset($by_no[$no]) ? $by_no[$no]->pattern_level : null;
		if ($plevel !== null && $plevel <= 2) {
			return $no;
		}
		foreach (array(substr($no, 0, 2) . '00-00-00', substr($no, 0, 1) . '000-00-00') as $anc) {
			if (isset($by_no[$anc])) {
				return $anc;
			}
		}
		return null;
	}
}
