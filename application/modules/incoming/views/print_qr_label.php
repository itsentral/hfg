<!DOCTYPE html>
<html>

<head>
    <title>Print QR Label - Pack</title>
    <style>
        @media print {
            .no-print {
                display: none;
            }

            .page-break {
                page-break-after: always;
            }

            body {
                -webkit-print-color-adjust: exact !important;
                print-color-adjust: exact !important;
            }
        }

        body {
            font-family: Arial, sans-serif;
            font-size: 12px;
            margin: 0;
            padding: 10px;
        }

        .label-container {
            width: 380px;
            border: 2px solid #000;
            padding: 12px;
            margin-bottom: 20px;
            display: inline-block;
            vertical-align: top;
            margin-right: 10px;
        }

        .header-label {
            text-align: center;
            font-weight: bold;
            border-bottom: 1px solid #000;
            margin-bottom: 10px;
            padding-bottom: 5px;
            font-size: 14px;
        }

        .qr-code {
            float: right;
            margin-left: 10px;
            position: relative;
        }

        .thickness-badge {
            position: absolute;
            bottom: -5px;
            right: 0;
            background-color: #fff;
            padding: 1px 6px;
            font-size: 7px;
            font-weight: bold;
            text-align: center;
            border: 1px solid #ccc;
        }

        .info-table td {
            vertical-align: top;
            font-size: 11px;
            padding: 2px 4px;
        }

        .info-table td.label-td {
            font-weight: bold;
            white-space: nowrap;
            width: 110px;
        }

        .material-list {
            margin: 0;
            padding-left: 12px;
            font-size: 10px;
        }

        .material-list li {
            margin-bottom: 1px;
        }

        .internal-code {
            overflow-wrap: anywhere;
        }

        .clear {
            clear: both;
        }

        .qr-grid {
            display: flex;
            flex-wrap: wrap;
            gap: 10px;
            margin-top: 8px;
            padding-top: 8px;
            border-top: 1px solid #000;
            clear: both;
        }

        .qr-item {
            flex: 0 0 calc(50% - 5px);
            min-width: 0;
            text-align: center;
            break-inside: avoid;
            page-break-inside: avoid;
        }

        .qr-item-code {
            font-size: 10px;
            font-weight: bold;
            overflow-wrap: anywhere;
            margin-bottom: 3px;
        }

        .qr-item img {
            display: block;
            width: 120px;
            height: 120px;
            margin: 0 auto;
        }

        .qr-grid-thickness {
            margin-top: 4px;
            text-align: right;
        }

        .qr-grid-thickness .thickness-badge {
            position: static;
            display: inline-block;
        }
    </style>
</head>

<body onload="window.print();">
    <div class="no-print" style="background: #fdfd96; padding: 10px; margin-bottom: 20px;">
        <button onclick="window.print()">Print Now</button>
        <p><i>Make sure the label printer is ready. Click Print to print all pack labels.</i></p>
    </div>

    <?php foreach ($results as $row): ?>
        <?php
        $internal_codes = $row['kode_internal'] ?? [];
        $multiple_codes = count($internal_codes) > 1;
        $qr_images = [];
        foreach ($internal_codes as $code) {
            require_once APPPATH . 'third_party/phpqrcode/qrlib.php';
            ob_start();
            QRcode::png($code, null, QR_ECLEVEL_M, 4, 1);
            $qr_images[] = ['code' => $code, 'image' => base64_encode(ob_get_clean())];
        }
        ?>
        <div class="label-container">
            <div class="header-label">PACK LABEL</div>

            <?php if (!$multiple_codes): ?>
                <div class="qr-code">
                    <?php if (!empty($qr_images)): ?>
                        <img src="data:image/png;base64,<?= $qr_images[0]['image'] ?>" style="width: 120px; height: 120px; display: block;">
                    <?php else: ?>
                        <span>QR unavailable</span>
                    <?php endif; ?>

                    <?php if (!empty($row['thicknesses'])): ?>
                        <div class="thickness-badge">
                            <?= implode(' + ', array_map('htmlspecialchars', $row['thicknesses'])) ?>
                        </div>
                    <?php endif; ?>
                </div>
            <?php endif; ?>

            <table class="info-table">
                <?php if (!$multiple_codes): ?>
                    <tr>
                        <td class="label-td">Internal Code</td>
                        <td class="internal-code">: <?= htmlspecialchars((string) ($internal_codes[0] ?? '-')) ?></td>
                    </tr>
                <?php endif; ?>
                <tr>
                    <td class="label-td">ROS No.</td>
                    <td>: <?= htmlspecialchars((string) $row['no_ros']) ?></td>
                </tr>
                <tr>
                    <td class="label-td">Material</td>
                    <td>:
                        <?php if (count($row['materials'] ?? []) === 1): ?>
                            <?= htmlspecialchars((string) $row['materials'][0]) ?>
                        <?php else: ?>
                            <ul class="material-list">
                                <?php foreach ($row['materials'] as $mat): ?>
                                    <li><?= htmlspecialchars((string) $mat) ?></li>
                                <?php endforeach; ?>
                            </ul>
                        <?php endif; ?>
                    </td>
                </tr>
                <tr>
                    <td class="label-td">Total Net Weight</td>
                    <td>: <?= number_format((float) $row['total_nw'], 2) ?> Kg</td>
                </tr>
                <tr>
                    <td class="label-td">Total Gross Weight</td>
                    <td>: <?= number_format((float) $row['total_gw'], 2) ?> Kg</td>
                </tr>
                <tr>
                    <td class="label-td">Dest. Warehouse</td>
                    <td>
                        : <?= !empty($row['nm_gudang_tujuan']) ? htmlspecialchars((string) $row['nm_gudang_tujuan']) . ' (' . htmlspecialchars((string) $row['kd_gudang_ke']) . ')' : '-' ?>
                        <?php if ($row['kd_gudang_ke'] === 'PRO'): ?>
                            <span style="display:inline-block; width:12px; height:12px; background-color:#000; border-radius:50%; margin-left:4px; vertical-align:middle;"></span>
                        <?php endif; ?>
                    </td>
                </tr>
                <?php if ($multiple_codes): ?>
                    <tr>
                        <td class="label-td">Internal Code</td>
                        <td class="internal-code">:
                            <ul class="material-list">
                                <?php foreach ($internal_codes as $code): ?>
                                    <li><?= htmlspecialchars((string) $code) ?></li>
                                <?php endforeach; ?>
                            </ul>
                        </td>
                    </tr>
                <?php endif; ?>
            </table>
            <?php if ($multiple_codes): ?>
                <div class="qr-grid">
                    <?php foreach ($qr_images as $qr): ?>
                        <div class="qr-item">
                            <div class="qr-item-code"><?= htmlspecialchars((string) $qr['code']) ?></div>
                            <img src="data:image/png;base64,<?= $qr['image'] ?>" alt="QR <?= htmlspecialchars((string) $qr['code']) ?>">
                        </div>
                    <?php endforeach; ?>
                </div>
                <?php if (!empty($row['thicknesses'])): ?>
                    <div class="qr-grid-thickness">
                        <span class="thickness-badge"><?= implode(' + ', array_map('htmlspecialchars', $row['thicknesses'])) ?></span>
                    </div>
                <?php endif; ?>
            <?php endif; ?>
            <div class="clear"></div>
        </div>
    <?php endforeach; ?>
</body>

</html>
