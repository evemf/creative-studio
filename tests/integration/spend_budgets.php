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

// --- Revoke, then create an equivalent authorization: must work (reported regression).
$g->resume('runpod', $root);
$req = ['payer' => 'platform', 'tenant_id' => 0, 'provider' => 'runpod', 'model' => 'gpu:abc123xyz', 'operation' => 'tts', 'sample_units' => 60,
    'max_total_micros' => 200_000, 'max_per_request_micros' => 40_000, 'ceiling_basis' => 'prepaid_no_autoreload', 'ceiling_amount_micros' => 5_000_000,
    'ceiling_evidence' => 'Panel RunPod: saldo prepago, auto-pay desactivado', 'ceiling_attested_at' => $today, 'expires_at' => gmdate('Y-m-d', strtotime('+30 days'))];
$gid = $g->requestGrant($root, $req);
$g->approveGrant($gid, $root, (string)$db->query("SELECT quote_hash FROM spend_grants WHERE id=$gid")->fetchColumn());
$g->revokeGrant($gid, $root, 'Sustituida');
$gid2 = $g->requestGrant($root, $req);
$g->approveGrant($gid2, $root, (string)$db->query("SELECT quote_hash FROM spend_grants WHERE id=$gid2")->fetchColumn());
check($db->query("SELECT status FROM spend_grants WHERE id=$gid2")->fetchColumn() === 'approved', 'equivalent authorization can be created and approved after revoking one');
$tp = $g->begin($tA, 'platform', 'runpod', 'gpu:abc123xyz', 'tts', 60, 'bud-key-after-revoke');
check($tp->grantId === $gid2, 'the new authorization is the one used');

// --- Edit an authorization without revoking it: limits and expiry.
$newExp = gmdate('Y-m-d', strtotime('+80 days'));
$g->amendGrant($gid2, $root, 300_000, 50_000, $newExp);
$row = $db->query("SELECT * FROM spend_grants WHERE id=$gid2")->fetch();
check($row['status'] === 'approved' && (int)$row['max_total_micros'] === 300_000 && (int)$row['max_per_request_micros'] === 50_000 && substr((string)$row['expires_at'], 0, 10) === $newExp, 'authorization amended in place, still approved');
expect(InvalidArgumentException::class, fn() => $g->amendGrant($gid2, $root, 10_000, 10_000, $newExp), 'total cannot drop below what is committed');
expect(SpendBlocked::class, fn() => $g->amendGrant($gid2, $root, 300_000, 1_000, $newExp), 'per-request must cover the sample quote');
expect(InvalidArgumentException::class, fn() => $g->amendGrant($gid2, $root, 300_000, 50_000, gmdate('Y-m-d', strtotime('+200 days'))), 'expiry bounded');
expect(InvalidArgumentException::class, fn() => $g->amendGrant($gid2, $adminA, 300_000, 50_000, $newExp), 'client admin cannot amend platform spend');
expect(InvalidArgumentException::class, fn() => $g->amendGrant($gid, $root, 300_000, 50_000, $newExp), 'revoked authorization is not edited');
$db->exec("UPDATE spend_grants SET status='expired',expires_at=UTC_TIMESTAMP() - INTERVAL 1 DAY WHERE id=$gid2");
$g->amendGrant($gid2, $root, 300_000, 50_000, $newExp);
check($db->query("SELECT status FROM spend_grants WHERE id=$gid2")->fetchColumn() === 'approved', 'expired authorization renewed by editing its expiry');

// --- Shared RunPod monthly budget: 10 USD, 2 USD per generation, every engine, 80 % warning.
$g->setAccountCap('runpod', 'USD', 10_000_000, $root, 'Techo de cuenta 10 USD');
$g->verifyAccount('runpod', 'USD', 10_000_000, true, 'operator', 'Panel RunPod: 10 USD, auto-pay off', $root);
$g->setProfile('runpod', 'gpu:video1', 'video', ['max_units' => 900, 'micros_per_munit' => 5_000_000_000] + $profile, 'https://www.runpod.io/pricing', $today, 1);
$qs = $g->quote('runpod', 'gpu:abc123xyz', 'tts', 60);
$shared = $g->createBudget($root, ['payer' => 'platform', 'tenant_id' => 0, 'provider' => 'runpod', 'model' => '*', 'operation' => '*', 'sample_model' => 'gpu:abc123xyz', 'sample_operation' => 'tts', 'sample_units' => 60,
    'monthly_micros' => 10_000_000, 'per_request_micros' => 2_000_000, 'ceiling_basis' => 'prepaid_no_autoreload', 'ceiling_evidence' => 'Saldo prepago RunPod, recarga automática desactivada',
    'valid_until' => gmdate('Y-m-d', strtotime('+12 months -1 day')), 'quote_hash' => spend_quote_hash($qs)]);
$db->exec("UPDATE spend_grants SET status='revoked' WHERE budget_id IS NULL AND provider='runpod' AND payer='platform'");
$g->setBudgetStatus($id3, 'revoked', $root, 'Sustituido por el presupuesto compartido'); // a narrower envelope would be used first
$tv = $g->begin($tA, 'platform', 'runpod', 'gpu:video1', 'video', 120, 'bud-shared-video');
$tt = $g->begin($tA, 'platform', 'runpod', 'gpu:abc123xyz', 'tts', 60, 'bud-shared-tts');
$sharedGrant = (int)$db->query("SELECT id FROM spend_grants WHERE budget_id=$shared")->fetchColumn();
check($tv->grantId === $sharedGrant && $tt->grantId === $sharedGrant, 'one shared budget covers video and voice engines');
expect(SpendBlocked::class, fn() => $g->begin($tA, 'platform', 'runpod', 'gpu:video1', 'video', 900, 'bud-shared-too-big'), 'a generation above 2 USD is refused');
$warned = fn() => (int)$db->query("SELECT COUNT(*) FROM notifications WHERE kind='spend_grant_threshold' AND audience='admin' AND dedupe_key LIKE 'admin:spend_warn:$sharedGrant:%'")->fetchColumn();
check($warned() === 0, 'no warning below 80 %');
check((int)$db->query("SELECT COUNT(*) FROM notifications WHERE kind='spend_grant_threshold' AND dedupe_key LIKE 'client:spend_warn:".(int)$grant['id'].":%'")->fetchColumn() === 1, 'client budget that passed 80 % warned its client');
$db->exec("UPDATE spend_grants SET spent_micros=7990000 WHERE id=$sharedGrant");
$g->begin($tA, 'platform', 'runpod', 'gpu:abc123xyz', 'tts', 60, 'bud-shared-80');
check($warned() === 1, 'warning at 80 % of the shared budget');
$g->begin($tA, 'platform', 'runpod', 'gpu:abc123xyz', 'tts', 60, 'bud-shared-81');
check($warned() === 1, 'warned once, not on every generation');

// --- Edit a budget without ending it; an expired one is renewed by extending it.
$g->amendBudget($shared, $root, 9_000_000, 1_500_000, gmdate('Y-m-d', strtotime('+11 months')));
$row = $db->query("SELECT * FROM spend_grants WHERE id=$sharedGrant")->fetch();
check((int)$row['max_total_micros'] === 9_000_000 && (int)$row['max_per_request_micros'] === 1_500_000 && $row['status'] === 'approved', 'this month takes the amended limits at once');
expect(SpendBlocked::class, fn() => $g->amendBudget($shared, $root, 11_000_000, 1_500_000, gmdate('Y-m-d', strtotime('+11 months'))), 'amended budget stays within the account cap');
expect(InvalidArgumentException::class, fn() => $g->amendBudget($shared, $root, 1_000_000, 500_000, gmdate('Y-m-d', strtotime('+11 months'))), 'monthly amount cannot drop below this month usage');
$db->exec("UPDATE spend_budgets SET status='expired' WHERE id=$shared");
$g->amendBudget($shared, $root, 9_000_000, 1_500_000, gmdate('Y-m-d', strtotime('+12 months -1 day')));
check($db->query("SELECT status FROM spend_budgets WHERE id=$shared")->fetchColumn() === 'active', 'expired budget renewed by extending it');
expect(InvalidArgumentException::class, fn() => $g->amendBudget($id, $root, 100_000, 30_000, gmdate('Y-m-d', strtotime('+6 months'))), 'finalized budget stays final');

echo 'Monthly spend budgets OK ('.test_checks()." checks)\n";
