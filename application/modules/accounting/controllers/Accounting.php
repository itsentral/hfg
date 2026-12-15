<?php defined('BASEPATH') || exit('No direct script access allowed');

require_once APPPATH . 'modules/accounting/core/Accounting_Controller.php';

/*
 * Dashboard Accounting, konsep dashboard gl_metalsindo.
 * GET accounting?tahun=YYYY (default tahun periode aktif). Tahun aktif dihitung s.d. bulan aktif, tahun lain s.d. Desember.
 */
class Accounting extends Accounting_Controller
{
	public function __construct()
	{
		parent::__construct();
		$this->auth->restrict('Accounting.View'); // data keuangan riil, sama dengan menu report
		$this->load->model('accounting/acc_coa_model');
		$this->load->model('accounting/accounting_dashboard_model');
	}

	public function index()
	{
		$kdcab  = $this->acc_coa_model->get_kdcab();
		$active = $kdcab !== null ? $this->acc_coa_model->get_active_period() : null;
		$years  = $kdcab !== null ? $this->accounting_dashboard_model->get_years($kdcab) : array();

		$thn = (int) $this->input->get('tahun');
		if (!in_array($thn, $years, true)) {
			$thn = $active && in_array((int) $active['thn'], $years, true) ? (int) $active['thn'] : ($years ? $years[0] : (int) date('Y'));
		}
		$sampai = $active && (int) $active['thn'] === $thn ? (int) $active['bln'] : 12;

		$this->template->title('Dashboard Accounting');
		$this->template->page_icon('fa fa-dashboard');
		$this->template->set('kdcab', $kdcab);
		$this->template->set('years', $years);
		$this->template->set('active', $active);
		$this->template->set('summary', $kdcab !== null && $years ? $this->accounting_dashboard_model->get_summary($kdcab, $thn, $sampai) : null);
		$this->template->render('dashboard');
	}
}
