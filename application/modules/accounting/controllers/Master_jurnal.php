<?php defined('BASEPATH') || exit('No direct script access allowed');

require_once APPPATH . 'modules/accounting/core/Accounting_Controller.php';

/*
 * Master Jurnal GL pada koneksi database utama HFG.
 */
class Master_jurnal extends Accounting_Controller
{
	protected $viewPermission   = 'Accounting.View';
	protected $addPermission    = 'Accounting.Add';
	protected $managePermission = 'Accounting.Manage';

	public function __construct()
	{
		parent::__construct();
		$this->auth->restrict($this->viewPermission);
		$this->load->model('accounting/acc_coa_model');
		$this->load->model('accounting/acc_master_jurnal_model');
		$this->template->title('Master Jurnal');
		$this->template->page_icon('fa fa-book');
	}

	/* GET accounting/master_jurnal */
	public function index()
	{
		$this->template->set('results', $this->acc_master_jurnal_model->get_list());
		$this->template->set('jenis', $this->acc_master_jurnal_model->jenis_flat());
		$this->template->render('master_jurnal/index');
	}

	/* GET accounting/master_jurnal/add */
	public function add()
	{
		$this->_form(null);
	}

	/* GET accounting/master_jurnal/edit/JV001 */
	public function edit($kode = '')
	{
		$header = $this->acc_master_jurnal_model->get_header($kode);
		if (!$header) {
			$this->template->set_message('Master jurnal ' . html_escape((string) $kode) . ' tidak ditemukan.', 'error');
			redirect('accounting/master_jurnal');
			return;
		}
		$this->_form($header);
	}

	/* GET accounting/master_jurnal/next_kode?tipe=JV */
	public function next_kode()
	{
		$kode = $this->acc_master_jurnal_model->next_kode($this->input->get('tipe'));
		$this->_json($kode ? array('ok' => true, 'kode' => $kode) : array('ok' => false, 'message' => 'Tipe tidak valid.'));
	}

	public function source_columns()
	{
		if (!has_permission($this->addPermission) && !has_permission($this->managePermission)) {
			return $this->_json(['ok' => false, 'message' => 'Anda tidak punya hak akses untuk aksi ini.'], 403);
		}
		$table = $this->input->get('table');
		if (!is_string($table) || !in_array($table, $this->acc_master_jurnal_model->source_columns(), true)) {
			return $this->_json(['ok' => false, 'message' => 'Tabel sumber tidak tersedia.'], 400);
		}
		return $this->_json(['ok' => true, 'columns' => $this->acc_master_jurnal_model->source_columns($table)]);
	}

	/* POST accounting/master_jurnal/save */
	public function save()
	{
		if ($this->input->method() !== 'post') {
			return $this->_json(array('ok' => false, 'message' => 'Metode tidak diizinkan.'), 405);
		}
		$kode       = (string) $this->input->post('kode_master_jurnal');
		$permission = $kode === '' ? $this->addPermission : $this->managePermission;
		if (!has_permission($permission)) {
			return $this->_json(array('ok' => false, 'message' => 'Anda tidak punya hak akses untuk aksi ini.'), 403);
		}
		$kdcab = $this->acc_coa_model->get_kdcab();
		if ($kdcab === null) {
			return $this->_json(array('ok' => false, 'message' => 'Data cabang kosong. Isi tabel acc_dk_cabang atau acc_pastibisa_tb_cabang.'), 400);
		}
		if ((string) $this->input->post('kdcab') !== $kdcab) {
			return $this->_json(array('ok' => false, 'message' => 'Cabang aktif sudah berubah (' . $kdcab . '). Muat ulang halaman.'), 409);
		}

		$before = $kode === '' ? null : $this->acc_master_jurnal_model->get_header($kode);
		$old_details = $before ? $this->acc_master_jurnal_model->get_detail($kode, $kdcab) : [];
		$res = $this->acc_master_jurnal_model->save($kode, array(
			'tipe'              => $this->input->post('tipe'),
			'nama_jurnal'       => $this->input->post('nama_jurnal'),
			'keterangan_header' => $this->input->post('keterangan_header'),
			'jenis_transaksi'      => $this->input->post('jenis_transaksi'),
			'detail'            => $this->input->post('detail'),
		), $kdcab);

		$label = $kode === '' ? 'Tambah master jurnal' : 'Edit master jurnal ' . $kode;
		$text  = ($res['ok'] ? 'SUKSES, ' . $label . ($kode === '' ? ' ' . $res['kode_master_jurnal'] : '') : 'GAGAL, ' . $label . ' (' . $res['message'] . ')');
		simpan_aktifitas($permission, $res['ok'] ? $res['kode_master_jurnal'] : ($kode !== '' ? $kode : 'NewData'), $text, 1, $this->db->last_query(), $res['ok'] ? 1 : 0);
		if ($res['ok']) {
			$saved = $res['kode_master_jurnal'];
			$after = $this->acc_master_jurnal_model->get_header($saved);
			$new_details = $this->acc_master_jurnal_model->get_detail($saved, $kdcab);
			$detail_changes = [];
			$fields = ['urutan', 'menu', 'field', 'field_nominal_kurs', 'field_no_reff', 'sumber_coa',
				'no_perkiraan', 'field_coa_dinamis', 'keterangan', 'posisi'];
			for ($i = 0; $i < max(count($old_details), count($new_details)); $i++) {
				foreach ($fields as $field) {
					$previous = $old_details[$i]->$field ?? null;
					$current = $new_details[$i]->$field ?? null;
					if ($previous !== $current) {
						$detail_changes['Baris ' . ($i + 1) . ' - ' . $field] = ['old' => $previous, 'new' => $current];
					}
				}
			}
			write_log('Master Jurnal', $before ? 'Edit' : 'Add', $text, [
				'old' => (array) $before, 'new' => (array) $after, 'detail_changes' => $detail_changes,
			], null, 1);
		}

		$this->_json($res);
	}

	// ------------------------------------------------------------------

	protected function _form($header)
	{
		$kdcab = $this->acc_coa_model->get_kdcab();
		$this->template->title($header ? 'Edit Master Jurnal ' . $header->kode_master_jurnal : 'Tambah Master Jurnal');
		$this->template->set('header', $header);
		$this->template->set('details', $header ? $this->acc_master_jurnal_model->get_detail($header->kode_master_jurnal, $kdcab) : array());
		$this->template->set('coa', $this->acc_master_jurnal_model->get_coa_options($kdcab));
		$this->template->set('jenis_grouped', $this->acc_master_jurnal_model->jenis_grouped());
		$this->template->set('tipe_list', $this->acc_master_jurnal_model->tipe_list());
		$this->template->set('source_tables', has_permission($this->addPermission) || has_permission($this->managePermission)
			? $this->acc_master_jurnal_model->source_columns() : []);
		$this->template->set('kdcab', $kdcab);
		$this->template->set('max_rows', Acc_master_jurnal_model::MAX_ROWS);
		$this->template->render('master_jurnal/form');
	}

	protected function _json($data, $status = 200)
	{
		$this->output
			->set_status_header($status)
			->set_content_type('application/json', 'utf-8')
			->set_output(json_encode($data));
	}
}
