<?php defined('BASEPATH') || exit('No direct script access allowed');

/*
 * Data dashboard Accounting, konsep dashboard gl_metalsindo (per tahun, nilai per bulan):
 *   Omzet, HPP, Laba Kotor | Piutang (AR) vs Hutang (AP) | Laba Bersih | Biaya
 * Sumber: acc_coa (hasil posting) cabang, tahun yang dipilih. Nilai dari akun daun (sama dengan laporan).
 * Saldo bertanda debit positif: saldo akhir = saldoawal + debet - kredit, mutasi = debet - kredit.
 * Pemetaan akun ada di $map (COA metalsindo). Versi lama memakai 1104 (other receivable), 2102 (bank loan),
 * 3903 dan 6200 (tidak ada di COA), sehingga angkanya salah atau kosong.
 */
class Accounting_dashboard_model extends CI_Model
{
	/* prefix nomor akun. 'sign' 1 = debit positif, -1 = kredit positif. */
	public $map = array(
		'kas'     => array('prefix' => array('1101'), 'sign' => 1,  'label' => 'Kas & Bank'),
		'piutang' => array('prefix' => array('1102'), 'sign' => 1,  'label' => 'Piutang Usaha'),
		'hutang'  => array('prefix' => array('2101'), 'sign' => -1, 'label' => 'Hutang Usaha'),
		'omzet'   => array('prefix' => array('4'),    'sign' => -1, 'label' => 'Omzet'),
		'hpp'     => array('prefix' => array('51'),   'sign' => 1,  'label' => 'HPP'),
		'biaya'   => array('prefix' => array('52', '6'), 'sign' => 1, 'label' => 'Biaya Operasional'),
	);

	protected $bulan = array('', 'Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des');

	public function __construct()
	{
		parent::__construct();
		$this->load->model('accounting/acc_saldo_awal_model');
		$this->load->model('accounting/acc_posting_model');
	}

	/* Tahun yang ada di acc_coa cabang, terbaru dulu. */
	public function get_years($kdcab)
	{
		$rows = $this->db->query(
			'SELECT DISTINCT thn FROM acc_coa WHERE kdcab = ? ORDER BY thn DESC',
			array((string) $kdcab)
		)->result();
		$out = array();
		foreach ($rows as $r) {
			$out[] = (int) $r->thn;
		}
		return $out;
	}

	/*
	 * $sampai = bulan terakhir yang dihitung (bulan aktif untuk tahun aktif, 12 untuk tahun lain).
	 * Hasil: labels, months, series (per bulan), kpi, komposisi, posted (bulan => bool), jurnal_terbaru.
	 */
	public function get_summary($kdcab, $thn, $sampai)
	{
		$sampai = max(1, min(12, (int) $sampai));
		$data   = $this->load_year($kdcab, $thn);
		$prev   = $this->load_year($kdcab, $thn - 1);

		$months = array();
		$labels = array();
		$s      = array('omzet' => array(), 'hpp' => array(), 'laba_kotor' => array(), 'piutang' => array(), 'hutang' => array(),
			'laba' => array(), 'laba_kum' => array(), 'biaya' => array(), 'kas' => array());
		for ($b = 1; $b <= $sampai; $b++) {
			$months[] = $b;
			$labels[] = $this->bulan[$b];
			$m        = isset($data[$b]) ? $data[$b] : null;
			$omzet    = $this->sum_mut($m, 'omzet');
			$hpp      = $this->sum_mut($m, 'hpp');
			$s['omzet'][]      = $omzet;
			$s['hpp'][]        = $hpp;
			$s['laba_kotor'][] = round($omzet - $hpp, 2);
			$s['biaya'][]      = $this->sum_mut($m, 'biaya');
			$s['piutang'][]    = $this->sum_end($m, 'piutang');
			$s['hutang'][]     = $this->sum_end($m, 'hutang');
			$s['kas'][]        = $this->sum_end($m, 'kas');
			$s['laba'][]       = $this->laba($m, 'mut');
			$s['laba_kum'][]   = $this->laba($m, 'end');
		}

		$i    = $sampai - 1;
		$last = isset($data[$sampai]) ? $data[$sampai] : null;
		$bef  = $sampai > 1 ? (isset($data[$sampai - 1]) ? $data[$sampai - 1] : null) : (isset($prev[12]) ? $prev[12] : null);
		$ly   = isset($prev[$sampai]) ? $prev[$sampai] : null;

		$kpi = array(
			$this->kpi('Kas & Bank', $s['kas'][$i], $bef ? $this->sum_end($bef, 'kas') : null, 'bulan lalu', '#00a65a', 'fa fa-university'),
			$this->kpi('Piutang Usaha', $s['piutang'][$i], $bef ? $this->sum_end($bef, 'piutang') : null, 'bulan lalu', '#3c8dbc', 'fa fa-file-text-o'),
			$this->kpi('Hutang Usaha', $s['hutang'][$i], $bef ? $this->sum_end($bef, 'hutang') : null, 'bulan lalu', '#dd4b39', 'fa fa-credit-card'),
			$this->kpi('Laba Bersih YTD', $s['laba_kum'][$i], $ly ? $this->laba($ly, 'end') : null, 'YTD tahun lalu', '#f39c12', 'fa fa-line-chart'),
		);

		return array(
			'thn'       => (int) $thn,
			'sampai'    => $sampai,
			'labels'    => $labels,
			'months'    => $months,
			'series'    => $s,
			'total'     => array(
				'omzet'      => array_sum($s['omzet']),
				'hpp'        => array_sum($s['hpp']),
				'laba_kotor' => array_sum($s['laba_kotor']),
				'biaya'      => array_sum($s['biaya']),
				'laba'       => array_sum($s['laba']),
			),
			'kpi'       => $kpi,
			'komposisi' => $this->komposisi($last),
			'posted'    => $this->posted_months($kdcab, $thn),
			'ada_data'  => !empty($data),
			'jurnal_terbaru' => $this->jurnal_terbaru(),
		);
	}

	/*
	 * Akun daun per bulan: [bln => [no => array(sa, d, k)]].
	 * Daun ditentukan per bulan dengan classify (nomor ganda dihitung sekali).
	 */
	protected function load_year($kdcab, $thn)
	{
		$rows = $this->db->query(
			'SELECT id, no_perkiraan, nama, `level`, bln, saldoawal, debet, kredit
			FROM acc_coa WHERE kdcab = ? AND thn = ? ORDER BY bln, no_perkiraan, `level`, id',
			array((string) $kdcab, (int) $thn)
		)->result();
		$by_bln = array();
		foreach ($rows as $r) {
			$by_bln[(int) $r->bln][] = $r;
		}
		$out = array();
		foreach ($by_bln as $b => $list) {
			foreach ($this->acc_saldo_awal_model->classify($list) as $r) {
				if ($r->pattern_level === null || $r->is_dup) {
					continue;
				}
				$out[$b]['names'][$r->no_perkiraan] = trim((string) $r->nama);
				if ($r->is_leaf) {
					$out[$b]['leaf'][$r->no_perkiraan] = array((float) $r->saldoawal, (float) $r->debet, (float) $r->kredit);
				}
			}
		}
		return $out;
	}

	protected function match($no, $key)
	{
		foreach ($this->map[$key]['prefix'] as $p) {
			if (strncmp($no, $p, strlen($p)) === 0) {
				return true;
			}
		}
		return false;
	}

	protected function sum_mut($m, $key)
	{
		return $this->sum($m, $key, 'mut');
	}

	protected function sum_end($m, $key)
	{
		return $this->sum($m, $key, 'end');
	}

	protected function sum($m, $key, $field)
	{
		$t = 0;
		if ($m && isset($m['leaf'])) {
			foreach ($m['leaf'] as $no => $v) {
				if ($this->match($no, $key)) {
					$t += $field === 'mut' ? $v[1] - $v[2] : $v[0] + $v[1] - $v[2];
				}
			}
		}
		return round($this->map[$key]['sign'] * $t, 2);
	}

	/* Laba = -(jumlah akun laba rugi). 'mut' = laba bulan itu, 'end' = laba kumulatif tahun s.d. bulan itu. */
	protected function laba($m, $field)
	{
		$t = 0;
		if ($m && isset($m['leaf'])) {
			foreach ($m['leaf'] as $no => $v) {
				if ($this->acc_posting_model->is_pl($no)) {
					$t += $field === 'mut' ? $v[1] - $v[2] : $v[0] + $v[1] - $v[2];
				}
			}
		}
		return round(-$t, 2);
	}

	protected function kpi($title, $value, $before, $before_label, $color, $icon)
	{
		$growth = null;
		if ($before !== null && abs($before) >= 0.005) {
			$growth = round(($value - $before) / abs($before) * 100, 1);
		}
		return array('title' => $title, 'value' => $value, 'before' => $before, 'growth' => $growth,
			'before_label' => $before_label, 'color' => $color, 'icon' => $icon);
	}

	/* Komposisi beban YTD (saldo akhir) per akun level 2 untuk akun beban 5xxx-8xxx yang bersaldo debit. */
	protected function komposisi($m)
	{
		$sum = array();
		if ($m && isset($m['leaf'])) {
			foreach ($m['leaf'] as $no => $v) {
				if (!in_array($no[0], array('5', '6', '7', '8'), true)) {
					continue;
				}
				$g        = substr($no, 0, 2) . '00-00-00';
				$sum[$g]  = (isset($sum[$g]) ? $sum[$g] : 0) + $v[0] + $v[1] - $v[2];
			}
		}
		ksort($sum, SORT_STRING);
		$labels = array();
		$values = array();
		foreach ($sum as $g => $v) {
			if ($v < 0.005) {
				continue;
			}
			$labels[] = isset($m['names'][$g]) ? $m['names'][$g] : $g;
			$values[] = round($v, 2);
		}
		return array('labels' => $labels, 'values' => $values);
	}

	/* [bln => true] untuk bulan yang sudah diposting. */
	protected function posted_months($kdcab, $thn)
	{
		$out = array();
		if (!$this->db->table_exists('acc_periode')) {
			return $out;
		}
		$rows = $this->db->query(
			"SELECT periode, stspost FROM acc_periode WHERE kdcab = ? AND periode LIKE ?",
			array(acc_period_branch_key($kdcab), '%-' . (int) $thn)
		)->result();
		foreach ($rows as $r) {
			if ($r->stspost === '1') {
				$out[(int) substr($r->periode, 0, 2)] = true;
			}
		}
		return $out;
	}

	/* 10 transaksi terakhir di acc_jurnal (dikelompokkan per tipe + nomor). acc_jurnal tidak punya kolom cabang. */
	public function jurnal_terbaru($limit = 10)
	{
		return $this->db->query(
			"SELECT tipe, nomor, MAX(tanggal) tanggal, MAX(keterangan) keterangan, SUM(IFNULL(debet,0)) total
			FROM acc_jurnal
			WHERE nomor <> '' AND tanggal IS NOT NULL AND tanggal > '1000-01-01'
			GROUP BY tipe, nomor
			ORDER BY MAX(tanggal) DESC, MAX(id) DESC
			LIMIT " . (int) $limit
		)->result();
	}
}
