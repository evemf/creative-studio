<?php
declare(strict_types=1);
// Public liveness/readiness for Coolify, CI and uptime checks: database reachable and schema migrated.
// Answers only {"status":"ok"} or {"status":"unavailable","check":"<name>"}: no versions, hosts or errors.
require __DIR__.'/../src/core.php';
require_once __DIR__.'/../src/Migrations.php';
header('Cache-Control: no-store');
header("Content-Security-Policy: default-src 'none'; frame-ancestors 'none'");
$check = 'database';
try {
    $db = db();
    if ((int)$db->query('SELECT 1')->fetchColumn() !== 1) throw new RuntimeException('db');
    $check = 'migrations';
    $expected = array_map(static fn(string $f): string => basename($f, '.php'), glob(migrations_dir().'/*.php') ?: []);
    $applied = $db->query('SELECT version FROM schema_migrations')->fetchAll(PDO::FETCH_COLUMN);
    if (array_diff($expected, $applied)) throw new RuntimeException('pending');
    studio_json(['status' => 'ok']);
} catch (Throwable $e) {
    error_log('health '.$check.': '.$e->getMessage());
    studio_json(['status' => 'unavailable', 'check' => $check], 503);
}
