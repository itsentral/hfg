<?php
defined('BASEPATH') or exit('No direct script access allowed');

class Spk_material extends Admin_Controller
{
    protected $viewPermission   = 'Spk_Material.View';
    protected $managePermission = 'Spk_Material.Manage';
    protected $addPermission    = 'Spk_Material.Add';

    private const UNRELEASED_STATUSES = ['Material Requested', 'Material On Load', 'Material Confirmed'];

    protected $id_user;
    protected $username;
    protected $datetime;

    public function __construct()
    {
        parent::__construct();
        $this->load->model('spk_material/Spk_material_model');
        $this->template->title('SPK Material');
        $this->template->page_icon('fa fa-clipboard-list');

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
    // ADD
    // ---------------------------------------------------------------

    public function add()
    {
        $this->auth->restrict($this->addPermission);

        $data['mode'] = 'add';
        $data['spk'] = null;
        $data['details'] = [];

        $this->template->render('form', $data);
    }

    // ---------------------------------------------------------------
    // EDIT
    // ---------------------------------------------------------------

    public function edit($spk_no = null)
    {
        $this->auth->restrict($this->managePermission);
        $spk_no = $this->input->get('spk_no') ?? rawurldecode((string) $spk_no);
        $id     = $this->input->get('id');

        if ($spk_no === '' && !$id) {
            redirect('spk_material');
        }

        $spk = $id ? $this->Spk_material_model->get_spk_by_id((int) $id) : $this->Spk_material_model->get_spk($spk_no);

        if (!$spk) {
            $this->session->set_flashdata('error', 'SPK not found.');
            redirect('spk_material');
        }
        $spk_no = $spk['spk_no'];

        // Validate editable status
        if (!in_array($spk['status'], self::UNRELEASED_STATUSES, true)) {
            $this->session->set_flashdata('error', 'SPK cannot be edited because of its status: ' . $spk['status']);
            redirect('spk_material/view?spk_no=' . rawurlencode($spk_no) . '&id=' . (int) $spk['id']);
        }

        $data['mode'] = 'edit';
        $data['spk'] = $spk;
        $data['details'] = $this->Spk_material_model->get_spk_details($spk_no, (int) $spk['id']);

        $this->template->render('form', $data);
    }

    // ---------------------------------------------------------------
    // VIEW
    // ---------------------------------------------------------------

    public function view($spk_no = null)
    {
        $this->auth->restrict($this->viewPermission);
        $spk_no = $this->input->get('spk_no') ?? rawurldecode((string) $spk_no);
        $id     = $this->input->get('id');

        if ($spk_no === '' && !$id) {
            $this->session->set_flashdata('error', 'SPK not found.');
            redirect('spk_material');
        }

        $spk = $this->Spk_material_model->get_spk_for_view($spk_no, $id !== null ? (int) $id : null);

        if (!$spk) {
            $this->session->set_flashdata('error', 'SPK not found.');
            redirect('spk_material');
        }

        $data['spk']     = $spk;
        $data['details'] = $this->Spk_material_model->get_spk_details($spk['spk_no'], (int) $spk['id']);

        $this->template->render('view', $data);
    }

    // ---------------------------------------------------------------
    // SAVE (Create / Update)
    // ---------------------------------------------------------------

    public function save()
    {
        $mode = $this->input->post('mode');

        if ($mode === 'edit') {
            $this->auth->restrict($this->managePermission);
        } else {
            $this->auth->restrict($this->addPermission);
        }

        // Get input data
        $tgl_spk    = $this->input->post('tgl_spk');
        $due_date   = $this->input->post('due_date');
        $shift_ids  = $this->input->post('shift_ids');
        $shift_names = $this->input->post('shift_names');
        $catatan    = $this->input->post('catatan');
        $products   = $this->input->post('products');
        $postedSpkNo = $this->input->post('spk_no');
        $spk_no     = is_string($postedSpkNo) ? trim($postedSpkNo) : '';
        $postedId   = (int) $this->input->post('id');
        $postedOriginal = $this->input->post('original_spk_no');
        $original_spk_no = $mode === 'edit' && is_string($postedOriginal) ? trim($postedOriginal) : $spk_no;

        // ===== VALIDASI (dilakukan SEBELUM transaction) =====
        if ($spk_no === '' || mb_strlen($spk_no, 'UTF-8') > 30 || preg_match('/[\x00-\x1F\x7F]/', $spk_no)) {
            return $this->_json(['status' => 0, 'message' => 'SPK No. is required and must be at most 30 characters.']);
        }
        if ($mode === 'edit' && ($postedId <= 0 || $original_spk_no === '' || mb_strlen($original_spk_no, 'UTF-8') > 30)) {
            return $this->_json(['status' => 0, 'message' => 'Original SPK No. is invalid.']);
        }
        if ($mode !== 'edit' && $this->Spk_material_model->spk_number_exists($spk_no)) {
            return $this->_json(['status' => 0, 'message' => 'SPK No. is already in use.']);
        }
        if ($mode === 'edit' && $postedId > 0 && $this->Spk_material_model->spk_number_exists($spk_no, $postedId)) {
            return $this->_json(['status' => 0, 'message' => 'SPK No. is already in use.']);
        }
        if (empty($tgl_spk)) {
            return $this->_json(['status' => 0, 'message' => 'SPK Date is required.']);
        }
        if (empty($shift_ids)) {
            return $this->_json(['status' => 0, 'message' => 'At least one shift must be selected.']);
        }
        if (empty($products) || !is_array($products)) {
            return $this->_json(['status' => 0, 'message' => 'At least 1 product row must be filled in.']);
        }

        // Validate each product line
        $product_ids = [];
        $no_bom_products = [];

        foreach ($products as $i => $prod) {
            $line_num = $i + 1;

            if (empty($prod['id_produk_fg'])) {
                return $this->_json(['status' => 0, 'message' => "Row {$line_num}: A product must be selected."]);
            }

            $qty = (int) $prod['target_qty'];
            if ($qty < 1 || $qty > 999999) {
                return $this->_json(['status' => 0, 'message' => "Row {$line_num}: Target Qty must be between 1 - 999,999."]);
            }

            if (isset($prod['notes']) && (!is_string($prod['notes']) || strlen($prod['notes']) > 65535)) {
                return $this->_json(['status' => 0, 'message' => "Row {$line_num}: Notes are invalid or too long."]);
            }

            // Check duplicate product
            if (in_array($prod['id_produk_fg'], $product_ids ?? [])) {
                return $this->_json(['status' => 0, 'message' => "Row {$line_num}: This product has already been selected in another row."]);
            }
            $product_ids[] = $prod['id_produk_fg'];

            // Check BOM existence
            if (!$this->Spk_material_model->has_bom($prod['id_produk_fg'])) {
                $no_bom_products[] = isset($prod['nm_produk_fg']) ? $prod['nm_produk_fg'] : $prod['id_produk_fg'];
            }
        }

        if (!empty($no_bom_products)) {
            return $this->_json(['status' => 0, 'message' => 'BOM has not been created for product: ' . implode(', ', $no_bom_products ?? [])]);
        }

        // ===== BUILD DATA =====
        $details = [];
        $total_target_qty = 0;
        $total_weight_header = 0;

        foreach ($products as $i => $prod) {
            $t_qty = (int) $prod['target_qty'];
            $t_weight = (float) (isset($prod['total_weight']) ? $prod['total_weight'] : 0);
            $notes = trim($prod['notes'] ?? '');

            $details[] = [
                'spk_no'        => '', // akan diisi setelah generate/dapat spk_no
                'urut'          => $i + 1,
                'id_produk_fg'  => $prod['id_produk_fg'],
                'no_uniq_id'    => !empty($prod['no_uniq_id']) ? trim((string) $prod['no_uniq_id']) : null,
                'nm_produk_fg'  => isset($prod['nm_produk_fg']) ? $prod['nm_produk_fg'] : '',
                'target_qty'    => $t_qty,
                'berat_per_unit'=> (float) (isset($prod['berat_per_unit']) ? $prod['berat_per_unit'] : 0),
                'total_weight'  => $t_weight,
                'notes'         => $notes === '' ? null : $notes,
            ];

            $total_target_qty += $t_qty;
            $total_weight_header += $t_weight;
        }

        // ===== TRANSACTION =====
        $this->db->trans_begin();

        if ($mode === 'edit') {
            $spk = $this->db->query(
                'SELECT * FROM tr_spk_material_header WHERE id = ? AND spk_no = ? FOR UPDATE',
                [$postedId, $original_spk_no]
            )->row_array();
            if (!$spk || (int)$spk['is_delete'] !== 0 || !in_array($spk['status'], self::UNRELEASED_STATUSES, true)) {
                $this->db->trans_rollback();
                return $this->_json(['status' => 0, 'message' => 'SPK cannot be edited.']);
            }

            $id_spk          = (int) $spk['id'];
            $original_spk_no = $spk['spk_no'];

            if ($this->Spk_material_model->spk_number_exists($spk_no, $id_spk)) {
                $this->db->trans_rollback();
                return $this->_json(['status' => 0, 'message' => 'SPK No. is already in use.']);
            }

            $renaming = $spk_no !== $original_spk_no;
            $oldDetails = $this->db->get_where('tr_spk_material_detail', ['id_spk' => $id_spk])->result_array();
            if ($renaming && $this->Spk_material_model->has_production_report_references(array_column($oldDetails, 'id'), true)) {
                $this->db->trans_rollback();
                return $this->_json(['status' => 0, 'message' => 'SPK No. cannot be changed because production has already been finalized.']);
            }
            $removedDetails = array_filter($oldDetails, static function ($row) use ($product_ids) {
                return !in_array($row['id_produk_fg'], $product_ids, true);
            });
            if ($this->Spk_material_model->has_production_report_references(array_column($removedDetails, 'id'))) {
                $this->db->trans_rollback();
                return $this->_json(['status' => 0, 'message' => 'A product cannot be removed because it is referenced by a production report.']);
            }
            $oldByProduct = array_column($oldDetails, null, 'id_produk_fg');
            $submittedNotes = array_column($products, 'notes', 'id_produk_fg');

            foreach ($details as &$d) {
                $d['id_spk'] = $id_spk;
                $d['spk_no'] = $spk_no;
                // Jaga notes lama jika request dari form versi sebelumnya tidak menyertakan field notes.
                if (!array_key_exists($d['id_produk_fg'], $submittedNotes)) {
                    $d['notes'] = $oldByProduct[$d['id_produk_fg']]['notes'] ?? null;
                }
                if ($d['no_uniq_id'] === null && isset($oldByProduct[$d['id_produk_fg']])) {
                    $d['no_uniq_id'] = $oldByProduct[$d['id_produk_fg']]['no_uniq_id'] ?? null;
                }
            }
            unset($d);

            $headerUpdate = [
                'tgl_spk'      => $tgl_spk,
                'due_date'     => !empty($due_date) ? $due_date : null,
                'shift_ids'    => $shift_ids,
                'shift_names'  => $shift_names,
                'target_qty'   => $total_target_qty,
                'total_weight' => $total_weight_header,
                'updated_by'   => $this->id_user,
                'updated_at'   => $this->datetime,
            ];
            // Forms no longer send header notes. Retain legacy notes on an omitted field.
            if ($catatan !== null) {
                $headerUpdate['catatan'] = $catatan;
            }

            $referenceChanges = [];
            $dbDebug = $this->db->db_debug;
            $this->db->db_debug = false;
            if ($renaming) {
                $saved = $this->Spk_material_model->rename_spk_number($spk, $spk_no, $headerUpdate, $referenceChanges);
            } else {
                $saved = $this->Spk_material_model->update_spk_header($id_spk, $headerUpdate);
            }
            if ($saved) {
                $saved = $this->Spk_material_model->sync_spk_details($id_spk, $spk_no, $oldDetails, $details);
            }
            $dbError = $this->db->error();
            $this->db->db_debug = $dbDebug;
            if (!$saved) {
                $this->db->trans_rollback();
                write_log('SPK Material', 'Edit', 'Gagal menyimpan SPK Material: ' . $original_spk_no, $this->input->post(), null, 0);
                return $this->_json(['status' => 0, 'message' => (int) $dbError['code'] === 1062 ? 'SPK No. is already in use.' : 'Failed to update SPK. Please try again.']);
            }

            $logPayload = [
                'old' => $spk,
                'new' => array_merge($spk, $headerUpdate, ['spk_no' => $spk_no]),
                'detail_changes' => array_merge($this->build_detail_changes($oldDetails, $details), $referenceChanges),
            ];

        } else {
            foreach ($details as &$d) {
                $d['spk_no'] = $spk_no;
            }
            unset($d);

            $headerData = [
                'spk_no'      => $spk_no,
                'tgl_spk'     => $tgl_spk,
                'due_date'    => !empty($due_date) ? $due_date : null,
                'shift_ids'   => $shift_ids,
                'shift_names' => $shift_names,
                'target_qty'   => $total_target_qty,
                'total_weight' => $total_weight_header,
                'catatan'     => $catatan,
                'status'      => 'Material Requested',
                'is_delete'   => 0,
                'created_by'  => $this->id_user,
                'created_at'  => $this->datetime,
            ];

            // Nomor aktif dijaga oleh unique uq_active_spk_no, bukan lagi PK spk_no.
            $dbDebug = $this->db->db_debug;
            $this->db->db_debug = false;
            $id_spk = $this->Spk_material_model->insert_spk_header($headerData);
            $dbError = $this->db->error();
            $this->db->db_debug = $dbDebug;
            if (!$id_spk) {
                $this->db->trans_rollback();
                write_log('SPK Material', 'Save SPK Material', 'Gagal menyimpan SPK Material: ' . $spk_no, $this->input->post(), null, 0);
                return $this->_json(['status' => 0, 'message' => (int) $dbError['code'] === 1062 ? 'SPK No. is already in use.' : 'Failed to save SPK. Please try again.']);
            }

            foreach ($details as &$d) {
                $d['id_spk'] = (int) $id_spk;
            }
            unset($d);

            if (!$this->Spk_material_model->insert_spk_details($details)) {
                $this->db->trans_rollback();
                write_log('SPK Material', 'Save SPK Material', 'Gagal menyimpan detail SPK Material: ' . $spk_no, $this->input->post(), null, 0);
                return $this->_json(['status' => 0, 'message' => 'Failed to save SPK. Please try again.']);
            }

            $logPayload = [
                'old' => null,
                'new' => array_merge($headerData, ['id' => (int) $id_spk, 'details' => $details]),
            ];
        }

        if ($this->db->trans_status() === FALSE) {
            $this->db->trans_rollback();
            write_log('SPK Material', 'Save SPK Material', 'Gagal menyimpan SPK Material: ' . $spk_no . ' (' . $mode . ')', $this->input->post(), null, 0);
            return $this->_json(['status' => 0, 'message' => 'Failed to save SPK. Please try again.']);
        }

        $this->db->trans_commit();
        write_log('SPK Material', $mode === 'edit' ? 'Edit' : 'Save SPK Material', 'Berhasil menyimpan SPK Material: ' . $spk_no . ' (' . $mode . ')', $logPayload ?? $this->input->post(), null, 1);

        $msg = ($mode === 'edit') ? 'SPK updated successfully.' : 'SPK created successfully.';
        return $this->_json(['status' => 1, 'message' => $msg, 'spk_no' => $spk_no, 'id' => (int) $id_spk]);
    }

    private function build_detail_changes($oldDetails, $newDetails)
    {
        $oldByProduct = array_column($oldDetails, null, 'id_produk_fg');
        $newByProduct = array_column($newDetails, null, 'id_produk_fg');
        $productIds = array_unique(array_merge(array_keys($oldByProduct), array_keys($newByProduct)));
        $fields = array_fill_keys(['urut', 'id_produk_fg', 'nm_produk_fg', 'no_uniq_id', 'target_qty', 'berat_per_unit', 'total_weight'], null);
        $changes = [];

        foreach ($productIds as $productId) {
            $old = $oldByProduct[$productId] ?? [];
            $new = $newByProduct[$productId] ?? [];
            $name = $new['nm_produk_fg'] ?? $old['nm_produk_fg'] ?? '';
            $prefix = 'Item [' . $productId . ' - ' . $name . '] - ';
            $diff = calculate_log_diff(array_replace($fields, array_intersect_key($old, $fields)), array_replace($fields, array_intersect_key($new, $fields)));

            foreach ($diff as $field => $change) {
                $changes[$prefix . ucwords(str_replace('_', ' ', $field))] = $change;
            }

            $oldNotes = $old['notes'] ?? null;
            $newNotes = $new['notes'] ?? null;
            if ((string) $oldNotes !== (string) $newNotes) {
                $changes[$prefix . 'Notes'] = ['old' => $oldNotes, 'new' => $newNotes];
            }
        }

        return $changes;
    }

    // ---------------------------------------------------------------
    // DATATABLES SERVER-SIDE
    // ---------------------------------------------------------------

    public function data_side()
    {
        $this->auth->restrict($this->viewPermission);

        // Pakai CI input class untuk CSRF/XSS filter
        $search_param = $this->input->get_post('search', TRUE);
        $search    = (is_array($search_param) && isset($search_param['value'])) ? $search_param['value'] : '';
        $start     = (int) $this->input->get_post('start', TRUE);
        $length    = (int) $this->input->get_post('length', TRUE);
        $draw      = (int) $this->input->get_post('draw', TRUE);

        // Order column & direction — fallback manual untuk nested array
        $order_col = isset($_REQUEST['order'][0]['column']) ? (int) $_REQUEST['order'][0]['column'] : 1;
        $order_dir = isset($_REQUEST['order'][0]['dir']) ? $_REQUEST['order'][0]['dir'] : 'desc';

        // Whitelist order_dir — prevent SQL injection
        $order_dir = in_array(strtolower((string) $order_dir), ['asc', 'desc']) ? strtolower((string) $order_dir) : 'desc';

        $col_map = [1 => 'h.spk_no', 2 => 'h.tgl_spk', 3 => 'h.shift_names', 4 => 'h.status', 5 => 'detail_count'];
        $order_by = isset($col_map[$order_col]) ? $col_map[$order_col] : 'h.created_at';

        // Filter status tab: waiting (default), released, closed, all
        $status_filter = $this->input->get_post('status_filter', TRUE);
        if (!in_array($status_filter, ['waiting', 'released', 'closed', 'all'])) {
            $status_filter = 'waiting';
        }

        $rows      = $this->Spk_material_model->get_spk_list_filtered($search, $start, $length, $order_by, $order_dir, $status_filter);
        $totalData = $this->Spk_material_model->count_spk_filtered($search, $status_filter);
        $counts    = $this->Spk_material_model->get_status_counts();

        $data = [];
        $no = $start + 1;

        foreach ($rows as $row) {
            // Status badge colors
            $status_badges = [
                'Material Requested' => 'bg-warning text-dark',
                'Material On Load'   => 'bg-info text-dark',
                'Material Confirmed' => 'bg-info text-dark',
                'Released'           => 'bg-success',
                'Cancelled'          => 'bg-danger'
            ];
            $badge_class = isset($status_badges[(string) ($row['status'] ?? '')]) ? $status_badges[(string) ($row['status'] ?? '')] : 'bg-secondary';

            $pr_badge = '';
            if (isset($row['pr_status_draft']) && $row['pr_status_draft'] !== null) {
                if ((int) $row['pr_status_draft'] === 0) {
                    $pr_badge = '<div class="mt-1"><span class="badge bg-dark border border-secondary text-white" title="Laporan Produksi Selesai (Final)"><i class="fa fa-check-circle text-success me-1"></i>PR Closed</span></div>';
                } elseif ((int) $row['pr_status_draft'] === 1) {
                    $pr_badge = '<div class="mt-1"><span class="badge bg-warning text-dark border border-secondary" title="Laporan Produksi Draft (Sedang Berjalan)"><i class="fa fa-cogs me-1"></i>PR In Progress</span></div>';
                }
            }

            $status_html = "<span class='badge rounded-pill {$badge_class}'>" . htmlspecialchars((string) $row['status']) . "</span>" . $pr_badge;

            // Action buttons — escape spk_no untuk URL dan display
            $safe_spk_no    = rawurlencode((string) $row['spk_no']);
            $display_spk_no = htmlspecialchars((string) $row['spk_no'], ENT_QUOTES, 'UTF-8');
            $safe_id        = (int) $row['id'];

            $actions = [];
            $actions[] = '<a href="'.site_url('spk_material/view').'?spk_no='.$safe_spk_no.'&id='.$safe_id.'" class="btn btn-sm btn-info text-white text-nowrap" title="View"><i class="fa fa-eye me-1"></i> View</a>';
            $actions[] = '<a href="'.site_url('spk_material/print_pdf').'?spk_no='.$safe_spk_no.'&id='.$safe_id.'" target="_blank" class="btn btn-sm btn-secondary text-nowrap" title="Print PDF"><i class="fa fa-print me-1"></i> Print PDF</a>';

            // Tombol Edit dan Release untuk SPK yang belum dirilis
            if ($this->auth->has_permission($this->managePermission) && in_array($row['status'], self::UNRELEASED_STATUSES, true)) {
                $actions[] = '<a href="'.site_url('spk_material/edit').'?spk_no='.$safe_spk_no.'&id='.$safe_id.'" class="btn btn-sm btn-warning text-nowrap" title="Edit"><i class="fa fa-edit me-1"></i> Edit</a>';
                $actions[] = '<button type="button" class="btn btn-sm btn-success btn-release-spk text-nowrap" data-spk="'.$display_spk_no.'" data-id="'.$safe_id.'" title="Release SPK"><i class="fa fa-check-circle me-1"></i> Release</button>';
            }

            $aksi = '<div class="d-flex justify-content-center align-items-center gap-1 flex-wrap">' . implode('', $actions ?? []) . '</div>';

            $data[] = [
                "<div class='text-center'>{$no}</div>",
                $display_spk_no,
                date('d/m/Y', strtotime((string) $row['tgl_spk'])),
                htmlspecialchars((string) $row['shift_names']),
                "<div class='text-center'>{$status_html}</div>",
                "<div class='text-center'>" . (int) $row['detail_count'] . "</div>",
                $aksi,
            ];
            $no++;
        }

        echo json_encode([
            'draw'            => $draw,
            'recordsTotal'    => $totalData,
            'recordsFiltered' => $totalData,
            'data'            => $data,
            'counts'          => $counts,
        ]);
    }

    // ---------------------------------------------------------------
    // RELEASE SPK (Pindah dari request_list)
    // ---------------------------------------------------------------

    public function release_spk()
    {
        $this->auth->restrict($this->managePermission);

        $spk_no = trim((string) $this->input->post('spk_no'));
        $id_spk = (int) $this->input->post('id_spk');
        if (!$id_spk) return $this->_json(['status' => 0, 'message' => 'Reopen the SPK list.']);
        $res = $this->Spk_material_model->release_spk($spk_no, $this->id_user, $id_spk);

        if (empty($res['status'])) {
            write_log('SPK Material', 'Release SPK', 'Release SPK gagal (' . $spk_no . '): ' . $res['message'], array('spk_no' => $spk_no), null, 0);
            return $this->_json(array('status' => 0, 'message' => $res['message']));
        }

        write_log('SPK Material', 'Release SPK', $res['message'], $res['log_payload'], null, 1);

        return $this->_json(array(
            'status'  => 1,
            'message' => $res['message'],
            'spk_no'  => $spk_no,
            'counts'  => $res['counts'],
        ));
    }

    // ---------------------------------------------------------------
    // AJAX: Get Produk List (for Select2 AJAX)
    // ---------------------------------------------------------------

    public function get_produk_list()
    {
        $this->auth->restrict($this->viewPermission);

        $q = $this->input->get('q');
        $products = $this->Spk_material_model->get_produk_fg_list($q);
        return $this->_json(['status' => 1, 'data' => $products]);
    }

    // ---------------------------------------------------------------
    // AJAX: Get Shift List
    // ---------------------------------------------------------------

    public function get_shift_list()
    {
        $this->auth->restrict($this->viewPermission);

        $shifts = $this->Spk_material_model->get_active_shifts();
        return $this->_json(['status' => 1, 'data' => $shifts]);
    }

    // ---------------------------------------------------------------
    // AJAX: Get Produk Info (Weight & BOM Variants)
    // ---------------------------------------------------------------

    public function get_produk_info($id = null)
    {
        $this->auth->restrict($this->viewPermission);

        if (!$id) {
            return $this->_json(['status' => 0, 'message' => 'Invalid product ID.']);
        }

        $weight   = $this->Spk_material_model->get_produk_weight($id);
        $variants = $this->Spk_material_model->get_bom_variants($id);

        return $this->_json([
            'status' => 1,
            'data'   => [
                'weight'   => $weight,
                'variants' => $variants,
            ]
        ]);
    }

    // ---------------------------------------------------------------
    // AJAX: Get Material BOM
    // ---------------------------------------------------------------

    public function get_material_bom($id_produk = null)
    {
        $this->auth->restrict($this->viewPermission);

        if (!$id_produk) {
            return $this->_json(['status' => 0, 'message' => 'Invalid product ID.']);
        }

        $target_qty = (int) $this->input->get('target_qty');
        if ($target_qty < 1) {
            return $this->_json(['status' => 0, 'message' => 'Target qty must be at least 1.']);
        }

        $no_uniq_id = trim($this->input->get('no_uniq_id'));

        if (!$this->Spk_material_model->has_bom($id_produk)) {
            return $this->_json(['status' => 0, 'message' => 'BOM has not been created for this product.']);
        }

        $materials = $this->Spk_material_model->get_bom_materials($id_produk, $target_qty, $no_uniq_id ?: null);
        return $this->_json(['status' => 1, 'data' => $materials]);
    }

    // ---------------------------------------------------------------
    // UPDATE STATUS
    // ---------------------------------------------------------------

    public function update_status($spk_no = null)
    {
        $this->auth->restrict($this->managePermission);

        if (!$spk_no) {
            return $this->_json(['status' => 0, 'message' => 'Invalid SPK No.']);
        }

        $new_status = $this->input->post('status');
        if (empty($new_status)) {
            return $this->_json(['status' => 0, 'message' => 'New status is required.']);
        }

        $id_spk = (int) $this->input->post('id_spk');
        $old = $id_spk ? $this->Spk_material_model->get_spk_by_id($id_spk) : null;
        $current_status = $old && strcasecmp($old['spk_no'], $spk_no) === 0 ? $old['status'] : null;
        if (!$current_status) {
            return $this->_json(['status' => 0, 'message' => 'SPK not found.']);
        }

        // Terminal states - no transition allowed
        $terminal = ['Released', 'Cancelled'];
        if (in_array($current_status, $terminal ?? [])) {
            return $this->_json(['status' => 0, 'message' => 'SPK already has a final status (' . $current_status . '), tidak dapat diubah.']);
        }

        // Allowed transitions
        $allowed = [
            'Material Requested' => ['Material Confirmed', 'Cancelled'],
            'Material Confirmed' => ['Released', 'Cancelled'],
        ];

        if (!isset($allowed[$current_status]) || !in_array($new_status, $allowed[$current_status] ?? [])) {
            return $this->_json(['status' => 0, 'message' => 'Status transition from "' . $current_status . '" ke "' . $new_status . '" tidak diizinkan.']);
        }

        $result = $this->Spk_material_model->update_spk_status($spk_no, [
            'status'     => $new_status,
            'updated_by' => $this->id_user,
            'updated_at' => $this->datetime,
        ], $id_spk, $current_status);

        if ($result) {
            write_log('SPK Material', 'Update Status SPK', 'Status SPK ' . $spk_no . ' berhasil diubah ke: ' . $new_status, ['old' => $old, 'new' => array_merge($old, ['status' => $new_status])], null, 1);
            return $this->_json(['status' => 1, 'message' => 'SPK status changed successfully to "' . $new_status . '".']);
        }

        write_log('SPK Material', 'Update Status SPK', 'Gagal mengubah status SPK ' . $spk_no . ' ke: ' . $new_status, $this->input->post(), null, 0);
        return $this->_json(['status' => 0, 'message' => 'Failed to change SPK status.']);
    }

    // ---------------------------------------------------------------
    // PRINT PDF (via window.print)
    // ---------------------------------------------------------------

    public function print_pdf($spk_no = null)
    {
        $this->auth->restrict($this->viewPermission);
        $spk_no = $this->input->get('spk_no') ?? rawurldecode((string) $spk_no);
        $id     = $this->input->get('id');

        if ($spk_no === '' && !$id) {
            $this->session->set_flashdata('error', 'SPK not found.');
            redirect('spk_material');
        }

        $spk = $id ? $this->Spk_material_model->get_spk_by_id((int) $id) : $this->Spk_material_model->get_spk($spk_no);
        if (!$spk) {
            $this->session->set_flashdata('error', 'SPK not found.');
            redirect('spk_material');
        }

        $details = $this->Spk_material_model->get_spk_details($spk['spk_no'], (int) $spk['id']);

        // Get BOM materials for each product
        foreach ($details as &$detail) {
            $detail['materials'] = $this->Spk_material_model->get_bom_details_for_request($detail['id_produk_fg']);
        }

        $data['spk']             = $spk;
        $data['details']         = $details;
        $data['created_by_name'] = $this->username;

        $this->load->view('print_spk', $data);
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
