<?php defined('BASEPATH') || exit('No direct script access allowed');

require_once APPPATH . 'modules/accounting/core/Accounting_Controller.php';

/*
 * Jurnal Umum (Jurnal Voucher), adopsi jurnal/list_jv gl_metalsindo.
 * Tabel: acc_javh (header), acc_jurnal (detail tipe JV).
 */
class Jurnal_umum extends Accounting_Controller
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
		$this->load->model('accounting/acc_jurnal_umum_model');
		$this->template->title('Jurnal Umum');
		$this->template->page_icon('fa fa-book');
	}

	/* GET accounting/jurnal_umum?periode=MM-YYYY */
	public function index()
	{
		$kdcab   = $this->acc_coa_model->get_kdcab();
		$active  = $this->acc_coa_model->get_active_period();
		$periods = $this->acc_jurnal_umum_model->get_periods($active);
		$req     = (string) $this->input->get('periode');
		$sel     = isset($periods[$req]) ? $periods[$req] : ($active ? $active : ($periods ? reset($periods) : null));

		$this->template->set('kdcab', $kdcab);
		$this->template->set('active', $active);
		$this->template->set('periods', $periods);
		$this->template->set('sel', $sel);
		$this->template->set('block', $sel && $kdcab !== null ? $this->acc_jurnal_umum_model->write_block_reason($kdcab, $sel['bln'], $sel['thn']) : 'Tidak ada periode.');
		$this->template->set('results', $sel ? $this->acc_jurnal_umum_model->get_list($sel['bln'], $sel['thn']) : array());
		$this->template->render('jurnal_umum/index');
	}

	/* GET accounting/jurnal_umum/add */
	public function add()
	{
		$this->_form(null);
	}

	public function view($nomor = '')
	{
		$header = $this->_find_header($nomor);
		if (!$header) {
			return;
		}

		$kdcab = $this->acc_coa_model->get_kdcab();
		$canEdit = $kdcab !== null && has_permission($this->managePermission)
			&& $this->acc_jurnal_umum_model->source_block_reason($header->nomor) === null
			&& $this->acc_jurnal_umum_model->write_block_reason($kdcab, $header->bulan, $header->tahun) === null;

		$this->template->title('Detail Jurnal Umum ' . $header->nomor);
		$this->template->set('header', $header);
		$this->template->set('details', $this->acc_jurnal_umum_model->get_detail($header->nomor, $kdcab));
		$this->template->set('can_edit', $canEdit);
		$this->template->render('jurnal_umum/view');
	}

	public function edit($nomor = '')
	{
		$header = $this->_find_header($nomor);
		if ($header) {
			$this->_form($header);
		}
	}

	protected function _find_header($nomor)
	{
		$h = $this->acc_jurnal_umum_model->get_header(rawurldecode((string) $nomor));
		if (!$h) {
			$this->template->set_message('Jurnal tidak ditemukan.', 'error');
			redirect('accounting/jurnal_umum');
			return;
		}
		return $h;
	}

	/* POST accounting/jurnal_umum/save */
	public function save()
	{
		$nomor      = (string) $this->input->post('nomor');
		$permission = $nomor === '' ? $this->addPermission : $this->managePermission;
		if (!($kdcab = $this->_write_allowed($permission))) {
			return;
		}
		$res = $this->acc_jurnal_umum_model->save($nomor, array(
			'tanggal'    => $this->input->post('tanggal'),
			'keterangan' => $this->input->post('keterangan'),
			'koreksi_no' => $this->input->post('koreksi_no'),
			'detail'     => $this->input->post('detail'),
		), $kdcab, $this->auth->user_name());

		$label = $nomor === '' ? 'Tambah jurnal umum' : 'Edit jurnal umum ' . $nomor;
		$text  = $res['ok'] ? 'SUKSES, ' . $label . ($nomor === '' ? ' ' . $res['nomor'] : '') . ' total ' . $res['total'] : 'GAGAL, ' . $label . ' (' . $res['message'] . ')';
		simpan_aktifitas($permission, $res['ok'] ? $res['nomor'] : ($nomor !== '' ? $nomor : 'NewData'), $text, 1, '', $res['ok'] ? 1 : 0);
		$this->_json($res);
	}

	/* POST accounting/jurnal_umum/delete: nomor, kdcab */
	public function delete()
	{
		if (!($kdcab = $this->_write_allowed($this->deletePermission))) {
			return;
		}
		$nomor = (string) $this->input->post('nomor');
		$res   = $this->acc_jurnal_umum_model->delete($nomor, $kdcab);
		$text  = $res['ok'] ? 'SUKSES, Hapus jurnal umum ' . $nomor . ' (' . $res['keterangan'] . ', ' . $res['jml'] . ')' : 'GAGAL, Hapus jurnal umum ' . $nomor . ' (' . $res['message'] . ')';
		simpan_aktifitas($this->deletePermission, $nomor, $text, 1, '', $res['ok'] ? 1 : 0);
		$this->_json($res);
	}

	// ------------------------------------------------------------------

	protected function _form($h)
	{
		$kdcab  = $this->acc_coa_model->get_kdcab();
		$active = $this->acc_coa_model->get_active_period();
		$block  = null;
		if ($kdcab === null) {
			$block = 'Data cabang kosong.';
		} elseif ($h) {
			$block = $this->acc_jurnal_umum_model->source_block_reason($h->nomor)
				?? $this->acc_jurnal_umum_model->write_block_reason($kdcab, $h->bulan, $h->tahun);
		} elseif (!$active) {
			$block = 'Tidak ada periode aktif. Atur di menu Periode Akuntansi.';
		} else {
			$block = $this->acc_jurnal_umum_model->write_block_reason($kdcab, $active['bln'], $active['thn']);
		}
		$perm = $h ? $this->managePermission : $this->addPermission;
		if ($block === null && !has_permission($perm)) {
			$block = 'Anda tidak punya hak akses untuk mengubah jurnal.';
		}

		$this->template->title($h ? 'Jurnal Umum ' . $h->nomor : 'Tambah Jurnal Umum');
		$this->template->set('header', $h);
		$this->template->set('details', $h ? $this->acc_jurnal_umum_model->get_detail($h->nomor, $kdcab) : array());
		$this->template->set('coa', $kdcab !== null ? $this->acc_jurnal_umum_model->get_coa_options($kdcab) : array());
		$this->template->set('kdcab', $kdcab);
		$this->template->set('active', $active);
		$this->template->set('block', $block);
		$this->template->set('can_delete', $h && $block === null && has_permission($this->deletePermission));
		$this->template->set('max_rows', Acc_jurnal_umum_model::MAX_ROWS);
		$this->template->render('jurnal_umum/form');
	}

	/* Cek POST, hak akses, kdcab. Mengembalikan kdcab aktif atau FALSE. */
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
