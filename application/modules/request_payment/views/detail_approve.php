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
	.table thead th {
		background-color: #f8f9fa !important;
		color: #333 !important;
		vertical-align: middle;
		font-weight: 600;
	}

	.inner-sub-table td {
		padding: 0.25rem 0;
		border: none !important;
		background: transparent !important;
	}
</style>

<div id="alert_edit" class="alert alert-success alert-dismissible fade show" role="alert" style="display: none;"></div>
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/sweetalert2@11/dist/sweetalert2.min.css">

<?= form_open($this->uri->uri_string(), array('id' => 'frm_data', 'name' => 'frm_data', 'role' => 'form')); ?>

<input type="hidden" name="id" value="<?= $header->id; ?>">
<input type="hidden" name="req_payment_id" value="<?= $data_req_payment['id'] ?? ''; ?>">
<input type="hidden" name="tipe" value="<?= $type; ?>">
<input type="hidden" name="tingkat_approval" value="2">
<?php if (in_array($type, ['invoice_dp', 'invoice_import', 'invoice_local', 'ros_bm', 'ros_ls', 'ros_insurance', 'ros_other_cost'])) : ?>
	<input type="hidden" name="no_doc" value="<?= $no_doc; ?>">
<?php endif; ?>

<div class="row g-3 mb-4">
	<div class="col-12 col-md-6">
		<div class="card h-100 border-0 shadow-sm">
			<div class="card-body">
				<h6 class="fw-bold text-secondary mb-3 border-bottom pb-2"><i class="fa fa-file-text me-2"></i>Document Detail</h6>

				<div class="mb-3">
					<label class="form-label fw-semibold small text-muted">Document Number</label>
					<?php if (in_array($type, ['invoice_dp', 'invoice_import', 'invoice_local', 'ros_bm', 'ros_ls', 'ros_insurance', 'ros_other_cost'])) : ?>
						<input type="text" class="form-control bg-light" readonly value="<?= $no_surat ?: $no_doc; ?>">
					<?php else : ?>
						<input type="text" name="no_doc" class="form-control bg-light" readonly value="<?= $no_doc; ?>">
					<?php endif; ?>
				</div>

				<div class="mb-3">
					<label class="form-label fw-semibold small text-muted">Description / Purpose</label>
					<input type="text" name="informasi" class="form-control bg-light" readonly value="<?= ($keterangan) ?: ''; ?>">
				</div>

				<!-- <div class="row g-2">
					<div class="col-6">
						<label class="form-label fw-semibold small text-muted">Bank Admin Fee</label>
						<input type="text" name="admin_bank" class="form-control bg-light text-end" readonly value="<?= number_format(($data_req_payment['admin_bank']), 2) ?>">
					</div>
					<div class="col-6">
						<label class="form-label fw-semibold small text-muted">Document Link</label>
						<div class="d-block">
							<?php if (!empty($data_req_payment['link_doc']) && file_exists('./assets/expense/' . $data_req_payment['link_doc'])) : ?>
								<a href="<?= base_url('assets/expense/' . $data_req_payment['link_doc']) ?>" class="btn btn-primary btn-sm w-100 h-100 d-flex align-items-center justify-content-center" target="_blank">
									<i class="fa fa-download me-2"></i> Download Lampiran
								</a>
							<?php else : ?>
								<span class="text-muted small d-block pt-2">No files</span>
							<?php endif; ?>
						</div>
					</div>
				</div> -->
			</div>
		</div>
	</div>

	<div class="col-12 col-md-6">
		<div class="card h-100 border-0 shadow-sm">
			<div class="card-body d-flex flex-column justify-content-between">
				<div>
					<h6 class="fw-bold text-secondary mb-3 border-bottom pb-2"><i class="fa fa-info-circle me-2"></i>Additional Information</h6>

					<div class="row g-2 mb-3">
						<div class="col-6">
							<label class="form-label fw-semibold small text-muted">Source Bank Name</label>
							<input type="text" class="form-control bg-light" readonly value="<?= $data_req_payment['bank_name']; ?>">
						</div>
						<div class="col-6">
							<label class="form-label fw-semibold small text-muted">Document Date</label>
							<input type="text" class="form-control bg-light" readonly value="<?= $tgl_doc; ?>">
						</div>
					</div>
				</div>
			</div>
		</div>
	</div>
</div>

<div class="card border-0 shadow-sm mb-4">
	<div class="card-body">
		<div class="table-responsive">
			<table id="mytabledata" class="table table-striped table-hover table-bordered align-middle mb-0">
				<thead class="text-center">
					<tr>
						<th style="width: 4%;">#</th>
						<th>Goods / Services</th>
						<th style="width: 12%;">Transaction Date</th>
						<th style="width: 6%;">Qty</th>
						<th style="width: 8%;">Currency</th>
						<th style="width: 35%;">Payment Amount Details</th>
						<th style="width: 8%;">File</th>
						<th style="width: 8%;">
							<div class="form-check d-flex justify-content-center m-0">
								<input class="form-check-input master_check" type="checkbox" id="checkAll" checked>
								<label class="form-check-label small ms-1 fw-bold" for="checkAll">Select</label>
							</div>
						</th>
					</tr>
				</thead>
				<tbody>
					<?php
					if (!empty($details)) {
						$n = $gTotal = 0;
						foreach ($details as $dtl) : $n++;
							$coa = (isset($dtl->coa)) ? $dtl->coa : '';
							$nm_coa = (isset($list_coa[$coa]) && $coa !== '') ? $list_coa[$coa] : '';

							// TIPE 1: EXPENSE
							if ($type == 'expense') :
								$harga = $dtl->harga;
								if (isset($dtl->id_kasbon) && $dtl->id_kasbon !== '') {
									$harga = $dtl->kasbon * -1;
								}
								$gTotal += ($data_req_payment['jumlah'] + $data_req_payment['admin_bank'] - $data_req_payment['total_pph']);
					?>
								<tr>
									<td class="text-center"><?= $n; ?></td>

									<td><?= $dtl->deskripsi; ?> <?= (isset($dtl->id_kasbon) && $dtl->id_kasbon !== '') ? "<span class='badge bg-warning text-dark'>Cash Advance</span>" : null ?></td>
									<td class="text-center"><?= $dtl->tanggal; ?></td>
									<td class="text-center"><?= $dtl->qty; ?></td>
									<td class="text-center small"><?= $data_req_payment['currency']; ?></td>
									<td>
										<table class="w-100 inner-sub-table small">
											<tr>
												<td>Request</td>
												<td class="text-end fw-semibold"><?= number_format((float) $data_req_payment['jumlah'], 2) ?></td>
											</tr>
											<tr>
												<td>PPh Value</td>
												<td class="text-end text-danger">- <?= number_format((float) $data_req_payment['total_pph'], 2) ?></td>
											</tr>
											<tr>
												<td>Bank Charge</td>
												<td class="text-end text-muted">+ <?= number_format((float) $data_req_payment['admin_bank'], 2) ?></td>
											</tr>
											<tr class="border-top">
												<td><b>Net Payment</b></td>
												<td class="text-end fw-bold text-success"><?= number_format(($data_req_payment['jumlah'] + $data_req_payment['admin_bank'] - $data_req_payment['total_pph']), 2) ?></td>
											</tr>
										</table>
									</td>
									<td class="text-center">
										<?php
										$get_ros = $this->db->get_where('tr_ros', ['id' => $dtl->no_doc])->row_array();
										$get_invoice = $this->db->get_where('tr_invoice_po', ['id' => $dtl->no_doc])->row_array();
										if (!empty($get_ros) && file_exists($get_ros['link_doc'])) {
											echo '<a href="' . base_url('./' . $get_ros['link_doc']) . '" class="btn btn-sm btn-outline-primary" target="_blank"><i class="fa fa-download"></i></a>';
										} else if (!empty($get_invoice) && file_exists($get_invoice['link_doc'])) {
											echo '<a href="' . base_url('./' . $get_invoice['link_doc']) . '" class="btn btn-sm btn-outline-primary" target="_blank"><i class="fa fa-download"></i></a>';
										} else if (file_exists('./assets/expense/' . $dtl->doc_file) && $dtl->doc_file !== '') {
											echo '<a href="' . base_url('./assets/expense/') . $dtl->doc_file . '" class="btn btn-sm btn-outline-primary" target="_blank"><i class="fa fa-download"></i></a>';
										} else {
											echo '-';
										}
										?>
									</td>
									<td class="text-center">
										<input type="checkbox" checked value="<?= $dtl->id; ?>" name="item[<?= $n; ?>][id]" class="form-check-input check_item">
									</td>
								</tr>

								<?php elseif ($type == 'kasbon') :
								if ($kasbon_pr == '1') { ?>
									<tr>
										<td class="text-center"><?= $n; ?></td>

										<td><?= $dtl->keperluan; ?></td>
										<td class="text-center"><?= $dtl->tgl_doc; ?></td>
										<td class="text-center">-</td>
										<td class="text-center small"><?= $data_req_payment['currency']; ?></td>

										<td class="text-center"><a href="<?= base_url('assets/expense/') . $dtl->doc_file; ?>" class="btn btn-sm btn-outline-primary" target="_blank"><i class="fa fa-download"></i></a></td>
										<td class="text-center">
											<?php if ($dtl->status == '2') : ?>
												<input type="checkbox" checked value="<?= $dtl->id; ?>" name="item[<?= $n; ?>][id]" class="form-check-input check_item">
											<?php elseif ($dtl->status == '3') : ?><span class="badge bg-warning text-dark">Process</span>
											<?php elseif ($dtl->status == '4') : ?><span class="badge bg-success">PAID</span>
											<?php else : ?><span class="badge bg-secondary">Undefined</span><?php endif; ?>
										</td>
									</tr>
									<?php foreach ($data_detail_pr_kasbon as $detail_kasbon_pr) : ?>
										<tr class="table-light">
											<td></td>
											<td></td>
											<td><small class="text-muted"><i class="fa fa-caret-right me-1"></i> <?= $detail_kasbon_pr->nm_material ?></small></td>
											<td></td>
											<td class="text-center"><?= number_format((float) $detail_kasbon_pr->qty) ?></td>
											<td class="text-center small"><?= $data_req_payment['currency'] ?></td>
											<td>
												<table class="w-100 inner-sub-table small">
													<tr>
														<td>Price</td>
														<td class="text-end"><?= number_format((float) $detail_kasbon_pr->total_harga) ?></td>
													</tr>
													<tr>
														<td>Admin Bank</td>
														<td class="text-end text-muted">+ <?= number_format((float) $data_req_payment['admin_bank']) ?></td>
													</tr>
												</table>
											</td>
											<td></td>
											<td></td>
										</tr>
									<?php $gTotal += $detail_kasbon_pr->total_harga;
									endforeach; ?>
								<?php } else {
									$gTotal += ($dtl->jumlah_kasbon + $data_req_payment['admin_bank'] - $data_req_payment['total_pph']); ?>
									<tr>
										<td class="text-center"><?= $n; ?></td>

										<td><?= $dtl->keperluan; ?></td>
										<td class="text-center"><?= $dtl->tgl_doc; ?></td>
										<td class="text-center">1</td>
										<td class="text-center small"><?= $data_req_payment['currency']; ?></td>
										<td>
											<table class="w-100 inner-sub-table small">
												<tr>
													<td>Request</td>
													<td class="text-end fw-semibold"><?= number_format((float) $data_req_payment['jumlah'], 2) ?></td>
												</tr>
												<tr>
													<td>PPh Value</td>
													<td class="text-end text-danger">- <?= number_format((float) $data_req_payment['total_pph'], 2) ?></td>
												</tr>
												<tr>
													<td>Bank Charge</td>
													<td class="text-end text-muted">+ <?= number_format((float) $data_req_payment['admin_bank'], 2) ?></td>
												</tr>
												<tr class="border-top">
													<td><b>Net Payment</b></td>
													<td class="text-end fw-bold text-success"><?= number_format(($data_req_payment['jumlah'] + $data_req_payment['admin_bank'] - $data_req_payment['total_pph']), 2) ?></td>
												</tr>
											</table>
										</td>
										<td class="text-center"><a href="<?= base_url('assets/expense/') . $dtl->doc_file; ?>" class="btn btn-sm btn-outline-primary" target="_blank"><i class="fa fa-download"></i></a></td>
										<td class="text-center">
											<?php if ($dtl->status == '2') : ?>
												<input type="checkbox" checked value="<?= $dtl->id; ?>" name="item[<?= $n; ?>][id]" class="form-check-input check_item">
											<?php elseif ($dtl->status == '3') : ?><span class="badge bg-warning text-dark">Process</span>
											<?php elseif ($dtl->status == '4') : ?><span class="badge bg-success">PAID</span>
											<?php else : ?><span class="badge bg-secondary">Undefined</span><?php endif; ?>
										</td>
									</tr>
								<?php } ?>

							<?php elseif ($type == 'transportasi') :
								$gTotal += ($dtl->jumlah_kasbon + $data_req_payment['admin_bank'] - $data_req_payment['total_pph']); ?>
								<tr>
									<td class="text-center"><?= $n; ?></td>
									<td class="text-muted text-center small">-</td>
									<td><?= $dtl->keperluan; ?></td>
									<td class="text-center"><?= $dtl->tgl_doc; ?></td>
									<td class="text-center">1</td>
									<td class="text-center small"><?= $data_req_payment['currency']; ?></td>
									<td>
										<table class="w-100 inner-sub-table small">
											<tr>
												<td>Request Value</td>
												<td class="text-end fw-semibold"><?= number_format((float) $dtl->jumlah_kasbon, 2) ?></td>
											</tr>
											<tr>
												<td>PPh Value</td>
												<td class="text-end text-danger">- <?= number_format((float) $data_req_payment['total_pph'], 2) ?></td>
											</tr>
											<tr>
												<td>Bank Charge</td>
												<td class="text-end text-muted">+ <?= number_format((float) $data_req_payment['admin_bank'], 2) ?></td>
											</tr>
											<tr class="border-top">
												<td><b>Net Payment</b></td>
												<td class="text-end fw-bold text-success"><?= number_format(($dtl->jumlah_kasbon + $data_req_payment['admin_bank'] - $data_req_payment['total_pph']), 2) ?></td>
											</tr>
										</table>
									</td>
									<td class="text-center">
										<?php if (file_exists('./assets/expense/' . $dtl->doc_file) && $dtl->doc_file !== '') : ?>
											<a href="<?= base_url('./assets/expense/') . $dtl->doc_file; ?>" class="btn btn-sm btn-outline-primary" target="_blank"><i class="fa fa-download"></i></a>
										<?php else: echo '-';
										endif; ?>
									</td>
									<td class="text-center">
										<?php if ($dtl->status == '1') : ?>
											<input type="checkbox" checked value="<?= $dtl->id; ?>" name="item[<?= $n; ?>][id]" class="form-check-input check_item">
										<?php elseif ($dtl->status == '2') : ?><span class="badge bg-warning text-dark">Process</span>
										<?php elseif ($dtl->status == '3') : ?><span class="badge bg-success">PAID</span>
										<?php else : ?><span class="badge bg-secondary">Undefined</span><?php endif; ?>
									</td>
								</tr>

							<?php elseif ($type == 'nonpo') :
								$gTotal += ($dtl->total_request + $data_req_payment['admin_bank'] - $data_req_payment['total_pph']); ?>
								<tr>
									<td class="text-center"><?= $n; ?></td>

									<td><?= $dtl->deskripsi; ?></td>
									<td class="text-center"><?= $dtl->tgl_pr; ?></td>
									<td class="text-center">1</td>
									<td class="text-center small"><?= $data_req_payment['currency']; ?></td>
									<td>
										<table class="w-100 inner-sub-table small">
											<tr>
												<td>Request Value</td>
												<td class="text-end fw-semibold"><?= number_format((float) $dtl->total_request, 2) ?></td>
											</tr>
											<tr>
												<td>PPh Value</td>
												<td class="text-end text-danger">- <?= number_format((float) $data_req_payment['total_pph'], 2) ?></td>
											</tr>
											<tr>
												<td>Bank Charge</td>
												<td class="text-end text-muted">+ <?= number_format((float) $data_req_payment['admin_bank'], 2) ?></td>
											</tr>
											<tr class="border-top">
												<td><b>Net Payment</b></td>
												<td class="text-end fw-bold text-success"><?= number_format(($dtl->total_request + $data_req_payment['admin_bank'] - $data_req_payment['total_pph']), 2) ?></td>
											</tr>
										</table>
									</td>
									<td class="text-center">
										<?php if (file_exists('./assets/expense/' . $dtl->doc_file) && $dtl->doc_file !== '') : ?>
											<a href="<?= base_url('./assets/expense/') . $dtl->doc_file; ?>" class="btn btn-sm btn-outline-primary" target="_blank"><i class="fa fa-download"></i></a>
										<?php else: echo '-';
										endif; ?>
									</td>
									<td class="text-center">
										<input type="checkbox" checked value="<?= $dtl->id; ?>" name="item[<?= $n; ?>][id]" class="form-check-input check_item">
									</td>
								</tr>

							<?php elseif ($type == 'periodik') :
								$gTotal += ($data_req_payment['jumlah'] + $data_req_payment['admin_bank'] - $data_req_payment['total_pph']); ?>
								<tr>
									<td class="text-center"><?= $n; ?></td>

									<td><?= $dtl->keterangan; ?></td>
									<td class="text-center"><?= $dtl->tanggal; ?></td>
									<td class="text-center">1</td>
									<td class="text-center small"><?= $data_req_payment['currency']; ?></td>
									<td>
										<table class="w-100 inner-sub-table small">
											<tr>
												<td>Request Value</td>
												<td class="text-end fw-semibold"><?= number_format((float) $data_req_payment['jumlah'], 2) ?></td>
											</tr>
											<tr>
												<td>PPh Value</td>
												<td class="text-end text-danger">- <?= number_format((float) $data_req_payment['total_pph'], 2) ?></td>
											</tr>
											<tr>
												<td>Bank Charge</td>
												<td class="text-end text-muted">+ <?= number_format((float) $data_req_payment['admin_bank'], 2) ?></td>
											</tr>
											<tr class="border-top">
												<td><b>Net Payment</b></td>
												<td class="text-end fw-bold text-success"><?= number_format(($data_req_payment['jumlah'] + $data_req_payment['admin_bank'] - $data_req_payment['total_pph']), 2) ?></td>
											</tr>
										</table>
									</td>
									<td class="text-center">
										<?php if (file_exists('./assets/bayar_rutin/' . $dtl->doc_file) && $dtl->doc_file !== '') : ?>
											<a href="<?= base_url('./assets/bayar_rutin/') . $dtl->doc_file; ?>" class="btn btn-sm btn-outline-primary" target="_blank"><i class="fa fa-download"></i></a>
										<?php else: echo '-';
										endif; ?>
									</td>
									<td class="text-center">
										<input type="checkbox" checked value="<?= $dtl->id; ?>" name="item[<?= $n; ?>][id]" class="form-check-input check_item">
									</td>
								</tr>
							<?php endif;

							// TIPE 6: DIRECT PAYMENT & CASH
							if ($type == 'direct_payment' || $type == 'Cash') {
								$total_val = !empty($dtl->total_pr) ? $dtl->total_pr : (!empty($dtl->grand_total) ? $dtl->grand_total : ($data_req_payment['jumlah'] ?? 0));
								$gTotal += ($total_val + ($data_req_payment['admin_bank'] ?? 0) - ($data_req_payment['total_pph'] ?? 0));
								$deskripsi_item = !empty($dtl->deskripsi) ? $dtl->deskripsi : ($data_req_payment['keperluan'] ?? '');
								$tgl_item = !empty($dtl->tgl_doc) ? $dtl->tgl_doc : (!empty($dtl->created_date) ? date('Y-m-d', strtotime((string) $dtl->created_date)) : ($data_req_payment['tgl_doc'] ?? ''));
							?>
								<tr>
									<td class="text-center"><?= $n; ?></td>

									<td><?= $deskripsi_item; ?></td>
									<td class="text-center"><?= $tgl_item; ?></td>
									<td class="text-center">1</td>
									<td class="text-center small"><?= $data_req_payment['currency'] ?? 'IDR'; ?></td>
									<td>
										<table class="w-100 inner-sub-table small">
											<tr>
												<td>Request</td>
												<td class="text-end fw-semibold"><?= number_format((float) $total_val, 2) ?></td>
											</tr>
											<tr>
												<td>PPh Value</td>
												<td class="text-end text-danger">- <?= number_format($data_req_payment['total_pph'] ?? 0, 2) ?></td>
											</tr>
											<tr>
												<td>Bank Charge</td>
												<td class="text-end text-muted">+ <?= number_format($data_req_payment['admin_bank'] ?? 0, 2) ?></td>
											</tr>
											<tr class="border-top">
												<td><b>Net Payment</b></td>
												<td class="text-end fw-bold text-success"><?= number_format(($total_val + ($data_req_payment['admin_bank'] ?? 0) - ($data_req_payment['total_pph'] ?? 0)), 2) ?></td>
											</tr>
										</table>
									</td>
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
							}

							// TIPE 7: INVOICE PO (DP/IMPORT/LOCAL)
							if (in_array($type, ['invoice_dp', 'invoice_import', 'invoice_local'])) {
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
									<td class="text-center small"><?= $dtl->currency ?? 'IDR'; ?></td>
									<td>
										<table class="table table-sm mb-0 w-100 small inner-sub-table">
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
													<td class="text-end fw-semibold"><?= number_format($dtl->value_ros_by_po ?? 0, 2) ?></td>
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
											<tr class="fw-bold">
												<td>Total (IDR)</td>
												<td class="text-center">:</td>
												<td class="text-end text-success"><?= number_format((float) $nilai_invoice, 2) ?></td>
											</tr>
										</table>
									</td>
									<td class="text-center">
										<?php if (!empty($dtl->file_invoice)) : ?>
											<?php
											$file_path_dp = FCPATH . 'uploads/invoice_dp/' . $dtl->file_invoice;
											$file_path_il = FCPATH . 'uploads/invoice_il/' . $dtl->file_invoice;
											if (file_exists($file_path_dp)) : ?>
												<a href="<?= base_url('uploads/invoice_dp/' . $dtl->file_invoice); ?>" target="_blank" class="btn btn-sm btn-outline-primary"><i class="fa fa-download"></i></a>
											<?php elseif (file_exists($file_path_il)) : ?>
												<a href="<?= base_url('uploads/invoice_il/' . $dtl->file_invoice); ?>" target="_blank" class="btn btn-sm btn-outline-primary"><i class="fa fa-download"></i></a>
											<?php else : ?>
												-
											<?php endif; ?>
										<?php else : ?>
											-
										<?php endif; ?>
									</td>
									<td class="text-center">
										<input type="checkbox" checked value="<?= $dtl->id; ?>" name="item[<?= $n; ?>][id]" class="form-check-input check_item">
									</td>
								</tr>
							<?php }

							// TIPE 8: DOCUMENT IMPORT (ROS Payment: BM/LS/Insurance/Other Cost)
							if (in_array($type, ['ros_bm', 'ros_ls', 'ros_insurance', 'ros_other_cost'])) {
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
									<td class="text-center small">IDR</td>
									<td>
										<table class="table table-sm mb-0 w-100 small inner-sub-table">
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
							<?php }
							if ($type == 'refill_pettycash') {
								$nilai_rpc = (float) ($dtl->grand_total ?? 0);
								$gTotal += $nilai_rpc;
							?>
								<tr>
									<td class="text-center"><?= $n; ?></td>
									<td><?= htmlspecialchars(($dtl->no_pencatatan ?? '') . ' - ' . ($dtl->keterangan ?? '')); ?></td>
									<td class="text-center"><?= $dtl->tanggal ?? $tgl_doc; ?></td>
									<td class="text-center">1</td>
									<td class="text-center small">IDR</td>
									<td class="text-end fw-semibold text-success"><?= number_format($nilai_rpc, 2); ?></td>
									<td class="text-center">-</td>
									<td class="text-center">
										<input type="checkbox" checked value="<?= $dtl->id; ?>" name="item[<?= $n; ?>][id]" class="form-check-input check_item">
									</td>
								</tr>
					<?php }
						endforeach;
					}  ?>
				</tbody>
				<tfoot>
					<tr class="table-primary align-middle fw-bold">
						<td colspan="5" class="text-end text-uppercase fs-6">Grand Total :</td>
						<td class="text-end fs-5"><?= number_format((float) $gTotal, 2); ?></td>
						<td colspan="2"></td>
					</tr>
				</tfoot>
			</table>
		</div>
	</div>
</div>

<div class="row g-3">
	<div class="col-12 col-md-5">
		<div class="card border-0 shadow-sm">
			<div class="card-body p-3">
				<span class="d-block fw-bold text-dark mb-2 small"><i class="fa fa-university me-1"></i> Informasi Rekening Penerima Transfer :</span>
				<table class="table table-sm table-bordered m-0 small align-middle">
					<tr>
						<td class="bg-light text-muted fw-semibold ps-2" style="width: 35%;">Bank Name</td>
						<td class="ps-2 fw-bold"><?= $bank_id ?></td>
					</tr>
					<tr>
						<td class="bg-light text-muted fw-semibold ps-2">Account Number</td>
						<td class="ps-2 fw-mono text-primary"><?= $accnumber ?></td>
					</tr>
					<tr>
						<td class="bg-light text-muted fw-semibold ps-2">Account Owner Name</td>
						<td class="ps-2"><?= $accname ?></td>
					</tr>
				</table>
			</div>
		</div>
	</div>

	<div class="col-12 col-md-7 d-flex align-items-end justify-content-end gap-2 mb-4">
		<a href="<?= base_url($this->uri->segment(1) . '/list_approve_management'); ?>" class="btn btn-secondary px-3"><i class="fa fa-reply me-1"></i> Back</a>
		<!-- <button type="button" class="btn btn-danger px-3" id="reject"><i class="fa fa-close me-1"></i> Reject</button> -->
		<button type="button" class="btn btn-success px-4" id="process"><i class="fa fa-save me-1"></i> Approve</button>
	</div>
</div>

<?= form_close() ?>

<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
<script src="<?= base_url('assets/js/number-divider.min.js') ?>"></script>
<script type="text/javascript">
	var url_save = siteurl + 'request_payment/save_approval';
	var url_reject = siteurl + 'request_payment/reject_approval';

	if (typeof $.fn.divide !== 'undefined') {
		$('.divide').divide();
	}

	// Event Handler Master Checkbox (Pilih Semua)
	$(document).on('click', '.master_check', function() {
		$('.check_item').prop('checked', $(this).is(':checked'));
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

	// Validasi & Eksekusi Aksi APPROVE (PROCESS)
	$(document).on('click', '#process', function(e) {
		if ($("#bank_coa").val() == "0") {
			Swal.fire({
				icon: 'warning',
				title: 'Attention!',
				text: 'Bank cannot be empty'
			});
			return false;
		}

		if (!$('.check_item').is(':checked')) {
			Swal.fire({
				icon: 'warning',
				title: 'Select Items!',
				text: 'Please select at least one item to approve!'
			});
			return false;
		}

		Swal.fire({
			title: 'Are you sure?',
			text: 'All selected items will be approved in the system!',
			icon: 'info',
			showCancelButton: true,
			confirmButtonColor: '#198754',
			confirmButtonText: 'Yes, Approve!',
			cancelButtonText: 'Cancel'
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
								icon: 'success',
								title: 'Success!',
								text: 'Request data approved successfully',
								timer: 1500,
								showConfirmButton: false
							});
							window.location.href = siteurl + active_controller + 'list_approve_management';
						} else {
							Swal.fire({
								icon: 'error',
								title: 'Failed!',
								text: msg.pesan || 'The system failed to approve the request.'
							});
						}
					},
					error: function() {
						Swal.fire({
							icon: 'error',
							title: 'Error AJAX!',
							text: 'Failed to contact the server, please contact the IT team.'
						});
					}
				});
			}
		});
	});

	// Validasi & Eksekusi Aksi REJECT
	$(document).on('click', '#reject', function(e) {
		if (!$('.check_item').is(':checked')) {
			Swal.fire({
				icon: 'warning',
				title: 'Select Items!',
				text: 'Please select at least one item to reject!'
			});
			return false;
		}

		var reject_reason = $.trim($('.reject_reason').val());
		if (reject_reason === '') {
			Swal.fire({
				icon: 'warning',
				title: 'Reason Is Empty!',
				text: 'The Rejection Reason field is required to reject data!'
			});
			$('.reject_reason').focus();
			return false;
		}

		Swal.fire({
			title: 'Are You Sure You Want to Reject?',
			text: 'The selected items will be returned with status rejected!',
			icon: 'warning',
			showCancelButton: true,
			confirmButtonColor: '#dc3545',
			confirmButtonText: 'Yes, Reject!',
			cancelButtonText: 'Cancel'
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
								icon: 'success',
								title: 'Success!',
								text: 'The request data has been rejected.',
								timer: 1500,
								showConfirmButton: false
							});
							window.location.href = siteurl + active_controller + 'list_approve_management';
						} else {
							Swal.fire({
								icon: 'error',
								title: 'Failed!',
								text: 'Failed to process the rejection.'
							});
						}
					},
					error: function() {
						Swal.fire({
							icon: 'error',
							title: 'Error AJAX!',
							text: 'Failed to process the request on the server.'
						});
					}
				});
			}
		});
	});
</script>