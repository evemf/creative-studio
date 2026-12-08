<?php
declare(strict_types=1);
// Child process for orchestrator tests.
//   loop <seconds>   : process tasks until none remain (or time runs out)
//   hang             : claim one task and hang (killed by the parent to simulate a crash)
require __DIR__.'/../bootstrap.php';
require_once TEST_ROOT.'/src/OrchestratorRuntime.php';

$db = test_pdo();
$mode = $argv[1] ?? 'loop';
$exec = function (array $task, array $ctx) use ($db): array {
    usleep(random_int(5000, 40000));
    // UNIQUE(task_id,version): a duplicate execution of the same version fails loudly.
    $db->prepare('INSERT INTO orch_test_exec(task_id,version,owner) VALUES(?,?,?)')->execute([$task['id'], $task['version'], getmypid()]);
    return ['by' => getmypid(), 'saw' => array_keys($ctx['previous'])];
};
$caps = ['strategy', 'research', 'script', 'copy', 'creative', 'media', 'quality'];
$o = new Orchestrator($db, array_fill_keys($caps, $exec), 50);
if ($mode === 'hang') {
    $t = $o->claim();
    echo $t ? $t['id'] : 0, "\n";
    fflush(STDOUT);
    sleep(60);
    exit(0);
}
$deadline = microtime(true) + (float)($argv[2] ?? 20);
$done = 0; $idle = 0;
while (microtime(true) < $deadline) {
    try { $id = $o->tick(); } catch (Throwable $e) { fwrite(STDERR, 'ERR '.$e->getMessage()."\n"); exit(1); }
    if ($id === null) { if (++$idle > 15) break; usleep(50000); } else { $idle = 0; $done++; }
}
echo $done, "\n";
