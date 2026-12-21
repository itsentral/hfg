<?php
$ENABLE_ADD     = has_permission('Product_Master.Add');
$ENABLE_MANAGE  = has_permission('Product_Master.Manage');
$ENABLE_VIEW    = has_permission('Product_Master.View');
$ENABLE_DELETE  = has_permission('Product_Master.Delete');
?>

<div class="card shadow-sm border-0">
    <div class="card-header bg-white">
        <div class="d-flex align-items-center justify-content-between mb-3">
            <div class="d-flex gap-2">
                <?php if ($ENABLE_ADD) : ?>
                    <a class="btn btn-success add" href="javascript:void(0)" title="Add">
                        <i class="fa fa-plus me-1"></i>Add
                    </a>
                    <a class="btn btn-info" href="<?= base_url('product_master/download_excel'); ?>" target="_blank" title="Download Excel">
                        <i class="fa fa-file-excel-o me-1"></i>Excel
                    </a>
                <?php endif; ?>
            </div>
        </div>

        <!-- Filter Row -->
        <div class="row g-2">
            <div class="col-md-2">
                <select name="level1" id="level1" class="form-select select2">
                    <option value="0">ALL PRODUCT TYPE</option>
                    <?php foreach ($get_level_1 as $value) : ?>
                        <option value="<?= $value['code_lv1']; ?>"><?= strtoupper((string) $value['nama']); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-2">
                <select name="level2" id="level2" class="form-select select2">
                    <option value="0">ALL PRODUCT CATEGORY</option>
                    <?php foreach ($get_level_2 as $value) : ?>
                        <option value="<?= $value['code_lv2']; ?>"><?= strtoupper((string) $value['nama']); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-4">
                <select name="level3" id="level3" class="form-select select2">
                    <option value="0">ALL PRODUCT SUB CATEGORIES</option>
                    <?php foreach ($get_level_3 as $value) : ?>
                        <option value="<?= $value['code_lv3']; ?>"><?= strtoupper((string) $value['nama']); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
        </div>
    </div>

    <div class="card-body">
        <div class="table-responsive">
            <table id="example1" class="table table-striped table-hover align-middle w-100">
                <thead class="table-light">
                    <tr>
                        <th>#</th>
                        <th>Code</th>
                        <th>Product Type</th>
                        <th>Product Category</th>
                        <th>Product Sub Category</th>
                        <th>Product Master</th>
                        <th>Product Code</th>
                        <th>Status</th>
                        <th width="7%">Action</th>
                    </tr>
                </thead>
                <tbody></tbody>
            </table>
        </div>
    </div>
</div>

<!-- Modal -->
<div class="modal fade" id="dialog-popup" tabindex="-1" aria-labelledby="myModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <form id="data_form_master_product" autocomplete="off">
                <div class="modal-header">
                    <h4 class="modal-title" id="head_title">Product Master</h4>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body" id="ModalView">
                    <!-- ajax content -->
                </div>
                <div class="modal-footer">
                    <button type="button" id="save" class="btn btn-primary">
                        <i class="ti ti-device-floppy me-1"></i> Save
                    </button>
                    <button type="button" class="btn btn-dark" data-bs-dismiss="modal">
                        <i class="ti ti-x me-1"></i> Cancel
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<script src="<?= base_url('assets/js/autoNumeric.js'); ?>"></script>

<script type="text/javascript">
    $(document).ready(function() {

        $('.select2').select2({
            width: '100%'
        });

        // Init DataTable
        var level1 = $('#level1').val();
        var level2 = $('#level2').val();
        var level3 = $('#level3').val();
        loadDataTable(level1, level2, level3);

        // Filter change
        $(document).on('change', '#level1, #level2, #level3', function() {
            loadDataTable($('#level1').val(), $('#level2').val(), $('#level3').val());
        });

        // ADD / EDIT
        $(document).on('click', '.add, .edit', function() {
            var id = $(this).data('id') || '';
            let title = (id === '') ? 'Add' : 'Edit';
            $("#head_title").html(`${title} Product Master`);

            $.ajax({
                type: 'POST',
                url: base_url + active_controller + 'add/' + id,
                success: function(data) {
                    $("#dialog-popup").modal('show');
                    $("#ModalView").html(data);
                    // Produk baru: nama otomatis; produk yang diedit: nama tersimpan dipertahankan
                    namaManual = (id !== '');
                    namaDasar = '';
                    scheduleDuplicateCheck();
                }
            });
        });

        // Cascade: level1 → level2
        $(document).on('change', '#code_lv1', function() {
            var code_lv1 = $("#code_lv1").val();
            $.ajax({
                url: base_url + active_controller + 'get_list_level1',
                method: "POST",
                data: {
                    code_lv1: code_lv1
                },
                dataType: 'json',
                success: function(data) {
                    $('#code_lv2').html(data.option);
                    $('#code_lv3').html("<option value='0'>List Empty</option>");
                }
            });
        });

        // Cascade: level2 → level3
        $(document).on('change', '#code_lv2', function() {
            $.ajax({
                url: base_url + active_controller + 'get_list_level3',
                method: "POST",
                data: {
                    code_lv1: $("#code_lv1").val(),
                    code_lv2: $("#code_lv2").val()
                },
                dataType: 'json',
                success: function(data) {
                    $('#code_lv3').html(data.option);
                }
            });
        });

        // Cascade: level3 → auto-fill nama & code
        $(document).on('change', '#code_lv3', function() {
            namaManual = false;
            ambilNamaDasar(true);
        });

        // Nama Level 4 otomatis = nama dasar (Type + Category + Jenis) + Tebal x Lebar x Panjang M.
        // Produk yang sudah ada tidak ditimpa sampai level 3 diubah atau "Regenerate" diklik.
        $(document).on('keyup change', '#tebal, #wide, #panjang', function() {
            if (!namaManual) {
                if (namaDasar === '') {
                    ambilNamaDasar(false);
                } else {
                    buatNamaOtomatis();
                }
            }
        });
        $(document).on('input', '#nama', function() {
            namaManual = true;
        });
        $(document).on('input change', '#nama, #code', scheduleDuplicateCheck);
        $(document).on('click', '#regenerateNama', function() {
            namaManual = false;
            ambilNamaDasar(false);
        });

        // Update manual code
        $(document).on('click', '#updateManualCode', function() {
            $.ajax({
                url: base_url + active_controller + 'get_list_level4_name',
                method: "POST",
                data: {
                    code_lv1: $("#code_lv1").val(),
                    code_lv2: $("#code_lv2").val(),
                    code_lv3: $("#code_lv3").val()
                },
                dataType: 'json',
                success: function(data) {
                    $('#code').val(data.code);
                    scheduleDuplicateCheck();
                }
            });
        });

        // Cubic calc
        $(document).on('keyup', '.getCub', function() {
            get_cub();
        });

        // SAVE
        $(document).on('click', '#save', function(e) {
            e.preventDefault();
            var code_lv1 = $('#code_lv1').val();
            var code_lv2 = $('#code_lv2').val();
            var code_lv3 = $('#code_lv3').val();

            if (code_lv1 == '0') {
                swal({
                    title: "Error Message!",
                    text: 'Product type not selected...',
                    type: "warning"
                });
                return false;
            }
            if (code_lv2 == '0') {
                swal({
                    title: "Error Message!",
                    text: 'Product category not selected...',
                    type: "warning"
                });
                return false;
            }
            if (code_lv3 == '0') {
                swal({
                    title: "Error Message!",
                    text: 'Product Sub Category not selected...',
                    type: "warning"
                });
                return false;
            }

            if ($.trim($('#code').val()) == '') {
                swal({
                    title: "Error Message!",
                    text: 'Product Code is required...',
                    type: "warning"
                });
                return false;
            }

            swal({
                title: "Are you sure?",
                text: "Process this data",
                type: "warning",
                showCancelButton: true,
                confirmButtonClass: "btn-info",
                confirmButtonText: "Yes, Save!",
                cancelButtonText: "Cancel",
                closeOnConfirm: false
            }, function(isConfirm) {
                if (!isConfirm) {
                    return;
                }
                var form_data = new FormData($('#data_form_master_product')[0]);
                $.ajax({
                    type: 'POST',
                    url: base_url + active_controller + 'add',
                    dataType: "json",
                    data: form_data,
                    processData: false,
                    contentType: false,
                    success: function(res) {
                        if (res.status == '1') {
                            swal({
                                    title: "Success",
                                    text: res.pesan,
                                    type: "success",
                                    timer: 1500,
                                    showConfirmButton: false
                                },
                                function() {
                                    window.location.reload(true);
                                });
                        } else {
                            swal({
                                title: "Error",
                                text: res.pesan,
                                type: "error"
                            });
                        }
                    },
                    error: function() {
                        swal({
                            title: "Error",
                            text: "Error Process!",
                            type: "error"
                        });
                    }
                });
            });
        });

        // DELETE
        $(document).on('click', '.delete', function(e) {
            e.preventDefault();
            var id = $(this).data('id');

            swal({
                title: "Are you sure?",
                text: "Delete this data",
                type: "warning",
                showCancelButton: true,
                confirmButtonClass: "btn-info",
                confirmButtonText: "Yes, Delete!",
                cancelButtonText: "Cancel",
                closeOnConfirm: false
            }, function(isConfirm) {
                if (!isConfirm) {
                    return;
                }
                $.ajax({
                    type: 'POST',
                    url: base_url + active_controller + 'delete',
                    dataType: "json",
                    data: {
                        id: id
                    },
                    success: function(res) {
                        if (res.status == '1') {
                            swal({
                                    title: "Success",
                                    text: res.pesan,
                                    type: "success",
                                    timer: 1500,
                                    showConfirmButton: false
                                },
                                function() {
                                    window.location.reload(true);
                                });
                        } else {
                            swal({
                                title: "Error",
                                text: res.pesan,
                                type: "error"
                            });
                        }
                    },
                    error: function() {
                        swal({
                            title: "Error",
                            text: "Error Process!",
                            type: "error"
                        });
                    }
                });
            });
        });

    });

    function loadDataTable(level1, level2, level3) {
        $('#example1').DataTable({
            processing: true,
            serverSide: true,
            stateSave: true,
            destroy: true,
            responsive: true,
            order: [
                [1, "asc"]
            ],
            columnDefs: [{
                targets: 'no-sort',
                orderable: false
            }],
            pageLength: 10,
            lengthMenu: [
                [10, 20, 50, 100, 150],
                [10, 20, 50, 100, 150]
            ],
            language: {
                search: "Search:",
                lengthMenu: "Show _MENU_ entries",
                info: "Showing _START_ to _END_ of _TOTAL_ entries",
                paginate: {
                    previous: "Prev",
                    next: "Next"
                }
            },
            ajax: {
                url: base_url + active_controller + 'get_json_product_master',
                type: "POST",
                data: {
                    level1: level1,
                    level2: level2,
                    level3: level3
                },
                cache: false
            }
        });
    }

    // Status nama otomatis (lihat handler #nama, #tebal/#wide/#panjang, #regenerateNama, dan #code_lv3)
    var namaManual = false;
    var namaDasar = '';
    var duplicateTimer;
    var duplicateRequest;
    var duplicateVersion = 0;

    function scheduleDuplicateCheck() {
        var version = ++duplicateVersion;
        clearTimeout(duplicateTimer);
        if (duplicateRequest) duplicateRequest.abort();

        var code = $.trim($('#code').val() || '');
        var nama = $.trim($('#nama').val() || '');
        var id = $('#id').val() || '';
        $('#code, #nama').removeClass('is-invalid');
        $('#duplicate-code, #duplicate-nama').empty();
        $('#save').prop('disabled', Boolean(code || nama));
        if (!code && !nama) return;

        duplicateTimer = setTimeout(function() {
            duplicateRequest = $.ajax({
                url: base_url + active_controller + 'check_duplicates',
                type: 'POST',
                dataType: 'json',
                data: { id: id, code: code, nama: nama },
                success: function(res) {
                    if (version !== duplicateVersion) return;
                    var errors = res.errors || {};
                    ['code', 'nama'].forEach(function(field) {
                        $('#' + field).toggleClass('is-invalid', Boolean(errors[field]));
                        $('#duplicate-' + field).text(errors[field] || '');
                    });
                    $('#save').prop('disabled', Boolean(errors.code || errors.nama));
                },
                error: function(xhr, status) {
                    if (version === duplicateVersion && status !== 'abort') {
                        $('#save').prop('disabled', false);
                    }
                }
            });
        }, 300);
    }

    // Ambil nama dasar (Type + Category + Jenis) dari server; setCode = isi juga kolom Product Code
    function ambilNamaDasar(setCode) {
        if ($('#code_lv3').val() == '0' || $('#code_lv3').val() == null) {
            return;
        }
        $.ajax({
            url: base_url + active_controller + 'get_list_level4_name',
            method: "POST",
            data: {
                code_lv1: $("#code_lv1").val(),
                code_lv2: $("#code_lv2").val(),
                code_lv3: $("#code_lv3").val()
            },
            dataType: 'json',
            success: function(data) {
                namaDasar = data.nama;
                if (setCode) {
                    $('#code').val(data.code);
                }
                buatNamaOtomatis();
            }
        });
    }

    function buatNamaOtomatis() {
        if (namaDasar === '') {
            return;
        }
        var dimensi = [];
        $.each(['#tebal', '#wide', '#panjang'], function(i, sel) {
            var nilai = getNum(($(sel).val() || '').split(",").join(""));
            if (nilai > 0) {
                dimensi.push(nilai);
            }
        });
        $('#nama').val(namaDasar + (dimensi.length ? ' ' + dimensi.join(' X ') + ' M' : ''));
        scheduleDuplicateCheck();
    }

    function get_cub() {
        var l = getNum($('#length').val().split(",").join(""));
        var w = getNum($('#wide').val().split(",").join(""));
        var h = getNum($('#high').val().split(",").join(""));
        var cub = (l * w * h) / 1000000000;
        $('#cub').val(cub.toFixed(7));
    }
</script>
