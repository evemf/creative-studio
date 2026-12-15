<?php
declare(strict_types=1);
require_once __DIR__.'/../../src/core.php';
require_once __DIR__.'/../../src/Migrations.php';
require_once __DIR__.'/../../src/Worker.php';

$GLOBALS['__checks'] = 0;
define('TEST_ROOT', dirname(__DIR__, 2));
// Private storage of integration tests goes to a temporary folder, never into the project.
if (!getenv('STUDIO_CONFIG') && getenv('STUDIO_TEST_DSN')) {
    $tmp = sys_get_temp_dir().'/studio-int-'.getmypid();
    @mkdir($tmp, 0700, true);
    file_put_contents("$tmp/config.php", '<?php return '.var_export(['dsn' => getenv('STUDIO_TEST_DSN'), 'user' => (string)getenv('STUDIO_TEST_USER'), 'password' => (string)getenv('STUDIO_TEST_PASS'),
        'generation_free_only' => false, 'trivia_discovery' => false, 'asset_root' => "$tmp/assets", 'voice_root' => "$tmp/voices"], true).';');
    putenv("STUDIO_CONFIG=$tmp/config.php");
    register_shutdown_function(static function () use ($tmp) { if (getmypid() && is_dir($tmp)) exec('rm -rf '.escapeshellarg($tmp)); });
}

function test_pdo(): PDO {
    $dsn = getenv('STUDIO_TEST_DSN');
    if (!$dsn) { fwrite(STDERR, "SKIP: STUDIO_TEST_DSN not set\n"); exit(0); }
    if (!preg_match('/(?:^mysql:|;)dbname=[a-zA-Z0-9_]*_test(?:;|$)/D', $dsn)) { fwrite(STDERR, "Refusing: test database name must end in _test\n"); exit(1); }
    return new PDO($dsn, (string)getenv('STUDIO_TEST_USER'), (string)getenv('STUDIO_TEST_PASS'), [
        PDO::ATTR_EMULATE_PREPARES => false, PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
}

function test_db_fresh(): PDO {
    $db = test_pdo();
    $db->exec('SET FOREIGN_KEY_CHECKS=0');
    foreach ($db->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN) as $t) $db->exec("DROP TABLE `$t`");
    $db->exec('SET FOREIGN_KEY_CHECKS=1');
    schema_apply_base($db, TEST_ROOT.'/schema.sql');
    migrations_run($db);
    return $db;
}

function test_tenant(PDO $db, string $name): int {
    $db->prepare('INSERT INTO tenants(name) VALUES(?)')->execute([$name]);
    return (int)$db->lastInsertId();
}

function test_model(PDO $db, string $class, array $extra = []): array {
    static $n = 0; $n++;
    $row = $extra + ['provider' => 'groq', 'model' => 'test-model-'.$n, 'cost_class' => $class, 'enabled' => 1, 'quality' => 3, 'priority' => 0,
        'input_micros_per_mtok' => null, 'output_micros_per_mtok' => null, 'daily_request_limit' => null, 'stages' => null, 'languages' => null];
    $row['cost_class'] = $class;
    // Precondition of free routes: the operator attested the account cannot be charged.
    if ($class === 'free_quota') $row += ['billing_attestation' => 'no_payment_method', 'billing_attested_at' => gmdate('Y-m-d')];
    $cols = array_keys($row);
    $db->prepare('INSERT INTO ai_models('.implode(',', $cols).') VALUES('.implode(',', array_fill(0, count($cols), '?')).')')->execute(array_values($row));
    $s = $db->prepare('SELECT * FROM ai_models WHERE id=?');
    $s->execute([(int)$db->lastInsertId()]);
    return $s->fetch();
}

function check(bool $cond, string $label): void {
    $GLOBALS['__checks']++;
    if (!$cond) { fwrite(STDERR, "FAIL: $label\n"); exit(1); }
}

function expect(string $class, callable $fn, string $label): void {
    try { $fn(); } catch (Throwable $e) { check($e instanceof $class, "$label (got ".$e::class.': '.$e->getMessage().')'); return; }
    check(false, "$label (no exception)");
}

function test_checks(): int { return $GLOBALS['__checks']; }
