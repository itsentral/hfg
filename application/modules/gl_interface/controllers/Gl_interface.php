<?php
if (!defined('BASEPATH')) {
    exit('No direct script access allowed');
}

class Gl_interface extends Admin_Controller
{
    protected $viewPermission   = 'Gl_interface.View';
    protected $managePermission = 'Gl_interface.Manage';

    public function __construct()
    {
        parent::__construct();
        $this->load->model('gl_interface/Gl_interface_model');
        $this->load->model('gl_interface/Gl_interface_posting_model', 'gl_posting');
        $this->template->title('GL Interface');
        $this->template->page_icon('fa fa-exchange');
        date_default_timezone_set('Asia/Bangkok');
    }

    // ─── INDEX ────────────────────────────────────────────────────────
    public function index()
    {
        $this->auth->restrict($this->viewPermission);
        $this->template->title('GL Interface');
        $this->template->set('transaction_types', array_column($this->Gl_interface_model->get_jenis_transaksi_list(), 'jenis_transaksi'));
        $this->template->render('index');
    }

    // ─── SERVER-SIDE DATATABLE ────────────────────────────────────────
    public function data()
    {
        $this->auth->restrict($this->viewPermission);

        $search   = $this->input->post('search')['value'] ?? '';
        $jenis_tr = $this->input->post('jenis_transaksi') ?? '';
        $status   = $this->input->post('filter_status') ?? '';
        $start    = (int) ($this->input->post('start') ?? 0);
        $length   = (int) ($this->input->post('length') ?? 25);
        $draw     = (int) ($this->input->post('draw') ?? 1);

        $result = $this->Gl_interface_model->get_datatable($search, $jenis_tr, $status, $start, $length);

        echo json_encode([
            'draw'            => $draw,
            'recordsTotal'    => $result['total'],
            'recordsFiltered' => $result['filtered'],
            'data'            => $result['data'],
        ]);
    }

    // ─── DETAIL (AJAX — for quick peek) ─────────────────────────────
    public function detail($id)
    {
        $this->auth->restrict($this->viewPermission);

        $header  = $this->Gl_interface_model->get_header($id);
        $details = $this->Gl_interface_model->get_details($id);

        echo json_encode([
            'status'  => $header ? 1 : 0,
            'header'  => $header,
            'details' => $details,
        ]);
    }

    // ─── VIEW PAGE (preview sebelum posting) ─────────────────────────
    public function view($id)
    {
        $this->auth->restrict($this->viewPermission);

        $header  = $this->Gl_interface_model->get_header($id);
        if (empty($header)) {
            show_404();
            return;
        }

        $details = $this->Gl_interface_model->get_details($id);

        $this->template->set('header', $header);
        $this->template->set('details', $details);
        $this->template->title('View GL Interface — ' . $header['nomor']);
        $this->template->render('view');
    }

    public function post()
    {
        $this->auth->restrict($this->managePermission);
        $result = $this->gl_posting->post($this->input->post('id'));
        $this->json_response($result);
    }

    public function post_batch()
    {
        $this->auth->restrict($this->managePermission);
        $ids = $this->input->post('ids');
        if (!is_array($ids) || !$ids) {
            $this->json_response(['status' => 0, 'pesan' => 'No data selected']);
            return;
        }

        $success = 0;
        $errors = [];
        foreach (array_unique(array_filter($ids, 'is_scalar')) as $id) {
            $result = $this->gl_posting->post($id);
            if ($result['status']) {
                $success++;
            } else {
                $errors[] = $id . ': ' . $result['pesan'];
            }
        }

        $this->json_response([
            'status' => $success > 0 ? 1 : 0,
            'pesan' => 'Success: ' . $success . ', Failed: ' . count($errors),
            'errors' => $errors,
        ]);
    }

    private function json_response(array $result)
    {
        $this->output->set_content_type('application/json')->set_output(json_encode($result));
    }

    // ─── JENIS TRANSAKSI LIST (for filter dropdown) ─────────────────
    public function get_jenis_list()
    {
        $rows = $this->Gl_interface_model->get_jenis_transaksi_list();
        $list = array_column($rows ?? [], 'jenis_transaksi');
        echo json_encode($list);
    }

}
