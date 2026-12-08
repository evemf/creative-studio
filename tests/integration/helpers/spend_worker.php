<?php
declare(strict_types=1);
// Child process for the SpendGuard concurrency test: one begin() attempt.
require __DIR__.'/../bootstrap.php';
require_once TEST_ROOT.'/src/SpendGuard.php';
[, $tenant, $key] = $argv;
$db = test_pdo();
usleep(random_int(0, 20000));
try {
    (new SpendGuard($db))->begin((int)$tenant, 'client', 'runpod', 'gpu:abc123xyz', 'tts', 60, $key);
    echo "OK\n";
} catch (SpendBlocked $e) { echo "BLOCKED\n"; }
catch (Throwable $e) { echo 'ERR '.$e::class.' '.$e->getMessage()."\n"; }
