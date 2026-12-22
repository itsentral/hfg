<?php
defined('BASEPATH') or exit('No direct script access allowed');

class New_ros extends Admin_Controller
{
    protected $viewPermission   = 'ROS_(Packing_List).View';
    protected $addPermission    = 'ROS_(Packing_List).Add';
    protected $managePermission = 'ROS_(Packing_List).Manage';
    protected $deletePermission = 'ROS_(Packing_List).Delete';

    public function __construct()
    {
        parent::__construct();
        $this->load->model(array('New_ros/New_ros_model'));
        date_default_timezone_set('Asia/Bangkok');
    }

    // ─── LIST ────────────────────────────────────────────────────────
    public function index()
    {
        $this->auth->restrict($this->viewPermission);
        $this->template->title('ROS List');
        $this->template->render('index');
    }

    public function data_side()
    {
        $ENABLE_MANAGE = has_permission('ROS_(Packing_List).Manage');
        $ENABLE_DELETE = has_permission('ROS_(Packing_List).Delete');
        $ENABLE_CLOSE  = has_permission('ROS_(Packing_List).Manage');

        $tab   = $this->input->post('tab') ?: 'open';
        $is_open = in_array($tab, ['open', 'draft'], true);
        $is_completed = $tab === 'payment_completed';
        $fetch = $this->New_ros_model->get_datatables($tab);
        $totalData     = $fetch['totalData'];
        $totalFiltered = $fetch['totalFiltered'];
        $query         = $fetch['query'];

        $requestData = $_REQUEST;
        $data  = [];
        $urut1 = 1;
        $urut2 = 0;

        $rows = $query->result_array();
        $packing_statuses = $this->New_ros_model->get_packing_list_statuses(array_column($rows, 'id'));
        foreach ($rows as $row) {
            $packing = $packing_statuses[$row['id']];
            $packing_badge = $this->packing_list_badge($packing);
            $start_dari = $requestData['start'];
            $asc_desc   = $requestData['order'][0]['dir'];
            $nomor = ($asc_desc == 'asc') ? ($totalData - $start_dari) - $urut2 : $urut1 + $start_dari;

            $edit_btn = '';
            if ($ENABLE_MANAGE && $row['status'] == '0') {
                $edit_btn = '<a href="' . base_url('new_ros/edit/' . $row['id']) . '" class="btn btn-sm btn-warning" style="width: 80px; title="Edit"><i class="fas fa-edit"> Edit</i></a>';
            }

            $del_btn = '';
            if ($ENABLE_DELETE && $row['status'] == '0') {
                $del_btn = '<a href="javascript:void(0)" class="btn btn-sm btn-danger del_ros" style="width: 80px;" title="Delete" data-id="' . $row['id'] . '"><i class="fa fa-trash"></i> Delete</a>';
            }

            $close_btn = '';
            if ($ENABLE_CLOSE && $row['status'] == '0') {
                $close_btn = '<a href="javascript:void(0)" class="btn btn-sm btn-success btn_close_ros" style="width: 80px;" title="Close ROS" data-id="' . $row['id'] . '"><i class="fas fa-check-double"></i> Close</a>';
            }

            // Badge status
            $sts = '<span class="badge rounded-pill bg-warning">Draft</span>';
            if ($row['status'] == '1') {
                $status_payment = isset($row['status_payment']) ? $row['status_payment'] : null;
                if ($status_payment == 'proses_payment') {
                    $sts = '<span class="badge rounded-pill bg-info">Payment Process</span>';
                } elseif ($status_payment == 'close') {
                    $sts = '<span class="badge rounded-pill bg-success">Payment Completed</span>';
                } else {
                    $sts = '<span class="badge rounded-pill bg-success">Final</span>';
                }
            }

            $action_buttons = '
            <div style="display: flex; flex-direction: column; gap: 5px; align-items: center;">
                <div style="display: flex; gap: 5px;">
                    ' . $edit_btn . '
                    ' . $del_btn . '
                </div>
                <div style="display: flex; gap: 5px;">
                    ' . $close_btn . '
                </div>
            </div>';

            // Nomor ROS jadi link ke View
            $ros_link = '<a href="' . base_url('new_ros/view/' . $row['id']) . '" title="View ROS">' . $row['id'] . '</a>';

            $nestedData   = [];
            $nestedData[] = "<div class='text-center'>{$nomor}</div>";
            $nestedData[] = "<div class='text-left'>{$ros_link}</div>";
            $nestedData[] = "<div class='text-left'>" . ($row['no_surat'] ?: $row['no_po']) . "</div>";
            $nestedData[] = "<div class='text-left'>{$row['nm_supplier']}</div>";
            $nestedData[] = "<div class='text-end'>" . number_format((float) $row['nilai_po_pib_rp'], 2) . "</div>";
            $nestedData[] = "<div class='text-center'>{$packing_badge}</div>";
            if ($is_open || $is_completed) {
                $nestedData[] = "<div class='text-end'>" . number_format($packing['net_weight'], 4) . "</div>";
            } else {
                $nestedData[] = "<div class='text-center'>{$sts}</div>";
            }
            if (!$is_completed) {
                $nestedData[] = "<div class='text-center'>{$action_buttons}</div>";
            }

            $data[] = $nestedData;
            $urut1++;
            $urut2++;
        }

        echo json_encode([
            "draw"            => intval($requestData['draw']),
            "recordsTotal"    => intval($totalData),
            "recordsFiltered" => intval($totalFiltered),
            "data"            => $data
        ]);
    }

    private function packing_list_badge(array $packing)
    {
        $badges = [
            'not_uploaded' => ['danger', 'Not Uploaded'],
            'incomplete' => ['warning text-dark', 'Incomplete'],
            'complete' => ['success', 'Complete'],
        ];
        $badge = $badges[$packing['status']];
        $hint = $packing['status'] === 'not_uploaded' ? 'Packing list has not been uploaded.' : ($packing['errors'][0] ?? 'Packing list validation passed.');
        return '<span class="badge bg-' . $badge[0] . '" title="' . html_escape($hint) . '">' . $badge[1] . '</span>';
    }

    // ─── AJAX: List ROS di Payment Process (grouped per ROS + detail payment) ──
    public function get_payment_process_list()
    {
        $search = trim((string) $this->input->post('search'));

        // Ambil ROS Import yang status_payment = proses_payment
        $this->db->select('a.id, a.no_po, a.no_surat, a.nm_supplier, a.nilai_po_pib_rp, a.created_on');
        $this->db->from('tr_ros_header a');
        $this->db->where('a.status', '1');
        $this->db->where('a.status_payment', 'proses_payment');

        if ($search !== '') {
            $this->db->group_start();
            $this->db->like('a.id', $search);
            $this->db->or_like('a.no_po', $search);
            $this->db->or_like('a.no_surat', $search);
            $this->db->or_like('a.nm_supplier', $search);
            $this->db->group_end();
        }

        $this->db->order_by('a.created_on', 'DESC');
        $ros_list = $this->db->get()->result_array();

        $this->load->helper('ros_bm');
        $paymentsByRos = $bmIds = [];
        if ($ros_list) {
            $payments = $this->db->where_in('id_ros_header', array_column($ros_list, 'id'))
                ->order_by('id')->get('tr_ros_payment')->result_array();
            foreach ($payments as $payment) {
                $paymentsByRos[$payment['id_ros_header']][] = $payment;
                if ($payment['payment_type'] === 'bm') $bmIds[] = $payment['id'];
            }
        }
        $bmComponents = ros_bm_components_by_payment($this->db, $bmIds);
        $packing_statuses = $this->New_ros_model->get_packing_list_statuses(array_column($ros_list, 'id'));
        $result = [];
        foreach ($ros_list as $ros) {
            $packing = $packing_statuses[$ros['id']];
            $ros['packing_list_badge'] = $this->packing_list_badge($packing);
            $ros['net_weight'] = $packing['net_weight'];
            $ros['payments'] = $paymentsByRos[$ros['id']] ?? [];
            foreach ($ros['payments'] as &$payment) {
                $payment['bm_components'] = array_values($bmComponents[$payment['id']] ?? []);
            }
            unset($payment);
            $result[] = $ros;
        }

        echo json_encode(['status' => 1, 'data' => $result]);
    }

    // ─── AJAX: Jumlah ROS di Payment Process (untuk badge) ──
    public function get_payment_process_count()
    {
        $this->db->where('status', '1');
        $this->db->where('status_payment', 'proses_payment');
        $count = $this->db->count_all_results('tr_ros_header');

        echo json_encode(['status' => 1, 'count' => (int) $count]);
    }

    // ─── AJAX: Ajukan satu baris payment (belum_diajukan -> diajukan) ──
    // Selain ubah status tr_ros_payment, juga INSERT ke request_payment
    // (mengikuti pola invoice_import/invoice_local) agar muncul di menu Request Payment.
    public function ajukan_payment()
    {
        $id_payment = $this->input->post('id_payment');
        $bank_id    = trim((string) $this->input->post('bank_id'));     // free-text nama bank
        $accnumber  = trim((string) $this->input->post('accnumber'));   // free-text no rekening
        $accname    = trim((string) $this->input->post('accname'));     // free-text atas nama

        $payment = $this->db->get_where('tr_ros_payment', ['id' => $id_payment])->row();
        if (!$payment) {
            echo json_encode(['status' => 0, 'msg' => 'Payment data not found.']);
            return;
        }

        if ($payment->status !== 'belum_diajukan') {
            echo json_encode(['status' => 0, 'msg' => 'This payment has already been submitted or paid.']);
            return;
        }

        if ($bank_id === '' || $accnumber === '' || $accname === '') {
            echo json_encode(['status' => 0, 'msg' => 'Bank, Account Number, and Account Name are required.']);
            return;
        }

        // Ambil header ROS untuk data supplier & no_po
        $header = $this->New_ros_model->get_header($payment->id_ros_header);
        if (!$header) {
            echo json_encode(['status' => 0, 'msg' => 'ROS data not found.']);
            return;
        }

        // Mapping tipe request_payment + label keperluan
        $tipe_map = [
            'bm'         => ['tipe' => 'ros_bm',         'label' => 'BM'],
            'ls'         => ['tipe' => 'ros_ls',         'label' => 'LS (Surveyor)'],
            'insurance'  => ['tipe' => 'ros_insurance',  'label' => 'Insurance'],
            'other_cost' => ['tipe' => 'ros_other_cost', 'label' => 'Other Cost'],
        ];
        $map      = isset($tipe_map[$payment->payment_type]) ? $tipe_map[$payment->payment_type] : null;
        if (!$map) {
            echo json_encode(['status' => 0, 'msg' => 'Unrecognized payment type.']);
            return;
        }
        $tipe_rp = $map['tipe'];

        $get_user   = $this->db->get_where('users', ['id_user' => $this->auth->user_id()])->row_array();
        $keterangan = 'Pembayaran ' . $map['label'] . ' ROS - ' . $header['id']
            . ' - ' . ($header['no_surat'] ?: $header['no_po'])
            . (($payment->payment_type === 'other_cost' && $payment->keterangan) ? ' (' . $payment->keterangan . ')' : '');

        $data_insert = [
            'no_doc'      => $header['no_po'] ?? '',
            'no_surat'    => $header['no_surat'] ?? '',
            'nama'        => $get_user['nm_lengkap'] ?? $this->auth->user_name(),
            'tgl_doc'     => date('Y-m-d'),
            'keperluan'   => $keterangan,
            'tipe'        => $tipe_rp,
            'jumlah'      => (float) $payment->nominal,
            'status'      => 'open',
            'tanggal'     => null,
            'currency'    => 'IDR',
            'bank_id'     => $bank_id,
            'accnumber'   => $accnumber,
            'accname'     => $accname,
            'ids'         => (string) $payment->id,   // referensi ke tr_ros_payment.id
            'id_ros'      => $header['id'] ?? null,
            'admin_bank'  => 0,
            'total_pph'   => 0,
            'id_supplier' => $header['id_supplier'] ?? '',
            'nm_supplier' => $header['nm_supplier'] ?? '',
            'created_by'  => $get_user['nm_lengkap'] ?? $this->auth->user_name(),
            'created_on'  => date('Y-m-d H:i:s'),
        ];

        $this->db->trans_begin();

        // Insert ke request_payment
        $this->db->insert('request_payment', $data_insert);
        $id_rp = $this->db->insert_id();

        // Update tr_ros_payment: status + id_request_payment
        $this->db->update('tr_ros_payment', [
            'status'             => 'diajukan',
            'id_request_payment' => $id_rp,
            'modified_by'        => $this->auth->user_id(),
            'modified_on'        => date('Y-m-d H:i:s'),
        ], ['id' => $id_payment]);

        if ($this->db->trans_status() === false) {
            $this->db->trans_rollback();
            echo json_encode(['status' => 0, 'msg' => 'Failed to submit payment.']);
            return;
        }
        $this->db->trans_commit();

        echo json_encode(['status' => 1, 'msg' => 'Payment submitted successfully to Request Payment.']);
    }

    // ─── ADD ─────────────────────────────────────────────────────────
    public function add()
    {
        $this->auth->restrict($this->addPermission);

        $list_supplier = $this->db->get_where('new_supplier', ['deleted_by' => null])->result_array();

        $fwd_rates = [];
        $master_fwd_all = $this->db->get_where('master_forwarding_cost', ['is_delete' => '0'])->result_array();
        foreach ($master_fwd_all as $mf) {
            $fwd_rates[strtolower((string) $mf['tipe'])] = (float) $mf['value_cost'];
        }
        $forwarding_rate = isset($fwd_rates['import']) ? $fwd_rates['import'] : 0;

        $this->template->set('list_supplier', $list_supplier);
        $this->template->set('forwarding_rates', $fwd_rates);
        $this->template->set('forwarding_rate', $forwarding_rate);
        $this->template->set('mode', 'add');
        $this->template->title('Add New ROS');
        $this->template->render('add');
    }

    // ─── AJAX: Get PO by Supplier ────────────────────────────────────
    public function get_po_by_supplier()
    {
        $id_supplier = $this->input->post('id_supplier');

        $this->db->select('no_po, no_surat, loi');
        $this->db->from('tr_purchase_order');
        $this->db->where('id_suplier', $id_supplier);
        $this->db->where('status', 2);
        $this->db->where("(close_po IS NULL OR close_po != '1')", NULL, FALSE);

        $this->db->order_by('no_po', 'DESC');
        $list = $this->db->get()->result_array();

        echo json_encode(['status' => 1, 'data' => $list]);
    }

    // ─── AJAX: Validasi DP PO sebelum load materials ───────────────
    public function check_dp_status()
    {
        $no_po = $this->input->post('no_po');
        echo json_encode([
            'status' => 1,
            'dp_required' => $this->has_unpaid_dp($no_po),
            'message' => 'This PO has an unpaid DP term. Please process the DP payment first.',
            'link' => base_url('purchase_order_payment/index/dp')
        ]);
    }

    private function has_unpaid_dp($no_po)
    {
        // Cek apakah PO ini punya TOP DP (group_top = 76)
        $top_dp = $this->db->get_where('tr_top_po', [
            'no_po'     => $no_po,
            'group_top' => 76
        ])->row();

        if (!$top_dp) {
            // Tidak ada term DP, tidak perlu validasi — lanjut
            return false;
        }

        // Ada term DP, cek apakah sudah dibayar (tr_receive_invoice tipe=dp, status=payment)
        $invoice_dp = $this->db->get_where('tr_receive_invoice', [
            'id_top'  => $top_dp->id,
            'tipe'    => 'dp',
            'status'  => 'payment'
        ])->row();

        return !$invoice_dp;
    }

    // ─── EDIT ────────────────────────────────────────────────────────
    public function edit($id_ros)
    {
        $this->auth->restrict($this->managePermission);

        $header    = $this->New_ros_model->get_header($id_ros);
        if (!$header) {
            show_404();
            return;
        }

        $materials = $this->New_ros_model->get_materials($id_ros);
        if ((string) $header['status'] === '0') {
            try {
                $items = array_column($this->New_ros_model->get_po_materials($header['no_po']), null, 'id_po_detail');
                $links = $this->New_ros_model->resolve_draft_references($materials, $items);
                $repairs = 0;
                foreach ($materials as $index => $row) {
                    $target = $links[$row['id_po_detail']];
                    if ((string) $target !== (string) $row['id_po_detail']) {
                        $materials[$index]['id_po_detail'] = $target;
                        $repairs++;
                    }
                }
                $this->template->set('reference_repairs', $repairs);
            } catch (InvalidArgumentException $e) {
                $this->template->set('reference_error', $e->getMessage());
            }
        }
        foreach ($materials as &$mat) {
            $mat['coils'] = $this->New_ros_model->get_coils($mat['id'], true);
        }
        $others        = $this->New_ros_model->get_others($id_ros);
        $list_supplier = $this->db->get_where('new_supplier', ['deleted_by' => null])->result_array();

        // ========================================================================
        // UPDATE: Ambil list PO untuk supplier ini (tanpa JOIN ke ROS)
        // Sesuai dengan logic get_po_by_supplier()
        // ========================================================================
        $this->db->select('no_po, no_surat, loi');
        $this->db->from('tr_purchase_order');
        $this->db->where('id_suplier', $header['id_supplier']);
        $this->db->where('status', 2);
        $this->db->where("(close_po IS NULL OR close_po != '1')", NULL, FALSE);
        $this->db->order_by('no_po', 'DESC');
        $list_po = $this->db->get()->result_array();
        // ========================================================================

        $po_data = $this->db->get_where('tr_purchase_order', ['no_po' => $header['no_po']])->row();
        $loi_type = ($po_data && strtolower((string) $po_data->loi) === 'lokal') ? 'lokal' : 'import';

        $fwd_rates = [];
        $master_fwd_all = $this->db->get_where('master_forwarding_cost', ['is_delete' => '0'])->result_array();
        foreach ($master_fwd_all as $mf) {
            $fwd_rates[strtolower((string) $mf['tipe'])] = (float) $mf['value_cost'];
        }
        $forwarding_rate = isset($fwd_rates[$loi_type]) ? $fwd_rates[$loi_type] : (isset($fwd_rates['import']) ? $fwd_rates['import'] : 0);

        $this->template->set('header', $header);
        $this->template->set('materials', $materials);
        $this->template->set('others', $others);
        $this->template->set('list_po', $list_po);
        $this->template->set('list_supplier', $list_supplier);
        $this->template->set('forwarding_rates', $fwd_rates);
        $this->template->set('forwarding_rate', $forwarding_rate);
        $this->template->set('mode', 'edit');
        $this->template->title('Edit New ROS');
        $this->template->render('add');
    }

    // ─── VIEW ────────────────────────────────────────────────────────
    public function view($id_ros)
    {
        $this->auth->restrict($this->viewPermission);

        $header = $this->New_ros_model->get_header($id_ros);
        if (!$header) {
            show_404();
            return;
        }

        $materials = $this->New_ros_model->get_materials($id_ros);
        foreach ($materials as &$mat) {
            $coils = $this->New_ros_model->get_coils($mat['id']);

            $seen = [];
            $unique_coils = [];
            foreach ($coils as $coil) {
                // Skip mother coil yang punya baby (bukan unit fisik) — sama seperti mode edit/finalize
                $is_mother_with_baby = ((int) $coil['is_baby_coil'] === 0 && (int) $coil['qty_roll'] > 1);
                if ($is_mother_with_baby) continue;

                $key = $coil['no_coil'] . '_' . $coil['id_ros_material'];
                if (!isset($seen[$key])) {
                    $seen[$key] = true;
                    $unique_coils[] = $coil;
                }
            }
            $mat['coils'] = $unique_coils;
        }
        unset($mat);
        $others = $this->New_ros_model->get_others($id_ros);

        // Ambil loi (Lokal/Import) dari PO
        $po_data = $this->db->get_where('tr_purchase_order', ['no_po' => $header['no_po']])->row();
        $loi = $po_data ? $po_data->loi : 'Import';
        $loi_type = (strtolower((string) $loi) === 'lokal') ? 'lokal' : 'import';
        $fwd_master = $this->db->get_where('master_forwarding_cost', ['tipe' => $loi_type, 'is_delete' => '0'])->row();
        $forwarding_rate = $fwd_master ? (float) $fwd_master->value_cost : 0;

        $this->template->set('header', $header);
        $this->template->set('materials', $materials);
        $this->template->set('others', $others);
        $this->template->set('loi', $loi);
        $this->template->set('forwarding_rate', $forwarding_rate);
        $this->template->set('mode', 'view');
        $this->template->title('View New ROS');
        $this->template->render('view');
    }

    // ─── AJAX: Get PO Materials ──────────────────────────────────────
    public function get_po_materials()
    {
        $no_po      = $this->input->post('no_po');
        $kurs_pib   = (float) str_replace(',', '', $this->input->post('kurs_pib'));
        $materials  = $this->New_ros_model->get_po_materials($no_po);

        // Ambil supplier dari PO
        $po = $this->db->get_where('tr_purchase_order', ['no_po' => $no_po])->row();
        $id_supplier = $po ? $po->id_suplier : '';

        $result = [];
        foreach ($materials as $mat) {
            $bm_persen = $this->New_ros_model->get_bm_persen($mat['idmaterial'], $id_supplier);
            $total_value_usd = (float) $mat['total_value_usd'];
            $total_value_rp  = $total_value_usd * $kurs_pib;
            $bm_rp           = $total_value_rp * ($bm_persen / 100);

            $result[] = [
                'id_po_detail'    => $mat['id_po_detail'],
                'idmaterial'      => $mat['idmaterial'],
                'nm_barang'       => $mat['nm_barang'],
                'nm_erp'          => $mat['nm_erp'] ?: $mat['nm_barang'],
                'nm_alias'        => $mat['nm_alias'] ?: $mat['nm_barang'],
                'kg_unit'         => (float) $mat['kg_unit'],
                'unit_price_usd'  => (float) $mat['unit_price_usd'],
                'total_value_usd' => $total_value_usd,
                'total_value_rp'  => $total_value_rp,
                'bm_persen'       => $bm_persen,
                'bm_rp'           => $bm_rp,
                'currency'        => $mat['currency'],
            ];
        }

        // Sertakan info loi (Lokal/Import), forwarding_rate, dan total PO value
        $loi = $po ? $po->loi : 'Import';
        $loi_type = ($po && strtolower((string) $po->loi) === 'lokal') ? 'lokal' : 'import';
        $fwd_master = $this->db->get_where('master_forwarding_cost', ['tipe' => $loi_type, 'is_delete' => '0'])->row();
        $forwarding_rate = $fwd_master ? (float) $fwd_master->value_cost : 0;
        $total_po_value = array_sum(array_column($result ?? [], 'total_value_usd'));

        echo json_encode([
            'status'          => 1,
            'data'            => $result,
            'loi'             => $loi,
            'forwarding_rate' => $forwarding_rate,
            'total_po_value'  => $total_po_value
        ]);
    }

    // ─── AJAX: Save Others Cost ──────────────────────────────────────
    public function save_others()
    {
        $post   = $this->input->post();
        $id_ros = $post['id_ros'];

        $this->db->trans_begin();
        $this->db->insert('tr_ros_others', [
            'id_ros'     => $id_ros,
            'keterangan' => $post['keterangan'],
            'nilai'      => str_replace(',', '', $post['nilai'] ?? ''),
            'created_by' => $this->auth->user_id(),
            'created_on' => date('Y-m-d H:i:s')
        ]);

        if ($this->db->trans_status() === false) {
            $this->db->trans_rollback();
            echo json_encode(['status' => 0]);
        } else {
            $this->db->trans_commit();
            $total = $this->New_ros_model->get_total_others($id_ros);
            $others = $this->New_ros_model->get_others($id_ros);
            echo json_encode(['status' => 1, 'total' => $total, 'others' => $others]);
        }
    }

    // ─── AJAX: Delete Others Cost ────────────────────────────────────
    public function delete_others()
    {
        $id     = $this->input->post('id');
        $id_ros = $this->input->post('id_ros');

        $this->db->trans_begin();
        $this->db->delete('tr_ros_others', ['id' => $id]);

        if ($this->db->trans_status() === false) {
            $this->db->trans_rollback();
            echo json_encode(['status' => 0]);
        } else {
            $this->db->trans_commit();
            $total = $this->New_ros_model->get_total_others($id_ros);
            echo json_encode(['status' => 1, 'total' => $total]);
        }
    }

    private function validate_ros_save($post, $is_new, &$audit)
    {
        foreach (['id_ros', 'id_supplier', 'no_po'] as $field) {
            if (!is_string($post[$field] ?? null) || trim($post[$field]) === '') {
                throw new InvalidArgumentException('ROS reference, Supplier and PO Number are required.');
            }
        }
        if (!$is_new) {
            $header = $this->db->query(
                'SELECT * FROM tr_ros_header WHERE id = ? FOR UPDATE',
                [$post['id_ros']]
            )->row();
            if (!$header || (string) $header->status !== '0'
                || (string) $header->no_po !== $post['no_po']
                || (string) $header->id_supplier !== $post['id_supplier']) {
                throw new InvalidArgumentException('Only a draft ROS can be edited, with its original PO and supplier.');
            }
        }

        $po = $this->db->query('SELECT * FROM tr_purchase_order WHERE no_po = ? FOR UPDATE', [$post['no_po']])->row();
        if (!$po || (string) $po->id_suplier !== $post['id_supplier']) {
            throw new InvalidArgumentException('The selected PO does not belong to this supplier.');
        }
        if ($is_new && ((string) $po->status !== '2' || (string) $po->close_po === '1' || $this->has_unpaid_dp($post['no_po']))) {
            throw new InvalidArgumentException('Select an approved, open PO with its required down payment paid.');
        }

        $local = strtolower((string) $po->loi) === 'lokal';
        if ($local) {
            $post['kurs_pib'] = '1';
        }
        $numeric = static function ($value) {
            $normalized = is_scalar($value) ? str_replace(',', '', (string) $value) : '';
            return is_numeric($normalized) && is_finite((float) $normalized) ? (float) $normalized : null;
        };
        if ($numeric($post['kurs_pib'] ?? null) <= 0
            || (!$local && $numeric($post['total_kg_bersih_pib'] ?? null) <= 0)) {
            throw new InvalidArgumentException('Enter a positive exchange rate and, for imports, a positive PIB net weight.');
        }
        foreach (['nilai_po_usd', 'nilai_po_pib_rp', 'total_kg_kotor_pib', 'total_kg_bersih_pib',
                  'cost_bm', 'cost_bm_kite', 'cost_bmt', 'cost_cukai', 'cost_ppn', 'cost_ppnbm',
                  'cost_pph_import', 'biaya_ls', 'ppn_ls', 'pph_ls', 'insurance'] as $field) {
            $value = $post[$field] ?? '';
            if ($value !== '' && ($numeric($value) === null || $numeric($value) < 0)) {
                throw new InvalidArgumentException('Invalid amount or weight: ' . $field);
            }
        }
        $post['no_surat'] = $po->no_surat;
        if (empty($post['mat']) || !is_array($post['mat'])) {
            throw new InvalidArgumentException('At least one PO material is required.');
        }
        $po_items = array_column($this->New_ros_model->get_po_materials($post['no_po']), null, 'id_po_detail');
        $links = [];
        $expected = [];
        if (!$is_new) {
            $stored = $this->New_ros_model->get_materials($post['id_ros']);
            $links = $this->New_ros_model->resolve_draft_references($stored, $po_items);
            $audit = ['old' => (array) $header, 'detail_changes' => []];
            foreach ($stored as $row) {
                $target = $links[$row['id_po_detail']];
                $expected[$target] = $row;
            }
        }
        $seen = [];
        foreach ($post['mat'] as &$material) {
            if (!is_array($material) || (isset($material['coil']) && !is_array($material['coil']))) {
                throw new InvalidArgumentException('Invalid packing list data. Reopen the form.');
            }
            $id = $material['id_po_detail'] ?? null;
            if (!is_scalar($id) || !ctype_digit((string) $id) || (int) $id < 1) {
                throw new InvalidArgumentException('Missing or invalid PO detail ID. Reopen the form.');
            }
            // Accept an old form only when the saved draft still proves the mapping.
            $detail_id = $links[$id] ?? $id;
            $source = $po_items[$detail_id] ?? null;
            if (!$source || (!$is_new && !isset($expected[$detail_id]))) {
                throw new InvalidArgumentException("PO detail $id is no longer available for this ROS. Reopen the form.");
            }
            if (isset($seen[$detail_id])) {
                throw new InvalidArgumentException("Duplicate PO detail $detail_id. Each PO item can only be used once.");
            }
            if (!is_scalar($material['id_barang'] ?? null)
                || (string) $material['id_barang'] !== (string) $source['idmaterial']) {
                throw new InvalidArgumentException("Material does not match PO detail $detail_id. Reopen the form.");
            }
            $material['id_po_detail'] = $detail_id;
            $seen[$detail_id] = true;
            if ($numeric($source['kg_unit']) <= 0
                || $numeric($source['unit_price_usd']) === null || $numeric($source['unit_price_usd']) < 0
                || $numeric($source['total_value_usd']) === null || $numeric($source['total_value_usd']) < 0) {
                throw new InvalidArgumentException('A PO material has an invalid quantity, price or subtotal.');
            }
            foreach (['kg_unit', 'unit_price_usd', 'total_value_usd', 'nm_barang'] as $field) {
                $material[$field] = $source[$field];
            }
            $material['id_barang'] = $source['idmaterial'];
            $material['nm_erp'] = $source['nm_erp'] ?: $source['nm_barang'];
            $material['nm_alias'] = $source['nm_alias'] ?: $source['nm_barang'];
            $material['bm_persen'] = $local ? 0 : $this->New_ros_model->get_bm_persen($source['idmaterial'], $post['id_supplier']);
            if (!$is_new) {
                $old = $expected[$detail_id];
                foreach (['id_po_detail', 'kg_unit', 'unit_price_usd', 'total_value_usd', 'bm_persen', 'ls_flag'] as $field) {
                    if (($old[$field] ?? null) != ($material[$field] ?? null)) {
                        $key = "Item {$old['id_barang']} (#{$old['id']}) - $field";
                        $audit['detail_changes'][$key] = ['old' => $old[$field] ?? null, 'new' => $material[$field] ?? null];
                    }
                }
            }
        }
        if (count($seen) !== count($is_new ? $po_items : $expected)) {
            throw new InvalidArgumentException('Incomplete ROS material list. Reopen the form before saving.');
        }
        unset($material);
        $packing = $this->New_ros_model->packing_list_validation($post['mat']);
        if ($packing['record_count'] > 0 && $packing['status'] !== 'complete') {
            throw new InvalidArgumentException(implode("\n", array_slice($packing['errors'], 0, 10)));
        }
        if (isset($post['packing_list_record_count'])
            && (!is_scalar($post['packing_list_record_count']) || !ctype_digit((string) $post['packing_list_record_count'])
                || (int) $post['packing_list_record_count'] !== $packing['record_count'])) {
            throw new InvalidArgumentException('Packing list data is incomplete. Reopen the form and save again.');
        }
        $upload_error = $_FILES['doc_pib']['error'] ?? UPLOAD_ERR_NO_FILE;
        if ($upload_error !== UPLOAD_ERR_OK && $upload_error !== UPLOAD_ERR_NO_FILE) {
            throw new InvalidArgumentException('The PIB document upload failed. Check the file size and try again.');
        }
        return $post;
    }

    // ─── SAVE ROS ────────────────────────────────────────────────────
    public function save()
    {
        $post = $this->input->post();
        $is_new = ($post['id_ros'] ?? null) === 'New';
        $this->auth->restrict($is_new ? $this->addPermission : $this->managePermission);
        if (array_key_exists('mat_json', $post) || array_key_exists('packing_list_record_count', $post)) {
            $post['mat'] = is_string($post['mat_json'] ?? null) ? json_decode($post['mat_json'], true) : null;
            if (!is_array($post['mat']) || !isset($post['packing_list_record_count'])) {
                echo json_encode(['status' => 0, 'msg' => 'Unable to read complete material and packing list data. Reopen the form.']);
                return;
            }
            unset($post['mat_json']);
        }
        $this->run_pack_save(function () use ($post, $is_new) {
            $this->save_ros($post, $is_new);
        });
    }

    private function run_pack_save(callable $save)
    {
        try {
            $this->New_ros_model->with_pack_counter_lock($save);
        } catch (Throwable $e) {
            log_message('error', 'New ROS pack save: ' . $e->getMessage());
            $message = $e instanceof DomainException ? $e->getMessage() : 'Could not save ROS and pack data. Please try again.';
            echo json_encode(['status' => 0, 'msg' => $message]);
        }
    }

    private function save_ros(array $post, $is_new)
    {
        if (!$this->db->trans_begin()) {
            throw new RuntimeException('Could not start the ROS save transaction.');
        }
        try {
            $audit = [];
            $post = $this->validate_ros_save($post, $is_new, $audit);
            if (!$is_new) {
                $stored = $this->New_ros_model->get_materials_with_coils([$post['id_ros']]);
                $before = $stored[$post['id_ros']] ?? [];
                $old_total = array_sum(array_map(static function ($m) { return count($m['coils']); }, $before));
                $new_total = array_sum(array_map(static function ($m) { return count($m['coil'] ?? []); }, $post['mat']));
                if ($old_total > 0 && $new_total === 0) {
                    throw new InvalidArgumentException('Existing packing list data is missing from the form. Reopen and save again.');
                }
                $po_items = array_column($this->New_ros_model->get_po_materials($post['no_po']), null, 'id_po_detail');
                $links = $this->New_ros_model->resolve_draft_references($before, $po_items);
                $previous = [];
                foreach ($before as $m) $previous[$links[$m['id_po_detail']]] = $m;
                foreach ($post['mat'] as $m) {
                    $old_coils = $previous[$m['id_po_detail']]['coils'] ?? [];
                    $new_coils = $m['coil'] ?? [];
                    $old_by_code = array_column($old_coils, null, 'kode_internal');
                    $new_by_code = array_column($new_coils, null, 'kode_internal');
                    $key = 'Item ' . $m['id_barang'] . ' (#' . $m['id_po_detail'] . ')';
                    if (count($old_coils) !== count($new_coils)) {
                        $audit['detail_changes'][$key . ' - Coil Count'] = ['old' => count($old_coils), 'new' => count($new_coils)];
                    }
                    $removed = array_diff_key($old_by_code, $new_by_code);
                    $added = array_diff_key($new_by_code, $old_by_code);
                    if ($removed || $added) {
                        $audit['detail_changes'][$key . ' - Internal Codes'] = [
                            'old' => implode(', ', array_keys($removed)), 'new' => implode(', ', array_keys($added)),
                        ];
                    }
                    foreach (array_intersect_key($new_by_code, $old_by_code) as $code => $coil) {
                        foreach (['no_coil', 'berat_bersih', 'berat_kotor', 'panjang', 'bpm', 'pack_no', 'qty_roll', 'is_baby_coil'] as $field) {
                            $old_value = $old_by_code[$code][$field] ?? null;
                            $new_value = $coil[$field] ?? null;
                            if ($old_value != $new_value) {
                                $audit['detail_changes'][$key . ' - ' . $code . ' - ' . $field] = ['old' => $old_value, 'new' => $new_value];
                            }
                        }
                    }
                }
            }
        } catch (InvalidArgumentException $e) {
            $this->db->trans_rollback();
            echo json_encode(['status' => 0, 'msg' => $e->getMessage()]);
            return;
        }

        $kurs_pib          = (float) str_replace(',', '', $post['kurs_pib'] ?? '');
        $total_kg_bersih   = (float) str_replace(',', '', $post['total_kg_bersih_pib'] ?? '');
        $insurance         = (float) str_replace(',', '', $post['insurance'] ?? '');
        $biaya_ls          = (float) str_replace(',', '', $post['biaya_ls'] ?? '');

        // Hitung total others
        $total_others = 0;
        if (isset($post['others_nilai']) && is_array($post['others_nilai'])) {
            foreach ($post['others_nilai'] as $val) {
                $total_others += (float) str_replace(',', '', $val ?? '');
            }
        }

        // ── Upload Doc PIB ──
        $file_original_name_pib = null;
        $file_hash_name_pib     = null;

        if (isset($_FILES['doc_pib']) && $_FILES['doc_pib']['error'] === UPLOAD_ERR_OK) {
            $upload_path = FCPATH . 'uploads/pib_ros/';
            if (!is_dir($upload_path)) {
                mkdir($upload_path, 0755, true);
            }

            $config_pib = [
                'upload_path'   => $upload_path,
                'allowed_types' => 'pdf|jpg|jpeg|png|xlsx|xls|doc|docx',
                'max_size'      => 10240,
                'encrypt_name'  => TRUE,
            ];
            $this->load->library('upload', $config_pib);
            $this->upload->initialize($config_pib);

            if ($this->upload->do_upload('doc_pib')) {
                $file_data              = $this->upload->data();
                $file_original_name_pib = $file_data['client_name'];
                $file_hash_name_pib     = $file_data['file_name'];
            } else {
                // JIKA UPLOAD GAGAL: Rollback database dan hentikan proses
                $this->db->trans_rollback();

                // Mengambil pesan error dari library CodeIgniter
                $error_msg = $this->upload->display_errors('', '');

                echo json_encode([
                    'status' => 0,
                    'msg'    => 'File upload failed: ' . $error_msg
                ]);
                return; // Berhenti di sini
            }
        }

        // ── File Excel packing list (diupload via parse_packing_list) ──
        $pl_file_original = trim((string) ($post['pl_file_original'] ?? ''));
        $pl_file_hash     = trim((string) ($post['pl_file_hash'] ?? ''));

        if ($is_new) {
            $id_ros = $this->New_ros_model->generate_no_ros();
        } else {
            $id_ros = $post['id_ros'];
        }

        // Ambil supplier info
        $get_supplier = $this->db->get_where('new_supplier', ['kode_supplier' => $post['id_supplier']])->row_array();

        // ── Tentukan tipe PO: Lokal atau Import ──
        $po_data_save  = $this->db->get_where('tr_purchase_order', ['no_po' => $post['no_po']])->row();
        $is_lokal_save = ($po_data_save && strtolower((string) $po_data_save->loi) === 'lokal');
        $jenis_po      = $is_lokal_save ? 'lokal' : 'import';

        // ── Header ──
        $header_data = [
            'id_supplier'        => $post['id_supplier'],
            'nm_supplier'        => $get_supplier ? $get_supplier['nama'] : '',
            'no_po'              => $post['no_po'],
            'jenis_po'           => $jenis_po,
            'no_surat'           => $post['no_surat'],
            'nilai_po_usd'       => (float) str_replace(',', '', $post['nilai_po_usd'] ?? ''),
            'kurs_pib'           => $kurs_pib,
            'nilai_po_pib_rp'    => (float) str_replace(',', '', $post['nilai_po_pib_rp'] ?? ''),
            'total_kg_kotor_pib' => (float) str_replace(',', '', $post['total_kg_kotor_pib'] ?? ''),
            'total_kg_bersih_pib' => $total_kg_bersih,
            'cost_bm'            => (float) str_replace(',', '', $post['cost_bm'] ?? ''),
            'cost_bm_kite'       => (float) str_replace(',', '', $post['cost_bm_kite'] ?? ''),
            'cost_bmt'           => (float) str_replace(',', '', $post['cost_bmt'] ?? ''),
            'cost_cukai'         => (float) str_replace(',', '', $post['cost_cukai'] ?? ''),
            'cost_ppn'           => (float) str_replace(',', '', $post['cost_ppn'] ?? ''),
            'cost_ppnbm'         => (float) str_replace(',', '', $post['cost_ppnbm'] ?? ''),
            'cost_pph_import'    => (float) str_replace(',', '', $post['cost_pph_import'] ?? ''),
            'biaya_ls'           => $biaya_ls,
            'ppn_ls'             => (float) str_replace(',', '', $post['ppn_ls'] ?? ''),
            'pph_ls'             => (float) str_replace(',', '', $post['pph_ls'] ?? ''),
            'insurance'             => $insurance,
            'no_pengajuan'          => $post['no_pengajuan'] ?? null,
            'no_billing'            => $post['no_billing'] ?? null,
            'tgl_billing'           => !empty($post['tgl_billing']) ? $post['tgl_billing'] : null,
            'no_invoice_ls'         => $post['no_invoice_ls'] ?? null,
            'no_insurance'          => $post['no_insurance'] ?? null,
        ];

        if ($file_original_name_pib) {
            $header_data['file_original_name_pib'] = $file_original_name_pib;
            $header_data['file_hash_name_pib']     = $file_hash_name_pib;
        }

        // Catat file Excel packing list terakhir yang diupload user (untuk tracking)
        if ($pl_file_hash !== '') {
            $header_data['file_original_name_packing_list'] = $pl_file_original !== '' ? $pl_file_original : $pl_file_hash;
            $header_data['file_hash_name_packing_list']     = basename($pl_file_hash);
        }

        if ($is_new) {
            $header_data['id']         = $id_ros;
            $header_data['status']     = 0;
            $header_data['created_by'] = $this->auth->user_id();
            $header_data['created_on'] = date('Y-m-d H:i:s');
            $this->db->insert('tr_ros_header', $header_data);
        } else {
            $header_data['modified_by'] = $this->auth->user_id();
            $header_data['modified_on'] = date('Y-m-d H:i:s');
            $this->db->update('tr_ros_header', $header_data, ['id' => $id_ros]);

            // Hapus material & coil lama
            $old_materials = $this->db->select('id')->get_where('tr_ros_material', ['id_ros' => $id_ros])->result_array();
            foreach ($old_materials as $om) {
                $this->db->delete('tr_ros_material_coil', ['id_ros_material' => $om['id']]);
            }
            $this->db->delete('tr_ros_material', ['id_ros' => $id_ros]);

            // Hapus pack lama
            $this->db->delete('tr_ros_pack', ['id_ros' => $id_ros]);

            // Hapus others lama dan insert ulang
            $this->db->delete('tr_ros_others', ['id_ros' => $id_ros]);
        }

        // ── Others Cost ──
        // Baris 349 (Estimasi)
        if (isset($post['others_keterangan']) && is_array($post['others_keterangan'])) {
            foreach ($post['others_keterangan'] as $idx => $ket) {
                // Tambahkan pengecekan isset untuk index $idx
                $nilai_raw = isset($post['others_nilai'][$idx]) ? $post['others_nilai'][$idx] : 0;
                $nilai_other = (float) str_replace(',', '', $nilai_raw ?? '');

                if (!empty($ket) || $nilai_other > 0) {
                    $no_others_raw = isset($post['others_no'][$idx]) ? $post['others_no'][$idx] : null;
                    $this->db->insert('tr_ros_others', [
                        'id_ros'     => $id_ros,
                        'no_others'  => $no_others_raw,
                        'keterangan' => $ket,
                        'nilai'      => $nilai_other,
                        'created_by' => $this->auth->user_id(),
                        'created_on' => date('Y-m-d H:i:s')
                    ]);
                }
            }
        }

        // ── Hitung total KG LS untuk prorate ──
        $total_kg_ls = 0;
        if (isset($post['mat']) && is_array($post['mat'])) {
            foreach ($post['mat'] as $mat) {
                $ls_flag = isset($mat['ls_flag']) ? $mat['ls_flag'] : 'TIDAK';
                if ($ls_flag == 'YA') {
                    $total_kg_ls += (float) str_replace(',', '', $mat['kg_unit'] ?? '');
                }
            }
        }

        // ── Forwarding cost rate berdasarkan tipe PO (lokal / import) ──
        $master_fwd = $this->db->get_where('master_forwarding_cost', [
            'tipe'      => $jenis_po,
            'is_delete' => '0'
        ])->row();
        $fwd_rate = ($master_fwd) ? (float) $master_fwd->value_cost : 0;

        // ── Materials ──
        $all_pack_coils = []; // Collect pack_no → coil data untuk generate tr_ros_pack nanti
        if (isset($post['mat']) && is_array($post['mat'])) {
            foreach ($post['mat'] as $mat) {
                $kg_unit         = (float) str_replace(',', '', $mat['kg_unit'] ?? '');
                $unit_price_usd  = (float) str_replace(',', '', $mat['unit_price_usd'] ?? '');
                $total_value_usd = (float) str_replace(',', '', $mat['total_value_usd'] ?? '');
                $total_value_rp  = $total_value_usd * $kurs_pib;
                $bm_persen       = (float) $mat['bm_persen'];
                $ls_flag         = isset($mat['ls_flag']) ? $mat['ls_flag'] : 'TIDAK';

                // Forwarding cost = Rate dari master_forwarding_cost (sesuai tipe lokal/import) * kg_unit
                $forwarding_cost = $fwd_rate * $kg_unit;

                if ($is_lokal_save) {
                    // PO Lokal: tidak ada komponen biaya impor tambahan
                    $bm_rp             = 0;
                    $prorate_ls        = 0;
                    $prorate_insurance = 0;
                    $prorate_others    = 0;
                } else {
                    $bm_rp = $total_value_rp * ($bm_persen / 100);

                    // Prorate LS
                    $prorate_ls = 0;
                    if ($ls_flag == 'YA' && $total_kg_ls > 0) {
                        $prorate_ls = $biaya_ls * ($kg_unit / $total_kg_ls);
                    }

                    // Prorate Insurance
                    $prorate_insurance = 0;
                    if ($total_kg_bersih > 0) {
                        $prorate_insurance = $insurance * ($kg_unit / $total_kg_bersih);
                    }

                    // Prorate Others
                    $prorate_others = 0;
                    if ($total_kg_bersih > 0) {
                        $prorate_others = $total_others * ($kg_unit / $total_kg_bersih);
                    }
                }

                // Total Nilai Inventory
                $total_nilai_inventory = $total_value_rp + $bm_rp + $prorate_ls + $forwarding_cost + $prorate_insurance + $prorate_others;

                // Cost Book
                $cost_book = ($kg_unit > 0) ? $total_nilai_inventory / $kg_unit : 0;

                $this->db->insert('tr_ros_material', [
                    'id_ros'               => $id_ros,
                    'id_po_detail'         => $mat['id_po_detail'],
                    'id_barang'            => $mat['id_barang'],
                    'nm_barang'            => $mat['nm_barang'],
                    'nm_erp'               => $mat['nm_erp'],
                    'nm_alias'             => $mat['nm_alias'],
                    'kg_unit'              => $kg_unit,
                    'unit_price_usd'       => $unit_price_usd,
                    'total_value_usd'      => $total_value_usd,
                    'total_value_rp'       => $total_value_rp,
                    'bm_persen'            => $bm_persen,
                    'bm_rp'                => $bm_rp,
                    'prorate_ls'           => $prorate_ls,
                    'forwarding_cost'      => $forwarding_cost,
                    'prorate_insurance'    => $prorate_insurance,
                    'prorate_others'       => $prorate_others,
                    'total_nilai_inventory' => $total_nilai_inventory,
                    'cost_book'            => $cost_book,
                    'ls_flag'              => $ls_flag,
                    'created_by'           => $this->auth->user_id(),
                    'created_on'           => date('Y-m-d H:i:s')
                ]);

                $id_ros_material = $this->db->insert_id();

                // ── Coils ──
                if (isset($mat['coil']) && is_array($mat['coil'])) {
                    // Hitung jumlah coil valid dulu
                    $valid_coils = [];
                    foreach ($mat['coil'] as $coil) {
                        $berat_kotor  = (float) str_replace(',', '', $coil['berat_kotor'] ?? '');
                        $berat_bersih = (float) str_replace(',', '', $coil['berat_bersih'] ?? '');
                        if ($berat_kotor > 0 || !empty($coil['no_coil'])) {
                            $valid_coils[] = $coil;
                        }
                    }

                    // Pisahkan mother coils dan baby coils
                    $mother_coils_save = [];
                    $baby_coils_save   = [];
                    foreach ($valid_coils as $coil) {
                        if (isset($coil['is_baby_coil']) && (int) $coil['is_baby_coil'] === 1) {
                            $baby_coils_save[] = $coil;
                        } else {
                            $mother_coils_save[] = $coil;
                        }
                    }

                    // Hitung jumlah coil fisik (baby + normal, skip mother yang punya baby)
                    $physical_coil_count = 0;
                    foreach ($mother_coils_save as $mc) {
                        $mc_qty = isset($mc['qty_roll']) ? (int) $mc['qty_roll'] : 1;
                        if ($mc_qty <= 1) {
                            $physical_coil_count++; // normal coil (tanpa baby)
                        }
                    }
                    $physical_coil_count += count($baby_coils_save ?? []);
                    $price_per_coil_physical = ($physical_coil_count > 0) ? $total_nilai_inventory / $physical_coil_count : 0;

                    // Mapping no_coil mother → inserted ID
                    $mother_id_map_save = [];

                    // Insert Mother Coils terlebih dahulu
                    foreach ($mother_coils_save as $coil) {
                        $coil_pack_no = isset($coil['pack_no']) && $coil['pack_no'] !== '' ? (int) $coil['pack_no'] : null;
                        $coil_qty_roll = isset($coil['qty_roll']) ? (int) $coil['qty_roll'] : 1;

                        // Mother dengan baby → price = 0, Normal coil → price = price_per_coil_physical
                        $mother_price = ($coil_qty_roll > 1) ? 0 : $price_per_coil_physical;

                        $this->db->insert('tr_ros_material_coil', [
                            'id_ros_material' => $id_ros_material,
                            'no_coil'         => $coil['no_coil'],
                            'berat_kotor'     => (float) str_replace(',', '', $coil['berat_kotor'] ?? ''),
                            'berat_bersih'    => (float) str_replace(',', '', $coil['berat_bersih'] ?? ''),
                            'panjang'         => (float) str_replace(',', '', $coil['panjang'] ?? ''),
                            'qty_roll'        => $coil_qty_roll,
                            'kode_internal'   => isset($coil['kode_internal']) ? $coil['kode_internal'] : '',
                            'parent_coil_id'  => null,
                            'is_baby_coil'    => 0,
                            'bpm'             => isset($coil['bpm']) ? (float) str_replace(',', '', $coil['bpm'] ?? '') : 0,
                            'price_per_coil'  => $mother_price,
                            'created_by'      => $this->auth->user_id(),
                            'created_on'      => date('Y-m-d H:i:s')
                        ]);

                        $coil_id_inserted = $this->db->insert_id();
                        $mother_id_map_save[(string) ($coil['no_coil'] ?? '')] = $coil_id_inserted;

                        // Collect pack_no untuk proses nanti
                        if ($coil_pack_no !== null) {
                            if (!isset($all_pack_coils[$coil_pack_no])) {
                                $all_pack_coils[$coil_pack_no] = [];
                            }
                            $all_pack_coils[$coil_pack_no][] = [
                                'coil_id' => $coil_id_inserted,
                                'id_ros_material' => $id_ros_material
                            ];
                        }
                    }

                    // Insert Baby Coils dengan parent_coil_id
                    foreach ($baby_coils_save as $coil) {
                        $coil_pack_no = isset($coil['pack_no']) && $coil['pack_no'] !== '' ? (int) $coil['pack_no'] : null;

                        // Resolve parent_coil_id: cari mother coil dari no_coil baby
                        // Baby no_coil format: PARENT-01, PARENT-02, jadi parent = semua sebelum -XX terakhir
                        $parent_coil_id = null;
                        $no_coil_str = $coil['no_coil'];
                        $last_dash = strrpos($no_coil_str, '-');
                        if ($last_dash !== false) {
                            $parent_no_coil = substr((string) $no_coil_str, 0, $last_dash);
                            if (isset($mother_id_map_save[$parent_no_coil])) {
                                $parent_coil_id = $mother_id_map_save[$parent_no_coil];
                            }
                        }

                        $this->db->insert('tr_ros_material_coil', [
                            'id_ros_material' => $id_ros_material,
                            'no_coil'         => $coil['no_coil'],
                            'berat_kotor'     => (float) str_replace(',', '', $coil['berat_kotor'] ?? ''),
                            'berat_bersih'    => (float) str_replace(',', '', $coil['berat_bersih'] ?? ''),
                            'panjang'         => (float) str_replace(',', '', $coil['panjang'] ?? ''),
                            'qty_roll'        => 1,
                            'kode_internal'   => isset($coil['kode_internal']) ? $coil['kode_internal'] : '',
                            'parent_coil_id'  => $parent_coil_id,
                            'is_baby_coil'    => 1,
                            'bpm'             => isset($coil['bpm']) ? (float) str_replace(',', '', $coil['bpm'] ?? '') : 0,
                            'price_per_coil'  => $price_per_coil_physical,
                            'created_by'      => $this->auth->user_id(),
                            'created_on'      => date('Y-m-d H:i:s')
                        ]);

                        $coil_id_inserted = $this->db->insert_id();

                        // Collect pack_no untuk proses nanti
                        if ($coil_pack_no !== null) {
                            if (!isset($all_pack_coils[$coil_pack_no])) {
                                $all_pack_coils[$coil_pack_no] = [];
                            }
                            $all_pack_coils[$coil_pack_no][] = [
                                'coil_id' => $coil_id_inserted,
                                'id_ros_material' => $id_ros_material
                            ];
                        }
                    }
                }
            }
        }

        // ── Generate Pack records dari data coil ──
        if (!empty($all_pack_coils)) {
            $material_pack_assigned = [];
            $generated_packs = [];
            foreach ($all_pack_coils as $pack_no => $pack_coil_list) {
                $pack_code = $this->New_ros_model->generate_pack_code($generated_packs);
                $generated_packs[] = $pack_code;
                $saved = $this->db->insert('tr_ros_pack', [
                    'id_ros'     => $id_ros,
                    'pack_no'    => $pack_no,
                    'pack_code'  => $pack_code,
                    'created_by' => $this->auth->user_id(),
                    'created_on' => date('Y-m-d H:i:s')
                ]);
                if (!$saved) {
                    throw new RuntimeException('Could not insert ROS pack.');
                }
                $id_ros_pack = $this->db->insert_id();

                // Update id_ros_pack di coils
                foreach ($pack_coil_list as $pc) {
                    $this->db->update('tr_ros_material_coil', ['id_ros_pack' => $id_ros_pack], ['id' => $pc['coil_id']]);
                    // Track pack per material
                    if (!isset($material_pack_assigned[(string) ($pc['id_ros_material'] ?? '')])) {
                        $material_pack_assigned[(string) ($pc['id_ros_material'] ?? '')] = $id_ros_pack;
                    }
                }
            }

            // Update id_ros_pack di tr_ros_material
            foreach ($material_pack_assigned as $mat_id => $pack_id) {
                $this->db->update('tr_ros_material', ['id_ros_pack' => $pack_id], ['id' => $mat_id]);
            }
        }

        $persisted = $this->New_ros_model->get_packing_list_statuses([$id_ros])[$id_ros];
        $submitted_count = array_sum(array_map(static function ($m) { return count($m['coil'] ?? []); }, $post['mat']));
        if ($persisted['record_count'] !== $submitted_count
            || ($submitted_count > 0 && $persisted['status'] !== 'complete')) {
            $this->db->trans_rollback();
            $message = 'The packing list could not be saved completely. ' . ($persisted['errors'][0] ?? '');
            write_log('New ROS', 'Save ROS', 'Failed to save packing list: ' . $id_ros, ['error' => $message], null, 0);
            echo json_encode(['status' => 0, 'msg' => $message]);
            return;
        }

        // ── Hitung dan simpan GL Values ke tr_ros_header ──
        $this->_calculate_and_save_gl_values($id_ros);

        if ($this->db->trans_status() === false) {
            $this->db->trans_rollback();
            write_log('New ROS', 'Save ROS', 'Failed to save ROS data: ' . $id_ros, $post, null, 0);
            echo json_encode(['status' => 0, 'msg' => 'Failed to save ROS data.']);
        } else {
            if (!$is_new) {
                $audit['new'] = $this->New_ros_model->get_header($id_ros);
            }
            if (!$this->db->trans_commit()) {
                throw new RuntimeException('Could not commit the ROS save transaction.');
            }
            write_log('New ROS', 'Save ROS', 'ROS data saved successfully: ' . $id_ros, $is_new ? $post : $audit, null, 1);
            echo json_encode(['status' => 1, 'msg' => 'ROS data saved successfully.', 'id' => $id_ros]);
        }
    }

    // ─── DELETE ───────────────────────────────────────────────────────
    public function delete()
    {
        $id_ros = $this->input->post('id');

        $this->db->trans_begin();

        // Hapus coils
        $materials = $this->db->select('id')->get_where('tr_ros_material', ['id_ros' => $id_ros])->result_array();
        foreach ($materials as $m) {
            $this->db->delete('tr_ros_material_coil', ['id_ros_material' => $m['id']]);
        }
        $this->db->delete('tr_ros_material', ['id_ros' => $id_ros]);
        $this->db->delete('tr_ros_pack', ['id_ros' => $id_ros]);
        $this->db->delete('tr_ros_others', ['id_ros' => $id_ros]);
        $this->db->delete('tr_ros_header', ['id' => $id_ros]);

        if ($this->db->trans_status() === false) {
            $this->db->trans_rollback();
            write_log('New ROS', 'Delete ROS', 'Failed to delete ROS: ' . $id, array('id' => $id), null, 0);
            echo json_encode(['status' => 0]);
        } else {
            $this->db->trans_commit();
            write_log('New ROS', 'Delete ROS', 'Successfully deleted ROS: ' . $id, array('id' => $id), null, 1);
            echo json_encode(['status' => 1]);
        }
    }

    // ─── DOWNLOAD TEMPLATE EXCEL ─────────────────────────────────────
    public function download_template()
    {
        // Format input baru: JSON array of { nm_alias, count }
        $materials_coil_json = $this->input->post('materials_coil');
        $materials_coil = json_decode((string) $materials_coil_json, true);

        if (empty($materials_coil)) {
            show_error('No material data available.');
            return;
        }

        set_time_limit(0);
        ini_set('memory_limit', '512M');
        $this->load->library('PHPExcel');

        $objPHPExcel = new PHPExcel();
        $sheet = $objPHPExcel->getActiveSheet();
        $sheet->setTitle('Packing List');

        // ── Style Header ──
        $headerStyle = array(
            'font' => array('bold' => true, 'size' => 10),
            'alignment' => array(
                'horizontal' => PHPExcel_Style_Alignment::HORIZONTAL_CENTER,
                'vertical'   => PHPExcel_Style_Alignment::VERTICAL_CENTER,
                'wrapText'   => true,
            ),
            'borders' => array(
                'allborders' => array('style' => PHPExcel_Style_Border::BORDER_THIN),
            ),
            'fill' => array(
                'fillType'   => PHPExcel_Style_Fill::FILL_SOLID,
                'startColor' => array('rgb' => 'D9E1F2'),
            ),
        );

        // ── Style Data (baris biasa) ──
        $dataStyle = array(
            'borders' => array(
                'allborders' => array('style' => PHPExcel_Style_Border::BORDER_THIN),
            ),
            'alignment' => array(
                'vertical' => PHPExcel_Style_Alignment::VERTICAL_CENTER,
            ),
        );

        // ── Style baris nama material (warna berbeda per group) ──
        $matColors = ['EBF5FB', 'E9F7EF', 'FEF9E7', 'F9EBEA', 'F4ECF7'];

        // ── Kolom widths ──
        $sheet->getColumnDimension('A')->setWidth(20);  // COIL NO.
        $sheet->getColumnDimension('B')->setWidth(40);  // Alias Name
        $sheet->getColumnDimension('C')->setWidth(40);  // Original Name (nm_barang)
        $sheet->getColumnDimension('D')->setWidth(12);  // N.W.
        $sheet->getColumnDimension('E')->setWidth(12);  // G.W.
        $sheet->getColumnDimension('F')->setWidth(12);  // LENGTH
        $sheet->getColumnDimension('G')->setWidth(10);  // BPM
        $sheet->getColumnDimension('H')->setWidth(12);  // Qty Roll
        $sheet->getColumnDimension('I')->setWidth(10);  // Pack
        $sheet->getColumnDimension('J')->setWidth(16);  // ID PO Detail

        // ── Header Row ──
        $sheet->setCellValue('A1', 'COIL NO.');
        $sheet->setCellValue('B1', 'Alias Name');
        $sheet->setCellValue('C1', 'Original Name');
        $sheet->setCellValue('D1', "N.W.\n(KGS)");
        $sheet->setCellValue('E1', "G.W.\n(KGS)");
        $sheet->setCellValue('F1', "LENGTH\n(M)");
        $sheet->setCellValue('G1', 'BPM');
        $sheet->setCellValue('H1', "Qty\nRoll");
        $sheet->setCellValue('I1', 'Pack');
        $sheet->setCellValue('J1', 'ID PO Detail');
        $sheet->getStyle('A1:J1')->applyFromArray($headerStyle);
        $sheet->getRowDimension(1)->setRowHeight(30);

        // ── Data Rows: 1 baris per coil, sudah disiapkan sesuai jumlah ──
        $row       = 2;
        $colorIdx  = 0;
        foreach ($materials_coil as $mat) {
            $nm_alias  = isset($mat['nm_alias'])  ? $mat['nm_alias']  : '';
            $nm_barang = isset($mat['nm_barang']) ? $mat['nm_barang'] : '';
            $count     = isset($mat['count'])     ? max(1, (int) $mat['count']) : 1;
            $bgColor   = $matColors[$colorIdx % count($matColors ?? [])];

            // Style khusus per material group (warna berbeda)
            $matStyle = array(
                'borders' => array(
                    'allborders' => array('style' => PHPExcel_Style_Border::BORDER_THIN),
                ),
                'fill' => array(
                    'fillType'   => PHPExcel_Style_Fill::FILL_SOLID,
                    'startColor' => array('rgb' => $bgColor),
                ),
                'alignment' => array(
                    'vertical' => PHPExcel_Style_Alignment::VERTICAL_CENTER,
                ),
            );

            for ($c = 1; $c <= $count; $c++) {
                $sheet->setCellValue('A' . $row, '');           // COIL NO — user isi
                $sheet->setCellValue('B' . $row, $nm_alias);    // Nama Lain/Alias — sudah terisi
                $sheet->setCellValue('C' . $row, $nm_barang);   // Nama Asli — sudah terisi
                $sheet->setCellValue('D' . $row, '');            // N.W.
                $sheet->setCellValue('E' . $row, '');            // G.W.
                $sheet->setCellValue('F' . $row, '');            // LENGTH
                $sheet->setCellValue('G' . $row, '');            // BPM
                $sheet->setCellValue('H' . $row, '');            // Qty Roll
                $sheet->setCellValue('I' . $row, '');            // Pack

                $sheet->setCellValue('J' . $row, $mat['id_po_detail'] ?? '');
                $sheet->getStyle('A' . $row . ':J' . $row)->applyFromArray($matStyle);
                $sheet->getRowDimension($row)->setRowHeight(18);
                $row++;
            }

            // Baris kosong pemisah antar material (kecuali material terakhir)
            if ($colorIdx < count($materials_coil ?? []) - 1) {
                $sheet->getRowDimension($row)->setRowHeight(18);
                $row++;
            }

            $colorIdx++;
        }

        // ── Freeze panes pada row pertama data ──
        $sheet->freezePane('A2');

        // ── Output ──
        $filename = 'Template_Packing_List_' . date('Ymd_His') . '.xlsx';

        ob_end_clean();
        header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        header('Content-Disposition: attachment;filename="' . $filename . '"');
        header('Cache-Control: max-age=0');

        $objWriter = PHPExcel_IOFactory::createWriter($objPHPExcel, 'Excel2007');
        $objWriter->save('php://output');
        exit;
    }

    // ─── PARSE PACKING LIST (Excel) → Return JSON tanpa save ────────
    // Bisa dipakai untuk ROS baru (belum disimpan) maupun edit
    public function parse_packing_list()
    {
        $id_ros = $this->input->post('id_ros');
        $no_po = $this->input->post('no_po');
        $id_supplier = $this->input->post('id_supplier');
        if ($id_ros && $id_ros !== 'New') {
            $this->auth->restrict($this->managePermission);
            $header = $this->New_ros_model->get_header($id_ros);
            if (!$header || (string) $header['status'] !== '0' || $header['no_po'] !== $no_po) {
                echo json_encode(['status' => 0, 'msg' => 'Select the purchase order of a draft ROS.']);
                return;
            }
        } else {
            $this->auth->restrict($this->addPermission);
        }
        $materials = $this->New_ros_model->get_po_materials($no_po);
        if (!$materials || (string) $materials[0]['id_suplier'] !== (string) $id_supplier) {
            echo json_encode(['status' => 0, 'msg' => 'Select a valid supplier and purchase order first.']);
            return;
        }

        // Upload file
        $config['upload_path']   = FCPATH . 'uploads/new_ros/';
        $config['allowed_types'] = 'xlsx|xls';
        $config['max_size']      = 10240;
        $config['encrypt_name']  = TRUE;

        if (!is_dir($config['upload_path'])) {
            mkdir($config['upload_path'], 0755, true);
        }

        $this->load->library('upload', $config);
        $this->upload->initialize($config);

        if (!$this->upload->do_upload('file_packing_list')) {
            echo json_encode(['status' => 0, 'msg' => strip_tags($this->upload->display_errors())]);
            return;
        }

        $file_data     = $this->upload->data();
        $file_path     = $file_data['full_path'];
        $original_name = $file_data['client_name'];
        $hash_name     = $file_data['file_name'];

        // Ambil inisial supplier
        $id_supplier = $this->input->post('id_supplier');
        $supplier = $this->db->get_where('new_supplier', ['kode_supplier' => $id_supplier])->row_array();
        $inisial  = isset($supplier['inisial']) ? $supplier['inisial'] : '';

        // Existing coil count (untuk counter kode internal)
        $existing_count = (int) $this->input->post('existing_coil_count');

        // Parse Excel
        set_time_limit(0);
        ini_set('memory_limit', '512M');
        $this->load->library('PHPExcel');

        try {
            $objReader = PHPExcel_IOFactory::createReaderForFile($file_path);
            $objReader->setReadDataOnly(true);
            $objPHPExcel = $objReader->load($file_path);
        } catch (Exception $e) {
            echo json_encode(['status' => 0, 'msg' => 'Failed to read Excel file: ' . $e->getMessage()]);
            return;
        }

        $sheet   = $objPHPExcel->getActiveSheet();
        $highRow = $sheet->getHighestRow();

        // Mapping kolom
        // ── Deteksi header row & mapping kolom (format baru) ──
        $start_row      = 2;
        $col_coil_no    = 'A';
        $col_nama_alias = 'B';
        $col_nm_barang  = 'C';
        $col_nw         = 'D';
        $col_gw         = 'E';
        $col_length     = 'F';
        $col_bpm        = 'G';
        $col_qty_roll   = 'H';
        $col_pack       = 'I';

        for ($r = 1; $r <= min($highRow, 10); $r++) {
            $cellA = strtolower(trim((string) $sheet->getCell('A' . $r)->getValue()));
            $cellB = strtolower(trim((string) $sheet->getCell('B' . $r)->getValue()));

            if (strpos((string) $cellA, 'coil no') !== false) {
                // Format baru: A=COIL NO, B=Alias, C=Nama Asli, D=NW, E=GW, F=Length, G=BPM, H=Qty Roll, I=Pack
                $col_coil_no    = 'A';
                $col_nama_alias = 'B';
                $col_nm_barang  = 'C';
                $col_nw         = 'D';
                $col_gw         = 'E';
                $col_length     = 'F';
                $col_bpm        = 'G';
                $col_qty_roll   = 'H';
                $col_pack       = 'I';
                $start_row      = $r + 1;
                break;
            } elseif (strpos((string) $cellB, 'coil no') !== false) {
                // Format lama fallback: B=COIL NO, C=Alias, D=Number, E=NW, F=GW, G=Length, H=BPM, I=Qty Roll, J=Pack
                $col_coil_no    = 'B';
                $col_nama_alias = 'C';
                $col_nm_barang  = 'D';
                $col_nw         = 'E';
                $col_gw         = 'F';
                $col_length     = 'G';
                $col_bpm        = 'H';
                $col_qty_roll   = 'I';
                $col_pack       = 'J';
                $start_row      = $r + 1;
                break;
            }
        }

        $id_column = $col_pack === 'I' ? 'J' : 'K';
        $has_detail_id = strtolower(trim((string) $sheet->getCell($id_column . ($start_row - 1))->getValue())) === 'id po detail';

        $counter = $existing_count + 1;
        $coils   = [];
        $row_errors = [];

        for ($row = $start_row; $row <= $highRow; $row++) {
            $getCellValue = function ($col) use ($sheet, $row) {
                $cell = $sheet->getCell($col . $row);
                if ($cell->getDataType() == PHPExcel_Cell_DataType::TYPE_FORMULA) {
                    return $cell->getOldCalculatedValue();
                }
                return $cell->getValue();
            };

            $coil_no    = trim((string) $getCellValue($col_coil_no));
            $nama_alias = trim((string) $getCellValue($col_nama_alias));
            $nm_barang  = trim((string) $getCellValue($col_nm_barang));
            $nw         = $getCellValue($col_nw);
            $gw         = $getCellValue($col_gw);
            $length     = $getCellValue($col_length);
            $bpm        = $getCellValue($col_bpm);
            $qty_roll   = $getCellValue($col_qty_roll);
            $pack       = $getCellValue($col_pack);

            $detail_id = $has_detail_id ? $getCellValue($id_column) : '';
            if (strtolower($coil_no) === 'total') continue;
            $cells = [$coil_no, $nama_alias, $nm_barang, $nw, $gw, $length, $bpm, $qty_roll, $pack, $detail_id];
            if (!array_filter($cells, static function ($value) { return trim((string) $value) !== ''; })) continue;

            $errors = $this->New_ros_model->packing_coil_field_errors([
                'no_coil' => $coil_no, 'berat_bersih' => $nw, 'berat_kotor' => $gw,
                'panjang' => $length, 'bpm' => $bpm, 'qty_roll' => $qty_roll, 'pack_no' => $pack,
            ], false);
            $matched_material = $this->New_ros_model->match_packing_material($materials, $detail_id, $nm_barang, $nama_alias);
            $matched_detail_id = $matched_material['id_po_detail'] ?? null;
            if ($matched_detail_id === null) $errors[] = 'Material must match a unique PO detail';
            if ($errors) {
                $row_errors[] = 'Excel row ' . $row . ': ' . implode('; ', $errors) . '.';
                continue;
            }

            $nw_val     = (float) str_replace(',', '', (string) $nw);
            $gw_val     = (float) str_replace(',', '', (string) $gw);
            $length_val = (float) str_replace(',', '', (string) $length);
            $bpm_val    = (float) str_replace(',', '', (string) $bpm);
            $qty_roll_val = max(1, (int) $qty_roll);
            $pack_val     = trim((string) $pack) !== '' ? (int) $pack : null;

            // Jika qty_roll > 1, insert mother coil + baby coils
            if ($qty_roll_val > 1) {
                $nw_avg = $nw_val / $qty_roll_val;
                $gw_avg = $gw_val / $qty_roll_val;

                // Mother Coil (record induk)
                $kode_internal_mother = $inisial . '-' . $coil_no . '-' . str_pad((string) $counter, 3, '0', STR_PAD_LEFT);
                $coils[] = [
                    'no_coil'        => $coil_no,
                    'parent_no_coil' => null,
                    'is_baby_coil'   => 0,
                    'qty_roll'       => $qty_roll_val,
                    'pack_no'        => $pack_val,
                    'id_po_detail'   => $matched_detail_id,
                    'excel_row'      => $row,
                    'nama_alias'     => $nama_alias,
                    'nm_barang'      => $nm_barang,
                    'berat_bersih'   => $nw_val,
                    'berat_kotor'    => $gw_val,
                    'panjang'        => $length_val,
                    'bpm'            => $bpm_val,
                    'kode_internal'  => $kode_internal_mother,
                ];
                $counter++;

                // Baby Coils (pecahan)
                for ($bc = 1; $bc <= $qty_roll_val; $bc++) {
                    $baby_coil_no  = $coil_no . '-' . str_pad((string) $bc, 2, '0', STR_PAD_LEFT);
                    $kode_internal = $inisial . '-' . $baby_coil_no . '-' . str_pad((string) $counter, 3, '0', STR_PAD_LEFT);

                    $coils[] = [
                        'no_coil'        => $baby_coil_no,
                        'parent_no_coil' => $coil_no,
                        'is_baby_coil'   => 1,
                        'qty_roll'       => 1,
                        'pack_no'        => $pack_val,
                        'id_po_detail'   => $matched_detail_id,
                        'excel_row'      => $row,
                        'nama_alias'     => $nama_alias,
                        'nm_barang'      => $nm_barang,
                        'berat_bersih'   => round($nw_avg, 4),
                        'berat_kotor'    => round($gw_avg, 4),
                        'panjang'        => $length_val,
                        'bpm'            => $bpm_val,
                        'kode_internal'  => $kode_internal,
                    ];
                    $counter++;
                }
            } else {
                $kode_internal = $inisial . '-' . $coil_no . '-' . str_pad((string) $counter, 3, '0', STR_PAD_LEFT);

                $coils[] = [
                    'no_coil'        => $coil_no,
                    'parent_no_coil' => null,
                    'is_baby_coil'   => 0,
                    'qty_roll'       => 1,
                    'pack_no'        => $pack_val,
                    'id_po_detail'   => $matched_detail_id,
                    'excel_row'      => $row,
                    'nama_alias'     => $nama_alias,
                    'nm_barang'      => $nm_barang,
                    'berat_bersih'   => $nw_val,
                    'berat_kotor'    => $gw_val,
                    'panjang'        => $length_val,
                    'bpm'            => $bpm_val,
                    'kode_internal'  => $kode_internal,
                ];
                $counter++;
            }
        }

        if ($row_errors) {
            echo json_encode(['status' => 0, 'msg' => 'Check the packing list Excel rows.', 'errors' => $row_errors]);
            return;
        }
        $by_detail = [];
        foreach ($coils as $coil) $by_detail[$coil['id_po_detail']][] = $coil;
        foreach ($materials as &$material) $material['coils'] = $by_detail[$material['id_po_detail']] ?? [];
        unset($material);
        $packing = $this->New_ros_model->packing_list_validation($materials);

        echo json_encode([
            'status'        => 1,
            'validation'    => $packing,
            'msg'           => 'Successfully read ' . count($coils ?? []) . ' coil rows.',
            'coils'         => $coils,
            'total'         => count($coils ?? []),
            'file_original' => $original_name,
            'file_hash'     => $hash_name,
        ]);
    }

    // ─── UPLOAD PACKING LIST (Excel) → Simpan ke tabel sementara ────
    public function upload_packing_list()
    {
        $id_ros = $this->input->post('id_ros');
        if (!$id_ros || $id_ros == 'New') {
            echo json_encode(['status' => 0, 'msg' => 'Please save the ROS first before uploading the packing list.']);
            return;
        }

        // Cek ROS exists
        $header = $this->New_ros_model->get_header($id_ros);
        if (!$header || (string) $header['status'] !== '0') {
            echo json_encode(['status' => 0, 'msg' => 'Only a draft ROS can accept a packing list.']);
            return;
        }

        $existing = $this->New_ros_model->get_packing_list_statuses([$id_ros])[$id_ros];
        if ($existing['record_count'] > 0) {
            echo json_encode(['status' => 0, 'msg' => 'Open Edit ROS to replace an existing packing list.']);
            return;
        }

        // Upload file
        $config['upload_path']   = FCPATH . 'uploads/new_ros/';
        $config['allowed_types'] = 'xlsx|xls';
        $config['max_size']      = 10240; // 10MB
        $config['encrypt_name']  = TRUE;

        // Buat folder jika belum ada
        if (!is_dir($config['upload_path'])) {
            mkdir($config['upload_path'], 0755, true);
        }

        $this->load->library('upload', $config);
        $this->upload->initialize($config);

        if (!$this->upload->do_upload('file_packing_list')) {
            echo json_encode(['status' => 0, 'msg' => strip_tags($this->upload->display_errors())]);
            return;
        }

        $file_data     = $this->upload->data();
        $file_path     = $file_data['full_path'];
        $original_name = $file_data['client_name'];
        $hash_name     = $file_data['file_name'];

        // Parse Excel
        set_time_limit(0);
        ini_set('memory_limit', '512M');
        $this->load->library('PHPExcel');

        try {
            $objReader = PHPExcel_IOFactory::createReaderForFile($file_path);
            $objReader->setReadDataOnly(true); // baca cached value saja, tidak kalkulasi ulang
            $objPHPExcel = $objReader->load($file_path);
        } catch (Exception $e) {
            echo json_encode(['status' => 0, 'msg' => 'Failed to read Excel file: ' . $e->getMessage()]);
            return;
        }

        $sheet    = $objPHPExcel->getActiveSheet();
        $highRow  = $sheet->getHighestRow();

        // Ambil materials untuk ROS ini
        $materials = $this->New_ros_model->get_materials($id_ros);
        if (empty($materials)) {
            echo json_encode(['status' => 0, 'msg' => 'No materials found in this ROS. Please load PO data and save first.']);
            return;
        }

        // Ambil inisial supplier
        $supplier = $this->db->get_where('new_supplier', ['kode_supplier' => $header['id_supplier']])->row_array();
        $inisial  = isset($supplier['inisial']) ? $supplier['inisial'] : '';

        // Hapus data temp lama untuk ROS + session ini
        $session_id = session_id();
        $this->db->delete('tr_ros_upload_temp', ['id_ros' => $id_ros, 'session_id' => $session_id]);

        // Cari header row dan tentukan mapping kolom
        // Format Excel baru: A: COIL NO. | B: Alias Name | C: Original Name | D: N.W. | E: G.W. | F: LENGTH | G: BPM | H: Qty Roll | I: Pack
        $start_row   = 2;
        $col_coil_no = 'A';
        $col_nama_po = 'B';
        $col_number  = 'C';
        $col_nw      = 'D';
        $col_gw      = 'E';
        $col_length  = 'F';
        $col_bpm     = 'G';
        $col_qty_roll = 'H';
        $col_pack    = 'I';

        for ($r = 1; $r <= min($highRow, 10); $r++) {
            $cellA = strtolower(trim((string) $sheet->getCell('A' . $r)->getValue()));
            $cellB = strtolower(trim((string) $sheet->getCell('B' . $r)->getValue()));

            if (strpos((string) $cellA, 'coil no') !== false) {
                // Format baru: Data mulai dari kolom A
                $col_coil_no  = 'A';
                $col_nama_po  = 'B';
                $col_number   = 'C';
                $col_nw       = 'D';
                $col_gw       = 'E';
                $col_length   = 'F';
                $col_bpm      = 'G';
                $col_qty_roll = 'H';
                $col_pack     = 'I';
                $start_row    = $r + 1;
                break;
            } elseif (strpos((string) $cellB, 'coil no') !== false) {
                // Format lama fallback: Data mulai dari kolom B
                $col_coil_no  = 'B';
                $col_nama_po  = 'C';
                $col_number   = 'D';
                $col_nw       = 'E';
                $col_gw       = 'F';
                $col_length   = 'G';
                $col_bpm      = 'H';
                $col_qty_roll = 'I';
                $col_pack     = 'J';
                $start_row    = $r + 1;
                break;
            }
        }

        $id_column = $col_pack === 'I' ? 'J' : 'K';
        $has_detail_id = strtolower(trim((string) $sheet->getCell($id_column . ($start_row - 1))->getValue())) === 'id po detail';

        // Hitung existing coil count untuk counter kode internal
        $this->db->select('c.id');
        $this->db->from('tr_ros_material_coil c');
        $this->db->join('tr_ros_material m', 'm.id = c.id_ros_material');
        $this->db->where('m.id_ros', $id_ros);
        $existing_count = $this->db->get()->num_rows();
        $counter = $existing_count + 1;

        $rows_parsed = 0;
        $rows_matched = 0;
        $row_errors = [];

        for ($row = $start_row; $row <= $highRow; $row++) {
            $getCellValue = function ($col) use ($sheet, $row) {
                $cell = $sheet->getCell($col . $row);
                if ($cell->getDataType() == PHPExcel_Cell_DataType::TYPE_FORMULA) {
                    return $cell->getOldCalculatedValue();
                }
                return $cell->getValue();
            };

            $coil_no     = trim((string) $getCellValue($col_coil_no));
            $nm_po       = trim((string) $getCellValue($col_nama_po));
            $coil_number = $getCellValue($col_number);
            $nw          = $getCellValue($col_nw);
            $gw          = $getCellValue($col_gw);
            $length      = $getCellValue($col_length);
            $bpm         = $getCellValue($col_bpm);
            $qty_roll    = $getCellValue($col_qty_roll);
            $pack        = $getCellValue($col_pack);

            $detail_id = $has_detail_id ? $getCellValue($id_column) : '';
            if (strtolower($coil_no) === 'total') continue;
            $cells = [$coil_no, $nm_po, $coil_number, $nw, $gw, $length, $bpm, $qty_roll, $pack, $detail_id];
            if (!array_filter($cells, static function ($value) { return trim((string) $value) !== ''; })) continue;
            $errors = $this->New_ros_model->packing_coil_field_errors([
                'no_coil' => $coil_no, 'berat_bersih' => $nw, 'berat_kotor' => $gw,
                'panjang' => $length, 'bpm' => $bpm, 'qty_roll' => $qty_roll, 'pack_no' => $pack,
            ], false);
            $matched_material = $this->New_ros_model->match_packing_material($materials, $detail_id, $coil_number, $nm_po);
            if (!$matched_material) $errors[] = 'Material must match a unique PO detail';
            if ($errors) {
                $row_errors[] = 'Excel row ' . $row . ': ' . implode('; ', $errors) . '.';
                continue;
            }

            $nw_val       = (float) str_replace(',', '', (string) $nw);
            $gw_val       = (float) str_replace(',', '', (string) $gw);
            $length_val   = (float) str_replace(',', '', (string) $length);
            $bpm_val      = (float) str_replace(',', '', (string) $bpm);
            $qty_roll_val = max(1, (int) $qty_roll);
            $pack_val     = trim((string) $pack) !== '' ? (int) $pack : null;

            // Match material
            $id_ros_material = $matched_material['id'] ?? null;
            $is_matched = $id_ros_material ? 1 : 0;

            // Jika qty_roll > 1, insert mother coil + baby coils
            if ($qty_roll_val > 1) {
                $nw_avg = $nw_val / $qty_roll_val;
                $gw_avg = $gw_val / $qty_roll_val;

                // Insert Mother Coil (record induk)
                $kode_internal_mother = $inisial . '-' . $coil_no . '-' . str_pad((string) $counter, 3, '0', STR_PAD_LEFT);
                $this->db->insert('tr_ros_upload_temp', [
                    'id_ros'          => $id_ros,
                    'session_id'      => $session_id,
                    'pack_no'         => $pack_val,
                    'no_coil'         => $coil_no,
                    'parent_no_coil'  => null,
                    'is_baby_coil'    => 0,
                    'nama_sesuai_po'  => $nm_po,
                    'coil_number'     => (int) $coil_number ?: 1,
                    'qty_roll'        => $qty_roll_val,
                    'berat_bersih'    => $nw_val,
                    'berat_kotor'     => $gw_val,
                    'panjang'         => $length_val,
                    'bpm'             => $bpm_val,
                    'id_ros_material' => $id_ros_material,
                    'kode_internal'   => $kode_internal_mother,
                    'is_matched'      => $is_matched,
                    'created_on'      => date('Y-m-d H:i:s')
                ]);
                $rows_parsed++;
                if ($is_matched) $rows_matched++;
                $counter++;

                // Insert Baby Coils (pecahan)
                for ($bc = 1; $bc <= $qty_roll_val; $bc++) {
                    $baby_coil_no  = $coil_no . '-' . str_pad((string) $bc, 2, '0', STR_PAD_LEFT);
                    $kode_internal = $inisial . '-' . $baby_coil_no . '-' . str_pad((string) $counter, 3, '0', STR_PAD_LEFT);

                    $this->db->insert('tr_ros_upload_temp', [
                        'id_ros'          => $id_ros,
                        'session_id'      => $session_id,
                        'pack_no'         => $pack_val,
                        'no_coil'         => $baby_coil_no,
                        'parent_no_coil'  => $coil_no,
                        'is_baby_coil'    => 1,
                        'nama_sesuai_po'  => $nm_po,
                        'coil_number'     => (int) $coil_number ?: 1,
                        'qty_roll'        => 1,
                        'berat_bersih'    => round($nw_avg, 4),
                        'berat_kotor'     => round($gw_avg, 4),
                        'panjang'         => $length_val,
                        'bpm'             => $bpm_val,
                        'id_ros_material' => $id_ros_material,
                        'kode_internal'   => $kode_internal,
                        'is_matched'      => $is_matched,
                        'created_on'      => date('Y-m-d H:i:s')
                    ]);

                    $rows_parsed++;
                    if ($is_matched) $rows_matched++;
                    $counter++;
                }
            } else {
                // Normal coil (qty_roll = 1)
                $kode_internal = $inisial . '-' . $coil_no . '-' . str_pad((string) $counter, 3, '0', STR_PAD_LEFT);

                $this->db->insert('tr_ros_upload_temp', [
                    'id_ros'          => $id_ros,
                    'session_id'      => $session_id,
                    'pack_no'         => $pack_val,
                    'no_coil'         => $coil_no,
                    'parent_no_coil'  => null,
                    'is_baby_coil'    => 0,
                    'nama_sesuai_po'  => $nm_po,
                    'coil_number'     => (int) $coil_number ?: 1,
                    'qty_roll'        => 1,
                    'berat_bersih'    => $nw_val,
                    'berat_kotor'     => $gw_val,
                    'panjang'         => $length_val,
                    'bpm'             => $bpm_val,
                    'id_ros_material' => $id_ros_material,
                    'kode_internal'   => $kode_internal,
                    'is_matched'      => $is_matched,
                    'created_on'      => date('Y-m-d H:i:s')
                ]);

                $rows_parsed++;
                if ($is_matched) $rows_matched++;
                $counter++;
            }
        }

        $temp_coils = $this->db->get_where('tr_ros_upload_temp', ['id_ros' => $id_ros, 'session_id' => $session_id])->result_array();
        $by_material = [];
        foreach ($temp_coils as $coil) $by_material[$coil['id_ros_material']][] = $coil;
        foreach ($materials as &$material) $material['coils'] = $by_material[$material['id']] ?? [];
        unset($material);
        $packing = $this->New_ros_model->packing_list_validation($materials);
        if ($row_errors || $packing['status'] !== 'complete') {
            $this->db->delete('tr_ros_upload_temp', ['id_ros' => $id_ros, 'session_id' => $session_id]);
            echo json_encode(['status' => 0, 'msg' => 'Check the packing list.', 'errors' => array_merge($row_errors, $packing['errors'])]);
            return;
        }

        // Simpan info file ke header
        $this->db->update('tr_ros_header', [
            'file_original_name_packing_list' => $original_name,
            'file_hash_name_packing_list'     => $hash_name,
            'modified_by'        => $this->auth->user_id(),
            'modified_on'        => date('Y-m-d H:i:s')
        ], ['id' => $id_ros]);

        write_log('New ROS', 'Upload Packing List', 'Packing list uploaded for ROS: ' . $id_ros,
            ['old' => $header, 'new' => $this->New_ros_model->get_header($id_ros)], null, 1);

        echo json_encode([
            'status'       => 1,
            'msg'          => "Successfully read {$rows_parsed} rows. {$rows_matched} matched, " . ($rows_parsed - $rows_matched) . " not matched.",
            'total_parsed' => $rows_parsed,
            'total_matched' => $rows_matched,
            'file'         => $original_name
        ]);
    }

    // ─── AJAX: Get data temp untuk review di modal ───────────────────
    public function get_upload_review()
    {
        $id_ros     = $this->input->post('id_ros');
        $session_id = session_id();

        $this->db->select('t.*, m.nm_alias, m.nm_barang');
        $this->db->from('tr_ros_upload_temp t');
        $this->db->join('tr_ros_material m', 'm.id = t.id_ros_material', 'left');
        $this->db->where('t.id_ros', $id_ros);
        $this->db->where('t.session_id', $session_id);
        $this->db->order_by('t.id', 'ASC');
        $data = $this->db->get()->result_array();

        echo json_encode(['status' => 1, 'data' => $data, 'total' => count($data ?? [])]);
    }

    // ─── AJAX: Konfirmasi upload → pindah dari temp ke tabel asli ────
    public function confirm_upload()
    {
        $this->run_pack_save(function () {
            $this->save_confirmed_upload();
        });
    }

    private function save_confirmed_upload()
    {
        $id_ros     = $this->input->post('id_ros');
        $session_id = session_id();

        if (!$this->db->trans_begin()) {
            throw new RuntimeException('Could not start the packing list transaction.');
        }
        $header = $this->db->query('SELECT status FROM tr_ros_header WHERE id = ? FOR UPDATE', [$id_ros]);
        if (!$header || (string) ($header->row()->status ?? '') !== '0') {
            throw new DomainException('Only a draft ROS can be updated. Reopen the packing list.');
        }

        $temp_data = $this->db->get_where('tr_ros_upload_temp', [
            'id_ros'     => $id_ros,
            'session_id' => $session_id
        ])->result_array();

        if (empty($temp_data)) {
            throw new DomainException('No data available for confirmation.');
        }

        // Hitung price_per_coil per material (hanya coil fisik: baby coils + normal coils)
        // Mother coil dengan qty_roll > 1 TIDAK dihitung karena bukan unit fisik terpisah
        $coil_count_per_mat = [];
        foreach ($temp_data as $row) {
            if (empty($row['is_matched']) || empty($row['id_ros_material'])) {
                throw new DomainException('Each packing list row must match a unique PO material.');
            }
            $is_mother_with_baby = ((int) $row['is_baby_coil'] === 0 && (int) $row['qty_roll'] > 1);
            if ($is_mother_with_baby) continue; // skip mother dari hitungan
            $id_mat = $row['id_ros_material'];
            $coil_count_per_mat[$id_mat] = isset($coil_count_per_mat[$id_mat])
                ? $coil_count_per_mat[$id_mat] + 1 : 1;
        }

        $materials = $this->New_ros_model->get_materials_with_coils([$id_ros])[$id_ros] ?? [];
        $existing = $this->New_ros_model->packing_list_validation($materials);
        if ($existing['record_count'] > 0) {
            throw new DomainException('Open Edit ROS to replace an existing packing list.');
        }
        $by_material = [];
        foreach ($temp_data as $row) $by_material[$row['id_ros_material']][] = $row;
        foreach ($materials as &$material) $material['coils'] = $by_material[$material['id']] ?? [];
        unset($material);
        $packing = $this->New_ros_model->packing_list_validation($materials);
        if ($packing['status'] !== 'complete' || $packing['record_count'] !== count($temp_data)) {
            throw new DomainException(implode("\n", array_slice($packing['errors'], 0, 10)) ?: 'Invalid packing list material association.');
        }

        // Ambil total_nilai_inventory per id_ros_material
        $inventory_per_mat = [];
        foreach (array_keys($coil_count_per_mat ?? []) as $id_mat) {
            $mat = $this->db->get_where('tr_ros_material', ['id' => $id_mat])->row();
            $inventory_per_mat[$id_mat] = $mat ? (float) $mat->total_nilai_inventory : 0;
        }

        // ── Generate Pack records ──
        // Kumpulkan semua pack_no unik dari temp_data
        $pack_nos = [];
        foreach ($temp_data as $row) {
            if (!empty($row['pack_no'])) {
                $pack_nos[(string) ($row['pack_no'] ?? '')] = true;
            }
        }

        // Generate tr_ros_pack untuk setiap pack_no unik dan buat mapping pack_no → id
        $pack_map = []; // pack_no => id_ros_pack
        $generated_packs = [];
        foreach (array_keys($pack_nos ?? []) as $pack_no) {
            $pack_code = $this->New_ros_model->generate_pack_code($generated_packs);
            $generated_packs[] = $pack_code;
            $saved = $this->db->insert('tr_ros_pack', [
                'id_ros'     => $id_ros,
                'pack_no'    => $pack_no,
                'pack_code'  => $pack_code,
                'created_by' => $this->auth->user_id(),
                'created_on' => date('Y-m-d H:i:s')
            ]);
            if (!$saved) {
                throw new RuntimeException('Could not insert ROS pack.');
            }
            $pack_map[$pack_no] = $this->db->insert_id();
        }

        // ── Insert coils ──
        $inserted = 0;
        $material_pack_assigned = []; // track id_ros_pack per material

        // Pisahkan mother coils dan baby coils
        $mother_coils = [];
        $baby_coils   = [];
        foreach ($temp_data as $row) {
            if ((int) $row['is_baby_coil'] === 0) {
                $mother_coils[] = $row;
            } else {
                $baby_coils[] = $row;
            }
        }

        // Mapping: no_coil mother → inserted ID (untuk parent_coil_id baby)
        $mother_id_map = []; // no_coil => id di tr_ros_material_coil

        // Insert Mother Coils terlebih dahulu
        foreach ($mother_coils as $row) {
            $id_mat         = $row['id_ros_material'];
            $jumlah_coil    = isset($coil_count_per_mat[$id_mat]) ? $coil_count_per_mat[$id_mat] : 0;
            $total_inv      = isset($inventory_per_mat[$id_mat]) ? $inventory_per_mat[$id_mat] : 0;

            // Mother coil dengan qty_roll > 1 → price_per_coil = 0 (bukan unit fisik)
            $qty_roll_mother = isset($row['qty_roll']) ? (int) $row['qty_roll'] : 1;
            if ($qty_roll_mother > 1) {
                $price_per_coil = 0;
            } else {
                $price_per_coil = ($jumlah_coil > 0) ? $total_inv / $jumlah_coil : 0;
            }

            $id_ros_pack = null;
            if (!empty($row['pack_no']) && isset($pack_map[(string) ($row['pack_no'] ?? '')])) {
                $id_ros_pack = $pack_map[(string) ($row['pack_no'] ?? '')];
            }

            $this->db->insert('tr_ros_material_coil', [
                'id_ros_material' => $id_mat,
                'id_ros_pack'     => $id_ros_pack,
                'no_coil'         => $row['no_coil'],
                'berat_kotor'     => $row['berat_kotor'],
                'berat_bersih'    => $row['berat_bersih'],
                'panjang'         => $row['panjang'],
                'qty_roll'        => isset($row['qty_roll']) ? (int) $row['qty_roll'] : 1,
                'kode_internal'   => $row['kode_internal'],
                'parent_coil_id'  => null,
                'is_baby_coil'    => 0,
                'bpm'             => isset($row['bpm']) ? (float) $row['bpm'] : 0,
                'price_per_coil'  => $price_per_coil,
                'created_by'      => $this->auth->user_id(),
                'created_on'      => date('Y-m-d H:i:s')
            ]);

            $mother_id_map[$id_mat . ':' . (string) ($row['no_coil'] ?? '')] = $this->db->insert_id();
            $inserted++;

            if ($id_ros_pack && !isset($material_pack_assigned[$id_mat])) {
                $material_pack_assigned[$id_mat] = $id_ros_pack;
            }
        }

        // Insert Baby Coils dengan parent_coil_id
        foreach ($baby_coils as $row) {
            $id_mat         = $row['id_ros_material'];
            $jumlah_coil    = isset($coil_count_per_mat[$id_mat]) ? $coil_count_per_mat[$id_mat] : 0;
            $total_inv      = isset($inventory_per_mat[$id_mat]) ? $inventory_per_mat[$id_mat] : 0;
            $price_per_coil = ($jumlah_coil > 0) ? $total_inv / $jumlah_coil : 0;

            $id_ros_pack = null;
            if (!empty($row['pack_no']) && isset($pack_map[(string) ($row['pack_no'] ?? '')])) {
                $id_ros_pack = $pack_map[(string) ($row['pack_no'] ?? '')];
            }

            // Resolve parent_coil_id dari mother_id_map
            $parent_coil_id = null;
            if (!empty($row['parent_no_coil']) && isset($mother_id_map[$id_mat . ':' . (string) ($row['parent_no_coil'] ?? '')])) {
                $parent_coil_id = $mother_id_map[$id_mat . ':' . (string) ($row['parent_no_coil'] ?? '')];
            }

            $this->db->insert('tr_ros_material_coil', [
                'id_ros_material' => $id_mat,
                'id_ros_pack'     => $id_ros_pack,
                'no_coil'         => $row['no_coil'],
                'berat_kotor'     => $row['berat_kotor'],
                'berat_bersih'    => $row['berat_bersih'],
                'panjang'         => $row['panjang'],
                'qty_roll'        => 1,
                'kode_internal'   => $row['kode_internal'],
                'parent_coil_id'  => $parent_coil_id,
                'is_baby_coil'    => 1,
                'bpm'             => isset($row['bpm']) ? (float) $row['bpm'] : 0,
                'price_per_coil'  => $price_per_coil,
                'created_by'      => $this->auth->user_id(),
                'created_on'      => date('Y-m-d H:i:s')
            ]);
            $inserted++;

            if ($id_ros_pack && !isset($material_pack_assigned[$id_mat])) {
                $material_pack_assigned[$id_mat] = $id_ros_pack;
            }
        }

        // ── Update id_ros_pack di tr_ros_material ──
        foreach ($material_pack_assigned as $id_mat => $id_pack) {
            $this->db->update('tr_ros_material', ['id_ros_pack' => $id_pack], ['id' => $id_mat]);
        }

        $persisted = $this->New_ros_model->get_packing_list_statuses([$id_ros])[$id_ros];
        if ($persisted['status'] !== 'complete' || $persisted['record_count'] !== count($temp_data)) {
            throw new DomainException('The packing list could not be saved completely. ' . ($persisted['errors'][0] ?? ''));
        }
        $this->db->delete('tr_ros_upload_temp', ['id_ros' => $id_ros, 'session_id' => $session_id]);

        if ($this->db->trans_status() === false) {
            $this->db->trans_rollback();
            write_log('New ROS', 'Confirm Upload Packing List', 'Failed to save coil data for ROS: ' . $id_ros, array('id_ros' => $id_ros), null, 0);
            echo json_encode(['status' => 0, 'msg' => 'Failed to save coil data.']);
        } else {
            if (!$this->db->trans_commit()) {
                throw new RuntimeException('Could not commit the packing list transaction.');
            }
            $detail_changes = [];
            foreach ($materials as $material) {
                $detail_changes['Item ' . $material['id_barang'] . ' (#' . $material['id'] . ') - Coil Count'] = [
                    'old' => 0, 'new' => count($material['coils']),
                ];
            }
            write_log('New ROS', 'Confirm Upload Packing List', "Successfully saved {$inserted} coils for ROS: " . $id_ros,
                ['old' => ['id_ros' => $id_ros, 'coil_count' => 0], 'new' => ['id_ros' => $id_ros, 'coil_count' => $inserted],
                    'detail_changes' => $detail_changes], null, 1);
            echo json_encode(['status' => 1, 'msg' => "Successfully saved {$inserted} coils.", 'total' => $inserted]);
        }
    }

    // ─── AJAX: Batal upload → hapus data temp ────────────────────────
    public function cancel_upload()
    {
        $id_ros     = $this->input->post('id_ros');
        $session_id = session_id();

        $this->db->delete('tr_ros_upload_temp', ['id_ros' => $id_ros, 'session_id' => $session_id]);
        echo json_encode(['status' => 1]);
    }

    // ─── AJAX: Get Coil List (untuk modal print QR) ──────────────────
    public function get_coil_list()
    {
        $id_ros = $this->input->post('id_ros');

        $this->db->select('c.*, m.nm_barang, m.nm_alias, m.nm_erp');
        $this->db->from('tr_ros_material_coil c');
        $this->db->join('tr_ros_material m', 'm.id = c.id_ros_material', 'left');
        $this->db->where('m.id_ros', $id_ros);
        $this->db->order_by('m.id', 'ASC');
        $this->db->order_by('c.id', 'ASC');
        $coils = $this->db->get()->result_array();

        // Group by material
        $groups = [];
        foreach ($coils as $c) {
            $groups[(string) ($c['id_ros_material'] ?? '')][] = $c;
        }

        $html = '<div class="table-responsive">
            <table class="table table-bordered table-hover table-sm">
            <thead class="table-light">
                <tr>
                    <th class="text-center">No</th>
                    <th class="text-center">Material</th>
                    <th class="text-center">Alias Name</th>
                    <th class="text-center">Coil No.</th>
                    <th class="text-center">Internal Code</th>
                    <th class="text-center">N.W. (Kg)</th>
                    <th class="text-center">G.W. (Kg)</th>
                    <th class="text-center">Length (M)</th>
                    <th class="text-center"><input type="checkbox" id="check_all_modal"></th>
                </tr>
            </thead>
            <tbody>';

        if (!empty($groups)) {
            $no = 1;
            foreach ($groups as $id_mat => $rows) {
                $rowspan = count($rows ?? []);
                foreach ($rows as $idx => $coil) {
                    $html .= '<tr>';
                    if ($idx === 0) {
                        $html .= '<td class="text-center" rowspan="' . $rowspan . '" style="vertical-align:middle">' . $no . '</td>';
                        $html .= '<td rowspan="' . $rowspan . '" style="vertical-align:middle">' . $coil['nm_erp'] . '</td>';
                        $html .= '<td rowspan="' . $rowspan . '" style="vertical-align:middle">' . $coil['nm_alias'] . '</td>';
                    }
                    $html .= '<td class="text-center">' . $coil['no_coil'] . '</td>';
                    $html .= '<td class="text-center">' . $coil['kode_internal'] . '</td>';
                    $html .= '<td class="text-end">' . number_format((float) $coil['berat_bersih'], 2) . '</td>';
                    $html .= '<td class="text-end">' . number_format((float) $coil['berat_kotor'], 2) . '</td>';
                    $html .= '<td class="text-end">' . number_format((float) $coil['panjang'], 2) . '</td>';
                    $html .= '<td class="text-center"><input type="checkbox" class="check_item_modal" value="' . $coil['id'] . '"></td>';
                    $html .= '</tr>';
                }
                $no++;
            }
        } else {
            $html .= '<tr><td colspan="9" class="text-center">No coil data available. Please upload the packing list first.</td></tr>';
        }

        $html .= '</tbody></table></div>';
        echo $html;
    }

    // ─── PRINT QR CODE ───────────────────────────────────────────────
    public function print_qr($ids)
    {
        $array_id = explode('-', (string) $ids);

        $this->db->select('c.*, m.nm_barang, m.nm_alias, m.nm_erp, h.id as no_ros, h.nm_supplier');
        $this->db->from('tr_ros_material_coil c');
        $this->db->join('tr_ros_material m', 'm.id = c.id_ros_material', 'left');
        $this->db->join('tr_ros_header h', 'h.id = m.id_ros', 'left');
        $this->db->where_in('c.id', $array_id);
        $data_coil = $this->db->get()->result_array();

        if (empty($data_coil)) {
            die("Data not found.");
        }

        $data = ['results' => $data_coil];
        write_log('New ROS', 'Print QR Label', 'Print QR labels for items: ' . $ids, array('ids' => $ids), null, 1);
        $this->load->view('print_qr_label', $data);
    }

    private function draft_reference_error($header, $materials)
    {
        $items = array_column($this->New_ros_model->get_po_materials($header['no_po']), null, 'id_po_detail');
        try {
            $links = $this->New_ros_model->resolve_draft_references($materials, $items);
            foreach ($links as $old => $current) {
                if ((string) $old !== (string) $current) {
                    return 'Open Edit and save this ROS to refresh its PO references before finalizing.';
                }
            }
        } catch (InvalidArgumentException $e) {
            return $e->getMessage();
        }
        return null;
    }

    public function finalize()
    {
        return $this->close_ros();
    }

    // ─── CALCULATE & SAVE GL VALUES ke tr_ros_header ─────────────────
    /**
     * Menghitung 10 nilai COA dan menyimpannya ke kolom gl_* di tr_ros_header.
     * Dipanggil setiap kali save() ROS (insert maupun update).
     *
     * COA yang dihitung:
     *  1. 1105-01-03 - PERSEDIAAN BAHAN BAKU INTRANSIT (gl_persediaan_intransit)
     *  2. 1104-01-02 - ADVANCE PURCHASE               (gl_advance_purchase)
     *  3. 2101-01-06 - HUTANG BELUM TERTAGIH           (gl_unbill)
     *  4. 1108-01-09 - BM DIBAYAR DIMUKA               (gl_bm_dibayar_dimuka)
     *  5. 1111-01-01 - PREPAID EXPENSE LS              (gl_prepaid_ls)
     *  6. 2104-01-14 - HUTANG BIAYA FORWADING          (gl_hutang_forwarding)
     *  7. 1111-01-02 - PREPAID EXPENSE INSURANCE       (gl_prepaid_insurance)
     *  8. 1111-01-03 - PREPAID EXPENSE OTHER           (gl_prepaid_other)
     *  9. 7201-01-07 - B. SELISIH KURS                 (gl_selisih_kurs)
     * 10. 7201-01-05 - B. PEMBULATAN                   (gl_pembulatan)
     */
    private function _calculate_and_save_gl_values($id_ros)
    {
        // ── Ambil data header ──
        $header = $this->db->get_where('tr_ros_header', ['id' => $id_ros])->row_array();
        if (!$header) {
            return;
        }

        $no_po       = $header['no_po'];
        $kurs_pib    = (float) $header['kurs_pib'];
        $nilai_dp_rp = (float) $header['nilai_po_pib_rp'];
        $biaya_ls    = (float) $header['biaya_ls'];
        $insurance   = (float) $header['insurance'];

        // ── Ambil data materials ──
        $materials = $this->db->get_where('tr_ros_material', ['id_ros' => $id_ros])->result_array();

        // ── 1. PERSEDIAAN BAHAN BAKU INTRANSIT (1105-01-03) ──
        // SUM total_nilai_inventory dari semua material
        // Sekaligus hitung nilai_po_usd KHUSUS porsi ROS ini (bukan total PO)
        $gl_persediaan_intransit = 0;
        $gl_bm_dibayar_dimuka    = 0;
        $gl_hutang_forwarding    = 0;
        $nilai_po_usd_ros        = 0;

        foreach ($materials as $mat) {
            $gl_persediaan_intransit += (int) round((float) $mat['total_nilai_inventory']);
            $gl_bm_dibayar_dimuka    += (int) round((float) $mat['bm_rp']);
            $gl_hutang_forwarding    += (int) round((float) $mat['forwarding_cost']);
            $nilai_po_usd_ros        += (float) $mat['total_value_usd'];
        }

        // ── 2. ADVANCE PURCHASE (1104-01-02) ──
        // Lepas dulu klaim DP lama milik ROS ini (jika ini proses edit/update),
        // supaya perhitungan ulang tidak "mengunci" baris DP yang seharusnya bisa dilepas.
        $this->db->where('id_ros', $id_ros)
            ->update('tr_receive_invoice', ['id_ros' => null]);

        // Ambil semua DP yang statusnya 'payment' dan BELUM diklaim ROS manapun (id_ros masih NULL)
        $dp_available = $this->db
            ->select('id, gl_value_dp')
            ->where('no_po', $no_po)
            ->where('tipe', 'dp')
            ->where('status', 'payment')
            ->where('id_ros', null)
            ->get('tr_receive_invoice')
            ->result_array();

        $gl_advance_purchase = 0;
        $dp_ids_to_claim     = [];

        foreach ($dp_available as $dp) {
            $gl_advance_purchase += (float) $dp['gl_value_dp'];
            $dp_ids_to_claim[]    = $dp['id'];
        }

        // Tandai semua baris DP yang dipakai oleh ROS ini
        if (!empty($dp_ids_to_claim)) {
            $this->db->where_in('id', $dp_ids_to_claim)
                ->update('tr_receive_invoice', ['id_ros' => $id_ros]);
        }

        // ── 3. UNBILL / HUTANG BELUM TERTAGIH (2101-01-06) ──
        // (nilai_po_usd_ros - SUM(tr_top_po.nilai WHERE group_top=76, tapi HANYA
        //  baris top yang sudah diklaim ROS ini via tr_receive_invoice.id_ros)) × kurs_pib
        $sum_top_76 = (float) ($this->db
            ->select_sum('tr_top_po.nilai', 'total_nilai')
            ->from('tr_top_po')
            ->join('tr_receive_invoice', 'tr_receive_invoice.id_top = tr_top_po.id', 'inner')
            ->where('tr_top_po.no_po', $no_po)
            ->where('tr_top_po.group_top', 76)
            ->where('tr_receive_invoice.id_ros', $id_ros)
            ->where('tr_receive_invoice.tipe', 'dp')
            ->get()
            ->row()
            ->total_nilai ?? 0);

        $gl_unbill = (int) round(($nilai_po_usd_ros - $sum_top_76) * $kurs_pib);

        // ── 4. BM DIBAYAR DIMUKA (1108-01-09) ──
        // Sudah dihitung di loop materials di atas

        // ── 5. PREPAID EXPENSE LS (1111-01-01) ──
        $gl_prepaid_ls = (int) round($biaya_ls);

        // ── 6. HUTANG BIAYA FORWARDING (2104-01-14) ──
        // Sudah dihitung di loop materials di atas

        // ── 7. PREPAID EXPENSE INSURANCE (1111-01-02) ──
        $gl_prepaid_insurance = (int) round($insurance);

        // ── 8. PREPAID EXPENSE OTHER (1111-01-03) ──
        $others_sum = $this->db
            ->select_sum('nilai')
            ->where('id_ros', $id_ros)
            ->get('tr_ros_others')
            ->row();
        $gl_prepaid_other = (int) round((float) ($others_sum->nilai ?? 0));

        // ── 9. B. SELISIH KURS (7201-01-07) ──
        // Rumus: (kurs_receive_invoice - kurs_pib_form) × nilai_invoice
        // Data diambil dari tr_receive_invoice yang SUDAH DIKLAIM ROS INI (id_ros = $id_ros)
        $receive_invoice_dp = $this->db
            ->select('kurs, nilai_invoice')
            ->where('no_po', $no_po)
            ->where('tipe', 'dp')
            ->where('id_ros', $id_ros)
            ->get('tr_receive_invoice')
            ->row();

        $gl_selisih_kurs          = 0;
        $gl_advance_purchase_kurs = 0;

        if ($receive_invoice_dp) {
            $kurs_ri       = (float) $receive_invoice_dp->kurs;
            $nilai_invoice = (float) $receive_invoice_dp->nilai_invoice;

            $gl_selisih_kurs          = (int) round(($kurs_ri - $kurs_pib) * $nilai_invoice);
            $gl_advance_purchase_kurs = $nilai_invoice;
        }

        // Hitung unbill kurs (basis porsi ROS ini)
        $gl_unbill_kurs = $nilai_po_usd_ros - $gl_advance_purchase_kurs;

        // ── 10. B. PEMBULATAN (7201-01-05) ──
        // Hitung balance: total debet vs total kredit
        $total_debet_calc = $gl_persediaan_intransit
            + (($gl_selisih_kurs > 0) ? $gl_selisih_kurs : 0);

        $total_kredit_calc = $gl_advance_purchase
            + $gl_unbill
            + $gl_bm_dibayar_dimuka
            + $gl_prepaid_ls
            + $gl_hutang_forwarding
            + $gl_prepaid_insurance
            + $gl_prepaid_other
            + (($gl_selisih_kurs < 0) ? abs($gl_selisih_kurs) : 0);

        // Positif = debet (kredit > debet), Negatif = kredit (debet > kredit)
        $gl_pembulatan = (int) round($total_kredit_calc - $total_debet_calc);

        // ── Update tr_ros_header dengan GL values ──
        $this->db->update('tr_ros_header', [
            'gl_persediaan_intransit'  => $gl_persediaan_intransit,
            'gl_advance_purchase'      => $gl_advance_purchase,
            'gl_unbill'                => $gl_unbill,
            'gl_bm_dibayar_dimuka'     => $gl_bm_dibayar_dimuka,
            'gl_prepaid_ls'            => $gl_prepaid_ls,
            'gl_hutang_forwarding'     => $gl_hutang_forwarding,
            'gl_prepaid_insurance'     => $gl_prepaid_insurance,
            'gl_prepaid_other'         => $gl_prepaid_other,
            'gl_selisih_kurs'          => $gl_selisih_kurs,
            'gl_pembulatan'            => $gl_pembulatan,
            'gl_unbill_kurs'           => $gl_unbill_kurs,
            'gl_advance_purchase_kurs' => $gl_advance_purchase_kurs,
        ], ['id' => $id_ros]);
    }
    // function _generate_gl_interface dan _generate_nomor_jv_ros dihapus karena sudah tidak terpakai

    // ─── AJAX: Get Coils data for view after upload ──────────────────
    public function get_coils_data()
    {
        $id_ros = $this->input->post('id_ros');

        $this->db->select('c.*, m.nm_barang, m.nm_alias, p.pack_no, p.pack_code');
        $this->db->from('tr_ros_material_coil c');
        $this->db->join('tr_ros_material m', 'm.id = c.id_ros_material', 'left');
        $this->db->join('tr_ros_pack p', 'p.id = c.id_ros_pack', 'left');
        $this->db->where('m.id_ros', $id_ros);
        $this->db->order_by('m.id', 'ASC');
        $this->db->order_by('c.id', 'ASC');
        $coils = $this->db->get()->result_array();

        echo json_encode(['status' => 1, 'data' => $coils, 'total' => count($coils ?? [])]);
    }

    private function packing_list_error(array $materials)
    {
        $packing = $this->New_ros_model->packing_list_validation($materials);
        return $packing['status'] === 'complete' ? null : implode("\n", array_slice($packing['errors'], 0, 10));
    }

    public function close_ros()
    {
        $this->auth->restrict($this->managePermission);
        $id_ros = $this->input->post('id_ros');
        $debug = $this->db->db_debug;
        $this->db->db_debug = false;
        $changes = [];
        try {
            if (!$this->db->trans_begin()) throw new RuntimeException('Transaction failed.');
            $header = $this->db->query('SELECT * FROM tr_ros_header WHERE id = ? FOR UPDATE', [$id_ros])->row_array();
            if (!$header || (string) $header['status'] !== '0') {
                throw new DomainException('Data not found or status is no longer Draft.');
            }
            $materials = $this->New_ros_model->get_materials_with_coils([$id_ros])[$id_ros] ?? [];
            if ($message = $this->draft_reference_error($header, $materials) ?: $this->packing_list_error($materials)) {
                throw new DomainException($message);
            }
            $others    = $this->New_ros_model->get_others($id_ros);

            // Tentukan tipe PO: Lokal atau Import
            $po_data  = $this->db->get_where('tr_purchase_order', ['no_po' => $header['no_po']])->row();
            if (!$po_data) throw new DomainException('The ROS purchase order was not found.');
            $is_lokal = ($po_data && strtolower((string) $po_data->loi) === 'lokal');

            // status_payment: Lokal langsung 'close', Import 'proses_payment' (menunggu pembayaran)
            $status_payment = $is_lokal ? 'close' : 'proses_payment';

            // ── Update status ROS ──
            $this->db->update('tr_ros_header', [
                'status'          => '1',
                'status_incoming' => 'open',
                'status_payment'  => $status_payment,
                'modified_by'     => $this->auth->user_id(),
                'modified_on'     => date('Y-m-d H:i:s')
            ], ['id' => $id_ros]);

            // data header untuk hitung raw
            $total_kg_pib = (float) $header['total_kg_bersih_pib'];
            $kurs_pib     = (float) $header['kurs_pib'];
            $biaya_ls     = (float) $header['biaya_ls'];
            $insurance    = (float) $header['insurance'];

            $loi_type = $is_lokal ? 'lokal' : 'import';
            $forwarding_master = $this->db->get_where('master_forwarding_cost', [
                'tipe'      => $loi_type,
                'is_delete' => 0
            ])->row();

            $tarif_forwarding = ($forwarding_master) ? (float) $forwarding_master->value_cost : 0;

            foreach ($materials as $mat) {
                // total_nilai_inventory on-the-fly
                $total_value_rp_raw = (float)$mat['unit_price_usd'] * (float)$mat['kg_unit'] * $kurs_pib;
                $forwarding_raw     = (float)$mat['kg_unit'] * $tarif_forwarding;

                if ($is_lokal) {
                    // PO Lokal: tidak ada komponen biaya tambahan impor
                    $bm_rp_raw      = 0;
                    $prorate_ls_raw = 0;
                    $insurance_raw  = 0;
                } else {
                    $bm_rp_raw      = $total_value_rp_raw * (float)$mat['bm_persen'] / 100;
                    $prorate_ls_raw = $biaya_ls * (float)$mat['kg_unit'] / $total_kg_pib;
                    $insurance_raw  = $insurance * (float)$mat['kg_unit'] / $total_kg_pib;
                }

                $total_nilai_inv_raw = $total_value_rp_raw + $bm_rp_raw + $prorate_ls_raw
                    + $forwarding_raw + $insurance_raw;

                $cost_book_raw = $total_nilai_inv_raw / (float)$mat['kg_unit'];
                $coils_mat = $this->db->get_where('tr_ros_material_coil', [
                    'id_ros_material' => $mat['id']
                ])->result_array();

                foreach ($coils_mat as $coil) {
                    $berat_bersih   = (float) $coil['berat_bersih'];
                    $price_per_coil = round($berat_bersih * $cost_book_raw, 2);

                    foreach (['cost_book_raw' => $cost_book_raw, 'price_per_coil' => $price_per_coil] as $field => $value) {
                        if ($coil[$field] != $value) {
                            $changes["Coil #{$coil['id']} - $field"] = ['old' => $coil[$field], 'new' => $value];
                        }
                    }
                    $this->db->update('tr_ros_material_coil', [
                        'cost_book_raw'  => $cost_book_raw,
                        'price_per_coil' => $price_per_coil,
                    ], ['id' => $coil['id']]);
                }
            }

            if (!$is_lokal) {
                if ((float) $header['gl_persediaan_intransit'] <= 0) {
                    throw new DomainException('Review and save the ROS inventory value before closing.');
                }
                $this->_generate_ros_payment($id_ros, $header, $others);
                $this->load->model('gl_interface/Gl_interface_model');
                $id = $this->Gl_interface_model->mapped_journal('ROS', 'close_ros', $header + [
                    'tanggal' => date('Y-m-d'), 'no_request' => $id_ros
                ]);
                $changes['GL Interface ID'] = ['old' => null, 'new' => $id];
            }
            $after = $this->New_ros_model->get_header($id_ros);
            if (!$this->db->trans_status() || !$this->db->trans_commit()) throw new RuntimeException('ROS commit failed.');
        } catch (Throwable $e) {
            $this->db->trans_rollback();
            log_message('error', 'ROS close: ' . $e->getMessage());
            $msg = $e instanceof DomainException ? $e->getMessage() : 'Could not close ROS. Check the costs and journal template.';
            write_log('New ROS', 'Close ROS', 'Close failed: ' . $id_ros, ['error' => $msg], null, 0);
            return $this->output->set_content_type('application/json')
                ->set_output(json_encode(['status' => 0, 'msg' => $msg]));
        } finally {
            $this->db->db_debug = $debug;
        }
        write_log('New ROS', 'Close ROS', 'Closed ROS: ' . $id_ros,
            ['old' => $header, 'new' => $after, 'detail_changes' => $changes], null, 1);
        return $this->output->set_content_type('application/json')
            ->set_output(json_encode(['status' => 1, 'msg' => 'ROS closed successfully.']));
    }

    /**
     * Membuat baris tr_ros_payment saat close ROS Import.
     * - bm         : total F&C Estimation (cost_bm + kite + bmt + cukai + ppn + ppnbm + pph_import)
     * - ls         : biaya_ls + ppn_ls - pph_ls (Total Biaya LS)
     * - insurance  : insurance
     * - other_cost : 1 baris per item tr_ros_others (nominal + keterangan)
     * Hanya membuat baris untuk nominal > 0.
     */
    private function _generate_ros_payment($id_ros, $header, $others)
    {
        $user_id = $this->auth->user_id();
        $now     = date('Y-m-d H:i:s');

        // Hindari duplikat: hapus payment lama untuk ROS ini yang belum diproses
        $this->db->where('id_ros_header', $id_ros);
        $this->db->where('status', 'belum_diajukan');
        $this->db->delete('tr_ros_payment');

        $rows = [];

        // 1. BM = total F&C Estimation, with the exact components from the closed ROS.
        $this->load->helper('ros_bm');
        $bmComponents = [];
        foreach (ros_bm_fields() as $field => $definition) {
            $bmComponents[$field] = ros_bm_to_cents($header[$field] ?? null);
        }
        $bmTotalCents = array_sum($bmComponents);
        if ($bmTotalCents > 0) {
            $rows[] = [
                'payment_type' => 'bm',
                'keterangan'   => 'Pembayaran BM',
                'nominal'      => ros_bm_decimal($bmTotalCents),
            ];
        }

        // 2. LS = biaya_ls + ppn_ls - pph_ls
        $total_ls = (float) $header['biaya_ls']
            + (float) $header['ppn_ls']
            - (float) $header['pph_ls'];
        if ($total_ls > 0) {
            $rows[] = [
                'payment_type' => 'ls',
                'keterangan'   => 'Pembayaran LS (Surveyor)',
                'nominal'      => $total_ls,
            ];
        }

        // 3. Insurance
        $total_insurance = (float) $header['insurance'];
        if ($total_insurance > 0) {
            $rows[] = [
                'payment_type' => 'insurance',
                'keterangan'   => 'Pembayaran Insurance',
                'nominal'      => $total_insurance,
            ];
        }

        // 4. Other Cost = 1 baris per item tr_ros_others
        if (!empty($others)) {
            foreach ($others as $ot) {
                $nilai = (float) $ot['nilai'];
                if ($nilai <= 0) continue;
                $rows[] = [
                    'payment_type' => 'other_cost',
                    'keterangan'   => $ot['keterangan'] ?: 'Other Cost',
                    'nominal'      => $nilai,
                ];
            }
        }

        // Insert semua baris payment
        foreach ($rows as $r) {
            $inserted = $this->db->insert('tr_ros_payment', [
                'id_ros_header' => $id_ros,
                'payment_type'  => $r['payment_type'],
                'keterangan'    => $r['keterangan'],
                'nominal'       => $r['nominal'],
                'gl_nominal'    => round($r['nominal']),
                'status'        => 'belum_diajukan',
                'created_by'    => $user_id,
                'created_on'    => $now,
            ]);
            if (!$inserted) throw new RuntimeException('Could not save the ROS payment.');
            if ($r['payment_type'] === 'bm') {
                $paymentId = $this->db->insert_id();
                $components = [];
                foreach ($bmComponents as $code => $cents) {
                    $components[] = [
                        'id_ros_payment' => $paymentId,
                        'component_code' => $code,
                        'nominal' => ros_bm_decimal($cents),
                    ];
                }
                if (!$this->db->insert_batch('tr_ros_payment_component', $components)) {
                    throw new RuntimeException('Could not save the BM payment components.');
                }
            }
        }
    }

    // ─── AJAX: Get data ROS untuk preview modal close ────────────────
    public function get_ros_preview()
    {
        $id_ros = $this->input->post('id_ros');

        $header = $this->New_ros_model->get_header($id_ros);
        if (!$header) {
            echo json_encode(['status' => 0, 'msg' => 'Data not found.']);
            return;
        }

        $materials = $this->New_ros_model->get_materials_with_coils([$id_ros])[$id_ros] ?? [];
        $packing = $this->New_ros_model->packing_list_validation($materials);
        foreach ($materials as &$mat) {
            $coils = $mat['coils'];

            $seen = [];
            $unique_coils = [];
            foreach ($coils as $coil) {
                // Skip mother coil yang punya baby (bukan unit fisik) — sama seperti mode edit/finalize
                $is_mother_with_baby = ((int) $coil['is_baby_coil'] === 0 && (int) $coil['qty_roll'] > 1);
                if ($is_mother_with_baby) continue;

                $key = $coil['no_coil'] . '_' . $coil['id_ros_material'];
                if (!isset($seen[$key])) {
                    $seen[$key] = true;
                    $unique_coils[] = $coil;
                }
            }
            $mat['coils'] = $unique_coils;
        }
        unset($mat);

        $others = $this->New_ros_model->get_others($id_ros);

        // Ambil loi (Lokal/Import) dari PO
        $po_data = $this->db->get_where('tr_purchase_order', ['no_po' => $header['no_po']])->row();
        $loi = $po_data ? $po_data->loi : 'Import';

        $total_others_val = 0;
        foreach ($others as $ot) {
            $total_others_val += (float) $ot['nilai'];
        }

        $total_fc = $header['cost_bm'] + $header['cost_bm_kite'] + $header['cost_bmt']
            + $header['cost_cukai'] + $header['cost_ppn'] + $header['cost_ppnbm']
            + $header['cost_pph_import'];

        $total_coil = 0;
        $total_nw   = 0;
        $total_gw   = 0;
        foreach ($materials as $mat) {
            if (!empty($mat['coils'])) {
                $total_coil += count($mat['coils'] ?? []);
                foreach ($mat['coils'] as $coil) {
                    $total_nw += (float) $coil['berat_bersih'];
                    $total_gw += (float) $coil['berat_kotor'];
                }
            }
        }

        echo json_encode([
            'status'           => 1,
            'header'           => $header,
            'packing_validation' => $packing,
            'materials'        => $materials,
            'others'           => $others,
            'loi'              => $loi,
            'total_others_val' => $total_others_val,
            'total_fc'         => $total_fc,
            'total_coil'       => $total_coil,
            'total_nw'         => $total_nw,
            'total_gw'         => $total_gw,
        ]);
    }

    // function _validate_and_get_coa_names dihapus karena sudah tidak terpakai
}
