<?php
if (PHP_SAPI !== 'cli') exit;
define('BASEPATH', __DIR__);
class Admin_Controller {}
require dirname(__DIR__) . '/controllers/Finalize_incoming.php';

$controller = (new ReflectionClass(Finalize_incoming::class))->newInstanceWithoutConstructor();
$method = new ReflectionMethod($controller, '_allocate_import_gl_by_warehouse');

function coil($material, $value, $warehouse, $weight, $pack)
{
    return [
        'id_ros_material' => $material,
        'total_nilai_inventory' => $value,
        'kd_gudang_ke' => $warehouse,
        'berat_bersih' => $weight,
        'id_ros_pack' => $pack,
        'pack_code' => $pack ? 'PCK-2612-' . $pack : null,
        'is_baby_coil' => 0,
        'qty_roll' => 1,
    ];
}

function check($ok, $message)
{
    if (!$ok) throw new RuntimeException($message);
}

function checkRejected($call, $message)
{
    try {
        $call();
    } catch (DomainException $e) {
        return;
    }
    throw new RuntimeException($message);
}

$ros013 = [
    coil(105, '572181805.60', 'SLI', 42664, 1),
    coil(106, '1923252599.04', 'SLI', 138868, 2),
    coil(107, '395833940.95', 'SLI', 30172, 3),
    coil(108, '397923725.64', 'SLI', 31022, 4),
];
check($method->invoke($controller, $ros013, '3289192072.00') === ['PRO' => 0, 'SLI' => 3289192072], 'ROS 000013 must balance.');

$split = [
    coil(1, '100.50', 'PRO', 1, 1),
    coil(1, '100.50', 'SLI', 1, 2),
    coil(2, '20.49', 'PRO', 10, 3),
];
check($method->invoke($controller, $split, '121.00') === ['PRO' => 71, 'SLI' => 50], 'Each material must reconcile across warehouses.');

$virtual = coil(1, '100.50', 'PRO', 999, 0);
$virtual['qty_roll'] = 2;
check($method->invoke($controller, array_merge($split, [$virtual]), '121.00') === ['PRO' => 71, 'SLI' => 50], 'Non-physical mother coil must not change allocation.');
checkRejected(fn() => $method->invoke($controller, $split, '120.00'), 'Inconsistent source value must be rejected.');
$unpacked = coil(3, '50.00', 'PRO', 1, 0);
checkRejected(fn() => $method->invoke($controller, [$unpacked], '50.00'), 'Missing pack must not receive an inventory share.');

echo "Import inventory rounding checks passed.\n";
