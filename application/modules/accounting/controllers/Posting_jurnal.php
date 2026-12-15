<?php defined('BASEPATH') || exit('No direct script access allowed');

require_once APPPATH . 'modules/accounting/core/Accounting_Controller.php';

/*
 * Posting Jurnal (modul Accounting), adopsi Posting_new gl_metalsindo.
 * Periode yang diproses = periode aktif cabang (acc_periode stsaktif = 'O').
 */
class Posting_jurnal extends Accounting_Controller
{
	protected $viewPermission   = 'Accounting.View';
	protected $managePermission = 'Accounting.Manage';

	public function __construct()
	{
		parent::__construct();
		$this->auth->restrict($this->viewPermission);
		$this->load->model('accounting/acc_coa_model');
		$this->load->model('accounting/acc_posting_model');
		$this->template->title('Posting Jurnal');
		$this->template->page_icon('fa fa-check-square-o');
	}

	/* GET accounting/posting_jurnal?kdcab= */
	public function index()
	{
		$req       = $this->input->get('kdcab');
		$bad_kdcab = (is_string($req) && $req !== '' && !$this->acc_coa_model->set_kdcab($req)) ? $req : null;
		$kdcab     = $this->acc_coa_model->get_kdcab();
		$active    = $kdcab !== null ? $this->acc_coa_model->get_active_period() : null;

		$this->template->set('bad_kdcab', $bad_kdcab);
		$this->template->set('cabang_list', $this->acc_coa_model->get_cabang_list());
		$this->template->set('kdcab', $kdcab);
		$this->template->set('active', $active);
		$this->template->set('periode_row', $active ? $this->acc_posting_model->get_periode_row($kdcab, $active['label']) : null);
		$this->template->render('posting_jurnal/index');
	}

	/* GET accounting/posting_jurnal/check?kdcab= : hasil cek periode aktif (tanpa menulis). */
	public function check()
	{
		if (!($p = $this->_context($this->input->get('kdcab')))) {
			return;
		}
		$this->_json($this->acc_posting_model->check($p['kdcab'], $p['bln'], $p['thn']));
	}

	/* POST accounting/posting_jurnal/proses: kdcab, periode */
	public function proses()
	{
		if (!$this->_write_allowed() || !($p = $this->_context($this->input->post('kdcab')))) {
			return;
		}
		$res = $this->acc_posting_model->post($p['kdcab'], $p['bln'], $p['thn']);
		$text = $res['ok']
			? 'SUKSES, Posting jurnal ' . $p['kdcab'] . ' ' . $p['label'] . ' (' . $res['summary']['transaksi'] . ' transaksi, saldo dibawa ke ' . $res['next'] . ')'
			: 'GAGAL, Posting jurnal ' . $p['kdcab'] . ' ' . $p['label'] . ' (' . $res['message'] . ')';
		simpan_aktifitas($this->managePermission, 'Posting', $text, 1, '', $res['ok'] ? 1 : 0);
		$this->_json($res);
	}

	/* POST accounting/posting_jurnal/unposting: kdcab, periode */
	public function unposting()
	{
		if (!$this->_write_allowed() || !($p = $this->_context($this->input->post('kdcab')))) {
			return;
		}
		$res  = $this->acc_posting_model->unpost($p['kdcab'], $p['bln'], $p['thn']);
		$text = ($res['ok'] ? 'SUKSES, ' : 'GAGAL, ') . 'Unposting jurnal ' . $p['kdcab'] . ' ' . $p['label'] . ($res['ok'] ? '' : ' (' . $res['message'] . ')');
		simpan_aktifitas($this->managePermission, 'Posting', $text, 1, '', $res['ok'] ? 1 : 0);
		$this->_json($res);
	}

	// ------------------------------------------------------------------

	protected function _write_allowed()
	{
		if ($this->input->method() !== 'post') {
			$this->_json(array('ok' => false, 'message' => 'Metode tidak diizinkan.'), 405);
			return false;
		}
		if (!has_permission($this->managePermission)) {
			$this->_json(array('ok' => false, 'message' => 'Anda tidak punya hak akses untuk aksi ini.'), 403);
			return false;
		}
		return true;
	}

	/*
	 * Cabang + periode aktif. Request tulis juga membawa 'periode' yang dilihat user:
	 * bila periode aktif sudah berganti di tab lain, ditolak (409).
	 */
	protected function _context($sent_kdcab)
	{
		$kdcab = $this->acc_coa_model->get_kdcab();
		if ($kdcab === null) {
			$this->_json(array('ok' => false, 'message' => 'Data cabang kosong.'), 400);
			return null;
		}
		if ((string) $sent_kdcab !== $kdcab) {
			$this->_json(array('ok' => false, 'message' => 'Cabang aktif sudah berubah (' . $kdcab . '). Muat ulang halaman.'), 409);
			return null;
		}
		$active = $this->acc_coa_model->get_active_period();
		if (!$active) {
			$this->_json(array('ok' => false, 'message' => 'Tidak ada periode aktif. Atur di menu Periode Akuntansi.'), 400);
			return null;
		}
		if ($this->input->method() === 'post' && (string) $this->input->post('periode') !== $active['label']) {
			$this->_json(array('ok' => false, 'message' => 'Periode aktif sudah berubah menjadi ' . $active['label'] . '. Muat ulang halaman.'), 409);
			return null;
		}
		return array('kdcab' => $kdcab, 'bln' => $active['bln'], 'thn' => $active['thn'], 'label' => $active['label']);
	}

	protected function _json($data, $status = 200)
	{
		$this->output
			->set_status_header($status)
			->set_content_type('application/json', 'utf-8')
			->set_output(json_encode($data));
	}
}
