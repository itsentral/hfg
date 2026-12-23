<?php
defined('BASEPATH') or exit('No direct script access allowed');

class Incoming extends Admin_Controller
{
    protected $viewPermission   = 'Incoming.View';
    protected $addPermission    = 'Incoming.Add';
    protected $managePermission = 'Incoming.Manage';
    protected $deletePermission = 'Incoming.Delete';

    public function __construct()
    {
        parent::__construct();
        $this->load->model(array('Incoming/Incoming_model', 'jurnal_nomor/Jurnal_model', 'all/All_model'));
        date_default_timezone_set('Asia/Bangkok');
    }

    public function index()
    {
        $this->template->render('index');
    }

    public function data_side_all()
    {
        $ENABLE_ADD    = has_permission('Incoming.Add');
        $ENABLE_MANAGE = has_permission('Incoming.Manage');

        $requestData = $_REQUEST;
        $search      = $requestData['search']['value'] ?? '';
        $start       = (int) ($requestData['start'] ?? 0);
        $length      = (int) ($requestData['length'] ?? 10);
        $order_col   = $requestData['order'][0]['column'] ?? 1;
        $order_dir   = $requestData['order'][0]['dir']    ?? 'desc';

        $col_map = [
            1 => 'r.id',
            2 => 'r.no_po',
            3 => 's.nama',
            4 => 'r.kurs_pib',
            5 => 'net_weight_packing_list',
            6 => 'r.status_incoming',
        ];
        $order_by = $col_map[$order_col] ?? 'r.id';

        $where_search = '';
        if (!empty($search)) {
            $s = $this->db->escape_like_str($search);
            $where_search = " AND (r.id LIKE '%{$s}%' OR r.no_po LIKE '%{$s}%' OR s.nama LIKE '%{$s}%'
                OR EXISTS (
                    SELECT 1 FROM tr_purchase_order p
                    WHERE FIND_IN_SET(p.no_po, REPLACE(r.no_po, ' ', ''))
                      AND p.no_surat LIKE '%{$s}%'
                ))";
        }

        $base_sql = " FROM tr_ros_header r
          LEFT JOIN new_supplier s ON r.id_supplier = s.kode_supplier
          WHERE r.status = '1'
          AND (r.status_incoming IS NULL OR r.status_incoming IN ('open', 'saved'))
          {$where_search}";

        $total_q   = $this->db->query("SELECT COUNT(*) as cnt {$base_sql}")->row();
        $totalData = $total_q ? (int) $total_q->cnt : 0;

        $sql = "
        SELECT r.*, s.nama AS nm_supplier,
               COALESCE((
                   SELECT SUM(CASE WHEN c.is_baby_coil = 0 AND c.qty_roll > 1 THEN 0 ELSE c.berat_bersih END)
                   FROM tr_ros_material m
                   JOIN tr_ros_material_coil c ON c.id_ros_material = m.id
                   WHERE m.id_ros = r.id
               ), 0) AS net_weight_packing_list,
               u.nm_lengkap AS draft_by_name,
               GROUP_CONCAT(DISTINCT p.no_surat ORDER BY p.no_surat SEPARATOR ', ') AS no_surat_list
        FROM tr_ros_header r
        LEFT JOIN new_supplier s ON r.id_supplier = s.kode_supplier
        LEFT JOIN tr_purchase_order p ON FIND_IN_SET(p.no_po, REPLACE(r.no_po, ' ', ''))
        LEFT JOIN users u ON u.id_user = r.draft_by
        WHERE r.status = '1'
        AND (r.status_incoming IS NULL OR r.status_incoming IN ('open', 'saved'))
        {$where_search}
        GROUP BY r.id
        ORDER BY {$order_by} {$order_dir}
        LIMIT {$start}, {$length}
        ";

        $rows = $this->db->query($sql)->result_array();
        $data = [];
        $no   = $start + 1;

        foreach ($rows as $row) {
            $status = $row['status_incoming'];
            $no_po_display = !empty($row['no_surat_list']) ? $row['no_surat_list'] : $row['no_po'];

            // Badge status
            if (empty($status) || $status === 'open') {
                $sts_badge = '<span class="badge rounded-pill bg-warning text-dark">Open</span>';
            } else {
                $sts_badge = '<span class="badge rounded-pill bg-danger text-white">Revise</span>';
            }

            // Tombol aksi
            $aksi = '';
            if (empty($status) || $status === 'open') {
                if ($ENABLE_ADD) {
                    $aksi = '<a href="' . base_url('incoming/add/' . $row['id']) . '" 
                            class="btn btn-sm btn-success" title="Process Incoming">
                            <i class="fa fa-sign-in-alt"></i> Incoming
                         </a>';
                }
            } else {
                // Status saved — tampilkan Edit, Ajukan, Print
                $revision_info = '';
                if (!empty($row['revision_note'])) {
                    $revision_info = '<br><small class="text-danger"><i class="fa fa-exclamation-circle"></i> Revisi: '
                        . htmlspecialchars((string) $row['revision_note']) . '</small>';
                }

                $btn_edit = '<a href="' . base_url('incoming/edit_draft/' . $row['id']) . '" 
                            class="btn btn-sm btn-warning" style="width:100px">
                            <i class="fa fa-edit"></i> Edit
                         </a>';

                $btn_submit = '<button class="btn btn-sm btn-success btn-submit-draft" 
                                data-id="' . $row['id'] . '" style="width:100px">
                                <i class="fa fa-paper-plane"></i> Submit
                           </button>';

                $coil_ids = $this->db->query(
                    "SELECT GROUP_CONCAT(c.id SEPARATOR '-') AS ids
                 FROM tr_ros_material_coil c
                 JOIN tr_ros_material m ON m.id = c.id_ros_material
                 WHERE m.id_ros = ?",
                    [$row['id']]
                )->row();
                $coil_ids_str = $coil_ids ? $coil_ids->ids : '';

                $btn_print = $coil_ids_str
                    ? '<a href="' . base_url('incoming/print_qr/' . $row['id']) . '" target="_blank" 
                      class="btn btn-sm btn-info" style="width:100px">
                      <i class="fa fa-print"></i> Print QR
                   </a>'
                    : '';

                $btn_print_pl = '<a href="' . base_url('incoming/print_pl_by_gudang/' . $row['id']) . '" target="_blank" 
                                class="btn btn-sm btn-secondary" style="width:100px">
                                <i class="fa fa-file-alt"></i> Print PL
                             </a>';

                $aksi = "<div class='d-flex flex-column align-items-center gap-1'>
                        <div class='d-flex gap-1'>{$btn_edit} {$btn_submit}</div>
                        <div class='d-flex gap-1'>{$btn_print} {$btn_print_pl}</div>
                     </div>";

                // Sertakan revision note di kolom No ROS
                $row['id'] .= $revision_info;
            }

            $data[] = [
                "<div class='text-center'>{$no}</div>",
                $row['id'],
                $no_po_display,
                $row['nm_supplier'],
                "<div class='text-right'>" . number_format((float) $row['kurs_pib'], 0, ',', '.') . "</div>",
                "<div class='text-end'>" . number_format((float) $row['net_weight_packing_list'], 4) . "</div>",
                "<div class='text-center'>{$sts_badge}</div>",
                "<div class='text-center'>{$aksi}</div>",
            ];
            $no++;
        }

        echo json_encode([
            'draw'            => intval($requestData['draw'] ?? 1),
            'recordsTotal'    => $totalData,
            'recordsFiltered' => $totalData,
            'data'            => $data,
        ]);
    }

    // DATA TABLE — Tab OPEN
    public function data_side_incoming()
    {
        $ENABLE_ADD  = has_permission('Incoming.Add');

        $requestData = $_REQUEST;
        $search      = $requestData['search']['value'] ?? '';
        $start       = (int) ($requestData['start'] ?? 0);
        $length      = (int) ($requestData['length'] ?? 10);
        $order_col   = $requestData['order'][0]['column'] ?? 1;
        $order_dir   = $requestData['order'][0]['dir']    ?? 'desc';

        $col_map = [
            1 => 'r.id',
            2 => 'r.no_po',
            3 => 's.nama',
            4 => 'r.kurs_pib',
        ];
        $order_by = $col_map[$order_col] ?? 'r.id';

        $where_search = '';
        if (!empty($search)) {
            $s = $this->db->escape_like_str($search);
            $where_search = " AND (r.id LIKE '%{$s}%' OR r.no_po LIKE '%{$s}%' OR s.nama LIKE '%{$s}%'
                OR EXISTS (
                    SELECT 1 FROM tr_purchase_order p
                    WHERE FIND_IN_SET(p.no_po, REPLACE(r.no_po, ' ', ''))
                      AND p.no_surat LIKE '%{$s}%'
                ))";
        }

        $base_sql = " FROM tr_ros_header r
              LEFT JOIN new_supplier s ON r.id_supplier = s.kode_supplier
              WHERE r.status = '1' 
              AND (r.status_incoming IS NULL OR r.status_incoming = 'open')
              {$where_search}";


        $total_q   = $this->db->query("SELECT COUNT(*) as cnt {$base_sql}")->row();
        $totalData = $total_q ? (int) $total_q->cnt : 0;


        $sql = "
    SELECT r.*, s.nama AS nm_supplier,
           GROUP_CONCAT(DISTINCT p.no_surat ORDER BY p.no_surat SEPARATOR ', ') AS no_surat_list
    FROM tr_ros_header r
    LEFT JOIN new_supplier s ON r.id_supplier = s.kode_supplier
    LEFT JOIN tr_purchase_order p ON FIND_IN_SET(p.no_po, REPLACE(r.no_po, ' ', ''))
    WHERE r.status = '1' 
    AND (r.status_incoming IS NULL OR r.status_incoming = 'open')
    {$where_search}
    GROUP BY r.id
    ORDER BY {$order_by} {$order_dir}
    LIMIT {$start}, {$length}
";

        $rows = $this->db->query($sql)->result_array();
        $data = [];
        $no   = $start + 1;

        foreach ($rows as $row) {
            $sts_badge    = '<span class="badge rounded-pill bg-warning text-dark">Open</span>';
            $btn_incoming = '';
            if ($ENABLE_ADD) {
                $btn_incoming = '<a href="' . base_url('incoming/add/' . $row['id']) . '" class="btn btn-sm btn-success" title="Process Incoming">
                    <i class="fa fa-sign-in-alt"></i> Incoming
                </a>';
            }
            $no_po_display = !empty($row['no_surat_list']) ? $row['no_surat_list'] : $row['no_po'];

            $data[] = [
                "<div class='text-center'>{$no}</div>",
                $row['id'],
                $no_po_display,
                $row['nm_supplier'],
                "<div class='text-right'>" . number_format((float) $row['kurs_pib'], 0, ',', '.') . "</div>",
                "<div class='text-center'>{$sts_badge}</div>",
                "<div class='text-center'>{$btn_incoming}</div>",
            ];
            $no++;
        }

        echo json_encode([
            'draw'            => intval($requestData['draw'] ?? 1),
            'recordsTotal'    => $totalData,
            'recordsFiltered' => $totalData,
            'data'            => $data,
        ]);
    }

    // DATA TABLE — Tab SAVED (belum diajukan)
    public function data_side_saved()
    {
        $ENABLE_MANAGE = has_permission('Incoming.Manage');

        $requestData = $_REQUEST;
        $search      = $requestData['search']['value'] ?? '';
        $start       = (int) ($requestData['start'] ?? 0);
        $length      = (int) ($requestData['length'] ?? 10);
        $order_col   = $requestData['order'][0]['column'] ?? 1;
        $order_dir   = $requestData['order'][0]['dir']    ?? 'desc';

        $col_map = [1 => 'r.id', 2 => 'r.no_po', 3 => 's.nama', 4 => 'r.draft_date'];
        $order_by = $col_map[$order_col] ?? 'r.draft_date';

        $where_search = '';
        if (!empty($search)) {
            $s = $this->db->escape_like_str($search);
            $where_search = " AND (r.id LIKE '%{$s}%' OR r.no_po LIKE '%{$s}%' OR s.nama LIKE '%{$s}%'
                OR EXISTS (
                    SELECT 1 FROM tr_purchase_order p
                    WHERE FIND_IN_SET(p.no_po, REPLACE(r.no_po, ' ', ''))
                      AND p.no_surat LIKE '%{$s}%'
                ))";
        }

        $base_sql = " FROM tr_ros_header r
              LEFT JOIN new_supplier s ON r.id_supplier = s.kode_supplier
              WHERE r.status = '1' AND r.status_incoming = 'saved'
              {$where_search}";

        $total_q   = $this->db->query("SELECT COUNT(*) as cnt {$base_sql}")->row();
        $totalData = $total_q ? (int) $total_q->cnt : 0;

        $sql = "
            SELECT r.*, s.nama AS nm_supplier,
                   GROUP_CONCAT(DISTINCT p.no_surat ORDER BY p.no_surat SEPARATOR ', ') AS no_surat_list,
                   u.nm_lengkap AS draft_by_name
            FROM tr_ros_header r
            LEFT JOIN new_supplier s   ON r.id_supplier = s.kode_supplier
            LEFT JOIN tr_purchase_order p ON FIND_IN_SET(p.no_po, REPLACE(r.no_po, ' ', ''))
            LEFT JOIN users u          ON u.id_user = r.draft_by
            WHERE r.status = '1' AND r.status_incoming = 'saved'
            {$where_search}
            GROUP BY r.id
            ORDER BY {$order_by} {$order_dir}
            LIMIT {$start}, {$length}
        ";

        $rows = $this->db->query($sql)->result_array();
        $data = [];
        $no   = $start + 1;

        foreach ($rows as $row) {
            $no_po_display = !empty($row['no_surat_list']) ? $row['no_surat_list'] : $row['no_po'];

            // Tampilkan catatan revisi jika ada
            $revision_info = '';
            if (!empty($row['revision_note'])) {
                $revision_info = '<br><small class="text-danger"><i class="fa fa-exclamation-circle"></i> Revisi: ' . htmlspecialchars((string) $row['revision_note']) . '</small>';
            }

            $btn_edit = '<a href="' . base_url('incoming/edit_draft/' . $row['id']) . '" class="btn btn-sm btn-warning" title="Edit" style="width:100px">
                <i class="fa fa-edit"></i> Edit
            </a>';

            $btn_submit = '<button class="btn btn-sm btn-success btn-submit-draft" data-id="' . $row['id'] . '" title="Submit Draft" style="width:100px">
                <i class="fa fa-paper-plane"></i> Submit
            </button>';

            $coil_ids = $this->db->query(
                "SELECT GROUP_CONCAT(c.id SEPARATOR '-') AS ids
                 FROM tr_ros_material_coil c
                 JOIN tr_ros_material m ON m.id = c.id_ros_material
                 WHERE m.id_ros = ?",
                [$row['id']]
            )->row();
            $coil_ids_str = $coil_ids ? $coil_ids->ids : '';

            $btn_print = $coil_ids_str
                ? '<a href="' . base_url('incoming/print_qr/' . $row['id']) . '" target="_blank" class="btn btn-sm btn-info" title="Print Label" style="width:100px">
                    <i class="fa fa-print"></i> Print QR
                  </a>'
                : '';

            $btn_print_pl = '<a href="' . base_url('incoming/print_pl_by_gudang/' . $row['id']) . '" target="_blank" class="btn btn-sm btn-secondary" title="Print PL" style="width:100px">
                    <i class="fa fa-file-alt"></i> Print PL
                </a>';

            $data[] = [
                "<div class='text-center'>{$no}</div>",
                $row['id'] . $revision_info,
                $no_po_display,
                $row['nm_supplier'],
                "<div class='text-center'>" . ($row['draft_date'] ? date('d/m/Y H:i', strtotime((string) $row['draft_date'])) : '-') . "</div>",
                "<div class='text-center'>" . htmlspecialchars($row['draft_by_name'] ?? '-') . "</div>",
                "<span class='badge rounded-pill bg-warning text-dark'>Saved</span>",
                "<div class='text-center d-flex flex-column align-items-center gap-1'>
                    <div class='d-flex gap-1'>{$btn_edit} {$btn_submit}</div>
                    <div class='d-flex gap-1'>{$btn_print} {$btn_print_pl}</div>
                </div>"
            ];
            $no++;
        }

        echo json_encode([
            'draw'            => intval($requestData['draw'] ?? 1),
            'recordsTotal'    => $totalData,
            'recordsFiltered' => $totalData,
            'data'            => $data,
        ]);
    }

    // SUBMIT DRAFT — Ajukan ke finalize_incoming
    public function submit_draft()
    {
        $no_ros = $this->input->post('no_ros');

        if (empty($no_ros)) {
            echo json_encode(['status' => 0, 'pesan' => 'ROS No cannot be empty!']);
            return;
        }

        $ros_header = $this->db->get_where('tr_ros_header', [
            'id'              => $no_ros,
            'status'          => '1',
            'status_incoming' => 'saved',
        ])->row();

        if (empty($ros_header)) {
            echo json_encode(['status' => 0, 'pesan' => 'Data not found or already submitted!']);
            return;
        }

        // Validasi semua coil sudah ada gudang
        $coils_no_gudang = $this->db->query("
            SELECT c.id FROM tr_ros_material_coil c
            JOIN tr_ros_material m ON m.id = c.id_ros_material
            WHERE m.id_ros = ? AND (c.id_gudang_ke IS NULL OR c.id_gudang_ke = 0)
        ", [$no_ros])->num_rows();

        if ($coils_no_gudang > 0) {
            echo json_encode(['status' => 0, 'pesan' => 'Some coils have not been assigned a destination warehouse! Please edit first.']);
            return;
        }

        $update = [
            'status_incoming' => 'submitted',
            'submitted_by'    => $this->auth->user_id(),
            'submitted_date'  => date('Y-m-d H:i:s'),
            'revision_note'   => null, // Clear revision note
        ];

        $this->db->update('tr_ros_header', $update, ['id' => $no_ros, 'status' => '1', 'status_incoming' => 'saved']);
        if ($this->db->affected_rows() !== 1) {
            echo json_encode(['status' => 0, 'pesan' => 'The ROS has already been processed. Refresh the list.']);
            return;
        }
        write_log('Incoming', 'Edit', 'ROS submit draft ' . $no_ros, [
            'old' => (array) $ros_header, 'new' => array_replace((array) $ros_header, $update),
        ], null, 1);

        echo json_encode(['status' => 1, 'pesan' => 'Draft submitted to Finalize Incoming successfully.']);
    }

    // DATA TABLE — Tab DRAFT
    public function data_side_draft()
    {
        $ENABLE_MANAGE = has_permission('Incoming.Manage');

        $requestData = $_REQUEST;
        $search      = $requestData['search']['value'] ?? '';
        $start       = (int) ($requestData['start'] ?? 0);
        $length      = (int) ($requestData['length'] ?? 10);
        $order_col   = $requestData['order'][0]['column'] ?? 1;
        $order_dir   = $requestData['order'][0]['dir']    ?? 'desc';

        $col_map = [1 => 'r.id', 2 => 'r.no_po', 3 => 's.nama', 4 => 'r.draft_date'];
        $order_by = $col_map[$order_col] ?? 'r.id';

        $where_search = '';
        if (!empty($search)) {
            $s = $this->db->escape_like_str($search);
            $where_search = " AND (r.id LIKE '%{$s}%' OR r.no_po LIKE '%{$s}%' OR s.nama LIKE '%{$s}%'
                OR EXISTS (
                    SELECT 1 FROM tr_purchase_order p
                    WHERE FIND_IN_SET(p.no_po, REPLACE(r.no_po, ' ', ''))
                      AND p.no_surat LIKE '%{$s}%'
                ))";
        }

        $base_sql = " FROM tr_ros_header r
              LEFT JOIN new_supplier s ON r.id_supplier = s.kode_supplier
              WHERE r.status = '1' AND r.status_incoming = 'draft'
              {$where_search}";

        $total_q   = $this->db->query("SELECT COUNT(*) as cnt {$base_sql}")->row();
        $totalData = $total_q ? (int) $total_q->cnt : 0;

        $sql = "
    SELECT r.*, s.nama AS nm_supplier,
           GROUP_CONCAT(DISTINCT p.no_surat ORDER BY p.no_surat SEPARATOR ', ') AS no_surat_list,
           u.nm_lengkap AS draft_by_name
    FROM tr_ros_header r
    LEFT JOIN new_supplier s   ON r.id_supplier = s.kode_supplier
    LEFT JOIN tr_purchase_order p ON FIND_IN_SET(p.no_po, REPLACE(r.no_po, ' ', ''))
    LEFT JOIN users u          ON u.id_user = r.draft_by
    WHERE r.status = '1' AND r.status_incoming = 'draft'
    {$where_search}
    GROUP BY r.id
    ORDER BY {$order_by} {$order_dir}
    LIMIT {$start}, {$length}
";

        $rows = $this->db->query($sql)->result_array();
        $data = [];
        $no   = $start + 1;

        foreach ($rows as $row) {
            $no_po_display = !empty($row['no_surat_list']) ? $row['no_surat_list'] : $row['no_po'];
            $coil_ids = $this->db->query(
                "SELECT GROUP_CONCAT(c.id SEPARATOR '-') AS ids
                 FROM tr_ros_material_coil c
                 JOIN tr_ros_material m ON m.id = c.id_ros_material
                 WHERE m.id_ros = ?",
                [$row['id']]
            )->row();
            $coil_ids_str = $coil_ids ? $coil_ids->ids : '';

            $btn_edit = '<a href="' . base_url('incoming/edit_draft/' . $row['id']) . '" class="btn btn-sm btn-warning" title="Edit Draft" style="width:100px">
                <i class="fa fa-edit"></i> Edit
            </a>';

            $btn_print = $coil_ids_str
                ? '<a href="' . base_url('incoming/print_qr/' . $row['id']) . '" target="_blank" class="btn btn-sm btn-info" title="Print Label" style="width:100px">
                    <i class="fa fa-print"></i> Print QR
                  </a>'
                : '';

            $btn_print_pl = '<a href="' . base_url('incoming/print_pl_by_gudang/' . $row['id']) . '" target="_blank" class="btn btn-sm btn-secondary" title="Print Packing List per Gudang" style="width:100px">
                    <i class="fa fa-file-alt"></i> Print PL
                </a>';

            $btn_finalize = '';
            if ($ENABLE_MANAGE) {
                $btn_finalize = '<button class="btn btn-sm btn-success btn-finalize" data-id="' . $row['id'] . '" title="Finalize & Close" style="width:100px">
                    <i class="fa fa-check-circle"></i> Finalize
                </button>';
            }

            $data[] = [
                "<div class='text-center'>{$no}</div>",
                $row['id'],
                $no_po_display,
                $row['nm_supplier'],
                "<div class='text-center'>" . ($row['draft_date'] ? date('d/m/Y H:i', strtotime((string) $row['draft_date'])) : '-') . "</div>",
                "<div class='text-center'>" . htmlspecialchars($row['draft_by_name'] ?? '-') . "</div>",
                "<span class='badge rounded-pill bg-info text-dark'>Draft</span>",
                "<div class='text-center d-flex flex-column align-items-center gap-1'>
                    <div class='d-flex gap-1'>
                        {$btn_edit} 
                        {$btn_print}
                    </div>
                    <div class='d-flex gap-1'>
                        {$btn_print_pl} 
                        {$btn_finalize}
                    </div>
                </div>"
            ];
            $no++;
        }

        echo json_encode([
            'draw'            => intval($requestData['draw'] ?? 1),
            'recordsTotal'    => $totalData,
            'recordsFiltered' => $totalData,
            'data'            => $data,
        ]);
    }

    // FORM ADD
    public function add()
    {
        $this->auth->restrict($this->viewPermission);
        $no_ros_default = $this->uri->segment(3);

        $list_supplier = $this->db->query("
            SELECT DISTINCT(b.kode_supplier), b.nama
            FROM tr_purchase_order a
            LEFT JOIN new_supplier b ON a.id_suplier = b.kode_supplier
            WHERE a.status = '2' AND b.kode_supplier IS NOT NULL
            ORDER BY b.nama ASC
        ")->result();

        $list_gudang = $this->db->query("
            SELECT id, nm_gudang, kd_gudang FROM warehouse WHERE status = 'Y' AND kd_gudang IN ('PRO','SLI') ORDER BY urut ASC
        ")->result_array();

        $ros_data = null;
        if (!empty($no_ros_default)) {
            $ros_data = $this->db->get_where('tr_ros_header', [
                'id'             => $no_ros_default,
                'status'         => '1',
            ])->row();
            // Hanya boleh add jika masih open
            if ($ros_data && !in_array($ros_data->status_incoming, ['open', null, ''])) {
                redirect('incoming');
            }
        }

        $data = [
            'page_mode'      => 'add',
            'list_supplier'  => $list_supplier,
            'list_gudang'    => $list_gudang,
            'no_ros_default' => $no_ros_default,
            'ros_data'       => $ros_data,
            'draft_coils'    => [],
        ];

        // echo '<pre>';
        // var_dump($data);die;
        // echo '</pre>';
        $this->template->set($data);
        $this->template->title('Incoming Based on ROS');
        $this->template->render('form');
    }

    // FORM EDIT DRAFT
    public function edit_draft()
    {
        $this->auth->restrict($this->viewPermission);
        $no_ros = $this->uri->segment(3);

        $ros_data = $this->db->get_where('tr_ros_header', [
            'id'              => $no_ros,
            'status'          => '1',
            'status_incoming' => 'saved',
        ])->row();

        if (empty($ros_data)) {
            show_404();
        }

        $list_supplier = $this->db->query("
            SELECT DISTINCT(b.kode_supplier), b.nama
            FROM tr_purchase_order a
            LEFT JOIN new_supplier b ON a.id_suplier = b.kode_supplier
            WHERE a.status = '2' AND b.kode_supplier IS NOT NULL
            ORDER BY b.nama ASC
        ")->result();

        $list_gudang = $this->db->query("
            SELECT id, nm_gudang, kd_gudang FROM warehouse WHERE status = 'Y' AND kd_gudang IN ('PRO','SLI') ORDER BY urut ASC
        ")->result_array();

        $draft_coils = $this->db->query("
            SELECT c.id AS id_ros_coil_detail, c.no_coil, c.berat_kotor AS ros_kotor,
                   c.berat_bersih AS ros_bersih, c.id_gudang_ke, c.kd_gudang_ke, c.status_qc,
                   m.id AS id_ros_material, m.nm_erp AS nm_material, m.id_barang AS id_material,
                   m.unit_price_usd AS price_coil, m.total_value_rp AS price_coil_idr,
                   d.qty AS qty_po, d.qty_in, d.id AS id_po_detail,
                   h.id AS no_ros, h.incoming_date
            FROM tr_ros_material_coil c
            JOIN tr_ros_material m      ON m.id = c.id_ros_material
            JOIN tr_ros_header h        ON h.id = m.id_ros
            LEFT JOIN dt_trans_po d     ON d.id = m.id_po_detail
            WHERE h.id = ?
            ORDER BY m.id_barang, c.no_coil ASC
        ", [$no_ros])->result_array();

        $draft_coils_map = [];
        foreach ($draft_coils as $c) {
            $draft_coils_map[(string) ($c['id_ros_coil_detail'] ?? '')] = [
                'id_gudang_ke' => $c['id_gudang_ke'],
                'kd_gudang_ke' => $c['kd_gudang_ke'],
                'status_qc'    => $c['status_qc'] ?? 'OK',
            ];
        }

        $data = [
            'page_mode'       => 'edit_draft',
            'list_supplier'   => $list_supplier,
            'list_gudang'     => $list_gudang,
            'no_ros_default'  => $no_ros,
            'ros_data'        => $ros_data,
            'draft_coils'     => $draft_coils,
            'draft_coils_map' => $draft_coils_map,
        ];

        $this->template->set($data);
        $this->template->title('Edit Draft Incoming - ROS ' . $no_ros);
        $this->template->render('form');
    }

    // FORM VIEW
    public function view()
    {
        $kode_trans = $this->uri->segment(3);
        $get_incoming = $this->db->get_where('tr_incoming_header', ['kode_trans' => $kode_trans])->row();

        $sql = "
            SELECT 
                inc.kode_trans, 
                inc.tanggal, 
                inc.no_ros, 
                det.id_material, 
                det.nm_material,
                1 AS qty_order, -- Alias agar view tidak error (default 1 untuk coil)
                det.kode_internal AS keterangan, 
                det.price_per_coil AS harga,
                det.no_coil, 
                det.berat_kotor, 
                det.berat_bersih, 
                det.panjang AS length,
                det.status_qc, 
                det.id_gudang_ke,
                det.kd_gudang_ke AS kd_gudang,
                wh.nm_gudang,
                mat.nm_erp AS nm_barang,
                sup.nama AS nm_supplier
            FROM tr_incoming_header inc
            JOIN tr_incoming_detail det ON det.kode_trans = inc.kode_trans
            LEFT JOIN tr_ros_material mat ON mat.id = det.id_ros_material
            LEFT JOIN warehouse wh ON wh.id = det.id_gudang_ke
            LEFT JOIN new_supplier sup ON sup.kode_supplier = inc.id_supplier
            WHERE inc.kode_trans = ?
            ORDER BY det.id_material, det.no_coil ASC
        ";

        $detail_ros = $this->db->query($sql, [$kode_trans])->result_array();

        $no_surat_list = [];
        if ($get_incoming) {
            // 3. Ubah 'no_ipp' menjadi 'no_po' sesuai kolom baru
            $po_list = array_map('trim', explode(',', $get_incoming->no_po ?? ''));
            if (!empty($po_list)) {
                $get_no_surat = $this->db->select('no_surat')->from('tr_purchase_order')
                    ->where_in('no_po', $po_list)->get()->result();
                foreach ($get_no_surat as $item) {
                    $no_surat_list[] = $item->no_surat;
                }
            }
        }

        // var_dump($detail_ros[0]['nm_supplier']);die;

        $data = [
            'page_mode'              => 'view',
            'detail_ros'             => $detail_ros,
            'no_surat'               => implode(', ', $no_surat_list ?? []),
            'tanggal'                => $get_incoming ? date('d F Y', strtotime((string) $get_incoming->tanggal)) : '-',
            // 4. Sesuaikan nama kolom file upload
            'file_incoming_material' => $get_incoming->file_dokumen ?? '',
            'ros_data'               => null,
            'draft_coils'            => [],
            'draft_coils_map'        => [],
            'nm_supplier_view'       => !empty($detail_ros) ? ($detail_ros[0]['nm_supplier'] ?? '-') : '-',
            'no_ros_view'            => $get_incoming->no_ros ?? '-',
            'list_supplier'          => [],
            'list_gudang'            => [],
            'no_ros_default'         => '',
        ];

        $this->template->set($data);
        $this->template->title('Incoming Detail');
        $this->template->render('form');
    }

    // SAVE DRAFT
    public function save_draft()
    {
        $post   = $this->input->post();
        $no_ros = $post['no_ros'] ?? '';

        if (empty($no_ros)) {
            echo json_encode(['status' => 0, 'pesan' => 'ROS No cannot be empty!']);
            return;
        }

        // ── Decode detail dari JSON ──
        $detail_json = $post['detail_json'] ?? '';
        $details     = json_decode((string) $detail_json, true);

        if (empty($details)) {
            echo json_encode(['status' => 0, 'pesan' => 'Coil data not found!']);
            return;
        }

        // ── Validasi gudang ──
        foreach ($details as $val) {
            if (empty($val['id_gudang_ke'])) {
                echo json_encode(['status' => 0, 'pesan' => 'A destination warehouse must be selected for every coil!']);
                return;
            }
        }

        // ── Handle file upload ──
        $file_original = $_FILES['file_incoming_material']['name'][0] ?? '';
        $file_hash     = '';
        $tanggal       = $post['tanggal'] ?? date('Y-m-d');

        if (!empty($file_original)) {
            $file_hash = $this->_upload_incoming_files('file_incoming_material');
        } else {
            $file_original = $post['existing_file_original'] ?? '';
            $file_hash     = $post['existing_file_hash']     ?? '';
        }

        if (!$this->db->trans_begin()) {
            echo json_encode(['status' => 0, 'pesan' => 'Cannot start incoming transaction.']);
            return;
        }
        $old_ros_header = $this->db->query('SELECT * FROM tr_ros_header WHERE id = ? FOR UPDATE', [$no_ros])->row_array();
        if (!$old_ros_header || (string) $old_ros_header['status'] !== '1'
            || !in_array($old_ros_header['status_incoming'], [null, '', 'open', 'saved'], true)) {
            $this->db->trans_rollback();
            echo json_encode(['status' => 0, 'pesan' => 'This ROS cannot be edited. Refresh Incoming.']);
            return;
        }
        $rows = $this->db->query('SELECT c.id, c.id_gudang_ke, c.kd_gudang_ke, c.status_qc
            FROM tr_ros_material_coil c JOIN tr_ros_material m ON m.id = c.id_ros_material
            WHERE m.id_ros = ? FOR UPDATE', [$no_ros])->result_array();
        $oldCoils = array_column($rows, null, 'id');
        $changes = [];

        // Cache lookup warehouse agar tidak query berulang
        $gudang_cache = [];
        foreach ($details as $val) {
            $id_gudang = (int) $val['id_gudang_ke'];
            if (!isset($gudang_cache[$id_gudang])) {
                $gd = $this->db->get_where('warehouse', ['id' => $id_gudang])->row();
                $gudang_cache[$id_gudang] = $gd ? $gd->kd_gudang : '';
            }
            $kd_gudang = $gudang_cache[$id_gudang];

            $id = (int) ($val['id_ros_coil'] ?? 0);
            if (!isset($oldCoils[$id]) || !in_array($kd_gudang, ['PRO', 'SLI'], true)) {
                $this->db->trans_rollback();
                echo json_encode(['status' => 0, 'pesan' => 'Invalid coil or warehouse. Refresh Incoming.']);
                return;
            }
            $update = ['id_gudang_ke' => $id_gudang, 'kd_gudang_ke' => $kd_gudang, 'status_qc' => $val['status_qc'] ?? 'OK'];
            foreach ($update as $field => $value) {
                if ($oldCoils[$id][$field] != $value) {
                    $changes["Coil #$id - $field"] = ['old' => $oldCoils[$id][$field], 'new' => $value];
                }
            }
            $this->db->update('tr_ros_material_coil', $update, ['id' => $id]);
            unset($oldCoils[$id]);
        }

        $update_ros_header = [
            'status_incoming'   => 'saved',
            'draft_by'          => $this->auth->user_id(),
            'draft_date'        => date('Y-m-d H:i:s'),
            'incoming_date'     => $tanggal,
            'file_original'     => $file_original,
            'file_hash'         => $file_hash,
        ];
        if (($post['submit_after_save'] ?? '') === '1') {
            $update_ros_header['status_incoming'] = 'submitted';
            $update_ros_header['submitted_by'] = $this->auth->user_id();
            $update_ros_header['submitted_date'] = date('Y-m-d H:i:s');
            $update_ros_header['revision_note'] = null;
        }
        $this->db->update('tr_ros_header', $update_ros_header, ['id' => $no_ros]);
        if (!$this->db->trans_status() || !$this->db->trans_commit()) {
            $this->db->trans_rollback();
            write_log('Incoming', 'Save Draft Incoming', 'Failed to save draft incoming ROS: ' . $no_ros, $post, null, 0);
            echo json_encode(['status' => 0, 'pesan' => 'Failed to save draft!']);
            return;
        }
        write_log('Incoming', 'Save Draft Incoming', 'Saved incoming ROS ' . $no_ros, [
            'old' => $old_ros_header, 'new' => array_replace($old_ros_header, $update_ros_header), 'detail_changes' => $changes,
        ], null, 1);

        echo json_encode([
            'status'       => 1,
            'pesan'        => 'Draft saved successfully!',
            'no_ros'       => $no_ros,
            'print_url'    => base_url('incoming/print_qr/' . $no_ros),
            'print_pl_url' => base_url('incoming/print_pl_by_gudang/' . $no_ros),
        ]);
    }

    // UPDATE DRAFT (dari edit_draft)
    public function update_draft()
    {
        $this->save_draft();
    }

    // Compatibility for clients that still call the old direct stock endpoints.
    public function finalize()
    {
        echo json_encode(['status' => 0, 'pesan' => 'Submit the draft in Incoming, then use Finalize Incoming to process stock and the journal.']);
    }

    public function process_incoming_coil()
    {
        return $this->finalize();
    }

    // PRINT QR — satu label per pack, dengan QR setiap kode internal coil fisik
    public function print_qr($no_ros)
    {
        // Ambil semua pack untuk ROS ini
        $packs = $this->db->query("
            SELECT p.id, p.pack_no, p.pack_code, p.id_ros,
                   h.id AS no_ros, h.nm_supplier
            FROM tr_ros_pack p
            JOIN tr_ros_header h ON h.id = p.id_ros
            WHERE p.id_ros = ?
            ORDER BY p.pack_no ASC
        ", [$no_ros])->result_array();

        // Fallback: jika belum ada pack data, group coils by id_ros_pack dari material_coil
        if (empty($packs)) {
            // Coba ambil pack dari coils yang punya id_ros_pack
            $packs = $this->db->query("
                SELECT DISTINCT p.id, p.pack_no, p.pack_code, p.id_ros,
                       h.id AS no_ros, h.nm_supplier
                FROM tr_ros_material_coil c
                JOIN tr_ros_material m ON m.id = c.id_ros_material
                JOIN tr_ros_header h ON h.id = m.id_ros
                JOIN tr_ros_pack p ON p.id = c.id_ros_pack
                WHERE m.id_ros = ?
                ORDER BY p.pack_no ASC
            ", [$no_ros])->result_array();
        }

        // Jika masih kosong, coba generate 1 virtual pack dari semua coils
        if (empty($packs)) {
            $coils_exist = $this->db->query("
                SELECT COUNT(*) as cnt FROM tr_ros_material_coil c
                JOIN tr_ros_material m ON m.id = c.id_ros_material
                WHERE m.id_ros = ?
            ", [$no_ros])->row();

            if ($coils_exist && (int) $coils_exist->cnt > 0) {
                $packs = [[
                    'id'        => 0,
                    'pack_no'   => 1,
                    'pack_code' => $no_ros,
                    'id_ros'    => $no_ros,
                    'no_ros'    => $no_ros,
                    'nm_supplier' => '',
                    '_virtual'  => true,
                ]];
            }
        }

        if (empty($packs)) {
            die("No pack data found for this ROS.");
        }

        // Untuk setiap pack, ambil coils dan hitung total
        $results = [];
        foreach ($packs as $pack) {
            $is_virtual = isset($pack['_virtual']) && $pack['_virtual'];

            if ($is_virtual) {
                // Virtual pack: ambil semua coils
                $coils = $this->db->query("
                    SELECT c.no_coil, c.kode_internal, c.berat_bersih, c.berat_kotor, c.is_baby_coil, c.qty_roll,
                           c.id_gudang_ke, c.kd_gudang_ke,
                           m.nm_alias, m.nm_erp, m.nm_barang, m.id_barang,
                           w.nm_gudang AS nm_gudang_tujuan,
                           i4.thickness
                    FROM tr_ros_material_coil c
                    JOIN tr_ros_material m ON m.id = c.id_ros_material
                    LEFT JOIN warehouse w ON w.id = c.id_gudang_ke
                    LEFT JOIN new_inventory_4 i4 ON i4.code_lv4 = m.id_barang
                    WHERE m.id_ros = ?
                    ORDER BY m.nm_alias ASC, c.no_coil ASC
                ", [$no_ros])->result_array();
            } else {
                $coils = $this->db->query("
                    SELECT c.no_coil, c.kode_internal, c.berat_bersih, c.berat_kotor, c.is_baby_coil, c.qty_roll,
                           c.id_gudang_ke, c.kd_gudang_ke,
                           m.nm_alias, m.nm_erp, m.nm_barang, m.id_barang,
                           w.nm_gudang AS nm_gudang_tujuan,
                           i4.thickness
                    FROM tr_ros_material_coil c
                    JOIN tr_ros_material m ON m.id = c.id_ros_material
                    LEFT JOIN warehouse w ON w.id = c.id_gudang_ke
                    LEFT JOIN new_inventory_4 i4 ON i4.code_lv4 = m.id_barang
                    WHERE c.id_ros_pack = ?
                    ORDER BY m.nm_alias ASC, c.no_coil ASC
                ", [$pack['id']])->result_array();
            }

            // Hitung total (skip mother with baby)
            $total_nw = 0;
            $total_gw = 0;
            $materials = [];
            $internal_codes = [];
            $thicknesses = [];
            $mat_thickness_collected = []; // track material yang sudah diambil thickness-nya
            foreach ($coils as $c) {
                $is_mother_with_baby = ((int) $c['is_baby_coil'] === 0 && (int) $c['qty_roll'] > 1);
                if (!$is_mother_with_baby) {
                    $total_nw += (float) $c['berat_bersih'];
                    $total_gw += (float) $c['berat_kotor'];
                    // Finalize Incoming hanya memasukkan coil fisik berbobot positif ke stok.
                    $internal_code = trim((string) $c['kode_internal']);
                    if ((float) $c['berat_bersih'] > 0 && $internal_code !== '') {
                        $internal_codes[] = $internal_code;
                    }
                }
                $mat_name = $c['nm_alias'] ?: $c['nm_erp'];
                if ($mat_name && !in_array($mat_name, $materials ?? [])) {
                    $materials[] = $mat_name;
                }
                // Collect thickness per material (1 thickness per material, bukan unique)
                $mat_id = $c['id_barang'] ?? '';
                if (!empty($c['thickness']) && $mat_id && !isset($mat_thickness_collected[$mat_id])) {
                    $thicknesses[] = $c['thickness'];
                    $mat_thickness_collected[$mat_id] = true;
                }
            }

            // Gudang dari coil pertama
            $gudang_name = '';
            $kd_gudang = '';
            $id_gudang = null;
            foreach ($coils as $c) {
                if (!empty($c['id_gudang_ke'])) {
                    $gudang_name = $c['nm_gudang_tujuan'] ?: '';
                    $kd_gudang = $c['kd_gudang_ke'] ?: '';
                    $id_gudang = $c['id_gudang_ke'];
                    break;
                }
            }

            $internal_codes = array_values(array_unique($internal_codes));
            sort($internal_codes, SORT_STRING);
            $results[] = [
                'pack_code'        => $pack['pack_code'],
                'kode_internal'    => $internal_codes,
                'pack_no'          => $pack['pack_no'],
                'no_ros'           => $pack['no_ros'],
                'materials'        => $materials,
                'thicknesses'      => $thicknesses,
                'total_nw'         => $total_nw,
                'total_gw'         => $total_gw,
                'nm_gudang_tujuan' => $gudang_name,
                'kd_gudang_ke'     => $kd_gudang,
                'id_gudang_ke'     => $id_gudang,
            ];
        }

        $data = ['results' => $results];
        $this->load->view('print_qr_label', $data);
    }

    // AJAX helpers (tidak berubah)
    public function get_po_by_supplier()
    {
        $id_supplier = $this->input->post('id_supplier');
        $data = $this->db->query("
            SELECT no_po, no_surat, uang_muka, uang_muka_idr
            FROM tr_purchase_order
            WHERE id_suplier = ? AND status = '2'
            ORDER BY no_po DESC
        ", [$id_supplier])->result();
        echo json_encode($data);
    }

    public function get_ros_by_po_select()
    {
        $no_po = $this->input->post('no_po');
        $data = $this->db->query("
            SELECT DISTINCT a.id AS no_ros
            FROM tr_ros_header a
            JOIN tr_ros_material b ON b.id_ros = a.id
            JOIN dt_trans_po c     ON c.id = b.id_po_detail
            WHERE c.no_po = ?
              AND a.status = '0'
              AND (a.status_incoming = 'open' OR a.status_incoming IS NULL)
            ORDER BY a.id ASC
        ", [$no_po])->result();
        echo json_encode($data);
    }

    public function get_ros_detail_to_table()
    {
        $no_ros = $this->input->post('no_ros');

        // Query semua coil dengan info pack
        $query = "
            SELECT c.id AS id_ros_coil_detail, c.no_coil,
                c.berat_kotor AS ros_kotor, c.berat_bersih AS ros_bersih, c.panjang,
                c.id_gudang_ke, c.kd_gudang_ke, c.status_qc,
                c.is_baby_coil, c.qty_roll, c.id_ros_pack,
                b.id AS id_ros_material, b.nm_erp AS nm_material, b.nm_alias,
                b.id_barang AS id_material, b.unit_price_usd AS price_coil,
                b.total_value_rp AS price_coil_idr, b.bm_rp, b.forwarding_cost,
                d.qty AS qty_po, d.qty_in, d.id AS id_po_detail, b.id_ros AS no_ros,
                p.pack_no, p.pack_code
            FROM tr_ros_material b
            JOIN tr_ros_material_coil c ON b.id = c.id_ros_material
            LEFT JOIN dt_trans_po d     ON b.id_po_detail = d.id
            LEFT JOIN tr_ros_pack p     ON p.id = c.id_ros_pack
            WHERE b.id_ros = ?
            ORDER BY p.pack_no ASC, b.id_barang ASC, c.no_coil ASC
        ";
        $rows = $this->db->query($query, [$no_ros])->result_array();

        // Group by pack
        $packs = [];
        foreach ($rows as $row) {
            $pack_id = $row['id_ros_pack'] ?: 0;

            if (!isset($packs[$pack_id])) {
                $packs[$pack_id] = [
                    'id_ros_pack' => $row['id_ros_pack'],
                    'pack_no'     => $row['pack_no'],
                    'pack_code'   => $row['pack_code'],
                    'total_nw'    => 0,
                    'total_gw'    => 0,
                    'coil_count'  => 0,
                    'materials'   => [],
                    'coils'       => [],
                    // Gudang dari coil pertama (semua coil dalam pack seharusnya sama)
                    'id_gudang_ke' => $row['id_gudang_ke'],
                    'kd_gudang_ke' => $row['kd_gudang_ke'],
                ];
            }

            // Skip mother coil dari hitungan (hanya tampilkan baby/normal)
            $is_mother_with_baby = ((int) $row['is_baby_coil'] === 0 && (int) $row['qty_roll'] > 1);
            if (!$is_mother_with_baby) {
                $packs[$pack_id]['total_nw'] += (float) $row['ros_bersih'];
                $packs[$pack_id]['total_gw'] += (float) $row['ros_kotor'];
                $packs[$pack_id]['coil_count']++;
            }

            // Collect material names (unique)
            $mat_key = $row['id_material'];
            if (!isset($packs[$pack_id]['materials'][$mat_key])) {
                $packs[$pack_id]['materials'][$mat_key] = [
                    'nm_alias'    => $row['nm_alias'],
                    'nm_material' => $row['nm_material'],
                    'id_material' => $row['id_material'],
                    'qty_po'      => $row['qty_po'],
                    'qty_in'      => $row['qty_in'],
                    'id_po_detail' => $row['id_po_detail'],
                ];
            }

            // Collect all coils for this pack (for hidden inputs)
            $packs[$pack_id]['coils'][] = $row;
        }

        // Convert to indexed array
        $result = array_values($packs ?? []);

        echo json_encode($result);
    }

    // POST GL INTERFACE (step 2 - posting ke accounting)
    public function repost_gl_interface()
    {
        $this->auth->restrict('Gl_interface.Manage');
        $nomor = $this->input->post('nomor_jv');
        if (!is_string($nomor) || $nomor === '') {
            $result = ['status' => 0, 'pesan' => 'Journal number is required.'];
        } else {
            $matches = $this->db->select('id')->limit(2)
                ->get_where('gl_interface', ['nomor' => $nomor, 'jenis_transaksi' => 'incoming'])->result_array();
            if (count($matches) === 1) {
                $this->load->model('gl_interface/Gl_interface_posting_model', 'gl_posting');
                $result = $this->gl_posting->post($matches[0]['id']);
            } else {
                $result = ['status' => 0, 'pesan' => 'The incoming journal number could not be resolved.'];
            }
        }
        return $this->output->set_content_type('application/json')->set_output(json_encode($result));
    }

    private function _upload_incoming_files($input_name)
    {
        if (empty($_FILES[$input_name]['name'][0])) return '';

        $config = [
            'upload_path'   => './uploads/incoming_material',
            'allowed_types' => 'gif|jpg|jpeg|png|pdf|zip|rar',
            'max_size'      => 102400,
            'encrypt_name'  => TRUE,
            'remove_spaces' => TRUE,
        ];

        if (!is_dir($config['upload_path'])) mkdir($config['upload_path'], 0777, TRUE);

        $this->load->library('upload', $config);

        $uploaded_paths = [];
        $files = $_FILES[$input_name];

        foreach ($files['name'] as $key => $image) {
            $_FILES['temp_upload'] = [
                'name'     => $files['name'][$key],
                'type'     => $files['type'][$key],
                'tmp_name' => $files['tmp_name'][$key],
                'error'    => $files['error'][$key],
                'size'     => $files['size'][$key],
            ];
            $this->upload->initialize($config);
            if ($this->upload->do_upload('temp_upload')) {
                $d = $this->upload->data();
                $uploaded_paths[] = 'uploads/incoming_material/' . $d['file_name'];
            }
        }

        return !empty($uploaded_paths) ? implode('|', $uploaded_paths ?? []) : '';
    }

    public function data_side_close()
    {
        $requestData = $_REQUEST;
        $search      = $requestData['search']['value'] ?? '';
        $start       = (int) ($requestData['start'] ?? 0);
        $length      = (int) ($requestData['length'] ?? 10);
        $order_col   = $requestData['order'][0]['column'] ?? 1;
        $order_dir   = $requestData['order'][0]['dir']    ?? 'desc';

        $col_map = [
            1 => 'r.id',
            2 => 'r.no_po',
            3 => 's.nama',
            4 => 'inc.created_at',
            5 => 'inc.kode_trans',
        ];
        $order_by = $col_map[$order_col] ?? 'inc.created_at';

        $where_search = '';
        if (!empty($search)) {
            $s = $this->db->escape_like_str($search);
            $where_search = " AND (r.id LIKE '%{$s}%' OR r.no_po LIKE '%{$s}%' OR s.nama LIKE '%{$s}%' OR inc.kode_trans LIKE '%{$s}%'
                OR EXISTS (
                    SELECT 1 FROM tr_purchase_order p
                    WHERE FIND_IN_SET(p.no_po, REPLACE(r.no_po, ' ', ''))
                      AND p.no_surat LIKE '%{$s}%'
                ))";
        }

        $base_sql = " FROM tr_ros_header r
              LEFT JOIN new_supplier s       ON s.kode_supplier  = r.id_supplier
              LEFT JOIN tr_incoming_header inc ON inc.no_ros     = r.id
              WHERE r.status = '1' AND r.status_incoming = 'closed'
              {$where_search}";

        $total_q   = $this->db->query("SELECT COUNT(*) as cnt {$base_sql}")->row();
        $totalData = $total_q ? (int) $total_q->cnt : 0;

        $sql = "
    SELECT
        r.*,
        s.nama              AS nm_supplier,
        inc.kode_trans      AS kode_incoming,
        inc.created_at      AS tgl_finalize,      -- ← sesuaikan nama kolom
        GROUP_CONCAT(DISTINCT p.no_surat ORDER BY p.no_surat SEPARATOR ', ') AS no_surat_list
    FROM tr_ros_header r
    LEFT JOIN new_supplier s         ON s.kode_supplier  = r.id_supplier
    LEFT JOIN tr_incoming_header inc ON inc.no_ros       = r.id     -- ← ganti tabel
    LEFT JOIN tr_purchase_order p    ON FIND_IN_SET(p.no_po, REPLACE(r.no_po, ' ', ''))
    WHERE r.status = '1' AND r.status_incoming = 'closed'
    {$where_search}
    GROUP BY r.id
    ORDER BY {$order_by} {$order_dir}
    LIMIT {$start}, {$length}
    ";

        $rows = $this->db->query($sql)->result_array();
        $data = [];
        $no   = $start + 1;

        foreach ($rows as $row) {
            $no_po_display = !empty($row['no_surat_list']) ? $row['no_surat_list'] : $row['no_po'];

            $sts_badge = '<span class="badge rounded-pill bg-success">Closed</span>';

            $btn_view = '';
            if (!empty($row['kode_incoming'])) {
                $btn_view = '<a href="' . base_url('incoming/view/' . $row['kode_incoming']) . '"
                        class="btn btn-sm btn-primary" title="View Detail">
                        <i class="fa fa-eye"></i> Detail
                     </a>';
            }

            $data[] = [
                "<div class='text-center'>{$no}</div>",
                $row['id'],
                $no_po_display,
                $row['nm_supplier'],
                "<div class='text-center'>" . ($row['tgl_finalize'] ? date('d/m/Y H:i', strtotime((string) $row['tgl_finalize'])) : '-') . "</div>",
                "<div class='text-center'>" . ($row['kode_incoming'] ?? '-') . "</div>",
                "<div class='text-center'>{$sts_badge}</div>",
                "<div class='text-center'>{$btn_view}</div>",
            ];
            $no++;
        }

        echo json_encode([
            'draw'            => intval($requestData['draw'] ?? 1),
            'recordsTotal'    => $totalData,
            'recordsFiltered' => $totalData,
            'data'            => $data,
        ]);
    }

    public function print_pl_by_gudang($no_ros)
    {
        $this->auth->restrict($this->viewPermission);

        // ── 1. Header ROS ────────────────────────────────────────────────────
        $header_ros = $this->db->query("
        SELECT a.*,
               b.nama AS nm_supplier
        FROM tr_ros_header a
        LEFT JOIN new_supplier b ON a.id_supplier = b.kode_supplier
        WHERE a.id = ?
        LIMIT 1
    ", [$no_ros])->row_array();

        if (empty($header_ros)) {
            show_404();
        }

        $detail_coils = $this->db->query("
        SELECT
            c.id                AS id_coil,
            c.no_coil,
            c.berat_kotor,
            c.berat_bersih,
            c.panjang           AS length,
            c.kode_internal,
            c.status_qc,
            c.id_gudang_ke,
            c.kd_gudang_ke,
            c.is_baby_coil,
            c.qty_roll,
            c.id_ros_pack,
            w.nm_gudang,
            b.nm_erp            AS nm_material,
            b.id_barang         AS id_material,
            b.nm_alias          AS trade_name,
            p.pack_code,
            p.pack_no,
            IFNULL(ms.code, 'Kg') AS unit_satuan
        FROM tr_ros_material_coil c
        JOIN tr_ros_material b      ON c.id_ros_material = b.id
        JOIN tr_ros_header a        ON b.id_ros = a.id
        LEFT JOIN warehouse w       ON c.id_gudang_ke = w.id
        LEFT JOIN tr_ros_pack p     ON p.id = c.id_ros_pack
        LEFT JOIN dt_trans_po f     ON b.id_po_detail = f.id AND f.tipe IS NOT NULL
        LEFT JOIN ms_satuan ms      ON ms.id = (
            COALESCE(
                (SELECT id_unit FROM new_inventory_4 WHERE code_lv4 = b.id_barang LIMIT 1),
                (SELECT id_unit_gudang FROM accessories WHERE id = b.id_barang LIMIT 1)
            )
        )
        WHERE a.id = ?
          AND c.id_gudang_ke IS NOT NULL
        ORDER BY w.nm_gudang ASC, p.pack_no ASC, b.id_barang ASC, c.no_coil ASC
    ", [$no_ros])->result_array();

        $grouped_by_gudang = [];

        foreach ($detail_coils as $row) {
            $gid = $row['id_gudang_ke'] ?? 'unset';

            if (!isset($grouped_by_gudang[$gid])) {
                $grouped_by_gudang[$gid] = [
                    'id_gudang'  => $row['id_gudang_ke'],
                    'kd_gudang'  => $row['kd_gudang_ke'],
                    'nm_gudang'  => $row['nm_gudang'] ?? '-',
                    'packs'      => [],
                ];
            }

            // Group by pack within gudang
            $pack_id = $row['id_ros_pack'] ?: 0;
            if (!isset($grouped_by_gudang[$gid]['packs'][$pack_id])) {
                $grouped_by_gudang[$gid]['packs'][$pack_id] = [
                    'pack_code' => $row['pack_code'] ?: '-',
                    'pack_no'   => $row['pack_no'] ?: 0,
                    'items'     => [],
                ];
            }

            // Skip mother coil with baby from items
            $is_mother_with_baby = ((int) $row['is_baby_coil'] === 0 && (int) $row['qty_roll'] > 1);
            if (!$is_mother_with_baby) {
                $grouped_by_gudang[$gid]['packs'][$pack_id]['items'][] = $row;
            }
        }

        // ── 4. Kirim ke view ──────────────────────────────────────────────────
        $data = [
            'header_ros'        => $header_ros,
            'grouped_by_gudang' => $grouped_by_gudang,
            'no_ros'            => $no_ros,
        ];

        $this->load->view('incoming/print_pl_by_gudang', $data);
    }

    // AJAX — ambil data preview coil untuk modal finalize
    public function get_draft_preview()
    {
        $no_ros = $this->input->post('no_ros');

        if (empty($no_ros)) {
            echo json_encode(['status' => 0, 'pesan' => 'ROS No cannot be empty!']);
            return;
        }

        $header = $this->db->query("
            SELECT h.id, h.no_po, h.no_surat, h.incoming_date, s.nama AS nm_supplier
            FROM tr_ros_header h
            LEFT JOIN new_supplier s ON s.kode_supplier = h.id_supplier
            WHERE h.id = ? LIMIT 1
        ", [$no_ros])->row_array();

        if (empty($header)) {
            echo json_encode(['status' => 0, 'pesan' => 'ROS data not found!']);
            return;
        }

        $coils = $this->db->query("
            SELECT c.no_coil, c.berat_kotor, c.berat_bersih, c.panjang,
                c.status_qc, c.kd_gudang_ke,
                m.nm_erp AS nm_material, m.id_barang AS id_material,
                d.qty AS qty_po
            FROM tr_ros_material_coil c
            JOIN tr_ros_material m  ON m.id = c.id_ros_material
            LEFT JOIN dt_trans_po d ON d.id = m.id_po_detail
            WHERE m.id_ros = ?
            ORDER BY m.id_barang, c.no_coil ASC
        ", [$no_ros])->result_array();

        echo json_encode([
            'status' => 1,
            'header' => $header,
            'coils'  => $coils,
        ]);
    }
}
