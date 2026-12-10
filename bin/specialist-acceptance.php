<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') exit(1);
require_once __DIR__.'/../src/SpecialistCatalog.php';
require_once __DIR__.'/../src/OrchestratorRuntime.php';
try {
    $roles = studio_specialist_catalog();
    $graph = orch_campaign_spec();
    Orchestrator::validateGraph($graph);
    $capabilities = array_column($graph, 'capability');
    foreach ($roles as $name => $role) {
        if (!in_array($role['capability'], $capabilities, true)
            || !in_array('ca', $role['languages'], true)
            || $role['may_publish'] !== false
            || $role['may_authorize_spend'] !== false
            || trim($role['instruction']) === '') {
            throw new RuntimeException('Invalid specialist: '.$name);
        }
    }
    foreach (['journalist','fact_checker','voice_specialist','avatar_specialist'] as $required) {
        if (!isset($roles[$required])) throw new RuntimeException('Missing role: '.$required);
    }
    $quality = array_values(array_filter($graph, fn($t) => $t['key'] === 'quality'))[0] ?? [];
    if (empty($quality['approval']) || array_diff(['strategy','research','script','copy','creative','media'], $quality['deps'] ?? [])) {
        throw new RuntimeException('Incomplete quality gate');
    }
    echo "PASS: specialist metadata and campaign graph only; no inference or publication tested.\n";
} catch (Throwable $e) {
    fwrite(STDERR, "FAIL: ".$e->getMessage()."\n");
    exit(1);
}
