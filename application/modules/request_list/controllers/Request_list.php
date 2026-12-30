<?php
defined('BASEPATH') or exit('No direct script access allowed');

class Request_list extends Admin_Controller
{
    protected $viewPermission   = 'Request_List.View';
    protected $managePermission = 'Request_List.Manage';

    // Deklarasi property (#8)
    protected $id_user;
    protected $username;
    protected $datetime;

    public function __construct()
    {
        parent::__construct();
        $this->load->model('request_list/Request_list_model');
        $this->template->title('Request List');
        $this->template->page_icon('fa fa-clipboard-check');

        date_default_timezone_set('Asia/Bangkok');

        $this->id_user  = $this->auth->user_id();
        $this->username = $this->auth->nama();
        $this->datetime = date('Y-m-d H:i:s');
    }

    // ---------------------------------------------------------------
    // INDEX
    // ---------------------------------------------------------------

    public function index()
    {
        $this->auth->restrict($this->viewPermission);
        $this->template->render('index');
    }

    // ---------------------------------------------------------------
    // DATATABLES SERVER-SIDE
    // ---------------------------------------------------------------

    public function data_side()
    {
        $this->auth->restrict($this->viewPermission);

        // #5: Pakai CI input class bukan $_REQUEST
        $search_param = $this->input->get_post('search', TRUE); // TRUE = xss_clean
        $search = (is_array($search_param) && isset($search_param['value'])) ? $search_param['value'] : '';
        $start     = (int) $this->input->get_post('start', TRUE);
        $length    = (int) $this->input->get_post('length', TRUE);
        $draw      = (int) $this->input->get_post('draw', TRUE);

        // Order column & direction dari nested array — fallback manual
        $order_col = isset($_REQUEST['order'][0]['column']) ? (int) $_REQUEST['order'][0]['column'] : 1;
        $order_dir = isset($_REQUEST['order'][0]['dir']) ? $_REQUEST['order'][0]['dir'] : 'desc';

        // #1: Whitelist order_dir — prevent SQL injection
        $order_dir = in_array(strtolower((string) $order_dir), array('asc', 'desc')) ? strtolower((string) $order_dir) : 'desc';

        $col_map = array(
            1 => 'h.spk_no',
            2 => 'h.tgl_spk',
            3 => 'h.shift_names',
            4 => 'h.status',
            5 => 'detail_count'
        );
        $order_by = isset($col_map[$order_col]) ? $col_map[$order_col] : 'h.created_at';

        // Filter status tab: waiting (default), released, closed, all (sinkron dengan SPK Material)
        $status_filter = $this->input->get_post('status_filter', TRUE);
        if (!in_array($status_filter, array('waiting', 'released', 'closed', 'all'))) {
            $status_filter = 'waiting';
        }

        $rows       = $this->Request_list_model->get_spk_list($search, $start, $length, $order_by, $order_dir, $status_filter);
        $totalData  = $this->Request_list_model->count_spk_filtered($search, $status_filter);
        $counts     = $this->Request_list_model->get_status_counts();

        $data = array();
        $no   = $start + 1;

        foreach ($rows as $row) {
            // Mengikuti status langsung dari database
            $display_status = $row['status'];

            // Menentukan warna badge berdasarkan nilai di database
            switch ($display_status) {
                case 'Material Requested':
                    $badge_class = 'bg-warning text-dark';
                    break;
                case 'Material On Load':
                    $badge_class = 'bg-info text-dark';
                    break;
                case 'Material Confirmed':
                    $badge_class = 'bg-success';
                    break;
                case 'Released':
                    $badge_class = 'bg-success';
                    break;
                case 'Cancelled':
                    $badge_class = 'bg-danger';
                    break;
                default:
                    $badge_class = 'bg-dark';
                    break;
            }

            $scan_count = (int) (isset($row['scanned_pack_count']) ? $row['scanned_pack_count'] : 0);
            $scan_info  = $scan_count > 0
                ? ' <span class="badge bg-light text-primary border border-primary ms-1" title="Number of packs scanned to PRT">' . $scan_count . ' Pack PRT</span>'
                : '';

            $pr_badge = '';
            if (isset($row['pr_status_draft']) && $row['pr_status_draft'] !== null) {
                if ((int) $row['pr_status_draft'] === 0) {
                    $pr_badge = '<div class="mt-1"><span class="badge bg-dark border border-secondary text-white" title="Production Report Completed (Final)"><i class="fa fa-check-circle text-success me-1"></i>PR Closed</span></div>';
                } elseif ((int) $row['pr_status_draft'] === 1) {
                    $pr_badge = '<div class="mt-1"><span class="badge bg-warning text-dark border border-secondary" title="Production Report Draft (In Progress)"><i class="fa fa-cogs me-1"></i>PR In Progress</span></div>';
                }
            }

            $status_html = "<span class='badge rounded-pill " . $badge_class . "'>" . htmlspecialchars((string) $display_status) . "</span>" . $scan_info . $pr_badge;

            // --- ACTION: Tombol Inline Langsung di Semua Tab ---
            $spk_esc = htmlspecialchars((string) $row['spk_no'], ENT_QUOTES, 'UTF-8');
            $spk_url = rawurlencode((string) $row['spk_no']);
            $spk_id  = (int) ($row['id'] ?? 0);
            $actions = array();
            $actions[] = '<a href="' . site_url('request_list/view_spk_coil') . '?spk_no=' . $spk_url . '&id=' . $spk_id . '" class="btn btn-sm btn-info text-white text-nowrap" title="View Detail">'
                . '<i class="fa fa-eye me-1"></i> View Detail</a>';
            $actions[] = '<a href="' . site_url('spk_material/print_pdf') . '?spk_no=' . $spk_url . '&id=' . $spk_id . '" target="_blank" class="btn btn-sm btn-secondary text-nowrap" title="Print SPK">'
                . '<i class="fa fa-print me-1"></i> Print SPK</a>';

            $aksi = '<div class="d-flex justify-content-center align-items-center gap-1 flex-wrap" style="min-width: 190px;">'
                . implode('', $actions ?? [])
                . '</div>';

            $data[] = array(
                "<div class='text-center'>" . $no . "</div>",
                $spk_esc,
                date('d/m/Y', strtotime((string) $row['tgl_spk'])),
                htmlspecialchars(isset($row['shift_names']) ? $row['shift_names'] : ''),
                "<div class='text-center'>" . $status_html . "</div>",
                "<div class='text-center'>" . (isset($row['detail_count']) ? $row['detail_count'] : 0) . "</div>",
                $aksi, // Sudah termasuk text-center dari wrapper flex container
            );
            $no++;
        }

        echo json_encode(array(
            'draw'            => $draw,
            'recordsTotal'    => $totalData,
            'recordsFiltered' => $totalData,
            'data'            => $data,
            'counts'          => $counts,
        ));
    }

    // ---------------------------------------------------------------
    // VIEW SPK COIL DETAIL
    // ---------------------------------------------------------------

    public function view_spk_coil($spk_no = null)
    {
        $this->auth->restrict($this->viewPermission);
        $spk_no = $this->input->get('spk_no') ?? rawurldecode((string) $spk_no);

        if ($spk_no === '') {
            $this->session->set_flashdata('error', 'SPK number not found.');
            redirect('request_list');
            return;
        }

        $id_spk = (int) $this->input->get('id');
        $detail = $this->Request_list_model->get_spk_detail_for_view($spk_no, $id_spk ?: null);

        if (!$detail) {
            $this->session->set_flashdata('error', 'SPK ' . htmlspecialchars((string) $spk_no) . ' not found.');
            redirect('request_list');
            return;
        }

        $data['spk']               = $detail['spk'];
        $data['details']           = $detail['details'];
        $data['scan_pack_history'] = $this->Request_list_model->get_spk_scan_pack_history($spk_no, (int) $detail['spk']['id']);

        $this->template->render('view_spk_coil', $data);
    }

    // ---------------------------------------------------------------
    // CREATE / MANAGE SPK COIL
    // ---------------------------------------------------------------

    public function create_spk_coil($spk_no = null)
    {
        $spk_no = $this->input->get('spk_no') ?? rawurldecode((string) $spk_no);
        $id_spk = (int) $this->input->get('id');
        $this->auth->restrict($this->managePermission);

        if (!$spk_no) {
            $this->session->set_flashdata('error', 'Invalid SPK No.');
            redirect('request_list');
        }

        // Get SPK details
        $spk_data = $this->Request_list_model->get_spk_with_details($spk_no, $id_spk ?: null);

        if (!$spk_data) {
            $this->session->set_flashdata('error', 'SPK not found.');
            redirect('request_list');
        }

        // Validate status — allow creation if status is 'Material Requested' or 'Material On Load'
        $valid_statuses = array('Material Requested', 'Material On Load');
        if (!in_array($spk_data['header']['status'], $valid_statuses ?? [])) {
            $this->session->set_flashdata('error', 'SPK Coil cannot be managed/created for this SPK because of its status: ' . $spk_data['header']['status']);
            redirect('request_list');
        }

        $saved_spk_coils = $this->Request_list_model->get_saved_spk_coils_grouped($spk_no, $id_spk ?: null);

        $data['spk_no']          = $spk_no;
        $data['header']          = $spk_data['header'];
        $data['products']        = $spk_data['products'];
        $data['saved_spk_coils'] = $saved_spk_coils;

        $this->template->render('form_create_spk_coil', $data);
    }

    // ---------------------------------------------------------------
    // AJAX: GET SAVED SPK COILS FOR A SPK MATERIAL
    // ---------------------------------------------------------------

    public function get_saved_spk_coils($spk_no = null)
    {
        $spk_no = $this->input->get('spk_no') ?? rawurldecode((string) $spk_no);
        $id_spk = (int) $this->input->get('id');
        $this->auth->restrict($this->viewPermission);

        if (!$spk_no || !$this->Request_list_model->get_active_spk_header($spk_no, false, $id_spk ?: null)) {
            return $this->_json(array('status' => 0, 'message' => 'SPK No is required.'));
        }

        $saved_spk_coils = $this->Request_list_model->get_saved_spk_coils_grouped($spk_no, $id_spk ?: null);

        return $this->_json(array(
            'status' => 1,
            'data'   => $saved_spk_coils
        ));
    }

    // ---------------------------------------------------------------
    // AJAX: DELETE SPK COIL
    // ---------------------------------------------------------------

    public function delete_spk_coil()
    {
        $this->auth->restrict($this->managePermission);

        $request_id = $this->input->post('request_id');

        if (!$request_id) {
            return $this->_json(array('status' => 0, 'message' => 'Invalid Request ID.'));
        }

        $res = $this->Request_list_model->delete_spk_coil_by_id($request_id);

        if ($res['status']) {
            write_log('Request List', 'Delete SPK Coil', 'Delete SPK Coil success ID: ' . $request_id, array('request_id' => $request_id), null, 1);
            return $this->_json(array(
                'status'  => 1,
                'message' => $res['message'],
                'spk_no'  => isset($res['spk_no']) ? $res['spk_no'] : ''
            ));
        } else {
            write_log('Request List', 'Delete SPK Coil', 'Delete SPK Coil failed ID: ' . $request_id, array('request_id' => $request_id), null, 0);
            return $this->_json(array(
                'status'  => 0,
                'message' => $res['message']
            ));
        }
    }

    // ---------------------------------------------------------------
    // AJAX: DELETE SINGLE COIL ITEM FROM SPK COIL
    // ---------------------------------------------------------------

    public function delete_spk_coil_item()
    {
        $this->auth->restrict($this->managePermission);

        $detail_id = $this->input->post('detail_id');

        if (!$detail_id) {
            return $this->_json(array('status' => 0, 'message' => 'Invalid Detail ID.'));
        }

        $res = $this->Request_list_model->delete_spk_coil_detail_item($detail_id);

        if ($res['status']) {
            write_log('Request List', 'Delete SPK Coil', 'Delete SPK Coil success ID: ' . $request_id, array('request_id' => $request_id), null, 1);
            return $this->_json(array(
                'status'  => 1,
                'message' => $res['message'],
                'spk_no'  => isset($res['spk_no']) ? $res['spk_no'] : ''
            ));
        } else {
            write_log('Request List', 'Delete SPK Coil', 'Delete SPK Coil failed ID: ' . $request_id, array('request_id' => $request_id), null, 0);
            return $this->_json(array(
                'status'  => 0,
                'message' => $res['message']
            ));
        }
    }

    // ---------------------------------------------------------------
    // AJAX: ADD COILS TO EXISTING SPK COIL
    // ---------------------------------------------------------------

    public function add_coils_to_spkc()
    {
        $this->auth->restrict($this->managePermission);

        $request_id = $this->input->post('request_id');
        $coils      = $this->input->post('coils');

        if (!$request_id) {
            return $this->_json(array('status' => 0, 'message' => 'Invalid Request ID.'));
        }

        if (empty($coils) || !is_array($coils)) {
            return $this->_json(array('status' => 0, 'message' => 'At least 1 coil must be selected.'));
        }

        $res = $this->Request_list_model->add_coils_to_spkc($request_id, $coils);

        if ($res['status']) {
            write_log('Request List', 'Delete SPK Coil', 'Delete SPK Coil success ID: ' . $request_id, array('request_id' => $request_id), null, 1);
            return $this->_json(array(
                'status'  => 1,
                'message' => $res['message'],
                'spk_no'  => isset($res['spk_no']) ? $res['spk_no'] : ''
            ));
        } else {
            write_log('Request List', 'Delete SPK Coil', 'Delete SPK Coil failed ID: ' . $request_id, array('request_id' => $request_id), null, 0);
            return $this->_json(array(
                'status'  => 0,
                'message' => $res['message']
            ));
        }
    }

    // ---------------------------------------------------------------
    // AJAX: GET AVAILABLE COILS
    // ---------------------------------------------------------------

    public function get_available_coils($id_material = null)
    {
        $this->auth->restrict($this->viewPermission);

        if (!$id_material) {
            return $this->_json(array('status' => 0, 'message' => 'Invalid Material ID.'));
        }

        $spk_no = $this->input->get('spk_no', TRUE);

        $id_spk = (int) $this->input->get('id');
        if (empty($spk_no) || !$this->Request_list_model->get_active_spk_header($spk_no, false, $id_spk ?: null)) {
            return $this->_json(array('status' => 0, 'message' => 'Invalid SPK No.'));
        }

        $coils = $this->Request_list_model->get_available_coils($id_material, $spk_no);

        // Group by source_type
        $grouped = array(
            'gudang_coil' => array(),
            'wip'         => array()
        );

        foreach ($coils as $coil) {
            if ($coil['source_type'] == 1) {
                $grouped['gudang_coil'][] = $coil;
            } elseif ($coil['source_type'] == 4) {
                $grouped['wip'][] = $coil;
            }
        }

        return $this->_json(array(
            'status' => 1,
            'data'   => $grouped,
            'total_gudang_coil' => count($grouped['gudang_coil'] ?? []),
            'total_wip'         => count($grouped['wip'] ?? [])
        ));
    }

    // ---------------------------------------------------------------
    // AJAX: GET AVAILABLE PACKS BY MATERIAL (pack-based)
    // ---------------------------------------------------------------

    public function get_available_packs($id_material = null)
    {
        $this->auth->restrict($this->viewPermission);

        if (!$id_material) {
            return $this->_json(array('status' => 0, 'message' => 'Invalid Material ID.'));
        }

        $spk_no = $this->input->get('spk_no', TRUE);
        $id_spk = (int) $this->input->get('id');
        if (empty($spk_no) || !$this->Request_list_model->get_active_spk_header($spk_no, false, $id_spk ?: null)) {
            return $this->_json(array('status' => 0, 'message' => 'Invalid SPK No.'));
        }

        $packs = $this->Request_list_model->get_available_packs_by_material($id_material, $spk_no);

        return $this->_json(array('status' => 1, 'data' => $packs));
    }

    // ---------------------------------------------------------------
    // AJAX: GET COILS IN PACK (for detail modal)
    // ---------------------------------------------------------------

    public function get_pack_coils_detail($id_pack = null)
    {
        $this->auth->restrict($this->viewPermission);

        if (!$id_pack) {
            return $this->_json(array('status' => 0, 'message' => 'Invalid Pack ID.'));
        }

        $id_material = $this->input->get('id_material', TRUE);
        $coils = $this->Request_list_model->get_coils_in_pack((int) $id_pack, $id_material ?: null);

        return $this->_json(array('status' => 1, 'data' => $coils));
    }

    // ---------------------------------------------------------------
    // SAVE SPK COIL
    // ---------------------------------------------------------------

    public function save_spk_coil()
    {
        $this->auth->restrict($this->managePermission);

        $spk_no = $this->input->post('spk_no');
        $id_spk = (int) $this->input->post('id_spk');
        $packs  = $this->input->post('packs'); // Array of { id_pack, pack_code, id_material, assigned_request_id }

        // Basic validation
        if (empty($spk_no)) {
            return $this->_json(array('status' => 0, 'message' => 'SPK No is required.'));
        }

        if (empty($packs) || !is_array($packs)) {
            return $this->_json(array('status' => 0, 'message' => 'At least 1 pack must be selected.'));
        }

        // Validate the exact SPK selected by the form.
        $spk_data = $id_spk ? $this->Request_list_model->get_spk_with_details($spk_no, $id_spk) : null;
        if (!$spk_data) {
            return $this->_json(array('status' => 0, 'message' => 'SPK not found.'));
        }

        $valid_statuses = array('Material Requested', 'Material On Load');
        if (!in_array($spk_data['header']['status'], $valid_statuses ?? [])) {
            return $this->_json(array('status' => 0, 'message' => 'SPK Coil cannot be created for this SPK because of its status: ' . $spk_data['header']['status']));
        }

        // Load all coils from selected packs
        $all_coils = array();
        $old_requests_to_check = array();

        foreach ($packs as $pack) {
            $id_pack     = isset($pack['id_pack']) ? (int) $pack['id_pack'] : 0;
            $pack_code   = isset($pack['pack_code']) ? $pack['pack_code'] : '';
            $id_material = isset($pack['id_material']) ? $pack['id_material'] : null;
            $assigned_req_id = isset($pack['assigned_request_id']) ? $pack['assigned_request_id'] : '';

            if (!$id_pack) continue;

            // Get coils in this pack for this material
            $coils = $this->Request_list_model->get_coils_in_pack($id_pack, $id_material);

            foreach ($coils as $coil) {
                $all_coils[] = array(
                    'id_coil'        => $coil['id'],
                    'id_pack'        => $id_pack,
                    'pack_code'      => $pack_code,
                    'id_material'    => $coil['id_material'],
                    'nm_material'    => $coil['nm_material'],
                    'kode_internal'  => $coil['kode_internal'],
                    'no_coil'        => $coil['no_coil'],
                    'id_gudang'      => $coil['id_gudang'],
                    'kd_gudang'      => $coil['kd_gudang'],
                );
            }

            // Track reassignment if pack was previously assigned
            if (!empty($assigned_req_id)) {
                $old_requests_to_check[] = $assigned_req_id;
            }
        }

        if (empty($all_coils)) {
            return $this->_json(array('status' => 0, 'message' => 'No coils available from the selected pack.'));
        }

        // Server-side validation: check coils still available
        $unavailable = array();
        foreach ($all_coils as $c) {
            $coil_data = $this->Request_list_model->check_coil_available($c['id_coil']);
            if (!$coil_data) {
                $unavailable[] = $c['no_coil'];
            }
        }

        if (!empty($unavailable)) {
            return $this->_json(array(
                'status'  => 0,
                'message' => 'The following coils are no longer available: ' . implode(', ', array_slice($unavailable ?? [], 0, 5))
            ));
        }

        // Lock the current SPK so an old form cannot create a request after a number change.
        $this->db->trans_begin();
        $locked_spk = $this->Request_list_model->get_active_spk_header($spk_no, true, $id_spk);
        if (!$locked_spk || !in_array($locked_spk['status'], $valid_statuses, true)) {
            $this->db->trans_rollback();
            return $this->_json(['status' => 0, 'message' => 'SPK has changed or its status no longer allows a coil request. Reopen the form.']);
        }
        $id_spk = (int) $locked_spk['id'];

        // Generate SPK Coil number
        $spk_coil_no = $this->Request_list_model->generate_spk_coil_no($spk_no, $id_spk);

        // Insert request header
        $header_data = array(
            'spk_no'       => $spk_no,
            'id_spk'       => $id_spk,
            'spk_coil_no'  => $spk_coil_no,
            'request_date' => $this->datetime,
            'status'       => 'Material On Load',
            'created_by'   => $this->id_user,
            'created_at'   => $this->datetime,
        );
        $request_id = $this->Request_list_model->insert_request_header($header_data);
        if (!$request_id) {
            $this->db->trans_rollback();
            return $this->_json(['status' => 0, 'message' => 'Failed to create SPK Coil.']);
        }

        // Handle reassignment from old SPK Coils
        if (!empty($old_requests_to_check)) {
            foreach ($packs as $pack) {
                if (!empty($pack['assigned_request_id']) && $this->Request_list_model->get_mutable_request((int) $pack['assigned_request_id'], true)) {
                    // Remove all coils of this pack from old request
                    $this->db->where('request_id', (int) $pack['assigned_request_id']);
                    $this->db->where('pack_code', $pack['pack_code']);
                    $this->db->where('scan_status', 0);
                    $this->db->delete('tr_warehouse_request_coil_detail');
                }
            }
        }

        // Insert coil details with pack info
        $detail_records = array();
        foreach ($all_coils as $c) {
            $id_gudang_sumber = (int) $c['id_gudang'];

            $detail_records[] = array(
                'request_id'       => $request_id,
                'id_pack'          => $c['id_pack'],
                'pack_code'        => $c['pack_code'],
                'id_coil'          => $c['id_coil'],
                'id_material'      => $c['id_material'],
                'nm_material'      => $c['nm_material'],
                'kode_internal'    => $c['kode_internal'],
                'no_coil'          => $c['no_coil'],
                'id_gudang_sumber' => $id_gudang_sumber,
                'scan_status'      => 0, // Will be updated when pack is scanned
            );
        }

        if (!empty($detail_records)) {
            $this->Request_list_model->insert_coil_details($detail_records);
        }

        // Check and cancel empty old SPK Coils
        if (!empty($old_requests_to_check)) {
            $old_requests_to_check = array_unique($old_requests_to_check ?? []);
            foreach ($old_requests_to_check as $req_id) {
                $this->Request_list_model->check_and_cancel_empty_spkc($req_id);
            }
        }

        // Update SPK Material status to 'Material On Load'
        $this->Request_list_model->update_spk_material_status($spk_no, array(
            'status'     => 'Material On Load',
            'updated_by' => $this->id_user,
            'updated_at' => $this->datetime,
        ));

        $this->db->trans_complete();

        if ($this->db->trans_status() === FALSE) {
            return $this->_json(array('status' => 0, 'message' => 'Failed to save SPK Coil. Please try again.'));
        }

        write_log('Request List', 'Create SPK Coil', 'SPK Coil created: ' . $spk_coil_no, ['new' => array_merge($header_data, ['id' => $request_id, 'details' => $detail_records])], null, 1);
        return $this->_json(array(
            'status'      => 1,
            'message'     => 'SPK Coil created successfully.',
            'spk_coil_no' => $spk_coil_no
        ));
    }

    // ---------------------------------------------------------------
    // AJAX: GET ALL SPK COIL REQUESTS FOR PRINT
    // ---------------------------------------------------------------

    public function get_spkc_for_print($spk_no = null)
    {
        $this->auth->restrict($this->viewPermission);

        if (!$spk_no) {
            return $this->_json(['status' => 0, 'message' => 'Invalid SPK No']);
        }

        $all_spkc = $this->Request_list_model->get_all_spkc_by_spk($spk_no);

        if (empty($all_spkc)) {
            return $this->_json(['status' => 0, 'message' => 'There is no SPK Coil (Request) for this SPK']);
        }

        return $this->_json(['status' => 1, 'data' => $all_spkc]);
    }

    // ---------------------------------------------------------------
    // PRINT SPK PENGAMBILAN COIL
    // ---------------------------------------------------------------

    public function print_spk_pengambilan($spk_no = null)
    {
        $this->auth->restrict($this->viewPermission);

        if (!$spk_no) {
            $this->session->set_flashdata('error', 'SPK not found.');
            redirect('request_list');
        }

        $this->load->model('spk_material/Spk_material_model');

        $spk = $this->Spk_material_model->get_spk($spk_no);
        if (!$spk) {
            $this->session->set_flashdata('error', 'SPK not found.');
            redirect('request_list');
        }

        $details = $this->Spk_material_model->get_spk_details($spk_no);

        // Get BOM materials for each product
        foreach ($details as &$detail) {
            $detail['materials'] = $this->Spk_material_model->get_bom_details_for_request($detail['id_produk_fg']);
        }

        $data['spk']             = $spk;
        $data['details']         = $details;
        $data['created_by_name'] = $this->username;

        $this->load->view('print_spk_pengambilan', $data);
    }

    // ---------------------------------------------------------------
    // PRINT SPK COIL
    // ---------------------------------------------------------------

    public function print_spk_coil($request_id = null)
    {
        $this->auth->restrict($this->viewPermission);

        if (!$request_id) {
            $this->session->set_flashdata('error', 'Invalid Request ID.');
            redirect('request_list');
        }

        $request = $this->Request_list_model->get_request_by_id($request_id);
        if (!$request) {
            $this->session->set_flashdata('error', 'SPK Coil not found.');
            redirect('request_list');
        }

        $coil_details = $this->Request_list_model->get_coil_details($request_id);

        $data['request']      = $request;
        $data['coil_details'] = $coil_details;

        // Load view standalone — no template
        write_log('Request List', 'Print SPK Coil', 'Print SPK Coil: ' . $request_id, array('request_id' => $request_id), null, 1);
        $this->load->view('print_spk_coil', $data);
    }

    // ---------------------------------------------------------------
    // CONFIRM SPK COIL (AJAX)
    // ---------------------------------------------------------------

    public function get_pending_spkc($spk_no = null)
    {
        $this->auth->restrict($this->viewPermission);

        if (!$spk_no) {
            return $this->_json(['status' => 0, 'message' => 'Invalid SPK No']);
        }

        $pending_spkc = $this->Request_list_model->get_pending_spkc_by_spk($spk_no);

        if (empty($pending_spkc)) {
            return $this->_json(['status' => 0, 'message' => 'There is no SPK Coil with status Material On Load']);
        }

        return $this->_json(['status' => 1, 'data' => $pending_spkc]);
    }

    public function get_coils_to_confirm($request_id = null)
    {
        $this->auth->restrict($this->viewPermission);

        if (!$request_id) {
            return $this->_json(['status' => 0, 'message' => 'Invalid Request ID']);
        }

        $coils = $this->Request_list_model->get_coil_details($request_id);

        return $this->_json(['status' => 1, 'data' => $coils]);
    }

    public function scan_coil()
    {
        $this->auth->restrict($this->managePermission);

        $qr_string = $this->input->post('kode_internal');
        $request_id = $this->input->post('request_id');

        if (empty($qr_string) || empty($request_id)) {
            return $this->_json(array('status' => 0, 'message' => 'QR code and request ID are required.'));
        }

        $this->db->trans_begin();
        if (!$this->Request_list_model->get_mutable_request($request_id, true)) {
            $this->db->trans_rollback();
            return $this->_json(['status' => 0, 'message' => 'The SPK Coil is no longer active.']);
        }

        $parts = explode('/', (string) $qr_string);

        if (count($parts ?? []) < 2 || trim((string) $parts[0]) === '' || trim((string) $parts[1]) === '') {
            $this->db->trans_rollback();
            return $this->_json(array(
                'status'  => 0,
                'message' => 'Invalid code format'
            ));
        }

        $kode_internal = trim((string) $parts[0]);
        $nm_gudang     = trim((string) $parts[1]);

        $coil = $this->Request_list_model->find_coil_by_kode_internal($request_id, $kode_internal, $nm_gudang);

        if (!$coil) {
            $this->db->trans_rollback();
            return $this->_json(array('status' => 0, 'message' => 'Coil not found in this SPK Coil'));
        }

        if ($coil['scan_status'] == 1) {
            // Bedakan pesan: coil WIP (auto-scan) vs coil yang sudah discan manual
            $is_wip = (isset($coil['id_gudang_sumber']) && $coil['id_gudang_sumber'] == 4);
            if ($is_wip) {
                $this->db->trans_rollback();
                return $this->_json(array('status' => 2, 'message' => 'This coil comes from WIP and does not need to be scanned.', 'detail_id' => $coil['id']));
            }
            $this->db->trans_rollback();
            return $this->_json(array('status' => 2, 'message' => 'Coil has already been scanned.', 'detail_id' => $coil['id']));
        }

        $this->Request_list_model->update_scan_status($coil['id'], array(
            'scan_status' => 1,
            'scanned_at'  => $this->datetime,
            'scanned_by'  => $this->id_user,
        ));

        $all_scanned = $this->Request_list_model->all_coils_scanned($request_id);

        if (!$this->db->trans_status()) {
            $this->db->trans_rollback();
            return $this->_json(['status' => 0, 'message' => 'Failed to update SPK Coil.']);
        }
        $this->db->trans_commit();

        return $this->_json(array(
            'status'      => 1,
            'message'     => 'Coil scanned successfully.',
            'detail_id'   => $coil['id'],
            'all_scanned' => $all_scanned,
        ));
    }

    // ---------------------------------------------------------------
    // SCAN PACK (scan pack_code → update all coils in pack)
    // ---------------------------------------------------------------

    public function remove_pack_from_spkc()
    {
        $this->auth->restrict($this->managePermission);

        $request_id = (int) $this->input->post('request_id');
        $pack_code  = trim($this->input->post('pack_code'));

        if (!$request_id || !$pack_code) {
            return $this->_json(array('status' => 0, 'message' => 'Request ID and Pack Code are required.'));
        }

        $this->db->trans_begin();
        if (!$this->Request_list_model->get_mutable_request($request_id, true)) {
            $this->db->trans_rollback();
            return $this->_json(['status' => 0, 'message' => 'The SPK Coil is no longer active.']);
        }

        // Delete coils with this pack_code from request
        $this->db->where('request_id', $request_id);
        $this->db->where('pack_code', $pack_code);
        $this->db->delete('tr_warehouse_request_coil_detail');

        // Check if request now empty → hapus header SPK Pack
        $remaining = $this->db->where('request_id', $request_id)->count_all_results('tr_warehouse_request_coil_detail');
        $spk_deleted = false;
        if ($remaining === 0) {
            $this->db->where('id', $request_id)->update('tr_warehouse_request_header', ['status' => 'Cancelled']);
            $spk_deleted = true;
        }

        if (!$this->db->trans_status()) {
            $this->db->trans_rollback();
            return $this->_json(['status' => 0, 'message' => 'Failed to update SPK Coil.']);
        }
        $this->db->trans_commit();

        return $this->_json(array(
            'status' => 1,
            'message' => 'Pack ' . $pack_code . ' deleted successfully.' . ($spk_deleted ? ' SPK Pack deleted because there are no packs left.' : ''),
            'spk_deleted' => $spk_deleted
        ));
    }

    public function add_packs_to_spkc()
    {
        $this->auth->restrict($this->managePermission);

        $request_id = (int) $this->input->post('request_id');
        $packs      = $this->input->post('packs');

        if (!$request_id || empty($packs)) {
            return $this->_json(array('status' => 0, 'message' => 'Request ID and packs are required.'));
        }

        $this->db->trans_begin();
        if (!$this->Request_list_model->get_mutable_request($request_id, true)) {
            $this->db->trans_rollback();
            return $this->_json(['status' => 0, 'message' => 'The SPK Coil is no longer active.']);
        }

        // Validate request exists and not confirmed/scanned
        $header = $this->db->where('id', $request_id)->get('tr_warehouse_request_header')->row_array();
        if (!$header || in_array($header['status'], array('Material Confirmed', 'Confirmed'))) {
            $this->db->trans_rollback();
            return $this->_json(array('status' => 0, 'message' => 'SPK Pack has already been confirmed and cannot be added to.'));
        }

        $inserted = 0;
        foreach ($packs as $pack) {
            $id_pack     = isset($pack['id_pack']) ? (int) $pack['id_pack'] : 0;
            $pack_code   = isset($pack['pack_code']) ? $pack['pack_code'] : '';
            $id_material = isset($pack['id_material']) ? $pack['id_material'] : null;

            if (!$id_pack) continue;

            // Remove from other unscanned SPK Packs if assigned
            $this->db->query("DELETE d FROM tr_warehouse_request_coil_detail d
                JOIN tr_warehouse_request_header r ON r.id = d.request_id
                JOIN tr_spk_material_header h ON h.id = r.id_spk
                WHERE d.pack_code = ? AND d.scan_status = 0 AND d.request_id <> ?
                  AND r.status IN ('Pending','Material On Load')
                  AND h.is_delete = 0 AND h.status IN ('Material Requested','Material On Load')", [$pack_code, $request_id]);

            // Get coils in this pack
            $coils = $this->Request_list_model->get_coils_in_pack($id_pack, $id_material);

            foreach ($coils as $coil) {
                // Check not already in this request
                $exists = $this->db->where('request_id', $request_id)
                    ->where('id_coil', $coil['id'])
                    ->count_all_results('tr_warehouse_request_coil_detail');

                if ($exists > 0) continue;

                $this->db->insert('tr_warehouse_request_coil_detail', array(
                    'request_id'       => $request_id,
                    'id_pack'          => $id_pack,
                    'pack_code'        => $pack_code,
                    'id_coil'          => $coil['id'],
                    'id_material'      => $coil['id_material'],
                    'nm_material'      => $coil['nm_material'],
                    'kode_internal'    => $coil['kode_internal'],
                    'no_coil'          => $coil['no_coil'],
                    'id_gudang_sumber' => (int) $coil['id_gudang'],
                    'scan_status'      => 0,
                ));
                $inserted++;
            }
        }

        if (!$this->db->trans_status()) {
            $this->db->trans_rollback();
            return $this->_json(['status' => 0, 'message' => 'Failed to update SPK Coil.']);
        }
        $this->db->trans_commit();

        return $this->_json(array('status' => 1, 'message' => $inserted . ' coils from ' . count($packs ?? []) . ' packs added successfully.'));
    }

    public function scan_pack()
    {
        $this->auth->restrict($this->managePermission);

        $pack_code  = trim($this->input->post('pack_code'));
        $request_id = (int) $this->input->post('request_id');

        if (empty($pack_code) || empty($request_id)) {
            return $this->_json(array('status' => 0, 'message' => 'Pack code and request ID are required.'));
        }

        $this->db->trans_begin();
        if (!$this->Request_list_model->get_mutable_request($request_id, true)) {
            $this->db->trans_rollback();
            return $this->_json(['status' => 0, 'message' => 'The SPK Coil is no longer active.']);
        }

        // Cari coils dengan pack_code ini di request tersebut
        $coils_in_pack = $this->db->get_where('tr_warehouse_request_coil_detail', [
            'request_id' => $request_id,
            'pack_code'  => $pack_code,
        ])->result_array();

        if (empty($coils_in_pack)) {
            $this->db->trans_rollback();
            return $this->_json(array('status' => 0, 'message' => 'Pack "' . $pack_code . '" not found in this SPK Coil.'));
        }

        // Check apakah sudah semua scanned
        $already_scanned = true;
        foreach ($coils_in_pack as $c) {
            if ((int) $c['scan_status'] === 0) {
                $already_scanned = false;
                break;
            }
        }

        if ($already_scanned) {
            $this->db->trans_rollback();
            return $this->_json(array('status' => 2, 'message' => 'Pack "' . $pack_code . '" has already been scanned.'));
        }

        // Update semua coils dalam pack ini
        $this->db->where('request_id', $request_id);
        $this->db->where('pack_code', $pack_code);
        $this->db->update('tr_warehouse_request_coil_detail', [
            'scan_status' => 1,
            'scanned_at'  => $this->datetime,
            'scanned_by'  => $this->id_user,
        ]);

        $updated_count = $this->db->affected_rows();
        $all_scanned = $this->Request_list_model->all_coils_scanned($request_id);

        if (!$this->db->trans_status()) {
            $this->db->trans_rollback();
            return $this->_json(['status' => 0, 'message' => 'Failed to update SPK Coil.']);
        }
        $this->db->trans_commit();

        return $this->_json(array(
            'status'       => 1,
            'message'      => 'Pack "' . $pack_code . '" scanned successfully (' . $updated_count . ' coils).',
            'pack_code'    => $pack_code,
            'all_scanned'  => $all_scanned,
        ));
    }

    public function confirm_spk_coil($request_id = null)
    {
        $this->auth->restrict($this->managePermission);

        if (!$request_id) {
            return $this->_json(array('status' => 0, 'message' => 'Invalid Request ID.'));
        }

        // #2: Validasi awal tanpa lock (fast-fail untuk UX)
        $request = $this->Request_list_model->get_request_by_id($request_id);

        if (!$request) {
            return $this->_json(array('status' => 0, 'message' => 'SPK Coil not found.'));
        }

        if ($request['status'] != 'Material On Load' || empty($request['id_spk'])) {
            return $this->_json(array('status' => 0, 'message' => 'SPK Coil cannot be confirmed because of its status: ' . $request['status']));
        }

        if (!$this->Request_list_model->all_coils_scanned($request_id)) {
            return $this->_json(array('status' => 0, 'message' => 'All coils must be scanned first'));
        }

        $coil_details = $this->Request_list_model->get_coil_details($request_id);

        // #2: Mulai transaction dengan lock status untuk prevent double-confirm
        $this->db->trans_begin();

        // Lock parent first, then request, in the same order as cancellation.
        $parent = $this->Request_list_model->get_active_spk_header($request['spk_no'], true, (int) $request['id_spk']);
        if (!$parent) {
            $this->db->trans_rollback();
            return $this->_json(['status' => 0, 'message' => 'The parent SPK is no longer active.']);
        }
        $locked_request = $this->Request_list_model->get_request_by_id_locked($request_id);
        if (!$locked_request || $locked_request['status'] != 'Material On Load' || (int)$locked_request['id_spk'] !== (int)$parent['id']) {
            $this->db->trans_rollback();
            return $this->_json(array('status' => 0, 'message' => 'SPK Coil has already been confirmed by another user.'));
        }

        if (!$this->Request_list_model->all_coils_scanned($request_id)) {
            $this->db->trans_rollback();
            return $this->_json(['status' => 0, 'message' => 'All coils must be scanned first.']);
        }
        $coil_details = $this->Request_list_model->get_coil_details($request_id);
        foreach ($coil_details as $coil) {
            // Transfer fisik dan saldo PRO -> PRT berada dalam transaksi yang sama.
            $this->Request_list_model->reduce_coil_stock(
                $coil['id_coil'],
                $locked_request['spk_coil_no'],
                $this->id_user,
                $locked_request['spk_no'],
                (int) $locked_request['id_spk']
            );
        }

        if ($this->Request_list_model->get_stock_move_error()) {
            $this->db->trans_rollback();
            return $this->_json(['status' => 0, 'message' => $this->Request_list_model->get_stock_move_error()]);
        }

        $this->Request_list_model->update_request_status($request_id, array(
            'status'       => 'Material Confirmed',
            'confirmed_by' => $this->id_user,
            'confirmed_at' => $this->datetime,
        ));

        if ($this->db->trans_status() === FALSE) {
            $this->db->trans_rollback();
            return $this->_json(array('status' => 0, 'message' => 'Failed to confirm. Please try again.'));
        }

        $this->db->trans_commit();

        write_log('Request List', 'Edit', 'Material confirmed: ' . $request['spk_coil_no'], [
            'old' => $locked_request,
            'new' => array_merge($locked_request, ['status' => 'Material Confirmed']),
            'detail_changes' => $this->Request_list_model->get_stock_move_changes(),
        ], null, 1);

        return $this->_json(array('status' => 1, 'message' => 'SPK Coil confirmed successfully.'));
    }

    // ---------------------------------------------------------------
    // CLOSE SPK (Manual update status ke Material Confirmed)
    // ---------------------------------------------------------------

    public function close_spk()
    {
        $this->auth->restrict($this->managePermission);

        $spk_no = $this->input->post('spk_no');

        if (empty($spk_no)) {
            return $this->_json(array('status' => 0, 'message' => 'Invalid SPK No.'));
        }

        // #4: Wrap dalam transaction untuk prevent TOCTOU
        $this->db->trans_begin();

        // Lock SPK header row untuk prevent concurrent close
        $id_spk = (int) $this->input->post('id_spk');
        $spk_header = $id_spk ? $this->Request_list_model->get_active_spk_header($spk_no, true, $id_spk) : null;

        if (!$spk_header) {
            $this->db->trans_rollback();
            return $this->_json(array('status' => 0, 'message' => 'SPK not found.'));
        }

        if ($spk_header['status'] != 'Material On Load') {
            $this->db->trans_rollback();
            return $this->_json(array('status' => 0, 'message' => 'SPK cannot be closed because of its status: ' . $spk_header['status']));
        }

        // Cek apakah masih ada SPK Coil yang pending
        $pending_spkcs = $this->Request_list_model->get_pending_spkc_by_spk($spk_no);
        if (!empty($pending_spkcs)) {
            $this->db->trans_rollback();
            return $this->_json(array('status' => 0, 'message' => 'There are still ' . count($pending_spkcs ?? []) . ' unconfirmed SPK Coil. Confirm all of them first.'));
        }

        // Update status SPK Material
        $this->Request_list_model->update_spk_material_status($spk_no, array(
            'status'     => 'Material Confirmed',
            'updated_by' => $this->id_user,
            'updated_at' => $this->datetime,
        ));

        if ($this->db->trans_status() === FALSE) {
            $this->db->trans_rollback();
            return $this->_json(array('status' => 0, 'message' => 'Failed to close SPK. Please try again.'));
        }

        $this->db->trans_commit();

        write_log('Request List', 'Edit', 'SPK closed: ' . $spk_no, ['old' => $spk_header, 'new' => array_merge($spk_header, ['status' => 'Material Confirmed'])], null, 1);
        return $this->_json(array('status' => 1, 'message' => 'SPK closed successfully. Status: Material Confirmed.'));
    }

    // ---------------------------------------------------------------
    // SCAN NO. PACK -> PILIH SPK -> PRT & RELEASE SPK (ALUR BARU)
    // ---------------------------------------------------------------

    public function check_pack()
    {
        $this->auth->restrict($this->managePermission);

        $pack_code = trim((string) $this->input->post('pack_code', TRUE));
        $res = $this->Request_list_model->check_pack_for_scan($pack_code);

        if (empty($res['status'])) {
            if ($pack_code !== '') {
                $this->db->insert('tr_spk_scan_log', array(
                    'spk_no'      => '-',
                    'no_coil'     => substr((string) $pack_code, 0, 100),
                    'scan_time'   => $this->datetime,
                    'scan_user'   => $this->id_user,
                    'status_scan' => 'rejected',
                    'keterangan'  => substr((string) $res['message'], 0, 500),
                ));
            }
            write_log('Request List', 'Scan Pack', 'Pack scan rejected (' . $pack_code . '): ' . $res['message'], array('pack_code' => $pack_code), null, 0);
            return $this->_json(array('status' => 0, 'message' => $res['message']));
        }

        return $this->_json(array(
            'status'   => 1,
            'pack'     => $res['pack'],
            'coils'    => $res['coils'],
            'spk_list' => $res['spk_list'],
        ));
    }

    // DataTables server-side untuk tab "Pilih Pack Manual"
    public function data_manual_pack()
    {
        $this->auth->restrict($this->managePermission);

        $search = $this->input->get('search');
        $order  = $this->input->get('order');
        $length = (int) $this->input->get('length');

        $col_map = [5 => 'roll_count', 6 => 'total_nw', 7 => 'nw_per_roll', 8 => 'total_gw', 9 => 'gw_per_roll'];

        $res = $this->Request_list_model->get_manual_pack_list(
            is_array($search) ? (string) ($search['value'] ?? '') : '',
            (int) $this->input->get('start'),
            $length > 0 ? min($length, 100) : 10,
            $col_map[(int) ($order[0]['column'] ?? 2)] ?? 'pack_code',
            (string) ($order[0]['dir'] ?? 'asc')
        );

        return $this->_json([
            'draw'            => (int) $this->input->get('draw'),
            'recordsTotal'    => $res['total'],
            'recordsFiltered' => $res['filtered'],
            'data'            => $res['rows'],
        ]);
    }

    public function confirm_scan_pack()
    {
        $this->auth->restrict($this->managePermission);

        $pack_code = trim((string) $this->input->post('pack_code', TRUE));
        $spk_no    = trim((string) $this->input->post('spk_no'));

        $id_spk = (int) $this->input->post('id_spk');
        if (!$id_spk) return $this->_json(['status' => 0, 'message' => 'Scan again and select the SPK.']);
        $res = $this->Request_list_model->confirm_scan_pack_to_prt($pack_code, $spk_no, $this->id_user, $id_spk);

        if (empty($res['status'])) {
            write_log('Request List', 'Scan Pack', 'Pack scan confirmation failed (' . $pack_code . ' -> ' . $spk_no . '): ' . $res['message'], array(
                'pack_code' => $pack_code,
                'spk_no'    => $spk_no,
            ), null, 0);
            return $this->_json(array('status' => 0, 'message' => $res['message']));
        }

        write_log('Request List', 'Scan Pack', $res['message'], $res['log_payload'], null, 1);

        return $this->_json(array(
            'status'       => 1,
            'message'      => $res['message'],
            'pack_code'    => $res['pack_code'],
            'spk_no'       => $res['spk_no'],
            'coil_count'   => $res['coil_count'],
            'total_weight' => $res['total_weight'],
            'counts'       => $this->Request_list_model->get_status_counts(),
        ));
    }

    // Periksa pack hasil checklist di tab "Select Pack Manually"
    public function check_packs()
    {
        $this->auth->restrict($this->managePermission);

        $res = $this->Request_list_model->check_packs_for_move($this->input->post('pack_codes', TRUE));
        if (empty($res['status'])) {
            return $this->_json(['status' => 0, 'message' => $res['message']]);
        }
        return $this->_json(['status' => 1, 'failed' => $res['failed'], 'coils' => (object) $res['coils'], 'spk_list' => $res['spk_list']]);
    }

    // Pindahkan pack hasil checklist ke PRT untuk satu SPK (semua berhasil atau tidak sama sekali)
    public function confirm_move_packs()
    {
        $this->auth->restrict($this->managePermission);
        set_time_limit(300);

        $pack_codes = (array) $this->input->post('pack_codes', TRUE);
        $spk_no     = trim((string) $this->input->post('spk_no'));
        $id_spk     = (int) $this->input->post('id_spk');
        if (!$id_spk) return $this->_json(['status' => 0, 'message' => 'Please select the SPK No. first.']);

        $res = $this->Request_list_model->confirm_packs_to_prt($pack_codes, $spk_no, $this->id_user, $id_spk);

        if (empty($res['status'])) {
            write_log('Request List', 'Scan Pack', 'Pack transfer failed (' . count($pack_codes) . ' packs -> ' . $spk_no . '): ' . $res['message'], [
                'pack_codes' => $pack_codes,
                'spk_no'     => $spk_no,
                'failed'     => $res['failed'] ?? [],
            ], null, 0);
            return $this->_json(['status' => 0, 'message' => $res['message'], 'failed' => $res['failed'] ?? []]);
        }

        foreach ($res['packs'] as $pack) {
            write_log('Request List', 'Scan Pack', $pack['message'], $pack['log_payload'], null, 1);
        }

        return $this->_json([
            'status'  => 1,
            'message' => $res['message'],
            'counts'  => $this->Request_list_model->get_status_counts(),
        ]);
    }

    public function release_spk()
    {
        return $this->_json(array(
            'status'  => 0,
            'message' => 'The Release SPK function has been moved to the SPK Material module (Prod. Planning).'
        ));
    }

    // ---------------------------------------------------------------
    // PRIVATE HELPERS
    // ---------------------------------------------------------------

    private function _json($data)
    {
        if (ob_get_length()) ob_clean();
        return $this->output->set_content_type('application/json')
            ->set_output(json_encode($data));
    }
}
