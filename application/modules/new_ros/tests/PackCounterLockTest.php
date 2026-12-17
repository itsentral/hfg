<?php
if (PHP_SAPI !== 'cli') exit;
define('BASEPATH', __DIR__);
class BF_Model { public $db; }
require dirname(__DIR__) . '/models/New_ros_model.php';

function check($ok, $message)
{
    if (!$ok) throw new RuntimeException($message);
}

class PackLockFixture
{
    public $database = 'fixture_hfg';
    public $db_debug = true;
    public $active = false;
    public $lockAvailable = true;
    public $events = [];
    private $response;

    public function trans_active() { return $this->active; }
    public function trans_begin() { $this->events[] = 'begin'; $this->active = true; return true; }
    public function trans_commit() { $this->events[] = 'commit'; $this->active = false; return true; }
    public function trans_rollback() { $this->events[] = 'rollback'; $this->active = false; return true; }
    public function close() { $this->events[] = 'close'; $this->active = false; }
    public function query($sql, $bindings = [])
    {
        if (strpos($sql, 'GET_LOCK') !== false) {
            check(!$this->active, 'Counter lock must precede the transaction.');
            check(strlen($bindings[0]) <= 64, 'MySQL lock name too long.');
            $this->events[] = 'lock';
            $this->response = (object) ['acquired' => (int) $this->lockAvailable];
        } elseif (strpos($sql, 'RELEASE_LOCK') !== false) {
            check(!$this->active, 'Counter lock must not be released before commit/rollback.');
            $this->events[] = 'release';
            $this->response = (object) ['released' => 1];
        } else {
            check($this->active, 'Counter read requires a transaction.');
            $this->events[] = 'counter';
            $this->response = (object) ['max_sequence' => '1950'];
        }
        return $this;
    }
    public function row() { return $this->response; }
    public function where($key, $value) { return $this; }
    public function count_all_results($table) { return 0; }
}

$model = (new ReflectionClass(New_ros_model::class))->newInstanceWithoutConstructor();
$db = new PackLockFixture();
$model->db = $db;
$model->with_pack_counter_lock(function () use ($model, $db) {
    $db->trans_begin();
    check($model->generate_pack_code() === 'PCK-' . date('ym') . '-1951', 'Unexpected pack code.');
    $db->trans_commit();
});
check($db->events === ['lock', 'begin', 'counter', 'commit', 'release'], 'Commit order');
check($db->db_debug, 'Database debug setting must be restored.');

$db->events = [];
try {
    $model->with_pack_counter_lock(function () use ($db) {
        $db->trans_begin();
        throw new DomainException('Simulated failure');
    });
} catch (DomainException $e) {
    check($e->getMessage() === 'Simulated failure', 'Original failure should propagate.');
}
check($db->events === ['lock', 'begin', 'rollback', 'release'], 'Failure order');

$db->events = [];
$model->with_pack_counter_lock(function () use ($db) {
    $db->trans_begin();
    return;
});
check($db->events === ['lock', 'begin', 'rollback', 'release'], 'Early return order');

$db->events = [];
$db->lockAvailable = false;
try {
    $model->with_pack_counter_lock(function () {
        throw new RuntimeException('Timed-out caller must not enter the transaction.');
    });
    throw new RuntimeException('Expected lock timeout.');
} catch (DomainException $e) {
    check($db->events === ['lock'] && !$db->trans_active() && $db->db_debug, 'Timeout cleanup');
}

$db->events = [];
try {
    $model->generate_pack_code();
    throw new LogicException('Expected an unprotected generator to fail.');
} catch (RuntimeException $e) {
    check($db->events === [], 'Unprotected generator must not read the counter.');
}

echo "Pack counter lock checks passed.\n";
