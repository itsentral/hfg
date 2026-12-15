<?php defined('BASEPATH') || exit('No direct script access allowed');

require_once APPPATH . 'modules/accounting/core/Accounting_Controller.php';

/*
 * Report Ledger / Buku Besar, adopsi report/ledger gl_metalsindo.
 * GET accounting/buku_besar?periode=MM-YYYY&dari=&sampai=&aktif=1
 * GET accounting/buku_besar/excel?... (parameter sama)
 */
class Buku_besar extends Accounting_Controller
{
	protected $viewPermission = 'Accounting.View';

	public function __construct()
	{
		parent::__construct();
		$this->auth->restrict($this->viewPermission);
		$this->load->model('accounting/acc_coa_model');
		$this->load->model('accounting/acc_ledger_model');
		$this->template->title('Ledger');
		$this->template->page_icon('fa fa-book');
	}

	public function index()
	{
		$p = $this->_params();
		foreach ($p as $k => $v) {
			$this->template->set($k, $v);
		}
		$this->template->render('buku_besar/index');
	}

	public function excel()
	{
		$p = $this->_params();
		if (!$p['result']) {
			redirect('accounting/buku_besar');
			return;
		}
		$name = 'ledger_' . $p['kdcab'] . '_' . str_replace('-', '', $p['sel']['label']) . '.xls';
		$html = $this->load->view('buku_besar/excel', $p, true);
		$this->output
			->set_content_type('application/vnd.ms-excel', 'utf-8')
			->set_header('Content-Disposition: attachment; filename="' . $name . '"')
			->set_header('Cache-Control: max-age=0')
			->set_output("\xEF\xBB\xBF" . $html);
	}

	/* Baca filter dari GET, validasi terhadap daftar periode dan akun. */
	protected function _params()
	{
		$kdcab   = $this->acc_coa_model->get_kdcab();
		$active  = $kdcab !== null ? $this->acc_coa_model->get_active_period() : null;
		$periods = $kdcab !== null ? $this->acc_ledger_model->get_periods($kdcab) : array();
		$req     = (string) $this->input->get('periode');
		$sel     = isset($periods[$req]) ? $periods[$req] : ($active && isset($periods[$active['label']]) ? $periods[$active['label']] : ($periods ? reset($periods) : null));
		$accs    = $sel ? $this->acc_ledger_model->get_accounts($kdcab, $sel['bln'], $sel['thn']) : array();

		$dari   = (string) $this->input->get('dari');
		$sampai = (string) $this->input->get('sampai');
		$aktif  = $this->input->get('aktif') === null ? true : $this->input->get('aktif') === '1';
		$result = null;
		if ($sel && isset($accs[$dari]) && isset($accs[$sampai])) {
			$result = $this->acc_ledger_model->build($kdcab, $sel['bln'], $sel['thn'], $dari, $sampai, $aktif);
		}
		$per_row = ($sel && $kdcab !== null) ? $this->db->query(
			'SELECT stsaktif, stspost, stslock FROM acc_periode WHERE kdcab = ? AND periode = ? LIMIT 1',
			array(acc_period_branch_key($kdcab), $sel['label'])
		)->row() : null;

		return array(
			'kdcab'    => $kdcab,
			'cabang'   => $kdcab !== null ? $this->acc_coa_model->get_cabang_list() : array(),
			'active'   => $active,
			'periods'  => $periods,
			'sel'      => $sel,
			'accounts' => $accs,
			'dari'     => $dari,
			'sampai'   => $sampai,
			'aktif'    => $aktif,
			'result'   => $result,
			'per_row'  => $per_row,
		);
	}
}
