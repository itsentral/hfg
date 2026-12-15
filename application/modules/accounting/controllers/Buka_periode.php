<?php defined('BASEPATH') || exit('No direct script access allowed');

require_once APPPATH . 'modules/accounting/core/Accounting_Controller.php';

/*
 * Buka Periode (unlock) untuk transaksi backdate.
 *   POST accounting/buka_periode/proses     : kdcab, periode, alasan -> periode itu dan sesudahnya dibuka, periode itu aktif
 *   POST accounting/buka_periode/berurutan  : kdcab, periode (aktif) -> tutup bulan berurutan sampai periode terakhir
 */
class Buka_periode extends Accounting_Controller
{
	protected $viewPermission   = 'Accounting.View';
	protected $managePermission = 'Accounting.Manage';

	public function __construct()
	{
		parent::__construct();
		$this->auth->restrict($this->viewPermission);
		$this->load->model('accounting/acc_coa_model');
		$this->load->model('accounting/acc_tutup_buku_model');
		$this->template->title('Buka Periode');
		$this->template->page_icon('fa fa-unlock');
	}

	public function index()
	{
		$kdcab  = $this->acc_coa_model->get_kdcab();
		$active = $kdcab !== null ? $this->acc_coa_model->get_active_period() : null;
		$this->template->set('kdcab', $kdcab);
		$this->template->set('active', $active);
		$this->template->set('st', $this->acc_tutup_buku_model->buka_status($kdcab, $active));
		$this->template->render('tutup_buku/buka');
	}

	public function proses()
	{
		if (!($kdcab = $this->_ctx())) {
			return;
		}
		$periode = (string) $this->input->post('periode');
		$alasan  = trim(preg_replace('/\s+/u', ' ', (string) $this->input->post('alasan')));
		if ($alasan === '') {
			$this->_json(array('ok' => false, 'message' => 'Alasan buka periode wajib diisi.'));
			return;
		}
		$res  = $this->acc_tutup_buku_model->buka_periode($kdcab, $periode, $this->auth->user_name());
		$text = ($res['ok'] ? 'SUKSES' : 'GAGAL') . ', Buka periode ' . $kdcab . ' ' . $periode
			. ($res['ok'] ? ' (' . implode(', ', $res['dibuka']) . ')' : ' (' . $res['message'] . ')') . '. Alasan: ' . mb_substr($alasan, 0, 200);
		simpan_aktifitas($this->managePermission, 'BukaPeriode', $text, 1, '', $res['ok'] ? 1 : 0);
		$this->_json($res);
	}

	public function berurutan()
	{
		if (!($kdcab = $this->_ctx())) {
			return;
		}
		$active = $this->acc_coa_model->get_active_period();
		if (!$active || (string) $this->input->post('periode') !== $active['label']) {
			$this->_json(array('ok' => false, 'message' => 'Periode aktif sudah berubah. Muat ulang halaman.'), 409);
			return;
		}
		$res  = $this->acc_tutup_buku_model->tutup_berurutan($kdcab, $this->auth->user_name());
		$list = array();
		foreach ($res['selesai'] as $d) {
			$list[] = $d['periode'];
		}
		$text = ($res['ok'] ? 'SUKSES' : 'GAGAL') . ', Tutup bulan berurutan ' . $kdcab . ': ' . ($list ? implode(', ', $list) : '-')
			. ($res['ok'] ? '' : ' (' . $res['message'] . ')');
		simpan_aktifitas($this->managePermission, 'TutupBulan', $text, count($list), '', $res['ok'] ? 1 : 0);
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
		return $kdcab;
	}

	protected function _json($data, $status = 200)
	{
		$this->output->set_status_header($status)->set_content_type('application/json', 'utf-8')->set_output(json_encode($data));
	}
}
