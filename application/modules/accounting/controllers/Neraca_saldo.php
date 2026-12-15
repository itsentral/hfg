<?php defined('BASEPATH') || exit('No direct script access allowed');

require_once APPPATH . 'modules/accounting/core/Accounting_Controller.php';

/*
 * Report Neraca Saldo (Trial Balance), adopsi report/tampilkan_trial_balance gl_metalsindo.
 * GET accounting/neraca_saldo?periode=MM-YYYY&level=3&nol=0
 * GET accounting/neraca_saldo/excel?... (parameter sama)
 */
class Neraca_saldo extends Accounting_Controller
{
	protected $viewPermission = 'Accounting.View';

	public function __construct()
	{
		parent::__construct();
		$this->auth->restrict($this->viewPermission);
		$this->load->model('accounting/acc_coa_model');
		$this->load->model('accounting/acc_neraca_saldo_model');
		$this->template->title('Neraca Saldo');
		$this->template->page_icon('fa fa-list-alt');
	}

	public function index()
	{
		foreach ($this->_params() as $k => $v) {
			$this->template->set($k, $v);
		}
		$this->template->render('neraca_saldo/index');
	}

	public function excel()
	{
		$p = $this->_params();
		if (!$p['result']) {
			redirect('accounting/neraca_saldo');
			return;
		}
		$name = 'neraca_saldo_' . $p['kdcab'] . '_' . str_replace('-', '', $p['sel']['label']) . '_L' . $p['level'] . '.xls';
		$html = $this->load->view('neraca_saldo/excel', $p, true);
		$this->output
			->set_content_type('application/vnd.ms-excel', 'utf-8')
			->set_header('Content-Disposition: attachment; filename="' . $name . '"')
			->set_header('Cache-Control: max-age=0')
			->set_output("\xEF\xBB\xBF" . $html);
	}

	protected function _params()
	{
		$kdcab   = $this->acc_coa_model->get_kdcab();
		$active  = $kdcab !== null ? $this->acc_coa_model->get_active_period() : null;
		$periods = $kdcab !== null ? $this->acc_neraca_saldo_model->get_periods($kdcab) : array();
		$req     = (string) $this->input->get('periode');
		$sel     = isset($periods[$req]) ? $periods[$req] : ($active && isset($periods[$active['label']]) ? $periods[$active['label']] : ($periods ? reset($periods) : null));
		$level   = (int) $this->input->get('level');
		if ($level < 2 || $level > 5) {
			$level = 3;
		}
		$nol     = $this->input->get('nol') === '1';
		$per_row = $sel ? $this->db->query(
			'SELECT stsaktif, stspost, stslock FROM acc_periode WHERE kdcab = ? AND periode = ? LIMIT 1',
			array(acc_period_branch_key($kdcab), $sel['label'])
		)->row() : null;
		$cabang = $kdcab !== null ? $this->acc_coa_model->get_cabang_list() : array();

		return array(
			'kdcab'    => $kdcab,
			'nama_cab' => isset($cabang[$kdcab]) ? $cabang[$kdcab]['label'] : $kdcab,
			'active'   => $active,
			'periods'  => $periods,
			'sel'      => $sel,
			'level'    => $level,
			'nol'      => $nol,
			'per_row'  => $per_row,
			'result'   => $sel ? $this->acc_neraca_saldo_model->build_tb($kdcab, $sel['bln'], $sel['thn'], $level, !$nol) : null,
		);
	}
}
