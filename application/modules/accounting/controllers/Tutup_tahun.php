<?php defined('BASEPATH') || exit('No direct script access allowed');

require_once APPPATH . 'modules/accounting/controllers/Tutup_bulan.php';

/*
 * Tutup Tahun, adopsi report/tutup_tahun gl_metalsindo.
 * Periode aktif Januari: saldo awal akun laba rugi = 0, saldo dipindah ke laba ditahan.
 * Validasi request sama dengan Tutup Bulan (_ctx).
 */
class Tutup_tahun extends Tutup_bulan
{
	public function __construct()
	{
		parent::__construct();
		$this->template->title('Tutup Tahun');
		$this->template->page_icon('fa fa-calendar-check-o');
	}

	public function index()
	{
		$kdcab  = $this->acc_coa_model->get_kdcab();
		$active = $kdcab !== null ? $this->acc_coa_model->get_active_period() : null;
		$this->template->set('kdcab', $kdcab);
		$this->template->set('active', $active);
		$this->template->set('st', $this->acc_tutup_buku_model->tahun_status($kdcab, $active));
		$this->template->render('tutup_buku/tahun');
	}

	/* POST accounting/tutup_tahun/proses: kdcab, periode */
	public function proses()
	{
		if (!($ctx = $this->_ctx())) {
			return;
		}
		$res  = $this->acc_tutup_buku_model->tutup_tahun($ctx['kdcab'], $ctx['active']);
		$text = $res['ok']
			? 'SUKSES, Tutup tahun ' . $ctx['kdcab'] . ' ' . $res['tahun'] . ' (laba/rugi ' . $res['laba_rugi'] . ' ke laba ditahan)'
			: 'GAGAL, Tutup tahun ' . $ctx['kdcab'] . ' (' . $res['message'] . ')';
		simpan_aktifitas($this->managePermission, 'TutupTahun', $text, 1, '', $res['ok'] ? 1 : 0);
		$this->_json($res);
	}
}
