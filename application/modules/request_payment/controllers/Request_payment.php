<?php if (!defined('BASEPATH')) exit('No direct script access allowed');

/*
 * @author Harboens
 * @copyright Copyright (c) 2022
 *
 * This is controller for Request Payment
 */

$status = array();
class Request_payment extends Admin_Controller
{

	//Permission
	protected $viewPermission   = "Request_Payment.View";
	protected $addPermission    = "Request_Payment.Add";
	protected $managePermission = "Request_Payment.Manage";
	protected $deletePermission = "Request_Payment.Delete";

	protected $status;

	public function __construct()
	{
		parent::__construct();
		$this->load->model(array('Request_payment/Request_payment_model', 'All/All_model', 'Jurnal_nomor/Jurnal_model'));
		$this->template->title('Manage Request Payment');
		$this->template->page_icon('fa fa-table');
		$this->status = array("0" => "Baru", "1" => "Disetujui", "2" => "Selesai");
		date_default_timezone_set("Asia/Bangkok");
	}

	public function index()
	{
		$this->auth->restrict($this->viewPermission);
		$this->template->title('Request Payment');
		$this->template->render('index');
	}

	public function payment_list()
	{
		$this->auth->restrict($this->viewPermission);
		$data = $this->Request_payment_model->GetListDataPaymentList();
		$list_tgl_pengajuan_pembayaran = $this->Request_payment_model->get_payment_paid();

		$this->template->set('data', $data);
		$this->template->set('list_tgl_pengajuan_pembayaran', $list_tgl_pengajuan_pembayaran);
		$this->template->title('Payment List');
		$this->template->render('payment_list');
	}

	public function save_request()
	{
		$status	= $this->input->post("status");
		$this->db->trans_begin();
		if (!empty($status)) {
			foreach ($status as $val) {

				$upload_path_exp = './assets/expense/';
				if (!is_dir($upload_path_exp)) {
					mkdir($upload_path_exp, 0755, true);
				}
				$config['upload_path'] = $upload_path_exp;
				$config['allowed_types'] = '*';
				$config['remove_spaces'] = TRUE;
				$config['encrypt_name'] = TRUE;

				$filenames = '';
				$this->upload->initialize($config);
				if ($this->upload->do_upload('upload_doc_' . $val)) {
					$uploadData = $this->upload->data();
					$filenames = $uploadData['file_name'];
				}

				$tipe = $this->input->post("tipe_" . $val);
				$no_doc = $this->input->post("no_doc_" . $val);
				$data =  array(
					'no_doc' => $no_doc,
					'nama' => $this->input->post("nama_" . $val),
					'tgl_doc' => $this->input->post("tgl_doc_" . $val),
					'tanggal' => date('Y-m-d', strtotime($this->input->post("tanggal_" . $val))),
					'keperluan' => $this->input->post("keperluan_" . $val),
					'tipe' => $tipe,
					'jumlah' => $this->input->post("jumlah_" . $val),
					'ids' => $this->input->post("ids_" . $val),
					'status' => 0,
					'bank_id' => $this->input->post("bank_id_" . $val),
					'accnumber' => $this->input->post("accnumber_" . $val),
					'accname' => $this->input->post("accname_" . $val),
					'created_by' => $this->auth->user_name(),
					'created_on' => date("Y-m-d h:i:s"),
					'currency' => $this->input->post('currency_' . $val),
					'bank_name' => $this->input->post('bank_' . $val),
					'admin_bank' => str_replace(',', '', $this->input->post('admin_charge_' . $val)),
					'tipe_pph' => $this->input->post('tipe_pph_' . $val),
					'total_pph' => str_replace(',', '', $this->input->post('nilai_pph_' . $val)),
					'link_doc' => $filenames
				);
				$idreq = $this->All_model->dataSave('request_payment', $data);
				if ($tipe == 'transportasi') {
					$this->All_model->dataUpdate('tr_transport_req', array('status' => 2), array('no_doc' => $no_doc));
				}
				if ($tipe == 'kasbon') {
					$get_kasbon = $this->db->get_where('tr_kasbon', ['no_doc' => $no_doc])->row();
					if ($get_kasbon->status = 4) {
						$this->All_model->dataUpdate('tr_kasbon', array('status' => 2), array('no_doc' => $no_doc));
					} else {
						$this->All_model->dataUpdate('tr_kasbon', array('status' => 2), array('no_doc' => $no_doc));
					}
				}
				if ($tipe == 'expense') {
					$this->All_model->dataUpdate('tr_expense', array('status' => 2), array('no_doc' => $no_doc));
				}
				if ($tipe == 'nonpo') {
					$this->All_model->dataUpdate('tr_non_po_header', array('status' => 4), array('no_doc' => $no_doc));
				}
				if ($tipe == 'periodik') {
					$this->All_model->dataUpdate('tr_pengajuan_rutin_detail', array('id_payment' => $idreq), array('no_doc' => $no_doc, 'id' => $this->input->post("ids_" . $val)));
				}
				if ($tipe == 'direct_payment') {
					$this->db->update('tr_direct_payment', ['sts' => 2], ['no_doc' => $this->input->post('no_doc_' . $val)]);
				}
			}
		}
		if ($this->db->trans_status() === FALSE) {
			$this->db->trans_rollback();
			$result = false;
			write_log('Request Payment', 'Create', 'Save request payment failed', $this->input->post(), null, 0);
		} else {
			$this->db->trans_commit();
			$result = true;
			write_log('Request Payment', 'Create', 'Save request payment success', $this->input->post(), null, 1);
		}
		$param = array(
			'save' => $result
		);
		echo json_encode($param);
	}

	// Di controller list_approve(), tambahkan query untuk ambil data invoice PO
	// yang sudah ada di request_payment dengan tipe invoice_*

	public function list_approve()
	{
		// Query existing (tidak diubah)
		$data = $this->Request_payment_model->GetListDataApproval("a.status IN ('open', 'approve')");

		// Tambahan: mapping no_invoice untuk tipe invoice PO baru
		$list_no_invoice = [];

		// Existing — dari tr_invoice_po
		$this->db->select('id, invoice_no');
		$this->db->from('tr_invoice_po');
		$get_invoice_no = $this->db->get()->result();
		foreach ($get_invoice_no as $item) {
			$list_no_invoice[$item->id] = $item->invoice_no;
		}

		// Tambahan — dari tr_receive_invoice_dp
		$get_dp = $this->db->select('id, nomor_invoice, no_surat')->get('tr_receive_invoice_dp')->result();
		foreach ($get_dp as $item) {
			$list_no_invoice[$item->id] = $item->nomor_invoice . ' (' . $item->no_surat . ')';
		}

		// Tambahan — dari tr_receive_invoice_imp_lok
		$get_il = $this->db->select('id, nomor_invoice, no_surat, tipe')->get('tr_receive_invoice_imp_lok')->result();
		foreach ($get_il as $item) {
			$list_no_invoice[$item->id] = $item->nomor_invoice . ' (' . $item->no_surat . ' - ' . ucfirst((string) $item->tipe) . ')';
		}

		$this->template->set('data', $data);
		$this->template->set('list_no_invoice', $list_no_invoice);
		$this->template->title('Request Payment Approval');
		$this->template->render('list_approve');
	}

	public function list_approve_checker()
	{
		$this->auth->restrict('Approval_Request_Payment_Checker.View');
		$data = $this->Request_payment_model->GetListDataApproval("a.status = 'approve checker' AND a.app_checker IS NULL");

		$data_kasbon = $this->Request_payment_model->GetListDataApproval("a.status = 'approve checker' AND a.app_checker IS NULL AND a.tipe = 'kasbon'");
		$data_expense = $this->Request_payment_model->GetListDataApproval("a.status = 'approve checker' AND a.app_checker IS NULL AND a.tipe = 'expense'");

		$list_no_invoice = [];
		$this->db->select('id, invoice_no');
		$this->db->from('tr_invoice_po');
		$get_invoice_no = $this->db->get()->result();
		foreach ($get_invoice_no as $item_no_invoice) {
			$list_no_invoice[$item_no_invoice->id] = $item_no_invoice->invoice_no;
		}

		$this->template->set('tingkat_approval', 1);
		$this->template->set('data', $data);
		$this->template->set('data_kasbon', $data_kasbon);
		$this->template->set('data_expense', $data_expense);
		$this->template->set('list_no_invoice', $list_no_invoice);
		$this->template->title('Request Payment Approval Checker');
		$this->template->render('list_approve_checker');
	}

	public function list_approve_management()
	{
		$this->auth->restrict('Approval_Request_Payment_Management.View');
		$data = $this->Request_payment_model->GetListDataApproval("a.status IN ('approve checker') AND a.app_management IS NULL AND a.app_checker IS NOT NULL");

		$list_no_invoice = [];
		$this->db->select('id, invoice_no');
		$this->db->from('tr_invoice_po');
		$get_invoice_no = $this->db->get()->result();
		foreach ($get_invoice_no as $item_no_invoice) {
			$list_no_invoice[$item_no_invoice->id] = $item_no_invoice->invoice_no;
		}

		$this->template->set('tingkat_approval', 2);
		$this->template->set('data', $data);
		$this->template->set('list_no_invoice', $list_no_invoice);
		$this->template->title('Request Payment Approval Management');
		$this->template->render('list_approve_management');
	}

	/* 
	##########
	# Updated by Hikmat A.R 15-08-2022
	##########
	*/

	public function approval_payment($type = null, $id = null)
	{
		$type 		= $_GET['type'];
		$id_exp 	= $_GET['id'];

		$get_id = $this->db->get_where('request_payment', ['id' => $id_exp])->row();

		$id = $get_id->ids;

		$this->template->title('Approval Payment');

		/* Expense */
		if (isset($type) && $type == 'expense') {
			$data 			= $this->db->get_where('tr_expense', ['id' => $id])->row();
			$data_detail	= $this->db->get_where('tr_expense_detail', ['no_doc' => $data->no_doc, 'req_payment' => 1])->result();
		}

		/* Kasbon */
		$kasbon_pr = 0;
		$data_detail_pr_kasbon = '';
		if (isset($type) && $type == 'kasbon') {
			$data 			= $this->db->get_where('tr_kasbon', ['id' => $id])->row();
			$data_detail	= $this->db->get_where('tr_kasbon', ['id' => $id])->result();
			if (!empty($data->id_pr)) {
				$kasbon_pr = 1;
				$data_detail_pr_kasbon = $this->db->get_where('tr_pr_detail_kasbon', ['id_kasbon' => $data->no_doc])->result();
			}
		}

		/* Transportasi */
		if (isset($type) && $type == 'transportasi') {
			$data 			= $this->db->get_where('tr_transport_req', ['id' => $id])->row();
			$data_detail	= $this->db->get_where('tr_transport', ['no_req' => $data->no_doc])->result();
		}

		/* NON PO */
		if (isset($type) && $type == 'nonpo') {
			$data 			= $this->db->get_where('tr_non_po_header', ['id' => $id])->row();
			$data_detail	= $this->db->get_where('tr_non_po_detail', ['no_doc' => $data->no_doc])->result();
		}

		/* Periodik/Rutin */
		if (isset($type) && $type == 'periodik') {
			$data 			= $this->db->get_where('tr_pengajuan_rutin_detail', ['id' => $id])->row();
			$data_detail	= $this->db->get_where('tr_pengajuan_rutin_detail', ['id' => $id])->result();
		}

		// Direct Payment & Cash
		if (isset($type) && ($type == 'direct_payment' || $type == 'Cash')) {
			$data 			= $this->db->get_where('tr_pr_non_po', ['no_non_po' => $get_id->no_doc])->row();
			if (!$data && $id) {
				$data 		= $this->db->get_where('tr_pr_non_po', ['id' => $id])->row();
			}
			$data_detail	= $data ? [$data] : [];
		}

		// Invoice PO (DP, Import, Local)
		if (in_array($type, ['invoice_dp', 'invoice_import', 'invoice_local'])) {
			$data 			= $this->db->get_where('tr_receive_invoice', ['id' => $id])->row();
			$data_detail	= [$data];
		}

		// Document Import (ROS Payment: BM, LS, Insurance, Other Cost)
		if (in_array($type, ['ros_bm', 'ros_ls', 'ros_insurance', 'ros_other_cost'])) {
			$data 			= $this->db->get_where('tr_ros_payment', ['id' => $id])->row();
			$data_detail	= [$data];
		}

		// Refill Petty Cash
		if (isset($type) && $type == 'refill_pettycash') {
			$data = !empty($id)
				? $this->db->get_where('tr_pelaporan_petty_cash', ['id' => $id])->row()
				: $this->db->get_where('tr_pelaporan_petty_cash', ['no_pelaporan' => $get_id->no_doc])->row();
			$data_detail = [];
			if ($data) {
				$data_detail = $this->db->select('pd.id, pd.pelaporan_id, pd.pencatatan_id, pc.no_pencatatan, pc.tanggal, pc.keterangan, pc.grand_total')
					->from('tr_pelaporan_petty_cash_detail pd')
					->join('tr_expense_petty_cash pc', 'pc.id = pd.pencatatan_id', 'left')
					->where('pd.pelaporan_id', $data->id)
					->get()
					->result();
			}
		}

		$get_req_payment = $this->db->get_where('request_payment', ['id' => $id_exp])->row_array();

		$bmComponents = [];
		if ($type === 'ros_bm' && $data && (string) ($get_req_payment['ids'] ?? '') === (string) $data->id
			&& ($get_req_payment['tipe'] ?? '') === 'ros_bm') {
			$this->load->helper('ros_bm');
			$bmComponents = ros_bm_components_by_payment($this->db, [$data->id]);
		}
		$this->template->set([
			'type'		 => $type,
			'header'	 => $data,
			'details' 	=> $data_detail,
			'kasbon_pr' => $kasbon_pr,
			'data_detail_pr_kasbon' => $data_detail_pr_kasbon,
			'data_req_payment' => $get_req_payment,
			'bm_components' => $bmComponents,
		]);
		$this->template->render('detail_approve');
	}

	public function approval_payment_checker($type = null, $id = null)
	{
		$type 		= $_GET['type'];
		$id_exp 	= $_GET['id'];

		$get_id = $this->db->get_where('request_payment', ['id' => $id_exp])->row();

		$id = $get_id->ids;

		$this->template->title('Approval Payment');

		/* Expense */
		if (isset($type) && $type == 'expense') {
			$data 			= $this->db->get_where('tr_expense', ['id' => $id])->row();
			$data_detail	= $this->db->get_where('tr_expense_detail', ['no_doc' => $data->no_doc, 'id_kasbon' => null])->result();
		}

		/* Kasbon */
		$kasbon_pr = 0;
		$data_detail_pr_kasbon = '';
		if (isset($type) && $type == 'kasbon') {
			$data 			= $this->db->get_where('tr_kasbon', ['id' => $id])->row();
			$data_detail	= $this->db->get_where('tr_kasbon', ['id' => $id])->result();
			if (!empty($data->id_pr)) {
				$kasbon_pr = 1;
				$data_detail_pr_kasbon = $this->db->get_where('tr_pr_detail_kasbon', ['id_kasbon' => $data->no_doc])->result();
			}
		}

		/* Transportasi */
		if (isset($type) && $type == 'transportasi') {
			$data 			= $this->db->get_where('tr_transport_req', ['id' => $id])->row();
			$data_detail	= $this->db->get_where('tr_transport', ['no_req' => $data->no_doc])->result();
		}

		/* NON PO */
		if (isset($type) && $type == 'nonpo') {
			$data 			= $this->db->get_where('tr_non_po_header', ['id' => $id])->row();
			$data_detail	= $this->db->get_where('tr_non_po_detail', ['no_doc' => $data->no_doc])->result();
		}

		/* Periodik/Rutin */
		if (isset($type) && $type == 'periodik') {
			$data 			= $this->db->get_where('tr_pengajuan_rutin_detail', ['id' => $id])->row();
			$data_detail	= $this->db->get_where('tr_pengajuan_rutin_detail', ['id' => $id])->result();
		}

		// Direct Payment & Cash
		if (isset($type) && ($type == 'direct_payment' || $type == 'Cash')) {
			$data 			= $this->db->get_where('tr_pr_non_po', ['no_non_po' => $get_id->no_doc])->row();
			if (!$data && $id) {
				$data 		= $this->db->get_where('tr_pr_non_po', ['id' => $id])->row();
			}
			$data_detail	= $data ? [$data] : [];
		}

		// Invoice PO (DP, Import, Local)
		if (in_array($type, ['invoice_dp', 'invoice_import', 'invoice_local'])) {
			$data 			= $this->db->get_where('tr_receive_invoice', ['id' => $id])->row();
			$data_detail	= [$data];
		}

		// Document Import (ROS Payment: BM, LS, Insurance, Other Cost)
		if (in_array($type, ['ros_bm', 'ros_ls', 'ros_insurance', 'ros_other_cost'])) {
			$data 			= $this->db->get_where('tr_ros_payment', ['id' => $id])->row();
			$data_detail	= [$data];
		}

		// Refill Petty Cash
		if (isset($type) && $type == 'refill_pettycash') {
			$data = !empty($id)
				? $this->db->get_where('tr_pelaporan_petty_cash', ['id' => $id])->row()
				: $this->db->get_where('tr_pelaporan_petty_cash', ['no_pelaporan' => $get_id->no_doc])->row();
			$data_detail = [];
			if ($data) {
				$data_detail = $this->db->select('pd.id, pd.pelaporan_id, pd.pencatatan_id, pc.no_pencatatan, pc.tanggal, pc.keterangan, pc.grand_total')
					->from('tr_pelaporan_petty_cash_detail pd')
					->join('tr_expense_petty_cash pc', 'pc.id = pd.pencatatan_id', 'left')
					->where('pd.pelaporan_id', $data->id)
					->get()
					->result();
			}
		}

		$get_req_payment = $this->db->get_where('request_payment', ['id' => $id_exp])->row_array();

		$bmComponents = [];
		if ($type === 'ros_bm' && $data && (string) ($get_req_payment['ids'] ?? '') === (string) $data->id
			&& ($get_req_payment['tipe'] ?? '') === 'ros_bm') {
			$this->load->helper('ros_bm');
			$bmComponents = ros_bm_components_by_payment($this->db, [$data->id]);
		}
		$this->template->set([
			'type'		 			=> $type,
			'header'	 			=> $data,
			'details' 				=> $data_detail,
			'kasbon_pr' 			=> $kasbon_pr,
			'data_detail_pr_kasbon' => $data_detail_pr_kasbon,
			'data_req_payment' 		=> $get_req_payment,
			'bm_components' => $bmComponents,
		]);
		$this->template->render('detail_approve_checker');
	}

	/* 
	Update by Hikmat A.R (16/08)
	*/
	private function _getIdPayment($date)
	{
		$count 		= 1;
		//		$m 			= date_format(date_create($date), 'm');
		$y 			= date_format(date_create($date), 'Y');

		$sql 		= "SELECT count(id) as max_id FROM payment_approve where YEAR(tgl_doc) = '$y'";
		$max_id 	= $this->db->query($sql)->row()->max_id;

		if ($max_id > 0) {
			$max_id = (int)$max_id;
			$count 	= $max_id + 1;
		}
		$new_id  	= 'PAY' . $y . str_pad((string) $count, 5, '0', STR_PAD_LEFT);
		return  $new_id;
	}


	private function _getIdDetail($payment_id)
	{
		$count 		= 1;
		$sql 		= "SELECT MAX(RIGHT(id,2)) as max_id FROM payment_approve_details where payment_id = '$payment_id'";
		$max_id 	= $this->db->query($sql)->row()->max_id;

		if ($max_id > 0) {
			$count 	= $max_id + 1;
		}

		// $new_id  	= 'PAY' . date('ym') . '-' . str_pad($count, 3, '0', STR_PAD_LEFT);
		return  $count;
	}

	public function save_approval_cons()
	{
		$id = $this->input->post('id');
		$no_doc_sendigs = $this->input->post('no_doc_sendigs');
		$id_expense = $this->input->post('id_expense');

		$get_request_payment = $this->db->get_where('request_payment', array('no_doc' => $no_doc_sendigs))->row();

		$get_user = $this->db->get_where('users', array('id_user' => $this->auth->user_id()))->row();

		if (!empty($get_request_payment)) {
			$get_kasbon = $this->db->get_where('tr_kasbon', array('no_doc' => $no_doc_sendigs))->row();

			$no_coa_bank = explode(' - ', (string) $get_request_payment->bank_name);
			$no_coa_bank = $no_coa_bank[0];

			$kode_bank = '';
			$get_kode_bank = $this->db->get_where('acc_master_coa', ['no_perkiraan' => $no_coa_bank])->row();
			if (!empty($get_kode_bank)) {
				$kode_bank = $get_kode_bank->kode_bank;
			}

			$Id = $this->Request_payment_model->generate_id_payment($kode_bank);

			$header = [
				'id' => $Id,
				'no_doc' => $no_doc_sendigs,
				'nama' => $get_user->nm_lengkap,
				'tgl_doc' => $get_kasbon->tgl_doc,
				'keperluan' => $get_kasbon->keperluan,
				'tipe' => 'kasbon',
				'jumlah' => $get_kasbon->jumlah_kasbon,
				'status' => '1',
				'tanggal' => date('Y-m-d'),
				'created_by' => $get_user->nm_lengkap,
				'created_on' => date('Y-m-d H:i:s'),
				'bank_id' => $get_kasbon->bank_id,
				'accnumber' => $get_kasbon->accnumber,
				'accname' => $get_kasbon->accname,
				'ids' => $get_kasbon->id,
				'currency' => $get_request_payment->currency,
				'bank_name' => $get_request_payment->bank_name,
				'link_doc' => $get_request_payment->link_doc
			];

			$id_detail = $this->Request_payment_model->generate_id_detail(1);

			$detail = [
				'id' => $id_detail,
				'payment_id' => $Id,
				'no_doc' => $no_doc_sendigs,
				'tgl_doc' => $get_kasbon->tgl_doc,
				'deskripsi' => $get_kasbon->keterangan,
				'qty' => 1,
				'harga' => $get_kasbon->jumlah_kasbon,
				'total' => $get_kasbon->jumlah_kasbon,
				'keterangan' => $get_kasbon->keterangan,
				'created_by' => $get_user->nm_lengkap,
				'created_on' => date('Y-m-d H:i:s')
			];
		} else {
			$get_request_payment = $this->db->get_where('request_payment', array('no_doc' => $id_expense))->row();

			$get_expense = $this->db->get_where('tr_expense', array('no_doc' => $id_expense))->row();

			$no_coa_bank = explode(' - ', (string) $get_request_payment->bank_name);
			$no_coa_bank = $no_coa_bank[0];

			$kode_bank = '';
			$get_kode_bank = $this->db->get_where('acc_master_coa', ['no_perkiraan' => $no_coa_bank])->row();
			if (!empty($get_kode_bank)) {
				$kode_bank = $get_kode_bank->kode_bank;
			}

			$Id = $this->Request_payment_model->generate_id_payment($kode_bank);

			$header = [
				'id' => $Id,
				'no_doc' => $id_expense,
				'nama' => $get_user->nm_lengkap,
				'tgl_doc' => $get_expense->tgl_doc,
				'keperluan' => $get_expense->informasi,
				'tipe' => 'expense',
				'jumlah' => $get_expense->jumlah,
				'status' => '1',
				'tanggal' => date('Y-m-d'),
				'created_by' => $get_user->nm_lengkap,
				'created_on' => date('Y-m-d H:i:s'),
				'bank_id' => $get_expense->bank_id,
				'accnumber' => $get_expense->accnumber,
				'accname' => $get_expense->accname,
				'ids' => $get_expense->id,
				'currency' => $get_request_payment->currency,
				'bank_name' => $get_request_payment->bank_name,
				'link_doc' => $get_request_payment->link_doc
			];

			$id_detail = $this->Request_payment_model->generate_id_detail(1);

			$detail = [
				'id' => $id_detail,
				'payment_id' => $Id,
				'no_doc' => $id_expense,
				'tgl_doc' => $get_expense->tgl_doc,
				'deskripsi' => $get_expense->informasi,
				'qty' => 1,
				'harga' => $get_expense->jumlah,
				'total' => $get_expense->jumlah,
				'keterangan' => $get_expense->informasi,
				'created_by' => $get_user->nm_lengkap,
				'created_on' => date('Y-m-d H:i:s')
			];
		}

		$this->db->trans_begin();

		$insert_payment = $this->db->insert('payment_approve', $header);
		if (!$insert_payment) {
			$this->db->trans_rollback();

			print_r($this->db->last_query());
			exit;
		}

		$insert_payment_detail = $this->db->insert('payment_approve_details', $detail);
		if (!$insert_payment_detail) {
			$this->db->trans_rollback();

			print_r($this->db->last_query());
			exit;
		}

		if ($get_request_payment->tipe == 'kasbon') {
			$arr_update_kasbon = [
				'status' => 3
			];

			$update_kasbon = $this->db->update('tr_kasbon', $arr_update_kasbon, array('no_doc' => $no_doc_sendigs));
		} else {
			$arr_update_expense = [
				'status' => 3
			];

			$update_expense = $this->db->update('tr_expense', $arr_update_expense, array('no_doc' => $id_expense));
		}

		$update_request_payment = $this->db->update('request_payment', ['status' => 2], ['no_doc' => $no_doc_sendigs]);
		$update_request_payment = $this->db->update('request_payment', ['status' => 2], ['no_doc' => $id_expense]);

		if ($this->db->trans_status() === false) {
			$this->db->trans_rollback();

			$valid = 0;
			$msg = 'Please, try again later !';
		} else {
			$this->db->trans_commit();

			$valid = 1;
			$msg = 'Data has been approved !';
		}

		$hasil = [
			'status' => $valid,
			'msg' => $msg
		];

		echo json_encode($hasil);
	}

	// Called after trans_begin. Never resolve a DP by PO alone (a PO may have several terms).
	private function validate_dp_step($id, $stage, $post = [])
	{
		try {
			$this->load->helper('dp_invoice');
			$row = $this->db->query("SELECT * FROM request_payment WHERE id = ? AND tipe = 'invoice_dp' FOR UPDATE", [$id])->row_array();
			$expected = $stage === 'submit' ? 'open' : 'approve checker';
			if (!$row || $row['status'] !== $expected || !empty($row['app_management'])
				|| ($stage === 'management') !== !empty($row['app_checker'])) {
				throw new DomainException('This payment request has changed. Reload the list.');
			}
			if ($stage !== 'submit') {
				$items = array_values($post['item'] ?? []);
				if (($post['no_doc'] ?? '') !== $row['no_doc'] || (string) ($post['id'] ?? '') !== (string) $row['ids']
					|| count($items) !== 1 || (string) ($items[0]['id'] ?? '') !== (string) $row['ids']) {
					throw new DomainException('The selected invoice does not match this payment request.');
				}
			}
			$invoice = dp_lock_invoice($this->db, $row['ids'], $row['no_doc']);
			$invoiceStatus = $stage === 'management' ? 'approve checker' : 'request payment';
			if ($invoice['status'] !== $invoiceStatus || (string) $invoice['po_status'] !== '2'
				|| $invoice['currency'] !== $row['currency']
				|| abs((float) $row['jumlah'] - $invoice['nilai_invoice'] - $invoice['nilai_ppn']) > 0.0001
				|| $this->db->query("SELECT id FROM request_payment WHERE tipe = 'invoice_dp' AND ids = ? AND id <> ? AND status <> 'reject' FOR UPDATE",
					[$row['ids'], $id])->num_rows()) {
				throw new DomainException('Check the PO, invoice, amount and other payment requests before continuing.');
			}
			return $row;
		} catch (Throwable $e) {
			$this->db->trans_rollback();
			$msg = $e instanceof DomainException ? $e->getMessage() : 'Could not validate the DP request.';
			echo json_encode(['save' => false, 'status' => 0, 'msg' => $msg, 'pesan' => $msg]);
			return false;
		}
	}

	public function save_approval()
	{
		if (!has_permission('Approval_Request_Payment_Management.Manage') && !has_permission($this->managePermission)) {
			$this->auth->restrict('Approval_Request_Payment_Management.Manage');
		}
		$Data		= $this->input->post();
		$header     = null;
		if (!empty($Data['req_payment_id'])) {
			$header = $this->db->get_where('request_payment', ['id' => $Data['req_payment_id']])->row_array();
		}
		if (empty($header)) {
			$header = $this->db->get_where('request_payment', ['no_doc' => $Data['no_doc'], 'tipe' => $Data['tipe'], 'ids' => $Data['id']])->row_array();
		}
		if (empty($header) && ($Data['tipe'] == 'direct_payment' || $Data['tipe'] == 'Cash' || $Data['tipe'] == 'refill_pettycash')) {
			$header = $this->db->get_where('request_payment', ['no_doc' => $Data['no_doc'], 'tipe' => $Data['tipe']])->row_array();
		}
		if (empty($header) && in_array($Data['tipe'], ['invoice_dp', 'invoice_import', 'invoice_local'])) {
			$header = $this->db->get_where('request_payment', ['ids' => $Data['id'], 'tipe' => $Data['tipe']])->row_array();
			if (empty($header)) {
				$header = $this->db->get_where('request_payment', ['no_doc' => $Data['no_doc'], 'tipe' => $Data['tipe']])->row_array();
			}
		}
		// Document Import (ROS Payment) — cari by ids karena 1 no_po bisa punya beberapa baris ros_*
		if (empty($header) && in_array($Data['tipe'], ['ros_bm', 'ros_ls', 'ros_insurance', 'ros_other_cost'])) {
			$header = $this->db->get_where('request_payment', ['ids' => $Data['id'], 'tipe' => $Data['tipe']])->row_array();
		}

		if (empty($header)) {
			// Cegah insert kosong jika request_payment tidak ditemukan
			echo json_encode([
				'status' => 0,
				'pesan' => 'Request Payment data not found for no_doc: ' . $Data['no_doc'] . ' tipe: ' . $Data['tipe']
			]);
			exit;
		}

		if (($header['tipe'] === 'invoice_dp' || $Data['tipe'] === 'invoice_dp') && $header['tipe'] !== $Data['tipe']) {
			echo json_encode(['save' => false, 'pesan' => 'The request type has changed. Reload the list.']);
			return;
		}

		$no_coa_bank = explode(' - ', $header['bank_name'] ?? '');
		$no_coa_bank = $no_coa_bank[0] ?? '';

		$kode_bank = '';
		if (in_array($Data['tipe'], ['invoice_dp', 'invoice_import', 'invoice_local', 'ros_bm', 'ros_ls', 'ros_insurance', 'ros_other_cost'])) {
			// Untuk invoice PO & Document Import (ROS), skip COA lookup — gunakan kode_bank kosong
			$kode_bank = '';
		} else {
			$get_kode_bank = $this->db->get_where('acc_master_coa', ['no_perkiraan' => $no_coa_bank])->row();
			if (!empty($get_kode_bank)) {
				$kode_bank = $get_kode_bank->kode_bank;
			}
		}

		$Id = $this->Request_payment_model->generate_id_payment($kode_bank);

		// $detail = 
		$ArrDetail 			= [];
		// $idDetail 			= $this->_getIdDetail($Id);

		// print_r($this->Request_payment_model->generate_id_detail());
		// exit;

		$n = 0;
		foreach ($Data['item'] as $detail) {
			$n++;
			// $idDetail++;
			$id_detail = $this->Request_payment_model->generate_id_detail($n);

			if ($Data['tipe'] == 'expense') {
				$dtl 				= $this->db->get_where('tr_expense_detail', ['id' => $detail['id']])->row();
				$expense			= $this->db->get_where('tr_expense', ['id' => $Data['id']])->row();

				if ($expense->id_kasbon != null) {
					$harga = $expense->kurang_bayar;
					$total = $expense->kurang_bayar;
				} else {
					$harga = $dtl->harga;
					$total = $dtl->total_harga;
					if ($dtl->kasbon > 0) {
						$harga = ($dtl->kasbon * -1);
						$total = ($dtl->kasbon * -1);
					}
				}

				$ArrDetail[] 		= [
					'id' 			=> $id_detail,
					'payment_id' 	=> $Id,
					'no_doc' 		=> $dtl->no_doc,
					'tgl_doc' 		=> $dtl->tanggal,
					'deskripsi' 	=> $dtl->deskripsi,
					'qty' 			=> $dtl->qty,
					'harga' 		=> $harga,
					'total' 		=> $total,
					'keterangan' 	=> $dtl->keterangan,
					'doc_file' 		=> $dtl->doc_file,
					'coa' 			=> $dtl->coa,
					'created_by' 	=> $this->auth->user_name(),
					'created_on' 	=> date("Y-m-d h:i:s"),
				];

				$updateDetail[] = [
					'id' 			=> $dtl->id,
					'status' 		=> '2',
					'modified_by' 	=> $this->auth->user_name(),
					'modified_on' 	=> date("Y-m-d h:i:s"),
				];

				$updateExpense[] = [
					'id' 			=> $expense->id,
					'status' 		=> '3',
					'modified_by' 	=> $this->auth->user_name(),
					'modified_on' 	=> date("Y-m-d h:i:s"),
				];

				if ($expense->id_kasbon != null) {
					$Harga[]			= $expense->kurang_bayar;
				} else {
					if ($dtl->id_kasbon == '') {
						$Harga[] 		= ($dtl->harga * $dtl->qty);
					} else {
						$Harga[] 		= ($dtl->kasbon * -1);
					}
				}
			}

			if ($Data['tipe'] == 'kasbon') {
				$dtl 				= $this->db->get_where('tr_kasbon', ['id' => $detail['id']])->row();

				if ($dtl->kurang_bayar != null) {
					$nilai = $dtl->kurang_bayar;
				} else {
					$nilai = $dtl->jumlah_kasbon;
				}

				$ArrDetail[] 		= [
					'id' 			=> $id_detail,
					'payment_id' 	=> $Id,
					'no_doc' 		=> $dtl->no_doc,
					'tgl_doc' 		=> $dtl->tgl_doc,
					'deskripsi' 	=> $dtl->keperluan,
					'qty' 			=> '1',
					'harga' 		=> $nilai,
					'total' 		=> $nilai,
					'keterangan' 	=> $dtl->keperluan,
					'doc_file' 		=> $dtl->doc_file,
					'coa' 			=> $dtl->coa,
					'created_by' 	=> $this->auth->user_name(),
					'created_on' 	=> date("Y-m-d h:i:s"),
				];
				$updateDetail[] = [
					'id' 			=> $dtl->id,
					'status' 		=> '3',
					'modified_by' 	=> $this->auth->user_name(),
					'modified_on' 	=> date("Y-m-d h:i:s"),
				];
				$Harga[] 		= $nilai;
			}

			if ($Data['tipe'] == 'transportasi') {
				$dtl 				= $this->db->get_where('tr_transport', ['id' => $detail['id']])->row();
				$ArrDetail[] 		= [
					'id' 			=> $id_detail,
					'payment_id' 	=> $Id,
					'no_doc' 		=> $dtl->no_req,
					'tgl_doc' 		=> $dtl->tgl_doc,
					'deskripsi' 	=> $dtl->keperluan,
					'qty' 			=> '1',
					'harga' 		=> $dtl->jumlah_kasbon,
					'total' 		=> $dtl->jumlah_kasbon,
					'keterangan' 	=> $dtl->keperluan,
					'doc_file' 		=> $dtl->doc_file,
					'coa' 			=> null,
					'created_by' 	=> $this->auth->user_name(),
					'created_on' 	=> date("Y-m-d h:i:s"),
				];
				$updateDetail[] = [
					'id' 			=> $dtl->id,
					'status' 		=> '2',
					'modified_by' 	=> $this->auth->user_name(),
					'modified_on' 	=> date("Y-m-d h:i:s"),
				];
				$Harga[] 		= $dtl->jumlah_kasbon;
			}

			if ($Data['tipe'] == 'nonpo') {
				$dtl 				= $this->db->get_where('tr_non_po_detail', ['id' => $detail['id']])->row();

				$ArrDetail[] 		= [
					'id' 			=> $id_detail,
					'payment_id' 	=> $Id,
					'no_doc' 		=> $dtl->no_doc,
					'tgl_doc' 		=> $dtl->tgl_pr,
					'deskripsi' 	=> $dtl->deskripsi,
					'qty' 			=> '1',
					'harga' 		=> $dtl->nilai_satuan_request,
					'total' 		=> $dtl->total_request,
					'keterangan' 	=> $dtl->keterangan,
					// 'doc_file' 		=> $dtl->doc_file,
					'coa' 			=> null,
					'created_by' 	=> $this->auth->user_name(),
					'created_on' 	=> date("Y-m-d h:i:s"),
				];

				$updateDetail[] = [
					'id' 			=> $dtl->id,
					'status' 		=> '1',
					'modified_by' 	=> $this->auth->user_name(),
					'modified_on' 	=> date("Y-m-d h:i:s"),
				];
				$Harga[] 		= $dtl->total_request;
			}

			if ($Data['tipe'] == 'periodik') {
				$dtl 				= $this->db->get_where('tr_pengajuan_rutin_detail', ['id' => $detail['id']])->row();

				$ArrDetail[] 		= [
					'id' 			=> $id_detail,
					'payment_id' 	=> $Id,
					'no_doc' 		=> $dtl->no_doc,
					'tgl_doc' 		=> $dtl->tanggal,
					'deskripsi' 	=> $dtl->keterangan,
					'qty' 			=> '1',
					'harga' 		=> $dtl->nilai,
					'total' 		=> $dtl->nilai,
					'keterangan' 	=> $dtl->keterangan,
					'doc_file' 		=> $dtl->doc_file,
					'coa' 			=> $dtl->coa,
					'created_by' 	=> $this->auth->user_name(),
					'created_on' 	=> date("Y-m-d h:i:s"),
				];

				$updateDetail[] = [
					'id' 			=> $dtl->id,
					'status' 		=> '1',
					'modified_by' 	=> $this->auth->user_name(),
					'modified_on' 	=> date("Y-m-d h:i:s"),
				];
				$Harga[] 		= $dtl->nilai;
			}

			if ($Data['tipe'] == 'direct_payment' || $Data['tipe'] == 'Cash') {
				$dtl = $this->db->get_where('tr_pr_non_po', ['id' => $detail['id']])->row();
				if (!$dtl) {
					$dtl = $this->db->get_where('tr_pr_non_po', ['no_non_po' => $Data['no_doc']])->row();
				}
				$data_request_payment = $this->db->get_where('request_payment', ['no_doc' => $Data['no_doc']])->row();

				$nilai = !empty($dtl->total_pr) ? $dtl->total_pr : (!empty($dtl->grand_total) ? $dtl->grand_total : ($data_request_payment->jumlah ?? 0));
				$deskripsi = !empty($dtl->deskripsi) ? $dtl->deskripsi : ($data_request_payment->keperluan ?? 'PR Cash ' . ($dtl->no_pr ?? ''));
				$tgl_doc = !empty($dtl->tgl_doc) ? $dtl->tgl_doc : (!empty($dtl->created_date) ? date('Y-m-d', strtotime((string) $dtl->created_date)) : ($data_request_payment->tgl_doc ?? date('Y-m-d')));

				$ArrDetail[] 		= [
					'id' 			=> $id_detail,
					'payment_id' 	=> $Id,
					'no_doc' 		=> $dtl ? $dtl->no_non_po : $Data['no_doc'],
					'tgl_doc' 		=> $tgl_doc,
					'deskripsi' 	=> $deskripsi,
					'qty' 			=> '1',
					'harga' 		=> $nilai,
					'total' 		=> $nilai,
					'keterangan' 	=> $deskripsi,
					'doc_file' 		=> $data_request_payment->link_doc ?? '',
					'coa' 			=> '',
					'created_by' 	=> $this->auth->user_name(),
					'created_on' 	=> date("Y-m-d h:i:s"),
				];
				if ($dtl) {
					$updateDetail[] = [
						'id' 			=> $dtl->id,
						'sts' 		=> '3'
					];
				}
				$Harga[] 		= $nilai;
			}

			if (in_array($Data['tipe'], ['invoice_dp', 'invoice_import', 'invoice_local'])) {
				$dtl = $this->db->get_where('tr_receive_invoice', ['id' => $detail['id']])->row();
				$nilai = (float)($dtl->nilai_invoice ?? 0) + (float)($dtl->nilai_ppn ?? 0);

				$tipe_label = str_replace(['invoice_dp', 'invoice_import', 'invoice_local'], ['Invoice DP', 'Invoice Import', 'Invoice Local'], $Data['tipe'] ?? '');

				$ArrDetail[] = [
					'id' 			=> $id_detail,
					'payment_id' 	=> $Id,
					'no_doc' 		=> $dtl->no_po,
					'tgl_doc' 		=> $dtl->invoice_date,
					'deskripsi' 	=> $tipe_label . ' - ' . $dtl->no_po . ' - ' . $dtl->nomor_invoice,
					'qty' 			=> '1',
					'harga' 		=> $nilai,
					'total' 		=> $nilai,
					'keterangan' 	=> $tipe_label . ' - ' . ($dtl->nomor_invoice ?? ''),
					'doc_file' 		=> $dtl->file_invoice ?? '',
					'coa' 			=> '',
					'created_by' 	=> $this->auth->user_name(),
					'created_on' 	=> date("Y-m-d h:i:s"),
				];
				$updateDetail[] = [
					'id' 			=> $dtl->id,
					'status' 		=> 'approve management'
				];
				$Harga[] 		= $nilai;
			}

			// Document Import (ROS Payment: BM, LS, Insurance, Other Cost)
			if (in_array($Data['tipe'], ['ros_bm', 'ros_ls', 'ros_insurance', 'ros_other_cost'])) {
				$dtl   = $this->db->get_where('tr_ros_payment', ['id' => $detail['id']])->row();
				$nilai = (float)($dtl->nominal ?? 0);

				$tipe_label = str_replace(['ros_bm', 'ros_ls', 'ros_insurance', 'ros_other_cost'], ['BM', 'LS (Surveyor)', 'Insurance', 'Other Cost'], $Data['tipe'] ?? '');

				$ArrDetail[] = [
					'id' 			=> $id_detail,
					'payment_id' 	=> $Id,
					'no_doc' 		=> $header['no_doc'],
					'tgl_doc' 		=> $header['tgl_doc'],
					'deskripsi' 	=> $tipe_label . ' - ' . $header['no_doc'] . (!empty($dtl->keterangan) ? ' - ' . $dtl->keterangan : ''),
					'qty' 			=> '1',
					'harga' 		=> $nilai,
					'total' 		=> $nilai,
					'keterangan' 	=> $header['keperluan'] ?? $tipe_label,
					'doc_file' 		=> '',
					'coa' 			=> '',
					'created_by' 	=> $this->auth->user_name(),
					'created_on' 	=> date("Y-m-d h:i:s"),
				];
				$updateDetail[] = [
					'id' 			=> $dtl->id,
					'status' 		=> 'approve management'
				];
				$Harga[] 		= $nilai;
			}

			// Refill Petty Cash
			if ($Data['tipe'] == 'refill_pettycash') {
				$dtl_rpc = $this->db->select('pd.id, pc.no_pencatatan, pc.tanggal, pc.keterangan, pc.grand_total')
					->from('tr_pelaporan_petty_cash_detail pd')
					->join('tr_expense_petty_cash pc', 'pc.id = pd.pencatatan_id', 'left')
					->where('pd.id', $detail['id'])
					->get()
					->row();
				$nilai_rpc = $dtl_rpc ? (float) ($dtl_rpc->grand_total ?? 0) : 0;
				$ArrDetail[] = [
					'id'         => $id_detail,
					'payment_id' => $Id,
					'no_doc'     => $Data['no_doc'],
					'tgl_doc'    => $dtl_rpc->tanggal ?? date('Y-m-d'),
					'deskripsi'  => $dtl_rpc ? ($dtl_rpc->no_pencatatan . ' - ' . $dtl_rpc->keterangan) : ('Refill Petty Cash ' . $Data['no_doc']),
					'qty'        => '1',
					'harga'      => $nilai_rpc,
					'total'      => $nilai_rpc,
					'keterangan' => $dtl_rpc->keterangan ?? '',
					'doc_file'   => '',
					'coa'        => '',
					'created_by' => $this->auth->user_name(),
					'created_on' => date('Y-m-d H:i:s'),
				];
				$Harga[] = $nilai_rpc;
			}
		}


		$this->db->trans_begin();

		if ($Data['tipe'] === 'invoice_dp') {
			$header = $this->validate_dp_step($Data['req_payment_id'] ?? 0, 'management', $Data);
			if (!$header) return;
		}

		// Update request_payment menjadi approve management
		$update_req = [
			'app_management' => 1,
			'app_management_by' => $this->auth->user_name(),
			'app_management_date' => date('Y-m-d H:i:s'),
			'status' => 'approve management' // pastikan sesuai dengan list enum Anda
		];

		if (!empty($Data['req_payment_id'])) {
			$this->db->update('request_payment', $update_req, ['id' => $Data['req_payment_id']]);
		} elseif (in_array($Data['tipe'], ['direct_payment', 'Cash', 'refill_pettycash'])) {
			$this->db->update('request_payment', $update_req, ['no_doc' => $Data['no_doc'], 'tipe' => $Data['tipe']]);
		} else {
			$this->db->update('request_payment', $update_req, ['no_doc' => $Data['no_doc'], 'tipe' => $Data['tipe'], 'ids' => $Data['id']]);
		}

		/* Update status di source table (expense, kasbon, dsb) */
		if ($ArrDetail) {

			if ($Data['tipe'] == 'expense') {
				$this->db->update_batch('tr_expense', $updateExpense, 'id');
				$this->db->update_batch('tr_expense_detail', $updateDetail, 'id');
			}

			if ($Data['tipe'] == 'kasbon') {
				$this->db->update_batch('tr_kasbon', $updateDetail, 'id');
			}

			if ($Data['tipe'] == 'transportasi') {
				$this->db->update_batch('tr_transport', $updateDetail, 'id');
				$this->db->update('tr_transport_req', ['status' => 2], ['id' => $Data['id']]);
			}

			if ($Data['tipe'] == 'nonpo') {
				$this->db->update_batch('tr_non_po_detail', $updateDetail, 'id');
			}

			if ($Data['tipe'] == 'periodik') {
				$this->db->update_batch('tr_pengajuan_rutin_detail', $updateDetail, 'id');
			}

			if ($Data['tipe'] == 'direct_payment' || $Data['tipe'] == 'Cash') {
				if (!empty($updateDetail)) {
					$this->db->update_batch('tr_pr_non_po', $updateDetail, 'id');
				}
			}

			if (in_array($Data['tipe'], ['invoice_dp', 'invoice_import', 'invoice_local'])) {
				$this->db->update('tr_receive_invoice', ['status' => 'approve management'], ['id' => $Data['id']]);
			}

			// Document Import (ROS Payment)
			if (in_array($Data['tipe'], ['ros_bm', 'ros_ls', 'ros_insurance', 'ros_other_cost'])) {
				$this->db->update('tr_ros_payment', [
					'status'      => 'approve management',
					'modified_by' => $this->auth->user_id(),
					'modified_on' => date('Y-m-d H:i:s'),
				], ['id' => $Data['id']]);
			}
		}

		if ($this->db->trans_status() === FALSE) {
			$this->db->trans_rollback();
			$result = false;
			write_log('Request Payment', 'Edit', 'Approve management failed: ' . (($header['no_surat'] ?? '') ?: ($Data['no_doc'] ?? '')), ['no_doc' => $Data['no_doc'] ?? '', 'tipe' => $Data['tipe'] ?? ''], null, 0);
		} else {
			$this->db->trans_commit();
			$result = true;
			write_log('Request Payment', 'Edit', 'Approve management success: ' . (($header['no_surat'] ?? '') ?: ($Data['no_doc'] ?? '')), ['old' => $header, 'new' => array_merge($header, $update_req)], null, 1);
		}
		$param = array(
			'save' => $result
		);

		echo json_encode($param);
	}

	public function save_approval_checker()
	{
		if (!has_permission('Approval_Request_Payment_Checker.Manage') && !has_permission($this->managePermission)) {
			$this->auth->restrict('Approval_Request_Payment_Checker.Manage');
		}
		$post = $this->input->post();

		$this->db->trans_begin();

		if ($post['tipe'] === 'invoice_dp') {
			$before = $this->validate_dp_step($post['req_payment_id'] ?? 0, 'checker', $post);
			if (!$before) return;
		}
		// Update 1x saja berdasarkan req_payment_id
		if (!empty($post['req_payment_id'])) {
			if ($post['tipe'] !== 'invoice_dp' && $this->db->get_where('request_payment', [
				'id' => $post['req_payment_id'], 'tipe' => 'invoice_dp'
			])->num_rows()) {
				$this->db->trans_rollback();
				echo json_encode(['save' => false, 'pesan' => 'The request type has changed. Reload the list.']);
				return;
			}
			$this->db->update('request_payment', [
				'app_checker' => 1,
				'status' => 'approve checker',
				'app_checker_by' => $this->auth->user_id(),
				'app_checker_date' => date('Y-m-d H:i:s')
			], [
				'id' => $post['req_payment_id']
			]);
		} else {
			// Fallback
			$this->db->group_start()
				->where('app_checker', null)
				->or_where('app_checker', '')
				->group_end()->where('tipe !=', 'invoice_dp');
			$this->db->update('request_payment', [
				'app_checker' => 1,
				'app_checker_by' => $this->auth->user_id(),
				'app_checker_date' => date('Y-m-d H:i:s')
			], [
				'no_doc' => $post['no_doc']
			]);
		}

		foreach ($post['item'] as $item) :
			if (isset($item['id'])) {
				if ($post['tipe'] == "periodik") {
					$this->db->update('tr_pengajuan_rutin_detail', ['sts_reject' => 0, 'sts_reject_manage' => 0], ['no_doc' => $post['no_doc'], 'id' => $item['id']]);
				} else {
					if ($post['tipe'] == "transportasi") {
						$this->db->update('tr_transport_req', ['sts_reject' => 0, 'sts_reject_manage' => 0], ['no_doc' => $post['no_doc']]);
						$this->db->update('tr_transport', ['req_payment' => 1], ['id' => $item['id']]);
					}
					if ($post['tipe'] == "expense") {
						$this->db->update('tr_expense', ['sts_reject' => 0, 'sts_reject_manage' => 0], ['no_doc' => $post['no_doc']]);
						$this->db->update('tr_expense_detail', ['req_payment' => 1], ['id' => $item['id']]);
					}
					if ($post['tipe'] == "kasbon") {
						$this->db->update('tr_kasbon', ['sts_reject' => 0, 'sts_reject_manage' => 0], ['no_doc' => $post['no_doc']]);
					}
					if ($post['tipe'] == "Cash" || $post['tipe'] == "direct_payment") {
						$this->db->update('tr_pr_non_po', ['sts' => '2'], ['no_non_po' => $post['no_doc']]);
					}
					if (in_array($post['tipe'], ['invoice_dp', 'invoice_import', 'invoice_local'])) {
						$this->db->update('tr_receive_invoice', ['status' => 'approve checker'], ['id' => $item['id']]);
					}
					// Document Import (ROS Payment)
					if (in_array($post['tipe'], ['ros_bm', 'ros_ls', 'ros_insurance', 'ros_other_cost'])) {
						$this->db->update('tr_ros_payment', [
							'status'      => 'approve checker',
							'modified_by' => $this->auth->user_id(),
							'modified_on' => date('Y-m-d H:i:s'),
						], ['id' => $item['id']]);
					}
					if ($post['tipe'] == 'refill_pettycash') {
						$this->db->update('tr_pelaporan_petty_cash', [
							'alasan_reject' => null,
						], ['no_pelaporan' => $post['no_doc']]);
					}
				}
			}
		endforeach;

		if ($this->db->trans_status() === FALSE) {
			$this->db->trans_rollback();
			$result = false;
			write_log('Request Payment', 'Edit', 'Approve checker failed: ' . ($post['no_doc'] ?? ''), ['no_doc' => $post['no_doc'] ?? '', 'tipe' => $post['tipe'] ?? ''], null, 0);
		} else {
			$this->db->trans_commit();
			$result = true;
			write_log('Request Payment', 'Edit', 'Approve checker success: ' . ($before['no_surat'] ?? $post['no_doc'] ?? ''), isset($before)
				? ['old' => $before, 'new' => array_replace($before, ['app_checker' => 1])]
				: ['req_payment_id' => $post['req_payment_id'] ?? null, 'no_doc' => $post['no_doc'] ?? '', 'tipe' => $post['tipe'] ?? ''], null, 1);
		}
		$param = array(
			'save' => $result
		);

		echo json_encode($param);
	}

	public function list_payment()
	{
		$data_coa = $this->All_model->GetCoaCombo(5, 'a.no_perkiraan LIKE "%1101-02%" AND (a.kode_bank IS NOT NULL AND a.kode_bank <> "")');
		$results = $this->Request_payment_model->GetListDataPayment('status IS NOT NULL');
		$this->template->set('data_coa', $data_coa);
		$this->template->set('results', $results);
		$this->template->title('Payment');
		$this->template->render('list_payment');
	}

	public function save_payment()
	{
		$bank_coa		= $this->input->post("bank_coa");
		$keterangan		= $this->input->post("keterangan");
		$bank_nilai		= $this->input->post("bank_nilai");
		$bank_admin		= $this->input->post("bank_admin");
		$status			= $this->input->post("status");
		$no_doc			= $this->input->post("no_doc");
		$keperluan		= $this->input->post("keperluan");
		$tipe			= $this->input->post("tipe");
		$nama			= $this->input->post("nama");
		$ids			= $this->input->post("ids");
		$this->db->trans_begin();
		$jenis_jurnal = 'BUK030';
		$payment_date = date("Y-m-d");
		$det_Jurnaltes1 = array();
		$ix = 0;
		$upload_path_exp = './assets/expense/';
		if (!is_dir($upload_path_exp)) {
			mkdir($upload_path_exp, 0755, true);
		}
		$config['upload_path'] = $upload_path_exp;
		$config['allowed_types'] = '*';
		$config['remove_spaces'] = TRUE;
		$config['encrypt_name'] = TRUE;



		if (!empty($status)) {
			foreach ($status as $keys => $val) {
				if ($bank_nilai[$keys] <> 0) {
					$filenames = "";
					if (!empty($_FILES['doc_file_' . $val]['name'])) {
						$_FILES['file']['name'] = $_FILES['doc_file_' . $val]['name'];
						$_FILES['file']['type'] = $_FILES['doc_file_' . $val]['type'];
						$_FILES['file']['tmp_name'] = $_FILES['doc_file_' . $val]['tmp_name'];
						$_FILES['file']['error'] = $_FILES['doc_file_' . $val]['error'];
						$_FILES['file']['size'] = $_FILES['doc_file_' . $val]['size'];
						$this->load->library('upload', $config);
						$this->upload->initialize($config);
						if ($this->upload->do_upload('file')) {
							$uploadData = $this->upload->data();
							$filenames = $uploadData['file_name'];
						}
					}

					$ix++;
					$nomor_jurnal = $jenis_jurnal . date("ymd") . rand(1000, 9999) . $ix;
					$data =  array(
						'keterangan' => $keterangan[$keys],
						'bank_nilai' => $bank_nilai[$keys],
						'bank_admin' => $bank_admin[$keys],
						'bank_coa' => $bank_coa,
						'doc_file' => $filenames,
						'status' => 2,
						'pay_by' => $this->auth->user_name(),
						'pay_on' => date("Y-m-d h:i:s")
					);

					$this->All_model->dataUpdate('payment_approve', $data, array('id' => $val));

					if ($tipe[$keys] == 'transportasi') {
						$coa = '';
						$rec = $this->db->query("select * from acc_master_oto_jurnal_detail where kode_master_jurnal='" . $jenis_jurnal . "' and menu='" . $tipe[$keys] . "'")->row();
						if (!empty($rec)) {
							$coa = $rec->no_perkiraan;
						}
						$det_Jurnaltes1[] = array(
							'nomor' => $nomor_jurnal,
							'tanggal' => $payment_date,
							'tipe' => 'BUK',
							'no_perkiraan' => $coa,
							'keterangan' => $keterangan[$keys],
							'no_request' => $no_doc[$keys],
							'debet' => $bank_nilai[$keys],
							'kredit' => 0,
							'no_reff' =>  $no_doc[$keys],
							'jenis_jurnal' => $jenis_jurnal,
							'nocust' => $nama[$keys]
						);
						if ($bank_admin[$keys] > 0) {
							$coa = '';
							$rec = $this->db->query("select * from acc_master_oto_jurnal_detail where kode_master_jurnal='" . $jenis_jurnal . "' and menu='admin'")->row();
							if (!empty($rec)) {
								$coa = $rec->no_perkiraan;
							}
							$det_Jurnaltes1[] = array(
								'nomor' => $nomor_jurnal,
								'tanggal' => $payment_date,
								'tipe' => 'BUK',
								'no_perkiraan' => $rec->no_perkiraan,
								'keterangan' => $keterangan[$keys],
								'no_request' => $no_doc[$keys],
								'debet' =>  $bank_admin[$keys],
								'kredit' => 0,
								'no_reff' =>  $no_doc[$keys],
								'jenis_jurnal' => $jenis_jurnal,
								'nocust' => $nama[$keys]
							);
						}
					}
					if ($tipe[$keys] == 'kasbon') {
						$coa = '';
						$rec = $this->db->query("select * from acc_master_oto_jurnal_detail where kode_master_jurnal='" . $jenis_jurnal . "' and menu='" . $tipe[$keys] . "'")->row();
						if (!empty($rec)) {
							$coa = $rec->no_perkiraan;
						}
						$det_Jurnaltes1[] = array(
							'nomor' => $nomor_jurnal,
							'tanggal' => $payment_date,
							'tipe' => 'BUK',
							'no_perkiraan' => $coa,
							'keterangan' => $keterangan[$keys],
							'no_request' => $no_doc[$keys],
							'debet' => $bank_nilai[$keys],
							'kredit' => 0,
							'no_reff' =>  $no_doc[$keys],
							'jenis_jurnal' => $jenis_jurnal,
							'nocust' => $nama[$keys]
						);
						if ($bank_admin[$keys] > 0) {
							$rec = $this->db->query("select * from acc_master_oto_jurnal_detail where kode_master_jurnal='" . $jenis_jurnal . "' and menu='admin'")->row();
							$det_Jurnaltes1[] = array(
								'nomor' => $nomor_jurnal,
								'tanggal' => $payment_date,
								'tipe' => 'BUK',
								'no_perkiraan' => $rec->no_perkiraan,
								'keterangan' => $keterangan[$keys],
								'no_request' => $no_doc[$keys],
								'debet' =>  $bank_admin[$keys],
								'kredit' => 0,
								'no_reff' =>  $no_doc[$keys],
								'jenis_jurnal' => $jenis_jurnal,
								'nocust' => $nama[$keys]
							);
						}
					}

					if ($tipe[$keys] == 'expense') {
						$rec = $this->db->query("select * from tr_expense_detail where no_doc='" . $no_doc[$keys] . "' and status = '1'")->result();
						// $rec = $this->db->get_where('payment_approve_details', ['payment_id' => $val])->result();
						$this->db->update('tr_expense_detail', ['status' => '2'], ['no_doc' => $no_doc[$keys], 'status' => '1']);
						foreach ($rec as $record) {
							$coa = $record->coa;
							if ($record->id_kasbon != '') {
								$det_Jurnaltes1[] = array(
									'nomor' => $nomor_jurnal,
									'tanggal' => $payment_date,
									'tipe' => 'BUK',
									'no_perkiraan' => $record->coa,
									'keterangan' => $keterangan[$keys],
									'no_request' => $no_doc[$keys],
									'debet' => 0,
									'kredit' => $record->kasbon,
									'no_reff' =>  $no_doc[$keys],
									'jenis_jurnal' => $jenis_jurnal,
									'nocust' => $nama[$keys]
								);
							} else {
								$det_Jurnaltes1[] = array(
									'nomor' => $nomor_jurnal,
									'tanggal' => $payment_date,
									'tipe' => 'BUK',
									'no_perkiraan' => $record->coa,
									'keterangan' => $keterangan[$keys],
									'no_request' => $no_doc[$keys],
									'debet' => $record->expense,
									'kredit' => 0,
									'no_reff' =>  $no_doc[$keys],
									'jenis_jurnal' => $jenis_jurnal,
									'nocust' => $nama[$keys]
								);
							}
						}
						if ($bank_admin[$keys] > 0) {
							$coa = '';
							$rec = $this->db->query("select * from acc_master_oto_jurnal_detail where kode_master_jurnal='" . $jenis_jurnal . "' and menu='admin'")->row();
							if (!empty($rec)) {
								$coa = $rec->no_perkiraan;
							}
							$det_Jurnaltes1[] = array(
								'nomor' => $nomor_jurnal,
								'tanggal' => $payment_date,
								'tipe' => 'BUK',
								'no_perkiraan' => $coa,
								'keterangan' => $keterangan[$keys],
								'no_request' => $no_doc[$keys],
								'debet' =>  $bank_admin[$keys],
								'kredit' => 0,
								'no_reff' =>  $no_doc[$keys],
								'jenis_jurnal' => $jenis_jurnal,
								'nocust' => $nama[$keys]
							);
						}
					}

					if ($tipe[$keys] == 'nonpo') {
						$coa = '';
						$rec = $this->db->query("select * from acc_master_oto_jurnal_detail where kode_master_jurnal='" . $jenis_jurnal . "' and menu='" . $tipe[$keys] . "'")->row();
						if (!empty($rec)) {
							$coa = $rec->no_perkiraan;
						}
						$det_Jurnaltes1[] = array(
							'nomor' => $nomor_jurnal,
							'tanggal' => $payment_date,
							'tipe' => 'BUK',
							'no_perkiraan' => $coa,
							'keterangan' => $keterangan[$keys],
							'no_request' => $no_doc[$keys],
							'debet' => $bank_nilai[$keys],
							'kredit' => 0,
							'no_reff' =>  $no_doc[$keys],
							'jenis_jurnal' => $jenis_jurnal,
							'nocust' => $nama[$keys]
						);
						if ($bank_admin[$keys] > 0) {
							$coa = '';
							$rec = $this->db->query("select * from acc_master_oto_jurnal_detail where kode_master_jurnal='" . $jenis_jurnal . "' and menu='admin'")->row();
							if (!empty($rec)) {
								$coa = $rec->no_perkiraan;
							}
							$det_Jurnaltes1[] = array(
								'nomor' => $nomor_jurnal,
								'tanggal' => $payment_date,
								'tipe' => 'BUK',
								'no_perkiraan' => $coa,
								'keterangan' => $keterangan[$keys],
								'no_request' => $no_doc[$keys],
								'debet' =>  $bank_admin[$keys],
								'kredit' => 0,
								'no_reff' =>  $no_doc[$keys],
								'jenis_jurnal' => $jenis_jurnal,
								'nocust' => $nama[$keys]
							);
						}
					}

					if ($tipe[$keys] == 'periodik') {
						$coa = '';
						$rec = $this->db->query("select coa from tr_pengajuan_rutin_detail where id='" . $ids[$keys] . "' and no_doc='" . $no_doc[$keys] . "'")->row();
						if (!empty($rec)) {
							$coa = $rec->coa;
						}
						$det_Jurnaltes1[] = array(
							'nomor' => $nomor_jurnal,
							'tanggal' => $payment_date,
							'tipe' => 'BUK',
							'no_perkiraan' => $rec->coa,
							'keterangan' => $keterangan[$keys],
							'no_request' => $no_doc[$keys],
							'debet' => $bank_nilai[$keys],
							'kredit' => 0,
							'no_reff' =>  $no_doc[$keys],
							'jenis_jurnal' => $jenis_jurnal,
							'nocust' => $nama[$keys]
						);
						if ($bank_admin[$keys] > 0) {
							$coa = '';
							$rec = $this->db->query("select * from acc_master_oto_jurnal_detail where kode_master_jurnal='" . $jenis_jurnal . "' and menu='admin'")->row();
							if (!empty($rec)) {
								$coa = $rec->no_perkiraan;
							}
							$det_Jurnaltes1[] = array(
								'nomor' => $nomor_jurnal,
								'tanggal' => $payment_date,
								'tipe' => 'BUK',
								'no_perkiraan' => $coa,
								'keterangan' => $keterangan[$keys],
								'no_request' => $no_doc[$keys],
								'debet' =>  $bank_admin[$keys],
								'kredit' => 0,
								'no_reff' =>  $no_doc[$keys],
								'jenis_jurnal' => $jenis_jurnal,
								'nocust' => $nama[$keys]
							);
						}
					}


					//bank coa
					$det_Jurnaltes1[] = array(
						'nomor' => $nomor_jurnal,
						'tanggal' => $payment_date,
						'tipe' => 'BUK',
						'no_perkiraan' => $bank_coa,
						'keterangan' => $keterangan[$keys],
						'no_request' => $no_doc[$keys],
						'debet' => ($bank_nilai[$keys] < 0 ? ($bank_nilai[$keys] * -1) : 0),
						'kredit' => ($bank_nilai[$keys] >= 0 ? $bank_nilai[$keys] : 0),
						'no_reff' =>  $no_doc[$keys],
						'jenis_jurnal' => $jenis_jurnal,
						'nocust' => $nama[$keys]
					);
					if ($bank_admin[$keys] > 0) {
						$rec = $this->db->query("select * from acc_master_oto_jurnal_detail where kode_master_jurnal='" . $jenis_jurnal . "' and menu='admin'")->row();
						$det_Jurnaltes1[] = array(
							'nomor' => $nomor_jurnal,
							'tanggal' => $payment_date,
							'tipe' => 'BUK',
							'no_perkiraan' => $bank_coa,
							'keterangan' => $keterangan[$keys],
							'no_request' => $no_doc[$keys],
							'debet' => 0,
							'kredit' => $bank_admin[$keys],
							'no_reff' =>  $no_doc[$keys],
							'jenis_jurnal' => $jenis_jurnal,
							'nocust' => $nama[$keys]
						);
					}
				}
			}

			// print_r($det_Jurnaltes1);
			$this->db->insert_batch('jurnaltras', $det_Jurnaltes1);
		}

		if ($this->db->trans_status() === FALSE) {
			$this->db->trans_rollback();
			$result = 0;
			write_log('Request Payment', 'Save Request Payment', 'Save Request Payment failed: ' . $id, array('id' => $id), null, 0);
		} else {
			$this->db->trans_commit();
			$result = 1;
			write_log('Request Payment', 'Save Request Payment', 'Save Request Payment success: ' . $id, array('id' => $id), null, 1);
		}
		$param = array(
			'hasil' => $result
		);
		echo json_encode($param);
	}

	public function payment_jurnal_list()
	{
		$results = $this->Request_payment_model->GetListDataJurnal();
		$this->template->set('results', $results);
		$this->template->title('Payment Jurnal');
		$this->template->render('list_jurnal');
	}
	public function view_jurnal($id)
	{
		$data = array_map(static function (array $row) { return (object) $row; }, $this->Request_payment_model->get_payment_journal_rows($id));
		$this->load->model('accounting/acc_coa_model');
		$this->load->model('accounting/acc_jurnal_umum_model');
		$data_coa = $this->acc_jurnal_umum_model->get_coa_options($this->acc_coa_model->get_kdcab());
		$results = $this->Request_payment_model->GetListDataPayment('status=1');
		$this->template->set('data', $data);
		$this->template->set('datacoa', $data_coa);
		$this->template->set('results', $results);
		$this->template->set('status', 'view');
		$this->template->title('Payment Jurnal');
		$this->template->render('form_jurnal');
	}
	public function edit_jurnal($id)
	{
		$data = array_map(static function (array $row) { return (object) $row; }, $this->Request_payment_model->get_payment_journal_rows($id));
		$this->load->model('accounting/acc_coa_model');
		$this->load->model('accounting/acc_jurnal_umum_model');
		$data_coa = $this->acc_jurnal_umum_model->get_coa_options($this->acc_coa_model->get_kdcab());
		$results = $this->Request_payment_model->GetListDataPayment('status=1');
		$this->template->set('data', $data);
		$this->template->set('datacoa', $data_coa);
		$this->template->set('status', 'edit');
		$this->template->title('Payment Jurnal');
		$this->template->render('form_jurnal');
	}
	public function jurnal_save()
	{
		$this->auth->restrict('Payment_Jurnal.Manage');
		$number = $this->input->post('nomor');
		$ids = $this->input->post('id');
		$accounts = $this->input->post('no_perkiraan');
		$descriptions = $this->input->post('keterangan');
		$debits = $this->input->post('debet');
		$credits = $this->input->post('kredit');
		$result = ['save' => false, 'pesan' => 'Invalid payment journal.'];
		if (!is_string($number) || $number === '' || !is_array($ids) || !$ids
			|| !is_array($accounts) || !is_array($descriptions) || !is_array($debits) || !is_array($credits)) {
			return $this->payment_journal_response($result);
		}

		$lock = 'acc_request_payment_' . substr(hash('sha256', $number), 0, 24);
		$acquired = $this->db->query('SELECT GET_LOCK(?, 10) AS acquired', [$lock])->row();
		if (!$acquired || (int) $acquired->acquired !== 1) {
			return $this->payment_journal_response(['save' => false, 'pesan' => 'Payment journal is being processed.']);
		}
		try {
			$source = $this->Request_payment_model->get_payment_journal_rows($number);
			if (count($source) !== count($ids)) {
				return $this->payment_journal_response($result);
			}
			$byId = array_column($source, null, 'id');
			$details = [];
			foreach ($ids as $index => $id) {
				if (!is_scalar($id) || !isset($byId[$id]) || $byId[$id]['tipe'] !== 'BUK'
					|| (string) $byId[$id]['stspos'] === '1'
					|| !is_scalar($accounts[$index] ?? null) || !is_scalar($descriptions[$index] ?? null)
					|| !is_numeric($debits[$index] ?? null) || !is_numeric($credits[$index] ?? null)) {
					return $this->payment_journal_response($result);
				}
				$details[] = [
					'no_perkiraan' => $accounts[$index], 'keterangan' => $descriptions[$index],
					'debet' => $debits[$index], 'kredit' => $credits[$index],
					'no_reff' => $byId[$id]['no_reff'], 'no_request' => $id,
				];
				unset($byId[$id]);
			}

			$draftNumber = 'GL-RP-' . substr(hash('sha256', $number), 0, 13);
			$this->load->model('gl_interface/Gl_interface_model');
			$this->load->model('gl_interface/Gl_interface_posting_model', 'gl_posting');
			$this->db->trans_start();
			$draft = $this->db->query('SELECT id FROM gl_interface WHERE nomor = ? FOR UPDATE', [$draftNumber])->row_array();
			if ($draft) {
				$idGl = $draft['id'];
				$this->db->where('id_gl_interface', $idGl)->delete('gl_interface_detail');
				$this->Gl_interface_model->insert_manual_details($idGl, $draftNumber, $source[0]['tanggal'], 'BUK', $details);
			} else {
				$idGl = $this->Gl_interface_model->create_manual_jurnal([
					'nomor' => $draftNumber, 'tgl' => $source[0]['tanggal'], 'jenis' => 'BUK',
					'keterangan' => 'Payment', 'jenis_transaksi' => 'payment journal',
					'memo' => ['source_journal' => $number, 'no_reff' => $source[0]['no_reff']],
				], $details);
			}
			if (!$this->db->trans_complete() || !$idGl) {
				return $this->payment_journal_response(['save' => false, 'pesan' => 'Unable to prepare the posting draft.']);
			}
			$posting = $this->gl_posting->post($idGl);
			return $this->payment_journal_response(['save' => (bool) $posting['status'], 'pesan' => $posting['pesan']]);
		} finally {
			$this->db->query('SELECT RELEASE_LOCK(?)', [$lock]);
		}
	}

	private function payment_journal_response(array $result)
	{
		return $this->output->set_content_type('application/json')->set_output(json_encode($result));
	}

	public function list_return()
	{
		// $controller			= 'request_payment/index';
		// $Arr_Akses			= getAcccesmenu($controller);
		// if ($Arr_Akses['read'] != '1') {
		// 	$this->session->set_flashdata("alert_data", "<div class=\"alert alert-warning\" id=\"flash-message\">You Don't Have Right To Access This Page, Please Contact Your Administrator....</div>");
		// 	redirect(site_url('dashboard'));
		// }
		$get_Data			= $this->db->query("SELECT a.id as ids,a.no_doc,a.created_by,c.nm_lengkap as nama,a.tgl_doc,a.informasi as keperluan, 'expense' as tipe,a.jumlah,null as tanggal,a.no_doc as id, bank_id, accnumber, accname FROM tr_expense a left join acc_master_coa as b on a.coa=b.no_perkiraan
		left join users c on a.nama=c.nm_lengkap WHERE a.status=1 and a.jumlah <> 0 AND a.exp_pib IS NULL AND a.exp_inv_po IS NULL AND (a.tipe_penggantian = '2' OR a.tipe_penggantian IS NULL) AND (a.tipe_pengembalian = '2' OR a.tipe_pengembalian IS NULL)")->result();
		// $menu_akses			= $this->master_model->getMenu();
		$data = array(
			'title'			=> 'Expense Return',
			// 'action'		=> 'index',
			'row'			=> $get_Data
			// 'data_menu'		=> $menu_akses
			// 'akses_menu'	=> $Arr_Akses
		);
		// history('View Pengembalian Expense');
		// $this->load->view('Request_payment/list_return', $data);

		$this->template->set($data);
		$this->template->title('Expense Return');
		$this->template->render('list_return');
	}

	public function list_return_approval()
	{
		$data_pengembalian_expense = $this->db->query('SELECT * FROM tr_pengembalian_expense WHERE status IS null OR status = 2')->result();

		$this->template->set('data_pengembalian', $data_pengembalian_expense);
		$this->template->title('Expense Return Approval');
		$this->template->render('list_return_approval');
	}

	public function reject_approval()
	{
		$post = $this->input->post();
		$perm_rej = (($post['tingkat_approval'] ?? '') == '1') ? 'Approval_Request_Payment_Checker.Manage' : 'Approval_Request_Payment_Management.Manage';
		if (!has_permission($perm_rej) && !has_permission($this->managePermission)) {
			$this->auth->restrict($perm_rej);
		}

		$this->db->trans_begin();

		$get_req_payment = !empty($post['req_payment_id'])
			? $this->db->get_where('request_payment', ['id' => $post['req_payment_id']])->row_array()
			: $this->db->get_where('request_payment', ['no_doc' => $post['no_doc'], 'tipe' => ($post['tipe'] ?? '')])->row_array();
		if (empty($get_req_payment)) {
			$get_req_payment = $this->db->get_where('request_payment', ['no_doc' => $post['no_doc']])->row_array();
		}

		$tipe_rej = $post['tipe'] ?? ($get_req_payment['tipe'] ?? '');
		$reason   = $post['reject_reason'] ?? '';

		if ($post['tingkat_approval'] == '1') {
			if ($tipe_rej == 'transportasi') {
				$this->db->update('tr_transport_req', ['status' => 1, 'sts_reject' => 1, 'sts_reject_manage' => 0, 'reject_reason' => $reason], ['no_doc' => $post['no_doc']]);
				$this->db->update('tr_transport', ['req_payment' => 0], ['no_req' => $post['no_doc']]);
			}
			if ($tipe_rej == 'kasbon') {
				$this->db->update('tr_kasbon', ['status' => 1, 'sts_reject' => 1, 'sts_reject_manage' => 0, 'reject_reason' => $reason], ['no_doc' => $post['no_doc']]);
			}
			if ($tipe_rej == 'expense') {
				$this->db->update('tr_expense', ['status' => 1, 'sts_reject' => 1, 'sts_reject_manage' => 0, 'reject_reason' => $reason], ['no_doc' => $post['no_doc']]);
				$this->db->update('tr_expense_detail', ['req_payment' => 0], ['no_doc' => $post['no_doc']]);
			}
			if ($tipe_rej == 'periodik') {
				foreach ($post['item'] as $item) {
					$this->db->update('tr_pengajuan_rutin_detail', ['id_payment' => null, 'sts_reject' => 1, 'sts_reject_manage' => 0, 'reject_reason' => $reason], ['no_doc' => $post['no_doc'], 'id' => $item['id']]);
				}
			}
		} else {
			if ($tipe_rej == 'transportasi') {
				$this->db->update('tr_transport_req', ['status' => 1, 'sts_reject_manage' => 1, 'reject_reason' => $reason], ['no_doc' => $post['no_doc']]);
				$this->db->update('tr_transport', ['req_payment' => 0], ['no_req' => $post['no_doc']]);
			}
			if ($tipe_rej == 'kasbon') {
				$this->db->update('tr_kasbon', ['status' => 1, 'sts_reject_manage' => 1, 'reject_reason' => $reason], ['no_doc' => $post['no_doc']]);
			}
			if ($tipe_rej == 'expense') {
				$this->db->update('tr_expense', ['status' => 1, 'sts_reject_manage' => 1, 'reject_reason' => $reason], ['no_doc' => $post['no_doc']]);
				$this->db->update('tr_expense_detail', ['req_payment' => 0], ['no_doc' => $post['no_doc']]);
			}
			if ($tipe_rej == 'periodik') {
				foreach ($post['item'] as $item) {
					$this->db->update('tr_pengajuan_rutin_detail', ['id_payment' => null, 'sts_reject' => 1, 'reject_reason' => $reason], ['no_doc' => $post['no_doc'], 'id' => $item['id']]);
				}
			}
		}

		if ($tipe_rej == 'Cash' || $tipe_rej == 'direct_payment') {
			$this->db->update('tr_pr_non_po', ['sts' => '0', 'reject_reason' => $reason, 'rejected_by' => $this->auth->user_name(), 'rejected_date' => date('Y-m-d H:i:s')], ['no_non_po' => $post['no_doc']]);
		}
		if (in_array($tipe_rej, ['invoice_dp', 'invoice_import', 'invoice_local']) && !empty($post['id'])) {
			$this->db->update('tr_receive_invoice', ['status' => 'reject'], ['id' => $post['id']]);
		}
		if (in_array($tipe_rej, ['ros_bm', 'ros_ls', 'ros_insurance', 'ros_other_cost']) && !empty($post['id'])) {
			$this->db->update('tr_ros_payment', ['status' => 'reject', 'modified_by' => $this->auth->user_id(), 'modified_on' => date('Y-m-d H:i:s')], ['id' => $post['id']]);
		}
		if ($tipe_rej == 'refill_pettycash') {
			$this->db->update('tr_pelaporan_petty_cash', ['status' => 'reject', 'alasan_reject' => $reason], ['no_pelaporan' => $post['no_doc']]);
		}

		$reject_req = [
			'status'     => 'reject',
			'keterangan' => substr((string) $reason, 0, 150),
		];
		if (!empty($post['req_payment_id'])) {
			$this->db->update('request_payment', $reject_req, ['id' => $post['req_payment_id']]);
		} elseif ($tipe_rej == 'periodik' && !empty($post['item'])) {
			foreach ($post['item'] as $item) {
				$this->db->update('request_payment', $reject_req, ['no_doc' => $post['no_doc'], 'ids' => $item['id']]);
			}
		} else {
			$this->db->update('request_payment', $reject_req, ['no_doc' => $post['no_doc'], 'tipe' => $tipe_rej]);
		}

		if ($this->db->trans_status() == FALSE) {
			$this->db->trans_rollback();
			$valid = 0;
			write_log('Request Payment', 'Edit', 'Reject request payment failed: ' . ($post['no_doc'] ?? ''), ['no_doc' => $post['no_doc'] ?? '', 'reason' => $reason], null, 0);
		} else {
			$this->db->trans_commit();
			$valid = 1;
			$log_payload = !empty($get_req_payment) ? ['old' => $get_req_payment, 'new' => array_merge($get_req_payment, $reject_req)] : $reject_req;
			write_log('Request Payment', 'Edit', 'Reject request payment success: ' . ($post['no_doc'] ?? ''), $log_payload, null, 1);
		}

		echo json_encode([
			'save' => $valid
		]);
	}

	public function approve_pengembalian_expense()
	{
		$id = $this->input->post('id');

		$this->db->trans_begin();

		$this->db->update('tr_pengembalian_expense', ['status' => 1, 'app_by' => $this->auth->user_id(), 'app_date' => date('Y-m-d H:i:s')], ['id' => $id]);

		if ($this->db->trans_status() === false) {
			$this->db->trans_rollback();
			$valid = 0;
		} else {
			$this->db->trans_commit();
			$valid = 1;
		}

		echo json_encode([
			'status' => $valid
		]);
	}

	public function reject_pengembalian_expense()
	{
		$id = $this->input->post('id');

		$this->db->trans_begin();

		$this->db->update('tr_pengembalian_expense', ['status' => 2, 'reject_by' => $this->auth->user_id(), 'reject_date' => date('Y-m-d H:i:s')], ['id' => $id]);

		if ($this->db->trans_status() === false) {
			$this->db->trans_rollback();
			$valid = 0;
		} else {
			$this->db->trans_commit();
			$valid = 1;
		}

		echo json_encode([
			'status' => $valid
		]);
	}

	public function search_payment_list()
	{
		$tgl_from = $this->input->post('tgl_from');
		$tgl_to = $this->input->post('tgl_to');
		$bank = $this->input->post('bank');

		$this->Request_payment_model->search_payment_list($tgl_from, $tgl_to, $bank);
	}

	public function search_req_payment()
	{
		$ENABLE_ADD     = has_permission('Request_Payment.Add');
		$ENABLE_MANAGE  = has_permission('Request_Payment.Manage');
		$ENABLE_DELETE  = has_permission('Request_Payment.Delete');
		$ENABLE_VIEW    = has_permission('Request_Payment.View');

		$from_date = $this->input->post('from_date');
		$to_date = $this->input->post('to_date');
		$vendor = $this->input->post('vendor');
		$actived_tab = $this->input->post('actived_tab');

		$nm_vendor = '';
		if ($vendor !== '') {
			$get_nm_vendor = $this->db->get_where('new_supplier', ['kode_supplier' => $vendor])->row();
			$nm_vendor = $get_nm_vendor->nama;
		}

		$data = $this->Request_payment_model->GetListDataRequest($actived_tab, $from_date, $to_date);

		$list_curr = $this->db->get('mata_uang')->result();

		$this->db->select('a.*');
		$this->db->from('acc_master_coa a');
		$this->db->where('a.no_perkiraan LIKE', '%1101%');
		$list_coa = $this->db->get()->result();

		$list_no_invoice = [];
		$this->db->select('id, invoice_no');
		$this->db->from('tr_invoice_po');
		$get_invoice_no = $this->db->get()->result();
		foreach ($get_invoice_no as $item_no_invoice) {
			$list_no_invoice[$item_no_invoice->id] = $item_no_invoice->invoice_no;
		}

		$hasil = '';

		$numb = 1;
		foreach ($data as $record) {

			$sts = '<div class="badge bg-blue">Open</div>';
			if ($record->sts_reject == '1') {
				$sts = '<div class="badge bg-red">Rejected by Checker</div>';
			}
			if ($record->sts_reject_manage == '1') {
				$sts = '<div class="badge bg-red">Rejected by Management</div>';
			}

			$reject_reason = '';
			if ($record->sts_reject == '1' || $record->sts_reject_manage == '1') {
				$reject_reason = $record->reject_reason;
			}

			$no_invoice = (isset($list_no_invoice[$record->no_doc])) ? $list_no_invoice[$record->no_doc] : '';

			$tipe = $record->tipe;

			$currency = '';
			if ($record->tipe == 'expense') {
				$get_expense = $this->db->get_where('tr_expense', ['no_doc' => $record->no_doc])->row_array();
				if ($get_expense['exp_inv_po'] == '1') {
					$tipe = 'Pembayaran PO';

					$get_inv = $this->db->get_where('tr_invoice_po', ['id' => $record->no_doc])->row_array();
					$currency = $get_inv['curr'];
				}
			}

			$nm_supplier = '';

			$get_ros = $this->db->select('a.nm_supplier')->get_where('tr_ros a', ['a.id' => $record->no_doc])->row();
			if (!empty($get_ros)) {
				$nm_supplier = $get_ros->nm_supplier;
			}

			$get_invoice = $this->db->select('a.no_po')
				->from('tr_invoice_po a')
				->where('a.id', $record->no_doc)
				->get()
				->row();
			if ($nm_supplier == '' && !empty($get_invoice)) {
				$nm_supplier = [];
				$no_po = str_replace(', ', ',', $get_invoice->no_po ?? '');

				if (strpos((string) $no_po, 'TR') !== false) {
					$get_supplier = $this->db->query("
						SELECT
							c.nama as nm_supplier
						FROM
							tr_incoming_check a 
							LEFT JOIN tr_purchase_order b ON b.no_po = a.no_ipp
							LEFT JOIN new_supplier c ON c.kode_supplier = b.id_suplier
						WHERE
							a.kode_trans IN ('" . str_replace(",", "','", $no_po ?? '') . "')
						GROUP BY c.nama
						
						UNION ALL

						SELECT
							c.nama as nm_supplier
						FROM
							warehouse_adjustment a
							LEFT JOIN tr_purchase_order b ON b.no_po = a.no_ipp
							LEFT JOIN new_supplier c ON c.kode_supplier = b.id_suplier
						WHERE
							a.kode_trans IN ('" . str_replace(",", "','", $no_po ?? '') . "')
						GROUP BY c.nama
					")->result();
					foreach ($get_supplier as $item_supplier) {
						$nm_supplier[] = $item_supplier->nm_supplier;
					}
				} else {
					$get_supplier = $this->db->query("
						SELECT
							b.nama as nm_supplier
						FROM
							tr_purchase_order a
							LEFT JOIN new_supplier b ON b.kode_supplier = a.id_suplier
						WHERE
							a.no_surat IN ('" . str_replace(",", "','", $no_po ?? '') . "')
						GROUP BY b.nama
					")->result();
					foreach ($get_supplier as $item_supplier) {
						$nm_supplier[] = $item_supplier->nm_supplier;
					}
				}
				$nm_supplier = implode(',', $nm_supplier ?? []);
			}

			if ($actived_tab == 'pembayaran_po') {
				if ($tipe == 'Pembayaran PO') {
					$valid = 1;
				} else {
					$valid = 0;
				}
			} else if ($actived_tab == 'expense') {
				if (strpos((string) $record->no_doc, 'ER-') !== false) {
					$valid = 1;
				} else {
					$valid = 0;
				}
			} else {
				$valid = 1;
			}

			if ($vendor !== '') {
				if ($nm_supplier !== $nm_vendor) {
					$valid = 0;
				} else {
					$valid = 1;
				}
			}

			if ($valid == 1) {
				$hasil .= '<tr>';
				$hasil .= '<td class="exclass">';
				if ($ENABLE_MANAGE) {
					$hasil .= '<input type="hidden" name="no_doc_' . $numb . '" id="no_doc_' . $numb . '" value="' . $record->no_doc . '">';
					$hasil .= '<input type="hidden" name="nama_' . $numb . '" id="nama_' . $numb . '" value="' . $record->nama . '">';
					$hasil .= '<input type="hidden" name="tgl_doc_' . $numb . '" id="tgl_doc_' . $numb . '" value="' . $record->tgl_doc . '">';
					$hasil .= '<input type="hidden" name="keperluan_' . $numb . '" id="keperluan_' . $numb . '" value="' . $record->keperluan . '">';
					$hasil .= '<input type="hidden" name="tipe_' . $numb . '" id="tipe_' . $numb . '" value="' . $record->tipe . '">';
					$hasil .= '<input type="hidden" name="jumlah_' . $numb . '" id="jumlah_' . $numb . '" value="' . $record->jumlah . '">';
					$hasil .= '<input type="hidden" name="bank_id_' . $numb . '" id="bank_id_' . $numb . '" value="' . $record->bank_id . '">';
					$hasil .= '<input type="hidden" name="accnumber_' . $numb . '" id="accnumber_' . $numb . '" value="' . $record->accnumber . '">';
					$hasil .= '<input type="hidden" name="accname_' . $numb . '" id="accname_' . $numb . '" value="' . $record->accname . '">';
					$hasil .= '<input type="hidden" name="ids_' . $numb . '" id="ids_' . $numb . '" value="' . $record->ids . '">';
					$hasil .= '<input type="checkbox" name="status[]" id="status_' . $numb . '" value="' . $numb . '" class="dtlloop" onclick="cektotal()">';
				}
				if ($record->tipe == 'kasbon') {
					$hasil .= '<a href="' . base_url("expense/kasbon_view/" . $record->ids) . '" target="_blank"><i class="fa fa-search pull-right"></i></a>';
				}
				if ($record->tipe == 'transportasi') {
					$hasil .= '<a href="' . base_url('expense/transport_req_view/' . $record->ids) . '" target="_blank"><i class="fa fa-search pull-right"></i></a>';
				}
				if ($record->tipe == 'expense') {
					$get_expense = $this->db->get_where('tr_expense', ['id' => $record->ids])->row_array();
					if ($get_expense['exp_pib'] == '1') {
						$hasil .= '<a href="' . base_url('ros/view/' . $record->no_doc) . '" target="_blank"><i class="fa fa-search pull-right"></i></a>';
					} else if ($get_expense['exp_inv_po'] == '1') {
						$hasil .= '';
					} else {
						$hasil .= '<a href="' . base_url('expense/view/' . $record->ids) . '" target="_blank"><i class="fa fa-search pull-right"></i></a>';
					}
				}
				if ($record->tipe == 'nonpo') {
					$hasil .= '<a href="' . base_url('purchase_order/non_po/view/' . $record->ids) . '" target="_blank"><i class="fa fa-search pull-right"></i></a>';
				}
				if ($record->tipe == 'periodiks') {
					$hasil .= '<a href="' . base_url('pembayaran_rutin/view/' . $record->ids) . '" target="_blank"><i class="fa fa-search pull-right"></i></a>';
				}
				$hasil .= '</td>';
				$hasil .= '<td class="">' . $numb . '</td>';
				if ($actived_tab == 'pembayaran_po') {
					$hasil .= '<td>' . $no_invoice . '</td>';
				} else {
					$hasil .= '<td>' . $record->no_doc . '</td>';
				}
				$hasil .= '<td>' . $nm_supplier . '</td>';
				$hasil .= '<td>' . $record->tgl_doc . '</td>';
				$hasil .= '<td>' . $record->keperluan . '</td>';
				$hasil .= '<td>';
				$hasil .= '<select name="currency_' . $numb . '" id="" class="form-control form-control-sm select2">';
				$hasil .= '<option value="">- Currency -</option>';
				foreach ($list_curr as $item_curr) {
					$hasil .= '<option value="' . $item_curr->kode . '">' . $item_curr->kode . '</option>';
				}
				$hasil .= '</select>';
				$hasil .= '</td>';
				$hasil .= '<td>' . number_format((float) $record->jumlah) . '</td>';
				$hasil .= '<td>' . $sts . '</td>';
				$hasil .= '<td>';
				$hasil .= '
				<table class="w-100" border="0" style="border: 0 !important;">
					<tr>
						<td>Request Value</td>
						<td class="text-center">:</td>
						<td>
							<input type="text" name="" id="" class="form-control form-control-sm text-right nilai_pengajuan_' . $numb . '" value="' . number_format((float) $record->jumlah) . '" readonly>
						</td>
					</tr>
					<tr>
						<td>
							<select name="tipe_pph_' . $numb . '" id="" class="form-control form-control-sm select_pph_' . $numb . '">
								<option value="">- Select PPh -</option>
								<option value="1">PPh 21</option>
							</select>
						</td>
						<td class="text-center">:</td>
						<td>
							<input type="text" name="nilai_pph_' . $numb . '" id="" class="form-control form-control-sm text-right divide nilai_pph_' . $numb . '">
						</td>
					</tr>
					<tr>
						<td>Admin Charge</td>
						<td class="text-center">:</td>
						<td>
							<input type="text" name="admin_charge_' . $numb . '" id="" class="form-control form-control-sm text-right admin_charge_' . $numb . ' divide" onchange="hitung_net_payment(' . $numb . ')">
						</td>
					</tr>
					<tr>
						<td>Net Payment</td>
						<td class="text-center">:</td>
						<td>
							<input type="text" name="" id="" class="form-control form-control-sm text-right net_payment_' . $numb . '" onchange="hitung_net_payment(' . $numb . ')" readonly>
						</td>
					</tr>
				
					<tr>
						<td>Sender Bank</td>
						<td>:</td>
						<td>
							<select name="bank_' . $numb . '" id="" class="form-control form-control-sm select2">
								<option value="">- Bank -</option>
							';

				foreach ($list_coa as $item_coa) {
					$hasil .= '<option value="' . $item_coa->no_perkiraan . ' - ' . $item_coa->nama . '">' . $item_coa->no_perkiraan . ' - ' . $item_coa->nama . '</option>';
				}

				$hasil .= '
							</select>
						</td>
					</tr>
					<tr>
						<td>Planned Payment Date</td>
						<td>:</td>
						<td>
							<input type="text" class="form-control tanggal" id="tanggal_' . $numb . '" name="tanggal_' . $numb . '" value="" placeholder="Date">
						</td>
					</tr>
					<tr>
						<td>Upload Document</td>
						<td>:</td>
						<td>
							<input type="file" name="upload_doc_' . $numb . '" id="" class="form-control form-control-sm">
						</td>
					</tr>
				</table>
				';
				$hasil .= '</td>';
				$hasil .= '</tr>';

				$numb++;
			}
		}

		echo json_encode([
			'hasil' => $hasil
		]);
	}

	public function change_tab()
	{
		$ENABLE_ADD     = has_permission('Request_Payment.Add');
		$ENABLE_MANAGE  = has_permission('Request_Payment.Manage');
		$ENABLE_DELETE  = has_permission('Request_Payment.Delete');
		$ENABLE_VIEW    = has_permission('Request_Payment.View');

		$tab = $this->input->post('tab');
		$data = $this->Request_payment_model->GetListDataRequest($tab);

		$list_curr = $this->db->get_where('mata_uang', ['deleted' => null])->result();
		$list_coa = $this->db->get_where('acc_master_coa', ['kode_bank <>' => null])->result();

		$list_no_invoice = [];
		$this->db->select('id, invoice_no');
		$this->db->from('tr_invoice_po');
		$get_invoice_no = $this->db->get()->result();
		foreach ($get_invoice_no as $item_no_invoice) {
			$list_no_invoice[$item_no_invoice->id] = $item_no_invoice->invoice_no;
		}

		$numb = 1;

		$hasil = '';
		foreach ($data as $record) {

			$sts = '<div class="badge bg-blue">Open</div>';
			if ($record->sts_reject == '1') {
				$sts = '<div class="badge bg-red">Rejected by Checker</div>';
			}
			if ($record->sts_reject_manage == '1') {
				$sts = '<div class="badge bg-red">Rejected by Management</div>';
			}

			$reject_reason = '';
			if ($record->sts_reject == '1' || $record->sts_reject_manage == '1') {
				$reject_reason = $record->reject_reason;
			}

			$no_invoice = (isset($list_no_invoice[$record->no_doc])) ? $list_no_invoice[$record->no_doc] : '';

			$tipe = $record->tipe;

			$currency = '';
			if ($record->tipe == 'expense') {
				$get_expense = $this->db->get_where('tr_expense', ['no_doc' => $record->no_doc])->row_array();
				if ($get_expense['exp_inv_po'] == '1') {
					$tipe = 'Pembayaran PO';

					$get_inv = $this->db->get_where('tr_invoice_po', ['id' => $record->no_doc])->row_array();
					$currency = $get_inv['curr'];
				}
			}

			$nm_supplier = '';

			$get_ros = $this->db->select('a.nm_supplier')->get_where('tr_ros a', ['a.id' => $record->no_doc])->row();
			if (!empty($get_ros)) {
				$nm_supplier = $get_ros->nm_supplier;
			}

			$get_invoice = $this->db->select('a.no_po')
				->from('tr_invoice_po a')
				->where('a.id', $record->no_doc)
				->get()
				->row();
			if ($nm_supplier == '' && !empty($get_invoice)) {
				$nm_supplier = [];
				$no_po = str_replace(', ', ',', $get_invoice->no_po ?? '');

				if (strpos((string) $no_po, 'TR') !== false) {
					$get_supplier = $this->db->query("
						SELECT
							c.nama as nm_supplier
						FROM
							tr_incoming_check a 
							LEFT JOIN tr_purchase_order b ON b.no_po = a.no_ipp
							LEFT JOIN new_supplier c ON c.kode_supplier = b.id_suplier
						WHERE
							a.kode_trans IN ('" . str_replace(",", "','", $no_po ?? '') . "')
						GROUP BY c.nama
						
						UNION ALL

						SELECT
							c.nama as nm_supplier
						FROM
							warehouse_adjustment a
							LEFT JOIN tr_purchase_order b ON b.no_po = a.no_ipp
							LEFT JOIN new_supplier c ON c.kode_supplier = b.id_suplier
						WHERE
							a.kode_trans IN ('" . str_replace(",", "','", $no_po ?? '') . "')
						GROUP BY c.nama
					")->result();
					foreach ($get_supplier as $item_supplier) {
						$nm_supplier[] = $item_supplier->nm_supplier;
					}
				} else {
					$get_supplier = $this->db->query("
						SELECT
							b.nama as nm_supplier
						FROM
							tr_purchase_order a
							LEFT JOIN new_supplier b ON b.kode_supplier = a.id_suplier
						WHERE
							a.no_surat IN ('" . str_replace(",", "','", $no_po ?? '') . "')
						GROUP BY b.nama
					")->result();
					foreach ($get_supplier as $item_supplier) {
						$nm_supplier[] = $item_supplier->nm_supplier;
					}
				}
				$nm_supplier = implode(',', $nm_supplier ?? []);
			}

			if ($tab == 'pembayaran_po') {
				if ($tipe == 'Pembayaran PO') {
					$valid = 1;
				} else {
					$valid = 0;
				}
			} else if ($tab == 'expense') {
				if (strpos((string) $record->no_doc, 'ER-') !== false || strpos((string) $record->no_doc, 'ROS') !== false) {
					$valid = 1;
				} else {
					$valid = 0;
				}
			} else {
				$valid = 1;
			}

			if ($valid == 1) {
				$hasil .= '<tr>';
				$hasil .= '<td class="exclass">';
				if ($ENABLE_MANAGE) {
					$hasil .= '<input type="hidden" name="no_doc_' . $numb . '" id="no_doc_' . $numb . '" value="' . $record->no_doc . '">';
					$hasil .= '<input type="hidden" name="nama_' . $numb . '" id="nama_' . $numb . '" value="' . $record->nama . '">';
					$hasil .= '<input type="hidden" name="tgl_doc_' . $numb . '" id="tgl_doc_' . $numb . '" value="' . $record->tgl_doc . '">';
					$hasil .= '<input type="hidden" name="keperluan_' . $numb . '" id="keperluan_' . $numb . '" value="' . $record->keperluan . '">';
					$hasil .= '<input type="hidden" name="tipe_' . $numb . '" id="tipe_' . $numb . '" value="' . $record->tipe . '">';
					$hasil .= '<input type="hidden" name="jumlah_' . $numb . '" id="jumlah_' . $numb . '" value="' . (($record->tipe == 'expense' and $record->id_kasbon != null and $record->kurang_bayar > 0) ? $record->kurang_bayar : $record->jumlah) . '">';
					$hasil .= '<input type="hidden" name="bank_id_' . $numb . '" id="bank_id_' . $numb . '" value="' . $record->bank_id . '">';
					$hasil .= '<input type="hidden" name="accnumber_' . $numb . '" id="accnumber_' . $numb . '" value="' . $record->accnumber . '">';
					$hasil .= '<input type="hidden" name="accname_' . $numb . '" id="accname_' . $numb . '" value="' . $record->accname . '">';
					$hasil .= '<input type="hidden" name="ids_' . $numb . '" id="ids_' . $numb . '" value="' . $record->ids . '">';
					$hasil .= '<input type="checkbox" name="status[]" id="status_' . $numb . '" value="' . $numb . '" class="dtlloop" onclick="cektotal()">';
				}
				if ($record->tipe == 'kasbon') {
					$hasil .= '<a href="' . base_url("expense/kasbon_view/" . $record->ids) . '" target="_blank"><i class="fa fa-search pull-right"></i></a>';
				}
				if ($record->tipe == 'transportasi') {
					$hasil .= '<a href="' . base_url('expense/transport_req_view/' . $record->ids) . '" target="_blank"><i class="fa fa-search pull-right"></i></a>';
				}
				if ($record->tipe == 'expense') {
					$get_expense = $this->db->get_where('tr_expense', ['id' => $record->ids])->row_array();
					if ($get_expense['exp_pib'] == '1') {
						$hasil .= '<a href="' . base_url('ros/view/' . $record->no_doc) . '" target="_blank"><i class="fa fa-search pull-right"></i></a>';
					} else if ($get_expense['exp_inv_po'] == '1') {
						$hasil .= '';
					} else {
						$hasil .= '<a href="' . base_url('expense/view/' . $record->ids) . '" target="_blank"><i class="fa fa-search pull-right"></i></a>';
					}
				}
				if ($record->tipe == 'nonpo') {
					$hasil .= '<a href="' . base_url('purchase_order/non_po/view/' . $record->ids) . '" target="_blank"><i class="fa fa-search pull-right"></i></a>';
				}
				if ($record->tipe == 'periodiks') {
					$hasil .= '<a href="' . base_url('pembayaran_rutin/view/' . $record->ids) . '" target="_blank"><i class="fa fa-search pull-right"></i></a>';
				}

				$curr = '';
				$get_curr = $this->db->get_where('tr_invoice_po', ['id' => $record->no_doc])->row();
				if (!empty($get_curr)) {
					$curr = $get_curr->curr;
				}

				$hasil .= '</td>';
				$hasil .= '<td class="">' . $numb . '</td>';
				if ($tab == 'pembayaran_po') {
					$hasil .= '<td>' . $no_invoice . '</td>';
				} else {
					$hasil .= '<td>' . $record->no_doc . '</td>';
				}
				$hasil .= '<td>' . $nm_supplier . '</td>';
				$hasil .= '<td>' . $record->tgl_doc . '</td>';
				$hasil .= '<td>' . $record->keperluan . '</td>';
				$hasil .= '<td>';
				$hasil .= '<select name="currency_' . $numb . '" id="" class="form-control form-control-sm select2">';
				$hasil .= '<option value="IDR"> IDR </option>';
				foreach ($list_curr as $item_curr) {
					$selected = '';
					if ($item_curr->kode == $curr) {
						$selected = 'selected';
					}
					$hasil .= '<option value="' . $item_curr->kode . '" ' . $selected . '>' . $item_curr->kode . '</option>';
				}
				$hasil .= '</select>';
				$hasil .= '</td>';
				$hasil .= '<td>' . (($record->tipe == 'expense' and $record->kurang_bayar > 0) ? number_format((float) $record->kurang_bayar) : number_format((float) $record->jumlah))  . '</td>';
				$hasil .= '<td>' . $sts . '</td>';
				$hasil .= '<td>';
				$hasil .= '
				<table class="w-100" border="0" style="border: 0px !important;">
					<tr>
						<td>Request Value</td>
						<td class="text-center">:</td>
						<td>
							<input type="text" name="" id="" class="form-control form-control-sm text-right nilai_pengajuan_' . $numb . '" value="' . (($record->tipe == 'expense' and $record->kurang_bayar > 0) ? number_format((float) $record->kurang_bayar) : number_format((float) $record->jumlah)) . '" readonly>
						</td>
					</tr>
					<tr>
						<td>
							<select name="tipe_pph_' . $numb . '" id="" class="form-control form-control-sm select_pph_' . $numb . '">
								<option value="">- Select PPh -</option>
								<option value="1">PPh 21</option>
							</select>
						</td>
						<td class="text-center">:</td>
						<td>
							<input type="text" name="nilai_pph_' . $numb . '" id="" class="form-control form-control-sm text-right divide nilai_pph_' . $numb . '">
						</td>
					</tr>
					<tr>
						<td>Admin Charge</td>
						<td class="text-center">:</td>
						<td>
							<input type="text" name="admin_charge_' . $numb . '" id="" class="form-control form-control-sm text-right admin_charge_' . $numb . ' divide" onchange="hitung_net_payment(' . $numb . ')">
						</td>
					</tr>
					<tr>
						<td>Net Payment</td>
						<td class="text-center">:</td>
						<td>
							<input type="text" name="" id="" class="form-control form-control-sm text-right net_payment_' . $numb . '" onchange="hitung_net_payment(' . $numb . ')" readonly>
						</td>
					</tr>
				
					<tr>
						<td>Sender Bank</td>
						<td>:</td>
						<td>
							<select name="bank_' . $numb . '" id="" class="form-control form-control-sm select2">
								<option value="">- Bank -</option>
							';

				foreach ($list_coa as $item_coa) {
					$hasil .= '<option value="' . $item_coa->no_perkiraan . ' - ' . $item_coa->nama . '">' . $item_coa->no_perkiraan . ' - ' . $item_coa->nama . '</option>';
				}

				$hasil .= '
							</select>
						</td>
					</tr>
					<tr>
						<td>Planned Payment Date</td>
						<td>:</td>
						<td>
							<input type="text" class="form-control tanggal" id="tanggal_' . $numb . '" name="tanggal_' . $numb . '" value="" placeholder="Date">
						</td>
					</tr>
					<tr>
						<td>Upload Document</td>
						<td>:</td>
						<td>
							<input type="file" name="upload_doc_' . $numb . '" id="" class="form-control form-control-sm">
						</td>
					</tr>
				</table>
				';
				$hasil .= '</td>';
				$hasil .= '</tr>';

				$numb++;
			}
		}

		echo $hasil;
	}

	public function excel_payment_list()
	{
		write_log('Request Payment', 'Export Excel Payment List', 'Export Excel Payment List', null, null, 1);
		$tgl_from = $this->uri->segment(3);
		$tgl_to = $this->uri->segment(4);
		$bank = $this->uri->segment(5);

		$this->Request_payment_model->excel_payment_list($tgl_from, $tgl_to, $bank);
	}

	public function view_receive_invoice()
	{
		$id_invoice = $this->input->post('id_invoice');

		$get_invoice = $this->db->get_where('tr_invoice_po', ['id' => $id_invoice])->row_array();
		if ($get_invoice['id_top'] !== null) {
			$get_top_invoice = $this->db->get_where('tr_top_po', ['id' => $get_invoice['id_top']])->row_array();

			$this->template->set('data_invoice', $get_invoice);
			$this->template->set('nilai_ppn', $get_invoice['nilai_ppn']);
			$this->template->set('nilai_disc', $get_invoice['nilai_disc']);
			$this->template->set('nilai_top', $get_top_invoice['nilai']);
			if ($get_top_invoice['group_top'] == '76') {
				$this->template->render('view');
			}
			if ($get_top_invoice['group_top'] == '77') {
				$this->template->render('view_pro');
			}
			if ($get_top_invoice['group_top'] == '78') {
				$this->template->render('view_ret');
			}
		} else {
			$id_po = str_replace(', ', ',', $get_invoice['no_po'] ?? '');
			$no_incoming = explode(',', (string) $id_po);

			$this->template->set('data_invoice', $get_invoice);
			$this->template->set('no_incoming', $no_incoming);
			$this->template->render('view_inc');
		}
	}

	public function save_approval_checker_consultant()
	{
		$post = $this->input->post();

		$this->db->trans_begin();

		$this->db->update('request_payment', [
			'app_checker' => 1,
			'app_checker_by' => $this->auth->user_id(),
			'app_checker_date' => date('Y-m-d H:i:s')
		], [
			'no_doc' => $post['id'],
			'app_checker' => null
		]);

		$check_kasbon = $this->db->get_where(DBCNL . '.kons_tr_kasbon_project_header', array('id' => $post['id']))->num_rows();

		if ($check_kasbon > 0) {
			$tipe = 'kasbon';
		} else {
			$tipe = 'expense';
		}

		if ($tipe == "expense") {
			$this->db->update('tr_expense', ['sts_reject' => 0, 'sts_reject_manage' => 0], ['no_doc' => $post['id']]);
			$this->db->update('tr_expense_detail', ['req_payment' => 1], ['id' => $post['id']]);

			$this->db->update('request_payment', [
				'app_checker' => 1,
				'app_checker_by' => $this->auth->user_id(),
				'app_checker_date' => date('Y-m-d H:i:s')
			], [
				'no_doc' => $post['id_expense']
			]);
		}
		if ($tipe == "kasbon") {
			$get_kasbon = $this->db->get_where('tr_kasbon', array('no_doc' => $post['id_kasbon']))->row();

			$this->db->update(DBCNL . '.kons_tr_kasbon_project_header a', array('sts_reject' => null, 'sts_reject_manage' => null, 'reject_reason' => null), array('id' => $post['id']));

			$this->db->update('request_payment', [
				'app_checker' => 1,
				'app_checker_by' => $this->auth->user_id(),
				'app_checker_date' => date('Y-m-d H:i:s')
			], [
				'no_doc' => $post['id_kasbon']
			]);

			$this->db->update('tr_kasbon', ['sts_reject' => 0, 'sts_reject_manage' => 0], ['no_doc' => $post['id_kasbon']]);
			// if ($post['tipe'] == "kasbon") {
			// }
		}

		if ($this->db->trans_status() === FALSE) {
			$this->db->trans_rollback();
			$result = false;
			write_log('Request Payment', 'Edit', 'Approve checker consultant failed: ' . ($post['id_kasbon'] ?? ''), ['id_kasbon' => $post['id_kasbon'] ?? ''], null, 0);
		} else {
			$this->db->trans_commit();
			$result = true;
			write_log('Request Payment', 'Edit', 'Approve checker consultant success: ' . ($post['id_kasbon'] ?? ''), ['id_kasbon' => $post['id_kasbon'] ?? ''], null, 1);
		}
		$param = array(
			'save' => $result
		);

		echo json_encode($param);
	}

	public function save_approval_consultant()
	{

		$id = $this->input->post('id');

		$header 	= $this->db->get_where('request_payment', ['no_doc' => $id])->row_array();
		// $Id 		= $this->_getIdPayment(str_replace('/', '-', $Data['date']));

		$no_coa_bank = explode(' - ', (string) $header['bank_name']);
		$no_coa_bank = $no_coa_bank[0];

		$kode_bank = '';
		$get_kode_bank = $this->db->get_where('acc_master_coa', ['no_perkiraan' => $no_coa_bank])->row();
		if (!empty($get_kode_bank)) {
			$kode_bank = $get_kode_bank->kode_bank;
		}

		$Id = $this->Approval_request_payment_model->generate_id_payment($kode_bank);

		$ArrDetail 			= [];

		$check_kasbon = $this->db->get_where(DBCNL . '.kons_tr_kasbon_project_header', array('id' => $id))->num_rows();

		if ($check_kasbon > 0) {
			$tipe = 'kasbon';
		} else {
			$tipe = 'expense';
		}


		if ($tipe == 'expense') {
			$id_detail = $this->Approval_request_payment_model->generate_id_detail(1);
			$dtl = $this->db->get_where(DBCNL . '.kons_tr_expense_report_project_header', ['id' => $id])->row();

			$harga = $dtl->selisih;
			$total = $dtl->selisih;

			$ArrDetail[] 		= [
				'id' 			=> $id_detail,
				'payment_id' 	=> $Id,
				'no_doc' 		=> $dtl->id,
				'tgl_doc' 		=> date('Y-m-d', strtotime((string) $dtl->created_date)),
				'deskripsi' 	=> $header['keperluan'],
				'qty' 			=> 1,
				'harga' 		=> $harga,
				'total' 		=> $total,
				'keterangan' 	=> $header['keperluan'],
				'doc_file' 		=> $header['link_doc'],
				'coa' 			=> '',
				'created_by' 	=> $this->auth->user_name(),
				'created_on' 	=> date("Y-m-d h:i:s"),
			];
			// $updateExpense[] = [
			// 	'id' 			=> $dtl->id,
			// 	'status' 		=> '1',
			// 	'modified_by' 	=> $this->auth->user_name(),
			// 	'modified_on' 	=> date("Y-m-d h:i:s"),
			// ];
			$Harga[] = ($dtl->selisih);
		}

		if ($tipe == 'kasbon') {
			$id_detail = $this->Approval_request_payment_model->generate_id_detail(1);
			$dtl = $this->db->get_where('tr_kasbon', array('no_doc_consultant' => $id));
			$get_request_payment = $this->db->get_where('request_payment', array('no_doc' => $dtl->id))->row();
			// $dtl 				= $this->db->get_where(DBCNL.'.kons_tr_kasbon_project_header', ['id' => $get_kasbon->id])->row();

			$ArrDetail[] 		= [
				'id' 			=> $id_detail,
				'payment_id' 	=> $Id,
				'no_doc' 		=> $dtl->no_doc,
				'tgl_doc' 		=> $dtl->tgl_doc,
				'deskripsi' 	=> $dtl->deskripsi_keperluan,
				'qty' 			=> '1',
				'total' 		=> $dtl->jumlah_kasbon,
				'harga' 		=> $dtl->jumlah_kasbon,
				'keterangan' 	=> $dtl->keperluan,
				'doc_file' 		=> $dtl->link_doc,
				'coa' 			=> '',
				'created_by' 	=> $this->auth->user_name(),
				'created_on' 	=> date("Y-m-d h:i:s"),
			];
			// $updateDetail[] = [
			// 	'id' 			=> $dtl->id,
			// 	'status' 		=> '3',
			// 	'modified_by' 	=> $this->auth->user_name(),
			// 	'modified_on' 	=> date("Y-m-d h:i:s"),
			// ];
			$Harga[] 		= $dtl->grand_total;
		}



		$header['jumlah'] 	= array_sum($Harga ?? []);
		$header['status'] 	= '1';

		$this->db->trans_begin();

		if (($header)) {
			$header['id'] = $Id;
			$header['approved_by'] = $this->auth->user_name();
			$header['approved_on'] = date("Y-m-d h:i:s");
			$exist_data = $this->db->get_where('payment_approve', ['id' => $id, 'tipe' => $tipe])->num_rows();
			if ($exist_data == '0') {
				$insert_payment_approve = $this->db->insert('payment_approve', $header);
				if (!$insert_payment_approve) {
					print_r($this->db->error()['message']);
					exit;
				}
				// print_r($this->db->last_query());
				// exit;
			}
		}

		/* Details */
		if ($ArrDetail) {

			// print_r($ArrDetail);
			// exit;

			if ($tipe == 'expense') {

				$this->db->insert_batch('payment_approve_details', $ArrDetail);
				$this->db->update('request_payment', ['status' => '2'], ['no_doc' => $dtl->id]);
				// }

			}


			if ($tipe == 'kasbon') {
				$this->db->insert_batch('payment_approve_details', $ArrDetail);
				// $this->db->update_batch('tr_kasbon', $updateDetail, 'id');

				// Update request_payment
				$countData 		= $this->db->get_where(DBCNL . '.kons_tr_kasbon_project_header', ['id' => $id])->num_rows();
				$actualPayment 	= $this->db->get_where(DBCNL . '.kons_tr_kasbon_project_header', ['id' => $id])->num_rows();

				$get_kasbon = $this->db->get_where(DBCNL . '.kons_tr_kasbon_project_header', ['id' => $id])->row_array();

				$data_request_payment = $this->db->select('id')->get_where('request_payment', ['no_doc' => $get_kasbon['id']])->row_array();

				if ($countData > $actualPayment) {
					$this->db->update('request_payment', ['status' => '1'], ['id' => $data_request_payment['id']]);
				} elseif (($countData == $actualPayment)) {
					$this->db->update('request_payment', ['status' => '2'], ['id' => $data_request_payment['id']]);
				}

				// print_r($countData.' - '.$actualPayment);
				// exit;
			}
		}

		if ($this->db->trans_status() === FALSE) {
			$this->db->trans_rollback();
			$result = false;
			write_log('Request Payment', 'Edit', 'Approve management consultant failed: ' . ($post['id_kasbon'] ?? ''), ['id_kasbon' => $post['id_kasbon'] ?? ''], null, 0);
		} else {
			$this->db->trans_commit();
			$result = true;
			write_log('Request Payment', 'Edit', 'Approve management consultant success: ' . ($post['id_kasbon'] ?? ''), ['id_kasbon' => $post['id_kasbon'] ?? ''], null, 1);
		}
		$param = array(
			'save' => $result
		);

		echo json_encode($param);
	}

	public function get_data_req_payment()
	{
		$this->Request_payment_model->get_data_req_payment();
	}

	public function added_pilih_data()
	{
		// Fungsi ini tidak lagi dipakai karena tidak menggunakan tr_added_req_payment
		echo json_encode(['status' => 1]);
	}

	public function save_request_payment_old()
	{
		$post = $this->input->post();

		$this->db->trans_begin();

		$arr_insert = [];

		$get_added = $this->db->get('tr_added_req_payment')->result();

		if (!empty($get_added)) {
			foreach ($get_added as $item) {
				$tanggal_pembayaran = $post['tanggal_pembayaran_' . $item->no_doc];
				$kategori = $post['kategori_' . $item->no_doc];
				$nilai_pengajuan = $post['nilai_pengajuan_' . $item->no_doc];

				if ($item->tipe == 'Kasbon') {

					$this->db->select('a.created_by, a.tgl_doc, a.keperluan, a.jumlah_kasbon, a.bank_id, a.accnumber, a.accname, a.id');
					$this->db->from('tr_kasbon a');
					$this->db->where('a.no_doc', $item->no_doc);
					$get_kasbon = $this->db->get()->row();

					$arr_insert[] = [
						'no_doc' => $item->no_doc,
						'nama' => $get_kasbon->created_by,
						'tgl_doc' => $get_kasbon->tgl_doc,
						'keperluan' => $get_kasbon->keperluan,
						'tipe' => 'kasbon',
						'jumlah' => $get_kasbon->jumlah_kasbon,
						'status' => 0,
						'tanggal' => $tanggal_pembayaran,
						'created_by' => $this->auth->user_name(),
						'created_on' => date('Y-m-d H:i:s'),
						'bank_id' => $get_kasbon->bank_id,
						'accnumber' => $get_kasbon->accnumber,
						'accname' => $get_kasbon->accname,
						'ids' => $get_kasbon->id,
						'currency' => 'IDR',
						'admin_bank' => 0,
						'total_pph' => 0
					];

					$this->db->update('tr_kasbon', ['status' => 2], ['no_doc' => $item->no_doc]);
				}

				if ($item->tipe == 'Expense') {
					$this->db->select('a.no_doc, a.tgl_doc, a.nama, a.bank_id, a.accnumber, a.accname, a.id, a.informasi');
					$this->db->from('tr_expense a');
					$this->db->where('a.no_doc', $item->no_doc);
					$get_expense = $this->db->get()->row();

					$arr_insert[] = [
						'no_doc' => $item->no_doc,
						'nama' => $get_expense->nama,
						'tgl_doc' => $get_expense->tgl_doc,
						'keperluan' => $get_expense->informasi,
						'tipe' => 'expense',
						'jumlah' => $nilai_pengajuan,
						'status' => 0,
						'tanggal' => $tanggal_pembayaran,
						'created_by' => $this->auth->user_name(),
						'created_on' => date('Y-m-d H:i:s'),
						'bank_id' => $get_expense->bank_id,
						'accnumber' => $get_expense->accnumber,
						'accname' => $get_expense->accname,
						'ids' => $get_expense->id,
						'currency' => 'IDR',
						'admin_bank' => 0,
						'total_pph' => 0
					];

					$this->db->update('tr_expense', ['status' => 2], ['no_doc' => $item->no_doc]);
				}

				if ($item->tipe == 'Transport') {
					$this->db->select('a.no_doc, a.tgl_doc, a.nama, a.jumlah_kasbon, a.keterangan, b.bank_id, b.accnumber, b.accname, b.id, b.jumlah_expense');
					$this->db->from('tr_transport a');
					$this->db->join('tr_transport_req b', 'b.no_doc = a.no_req', 'left');
					$this->db->where('a.no_req', $item->no_doc);
					$get_transport = $this->db->get()->row();

					$arr_insert[] = [
						'no_doc' => $item->no_doc,
						'nama' => $get_transport->nama,
						'tgl_doc' => $get_transport->tgl_doc,
						'keperluan' => $get_transport->keterangan,
						'tipe' => 'transport',
						'jumlah' => $get_transport->jumlah_expense,
						'status' => 0,
						'tanggal' => $tanggal_pembayaran,
						'created_by' => $this->auth->user_name(),
						'created_on' => date('Y-m-d H:i:s'),
						'bank_id' => $get_transport->bank_id,
						'accnumber' => $get_transport->accnumber,
						'accname' => $get_transport->accname,
						'ids' => $get_transport->id,
						'currency' => 'IDR',
						'admin_bank' => 0,
						'total_pph' => 0
					];

					$this->db->update('tr_transport_req', ['status' => 2], ['no_doc' => $item->no_doc]);
				}

				if ($item->tipe == 'Periodik') {
					$this->db->select('a.*, SUM(b.nilai) as nilai_pengajuan, b.bank_id, b.accnumber, b.accname, c.nm_lengkap as nama');
					$this->db->from('tr_pengajuan_rutin a');
					$this->db->join('tr_pengajuan_rutin_detail b', 'b.no_doc = a.no_doc');
					$this->db->join('users c', 'c.id_user = a.created_by');
					$this->db->where('a.no_doc', $item->no_doc);
					$this->db->group_by('a.no_doc');
					$get_periodik = $this->db->get()->row();

					$arr_insert[] = [
						'no_doc' => $item->no_doc,
						'nama' => $get_periodik->nama,
						'tgl_doc' => $get_periodik->tanggal_doc,
						'keperluan' => $get_periodik->keterangan,
						'tipe' => 'periodik',
						'jumlah' => $nilai_pengajuan,
						'status' => 0,
						'tanggal' => $tanggal_pembayaran,
						'created_by' => $this->auth->user_name(),
						'created_on' => date('Y-m-d H:i:s'),
						'bank_id' => $get_periodik->bank_id,
						'accnumber' => $get_periodik->accnumber,
						'accname' => $get_periodik->accname,
						'ids' => $get_periodik->id,
						'currency' => 'IDR',
						'admin_bank' => 0,
						'total_pph' => 0
					];

					$this->db->update('tr_pengajuan_rutin', ['status' => 2], ['no_doc' => $item->no_doc]);
				}

				if ($item->tipe == 'Cash') {
					$this->db->select('a.*');
					$this->db->from('tr_pr_non_po a');
					$this->db->where('a.no_non_po', $item->no_doc);
					$get_data_non_po = $this->db->get()->row();

					$arr_insert[] = [
						'no_doc' => $item->no_doc,
						'nama' => $get_data_non_po->nm_pic,
						'tgl_doc' => date('Y-m-d', strtotime((string) $get_data_non_po->created_date)),
						'keperluan' => 'PR Cash - ' . $get_data_non_po->no_pr . ' - ' . ucfirst((string) $get_data_non_po->jenis_pr),
						'tipe' => 'Cash',
						'jumlah' => $get_data_non_po->total_pr,
						'status' => 0,
						'tanggal' => $tanggal_pembayaran,
						'created_by' => $this->auth->user_name(),
						'created_on' => date('Y-m-d H:i:s'),
						'ids' => $get_data_non_po->id,
						'currency' => 'IDR',
						'admin_bank' => 0,
						'total_pph' => 0
					];

					$this->db->update('tr_pr_non_po', ['sts' => '2'], ['no_non_po' => $item->no_doc]);
				}

				// Invoice PO (DP/Import/Local) — data sudah ada di request_payment, cukup update tanggal & status
				if (in_array($item->tipe, ['Invoice DP', 'Invoice Import', 'Invoice Local'])) {
					$tipe_rp = strtolower(str_replace(' ', '_', $item->tipe ?? ''));

					// $item->no_doc berisi no_surat (dari VIEW), jadi match by no_surat
					$this->db->update('request_payment', [
						'tanggal' => $tanggal_pembayaran,
						'status'  => 0
					], [
						'no_surat' => $item->no_doc,
						'tipe'     => $tipe_rp,
						'status'   => 1
					]);
				}
			}
		}

		if (!empty($arr_insert)) {
			$insert_req_payment = $this->db->insert_batch('request_payment', $arr_insert);
			if (!$insert_req_payment) {
				$this->db->trans_rollback();

				print_r($this->db->error($insert_req_payment));
				exit;
			} else {
				$this->db->from('tr_added_req_payment');
				$this->db->where('no_doc IS NOT NULL');
				$this->db->delete();
			}
		} else {
			// Jika hanya update (invoice PO), tetap bersihkan tr_added_req_payment
			$this->db->from('tr_added_req_payment');
			$this->db->where('no_doc IS NOT NULL');
			$this->db->delete();
		}

		if ($this->db->trans_status() === false) {
			$this->db->trans_rollback();

			$valid = 0;
			$msg = 'Please try again later !';
		} else {
			$this->db->trans_commit();

			$this->Request_payment_model->copy_to_payment();

			$valid = 1;
			$msg = 'Data has been processed !';
		}

		echo json_encode([
			'status' => $valid,
			'msg' => $msg
		]);
	}

	public function save_request_payment()
	{
		$this->auth->restrict($this->managePermission);
		$post = $this->input->post();

		$this->db->trans_begin();

		$dpChanges = [];
		$pilih = $post['pilih'] ?? [];

		if (!empty($pilih)) {
			foreach ($pilih as $key) {
				$tanggal_pembayaran = $post['tanggal_pembayaran_' . $key] ?? null;

				// Untuk tipe ros_* dan invoice_*, key = id (PK request_payment) — unik per baris invoice/komponen.
				$pk_row = null;
				if (is_numeric($key)) {
					$pk_row = $this->db
						->select('id, tipe, ids')
						->from('request_payment')
						->where('id', $key)
						->group_start()
						->like('tipe', 'ros_', 'after')
						->or_like('tipe', 'invoice_', 'after')
						->group_end()
						->get()
						->row();
				}

				if ($pk_row && $pk_row->tipe === 'invoice_dp') {
					$before = $this->validate_dp_step($pk_row->id, 'submit');
					if (!$before) return;
					$dpChanges['DP ' . $before['no_surat'] . ' #' . $pk_row->id] = ['old' => $before['status'], 'new' => 'approve checker'];
				}
				if ($pk_row) {
					// ── Jalur PK (ROS atau Multi-Invoice PO): proses HANYA baris id ini ──
					$this->db->update('request_payment', [
						'tanggal' => $tanggal_pembayaran,
						'status'  => 'approve checker'
					], [
						'id' => $pk_row->id
					]);

					if (strpos((string) $pk_row->tipe, 'ros_') === 0) {
						$this->db->update('tr_ros_payment', [
							'status'      => 'approve checker',
							'modified_by' => $this->auth->user_id(),
							'modified_on' => date('Y-m-d H:i:s'),
						], [
							'id_request_payment' => $pk_row->id,
							'status'             => 'diajukan',
						]);
					}

					// Update status_bayar TOP terkait menjadi 'request_payment'
					$this->_update_status_bayar_top_by_request_payment('id', $pk_row->id);
				} else {
					if ($this->db->get_where('request_payment', ['no_doc' => $key, 'tipe' => 'invoice_dp'])->num_rows()
						|| ($post['kategori_' . $key] ?? '') === 'invoice_dp') {
						$this->db->trans_rollback();
						echo json_encode(['status' => 0, 'msg' => 'Select the DP by request ID. Reload the list.']);
						return;
					}
					$this->db->update('request_payment', [
						'tanggal' => $tanggal_pembayaran,
						'status'  => 'approve checker'
					], [
						'no_doc' => $key
					]);

					// Update status tr_pr_non_po jika tipe Cash
					$this->db->update('tr_pr_non_po', ['sts' => '2'], ['no_non_po' => $key]);

					// Update status_bayar TOP terkait menjadi 'request_payment'
					$this->_update_status_bayar_top_by_request_payment('no_doc', $key);
				}
			}
		}

		if ($this->db->trans_status() === false) {
			$this->db->trans_rollback();
			write_log('Request Payment', 'Edit', 'Process request payment failed', ['pilih' => $pilih], null, 0);

			$valid = 0;
			$msg = 'Please try again later !';
		} else {
			$this->db->trans_commit();
			write_log('Request Payment', 'Edit', 'Process request payment success', $dpChanges ? ['old' => ['pilih' => $pilih], 'new' => ['pilih' => $pilih], 'detail_changes' => $dpChanges] : ['pilih' => $pilih], null, 1);

			$valid = 1;
			$msg = 'Data has been processed !';
		}

		echo json_encode([
			'status' => $valid,
			'msg' => $msg
		]);
	}

	/**
	 * Update status_bayar pada tr_top_po menjadi 'request_payment' berdasarkan
	 * baris request_payment yang diproses. Relasi:
	 *   request_payment.ids = tr_receive_invoice.id  (untuk tipe invoice_*)
	 *   tr_receive_invoice.id_top = tr_top_po.id
	 *
	 * @param string $by     Kolom identifikasi request_payment ('id' atau 'no_doc')
	 * @param mixed  $value  Nilai identifikasi
	 */
	private function _update_status_bayar_top_by_request_payment($by, $value)
	{
		// Ambil baris request_payment yang diproses
		$rp_rows = $this->db
			->select('no_doc, ids, tipe')
			->from('request_payment')
			->where($by, $value)
			->get()
			->result();

		if (empty($rp_rows)) {
			return;
		}

		foreach ($rp_rows as $rp) {
			// Hanya tipe invoice PO yang terhubung ke tr_receive_invoice -> tr_top_po
			if (strpos((string) $rp->tipe, 'invoice_') !== 0) {
				continue;
			}

			$id_ri = !empty($rp->ids) ? $rp->ids : $rp->no_doc;
			$ri = $this->db
				->select('id_top')
				->from('tr_receive_invoice')
				->where('id', $id_ri)
				->get()
				->row();

			if ($ri && !empty($ri->id_top)) {
				$this->db->update('tr_top_po', ['status_bayar' => 'request_payment'], ['id' => $ri->id_top]);
			}
		}
	}

	public function reset_choosed_req_payment()
	{
		$this->db->trans_begin();

		$this->db->from('tr_added_req_payment');
		$this->db->where('no_doc IS NOT NULL');
		$this->db->delete();

		if ($this->db->trans_status() === false) {
			$this->db->trans_rollback();
		} else {
			$this->db->trans_commit();
		}
	}

	public function copy_to_payment()
	{
		$this->Request_payment_model->copy_to_payment();
	}

	public function reject_req_payment()
	{
		$list_added_req_payment = $this->Request_payment_model->list_added_req_payment();

		$reject_reason = $this->input->post('reject_reason');

		$this->db->trans_begin();

		if (count($list_added_req_payment ?? []) > 0) {
			foreach ($list_added_req_payment as $item) {
				if ($item->tipe == 'Kasbon') {
					$data_reject = [
						'status' => '9',
						'st_reject' => $reject_reason
					];

					$update_reject_kasbon = $this->db->update('tr_kasbon', $data_reject, ['no_doc' => $item->no_doc]);
					if (!$update_reject_kasbon) {
						$this->db->trans_rollback();

						print_r($this->db->last_query());
						exit;
					}
				}

				if ($item->tipe == 'Transport') {
					$data_reject = [
						'status' => '9',
						'st_reject' => $reject_reason
					];

					$update_reject_transport = $this->db->update('tr_transport_req', $data_reject, ['no_doc' => $item->no_doc]);
					if (!$update_reject_transport) {
						$this->db->trans_rollback();

						print_r($this->db->last_query());
						exit;
					}
				}

				if ($item->tipe == 'Expense') {
					$data_reject = [
						'status' => '9',
						'st_reject' => $reject_reason
					];

					$update_reject_expense = $this->db->update('tr_expense', $data_reject, ['no_doc' => $item->no_doc]);
					if (!$update_reject_expense) {
						$this->db->trans_rollback();

						print_r($this->db->last_query());
						exit;
					}
				}

				if ($item->tipe == 'Periodik') {
					$data_reject = [
						'status' => '9',
						'sts_reject' => '1',
						'reject_ket' => $reject_reason
					];

					$update_reject_periodik = $this->db->update('tr_pengajuan_rutin', $data_reject, ['no_doc' => $item->no_doc]);
					if (!$update_reject_periodik) {
						$this->db->trans_rollback();

						print_r($this->db->last_query());
						exit;
					}
				}

				if ($this->db->trans_status() === false) {
					$this->db->trans_rollback();

					$valid = 0;
					$msg = 'Please try again later !';
				} else {
					$this->db->trans_commit();

					$valid = 1;
					$msg = 'Data has been rejected !';
				}

				$response = [
					'status' => $valid,
					'msg' => $msg
				];

				echo json_encode($response);
			}
		} else {
			$valid = 0;
			$msg = 'No request payment data selected yet!';

			$response = [
				'status' => $valid,
				'msg' => $msg
			];

			echo json_encode($response);
		}
	}

	public function download_excel_request_payment()
	{
		write_log('Request Payment', 'Download Excel Request Payment', 'Download Excel Request Payment', null, null, 1);
		require_once APPPATH . 'libraries/PHPExcel.php';
		
		$objPHPExcel = new PHPExcel();
		$objPHPExcel->setActiveSheetIndex(0);
		$sheet = $objPHPExcel->getActiveSheet();
		$sheet->setTitle('Request Payment');

		$sheet->setCellValue('A1', '#');
		$sheet->setCellValue('B1', 'Document No.');
		$sheet->setCellValue('C1', 'Request By');
		$sheet->setCellValue('D1', 'Date');
		$sheet->setCellValue('E1', 'Keperluan');
		$sheet->setCellValue('F1', 'Category');
		$sheet->setCellValue('G1', 'Request Value');

		$list_all_request_payment = $this->Request_payment_model->list_all_request_payment();

		$row = 2;
		$no = 0;
		foreach ($list_all_request_payment as $item) {
			$no++;
			$nmuser = $item->request_by;
			
			if ($item->kategori == 'Kasbon') {
				$get_kasbon = $this->db->get_where('tr_kasbon', array('no_doc' => $item->no_dokumen))->row();
				$check_detail = $this->db->get_where('tr_pr_detail_kasbon', ['id_kasbon' => $item->no_dokumen])->result();
				if (count($check_detail ?? []) > 0 && !empty($get_kasbon)) {
					if ($get_kasbon->tipe_pr == 'pr departemen') {
						$this->db->select('b.nm_lengkap');
						$this->db->from('rutin_non_planning_header a');
						$this->db->join('users b', 'b.id_user = a.created_by');
						$this->db->where('a.no_pr', $get_kasbon->id_pr);
						$get_single_detail = $this->db->get()->row();
						if(!empty($get_single_detail)) {
							$nmuser = $get_single_detail->nm_lengkap;
						}
					}

					if ($get_kasbon->tipe_pr == 'pr stok') {
						$this->db->select('b.nm_lengkap');
						$this->db->from('material_planning_base_on_produksi a');
						$this->db->join('users b', 'b.id_user = a.created_by');
						$this->db->where('a.no_pr', $get_kasbon->id_pr);
						$get_single_detail = $this->db->get()->row();
						if(!empty($get_single_detail)) {
							$nmuser = $get_single_detail->nm_lengkap;
						}
					}
				}
			}

			$sheet->setCellValue('A' . $row, $no);
			$sheet->setCellValue('B' . $row, $item->no_surat);
			$sheet->setCellValue('C' . $row, $nmuser);
			$sheet->setCellValue('D' . $row, date('d F Y', strtotime((string) $item->tanggal)));
			$sheet->setCellValue('E' . $row, $item->keperluan);
			$sheet->setCellValue('F' . $row, $item->kategori);
			$sheet->setCellValue('G' . $row, $item->nilai_pengajuan);

			$row++;
		}

		if (ob_get_length()) {
			ob_clean();
		}
		
		header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
		header('Content-Disposition: attachment;filename="Request Payment (' . date('d-m-Y') . ').xlsx"');
		header('Cache-Control: max-age=0');
		
		$objWriter = PHPExcel_IOFactory::createWriter($objPHPExcel, 'Excel2007');
		$objWriter->save('php://output');
		exit;
	}

	public function print_cash($id)
	{
		$get_data_cash = $this->db->get_where('tr_pr_non_po', ['id' => $id])->row();
		if (!$get_data_cash) {
			$get_data_cash = $this->db->get_where('tr_pr_non_po', ['no_non_po' => $id])->row();
		}
		$get_v_req_payment = $this->db->get_where('v_request_payment', ['id' => $id])->row();
		if (!$get_v_req_payment && $get_data_cash) {
			$get_v_req_payment = $this->db->get_where('request_payment', ['no_doc' => $get_data_cash->no_non_po])->row();
		}

		if (!empty($get_data_cash)) {
			if ($get_data_cash->jenis_pr == 'pr departemen') {
				$this->db->select('a.document as raw_file, a.no_pr as no_doc');
				$this->db->from('rutin_non_planning_header a');
				$this->db->where('a.no_pr', $get_data_cash->no_pr);
				$get_doc_pr = $this->db->get()->row();
			} elseif ($get_data_cash->jenis_pr == 'pr asset') {
				$this->db->select('a.dokument_pendukung as raw_file, a.no_pr as no_doc');
				$this->db->from('tran_pr_header a');
				$this->db->where('a.no_pr', $get_data_cash->no_pr);
				$get_doc_pr = $this->db->get()->row();
			} else {
				$this->db->select('a.upload_file as raw_file, a.no_pr as no_doc');
				$this->db->from('material_planning_base_on_produksi a');
				$this->db->where('a.no_pr', $get_data_cash->no_pr);
				$get_doc_pr = $this->db->get()->row();
			}

			if ($get_doc_pr) {
				$raw_file = trim((string) ($get_doc_pr->raw_file ?? ''));
				if ($raw_file === '') {
					$get_doc_pr->doc_file = '';
				} elseif (file_exists(FCPATH . $raw_file)) {
					$get_doc_pr->doc_file = $raw_file;
				} elseif (file_exists(FCPATH . 'uploads/pr/' . $raw_file)) {
					$get_doc_pr->doc_file = 'uploads/pr/' . $raw_file;
				} else {
					$get_doc_pr->doc_file = 'assets/pr/' . $raw_file;
				}
			}
		} else {
			$get_doc_pr = null;
		}

		$data = [
			'data_pr' => $get_data_cash,
			'v_req_payment' => $get_v_req_payment,
			'doc_pr' => $get_doc_pr
		];

		$this->load->view('print_cash', $data);
	}

	public function form_request_payment()
	{
		$id_receive = $this->input->post('id_receive');
		$tipe       = $this->input->post('tipe'); // 'dp', 'import', 'local'

		if (empty($id_receive) || empty($tipe)) {
			echo "<div class='alert alert-warning'>Invalid data.</div>";
			return;
		}

		// Ambil data dari tabel receive yang sesuai
		if ($tipe === 'dp') {
			$data_receive = $this->db->get_where('tr_receive_invoice_dp', ['id' => $id_receive])->row_array();
			$tipe_label   = 'Invoice DP';
			$tipe_rp      = 'invoice_dp';
		} else {
			$data_receive = $this->db->get_where('tr_receive_invoice_imp_lok', ['id' => $id_receive])->row_array();
			$tipe_label   = 'Invoice ' . ucfirst((string) $tipe);
			$tipe_rp      = 'invoice_' . $tipe;
		}

		if (empty($data_receive)) {
			echo "<div class='alert alert-warning'>Receive data not found.</div>";
			return;
		}

		// Cek apakah sudah pernah request payment
		$cek_rp = $this->db->get_where('request_payment', [
			'no_doc' => $id_receive,
			'tipe'   => $tipe_rp
		])->row_array();

		if (!empty($cek_rp)) {
			echo "<div class='alert alert-warning'>A payment request for this invoice has already been created.</div>";
			return;
		}

		// Ambil data PO
		$data_po = $this->db->get_where('tr_purchase_order', ['no_po' => $data_receive['no_po']])->row_array();

		// Ambil supplier
		$get_supplier = $this->db->get_where('new_supplier', [
			'kode_supplier' => $data_po['id_suplier'] ?? ''
		])->row_array();

		// Hitung jumlah yang akan direquest
		// Untuk DP: value_dp, untuk Import/Local: sisa_nilai
		$jumlah = ($tipe === 'dp')
			? (float)($data_receive['value_dp']    ?? 0)
			: (float)($data_receive['sisa_nilai']  ?? 0);

		// Tambahkan PPN
		$jumlah_total = $jumlah + (float)($data_receive['nilai_ppn'] ?? 0);

		$this->template->set('data_receive',  $data_receive);
		$this->template->set('data_po',       $data_po);
		$this->template->set('get_supplier',  $get_supplier);
		$this->template->set('tipe',          $tipe);
		$this->template->set('tipe_label',    $tipe_label);
		$this->template->set('tipe_rp',       $tipe_rp);
		$this->template->set('jumlah',        $jumlah);
		$this->template->set('jumlah_total',  $jumlah_total);
		$this->template->render('form_request_payment');
	}

	public function save_request_po()
	{
		$id_receive = $this->input->post('id_receive');
		$tipe_rp    = $this->input->post('tipe_rp');   // 'invoice_dp', 'invoice_import', 'invoice_local'
		$tipe       = $this->input->post('tipe');       // 'dp', 'import', 'local'

		if (empty($id_receive) || empty($tipe_rp)) {
			echo json_encode(['status' => 0, 'message' => 'Invalid data.']);
			return;
		}

		if ($tipe === 'dp' || $tipe_rp === 'invoice_dp') {
			echo json_encode(['status' => 0, 'message' => 'Submit DP invoices from Receive Invoice to verify the current PO term.']);
			return;
		}

		// Cek duplikat
		$cek = $this->db->get_where('request_payment', [
			'no_doc' => $id_receive,
			'tipe'   => $tipe_rp
		])->row();
		if ($cek) {
			echo json_encode(['status' => 0, 'message' => 'The request payment has already been created.']);
			return;
		}

		// Ambil data receive
		$tabel_receive = ($tipe === 'dp') ? 'tr_receive_invoice_dp' : 'tr_receive_invoice_imp_lok';
		$data_receive  = $this->db->get_where($tabel_receive, ['id' => $id_receive])->row_array();

		if (empty($data_receive)) {
			echo json_encode(['status' => 0, 'message' => 'Receive data not found.']);
			return;
		}

		// Ambil data PO untuk supplier
		$data_po      = $this->db->get_where('tr_purchase_order', ['no_po' => $data_receive['no_po']])->row_array();
		$get_supplier = $this->db->get_where('new_supplier', [
			'kode_supplier' => $data_po['id_suplier'] ?? ''
		])->row_array();

		// Jumlah yang direquest
		$jumlah = ($tipe === 'dp')
			? (float)($data_receive['value_dp']   ?? 0)
			: (float)($data_receive['sisa_nilai'] ?? 0);
		$jumlah_total = $jumlah + (float)($data_receive['nilai_ppn'] ?? 0);

		// Handle upload dokumen
		$link_doc = null;
		if (!empty($_FILES['link_doc']['name'])) {
			$upload_path = FCPATH . 'assets/expense/';
			if (!is_dir($upload_path)) {
				mkdir($upload_path, 0755, true);
			}
			$this->load->library('upload', [
				'upload_path'   => $upload_path,
				'allowed_types' => 'pdf|jpg|jpeg|png',
				'max_size'      => 5120,
				'encrypt_name'  => true
			]);
			if ($this->upload->do_upload('link_doc')) {
				$link_doc = $this->upload->data('file_name');
			}
		}

		$get_user = $this->db->get_where('users', ['id_user' => $this->auth->user_id()])->row_array();

		$data_insert = [
			'no_doc'     => (string)$id_receive,      // id dari tabel receive
			'nama'       => $get_user['nm_lengkap'] ?? $this->auth->user_name(),
			'tgl_doc'    => $data_receive['invoice_date'],
			'keperluan'  => $this->input->post('keperluan'),
			'tipe'       => $tipe_rp,                 // 'invoice_dp' / 'invoice_import' / 'invoice_local'
			'jumlah'     => $jumlah_total,
			'status'     => 0,
			'tanggal'    => $this->input->post('tanggal'),
			'currency'   => $data_receive['currency'],
			'bank_id'    => $data_receive['bank'],
			'accnumber'  => $data_receive['no_bank'],
			'accname'    => $data_receive['nm_acc_bank'],
			'bank_name'  => $data_receive['bank'],
			'ids'        => (string)$id_receive,
			'link_doc'   => $link_doc,
			'admin_bank' => 0,
			'total_pph'  => 0,
			'nm_supplier' => $get_supplier['nama'] ?? '-',
			'id_supplier' => $data_po['id_suplier'] ?? null,
			'created_by' => $this->auth->user_name(),
			'created_on' => date('Y-m-d H:i:s'),
		];

		$this->db->trans_begin();

		$this->db->insert('request_payment', $data_insert);

		if ($this->db->trans_status() === false) {
			$this->db->trans_rollback();
			echo json_encode(['status' => 0, 'message' => 'Failed to save the request payment.']);
		} else {
			$this->db->trans_commit();
			echo json_encode(['status' => 1, 'message' => 'Request payment created successfully.']);
		}
	}
}
