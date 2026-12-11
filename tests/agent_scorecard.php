<?php
declare(strict_types=1);
/** Pure scorecard arithmetic: rates, minimum evidence, trend between versions. */
require __DIR__.'/../src/core.php';
require_once __DIR__.'/../src/AgentRuntime.php';
$fail = function (string $m) { fwrite(STDERR, "FAIL: $m\n"); exit(1); };
$runs = []; $steps = []; $id = 0;
// v1: 6 finished, 3 done, first pass in 2 of 6.
foreach ([['done', 1], ['done', 0], ['done', 0], ['needs_review', 0], ['failed', 0], ['needs_review', 1]] as [$st, $ok]) {
    $runs[] = ['id' => ++$id, 'version' => 1, 'status' => $st, 'iterations' => 3];
    $steps[] = ['run_id' => $id, 'kind' => 'quality', 'ok' => $ok];
}
// v2: 6 finished, all done, 5 first pass; one critique asked for a revision; one rejection.
for ($i = 0; $i < 6; $i++) {
    $runs[] = ['id' => ++$id, 'version' => 2, 'status' => 'done', 'iterations' => 2];
    $steps[] = ['run_id' => $id, 'kind' => 'quality', 'ok' => $i > 0 ? 1 : 0];
    $steps[] = ['run_id' => $id, 'kind' => 'quality', 'ok' => 1];
    $steps[] = ['run_id' => $id, 'kind' => 'self_review', 'ok' => $i !== 2, 'verdict' => $i === 2 ? 'revise' : 'pass'];
}
$steps[] = ['run_id' => $id, 'kind' => 'approval', 'ok' => 1, 'decision' => 'rejected'];
$runs[] = ['id' => ++$id, 'version' => 2, 'status' => 'running', 'iterations' => 1];   // not finished: not counted in rates
// v3: only 2 runs.
$runs[] = ['id' => ++$id, 'version' => 3, 'status' => 'done', 'iterations' => 1];
$runs[] = ['id' => ++$id, 'version' => 3, 'status' => 'done', 'iterations' => 1];
$c = agent_scorecard_compute($runs, $steps, [1, 2, 7, 999]);
[$v3, $v2, $v1] = $c;
if (array_column($c, 'version') !== [3, 2, 1]) $fail('newest first');
if ($v1['success_rate'] !== 50.0 || $v1['first_pass_rate'] !== 33.3 || $v1['score'] !== 43.3 || $v1['trend'] !== 'baseline') $fail('v1 '.json_encode($v1));
if ($v1['correction_rate'] !== 33.3) $fail('v1 corrections '.json_encode($v1));
if ($v2['runs'] !== 7 || $v2['finished'] !== 6 || $v2['success_rate'] !== 100.0 || $v2['first_pass_rate'] !== 83.3 || $v2['revision_rate'] !== 16.7 || $v2['rejected'] !== 1) $fail('v2 '.json_encode($v2));
if ($v2['trend'] !== 'better' || $v2['compared_to'] !== 1 || $v2['delta'] !== 50.0) $fail('v2 trend '.json_encode($v2));
if ($v3['score'] !== null || $v3['trend'] !== 'insufficient' || $v3['enough_data']) $fail('v3 needs evidence '.json_encode($v3));
// A small change is "similar", a large drop is "worse".
$mk = fn(int $v, int $done, int $total) => array_map(fn($i) => ['id' => $v * 100 + $i, 'version' => $v, 'status' => $i < $done ? 'done' : 'failed', 'iterations' => 1], range(0, $total - 1));
$s = agent_scorecard_compute(array_merge($mk(1, 9, 10), $mk(2, 17, 20)), [], []);
if ($s[0]['trend'] !== 'similar') $fail('similar '.json_encode($s[0]));
$s = agent_scorecard_compute(array_merge($mk(1, 9, 10), $mk(2, 5, 10)), [], []);
if ($s[0]['trend'] !== 'worse' || $s[0]['delta'] !== -40.0) $fail('worse '.json_encode($s[0]));
if (agent_scorecard_compute([], [], []) !== []) $fail('empty');
// Self-review eligibility.
$v = ['quality' => ['self_review' => true], 'permissions' => ['max_iterations' => 6]];
if (!agent_self_review_due($v, [], 1)) $fail('due');
if (agent_self_review_due(['quality' => []] + $v, [], 1)) $fail('opt-in');
if (agent_self_review_due($v, [['kind' => 'self_review', 'output' => ['verdict' => 'revise']]], 3)) $fail('only one revision');
if (!agent_self_review_due($v, [['kind' => 'self_review', 'output' => ['verdict' => 'unavailable']]], 3)) $fail('unavailable critic may retry');
try { agent_self_review_validate(['verdict' => 'revise', 'issues' => []]); $fail('revise without issues'); } catch (RuntimeException) {}
try { agent_self_review_validate(['verdict' => 'maybe']); $fail('bad verdict'); } catch (RuntimeException) {}
$ok = agent_self_review_validate(['verdict' => 'revise', 'issues' => array_fill(0, 9, str_repeat('x', 400))]);
if (count($ok['issues']) !== 5 || mb_strlen($ok['issues'][0]) !== 240) $fail('issues bounded');
echo "Agent scorecard and self-review OK\n";
