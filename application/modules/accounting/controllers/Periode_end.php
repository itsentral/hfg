<?php defined('BASEPATH') || exit('No direct script access allowed');

require_once APPPATH . 'modules/accounting/controllers/Tutup_bulan.php';

/*
 * Periode End (revaluasi valas akhir bulan), adopsi Posting_new/periode_end ori_gl.
 * Validasi request (POST, Accounting.Manage, kdcab, periode aktif) sama dengan Tutup Bulan (_ctx).
 */
class Periode_end extends Tutup_bulan
{
	public function __construct()
	{
		parent::__construct();
		$this->load->model('accounting/acc_periode_end_model');
		$this->template->title('Periode End');
		$this->template->page_icon('fa fa-money');
	}

	public function index()
	{
		$kdcab  = $this->acc_coa_model->get_kdcab();
		$active = $kdcab !== null ? $this->acc_coa_model->get_active_period() : null;
		$m      = $this->acc_periode_end_model;
		$per    = $active ? $this->acc_posting_model->get_periode_row($kdcab, $active['label']) : null;

		$this->template->set('kdcab', $kdcab);
		$this->template->set('active', $active);
		$this->template->set('per', $per);
		$this->template->set('rows', $active ? $m->get_form_rows($kdcab, $active['bln'], $active['thn']) : array());
		$this->template->set('accounts', $active ? $m->get_accounts($kdcab, $active['bln'], $active['thn']) : array());
		$this->template->set('journals', $active ? $m->get_journals($kdcab, $active['bln'], $active['thn']) : array());
		$this->template->render('periode_end/index');
	}

	/* POST accounting/periode_end/proses: kdcab, periode, matauang[], kurs_periode[] */
	public function proses()
	{
		if (!($ctx = $this->_ctx())) {
			return;
		}
		$a       = $ctx['active'];
		$allowed = array();
		foreach ($this->acc_periode_end_model->get_form_rows($ctx['kdcab'], $a['bln'], $a['thn']) as $r) {
			$allowed[] = $r['mata_uang'];
		}
		$rates = $this->acc_periode_end_model->parse_rates($this->input->post('matauang'), $this->input->post('kurs_periode'), $allowed);
		if (!is_array($rates)) {
			$this->_json(array('ok' => false, 'message' => $rates));
			return;
		}

		$res  = $this->acc_periode_end_model->proses($ctx['kdcab'], $a, $rates, $this->auth->user_name());
		$kurs = array();
		foreach ($rates as $mu => $k) {
			$kurs[] = $mu . '=' . $k;
		}
		$text = $res['ok']
			? 'SUKSES, Periode End ' . $ctx['kdcab'] . ' ' . $a['label'] . ' (' . implode(', ', $kurs) . ')' . ($res['nomor'] ? ' JV ' . $res['nomor'] . ' ' . $res['total'] : ' tanpa selisih')
			: 'GAGAL, Periode End ' . $ctx['kdcab'] . ' ' . $a['label'] . ' (' . $res['message'] . ')';
		simpan_aktifitas($this->managePermission, 'PeriodeEnd', $text, 1, '', $res['ok'] ? 1 : 0);
		$this->_json($res);
	}
}
