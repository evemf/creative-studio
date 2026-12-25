<?php
declare(strict_types=1);
// Plan y facturación (sandbox o transferencia conciliada). Cliente: datos fiscales, plan, facturas, cancelación.
// Superadministración: impuestos, planes, suscripciones y renovaciones.
require __DIR__.'/../src/core.php';
require_once __DIR__.'/../src/AdminNavigation.php';
require_once __DIR__.'/../src/Billing.php';
session_boot();
header("Content-Security-Policy: default-src 'self'; frame-ancestors 'none'; form-action 'self'");
header('Cache-Control: no-store');
$db = db();
$ctx = auth_context($db);
if (!$ctx) { header('Location: index.php'); exit; }
$user = $ctx['user'];
$isRoot = (bool)$user['platform_admin'];
$tenant = (int)$ctx['tenant'];
$isClientAdmin = $tenant > 0 && (ROLES[$user['role']] ?? 0) >= ROLES['admin'];
if (!$isRoot && !$isClientAdmin) { http_response_code(403); exit('Solo administración'); }
$_SESSION['csrf'] ??= bin2hex(random_bytes(32));
$csrf = $_SESSION['csrf'];
$config = studio_config();
$flash = ''; $error = '';
try { $billing = new Billing($db, $config); } catch (BillingError $e) { http_response_code(503); exit(h($e->getMessage())); }

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals($csrf, (string)($_POST['csrf'] ?? ''))) { http_response_code(403); exit; }
    $p = fn(string $k) => trim((string)($_POST[$k] ?? ''));
    try {
        switch ($p('action')) {
            case 'confirm_transfer':
                if (!$isRoot || ($config['billing_mode'] ?? 'sandbox') !== 'transfer' || $tenant < 1) throw new BillingError('Solo superadministración en modo transferencia');
                $inv = $billing->invoice($tenant, (int)$p('invoice'));
                if (!$inv || $inv['status'] !== 'open' || str_starts_with($inv['series'], 'SBX-')) throw new BillingError('Factura real pendiente requerida');
                if ($p('confirmed') !== 'yes') throw new BillingError('Confirma el abono bancario');
                $amount = money_parse($p('amount'));
                if ($amount !== (int)$inv['total_micros']) throw new BillingError('Importe distinto de la factura');
                $result = $billing->applyPayment('transfer', $p('reference'), Billing::invoiceNumber($inv), $amount, $inv['currency'], true);
                audit($db, (int)$user['id'], $tenant, 'billing.transfer_confirm', (string)$inv['id'], ['result'=>$result]);
                $flash = 'Conciliación: '.$result;
                break;
            case 'tax':
                if (!$isRoot) throw new InvalidArgumentException('Solo la superadministración');
                $billing->setTaxRate(strtoupper($p('code')), $p('label'), (int)round((float)str_replace(',', '.', $p('rate')) * 100), $p('note'), (int)$user['id']);
                $flash = 'Impuesto guardado.';
                break;
            case 'plan':
                if (!$isRoot) throw new InvalidArgumentException('Solo la superadministración');
                $ent = [];
                foreach (BILLING_ENTITLEMENTS as $k => $label) {
                    $v = $p('ent_'.$k);
                    if ($v === '') continue;
                    $ent[$k] = $v === '*' ? null : (filter_var($v, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]) === false ? throw new InvalidArgumentException('Límite no válido: '.$label) : (int)$v);
                }
                $billing->createPlan($p('code'), $p('name'), strtoupper($p('currency')), money_parse($p('price')), (int)$p('interval'), $ent, (int)$user['id']);
                $flash = 'Plan creado. Los planes no se modifican: para otro precio crea otro código.';
                break;
            case 'run_due':
                if (!$isRoot) throw new InvalidArgumentException('Solo la superadministración');
                $r = $billing->runDue();
                $flash = "Renovadas {$r['renewed']}, canceladas {$r['canceled']}, con pago pendiente {$r['past_due']}, suspendidas {$r['unpaid']}.";
                break;
            case 'profile':
                if ($tenant < 1) throw new InvalidArgumentException('Entra en un cliente para editar sus datos');
                $billing->setProfile($tenant, ['legal_name' => $p('legal_name'), 'tax_id' => $p('tax_id'), 'address' => $p('address'), 'country' => $p('country'), 'email' => $p('email'), 'tax_code' => $p('tax_code')], (int)$user['id']);
                $flash = 'Datos de facturación guardados.';
                break;
            case 'subscribe':
                if ($tenant < 1) throw new InvalidArgumentException('Entra en un cliente');
                $billing->subscribe($tenant, $p('plan'), (int)$user['id']);
                $flash = 'Suscripción creada. Se activa con el pago de la primera factura según el modo configurado.';
                break;
            case 'cancel':
                if ($tenant < 1) throw new InvalidArgumentException('Entra en un cliente');
                $billing->cancel($tenant, $p('when') !== 'now', (int)$user['id']);
                $flash = $p('when') === 'now' ? 'Suscripción cancelada.' : 'Se cancelará al final del periodo pagado.';
                break;
            default:
                throw new InvalidArgumentException('Acción desconocida');
        }
    } catch (InvalidArgumentException | BillingError $e) { $error = $e->getMessage(); }
}

$taxes = $db->query('SELECT * FROM billing_tax_rates WHERE active=1 ORDER BY code')->fetchAll();
$plans = $db->query('SELECT * FROM billing_plans WHERE active=1 ORDER BY price_micros')->fetchAll();
$profile = null; $sub = null; $invoices = []; $ent = []; $used = [];
if ($tenant > 0) {
    $s = $db->prepare('SELECT * FROM billing_profiles WHERE tenant_id=?'); $s->execute([$tenant]); $profile = $s->fetch() ?: null;
    $sub = $billing->currentSubscription($tenant, false);
    $s = $db->prepare('SELECT * FROM billing_invoices WHERE tenant_id=? ORDER BY id DESC LIMIT 24'); $s->execute([$tenant]); $invoices = $s->fetchAll();
    $ent = $billing->entitlements($tenant);
    $used = $billing->usage($tenant);
}
$allSubs=[];if($isRoot){$s=$db->prepare("SELECT s.*, t.name tenant_name, p.name plan_name FROM billing_subscriptions s JOIN tenants t ON t.id=s.tenant_id JOIN billing_plans p ON p.id=s.plan_id WHERE s.provider=? ORDER BY s.status='canceled', s.id DESC LIMIT 50");$s->execute([$config['billing_mode']??'sandbox']);$allSubs=$s->fetchAll();}
$invStatus = ['open' => 'Pendiente', 'paid' => 'Pagada', 'void' => 'Anulada', 'uncollectible' => 'Incobrable'];
?><!doctype html><html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Plan y facturación · Creative Studio</title>
<link rel="stylesheet" href="style.css"><link rel="stylesheet" href="studio.css"><link rel="stylesheet" href="workspace.css"><link rel="stylesheet" href="spend.css"><link rel="stylesheet" href="workspace-compact.css?v=1"><link rel="stylesheet" href="platform-nav.css?v=2"></head>
<body><main class="campaign-workspace spend">
<?=auth_banner($db)?><?=platform_navigation($db,'billing.php')?>
<header class="workspace-heading"><div><small>FACTURACIÓN · <?=h(strtoupper($config['billing_mode'] ?? 'sandbox'))?></small><h1>Plan y facturación</h1><p><?=($config['billing_mode'] ?? 'sandbox') === 'transfer' ? 'Transferencia bancaria: conciliación manual por superadministración.' : 'Entorno de pruebas: ningún pago mueve dinero real.'?></p></div>
<div><a class="button secondary" href="consumo.php">Consumo</a><?php if ($isRoot): ?> <a class="button secondary" href="admin.php">Superadministración</a><?php endif ?></div></header>
<?php if ($flash): ?><p class="notice" role="status"><?=h($flash)?></p><?php endif ?>
<?php if ($error): ?><p class="notice error" role="alert"><?=h($error)?></p><?php endif ?>

<?php if ($tenant > 0): ?>
<section class="card"><h2>Tu plan</h2>
<?php if ($sub): ?><p><strong><?=h($sub['plan_name'])?></strong> · <?=h(BILLING_SUBSCRIPTION_STATES[$sub['status']] ?? $sub['status'])?> · periodo hasta <?=h(substr($sub['current_period_end'], 0, 10))?><?= (int)$sub['cancel_at_period_end'] ? ' · se cancelará al final del periodo' : '' ?></p>
<?php if ($ent): ?><ul><?php foreach ($ent as $k => $v): ?><li><?=h(BILLING_ENTITLEMENTS[$k] ?? $k)?>: <?php $u = $used[$k] ?? null; if ($k === 'storage_mb' || $u === null): ?><?= $v === null ? 'sin límite' : (int)$v ?><?php else: ?><strong><?=(int)$u?></strong> de <?= $v === null ? 'sin límite' : (int)$v ?><?= $v !== null && $u >= $v ? ' · límite alcanzado' : '' ?><?php endif ?></li><?php endforeach ?></ul><?php else: ?><p class="muted">Sin derechos de uso activos hasta el pago.</p><?php endif ?>
<?php if ($isClientAdmin || $isRoot): ?><div class="actions"><form method="post"><input type="hidden" name="csrf" value="<?=h($csrf)?>"><input type="hidden" name="action" value="cancel"><input type="hidden" name="when" value="end"><button class="secondary">Cancelar al final del periodo</button></form></div><?php endif ?>
<?php elseif (!$profile): ?><p class="muted">Primero completa los datos de facturación.</p>
<?php else: ?><form method="post" class="spend-row"><input type="hidden" name="csrf" value="<?=h($csrf)?>"><input type="hidden" name="action" value="subscribe">
<select name="plan" required><?php foreach ($plans as $pl): ?><option value="<?=h($pl['code'])?>"><?=h($pl['name'].' · '.money((int)$pl['price_micros'], $pl['currency']).((int)$pl['interval_months'] === 12 ? ' al año' : ' al mes').' + impuestos')?></option><?php endforeach ?></select><button>Suscribirse</button></form><?php endif ?>
</section>

<section class="card"><h2>Datos de facturación</h2>
<form method="post" class="spend-form"><input type="hidden" name="csrf" value="<?=h($csrf)?>"><input type="hidden" name="action" value="profile">
<label>Razón social<input name="legal_name" required maxlength="200" value="<?=h((string)($profile['legal_name'] ?? ''))?>"></label>
<label>NIF / VAT<input name="tax_id" maxlength="40" value="<?=h((string)($profile['tax_id'] ?? ''))?>"></label>
<label>País (ISO)<input name="country" required maxlength="2" pattern="[A-Za-z]{2}" value="<?=h((string)($profile['country'] ?? 'ES'))?>"></label>
<label>Email de facturas<input name="email" type="email" required value="<?=h((string)($profile['email'] ?? ''))?>"></label>
<label class="wide">Dirección<input name="address" maxlength="400" value="<?=h((string)($profile['address'] ?? ''))?>"></label>
<label>Impuesto aplicable<select name="tax_code" required><?php foreach ($taxes as $t): ?><option value="<?=h($t['code'])?>"<?= ($profile['tax_code'] ?? '') === $t['code'] ? ' selected' : '' ?>><?=h($t['label'])?></option><?php endforeach ?></select></label>
<button>Guardar</button></form></section>

<section class="card"><h2>Facturas</h2>
<?php if (($config['billing_mode'] ?? 'sandbox') === 'transfer'): ?>
<?php if(billing_transfer_configured($config)):?><p>Transferencia a <?=h((string)$config['billing_transfer_iban'])?>. Indica el número de factura como concepto.</p><?php else:?><p role="status">La administración debe completar y confirmar los datos de cobro antes de emitir nuevas facturas reales.</p><?php endif;?>
<?php if ($isRoot): ?><form method="post" class="spend-form"><input type="hidden" name="csrf" value="<?=h($csrf)?>"><input type="hidden" name="action" value="confirm_transfer"><label>Factura<select name="invoice" required><?php foreach ($invoices as $i): if ($i['status'] !== 'open' || str_starts_with($i['series'],'SBX-')) continue; ?><option value="<?=(int)$i['id']?>"><?=h(Billing::invoiceNumber($i))?></option><?php endforeach ?></select></label><label>Importe recibido<input name="amount" required></label><label>Referencia bancaria única<input name="reference" required maxlength="190"></label><label><input type="checkbox" name="confirmed" value="yes" required> He comprobado el abono en el banco</label><button>Conciliar transferencia</button></form><?php endif; endif ?>
<?php if (!$invoices): ?><p class="muted">Ninguna.</p><?php else: ?><div class="table-scroll"><table><thead><tr><th>Número</th><th>Periodo</th><th>Total</th><th>Estado</th><th></th></tr></thead><tbody>
<?php foreach ($invoices as $i): ?><tr><td><?=h(Billing::invoiceNumber($i))?></td><td><?=h(substr((string)$i['period_start'], 0, 10).' – '.substr((string)$i['period_end'], 0, 10))?></td><td><?=h(money((int)$i['total_micros'], $i['currency']))?></td><td><?=h($invStatus[$i['status']] ?? $i['status'])?></td><td><a href="invoice.php?id=<?= (int)$i['id'] ?>">Ver</a></td></tr><?php endforeach ?>
</tbody></table></div><?php endif ?></section>
<?php endif ?>

<?php if ($isRoot): ?>
<section class="card"><h2>Suscripciones</h2>
<form method="post" class="actions"><input type="hidden" name="csrf" value="<?=h($csrf)?>"><input type="hidden" name="action" value="run_due"><button class="secondary">Ejecutar renovaciones e impagos ahora</button></form>
<?php if ($allSubs): ?><div class="table-scroll"><table><thead><tr><th>Cliente</th><th>Plan</th><th>Estado</th><th>Fin del periodo</th></tr></thead><tbody>
<?php foreach ($allSubs as $s): ?><tr><td><?=h($s['tenant_name'])?></td><td><?=h($s['plan_name'])?></td><td><?=h(BILLING_SUBSCRIPTION_STATES[$s['status']] ?? $s['status'])?></td><td><?=h(substr($s['current_period_end'], 0, 10))?></td></tr><?php endforeach ?>
</tbody></table></div><?php endif ?></section>
<section class="card"><h2>Impuestos</h2>
<ul><?php foreach ($taxes as $t): ?><li><?=h($t['code'].' · '.$t['label'].' · '.number_format($t['rate_bp'] / 100, 2, ',', '.').' %')?><?= $t['legal_note'] ? ' · '.h($t['legal_note']) : '' ?></li><?php endforeach ?></ul>
<form method="post" class="spend-form"><input type="hidden" name="csrf" value="<?=h($csrf)?>"><input type="hidden" name="action" value="tax">
<label>Código<input name="code" required pattern="[A-Za-z0-9_\-]{2,30}" placeholder="ES_IVA21"></label><label>Nombre<input name="label" required></label><label>Tipo (%)<input name="rate" inputmode="decimal" required></label>
<label class="wide">Mención legal en factura<input name="note" maxlength="300"></label><button>Guardar impuesto</button></form>
<p class="muted">Los tipos y menciones legales los decide la asesoría fiscal; la plataforma no asume ninguno.</p></section>
<section class="card"><h2>Planes</h2>
<ul><?php foreach ($plans as $pl): ?><li><?=h($pl['code'].' · '.$pl['name'].' · '.money((int)$pl['price_micros'], $pl['currency']))?></li><?php endforeach ?></ul>
<form method="post" class="spend-form"><input type="hidden" name="csrf" value="<?=h($csrf)?>"><input type="hidden" name="action" value="plan">
<label>Código<input name="code" required pattern="[a-z0-9_\-]{2,40}"></label><label>Nombre<input name="name" required></label><label>Moneda<input name="currency" required maxlength="3" value="EUR"></label>
<label>Precio sin impuestos<input name="price" inputmode="decimal" required></label><label>Periodicidad<select name="interval"><option value="1">Mensual</option><option value="12">Anual</option></select></label>
<?php foreach (BILLING_ENTITLEMENTS as $k => $label): ?><label><?=h($label)?><input name="ent_<?=h($k)?>" placeholder="vacío = no incluido, * = sin límite"></label><?php endforeach ?>
<button>Crear plan</button></form>
<p class="muted">Precios definitivos solo tras medir el coste real por cliente.</p></section>
<?php endif ?>
</main></body></html>
