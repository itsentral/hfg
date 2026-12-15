<?php defined('BASEPATH') || exit('No direct script access allowed');

/*
 * Template jurnal GL pada koneksi database utama HFG.
 */
class Acc_master_jurnal_model extends CI_Model
{
	const MAX_ROWS    = 30;
	const MAX_NAMA    = 50;
	const MAX_KET     = 150;

	protected $tipe_valid = array('BUM', 'BUK', 'JV');

	public function tipe_list()
	{
		return $this->tipe_valid;
	}

	public function source_columns($table = null)
	{
		$query = $this->db->distinct()->select($table === null ? 'TABLE_NAME' : 'COLUMN_NAME')
			->where('TABLE_SCHEMA', $this->db->database);
		if ($table !== null) {
			$query->where('TABLE_NAME', $table);
			return array_column($query->order_by('COLUMN_NAME')->get('information_schema.COLUMNS')->result_array(), 'COLUMN_NAME');
		}
		$tables = array_column($query->order_by('TABLE_NAME')->get('information_schema.COLUMNS')->result_array(), 'TABLE_NAME');
		return array_values(array_filter($tables, static function ($name) {
			return !preg_match('/^acc_(?:prev|stage)_/', $name);
		}));
	}

	/* array(kode => label) datar dari config acc_jenis_transaksi. */
	public function jenis_flat()
	{
		$this->load->config('accounting/acc_jenis_transaksi');
		$out = array();
		foreach ((array) $this->config->item('acc_jenis_transaksi') as $items) {
			foreach ($items as $k => $v) {
				$out[$k] = $v;
			}
		}
		return $out;
	}

	public function jenis_grouped()
	{
		$this->load->config('accounting/acc_jenis_transaksi');
		return (array) $this->config->item('acc_jenis_transaksi');
	}

	// ------------------------------------------------------------------
	// Baca
	// ------------------------------------------------------------------

	public function get_list()
	{
		return $this->db->query(
			'SELECT h.*, (SELECT COUNT(*) FROM acc_master_oto_jurnal_detail d WHERE d.kode_master_jurnal = h.kode_master_jurnal) jml_detail
			FROM acc_master_oto_jurnal_header h ORDER BY h.tipe, h.kode_master_jurnal'
		)->result();
	}

	public function get_header($kode)
	{
		return $this->db->query(
			'SELECT * FROM acc_master_oto_jurnal_header WHERE kode_master_jurnal = ? ORDER BY id LIMIT 1',
			array((string) $kode)
		)->row();
	}

	/*
	 * Detail + nama perkiraan dari acc_master_coa cabang aktif.
	 * Nama diambil dengan query terpisah: collation acc_master_coa (latin1_general_ci)
	 * berbeda dengan tabel jurnal (latin1_swedish_ci), JOIN langsung memicu error 1267.
	 */
	public function get_detail($kode, $kdcab)
	{
		$rows = $this->db->query(
			'SELECT * FROM acc_master_oto_jurnal_detail WHERE kode_master_jurnal = ? ORDER BY urutan, id',
			array((string) $kode)
		)->result();
		$nos = array();
		foreach ($rows as $r) {
			$nos[(string) $r->no_perkiraan] = true;
		}
		$names = array();
		if ($nos) {
			$q = $this->db->select('no_perkiraan, nama')
				->where('kdcab', (string) $kdcab)
				->where_in('no_perkiraan', array_map('strval', array_keys($nos)))
				->order_by('id', 'DESC')
				->get('acc_master_coa')->result();
			foreach ($q as $c) {
				$names[$c->no_perkiraan] = trim((string) $c->nama); // id terkecil menang
			}
		}
		foreach ($rows as $r) {
			$r->nama_perkiraan = isset($names[$r->no_perkiraan]) ? $names[$r->no_perkiraan] : null;
		}
		return $rows;
	}

	/* Akun posting (level 5) cabang aktif: array(no => nama). */
	public function get_coa_options($kdcab)
	{
		$rows = $this->db->query(
			"SELECT no_perkiraan, nama FROM acc_master_coa WHERE kdcab = ? AND `level` = '5' ORDER BY no_perkiraan",
			array((string) $kdcab)
		)->result();
		$out = array();
		foreach ($rows as $r) {
			if (!isset($out[$r->no_perkiraan])) {
				$out[$r->no_perkiraan] = trim((string) $r->nama);
			}
		}
		return $out;
	}

	/* Pratinjau kode berikutnya per tipe, mis. JV007. */
	public function next_kode($tipe)
	{
		$tipe = strtoupper((string) $tipe);
		if (!in_array($tipe, $this->tipe_valid, true)) {
			return null;
		}
		$rows = $this->db->query(
			'SELECT kode_master_jurnal FROM acc_master_oto_jurnal_header WHERE kode_master_jurnal LIKE ?',
			array($tipe . '%')
		)->result();
		$max = 0;
		foreach ($rows as $r) {
			if (preg_match('/^' . $tipe . '(\d+)$/', (string) $r->kode_master_jurnal, $m)) {
				$max = max($max, (int) $m[1]);
			}
		}
		return $tipe . sprintf('%03d', $max + 1);
	}

	// ------------------------------------------------------------------
	// Tulis
	// ------------------------------------------------------------------

	/*
	 * $kode = '' tambah, selain itu ubah.
	 * $in   = array(tipe, nama_jurnal, keterangan_header, jenis_transaksi, detail => array(array(id, no_perkiraan, posisi)))
	 */
	public function save($kode, $in, $kdcab)
	{
		$kode = trim((string) $kode);
		$old  = null;
		if ($kode !== '') {
			$old = $this->get_header($kode);
			if (!$old) {
				return $this->fail('Master jurnal tidak ditemukan.');
			}
		}

		$tipe  = strtoupper(trim((string) (isset($in['tipe']) ? $in['tipe'] : '')));
		$nama  = $this->clean(isset($in['nama_jurnal']) ? $in['nama_jurnal'] : '');
		$ket   = $this->clean(isset($in['keterangan_header']) ? $in['keterangan_header'] : '');
		$jenis = trim((string) (isset($in['jenis_transaksi']) ? $in['jenis_transaksi'] : ''));

		if ($old) {
			$tipe = $old->tipe; // tipe ikut kode, tidak bisa diubah
		} elseif (!in_array($tipe, $this->tipe_valid, true)) {
			return $this->fail('Tipe jurnal harus BUM, BUK, atau JV.');
		}
		if ($jenis === '' || mb_strlen($jenis) > 100) {
			return $this->fail('Jenis transaksi wajib diisi, maksimal 100 karakter.');
		}
		if ($nama === '') {
			return $this->fail('Nama jurnal wajib diisi.');
		}
		if (mb_strlen($nama) > self::MAX_NAMA) {
			return $this->fail('Nama jurnal maksimal ' . self::MAX_NAMA . ' karakter.');
		}
		if ($ket === '') {
			return $this->fail('Keterangan wajib diisi.');
		}
		if (mb_strlen($ket) > self::MAX_KET) {
			return $this->fail('Keterangan maksimal ' . self::MAX_KET . ' karakter.');
		}

		$rows = $this->build_detail($kode, isset($in['detail']) ? $in['detail'] : array(), $kdcab);
		if (isset($rows['ok'])) {
			return $rows; // error
		}

		// Kunci agar dua user tidak mengambil kode yang sama (tabel MyISAM, tanpa unique key).
		$lock = $this->db->query("SELECT GET_LOCK('acc_master_jurnal', 10) l")->row();
		if (!$lock || (int) $lock->l !== 1) {
			return $this->fail('Sistem sibuk, coba lagi.');
		}
		try {
			$this->db->trans_start();
			if (!$old) {
				$kode = $this->next_kode($tipe);
				$this->db->insert('acc_master_oto_jurnal_header', array(
					'kode_master_jurnal' => $kode,
					'nama_jurnal'        => $nama,
					'keterangan_header'  => $ket,
					'tipe'               => $tipe,
					'jenis_transaksi'       => $jenis,
				));
			} else {
				$this->db->where('kode_master_jurnal', $kode)->update('acc_master_oto_jurnal_header', array(
					'nama_jurnal'       => $nama,
					'keterangan_header' => $ket,
					'jenis_transaksi'      => $jenis,
				));
			}
			foreach ($rows as &$r) {
				$r['kode_master_jurnal'] = $kode;
			}
			unset($r);

			$this->db->where('kode_master_jurnal', $kode)->delete('acc_master_oto_jurnal_detail');
			$this->db->insert_batch('acc_master_oto_jurnal_detail', $rows);
			$this->db->trans_complete();
		} finally {
			$this->db->query("SELECT RELEASE_LOCK('acc_master_jurnal')");
		}

		if (!$this->db->trans_status()) {
			return $this->fail('Gagal menyimpan detail jurnal.');
		}
		return array('ok' => true, 'kode_master_jurnal' => $kode, 'baru' => !$old, 'jml_detail' => count($rows));
	}

	/* Susun pemetaan GL sesuai urutan baris pada form. */
	protected function build_detail($kode, $detail, $kdcab)
	{
		if (!is_array($detail) || !$detail) {
			return $this->fail('Detail jurnal minimal 1 baris.');
		}
		if (count($detail) > self::MAX_ROWS) {
			return $this->fail('Detail jurnal maksimal ' . self::MAX_ROWS . ' baris.');
		}

		$old_nos  = array();
		if ($kode !== '') {
			foreach ($this->db->get_where('acc_master_oto_jurnal_detail', array('kode_master_jurnal' => $kode))->result() as $o) {
				$old_nos[(string) $o->no_perkiraan] = true;
			}
		}
		$coa = $this->get_coa_options($kdcab);

		$out = array();
		$n   = 0;
		foreach ($detail as $d) {
			$n++;
			$no     = trim((string) (isset($d['no_perkiraan']) ? $d['no_perkiraan'] : ''));
			$posisi = trim((string) ($d['posisi'] ?? ''));
			$sumber = $d['sumber_coa'] ?? 'tetap';
			$dinamis = trim((string) ($d['field_coa_dinamis'] ?? ''));
			$field = trim((string) ($d['field'] ?? ''));

			if (!in_array($sumber, ['tetap', 'dinamis'], true) || $field === '' || ($sumber === 'dinamis' && $dinamis === '')) {
				return $this->fail('Baris ' . $n . ': isi sumber COA dan field nominal yang sesuai.');
			}
			if ($sumber === 'tetap' && $no === '') {
				return $this->fail('Baris ' . $n . ': no. perkiraan belum dipilih.');
			}
			// Akun lama yang tidak ada di COA cabang ini tetap boleh disimpan agar data lama bisa diedit.
			if ($sumber === 'tetap' && !isset($coa[$no]) && !isset($old_nos[$no])) {
				return $this->fail('Baris ' . $n . ': no. perkiraan ' . $no . ' tidak ada di COA level 5 cabang ' . $kdcab . '.');
			}
			if (!in_array($posisi, ['D', 'K', 'otomatis'], true)) {
				return $this->fail('Baris ' . $n . ': posisi harus Debet, Kredit, atau Otomatis.');
			}

			$out[] = array(
				'kode_master_jurnal' => $kode,
				'urutan'             => $n,
				'menu'               => trim((string) ($d['menu'] ?? '')),
				'no_perkiraan'       => $sumber === 'tetap' ? $no : null,
				'keterangan'         => trim((string) ($d['keterangan'] ?? '')),
				'posisi'             => $posisi,
				'field'              => $field,
				'field_nominal_kurs' => trim((string) ($d['field_nominal_kurs'] ?? '')) ?: null,
				'field_no_reff'      => trim((string) ($d['field_no_reff'] ?? '')) ?: null,
				'sumber_coa'         => $sumber,
				'field_coa_dinamis'  => $sumber === 'dinamis' ? $dinamis : null,
			);
		}
		return $out;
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
