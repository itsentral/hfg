<?php
$ENABLE_ADD     = has_permission('Request_Payment_Approval.Add');
$ENABLE_MANAGE  = has_permission('Request_Payment_Approval.Manage');
$ENABLE_VIEW    = has_permission('Request_Payment_Approval.View');
$ENABLE_DELETE  = has_permission('Request_Payment_Approval.Delete');

if ($type == 'expense') {
    $keterangan = $header->informasi;
    $no_doc = $header->no_doc;
    $tgl_doc = $header->tgl_doc;
    $bank_id = $header->bank_id;
    $accnumber = $header->accnumber;
    $accname = $header->accname;
} elseif ($type == 'kasbon') {
    $keterangan = $header->keperluan;
    $no_doc = $header->no_doc;
    $tgl_doc = $header->tgl_doc;
    $bank_id = $header->bank_id;
    $accnumber = $header->accnumber;
    $accname = $header->accname;
} elseif ($type == 'transportasi') {
    $keterangan = 'Transportasi';
    $no_doc = $header->no_doc;
    $tgl_doc = $header->tgl_doc;
    $bank_id = $header->bank_id;
    $accnumber = $header->accnumber;
    $accname = $header->accname;
} elseif ($type == 'nonpo') {
    $keterangan = $header->info;
    $no_doc = $header->no_doc;
    $tgl_doc = $header->tanggal_doc;
    $bank_id = $header->bank_id;
    $accnumber = $header->accnumber;
    $accname = $header->accname;
} elseif ($type == 'periodik') {
    $keterangan = $header->keterangan;
    $no_doc = $header->no_doc;
    $tgl_doc = $header->tanggal;
    $bank_id = $header->bank_id;
    $accnumber = $header->accnumber;
    $accname = $header->accname;
} elseif ($type == 'direct_payment' || $type == 'Cash') {
    $keterangan = !empty($header->deskripsi) ? $header->deskripsi : ($data_req_payment['keperluan'] ?? '');
    $no_doc = !empty($header->no_doc) ? $header->no_doc : ($header->no_non_po ?? ($data_req_payment['no_doc'] ?? ''));
    $tgl_doc = !empty($header->tgl_doc) ? $header->tgl_doc : ($header->created_date ?? ($data_req_payment['tgl_doc'] ?? ''));
    $bank_id = !empty($header->bank) ? $header->bank : (!empty($data_req_payment['bank_id']) ? $data_req_payment['bank_id'] : ($data_req_payment['bank_name'] ?? ''));
    $accnumber = !empty($header->bank_number) ? $header->bank_number : ($data_req_payment['accnumber'] ?? '');
    $accname = !empty($header->bank_account) ? $header->bank_account : ($data_req_payment['accname'] ?? '');

    // Fallback ambil dari rutin_non_planning_header jika kolom bank masih kosong
    if (empty($bank_id) || empty($accnumber) || empty($accname)) {
        $ci = &get_instance();
        $no_pr_ref = !empty($data_req_payment['no_surat']) ? $data_req_payment['no_surat'] : (!empty($header->no_pr) ? $header->no_pr : '');
        if (!empty($no_pr_ref)) {
            $pr_dept = $ci->db->get_where('rutin_non_planning_header', ['no_pr' => $no_pr_ref])->row();
            if (!empty($pr_dept)) {
                $bank_id = !empty($bank_id) ? $bank_id : $pr_dept->bank_name;
                $accnumber = !empty($accnumber) ? $accnumber : $pr_dept->bank_account_no;
                $accname = !empty($accname) ? $accname : $pr_dept->bank_account_name;
            }
        }
    }
} elseif (in_array($type, ['invoice_dp', 'invoice_import', 'invoice_local'])) {
    $tipe_label = str_replace(['invoice_dp', 'invoice_import', 'invoice_local'], ['Invoice DP', 'Invoice Import', 'Invoice Local'], $type ?? '');
    $keterangan = $tipe_label . ' - ' . $header->no_surat . ' - ' . $header->nomor_invoice;
    $no_doc = $header->no_po;
    $no_surat = $header->no_surat;
    $tgl_doc = $header->invoice_date;
    $bank_id = $header->bank;
    $accnumber = $header->no_bank;
    $accname = $header->nm_acc_bank;
} elseif (in_array($type, ['ros_bm', 'ros_ls', 'ros_insurance', 'ros_other_cost'])) {
    // Document Import (ROS Payment). $header = tr_ros_payment; data dokumen/bank dari request_payment.
    $keterangan = $data_req_payment['keperluan'] ?? '';
    $no_doc     = $data_req_payment['no_doc'] ?? '';
    $no_surat   = $data_req_payment['no_surat'] ?? '';
    $tgl_doc    = $data_req_payment['tgl_doc'] ?? date('Y-m-d');
    $bank_id    = $data_req_payment['bank_id'] ?? '';
    $accnumber  = $data_req_payment['accnumber'] ?? '';
    $accname    = $data_req_payment['accname'] ?? '';
} elseif ($type == 'refill_pettycash') {
    $keterangan = $data_req_payment['keperluan'] ?? ('Refill Petty Cash - ' . ($header->no_pelaporan ?? ''));
    $no_doc     = $header->no_pelaporan ?? ($data_req_payment['no_doc'] ?? '');
    $tgl_doc    = $data_req_payment['tgl_doc'] ?? date('Y-m-d');
    $bank_id    = $data_req_payment['bank_id'] ?? '';
    $accnumber  = $data_req_payment['accnumber'] ?? '';
    $accname    = $data_req_payment['accname'] ?? '';
}
?>

<style>
    /* Styling Header Tabel Bootstrap 5 */
    .table thead th {
        background-color: #198754 !important;
        /* Tema Hijau Success */
        color: white !important;
        vertical-align: middle;
    }

    .swal2-container {
        z-index: 99999 !important;
    }

    /* Menghilangkan border tebal nested table info pengajuan */
    .table-nested td {
        border: none !important;
        padding: 2px 4px !important;
    }
</style>

<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/sweetalert2@11/dist/sweetalert2.min.css">

<div id="alert_edit" class="alert alert-success alert-dismissible fade show" role="alert" style="display: none;"></div>

<?= form_open($this->uri->uri_string(), array('id' => 'frm_data', 'name' => 'frm_data', 'role' => 'form')); ?>
<div class="card shadow-sm border-0 mb-4">
    <div class="card-body p-4">

        <input type="hidden" name="id" value="<?= $header->id; ?>">
        <input type="hidden" name="req_payment_id" value="<?= $data_req_payment['id'] ?? ''; ?>">
        <input type="hidden" name="tipe" value="<?= $type; ?>">
        <input type="hidden" name="tingkat_approval" value="1">
        <?php if (in_array($type, ['invoice_dp', 'invoice_import', 'invoice_local', 'ros_bm', 'ros_ls', 'ros_insurance', 'ros_other_cost'])) : ?>
            <input type="hidden" name="no_doc" value="<?= $no_doc; ?>">
        <?php endif; ?>

        <div class="row g-3">
            <div class="col-12 col-md-6">
                <div class="row mb-3 align-items-center">
                    <label class="col-sm-4 col-form-label text-md-end fw-semibold small">Document Number</label>
                    <div class="col-sm-8">
                        <?php if (in_array($type, ['invoice_dp', 'invoice_import', 'invoice_local', 'ros_bm', 'ros_ls', 'ros_insurance', 'ros_other_cost'])) : ?>
                            <input type="text" class="form-control bg-light" readonly value="<?= $no_surat ?: $no_doc; ?>">
                        <?php else : ?>
                            <input type="text" name="no_doc" class="form-control bg-light" readonly value="<?= $no_doc; ?>">
                        <?php endif; ?>
                    </div>
                </div>
                <div class="row align-items-center">
                    <label class="col-sm-4 col-form-label text-md-end fw-semibold small">Description</label>
                    <div class="col-sm-8">
                        <input type="text" name="informasi" class="form-control bg-light" readonly value="<?= ($keterangan) ?: ''; ?>">
                    </div>
                </div>
                <!-- <div class="row mb-3 align-items-center">
                    <label class="col-sm-4 col-form-label text-md-end fw-semibold small">Admin Fee</label>
                    <div class="col-sm-8">
                        <input type="text" name="admin_bank" class="form-control bg-light text-end fw-bold" readonly value="<?= number_format(($data_req_payment['admin_bank']), 2) ?>">
                    </div>
                </div>
                <div class="row mb-3 align-items-center">
                    <label class="col-sm-4 col-form-label text-md-end fw-semibold small">Req Payment Document</label>
                    <div class="col-sm-8">
                        <?php
                        if (!empty($data_req_payment['link_doc'])) {
                            if (file_exists('./assets/expense/' . $data_req_payment['link_doc'])) {
                                echo '<a href="' . base_url('assets/expense/' . $data_req_payment['link_doc']) . '" class="btn btn-sm btn-outline-primary" target="_blank">
                                        <i class="fa fa-download me-1"></i> Download File
                                      </a>';
                            }
                        } else {
                            echo '<span class="text-muted small italic">No file</span>';
                        }
                        ?>
                    </div>
                </div> -->
            </div>

            <div class="col-12 col-md-6">
                <div class="row mb-3 align-items-center">
                    <label class="col-sm-4 col-form-label text-md-end fw-semibold small">Bank Destination</label>
                    <div class="col-sm-8">
                        <input type="text" class="form-control bg-light" readonly value="<?= !empty($bank_id) ? $bank_id : (!empty($data_req_payment['bank_id']) ? $data_req_payment['bank_id'] : ($data_req_payment['bank_name'] ?? '')); ?>">
                    </div>
                </div>
                <div class="row mb-3 align-items-center">
                    <label class="col-sm-4 col-form-label text-md-end fw-semibold small">Doc Date</label>
                    <div class="col-sm-8">
                        <input type="text" name="date" class="form-control bg-light" readonly value="<?= $tgl_doc; ?>">
                    </div>
                </div>
                <div class="row mb-3 align-items-start">
                    <!-- <label class="col-sm-4 col-form-label text-md-end fw-semibold small text-danger">Reject Reason</label>
                    <div class="col-sm-8">
                        <textarea name="reject_reason" class="form-control reject_reason" rows="2" placeholder="Required when rejecting the request..."></textarea>
                    </div> -->
                </div>
            </div>
        </div>

        <div class="table-responsive mb-4 shadow-sm rounded">
            <table id="mytabledata" class="table table-striped table-hover table-bordered align-middle mb-0">
                <thead class="text-center">
                    <tr>
                        <th style="width: 4%">#</th>
                        <th>Goods/Services</th>
                        <th>Transaction Date</th>
                        <th style="width: 6%">Qty</th>
                        <th style="width: 8%">Currency</th>
                        <th style="width: 35%">Value Details</th>
                        <th style="width: 6%">Bukti</th>
                        <th style="width: 10%">
                            <div class="form-check d-flex justify-content-center align-items-center m-0">
                                <input class="form-check-input master_check me-1" type="checkbox" id="checkAll" checked>
                                <label class="form-check-label fw-bold small" for="checkAll">All</label>
                            </div>
                        </th>
                    </tr>
                </thead>
                <tbody>
                    <?php
                    $n = 0;
                    $gTotal = 0;
                    if (!empty($details)) {
                        foreach ($details as $dtl) : $n++;
                            $coa = (isset($dtl->coa)) ? $dtl->coa : '';
                            $nm_coa = (isset($list_coa[$coa]) && $coa !== '') ? $list_coa[$coa] : '';

                            // ------------------------- TYPE EXPENSE -------------------------
                            if ($type == 'expense') :
                                $harga  = $dtl->harga;
                                if (isset($dtl->id_kasbon) && $dtl->id_kasbon !== '') {
                                    $harga = $dtl->kasbon * -1;
                                }
                                $gTotal += ($data_req_payment['jumlah'] + $data_req_payment['admin_bank'] - $data_req_payment['total_pph']);
                    ?>
                                <tr>
                                    <td class="text-center"><?= $n; ?></td>

                                    <td><?= $dtl->deskripsi; ?> <?= (isset($dtl->id_kasbon) && $dtl->id_kasbon !== '') ? '<span class="badge bg-warning text-dark ms-1">Cash Advance</span>' : '' ?></td>
                                    <td class="text-center"><?= $dtl->tanggal; ?></td>
                                    <td class="text-center"><?= $dtl->qty; ?></td>
                                    <td class="text-center fw-bold text-primary"><?= $data_req_payment['currency']; ?></td>
                                    <td>
                                        <table class="table table-nested table-sm mb-0 w-100 small">
                                            <tr>
                                                <td>Request Value</td>
                                                <td class="text-center" style="width:10px">:</td>
                                                <td class="text-end fw-semibold"><?= number_format((float) $data_req_payment['jumlah'], 2) ?></td>
                                            </tr>
                                            <tr>
                                                <td>PPh Value</td>
                                                <td class="text-center">:</td>
                                                <td class="text-end text-danger"><?= number_format((float) $data_req_payment['total_pph'], 2) ?></td>
                                            </tr>
                                            <tr>
                                                <td>Bank Charge</td>
                                                <td class="text-center">:</td>
                                                <td class="text-end"><?= number_format((float) $data_req_payment['admin_bank'], 2) ?></td>
                                            </tr>
                                            <tr class="table-light fw-bold">
                                                <td>Net Payment</td>
                                                <td class="text-center">:</td>
                                                <td class="text-end text-success"><?= number_format(($data_req_payment['jumlah'] + $data_req_payment['admin_bank'] - $data_req_payment['total_pph']), 2) ?></td>
                                            </tr>
                                        </table>
                                    </td>
                                    <td class="text-center">
                                        <?php
                                        $get_ros = $this->db->get_where('tr_ros', ['id' => $dtl->no_doc])->row_array();
                                        $get_invoice = $this->db->get_where('tr_invoice_po', ['id' => $dtl->no_doc])->row_array();
                                        if (!empty($get_ros) && file_exists($get_ros['link_doc'])) {
                                            echo '<a href="' . base_url($get_ros['link_doc']) . '" target="_blank" class="text-primary"><i class="fa fa-download fa-lg"></i></a>';
                                        } else if (!empty($get_invoice) && file_exists($get_invoice['link_doc'])) {
                                            echo '<a href="' . base_url($get_invoice['link_doc']) . '" target="_blank" class="text-primary"><i class="fa fa-download fa-lg"></i></a>';
                                        } else if (file_exists('./assets/expense/' . $dtl->doc_file) && $dtl->doc_file !== '') {
                                            echo '<a href="' . base_url('assets/expense/' . $dtl->doc_file) . '" target="_blank" class="text-primary"><i class="fa fa-download fa-lg"></i></a>';
                                        } else {
                                            echo '-';
                                        }
                                        ?>
                                    </td>
                                    <td class="text-center">
                                        <input type="checkbox" checked value="<?= $dtl->id; ?>" name="item[<?= $n; ?>][id]" class="form-check-input check_item">
                                    </td>
                                </tr>

                                <?php
                            // ------------------------- TYPE KASBON -------------------------
                            elseif ($type == 'kasbon') :
                                if ($kasbon_pr == '1') {
                                ?>
                                    <tr>
                                        <td class="text-center"><?= $n; ?></td>

                                        <td><?= $dtl->keperluan; ?></td>
                                        <td class="text-center"><?= $dtl->tgl_doc; ?></td>
                                        <td class="text-center">-</td>
                                        <td class="text-center fw-bold text-primary"><?= $data_req_payment['currency']; ?></td>
                                        <td class="text-center text-muted small">-</td>
                                        <td class="text-center">
                                            <a href="<?= base_url('assets/expense/' . $dtl->doc_file); ?>" target="_blank" class="text-primary"><i class="fa fa-download fa-lg"></i></a>
                                        </td>
                                        <td class="text-center">
                                            <?php if ($dtl->status == '2') : ?>
                                                <input type="checkbox" checked value="<?= $dtl->id; ?>" name="item[<?= $n; ?>][id]" class="form-check-input check_item">
                                            <?php elseif ($dtl->status == '3') : ?>
                                                <span class="badge bg-warning text-dark">Process</span>
                                            <?php elseif ($dtl->status == '4') : ?>
                                                <span class="badge bg-success">PAID</span>
                                            <?php else : ?>
                                                <span class="badge bg-light text-muted">Undefined</span>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                    <?php
                                    foreach ($data_detail_pr_kasbon as $detail_kasbon_pr) :
                                        echo '<tr>';
                                        echo '<td></td><td></td>';
                                        echo '<td class="text-muted small">' . $detail_kasbon_pr->nm_material . '</td>';
                                        echo '<td></td>';
                                        echo '<td class="text-center">' . number_format((float) $detail_kasbon_pr->qty) . '</td>';
                                        echo '<td class="text-center fw-bold text-primary">' . $data_req_payment['currency'] . '</td>';
                                        echo '<td>
                                                <table class="table table-nested table-sm mb-0 w-100 small">
                                                    <tr><td>Material Price</td><td class="text-center" style="width:10px">:</td><td class="text-end">' . number_format((float) $detail_kasbon_pr->total_harga, 2) . '</td></tr>
                                                    <tr><td>Bank Charge</td><td class="text-center">:</td><td class="text-end">' . number_format((float) $data_req_payment['admin_bank'], 2) . '</td></tr>
                                                </table>
                                              </td>';
                                        echo '<td></td><td></td>';
                                        echo '</tr>';
                                        $gTotal += $detail_kasbon_pr->total_harga;
                                    endforeach;
                                } else {
                                    $gTotal += ($dtl->jumlah_kasbon + $data_req_payment['admin_bank'] - $data_req_payment['total_pph']);
                                    ?>
                                    <tr>
                                        <td class="text-center"><?= $n; ?></td>

                                        <td><?= $dtl->keperluan; ?></td>
                                        <td class="text-center"><?= $dtl->tgl_doc; ?></td>
                                        <td class="text-center">1</td>
                                        <td class="text-center fw-bold text-primary"><?= $data_req_payment['currency']; ?></td>
                                        <td>
                                            <table class="table table-nested table-sm mb-0 w-100 small">
                                                <tr>
                                                    <td>Request Value</td>
                                                    <td class="text-center" style="width:10px">:</td>
                                                    <td class="text-end fw-semibold"><?= number_format((float) $data_req_payment['jumlah'], 2) ?></td>
                                                </tr>
                                                <tr>
                                                    <td>PPh Value</td>
                                                    <td class="text-center">:</td>
                                                    <td class="text-end text-danger"><?= number_format((float) $data_req_payment['total_pph'], 2) ?></td>
                                                </tr>
                                                <tr>
                                                    <td>Bank Charge</td>
                                                    <td class="text-center">:</td>
                                                    <td class="text-end"><?= number_format((float) $data_req_payment['admin_bank'], 2) ?></td>
                                                </tr>
                                                <tr class="table-light fw-bold">
                                                    <td>Net Payment</td>
                                                    <td class="text-center">:</td>
                                                    <td class="text-end text-success"><?= number_format($data_req_payment['jumlah'] + $data_req_payment['admin_bank'] - $data_req_payment['total_pph'], 2) ?></td>
                                                </tr>
                                            </table>
                                        </td>
                                        <td class="text-center">
                                            <a href="<?= base_url('assets/expense/' . $dtl->doc_file); ?>" target="_blank" class="text-primary"><i class="fa fa-download fa-lg"></i></a>
                                        </td>
                                        <td class="text-center">
                                            <?php if ($dtl->status == '2') : ?>
                                                <input type="checkbox" checked value="<?= $dtl->id; ?>" name="item[<?= $n; ?>][id]" class="form-check-input check_item">
                                            <?php elseif ($dtl->status == '3') : ?>
                                                <span class="badge bg-warning text-dark">Process</span>
                                            <?php elseif ($dtl->status == '4') : ?>
                                                <span class="badge bg-success">PAID</span>
                                            <?php else : ?>
                                                <span class="badge bg-light text-muted">Undefined</span>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                <?php
                                }

                            // ------------------------- TYPE TRANSPORTASI -------------------------
                            elseif ($type == 'transportasi') :
                                $gTotal += ($dtl->jumlah_kasbon + $data_req_payment['admin_bank'] - $data_req_payment['total_pph']);
                                ?>
                                <tr>
                                    <td class="text-center"><?= $n; ?></td>

                                    <td><?= $dtl->keperluan; ?></td>
                                    <td class="text-center"><?= $dtl->tgl_doc; ?></td>
                                    <td class="text-center">1</td>
                                    <td class="text-center fw-bold text-primary"><?= $data_req_payment['currency']; ?></td>
                                    <td>
                                        <table class="table table-nested table-sm mb-0 w-100 small">
                                            <tr>
                                                <td>Request Value</td>
                                                <td class="text-center" style="width:10px">:</td>
                                                <td class="text-end fw-semibold"><?= number_format((float) $dtl->jumlah_kasbon, 2) ?></td>
                                            </tr>
                                            <tr>
                                                <td>PPh Value</td>
                                                <td class="text-center">:</td>
                                                <td class="text-end text-danger"><?= number_format((float) $data_req_payment['total_pph'], 2) ?></td>
                                            </tr>
                                            <tr>
                                                <td>Bank Charge</td>
                                                <td class="text-center">:</td>
                                                <td class="text-end"><?= number_format((float) $data_req_payment['admin_bank'], 2) ?></td>
                                            </tr>
                                            <tr class="table-light fw-bold">
                                                <td>Net Payment</td>
                                                <td class="text-center">:</td>
                                                <td class="text-end text-success"><?= number_format(($dtl->jumlah_kasbon + $data_req_payment['admin_bank'] - $data_req_payment['total_pph']), 2) ?></td>
                                            </tr>
                                        </table>
                                    </td>
                                    <td class="text-center">
                                        <?php if (file_exists('./assets/expense/' . $dtl->doc_file) && $dtl->doc_file !== '') : ?>
                                            <a href="<?= base_url('assets/expense/' . $dtl->doc_file); ?>" target="_blank" class="text-primary"><i class="fa fa-download fa-lg"></i></a>
                                        <?php endif; ?>
                                    </td>
                                    <td class="text-center">
                                        <?php if ($dtl->status == '1') : ?>
                                            <input type="checkbox" checked value="<?= $dtl->id; ?>" name="item[<?= $n; ?>][id]" class="form-check-input check_item">
                                        <?php elseif ($dtl->status == '2') : ?>
                                            <span class="badge bg-warning text-dark">Process</span>
                                        <?php elseif ($dtl->status == '3') : ?>
                                            <span class="badge bg-success">PAID</span>
                                        <?php else : ?>
                                            <span class="badge bg-light text-muted">Undefined</span>
                                        <?php endif; ?>
                                    </td>
                                </tr>

                            <?php
                            // ------------------------- TYPE NON PO -------------------------
                            elseif ($type == 'nonpo') :
                                $gTotal += ($dtl->total_request + $data_req_payment['admin_bank'] - $data_req_payment['total_pph']);
                            ?>
                                <tr>
                                    <td class="text-center"><?= $n; ?></td>

                                    <td><?= $dtl->deskripsi; ?></td>
                                    <td class="text-center"><?= $dtl->tgl_pr; ?></td>
                                    <td class="text-center">1</td>
                                    <td class="text-center fw-bold text-primary"><?= $data_req_payment['currency']; ?></td>
                                    <td>
                                        <table class="table table-nested table-sm mb-0 w-100 small">
                                            <tr>
                                                <td>Request Value</td>
                                                <td class="text-center" style="width:10px">:</td>
                                                <td class="text-end fw-semibold"><?= number_format((float) $dtl->total_request, 2) ?></td>
                                            </tr>
                                            <tr>
                                                <td>PPh Value</td>
                                                <td class="text-center">:</td>
                                                <td class="text-end text-danger"><?= number_format((float) $data_req_payment['total_pph'], 2) ?></td>
                                            </tr>
                                            <tr>
                                                <td>Bank Charge</td>
                                                <td class="text-center">:</td>
                                                <td class="text-end"><?= number_format((float) $data_req_payment['admin_bank'], 2) ?></td>
                                            </tr>
                                            <tr class="table-light fw-bold">
                                                <td>Net Payment</td>
                                                <td class="text-center">:</td>
                                                <td class="text-end text-success"><?= number_format(($dtl->total_request + $data_req_payment['admin_bank'] - $data_req_payment['total_pph']), 2) ?></td>
                                            </tr>
                                        </table>
                                    </td>
                                    <td class="text-center">
                                        <?php if (file_exists('./assets/expense/' . $dtl->doc_file) && $dtl->doc_file !== '') : ?>
                                            <a href="<?= base_url('assets/expense/' . $dtl->doc_file); ?>" target="_blank" class="text-primary"><i class="fa fa-download fa-lg"></i></a>
                                        <?php endif; ?>
                                    </td>
                                    <td class="text-center">
                                        <input type="checkbox" checked value="<?= $dtl->id; ?>" name="item[<?= $n; ?>][id]" class="form-check-input check_item">
                                    </td>
                                </tr>

                            <?php
                            // ------------------------- TYPE PERIODIK -------------------------
                            elseif ($type == 'periodik') :
                                $gTotal += ($data_req_payment['jumlah'] + $data_req_payment['admin_bank'] - $data_req_payment['total_pph']);
                            ?>
                                <tr>
                                    <td class="text-center"><?= $n; ?></td>

                                    <td><?= $dtl->keterangan; ?></td>
                                    <td class="text-center"><?= $dtl->tanggal; ?></td>
                                    <td class="text-center">1</td>
                                    <td class="text-center fw-bold text-primary"><?= $data_req_payment['currency']; ?></td>
                                    <td>
                                        <table class="table table-nested table-sm mb-0 w-100 small">
                                            <tr>
                                                <td>Request Value</td>
                                                <td class="text-center" style="width:10px">:</td>
                                                <td class="text-end fw-semibold"><?= number_format((float) $data_req_payment['jumlah'], 2) ?></td>
                                            </tr>
                                            <tr>
                                                <td>PPh Value</td>
                                                <td class="text-center">:</td>
                                                <td class="text-end text-danger"><?= number_format((float) $data_req_payment['total_pph'], 2) ?></td>
                                            </tr>
                                            <tr>
                                                <td>Bank Charge</td>
                                                <td class="text-center">:</td>
                                                <td class="text-end"><?= number_format((float) $data_req_payment['admin_bank'], 2) ?></td>
                                            </tr>
                                            <tr class="table-light fw-bold">
                                                <td>Net Payment</td>
                                                <td class="text-center">:</td>
                                                <td class="text-end text-success"><?= number_format(($data_req_payment['jumlah'] + $data_req_payment['admin_bank'] - $data_req_payment['total_pph']), 2) ?></td>
                                            </tr>
                                        </table>
                                    </td>
                                    <td class="text-center">
                                        <?php if (file_exists('./assets/bayar_rutin/' . $dtl->doc_file) && $dtl->doc_file !== '') : ?>
                                            <a href="<?= base_url('assets/bayar_rutin/' . $dtl->doc_file); ?>" target="_blank" class="text-primary"><i class="fa fa-download fa-lg"></i></a>
                                        <?php endif; ?>
                                    </td>
                                    <td class="text-center">
                                        <input type="checkbox" checked value="<?= $dtl->id; ?>" name="item[<?= $n; ?>][id]" class="form-check-input check_item">
                                    </td>
                                </tr>

                            <?php
                            // ------------------------- TYPE DIRECT PAYMENT & CASH -------------------------
                            elseif ($type == 'direct_payment' || $type == 'Cash') :
                                $total_val = !empty($dtl->total_pr) ? $dtl->total_pr : (!empty($dtl->grand_total) ? $dtl->grand_total : ($data_req_payment['jumlah'] ?? 0));
                                $gTotal += $total_val;
                                $deskripsi_item = !empty($dtl->deskripsi) ? $dtl->deskripsi : ($data_req_payment['keperluan'] ?? '');
                                $tgl_item = !empty($dtl->tgl_doc) ? $dtl->tgl_doc : ($dtl->created_date ?? ($data_req_payment['tgl_doc'] ?? ''));
                            ?>
                                <tr>
                                    <td class="text-center"><?= $n; ?></td>

                                    <td><?= $deskripsi_item; ?></td>
                                    <td class="text-center"><?= $tgl_item; ?></td>
                                    <td class="text-end"><?= number_format((float) $total_val, 2) ?></td>
                                    <td class="text-center fw-bold text-primary"><?= $data_req_payment['currency'] ?? 'IDR'; ?></td>
                                    <td class="text-end fw-bold text-success"><?= number_format((float) $total_val, 2) ?></td>
                                    <td class="text-center">
                                        <?php if (!empty($data_req_payment['link_doc'])) : ?>
                                            <a href="<?= base_url('assets/expense/' . $data_req_payment['link_doc']); ?>" target="_blank" class="text-primary"><i class="fa fa-download fa-lg"></i></a>
                                        <?php else : ?>
                                            -
                                        <?php endif; ?>
                                    </td>
                                    <td class="text-center">
                                        <input type="checkbox" checked value="<?= $dtl->id ?? ($data_req_payment['ids'] ?? 0); ?>" name="item[<?= $n; ?>][id]" class="form-check-input check_item">
                                    </td>
                                </tr>
                            <?php
                            // ------------------------- TYPE INVOICE PO (DP/IMPORT/LOCAL) -------------------------
                            elseif (in_array($type, ['invoice_dp', 'invoice_import', 'invoice_local'])) :
                                $kurs_val = (float)($dtl->kurs ?? 1);
                                if ($kurs_val <= 0) $kurs_val = 1;

                                $nilai_invoice = ($type == 'invoice_dp')
                                    ? ((float)($dtl->nilai_invoice ?? 0) + (float)($dtl->nilai_ppn ?? 0)) * $kurs_val
                                    : ((float)($dtl->nilai_invoice ?? 0) + (float)($dtl->nilai_ppn ?? 0)) * $kurs_val;

                                $gTotal += $nilai_invoice;
                            ?>
                                <tr>
                                    <td class="text-center"><?= $n; ?></td>

                                    <td><?= $data_req_payment['keperluan'] ?? ($dtl->nomor_invoice ?? '-'); ?></td>
                                    <td class="text-center"><?= $dtl->invoice_date; ?></td>
                                    <td class="text-center">1</td>
                                    <td class="text-center fw-bold text-primary"><?= $dtl->currency ?? 'IDR'; ?></td>
                                    <td>
                                        <table class="table table-nested table-sm mb-0 w-100 small">
                                            <?php if ($type == 'invoice_dp') : ?>
                                                <tr>
                                                    <td>Value DP</td>
                                                    <td class="text-center" style="width:10px">:</td>
                                                    <td class="text-end fw-semibold"><?= number_format($dtl->jumlah_rupiah ?? 0, 2) ?></td>
                                                </tr>
                                            <?php else : ?>
                                                <tr>
                                                    <td>Remaining Value</td>
                                                    <td class="text-center" style="width:10px">:</td>
                                                    <td class="text-end fw-semibold"><?= number_format($dtl->nilai_invoice ?? 0, 2) ?></td>
                                                </tr>
                                            <?php endif; ?>
                                            <tr>
                                                <td>PPN</td>
                                                <td class="text-center">:</td>
                                                <td class="text-end"><?= number_format($dtl->nilai_ppn ?? 0, 2) ?></td>
                                            </tr>
                                            <tr>
                                                <td>Kurs</td>
                                                <td class="text-center">:</td>
                                                <td class="text-end"><?= number_format((float) $kurs_val, 2) ?></td>
                                            </tr>
                                            <tr class="table-light fw-bold">
                                                <td>Total (IDR)</td>
                                                <td class="text-center">:</td>
                                                <td class="text-end text-success"><?= number_format((float) $nilai_invoice, 2) ?></td>
                                            </tr>
                                        </table>
                                    </td>
                                    <td class="text-center">
                                        <?php if (!empty($dtl->file_invoice) && file_exists(FCPATH . 'uploads/invoice_dp/' . $dtl->file_invoice)) : ?>
                                            <a href="<?= base_url('uploads/invoice_dp/' . $dtl->file_invoice); ?>" target="_blank" class="text-primary"><i class="fa fa-download fa-lg"></i></a>
                                        <?php elseif (!empty($dtl->file_invoice) && file_exists(FCPATH . 'uploads/invoice_il/' . $dtl->file_invoice)) : ?>
                                            <a href="<?= base_url('uploads/invoice_il/' . $dtl->file_invoice); ?>" target="_blank" class="text-primary"><i class="fa fa-download fa-lg"></i></a>
                                        <?php else : ?>
                                            -
                                        <?php endif; ?>
                                    </td>
                                    <td class="text-center">
                                        <input type="checkbox" checked value="<?= $dtl->id; ?>" name="item[<?= $n; ?>][id]" class="form-check-input check_item">
                                    </td>
                                </tr>
                            <?php
                            // ------------------------- TYPE DOCUMENT IMPORT (ROS Payment) -------------------------
                            elseif (in_array($type, ['ros_bm', 'ros_ls', 'ros_insurance', 'ros_other_cost'])) :
                                $nilai_ros = (float)($dtl->nominal ?? 0);
                                $gTotal += $nilai_ros;
                                $label_ros = str_replace(
                                    ['ros_bm', 'ros_ls', 'ros_insurance', 'ros_other_cost'],
                                    ['BM', 'LS (Surveyor)', 'Insurance', 'Other Cost'],
                                    $type ?? ''
                                );
                            ?>
                                <tr>
                                    <td class="text-center"><?= $n; ?></td>
                                    <td><?= $label_ros; ?><?= !empty($dtl->keterangan) ? ' - ' . $dtl->keterangan : ''; ?></td>
                                    <td class="text-center"><?= $tgl_doc; ?></td>
                                    <td class="text-center">1</td>
                                    <td class="text-center fw-bold text-primary">IDR</td>
                                    <td>
                                        <table class="table table-nested table-sm mb-0 w-100 small">
                                            <tr class="fw-bold">
                                                <td>Total (IDR)</td>
                                                <td class="text-center" style="width:10px">:</td>
                                                <td class="text-end text-success"><?= number_format((float) $nilai_ros, 2) ?></td>
                                            </tr>
                                        </table>
                                        <?php if ($type === 'ros_bm'): ?>
                                            <?= $this->load->view('new_ros/bm_components', ['components' => $bm_components[$dtl->id] ?? []], true) ?>
                                        <?php endif; ?>
                                    </td>
                                    <td class="text-center">-</td>
                                    <td class="text-center">
                                        <input type="checkbox" checked value="<?= $dtl->id; ?>" name="item[<?= $n; ?>][id]" class="form-check-input check_item">
                                    </td>
                                </tr>
                    <?php
                            elseif ($type == 'refill_pettycash') :
                                $nilai_rpc = (float) ($dtl->grand_total ?? 0);
                                $gTotal += $nilai_rpc;
                            ?>
                                <tr>
                                    <td class="text-center"><?= $n; ?></td>
                                    <td><?= htmlspecialchars(($dtl->no_pencatatan ?? '') . ' - ' . ($dtl->keterangan ?? '')); ?></td>
                                    <td class="text-center"><?= $dtl->tanggal ?? $tgl_doc; ?></td>
                                    <td class="text-center">1</td>
                                    <td class="text-center fw-bold text-primary">IDR</td>
                                    <td class="text-end fw-bold text-success"><?= number_format($nilai_rpc, 2); ?></td>
                                    <td class="text-center">-</td>
                                    <td class="text-center">
                                        <input type="checkbox" checked value="<?= $dtl->id; ?>" name="item[<?= $n; ?>][id]" class="form-check-input check_item">
                                    </td>
                                </tr>
                    <?php
                            endif;
                        endforeach;
                    }  ?>
                </tbody>
                <tfoot>
                    <tr class="table-success align-middle">
                        <th colspan="5" class="text-end fw-bold">Grand Total</th>
                        <th class="text-end fw-bold text-success fs-5"><?= number_format((float) $gTotal, 2); ?></th>
                        <th colspan="2" class="text-center"></th>
                    </tr>
                </tfoot>
            </table>
        </div>

        <div class="row g-3 align-items-end">
            <div class="col-12 col-md-4">
                <div class="card border border-light shadow-sm">
                    <div class="card-header bg-light py-2 fw-bold text-dark small text-center">Info Transfer Vendor</div>
                    <div class="card-body p-0">
                        <table class="table table-sm table-borderless align-middle m-0 small">
                            <tbody>
                                <tr class="border-bottom">
                                    <td class="ps-3 py-2 text-muted">Bank</td>
                                    <td class="text-center" style="width:20px">:</td>
                                    <td class="pe-3 text-end fw-semibold"><?= $bank_id ?></td>
                                </tr>
                                <tr class="border-bottom">
                                    <td class="ps-3 py-2 text-muted">Account Number</td>
                                    <td class="text-center">:</td>
                                    <td class="pe-3 text-end fw-semibold text-primary"><?= $accnumber ?></td>
                                </tr>
                                <tr>
                                    <td class="ps-3 py-2 text-muted">Account Name</td>
                                    <td class="text-center">:</td>
                                    <td class="pe-3 text-end fw-semibold"><?= $accname ?></td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <div class="col-12 col-md-8 text-end d-flex justify-content-md-end justify-content-start gap-2">
                <a href="<?= base_url($this->uri->segment(1) . '/list_approve_checker'); ?>" class="btn btn-secondary">
                    <i class="fa fa-reply me-1"></i> Back
                </a>
                <!-- <button type="button" class="btn btn-danger" id="reject">
                    <i class="fa fa-close me-1"></i> Reject
                </button> -->
                <button type="button" class="btn btn-success" id="process">
                    <i class="fa fa-check me-1"></i> Approve & Process
                </button>
            </div>
        </div>

    </div>
</div>
<?= form_close() ?>


<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
<script type="text/javascript">
    var url_save = siteurl + 'request_payment/save_approval_checker';
    var url_reject = siteurl + 'request_payment/reject_approval';

    // Master Checkbox Logic (Check / Uncheck All)
    $(document).on('click', '.master_check', function() {
        const checked = $(this).is(':checked');
        $('.check_item').prop('checked', checked);
    });

    $(document).on('click', '.check_item', function() {
        // Hitung total checkbox item yang ada
        var total_checkbox = $('.check_item').length;
        // Hitung berapa checkbox item yang sedang di-centang
        var total_checked = $('.check_item:checked').length;

        // Jika jumlah yang dicentang sama dengan total item, set master_check jadi true (checked)
        if (total_checkbox === total_checked) {
            $('.master_check').prop('checked', true);
        } else {
            $('.master_check').prop('checked', false);
        }
    });

    // ------------------------- BUTTON APPROVE / PROCESS HANDLER -------------------------
    $(document).on('click', '#process', function(e) {
        e.preventDefault();

        if ($("#bank_coa").val() == "0") {
            Swal.fire({
                icon: 'warning',
                title: 'Warning!',
                text: 'Bank cannot be empty'
            });
            return false;
        }

        const isAnyChecked = $('.check_item').is(':checked');
        if (!isAnyChecked) {
            Swal.fire({
                icon: 'warning',
                title: 'Warning!',
                text: 'Select at least one item to Approve!'
            });
            return false;
        }

        Swal.fire({
            title: "Are you sure?",
            text: "The selected items will be approved (Approve)!",
            icon: "info",
            showCancelButton: true,
            confirmButtonText: "Yes, Approve!",
            cancelButtonText: "Cancel",
            customClass: {
                confirmButton: 'btn btn-success me-2',
                cancelButton: 'btn btn-secondary'
            },
            buttonsStyling: false
        }).then((result) => {
            if (result.isConfirmed) {
                var formdata = new FormData($('#frm_data')[0]);
                $.ajax({
                    url: url_save,
                    dataType: "json",
                    type: 'POST',
                    data: formdata,
                    processData: false,
                    contentType: false,
                    success: function(msg) {
                        if (msg['save'] == '1') {
                            Swal.fire({
                                    title: "Success!",
                                    text: "Data Approved Successfully",
                                    icon: "success",
                                    timer: 1500,
                                    showConfirmButton: false
                                })
                                .then(() => {
                                    location.href = siteurl + active_controller + 'list_approve_checker';
                                });
                        } else {
                            Swal.fire({
                                title: "Failed!",
                                text: msg.pesan || "Data Failed to Approve",
                                icon: "error"
                            });
                        }
                    },
                    error: function() {
                        Swal.fire({
                            title: "Failed!",
                            text: "Failed to process data via AJAX",
                            icon: "error"
                        });
                    }
                });
            }
        });
    });

    // ------------------------- BUTTON REJECT HANDLER -------------------------
    $(document).on('click', '#reject', function(e) {
        e.preventDefault();

        const isAnyChecked = $('.check_item').is(':checked');
        var reject_reason = $('.reject_reason').val().trim();

        if (!isAnyChecked || reject_reason === '') {
            Swal.fire({
                icon: 'warning',
                title: 'Warning!',
                text: 'Make sure you tick the items and fill in the Reject Reason field!'
            });
            return false;
        }

        Swal.fire({
            title: "Are you sure?",
            text: "The selected items will be rejected (Reject)!",
            icon: "warning",
            showCancelButton: true,
            confirmButtonText: "Yes, Reject!",
            cancelButtonText: "Cancel",
            customClass: {
                confirmButton: 'btn btn-danger me-2',
                cancelButton: 'btn btn-secondary'
            },
            buttonsStyling: false
        }).then((result) => {
            if (result.isConfirmed) {
                var formdata = new FormData($('#frm_data')[0]);
                $.ajax({
                    url: url_reject,
                    dataType: "json",
                    type: 'POST',
                    data: formdata,
                    processData: false,
                    contentType: false,
                    success: function(msg) {
                        if (msg['save'] == '1') {
                            Swal.fire({
                                    title: "Success!",
                                    text: "Data Rejected Successfully",
                                    icon: "success",
                                    timer: 1500,
                                    showConfirmButton: false
                                })
                                .then(() => {
                                    location.href = siteurl + active_controller + 'list_approve_checker';
                                });
                        } else {
                            Swal.fire({
                                title: "Failed!",
                                text: "Data Failed to Reject",
                                icon: "error"
                            });
                        }
                    },
                    error: function() {
                        Swal.fire({
                            title: "Failed!",
                            text: "Failed to process rejection data via AJAX",
                            icon: "error"
                        });
                    }
                });
            }
        });
    });
</script>