<?php defined('BASEPATH') || exit('No direct script access allowed');

/*
 * Model Saldo Awal (modul Accounting), konsep Gl_laporan/saldoawal gl_metalsindo.
 * Tabel acc_coa (per kdcab, bln, thn). Kolom saldoawal: nilai bertanda, debit positif
 * (saldo akhir = saldoawal + debet - kredit, sama dengan laporan lama).
 * Saldo diinput di akun level 5. Akun level 1-4 dihitung lewat "Posting Saldo".
 */
class Acc_saldo_awal_model extends CI_Model
{
	const MAX_ABS = 1e15;

	public function __construct()
	{
		parent::__construct();
		$this->load->model('accounting/acc_coa_model');
	}

	/* Periode yang ada di acc_coa untuk cabang: array('MM-YYYY' => array(bln, thn, label)), terbaru dulu. */
	public function get_periods($kdcab)
	{
		$rows = $this->db->query(
			'SELECT DISTINCT bln, thn FROM acc_coa WHERE kdcab = ? ORDER BY thn DESC, bln DESC',
			array((string) $kdcab)
		)->result();
		$out = array();
		foreach ($rows as $r) {
			$label       = sprintf('%02d-%04d', $r->bln, $r->thn);
			$out[$label] = array('bln' => (int) $r->bln, 'thn' => (int) $r->thn, 'label' => $label);
		}
		return $out;
	}

	/* Akun periode + flag hasil classify(): pattern_level, is_leaf, is_dup. */
	public function get_list($kdcab, $bln, $thn)
	{
		$rows = $this->db->query(
			'SELECT id, no_perkiraan, nama, `level`, tipe, faktor, saldoawal, debet, kredit,
				IFNULL(saldo_valas, 0) saldo_valas, IFNULL(nilai_valas_debet, 0) nilai_valas_debet,
				IFNULL(nilai_valas_kredit, 0) nilai_valas_kredit, IFNULL(kurs_akhir_bulan, 0) kurs_akhir_bulan
			FROM acc_coa WHERE kdcab = ? AND bln = ? AND thn = ? ORDER BY no_perkiraan, `level`, id',
			array((string) $kdcab, (int) $bln, (int) $thn)
		)->result();
		return $this->classify($rows);
	}

	/* Panjang prefix nomor yang dibagi semua turunan akun level L. */
	protected static $prefix_len = array(1 => 1, 2 => 2, 3 => 5, 4 => 8);

	/*
	 * Tandai setiap baris:
	 *   pattern_level : level menurut pola nomor (NULL bila format salah)
	 *   is_dup        : nomor sama sudah muncul di baris lain (level tersimpan beda). Hanya baris pertama
	 *                   (level tersimpan = pola, atau id terkecil) yang dihitung dan bisa diedit.
	 *   is_leaf       : tidak punya turunan di periode ini -> saldo diinput manual.
	 *                   Bukan daun -> saldo = jumlah daun di bawahnya (Posting Saldo).
	 */
	public function classify($rows)
	{
		$canon = array();
		foreach ($rows as $r) {
			$r->pattern_level = Acc_coa_model::level_of($r->no_perkiraan);
			$no = $r->no_perkiraan;
			if (!isset($canon[$no]) || ((int) $canon[$no]->level !== $canon[$no]->pattern_level && (int) $r->level === $r->pattern_level)) {
				$canon[$no] = $r;
			}
		}
		$nos = array_keys($canon);
		foreach ($rows as $r) {
			$r->is_dup  = ($canon[$r->no_perkiraan] !== $r);
			$r->is_leaf = true;
			$lv = $r->pattern_level;
			if ($lv !== null && $lv < 5) {
				$p = substr($r->no_perkiraan, 0, self::$prefix_len[$lv]);
				foreach ($nos as $other) {
					if ($other !== $r->no_perkiraan && strncmp($other, $p, strlen($p)) === 0
						&& Acc_coa_model::level_of($other) > $lv) {
						$r->is_leaf = false;
						break;
					}
				}
			}
		}
		return $rows;
	}

	public function get_row($id, $kdcab)
	{
		return $this->db->query(
			'SELECT * FROM acc_coa WHERE id = ? AND kdcab = ?',
			array((int) $id, (string) $kdcab)
		)->row();
	}

	/* Ubah saldo awal satu akun level 5 (menurut pola nomor). */
	public function update_saldo($id, $kdcab, $value)
	{
		$row = $this->get_row($id, $kdcab);
		if (!$row) {
			return $this->fail('Akun tidak ditemukan di cabang ' . $kdcab . '.');
		}
		$info = null;
		foreach ($this->get_list($kdcab, $row->bln, $row->thn) as $r) {
			if ((int) $r->id === (int) $row->id) {
				$info = $r;
			}
		}
		if (!$info || $info->pattern_level === null) {
			return $this->fail('Format nomor akun tidak valid.');
		}
		if ($info->is_dup) {
			return $this->fail('Nomor ' . $row->no_perkiraan . ' tercatat ganda. Edit baris utamanya.');
		}
		if (!$info->is_leaf) {
			return $this->fail('Akun ' . $row->no_perkiraan . ' punya akun anak, saldonya dihitung lewat Posting Saldo.');
		}
		$value = $this->parse_number($value);
		if ($value === null) {
			return $this->fail('Saldo awal harus berupa angka.');
		}
		$this->db->where('id', (int) $row->id)->update('acc_coa', array('saldoawal' => $value));
		return array(
			'ok'           => true,
			'no_perkiraan' => $row->no_perkiraan,
			'periode'      => sprintf('%02d-%04d', $row->bln, $row->thn),
			'lama'         => (float) $row->saldoawal,
			'baru'         => $value,
		);
	}

	/*
	 * Posting saldo: saldoawal akun induk = jumlah saldoawal akun daun di bawahnya.
	 * Daun = akun tanpa turunan (biasanya level 5). Level dari pola nomor, prefix turunan:
	 *   L4 '1101-01-' | L3 '1101-' | L2 '11' | L1 '1'
	 * Nomor ganda dihitung sekali (baris utama). Baris ganda lain ikut diisi nilai yang sama bila induk.
	 * Versi lama hanya mengisi level 4 dan 3 dan menjumlahkan berdasarkan level tersimpan.
	 */
	public function posting($kdcab, $bln, $thn)
	{
		$rows = $this->get_list($kdcab, $bln, $thn);
		if (!$rows) {
			return $this->fail('Tidak ada akun di acc_coa untuk periode ' . sprintf('%02d-%04d', $bln, $thn) . '.');
		}

		$sum = array(1 => array(), 2 => array(), 3 => array(), 4 => array());
		foreach ($rows as $r) {
			if (!$r->is_leaf || $r->is_dup || $r->pattern_level === null) {
				continue;
			}
			foreach (self::$prefix_len as $lv => $len) {
				if ($lv >= $r->pattern_level) {
					break;
				}
				$p = substr($r->no_perkiraan, 0, $len);
				$sum[$lv][$p] = (isset($sum[$lv][$p]) ? $sum[$lv][$p] : 0) + (float) $r->saldoawal;
			}
		}

		$changed = 0;
		$this->db->trans_start();
		foreach ($rows as $r) {
			$lv = $r->pattern_level;
			if ($lv === null || $r->is_leaf) {
				continue;
			}
			$p   = substr($r->no_perkiraan, 0, self::$prefix_len[$lv]);
			$val = round(isset($sum[$lv][$p]) ? $sum[$lv][$p] : 0, 2);
			if (abs($val - (float) $r->saldoawal) > 0.004) {
				$this->db->where('id', (int) $r->id)->update('acc_coa', array('saldoawal' => $val));
				$changed++;
			}
		}
		$this->db->trans_complete();

		if (!$this->db->trans_status()) {
			return $this->fail('Gagal posting saldo.');
		}
		return array('ok' => true, 'changed' => $changed, 'periode' => sprintf('%02d-%04d', $bln, $thn));
	}

	/* Terima '1234.5', '-1234,5', '1.234.567,89', '1,234,567.89'. NULL bila bukan angka. */
	public function parse_number($v)
	{
		$s = str_replace(' ', '', trim((string) $v));
		if ($s === '') {
			return 0.0;
		}
		if (preg_match('/^-?\d{1,3}(\.\d{3})+(,\d+)?$/', $s)) {
			$s = str_replace(array('.', ','), array('', '.'), $s);
		} elseif (preg_match('/^-?\d{1,3}(,\d{3})+(\.\d+)?$/', $s)) {
			$s = str_replace(',', '', $s);
		} else {
			$s = str_replace(',', '.', $s);
		}
		if (!is_numeric($s) || abs((float) $s) >= self::MAX_ABS) {
			return null;
		}
		return round((float) $s, 2);
	}

	protected function fail($message)
	{
		return array('ok' => false, 'message' => $message);
	}
}
