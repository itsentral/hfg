<?php defined('BASEPATH') || exit('No direct script access allowed');

/*
 * Tutup Bulan dan Tutup Tahun (modul Accounting), adopsi report/tutup_bulan dan report/tutup_tahun gl_metalsindo.
 *
 * Tutup Bulan (periode aktif P):
 *   1. Posting ulang P (Acc_posting_model::post): cek jurnal, mutasi, saldo awal P+1.
 *   2. Kunci P: stsaktif 'C', stslock '1', closing_date, user.
 *   3. Aktifkan P+1 (dibuat bila belum ada). Periode lain cabang ditutup.
 * Tutup Tahun (periode aktif Januari Y, Desember Y-1 sudah ditutup):
 *   Saldo awal Januari dihitung ulang dari saldo akhir Desember: akun laba rugi = 0,
 *   jumlahnya dipindah ke laba ditahan (3801-01-01 RETAINED EARNING LAST YEAR). Versi lama hanya me-nol-kan akun laba rugi.
 */
class Acc_tutup_buku_model extends CI_Model
{
	public function __construct()
	{
		parent::__construct();
		$this->load->model('accounting/acc_periode_model');
		$this->load->model('accounting/acc_posting_model');
	}

	// ------------------------------------------------------------------
	// Tutup Bulan
	// ------------------------------------------------------------------

	/* Info halaman Tutup Bulan. */
	public function bulan_status($kdcab, $active)
	{
		$out = array('periode' => null, 'next' => null, 'next_row' => null, 'block' => null, 'riwayat' => array());
		if ($kdcab === null) {
			$out['block'] = 'Data cabang kosong.';
			return $out;
		}
		$out['riwayat'] = $this->acc_periode_model->get_list($kdcab);
		if (!$active) {
			$out['block'] = 'Tidak ada periode aktif. Atur di menu Periode Akuntansi.';
			return $out;
		}
		$np              = Acc_posting_model::next_period($active['bln'], $active['thn']);
		$out['periode']  = $this->acc_posting_model->get_periode_row($kdcab, $active['label']);
		$out['next']     = $np;
		$out['next_row'] = $this->acc_posting_model->get_periode_row($kdcab, $np['label']);
		if ($out['periode'] && $out['periode']->stslock === '1') {
			$out['block'] = 'Periode ' . $active['label'] . ' sudah dikunci.';
		} elseif ($out['next_row'] && $out['next_row']->stslock === '1') {
			$out['block'] = 'Periode berikutnya ' . $np['label'] . ' sudah dikunci, tidak bisa dibuka lagi lewat Tutup Bulan.';
		}
		return $out;
	}

	public function tutup_bulan($kdcab, $active, $user)
	{
		$st = $this->bulan_status($kdcab, $active);
		if ($st['block'] !== null) {
			return array('ok' => false, 'message' => $st['block']);
		}
		$post = $this->acc_posting_model->post($kdcab, $active['bln'], $active['thn']);
		if (!$post['ok']) {
			return array('ok' => false, 'message' => 'Tutup bulan dibatalkan: ' . $post['message'], 'check' => isset($post['check']) ? $post['check'] : null);
		}

		// acc_periode MyISAM: tanpa transaksi. Kunci P dulu, baru aktifkan P+1.
		$this->db->query(
			"UPDATE acc_periode SET stsaktif = 'C', stslock = '1', closing_date = ?, `user` = ? WHERE kdcab = ? AND periode = ?",
			array(date('Y-m-d'), substr((string) $user, 0, 20), acc_period_branch_key($kdcab), $active['label'])
		);
		$np  = $st['next'];
		$ref = $this->acc_periode_model->refresh($kdcab, $np['bln'], $np['thn'], $user);
		if (!$ref['ok']) {
			return array('ok' => false, 'message' => 'Periode ' . $active['label'] . ' sudah dikunci, tapi gagal membuka ' . $np['label'] . ': ' . $ref['message']);
		}
		$this->db->query(
			"UPDATE acc_periode SET stslock = '0', stspost = '0' WHERE kdcab = ? AND periode = ?",
			array(acc_period_branch_key($kdcab), $np['label'])
		);
		return array(
			'ok'          => true,
			'periode'     => $active['label'],
			'next'        => $np['label'],
			'next_dibuat' => $post['next_dibuat'],
			'tutup_buku'  => $post['tutup_buku'],
			'summary'     => $post['summary'],
		);
	}

	// ------------------------------------------------------------------
	// Buka Periode (unlock) untuk transaksi backdate
	// ------------------------------------------------------------------

	/* Kunci urut periode 'MM-YYYY' -> 'YYYYMM'. */
	public static function ym($label)
	{
		return substr((string) $label, 3, 4) . substr((string) $label, 0, 2);
	}

	/*
	 * Info halaman Buka Periode.
	 *   bisa_dibuka : periode terkunci atau sudah diposting yang <= periode terakhir (pilihan buka)
	 *   terakhir    : periode terbaru cabang (tujuan tutup berurutan)
	 *   berurutan   : array(dari, sampai, jumlah) bila periode aktif lebih lama dari periode terakhir
	 */
	public function buka_status($kdcab, $active)
	{
		$out = array('riwayat' => array(), 'bisa_dibuka' => array(), 'terakhir' => null, 'berurutan' => null, 'block' => null);
		if ($kdcab === null) {
			$out['block'] = 'Data cabang kosong.';
			return $out;
		}
		$out['riwayat'] = $this->acc_periode_model->get_list($kdcab);
		foreach ($out['riwayat'] as $r) {
			if (!Acc_periode_model::parse($r->periode)) {
				continue;
			}
			if ($out['terakhir'] === null) {
				$out['terakhir'] = $r->periode;
			}
			if ($r->stslock === '1' || $r->stspost === '1') {
				$out['bisa_dibuka'][] = $r->periode;
			}
		}
		if ($active && $out['terakhir'] !== null && self::ym($active['label']) < self::ym($out['terakhir'])) {
			$n = 0;
			foreach ($out['riwayat'] as $r) {
				$ym = self::ym($r->periode);
				if ($ym >= self::ym($active['label']) && $ym < self::ym($out['terakhir'])) {
					$n++;
				}
			}
			$out['berurutan'] = array('dari' => $active['label'], 'sampai' => $out['terakhir'], 'jumlah' => $n);
		}
		return $out;
	}

	/*
	 * Buka periode P: P dan semua periode sesudahnya di cabang ini stslock = 0 dan stspost = 0
	 * (saldo awalnya akan berubah setelah P diposting ulang), lalu P menjadi periode aktif.
	 * Data acc_coa dan jurnal tidak diubah.
	 */
	public function buka_periode($kdcab, $label, $user)
	{
		$p = Acc_periode_model::parse($label);
		if ($kdcab === null || !$p) {
			return array('ok' => false, 'message' => 'Periode tidak valid.');
		}
		$row = $this->acc_posting_model->get_periode_row($kdcab, $p['label']);
		if (!$row) {
			return array('ok' => false, 'message' => 'Periode ' . $p['label'] . ' tidak ada di acc_periode.');
		}
		if ($row->stslock !== '1' && $row->stspost !== '1') {
			return array('ok' => false, 'message' => 'Periode ' . $p['label'] . ' tidak terkunci dan belum diposting, tidak perlu dibuka.');
		}
		$ym       = self::ym($p['label']);
		$affected = array();
		foreach ($this->acc_periode_model->get_list($kdcab) as $r) {
			if (Acc_periode_model::parse($r->periode) && self::ym($r->periode) >= $ym && ($r->stslock === '1' || $r->stspost === '1')) {
				$affected[] = $r->periode;
			}
		}
		$this->db->query(
			"UPDATE acc_periode SET stslock = '0', stspost = '0', closing_date = NULL, `user` = ?
			WHERE kdcab = ? AND CONCAT(SUBSTRING(periode, 4, 4), SUBSTRING(periode, 1, 2)) >= ?",
			array(substr((string) $user, 0, 20), acc_period_branch_key($kdcab), $ym)
		);
		$ref = $this->acc_periode_model->refresh($kdcab, $p['bln'], $p['thn'], $user);
		if (!$ref['ok']) {
			return array('ok' => false, 'message' => 'Kunci sudah dibuka, tapi gagal mengaktifkan ' . $p['label'] . ': ' . $ref['message']);
		}
		return array('ok' => true, 'periode' => $p['label'], 'dibuka' => array_reverse($affected), 'sebelum' => $ref['sebelum']);
	}

	/*
	 * Tutup bulan berurutan dari periode aktif sampai sebelum periode terakhir, sehingga transaksi backdate
	 * ikut terbawa ke saldo awal semua periode sesudahnya. Berhenti di periode pertama yang gagal.
	 */
	public function tutup_berurutan($kdcab, $user, $max = 36)
	{
		$st   = $this->buka_status($kdcab, $this->acc_periode_model->get_active($kdcab));
		$done = array();
		if (!$st['berurutan']) {
			return array('ok' => false, 'message' => 'Periode aktif sudah periode terakhir, tidak ada yang perlu ditutup berurutan.', 'selesai' => $done);
		}
		$target = self::ym($st['berurutan']['sampai']);
		@set_time_limit(600);
		for ($i = 0; $i < $max; $i++) {
			$active = $this->acc_periode_model->get_active($kdcab);
			if (!$active || self::ym($active['label']) >= $target) {
				break;
			}
			$res = $this->tutup_bulan($kdcab, $active, $user);
			if (!$res['ok']) {
				return array('ok' => false, 'message' => 'Berhenti di ' . $active['label'] . ': ' . $res['message'],
					'selesai' => $done, 'check' => isset($res['check']) ? $res['check'] : null);
			}
			$done[] = array('periode' => $res['periode'], 'transaksi' => $res['summary']['transaksi']);
		}
		$active = $this->acc_periode_model->get_active($kdcab);
		return array('ok' => true, 'selesai' => $done, 'aktif' => $active ? $active['label'] : null);
	}

	// ------------------------------------------------------------------
	// Tutup Tahun
	// ------------------------------------------------------------------

	/*
	 * Info halaman Tutup Tahun: periode Desember sumber, Januari tujuan, dan ringkasan saldo.
	 * laba_des  : jumlah saldo akhir akun laba rugi Desember (negatif = laba, saldo kredit)
	 * pl_jan    : jumlah saldo awal akun laba rugi Januari (harus 0 setelah tutup tahun)
	 * ditahan_* : saldo laba ditahan
	 */
	public function tahun_status($kdcab, $active)
	{
		$out = array('des' => null, 'jan' => null, 'des_row' => null, 'block' => null, 'summary' => null, 'sudah' => false);
		if ($kdcab === null) {
			$out['block'] = 'Data cabang kosong.';
			return $out;
		}
		if (!$active) {
			$out['block'] = 'Tidak ada periode aktif. Atur di menu Periode Akuntansi.';
			return $out;
		}
		if ($active['bln'] !== 1) {
			$out['block'] = 'Tutup tahun hanya bisa saat periode aktif Januari. Periode aktif sekarang ' . $active['label']
				. '. Lakukan Tutup Bulan sampai Desember lebih dulu.';
			return $out;
		}
		$thn_des       = $active['thn'] - 1;
		$out['jan']    = $active;
		$out['des']    = array('bln' => 12, 'thn' => $thn_des, 'label' => sprintf('12-%04d', $thn_des));
		$out['des_row'] = $this->acc_posting_model->get_periode_row($kdcab, $out['des']['label']);
		$jan_row       = $this->acc_posting_model->get_periode_row($kdcab, $active['label']);

		if (!$out['des_row']) {
			$out['block'] = 'Periode ' . $out['des']['label'] . ' tidak ada di acc_periode.';
		} elseif ($out['des_row']->stslock !== '1') {
			$out['block'] = 'Periode ' . $out['des']['label'] . ' belum ditutup. Lakukan Tutup Bulan Desember lebih dulu.';
		} elseif ($jan_row && $jan_row->stslock === '1') {
			$out['block'] = 'Periode ' . $active['label'] . ' sudah dikunci.';
		}

		$des_end = $this->acc_posting_model->leaf_end_balances($kdcab, 12, $thn_des);
		if (!$des_end) {
			$out['block'] = $out['block'] ?: 'acc_coa periode ' . $out['des']['label'] . ' kosong.';
			return $out;
		}
		$coa_jan = $this->db->query(
			"SELECT no_perkiraan, saldoawal FROM acc_coa WHERE kdcab = ? AND bln = 1 AND thn = ?",
			array((string) $kdcab, (int) $active['thn'])
		)->result();
		$laba_des = 0;
		foreach ($des_end as $no => $v) {
			if ($this->acc_posting_model->is_pl($no)) {
				$laba_des += $v;
			}
		}
		$leaf_jan = $this->acc_saldo_awal_model->get_list($kdcab, 1, $active['thn']);
		$pl_jan   = 0;
		$dt_jan   = 0;
		foreach ($leaf_jan as $r) {
			if ($r->pattern_level === null || !$r->is_leaf || $r->is_dup) {
				continue;
			}
			if ($this->acc_posting_model->is_pl($r->no_perkiraan)) {
				$pl_jan += (float) $r->saldoawal;
			}
			if ($r->no_perkiraan === Acc_posting_model::LABA_DITAHAN) {
				$dt_jan = (float) $r->saldoawal;
			}
		}
		$dt_des = isset($des_end[Acc_posting_model::LABA_DITAHAN]) ? $des_end[Acc_posting_model::LABA_DITAHAN] : null;
		if ($dt_des === null) {
			$out['block'] = $out['block'] ?: 'Akun laba ditahan ' . Acc_posting_model::LABA_DITAHAN . ' tidak ada di acc_coa ' . $out['des']['label'] . '.';
		}
		$expected_dt = ($dt_des !== null ? $dt_des : 0) + $laba_des;
		$out['summary'] = array(
			'laba_des'        => round($laba_des, 2),
			'ditahan_des'     => $dt_des !== null ? round($dt_des, 2) : null,
			'ditahan_jan'     => round($dt_jan, 2),
			'ditahan_harapan' => round($expected_dt, 2),
			'pl_jan'          => round($pl_jan, 2),
			'coa_jan'         => count($coa_jan),
			'jan_posted'      => $jan_row && $jan_row->stspost === '1',
		);
		$out['sudah'] = $coa_jan && abs($pl_jan) < 0.005 && abs($dt_jan - $expected_dt) < 0.005;
		return $out;
	}

	public function tutup_tahun($kdcab, $active)
	{
		$st = $this->tahun_status($kdcab, $active);
		if ($st['block'] !== null) {
			return array('ok' => false, 'message' => $st['block']);
		}
		$res = $this->acc_posting_model->carry_forward($kdcab, 12, $st['des']['thn']);
		if (!$res['ok']) {
			return $res;
		}
		$after = $this->tahun_status($kdcab, $active);
		if (!$after['sudah']) {
			return array('ok' => false, 'message' => 'Saldo awal ' . $active['label'] . ' belum sesuai setelah proses. Periksa acc_coa.');
		}
		// Bila Januari sudah pernah diposting, saldo awalnya baru diubah: posting ulang agar saldo Februari ikut benar.
		return array(
			'ok'          => true,
			'tahun'       => $st['des']['thn'],
			'periode'     => $active['label'],
			'laba_rugi'   => -$res['laba_rugi'],
			'ditahan'     => $after['summary']['ditahan_jan'],
			'next_dibuat' => $res['next_dibuat'],
			'repost'      => $after['summary']['jan_posted'],
		);
	}
}
