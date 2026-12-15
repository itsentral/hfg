<?php defined('BASEPATH') || exit('No direct script access allowed');

require_once APPPATH . 'modules/accounting/core/Accounting_Controller.php';

/*
 * Tutup Bulan, adopsi report/tutup_bulan gl_metalsindo.
 * Posting ulang periode aktif, kunci periode, aktifkan periode berikutnya.
 */
class Tutup_bulan extends Accounting_Controller
{
	protected $viewPermission   = 'Accounting.View';
	protected $managePermission = 'Accounting.Manage';

	public function __construct()
	{
		parent::__construct();
		$this->auth->restrict($this->viewPermission);
		$this->load->model('accounting/acc_coa_model');
		$this->load->model('accounting/acc_tutup_buku_model');
		$this->template->title('Tutup Bulan');
		$this->template->page_icon('fa fa-lock');
	}

	public function index()
	{
		$kdcab  = $this->acc_coa_model->get_kdcab();
		$active = $kdcab !== null ? $this->acc_coa_model->get_active_period() : null;
		$this->template->set('kdcab', $kdcab);
		$this->template->set('active', $active);
		$this->template->set('st', $this->acc_tutup_buku_model->bulan_status($kdcab, $active));
		$this->template->render('tutup_buku/bulan');
	}

	/* POST accounting/tutup_bulan/proses: kdcab, periode */
	public function proses()
	{
		if (!($ctx = $this->_ctx())) {
			return;
		}
		$res  = $this->acc_tutup_buku_model->tutup_bulan($ctx['kdcab'], $ctx['active'], $this->auth->user_name());
		$text = $res['ok']
			? 'SUKSES, Tutup bulan ' . $ctx['kdcab'] . ' ' . $res['periode'] . ', periode aktif ' . $res['next']
			: 'GAGAL, Tutup bulan ' . $ctx['kdcab'] . ' ' . $ctx['active']['label'] . ' (' . $res['message'] . ')';
		simpan_aktifitas($this->managePermission, 'TutupBulan', $text, 1, '', $res['ok'] ? 1 : 0);
		$this->_json($res);
	}

	protected function _ctx()
	{
		if ($this->input->method() !== 'post') {
			$this->_json(array('ok' => false, 'message' => 'Metode tidak diizinkan.'), 405);
			return null;
		}
		if (!has_permission($this->managePermission)) {
			$this->_json(array('ok' => false, 'message' => 'Anda tidak punya hak akses untuk aksi ini.'), 403);
			return null;
		}
		$kdcab = $this->acc_coa_model->get_kdcab();
		if ($kdcab === null || (string) $this->input->post('kdcab') !== $kdcab) {
			$this->_json(array('ok' => false, 'message' => 'Cabang aktif sudah berubah. Muat ulang halaman.'), 409);
			return null;
		}
		$active = $this->acc_coa_model->get_active_period();
		if (!$active || (string) $this->input->post('periode') !== $active['label']) {
			$this->_json(array('ok' => false, 'message' => 'Periode aktif sudah berubah. Muat ulang halaman.'), 409);
			return null;
		}
		return array('kdcab' => $kdcab, 'active' => $active);
	}

	protected function _json($data, $status = 200)
	{
		$this->output->set_status_header($status)->set_content_type('application/json', 'utf-8')->set_output(json_encode($data));
	}
}
