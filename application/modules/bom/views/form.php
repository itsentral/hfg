<?php defined('BASEPATH') || exit('No direct script access allowed');
$is_edit     = isset($bom) && $bom;
$page_title  = $is_edit ? 'Edit BOM: ' . $bom->nm_produk : 'Create New BOM';
$bom_num     = !empty($bom->id) ? (int)$bom->id : (isset($next_bom_id) ? (int)$next_bom_id : 1);
$bom_num_str = str_pad((string) $bom_num, 3, '0', STR_PAD_LEFT);
$form_error  = $this->session->flashdata('error');
?>

<!-- Select2 -->
<link href="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css" rel="stylesheet">
<link href="https://cdn.jsdelivr.net/npm/select2-bootstrap-5-theme@1.3.0/dist/select2-bootstrap-5-theme.min.css" rel="stylesheet">

<div class="card shadow-sm border-0 mb-4">
    <div class="card-header bg-white d-flex justify-content-between align-items-center py-3">
        <h5 class="mb-0 fw-bold"><i class="fa fa-sitemap text-primary me-2"></i> <?= $page_title ?></h5>
        <a href="<?= base_url('bom') ?>" class="btn btn-secondary btn-sm">
            <i class="fa fa-arrow-left me-1"></i> Back
        </a>
    </div>
    <div class="card-body">
        <?php if ($form_error): ?>
            <div class="alert alert-danger" role="alert"><?= html_escape($form_error) ?></div>
        <?php endif; ?>
        <form id="form-bom" action="<?= base_url('bom/save_bom') ?>" method="POST">
            <?php if ($is_edit): ?>
                <input type="hidden" name="id_bom" id="id_bom" value="<?= $bom->id ?>">
            <?php endif; ?>

            <!-- Header Form: Produk FG & Trade Name Produk Sesuai Mockup -->
            <div class="row mb-4">
                <div class="col-md-6 mb-3 mb-md-0">
                    <label class="form-label fw-bold">Produk FG <span class="text-danger">*</span></label>
                    <select name="id_produk" id="select-produk" class="form-select select2-produk" required>
                        <option value="">-- Select Product --</option>
                        <?php foreach ($produk_list as $p): ?>
                            <?php
                            $own_bom = $is_edit && (string) $p->existing_bom_id === (string) $bom->id;
                            $used_by_other_bom = !empty($p->existing_bom_id) && !$own_bom;
                            ?>
                            <option value="<?= htmlspecialchars((string) $p->code_lv4) ?>"
                                data-nama="<?= htmlspecialchars((string) $p->nama) ?>"
                                data-trade="<?= htmlspecialchars(!empty($p->trade_name) ? $p->trade_name : $p->nama) ?>"
                                <?= ($is_edit && $bom->id_produk == $p->code_lv4) ? 'selected' : '' ?>>
                                <?= htmlspecialchars((string) $p->code_lv4) ?> — <?= htmlspecialchars((string) $p->nama) ?>
                                <?php if ($p->nm_lv1 || $p->nm_lv2): ?>
                                    (<?= htmlspecialchars(implode(' / ', array_filter([$p->nm_lv1, $p->nm_lv2, $p->nm_lv3]))) ?>)
                                <?php endif; ?>
                                <?= $used_by_other_bom ? ' — BOM already exists' : '' ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <div id="bom-product-warning" class="alert alert-warning py-2 mt-2 mb-0 d-none" role="alert"></div>
                    <input type="hidden" name="nm_produk" id="nm_produk" value="<?= $is_edit ? htmlspecialchars((string) $bom->nm_produk) : '' ?>">
                </div>
                <div class="col-md-6">
                    <label class="form-label fw-bold">Trade Name Produk</label>
                    <input type="text" id="trade-name-produk" class="form-control bg-light" readonly
                        value="<?= $is_edit ? htmlspecialchars(!empty($bom->trade_name) ? $bom->trade_name : $bom->nm_produk) : '' ?>"
                        placeholder="Automatic from master">
                </div>
            </div>

            <!-- Card Tabel: Daftar Varian Tebal (Material) Sesuai Mockup BA -->
            <div class="card border-primary mb-3">
                <div class="card-header bg-primary text-white d-flex justify-content-between align-items-center py-2 px-3">
                    <h6 class="mb-0 text-white fw-bold"><i class="fa fa-list me-1"></i> Daftar Varian Tebal (Material)</h6>
                    <div class="d-flex gap-2">
                        <button type="button" class="btn btn-warning btn-sm fw-bold text-dark" id="btn-recalculate" title="Recalculate Weight/Meter for all material variants">
                            <i class="fa fa-calculator me-1"></i> Recalculate Berat/Meter
                        </button>
                        <button type="button" class="btn btn-light btn-sm fw-bold" id="btn-add-variant">
                            <i class="fa fa-plus me-1"></i> Tambah Varian
                        </button>
                    </div>
                </div>
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table table-bordered table-sm align-middle mb-0" id="tbl-variant">
                            <thead class="table-light">
                                <tr>
                                    <th width="45" class="text-center">No</th>
                                    <th width="180">No. Uniq ID <small class="text-muted fw-normal d-block">(Otomatis)</small></th>
                                    <th width="38%">Material <span class="text-danger">*</span></th>
                                    <th width="120" class="text-end">Thickness Variant</th>
                                    <th width="120" class="text-end">Coil Width</th>
                                    <th width="160" class="text-end">Weight/Meter (kg/m)</th>
                                    <th width="60" class="text-center">Delete</th>
                                </tr>
                            </thead>
                            <tbody id="tbody-variant">
                                <?php if ($is_edit && !empty($details)): ?>
                                    <?php foreach ($details as $i => $d): ?>
                                    <tr data-index="<?= $i ?>">
                                        <td class="text-center row-no"><?= $i + 1 ?></td>
                                        <td>
                                            <input type="text" name="detail[<?= $i ?>][no_uniq_id]"
                                                class="form-control form-control-sm variant-uniq bg-light" readonly
                                                value="<?= htmlspecialchars(!empty($d->no_uniq_id) ? $d->no_uniq_id : ('Type ' . $bom_num_str . '.' . ($i + 1))) ?>">
                                        </td>
                                        <td>
                                            <select name="detail[<?= $i ?>][id_material]"
                                                class="form-select form-select-sm select2-material" required>
                                                <option value="">-- Select Material --</option>
                                                <?php foreach ($material_list as $m): ?>
                                                    <option value="<?= htmlspecialchars((string) $m->code_lv4) ?>"
                                                        data-nama="<?= htmlspecialchars((string) $m->nama) ?>"
                                                        data-thick="<?= (float) $m->thickness ?>"
                                                        data-width="<?= (float) $m->width ?>"
                                                        data-unit="<?= htmlspecialchars($m->id_unit ?: '') ?>"
                                                        data-nm-unit="<?= htmlspecialchars($m->nm_unit ?: '') ?>"
                                                        <?= ($d->id_material == $m->code_lv4) ? 'selected' : '' ?>>
                                                        <?= htmlspecialchars((string) $m->code_lv4) ?> — <?= htmlspecialchars((string) $m->nama) ?>
                                                    </option>
                                                <?php endforeach; ?>
                                            </select>
                                            <input type="hidden" name="detail[<?= $i ?>][nm_material]" class="inp-nm-material" value="<?= htmlspecialchars($d->nm_material ?: '') ?>">
                                            <input type="hidden" name="detail[<?= $i ?>][id_unit]" class="inp-id-unit" value="<?= htmlspecialchars($d->id_unit ?: '') ?>">
                                            <input type="hidden" name="detail[<?= $i ?>][nm_unit]" class="inp-nm-unit" value="<?= htmlspecialchars($d->nm_unit ?: '') ?>">
                                            <input type="hidden" name="detail[<?= $i ?>][qty]" value="1">
                                        </td>
                                        <td class="text-end col-thick">
                                            <?= number_format(isset($d->thickness) ? $d->thickness : 0, 3, '.', '') ?>
                                        </td>
                                        <td class="text-end col-width">
                                            <?= number_format(isset($d->width) ? $d->width : 0, 2, '.', '') ?>
                                        </td>
                                        <td class="col-bpm">
                                            <input type="number" step="any" min="0" name="detail[<?= $i ?>][berat_per_meter]"
                                                class="form-control form-control-sm text-end fw-bold inp-bpm"
                                                title="Yellow = differs from the automatic calculation. Click Recalculate Weight/Meter to restore it."
                                                value="<?= number_format((float) $d->berat_per_meter, 6, '.', '') ?>">
                                        </td>
                                        <td class="text-center">
                                            <button type="button" class="btn btn-danger btn-sm btn-del-row" title="Delete">
                                                <i class="fa fa-trash"></i>
                                            </button>
                                        </td>
                                    </tr>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <!-- Keterangan Formula Sesuai Mockup -->
            <div class="alert alert-light border py-2 mb-4 text-muted small">
                <i class="fa fa-info-circle me-1"></i> <strong>Weight/Meter (automatic, can be changed manually)</strong> = <code>((Material Thickness &minus; Standard Tolerance) &times; Coil Width &times; Standard Specific Gravity &divide; 1000) + Coating</code> &middot; standard values from Master Standard Material (Tolerance <?= number_format((float) $standard_mat->standar_toleransi, 2) ?>, Specific Gravity <?= number_format((float) $standard_mat->standar_berat_jenis, 2) ?>, Coating <?= number_format((float) $standard_mat->coating, 2) ?>). The value is filled in automatically when a material is selected and may be changed if you have your own calculation; columns that differ from the automatic calculation are marked yellow and can be restored with the Recalculate Weight/Meter button. Materials already used by other variants of this product do not appear in the options (no duplicates).
            </div>

            <!-- Tombol Action Simpan & Batal -->
            <div class="d-flex align-items-center gap-2">
                <button type="submit" id="btn-save-bom" class="btn btn-primary px-4">
                    <i class="fa fa-save me-1"></i> Simpan BOM
                </button>
                <a href="<?= base_url('bom') ?>" class="btn btn-secondary px-4">Cancel</a>
            </div>
        </form>
    </div>
</div>

<!-- Select2 JS -->
<script src="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js"></script>
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/sweetalert2@11/dist/sweetalert2.min.css">
<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11/dist/sweetalert2.all.min.js"></script>

<script>
$(document).ready(function() {
    var std = {
        toleransi: <?= (float) $standard_mat->standar_toleransi ?>,
        bj:        <?= (float) $standard_mat->standar_berat_jenis ?>,
        coating:   <?= (float) $standard_mat->coating ?>
    };

    var materialList = <?= json_encode($material_list) ?>;
    var rowIndex = <?= ($is_edit && !empty($details)) ? count($details ?? []) : 0 ?>;
    var currentBomNumStr = '<?= $bom_num_str ?>';

    // Helper untuk merefresh nomor urut & No. Uniq ID secara otomatis
    function refreshRowNumbers() {
        $('#tbody-variant tr').each(function(i) {
            var rowNo = i + 1;
            $(this).find('.row-no').text(rowNo);
            $(this).find('.variant-uniq').val('Type ' + currentBomNumStr + '.' + rowNo);
        });
    }

    // Inisialisasi Select2 Produk
    $('#select-produk').select2({
        theme: 'bootstrap-5',
        placeholder: '-- Select Product --',
        width: '100%'
    });

    function initSelect2Material(elem) {
        elem.select2({
            theme: 'bootstrap-5',
            placeholder: '-- Select Material --',
            width: '100%'
        });
    }

    $('.select2-material').each(function() {
        initSelect2Material($(this));
    });

    var productCheckSequence = 0;
    var $saveButton = $('#btn-save-bom');

    function showBomWarning(message, title) {
        $('#bom-product-warning').removeClass('d-none').text(message);
        if (typeof Swal !== 'undefined') {
            Swal.fire({ icon: 'warning', title: title, text: message });
        } else {
            alert(message);
        }
    }

    // Recheck against the current database on selection and immediately before Save.
    function checkSelectedProduct(onAvailable) {
        var selected = $('#select-produk').val();
        var sequence = ++productCheckSequence;
        $('#bom-product-warning').addClass('d-none').text('');
        if (!selected) {
            $saveButton.prop('disabled', false);
            return;
        }

        $saveButton.prop('disabled', true);
        $.ajax({
            url: <?= json_encode(base_url('bom/check_product_bom')) ?>,
            type: 'POST',
            dataType: 'json',
            data: { id_produk: selected, id_bom: $('#id_bom').val() || '' },
            success: function(res) {
                if (sequence !== productCheckSequence || selected !== $('#select-produk').val()) return;
                $saveButton.prop('disabled', false);
                if (!res.success || !res.available) {
                    showBomWarning(res.message || 'Could not verify the selected product.', 'Product unavailable');
                    return;
                }
                if (onAvailable) onAvailable(selected);
            },
            error: function() {
                if (sequence !== productCheckSequence) return;
                $saveButton.prop('disabled', false);
                showBomWarning('Could not verify the selected product. Please try again.', 'Verification failed');
            }
        });
    }

    // Event saat Produk FG dipilih
    $('#select-produk').on('change', function() {
        var opt = $(this).find(':selected');
        var nama = opt.data('nama') || '';
        var trade = opt.data('trade') || nama;
        $('#nm_produk').val(nama);
        $('#trade-name-produk').val(trade);
        checkSelectedProduct();
    });

    // Fungsi hitung Berat/Meter
    function calcBPM(thick, width) {
        if (!thick || !width || thick <= 0 || width <= 0) return 0;
        var bpm = (((thick - std.toleransi) * width * std.bj) / 1000) + std.coating;
        return bpm > 0 ? bpm : 0;
    }

    // Isi Berat/Meter dengan hitungan otomatis (nilai otomatis disimpan di data 'auto' untuk pembanding)
    function setBpmAuto(tr, thick, width) {
        var bpm = calcBPM(thick, width);
        var inp = tr.find('.inp-bpm');
        inp.data('auto', bpm).val(bpm > 0 ? bpm.toFixed(6) : '');
        markBpm(tr);
    }
    // Tandai kuning bila nilai berbeda dari hitungan otomatis (manual atau standar berubah); reset lewat tombol Recalculate
    function markBpm(tr) {
        var inp = tr.find('.inp-bpm');
        var auto = parseFloat(inp.data('auto'));
        var val = parseFloat(inp.val());
        var differs = !isNaN(auto) && (isNaN(val) || Math.abs(val - auto) > 0.0005);
        inp.toggleClass('border-warning', differs);
        return differs;
    }
    // Pembanding awal untuk baris yang sudah ada (mode edit)
    $('#tbody-variant tr').each(function() {
        var tr = $(this);
        var opt = tr.find('.select2-material').find(':selected');
        if (opt.val()) {
            tr.find('.inp-bpm').data('auto', calcBPM(parseFloat(opt.data('thick')) || 0, parseFloat(opt.data('width')) || 0));
            markBpm(tr);
        }
    });
    // Ketik manual di kolom Berat/Meter
    $(document).on('input', '.inp-bpm', function() {
        markBpm($(this).closest('tr'));
    });
    // Event saat Material di baris varian dipilih
    $(document).on('change', '.select2-material', function() {
        var tr = $(this).closest('tr');
        var opt = $(this).find(':selected');
        var thick = parseFloat(opt.data('thick')) || 0;
        var width = parseFloat(opt.data('width')) || 0;
        var nama  = opt.data('nama') || '';
        var unit  = opt.data('unit') || '';
        var nmUnit = opt.data('nm-unit') || '';

        tr.find('.inp-nm-material').val(nama);
        tr.find('.inp-id-unit').val(unit);
        tr.find('.inp-nm-unit').val(nmUnit);

        tr.find('.col-thick').text(thick > 0 ? thick.toFixed(3) : '—');
        tr.find('.col-width').text(width > 0 ? width.toFixed(2) : '—');

        setBpmAuto(tr, thick, width);
    });

    // Fungsi hitung ulang Berat/Meter untuk semua baris material yang dipilih
    function recalculateAllBPM(showFeedback) {
        var count = 0;
        $('#tbody-variant tr').each(function() {
            var tr = $(this);
            var opt = tr.find('.select2-material').find(':selected');
            var val = opt.val();
            if (val) {
                var thick = parseFloat(opt.data('thick')) || 0;
                var width = parseFloat(opt.data('width')) || 0;
                var nama  = opt.data('nama') || '';
                var unit  = opt.data('unit') || '';
                var nmUnit = opt.data('nm-unit') || '';

                tr.find('.inp-nm-material').val(nama);
                tr.find('.inp-id-unit').val(unit);
                tr.find('.inp-nm-unit').val(nmUnit);

                tr.find('.col-thick').text(thick > 0 ? thick.toFixed(3) : '—');
                tr.find('.col-width').text(width > 0 ? width.toFixed(2) : '—');

                setBpmAuto(tr, thick, width);
                count++;
            }
        });

        if (showFeedback) {
            if (count > 0) {
                if (typeof Swal !== 'undefined') {
                    Swal.fire({
                        icon: 'success',
                        title: 'Recalculation Done',
                        text: count + ' material variants had their weight/meter recalculated. Please click "Save BOM" to save the changes.',
                        timer: 2500,
                        showConfirmButton: false
                    });
                } else {
                    alert(count + ' material variants had their weight/meter recalculated. Please click "Save BOM" to save.');
                }
            } else {
                if (typeof Swal !== 'undefined') {
                    Swal.fire({
                        icon: 'warning',
                        title: 'Attention',
                        text: 'No materials selected in the variant table yet.',
                        confirmButtonText: 'OK'
                    });
                } else {
                    alert('No materials selected in the variant table yet.');
                }
            }
        }
    }

    // Event tombol Recalculate Berat/Meter
    $('#btn-recalculate').on('click', function() {
        var differs = 0;
        $('#tbody-variant tr').each(function() {
            if ($(this).find('.select2-material').val() && markBpm($(this))) differs++;
        });
        if (differs === 0) {
            recalculateAllBPM(true);
            return;
        }
        var msg = differs + ' rows differ from the automatic calculation (changed manually or the standard changed). Recalculating will overwrite those values.';
        if (typeof Swal !== 'undefined') {
            Swal.fire({
                icon: 'warning',
                title: 'Overwrite Weight/Meter values?',
                text: msg,
                showCancelButton: true,
                confirmButtonText: 'Yes, recalculate',
                cancelButtonText: 'Cancel'
            }).then(function(r) {
                if (r.isConfirmed) recalculateAllBPM(true);
            });
        } else if (confirm(msg)) {
            recalculateAllBPM(true);
        }
    });

    // Tambah Varian Baru
    $('#btn-add-variant').on('click', function() {
        var currentRows = $('#tbody-variant tr').length;
        var nextRow = currentRows + 1;
        var uniqId = 'Type ' + currentBomNumStr + '.' + nextRow;

        var matOptions = '<option value="">-- Select Material --</option>';
        materialList.forEach(function(m) {
            matOptions += '<option value="' + m.code_lv4 + '"'
                + ' data-nama="' + (m.nama || '') + '"'
                + ' data-thick="' + (parseFloat(m.thickness) || 0) + '"'
                + ' data-width="' + (parseFloat(m.width) || 0) + '"'
                + ' data-unit="' + (m.id_unit || '') + '"'
                + ' data-nm-unit="' + (m.nm_unit || '') + '">'
                + m.code_lv4 + ' — ' + m.nama + '</option>';
        });

        var html = '<tr data-index="' + rowIndex + '">'
            + '<td class="text-center row-no">' + nextRow + '</td>'
            + '<td><input type="text" name="detail[' + rowIndex + '][no_uniq_id]" class="form-control form-control-sm variant-uniq bg-light" readonly value="' + uniqId + '"></td>'
            + '<td>'
            +   '<select name="detail[' + rowIndex + '][id_material]" class="form-select form-select-sm select2-material" required>'
            +     matOptions
            +   '</select>'
            +   '<input type="hidden" name="detail[' + rowIndex + '][nm_material]" class="inp-nm-material">'
            +   '<input type="hidden" name="detail[' + rowIndex + '][id_unit]" class="inp-id-unit">'
            +   '<input type="hidden" name="detail[' + rowIndex + '][nm_unit]" class="inp-nm-unit">'
            +   '<input type="hidden" name="detail[' + rowIndex + '][qty]" value="1">'
            + '</td>'
            + '<td class="text-end col-thick">—</td>'
            + '<td class="text-end col-width">—</td>'
            + '<td class="col-bpm">'
            +   '<input type="number" step="any" min="0" name="detail[' + rowIndex + '][berat_per_meter]" class="form-control form-control-sm text-end fw-bold inp-bpm" title="Yellow = differs from the automatic calculation. Click Recalculate Weight/Meter to restore it." value="">'
            + '</td>'
            + '<td class="text-center">'
            +   '<button type="button" class="btn btn-danger btn-sm btn-del-row" title="Delete"><i class="fa fa-trash"></i></button>'
            + '</td>'
            + '</tr>';

        $('#tbody-variant').append(html);
        initSelect2Material($('#tbody-variant tr:last .select2-material'));
        rowIndex++;
    });

    // Hapus Baris Varian
    $(document).on('click', '.btn-del-row', function() {
        if ($('#tbody-variant tr').length <= 1) {
            alert('There must be at least 1 material variant.');
            return;
        }
        $(this).closest('tr').remove();
        // Re-index nomor urut dan No. Uniq ID
        refreshRowNumbers();
    });

    // Jika form add baru dan tabel masih kosong, tambahkan 1 baris otomatis
    if ($('#tbody-variant tr').length === 0) {
        $('#btn-add-variant').trigger('click');
    }

    // Validasi form submit
    $('#form-bom').on('submit', function(e) {
        e.preventDefault();
        var form = this;
        if ($saveButton.prop('disabled')) return false;
        if (!$('#select-produk').val()) {
            showBomWarning('A product is required.', 'Attention');
            return false;
        }
        if ($('#tbody-variant tr').length === 0) {
            e.preventDefault();
            alert('Add at least 1 material variant.');
            return false;
        }

        // Cek duplikasi material pada produk yang sama
        var selectedMats = [];
        var hasDup = false;
        $('.select2-material').each(function() {
            var val = $(this).val();
            if (val) {
                if (selectedMats.indexOf(val) !== -1) {
                    hasDup = true;
                }
                selectedMats.push(val);
            }
        });

        if (hasDup) {
            e.preventDefault();
            alert('The same material cannot be used twice on this product.');
            return false;
        }

        // Cek duplikasi no_uniq_id pada produk yang sama
        var selectedUniqs = [];
        var hasDupUniq = false;
        $('.variant-uniq').each(function() {
            var val = $(this).val().trim();
            if (val) {
                if (selectedUniqs.indexOf(val) !== -1) {
                    hasDupUniq = true;
                }
                selectedUniqs.push(val);
            }
        });

        if (hasDupUniq) {
            e.preventDefault();
            alert('Unique ID No. (BOM Variant) cannot be duplicated on the same product.');
            return false;
        }

        checkSelectedProduct(function(selected) {
            var submitConfirmed = function() {
                if (selected !== $('#select-produk').val()) return;
                $saveButton.prop('disabled', true);
                form.submit();
            };
            $saveButton.prop('disabled', true);
            if (typeof Swal !== 'undefined') {
                Swal.fire({
                    title: 'Save BOM?',
                    text: 'Save the BOM for the selected product?',
                    icon: 'warning',
                    showCancelButton: true,
                    confirmButtonText: 'Yes, Save',
                    cancelButtonText: 'Cancel'
                }).then(function(result) {
                    $saveButton.prop('disabled', false);
                    if (result.isConfirmed) submitConfirmed();
                });
            } else {
                $saveButton.prop('disabled', false);
                if (confirm('Save the BOM for the selected product?')) submitConfirmed();
            }
        });
        return false;
    });

    <?php if ($form_error): ?>
        if (typeof Swal !== 'undefined') {
            Swal.fire({ icon: 'warning', title: 'Save failed', text: <?= json_encode((string) $form_error, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?> });
        }
    <?php endif; ?>
});
</script>
