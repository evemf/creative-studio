<?php
declare(strict_types=1);
// Integration tests against a real, disposable MySQL/MariaDB database.
// Run: STUDIO_TEST_DSN='mysql:host=localhost;dbname=studio_test' STUDIO_TEST_USER=.. STUDIO_TEST_PASS=.. php tests/integration/cost_engine.php
// WARNING: drops every table in the target database.
require __DIR__.'/bootstrap.php';

$db = test_db_fresh();
$cost = new CostEngine($db);
$t1 = test_tenant($db, 'Cliente A');
$t2 = test_tenant($db, 'Cliente B');
$model = fn(string $class, array $extra = []) => test_model($db, $class, $extra);

// --- migrations are idempotent
check(migrations_run($db) === [], 'second migration run applies nothing');

// --- free quota: zero cost, daily cap enforced atomically
$free = $model('free_quota', ['daily_request_limit' => 2]);
check(CostEngine::estimate($free, 4000, 1000) === 0, 'free estimate is zero');
$cost->reserve($t1, $free, 0, 'job:1:copy', 'k1');
$again = $cost->reserve($t1, $free, 0, 'job:1:copy', 'k1');
check($again['estimated'] === 0, 'idempotent free reservation');
$cost->reserve($t1, $free, 0, 'job:1:copy', 'k2');
expect(FreeQuotaExhausted::class, fn() => $cost->reserve($t1, $free, 0, 'job:1:copy', 'k3'), 'daily free cap');

// --- unknown cost is never executed; client and admin are notified
$unknown = $model('unknown');
check(CostEngine::estimate($unknown, 100, 100) === null, 'unknown estimate is null');
expect(CostUnknown::class, fn() => $cost->reserve($t1, $unknown, null, 'job:1:copy', 'k4'), 'unknown blocked');
check((int)$db->query("SELECT COUNT(*) FROM notifications WHERE kind='cost_unknown'")->fetchColumn() === 2, 'unknown cost notifies client+admin');
$paidNoPrice = $model('paid');
check(CostEngine::estimate($paidNoPrice, 100, 100) === null, 'paid without prices is unknown');

// --- paid: default policy blocks
$paid = $model('paid', ['input_micros_per_mtok' => 500_000, 'output_micros_per_mtok' => 1_500_000]);
$est = CostEngine::estimate($paid, 40_000, 2000); // 10k in, 2k out => 5000 + 3000 micros
check($est === 8000, 'paid estimate '.$est);
expect(AuthorizationRequired::class, fn() => $cost->reserve($t1, $paid, $est, 'job:7:copy', 'p1'), 'paid blocked by default');

// --- client approval flow, with budget reservation and reconciliation
$cost->setPolicy($t1, 'client_approval', 1_000_000, 0);
$cost->setPolicy(0, 'block', 10_000_000, 0);
$db->prepare("INSERT INTO brands(tenant_id,name,context) VALUES(?,?,?)")->execute([$t1, 'Marca', '']);
$brand = (int)$db->lastInsertId();
$db->prepare("INSERT INTO jobs(id,tenant_id,brand_id,brief,results,status) VALUES(7,?,?,?,'{}','authorization')")->execute([$t1, $brand, 'x']);
try { $cost->reserve($t1, $paid, $est, 'job:7:copy', 'p2'); throw new RuntimeException('expected auth'); }
catch (AuthorizationRequired $e) { $authId = $e->authorizationId; }
check($authId > 0, 'pending authorization created');
try { $cost->reserve($t1, $paid, $est, 'job:7:copy', 'p3'); } catch (AuthorizationRequired $e) { check($e->authorizationId === $authId, 'authorization deduplicated'); }
expect(InvalidArgumentException::class, fn() => $cost->decide($authId, $t2, true, 99, false), 'other tenant cannot decide');
$cost->decide($authId, $t1, true, 1, false);
check($db->query('SELECT status FROM jobs WHERE id=7')->fetchColumn() === 'queued', 'approval requeues job');
$r = $cost->reserve($t1, $paid, $est, 'job:7:copy', 'p4');
$b = $cost->budget($t1);
check((int)$b['reserved_micros'] === 8000, 'budget reserved');
check((int)$cost->budget(0)['reserved_micros'] === 8000, 'platform budget reserved');
$cost->settle($r['id'], 6500);
$b = $cost->budget($t1);
check((int)$b['reserved_micros'] === 0 && (int)$b['spent_micros'] === 6500, 'settled with real cost');
$cost->settle($r['id'], 6500);
check((int)$cost->budget($t1)['spent_micros'] === 6500, 'settle is idempotent');
expect(AuthorizationRequired::class, fn() => $cost->reserve($t1, $paid, $est, 'job:7:copy', 'p5'), 'authorization is single-use');

// --- admin approval cannot be granted by the client
$cost->setPolicy($t2, 'admin_approval', 1_000_000, 0);
try { $cost->reserve($t2, $paid, $est, 'task:3', 'a1'); } catch (AuthorizationRequired $e) { $aid = $e->authorizationId; }
expect(InvalidArgumentException::class, fn() => $cost->decide($aid, $t2, true, 5, false), 'client cannot approve admin-level cost');
$cost->decide($aid, $t2, false, 1, true);
check($db->query("SELECT status FROM cost_authorizations WHERE id=$aid")->fetchColumn() === 'rejected', 'admin rejection stored');
check((int)$db->query("SELECT COUNT(*) FROM audit_log WHERE action IN ('cost.approve','cost.reject')")->fetchColumn() === 2, 'decisions audited');

// --- budgets: tenant and platform ceilings
$cost->setPolicy($t2, 'auto_within_budget', 10_000, 0);
$cost->reserve($t2, $paid, 8000, 'task:4', 'b1');
expect(BudgetExceeded::class, fn() => $cost->reserve($t2, $paid, 8000, 'task:5', 'b2'), 'tenant budget ceiling');
$cost->setPolicy(0, 'block', 10_000, 0); // platform: 10k, already 6.5k spent + 8k reserved
$cost->setPolicy($t1, 'auto_within_budget', 1_000_000, 0);
expect(BudgetExceeded::class, fn() => $cost->reserve($t1, $paid, 8000, 'job:8:copy', 'b3'), 'platform budget ceiling');
$released = $db->query("SELECT id FROM cost_reservations WHERE idempotency_key='b1'")->fetchColumn();
$cost->release((int)$released);
check((int)$cost->budget($t2)['reserved_micros'] === 0, 'release frees reservation');

// --- concurrency: 12 processes race for a budget that fits exactly 5 calls
$cost->setPolicy(0, 'block', 100_000_000, 0);
$t3 = test_tenant($db, 'Concurrente');
$cost->setPolicy($t3, 'auto_within_budget', 40_000, 0);
$procs = [];
$pipes = [];

for ($i = 0; $i < 12; $i++) {
    $procs[$i] = proc_open(
        [
            PHP_BINARY,
            __DIR__.'/reserve_worker.php',
            (string)$t3,
            (string)$paid['id'],
            'race'.$i
        ],
        [
            1 => ['pipe', 'w'],
            2 => ['pipe', 'w']
        ],
        $pipes[$i]
    );

    if (!is_resource($procs[$i])) {
        throw new RuntimeException('Cannot start reservation worker');
    }
}

$ok = 0;
$rejected = 0;
$errors = [];

foreach ($procs as $i => $p) {
    $out = trim(stream_get_contents($pipes[$i][1]));
    $err = trim(stream_get_contents($pipes[$i][2]));

    fclose($pipes[$i][1]);
    fclose($pipes[$i][2]);

    $exitCode = proc_close($p);

    if ($exitCode !== 0 || $err !== '') {
        $errors[] = "Worker $i: $exitCode $out $err";
    } elseif ($out === 'OK') {
        $ok++;
    } elseif ($out === 'BUDGET') {
        $rejected++;
    } else {
        $errors[] = "Worker $i: unexpected output $out";
    }
}

check(count($errors) === 0, 'workers without errors: '.implode('; ', $errors));
check($rejected === 7, "exactly 7 reservations rejected (got $rejected)");

$b = $cost->budget($t3);
check($ok === 5, "exactly 5 concurrent reservations succeed (got $ok)");
check((int)$b['reserved_micros'] === 40_000, 'reserved total matches budget');

// --- stale reservations from crashed workers are released
$db->exec("UPDATE cost_reservations SET created_at = UTC_TIMESTAMP() - INTERVAL 2 HOUR WHERE tenant_id=$t3");
check($cost->releaseStale(30) === 5 && (int)$cost->budget($t3)['reserved_micros'] === 0, 'stale reservations released');

// --- Unapproved GPU requests expire without releasing or creating spend.
$auth = $db->prepare("INSERT INTO cost_authorizations(tenant_id,task_ref,model_id,estimated_micros,status,created_at) VALUES(?,?,?,?,?,UTC_TIMESTAMP()-INTERVAL 2 DAY)");
foreach (['pending','approved'] as $state) $auth->execute([$t1,'audio:999',$paid['id'],8000,$state]);
check($cost->expirePendingGpuAuthorizations()===1,'old pending GPU approval expired');
check($cost->expirePendingGpuAuthorizations()===0,'expiry idempotent');
check((int)$db->query("SELECT COUNT(*) FROM cost_authorizations WHERE task_ref='audio:999' AND status='approved'")->fetchColumn()===1,'approved authorization preserved');

// --- threshold notification
check((int)$db->query("SELECT COUNT(*) FROM notifications WHERE kind='budget_threshold'")->fetchColumn() >= 1, 'threshold alert raised');

echo "Cost engine integration OK (".test_checks()." checks)\n";
