<?php defined('BASEPATH') || exit('No direct script access allowed');

require_once __DIR__ . '/Acc_neraca_model.php';

/*
 * Neraca Saldo (Trial Balance), adopsi report/tampilkan_trial_balance gl_metalsindo.
 * Sumber: acc_coa periode (hasil posting). Nilai akun daun (saldoawal, debet, kredit) dijumlahkan
 * ke akun tampil sesuai level pilihan (sama dengan Neraca), dikelompokkan per akun level 1 (seksi)
 * dan level 2 (grup).
 * Saldo awal/akhir ditampilkan menurut saldo normal: akun 2xxx, 3xxx, 4xxx (saldo normal kredit) = -saldo,
 * akun lain = saldo. Sama dengan kolom faktor acc_coa (1 / -1). Debet/kredit = mutasi periode apa adanya.
 * Kontrol: total debet = total kredit, jumlah saldo bertanda (debit positif) awal dan akhir = 0.
 */
class Acc_neraca_saldo_model extends Acc_neraca_model
{
	const EPS = 0.005;

	/* Digit pertama akun bersaldo normal kredit. */
	protected $credit_digits = array('2', '3', '4');

	public function faktor($no)
	{
		return in_array(substr((string) $no, 0, 1), $this->credit_digits, true) ? -1 : 1;
	}

	/*
	 * Hasil:
	 *   sections = [array(digit, no, nama, groups => [array(no, nama, items => [row], total)], total)]
	 *     row/total = array(saldoawal, debet, kredit, saldoakhir) tampil (sudah dikali faktor)
	 *   control = array(saldoawal, debet, kredit, saldoakhir) bertanda debit positif, semua akun daun
	 *   balance_awal, balance_mutasi, balance_akhir (bool)
	 */
	public function build_tb($kdcab, $bln, $thn, $level, $hide_zero = true)
	{
		$level = max(2, min(5, (int) $level));
		$rows  = $this->acc_saldo_awal_model->get_list($kdcab, $bln, $thn);
		$by_no = array();
		foreach ($rows as $r) {
			if ($r->pattern_level !== null && !$r->is_dup) {
				$by_no[$r->no_perkiraan] = $r;
			}
		}

		$disp = array();
		$ctl  = array('saldoawal' => 0, 'debet' => 0, 'kredit' => 0, 'saldoakhir' => 0);
		foreach ($by_no as $no => $r) {
			if (!$r->is_leaf) {
				continue;
			}
			$sa = (float) $r->saldoawal;
			$d  = (float) $r->debet;
			$k  = (float) $r->kredit;
			$ctl['saldoawal']  += $sa;
			$ctl['debet']      += $d;
			$ctl['kredit']     += $k;
			$ctl['saldoakhir'] += $sa + $d - $k;

			$t = $this->display_node($no, $r->pattern_level, $level, $by_no);
			if (!isset($disp[$t])) {
				$disp[$t] = array('saldoawal' => 0, 'debet' => 0, 'kredit' => 0);
			}
			$disp[$t]['saldoawal'] += $sa;
			$disp[$t]['debet']     += $d;
			$disp[$t]['kredit']    += $k;
		}
		ksort($disp, SORT_STRING);

		$zero = array('saldoawal' => 0, 'debet' => 0, 'kredit' => 0, 'saldoakhir' => 0);
		$out  = array();
		foreach ($disp as $no => $v) {
			if ($hide_zero && abs($v['saldoawal']) < self::EPS && abs($v['debet']) < self::EPS && abs($v['kredit']) < self::EPS) {
				continue;
			}
			$f   = $this->faktor($no);
			$row = array(
				'no'         => $no,
				'nama'       => trim((string) $by_no[$no]->nama),
				'level'      => $by_no[$no]->pattern_level,
				'saldoawal'  => $f * $v['saldoawal'],
				'debet'      => $v['debet'],
				'kredit'     => $v['kredit'],
				'saldoakhir' => $f * ($v['saldoawal'] + $v['debet'] - $v['kredit']),
			);

			$digit = $no[0];
			if (!isset($out[$digit])) {
				$l1 = $digit . '000-00-00';
				$out[$digit] = array(
					'digit'  => $digit,
					'no'     => isset($by_no[$l1]) ? $l1 : null,
					'nama'   => isset($by_no[$l1]) ? trim((string) $by_no[$l1]->nama) : 'Akun ' . $digit . 'xxx',
					'groups' => array(),
					'total'  => $zero,
				);
			}
			$g    = $this->group_node($no, $by_no);
			$gkey = $g !== null ? $g : '_';
			if (!isset($out[$digit]['groups'][$gkey])) {
				$out[$digit]['groups'][$gkey] = array(
					'no'    => $g,
					'nama'  => $g !== null ? trim((string) $by_no[$g]->nama) : 'Lain-lain',
					'items' => array(),
					'total' => $zero,
				);
			}
			$out[$digit]['groups'][$gkey]['items'][] = $row;
			foreach ($zero as $c => $unused) {
				$out[$digit]['groups'][$gkey]['total'][$c] += $row[$c];
				$out[$digit]['total'][$c]                  += $row[$c];
			}
		}
		foreach ($out as &$s) {
			$s['groups'] = array_values($s['groups']);
		}
		unset($s);

		foreach ($ctl as $c => $v) {
			$ctl[$c] = round($v, 2);
		}
		return array(
			'level'          => $level,
			'sections'       => array_values($out),
			'control'        => $ctl,
			'balance_awal'   => abs($ctl['saldoawal']) < self::EPS,
			'balance_mutasi' => abs($ctl['debet'] - $ctl['kredit']) < self::EPS,
			'balance_akhir'  => abs($ctl['saldoakhir']) < self::EPS,
		);
	}
}
