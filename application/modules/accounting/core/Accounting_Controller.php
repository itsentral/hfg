<?php defined('BASEPATH') || exit('No direct script access allowed');

/*
 * Base controller untuk semua controller di modul Accounting.
 * Pemakaian di controller baru:
 *   require_once APPPATH . 'modules/accounting/core/Accounting_Controller.php';
 *   class Coa extends Accounting_Controller { ... }
 */
class Accounting_Controller extends Admin_Controller
{
	public function __construct()
	{
		parent::__construct();
		$this->load->helper('acc_nomor');

		$this->load->config('accounting/accounting_menu');
		$this->template->set('acc_navbar', $this->config->item('acc_navbar'));
		$this->template->page_icon('fa fa-calculator');

		// Admin_Controller sudah set layout 'ajax' untuk request AJAX, jangan ditimpa.
		if (!$this->input->is_ajax_request()) {
			$this->template->set_layout('accounting');
		}
	}

	/*
	 * Method yang belum ada diarahkan ke halaman "Segera Hadir"
	 * supaya link navbar yang fiturnya belum dibuat tidak 404.
	 */
	public function _remap($method, $params = array())
	{
		if (strpos($method, '_') !== 0 && method_exists($this, $method) && is_callable(array($this, $method))) {
			return call_user_func_array(array($this, $method), $params);
		}
		return $this->coming_soon($method);
	}

	public function coming_soon($method = '')
	{
		$label = ucwords(str_replace('_', ' ', (string) $method));
		$this->template->title($label !== '' ? $label : 'Segera Hadir');
		$this->template->set('feature_name', $label);
		$this->template->render('coming_soon');
	}
}
