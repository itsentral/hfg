<?php
defined('BASEPATH') or exit('No direct script access allowed');

function ros_bm_fields()
{
    return [
        'cost_bm' => ['BM', 'gl_bm'],
        'cost_bm_kite' => ['BM Kite', 'gl_bm_kite'],
        'cost_bmt' => ['BMT', 'gl_bmt'],
        'cost_cukai' => ['Excise Duty', 'gl_cukai'],
        'cost_ppn' => ['PPN', 'gl_ppn_impor'],
        'cost_ppnbm' => ['PPnBM', 'gl_ppnbm'],
        'cost_pph_import' => ['PPH Import', 'gl_pph_impor'],
    ];
}

function ros_bm_components_by_payment($db, array $ids)
{
    $ids = array_values(array_unique(array_filter($ids)));
    if (!$ids) return [];

    $query = $db->where_in('id_ros_payment', $ids)->get('tr_ros_payment_component');
    if (!$query) throw new RuntimeException('Could not read BM payment components.');

    $indexed = [];
    foreach ($query->result_array() as $row) {
        $indexed[$row['id_ros_payment']][$row['component_code']] = $row['nominal'];
    }
    $result = [];
    foreach ($indexed as $id => $values) {
        foreach (ros_bm_fields() as $code => [$label]) {
            if (isset($values[$code])) {
                $result[$id][$code] = ['label' => $label, 'nominal' => $values[$code]];
            }
        }
    }
    return $result;
}

function ros_bm_to_cents($amount)
{
    // Nilai DECIMAL(18,2) dari MySQL berupa string.
    $value = (string) ($amount ?? '0');
    if (!preg_match('/^-?\d{1,16}(?:\.\d{1,2})?$/D', $value)) {
        throw new DomainException('Invalid BM amount.');
    }
    [$whole, $fraction] = array_pad(explode('.', ltrim($value, '-'), 2), 2, '');
    $cents = (int) $whole * 100 + (int) str_pad($fraction, 2, '0');
    return $value[0] === '-' ? -$cents : $cents;
}

function ros_bm_decimal($cents)
{
    $abs = abs($cents);
    return ($cents < 0 ? '-' : '') . intdiv($abs, 100) . '.' . str_pad((string) ($abs % 100), 2, '0', STR_PAD_LEFT);
}

function ros_bm_journal_totals(array $payments, array $components)
{
    $fields = ros_bm_fields();
    $totals = array_fill_keys(array_keys($fields), 0);
    $hasLegacy = false;
    foreach ($payments as $payment) {
        $items = $components[$payment->id] ?? [];
        if (!$items) {
            $hasLegacy = true;
            continue;
        }
        if (array_keys($items) !== array_keys($fields)) {
            throw new DomainException('The BM payment has incomplete component data.');
        }
        $sum = 0;
        foreach ($items as $code => $item) {
            $cents = ros_bm_to_cents($item['nominal']);
            $totals[$code] += $cents;
            $sum += $cents;
        }
        if ($sum !== ros_bm_to_cents($payment->nominal)) {
            throw new DomainException('BM components do not match their ROS payment total.');
        }
    }
    if ($hasLegacy) return [];

    // Posting uses whole rupiah. Distribute the remainder so lines add up to the rounded total.
    $rounded = $remainders = [];
    foreach ($totals as $code => $cents) {
        $base = intdiv($cents, 100);
        if ($cents < 0 && $cents % 100 !== 0) $base--;
        $rounded[$code] = $base;
        $remainders[$code] = $cents - $base * 100;
    }
    $remaining = intdiv(array_sum($totals) + 50, 100) - array_sum($rounded);
    arsort($remainders, SORT_NUMERIC);
    foreach (array_slice(array_keys($remainders), 0, $remaining) as $code) {
        $rounded[$code]++;
    }

    $result = [];
    foreach ($fields as $code => [, $journalField]) {
        $result[$journalField] = $rounded[$code];
    }
    return $result;
}

function ros_bm_validate_journal(array $details, array $source)
{
    $keys = array_column(ros_bm_fields(), 1);
    $usage = array_count_values(array_filter(array_column($details, 'field'), 'is_string'));
    if (!array_intersect($keys, array_keys($usage))) return;

    if (isset($usage['gl_hutang_dagang'])) {
        throw new DomainException('The BM journal template contains both the total and the components.');
    }
    foreach ($keys as $key) {
        if (!isset($source[$key])) {
            throw new DomainException('This payment includes historical BM without component data. Use the combined BM journal template.');
        }
        $count = $usage[$key] ?? 0;
        if ($count > 1 || ((float) $source[$key] !== 0.0 && $count !== 1)) {
            throw new DomainException('Map each non-zero BM component once in the journal template.');
        }
    }
}
