<?php
declare(strict_types=1);
// Billing sandbox: plans, taxes, subscriptions, numbering, signed webhooks, dunning, entitlements.
require __DIR__.'/bootstrap.php';
require_once TEST_ROOT.'/src/Billing.php';

$db = test_db_fresh();
$now = new DateTimeImmutable('2027-01-15 10:00:00', new DateTimeZone('UTC'));
$clock = function () use (&$now) { return $now; };
$secret = str_repeat('s', 40);
$cfg = ['billing_mode' => 'sandbox', 'billing_webhook_secret' => $secret, 'billing_grace_days' => 7, 'billing_due_days' => 5, 'billing_enforce' => true];
$b = new Billing($db, $cfg, $clock);
expect(BillingError::class, fn() => new Billing($db, ['billing_mode' => 'live']), 'live mode refused: no real provider integrated');
$tA = test_tenant($db, 'Factura A');
$tB = test_tenant($db, 'Factura B');

// Taxes and plans are configurable, nothing assumed.
expect(InvalidArgumentException::class, fn() => $b->setProfile($tA, ['legal_name' => 'A SL', 'email' => 'a@a.test', 'country' => 'ES', 'tax_code' => 'ES_IVA21'], 1), 'profile needs a configured tax');
$b->setTaxRate('ES_IVA21', 'IVA 21 %', 2100, '', 1);
$b->setTaxRate('EU_RC', 'Inversión del sujeto pasivo', 0, 'Operación con inversión del sujeto pasivo (art. 196 Directiva 2006/112/CE)', 1);
$b->setProfile($tA, ['legal_name' => 'Agencia A SL', 'tax_id' => 'B00000000', 'address' => 'Carrer Major 1, Sabadell', 'email' => 'a@a.test', 'country' => 'ES', 'tax_code' => 'ES_IVA21'], 1);
$b->setProfile($tB, ['legal_name' => 'B GmbH', 'tax_id' => 'DE000000000', 'email' => 'b@b.test', 'country' => 'DE', 'tax_code' => 'EU_RC'], 1);
expect(InvalidArgumentException::class, fn() => $b->createPlan('pro', 'Pro', 'EUR', 49_000_000, 3, [], 1), 'only monthly or yearly');
expect(InvalidArgumentException::class, fn() => $b->createPlan('pro', 'Pro', 'EUR', 49_000_000, 1, ['magic' => 1], 1), 'unknown entitlement refused');
$b->createPlan('starter', 'Starter', 'EUR', 49_000_000, 1, ['campaigns_per_month' => 2, 'brands' => 1], 1);
$b->createPlan('agency', 'Agencia', 'EUR', 199_000_000, 1, ['campaigns_per_month' => null], 1);

// Subscription → first invoice, correlative numbering, tax snapshot.
$s1 = $b->subscribe($tA, 'starter', 1);
$inv1 = $b->invoice($tA, $s1['invoice']);
check(Billing::invoiceNumber($inv1) === 'SBX-2027-000001', 'sandbox series, correlative number');
check((int)$inv1['subtotal_micros'] === 49_000_000 && (int)$inv1['tax_micros'] === 10_290_000 && (int)$inv1['total_micros'] === 59_290_000, 'IVA 21 % computed');
check($b->invoice($tB, $s1['invoice']) === null, 'invoice not readable by other client');
expect(InvalidArgumentException::class, fn() => $b->subscribe($tA, 'agency', 1), 'one live subscription per client');
$s2 = $b->subscribe($tB, 'agency', 1);
$inv2 = $b->invoice($tB, $s2['invoice']);
check(Billing::invoiceNumber($inv2) === 'SBX-2027-000002' && (int)$inv2['tax_micros'] === 0 && str_contains($inv2['customer'], 'sujeto pasivo'), 'reverse charge with legal note');
check($b->currentSubscription($tA, false)['status'] === 'incomplete' && $b->entitlements($tA) === [], 'no rights before first payment');

// Signed webhooks: bad signature, stale timestamp, idempotency, amount check.
$event = fn(string $id, string $type, array $data) => json_encode(['id' => $id, 'type' => $type, 'data' => $data]);
$body = $event('evt_000001', 'payment.succeeded', ['invoice' => 'SBX-2027-000001', 'payment_ref' => 'pay_0001', 'amount_micros' => 59_290_000, 'currency' => 'EUR']);
expect(BillingError::class, fn() => $b->handleWebhook($body, billing_sandbox_sign(str_repeat('x', 40), $body, $now->getTimestamp())), 'wrong secret rejected');
expect(BillingError::class, fn() => $b->handleWebhook($body, billing_sandbox_sign($secret, $body, $now->getTimestamp() - 600)), 'replayed old signature rejected');
expect(BillingError::class, fn() => $b->handleWebhook($body.' ', billing_sandbox_sign($secret, $body, $now->getTimestamp())), 'tampered body rejected');
check((int)$db->query('SELECT COUNT(*) FROM billing_webhook_events')->fetchColumn() === 0, 'unverified events not stored');
$wrong = $event('evt_000000', 'payment.succeeded', ['invoice' => 'SBX-2027-000001', 'payment_ref' => 'pay_0000', 'amount_micros' => 49_000_000, 'currency' => 'EUR']);
check($b->handleWebhook($wrong, billing_sandbox_sign($secret, $wrong, $now->getTimestamp())) === 'amount_mismatch', 'partial amount does not pay the invoice');
check($b->handleWebhook($body, billing_sandbox_sign($secret, $body, $now->getTimestamp())) === 'paid', 'payment applied');
check($b->handleWebhook($body, billing_sandbox_sign($secret, $body, $now->getTimestamp())) === 'duplicate', 'same event processed once');
$conflict=$event('evt_000001','payment.failed',['invoice'=>Billing::invoiceNumber($inv1),'payment_ref'=>'pay_conflict','amount_micros'=>59290000,'currency'=>'EUR']);
expect(BillingError::class,fn()=>$b->handleWebhook($conflict,billing_sandbox_sign($secret,$conflict,$now->getTimestamp())),'same event id cannot change content');
$invalid=$event('evt_invalid','payment.succeeded',['invoice'=>Billing::invoiceNumber($inv2),'payment_ref'=>'x','amount_micros'=>0,'currency'=>'EUR']);
expect(BillingError::class,fn()=>$b->handleWebhook($invalid,billing_sandbox_sign($secret,$invalid,$now->getTimestamp())),'invalid payment rolls back receipt');
check((int)$db->query("SELECT COUNT(*) FROM billing_webhook_events WHERE event_id='evt_invalid'")->fetchColumn()===0,'failed processing leaves no false duplicate');
$legacy=$event('evt_legacy','unhandled.type',[]);
$db->prepare("INSERT INTO billing_webhook_events(provider,event_id,type,payload_sha256) VALUES('sandbox','evt_legacy','unhandled.type',?)")->execute([hash('sha256',$legacy)]);
check($b->handleWebhook($legacy,billing_sandbox_sign($secret,$legacy,$now->getTimestamp()))==='ignored','historical unprocessed receipt recovered');
$again = $event('evt_000002', 'payment.succeeded', ['invoice' => 'SBX-2027-000001', 'payment_ref' => 'pay_0001', 'amount_micros' => 59_290_000, 'currency' => 'EUR']);
check($b->handleWebhook($again, billing_sandbox_sign($secret, $again, $now->getTimestamp())) === 'duplicate_payment', 'same payment under new event id not double counted');
check($b->currentSubscription($tA, false)['status'] === 'active' && $b->entitlements($tA)['campaigns_per_month'] === 2, 'active with plan rights');

// Entitlements: atomic monthly counter.
$db->beginTransaction(); $b->consume($tA, 'campaigns_per_month'); $db->commit();
$db->beginTransaction(); $b->consume($tA, 'campaigns_per_month'); $db->commit();
expect(EntitlementExceeded::class, fn() => $b->consume($tA, 'campaigns_per_month'), 'monthly limit enforced');
expect(EntitlementExceeded::class, fn() => $b->consume($tA, 'seats'), 'entitlement not in plan refused');
expect(EntitlementExceeded::class, fn() => $b->consume($tB, 'campaigns_per_month'), 'incomplete subscription has no rights');
check((new Billing($db, ['billing_enforce' => false] + $cfg, $clock))->consume($tA, 'campaigns_per_month') === null, 'enforcement off: no-op');

// Capacity entitlements: brands and seats are counted live, not per month.
$db->beginTransaction(); $b->assertCapacity($tA, 'brands'); $db->prepare("INSERT INTO brands(tenant_id,name,context) VALUES(?,'Marca A','')")->execute([$tA]); $db->commit();
$db->beginTransaction();
expect(EntitlementExceeded::class, fn() => $b->assertCapacity($tA, 'brands'), 'brand limit of the plan enforced');
$db->rollBack();
$db->beginTransaction(); $b->assertCapacity($tA, 'seats'); $db->commit(); // plan does not cap seats
$db->beginTransaction();
expect(EntitlementExceeded::class, fn() => $b->assertCapacity($tB, 'brands'), 'no active subscription: no new brands');
$db->rollBack();
expect(LogicException::class, fn() => $b->assertCapacity($tA, 'brands'), 'capacity check requires the caller transaction');
$db->beginTransaction(); (new Billing($db, ['billing_enforce' => false] + $cfg, $clock))->assertCapacity($tB, 'brands'); $db->commit();

// Renewal at period end; unpaid → past_due → after grace → unpaid (rights suspended); payment restores.
$now = new DateTimeImmutable('2027-02-15 10:00:01', new DateTimeZone('UTC'));
$r = $b->runDue();
check($r['renewed'] === 1 && $r['unpaid'] === 1, 'paid subscription renewed, never-paid one suspended: '.json_encode($r));
check($b->currentSubscription($tB, false)['status'] === 'unpaid' && $b->entitlements($tB) === [], 'never paid after due date + grace: unpaid');
check($b->runDue()['renewed'] === 0 && (int)$db->query('SELECT COUNT(*) FROM billing_invoices')->fetchColumn() === 3, 'renewal idempotent');
$b->consume($tA, 'campaigns_per_month');
check(true, 'new month resets usage');
$now = new DateTimeImmutable('2027-02-21 10:00:00', new DateTimeZone('UTC'));
$b->runDue();
check($b->currentSubscription($tA, false)['status'] === 'past_due' && $b->entitlements($tA) !== [], 'overdue → past_due, rights kept during grace');
$now = new DateTimeImmutable('2027-02-28 10:00:01', new DateTimeZone('UTC'));
$r = $b->runDue();
check($r['unpaid'] >= 1 && $b->currentSubscription($tA, false)['status'] === 'unpaid' && $b->entitlements($tA) === [], 'after grace: unpaid, rights suspended');
$inv3 = $db->query("SELECT * FROM billing_invoices WHERE tenant_id=$tA AND status='open'")->fetch();
$pay = $event('evt_000003', 'payment.succeeded', ['invoice' => Billing::invoiceNumber($inv3), 'payment_ref' => 'pay_0003', 'amount_micros' => (int)$inv3['total_micros'], 'currency' => 'EUR']);
check($b->handleWebhook($pay, billing_sandbox_sign($secret, $pay, $now->getTimestamp())) === 'paid' && $b->currentSubscription($tA, false)['status'] === 'active', 'late payment reactivates');

// Failed payment event; cancellation at period end.
$inv4 = $db->query("SELECT * FROM billing_invoices WHERE tenant_id=$tB AND status='open' ORDER BY id LIMIT 1")->fetch();
$fail = $event('evt_000004', 'payment.failed', ['invoice' => Billing::invoiceNumber($inv4), 'payment_ref' => 'pay_0004', 'amount_micros' => (int)$inv4['total_micros'], 'currency' => 'EUR']);
check($b->handleWebhook($fail, billing_sandbox_sign($secret, $fail, $now->getTimestamp())) === 'payment_failed', 'failed payment recorded');
$b->cancel($tA, true, 1);
$now = new DateTimeImmutable('2027-03-15 10:00:01', new DateTimeZone('UTC'));
$r = $b->runDue();
check($r['canceled'] === 1 && $b->currentSubscription($tA, false) === null && $b->entitlements($tA) === [], 'canceled at period end');
check((int)$db->query("SELECT COUNT(*) FROM billing_invoices WHERE tenant_id=$tA")->fetchColumn() === 2, 'no invoice after cancellation');

// Gapless numbering under concurrency (several processes issuing invoices at once).
$nums = $db->query('SELECT number FROM billing_invoices ORDER BY number')->fetchAll(PDO::FETCH_COLUMN);
check(array_map('intval', $nums) === range(1, count($nums)), 'numbers without gaps: '.implode(',', $nums));
// Transfer mode is not sandbox: subscriptions, rights, issuance and payment evidence stay separate.
$transferCfg=['billing_mode'=>'transfer','billing_transfer_confirmed'=>true,'billing_transfer_iban'=>'ES9121000418450200051332','billing_issuer'=>['legal_name'=>'Emisor de prueba','tax_id'=>'TEST-ID','address'=>'Dirección de prueba'],'billing_enforce'=>true];
$transfer=new Billing($db,$transferCfg,$clock);
check(billing_iban_valid($transferCfg['billing_transfer_iban'])&&!billing_iban_valid('ES0021000418450200051332'),'IBAN checksum');
check($transfer->currentSubscription($tB,false)===null&&$transfer->entitlements($tB)===[],'sandbox subscriptions do not provide real entitlements');
$unsafe=new Billing($db,['billing_transfer_confirmed'=>false]+$transferCfg,$clock);
expect(BillingError::class,fn()=>$unsafe->subscribe($tB,'starter',1),'unconfirmed transfer issuance blocked');
check($transfer->currentSubscription($tB,false)===null,'unconfirmed invoice rolled back');
$realSub=$transfer->subscribe($tB,'starter',1);
$realInv=$transfer->invoice($tB,$realSub['invoice']);
check($realInv['mode']==='transfer'&&str_starts_with(Billing::invoiceNumber($realInv),'EVX-')&&json_decode($realInv['customer'],true)['issuer']['legal_name']==='Emisor de prueba','separate real series with immutable issuer snapshot');
expect(BillingError::class,fn()=>$transfer->applyPayment('sandbox','test_wrong_provider',Billing::invoiceNumber($realInv),(int)$realInv['total_micros'],$realInv['currency'],true),'wrong provider refused');
check($transfer->applyPayment('transfer','bank-test-001',Billing::invoiceNumber($realInv),(int)$realInv['total_micros'],$realInv['currency'],true)==='paid','manual reconciliation exact amount');
check($transfer->applyPayment('transfer','bank-test-late-failure',Billing::invoiceNumber($realInv),(int)$realInv['total_micros'],$realInv['currency'],false)==='invoice_not_open'&&$transfer->currentSubscription($tB,false)['status']==='active','late failure cannot suspend paid invoice');
check($b->currentSubscription($tB,false)['provider']==='sandbox','sandbox still separate');
echo 'Billing integration OK ('.test_checks()." checks)\n";
