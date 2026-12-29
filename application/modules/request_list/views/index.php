<?php
$ENABLE_VIEW   = has_permission('Request_List.View');
$ENABLE_MANAGE = has_permission('Request_List.Manage');
?>

<style>
    .swal2-container {
        z-index: 999999 !important;
    }

    .swal2-popup {
        z-index: 1000000 !important;
    }

    .skeleton {
        border-radius: 4px;
        animation: shimmer 1.5s infinite linear;
        background: linear-gradient(90deg, #f2f2f2 25%, #e0e0e0 50%, #f2f2f2 75%);
        background-size: 200% 100%;
    }

    .skeleton-line {
        height: 20px;
        margin: 8px 0;
        border-radius: 4px;
    }

    @keyframes shimmer {
        0% {
            background-position: 200% 0;
        }

        100% {
            background-position: -200% 0;
        }
    }

    /* Scanner & tabs compact styling */
    .scan-bar-group {
        width: 100%;
    }

    @media (min-width: 768px) {
        .scan-bar-group {
            max-width: 380px;
        }
    }

    @media (max-width: 767.98px) {
        .scan-bar-group .form-control,
        .scan-bar-group .btn,
        .scan-bar-group .input-group-text {
            min-height: 40px;
            font-size: 16px;
        }

        #modal-scan-pack-spk .select2-container .select2-selection--single,
        #modal-scan-pack-spk .form-select {
            min-height: 40px;
            font-size: 16px;
        }
    }

    #scan-pack-input:focus {
        border-color: #556ee6;
        box-shadow: 0 0 0 0.15rem rgba(85, 110, 230, 0.2);
    }

    #spk-status-tabs .nav-link:not(.active) {
        color: #495057;
    }

    #spk-status-tabs .nav-link:not(.active):hover {
        background-color: #f1f3f5;
    }

    #modal-scan-pack-spk .select2-container .select2-selection--single {
        min-height: 38px;
        display: flex;
        align-items: center;
    }

    #table-manual-pack tbody tr {
        cursor: pointer;
    }

    /* Baris tercentang: biru pastel, teks tetap gelap */
    #table-manual-pack tbody tr.pack-selected > td {
        background-color: #d9e8fd !important;
        box-shadow: none !important;
        color: #212529 !important;
    }

    #table-manual-pack tbody tr.pack-selected > td:first-child {
        box-shadow: inset 4px 0 0 #6ea8fe !important;
    }

    #table-manual-pack .form-check-input,
    #table-manual-pack .form-check-input:focus {
        width: 1.25em;
        height: 1.25em;
        border-color: #6c757d;
    }

    #manual-pack-bar {
        position: sticky;
        bottom: 0;
        z-index: 5;
    }

    #qr-reader {
        border: none !important;
    }

    #qr-reader button {
        background-color: #007bff !important;
        color: #fff !important;
        border: none !important;
        padding: 8px 18px !important;
        border-radius: 6px !important;
        cursor: pointer;
        margin: 6px 4px !important;
    }
</style>

<!-- Skeleton loading -->
<div id="skeleton-content">
    <div class="skeleton">
        <div class="skeleton-line" style="width:60%"></div>
        <div class="skeleton-line" style="width:100%;height:200px"></div>
    </div>
</div>

<!-- Actual content (hidden until loaded) -->
<div id="actual-content" style="display:none">

    <!-- Main Card -->
    <div class="card">
        <div class="card-body">
            <div class="d-flex flex-wrap justify-content-between align-items-center border-bottom pb-2 mb-3 gap-2">
                <!-- Nav Tabs Status SPK (Sinkron dengan SPK Material) -->
                <ul class="nav nav-pills mb-0 order-2 order-md-1 flex-wrap gap-1" id="spk-status-tabs" role="tablist">
                    <li class="nav-item" role="presentation">
                        <button class="nav-link active py-1 px-2 px-md-3 small fw-semibold" id="tab-waiting" data-status="waiting" type="button" role="tab">
                            Waiting for Release <span class="badge bg-warning text-dark ms-1 rounded-pill" id="badge-count-waiting">0</span>
                        </button>
                    </li>
                    <li class="nav-item" role="presentation">
                        <button class="nav-link py-1 px-2 px-md-3 small fw-semibold" id="tab-released" data-status="released" type="button" role="tab">
                            Released <span class="badge bg-success ms-1 rounded-pill" id="badge-count-released">0</span>
                        </button>
                    </li>
                    <li class="nav-item" role="presentation">
                        <button class="nav-link py-1 px-2 px-md-3 small fw-semibold" id="tab-closed" data-status="closed" type="button" role="tab">
                            Production Closed <span class="badge bg-dark ms-1 rounded-pill" id="badge-count-closed">0</span>
                        </button>
                    </li>
                    <li class="nav-item" role="presentation">
                        <button class="nav-link py-1 px-2 px-md-3 small fw-semibold" id="tab-all" data-status="all" type="button" role="tab">
                            All SPK <span class="badge bg-secondary ms-1 rounded-pill" id="badge-count-all">0</span>
                        </button>
                    </li>
                    <?php if ($ENABLE_MANAGE): ?>
                        <li class="nav-item" role="presentation">
                            <button class="nav-link py-1 px-2 px-md-3 small fw-semibold" id="tab-manual-pack" data-status="manual_pack" type="button" role="tab">
                                <i class="fa fa-box-open me-1"></i> Select Pack Manually <span class="badge bg-info text-dark ms-1 rounded-pill" id="badge-count-manual-pack">0</span>
                            </button>
                        </li>
                    <?php endif; ?>
                </ul>

                <?php if ($ENABLE_MANAGE): ?>
                    <!-- Compact Inline Scan No. Pack Bar (Paling atas di HP/Tablet, Kanan di Desktop) -->
                    <div class="input-group input-group-sm order-1 order-md-2 scan-bar-group">
                        <span class="input-group-text bg-light text-primary"><i class="fa fa-qrcode"></i></span>
                        <input type="text" id="scan-pack-input" class="form-control fw-semibold" placeholder="Scan Pack No. / Internal Code..." autocomplete="off" enterkeyhint="search">
                        <button class="btn btn-primary fw-semibold" type="button" id="btn-submit-scan">
                            <i class="fa fa-search me-1"></i> Scan
                        </button>
                        <button class="btn btn-outline-secondary" type="button" id="btn-open-camera" title="Scan with Camera">
                            <i class="fa fa-camera"></i>
                        </button>
                    </div>
                <?php endif; ?>
            </div>

            <?php if ($ENABLE_MANAGE): ?>
                <div id="camera-container" class="mb-3 mx-auto ms-md-auto border rounded p-2 bg-light" style="display:none; width:100%; max-width: 360px;">
                    <div id="qr-reader" style="width:100%"></div>
                    <button type="button" class="btn btn-sm btn-secondary mt-2 w-100" id="btn-close-camera">Close Camera</button>
                </div>
            <?php endif; ?>

            <div class="table-responsive" id="wrap-request-list">
                <table id="table-request-list" class="table table-bordered table-striped align-middle" width="100%">
                    <thead>
                        <tr>
                            <th width="5%" class="text-center">No</th>
                            <th>SPK No</th>
                            <th>SPK Date</th>
                            <th>Shift</th>
                            <th class="text-center">Status</th>
                            <th class="text-center">Product Count</th>
                            <th width="24%" class="text-center">Action</th>
                        </tr>
                    </thead>
                </table>
            </div>

            <?php if ($ENABLE_MANAGE): ?>
                <!-- Pilih Pack Manual: pack PRO yang siap dipindahkan ke PRT -->
                <div id="wrap-manual-pack" style="display:none;">
                    <p class="text-muted small mb-2">
                        Packs in <strong>Production Warehouse (PRO)</strong> that have not been moved to PRT. Check one or more packs, then click <strong>Move Selected to PRT</strong>.
                    </p>
                    <div class="table-responsive">
                        <table id="table-manual-pack" class="table table-bordered table-striped table-hover table-sm align-middle" width="100%">
                            <thead>
                                <tr>
                                    <th width="3%" class="text-center">
                                        <input type="checkbox" class="form-check-input" id="check-all-pack" title="Select all packs on this page" aria-label="Select all packs on this page">
                                    </th>
                                    <th width="3%" class="text-center">No</th>
                                    <th width="10%" class="text-center">Pack</th>
                                    <th>Material</th>
                                    <th>Internal Code</th>
                                    <th width="5%" class="text-center">Roll</th>
                                    <th width="9%" class="text-end">N.W. Total</th>
                                    <th width="9%" class="text-end">N.W. Per Roll</th>
                                    <th width="9%" class="text-end">G.W. Total</th>
                                    <th width="9%" class="text-end">G.W. Per Roll</th>
                                </tr>
                            </thead>
                        </table>
                    </div>
                    <div id="manual-pack-bar" class="border rounded shadow-sm bg-white p-2 mt-2" style="display:none;">
                        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2">
                            <strong id="manual-pack-summary"></strong>
                            <div class="d-flex gap-2">
                                <button type="button" class="btn btn-sm btn-outline-secondary" id="btn-clear-pack">Clear</button>
                                <button type="button" class="btn btn-sm btn-success fw-semibold" id="btn-move-packs">
                                    Move Selected to PRT <i class="fa fa-arrow-right ms-1"></i>
                                </button>
                            </div>
                        </div>
                    </div>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<!-- Modal Popup Pilih No. SPK setelah Scan No. Pack -->
<div class="modal fade" id="modal-scan-pack-spk" tabindex="-1" aria-labelledby="modalScanPackSpkLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header bg-primary text-white">
                <h5 class="modal-title" id="modalScanPackSpkLabel">
                    <i class="fa fa-box-open me-2"></i> <span id="modal-pack-title">Confirm Pack Scan &amp; Select SPK No.</span>
                </h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <!-- Info Pack -->
                <div class="alert alert-light border mb-3">
                    <div class="row g-2 align-items-center">
                        <div class="col-md-4">
                            <small class="text-muted d-block" id="modal-pack-label">Pack No.</small>
                            <span class="badge bg-primary fs-6" id="modal-pack-code">-</span>
                        </div>
                        <div class="col-md-4">
                            <small class="text-muted d-block">Source &rarr; Destination Warehouse</small>
                            <strong>PRO</strong> &rarr; <strong class="text-success">PRT (Production 2)</strong>
                        </div>
                        <div class="col-md-4">
                            <small class="text-muted d-block">Pack Contents Summary</small>
                            <strong id="modal-pack-summary">-</strong>
                        </div>
                    </div>
                </div>

                <!-- Daftar pack hasil checklist -->
                <div class="mb-3" id="modal-batch-packs" style="display:none;">
                    <label class="form-label fw-bold small text-uppercase text-muted mb-1">Selected Packs</label>
                    <div class="alert alert-danger py-2 mb-2" id="modal-batch-warning" style="display:none;">
                        Some packs cannot be moved. Remove them with <i class="fa fa-times"></i> to continue.
                    </div>
                    <div class="table-responsive" style="max-height: 280px; overflow-y: auto;">
                        <table class="table table-bordered table-sm mb-0 align-middle">
                            <thead class="table-light">
                                <tr>
                                    <th width="6%" class="text-center">No</th>
                                    <th width="22%">Pack</th>
                                    <th>Material</th>
                                    <th width="8%" class="text-center">Roll</th>
                                    <th width="18%" class="text-end">N.W. Total (Kg)</th>
                                    <th width="7%"></th>
                                </tr>
                            </thead>
                            <tbody id="modal-batch-body"></tbody>
                        </table>
                    </div>
                </div>

                <!-- Daftar Coil dalam Pack -->
                <div class="mb-3" id="modal-single-coils">
                    <label class="form-label fw-bold small text-uppercase text-muted mb-1">Coil Details in Pack</label>
                    <div class="table-responsive" style="max-height: 200px; overflow-y: auto;">
                        <table class="table table-bordered table-sm mb-0 align-middle">
                            <thead class="table-light">
                                <tr>
                                    <th width="6%" class="text-center">No</th>
                                    <th>Material</th>
                                    <th width="20%">Coil No.</th>
                                    <th width="22%">Internal Code</th>
                                    <th width="16%" class="text-end">Net Weight (Kg)</th>
                                </tr>
                            </thead>
                            <tbody id="modal-pack-coils-body"></tbody>
                        </table>
                    </div>
                </div>

                <!-- Pilih No. SPK Tujuan -->
                <div class="mb-2">
                    <label for="select-spk-scan" class="form-label fw-bold">
                        Select Destination SPK No. (Material Card Transaction No. Reference) <span class="text-danger">*</span>
                    </label>
                    <select id="select-spk-scan" class="form-select" style="width:100%;">
                        <option value="">-- Select SPK No. --</option>
                    </select>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-success fw-bold" id="btn-confirm-scan-pack">
                    <i class="fa fa-check-circle me-1"></i> Move Pack to PRT
                </button>
            </div>
        </div>
    </div>
</div>

<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/sweetalert2@11/dist/sweetalert2.min.css">
<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
<script src="https://unpkg.com/html5-qrcode" type="text/javascript"></script>

<script>
    $(document).ready(function() {

        const BASE_URL = siteurl + active_controller;
        var currentStatusFilter = 'waiting';
        var scannedPackCode = '';
        var isProcessingScan = false;

        // ---------------------------------------------------------------
        // MASTER SOUND & VIBRATE INTEGRATION (scan_success / scan_error)
        // ---------------------------------------------------------------
        var activeSoundConfig = {};
        var preloadedAudioMap = {};
        var currentAppAudio = null;
        var sharedAudioCtx = null;

        function loadSoundConfig() {
            $.ajax({
                url: siteurl + 'master_sound/get_sound_config',
                type: 'GET',
                dataType: 'json',
                success: function(res) {
                    if (res && res.status == 1 && res.data) {
                        activeSoundConfig = res.data;
                        $.each(activeSoundConfig, function(code, cfg) {
                            if (cfg && cfg.sound_url) {
                                try {
                                    var audio = new Audio(cfg.sound_url);
                                    audio.preload = 'auto';
                                    preloadedAudioMap[code] = audio;
                                } catch (e) {}
                            }
                        });
                    }
                }
            });
        }
        loadSoundConfig();
        $(document).one('touchstart click', unlockAudioPlayback);

        // Unlock Web Audio & preloaded audio saat ada interaksi user (penting untuk browser tablet/HP)
        function unlockAudioPlayback() {
            try {
                var AudioCtx = window.AudioContext || window.webkitAudioContext;
                if (AudioCtx) {
                    if (!sharedAudioCtx) {
                        sharedAudioCtx = new AudioCtx();
                    }
                    if (sharedAudioCtx.state === 'suspended') {
                        sharedAudioCtx.resume().catch(function() {});
                    }
                }
            } catch (e) {}

            $.each(preloadedAudioMap, function(_, audio) {
                if (audio._unlocked) return;
                audio._unlocked = true;
                try {
                    audio.muted = true;
                    var p = audio.play();
                    if (p && typeof p.then === 'function') {
                        p.then(function() {
                            if (!audio._isPlayingReal) {
                                audio.pause();
                                audio.currentTime = 0;
                            }
                            audio.muted = false;
                        }).catch(function() {
                            audio._unlocked = false;
                            audio.muted = false;
                        });
                    } else {
                        if (!audio._isPlayingReal) {
                            audio.pause();
                            audio.currentTime = 0;
                        }
                        audio.muted = false;
                    }
                } catch (e) {
                    audio._unlocked = false;
                    audio.muted = false;
                }
            });
        }

        function triggerVibrate(level) {
            level = parseInt(level, 10) || 0;
            if (level <= 0 || !('vibrate' in navigator)) return;

            try {
                var duration = level * 100;
                navigator.vibrate([duration, 50, duration]);
            } catch (e) {
                try {
                    navigator.vibrate(level * 100);
                } catch (err) {}
            }
        }

        function playFallbackTone(isError) {
            try {
                var AudioCtx = window.AudioContext || window.webkitAudioContext;
                if (AudioCtx) {
                    if (!sharedAudioCtx) {
                        sharedAudioCtx = new AudioCtx();
                    }
                    if (sharedAudioCtx.state === 'suspended') {
                        sharedAudioCtx.resume().catch(function() {});
                    }

                    var playTone = function(freq, startTime, duration, volume, waveType) {
                        var osc = sharedAudioCtx.createOscillator();
                        var gain = sharedAudioCtx.createGain();
                        osc.connect(gain);
                        gain.connect(sharedAudioCtx.destination);

                        osc.type = waveType || 'sine';
                        osc.frequency.setValueAtTime(freq, startTime);

                        gain.gain.setValueAtTime(0, startTime);
                        gain.gain.linearRampToValueAtTime(volume || 0.4, startTime + 0.02);
                        gain.gain.exponentialRampToValueAtTime(0.01, startTime + duration);

                        osc.start(startTime);
                        osc.stop(startTime + duration);
                    };

                    var now = sharedAudioCtx.currentTime;
                    if (isError) {
                        playTone(320, now, 0.14, 0.35, 'sawtooth');
                        playTone(220, now + 0.16, 0.22, 0.35, 'sawtooth');
                    } else {
                        playTone(1046.50, now, 0.15, 0.4, 'sine');        // C6
                        playTone(1318.51, now + 0.15, 0.15, 0.4, 'sine'); // E6
                        playTone(1567.98, now + 0.30, 0.35, 0.4, 'sine'); // G6
                    }
                }
            } catch (e) {}

            if ('vibrate' in navigator) {
                try {
                    navigator.vibrate(isError ? [180, 60, 180] : [50, 30, 50, 30, 100]);
                } catch (e) {}
            }
        }

        function playAppSound(eventCode) {
            eventCode = eventCode || 'scan_success';
            var isError = (eventCode === 'scan_error');
            var cfg = activeSoundConfig && activeSoundConfig[eventCode] ? activeSoundConfig[eventCode] : null;

            try {
                if (currentAppAudio) {
                    currentAppAudio._isPlayingReal = false;
                    currentAppAudio.pause();
                    currentAppAudio.currentTime = 0;
                }

                if (cfg && cfg.sound_url) {
                    var audio = preloadedAudioMap[eventCode] || new Audio(cfg.sound_url);
                    preloadedAudioMap[eventCode] = audio;
                    currentAppAudio = audio;
                    audio._isPlayingReal = true;
                    audio.onended = function() {
                        audio._isPlayingReal = false;
                    };
                    audio.muted = false;
                    audio.currentTime = 0;

                    var playPromise = audio.play();
                    if (playPromise && typeof playPromise.catch === 'function') {
                        playPromise.catch(function() {
                            audio._isPlayingReal = false;
                            playFallbackTone(isError);
                        });
                    }

                    triggerVibrate(cfg.vibrate_level || 0);
                    return;
                }
            } catch (e) {}

            playFallbackTone(isError);
        }

        // Initialize DataTables
        var tableRequestList = $('#table-request-list').DataTable({
            processing: true,
            serverSide: true,
            ajax: {
                url: BASE_URL + '/data_side',
                type: 'GET',
                data: function(d) {
                    d.status_filter = currentStatusFilter;
                },
                dataSrc: function(json) {
                    if (json.counts) {
                        $('#badge-count-waiting').text(json.counts.waiting || 0);
                        $('#badge-count-released').text(json.counts.released || 0);
                        $('#badge-count-closed').text(json.counts.closed || 0);
                        $('#badge-count-all').text(json.counts.all || 0);
                    }
                    return json.data;
                }
            },
            columns: [{
                    data: 0,
                    orderable: false,
                    className: 'text-center'
                },
                {
                    data: 1,
                    className: 'text-nowrap'
                },
                {
                    data: 2
                },
                {
                    data: 3
                },
                {
                    data: 4,
                    className: 'text-center'
                },
                {
                    data: 5,
                    className: 'text-center'
                },
                {
                    data: 6,
                    orderable: false,
                    className: 'text-center'
                }
            ],
            order: [
                [2, 'desc']
            ],
            pageLength: 10
        });

        // Tab Pilih Pack Manual (hanya ada bila user punya izin Manage)
        const MAX_PACK_PER_MOVE = <?= (int) Request_list_model::MAX_PACK_PER_MOVE ?>;
        var tableManualPack = null;
        var selectedPacks = new Map(); // pack_code -> data baris; bertahan saat pindah halaman atau pencarian
        var failedPacks = new Map(); // pack_code -> alasan pack tidak bisa dipindahkan
        var packCoils = {}; // pack_code -> rincian coil dari check_packs
        var isBatchMode = false;

        function formatWeight(value) {
            return Number(value || 0).toLocaleString('id-ID', {
                minimumFractionDigits: 2,
                maximumFractionDigits: 2
            });
        }

        function renderMaterials(materials) {
            return $.map(materials || [], function(m) {
                return '<div><b>' + escHtml(m.trade_name || '-') + '</b> <small class="text-muted">(' + escHtml(m.nm_material || '-') + ')</small></div>';
            }).join('') || '-';
        }

        function selectedPackTotals() {
            var totals = {
                packs: selectedPacks.size,
                coils: 0,
                weight: 0
            };
            selectedPacks.forEach(function(p) {
                totals.coils += Number(p.roll_count || 0);
                totals.weight += Number(p.total_nw || 0);
            });
            return totals;
        }

        // Samakan centangan, baris, dan bar ringkasan dengan isi selectedPacks
        function syncPackSelection() {
            var $checks = $('#table-manual-pack .check-pack');
            $checks.each(function() {
                var checked = selectedPacks.has($(this).attr('data-pack'));
                $(this).prop('checked', checked).closest('tr').toggleClass('pack-selected', checked);
            });
            var checkedCount = $checks.filter(':checked').length;
            $('#check-all-pack')
                .prop('checked', $checks.length > 0 && checkedCount === $checks.length)
                .prop('indeterminate', checkedCount > 0 && checkedCount < $checks.length);

            var totals = selectedPackTotals();
            $('#manual-pack-summary').text(totals.packs + ' packs selected | ' + totals.coils + ' coils | ' + formatWeight(totals.weight) + ' Kg');
            $('#manual-pack-bar').toggle(totals.packs > 0);
        }

        // Kembalikan false bila batas pack per proses sudah tercapai
        function togglePack(row, checked) {
            if (!row) return true;
            if (!checked) {
                selectedPacks.delete(row.pack_code);
            } else if (!selectedPacks.has(row.pack_code)) {
                if (selectedPacks.size >= MAX_PACK_PER_MOVE) return false;
                selectedPacks.set(row.pack_code, row);
            }
            return true;
        }

        function warnPackLimit() {
            playAppSound('scan_error');
            Swal.fire('Attention', 'A maximum of ' + MAX_PACK_PER_MOVE + ' packs can be moved at once.', 'warning');
        }

        if ($('#table-manual-pack').length) {
            var weightColumn = function(field) {
                return {
                    data: field,
                    className: 'text-end',
                    render: formatWeight
                };
            };

            tableManualPack = $('#table-manual-pack').DataTable({
                processing: true,
                serverSide: true,
                searchDelay: 400,
                autoWidth: false,
                ajax: {
                    url: BASE_URL + '/data_manual_pack',
                    type: 'GET',
                    dataSrc: function(json) {
                        $('#badge-count-manual-pack').text(Number(json.recordsTotal || 0).toLocaleString('id-ID'));
                        return json.data;
                    }
                },
                drawCallback: syncPackSelection,
                columns: [{
                        data: 'pack_code',
                        orderable: false,
                        className: 'text-center',
                        render: function(value) {
                            return '<input type="checkbox" class="form-check-input check-pack" data-pack="' + escAttr(value) + '" aria-label="Select pack ' + escAttr(value) + '">';
                        }
                    },
                    {
                        data: null,
                        orderable: false,
                        className: 'text-center',
                        render: function(data, type, row, meta) {
                            return meta.settings._iDisplayStart + meta.row + 1;
                        }
                    },
                    {
                        data: 'pack_code',
                        className: 'text-center text-nowrap',
                        render: function(value) {
                            return '<span class="badge bg-primary">' + escHtml(value) + '</span>';
                        }
                    },
                    {
                        data: 'materials',
                        orderable: false,
                        render: renderMaterials
                    },
                    {
                        data: 'kode_internal',
                        orderable: false,
                        render: function(codes) {
                            return $.map(codes || [], function(code) {
                                return '<div>' + escHtml(code) + '</div>';
                            }).join('') || '-';
                        }
                    },
                    {
                        data: 'roll_count',
                        className: 'text-center'
                    },
                    weightColumn('total_nw'),
                    weightColumn('nw_per_roll'),
                    weightColumn('total_gw'),
                    weightColumn('gw_per_roll')
                ],
                order: [
                    [2, 'asc']
                ],
                pageLength: 10
            });

            $('#table-manual-pack').on('change', '.check-pack', function() {
                var ok = togglePack(tableManualPack.row($(this).closest('tr')).data(), this.checked);
                syncPackSelection();
                if (!ok) warnPackLimit();
            });

            // Klik di mana saja pada baris ikut mencentang
            $('#table-manual-pack').on('click', 'tbody tr', function(e) {
                if ($(e.target).closest('input').length) return;
                $(this).find('.check-pack').trigger('click');
            });

            $('#check-all-pack').on('change', function() {
                var checked = this.checked;
                var ok = true;
                tableManualPack.rows().data().toArray().forEach(function(row) {
                    ok = togglePack(row, checked) && ok;
                });
                syncPackSelection();
                if (!ok) warnPackLimit();
            });

            $('#btn-clear-pack').on('click', function() {
                selectedPacks.clear();
                syncPackSelection();
            });

            $('#btn-move-packs').on('click', openBatchModal);

            $('#modal-batch-body').on('click', '.btn-toggle-coils', function() {
                var $detail = $(this).closest('tr').next('.batch-coils').toggle();
                $(this).attr('aria-expanded', $detail.css('display') !== 'none')
                    .find('i').toggleClass('fa-chevron-right fa-chevron-down');
            });

            $('#modal-batch-body').on('click', '.btn-remove-pack', function() {
                var code = $(this).attr('data-pack');
                selectedPacks.delete(code);
                failedPacks.delete(code);
                syncPackSelection();
                if (selectedPacks.size) {
                    renderBatchPacks();
                } else {
                    hidePackModal();
                }
            });
        }

        function isDesktopKeyboardDevice() {
            return window.innerWidth >= 992 && !('ontouchstart' in window && navigator.maxTouchPoints > 0);
        }

        // Tab click event
        $('#spk-status-tabs button').on('click', function(e) {
            e.preventDefault();
            $('#spk-status-tabs button').removeClass('active');
            $(this).addClass('active');
            var status = $(this).data('status');
            var isManualPack = status === 'manual_pack';
            $('#wrap-request-list').toggle(!isManualPack);
            $('#wrap-manual-pack').toggle(isManualPack);
            if (isManualPack) {
                tableManualPack.ajax.reload(null, false);
                return;
            }
            currentStatusFilter = status;
            tableRequestList.ajax.reload();
        });

        // Skeleton transition
        setTimeout(function() {
            $('#skeleton-content').hide();
            $('#actual-content').fadeIn(200, function() {
                tableRequestList.columns.adjust().draw();
                if (isDesktopKeyboardDevice()) {
                    $('#scan-pack-input').focus();
                }
            });
        }, 300);

        // Helper Bootstrap Modal show/hide (BS5 & jQuery fallback)
        function showPackModal() {
            var el = document.getElementById('modal-scan-pack-spk');
            if (window.bootstrap && bootstrap.Modal) {
                bootstrap.Modal.getOrCreateInstance(el).show();
            } else {
                $(el).modal('show');
            }
        }

        function hidePackModal() {
            var el = document.getElementById('modal-scan-pack-spk');
            if (window.bootstrap && bootstrap.Modal) {
                var instance = bootstrap.Modal.getInstance(el);
                if (instance) instance.hide();
            } else {
                $(el).modal('hide');
            }
        }

        $('#modal-scan-pack-spk').on('hidden.bs.modal', function() {
            scannedPackCode = '';
            if (isDesktopKeyboardDevice()) {
                $('#scan-pack-input').focus();
            }
        });

        // ---------------------------------------------------------------
        // SCAN NO. PACK -> CHECK PACK -> POPUP PILIH SPK -> CONFIRM PRT
        // ---------------------------------------------------------------
        $('#scan-pack-input').on('keypress', function(e) {
            if (e.which === 13) {
                e.preventDefault();
                unlockAudioPlayback();
                var packCode = $(this).val().trim();
                processScanPack(packCode);
            }
        });

        $('#btn-submit-scan').on('click', function() {
            unlockAudioPlayback();
            var packCode = $('#scan-pack-input').val().trim();
            processScanPack(packCode);
        });

        function processScanPack(packCode) {
            if (!packCode || isProcessingScan) return;
            isProcessingScan = true;
            if (!isDesktopKeyboardDevice()) {
                $('#scan-pack-input').blur();
            }

            Swal.fire({
                title: 'Checking Pack...',
                text: 'Validating Pack No. or Internal Code in WRH. Production 1 (PRO)...',
                allowOutsideClick: false,
                didOpen: function() {
                    Swal.showLoading();
                }
            });

            $.ajax({
                url: BASE_URL + '/check_pack',
                type: 'POST',
                data: {
                    pack_code: packCode
                },
                dataType: 'json',
                success: function(res) {
                    Swal.close();
                    if (res.status == 1) {
                        playAppSound('scan_success');
                        scannedPackCode = res.pack.pack_code;
                        populateScanPackModal(res.pack, res.coils, res.spk_list);
                        showPackModal();
                    } else {
                        playAppSound('scan_error');
                        Swal.fire({
                            icon: 'error',
                            title: 'Pack Scan Rejected',
                            text: res.message || 'Invalid pack.'
                        });
                    }
                },
                error: function() {
                    playAppSound('scan_error');
                    Swal.fire('Error', 'A network error occurred while checking the pack.', 'error');
                },
                complete: function() {
                    isProcessingScan = false;
                }
            });
        }

        // Modal yang sama dipakai untuk scan satu pack dan checklist pack
        function setModalMode(batch) {
            isBatchMode = batch;
            $('#modal-batch-packs').toggle(batch);
            $('#modal-single-coils').toggle(!batch);
            $('#modal-pack-title').text(batch ? 'Confirm Pack Transfer & Select SPK No.' : 'Confirm Pack Scan & Select SPK No.');
            $('#modal-pack-label').text(batch ? 'Selected Packs' : 'Pack No.');
            resetConfirmButton();
        }

        function resetConfirmButton() {
            var label = isBatchMode ? 'Move ' + selectedPacks.size + ' Pack(s) to PRT' : 'Move Pack to PRT';
            $('#btn-confirm-scan-pack')
                .prop('disabled', isBatchMode && failedPacks.size > 0)
                .html('<i class="fa fa-check-circle me-1"></i> ' + label);
        }

        function setFailedPacks(list) {
            failedPacks.clear();
            $.each(list || [], function(_, f) {
                failedPacks.set(f.pack_code, f.message);
            });
        }

        function renderCoilRows(coils) {
            return $.map(coils || [], function(c, idx) {
                return '<tr>' +
                    '<td class="text-center">' + (idx + 1) + '</td>' +
                    '<td><div class="fw-semibold">' + escHtml(c.nm_material || '-') + '</div><small class="text-muted">' + escHtml(c.id_material || '') + '</small></td>' +
                    '<td>' + escHtml(c.no_coil || '-') + '</td>' +
                    '<td><code>' + escHtml(c.kode_internal || '-') + '</code></td>' +
                    '<td class="text-end">' + formatWeight(c.net_weight) + '</td>' +
                    '</tr>';
            }).join('');
        }

        // Rincian coil dilipat per pack; langsung terbuka bila hanya satu pack yang dipilih
        function renderBatchCoils(code, open) {
            var rows = renderCoilRows(packCoils[code]);
            if (!rows) return '';
            return '<tr class="batch-coils"' + (open ? '' : ' style="display:none;"') + '><td></td><td colspan="5" class="p-2">' +
                '<table class="table table-bordered table-sm mb-0 small"><thead class="table-light"><tr>' +
                '<th width="6%" class="text-center">No</th><th>Material</th><th width="20%">Coil No.</th><th width="24%">Internal Code</th><th width="18%" class="text-end">Net Weight (Kg)</th>' +
                '</tr></thead><tbody>' + rows + '</tbody></table></td></tr>';
        }

        function renderBatchPacks() {
            var totals = selectedPackTotals();
            $('#modal-pack-code').text(totals.packs + ' Pack(s)');
            $('#modal-pack-summary').text(totals.coils + ' Coil | ' + formatWeight(totals.weight) + ' Kg');

            // Pack bermasalah ditaruh paling atas supaya langsung terlihat
            var rows = Array.from(selectedPacks.values()).sort(function(a, b) {
                return failedPacks.has(b.pack_code) - failedPacks.has(a.pack_code);
            });
            var open = rows.length === 1;
            $('#modal-batch-body').html(rows.map(function(p, idx) {
                var error = failedPacks.get(p.pack_code);
                return '<tr' + (error ? ' class="table-danger"' : '') + '>' +
                    '<td class="text-center">' + (idx + 1) + '</td>' +
                    '<td class="fw-semibold text-nowrap">' + (packCoils[p.pack_code] ? '<button type="button" class="btn btn-sm btn-link p-0 me-1 btn-toggle-coils" aria-expanded="' + open + '" title="Show/hide coil details" aria-label="Show/hide coil details of ' + escAttr(p.pack_code) + '"><i class="fa ' + (open ? 'fa-chevron-down' : 'fa-chevron-right') + '"></i></button>' : '') + escHtml(p.pack_code) + '</td>' +
                    '<td>' + renderMaterials(p.materials) + (error ? '<div class="text-danger small fw-semibold">' + escHtml(error) + '</div>' : '') + '</td>' +
                    '<td class="text-center">' + escHtml(p.roll_count) + '</td>' +
                    '<td class="text-end">' + formatWeight(p.total_nw) + '</td>' +
                    '<td class="text-center"><button type="button" class="btn btn-sm btn-outline-danger btn-remove-pack" data-pack="' + escAttr(p.pack_code) + '" title="Remove pack" aria-label="Remove pack ' + escAttr(p.pack_code) + '"><i class="fa fa-times"></i></button></td>' +
                    '</tr>' + renderBatchCoils(p.pack_code, open);
            }).join(''));
            $('#modal-batch-warning').toggle(failedPacks.size > 0);
            resetConfirmButton();
        }

        function openBatchModal() {
            if (!selectedPacks.size || isProcessingScan) return;
            unlockAudioPlayback();
            isProcessingScan = true;

            Swal.fire({
                title: 'Checking Packs...',
                text: 'Validating the selected packs in WRH. Production 1 (PRO)...',
                allowOutsideClick: false,
                didOpen: function() {
                    Swal.showLoading();
                }
            });

            $.ajax({
                url: BASE_URL + '/check_packs',
                type: 'POST',
                data: {
                    pack_codes: Array.from(selectedPacks.keys())
                },
                dataType: 'json',
                success: function(res) {
                    Swal.close();
                    if (res.status == 1) {
                        packCoils = res.coils || {};
                        setFailedPacks(res.failed);
                        setModalMode(true);
                        renderBatchPacks();
                        populateSpkSelect(res.spk_list);
                        playAppSound(failedPacks.size ? 'scan_error' : 'scan_success');
                        showPackModal();
                    } else {
                        playAppSound('scan_error');
                        Swal.fire('Error', res.message || 'Invalid packs.', 'error');
                    }
                },
                error: function() {
                    playAppSound('scan_error');
                    Swal.fire('Error', 'A network error occurred while checking the packs.', 'error');
                },
                complete: function() {
                    isProcessingScan = false;
                }
            });
        }

        function populateScanPackModal(pack, coils, spkList) {
            setModalMode(false);
            $('#modal-pack-code').text(pack.pack_code);
            $('#modal-pack-summary').text(
                (pack.coil_count || 0) + ' Coil | ' +
                Number(pack.total_net_weight || 0).toLocaleString('id-ID', {
                    minimumFractionDigits: 2,
                    maximumFractionDigits: 2
                }) + ' Kg'
            );

            $('#modal-pack-coils-body').html(renderCoilRows(coils) || '<tr><td colspan="5" class="text-center text-muted">No coils.</td></tr>');
            populateSpkSelect(spkList);
        }

        function populateSpkSelect(spkList) {
            var $select = $('#select-spk-scan');
            if ($select.data('select2')) {
                $select.select2('destroy');
            }

            var optsHtml = '<option value="">-- Select SPK No. --</option>';
            $.each(spkList || [], function(_, s) {
                var prodText = s.produk_summary ? ' - ' + s.produk_summary : '';
                var label = s.spk_no + ' (' + s.status + ' | ' + s.tgl_spk + ')' + prodText;
                optsHtml += '<option value="' + escAttr(s.id) + '" data-spk="' + escAttr(s.spk_no) + '">' + escHtml(label) + '</option>';
            });
            $select.html(optsHtml);

            if ($.fn.select2) {
                $select.select2({
                    dropdownParent: $('#modal-scan-pack-spk'),
                    width: '100%',
                    placeholder: '-- Select SPK No. --',
                    allowClear: true
                });
            }
        }

        $('#btn-confirm-scan-pack').on('click', function() {
            unlockAudioPlayback();
            var spkId = ($('#select-spk-scan').val() || '').trim();
            var spkNo = $('#select-spk-scan option:selected').attr('data-spk');
            if (isBatchMode ? !selectedPacks.size : !scannedPackCode) {
                playAppSound('scan_error');
                Swal.fire('Error', 'Pack data not found, please scan again.', 'error');
                return;
            }
            if (!spkId || !spkNo) {
                playAppSound('scan_error');
                Swal.fire('Attention', 'Please select the SPK No. first.', 'warning');
                return;
            }

            var batch = isBatchMode;
            var movedPackCode = scannedPackCode;
            var $btn = $(this);
            $('.btn-remove-pack').prop('disabled', true);
            $btn.prop('disabled', true).html('<i class="fa fa-spinner fa-spin me-1"></i> Processing...');

            $.ajax({
                url: BASE_URL + (batch ? '/confirm_move_packs' : '/confirm_scan_pack'),
                type: 'POST',
                data: $.extend({
                    spk_no: spkNo,
                    id_spk: spkId
                }, batch ? {
                    pack_codes: Array.from(selectedPacks.keys())
                } : {
                    pack_code: movedPackCode
                }),
                dataType: 'json',
                success: function(res) {
                    if (res.status == 1) {
                        playAppSound('scan_success');
                        if (batch) {
                            selectedPacks.clear();
                        } else {
                            selectedPacks.delete(movedPackCode);
                        }
                        syncPackSelection();
                        hidePackModal();
                        $('#scan-pack-input').val('');
                        if (isDesktopKeyboardDevice()) {
                            $('#scan-pack-input').focus();
                        }
                        if (res.counts) {
                            $('#badge-count-waiting').text(res.counts.waiting || 0);
                            $('#badge-count-released').text(res.counts.released || 0);
                            $('#badge-count-closed').text(res.counts.closed || 0);
                            $('#badge-count-all').text(res.counts.all || 0);
                        }
                        tableRequestList.ajax.reload(null, false);
                        if (tableManualPack) tableManualPack.ajax.reload(null, false);
                        Swal.fire({
                            icon: 'success',
                            title: batch ? 'Transfer Successful' : 'Scan Successful',
                            text: res.message,
                            timer: 1500,
                            showConfirmButton: false
                        });
                    } else {
                        playAppSound('scan_error');
                        if (batch && (res.failed || []).length) {
                            setFailedPacks(res.failed);
                            renderBatchPacks();
                        }
                        Swal.fire({
                            icon: 'error',
                            title: batch ? 'Transfer Failed' : 'Scan Failed',
                            text: res.message || 'Failed to process the pack transfer.'
                        });
                    }
                },
                error: function() {
                    playAppSound('scan_error');
                    Swal.fire('Error', 'A network error occurred while confirming the pack.', 'error');
                },
                complete: function() {
                    $('.btn-remove-pack').prop('disabled', false);
                    resetConfirmButton();
                }
            });
        });

        // ---------------------------------------------------------------
        // CAMERA QR SCANNER (SCAN NO. PACK - MOBILE REAR CAMERA READY)
        // ---------------------------------------------------------------
        var html5QrcodeScanner = null;

        $('#btn-open-camera').click(function() {
            unlockAudioPlayback();
            var isSecureOrigin = (window.location.protocol === 'https:' ||
                window.location.hostname === 'localhost' ||
                window.location.hostname === '127.0.0.1');

            if (!isSecureOrigin && !navigator.mediaDevices) {
                Swal.fire({
                    icon: 'warning',
                    title: 'Camera Access Requires HTTPS',
                    text: 'Phone/tablet browsers block the camera on non-localhost HTTP connections. Use HTTPS or manual input / a Bluetooth scanner.'
                });
                return;
            }

            $('#camera-container').slideDown(200, function() {
                if (!html5QrcodeScanner) {
                    html5QrcodeScanner = new Html5QrcodeScanner("qr-reader", {
                        fps: 10,
                        qrbox: function(viewfinderWidth, viewfinderHeight) {
                            var minEdge = Math.min(viewfinderWidth, viewfinderHeight);
                            var boxSize = Math.max(150, Math.min(250, Math.floor(minEdge * 0.72)));
                            return { width: boxSize, height: boxSize };
                        },
                        aspectRatio: 1.0,
                        rememberLastUsedCamera: true,
                        videoConstraints: {
                            facingMode: { ideal: "environment" }
                        }
                    });
                    html5QrcodeScanner.render(onScanSuccess);
                } else {
                    try {
                        html5QrcodeScanner.resume();
                    } catch (e) {}
                }
            });
        });

        $('#btn-close-camera').click(function() {
            $('#camera-container').slideUp();
            if (html5QrcodeScanner) {
                try {
                    html5QrcodeScanner.pause(true);
                } catch (e) {}
            }
        });

        function onScanSuccess(decodedText) {
            try {
                html5QrcodeScanner.pause(true);
            } catch (e) {}
            $('#camera-container').slideUp();
            $('#scan-pack-input').val(decodedText);
            processScanPack(decodedText);
        }

        function escHtml(str) {
            if (str === null || str === undefined) return '';
            var div = document.createElement('div');
            div.appendChild(document.createTextNode(String(str)));
            return div.innerHTML;
        }

        function escAttr(str) {
            return String(str || '')
                .replace(/&/g, '&amp;')
                .replace(/"/g, '&quot;')
                .replace(/'/g, '&#39;')
                .replace(/</g, '&lt;')
                .replace(/>/g, '&gt;');
        }
    });
</script>
