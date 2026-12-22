<?php
defined('BASEPATH') || exit('No direct script access allowed');

class Bom extends Admin_Controller
{
    public function __construct()
    {
        parent::__construct();
        $this->load->model('Bom/Bom_model');
        $this->template->title('BOM (Bill of Material)');
        $this->template->page_icon('fa fa-sitemap');
    }

    /** List semua BOM per Produk */
    public function index()
    {
        $this->template->render('index');
    }

    /** Form tambah BOM baru */
    public function add()
    {
        $produk_list   = $this->Bom_model->get_produk_list();
        $material_list = $this->Bom_model->get_material_list();
        $standard_mat  = $this->Bom_model->get_standard_material();
        $next_bom_id   = $this->Bom_model->get_next_bom_id();
        $this->template->set([
            'produk_list'   => $produk_list,
            'material_list' => $material_list,
            'standard_mat'  => $standard_mat,
            'next_bom_id'   => $next_bom_id,
        ]);
        $this->template->render('form');
    }

    /** Form edit BOM */
    public function edit($id)
    {
        $bom = $this->Bom_model->get_bom($id);
        if (!$bom) {
            $this->session->set_flashdata('error', 'BOM not found');
            redirect('bom');
        }

        $details       = $this->Bom_model->get_bom_details($id);
        $produk_list   = $this->Bom_model->get_produk_list();
        $material_list = $this->Bom_model->get_material_list();
        $standard_mat  = $this->Bom_model->get_standard_material();

        $this->template->set([
            'bom'           => $bom,
            'details'       => $details,
            'produk_list'   => $produk_list,
            'material_list' => $material_list,
            'standard_mat'  => $standard_mat,
            'next_bom_id'   => $id,
        ]);
        $this->template->render('form');
    }

    /** Detail / view BOM */
    public function view($id)
    {
        $bom = $this->Bom_model->get_bom($id);
        if (!$bom) {
            $this->session->set_flashdata('error', 'BOM not found');
            redirect('bom');
        }

        $details = $this->Bom_model->get_bom_details($id);
        $this->template->set(['bom' => $bom, 'details' => $details]);
        $this->template->render('view');
    }

    /** DataTables endpoint - List per Produk FG sesuai Mockup BA */
    public function data_side_bom()
    {
        $result = $this->Bom_model->get_list_for_datatable($_REQUEST);
        $data   = [];

        foreach ($result['data'] as $i => $row) {
            $btn_view = '<a href="' . base_url('bom/view/' . $row->id) . '" class="btn btn-sm btn-info" title="Lihat"><i class="fa fa-eye"></i></a>';
            $btn_edit = '<a href="' . base_url('bom/edit/' . $row->id) . '" class="btn btn-sm btn-warning ms-1" title="Edit"><i class="fa fa-edit"></i></a>';
            $btn_del  = '<button class="btn btn-sm btn-danger ms-1 btn-delete-bom" data-id="' . $row->id . '" title="Delete"><i class="fa fa-trash"></i></button>';

            $tgl = !empty($row->latest_act) ? date('d/m/Y H:i', strtotime((string) $row->latest_act)) : '-';

            $data[] = [
                $i + 1 + (int) $_REQUEST['start'],
                htmlspecialchars((string) $row->id_produk),
                htmlspecialchars($row->nm_produk ?: '-'),
                '<span class="badge bg-primary fs-6">' . (int) $row->jumlah_varian . ' varian</span>',
                $tgl,
                $btn_view . $btn_edit . $btn_del,
            ];
        }

        echo json_encode([
            'draw'            => (int) $_REQUEST['draw'],
            'recordsTotal'    => $result['total'],
            'recordsFiltered' => $result['filtered'],
            'data'            => $data,
        ]);
    }

    /** AJAX: ambil info material (trade_name, thickness, width, unit) by code_lv4 */
    public function get_material_info()
    {
        $code = $this->input->get('code_lv4');
        $mat  = $this->Bom_model->get_material_by_code($code);
        $std  = $this->Bom_model->get_standard_material();
        if ($mat) {
            $bpm = 0.0;
            if ((float)$mat->thickness > 0 && (float)$mat->width > 0) {
                $bpm = round((((float)$mat->thickness - (float)$std->standar_toleransi) * (float)$mat->width * (float)$std->standar_berat_jenis / 1000) + (float)$std->coating, 6);
            }
            echo json_encode(['success' => true, 'data' => $mat, 'bpm' => $bpm, 'std' => $std]);
        } else {
            echo json_encode(['success' => false]);
        }
    }

    /** AJAX: cek apakah produk tersedia untuk Add/Edit BOM. */
    public function check_product_bom()
    {
        $id_produk = $this->input->post('id_produk');
        $id_bom = $this->input->post('id_bom');
        if (!is_string($id_produk) || trim($id_produk) === '') {
            return $this->output->set_content_type('application/json')
                ->set_output(json_encode(['success' => false, 'available' => false, 'message' => 'A product is required.']));
        }

        $exclude_id = null;
        if ($id_bom !== null && $id_bom !== '') {
            if (!is_scalar($id_bom) || !ctype_digit((string) $id_bom) || (int) $id_bom < 1
                || !$this->Bom_model->get_bom((int) $id_bom)) {
                return $this->output->set_content_type('application/json')
                    ->set_output(json_encode(['success' => false, 'available' => false, 'message' => 'BOM not found or has been deleted.']));
            }
            $exclude_id = (int) $id_bom;
        }

        $existing = $this->Bom_model->get_bom_by_produk($id_produk, $exclude_id);
        return $this->output->set_content_type('application/json')->set_output(json_encode([
            'success' => true,
            'available' => !$existing,
            'message' => $existing ? 'This product already has an active BOM. Select another product.' : '',
            'existing_bom_id' => $existing ? $existing->id : null,
        ]));
    }

    /** POST: simpan BOM dengan seluruh varian material */
    public function save_bom()
    {
        $id_bom    = $this->input->post('id_bom');
        $id_produk = $this->input->post('id_produk');
        if ($id_bom !== null && $id_bom !== '' && (!is_scalar($id_bom) || !ctype_digit((string) $id_bom) || (int) $id_bom < 1)) {
            $this->session->set_flashdata('error', 'Invalid BOM ID.');
            redirect('bom');
            return;
        }
        $return_url = $id_bom ? 'bom/edit/' . $id_bom : 'bom/add';
        if (!is_string($id_produk) || trim($id_produk) === '') {
            $this->session->set_flashdata('error', 'A product is required');
            redirect($return_url);
            return;
        }

        $header = [
            'id'         => $id_bom,
            'id_produk'  => $id_produk,
            'created_by' => $this->auth->user_id(),
        ];

        $details_raw = $this->input->post('detail') ?: [];
        $details = [];
        $material_set = [];

        $uniq_set = [];
        foreach ($details_raw as $d) {
            if (!empty($d['id_material'])) {
                if (in_array($d['id_material'], $material_set ?? [])) {
                    $this->session->set_flashdata('error', 'The same material cannot be used twice on this product.');
                    redirect($return_url);
                }
                $material_set[] = $d['id_material'];

                // Berat/Meter boleh diisi manual: harus angka >= 0. Kosong/0 = dihitung otomatis oleh model.
                $bpm_raw = isset($d['berat_per_meter']) ? trim((string) $d['berat_per_meter']) : '';
                if ($bpm_raw !== '' && (!is_numeric($bpm_raw) || (float) $bpm_raw < 0 || (float) $bpm_raw >= 100000000)) {
                    $this->session->set_flashdata('error', 'Material Weight/Meter ' . $d['id_material'] . ' must be a number of 0 or more (maximum 99,999,999).');
                    redirect($return_url);
                }
                $uniq = !empty($d['no_uniq_id']) ? trim((string) $d['no_uniq_id']) : '';
                if (!empty($uniq)) {
                    if (in_array($uniq, $uniq_set ?? [])) {
                        $this->session->set_flashdata('error', "No. Uniq ID (Varian BOM) '{$uniq}' cannot be duplicated on the same product.");
                        redirect($return_url);
                    }
                    $uniq_set[] = $uniq;
                }

                $details[] = $d;
            }
        }

        if (empty($details)) {
            $this->session->set_flashdata('error', 'At least one material variant must be added');
            redirect($return_url);
            return;
        }

        $audit = [];
        try {
            $result = $this->Bom_model->save_bom($header, $details, $audit);
        } catch (DomainException $e) {
            write_log('BOM', 'Save', 'BOM validation failed for product ' . $id_produk,
                ['id_bom' => $id_bom, 'id_produk' => $id_produk, 'error' => $e->getMessage()], null, 0);
            $this->session->set_flashdata('error', $e->getMessage());
            redirect($return_url);
            return;
        }

        if ($result) {
            $existing = $audit['old'];
            $oldDetails = $audit['old_details'];
            $newDetails = $audit['new_details'];
            $id_produk = $audit['new']->id_produk;
            $nm_produk = $audit['new']->nm_produk;
            $action_label = $existing ? 'Edit' : 'Add';
            // Bandingkan Berat/Meter lama vs yang tersimpan, per material (mencatat perubahan manual)
            $oldBpm = [];
            foreach ($oldDetails as $od) {
                $oldBpm[$od->id_material] = (float) $od->berat_per_meter;
            }
            $detailChanges = [];
            $newBpm = [];
            foreach ($newDetails as $nd) {
                $newBpm[$nd->id_material] = (float) $nd->berat_per_meter;
                $label = 'Varian [' . $nd->no_uniq_id . ' ' . $nd->id_material . '] - Berat/Meter';
                if (!array_key_exists($nd->id_material, $oldBpm ?? [])) {
                    $detailChanges[$label] = ['old' => null, 'new' => (float) $nd->berat_per_meter];
                } elseif (abs($oldBpm[$nd->id_material] - (float) $nd->berat_per_meter) > 0.0000005) {
                    $detailChanges[$label] = ['old' => $oldBpm[$nd->id_material], 'new' => (float) $nd->berat_per_meter];
                }
            }
            foreach ($oldBpm as $mat => $val) {
                if (!array_key_exists($mat, $newBpm ?? [])) {
                    $detailChanges['Varian [' . $mat . '] - Berat/Meter'] = ['old' => $val, 'new' => null];
                }
            }
            $oldByMaterial = array_column(array_map(static function ($row) { return (array) $row; }, $oldDetails), null, 'id_material');
            foreach ($newDetails as $nd) {
                $old = $oldByMaterial[$nd->id_material] ?? null;
                if (!$old) continue;
                foreach (['no_uniq_id', 'nm_material', 'trade_name', 'qty', 'id_unit', 'nm_unit'] as $field) {
                    if (($old[$field] ?? null) != ($nd->$field ?? null)) {
                        $detailChanges['Varian [' . $nd->id_material . '] - ' . $field] = [
                            'old' => $old[$field] ?? null, 'new' => $nd->$field ?? null,
                        ];
                    }
                }
            }
            $logPayload = [
                'id_produk'     => $id_produk,
                'nm_produk'     => $nm_produk,
                'total_varian'  => count($details ?? []),
                'daftar_varian' => array_map(function($x) {
                    return [
                        'no_uniq_id'      => $x['no_uniq_id'] ?? '',
                        'id_material'     => $x['id_material'] ?? '',
                        'berat_per_meter' => $x['berat_per_meter'] ?? 0,
                    ];
                }, $details ?? []),
            ];
            if ($existing) {
                // Edit: format Before-After agar detail_changes (perubahan Berat/Meter) tampil di Activity Log
                $logPayload = [
                    'old' => [
                        'id_produk'    => $existing->id_produk,
                        'nm_produk'    => $existing->nm_produk,
                        'total_varian' => count($oldDetails ?? []),
                    ],
                    'new' => [
                        'id_produk'    => $id_produk,
                        'nm_produk'    => $nm_produk,
                        'total_varian' => count($details ?? []),
                    ],
                    'detail_changes' => $detailChanges,
                ];
            }
            write_log('BOM', $action_label, ($action_label == 'Edit' ? 'Update BOM ' : 'Tambah BOM ') . $id_produk, $logPayload, null, 1);
            $this->session->set_flashdata('success', 'BOM saved successfully.');
            redirect('bom');
        } else {
            write_log('BOM', 'Save', 'Gagal simpan BOM ' . $id_produk, ['header' => $header], null, 0);
            $this->session->set_flashdata('error', 'Failed to save BOM');
            redirect($return_url);
        }
    }

    /** POST: sinkronisasi nama produk BOM dari Product Master */
    public function sync_product_names()
    {
        if ($this->input->method() !== 'post') {
            show_404();
            return;
        }
        $changes = $this->Bom_model->sync_product_names();
        if ($changes === false) {
            write_log('BOM', 'Edit', 'Gagal sinkronisasi nama produk BOM', [], null, 0);
            echo json_encode(['success' => false, 'message' => 'Failed to synchronize product names.']);
            return;
        }
        foreach ($changes as $change) {
            write_log('BOM', 'Edit', 'Sinkronisasi nama produk BOM ' . $change['old']['id_produk'], $change, null, 1);
        }
        echo json_encode(['success' => true, 'message' => count($changes) . ' BOM product names synchronized.']);
    }

    /** POST: hapus BOM */
    public function delete_bom()
    {
        $id = $this->input->post('id');
        if (empty($id)) {
            echo json_encode(['success' => false, 'message' => 'Invalid BOM ID']);
            return;
        }

        $bom = $this->Bom_model->get_bom($id);
        $user_id = $this->auth->user_id();
        $result  = $this->Bom_model->delete_bom($id, $user_id);

        if ($result) {
            write_log('BOM', 'Delete', 'Hapus BOM ID ' . $id, ['bom' => $bom], null, 1);
            echo json_encode(['success' => true]);
        } else {
            write_log('BOM', 'Delete', 'Gagal hapus BOM ID ' . $id, [], null, 0);
            echo json_encode(['success' => false, 'message' => 'Failed to delete BOM']);
        }
    }
}
