<?php defined('BASEPATH') || exit('No direct script access allowed');

require_once APPPATH . 'modules/accounting/core/Accounting_Controller.php';

/*
 * Saldo Awal (modul Accounting), konsep Gl_laporan/saldoawal gl_metalsindo:
 * daftar akun acc_coa per periode, edit saldo awal, tombol Posting Saldo (hitung akun induk).
 */
class Saldo_awal extends Accounting_Controller
{
	protected $viewPermission   = 'Accounting.View';
	protected $managePermission = 'Accounting.Manage';

	public function __construct()
	{
		parent::__construct();
		$this->auth->restrict($this->viewPermission);
		$this->load->model('accounting/acc_coa_model');
		$this->load->model('accounting/acc_saldo_awal_model');
		$this->template->title('Saldo Awal');
		$this->template->page_icon('fa fa-balance-scale');
	}

	/* GET accounting/saldo_awal?kdcab=101-A&periode=01-2026 */
	public function index()
	{
		$req       = $this->input->get('kdcab');
		$bad_kdcab = (is_string($req) && $req !== '' && !$this->acc_coa_model->set_kdcab($req)) ? $req : null;
		$kdcab     = $this->acc_coa_model->get_kdcab();

		$periods = $kdcab !== null ? $this->acc_saldo_awal_model->get_periods($kdcab) : array();
		$active  = $this->acc_coa_model->get_active_period();
		$sel     = $this->_pick_period($periods, (string) $this->input->get('periode'), $active);

		$this->template->set('bad_kdcab', $bad_kdcab);
		$this->template->set('cabang_list', $this->acc_coa_model->get_cabang_list());
		$this->template->set('kdcab', $kdcab);
		$this->template->set('periods', $periods);
		$this->template->set('active', $active);
		$this->template->set('sel', $sel);
		$this->template->set('results', $sel ? $this->acc_saldo_awal_model->get_list($kdcab, $sel['bln'], $sel['thn']) : array());
		$this->template->render('saldo_awal/index');
	}

	/* POST accounting/saldo_awal/save: id, saldoawal, kdcab */
	public function save()
	{
		if (!$this->_post_allowed()) {
			return;
		}
		$kdcab = $this->acc_coa_model->get_kdcab();
		$res   = $this->acc_saldo_awal_model->update_saldo($this->input->post('id'), $kdcab, $this->input->post('saldoawal'));
		$text  = $res['ok']
			? 'SUKSES, Edit saldo awal ' . $res['no_perkiraan'] . ' ' . $kdcab . ' ' . $res['periode'] . ' dari ' . $res['lama'] . ' menjadi ' . $res['baru']
			: 'GAGAL, Edit saldo awal (' . $res['message'] . ')';
		simpan_aktifitas($this->managePermission, 'SaldoAwal', $text, 1, $this->db->last_query(), $res['ok'] ? 1 : 0);
		$this->_json($res);
	}

	/* POST accounting/saldo_awal/posting: periode (MM-YYYY), kdcab */
	public function posting()
	{
		if (!$this->_post_allowed()) {
			return;
		}
		$kdcab  = $this->acc_coa_model->get_kdcab();
		$period = $this->acc_saldo_awal_model->get_periods($kdcab);
		$label  = (string) $this->input->post('periode');
		if (!isset($period[$label])) {
			return $this->_json(array('ok' => false, 'message' => 'Periode tidak valid.'), 400);
		}
		$p   = $period[$label];
		$res = $this->acc_saldo_awal_model->posting($kdcab, $p['bln'], $p['thn']);
		$text = $res['ok']
			? 'SUKSES, Posting saldo awal ' . $kdcab . ' ' . $label . ' (' . $res['changed'] . ' akun induk berubah)'
			: 'GAGAL, Posting saldo awal ' . $kdcab . ' ' . $label . ' (' . $res['message'] . ')';
		simpan_aktifitas($this->managePermission, 'SaldoAwal', $text, 1, '', $res['ok'] ? 1 : 0);
		$this->_json($res);
	}

	// ------------------------------------------------------------------

	/* Urutan: periode dari URL, periode aktif, periode terbaru. */
	protected function _pick_period($periods, $req, $active)
	{
		if ($req !== '' && isset($periods[$req])) {
			return $periods[$req];
		}
		if ($active && isset($periods[$active['label']])) {
			return $periods[$active['label']];
		}
		return $periods ? reset($periods) : null;
	}

	protected function _post_allowed()
	{
		if ($this->input->method() !== 'post') {
			$this->_json(array('ok' => false, 'message' => 'Metode tidak diizinkan.'), 405);
			return false;
		}
		if (!has_permission($this->managePermission)) {
			$this->_json(array('ok' => false, 'message' => 'Anda tidak punya hak akses untuk aksi ini.'), 403);
			return false;
		}
		$active = $this->acc_coa_model->get_kdcab();
		if ($active === null) {
			$this->_json(array('ok' => false, 'message' => 'Data cabang kosong. Isi tabel acc_dk_cabang atau acc_pastibisa_tb_cabang.'), 400);
			return false;
		}
		if ((string) $this->input->post('kdcab') !== $active) {
			$this->_json(array('ok' => false, 'message' => 'Cabang aktif sudah berubah (' . $active . '). Muat ulang halaman.'), 409);
			return false;
		}
		return true;
	}

	protected function _json($data, $status = 200)
	{
		$this->output
			->set_status_header($status)
			->set_content_type('application/json', 'utf-8')
			->set_output(json_encode($data));
	}
}
