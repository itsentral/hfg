<?php defined('BASEPATH') || exit('No direct script access allowed');

/*
 * Model Periode Akuntansi (modul Accounting).
 * Tabel acc_periode (database default), pengganti tabel `periode` di gl_harapan.
 *   periode  : 'MM-YYYY'
 *   stsaktif : 'O' = periode aktif, 'C' = tutup. Satu cabang hanya punya satu periode 'O'.
 *   kdcab    : kode periode dari tabel cabang GL.
 * Struktur tabel: sql/acc_periode.sql
 */
class Acc_periode_model extends CI_Model
{
	const TABLE = 'acc_periode';

	protected $exists_cache = null;

	public function __construct()
	{
		parent::__construct();
		$this->load->helper('acc_nomor');
	}

	public function table_exists()
	{
		if ($this->exists_cache === null) {
			$q = $this->db->query(
				'SELECT 1 FROM information_schema.tables WHERE table_schema = ? AND table_name = ? LIMIT 1',
				array($this->db->database, self::TABLE)
			);
			$this->exists_cache = ($q && $q->num_rows() > 0);
		}
		return $this->exists_cache;
	}

	/* Semua periode cabang, terbaru di atas. */
	public function get_list($kdcab)
	{
		if (!$this->table_exists() || $kdcab === null) {
			return array();
		}
		return $this->db->query(
			'SELECT * FROM acc_periode WHERE kdcab = ?
			ORDER BY SUBSTRING(periode, 4, 4) DESC, SUBSTRING(periode, 1, 2) DESC, id DESC',
			array(acc_period_branch_key($kdcab))
		)->result();
	}

	/* Periode aktif cabang: array(bln, thn, label) atau NULL. */
	public function get_active($kdcab)
	{
		if (!$this->table_exists() || $kdcab === null) {
			return null;
		}
		$row = $this->db->query(
			"SELECT periode FROM acc_periode WHERE kdcab = ? AND stsaktif = 'O' ORDER BY id DESC LIMIT 1",
			array(acc_period_branch_key($kdcab))
		)->row();
		return $row ? self::parse($row->periode) : null;
	}

	public static function parse($periode)
	{
		if (preg_match('/^(\d{2})-(\d{4})$/', (string) $periode, $m) && (int) $m[1] >= 1 && (int) $m[1] <= 12) {
			return array('bln' => (int) $m[1], 'thn' => (int) $m[2], 'label' => $m[0]);
		}
		return null;
	}

	/* Rentang tahun pilihan, sama dengan versi lama: tahun ini - 8 sampai tahun ini + 2. */
	public static function year_range()
	{
		$y = (int) date('Y');
		return array($y - 8, $y + 2);
	}

	/*
	 * Refresh periode (konsep report/refresh_periode gl_harapan):
	 * periode yang dipilih menjadi aktif ('O'), periode lain di cabang yang sama ditutup ('C').
	 * Bila periode belum ada, dibuat baru.
	 */
	public function refresh($kdcab, $bln, $thn, $user)
	{
		if (!$this->table_exists()) {
			return $this->fail('Tabel acc_periode belum ada. Jalankan sql/acc_periode.sql.');
		}
		if ($kdcab === null) {
			return $this->fail('Data cabang kosong.');
		}
		$bln = (int) $bln;
		$thn = (int) $thn;
		list($min, $max) = self::year_range();
		if ($bln < 1 || $bln > 12) {
			return $this->fail('Silakan pilih bulan.');
		}
		if ($thn < $min || $thn > $max) {
			return $this->fail('Tahun harus antara ' . $min . ' dan ' . $max . '.');
		}
		$label = sprintf('%02d-%04d', $bln, $thn);
		$prev  = $this->get_active($kdcab);
		$kdcab = acc_period_branch_key($kdcab);

		$this->db->trans_start();
		$row = $this->find_id($label, $kdcab);
		$created = false;
		if (!$row) {
			// INSERT IGNORE: aman bila proses lain membuat periode yang sama pada saat bersamaan.
			$this->db->query(
				"INSERT IGNORE INTO acc_periode (periode, stsaktif, kdcab, `user`, open_date) VALUES (?, 'C', ?, ?, ?)",
				array($label, $kdcab, substr((string) $user, 0, 20), date('Y-m-d'))
			);
			$created = $this->db->affected_rows() > 0;
			$row     = $this->find_id($label, $kdcab);
		}
		if ($row) {
			$this->db->query(
				"UPDATE acc_periode SET stsaktif = IF(id = ?, 'O', 'C') WHERE kdcab = ? AND (stsaktif = 'O' OR id = ?)",
				array((int) $row->id, $kdcab, (int) $row->id)
			);
		}
		$this->db->trans_complete();

		if (!$row || !$this->db->trans_status()) {
			return $this->fail('Gagal menyimpan periode.');
		}
		return array(
			'ok'      => true,
			'periode' => $label,
			'created' => $created,
			'sebelum' => $prev ? $prev['label'] : null,
		);
	}

	protected function find_id($label, $kdcab)
	{
		return $this->db->query(
			'SELECT id FROM acc_periode WHERE periode = ? AND kdcab = ? ORDER BY id LIMIT 1',
			array($label, $kdcab)
		)->row();
	}

	protected function fail($message)
	{
		return array('ok' => false, 'message' => $message);
	}
}
