<?php
declare(strict_types=1);
require __DIR__.'/../src/core.php';
require_once __DIR__.'/../src/AdminNavigation.php';
session_boot();
header("Content-Security-Policy: default-src 'self'; frame-ancestors 'none'; form-action 'self'");
$db = db();
$ctx = auth_context($db);
if (!$ctx) { header('Location: index.php'); exit; }
$tenant = $ctx['tenant'];
$uid = (int)$ctx['user']['id'];
$isAdmin = (bool)$ctx['user']['platform_admin'];
$canDecide = $isAdmin || (ROLES[$ctx['user']['role']] ?? 0) >= ROLES['admin'];
$_SESSION['csrf'] ??= bin2hex(random_bytes(32));
$csrf = $_SESSION['csrf'];
$cost = new CostEngine($db);
$config = studio_config();
$flash = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals($csrf, (string)($_POST['csrf'] ?? ''))) { http_response_code(403); exit; }
    try {
        $action = (string)($_POST['action'] ?? '');
        if ($action === 'decide') {
            if (!$canDecide) throw new InvalidArgumentException('Tu rol no permite autorizar costes');
            $cost->decide((int)$_POST['id'], $tenant, ($_POST['decision'] ?? '') === 'approve', $uid, $isAdmin);
            $flash = ($_POST['decision'] ?? '') === 'approve' ? 'Coste autorizado. La tarea vuelve a la cola.' : 'Coste rechazado. La tarea queda detenida.';
        } elseif ($action === 'read') {
            $db->prepare("UPDATE notifications SET read_at=UTC_TIMESTAMP() WHERE tenant_id=? AND audience='client' AND read_at IS NULL")->execute([$tenant]);
        }
    } catch (InvalidArgumentException $e) { $flash = $e->getMessage(); }
}

$budget = $cost->budget($tenant);
$policy = $cost->policy($tenant);
$policyLabel = ['block' => 'Recursos de pago bloqueados', 'client_approval' => 'Cada coste requiere tu autorización', 'admin_approval' => 'Cada coste requiere autorización de la plataforma', 'auto_within_budget' => 'Automático dentro del presupuesto'][$policy['paid_policy']] ?? $policy['paid_policy'];
$s = $db->prepare("SELECT m.id,m.provider,m.model,m.label,m.cost_class,m.daily_request_limit,m.commercial_use,COALESCE(f.requests,0) used
    FROM ai_models m LEFT JOIN free_usage_daily f ON f.model_id=m.id AND f.day=UTC_DATE()
    LEFT JOIN ai_model_access a ON a.model_id=m.id AND a.tenant_id=?
    WHERE m.enabled=1 AND (a.allowed IS NULL OR a.allowed=1) ORDER BY FIELD(m.cost_class,'self_hosted','free_quota','infra','paid','unknown'), m.priority DESC");
$s->execute([$tenant]);
$models = $s->fetchAll();
$s = $db->prepare("SELECT a.*,m.provider,m.model FROM cost_authorizations a JOIN ai_models m ON m.id=a.model_id WHERE a.tenant_id=? AND a.status='pending' ORDER BY a.id DESC LIMIT 50");
$s->execute([$tenant]);
$pending = $s->fetchAll();
$s = $db->prepare("SELECT * FROM notifications WHERE tenant_id=? AND audience='client' ORDER BY id DESC LIMIT 20");
$s->execute([$tenant]);
$notes = $s->fetchAll();
$s = $db->prepare('SELECT * FROM ai_calls WHERE tenant_id=? ORDER BY id DESC LIMIT 60');
$s->execute([$tenant]);
$calls = $s->fetchAll();
$s = $db->prepare('SELECT calls FROM api_usage WHERE tenant_id=? AND period=?');
$s->execute([$tenant, gmdate('Y-m')]);
$callsUsed = (int)$s->fetchColumn();
$callLimit = (int)($config['monthly_api_calls'] ?? 0);
$s = $db->prepare("SELECT o.*,g.currency,m.label FROM spend_operations o JOIN spend_grants g ON g.id=o.grant_id LEFT JOIN ai_models m ON m.provider=o.provider AND m.model=o.model WHERE o.tenant_id=? ORDER BY o.id DESC LIMIT 60");
$s->execute([$tenant]); $operations=$s->fetchAll();
$unread=count(array_filter($notes,static fn($n)=>!$n['read_at']));
$limit=(int)$budget['limit_micros'];
$used=(int)$budget['spent_micros']+(int)$budget['reserved_micros'];
$percent=$limit>0?min(100,max(0,(int)round(100*$used/$limit))):0;
$operationLabel=['tts'=>'Voz','music'=>'Música','sfx'=>'Efectos y ambientes','video'=>'Vídeo','image'=>'Imagen'];
$opStatus=['reserved'=>'Reservado','submitted'=>'Enviado','uncertain'=>'Por conciliar','released'=>'Liberado','settled'=>'Liquidado'];
$classLabel = ['self_hosted' => 'Autoalojado', 'free_quota' => 'Gratuito con cuota', 'paid' => 'De pago', 'infra' => 'Coste de infraestructura', 'unknown' => 'Coste desconocido'];
?>
<!doctype html><html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Consumo y costes · Creative Studio</title>
<link rel="stylesheet" href="style.css"><link rel="stylesheet" href="studio.css"><link rel="stylesheet" href="workspace.css"><link rel="stylesheet" href="operations.css"><link rel="stylesheet" href="admin.css"><link rel="stylesheet" href="identity.css?v=10"><script src="studio.js?v=24" defer></script><link rel="stylesheet" href="workspace-compact.css?v=1"><link rel="stylesheet" href="consumo.css?v=1"><link rel="stylesheet" href="platform-nav.css?v=2"></head>
<body><main class="cost-page">
<?= auth_banner($db) ?><?=platform_navigation($db,'consumo.php')?>
<header class="cost-heading"><div><small class="cost-kicker">Gestión de la cuenta</small><h1>Consumo y costes</h1><p>Presupuesto, autorizaciones y actividad de tus motores de IA.</p></div><nav class="cost-actions" aria-label="Gestión económica"><?php if ($canDecide): ?><a class="cost-button" href="billing.php">Plan y facturación</a><a class="cost-button cost-primary" href="spend.php">Autorizaciones de gasto</a><?php endif; ?><?php if ($isAdmin): ?><a class="cost-button" href="admin.php?tab=gpu">Configurar GPU</a><a class="cost-button" href="admin.php?tab=budget">Presupuestos</a><?php endif; ?></nav></header>
<?php if ($flash): ?><p class="notice" role="status"><?= h($flash) ?></p><?php endif; ?>

<section class="cost-panel cost-budget"><div class="cost-panel-head"><div><h2>Presupuesto mensual</h2><p><?=h(gmdate("Y-m"))?> · Cuenta actual, no saldo de RunPod</p></div><span class="cost-pill"><?=h($policyLabel)?></span></div><div class="cost-metrics">
 <div><small>Presupuesto del mes</small><strong><?= h(money((int)$budget['limit_micros'])) ?></strong></div>
 <div><small>Gastado</small><strong><?= h(money((int)$budget['spent_micros'])) ?></strong></div>
 <div><small>Reservado en curso</small><strong><?= h(money((int)$budget['reserved_micros'])) ?></strong></div>
 <div><small>Disponible</small><strong><?= h(money((int)$budget['remaining_micros'])) ?></strong></div>
</div><div class="cost-meter"><label for="budget-meter">Presupuesto utilizado y reservado <strong><?=$limit>0?$percent.'%':'Sin presupuesto'?></strong></label><meter id="budget-meter" min="0" max="100" value="<?=$percent?>"><?=$percent?>%</meter></div>
<p class="cost-explanation"><strong>Política:</strong> <?= h($policyLabel) ?>. <?php if ($callLimit > 0): ?>Llamadas de IA este mes: <?= $callsUsed ?> / <?= $callLimit ?>.<?php endif; ?> El modo gratuito es el predeterminado: si existe un recurso gratuito disponible se usa antes que cualquiera de pago, y nada con coste desconocido se ejecuta automáticamente.</p></section><div class="cost-columns">

<section class="cost-panel"><h2>Autorizaciones pendientes <span class="cost-count"><?=count($pending)?></span></h2>
<?php if (!$pending): ?><p class="cost-empty">No hay tareas esperando autorización de coste.</p><?php endif; ?>
<?php foreach ($pending as $a): ?><div class="ops-line"><div><strong><?= h($a['task_ref']) ?></strong><br><small><?= h($a['provider'].' · '.$a['model']) ?> · solicitado <?= h($a['created_at']) ?> UTC</small></div><strong><?= h(money((int)$a['estimated_micros'])) ?> estimado</strong>
<?php if ($a['approver'] === 'admin' && !$isAdmin): ?><small>Pendiente de la plataforma</small>
<?php elseif ($canDecide): ?><form method="post" class="plain-form inline"><input type="hidden" name="csrf" value="<?= h($csrf) ?>"><input type="hidden" name="action" value="decide"><input type="hidden" name="id" value="<?= (int)$a['id'] ?>"><button name="decision" value="approve">Autorizar</button><button class="secondary" name="decision" value="reject">Rechazar</button></form>
<?php else: ?><small>Requiere un rol administrador</small><?php endif; ?></div><?php endforeach; ?>
</section>

<section class="cost-panel"><div class="cost-panel-head"><h2>Catálogo de motores habilitados</h2><p>La habilitación no acredita disponibilidad ni consumo.</p><?php if($isAdmin):?><a href="admin.php?tab=models">Gestionar catálogo</a><?php endif;?></div>
<?php if (!$models): ?><p class="cost-empty">No hay modelos habilitados. <?= $isAdmin ? 'Configura el catálogo o los endpoints de GPU.' : 'La plataforma debe configurar el catálogo.' ?></p><?php endif; ?>
<div class="ops-table"><?php foreach ($models as $m): $limit = $m['daily_request_limit']; ?><div class="ops-line"><span><?= h($m['label'] ?: $m['model']) ?><br><small><?= h($m['provider']) ?></small></span><span><?= h($classLabel[$m['cost_class']] ?? $m['cost_class']) ?></span><small><?= $limit !== null ? 'Hoy: '.(int)$m['used'].' / '.(int)$limit.' (cuota compartida de la plataforma)' : ($m['cost_class'] === 'free_quota' ? 'Límite del proveedor no registrado' : '') ?></small></div><?php endforeach; ?></div>
</section>

</div><section class="cost-panel"><div class="ops-head"><h2>Avisos <span class="cost-count"><?=$unread?></span></h2><?php if ($notes): ?><form method="post" class="plain-form"><input type="hidden" name="csrf" value="<?= h($csrf) ?>"><button class="secondary" name="action" value="read">Marcar como leídos</button></form><?php endif; ?></div>
<?php if (!$notes): ?><p class="cost-empty">No tienes avisos.</p><?php endif; ?>
<?php foreach ($notes as $n): ?><p class="note-<?= h($n['level']) ?><?= $n['read_at'] ? ' read' : '' ?>"><small><?= h($n['created_at']) ?> UTC</small> <?= h($n['message']) ?></p><?php endforeach; ?>
</section>

<section class="cost-panel"><div class="cost-panel-head"><div><h2>Operaciones con autorización de gasto</h2><p>Reservas y consumos de la cuenta, incluidas las generaciones GPU. Los importes liquidados pueden ser estimaciones hasta conciliar con el proveedor.</p></div><?php if($canDecide):?><a href="spend.php">Ver detalle</a><?php endif;?></div>
<?php if(!$operations):?><p class="cost-empty">Aún no hay operaciones de pago registradas.</p><?php else:?><div class="admin-table-wrap"><table class="admin-table"><thead><tr><th>Fecha (UTC)</th><th>Motor</th><th>Uso</th><th>Estado</th><th>Máximo reservado</th><th>Liquidado</th></tr></thead><tbody>
<?php foreach($operations as $o):?><tr><td><?=h($o['created_at'])?></td><td><?=h($o['label']?:$o['model'])?><small class="cost-provider"><?=h($o['provider'])?></small></td><td><?=h($operationLabel[$o['operation']]??$o['operation'])?></td><td><?=h($opStatus[$o['status']]??$o['status'])?></td><td><?=h(money((int)$o['max_micros'],$o['currency']))?></td><td><?=$o['actual_micros']===null?'—':h(money((int)$o['actual_micros'],$o['currency']))?></td></tr><?php endforeach;?></tbody></table></div><?php endif;?></section>
<section class="cost-panel"><div class="cost-panel-head"><div><h2>Historial de llamadas de IA</h2><p>Últimas 60 llamadas de texto, incluidos errores y resultados reutilizados.</p></div></div>
<?php if (!$calls): ?><p class="cost-empty">Aún no hay llamadas registradas.</p><?php else: ?>
<div class="admin-table-wrap"><table class="admin-table"><thead><tr><th>Fecha (UTC)</th><th>Tarea</th><th>Modelo</th><th>Resultado</th><th>Tokens</th><th>Coste</th></tr></thead><tbody>
<?php foreach ($calls as $c): ?><tr><td><?= h($c['created_at']) ?></td><td><?= h($c['task_ref']) ?></td><td><?= $c['cache_hit'] ? 'Reutilizado de caché' : h($c['provider'].' · '.$c['model']) ?></td><td><?= h(['ok' => 'Correcto', 'failed' => 'Error ('.($c['error_class'] ?? '').')', 'blocked' => 'Bloqueado ('.($c['error_class'] ?? '').')', 'needs_auth' => 'Requiere autorización', 'cache' => 'Correcto'][$c['status']] ?? $c['status']) ?></td><td><?= $c['tokens_in'] !== null ? (int)$c['tokens_in'].' / '.(int)$c['tokens_out'] : '—' ?></td><td><?= h(money((int)$c['cost_micros'])) ?></td></tr><?php endforeach; ?>
</tbody></table></div><?php endif; ?>
</section>
</main></body></html>
