<?php defined('BASEPATH') || exit('No direct script access allowed');

/*
 * Posting Jurnal (modul Accounting), adopsi Posting_new gl_metalsindo.
 *
 * Sumber : tabel `acc_jurnal` (database default). Dibaca saja.
 * Tujuan : acc_coa (debet/kredit periode, saldoawal periode berikutnya), acc_periode (stspost).
 *
 * Alur posting periode P:
 *   1. Cek: jurnal P balance per transaksi, semua akun ada di acc_coa P dan bukan akun induk.
 *   2. Nol-kan debet/kredit acc_coa P, isi mutasi akun daun, jumlahkan ke semua level induk (1-4).
 *   3. Bawa saldo akhir P ke saldoawal periode P+1 (baris P+1 dibuat bila belum ada):
 *        - neraca dan laba rugi: saldo akhir (laba rugi kumulatif dalam tahun berjalan)
 *        - P = Desember: akun laba rugi P+1 = 0, saldonya ditutup ke akun laba ditahan
 *   4. acc_periode.stspost = '1'.
 * Saldo bertanda, debit positif: saldo akhir = saldoawal + debet - kredit.
 */
class Acc_posting_model extends CI_Model
{
	const SRC_TABLE    = 'acc_jurnal';
	const LABA_DITAHAN  = '3801-01-01'; // RETAINED EARNING LAST YEAR, tujuan tutup buku Desember / Tutup Tahun
	const LABA_BERJALAN = '3801-02-01'; // RETAINED EARNING CURRENT YEAR, hanya tampilan laba berjalan di Neraca
	const EPS           = 0.005;

	/* Digit pertama akun laba rugi (4 pendapatan ... 8 pajak, 9 bila dipakai). */
	protected $pl_digits = array('4', '5', '6', '7', '8', '9');

	protected static $prefix_len = array(1 => 1, 2 => 2, 3 => 5, 4 => 8);

	public function __construct()
	{
		parent::__construct();
		$this->load->helper('acc_nomor');
		$this->load->model('accounting/acc_coa_model');
		$this->load->model('accounting/acc_saldo_awal_model');
		$this->load->model('accounting/acc_periode_model');
	}

	public function is_pl($no)
	{
		return in_array(substr((string) $no, 0, 1), $this->pl_digits, true);
	}

	public static function next_period($bln, $thn)
	{
		$bln = (int) $bln + 1;
		$thn = (int) $thn;
		if ($bln > 12) {
			$bln = 1;
			$thn++;
		}
		return array('bln' => $bln, 'thn' => $thn, 'label' => sprintf('%02d-%04d', $bln, $thn));
	}

	public function get_periode_row($kdcab, $label)
	{
		if (!$this->acc_periode_model->table_exists()) {
			return null;
		}
		return $this->db->query(
			'SELECT * FROM acc_periode WHERE kdcab = ? AND periode = ? ORDER BY id LIMIT 1',
			array(acc_period_branch_key($kdcab), (string) $label)
		)->row();
	}

	// ------------------------------------------------------------------
	// Pemeriksaan
	// ------------------------------------------------------------------

	/*
	 * Cek periode tanpa menulis apa pun.
	 * Hasil: ok, errors[], warnings[], summary, unbalanced[], missing[], parents[], accounts[], next.
	 */
	public function check($kdcab, $bln, $thn)
	{
		$label = sprintf('%02d-%04d', $bln, $thn);
		$out   = array(
			'ok' => false, 'periode' => $label, 'errors' => array(), 'warnings' => array(),
			'summary' => array('baris' => 0, 'transaksi' => 0, 'debet' => 0, 'kredit' => 0, 'laba' => 0),
			'unbalanced' => array(), 'missing' => array(), 'parents' => array(), 'accounts' => array(), 'next' => null,
		);

		$per = $this->get_periode_row($kdcab, $label);
		if (!$per) {
			$out['errors'][] = 'Periode ' . $label . ' tidak ada di acc_periode cabang ' . $kdcab . '.';
		} elseif ($per->stsaktif !== 'O') {
			$out['errors'][] = 'Periode ' . $label . ' bukan periode aktif. Aktifkan lewat menu Periode Akuntansi.';
		} elseif ($per->stslock === '1') {
			$out['errors'][] = 'Periode ' . $label . ' sudah dikunci.';
		}

		$coa = $this->acc_saldo_awal_model->get_list($kdcab, $bln, $thn);
		if (!$coa) {
			$out['errors'][] = 'acc_coa periode ' . $label . ' kosong. Jalankan Sinkron ke Periode di Chart of Account.';
			return $out;
		}
		$by_no = array();
		foreach ($coa as $r) {
			if (!$r->is_dup) {
				$by_no[$r->no_perkiraan] = $r;
			}
		}

		// Jurnal periode, per baris.
		$from = sprintf('%04d-%02d-01', $thn, $bln);
		$np   = self::next_period($bln, $thn);
		$to   = sprintf('%04d-%02d-01', $np['thn'], $np['bln']);
		$patterns = acc_journal_branch_patterns($kdcab, $bln, $thn);
		$scope = implode(' OR ', array_fill(0, count($patterns), 'nomor LIKE ?'));
		$rows = $this->db->query(
			'SELECT tipe, nomor, no_reff, tanggal, no_perkiraan, IFNULL(debet, 0) debet, IFNULL(kredit, 0) kredit,
				IFNULL(nilai_valas_debet, 0) vd, IFNULL(nilai_valas_kredit, 0) vk
			FROM `' . self::SRC_TABLE . '` WHERE tanggal >= ? AND tanggal < ? AND (' . $scope . ')',
			array_merge(array($from, $to), $patterns)
		)->result();

		$groups = array();
		$acc    = array();
		$miss   = array();
		foreach ($rows as $j) {
			$d  = max(0, (float) $j->debet);
			$k  = max(0, (float) $j->kredit);
			$vd = (float) $j->vd;
			$vk = (float) $j->vk;
			if ($d == 0 && $k == 0 && $vd == 0 && $vk == 0) {
				continue;
			}
			$out['summary']['baris']++;
			$out['summary']['debet']  += $d;
			$out['summary']['kredit'] += $k;

			$ref = trim((string) $j->nomor) !== '' ? trim($j->nomor) : trim((string) $j->no_reff);
			$key = $j->tipe . '|' . $ref;
			if (!isset($groups[$key])) {
				$groups[$key] = array('tipe' => $j->tipe, 'ref' => $ref, 'tanggal' => $j->tanggal, 'debet' => 0, 'kredit' => 0);
			}
			$groups[$key]['debet']  += $d;
			$groups[$key]['kredit'] += $k;

			$no = trim((string) $j->no_perkiraan);
			if (!isset($acc[$no])) {
				$acc[$no] = array('debet' => 0, 'kredit' => 0, 'valas_debet' => 0, 'valas_kredit' => 0);
			}
			$acc[$no]['debet']        += $d;
			$acc[$no]['kredit']       += $k;
			$acc[$no]['valas_debet']  += $vd;
			$acc[$no]['valas_kredit'] += $vk;
			// Akun tidak dikenal: simpan maksimal 5 transaksi sebagai contoh.
			if (!isset($by_no[$no])) {
				if (!isset($miss[$no])) {
					$miss[$no] = array();
				}
				if (count($miss[$no]) < 5 && !in_array($key, $miss[$no], true)) {
					$miss[$no][] = $key;
				}
			}
		}
		$out['summary']['transaksi'] = count($groups);

		foreach ($groups as $g) {
			if (abs($g['debet'] - $g['kredit']) > self::EPS) {
				$out['unbalanced'][] = $g;
			}
		}
		if ($out['unbalanced']) {
			$out['errors'][] = count($out['unbalanced']) . ' transaksi jurnal tidak balance.';
		}
		if (abs($out['summary']['debet'] - $out['summary']['kredit']) > self::EPS && !$out['unbalanced']) {
			$out['errors'][] = 'Total debet dan kredit periode tidak sama.';
		}

		foreach ($miss as $no => $keys) {
			$out['missing'][] = array('no_perkiraan' => $no, 'transaksi' => $keys);
		}
		if ($out['missing']) {
			$out['errors'][] = count($out['missing']) . ' no. perkiraan di jurnal tidak ada di acc_coa ' . $label . '.';
		}

		$laba = 0;
		foreach ($acc as $no => $m) {
			$r = isset($by_no[$no]) ? $by_no[$no] : null;
			if ($r && !$r->is_leaf) {
				$out['parents'][] = array('no_perkiraan' => $no, 'nama' => $r->nama);
			}
			if ($this->is_pl($no)) {
				$laba += $m['kredit'] - $m['debet'];
			}
			$out['accounts'][] = array(
				'no_perkiraan' => $no,
				'nama'         => $r ? $r->nama : null,
				'debet'        => round($m['debet'], 2),
				'kredit'       => round($m['kredit'], 2),
				'valas_debet'  => round($m['valas_debet'], 2),
				'valas_kredit' => round($m['valas_kredit'], 2),
			);
		}
		usort($out['accounts'], function ($a, $b) {
			return strcmp($a['no_perkiraan'], $b['no_perkiraan']);
		});
		if ($out['parents']) {
			$out['errors'][] = count($out['parents']) . ' jurnal memakai akun induk. Jurnal harus ke akun tanpa anak.';
		}
		$out['summary']['laba']   = round($laba, 2);
		$out['summary']['debet']  = round($out['summary']['debet'], 2);
		$out['summary']['kredit'] = round($out['summary']['kredit'], 2);

		if ($out['summary']['baris'] === 0) {
			$out['warnings'][] = 'Tidak ada jurnal di periode ' . $label . '. Posting tetap bisa untuk membawa saldo ke periode berikutnya.';
		}
		$null_date = (int) $this->db->query("SELECT COUNT(*) n FROM `" . self::SRC_TABLE . "` WHERE (tanggal IS NULL OR tanggal < '1000-01-01') AND (IFNULL(debet,0) <> 0 OR IFNULL(kredit,0) <> 0)")->row()->n;
		if ($null_date > 0) {
			$out['warnings'][] = $null_date . ' baris jurnal tanpa tanggal tidak ikut periode mana pun.';
		}

		if ((int) $bln === 12 && !isset($by_no[self::LABA_DITAHAN])) {
			$out['errors'][] = 'Akun laba ditahan ' . self::LABA_DITAHAN . ' tidak ada di acc_coa. Diperlukan untuk tutup buku Desember.';
		}

		$next_per  = $this->get_periode_row($kdcab, $np['label']);
		$next_rows = (int) $this->db->query(
			'SELECT COUNT(*) n FROM acc_coa WHERE kdcab = ? AND bln = ? AND thn = ?',
			array((string) $kdcab, $np['bln'], $np['thn'])
		)->row()->n;
		$out['next'] = array('label' => $np['label'], 'coa_ada' => $next_rows > 0, 'sudah_posting' => $next_per && $next_per->stspost === '1');
		if ($out['next']['sudah_posting']) {
			$out['warnings'][] = 'Periode ' . $np['label'] . ' sudah pernah diposting. Saldo awalnya akan berubah, posting ulang periode itu setelah ini.';
		}
		if ($per && $per->stspost === '1') {
			$out['warnings'][] = 'Periode ' . $label . ' sudah pernah diposting. Posting ulang menimpa hasil sebelumnya.';
		}

		$out['ok'] = !$out['errors'];
		return $out;
	}

	// ------------------------------------------------------------------
	// Posting
	// ------------------------------------------------------------------

	public function post($kdcab, $bln, $thn)
	{
		$lock = 'acc_posting_' . $kdcab;
		$l    = $this->db->query('SELECT GET_LOCK(?, 10) l', array($lock))->row();
		if (!$l || (int) $l->l !== 1) {
			return array('ok' => false, 'message' => 'Posting cabang ini sedang berjalan, coba lagi.');
		}
		try {
			$nonTransactional = acc_non_transactional_tables(array('acc_coa', 'acc_periode', 'acc_jurnal'));
			if ($nonTransactional) {
				return array('ok' => false, 'message' => 'Posting memerlukan tabel InnoDB: ' . implode(', ', $nonTransactional) . '.');
			}
			$chk = $this->check($kdcab, $bln, $thn);
			if (!$chk['ok']) {
				return array('ok' => false, 'message' => 'Posting dibatalkan, periksa hasil cek.', 'check' => $chk);
			}
			$np  = self::next_period($bln, $thn);
			$mut = array();
			foreach ($chk['accounts'] as $a) {
				$mut[$a['no_perkiraan']] = $a;
			}

			$this->db->trans_start();

			// 1. Mutasi periode (rupiah semua level, valas hanya akun daun).
			$this->db->query(
				'UPDATE acc_coa SET debet = 0, kredit = 0, nilai_valas_debet = 0, nilai_valas_kredit = 0
				WHERE kdcab = ? AND bln = ? AND thn = ?',
				array((string) $kdcab, (int) $bln, (int) $thn)
			);
			$coa       = $this->acc_saldo_awal_model->get_list($kdcab, $bln, $thn);
			$sum       = $this->rollup($coa, $mut);
			$end       = array(); // saldo akhir akun daun
			$end_valas = array(); // saldo akhir valas akun daun
			foreach ($coa as $r) {
				if ($r->pattern_level === null) {
					continue;
				}
				$vd = $vk = 0;
				if ($r->is_leaf) {
					$m  = (!$r->is_dup && isset($mut[$r->no_perkiraan])) ? $mut[$r->no_perkiraan] : null;
					$d  = $m ? $m['debet'] : 0;
					$k  = $m ? $m['kredit'] : 0;
					$vd = $m ? $m['valas_debet'] : 0;
					$vk = $m ? $m['valas_kredit'] : 0;
					if (!$r->is_dup) {
						$end[$r->no_perkiraan]       = (float) $r->saldoawal + $d - $k;
						$end_valas[$r->no_perkiraan] = (float) $r->saldo_valas + $vd - $vk;
					}
				} else {
					$p = substr($r->no_perkiraan, 0, self::$prefix_len[$r->pattern_level]);
					$d = isset($sum[$r->pattern_level][$p]) ? $sum[$r->pattern_level][$p]['debet'] : 0;
					$k = isset($sum[$r->pattern_level][$p]) ? $sum[$r->pattern_level][$p]['kredit'] : 0;
				}
				if ($d != 0 || $k != 0 || $vd != 0 || $vk != 0) {
					$this->db->where('id', (int) $r->id)->update('acc_coa', array(
						'debet'              => round($d, 2),
						'kredit'             => round($k, 2),
						'nilai_valas_debet'  => round($vd, 2),
						'nilai_valas_kredit' => round($vk, 2),
					));
				}
			}

			// 2. Saldo awal periode berikutnya.
			$tutup = ((int) $bln === 12);
			list($created, $ditahan, $roll) = $this->carry($kdcab, $bln, $thn, $end, $end_valas);

			if (!$roll['ok']) {
				$this->db->trans_rollback();
				return array('ok' => false, 'message' => 'Saldo awal periode berikutnya gagal dihitung.');
			}
			$this->db->query(
				"UPDATE acc_periode SET stspost = '1', post_laba = '1' WHERE kdcab = ? AND periode = ?",
				array(acc_period_branch_key($kdcab), $chk['periode'])
			);
			if (!$this->db->trans_complete()) {
				return array('ok' => false, 'message' => 'Posting gagal, data dikembalikan.');
			}

			return array(
				'ok'           => true,
				'periode'      => $chk['periode'],
				'next'         => $np['label'],
				'next_dibuat'  => $created,
				'tutup_buku'   => $tutup,
				'laba_ditahan' => $tutup ? round(-$ditahan, 2) : null,
				'summary'      => $chk['summary'],
				'warnings'     => $chk['warnings'],
			);
		} finally {
			$this->db->query('SELECT RELEASE_LOCK(?)', array($lock));
		}
	}

	/*
	 * Bawa saldo akhir akun daun periode P ke saldo awal P+1 (baris P+1 dibuat bila belum ada).
	 * P = Desember: akun laba rugi P+1 = 0, jumlahnya masuk ke LABA_DITAHAN.
	 * $end = array(no_perkiraan => saldo akhir) akun daun. Dipanggil di dalam transaksi.
	 * $end_valas = array(no_perkiraan => saldo akhir valas) akun daun, dibawa ke saldo_valas P+1
	 * (akun laba rugi saat Desember = 0).
	 * Hasil: array(jumlah baris baru, total saldo akhir laba rugi yang ditutup, hasil posting saldo awal induk).
	 */
	protected function carry($kdcab, $bln, $thn, $end, $end_valas = array())
	{
		$np      = self::next_period($bln, $thn);
		$created = $this->ensure_period_rows($kdcab, $bln, $thn, $np);
		$tutup   = ((int) $bln === 12);
		$ditahan = 0;
		$next    = array();
		foreach ($end as $no => $v) {
			if ($tutup && $this->is_pl($no)) {
				$ditahan += $v;
				$next[$no] = 0;
			} else {
				$next[$no] = $v;
			}
		}
		if ($tutup) {
			$next[self::LABA_DITAHAN] = (isset($next[self::LABA_DITAHAN]) ? $next[self::LABA_DITAHAN] : 0) + $ditahan;
		}
		foreach ($next as $no => $v) {
			$set = array('saldoawal' => round($v, 2));
			if (isset($end_valas[$no])) {
				$set['saldo_valas'] = ($tutup && $this->is_pl($no)) ? 0 : round($end_valas[$no], 2);
			}
			$this->db->where(array('kdcab' => (string) $kdcab, 'bln' => $np['bln'], 'thn' => $np['thn'], 'no_perkiraan' => $no))
				->update('acc_coa', $set);
		}
		$roll = $this->acc_saldo_awal_model->posting($kdcab, $np['bln'], $np['thn']);
		return array($created, $ditahan, $roll);
	}

	/* Saldo akhir akun daun (bukan ganda) periode dari acc_coa: array(no => saldoawal + debet - kredit). */
	public function leaf_end_balances($kdcab, $bln, $thn)
	{
		$end = array();
		foreach ($this->acc_saldo_awal_model->get_list($kdcab, $bln, $thn) as $r) {
			if ($r->pattern_level !== null && $r->is_leaf && !$r->is_dup) {
				$end[$r->no_perkiraan] = (float) $r->saldoawal + (float) $r->debet - (float) $r->kredit;
			}
		}
		return $end;
	}

	/* Saldo akhir valas akun daun (bukan ganda): array(no => saldo_valas + nilai_valas_debet - nilai_valas_kredit). */
	public function leaf_end_valas($kdcab, $bln, $thn)
	{
		$end = array();
		foreach ($this->acc_saldo_awal_model->get_list($kdcab, $bln, $thn) as $r) {
			if ($r->pattern_level !== null && $r->is_leaf && !$r->is_dup) {
				$end[$r->no_perkiraan] = (float) $r->saldo_valas + (float) $r->nilai_valas_debet - (float) $r->nilai_valas_kredit;
			}
		}
		return $end;
	}

	/*
	 * Hitung ulang saldo awal periode berikutnya dari saldo akhir P yang tersimpan (tanpa membaca jurnal).
	 * Dipakai Tutup Tahun (P = Desember).
	 */
	public function carry_forward($kdcab, $bln, $thn)
	{
		$end = $this->leaf_end_balances($kdcab, $bln, $thn);
		if (!$end) {
			return array('ok' => false, 'message' => 'acc_coa periode ' . sprintf('%02d-%04d', $bln, $thn) . ' kosong.');
		}
		$this->db->trans_start();
		list($created, $ditahan, $roll) = $this->carry($kdcab, $bln, $thn, $end, $this->leaf_end_valas($kdcab, $bln, $thn));
		$this->db->trans_complete();
		if (!$this->db->trans_status() || !$roll['ok']) {
			return array('ok' => false, 'message' => 'Gagal menghitung saldo awal periode berikutnya, data dikembalikan.');
		}
		return array('ok' => true, 'next_dibuat' => $created, 'laba_rugi' => round($ditahan, 2));
	}

	/* Unposting: debet/kredit periode = 0, stspost = 0. Saldo awal periode berikutnya tidak diubah. */
	public function unpost($kdcab, $bln, $thn)
	{
		$lock = 'acc_posting_' . $kdcab;
		$acquired = $this->db->query('SELECT GET_LOCK(?, 10) l', array($lock))->row();
		if (!$acquired || (int) $acquired->l !== 1) {
			return array('ok' => false, 'message' => 'Posting cabang ini sedang berjalan, coba lagi.');
		}
		try {
			$nonTransactional = acc_non_transactional_tables(array('acc_coa', 'acc_periode'));
			if ($nonTransactional) {
				return array('ok' => false, 'message' => 'Posting memerlukan tabel InnoDB: ' . implode(', ', $nonTransactional) . '.');
			}
			$label = sprintf('%02d-%04d', $bln, $thn);
			$per = $this->get_periode_row($kdcab, $label);
			if (!$per || $per->stsaktif !== 'O') {
				return array('ok' => false, 'message' => 'Hanya periode aktif yang bisa di-unposting.');
			}
			if ($per->stslock === '1') {
				return array('ok' => false, 'message' => 'Periode ' . $label . ' sudah dikunci.');
			}
			$this->db->trans_start();
			$this->db->query(
				'UPDATE acc_coa SET debet = 0, kredit = 0, nilai_valas_debet = 0, nilai_valas_kredit = 0 WHERE kdcab = ? AND bln = ? AND thn = ?',
				array((string) $kdcab, (int) $bln, (int) $thn)
			);
			$this->db->query(
				"UPDATE acc_periode SET stspost = '0', post_laba = '0' WHERE kdcab = ? AND periode = ?",
				array(acc_period_branch_key($kdcab), $label)
			);
			if (!$this->db->trans_complete()) {
				return array('ok' => false, 'message' => 'Unposting gagal.');
			}
			return array('ok' => true, 'periode' => $label);
		} finally {
			$this->db->query('SELECT RELEASE_LOCK(?)', array($lock));
		}
	}

	// ------------------------------------------------------------------

	/* Jumlah mutasi akun daun per prefix induk: $sum[level][prefix] = array(debet, kredit). */
	protected function rollup($coa, $mut)
	{
		$sum = array(1 => array(), 2 => array(), 3 => array(), 4 => array());
		foreach ($coa as $r) {
			if (!$r->is_leaf || $r->is_dup || $r->pattern_level === null || !isset($mut[$r->no_perkiraan])) {
				continue;
			}
			foreach (self::$prefix_len as $lv => $len) {
				if ($lv >= $r->pattern_level) {
					break;
				}
				$p = substr($r->no_perkiraan, 0, $len);
				if (!isset($sum[$lv][$p])) {
					$sum[$lv][$p] = array('debet' => 0, 'kredit' => 0);
				}
				$sum[$lv][$p]['debet']  += $mut[$r->no_perkiraan]['debet'];
				$sum[$lv][$p]['kredit'] += $mut[$r->no_perkiraan]['kredit'];
			}
		}
		return $sum;
	}

	/* Salin akun periode ini ke periode berikutnya bila belum ada (saldo 0). Mengembalikan jumlah baris baru. */
	protected function ensure_period_rows($kdcab, $bln, $thn, $np)
	{
		$this->db->query(
			'INSERT IGNORE INTO acc_coa
				(no_perkiraan, nama, kdcab, saldoawal, bln, thn, debet, kredit, tmp, tipe, `level`, grup, faktor, cf_grup, cf_urut, cf_child)
			SELECT no_perkiraan, nama, kdcab, 0, ?, ?, 0, 0, tmp, tipe, `level`, grup, faktor, cf_grup, cf_urut, cf_child
			FROM acc_coa WHERE kdcab = ? AND bln = ? AND thn = ? ORDER BY id',
			array($np['bln'], $np['thn'], (string) $kdcab, (int) $bln, (int) $thn)
		);
		return (int) $this->db->affected_rows();
	}
}
