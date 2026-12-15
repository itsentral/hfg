<?php defined('BASEPATH') || exit('No direct script access allowed');

/*
 * Base model Kas & Bank (Uang Masuk / Uang Keluar). Tidak di-load langsung, dipakai lewat:
 *   Acc_kas_masuk_model  : acc_jarh + acc_jurnal tipe BUM (debet kas/bank, kredit detail)
 *   Acc_kas_keluar_model : acc_japh + acc_jurnal tipe BUK (debet detail, kredit kas/bank)
 *
 * Nomor input manual: <kdcab><yy><5 digit>, mis. 101-A2600001 (format lama dana_masuk / dana_keluar).
 * Bukti lain di tabel header dibuat modul ERP dan hanya bisa dilihat.
 */
abstract class Acc_kas_bank_model extends CI_Model
{
	const MAX_ROWS    = 50;
	const BANK_PREFIX = '1101';

	/* Diisi kelas turunan. */
	protected $table;        // tabel header
	protected $tipe;         // acc_jurnal.tipe
	protected $party_field;  // terima_dari / bayar_kepada
	protected $jenis_field;  // jenis_ar / jenis_ap
	protected $direction;    // 'in' = bank debet, 'out' = bank kredit
	protected $reff_max = 25; // acc_jurnal.no_reff varchar(25), juga acc_japh.no_reff
	protected $header_defaults = array();
	protected $bank_text;    // awalan keterangan baris kas/bank
	protected $label;        // BUM / BUK
	protected $kode;         // kode nomor: BM / BK -> 101-ABM2600001, 101-ABK2600001
	protected $bank_label;   // label field kas/bank di pesan
	protected $party_label;

	public $metode = array('Cash', 'Transfer', 'Cek', 'Giro');

	public function __construct()
	{
		parent::__construct();
		$this->load->model('accounting/acc_jurnal_umum_model');
	}

	public function tipe()
	{
		return $this->tipe;
	}

	public function direction()
	{
		return $this->direction;
	}

	public function party_field()
	{
		return $this->party_field;
	}

	public function reff_max()
	{
		return $this->reff_max;
	}

	// ------------------------------------------------------------------
	// Baca
	// ------------------------------------------------------------------

	/* Periode yang punya bukti + periode aktif, terbaru dulu. */
	public function get_periods($active)
	{
		$out = array();
		if ($active) {
			$out[$active['label']] = $active;
		}
		foreach ($this->db->query("SELECT DISTINCT YEAR(tgl) t, MONTH(tgl) b FROM `{$this->table}` WHERE tgl >= '1990-01-01'")->result() as $r) {
			$label = sprintf('%02d-%04d', $r->b, $r->t);
			$out[$label] = array('bln' => (int) $r->b, 'thn' => (int) $r->t, 'label' => $label);
		}
		uasort($out, function ($a, $b) {
			return ($b['thn'] * 100 + $b['bln']) - ($a['thn'] * 100 + $a['bln']);
		});
		return $out;
	}

	/* Kolom pihak (terima_dari / bayar_kepada) dikembalikan sebagai alias `pihak`. */
	public function get_list($bln, $thn, $with_batal = false)
	{
		$from = sprintf('%04d-%02d-01', $thn, $bln);
		$to   = date('Y-m-d', strtotime($from . ' +1 month'));
		$sql  = "SELECT nomor, tgl, jml, jenis_reff, no_reff, customer, `{$this->party_field}` pihak, note, user_id, batal
			FROM `{$this->table}` WHERE tgl >= ? AND tgl < ?" . ($with_batal ? '' : " AND batal <> '1'") . ' ORDER BY tgl DESC, nomor DESC';
		$rows = $this->db->query($sql, array($from, $to))->result();
		foreach ($rows as $r) {
			$r->manual = $this->is_manual($r->nomor, $r->tgl, $r->jenis_reff);
		}
		return $rows;
	}

	public function get_header($nomor)
	{
		$h = $this->db->query("SELECT * FROM `{$this->table}` WHERE nomor = ?", array((string) $nomor))->row();
		if ($h) {
			$h->manual = $this->is_manual($h->nomor, $h->tgl, $h->jenis_reff);
			$h->pihak  = $h->{$this->party_field};
		}
		return $h;
	}

	public function get_detail($nomor, $kdcab)
	{
		$rows = $this->db->query(
			'SELECT id, no_perkiraan, keterangan, no_reff, IFNULL(debet,0) debet, IFNULL(kredit,0) kredit
			FROM acc_jurnal WHERE nomor = ? AND tipe = ? ORDER BY id',
			array((string) $nomor, $this->tipe)
		)->result();
		$nos = array();
		foreach ($rows as $r) {
			$nos[] = (string) $r->no_perkiraan;
		}
		$names = array();
		if ($nos) {
			foreach ($this->db->select('no_perkiraan, nama')->where('kdcab', (string) $kdcab)->where_in('no_perkiraan', array_values(array_unique($nos)))
				->order_by('id', 'DESC')->get('acc_master_coa')->result() as $c) {
				$names[$c->no_perkiraan] = trim((string) $c->nama);
			}
		}
		foreach ($rows as $r) {
			$r->nama_perkiraan = isset($names[$r->no_perkiraan]) ? $names[$r->no_perkiraan] : null;
		}
		return $rows;
	}

	/* Akun kas & bank level 5 (1101-xx-xx). */
	public function get_bank_options($kdcab)
	{
		$out = array();
		foreach ($this->acc_jurnal_umum_model->get_coa_options($kdcab) as $no => $nama) {
			if (strpos($no, self::BANK_PREFIX . '-') === 0) {
				$out[$no] = $nama;
			}
		}
		return $out;
	}

	/*
	 * Bukti input manual, yy = tahun tanggal:
	 *   baru : <kdcab><kode><yy><5 digit>, mis. 101-ABM2600001 / 101-ABK2600001, DAN jenis_reff = metode bayar
	 *          menu ini (Cash/Transfer/Cek/Giro). Modul ERP sekarang memakai format nomor yang sama, tetapi
	 *          jenis_reff-nya berisi kode pembayaran / 'BUK' / 'Deposit', sehingga tetap hanya bisa dilihat.
	 *   lama : <kdcab><yy><5 digit>, mis. 101-A2300650 (dana_masuk / dana_keluar gl_metalsindo)
	 * Nomor modul lain yang mirip (mis. 101-A7000972 dari expense, 101BM..., 101BKA...) tidak termasuk.
	 */
	public function is_manual($nomor, $tgl, $jenis_reff = null)
	{
		$yy = substr((string) $tgl, 2, 2);
		if (preg_match('/^\d{3}-[A-Z]' . preg_quote($this->kode, '/') . '(\d{2})\d{5}$/', (string) $nomor, $m)) {
			return $m[1] === $yy && in_array((string) $jenis_reff, $this->metode, true);
		}
		return (bool) preg_match('/^\d{3}-[A-Z](\d{2})\d{5}$/', (string) $nomor, $m) && $m[1] === $yy;
	}

	/* Alasan bukti tidak bisa diubah/dibatalkan, NULL bila boleh. */
	public function write_block_reason($h, $kdcab)
	{
		if (!$h->manual) {
			return $this->label . ' ' . $h->nomor . ' dibuat modul lain, hanya bisa dilihat.';
		}
		if ($h->batal === '1') {
			return $this->label . ' ' . $h->nomor . ' sudah dibatalkan.';
		}
		$t = strtotime($h->tgl);
		return $this->acc_jurnal_umum_model->source_block_reason($h->nomor)
			?? $this->acc_jurnal_umum_model->write_block_reason($kdcab, (int) date('n', $t), (int) date('Y', $t));
	}

	// ------------------------------------------------------------------
	// Tulis
	// ------------------------------------------------------------------

	/* $in = array(tanggal, bank, metode, no_reff, pihak, note, detail => array(array(no_perkiraan, keterangan, jumlah))) */
	public function save($nomor, $in, $kdcab, $user)
	{
		$ju    = $this->acc_jurnal_umum_model;
		$nomor = trim((string) $nomor);
		$old   = null;
		if ($nomor !== '') {
			$old = $this->get_header($nomor);
			if (!$old) {
				return $this->fail($this->label . ' ' . $nomor . ' tidak ditemukan.');
			}
			if (($r = $this->write_block_reason($old, $kdcab)) !== null) {
				return $this->fail($r);
			}
		}

		$tgl = $this->parse_date(isset($in['tanggal']) ? $in['tanggal'] : '');
		if (!$tgl) {
			return $this->fail('Tanggal tidak valid.');
		}
		if (($r = $ju->write_block_reason($kdcab, (int) substr($tgl, 5, 2), (int) substr($tgl, 0, 4))) !== null) {
			return $this->fail('Tanggal ' . date('d-m-Y', strtotime($tgl)) . ' tidak bisa dipakai. ' . $r);
		}

		$bank   = trim((string) (isset($in['bank']) ? $in['bank'] : ''));
		$banks  = $this->get_bank_options($kdcab);
		$metode = trim((string) (isset($in['metode']) ? $in['metode'] : ''));
		$reff   = $this->clean(isset($in['no_reff']) ? $in['no_reff'] : '');
		$pihak  = $this->clean(isset($in['pihak']) ? $in['pihak'] : '');
		$note   = $this->clean(isset($in['note']) ? $in['note'] : '');
		if (!isset($banks[$bank])) {
			return $this->fail($this->bank_label . ' (akun kas/bank) belum dipilih.');
		}
		if (!in_array($metode, $this->metode, true)) {
			return $this->fail('Metode bayar belum dipilih.');
		}
		if (($metode === 'Cek' || $metode === 'Giro') && $reff === '') {
			return $this->fail('No. ' . $metode . ' wajib diisi.');
		}
		if ($pihak === '') {
			return $this->fail($this->party_label . ' wajib diisi.');
		}
		if (mb_strlen($pihak) > 350 || mb_strlen($note) > 350 || mb_strlen($reff) > $this->reff_max) {
			return $this->fail($this->party_label . ' / note maksimal 350 karakter, no. reff maksimal ' . $this->reff_max . '.');
		}

		$detail = isset($in['detail']) && is_array($in['detail']) ? $in['detail'] : array();
		if (!$detail) {
			return $this->fail('Detail minimal 1 baris.');
		}
		if (count($detail) > self::MAX_ROWS) {
			return $this->fail('Detail maksimal ' . self::MAX_ROWS . ' baris.');
		}
		$coa     = $ju->get_coa_options($kdcab);
		$old_nos = array();
		if ($old) {
			foreach ($this->get_detail($old->nomor, $kdcab) as $o) {
				$old_nos[$o->no_perkiraan] = true;
			}
		}
		$in_dir = ($this->direction === 'in');
		$rows   = array();
		$total  = 0;
		$n      = 0;
		foreach ($detail as $d) {
			$n++;
			$no  = trim((string) (isset($d['no_perkiraan']) ? $d['no_perkiraan'] : ''));
			$ket = $this->clean(isset($d['keterangan']) ? $d['keterangan'] : '');
			$amt = $ju->parse_amount(isset($d['jumlah']) ? $d['jumlah'] : '');
			if ($no === '') {
				return $this->fail('Baris ' . $n . ': no. perkiraan belum dipilih.');
			}
			if (!isset($coa[$no]) && !isset($old_nos[$no])) {
				return $this->fail('Baris ' . $n . ': no. perkiraan ' . $no . ' tidak ada di COA level 5 cabang ' . $kdcab . '.');
			}
			if ($no === $bank) {
				return $this->fail('Baris ' . $n . ': akun lawan tidak boleh sama dengan akun ' . $this->bank_label . '.');
			}
			if ($amt === null || $amt <= 0) {
				return $this->fail('Baris ' . $n . ': jumlah harus angka bulat lebih dari 0.');
			}
			if ($ket === '') {
				return $this->fail('Baris ' . $n . ': keterangan wajib diisi.');
			}
			$rows[] = array(
				'no_perkiraan' => $no,
				'keterangan'   => mb_substr($ket, 0, 350),
				'debet'        => $in_dir ? 0 : $amt,
				'kredit'       => $in_dir ? $amt : 0,
			);
			$total += $amt;
		}
		if ($total > Acc_jurnal_umum_model::MAX_AMT) {
			return $this->fail('Total terlalu besar.');
		}
		$bank_row = array(
			'no_perkiraan' => $bank,
			'keterangan'   => mb_substr($this->bank_text . ' a/n ' . $pihak, 0, 350),
			'debet'        => $in_dir ? $total : 0,
			'kredit'       => $in_dir ? 0 : $total,
		);
		if ($in_dir) {
			array_unshift($rows, $bank_row);
		} else {
			$rows[] = $bank_row;
		}

		$lock_name = 'acc_kas_' . $this->tipe;
		$lock      = $this->db->query('SELECT GET_LOCK(?, 10) l', array($lock_name))->row();
		if (!$lock || (int) $lock->l !== 1) {
			return $this->fail('Sistem sibuk, coba lagi.');
		}
		// db_debug dimatikan: bila query gagal, CI tidak berhenti di tengah sehingga header bisa dibersihkan.
		$debug = $this->db->db_debug;
		$this->db->db_debug = FALSE;
		try {
			$header = array(
				'tgl'               => $tgl,
				'jml'               => $total,
				'kdcab'             => strstr($kdcab, '-', true) ?: $kdcab,
				'jenis_reff'        => $metode,
				'no_reff'           => $reff,
				$this->party_field  => $pihak,
				$this->jenis_field  => 'V',
				'note'              => $note,
				'user_id'           => substr((string) $user, 0, 20),
				'batal'             => '0',
			);
			if (!$old) {
				$nomor = $this->next_nomor($kdcab, (int) substr($tgl, 0, 4));
				$header['nomor'] = $nomor;
				if (!$this->db->insert($this->table, $header + $this->header_defaults)) {
					return $this->db_fail('Gagal menyimpan header ' . $this->label . '.');
				}
			} elseif (!$this->db->where('nomor', $nomor)->update($this->table, $header)) {
				return $this->db_fail('Gagal mengubah header ' . $this->label . '.');
			}

			$now = date('Y-m-d H:i:s');
			foreach ($rows as &$r) {
				$r += array(
					'nomor' => $nomor, 'tanggal' => $tgl, 'tipe' => $this->tipe, 'jenis_trans' => $metode,
					'no_reff' => $reff, 'stspos' => '0', 'created_on' => $now, 'created_by' => substr((string) $user, 0, 255),
				);
			}
			unset($r);
			// Edit: simpan baris lama untuk dikembalikan bila insert baru gagal (acc_jurnal MyISAM, tanpa transaksi).
			$backup = $old ? $this->db->query('SELECT * FROM acc_jurnal WHERE nomor = ? AND tipe = ?', array($nomor, $this->tipe))->result_array() : array();
			$this->db->where(array('nomor' => $nomor, 'tipe' => $this->tipe))->delete('acc_jurnal');
			if (!$this->db->insert_batch('acc_jurnal', $rows)) {
				$msg = $this->db_fail('Gagal menyimpan jurnal ' . $this->label . '.');
				$this->db->where(array('nomor' => $nomor, 'tipe' => $this->tipe))->delete('acc_jurnal');
				if ($old) {
					if ($backup) {
						$this->db->insert_batch('acc_jurnal', $backup);
					}
					$this->db->where('nomor', $nomor)->update($this->table, array(
						'tgl' => $old->tgl, 'jml' => $old->jml, 'jenis_reff' => $old->jenis_reff, 'no_reff' => $old->no_reff,
						$this->party_field => $old->{$this->party_field}, 'note' => $old->note, 'user_id' => $old->user_id,
					));
				} else {
					$this->db->where('nomor', $nomor)->delete($this->table);
				}
				return $msg;
			}
		} finally {
			$this->db->db_debug = $debug;
			$this->db->query('SELECT RELEASE_LOCK(?)', array($lock_name));
		}
		return array('ok' => true, 'nomor' => $nomor, 'baru' => !$old, 'total' => $total, 'periode' => substr($tgl, 5, 2) . '-' . substr($tgl, 0, 4));
	}

	/* Batal: header batal = '1' (alasan masuk ke note), jurnal dihapus. */
	public function cancel($nomor, $alasan, $kdcab)
	{
		$h = $this->get_header($nomor);
		if (!$h) {
			return $this->fail($this->label . ' tidak ditemukan.');
		}
		if (($r = $this->write_block_reason($h, $kdcab)) !== null) {
			return $this->fail($r);
		}
		$alasan = $this->clean($alasan);
		if ($alasan === '') {
			return $this->fail('Alasan batal wajib diisi.');
		}
		$note = mb_substr('BATAL: ' . $alasan . ($h->note !== '' && $h->note !== null ? ' | ' . $h->note : ''), 0, 350);
		$this->db->where('nomor', $h->nomor)->update($this->table, array('batal' => '1', 'note' => $note));
		$this->db->where(array('nomor' => $h->nomor, 'tipe' => $this->tipe))->delete('acc_jurnal');
		return array('ok' => true, 'nomor' => $h->nomor, 'jml' => (float) $h->jml);
	}

	/* <kdcab><kode><yy><5 digit>, mis. 101-ABM2600001. Dipanggil di dalam GET_LOCK. Hanya nomor berpanjang standar yang dihitung. */
	public function next_nomor($kdcab, $thn)
	{
		// Generator bersama dengan modul ERP (application/helpers/acc_nomor_helper.php), kunci acc_kas_<tipe> sama.
		$this->load->helper('acc_nomor');
		return acc_nomor_next($this->tipe, sprintf('%04d-01-01', $thn), $kdcab);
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

	/* Gagal karena error database: tulis detail ke log CI, user hanya melihat pesan umum. */
	protected function db_fail($message)
	{
		$err = $this->db->error();
		log_message('error', get_class($this) . ': ' . $message . ' [' . $err['code'] . '] ' . $err['message']);
		return $this->fail($message);
	}
}
