<?php defined('BASEPATH') || exit('No direct script access allowed');

/*
 * Periode End (revaluasi valas akhir bulan), adopsi Posting_new/periode_end + proses_periode_end ori_gl.
 *
 * Tabel:
 *   acc_master_coa.mata_uang      : akun valas (kode 3 huruf, diisi di Chart of Account)
 *   acc_coa.saldo_valas, nilai_valas_debet/kredit : saldo dan mutasi valas (diisi Posting Jurnal dari acc_jurnal)
 *   acc_coa.kurs_akhir_bulan      : kurs periode end yang dipakai
 *   acc_periode_end               : riwayat input kurs (setiap proses)
 *   acc_periode_end_proses        : kurs terakhir per bulan (dihapus lalu diisi ulang setiap proses)
 *   acc_javh + acc_jurnal (JV)    : jurnal selisih kurs, keterangan header 'Periode End MM-YYYY'
 *
 * Alur proses periode aktif P:
 *   1. Cek jurnal P (sama dengan Posting Jurnal). Gagal -> berhenti, tidak ada yang diubah.
 *   2. Hapus JV Periode End P yang lama, posting P (saldo tanpa revaluasi lama).
 *   3. Simpan kurs.
 *   4. Per akun valas (mata uang berkurs > 0, saldo valas akhir <> 0):
 *        saldo IDR  = saldoawal + debet - kredit           (bertanda, debit positif)
 *        saldo val  = saldo_valas + valas debet - kredit   (bertanda)
 *        selisih    = round(saldo val * kurs) - saldo IDR
 *        selisih > 0: debet akun, kredit SELISIH_KURS; selisih < 0: kredit akun, debet SELISIH_KURS
 *      Satu JV untuk semua akun, tanggal akhir bulan.
 *   5. Posting P lagi agar acc_coa memuat JV Periode End.
 * Rumus bertanda ini sama hasilnya dengan cabang per jenis akun (hutang, piutang, bank) di ori_gl.
 */
class Acc_periode_end_model extends CI_Model
{
	const SELISIH_KURS = '7201-01-03'; // GAIN OR LOSS FOREIGHT EXCHANGE OPERATIONAL
	const KET_PREFIX   = 'Periode End ';
	const LOCK_PREFIX  = 'acc_periode_end_';
	const MAX_KURS     = 1e9;

	public function __construct()
	{
		parent::__construct();
		$this->load->model('accounting/acc_coa_model');
		$this->load->model('accounting/acc_saldo_awal_model');
		$this->load->model('accounting/acc_posting_model');
	}

	public static function keterangan($bln, $thn)
	{
		return self::KET_PREFIX . sprintf('%02d-%04d', $bln, $thn);
	}

	// ------------------------------------------------------------------
	// Baca
	// ------------------------------------------------------------------

	/* Mata uang akun valas cabang (acc_master_coa.mata_uang), urut abjad. */
	public function get_currencies($kdcab)
	{
		$out = array();
		foreach ($this->db->query(
			"SELECT DISTINCT UPPER(TRIM(mata_uang)) mu FROM acc_master_coa
			WHERE kdcab = ? AND mata_uang IS NOT NULL AND TRIM(mata_uang) NOT IN ('', 'null', 'IDR') ORDER BY mu",
			array((string) $kdcab)
		)->result() as $r) {
			$out[] = $r->mu;
		}
		return $out;
	}

	/* Kurs tersimpan periode: array(mata_uang => kurs). */
	public function get_rates($bln, $thn)
	{
		$out = array();
		foreach ($this->db->query(
			'SELECT matauang, kurs FROM acc_periode_end_proses WHERE bulan = ? AND tahun = ? ORDER BY id',
			array(sprintf('%02d', $bln), sprintf('%04d', $thn))
		)->result() as $r) {
			$out[strtoupper(trim((string) $r->matauang))] = (float) $r->kurs;
		}
		return $out;
	}

	/* Kurs terakhir (> 0) sebelum periode: array(mata_uang => array(kurs, periode)). Hanya petunjuk di form. */
	public function get_last_rates($bln, $thn)
	{
		$out = array();
		foreach ($this->db->query(
			"SELECT matauang, kurs, bulan, tahun FROM acc_periode_end_proses
			WHERE kurs > 0 AND CONCAT(tahun, LPAD(bulan, 2, '0')) < ?
			ORDER BY tahun DESC, LPAD(bulan, 2, '0') DESC, id DESC",
			array(sprintf('%04d%02d', $thn, $bln))
		)->result() as $r) {
			$mu = strtoupper(trim((string) $r->matauang));
			if (!isset($out[$mu])) {
				$out[$mu] = array('kurs' => (float) $r->kurs, 'periode' => sprintf('%02d-%04d', $r->bulan, $r->tahun));
			}
		}
		return $out;
	}

	/*
	 * Baris form: mata uang akun valas + mata uang yang sudah punya kurs periode ini.
	 * array(array(mata_uang, kurs, last)), urutan: kurs tersimpan, lalu mata uang baru.
	 */
	public function get_form_rows($kdcab, $bln, $thn)
	{
		$rates = $this->get_rates($bln, $thn);
		$last  = $this->get_last_rates($bln, $thn);
		$list  = array_keys($rates);
		foreach ($this->get_currencies($kdcab) as $mu) {
			if (!in_array($mu, $list, true)) {
				$list[] = $mu;
			}
		}
		$out = array();
		foreach ($list as $mu) {
			$out[] = array(
				'mata_uang' => $mu,
				'kurs'      => isset($rates[$mu]) ? $rates[$mu] : 0,
				'last'      => isset($last[$mu]) ? $last[$mu] : null,
			);
		}
		return $out;
	}

	/*
	 * Akun valas level 5 di acc_coa periode (akun daun, bukan ganda) dengan saldo akhir rupiah dan valas.
	 * Nilai dari hasil posting terakhir periode.
	 */
	public function get_accounts($kdcab, $bln, $thn)
	{
		$mu = array();
		foreach ($this->db->query(
			"SELECT no_perkiraan, UPPER(TRIM(mata_uang)) mu FROM acc_master_coa
			WHERE kdcab = ? AND mata_uang IS NOT NULL AND TRIM(mata_uang) NOT IN ('', 'null', 'IDR') ORDER BY id",
			array((string) $kdcab)
		)->result() as $r) {
			if (!isset($mu[$r->no_perkiraan])) {
				$mu[$r->no_perkiraan] = $r->mu;
			}
		}
		$out = array();
		if (!$mu) {
			return $out;
		}
		foreach ($this->acc_saldo_awal_model->get_list($kdcab, $bln, $thn) as $r) {
			if (!isset($mu[$r->no_perkiraan]) || !$r->is_leaf || $r->is_dup || $r->pattern_level === null) {
				continue;
			}
			$idr = (float) $r->saldoawal + (float) $r->debet - (float) $r->kredit;
			$val = (float) $r->saldo_valas + (float) $r->nilai_valas_debet - (float) $r->nilai_valas_kredit;
			$out[] = array(
				'no_perkiraan' => $r->no_perkiraan,
				'nama'         => trim((string) $r->nama),
				'mata_uang'    => $mu[$r->no_perkiraan],
				'saldo_idr'    => round($idr, 2),
				'saldo_valas'  => round($val, 2),
				'kurs_histori' => abs($val) > 0.004 ? round($idr / $val, 2) : null,
				'kurs_akhir'   => (float) $r->kurs_akhir_bulan,
			);
		}
		return $out;
	}

	/* JV Periode End periode: daftar header acc_javh. */
	public function get_journals($kdcab, $bln, $thn)
	{
		return $this->db->query(
			'SELECT nomor, tgl, jml, user_id FROM acc_javh WHERE kdcab = ? AND bulan = ? AND tahun = ? AND keterangan = ? ORDER BY nomor',
			array($this->nocab($kdcab), (int) $bln, (int) $thn, self::keterangan($bln, $thn))
		)->result();
	}

	/*
	 * Hitung baris selisih kurs. $rates = array(mata_uang => kurs).
	 * Hasil: array(array(no_perkiraan, nama, mata_uang, saldo_valas, saldo_idr, kurs, kurs_histori, saldo_baru, selisih)).
	 */
	public function compute($accounts, $rates)
	{
		$out = array();
		foreach ($accounts as $a) {
			$kurs = isset($rates[$a['mata_uang']]) ? (float) $rates[$a['mata_uang']] : 0;
			if ($kurs <= 0 || abs($a['saldo_valas']) < 0.005) {
				continue;
			}
			$baru    = round($a['saldo_valas'] * $kurs);
			$selisih = (int) round($baru - $a['saldo_idr']);
			$out[]   = $a + array('kurs' => $kurs, 'saldo_baru' => $baru, 'selisih' => $selisih);
		}
		return $out;
	}

	// ------------------------------------------------------------------
	// Proses
	// ------------------------------------------------------------------

	/*
	 * Kurs dari form: array(mata_uang => '18,375.01'). Format en (koma ribuan, titik desimal), boleh tanpa ribuan.
	 * Hasil: array(mata_uang => float) atau string pesan error.
	 */
	public function parse_rates($matauang, $kurs, $allowed)
	{
		if (!is_array($matauang) || !is_array($kurs) || count($matauang) !== count($kurs)) {
			return 'Data kurs tidak lengkap.';
		}
		$out = array();
		foreach (array_values($matauang) as $i => $mu) {
			$mu = strtoupper(trim((string) $mu));
			if (!in_array($mu, $allowed, true)) {
				return 'Mata uang ' . $mu . ' tidak dikenal. Muat ulang halaman.';
			}
			if (isset($out[$mu])) {
				return 'Mata uang ' . $mu . ' muncul dua kali.';
			}
			$k = $this->parse_kurs(array_values($kurs)[$i]);
			if ($k === null) {
				return 'Kurs ' . $mu . ' tidak valid. Contoh: 16,250.00';
			}
			$out[$mu] = $k;
		}
		if (!$out) {
			return 'Tidak ada mata uang untuk diproses.';
		}
		return $out;
	}

	public function parse_kurs($v)
	{
		$s = str_replace(array(' ', ','), '', trim((string) $v));
		if ($s === '') {
			return 0.0;
		}
		if (!preg_match('/^\d+(\.\d{1,6})?$/', $s) || (float) $s >= self::MAX_KURS) {
			return null;
		}
		return round((float) $s, 2);
	}

	/*
	 * Proses periode end periode aktif. $active = array(bln, thn, label).
	 * Hasil: ok, periode, nomor (NULL bila tidak ada selisih), lines[], total, dihapus, check (bila cek gagal).
	 */
	public function proses($kdcab, $active, $rates, $user)
	{
		$bln   = (int) $active['bln'];
		$thn   = (int) $active['thn'];
		$label = $active['label'];

		$per = $this->acc_posting_model->get_periode_row($kdcab, $label);
		if (!$per || $per->stsaktif !== 'O') {
			return $this->fail('Periode ' . $label . ' bukan periode aktif.');
		}
		if ($per->stslock === '1') {
			return $this->fail('Periode ' . $label . ' sudah dikunci. Buka lewat menu Buka Periode.');
		}

		$lock = self::LOCK_PREFIX . $kdcab;
		$l    = $this->db->query('SELECT GET_LOCK(?, 10) l', array($lock))->row();
		if (!$l || (int) $l->l !== 1) {
			return $this->fail('Periode End cabang ini sedang diproses, coba lagi.');
		}
		try {
			// 1. Cek dulu agar JV lama tidak terhapus bila periode tidak bisa diposting.
			$chk = $this->acc_posting_model->check($kdcab, $bln, $thn);
			if (!$chk['ok']) {
				return array('ok' => false, 'message' => 'Jurnal periode ' . $label . ' belum bisa diposting. Periksa hasil cek.', 'check' => $chk);
			}
			if (!$this->is_leaf_account($kdcab, $bln, $thn, self::SELISIH_KURS)) {
				return $this->fail('Akun selisih kurs ' . self::SELISIH_KURS . ' tidak ada di acc_coa ' . $label . ' (atau bukan akun level 5).');
			}

			// 2. Hapus JV Periode End lama lalu posting.
			$dihapus = $this->delete_journals($kdcab, $bln, $thn);
			$post    = $this->acc_posting_model->post($kdcab, $bln, $thn);
			if (!$post['ok']) {
				$post['message'] = 'Posting gagal' . ($dihapus ? ' (JV Periode End lama sudah dihapus, jalankan ulang setelah diperbaiki)' : '') . ': ' . $post['message'];
				return $post;
			}

			// 3. Simpan kurs.
			$this->save_rates($bln, $thn, $rates, $user);

			// 4. Jurnal selisih kurs.
			$accounts = $this->get_accounts($kdcab, $bln, $thn);
			$lines    = $this->compute($accounts, $rates);
			$this->set_kurs_akhir($kdcab, $bln, $thn, $accounts, $rates);

			$nomor = null;
			$total = 0;
			$jv    = array_values(array_filter($lines, function ($x) {
				return $x['selisih'] !== 0;
			}));
			if ($jv) {
				$res = $this->insert_journal($kdcab, $bln, $thn, $jv, $user);
				if (!$res['ok']) {
					return $res;
				}
				$nomor = $res['nomor'];
				$total = $res['total'];

				// 5. Posting ulang dengan JV Periode End.
				$post = $this->acc_posting_model->post($kdcab, $bln, $thn);
				if (!$post['ok']) {
					return $this->fail('JV ' . $nomor . ' tersimpan, tetapi posting ulang gagal: ' . $post['message'] . ' Jalankan Posting Jurnal.');
				}
			}

			return array(
				'ok'      => true,
				'periode' => $label,
				'nomor'   => $nomor,
				'total'   => $total,
				'dihapus' => $dihapus,
				'lines'   => $lines,
			);
		} finally {
			$this->db->query('SELECT RELEASE_LOCK(?)', array($lock));
		}
	}

	protected function is_leaf_account($kdcab, $bln, $thn, $no)
	{
		foreach ($this->acc_saldo_awal_model->get_list($kdcab, $bln, $thn) as $r) {
			if ($r->no_perkiraan === $no && !$r->is_dup) {
				return $r->is_leaf && $r->pattern_level === Acc_coa_model::MAX_LEVEL;
			}
		}
		return false;
	}

	/* Hapus JV Periode End periode (header + detail). Mengembalikan daftar nomor yang dihapus. */
	protected function delete_journals($kdcab, $bln, $thn)
	{
		$nos = array();
		foreach ($this->get_journals($kdcab, $bln, $thn) as $h) {
			$nos[] = (string) $h->nomor;
		}
		if ($nos) {
			$this->db->where('tipe', 'JV')->where_in('nomor', $nos)->delete('acc_jurnal');
			$this->db->where_in('nomor', $nos)->delete('acc_javh');
		}
		return $nos;
	}

	protected function save_rates($bln, $thn, $rates, $user)
	{
		$b    = sprintf('%02d', $bln);
		$t    = sprintf('%04d', $thn);
		$now  = date('Y-m-d H:i:s');
		$rows = array();
		foreach ($rates as $mu => $k) {
			$rows[] = array(
				'matauang'   => $mu,
				'kurs'       => $k,
				'bulan'      => $b,
				'tahun'      => $t,
				'created_by' => substr((string) $user, 0, 255),
				'created_on' => $now,
			);
		}
		$this->db->trans_start();
		$this->db->query('DELETE FROM acc_periode_end_proses WHERE bulan = ? AND tahun = ?', array($b, $t));
		$this->db->insert_batch('acc_periode_end_proses', $rows);
		$this->db->insert_batch('acc_periode_end', $rows);
		$this->db->trans_complete();
	}

	/* acc_coa.kurs_akhir_bulan akun valas periode = kurs yang dipakai (0 bila kurs mata uangnya 0). */
	protected function set_kurs_akhir($kdcab, $bln, $thn, $accounts, $rates)
	{
		foreach ($accounts as $a) {
			$k = isset($rates[$a['mata_uang']]) ? $rates[$a['mata_uang']] : 0;
			$this->db->where(array('kdcab' => (string) $kdcab, 'bln' => (int) $bln, 'thn' => (int) $thn, 'no_perkiraan' => $a['no_perkiraan']))
				->update('acc_coa', array('kurs_akhir_bulan' => $k));
		}
	}

	/* Satu JV: per akun 2 baris (akun valas dan SELISIH_KURS). acc_javh/acc_jurnal MyISAM: header dihapus bila detail gagal. */
	protected function insert_journal($kdcab, $bln, $thn, $lines, $user)
	{
		$this->load->model('accounting/acc_jurnal_umum_model');
		$tgl   = date('Y-m-t', strtotime(sprintf('%04d-%02d-01', $thn, $bln)));
		$ket   = self::keterangan($bln, $thn);
		$now   = date('Y-m-d H:i:s');
		$usr   = substr((string) $user, 0, 20);
		$rows  = array();
		$memo  = array();
		$total = 0;
		foreach ($lines as $x) {
			$amt   = abs($x['selisih']);
			$up    = $x['selisih'] > 0;
			$total += $amt;
			$desc  = $ket . ' ' . $x['mata_uang'] . ' ' . number_format($x['saldo_valas'], 2, '.', ',') . ' x ' . number_format($x['kurs'], 2, '.', ',');
			$memo[] = $x['no_perkiraan'] . ' ' . $x['mata_uang'] . ' ' . number_format($x['saldo_valas'], 2, '.', ',')
				. ' kurs ' . number_format($x['kurs'], 2, '.', ',') . ' (histori ' . number_format((float) $x['kurs_histori'], 2, '.', ',') . ')';
			$base = array(
				'tanggal'        => $tgl,
				'tipe'           => 'JV',
				'keterangan'     => mb_substr($desc, 0, 350),
				'jenis_trans'    => 'PERIODE END',
				'no_reff'        => '',
				'stspos'         => '0',
				'kurs_transaksi' => $x['kurs'],
				'created_on'     => $now,
				'created_by'     => $usr,
			);
			$rows[] = $base + array('no_perkiraan' => $x['no_perkiraan'], 'debet' => $up ? $amt : 0, 'kredit' => $up ? 0 : $amt);
			$rows[] = $base + array('no_perkiraan' => self::SELISIH_KURS, 'debet' => $up ? 0 : $amt, 'kredit' => $up ? $amt : 0);
		}

		$l = $this->db->query("SELECT GET_LOCK('acc_jurnal_umum', 10) l")->row();
		if (!$l || (int) $l->l !== 1) {
			return $this->fail('Sistem sibuk (nomor jurnal), coba lagi.');
		}
		$debug = $this->db->db_debug;
		$this->db->db_debug = false;
		try {
			$nomor = $this->acc_jurnal_umum_model->next_nomor($kdcab, $thn);
			$ok    = $this->db->insert('acc_javh', array(
				'nomor'         => $nomor,
				'tgl'           => $tgl,
				'jml'           => $total,
				'koreksi_no'    => '-',
				'kdcab'         => $this->nocab($kdcab),
				'jenis'         => 'V',
				'keterangan'    => $ket,
				'bulan'         => (int) $bln,
				'tahun'         => (int) $thn,
				'user_id'       => $usr,
				'memo'          => implode("\n", $memo),
				'tgl_jvkoreksi' => $tgl,
			));
			if (!$ok) {
				log_message('error', 'Periode End: gagal insert acc_javh ' . json_encode($this->db->error()));
				return $this->fail('Gagal menyimpan header JV Periode End.');
			}
			foreach ($rows as &$r) {
				$r['nomor'] = $nomor;
			}
			unset($r);
			if (!$this->db->insert_batch('acc_jurnal', $rows)) {
				log_message('error', 'Periode End: gagal insert acc_jurnal ' . json_encode($this->db->error()));
				$this->db->where(array('nomor' => $nomor, 'tipe' => 'JV'))->delete('acc_jurnal');
				$this->db->where('nomor', $nomor)->delete('acc_javh');
				return $this->fail('Gagal menyimpan detail JV Periode End.');
			}
		} finally {
			$this->db->db_debug = $debug;
			$this->db->query("SELECT RELEASE_LOCK('acc_jurnal_umum')");
		}
		return array('ok' => true, 'nomor' => $nomor, 'total' => $total);
	}

	/* '101-A' -> '101' (acc_javh.kdcab berisi no. cabang). */
	protected function nocab($kdcab)
	{
		return strstr((string) $kdcab, '-', true) ?: (string) $kdcab;
	}

	protected function fail($message)
	{
		return array('ok' => false, 'message' => $message);
	}
}
