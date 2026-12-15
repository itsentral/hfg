<?php defined('BASEPATH') || exit('No direct script access allowed');

require_once APPPATH . 'modules/accounting/core/Accounting_Controller.php';

/*
 * Report Laba Rugi (Income Statement), adopsi report/labarugi gl_metalsindo.
 * GET accounting/laba_rugi?periode=MM-YYYY&level=5&nol=0&k[]=prev&k[]=cur&k[]=ytd&py=0&py_mode=sama
 *   k[]     : kolom tahun berjalan (prev = Previous YTD, cur = Current Month, ytd = Year-To-Date)
 *   py      : jumlah tahun sebelumnya (0-5)
 *   py_mode : sama = YTD bulan yang sama, penuh = setahun penuh (Desember)
 * GET accounting/laba_rugi/excel?... (parameter sama)
 */
class Laba_rugi extends Accounting_Controller
{
	protected $viewPermission = 'Accounting.View';

	public function __construct()
	{
		parent::__construct();
		$this->auth->restrict($this->viewPermission);
		$this->load->model('accounting/acc_coa_model');
		$this->load->model('accounting/acc_laba_rugi_model');
		$this->template->title('Laba Rugi');
		$this->template->page_icon('fa fa-line-chart');
	}

	public function index()
	{
		foreach ($this->_params() as $k => $v) {
			$this->template->set($k, $v);
		}
		$this->template->render('laba_rugi/index');
	}

	public function excel()
	{
		$p = $this->_params();
		if (!$p['result']) {
			redirect('accounting/laba_rugi');
			return;
		}
		$name = 'laba_rugi_' . $p['kdcab'] . '_' . str_replace('-', '', $p['sel']['label']) . '_L' . $p['level'] . '.xls';
		$html = $this->load->view('laba_rugi/excel', $p, true);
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
		$periods = $kdcab !== null ? $this->acc_laba_rugi_model->get_periods($kdcab) : array();
		$req     = (string) $this->input->get('periode');
		$sel     = isset($periods[$req]) ? $periods[$req] : ($active && isset($periods[$active['label']]) ? $periods[$active['label']] : ($periods ? reset($periods) : null));
		$level   = (int) $this->input->get('level');
		if ($level < 3 || $level > 5) {
			$level = 5;
		}
		$nol = $this->input->get('nol') === '1';

		// Pilihan kolom. Tanpa parameter k[] (buka pertama) = tiga kolom versi lama.
		$k = $this->input->get('k');
		$k = is_array($k) ? array_map('strval', $k) : null;
		$opt = array(
			'prev'    => $k === null || in_array('prev', $k, true),
			'cur'     => $k === null || in_array('cur', $k, true),
			'ytd'     => $k === null || in_array('ytd', $k, true),
			'py'      => max(0, min(5, (int) $this->input->get('py'))),
			'py_mode' => $this->input->get('py_mode') === 'penuh' ? 'penuh' : 'sama',
		);
		if (!$opt['prev'] && !$opt['cur'] && !$opt['ytd'] && $opt['py'] === 0) {
			$opt['ytd'] = true;
		}

		$per_row = $sel ? $this->db->query(
			'SELECT stsaktif, stspost, stslock FROM acc_periode WHERE kdcab = ? AND periode = ? LIMIT 1',
			array(acc_period_branch_key($kdcab), $sel['label'])
		)->row() : null;
		$cabang = $kdcab !== null ? $this->acc_coa_model->get_cabang_list() : array();
		$cols   = $sel ? $this->acc_laba_rugi_model->columns($sel['bln'], $sel['thn'], $opt) : array();

		return array(
			'kdcab'    => $kdcab,
			'nama_cab' => isset($cabang[$kdcab]) ? $cabang[$kdcab]['label'] : $kdcab,
			'active'   => $active,
			'periods'  => $periods,
			'sel'      => $sel,
			'level'    => $level,
			'nol'      => $nol,
			'opt'      => $opt,
			'per_row'  => $per_row,
			'result'   => $sel ? $this->acc_laba_rugi_model->build_lr($kdcab, $sel['bln'], $sel['thn'], $level, $cols, !$nol) : null,
		);
	}
}
