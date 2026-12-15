<?php
declare(strict_types=1);
// Monthly budgets: one explicit approval opens a grant per calendar month within its
// limits; reservations still pass every existing gate. Real MySQL, no network.
require __DIR__.'/bootstrap.php';
require_once TEST_ROOT.'/src/SpendGuard.php';

$db = test_db_fresh();
$g = new SpendGuard($db);
$tA = test_tenant($db, 'Presupuesto A');
$tB = test_tenant($db, 'Presupuesto B');
$root = ['id' => 1, 'platform_admin' => true, 'tenant' => 0, 'role' => 'owner'];
$adminA = ['id' => 2, 'platform_admin' => false, 'tenant' => $tA, 'role' => 'admin'];
$editorA = ['id' => 3, 'platform_admin' => false, 'tenant' => $tA, 'role' => 'editor'];
$adminB = ['id' => 4, 'platform_admin' => false, 'tenant' => $tB, 'role' => 'admin'];
$today = gmdate('Y-m-d');
$profile = ['currency' => 'USD', 'unit' => 'second', 'micros_per_munit' => 190_000_000, 'startup_max_seconds' => 60, 'idle_seconds' => 5,
    'overhead_micros_per_second' => 190, 'provider_retries' => 0, 'storage_micros_per_request' => 0, 'transfer_micros_per_request' => 0,
    'tax_rate_bp' => 2100, 'max_units' => 600];
$g->setProfile('runpod', 'gpu:abc123xyz', 'tts', $profile, 'https://www.runpod.io/pricing', $today, 1);
$q = $g->quote('runpod', 'gpu:abc123xyz', 'tts', 60); // 28 738 micros
$base = ['payer' => 'client', 'tenant_id' => $tA, 'provider' => 'runpod', 'model' => 'gpu:abc123xyz', 'operation' => 'tts',
    'monthly_micros' => 100_000, 'per_request_micros' => 30_000, 'ceiling_basis' => 'prepaid_no_autoreload',
    'ceiling_evidence' => 'Panel RunPod: saldo prepago, auto-pay desactivado', 'valid_until' => gmdate('Y-m-d', strtotime('+6 months')),
    'sample_units' => 60, 'quote_hash' => spend_quote_hash($q)];

// --- Only someone who may approve the spend can create the standing budget.
expect(InvalidArgumentException::class, fn() => $g->createBudget($editorA, $base), 'editor cannot create a budget');
expect(InvalidArgumentException::class, fn() => $g->createBudget($adminB, $base), 'other client admin cannot create a budget');
expect(InvalidArgumentException::class, fn() => $g->createBudget($adminA, ['payer' => 'platform', 'tenant_id' => 0] + $base), 'client admin cannot commit platform money');
expect(SpendBlocked::class, fn() => $g->createBudget($adminA, ['ceiling_basis' => 'estimate'] + $base), 'no guaranteed ceiling, no budget');
expect(SpendBlocked::class, fn() => $g->createBudget($adminA, ['per_request_micros' => 20_000] + $base), 'per-generation limit must cover the sample quote');
expect(InvalidArgumentException::class, fn() => $g->createBudget($adminA, ['quote_hash' => str_repeat('0', 64)] + $base), 'approval must match the quote shown');
expect(InvalidArgumentException::class, fn() => $g->createBudget($adminA, ['valid_until' => gmdate('Y-m-d', strtotime('+13 months'))] + $base), 'validity at most 12 months');
expect(SpendBlocked::class, fn() => $g->createBudget($adminA, ['monthly_micros' => 11_000_000, 'per_request_micros' => 30_000] + $base), 'monthly budget cannot exceed the RunPod account cap');
check((int)$db->query('SELECT COUNT(*) FROM spend_budgets')->fetchColumn() === 0, 'refused budgets leave nothing behind');

// --- One approval opens this month's grant, approved, idempotently.
$id = $g->createBudget($adminA, $base);
$grant = $db->query("SELECT * FROM spend_grants WHERE budget_id=$id")->fetch();
check($grant && $grant['status'] === 'approved' && $grant['budget_period'] === gmdate('Y-m'), 'current month grant opened and approved');
check((int)$grant['max_total_micros'] === 100_000 && (int)$grant['max_per_request_micros'] === 30_000 && (int)$grant['approved_by'] === 2, 'grant carries exactly the budget limits and approver');
check(substr((string)$grant['expires_at'], 0, 10) === gmdate('Y-m-t'), 'grant ends with the month');
check($g->renewBudgets() === 0 && (int)$db->query("SELECT COUNT(*) FROM spend_grants WHERE budget_id=$id")->fetchColumn() === 1, 'renewal is idempotent within the month');

// --- Reservations still pass every gate: per generation, monthly total, live account balance.
expect(SpendBlocked::class, fn() => $g->begin($tA, 'client', 'runpod', 'gpu:abc123xyz', 'tts', 60, 'bud-key-unverified'), 'account balance must still be verified');
$g->verifyAccount('runpod', 'USD', 5_000_000, true, 'operator', 'Panel RunPod: 5 USD, auto-pay off', $root);
$t1 = $g->begin($tA, 'client', 'runpod', 'gpu:abc123xyz', 'tts', 60, 'bud-key-ok-1');
check($t1->grantId === (int)$grant['id'], 'reservation uses the budget grant without new approvals');
expect(SpendBlocked::class, fn() => $g->begin($tA, 'client', 'runpod', 'gpu:abc123xyz', 'tts', 100, 'bud-key-too-big'), 'generation above per-generation limit refused');
expect(SpendBlocked::class, fn() => $g->begin($tB, 'client', 'runpod', 'gpu:abc123xyz', 'tts', 60, 'bud-key-other-client'), 'budget of A unusable by B');
$g->begin($tA, 'client', 'runpod', 'gpu:abc123xyz', 'tts', 60, 'bud-key-ok-2');
$g->begin($tA, 'client', 'runpod', 'gpu:abc123xyz', 'tts', 60, 'bud-key-ok-3');
expect(SpendBlocked::class, fn() => $g->begin($tA, 'client', 'runpod', 'gpu:abc123xyz', 'tts', 60, 'bud-key-over-month'), 'monthly budget exhausted');

// --- Next month opens a new grant with the same limits; the old one keeps its reservations.
$g->expireGrants();
check($g->renewBudgets(new DateTimeImmutable('first day of next month', new DateTimeZone('UTC'))) === 1, 'next month renewed automatically');
$next = $db->query("SELECT * FROM spend_grants WHERE budget_id=$id ORDER BY id DESC LIMIT 1")->fetch();
check($next['budget_period'] === gmdate('Y-m', strtotime('first day of next month')) && (int)$next['reserved_micros'] === 0 && (int)$next['max_total_micros'] === 100_000, 'fresh monthly envelope, same limit');
check((int)$db->query('SELECT reserved_micros FROM spend_grants WHERE id='.(int)$grant['id'])->fetchColumn() === 3 * $q['max_total'], 'current month reservations stay on their grant');
$db->exec('DELETE FROM spend_grants WHERE id='.(int)$next['id']);

// --- A price rise above the per-generation limit stops renewal and says why.
$g->setProfile('runpod', 'gpu:abc123xyz', 'tts', ['micros_per_munit' => 400_000_000] + $profile, 'https://www.runpod.io/pricing', $today, 1);
check($g->renewBudgets(new DateTimeImmutable('first day of next month', new DateTimeZone('UTC'))) === 0, 'no renewal after a price rise');
check(str_contains((string)$db->query("SELECT last_renewal_error FROM spend_budgets WHERE id=$id")->fetchColumn(), 'supera el máximo por generación'), 'renewal failure explained');
$g->setProfile('runpod', 'gpu:abc123xyz', 'tts', $profile, 'https://www.runpod.io/pricing', $today, 1);

// --- Pause revokes the open grant; resume reopens without raising anything; revoked is final.
$g->setBudgetStatus($id, 'paused', $adminA, 'Revisión de campaña');
check($db->query('SELECT status FROM spend_grants WHERE id='.(int)$grant['id'])->fetchColumn() === 'revoked', 'pausing revokes this month grant');
expect(SpendBlocked::class, fn() => $g->begin($tA, 'client', 'runpod', 'gpu:abc123xyz', 'tts', 60, 'bud-key-paused'), 'paused budget does not authorize');
expect(InvalidArgumentException::class, fn() => $g->setBudgetStatus($id, 'active', $editorA, ''), 'editor cannot resume');
$g->setBudgetStatus($id, 'revoked', $root, 'Fin del piloto');
expect(InvalidArgumentException::class, fn() => $g->setBudgetStatus($id, 'active', $root, ''), 'revoked budget is final');
check($g->renewBudgets() === 0, 'revoked budget never renews');

// --- Expiry and emergency stop.
$id2 = $g->createBudget($root, ['payer' => 'platform', 'tenant_id' => 0, 'valid_until' => $today] + $base);
check((int)$db->query("SELECT COUNT(*) FROM spend_grants WHERE budget_id=$id2")->fetchColumn() === 1, 'platform budget opens its grant');
check(substr((string)$db->query("SELECT expires_at FROM spend_grants WHERE budget_id=$id2")->fetchColumn(), 0, 10) === $today, 'grant never outlives the budget');
check($g->renewBudgets(new DateTimeImmutable('tomorrow', new DateTimeZone('UTC'))) === 0 && $db->query("SELECT status FROM spend_budgets WHERE id=$id2")->fetchColumn() === 'expired', 'budget expires after its validity');
$id3 = $g->createBudget($root, ['payer' => 'platform', 'tenant_id' => 0] + $base);
$db->exec("DELETE FROM spend_grants WHERE budget_id=$id3");
$g->stop('runpod', $root, 'Prueba de parada');
check($g->renewBudgets() === 0 && str_contains((string)$db->query("SELECT last_renewal_error FROM spend_budgets WHERE id=$id3")->fetchColumn(), 'Parada'), 'no renewal during an emergency stop');
check(count($g->budgets($tA)) === 1 && count($g->budgets()) === 3, 'client sees only its budgets');
check((int)$db->query("SELECT COUNT(*) FROM audit_log WHERE action LIKE 'spend.budget_%'")->fetchColumn() >= 5, 'budget actions audited');

echo 'Monthly spend budgets OK ('.test_checks()." checks)\n";
