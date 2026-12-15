<?php defined('BASEPATH') || exit('No direct script access allowed');

require_once APPPATH . 'modules/accounting/core/Accounting_Controller.php';

/*
 * Base controller Uang Masuk / Uang Keluar. Turunan cukup mengisi $model_name dan $cfg.
 * View bersama: views/kas_bank/index.php, views/kas_bank/form.php.
 */
abstract class Acc_kas_bank_controller extends Accounting_Controller
{
	protected $viewPermission   = 'Accounting.View';
	protected $addPermission    = 'Accounting.Add';
	protected $managePermission = 'Accounting.Manage';
	protected $deletePermission = 'Accounting.Delete';

	protected $model_name;
	/* kode, judul, menu, route, icon, color, bank_label, party_label, detail_title, total_label, bank_text */
	protected $cfg = array();

	/** @var Acc_kas_bank_model */
	protected $m;

	public function __construct()
	{
		parent::__construct();
		$this->auth->restrict($this->viewPermission);
		$this->load->model('accounting/acc_coa_model');
		$this->load->model('accounting/' . $this->model_name);
		$this->m = $this->{$this->model_name};
		$this->cfg['direction'] = $this->m->direction();
		$this->cfg['reff_max']  = $this->m->reff_max();
		$this->template->title($this->cfg['menu']);
		$this->template->page_icon($this->cfg['icon']);
		$this->template->set('cfg', $this->cfg);
	}

	/* GET ?periode=MM-YYYY&batal=1 */
	public function index()
	{
		$kdcab   = $this->acc_coa_model->get_kdcab();
		$active  = $this->acc_coa_model->get_active_period();
		$periods = $this->m->get_periods($active);
		$req     = (string) $this->input->get('periode');
		$sel     = isset($periods[$req]) ? $periods[$req] : ($active ? $active : ($periods ? reset($periods) : null));
		$batal   = $this->input->get('batal') === '1';

		$this->template->set('kdcab', $kdcab);
		$this->template->set('active', $active);
		$this->template->set('periods', $periods);
		$this->template->set('sel', $sel);
		$this->template->set('with_batal', $batal);
		$this->template->set('block', $sel && $kdcab !== null ? $this->acc_jurnal_umum_model->write_block_reason($kdcab, $sel['bln'], $sel['thn']) : 'Tidak ada periode.');
		$this->template->set('results', $sel ? $this->m->get_list($sel['bln'], $sel['thn'], $batal) : array());
		$this->template->render('kas_bank/index');
	}

	public function add()
	{
		$this->_form(null);
	}

	public function edit($nomor = '')
	{
		$h = $this->m->get_header(rawurldecode((string) $nomor));
		if (!$h) {
			$this->template->set_message($this->cfg['kode'] . ' tidak ditemukan.', 'error');
			redirect($this->cfg['route']);
			return;
		}
		$this->_form($h);
	}

	public function save()
	{
		$nomor      = (string) $this->input->post('nomor');
		$permission = $nomor === '' ? $this->addPermission : $this->managePermission;
		if (!($kdcab = $this->_write_allowed($permission))) {
			return;
		}
		$res = $this->m->save($nomor, array(
			'tanggal' => $this->input->post('tanggal'),
			'bank'    => $this->input->post('bank'),
			'metode'  => $this->input->post('metode'),
			'no_reff' => $this->input->post('no_reff'),
			'pihak'   => $this->input->post('pihak'),
			'note'    => $this->input->post('note'),
			'detail'  => $this->input->post('detail'),
		), $kdcab, $this->auth->user_name());

		$label = ($nomor === '' ? 'Tambah ' : 'Edit ') . strtolower($this->cfg['menu']) . ($nomor === '' ? '' : ' ' . $nomor);
		$text  = $res['ok'] ? 'SUKSES, ' . $label . ($nomor === '' ? ' ' . $res['nomor'] : '') . ' total ' . $res['total'] : 'GAGAL, ' . $label . ' (' . $res['message'] . ')';
		simpan_aktifitas($permission, $res['ok'] ? $res['nomor'] : ($nomor !== '' ? $nomor : 'NewData'), $text, 1, '', $res['ok'] ? 1 : 0);
		$this->_json($res);
	}

	public function batal()
	{
		if (!($kdcab = $this->_write_allowed($this->deletePermission))) {
			return;
		}
		$nomor = (string) $this->input->post('nomor');
		$res   = $this->m->cancel($nomor, $this->input->post('alasan'), $kdcab);
		$text  = $res['ok']
			? 'SUKSES, Batal ' . strtolower($this->cfg['menu']) . ' ' . $nomor . ' (' . $res['jml'] . ', alasan: ' . $this->input->post('alasan') . ')'
			: 'GAGAL, Batal ' . strtolower($this->cfg['menu']) . ' ' . $nomor . ' (' . $res['message'] . ')';
		simpan_aktifitas($this->deletePermission, $nomor, $text, 1, '', $res['ok'] ? 1 : 0);
		$this->_json($res);
	}

	// ------------------------------------------------------------------

	protected function _form($h)
	{
		$kdcab  = $this->acc_coa_model->get_kdcab();
		$active = $this->acc_coa_model->get_active_period();
		if ($kdcab === null) {
			$block = 'Data cabang kosong.';
		} elseif ($h) {
			$block = $this->m->write_block_reason($h, $kdcab);
		} elseif (!$active) {
			$block = 'Tidak ada periode aktif. Atur di menu Periode Akuntansi.';
		} else {
			$block = $this->acc_jurnal_umum_model->write_block_reason($kdcab, $active['bln'], $active['thn']);
		}
		if ($block === null && !has_permission($h ? $this->managePermission : $this->addPermission)) {
			$block = 'Anda tidak punya hak akses untuk mengubah ' . $this->cfg['kode'] . '.';
		}

		$this->template->title($h ? $this->cfg['menu'] . ' ' . $h->nomor : 'Input ' . $this->cfg['menu']);
		$this->template->set('header', $h);
		$this->template->set('details', $h ? $this->m->get_detail($h->nomor, $kdcab) : array());
		$this->template->set('coa', $kdcab !== null ? $this->acc_jurnal_umum_model->get_coa_options($kdcab) : array());
		$this->template->set('banks', $kdcab !== null ? $this->m->get_bank_options($kdcab) : array());
		$this->template->set('metode', $this->m->metode);
		$this->template->set('kdcab', $kdcab);
		$this->template->set('active', $active);
		$this->template->set('block', $block);
		$this->template->set('can_cancel', $h && $block === null && has_permission($this->deletePermission));
		$this->template->set('max_rows', Acc_kas_bank_model::MAX_ROWS);
		$this->template->render('kas_bank/form');
	}

	protected function _write_allowed($permission)
	{
		if ($this->input->method() !== 'post') {
			$this->_json(array('ok' => false, 'message' => 'Metode tidak diizinkan.'), 405);
			return false;
		}
		if (!has_permission($permission)) {
			$this->_json(array('ok' => false, 'message' => 'Anda tidak punya hak akses untuk aksi ini.'), 403);
			return false;
		}
		$kdcab = $this->acc_coa_model->get_kdcab();
		if ($kdcab === null) {
			$this->_json(array('ok' => false, 'message' => 'Data cabang kosong.'), 400);
			return false;
		}
		if ((string) $this->input->post('kdcab') !== $kdcab) {
			$this->_json(array('ok' => false, 'message' => 'Cabang aktif sudah berubah (' . $kdcab . '). Muat ulang halaman.'), 409);
			return false;
		}
		return $kdcab;
	}

	protected function _json($data, $status = 200)
	{
		$this->output
			->set_status_header($status)
			->set_content_type('application/json', 'utf-8')
			->set_output(json_encode($data));
	}
}
