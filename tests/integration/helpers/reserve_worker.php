<?php
declare(strict_types=1);
// Child process used by the concurrency test: one reservation attempt.
require __DIR__.'/../bootstrap.php';
[, $tenant, $modelId, $key] = $argv;
$db = test_pdo();
$s = $db->prepare('SELECT * FROM ai_models WHERE id=?');
$s->execute([(int)$modelId]);
$model = $s->fetch();
usleep(random_int(0, 20000));
try { (new CostEngine($db))->reserve((int)$tenant, $model, 8000, 'task:'.$key, $key); echo "OK\n"; }
catch (BudgetExceeded $e) { echo "BUDGET\n"; }
catch (Throwable $e) { echo 'ERR '.$e::class.' '.$e->getMessage()."\n"; }
