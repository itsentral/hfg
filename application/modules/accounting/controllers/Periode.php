<?php defined('BASEPATH') || exit('No direct script access allowed');

require_once APPPATH . 'modules/accounting/core/Accounting_Controller.php';

/*
 * Master Periode Akuntansi (modul Accounting).
 * Konsep sama dengan report/refresh_periode di gl_harapan: pilih bulan + tahun, Proses,
 * periode itu menjadi aktif dan periode lain cabang tersebut ditutup.
 * Tabel: acc_periode.
 */
class Periode extends Accounting_Controller
{
	protected $viewPermission   = 'Accounting.View';
	protected $managePermission = 'Accounting.Manage';

	public function __construct()
	{
		parent::__construct();
		$this->auth->restrict($this->viewPermission);
		$this->load->model('accounting/acc_coa_model');
		$this->load->model('accounting/acc_periode_model');
		$this->template->title('Periode Akuntansi');
		$this->template->page_icon('fa fa-calendar');
	}

	/* GET accounting/periode?kdcab=101-A untuk ganti cabang. */
	public function index()
	{
		$req       = $this->input->get('kdcab');
		$bad_kdcab = (is_string($req) && $req !== '' && !$this->acc_coa_model->set_kdcab($req)) ? $req : null;
		$kdcab     = $this->acc_coa_model->get_kdcab();

		$this->template->set('bad_kdcab', $bad_kdcab);
		$this->template->set('cabang_list', $this->acc_coa_model->get_cabang_list());
		$this->template->set('kdcab', $kdcab);
		$this->template->set('table_exists', $this->acc_periode_model->table_exists());
		$this->template->set('active', $this->acc_periode_model->get_active($kdcab));
		$this->template->set('results', $this->acc_periode_model->get_list($kdcab));
		$this->template->set('year_range', Acc_periode_model::year_range());
		$this->template->render('periode/index');
	}

	/* POST accounting/periode/refresh: bulan, tahun, kdcab. */
	public function refresh()
	{
		if ($this->input->method() !== 'post') {
			return $this->_json(array('ok' => false, 'message' => 'Metode tidak diizinkan.'), 405);
		}
		if (!has_permission($this->managePermission)) {
			return $this->_json(array('ok' => false, 'message' => 'Anda tidak punya hak akses untuk aksi ini.'), 403);
		}
		$active = $this->acc_coa_model->get_kdcab();
		if ($active === null) {
			return $this->_json(array('ok' => false, 'message' => 'Data cabang kosong. Isi tabel acc_dk_cabang atau acc_pastibisa_tb_cabang.'), 400);
		}
		if ((string) $this->input->post('kdcab') !== $active) {
			return $this->_json(array('ok' => false, 'message' => 'Cabang aktif sudah berubah (' . $active . '). Muat ulang halaman.'), 409);
		}

		$res = $this->acc_periode_model->refresh(
			$active,
			$this->input->post('bulan'),
			$this->input->post('tahun'),
			$this->auth->user_name()
		);

		$text = $res['ok']
			? 'SUKSES, Refresh periode ' . $active . ' ke ' . $res['periode'] . ($res['sebelum'] ? ' (sebelumnya ' . $res['sebelum'] . ')' : '')
			: 'GAGAL, Refresh periode ' . $active . ' (' . $res['message'] . ')';
		simpan_aktifitas($this->managePermission, 'Periode', $text, 1, $this->db->last_query(), $res['ok'] ? 1 : 0);

		$this->_json($res);
	}

	protected function _json($data, $status = 200)
	{
		$this->output
			->set_status_header($status)
			->set_content_type('application/json', 'utf-8')
			->set_output(json_encode($data));
	}
}
