<?php
declare(strict_types=1);
// SpendGuard: central spend authorization, against a real MySQL/MariaDB. No network.
require __DIR__.'/bootstrap.php';
require_once TEST_ROOT.'/src/SpendGuard.php';
require_once TEST_ROOT.'/src/ComputeSafety.php';

$db = test_db_fresh();
$g = new SpendGuard($db);
$tA = test_tenant($db, 'Gasto A');
$tB = test_tenant($db, 'Gasto B');
$root = ['id' => 1, 'platform_admin' => true, 'tenant' => 0, 'role' => 'owner'];
$adminA = ['id' => 2, 'platform_admin' => false, 'tenant' => $tA, 'role' => 'admin'];
$editorA = ['id' => 3, 'platform_admin' => false, 'tenant' => $tA, 'role' => 'editor'];
$adminB = ['id' => 4, 'platform_admin' => false, 'tenant' => $tB, 'role' => 'admin'];
$today = gmdate('Y-m-d');
$in30 = gmdate('Y-m-d', time() + 30 * 86400);

// RunPod 24 GB flex: 190 micros/s (example tariff entered by the operator).
$profile = ['currency' => 'USD', 'unit' => 'second', 'micros_per_munit' => 190_000_000, 'startup_max_seconds' => 60, 'idle_seconds' => 5,
    'overhead_micros_per_second' => 190, 'provider_retries' => 0, 'storage_micros_per_request' => 0, 'transfer_micros_per_request' => 0,
    'tax_rate_bp' => 2100, 'max_units' => 600];

// --- Quotes need a verified, recent tariff.
expect(SpendQuoteUnavailable::class, fn() => $g->quote('runpod', 'gpu:abc123xyz', 'tts', 60), 'no tariff, no quote');
expect(SpendQuoteUnavailable::class, fn() => $g->setProfile('runpod', 'gpu:abc123xyz', 'tts', array_diff_key($profile, ['idle_seconds' => 1]), 'https://www.runpod.io/pricing', $today, 1), 'incomplete tariff refused');
expect(InvalidArgumentException::class, fn() => $g->setProfile('runpod', 'gpu:abc123xyz', 'tts', $profile, 'http://insecure', $today, 1), 'tariff source must be https');
$g->setProfile('runpod', 'gpu:abc123xyz', 'tts', $profile, 'https://www.runpod.io/pricing', gmdate('Y-m-d', time() - 60 * 86400), 1);
expect(SpendQuoteUnavailable::class, fn() => $g->quote('runpod', 'gpu:abc123xyz', 'tts', 60), 'stale tariff refused');
$g->setProfile('runpod', 'gpu:abc123xyz', 'tts', $profile, 'https://www.runpod.io/pricing', $today, 1);
$q = $g->quote('runpod', 'gpu:abc123xyz', 'tts', 60);
// 60 s × 190 = 11 400; startup 60 × 190 = 11 400; idle 5 × 190 = 950; subtotal 23 750; VAT 21 % = 4 988 (ceil).
check($q['components']['usage'] === 11400 && $q['components']['startup'] === 11400 && $q['components']['idle'] === 950, 'itemised components');
check($q['subtotal'] === 23750 && $q['tax'] === 4988 && $q['max_total'] === 28738, 'tax and maximum: '.$q['max_total']);
check($q['execution_timeout_seconds'] === 60 && $q['duration_seconds'] === 125, 'timeout sent to provider and max duration');
expect(SpendQuoteUnavailable::class, fn() => $g->quote('runpod', 'gpu:abc123xyz', 'tts', 601), 'above max units refused');
check(count(spend_quote_lines($q)) === 11, 'quote readable without JSON');

// --- Without a guaranteed ceiling a grant cannot even be requested.
$base = ['payer' => 'client', 'tenant_id' => $tA, 'provider' => 'runpod', 'model' => 'gpu:abc123xyz', 'operation' => 'tts',
    'max_total_micros' => 100_000, 'max_per_request_micros' => 30_000, 'ceiling_basis' => 'prepaid_no_autoreload',
    'ceiling_amount_micros' => 5_000_000, 'ceiling_evidence' => 'Panel RunPod: saldo 5 USD, auto-pay desactivado', 'ceiling_attested_at' => $today,
    'expires_at' => $in30, 'sample_units' => 60];
expect(SpendBlocked::class, fn() => $g->requestGrant($root, ['ceiling_basis' => 'estimate'] + $base), 'local estimate is not a ceiling');
expect(SpendBlocked::class, fn() => $g->requestGrant($root, ['ceiling_amount_micros' => 50_000] + $base), 'max above provider ceiling refused');
expect(SpendBlocked::class, fn() => $g->requestGrant($root, ['ceiling_attested_at' => gmdate('Y-m-d', time() - 40 * 86400)] + $base), 'stale ceiling evidence refused');
expect(InvalidArgumentException::class, fn() => $g->requestGrant($root, ['expires_at' => gmdate('Y-m-d', time() + 120 * 86400)] + $base), 'expiry beyond 90 days refused');
expect(SpendBlocked::class, fn() => $g->requestGrant($root, ['max_per_request_micros' => 20_000] + $base), 'per-request cap below sample quote refused');
expect(InvalidArgumentException::class, fn() => $g->requestGrant($root, ['tenant_id' => 0] + $base), 'client grant needs a client');

// --- Nothing billable without an approved grant.
expect(SpendBlocked::class, fn() => $g->begin($tA, 'client', 'runpod', 'gpu:abc123xyz', 'tts', 60, 'k-no-grant-1'), 'blocked without grant');
expect(RuntimeException::class, fn() => compute_require_external_authorization('RunPod'), 'legacy gate still blocks without ticket');

$grant = $g->requestGrant($root, $base);
expect(SpendBlocked::class, fn() => $g->begin($tA, 'client', 'runpod', 'gpu:abc123xyz', 'tts', 60, 'k-pending-1'), 'pending grant does not authorize');
$hash = (string)$db->query("SELECT quote_hash FROM spend_grants WHERE id=$grant")->fetchColumn();
expect(InvalidArgumentException::class, fn() => $g->approveGrant($grant, $editorA, $hash), 'editor cannot approve');
expect(InvalidArgumentException::class, fn() => $g->approveGrant($grant, $adminB, $hash), 'other client admin cannot approve');
expect(InvalidArgumentException::class, fn() => $g->approveGrant($grant, $adminA, str_repeat('0', 64)), 'approval must match the shown quote');
// Tariff changes after the request: the old quote can no longer be approved.
$g->setProfile('runpod', 'gpu:abc123xyz', 'tts', ['micros_per_munit' => 250_000_000] + $profile, 'https://www.runpod.io/pricing', $today, 1);
expect(SpendBlocked::class, fn() => $g->approveGrant($grant, $adminA, $hash), 'price change invalidates pending approval');
$g->setProfile('runpod', 'gpu:abc123xyz', 'tts', $profile, 'https://www.runpod.io/pricing', $today, 1);
$g->approveGrant($grant, $adminA, $hash);
check($db->query("SELECT status FROM spend_grants WHERE id=$grant")->fetchColumn() === 'approved', 'client admin approves own client spend');
check((int)$db->query("SELECT COUNT(*) FROM audit_log WHERE action IN ('spend.grant_request','spend.grant_approve')")->fetchColumn() === 2, 'request and approval audited');

// --- Scope and isolation.
expect(SpendBlocked::class, fn() => $g->begin($tB, 'client', 'runpod', 'gpu:abc123xyz', 'tts', 60, 'k-other-tenant'), 'grant of A unusable by B');
expect(SpendBlocked::class, fn() => $g->begin($tA, 'platform', 'runpod', 'gpu:abc123xyz', 'tts', 60, 'k-wrong-payer'), 'client grant does not pay platform spend');
expect(SpendQuoteUnavailable::class, fn() => $g->begin($tA, 'client', 'runpod', 'gpu:other999', 'tts', 60, 'k-other-model'), 'other model has no tariff');

// --- Account-wide RunPod ceiling: fail closed until the real balance is verified.
expect(SpendBlocked::class, fn() => $g->begin($tA, 'client', 'runpod', 'gpu:abc123xyz', 'tts', 60, 'k-unverified-1'), 'runpod blocked without verified balance');
check($g->accountCap('runpod', 'USD')['cap_micros'] == 10_000_000, 'runpod pilot cap seeded at 10 USD');
expect(SpendBlocked::class, fn() => $g->verifyAccount('runpod', 'USD', 5_000_000, false, 'operator', 'Panel', $root), 'auto-recharge on cannot be verified');
expect(InvalidArgumentException::class, fn() => $g->verifyAccount('runpod', 'USD', 5_000_000, true, 'operator', 'Panel', $adminA), 'client admin cannot verify provider account');
expect(InvalidArgumentException::class, fn() => $g->setAccountCap('runpod', 'USD', 50_000_000, $root, ''), 'raising cap needs a reason');
$g->verifyAccount('runpod', 'USD', 5_000_000, true, 'operator', 'Panel RunPod: 5 USD, auto-pay off', $root);
check($g->accountUsage('runpod', 'USD')['verified'] === true, 'verified account usable');
$g->setAccountCap('runpod', 'USD', 20_000, $root, '');
expect(SpendBlocked::class, fn() => $g->begin($tA, 'client', 'runpod', 'gpu:abc123xyz', 'tts', 60, 'k-cap-low-1'), 'request above remaining lifetime cap refused');
$g->setAccountCap('runpod', 'USD', 10_000_000, $root, 'Restaurar presupuesto piloto');
$g->verifyAccount('runpod', 'USD', 20_000, true, 'operator', 'Saldo bajo', $root);
expect(SpendBlocked::class, fn() => $g->begin($tA, 'client', 'runpod', 'gpu:abc123xyz', 'tts', 60, 'k-low-balance-1'), 'request above verified balance refused');
$g->verifyAccount('runpod', 'USD', 5_000_000, true, 'operator', 'Panel RunPod: 5 USD, auto-pay off', $root);

// --- Reservation of the full maximum, idempotency, no resubmission.
$t1 = $g->begin($tA, 'client', 'runpod', 'gpu:abc123xyz', 'tts', 60, 'voice:1:a1');
check($t1->maxMicros === 28738 && $t1->executionTimeoutSeconds() === 60, 'ticket carries maximum and timeout');
check((int)$db->query("SELECT reserved_micros FROM spend_grants WHERE id=$grant")->fetchColumn() === 28738, 'full maximum reserved, not an average');
$again = $g->begin($tA, 'client', 'runpod', 'gpu:abc123xyz', 'tts', 60, 'voice:1:a1');
check($again->id === $t1->id && (int)$db->query("SELECT reserved_micros FROM spend_grants WHERE id=$grant")->fetchColumn() === 28738, 'same key, same ticket, no double reservation');
expect(InvalidArgumentException::class, fn() => $g->begin($tB, 'client', 'runpod', 'gpu:abc123xyz', 'tts', 60, 'voice:1:a1'), 'key cannot be reused across tenants');
compute_require_external_authorization('RunPod', $db, $t1);
expect(SpendBlocked::class, fn() => compute_require_external_authorization('Runway', $db, $t1), 'ticket bound to its provider');
$g->markSubmitted($t1, 'job-remote-001');
expect(SpendDoNotResubmit::class, fn() => compute_require_external_authorization('RunPod', $db, $t1), 'submitted ticket cannot send again');
expect(SpendDoNotResubmit::class, fn() => $g->begin($tA, 'client', 'runpod', 'gpu:abc123xyz', 'tts', 60, 'voice:1:a1'), 'same key after submission is refused');
$g->settle($t1->id, 9_500);
$row = $db->query("SELECT reserved_micros,spent_micros FROM spend_grants WHERE id=$grant")->fetch();
check((int)$row['reserved_micros'] === 0 && (int)$row['spent_micros'] === 9_500, 'settled at real cost');
$g->settle($t1->id, 99_999);
check((int)$db->query("SELECT spent_micros FROM spend_grants WHERE id=$grant")->fetchColumn() === 9_500, 'settle is idempotent');

// Explicit refusal releases; uncertain keeps the maximum and is never resent.
$t2 = $g->begin($tA, 'client', 'runpod', 'gpu:abc123xyz', 'tts', 60, 'voice:2:a1');
$g->markRejected($t2, 'HTTP 401');
check($g->operation($t2->id)['status'] === 'released' && (int)$db->query("SELECT reserved_micros FROM spend_grants WHERE id=$grant")->fetchColumn() === 0, 'rejection releases reservation');
$t3 = $g->begin($tA, 'client', 'runpod', 'gpu:abc123xyz', 'tts', 60, 'voice:3:a1');
$g->markUncertain($t3->id, 'timeout');
check((int)$db->query("SELECT reserved_micros FROM spend_grants WHERE id=$grant")->fetchColumn() === 28738, 'uncertain keeps maximum reserved');
expect(SpendDoNotResubmit::class, fn() => $g->begin($tA, 'client', 'runpod', 'gpu:abc123xyz', 'tts', 60, 'voice:3:a1'), 'uncertain is never resent');
check((int)$db->query("SELECT COUNT(*) FROM notifications WHERE kind='spend_uncertain'")->fetchColumn() === 1, 'uncertain notified to admin');

// --- Grant exhaustion: 100 000 total; spent 9 500 + reserved 28 738 (uncertain).
$t4 = $g->begin($tA, 'client', 'runpod', 'gpu:abc123xyz', 'tts', 60, 'voice:4:a1');
$t5 = $g->begin($tA, 'client', 'runpod', 'gpu:abc123xyz', 'tts', 60, 'voice:5:a1');
expect(SpendBlocked::class, fn() => $g->begin($tA, 'client', 'runpod', 'gpu:abc123xyz', 'tts', 60, 'voice:6:a1'), 'grant exhausted by reservations');
check((int)$db->query("SELECT COUNT(*) FROM notifications WHERE kind='spend_grant_exhausted'")->fetchColumn() >= 1, 'exhaustion notified');
$g->markRejected($t4, 'test'); $g->markRejected($t5, 'test');

// --- Overrun suspends the grant.
$t6 = $g->begin($tA, 'client', 'runpod', 'gpu:abc123xyz', 'tts', 60, 'voice:7:a1');
$g->markSubmitted($t6, 'job-remote-007');
$g->settle($t6->id, 40_000);
check($db->query("SELECT status FROM spend_grants WHERE id=$grant")->fetchColumn() === 'suspended', 'overrun suspends grant');
expect(SpendBlocked::class, fn() => $g->begin($tA, 'client', 'runpod', 'gpu:abc123xyz', 'tts', 60, 'voice:8:a1'), 'suspended grant blocks');
$g->approveGrant($grant, $adminA, $hash);

// --- Reconciliation with an invoice export.
$n = $g->importCharges('runpod', [
    ['external_ref' => 'inv-1/line-1', 'remote_ref' => 'job-remote-001', 'amount_micros' => 9_800, 'currency' => 'USD', 'occurred_at' => $today],
    ['external_ref' => 'inv-1/line-2', 'remote_ref' => 'job-remote-001', 'amount_micros' => 0, 'currency' => 'USD', 'occurred_at' => $today],
], 'invoice', 1);
check($n === 2 && $g->importCharges('runpod', [['external_ref' => 'inv-1/line-1', 'remote_ref' => 'job-remote-001', 'amount_micros' => 9_800, 'currency' => 'USD', 'occurred_at' => $today]], 'invoice', 1) === 0, 'charge import idempotent');
$db->prepare('UPDATE spend_operations SET remote_ref=? WHERE id=?')->execute(['job-remote-003', $t3->id]);
$g->importCharges('runpod', [['external_ref' => 'inv-1/line-3', 'remote_ref' => 'job-remote-003', 'amount_micros' => 7_000, 'currency' => 'USD', 'occurred_at' => $today]], 'invoice', 1);
$r = $g->reconcile('runpod', 1);
check($r['matched'] === 3 && $r['unexplained'] === [], 'charges matched by remote id');
check($r['adjusted'] === [['operation' => $t1->id, 'recorded' => 9_500, 'invoiced' => 9_800]], 'invoice difference adjusted');
check($r['resolved_uncertain'] === [$t3->id] && $g->operation($t3->id)['status'] === 'settled', 'uncertain resolved by invoice');
$row = $db->query("SELECT status,reserved_micros,spent_micros FROM spend_grants WHERE id=$grant")->fetch();
check($row['status'] === 'approved' && (int)$row['reserved_micros'] === 0 && (int)$row['spent_micros'] === 9_800 + 40_000 + 7_000, 'grant totals follow the invoice');
$g->importCharges('runpod', [['external_ref' => 'inv-1/line-9', 'amount_micros' => 1_000, 'currency' => 'USD', 'occurred_at' => $today]], 'invoice', 1);
$r = $g->reconcile('runpod', 1);
check(count($r['unexplained']) === 1 && $db->query("SELECT status FROM spend_grants WHERE id=$grant")->fetchColumn() === 'suspended', 'unexplained charge suspends provider grants');
$charge = (int)$db->query("SELECT id FROM provider_charges WHERE external_ref='inv-1/line-9'")->fetchColumn();
expect(InvalidArgumentException::class, fn() => $g->acknowledgeCharge($charge, $adminA, 'Almacenamiento de red'), 'only platform acknowledges charges');
$g->acknowledgeCharge($charge, $root, 'Almacenamiento de red mensual', $grant);
check(count($g->reconcile('runpod', 1)['unexplained']) === 0, 'acknowledged charge no longer pending');

// --- Emergency stop (fresh grant: the first one is spent down).
$grant = $g->requestGrant($adminA, ['max_total_micros' => 200_000] + $base);
$hash = (string)$db->query("SELECT quote_hash FROM spend_grants WHERE id=$grant")->fetchColumn();
$g->approveGrant($grant, $adminA, $hash);
$t7 = $g->begin($tA, 'client', 'runpod', 'gpu:abc123xyz', 'tts', 60, 'voice:9:a1');
$g->markSubmitted($t7, 'job-remote-009');
$t8 = $g->begin($tA, 'client', 'runpod', 'gpu:abc123xyz', 'tts', 60, 'voice:10:a1');
expect(InvalidArgumentException::class, fn() => $g->stop('runpod', $adminA, 'x'), 'only platform can stop');
$inflight = $g->stop('runpod', $root, 'Prueba de parada');
check(count($inflight) === 1 && (int)$inflight[0]['id'] === $t7->id, 'stop returns submitted work to cancel');
expect(SpendBlocked::class, fn() => compute_require_external_authorization('RunPod', $db, $t8), 'reserved ticket blocked by stop');
expect(SpendBlocked::class, fn() => $g->begin($tA, 'client', 'runpod', 'gpu:abc123xyz', 'tts', 60, 'voice:11:a1'), 'no new spend during stop');
expect(SpendBlocked::class, fn() => $g->approveGrant($grant, $root, $hash), 'cannot re-approve during stop');
$g->resume('runpod', $root);
expect(SpendBlocked::class, fn() => $g->begin($tA, 'client', 'runpod', 'gpu:abc123xyz', 'tts', 60, 'voice:12:a1'), 'resume keeps grants suspended');
$g->approveGrant($grant, $root, $hash);
$g->markRejected($t8, 'stop'); $g->settle($t7->id, 5_000);

// --- Expiry.
$db->exec("UPDATE spend_grants SET expires_at=UTC_TIMESTAMP()-INTERVAL 1 SECOND WHERE id=$grant");
expect(SpendBlocked::class, fn() => $g->begin($tA, 'client', 'runpod', 'gpu:abc123xyz', 'tts', 60, 'voice:13:a1'), 'expired grant blocks');
check($g->expireGrants() === 1 && $db->query("SELECT status FROM spend_grants WHERE id=$grant")->fetchColumn() === 'expired', 'expiry sweep');

// --- Platform grant (tenant 0) only approvable by the platform; usable by any client.
$pg = $g->requestGrant($root, ['payer' => 'platform', 'tenant_id' => 0, 'model' => '*', 'operation' => '*', 'sample_model' => 'gpu:abc123xyz', 'sample_operation' => 'tts', 'max_total_micros' => 200_000] + $base);
$ph = (string)$db->query("SELECT quote_hash FROM spend_grants WHERE id=$pg")->fetchColumn();
expect(InvalidArgumentException::class, fn() => $g->approveGrant($pg, $adminA, $ph), 'client admin cannot approve platform spend');
$g->approveGrant($pg, $root, $ph);
$tp = $g->begin($tB, 'platform', 'runpod', 'gpu:abc123xyz', 'tts', 60, 'platform:b:1');
check($tp->grantId === $pg, 'platform grant covers any client');
$g->markRejected($tp, 'test');

// --- Concurrency: room for exactly 6 maxima in the grant; 16 processes race.
$cg = $g->requestGrant($root, ['max_total_micros' => 28738 * 6, 'max_per_request_micros' => 28738] + $base);
$ch = (string)$db->query("SELECT quote_hash FROM spend_grants WHERE id=$cg")->fetchColumn();
$g->approveGrant($cg, $root, $ch);
$procs = [];
for ($i = 0; $i < 16; $i++) {
    $procs[] = proc_open([PHP_BINARY, __DIR__.'/helpers/spend_worker.php', (string)$tA, 'race-key-'.$i], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
    $out[$i] = $pipes;
}
$ok = 0; $blocked = 0; $err = [];
foreach ($procs as $i => $p) {
    $o = trim(stream_get_contents($out[$i][1]) . stream_get_contents($out[$i][2]));
    proc_close($p);
    if ($o === 'OK') $ok++; elseif ($o === 'BLOCKED') $blocked++; else $err[] = $o;
}
check($err === [], 'no errors in concurrent begin: '.implode(' | ', $err));
check($ok === 6 && $blocked === 10, "exactly 6 reservations under contention (ok=$ok blocked=$blocked)");
check((int)$db->query("SELECT reserved_micros FROM spend_grants WHERE id=$cg")->fetchColumn() === 28738 * 6, 'grant never over-reserved');

// --- Replenishable account: historical spend is informational, pending holds carry.
$g->setAccountCap('runpod','USD',10_000_000,$root,'Presupuesto mensual de prueba');
$g->verifyAccount('runpod','USD',5_000_000,true,'operator','Panel sin recarga automática',$root);
$g->setProfile('runpod','gpu:abc123xyz','tts',$profile,'https://www.runpod.io/pricing',$today,1);
$envelope=$g->requestGrant($root,['max_total_micros'=>8_000_000,'max_per_request_micros'=>100_000]+$base);
check($envelope>0,'RunPod budget may exceed verified prepaid balance without granting extra funds');
$db->exec("UPDATE spend_operations SET settled_at=UTC_TIMESTAMP()-INTERVAL 40 DAY WHERE status='settled' AND provider='runpod'");
$db->exec("UPDATE provider_charges SET occurred_at=UTC_TIMESTAMP()-INTERVAL 40 DAY WHERE provider='runpod'");
$usage=$g->accountUsage('runpod','USD');
check($usage['spent']===0&&$usage['lifetime_spent']>0,'historical spend does not consume new monthly budget');
check($usage['committed']===$usage['reserved'],'old unresolved reservations still consume monthly budget');
check(!$g->refreshRunPodBalance(fn()=>['balance_micros'=>9_000_000,'spend_per_hour_micros'=>0,'spend_rate_verified'=>true],0),'refresh refuses outstanding operations');
foreach($db->query("SELECT id FROM spend_operations WHERE provider='runpod' AND status IN ('reserved','submitted','uncertain')")->fetchAll(PDO::FETCH_COLUMN) as $opId)$g->settle((int)$opId,0);
$attested=$g->accountCap('runpod','USD')['autoreload_attested_at'];
check($g->refreshRunPodBalance(fn()=>['balance_micros'=>9_000_000,'spend_per_hour_micros'=>0,'spend_rate_verified'=>true],0),'manual recharge recognized by read-only refresh');
check(!$g->refreshRunPodBalance(fn()=>['balance_micros'=>20_000_000,'spend_per_hour_micros'=>0],0),'missing provider rate evidence does not refresh');
$account=$g->accountCap('runpod','USD');
check((int)$account['verified_balance_micros']===9_000_000&&(int)$account['cap_micros']===10_000_000&&$account['autoreload_attested_at']===$attested,'refresh does not change policy or attestation');
check(!$g->refreshRunPodBalance(fn()=>['balance_micros'=>20_000_000,'spend_per_hour_micros'=>1,'spend_rate_verified'=>true],0),'active provider spend blocks rebase');
$db->exec("UPDATE provider_account_caps SET autoreload_attested_at=UTC_TIMESTAMP()-INTERVAL 31 DAY WHERE provider='runpod'");
check($g->refreshRunPodBalance(fn()=>['balance_micros'=>9_000_000,'spend_per_hour_micros'=>0,'spend_rate_verified'=>true],0),'an old auto-reload attestation needs no monthly re-confirmation: balance refreshed from the API');
$db->exec("UPDATE provider_account_caps SET autoreload_disabled=0 WHERE provider='runpod'");
check(!$g->refreshRunPodBalance(fn()=>['balance_micros'=>20_000_000,'spend_per_hour_micros'=>0,'spend_rate_verified'=>true],0),'withdrawn operator attestation not renewed automatically');
check(!$g->accountUsage('runpod','USD')['verified'],'withdrawn attestation fails closed');
$g->verifyAccount('runpod','USD',9_000_000,true,'operator','Panel sin recarga automática',$root);

// --- Free LLM routes need an account protection attestation.
check(!spend_free_quota_allowed(['cost_class' => 'free_quota']), 'free route without attestation blocked');
check(spend_free_quota_allowed(['cost_class' => 'free_quota', 'billing_attestation' => 'no_payment_method', 'billing_attested_at' => $today]), 'attested free route allowed');
check(!spend_free_quota_allowed(['cost_class' => 'free_quota', 'billing_attestation' => 'no_payment_method', 'billing_attested_at' => gmdate('Y-m-d', time() - 100 * 86400)]), 'old attestation expires');
check(spend_free_quota_allowed(['cost_class' => 'self_hosted']), 'self-hosted unaffected');

// --- Catalog LLM quote requires a recently verified price.
expect(SpendQuoteUnavailable::class, fn() => spend_llm_quote(['provider' => 'x', 'model' => 'm', 'input_micros_per_mtok' => 1, 'output_micros_per_mtok' => 1, 'verified_at' => null], 10, 10, 'USD'), 'unverified LLM price refused');
$lq = spend_llm_quote(['provider' => 'groq', 'model' => 'm', 'input_micros_per_mtok' => 590_000, 'output_micros_per_mtok' => 790_000, 'verified_at' => $today], 1000, 2000, 'USD');
check($lq['max_total'] === 2170, 'LLM maximum with max_tokens: '.$lq['max_total']);

// RunPod read-only balance snapshot: parsed from GraphQL, refuses malformed answers.
require_once TEST_ROOT.'/src/Gpu.php';
$calls = [];
$rp = new RunPod('rp_test_key', function (string $m, string $u, string $k, ?array $b) use (&$calls) { $calls[] = [$m, $u, $b];
    return ['status' => 200, 'body' => ['data' => ['myself' => ['clientBalance' => 9.87654, 'currentSpendPerHr' => 0, 'spendLimit' => 10]]]]; });
$snap = $rp->accountSnapshot();
check($snap['balance_micros'] === 9_876_540 && $calls[0][1] === 'https://api.runpod.io/graphql' && !str_contains(json_encode($calls[0][2]), 'mutation'), 'balance read via read-only query');
$bad = new RunPod('rp_test_key', fn() => ['status' => 200, 'body' => ['errors' => [['message' => 'no']]]]);
expect(RuntimeException::class, fn() => $bad->accountSnapshot(), 'malformed balance refused');

echo 'SpendGuard integration OK ('.test_checks()." checks)\n";
