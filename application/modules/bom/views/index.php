<?php defined('BASEPATH') || exit('No direct script access allowed'); ?>

<?php if ($this->session->flashdata('success')): ?>
    <div class="alert alert-success alert-dismissible fade show" role="alert">
        <i class="fa fa-check-circle me-1"></i> <?= $this->session->flashdata('success') ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
    </div>
<?php endif; ?>
<?php if ($this->session->flashdata('error')): ?>
    <div class="alert alert-danger alert-dismissible fade show" role="alert">
        <i class="fa fa-exclamation-triangle me-1"></i> <?= $this->session->flashdata('error') ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
    </div>
<?php endif; ?>

<div class="card shadow-sm border-0">
    <div class="card-header bg-white d-flex justify-content-between align-items-center py-3">
        <h5 class="mb-0 fw-bold text-dark">
            <i class="fa fa-sitemap text-primary me-2"></i> Daftar BOM (Bill of Material)
        </h5>
        <div class="d-flex gap-2 flex-wrap">
            <button type="button" id="btn-sync-product-names" class="btn btn-primary">
                <i class="fa fa-sync me-1"></i> Sync Product Names
            </button>
            <a href="<?= base_url('bom/add') ?>" class="btn btn-success">
                <i class="fa fa-plus me-1"></i> Create New BOM
            </a>
        </div>
    </div>
    <div class="card-body">
        <div class="table-responsive">
            <table id="tbl-bom" class="table table-bordered table-striped table-hover align-middle w-100">
                <thead class="table-light">
                    <tr>
                        <th class="text-center" width="50">No</th>
                        <th width="180">Product Code</th>
                        <th>Product Name</th>
                        <th class="text-center" width="160">Variant Count</th>
                        <th class="text-center" width="180">Latest Update</th>
                        <th class="text-center no-sort" width="140">Aksi</th>
                    </tr>
                </thead>
                <tbody></tbody>
            </table>
        </div>
    </div>
</div>

<script src="<?= base_url('assets/plugins/datatables/jquery.dataTables.min.js') ?>"></script>
<script src="<?= base_url('assets/plugins/datatables/dataTables.bootstrap.min.js') ?>"></script>
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/sweetalert2@11/dist/sweetalert2.min.css">
<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11/dist/sweetalert2.all.min.js"></script>

<script>
$(document).ready(function () {
    $('#tbl-bom').DataTable({
        processing: true,
        serverSide: true,
        stateSave: true,
        autoWidth: false,
        destroy: true,
        responsive: true,
        aaSorting: [[4, 'desc']],
        columnDefs: [{ targets: 'no-sort', orderable: false }],
        sPaginationType: 'simple_numbers',
        iDisplayLength: 10,
        aLengthMenu: [[10, 25, 50, 100], [10, 25, 50, 100]],
        ajax: {
            url: siteurl + 'bom/data_side_bom',
            type: 'POST',
            cache: false
        }
    });

    $('#btn-sync-product-names').on('click', function () {
        var $button = $(this);
        Swal.fire({
            title: 'Sync Product Names?',
            text: 'Update the product names in all active BOMs to match Product Master.',
            icon: 'question',
            showCancelButton: true,
            confirmButtonText: 'Yes, Sync'
        }).then(function(result) {
            if (!result.isConfirmed) return;
            $button.prop('disabled', true);
            $.ajax({
                url: siteurl + 'bom/sync_product_names',
                type: 'POST',
                dataType: 'json',
                success: function(res) {
                    if (res.success) {
                        Swal.fire({icon: 'success', title: 'Success', text: res.message, timer: 1500, showConfirmButton: false});
                        $('#tbl-bom').DataTable().ajax.reload(null, false);
                    } else {
                        Swal.fire('Failed', res.message, 'error');
                    }
                },
                error: function() { Swal.fire('Error', 'Failed to synchronize product names.', 'error'); },
                complete: function() { $button.prop('disabled', false); }
            });
        });
    });

    // Delete BOM
    $(document).on('click', '.btn-delete-bom', function () {
        var id = $(this).data('id');
        Swal.fire({
            title: 'Delete BOM?',
            text: 'The BOM and all material variants of this product will be deleted.',
            icon: 'warning',
            showCancelButton: true,
            confirmButtonColor: '#dc3545',
            confirmButtonText: 'Yes, Delete',
            cancelButtonText: 'Cancel'
        }).then(function (result) {
            if (!result.isConfirmed) return;
            $.ajax({
                url: siteurl + 'bom/delete_bom',
                type: 'POST',
                dataType: 'json',
                data: { id: id },
                success: function (res) {
                    if (res.success) {
                        Swal.fire({ title: 'Success!', text: 'BOM deleted successfully.', icon: 'success', timer: 1500, showConfirmButton: false })
                            .then(function () { $('#tbl-bom').DataTable().ajax.reload(); });
                    } else {
                        Swal.fire({ title: 'Failed!', text: res.message || 'An error occurred.', icon: 'error', confirmButtonText: 'OK' });
                    }
                },
                error: function (xhr) {
                    Swal.fire({ title: 'Error!', text: 'Request failed: ' + xhr.status, icon: 'error', confirmButtonText: 'OK' });
                }
            });
        });
    });
});
</script>
