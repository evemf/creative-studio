<?php
declare(strict_types=1);
// Factura imprimible (Guardar como PDF desde el navegador). Solo el propio cliente o la superadministración.
require __DIR__.'/../src/core.php';
require_once __DIR__.'/../src/Billing.php';
session_boot();
header("Content-Security-Policy: default-src 'self'; frame-ancestors 'none'; form-action 'self'");
header('Cache-Control: private, no-store');
$db = db();
$ctx = auth_context($db);
if (!$ctx) { header('Location: index.php'); exit; }
$tenant = (int)$ctx['tenant'];
if (!$ctx['user']['platform_admin'] && (ROLES[$ctx['user']['role']] ?? 0) < ROLES['admin']) { http_response_code(403); exit; }
$s = $db->prepare('SELECT * FROM billing_invoices WHERE id=? AND tenant_id=?');
$s->execute([(int)($_GET['id'] ?? 0), $tenant]);
$inv = $s->fetch();
if (!$inv) { http_response_code(404); exit('Factura no encontrada'); }
$c = json_decode((string)$inv['customer'], true);
$lines = json_decode((string)$inv['line_items'], true);
$issuer = isset($c['issuer'])&&is_array($c['issuer'])?$c['issuer']:(array)studio_setting('billing_issuer', []); // legacy invoices have no issuer snapshot
$m = fn(int $v) => money($v, $inv['currency']);
?><!doctype html><html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Factura <?=h(Billing::invoiceNumber($inv))?></title><link rel="stylesheet" href="invoice.css"><link rel="stylesheet" href="workspace-compact.css?v=1"></head>
<body><main class="invoice">
<?php if ($inv['mode'] === 'sandbox'): ?><p class="sandbox">FACTURA DE PRUEBA (SANDBOX) · SIN VALIDEZ FISCAL</p><?php endif ?>
<header><div><h1>Factura <?=h(Billing::invoiceNumber($inv))?></h1><p>Fecha: <?=h(substr($inv['issued_at'], 0, 10))?> · Vencimiento: <?=h(substr($inv['due_at'], 0, 10))?></p></div>
<div class="issuer"><strong><?=h((string)($issuer['legal_name'] ?? 'Emisor sin configurar'))?></strong><br><?=h((string)($issuer['tax_id'] ?? ''))?><br><?=h((string)($issuer['address'] ?? ''))?></div></header>
<section><h2>Cliente</h2><p><strong><?=h((string)$c['legal_name'])?></strong><br><?=h((string)$c['tax_id'])?><br><?=h((string)$c['address'])?> (<?=h((string)$c['country'])?>)</p></section>
<table><thead><tr><th>Concepto</th><th>Cantidad</th><th>Importe</th></tr></thead><tbody>
<?php foreach ($lines as $l): ?><tr><td><?=h((string)$l['description'])?></td><td><?= (int)$l['quantity'] ?></td><td><?=h($m((int)$l['amount_micros']))?></td></tr><?php endforeach ?>
</tbody><tfoot><tr><th colspan="2">Base imponible</th><td><?=h($m((int)$inv['subtotal_micros']))?></td></tr>
<tr><th colspan="2"><?=h((string)$c['tax_label'])?> (<?=h(number_format($inv['tax_rate_bp'] / 100, 2, ',', '.'))?> %)</th><td><?=h($m((int)$inv['tax_micros']))?></td></tr>
<tr class="total"><th colspan="2">Total</th><td><?=h($m((int)$inv['total_micros']))?></td></tr></tfoot></table>
<?php if (!empty($c['tax_note'])): ?><p class="note"><?=h((string)$c['tax_note'])?></p><?php endif ?>
<p class="status">Estado: <?= $inv['status'] === 'paid' ? 'Pagada el '.h(substr((string)$inv['paid_at'], 0, 10)) : 'Pendiente de pago' ?></p>
</main></body></html>
