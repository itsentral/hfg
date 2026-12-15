<?php defined('BASEPATH') || exit('No direct script access allowed');

require_once APPPATH . 'modules/accounting/core/Accounting_Controller.php';

/*
 * Master Chart of Account (modul Accounting).
 * Tabel: acc_master_coa (master) dan acc_coa (per periode).
 * Endpoint JSON dipanggil dari modal di views/coa/index.php.
 */
class Coa extends Accounting_Controller
{
	protected $viewPermission   = 'Accounting.View';
	protected $addPermission    = 'Accounting.Add';
	protected $managePermission = 'Accounting.Manage';
	protected $deletePermission = 'Accounting.Delete';

	public function __construct()
	{
		parent::__construct();
		$this->auth->restrict($this->viewPermission);
		$this->load->model('accounting/acc_coa_model');
		$this->template->title('Chart of Account');
		$this->template->page_icon('fa fa-sitemap');
	}

	/* GET accounting/coa?kdcab=101-A untuk ganti cabang. */
	public function index()
	{
		$req       = $this->input->get('kdcab');
		$bad_kdcab = (is_string($req) && $req !== '' && !$this->acc_coa_model->set_kdcab($req)) ? $req : null;
		$this->template->set('bad_kdcab', $bad_kdcab);

		$this->template->set('cabang_list', $this->acc_coa_model->get_cabang_list());
		$results = $this->acc_coa_model->get_list();
		$this->template->set('results', $results);
		$this->template->set('parents', $this->acc_coa_model->get_parent_options($results));
		$this->template->set('period', $this->acc_coa_model->get_active_period());
		$this->template->set('kdcab', $this->acc_coa_model->get_kdcab());
		$this->template->render('coa/index');
	}

	/* GET coa/next_number?parent=1101-01-00 -> nomor anak berikutnya (pratinjau di form). */
	public function next_number()
	{
		if (!$this->_check_kdcab($this->input->get('kdcab'))) {
			return;
		}
		$this->_json($this->acc_coa_model->next_number((string) $this->input->get('parent')));
	}

	/* POST coa/save. Tanpa id = tambah, dengan id = ubah nama. */
	public function save()
	{
		if (!$this->_post_allowed()) {
			return;
		}
		$id = (int) $this->input->post('id');

		if ($id > 0) {
			if (!$this->_can($this->managePermission)) {
				return;
			}
			$mu  = $this->input->post('mata_uang');
			$res = $this->acc_coa_model->update($id, $this->input->post('nama'), is_string($mu) ? $mu : null);
			$this->_log($this->managePermission, $res, 'Edit COA', $id);
		} else {
			if (!$this->_can($this->addPermission)) {
				return;
			}
			$res = $this->acc_coa_model->create(
				$this->input->post('parent_no'),
				$this->input->post('nama'),
				$this->input->post('tipe')
			);
			$this->_log($this->addPermission, $res, 'Tambah COA', 'NewData');
		}
		$this->_json($res);
	}

	/* POST coa/delete */
	public function delete()
	{
		if (!$this->_post_allowed() || !$this->_can($this->deletePermission)) {
			return;
		}
		$id  = (int) $this->input->post('id');
		$res = $this->acc_coa_model->delete($id);
		$this->_log($this->deletePermission, $res, 'Hapus COA', $id);
		$this->_json($res);
	}

	/* POST coa/init_master: isi master dari acc_coa saat master masih kosong. */
	public function init_master()
	{
		if (!$this->_post_allowed() || !$this->_can($this->addPermission)) {
			return;
		}
		$res = $this->acc_coa_model->init_from_period();
		$this->_log($this->addPermission, $res, 'Isi master COA dari acc_coa', 'InitMaster');
		$this->_json($res);
	}

	/* POST coa/sync_periode: salin akun master yang belum ada ke acc_coa periode aktif. */
	public function sync_periode()
	{
		if (!$this->_post_allowed() || !$this->_can($this->managePermission)) {
			return;
		}
		$res = $this->acc_coa_model->sync_active_period();
		$this->_log($this->managePermission, $res, 'Sinkron COA ke periode aktif', 'Periode');
		$this->_json($res);
	}

	// ------------------------------------------------------------------

	/* Semua aksi tulis wajib POST dan membawa kdcab yang sama dengan cabang aktif. */
	protected function _post_allowed()
	{
		if ($this->input->method() !== 'post') {
			$this->_json(array('ok' => false, 'message' => 'Metode tidak diizinkan.'), 405);
			return false;
		}
		return $this->_check_kdcab($this->input->post('kdcab'));
	}

	/* Cegah salah cabang bila user membuka dua tab dengan cabang berbeda. */
	protected function _check_kdcab($sent)
	{
		$active = $this->acc_coa_model->get_kdcab();
		if ($active === null) {
			$this->_json(array('ok' => false, 'message' => 'Data cabang kosong. Isi tabel acc_dk_cabang atau acc_pastibisa_tb_cabang.'), 400);
			return false;
		}
		if ((string) $sent !== $active) {
			$this->_json(array('ok' => false, 'message' => 'Cabang aktif sudah berubah (' . $active . '). Muat ulang halaman.'), 409);
			return false;
		}
		return true;
	}

	protected function _can($permission)
	{
		if (!has_permission($permission)) {
			$this->_json(array('ok' => false, 'message' => 'Anda tidak punya hak akses untuk aksi ini.'), 403);
			return false;
		}
		return true;
	}

	protected function _log($permission, $res, $action, $kode)
	{
		$detail = isset($res['no_perkiraan']) ? ' ' . $res['no_perkiraan'] : '';
		$text   = ($res['ok'] ? 'SUKSES, ' : 'GAGAL, ') . $action . $detail;
		if (!$res['ok'] && isset($res['message'])) {
			$text .= ' (' . $res['message'] . ')';
		}
		simpan_aktifitas($permission, $kode, $text, 1, $this->db->last_query(), $res['ok'] ? 1 : 0);
	}

	protected function _json($data, $status = 200)
	{
		$this->output
			->set_status_header($status)
			->set_content_type('application/json', 'utf-8')
			->set_output(json_encode($data));
	}
}
