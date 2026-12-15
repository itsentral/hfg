<?php defined('BASEPATH') || exit('No direct script access allowed');

/*
 * Jurnal Umum / Jurnal Voucher (modul Accounting), adopsi jurnal/list_jv + jurnal/jvcost gl_metalsindo.
 * Tabel (database default, MyISAM, latin1_swedish_ci):
 *   acc_javh   : header JV (nomor PK, tgl, jml, koreksi_no, kdcab, jenis 'V', keterangan, bulan, tahun, user_id)
 *   acc_jurnal : detail, tipe = 'JV', nomor = acc_javh.nomor. debet/kredit bigint (rupiah bulat)
 * Nomor: <kdcab>JV<yy><5 digit>, mis. 101-AJV2401913. Urutan = nomor terbesar dengan prefix sama + 1.
 * Tabel MyISAM tanpa transaksi: nomor dikunci dengan GET_LOCK, detail ditulis setelah header,
 * bila detail gagal header dihapus lagi.
 */
class Acc_jurnal_umum_model extends CI_Model
{
	const TIPE     = 'JV';
	const MAX_ROWS = 50;
	const MAX_KET  = 350;
	const MAX_DET  = 350;
	const MAX_AMT  = 999999999999999;

	public function __construct()
	{
		parent::__construct();
		$this->load->helper('acc_nomor');
		$this->load->model('accounting/acc_periode_model');
	}

	// ------------------------------------------------------------------
	// Baca
	// ------------------------------------------------------------------

	/* Periode yang punya JV + periode aktif: array('MM-YYYY' => array(bln, thn, label)), terbaru dulu. */
	public function get_periods($active)
	{
		$out = array();
		if ($active) {
			$out[$active['label']] = $active;
		}
		foreach ($this->db->query('SELECT DISTINCT bulan, tahun FROM acc_javh WHERE bulan BETWEEN 1 AND 12 AND tahun > 0')->result() as $r) {
			$label = sprintf('%02d-%04d', $r->bulan, $r->tahun);
			$out[$label] = array('bln' => (int) $r->bulan, 'thn' => (int) $r->tahun, 'label' => $label);
		}
		uasort($out, function ($a, $b) {
			return ($b['thn'] * 100 + $b['bln']) - ($a['thn'] * 100 + $a['bln']);
		});
		return $out;
	}

	/* Daftar header + total debet/kredit detail (dihitung terpisah, tanpa JOIN antar collation). */
	public function get_list($bln, $thn)
	{
		$rows = $this->db->query(
			'SELECT nomor, tgl, jml, koreksi_no, kdcab, keterangan, bulan, tahun, user_id
			FROM acc_javh WHERE bulan = ? AND tahun = ? ORDER BY nomor DESC',
			array((int) $bln, (int) $thn)
		)->result();
		if (!$rows) {
			return array();
		}
		$tot = array();
		$nos = array();
		foreach ($rows as $r) {
			$nos[] = (string) $r->nomor;
		}
		$q = $this->db->select('nomor, SUM(IFNULL(debet,0)) d, SUM(IFNULL(kredit,0)) k, COUNT(*) n', false)
			->where('tipe', self::TIPE)->where_in('nomor', $nos)->group_by('nomor')
			->get('acc_jurnal')->result();
		foreach ($q as $t) {
			$tot[$t->nomor] = $t;
		}
		foreach ($rows as $r) {
			$t          = isset($tot[$r->nomor]) ? $tot[$r->nomor] : null;
			$r->debet   = $t ? (float) $t->d : 0;
			$r->kredit  = $t ? (float) $t->k : 0;
			$r->baris   = $t ? (int) $t->n : 0;
			$r->balance = $t && abs($r->debet - $r->kredit) < 0.005 && $r->debet > 0;
		}
		return $rows;
	}

	public function get_header($nomor)
	{
		return $this->db->query('SELECT * FROM acc_javh WHERE nomor = ?', array((string) $nomor))->row();
	}

	/* Detail + nama perkiraan dari acc_master_coa cabang. */
	public function get_detail($nomor, $kdcab)
	{
		$rows = $this->db->query(
			'SELECT id, no_perkiraan, keterangan, no_reff, IFNULL(debet,0) debet, IFNULL(kredit,0) kredit,
				nilai_valas_debet, nilai_valas_kredit
			FROM acc_jurnal WHERE nomor = ? AND tipe = ? ORDER BY id',
			array((string) $nomor, self::TIPE)
		)->result();
		$coa = $this->coa_names($kdcab, array_map(function ($r) {
			return (string) $r->no_perkiraan;
		}, $rows));
		foreach ($rows as $r) {
			$r->nama_perkiraan = isset($coa[$r->no_perkiraan]) ? $coa[$r->no_perkiraan] : null;
		}
		return $rows;
	}

	/* Akun posting (level 5) cabang: array(no => nama). */
	public function get_coa_options($kdcab)
	{
		$out = array();
		foreach ($this->db->query(
			"SELECT no_perkiraan, nama FROM acc_master_coa WHERE kdcab = ? AND `level` = '5' ORDER BY no_perkiraan",
			array((string) $kdcab)
		)->result() as $r) {
			if (!isset($out[$r->no_perkiraan])) {
				$out[$r->no_perkiraan] = trim((string) $r->nama);
			}
		}
		return $out;
	}

	protected function coa_names($kdcab, $nos)
	{
		$nos = array_values(array_unique(array_filter($nos, 'strlen')));
		if (!$nos) {
			return array();
		}
		$out = array();
		foreach ($this->db->select('no_perkiraan, nama')->where('kdcab', (string) $kdcab)->where_in('no_perkiraan', $nos)
			->order_by('id', 'DESC')->get('acc_master_coa')->result() as $r) {
			$out[$r->no_perkiraan] = trim((string) $r->nama);
		}
		return $out;
	}

	// ------------------------------------------------------------------
	// Aturan periode
	// ------------------------------------------------------------------

	/*
	 * JV boleh ditulis bila tanggalnya di periode aktif, periode tidak dikunci, dan belum diposting.
	 * NULL bila boleh, selain itu pesan alasan.
	 */
	public function source_block_reason($nomor)
	{
		$this->load->helper('acc_nomor');
		if (acc_journal_source_exists($nomor)
			|| $this->db->where(['nomor' => $nomor, 'jenis' => 'JV'])->count_all_results('acc_javh')) {
			return 'Jurnal berasal dari transaksi ERP. Koreksi melalui transaksi asal.';
		}
		$hasValas = $this->db->query(
			'SELECT 1 FROM acc_jurnal WHERE nomor = ?
			AND (IFNULL(nilai_valas_debet, 0) <> 0 OR IFNULL(nilai_valas_kredit, 0) <> 0) LIMIT 1',
			array($nomor)
		)->num_rows();
		return $hasValas ? 'Jurnal memiliki nilai valas. Gunakan jurnal koreksi agar nilai valas tetap tercatat.' : null;
	}

	public function write_block_reason($kdcab, $bln, $thn, $lock = false)
	{
		$label = sprintf('%02d-%04d', $bln, $thn);
		if (!$this->acc_periode_model->table_exists()) {
			return 'Tabel acc_periode belum ada.';
		}
		$per = $this->db->query(
			'SELECT * FROM acc_periode WHERE kdcab = ? AND periode = ? ORDER BY id LIMIT 1' . ($lock ? ' FOR UPDATE' : ''),
			array(acc_period_branch_key($kdcab), $label)
		)->row();
		if (!$per || $per->stsaktif !== 'O') {
			return 'Periode ' . $label . ' bukan periode aktif.';
		}
		if ($per->stslock === '1') {
			return 'Periode ' . $label . ' sudah dikunci.';
		}
		if ($per->stspost === '1') {
			return 'Periode ' . $label . ' sudah diposting. Lakukan Unposting di menu Posting Jurnal terlebih dahulu.';
		}
		return null;
	}

	// ------------------------------------------------------------------
	// Tulis
	// ------------------------------------------------------------------

	/*
	 * Simpan JV. $nomor = '' tambah, selain itu ubah.
	 * $in = array(tanggal 'dd-mm-yyyy' / 'yyyy-mm-dd', keterangan, koreksi_no, detail => array(array(no_perkiraan, keterangan, debet, kredit)))
	 */
	public function save($nomor, $in, $kdcab, $user)
	{
		$nomor = trim((string) $nomor);
		$old   = null;
		if ($nomor !== '') {
			$old = $this->get_header($nomor);
			if (!$old) {
				return $this->fail('Jurnal ' . $nomor . ' tidak ditemukan.');
			}
			if (($r = $this->source_block_reason($nomor) ?? $this->write_block_reason($kdcab, $old->bulan, $old->tahun)) !== null) {
				return $this->fail('Jurnal tidak bisa diubah. ' . $r);
			}
		}

		$tgl = $this->parse_date(isset($in['tanggal']) ? $in['tanggal'] : '');
		if (!$tgl) {
			return $this->fail('Tanggal tidak valid.');
		}
		$bln = (int) substr($tgl, 5, 2);
		$thn = (int) substr($tgl, 0, 4);
		if (($r = $this->write_block_reason($kdcab, $bln, $thn)) !== null) {
			return $this->fail('Tanggal ' . date('d-m-Y', strtotime($tgl)) . ' tidak bisa dipakai. ' . $r);
		}

		$ket = $this->clean(isset($in['keterangan']) ? $in['keterangan'] : '');
		$kor = $this->clean(isset($in['koreksi_no']) ? $in['koreksi_no'] : '');
		if ($ket === '') {
			return $this->fail('Keterangan wajib diisi.');
		}
		if (mb_strlen($ket) > self::MAX_KET) {
			return $this->fail('Keterangan maksimal ' . self::MAX_KET . ' karakter.');
		}
		if (mb_strlen($kor) > 20) {
			return $this->fail('Koreksi No maksimal 20 karakter.');
		}

		$rows = $this->build_detail(isset($in['detail']) ? $in['detail'] : array(), $kdcab, $nomor);
		if (isset($rows['ok'])) {
			return $rows;
		}
		$total = 0;
		$tk    = 0;
		foreach ($rows as $r) {
			$total += $r['debet'];
			$tk    += $r['kredit'];
		}
		if ($total !== $tk) {
			return $this->fail('Jurnal tidak balance. Debet ' . number_format($total, 0, ',', '.') . ', kredit ' . number_format($tk, 0, ',', '.') . '.');
		}

		$lock = $this->db->query("SELECT GET_LOCK('acc_jurnal_umum', 10) l")->row();
		if (!$lock || (int) $lock->l !== 1) {
			return $this->fail('Sistem sibuk, coba lagi.');
		}
		try {
			$header = array(
				'tgl'        => $tgl,
				'jml'        => $total,
				'koreksi_no' => $kor !== '' ? $kor : '-',
				'kdcab'      => strstr($kdcab, '-', true) ?: $kdcab,
				'jenis'      => 'V',
				'keterangan' => $ket,
				'bulan'      => $bln,
				'tahun'      => $thn,
				'user_id'    => substr((string) $user, 0, 20),
			);
			if (!$old) {
				$nomor = $this->next_nomor($kdcab, $thn);
				$header['nomor'] = $nomor;
				$header['memo']  = '';
				if (!$this->db->insert('acc_javh', $header)) {
					return $this->fail('Gagal menyimpan header jurnal.');
				}
			} else {
				$this->db->where('nomor', $nomor)->update('acc_javh', $header);
			}

			$now = date('Y-m-d H:i:s');
			foreach ($rows as &$r) {
				$r['nomor']      = $nomor;
				$r['tanggal']    = $tgl;
				$r['tipe']       = self::TIPE;
				$r['jenis_trans'] = '';
				$r['no_reff']    = '';
				$r['stspos']     = '0';
				$r['created_on'] = $now;
				$r['created_by'] = substr((string) $user, 0, 255);
			}
			unset($r);

			$this->db->where(array('nomor' => $nomor, 'tipe' => self::TIPE))->delete('acc_jurnal');
			if (!$this->db->insert_batch('acc_jurnal', $rows)) {
				if (!$old) {
					$this->db->where('nomor', $nomor)->delete('acc_javh');
				}
				return $this->fail('Gagal menyimpan detail jurnal.');
			}
		} finally {
			$this->db->query("SELECT RELEASE_LOCK('acc_jurnal_umum')");
		}
		return array('ok' => true, 'nomor' => $nomor, 'baru' => !$old, 'total' => $total, 'periode' => sprintf('%02d-%04d', $bln, $thn));
	}

	public function delete($nomor, $kdcab)
	{
		$h = $this->get_header($nomor);
		if (!$h) {
			return $this->fail('Jurnal tidak ditemukan.');
		}
		if (($r = $this->source_block_reason($h->nomor) ?? $this->write_block_reason($kdcab, $h->bulan, $h->tahun)) !== null) {
			return $this->fail('Jurnal tidak bisa dihapus. ' . $r);
		}
		$this->db->where(array('nomor' => $h->nomor, 'tipe' => self::TIPE))->delete('acc_jurnal');
		$this->db->where('nomor', $h->nomor)->delete('acc_javh');
		return array('ok' => true, 'nomor' => $h->nomor, 'keterangan' => $h->keterangan, 'jml' => (float) $h->jml);
	}

	/* <kdcab>JV<yy><5 digit>. Dipanggil di dalam GET_LOCK. */
	public function next_nomor($kdcab, $thn)
	{
		// Generator bersama dengan modul ERP (application/helpers/acc_nomor_helper.php). Hanya nomor berformat
		// prefix + 5 digit yang dihitung; nomor lama tidak standar (mis. 101-AJV24265407) tidak melompatkan urutan.
		$this->load->helper('acc_nomor');
		return acc_nomor_next(self::TIPE, sprintf('%04d-01-01', $thn), $kdcab);
	}

	protected function build_detail($detail, $kdcab, $nomor)
	{
		if (!is_array($detail) || count($detail) < 2) {
			return $this->fail('Detail jurnal minimal 2 baris.');
		}
		if (count($detail) > self::MAX_ROWS) {
			return $this->fail('Detail jurnal maksimal ' . self::MAX_ROWS . ' baris.');
		}
		$coa     = $this->get_coa_options($kdcab);
		$old_nos = array();
		if ($nomor !== '') {
			foreach ($this->db->query('SELECT DISTINCT no_perkiraan FROM acc_jurnal WHERE nomor = ? AND tipe = ?', array($nomor, self::TIPE))->result() as $o) {
				$old_nos[$o->no_perkiraan] = true;
			}
		}
		$out = array();
		$n   = 0;
		foreach ($detail as $d) {
			$n++;
			$no = trim((string) (isset($d['no_perkiraan']) ? $d['no_perkiraan'] : ''));
			$kt = $this->clean(isset($d['keterangan']) ? $d['keterangan'] : '');
			$db = $this->parse_amount(isset($d['debet']) ? $d['debet'] : '');
			$kr = $this->parse_amount(isset($d['kredit']) ? $d['kredit'] : '');
			if ($no === '') {
				return $this->fail('Baris ' . $n . ': no. perkiraan belum dipilih.');
			}
			if (!isset($coa[$no]) && !isset($old_nos[$no])) {
				return $this->fail('Baris ' . $n . ': no. perkiraan ' . $no . ' tidak ada di COA level 5 cabang ' . $kdcab . '.');
			}
			if ($db === null || $kr === null) {
				return $this->fail('Baris ' . $n . ': nilai debet/kredit harus angka bulat 0 atau lebih.');
			}
			if (($db > 0) === ($kr > 0)) {
				return $this->fail('Baris ' . $n . ': isi salah satu, debet atau kredit.');
			}
			if ($kt === '') {
				return $this->fail('Baris ' . $n . ': keterangan wajib diisi.');
			}
			$out[] = array(
				'no_perkiraan' => $no,
				'keterangan'   => mb_substr($kt, 0, self::MAX_DET),
				'debet'        => $db,
				'kredit'       => $kr,
			);
		}
		return $out;
	}

	/* Rupiah bulat: '1.500.000', '1500000', '1,500,000'. NULL bila tidak valid / desimal. */
	public function parse_amount($v)
	{
		$s = str_replace(' ', '', trim((string) $v));
		if ($s === '') {
			return 0;
		}
		if (preg_match('/^\d{1,3}([.,]\d{3})+$/', $s)) {
			$s = str_replace(array('.', ','), '', $s);
		}
		if (!ctype_digit($s) || strlen($s) > 15 || (int) $s > self::MAX_AMT) {
			return null;
		}
		return (int) $s;
	}

	protected function parse_date($v)
	{
		$v = trim((string) $v);
		if (preg_match('/^(\d{2})-(\d{2})-(\d{4})$/', $v, $m) && checkdate((int) $m[2], (int) $m[1], (int) $m[3])) {
			return sprintf('%04d-%02d-%02d', $m[3], $m[2], $m[1]);
		}
		if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $v, $m) && checkdate((int) $m[2], (int) $m[3], (int) $m[1])) {
			return $v;
		}
		return null;
	}

	protected function clean($s)
	{
		return trim(preg_replace('/\s+/u', ' ', (string) $s));
	}

	protected function fail($message)
	{
		return array('ok' => false, 'message' => $message);
	}
}
