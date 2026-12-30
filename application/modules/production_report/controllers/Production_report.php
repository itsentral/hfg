<?php
defined('BASEPATH') || exit('No direct script access allowed');

class Production_report extends Admin_Controller
{
    protected $viewPermission   = 'Production_report.View';
    protected $addPermission    = 'Production_report.Add';
    protected $managePermission = 'Production_report.Manage';
    protected $deletePermission = 'Production_report.Delete';

    // Mapping template jurnal (ms_jurnal_mapping) untuk posting Laporan Produksi ke gl_interface
    const JURNAL_MAPPING_MENU   = 'production_report';
    const JURNAL_MAPPING_ACTION = 'save_production_report';

    public function __construct()
    {
        parent::__construct();
        $this->load->model([
            'production_report/Production_report_model' => 'pr_model'
        ]);
        $this->template->title('Production Report');
        $this->template->page_icon('fa fa-industry');
    }

    public function index()
    {
        $this->auth->restrict($this->viewPermission);
        $this->template->render('index');
    }

    public function ajax_spk_list()
    {
        $search = $this->input->get('q', true);
        $data = $this->pr_model->get_spk_list($search);

        $total_spk = count($data ?? []);
        $done_count = 0;
        $waiting_count = 0;
        $total_target_qty = 0;

        foreach ($data as &$row) {
            $total_target_qty += (float) $row['total_target_qty'];
            if (!empty($row['report_id']) && $row['report_status_draft'] == 0) {
                $row['report_status'] = 'Done';
                $done_count++;
            } elseif (!empty($row['report_id']) && $row['report_status_draft'] == 1) {
                $pending_hold = $this->pr_model->has_pending_hold_claim($row['report_id']);
                if ($pending_hold) {
                    $row['report_status'] = 'On Hold';
                    $row['hold_claim_no'] = $pending_hold;
                } else {
                    $row['report_status'] = 'Draft';
                }
                $waiting_count++;
            } else {
                $row['report_status'] = 'None Yet';
                $waiting_count++;
            }
        }

        echo json_encode([
            'status' => 1,
            'data' => $data,
            'stats' => [
                'total_spk' => $total_spk,
                'waiting_count' => $waiting_count,
                'done_count' => $done_count,
                'total_target_qty' => $total_target_qty
            ]
        ]);
        exit;
    }

    public function create($spk_no = null)
    {
        $this->auth->restrict($this->addPermission);
        $spk_no = $this->input->get('spk_no') ?? rawurldecode((string) $spk_no);

        if ($spk_no === '') {
            $this->session->set_flashdata('alert_data', [
                'type' => 'danger',
                'message' => 'SPK number not found.'
            ]);
            redirect('production_report');
            return;
        }

        $id_spk = (int) $this->input->get('id');
        $spk_header = $this->pr_model->get_spk_header($spk_no, false, $id_spk ?: null);
        if (!$spk_header) {
            $this->session->set_flashdata('alert_data', [
                'type' => 'danger',
                'message' => 'Data SPK ' . htmlspecialchars((string) $spk_no) . ' is invalid or not found.'
            ]);
            redirect('production_report');
            return;
        }

        if ($spk_header['status'] !== 'Released') {
            $this->session->set_flashdata('alert_data', [
                'type' => 'warning',
                'message' => 'SPK ' . htmlspecialchars((string) $spk_no) . ' still has status "' . htmlspecialchars((string) $spk_header['status']) . '". Release the SPK in the SPK Material module first.'
            ]);
            redirect('production_report');
            return;
        }

        $spk_products = $this->pr_model->get_spk_products($spk_no, (int) $spk_header['id']);
        $machines = $this->pr_model->get_machines();
        $helpers = $this->pr_model->get_employees('Helper');
        $setters = $this->pr_model->get_employees('Setter');
        $all_products = $this->pr_model->get_all_products();

        $draft_data = $this->pr_model->get_draft_by_spk($spk_no, (int) $spk_header['id']);
        $costing_check = $this->pr_model->check_costing_availability_for_spk($spk_no, (int) $spk_header['id']);

        $data = [
            'spk' => $spk_header,
            'spk_products' => $spk_products,
            'machines' => $machines,
            'helpers' => $helpers,
            'setters' => $setters,
            'all_products' => $all_products,
            'draft' => $draft_data,
            'costing_check' => $costing_check,
        ];

        $this->template->set($data);
        $this->template->render('form');
    }

    public function ajax_get_coils()
    {
        $source = $this->input->get('source', true);
        if (!in_array($source, ['unpack', 'wip', 'hold'])) {
            echo json_encode(['status' => 0, 'data' => [], 'message' => 'Invalid source']);
            exit;
        }

        try {
            $coils = $this->pr_model->get_coils_by_source($source);
        } catch (RuntimeException $e) {
            echo json_encode(['status' => 0, 'data' => [], 'message' => $e->getMessage()]);
            exit;
        }

        echo json_encode(['status' => 1, 'data' => $coils]);
        exit;
    }

    public function ajax_get_coil_claim_info()
    {
        $coil_id   = $this->input->get('coil_id', true);
        $coil_code = $this->input->get('coil_code', true);

        try {
            $info = $this->pr_model->get_coil_claim_info($coil_id, $coil_code);
        } catch (RuntimeException $e) {
            echo json_encode(['status' => 0, 'data' => null, 'message' => $e->getMessage()]);
            return;
        }
        if ($info) {
            echo json_encode(['status' => 1, 'data' => $info]);
        } else {
            echo json_encode(['status' => 0, 'data' => null, 'message' => 'Coil data not found']);
        }
        exit;
    }

    public function upload_claim_bukti()
    {
        $upload_path = './uploads/claim_material/';
        if (!is_dir($upload_path)) {
            mkdir($upload_path, 0777, true);
        }

        $config['upload_path']   = $upload_path;
        $config['allowed_types'] = 'gif|jpg|jpeg|png|pdf|mp4|webm|m4v';
        $config['max_size']      = 5120; // 5 MB per berkas (instruksi user 2026-11-10)
        $config['encrypt_name']  = true;

        $this->load->library('upload', $config);

        if (!$this->upload->do_upload('file')) {
            echo json_encode([
                'status'  => 0,
                'message' => $this->upload->display_errors('', '')
            ]);
            exit;
        }

        $data = $this->upload->data();
        echo json_encode([
            'status'             => 1,
            'file_original_name' => $data['orig_name'],
            'file_hash_name'     => $data['file_name'],
            'file_size'          => $data['file_size'] * 1024,
            'file_type'          => $data['file_type'],
            'url'                => base_url('uploads/claim_material/' . $data['file_name'])
        ]);
        exit;
    }

    public function save()
    {
        $this->auth->restrict($this->addPermission);

        $json = file_get_contents('php://input');
        $payload = json_decode((string) $json, true);

        if (empty($payload)) {
            $payload = $this->input->post();
        }

        if (trim((string) ($payload['spk_no'] ?? '')) === '') {
            echo json_encode(['status' => 0, 'message' => 'SPK Number is required!']);
            exit;
        }

        $id_spk = (int) ($payload['id_spk'] ?? 0);
        $spk_header = $id_spk ? $this->pr_model->get_spk_header($payload['spk_no'], false, $id_spk) : null;
        if (!$spk_header) {
            echo json_encode(['status' => 0, 'message' => 'Invalid SPK']);
            exit;
        }

        if ($spk_header['status'] !== 'Released') {
            echo json_encode([
                'status'  => 0,
                'message' => 'SPK ' . $payload['spk_no'] . ' has status "' . $spk_header['status'] . '". The SPK must be Released in the SPK Material module before creating/saving a Production Report.'
            ]);
            exit;
        }

        $id_tr_spk_detail = (int) ($payload['id_tr_spk_detail'] ?? 0);
        if (!$id_tr_spk_detail || !$this->db->get_where('tr_spk_material_detail', ['id' => $id_tr_spk_detail, 'id_spk' => $id_spk])->row_array()) {
            echo json_encode(['status' => 0, 'message' => 'Invalid SPK product reference. Reopen the report.']);
            return;
        }

        $header_data = [
            'id_tr_spk_detail'                  => $id_tr_spk_detail,
            'no_spk'                            => trim((string) $payload['spk_no']),
            'tgl_produksi'                      => !empty($payload['tgl_produksi']) ? $payload['tgl_produksi'] : date('Y-m-d'),
            'id_asset_machine'                  => !empty($payload['id_asset_machine']) ? $payload['id_asset_machine'] : 0,
            'employee_helper'                   => !empty($payload['employee_helper']) ? (is_array($payload['employee_helper']) ? implode(', ', array_filter(array_map('trim', $payload['employee_helper'] ?? []))) : $payload['employee_helper']) : null,
            'employee_setter'                   => !empty($payload['employee_setter']) ? $payload['employee_setter'] : null,
            'start_time'                        => !empty($payload['start_time']) ? $payload['start_time'] : null,
            'finished_time'                     => !empty($payload['finished_time']) ? $payload['finished_time'] : null,
            'summary_finish_good'               => !empty($payload['summary_finish_good']) ? (float)$payload['summary_finish_good'] : 0,
            'summary_kw2'                       => !empty($payload['summary_kw_2']) ? (float)$payload['summary_kw_2'] : 0,
            'summary_scrap_total'               => !empty($payload['summary_scrap']) ? (float)$payload['summary_scrap'] : 0,
            'summary_sisa_coil'                 => !empty($payload['summary_sisa_coil']) ? (float)$payload['summary_sisa_coil'] : 0,
            'summary_hold_coil'                 => !empty($payload['summary_hold_coil']) ? (float)$payload['summary_hold_coil'] : 0,
            'summary_nett_weight_produksi'      => !empty($payload['summary_net_produksi']) ? (float)$payload['summary_net_produksi'] : 0,
            'summary_nett_weight_packing_list'  => !empty($payload['summary_net_packing_list']) ? (float)$payload['summary_net_packing_list'] : 0,
            'summary_selisih'                   => !empty($payload['selisih_kg']) ? (float)$payload['selisih_kg'] : 0,
            'summary_selisih_percentage'        => !empty($payload['selisih_persen']) ? (float)$payload['selisih_persen'] : 0,
            'status_draft'                      => isset($payload['status_draft']) ? (int)$payload['status_draft'] : 0,
            'override_confirm_json'             => !empty($payload['confirmations']) ? json_encode($payload['confirmations']) : null,
            'created_at'                        => date('Y-m-d H:i:s'),
        ];

        $materials = [];
        if (!empty($payload['materials']) && is_array($payload['materials'])) {
            foreach ($payload['materials'] as $m) {
                if (empty($m['id_warehouse_stock_coil']) && empty($m['no_coil'])) continue;
                $materials[] = [
                    'source_warehouse'          => !empty($m['source_warehouse']) ? $m['source_warehouse'] : 'unpack',
                    'id_unpack_baby_coil'       => !empty($m['id_warehouse_stock_coil']) ? (int)$m['id_warehouse_stock_coil'] : null,
                    'coil_code'                 => !empty($m['no_coil']) ? $m['no_coil'] : '',
                    'material_name'             => !empty($m['material_name']) ? $m['material_name'] : '',
                    'nett_weight_packing'       => !empty($m['net_weight_packing_list']) ? (float)$m['net_weight_packing_list'] : 0,
                    'gross_weight'              => !empty($m['gross_weight_packing_list']) ? (float)$m['gross_weight_packing_list'] : 0,
                    'total_meter'               => !empty($m['total_meter']) ? (float)$m['total_meter'] : 0,
                    'berat_kulit'               => !empty($m['berat_kulit']) ? (float)$m['berat_kulit'] : 0,
                    'berat_clamp'               => !empty($m['berat_clamp']) ? (float)$m['berat_clamp'] : 0,
                ];
            }
        }

        $items = [];
        if (!empty($payload['items']) && is_array($payload['items'])) {
            foreach ($payload['items'] as $it) {
                if (empty($it['qty']) && empty($it['berat_total'])) continue;
                $items[] = [
                    'category_type'         => !empty($it['kategori']) ? $it['kategori'] : 'kw_1',
                    'product_lvl_4_id'      => !empty($it['id_product_lvl_4']) ? (int)$it['id_product_lvl_4'] : 0,
                    'no_uniq_id'            => !empty($it['no_uniq_id']) ? $it['no_uniq_id'] : null,
                    'nama_product_custom'   => !empty($it['nama_produk']) ? $it['nama_produk'] : null,
                    'source_material_coil'  => !empty($it['kode_baby_coil']) ? $it['kode_baby_coil'] : null,
                    'qty'                   => !empty($it['qty']) ? (int)$it['qty'] : 0,
                    'berat_total'           => !empty($it['berat_total']) ? (float)$it['berat_total'] : 0,
                    'berat_per_pcs'         => !empty($it['berat_per_pcs']) ? (float)$it['berat_per_pcs'] : 0,
                    'berat_standard'            => !empty($it['berat_standard_pcs']) ? (float)$it['berat_standard_pcs'] : 0,
                    'percentage_selisih'        => !empty($it['selisih_persen']) ? (float)$it['selisih_persen'] : 0,
                    'size_meter'                => !empty($it['size_meter']) ? (float)$it['size_meter'] : 0,
                    'panjang_meter'             => !empty($it['panjang_meter']) ? (float)$it['panjang_meter'] : 0,
                    'berat_per_meter_aktual'    => !empty($it['berat_per_meter_aktual']) ? (float)$it['berat_per_meter_aktual'] : 0,
                    'berat_per_meter_standard'  => !empty($it['berat_per_meter_standard']) ? (float)$it['berat_per_meter_standard'] : 0,
                    'percentage_selisih_meter'  => !empty($it['percentage_selisih_meter']) ? (float)$it['percentage_selisih_meter'] : 0,
                    'keterangan'                => !empty($it['keterangan']) ? $it['keterangan'] : null,
                ];
            }
        }

        $scraps = [];
        if (!empty($payload['scraps']) && is_array($payload['scraps'])) {
            foreach ($payload['scraps'] as $sc) {
                if (empty($sc['berat']) && empty($sc['jenis_scrap'])) continue;
                $scraps[] = [
                    'scrap_type'        => $sc['jenis_scrap'],
                    'target_coil_code'  => !empty($sc['kode_baby_coil']) ? $sc['kode_baby_coil'] : null,
                    'berat_total'       => !empty($sc['berat']) ? (float)$sc['berat'] : 0,
                    'keterangan'        => !empty($sc['keterangan']) ? $sc['keterangan'] : null,
                ];
            }
        }

        $claims = [];
        if (!empty($payload['claims']) && is_array($payload['claims'])) {
            foreach ($payload['claims'] as $cl) {
                // Validasi FR-94: Problem, Alasan Produksi, dan minimal 1 Bukti berkas wajib ada
                if (empty(trim($cl['problem'] ?? '')) || empty(trim($cl['alasan_produksi'] ?? ''))) {
                    echo json_encode([
                        'status'  => 0,
                        'message' => 'Problem and Production Reason are required for every Material Claim row (FR-94)!'
                    ]);
                    exit;
                }
                if (empty($cl['bukti']) || !is_array($cl['bukti']) || count($cl['bukti'] ?? []) < 1) {
                    echo json_encode([
                        'status'  => 0,
                        'message' => 'At least 1 supporting document (photo/video/QC) must be uploaded per claim row (FR-94)!'
                    ]);
                    exit;
                }
                $claims[] = $cl;
            }
        }

        $existing_report_id = !empty($payload['report_id']) ? (int)$payload['report_id'] : null;
        $is_submit          = isset($payload['status_draft']) && (int)$payload['status_draft'] === 0;

        // Pengecekan Submit Lock (FR-18, FR-98)
        if ($is_submit) {
            // 1. Jika pada input saat ini terdapat baris claim Hold Coil, tolak submit
            foreach ($claims as $cl) {
                if (!empty($cl['asal']) && $cl['asal'] === 'Hold Coil') {
                    echo json_encode([
                        'status'  => 0,
                        'message' => 'Submit rejected: The report contains Hold Coil material that must wait for a Purchasing decision (FR-18, FR-98). Please save it as a Draft first.'
                    ]);
                    exit;
                }
            }

            // 2. Jika mengedit draft yang sudah ada, cek apakah ada claim Hold Coil yang belum diputuskan
            if ($existing_report_id) {
                $pending_claim_no = $this->pr_model->has_pending_hold_claim($existing_report_id);
                if ($pending_claim_no) {
                    echo json_encode([
                        'status'  => 0,
                        'message' => 'Submit rejected: There is a Hold Coil claim (' . $pending_claim_no . ') that Purchasing has not decided yet (FR-18, FR-98). Please wait for the decision before submitting the report.'
                    ]);
                    exit;
                }
            }
        }

        // Varian BOM tiap item mengikuti material coil aktual (FR-48, FR-74)
        $costing_check = $this->pr_model->check_costing_availability_for_items($items, $materials, $id_tr_spk_detail);

        // Validasi template jurnal (JV016 via ms_jurnal_mapping) wajib siap sebelum submit final
        if ($is_submit) {
            $jurnal_check = $this->_validate_jurnal_template();
            if ($jurnal_check !== true) {
                echo json_encode(['status' => 0, 'message' => $jurnal_check]);
                exit;
            }

            // Validasi ketersediaan Product Costing (FR-48, FR-74) sebelum submit final
            if (!$costing_check['is_all_available']) {
                echo json_encode([
                    'status'           => 0,
                    'costing_missing'  => true,
                    'missing_products' => $costing_check['missing_products'],
                    'costing_only'     => !array_filter($costing_check['missing_products'], function ($p) {
                        return $p['reason'] !== 'costing_missing';
                    }),
                    'details'          => $costing_check['messages'],
                    'message'          => 'The Production Report cannot be submitted to Accounting yet. Fix the items below or Save as Draft.',
                ]);
                exit;
            }
        }
        // Ambil snapshot data lama untuk audit log (standar AGENTS.md)
        $old_report = null;
        if ($existing_report_id) {
            $old_report = $this->db->get_where('production_reports', ['id' => $existing_report_id])->row_array();
        }

        $user_id   = $this->auth ? $this->auth->user_id() : 1;
        $journal_audit = [];
        $journal_writer = function ($saved, $old) use (&$journal_audit, $payload) {
            if ((int)$saved['status_draft'] === 0 || ($old && (int)$old['status_draft'] === 0)) {
                $journal_audit = $this->_sync_jurnal_production_report($saved, $payload['spk_no']);
            }
        };
        $report_id = $this->pr_model->save_production_report($header_data, $materials, $items, $scraps, $claims, $existing_report_id, $user_id, $journal_writer, $id_spk);

        if ($report_id) {
            // Audit Log write_log (AGENTS.md)
            $new_report = $this->db->get_where('production_reports', ['id' => $report_id])->row_array();
            if ($existing_report_id && !empty($old_report)) {
                write_log('Production Report', 'Edit', 'Update Production Report ID: ' . $report_id . ' (SPK: ' . $payload['spk_no'] . ')', [
                    'old' => $old_report,
                    'new' => $new_report,
                    'detail_changes' => array_merge($this->pr_model->get_stock_out_changes(), $journal_audit),
                ], null, 1);
            } else {
                write_log('Production Report', 'Create', 'Create Production Report ID: ' . $report_id . ' (SPK: ' . $payload['spk_no'] . ')', [
                    'old' => [],
                    'new' => $new_report,
                    'detail_changes' => array_merge($this->pr_model->get_stock_out_changes(), $journal_audit),
                ], null, 1);
            }

            // Jurnal pending sudah disinkronkan di transaksi yang sama dengan laporan dan stok.
            echo json_encode([
                'status'    => 1,
                'message'   => 'Production report saved successfully!',
                'warnings'  => $costing_check['warnings'],
                'report_id' => $report_id
            ]);
        } else {
            $stock_error = $this->pr_model->get_stock_out_error();
            if ($stock_error) {
                write_log('Production Report', 'Submit', 'Penyimpanan laporan ditolak: ' . $stock_error, [
                    'report_id' => $existing_report_id,
                    'spk_no' => $payload['spk_no'],
                ], null, 0);
            }
            echo json_encode([
                'status'  => 0,
                'message' => $stock_error ?: 'Failed to save the production report. Please check your data again.'
            ]);
        }
        exit;
    }

    /**
     * Pastikan mapping jurnal Laporan Produksi ada di ms_jurnal_mapping dan template
     * (master_oto_jurnal_header / detail di DB accounting) sudah lengkap.
     *
     * @return true|string true bila siap, atau pesan error
     */
    private function _validate_jurnal_template()
    {
        $mapping = $this->db->get_where('ms_jurnal_mapping', [
            'menu'   => self::JURNAL_MAPPING_MENU,
            'action' => self::JURNAL_MAPPING_ACTION,
        ])->row();
        if (!$mapping || trim((string) $mapping->kode_master_jurnal) === '') {
            return 'The journal template for the Production Report has not been created. Please configure it in Master Jurnal Mapping (menu: '
                . self::JURNAL_MAPPING_MENU . ', action: ' . self::JURNAL_MAPPING_ACTION . ').';
        }
        $tpl_header = $this->db->get_where('acc_master_oto_jurnal_header', [
            'kode_master_jurnal' => $mapping->kode_master_jurnal,
        ])->row();
        $tpl_detail_count = $this->db
            ->where('kode_master_jurnal', $mapping->kode_master_jurnal)
            ->count_all_results('acc_master_oto_jurnal_detail');
        if (!$tpl_header || $tpl_detail_count === 0) {
            return "Template jurnal '" . $mapping->kode_master_jurnal . "' for the Production Report is incomplete (header/detail not configured). Please complete it in Master Jurnal.";
        }
        return true;
    }

    /**
     * Generate jurnal Laporan Produksi ke gl_interface dari template ms_jurnal_mapping.
     * Seluruh kolom production_reports dikirim sebagai parameter; template memilih field
     * nominal (cogm_*, hutang_*, total_*, dst) dan field_no_reff ('id') sendiri.
     *
     * @return int id gl_interface
     * @throws Exception
     */
    private function _sync_jurnal_production_report(array $report, $spk_no)
    {
        $mapping = $this->db->get_where('ms_jurnal_mapping', [
            'menu' => self::JURNAL_MAPPING_MENU, 'action' => self::JURNAL_MAPPING_ACTION,
        ])->row_array();
        if (!$mapping) throw new RuntimeException('Production journal mapping is not available yet.');
        $template = $this->db->get_where('acc_master_oto_jurnal_header', [
            'kode_master_jurnal' => $mapping['kode_master_jurnal'],
        ])->row_array();
        if (!$template) throw new RuntimeException('The production journal template is not available yet.');
        $old = $this->db->query(
            "SELECT * FROM gl_interface
             WHERE jenis_transaksi = ?
               AND JSON_UNQUOTE(JSON_EXTRACT(IF(JSON_VALID(memo),memo,'{}'),'$.no_request')) = ?
               AND JSON_UNQUOTE(JSON_EXTRACT(IF(JSON_VALID(memo),memo,'{}'),'$.no_reff')) = ?
             FOR UPDATE",
            [$template['jenis_transaksi'], (string)$report['id'], $spk_no]
        )->result_array();
        if (count($old) > 1) throw new RuntimeException('Duplicate report journal. Journal reconciliation is required.');
        $old_snapshot = [];
        foreach ($old as $header) {
            if ($header['status'] !== 'pending') {
                throw new RuntimeException('The report journal has already been posted. Corrections cannot overwrite a posted accounting journal.');
            }
            $detail = $this->db->get_where('gl_interface_detail', ['id_gl_interface' => $header['id']])->result_array();
            $old_snapshot[] = ['header' => $header, 'detail' => $detail];
            material_stock_write($this->db->where('id_gl_interface', $header['id'])->delete('gl_interface_detail'));
            material_stock_write($this->db->where('id', $header['id'])->delete('gl_interface'));
        }
        $new_snapshot = [];
        if ((int)$report['status_draft'] === 0) {
            try {
                $id = $this->_generate_jurnal_production_report($report, $spk_no);
            } catch (Exception $e) {
                throw new RuntimeException('Production journal posting failed: ' . $e->getMessage(), 0, $e);
            }
            if ($id <= 0) throw new RuntimeException('Production journal posting failed.');
            $new_snapshot = [
                'header' => $this->db->get_where('gl_interface', ['id' => $id])->row_array(),
                'detail' => $this->db->get_where('gl_interface_detail', ['id_gl_interface' => $id])->result_array(),
            ];
        }
        return ['Report journal ' . $report['id'] => ['old' => $old_snapshot, 'new' => $new_snapshot]];
    }

    private function _generate_jurnal_production_report(array $report, $spk_no)
    {
        $check = $this->_validate_jurnal_template();
        if ($check !== true) {
            throw new Exception($check);
        }
        $mapping = $this->db->get_where('ms_jurnal_mapping', [
            'menu'   => self::JURNAL_MAPPING_MENU,
            'action' => self::JURNAL_MAPPING_ACTION,
        ])->row();
        $data_source = array_merge($report ?? [], [
            'tanggal'               => date('Y-m-d'),
            'no_doc'                => $spk_no,
            'no_request'            => (string) $report['id'],
            'kode_trans'            => (string) $report['id'],
            'spk_no'                => $spk_no,
            'no_spk'                => $spk_no,
            // Khusus akun 7201-01-03 (B. SELISIH STOCK AUDIT) dengan posisi 'otomatis' di GL Interface:
            // Susut material (selisih_kg < 0 / selisih_weight_value < 0) adalah BEBAN sehingga harus DEBET (nominal >= 0).
            // Surplus material (selisih_kg > 0 / selisih_weight_value > 0) adalah PENDAPATAN sehingga harus KREDIT (nominal < 0).
            'selisih_weight_value'  => -1 * (float)($report['selisih_weight_value'] ?? 0),
            'journal_selisih_audit' => -1 * (float)($report['selisih_weight_value'] ?? 0),
            // Kerugian KW 2 (20%) menjadi biaya, jadi COGM yang dikredit = nilai Finish Good yang masuk persediaan (FR-24).
            // Kolom total_cogm di laporan tetap nilai penuh.
            'total_cogm'            => (float)($report['total_cogm'] ?? 0) - (float)($report['cogm_loss_kw2_pc'] ?? 0),
        ]);
        $this->load->model('gl_interface/Gl_interface_model');
        $id_gl = $this->Gl_interface_model->mapped_journal(self::JURNAL_MAPPING_MENU, self::JURNAL_MAPPING_ACTION, $data_source);
        if ($id_gl === false) {
            throw new Exception("Failed to generate journal from template '" . $mapping->kode_master_jurnal . "' untuk Laporan Produksi.");
        }
        return (int) $id_gl;
    }

    public function view($id = null)
    {
        $this->auth->restrict($this->viewPermission);

        if (empty($id)) {
            redirect('production_report');
            return;
        }

        $data['report'] = $this->pr_model->get_report_full($id);
        if (!$data['report']) {
            $this->session->set_flashdata('alert_data', [
                'type' => 'danger',
                'message' => 'Production report not found.'
            ]);
            redirect('production_report');
            return;
        }

        $this->template->set($data);
        $this->template->render('view_detail');
    }

    public function hpp($id = null)
    {
        $this->auth->restrict($this->viewPermission);

        if (empty($id)) {
            redirect('production_report');
            return;
        }

        $data['report'] = $this->pr_model->get_report_full($id);
        if (!$data['report']) {
            $this->session->set_flashdata('alert_data', [
                'type' => 'danger',
                'message' => 'Production report not found.'
            ]);
            redirect('production_report');
            return;
        }

        $data['costing_check'] = $this->pr_model->check_costing_availability_for_items(
            $data['report']['items'],
            $data['report']['materials'],
            $data['report']['header']['id_tr_spk_detail'] ?? null
        );
        $data['rates'] = $this->pr_model->get_cost_rates();

        $this->template->title('Production HPP Report');
        $this->template->set($data);
        $this->template->render('view_hpp');
    }

    /**
     * AJAX: Refresh / Tarik Rate Costing Terkini untuk Laporan Produksi berstatus Draft (FR-48, FR-74).
     */
    public function refresh_costing($report_id = null)
    {
        $this->auth->restrict($this->editPermission);

        if (empty($report_id)) {
            echo json_encode(['status' => 0, 'message' => 'Invalid Production Report ID.']);
            exit;
        }

        // Ambil snapshot lama untuk audit log
        $old_report = $this->db->get_where('production_reports', ['id' => $report_id])->row_array();
        if (!$old_report) {
            echo json_encode(['status' => 0, 'message' => 'Production Report not found.']);
            exit;
        }

        if ((int)$old_report['status_draft'] !== 1) {
            echo json_encode(['status' => 0, 'message' => 'Only Production Reports with status Draft can have their costing rate updated. Final reports are frozen.']);
            exit;
        }

        $result = $this->pr_model->recalculate_draft_hpp($report_id, $this->auth->user_id());

        if ($result['status'] === 1) {
            $new_report = $this->db->get_where('production_reports', ['id' => $report_id])->row_array();
            write_log('Production Report', 'Edit', 'Refresh Rate Costing Terkini untuk Draft Report ID: ' . $report_id, [
                'old' => $old_report,
                'new' => $new_report
            ], null, 1);
        }

        echo json_encode($result);
        exit;
    }

    /**
     * Export Laporan Produksi (status Done / Closed) ke Excel (.xls).
     */
    public function export_excel($id = null)
    {
        $this->auth->restrict($this->viewPermission);

        if (empty($id)) {
            redirect('production_report');
            return;
        }

        $export = $this->pr_model->get_report_export_data($id);
        if (!$export || (int) ($export['header']['status_draft'] ?? 1) !== 0) {
            $this->session->set_flashdata('alert_data', [
                'type'    => 'danger',
                'message' => 'Export Report is only available for completed (Done) production reports.'
            ]);
            redirect('production_report');
            return;
        }

        error_reporting(0);
        write_log(
            'Production Report',
            'Export Excel',
            'Export Report Excel SPK: ' . $export['spk_no'],
            ['production_report_id' => (int) $id, 'spk_no' => $export['spk_no']],
            null,
            1
        );

        $objPHPExcel = $this->build_spk_export_workbook($export);
        $clean_spk   = preg_replace('/[^A-Za-z0-9_\-]/', '_', $export['spk_no'] ?? '');
        $filename    = 'Laporan_Produksi_' . $clean_spk . '_' . date('Ymd_His') . '.xls';

        $objWriter = PHPExcel_IOFactory::createWriter($objPHPExcel, 'Excel5');
        while (ob_get_level()) {
            ob_end_clean();
        }
        header('Content-Type: application/vnd.ms-excel');
        header('Content-Disposition: attachment;filename="' . $filename . '"');
        header('Cache-Control: max-age=0');
        $objWriter->save('php://output');
        exit;
    }

    /**
     * Susun workbook PHPExcel mengikuti template_report_excel_SPK (3 bagian).
     *
     * @param array $export
     * @return PHPExcel
     */
    public function build_spk_export_workbook(array $export)
    {
        $this->load->library('PHPExcel');
        $objPHPExcel = new PHPExcel();
        $sheet       = $objPHPExcel->getActiveSheet();
        $sheet->setTitle('Report Produksi SPK');
        $objPHPExcel->getDefaultStyle()->getFont()->setName('Arial')->setSize(10);

        $sheet->setCellValue('B2', 'No SPK :');
        $sheet->setCellValueExplicit('C2', (string) ($export['spk_no'] ?? '-'), PHPExcel_Cell_DataType::TYPE_STRING);
        $sheet->getStyle('B2:C2')->getFont()->setBold(true)->setSize(11);

        $nextRow = $this->_write_export_section1($sheet, 4, $export['section1']);
        $nextRow = $this->_write_export_section2($sheet, $nextRow + 1, $export['section2']);
        $this->_write_export_section3($sheet, $nextRow + 1, $export['section3']);

        $widths = [
            'A' => 5,
            'B' => 34,
            'C' => 24,
            'D' => 28,
            'E' => 15,
            'F' => 14,
            'G' => 15,
            'H' => 15,
            'I' => 16,
            'J' => 14,
            'K' => 15,
            'L' => 14,
            'M' => 14,
            'N' => 14,
            'O' => 14,
            'P' => 12,
            'Q' => 13,
            'R' => 13,
            'S' => 13,
            'T' => 14,
            'U' => 16,
            'V' => 16,
            'W' => 16,
            'X' => 16,
        ];
        foreach ($widths as $col => $w) {
            $sheet->getColumnDimension($col)->setWidth($w);
        }

        return $objPHPExcel;
    }

    /**
     * Tulis Bagian 1: Pemakaian Material (B..X, 23 kolom).
     */
    private function _write_export_section1($sheet, $startRow, array $rows)
    {
        $sheet->setCellValue('A' . $startRow, 1);
        $sheet->setCellValue('B' . $startRow, 'Pemakaian Material');
        $sheet->getStyle('A' . $startRow . ':B' . $startRow)->getFont()->setBold(true)->setSize(11);

        $grpRow = $startRow + 1;
        $hdrRow = $startRow + 2;

        $groups = [
            ['B', 'F', 'Material In Packing List'],
            ['G', 'H', 'Production Out (from Production Warehouse 1 to Production Warehouse 2)'],
            ['I', 'I', 'Actual Weighing'],
            ['J', 'K', "Hasil Produksi\nKW 1"],
            ['L', 'M', "Hasil Produksi\nKW 2"],
            ['N', 'O', 'WIP (Sisa Material Produksi)'],
            ['P', 'Q', 'Bahan Packing'],
            ['R', 'X', 'Komponen Scrap'],
        ];
        foreach ($groups as $g) {
            if ($g[0] !== $g[1]) {
                $sheet->mergeCells($g[0] . $grpRow . ':' . $g[1] . $grpRow);
            }
            $sheet->setCellValue($g[0] . $grpRow, $g[2]);
        }

        $subHeaders = [
            'B' => 'Material',
            'C' => 'Kode Internal Material',
            'D' => 'Nett Weight',
            'E' => 'Gross Weight',
            'F' => 'Meter',
            'G' => 'Nett Weight',
            'H' => 'Meter',
            'I' => 'Act. Timbang Nett',
            'J' => 'Kg',
            'K' => 'Meter',
            'L' => 'Kg',
            'M' => 'Meter',
            'N' => 'Kg',
            'O' => 'Meter',
            'P' => 'Kulit',
            'Q' => 'Klem/Ring',
            'R' => 'Tong Coil',
            'S' => 'Wrapping',
            'T' => 'Potongan Pisau',
            'U' => 'Reject Product Internal',
            'V' => 'Reject Product Supplier',
            'W' => 'Reject Material Internal',
            'X' => 'Reject Material Supplier',
        ];
        foreach ($subHeaders as $col => $label) {
            $sheet->setCellValue($col . $hdrRow, $label);
        }

        $this->_style_export_header_range($sheet, 'B' . $grpRow . ':X' . $hdrRow);
        $sheet->getRowDimension($grpRow)->setRowHeight(32);
        $sheet->getRowDimension($hdrRow)->setRowHeight(28);

        $curr = $hdrRow + 1;

        $numCols = [
            'D' => 'pl_nett',
            'E' => 'pl_gross',
            'F' => 'pl_meter',
            'G' => 'out_nett',
            'H' => 'out_meter',
            'I' => 'act_timbang_nett',
            'J' => 'kw1_kg',
            'K' => 'kw1_meter',
            'L' => 'kw2_kg',
            'M' => 'kw2_meter',
            'N' => 'wip_kg',
            'O' => 'wip_meter',
            'P' => 'kulit',
            'Q' => 'clamp',
            'R' => 'tong_coil',
            'S' => 'wrapping',
            'T' => 'potongan_pisau',
            'U' => 'reject_product_internal',
            'V' => 'reject_product_supplier',
            'W' => 'reject_material_internal',
            'X' => 'reject_material_supplier',
        ];

        if (empty($rows)) {
            $sheet->mergeCells('B' . $curr . ':X' . $curr);
            $sheet->setCellValue('B' . $curr, 'Tidak ada data pemakaian material.');
            $sheet->getStyle('B' . $curr . ':X' . $curr)->getAlignment()->setHorizontal(PHPExcel_Style_Alignment::HORIZONTAL_CENTER);
            $this->_apply_export_table_borders($sheet, 'B' . $curr . ':X' . $curr);
            return $curr + 1;
        }

        $totals = array_fill_keys(array_keys($numCols ?? []), 0.0);
        foreach ($rows as $row) {
            $sheet->setCellValueExplicit('B' . $curr, (string) ($row['material'] ?? '-'), PHPExcel_Cell_DataType::TYPE_STRING);
            $sheet->setCellValueExplicit('C' . $curr, (string) ($row['kode_internal'] ?? '-'), PHPExcel_Cell_DataType::TYPE_STRING);
            foreach ($numCols as $col => $key) {
                $val = (float) ($row[$key] ?? 0);
                $totals[$col] += $val;
                $sheet->setCellValueExplicit($col . $curr, $val, PHPExcel_Cell_DataType::TYPE_NUMERIC);
            }
            $sheet->getStyle('D' . $curr . ':X' . $curr)->getNumberFormat()->setFormatCode('#,##0.00');
            $this->_apply_export_table_borders($sheet, 'B' . $curr . ':X' . $curr);
            $curr++;
        }

        $sheet->mergeCells('B' . $curr . ':C' . $curr);
        $sheet->setCellValueExplicit('B' . $curr, 'Total', PHPExcel_Cell_DataType::TYPE_STRING);
        foreach ($totals as $col => $sum) {
            $sheet->setCellValueExplicit($col . $curr, round($sum, 4), PHPExcel_Cell_DataType::TYPE_NUMERIC);
        }
        $sheet->getStyle('D' . $curr . ':X' . $curr)->getNumberFormat()->setFormatCode('#,##0.00');
        $this->_style_export_total_row($sheet, 'B' . $curr . ':X' . $curr);

        return $curr + 1;
    }

    /**
     * Tulis Bagian 2: Finish Good KW 1 (+ Stok Bebas) (B..K, 10 kolom).
     */
    private function _write_export_section2($sheet, $startRow, array $rows)
    {
        $sheet->setCellValue('A' . $startRow, 2);
        $sheet->setCellValue('B' . $startRow, 'Finish Good KW 1');
        $sheet->getStyle('A' . $startRow . ':B' . $startRow)->getFont()->setBold(true)->setSize(11);

        $hdrRow = $startRow + 2;
        $headers = [
            'B' => 'Produk',
            'C' => 'Qty Produksi',
            'D' => 'Material',
            'E' => 'Total Kg Produksi',
            'F' => 'Weight/Pcs',
            'G' => 'Std/pcs',
            'H' => '%Selisih per Pcs',
            'I' => 'Aktual Kg/Meter',
            'J' => 'Std Kg/Meter',
            'K' => '%Selisih per Meter',
        ];
        foreach ($headers as $col => $label) {
            $sheet->setCellValue($col . $hdrRow, $label);
        }
        $this->_style_export_header_range($sheet, 'B' . $hdrRow . ':K' . $hdrRow);
        $sheet->getRowDimension($hdrRow)->setRowHeight(28);

        $curr = $hdrRow + 1;

        if (empty($rows)) {
            $sheet->mergeCells('B' . $curr . ':K' . $curr);
            $sheet->setCellValue('B' . $curr, 'Tidak ada data Finish Good KW 1.');
            $sheet->getStyle('B' . $curr . ':K' . $curr)->getAlignment()->setHorizontal(PHPExcel_Style_Alignment::HORIZONTAL_CENTER);
            $this->_apply_export_table_borders($sheet, 'B' . $curr . ':K' . $curr);
            return $curr + 1;
        }

        $totQty = 0.0;
        $totKg  = 0.0;
        foreach ($rows as $r) {
            $totQty += (float) $r['qty'];
            $totKg  += (float) $r['total_kg'];
            $sheet->setCellValueExplicit('B' . $curr, (string) $r['produk'], PHPExcel_Cell_DataType::TYPE_STRING);
            $sheet->setCellValueExplicit('C' . $curr, (float) $r['qty'], PHPExcel_Cell_DataType::TYPE_NUMERIC);
            $sheet->setCellValueExplicit('D' . $curr, (string) $r['material'], PHPExcel_Cell_DataType::TYPE_STRING);
            $sheet->setCellValueExplicit('E' . $curr, (float) $r['total_kg'], PHPExcel_Cell_DataType::TYPE_NUMERIC);
            $sheet->setCellValueExplicit('F' . $curr, (float) $r['berat_per_pcs'], PHPExcel_Cell_DataType::TYPE_NUMERIC);
            $sheet->setCellValueExplicit('G' . $curr, (float) $r['std_pcs'], PHPExcel_Cell_DataType::TYPE_NUMERIC);
            $sheet->setCellValueExplicit('H' . $curr, (float) $r['selisih_pcs_ratio'], PHPExcel_Cell_DataType::TYPE_NUMERIC);
            $sheet->setCellValueExplicit('I' . $curr, (float) $r['aktual_kg_meter'], PHPExcel_Cell_DataType::TYPE_NUMERIC);
            $sheet->setCellValueExplicit('J' . $curr, (float) $r['std_kg_meter'], PHPExcel_Cell_DataType::TYPE_NUMERIC);
            $sheet->setCellValueExplicit('K' . $curr, (float) $r['selisih_meter_ratio'], PHPExcel_Cell_DataType::TYPE_NUMERIC);

            $sheet->getStyle('C' . $curr)->getNumberFormat()->setFormatCode('#,##0');
            $sheet->getStyle('E' . $curr . ':G' . $curr)->getNumberFormat()->setFormatCode('#,##0.00');
            $sheet->getStyle('H' . $curr)->getNumberFormat()->setFormatCode('0.00%');
            $sheet->getStyle('I' . $curr . ':J' . $curr)->getNumberFormat()->setFormatCode('#,##0.0000');
            $sheet->getStyle('K' . $curr)->getNumberFormat()->setFormatCode('0.00%');
            $this->_apply_export_table_borders($sheet, 'B' . $curr . ':K' . $curr);
            $curr++;
        }

        $sheet->setCellValueExplicit('B' . $curr, 'Total', PHPExcel_Cell_DataType::TYPE_STRING);
        $sheet->setCellValueExplicit('C' . $curr, $totQty, PHPExcel_Cell_DataType::TYPE_NUMERIC);
        $sheet->setCellValueExplicit('E' . $curr, round($totKg, 4), PHPExcel_Cell_DataType::TYPE_NUMERIC);
        $sheet->getStyle('C' . $curr)->getNumberFormat()->setFormatCode('#,##0');
        $sheet->getStyle('E' . $curr)->getNumberFormat()->setFormatCode('#,##0.00');
        $this->_style_export_total_row($sheet, 'B' . $curr . ':K' . $curr);

        return $curr + 1;
    }

    /**
     * Tulis Bagian 3: Finish Good KW 2 (B..H, 7 kolom).
     */
    private function _write_export_section3($sheet, $startRow, array $rows)
    {
        $sheet->setCellValue('A' . $startRow, 3);
        $sheet->setCellValue('B' . $startRow, 'Finish Good KW 2');
        $sheet->getStyle('A' . $startRow . ':B' . $startRow)->getFont()->setBold(true)->setSize(11);

        $hdrRow = $startRow + 2;
        $headers = [
            'B' => 'Produk',
            'C' => 'Qty Produksi',
            'D' => 'Material',
            'E' => 'Total Kg Produksi',
            'F' => 'Weight/Pcs',
            'G' => 'Length',
            'H' => 'Description',
        ];
        foreach ($headers as $col => $label) {
            $sheet->setCellValue($col . $hdrRow, $label);
        }
        $this->_style_export_header_range($sheet, 'B' . $hdrRow . ':H' . $hdrRow);
        $sheet->getRowDimension($hdrRow)->setRowHeight(28);

        $curr = $hdrRow + 1;

        if (empty($rows)) {
            $sheet->mergeCells('B' . $curr . ':H' . $curr);
            $sheet->setCellValue('B' . $curr, 'Tidak ada data Finish Good KW 2.');
            $sheet->getStyle('B' . $curr . ':H' . $curr)->getAlignment()->setHorizontal(PHPExcel_Style_Alignment::HORIZONTAL_CENTER);
            $this->_apply_export_table_borders($sheet, 'B' . $curr . ':H' . $curr);
            return $curr + 1;
        }

        $totQty = 0.0;
        $totKg  = 0.0;
        foreach ($rows as $r) {
            $totQty += (float) $r['qty'];
            $totKg  += (float) $r['total_kg'];
            $sheet->setCellValueExplicit('B' . $curr, (string) $r['produk'], PHPExcel_Cell_DataType::TYPE_STRING);
            $sheet->setCellValueExplicit('C' . $curr, (float) $r['qty'], PHPExcel_Cell_DataType::TYPE_NUMERIC);
            $sheet->setCellValueExplicit('D' . $curr, (string) $r['material'], PHPExcel_Cell_DataType::TYPE_STRING);
            $sheet->setCellValueExplicit('E' . $curr, (float) $r['total_kg'], PHPExcel_Cell_DataType::TYPE_NUMERIC);
            $sheet->setCellValueExplicit('F' . $curr, (float) $r['berat_per_pcs'], PHPExcel_Cell_DataType::TYPE_NUMERIC);
            $sheet->setCellValueExplicit('G' . $curr, (float) $r['panjang'], PHPExcel_Cell_DataType::TYPE_NUMERIC);
            $sheet->setCellValueExplicit('H' . $curr, (string) $r['keterangan'], PHPExcel_Cell_DataType::TYPE_STRING);

            $sheet->getStyle('C' . $curr)->getNumberFormat()->setFormatCode('#,##0');
            $sheet->getStyle('E' . $curr . ':G' . $curr)->getNumberFormat()->setFormatCode('#,##0.00');
            $this->_apply_export_table_borders($sheet, 'B' . $curr . ':H' . $curr);
            $curr++;
        }

        $sheet->setCellValueExplicit('B' . $curr, 'Total', PHPExcel_Cell_DataType::TYPE_STRING);
        $sheet->setCellValueExplicit('C' . $curr, $totQty, PHPExcel_Cell_DataType::TYPE_NUMERIC);
        $sheet->setCellValueExplicit('E' . $curr, round($totKg, 4), PHPExcel_Cell_DataType::TYPE_NUMERIC);
        $sheet->getStyle('C' . $curr)->getNumberFormat()->setFormatCode('#,##0');
        $sheet->getStyle('E' . $curr)->getNumberFormat()->setFormatCode('#,##0.00');
        $this->_style_export_total_row($sheet, 'B' . $curr . ':H' . $curr);

        return $curr + 1;
    }

    private function _style_export_header_range($sheet, $range)
    {
        $style = $sheet->getStyle($range);
        $style->getFont()->setBold(true)->getColor()->setRGB('FFFFFF');
        $style->getFill()->setFillType(PHPExcel_Style_Fill::FILL_SOLID)->getStartColor()->setRGB('1F4E79');
        $style->getAlignment()
            ->setHorizontal(PHPExcel_Style_Alignment::HORIZONTAL_CENTER)
            ->setVertical(PHPExcel_Style_Alignment::VERTICAL_CENTER)
            ->setWrapText(true);
        $this->_apply_export_table_borders($sheet, $range);
    }

    private function _style_export_total_row($sheet, $range)
    {
        $style = $sheet->getStyle($range);
        $style->getFont()->setBold(true);
        $style->getFill()->setFillType(PHPExcel_Style_Fill::FILL_SOLID)->getStartColor()->setRGB('EDF2F7');
        $this->_apply_export_table_borders($sheet, $range);
    }

    private function _apply_export_table_borders($sheet, $range)
    {
        $sheet->getStyle($range)->getBorders()->getAllBorders()->setBorderStyle(PHPExcel_Style_Border::BORDER_THIN);
    }
}
