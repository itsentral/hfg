<?php
if (PHP_SAPI !== 'cli') exit;
define('BASEPATH', __DIR__);
require dirname(__DIR__, 3) . '/helpers/ros_bm_helper.php';

function verifyBm($condition, $message)
{
    if (!$condition) throw new RuntimeException($message);
}

function verifyBmRejection($callable, $message)
{
    try {
        $callable();
    } catch (DomainException $e) {
        verifyBm(strpos($e->getMessage(), $message) !== false, $e->getMessage());
        return;
    }
    throw new RuntimeException('Expected rejection: ' . $message);
}

$components = [];
foreach (ros_bm_fields() as $code => [$label]) {
    $components[$code] = ['label' => $label, 'nominal' => '0.00'];
}
$components['cost_bm']['nominal'] = '100.49';
$components['cost_ppn']['nominal'] = '200.49';
$payments = [(object) ['id' => 1, 'nominal' => '300.98'], (object) ['id' => 2, 'nominal' => '300.98']];
$totals = ros_bm_journal_totals($payments, [1 => $components, 2 => $components]);
verifyBm(array_sum($totals) === 602 && $totals['gl_bm'] === 201 && $totals['gl_ppn_impor'] === 401, 'Rounded component totals');
verifyBm(ros_bm_journal_totals($payments, [1 => $components]) === [], 'Historical component data must stay unknown');
verifyBmRejection(fn() => ros_bm_journal_totals([(object) ['id' => 1, 'nominal' => '301.00']], [1 => $components]), 'do not match');
$incomplete = $components;
unset($incomplete['cost_ppn']);
verifyBmRejection(fn() => ros_bm_journal_totals([$payments[0]], [1 => $incomplete]), 'incomplete');
verifyBm(ros_bm_decimal(ros_bm_to_cents('-20.01')) === '-20.01', 'Exact signed decimal conversion');

$combined = [(object) ['field' => 'gl_hutang_dagang']];
$split = [(object) ['field' => 'gl_bm'], (object) ['field' => 'gl_ppn_impor']];
ros_bm_validate_journal($combined, []);
ros_bm_validate_journal($split, $totals);
verifyBmRejection(fn() => ros_bm_validate_journal(array_merge($combined, $split), $totals), 'both the total and the components');
verifyBmRejection(fn() => ros_bm_validate_journal($split, []), 'historical BM');
verifyBmRejection(fn() => ros_bm_validate_journal([$split[0]], $totals), 'non-zero BM component');
verifyBmRejection(fn() => ros_bm_validate_journal(array_merge($split, [$split[0]]), $totals), 'non-zero BM component');

echo "ROS BM component regression checks passed.\n";
