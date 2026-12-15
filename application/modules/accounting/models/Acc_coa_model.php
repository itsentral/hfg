<?php defined('BASEPATH') || exit('No direct script access allowed');

/*
 * Model Chart of Account (modul Accounting).
 * Tabel (database default):
 *   acc_master_coa          : master akun per cabang (bln/thn mengikuti baris pertama, tidak dipakai sebagai filter)
 *   acc_dk_cabang,
 *   acc_pastibisa_tb_cabang : daftar cabang (pengganti dk_cabang dan pastibisa_tb_cabang)
 *   acc_coa        : akun per periode (kdcab, bln, thn) beserta saldo
 *
 * Format nomor 0000-00-00:
 *   L1 1000-00-00 | L2 1100-00-00 | L3 1101-00-00 | L4 1101-01-00 | L5 1101-01-01
 * Tabel tidak punya kolom induk. Induk = akun terdekat yang ada menurut pola nomor.
 */
class Acc_coa_model extends CI_Model
{
	const MAX_LEVEL = 5;
	const MAX_NAME  = 100;

	protected $tipe_valid   = array('A', 'P', 'HPT');
	protected $cabang_cache = null;

	// ------------------------------------------------------------------
	// Cabang
	// ------------------------------------------------------------------

	/*
	 * Daftar cabang dari acc_dk_cabang (sts = '1') dan acc_pastibisa_tb_cabang (nocab-subcab).
	 * Hasil: array kdcab => array(kdcab, label). Kode yang sama di kedua tabel digabung.
	 */
	public function get_cabang_list()
	{
		if ($this->cabang_cache !== null) {
			return $this->cabang_cache;
		}
		$names = array();
		$debug = $this->db->db_debug;
		$this->db->db_debug = FALSE;
		try {
			$q = $this->db->query("SELECT kdcab, nm_cabang FROM acc_dk_cabang WHERE sts = '1'");
			if ($q) {
				foreach ($q->result() as $r) {
					$this->add_cabang($names, trim((string) $r->kdcab), $r->nm_cabang);
				}
			}
			$q = $this->db->query('SELECT nocab, subcab, namacabang FROM acc_pastibisa_tb_cabang');
			if ($q) {
				foreach ($q->result() as $r) {
					$nocab  = trim((string) $r->nocab);
					$subcab = trim((string) $r->subcab);
					$this->add_cabang($names, $subcab !== '' ? $nocab . '-' . $subcab : $nocab, $r->namacabang);
				}
			}
		} finally {
			$this->db->db_debug = $debug;
		}

		$list = array();
		foreach ($names as $kdcab => $n) {
			$kdcab        = (string) $kdcab;
			$n            = array_values(array_unique(array_filter($n, 'strlen')));
			$list[$kdcab] = array('kdcab' => $kdcab, 'label' => $kdcab . ($n ? ' - ' . implode(' / ', $n) : ''));
		}
		ksort($list, SORT_STRING);
		return $this->cabang_cache = $list;
	}

	/* kdcab maksimal 5 karakter (lebar kolom kdcab di acc_coa). */
	protected function add_cabang(&$names, $kdcab, $nama)
	{
		if ($kdcab === '' || strlen($kdcab) > 5) {
			return;
		}
		$names[$kdcab][] = trim((string) $nama);
	}

	public function is_valid_kdcab($kdcab)
	{
		$list = $this->get_cabang_list();
		return is_string($kdcab) && isset($list[$kdcab]);
	}

	/* Simpan pilihan cabang user di session. FALSE bila kode tidak ada di tabel cabang. */
	public function set_kdcab($kdcab)
	{
		if (!$this->is_valid_kdcab($kdcab)) {
			return false;
		}
		$this->session->set_userdata('acc_kdcab', $kdcab);
		return true;
	}

	/* Cabang aktif: pilihan user, lalu session kode_cabang, lalu cabang pertama. NULL bila tabel cabang kosong. */
	public function get_kdcab()
	{
		foreach (array('acc_kdcab', 'kode_cabang') as $key) {
			$val = $this->session->userdata($key);
			if ($this->is_valid_kdcab($val)) {
				return $val;
			}
		}
		$list = $this->get_cabang_list();
		if (!$list) {
			return null;
		}
		$keys = array_keys($list);
		return (string) $keys[0];
	}

	// ------------------------------------------------------------------
	// Baca data
	// ------------------------------------------------------------------

	/* Semua akun master + parent_no + child_count (dihitung di PHP dari pola nomor). */
	public function get_list()
	{
		$rows = $this->db->query(
			'SELECT * FROM acc_master_coa WHERE kdcab = ? ORDER BY no_perkiraan, `level`',
			array($this->get_kdcab())
		)->result();

		$exist = array();
		foreach ($rows as $r) {
			$exist[$r->no_perkiraan] = true;
		}
		$children = array();
		foreach ($rows as $r) {
			$r->parent_no = $this->nearest_parent($r->no_perkiraan, $exist);
			if ($r->parent_no !== null) {
				$children[$r->parent_no] = isset($children[$r->parent_no]) ? $children[$r->parent_no] + 1 : 1;
			}
		}
		foreach ($rows as $r) {
			$r->child_count = isset($children[$r->no_perkiraan]) ? $children[$r->no_perkiraan] : 0;
		}
		return $rows;
	}

	public function get_by_id($id)
	{
		return $this->db->query(
			'SELECT * FROM acc_master_coa WHERE id = ? AND kdcab = ?',
			array((int) $id, $this->get_kdcab())
		)->row();
	}

	public function get_by_no($no)
	{
		return $this->db->query(
			'SELECT * FROM acc_master_coa WHERE no_perkiraan = ? AND kdcab = ? ORDER BY id LIMIT 1',
			array((string) $no, $this->get_kdcab())
		)->row();
	}

	/* bln/thn yang dipakai baris master (ikut baris yang sudah ada, lalu periode aktif, lalu 0). */
	public function master_period()
	{
		$row = $this->db->query(
			'SELECT bln, thn FROM acc_master_coa WHERE kdcab = ? ORDER BY id LIMIT 1',
			array($this->get_kdcab())
		)->row();
		if ($row) {
			return array('bln' => (int) $row->bln, 'thn' => (int) $row->thn);
		}
		$period = $this->get_active_period();
		return $period ? array('bln' => $period['bln'], 'thn' => $period['thn']) : array('bln' => 0, 'thn' => 0);
	}

	public function master_count()
	{
		return (int) $this->db->query(
			'SELECT COUNT(*) n FROM acc_master_coa WHERE kdcab = ?',
			array($this->get_kdcab())
		)->row()->n;
	}

	/* Akun yang boleh jadi induk: level 1-4 dan level tersimpan sama dengan pola nomornya. */
	public function get_parent_options($rows)
	{
		$out = array();
		foreach ($rows as $r) {
			$pl = self::level_of($r->no_perkiraan);
			if ($pl !== null && $pl < self::MAX_LEVEL && $pl === (int) $r->level) {
				$out[] = $r;
			}
		}
		return $out;
	}

	/*
	 * Periode aktif cabang (stsaktif = 'O', format MM-YYYY). NULL bila tidak ada.
	 * Sumber: acc_periode (menu Periode Akuntansi). Database GL lama (DBACC) tidak dipakai lagi.
	 */
	public function get_active_period()
	{
		$this->load->model('accounting/acc_periode_model');
		if ($this->acc_periode_model->table_exists()) {
			return $this->acc_periode_model->get_active($this->get_kdcab());
		}
		return null;
	}

	// ------------------------------------------------------------------
	// Nomor perkiraan
	// ------------------------------------------------------------------

	/* Level menurut pola nomor. NULL bila format salah. */
	public static function level_of($no)
	{
		if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', (string) $no, $m)) {
			return null;
		}
		if ($m[3] !== '00') {
			return 5;
		}
		if ($m[2] !== '00') {
			return 4;
		}
		if (substr($m[1], 2, 2) !== '00') {
			return 3;
		}
		if ($m[1][1] !== '0') {
			return 2;
		}
		return 1;
	}

	/* Leluhur terdekat yang ada di $exist (array no => true). NULL untuk level 1. */
	protected function nearest_parent($no, $exist)
	{
		if (self::level_of($no) === null) {
			return null;
		}
		$candidates = array(
			substr($no, 0, 7) . '-00',
			substr($no, 0, 4) . '-00-00',
			substr($no, 0, 2) . '00-00-00',
			substr($no, 0, 1) . '000-00-00',
		);
		foreach ($candidates as $c) {
			if ($c !== $no && isset($exist[$c])) {
				return $c;
			}
		}
		return null;
	}

	/*
	 * Nomor berikutnya untuk anak dari $parent_no ('' = akun level 1).
	 * Hasil: array(ok, no_perkiraan, level, tipe, grup, faktor) atau array(ok=false, message).
	 */
	public function next_number($parent_no = '')
	{
		$parent_no = trim((string) $parent_no);
		$kdcab     = $this->get_kdcab();

		if ($parent_no === '') {
			$clevel = 1;
			$prefix = '';
			$parent = null;
		} else {
			$parent = $this->get_by_no($parent_no);
			if (!$parent) {
				return $this->fail('Akun induk tidak ditemukan.');
			}
			$plevel = self::level_of($parent->no_perkiraan);
			if ((int) $parent->level >= self::MAX_LEVEL) {
				return $this->fail('Akun level 5 tidak bisa punya akun anak.');
			}
			if ($plevel === null || $plevel !== (int) $parent->level) {
				return $this->fail('Nomor akun induk tidak sesuai levelnya, anak tidak bisa dibuat otomatis.');
			}
			$clevel = $plevel + 1;
			$prefix = $this->prefix_of($parent->no_perkiraan, $plevel);
		}

		// Cari segmen terbesar di antara akun selevel yang berawalan sama.
		$max  = 0;
		$rows = $this->db->query(
			'SELECT no_perkiraan FROM acc_master_coa WHERE kdcab = ? AND no_perkiraan LIKE ?',
			array($kdcab, $this->db->escape_like_str($prefix) . '%')
		)->result();
		foreach ($rows as $r) {
			if (self::level_of($r->no_perkiraan) === $clevel) {
				$max = max($max, $this->segment($r->no_perkiraan, $clevel));
			}
		}

		$limit = ($clevel <= 2) ? 9 : 99;
		for ($n = $max + 1; $n <= $limit; $n++) {
			$no = $this->build_number($parent ? $parent->no_perkiraan : '', $clevel, $n);
			if (!$this->get_by_no($no)) {
				return array(
					'ok'           => true,
					'no_perkiraan' => $no,
					'level'        => $clevel,
					'tipe'         => $parent ? $parent->tipe : null,
					'grup'         => $parent ? $parent->grup : null,
					'faktor'       => $parent ? (int) $parent->faktor : 1,
				);
			}
		}
		return $this->fail($parent ? 'Nomor anak dari akun ' . $parent_no . ' sudah penuh.' : 'Akun level 1 sudah penuh (maksimal 9).');
	}

	/* Bagian depan nomor induk yang dibagikan ke semua anaknya. */
	protected function prefix_of($no, $plevel)
	{
		switch ($plevel) {
			case 1:
				return substr($no, 0, 1);
			case 2:
				return substr($no, 0, 2);
			case 3:
				return substr($no, 0, 4) . '-';
			default:
				return substr($no, 0, 8);
		}
	}

	protected function segment($no, $level)
	{
		switch ($level) {
			case 1:
				return (int) substr($no, 0, 1);
			case 2:
				return (int) substr($no, 1, 1);
			case 3:
				return (int) substr($no, 2, 2);
			case 4:
				return (int) substr($no, 5, 2);
			default:
				return (int) substr($no, 8, 2);
		}
	}

	protected function build_number($parent, $level, $n)
	{
		switch ($level) {
			case 1:
				return $n . '000-00-00';
			case 2:
				return substr($parent, 0, 1) . $n . '00-00-00';
			case 3:
				return substr($parent, 0, 2) . sprintf('%02d', $n) . '-00-00';
			case 4:
				return substr($parent, 0, 4) . '-' . sprintf('%02d', $n) . '-00';
			default:
				return substr($parent, 0, 7) . '-' . sprintf('%02d', $n);
		}
	}

	// ------------------------------------------------------------------
	// Tulis data
	// ------------------------------------------------------------------

	/* Isi master dari acc_coa (periode aktif, atau periode terbaru bila periode aktif kosong). Hanya bila master kosong. */
	public function init_from_period()
	{
		if ($this->master_count() > 0) {
			return $this->fail('Master COA sudah terisi.');
		}
		$kdcab  = $this->get_kdcab();
		$period = $this->get_active_period();

		if ($period) {
			$n = (int) $this->db->query(
				'SELECT COUNT(*) n FROM acc_coa WHERE kdcab = ? AND bln = ? AND thn = ?',
				array($kdcab, $period['bln'], $period['thn'])
			)->row()->n;
			if ($n === 0) {
				$period = null;
			}
		}
		if (!$period) {
			$last = $this->db->query(
				'SELECT bln, thn FROM acc_coa WHERE kdcab = ? ORDER BY thn DESC, bln DESC LIMIT 1',
				array($kdcab)
			)->row();
			if (!$last) {
				return $this->fail('Tabel acc_coa kosong untuk cabang ' . $kdcab . ', tidak ada yang bisa disalin.');
			}
			$period = array('bln' => (int) $last->bln, 'thn' => (int) $last->thn);
		}

		$this->db->query(
			"INSERT IGNORE INTO acc_master_coa
				(no_perkiraan, nama, kdcab, saldoawal, bln, thn, debet, kredit, tmp, tipe, `level`, grup, faktor, cf_grup, cf_urut, cf_child)
			SELECT no_perkiraan, TRIM(nama), kdcab, 0, bln, thn, 0, 0, tmp, tipe, `level`, grup, faktor, cf_grup, cf_urut, cf_child
			FROM acc_coa WHERE kdcab = ? AND bln = ? AND thn = ? ORDER BY id",
			array($kdcab, $period['bln'], $period['thn'])
		);
		return array('ok' => true, 'added' => $this->master_count(), 'periode' => sprintf('%02d-%04d', $period['bln'], $period['thn']));
	}

	/* Tambah akun. Nomor selalu dibuat server, nomor dari browser tidak dipakai. */
	public function create($parent_no, $nama, $tipe)
	{
		$nama = $this->clean_name($nama);
		if ($nama === '') {
			return $this->fail('Nama perkiraan wajib diisi.');
		}
		if (mb_strlen($nama) > self::MAX_NAME) {
			return $this->fail('Nama maksimal ' . self::MAX_NAME . ' karakter.');
		}

		$debug = $this->db->db_debug;
		$this->db->db_debug = FALSE;
		try {
			for ($try = 0; $try < 3; $try++) {
				$gen = $this->next_number($parent_no);
				if (!$gen['ok']) {
					return $gen;
				}
				if ($gen['level'] === 1) {
					$tipe = strtoupper(trim((string) $tipe));
					if (!in_array($tipe, $this->tipe_valid, true)) {
						return $this->fail('Tipe akun level 1 harus A, P, atau HPT.');
					}
					$gen['tipe']   = $tipe;
					$gen['faktor'] = ($tipe === 'P') ? -1 : 1;
				}

				$mp = $this->master_period();
				$ok = $this->db->insert('acc_master_coa', array(
					'no_perkiraan' => $gen['no_perkiraan'],
					'nama'         => $nama,
					'kdcab'        => $this->get_kdcab(),
					'bln'          => $mp['bln'],
					'thn'          => $mp['thn'],
					'tmp'          => 'O',
					'tipe'         => $gen['tipe'],
					'level'        => (string) $gen['level'],
					'grup'         => $gen['grup'],
					'faktor'       => $gen['faktor'],
				));
				if ($ok) {
					$this->add_to_active_period($gen['no_perkiraan']);
					return array('ok' => true, 'no_perkiraan' => $gen['no_perkiraan'], 'level' => $gen['level']);
				}
				$err = $this->db->error();
				if ((int) $err['code'] !== 1062) {
					log_message('error', 'acc_master_coa insert: ' . $err['message']);
					return $this->fail('Gagal menyimpan akun.');
				}
				// 1062 = nomor sudah diambil proses lain, hitung ulang.
			}
			return $this->fail('Nomor bentrok dengan input lain, silakan coba lagi.');
		} finally {
			$this->db->db_debug = $debug;
		}
	}

	/*
	 * Ubah nama (master dan semua periode di acc_coa) dan mata uang valas (master saja, dipakai Periode End).
	 * Nomor, level, dan tipe tidak bisa diubah. $mata_uang NULL = tidak diubah, '' = bukan akun valas.
	 */
	public function update($id, $nama, $mata_uang = null)
	{
		$row = $this->get_by_id($id);
		if (!$row) {
			return $this->fail('Akun tidak ditemukan.');
		}
		$nama = $this->clean_name($nama);
		if ($nama === '') {
			return $this->fail('Nama perkiraan wajib diisi.');
		}
		if (mb_strlen($nama) > self::MAX_NAME) {
			return $this->fail('Nama maksimal ' . self::MAX_NAME . ' karakter.');
		}
		$set = array('nama' => $nama);
		if ($mata_uang !== null) {
			$mu = strtoupper(trim((string) $mata_uang));
			if ($mu !== '' && !preg_match('/^[A-Z]{3}$/', $mu)) {
				return $this->fail('Mata uang harus 3 huruf kode ISO, mis. USD.');
			}
			if ($mu === 'IDR') {
				$mu = '';
			}
			if ($mu !== '' && self::level_of($row->no_perkiraan) !== self::MAX_LEVEL) {
				return $this->fail('Mata uang valas hanya untuk akun level ' . self::MAX_LEVEL . '.');
			}
			$set['mata_uang'] = $mu !== '' ? $mu : null;
		}

		$this->db->trans_start();
		$this->db->where('id', (int) $id)->update('acc_master_coa', $set);
		$this->db->where(array('no_perkiraan' => $row->no_perkiraan, 'kdcab' => $row->kdcab))
			->update('acc_coa', array('nama' => $nama));
		$this->db->trans_complete();

		return $this->db->trans_status()
			? array('ok' => true, 'no_perkiraan' => $row->no_perkiraan, 'nama_lama' => $row->nama)
			: $this->fail('Gagal menyimpan perubahan.');
	}

	/* Hapus hanya bila akun belum dipakai sama sekali. */
	public function delete($id)
	{
		$row = $this->get_by_id($id);
		if (!$row) {
			return $this->fail('Akun tidak ditemukan.');
		}
		$reason = $this->usage_reason($row);
		if ($reason !== null) {
			return $this->fail('Akun tidak bisa dihapus: ' . $reason);
		}

		$this->db->trans_start();
		$this->db->where(array('no_perkiraan' => $row->no_perkiraan, 'kdcab' => $row->kdcab))->delete('acc_coa');
		$this->db->where('id', (int) $id)->delete('acc_master_coa');
		$this->db->trans_complete();

		return $this->db->trans_status()
			? array('ok' => true, 'no_perkiraan' => $row->no_perkiraan, 'nama' => $row->nama)
			: $this->fail('Gagal menghapus akun.');
	}

	/* Alasan akun tidak boleh dihapus, atau NULL bila aman. Tabel ada tapi gagal dibaca dianggap tidak aman. */
	protected function usage_reason($row)
	{
		$no = $row->no_perkiraan;

		foreach ($this->get_list() as $r) {
			if ($r->parent_no === $no) {
				return 'masih punya akun anak.';
			}
		}

		$debug = $this->db->db_debug;
		$this->db->db_debug = FALSE;
		try {
			$q = $this->db->query(
				'SELECT 1 FROM acc_coa WHERE no_perkiraan = ? AND kdcab = ? AND (saldoawal <> 0 OR debet <> 0 OR kredit <> 0) LIMIT 1',
				array($no, $row->kdcab)
			);
			if (!$q) {
				return 'pengecekan saldo gagal.';
			}
			if ($q->num_rows() > 0) {
				return 'sudah punya saldo atau mutasi.';
			}

			$refs = array(
				array($this->db->database, 'acc_jurnal', 'sudah dipakai di jurnal.'),
				array($this->db->database, 'acc_master_oto_jurnal_detail', 'sudah dipakai di master jurnal otomatis.'),
			);
			$seen = array();
			foreach ($refs as $ref) {
				list($schema, $table, $msg) = $ref;
				$key = $schema . '.' . $table;
				if (isset($seen[$key]) || !$this->table_has_column($schema, $table, 'no_perkiraan')) {
					continue;
				}
				$seen[$key] = true;
				$q = $this->db->query('SELECT 1 FROM `' . $schema . '`.`' . $table . '` WHERE no_perkiraan = ? LIMIT 1', array($no));
				if (!$q) {
					return 'pengecekan ' . $key . ' gagal.';
				}
				if ($q->num_rows() > 0) {
					return $msg;
				}
			}
			return null;
		} finally {
			$this->db->db_debug = $debug;
		}
	}

	protected function table_has_column($schema, $table, $column)
	{
		$q = $this->db->query(
			'SELECT 1 FROM information_schema.columns WHERE table_schema = ? AND table_name = ? AND column_name = ? LIMIT 1',
			array($schema, $table, $column)
		);
		return $q && $q->num_rows() > 0;
	}

	/* Salin akun master yang belum ada di acc_coa periode aktif. */
	public function sync_active_period()
	{
		$period = $this->get_active_period();
		if (!$period) {
			return $this->fail('Tidak ada periode aktif. Atur di menu Master Data > Periode Akuntansi.');
		}
		$added = $this->add_to_active_period(null);
		return array('ok' => true, 'added' => $added, 'periode' => $period['label']);
	}

	/* $no = NULL berarti semua akun master. Mengembalikan jumlah baris baru. */
	protected function add_to_active_period($no)
	{
		$period = $this->get_active_period();
		if (!$period) {
			return 0;
		}
		$kdcab = $this->get_kdcab();
		$sql = "INSERT IGNORE INTO acc_coa
				(no_perkiraan, nama, kdcab, saldoawal, bln, thn, debet, kredit, tmp, tipe, `level`, grup, faktor, cf_grup, cf_urut, cf_child)
			SELECT m.no_perkiraan, m.nama, m.kdcab, 0, ?, ?, 0, 0, m.tmp, m.tipe, m.`level`, m.grup, m.faktor, m.cf_grup, m.cf_urut, m.cf_child
			FROM acc_master_coa m
			WHERE m.kdcab = ?
			AND NOT EXISTS (SELECT 1 FROM acc_coa c
				WHERE c.kdcab = m.kdcab AND c.bln = ? AND c.thn = ? AND c.no_perkiraan = m.no_perkiraan)";
		$bind = array($period['bln'], $period['thn'], $kdcab, $period['bln'], $period['thn']);
		if ($no !== null) {
			$sql   .= ' AND m.no_perkiraan = ?';
			$bind[] = $no;
		}
		$this->db->query($sql, $bind);
		return (int) $this->db->affected_rows();
	}

	// ------------------------------------------------------------------

	protected function clean_name($nama)
	{
		return trim(preg_replace('/\s+/u', ' ', (string) $nama));
	}

	protected function fail($message)
	{
		return array('ok' => false, 'message' => $message);
	}
}
