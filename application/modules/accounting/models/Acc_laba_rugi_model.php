<?php defined('BASEPATH') || exit('No direct script access allowed');

require_once __DIR__ . '/Acc_neraca_model.php';

/*
 * Laba Rugi (Income Statement), adopsi report/labarugi gl_metalsindo.
 * Sumber: acc_coa per periode (hasil posting). Akun laba rugi (4xxx-9xxx) kumulatif dalam satu tahun:
 *   Previous YTD  = saldoawal periode (s.d. bulan lalu)
 *   Current Month = debet - kredit periode
 *   YTD           = saldoawal + debet - kredit
 * Kolom tahun sebelumnya = YTD periode yang sama (atau Desember) tahun Y-1, Y-2, ...
 *
 * Susunan baris mengikuti laporan lama (COA metalsindo). Setiap seksi punya tanda tampil:
 *   'inc' (pendapatan/gain) = -saldo, 'exp' (beban) = +saldo.
 * Baris ringkasan (GROSS PROFIT, OPERATING PROFIT, ...) = laba kumulatif seksi di atasnya,
 * dihitung dari kontribusi laba (-saldo) sehingga tanda selalu konsisten.
 * Akun laba rugi yang tidak masuk seksi mana pun masuk "LAIN-LAIN" (sebelum pajak) dan dilaporkan.
 * Kontrol: NET PROFIT AFTER TAX = -(jumlah saldo semua akun daun 4xxx-9xxx) = laba berjalan di Neraca.
 */
class Acc_laba_rugi_model extends Acc_neraca_model
{
	const EPS = 0.005;

	/* Susunan laporan. type: section (prefix, sign) | summary (running laba) | opex_total (beban operasi). */
	protected $layout = array(
		array('type' => 'section', 'key' => 'rev',   'title' => 'REVENUE',                 'prefix' => array('4'),                   'sign' => 'inc'),
		array('type' => 'section', 'key' => 'cogs',  'title' => 'COST OF GOODS SOLD',      'prefix' => array('5101', '5102', '5103'), 'sign' => 'exp'),
		array('type' => 'summary', 'label' => 'GROSS PROFIT STANDAR'),
		array('type' => 'section', 'key' => 'fav',   'title' => 'FAVORABLE/UNFAVORABLE',   'prefix' => array('5104'),                'sign' => 'exp'),
		array('type' => 'summary', 'label' => 'GROSS PROFIT'),
		array('type' => 'section', 'key' => 'opex',  'title' => 'OPERATING EXPENSE',       'prefix' => array('52', '6'),             'sign' => 'exp', 'opex' => true),
		array('type' => 'section', 'key' => 'gain',  'title' => 'OTHER GAIN OPERATION',    'prefix' => array('71'),                  'sign' => 'inc', 'opex' => true),
		array('type' => 'section', 'key' => 'loss',  'title' => 'OTHER LOSS OPERATION',    'prefix' => array('72'),                  'sign' => 'exp', 'opex' => true),
		array('type' => 'opex_total', 'label' => 'TOTAL OPERATING EXPENSE'),
		array('type' => 'summary', 'label' => 'OPERATING PROFIT'),
		array('type' => 'section', 'key' => 'inv',   'title' => 'GAIN & LOSS INVESTING',   'prefix' => array('73'),                  'sign' => 'inc'),
		array('type' => 'summary', 'label' => 'PROFIT AFTER GAIN & LOSS INVESTING'),
		array('type' => 'section', 'key' => 'fin',   'title' => 'GAIN & LOSS FINANCING',   'prefix' => array('74'),                  'sign' => 'inc'),
		array('type' => 'section', 'key' => 'other', 'title' => 'LAIN-LAIN (belum dipetakan)', 'prefix' => array(),                 'sign' => 'inc'),
		array('type' => 'summary', 'label' => 'NET PROFIT BEFORE TAX'),
		array('type' => 'section', 'key' => 'tax',   'title' => 'CORPORATE TAX',           'prefix' => array('8'),                   'sign' => 'exp'),
		array('type' => 'summary', 'label' => 'NET PROFIT AFTER TAX', 'final' => true),
	);

	/*
	 * Definisi kolom dari pilihan user.
	 * $opt = array(prev => bool, cur => bool, ytd => bool, py => 0..5, py_mode => 'sama'|'penuh')
	 * Hasil: [array(key, label, bln, thn, field 'sa'|'mut'|'end')]
	 */
	public function columns($bln, $thn, $opt)
	{
		$cols = array();
		$lbl  = sprintf('%02d-%04d', $bln, $thn);
		if (!empty($opt['prev'])) {
			$cols[] = array('key' => 'prev', 'label' => 'Previous YTD', 'sub' => 's.d. bulan lalu', 'bln' => $bln, 'thn' => $thn, 'field' => 'sa');
		}
		if (!empty($opt['cur'])) {
			$cols[] = array('key' => 'cur', 'label' => 'Current Month', 'sub' => $lbl, 'bln' => $bln, 'thn' => $thn, 'field' => 'mut');
		}
		if (!empty($opt['ytd'])) {
			$cols[] = array('key' => 'ytd', 'label' => 'Year-To-Date', 'sub' => 's.d. ' . $lbl, 'bln' => $bln, 'thn' => $thn, 'field' => 'end');
		}
		$py   = max(0, min(5, (int) (isset($opt['py']) ? $opt['py'] : 0)));
		$full = isset($opt['py_mode']) && $opt['py_mode'] === 'penuh';
		for ($i = 1; $i <= $py; $i++) {
			$b      = $full ? 12 : $bln;
			$cols[] = array(
				'key'   => 'py' . $i,
				'label' => $full ? 'Tahun ' . ($thn - $i) : 'YTD ' . ($thn - $i),
				'sub'   => 's.d. ' . sprintf('%02d-%04d', $b, $thn - $i),
				'bln'   => $b,
				'thn'   => $thn - $i,
				'field' => 'end',
			);
		}
		return $cols;
	}

	/*
	 * Hasil:
	 *   cols    : definisi kolom + 'ada' (periode ada di acc_coa)
	 *   rows    : baris tampil berurutan: array(type 'head'|'item'|'sub'|'sum', no, nama, level, v => [key => nilai])
	 *   net     : [key => laba bersih], control [key => -(jumlah saldo akun laba rugi)]
	 *   unmapped: nomor akun yang masuk LAIN-LAIN
	 */
	public function build_lr($kdcab, $bln, $thn, $level, $cols, $hide_zero = true)
	{
		$level = max(3, min(5, (int) $level));
		$main  = $this->index_rows($this->acc_saldo_awal_model->get_list($kdcab, $bln, $thn));

		// nilai bertanda (debit positif) per akun tampil per kolom
		$vals    = array();
		$names   = array();
		$control = array();
		$cache   = array();
		foreach ($cols as &$c) {
			$pk = $c['bln'] . '-' . $c['thn'];
			if (!isset($cache[$pk])) {
				$cache[$pk] = ($c['bln'] == $bln && $c['thn'] == $thn)
					? $main
					: $this->index_rows($this->acc_saldo_awal_model->get_list($kdcab, $c['bln'], $c['thn']));
			}
			$by_no      = $cache[$pk];
			$c['ada']   = count($by_no) > 0;
			$control[$c['key']] = 0;
			foreach ($by_no as $no => $r) {
				if (!$r->is_leaf || !$this->acc_posting_model->is_pl($no)) {
					continue;
				}
				$sa = (float) $r->saldoawal;
				$mu = (float) $r->debet - (float) $r->kredit;
				$v  = $c['field'] === 'sa' ? $sa : ($c['field'] === 'mut' ? $mu : $sa + $mu);
				$control[$c['key']] -= $v;

				// akun tampil berdasarkan COA periode laporan; akun yang hanya ada di periode lain tetap tampil sendiri
				$t = isset($main[$no])
					? $this->display_node($no, $main[$no]->pattern_level, $level, $main)
					: $this->display_node($no, Acc_coa_model::level_of($no), $level, $main);
				if (!isset($names[$t])) {
					$src       = isset($main[$t]) ? $main[$t] : (isset($by_no[$t]) ? $by_no[$t] : $r);
					$names[$t] = array('nama' => trim((string) $src->nama), 'level' => Acc_coa_model::level_of($t));
				}
				$vals[$t][$c['key']] = (isset($vals[$t][$c['key']]) ? $vals[$t][$c['key']] : 0) + $v;
			}
		}
		unset($c);
		$keys = array();
		foreach ($cols as $c) {
			$keys[] = $c['key'];
		}
		$zero = array_fill_keys($keys, 0);

		// kelompokkan akun tampil ke seksi
		$sec_items = array();
		$unmapped  = array();
		ksort($vals, SORT_STRING);
		foreach ($vals as $no => $v) {
			$key = $this->section_of($no);
			if ($key === 'other') {
				$unmapped[] = $no;
			}
			$sec_items[$key][$no] = $v + $zero;
		}

		$rows    = array();
		$running = $zero; // laba kumulatif
		$opex    = $zero; // kontribusi laba seksi beban operasi
		foreach ($this->layout as $L) {
			if ($L['type'] === 'section') {
				$items = isset($sec_items[$L['key']]) ? $sec_items[$L['key']] : array();
				$s     = $L['sign'] === 'inc' ? -1 : 1;
				$shown = array();
				foreach ($items as $no => $v) {
					$disp = array();
					$nz   = false;
					foreach ($keys as $k) {
						$disp[$k] = $s * $v[$k];
						$nz       = $nz || abs($v[$k]) >= self::EPS;
						$running[$k] -= $v[$k];
						if (!empty($L['opex'])) {
							$opex[$k] -= $v[$k];
						}
					}
					if ($nz || !$hide_zero) {
						$shown[$no] = $disp;
					}
				}
				if (!$shown && ($hide_zero || $L['key'] === 'other')) {
					continue;
				}
				$rows[] = array('type' => 'head', 'no' => null, 'nama' => $L['title']);
				$sub    = $zero;
				$g_prev = null;
				$g_sum  = $zero;
				$groups = 0;
				foreach ($level > 3 ? $shown : array() as $no => $disp) { // level 3: tiap akun sudah = grup, tanpa sub total
					$g = substr($no, 0, 4);
					if ($g !== $g_prev) {
						$groups++;
						$g_prev = $g;
					}
				}
				$g_prev = null;
				foreach ($shown as $no => $disp) {
					$g = substr($no, 0, 4);
					if ($groups > 1 && $g !== $g_prev) {
						if ($g_prev !== null) {
							$rows[] = $this->sub_row('Sub Total ' . $this->g_name($g_prev, $main, $names), $g_sum);
						}
						$g_sum  = $zero;
						$g_prev = $g;
						$gno    = $g . '-00-00';
						if ($level > 3 && $gno !== $no) {
							$rows[] = array('type' => 'ghead', 'no' => $gno, 'nama' => $this->g_name($g, $main, $names));
						}
					}
					$rows[] = array('type' => 'item', 'no' => $no, 'nama' => $names[$no]['nama'], 'level' => $names[$no]['level'], 'v' => $disp);
					foreach ($keys as $k) {
						$sub[$k]   += $disp[$k];
						$g_sum[$k] += $disp[$k];
					}
				}
				if ($groups > 1 && $g_prev !== null) {
					$rows[] = $this->sub_row('Sub Total ' . $this->g_name($g_prev, $main, $names), $g_sum);
				}
				$rows[] = array('type' => 'sub', 'nama' => 'Total ' . $L['title'], 'v' => $sub, 'strong' => true);
			} elseif ($L['type'] === 'opex_total') {
				$v = array();
				foreach ($keys as $k) {
					$v[$k] = -$opex[$k];
				}
				$rows[] = array('type' => 'sum', 'nama' => $L['label'], 'v' => $v);
			} else {
				$rows[] = array('type' => 'sum', 'nama' => $L['label'], 'v' => $running, 'final' => !empty($L['final']));
			}
		}

		foreach ($control as $k => $v) {
			$control[$k] = round($v, 2);
		}
		$ok = true;
		foreach ($keys as $k) {
			$ok = $ok && abs($running[$k] - $control[$k]) < self::EPS;
		}
		return array(
			'level'    => $level,
			'cols'     => $cols,
			'rows'     => $rows,
			'net'      => $running,
			'control'  => $control,
			'match'    => $ok,
			'unmapped' => $unmapped,
		);
	}

	/* Seksi untuk nomor akun: prefix terpanjang yang cocok, selain itu 'other'. */
	public function section_of($no)
	{
		$best = 'other';
		$len  = 0;
		foreach ($this->layout as $L) {
			if ($L['type'] !== 'section') {
				continue;
			}
			foreach ($L['prefix'] as $p) {
				if (strlen($p) > $len && strncmp($no, $p, strlen($p)) === 0) {
					$best = $L['key'];
					$len  = strlen($p);
				}
			}
		}
		return $best;
	}

	protected function index_rows($rows)
	{
		$by_no = array();
		foreach ($rows as $r) {
			if ($r->pattern_level !== null && !$r->is_dup) {
				$by_no[$r->no_perkiraan] = $r;
			}
		}
		return $by_no;
	}

	protected function g_name($g, $main, $names)
	{
		$gno = $g . '-00-00';
		if (isset($main[$gno])) {
			return trim((string) $main[$gno]->nama);
		}
		return isset($names[$gno]) ? $names[$gno]['nama'] : $gno;
	}

	protected function sub_row($label, $v)
	{
		return array('type' => 'sub', 'nama' => $label, 'v' => $v, 'strong' => false);
	}
}
