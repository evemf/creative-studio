<?php
declare(strict_types=1);

// Auxiliary process for the concurrency integration test.
if ($argc !== 4) {
    fwrite(STDERR, "Usage: reserve_worker.php tenant modelId key\n");
    exit(2);
}

require __DIR__.'/bootstrap.php';

[, $tenant, $modelId, $key] = $argv;

try {
    if (
        !ctype_digit($tenant) ||
        !ctype_digit($modelId) ||
        (int)$tenant <= 0 ||
        (int)$modelId <= 0 ||
        trim($key) === ''
    ) {
        throw new InvalidArgumentException('Invalid worker arguments');
    }

    $db = test_pdo();

    $s = $db->prepare('SELECT * FROM ai_models WHERE id=?');
    $s->execute([(int)$modelId]);
    $model = $s->fetch(PDO::FETCH_ASSOC);

    if (!is_array($model)) {
        throw new RuntimeException('Model not found');
    }

    usleep(random_int(0, 20000));

    (new CostEngine($db))->reserve(
        (int)$tenant,
        $model,
        8000,
        'task:'.$key,
        $key
    );

    echo "OK\n";
    exit(0);

} catch (BudgetExceeded $e) {
    echo "BUDGET\n";
    exit(0);

} catch (Throwable $e) {
    fwrite(STDERR, 'ERR '.$e::class.' '.$e->getMessage()."\n");
    exit(1);
}
