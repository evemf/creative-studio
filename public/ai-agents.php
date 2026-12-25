<?php
declare(strict_types=1);
require __DIR__.'/../src/core.php';
require_once __DIR__.'/../src/AgentRuntime.php';
session_boot();
header("Content-Security-Policy: default-src 'self'; frame-ancestors 'none'; form-action 'self'");
$db = db();
$ctx = auth_require_role($db, 'editor');
$tenant = (int)$ctx['tenant'];
$uid = (int)$ctx['user']['id'];
$isAdmin = !empty($ctx['user']['platform_admin']);
$internalMode=$isAdmin&&empty($ctx['acting'])&&isset($_GET['internal']);
if(isset($_GET['internal'])&&!$internalMode){http_response_code(403);exit('Dirección interna reservada a superadministración.');}
$csrf = $_SESSION['csrf'] ??= bin2hex(random_bytes(32));
$flash = ''; $error = '';
$models = agent_available_models($db, $tenant);
$s = $db->prepare('SELECT id,name FROM brands WHERE tenant_id=?'.brand_access_sql().' ORDER BY name'); $s->execute([$tenant]); $brands = $s->fetchAll();
$s = $db->prepare('SELECT id,name,role FROM office_workers WHERE tenant_id=? AND active=1 ORDER BY slot'); $s->execute([$tenant]); $workers = $s->fetchAll();
$allowedBrands=array_map('intval',array_column($brands,'id'));
$canAccessRun=static function(int $id)use($db,$tenant,$uid,$isAdmin,$allowedBrands,$internalMode):bool{$q=$db->prepare('SELECT r.brand_id,r.requested_by,a.agent_key FROM agent_runs r JOIN agents a ON a.id=r.agent_id AND a.tenant_id=r.tenant_id WHERE r.id=? AND r.tenant_id=?');$q->execute([$id,$tenant]);$r=$q->fetch(PDO::FETCH_ASSOC);return $r&&agency_internal_key($r['agent_key'])===$internalMode&&($internalMode?agency_operator($db,$tenant,$uid):($r['brand_id']?in_array((int)$r['brand_id'],$allowedBrands,true)&&brand_access_allows((int)$r['brand_id'],'editor'):($isAdmin||(int)$r['requested_by']===$uid)));};

/** Form → configuration array. Quality fields: one per line "name:type:required". */
$formConfig = static function (array $p): array {
    $fields = [];
    foreach (preg_split('/\R/u', trim((string)($p['fields'] ?? ''))) ?: [] as $line) {
        if (trim($line) === '') continue;
        $f = array_map('trim', explode(':', $line));
        $fields[] = ['name' => $f[0], 'type' => $f[1] ?? 'string', 'required' => ($f[2] ?? 'obligatorio') !== 'opcional'];
    }
    $list = fn($v) => array_values(array_filter(array_map('trim', explode(',', (string)$v))));
    return ['instructions' => (string)($p['instructions'] ?? ''), 'model_id' => (int)($p['model_id'] ?? 0), 'fallback_model_ids' => array_map('intval', (array)($p['fallbacks'] ?? [])),
        'tools' => array_map('strval', (array)($p['tools'] ?? [])),
        'knowledge' => ['enabled' => !empty($p['k_enabled']), 'kinds' => (array)($p['k_kinds'] ?? []), 'use_memory' => !empty($p['k_memory']), 'top_k' => (int)($p['k_top'] ?? 5), 'exclude_suspicious' => !empty($p['k_exclude'])],
        'permissions' => ['max_iterations' => (int)($p['max_iterations'] ?? 6), 'max_tool_calls' => (int)($p['max_tool_calls'] ?? 6), 'max_seconds' => (int)($p['max_seconds'] ?? 600),
            'approval_tools' => array_map('strval', (array)($p['approval'] ?? [])), 'can_write_memory' => !empty($p['can_write_memory']), 'delegate_to' => $list($p['delegate_to'] ?? '')],
        'quality' => ['output_fields' => $fields, 'language' => (string)($p['language'] ?? ''), 'max_words' => (int)($p['max_words'] ?? 0), 'must_include' => $list($p['must_include'] ?? ''),
            'must_avoid' => $list($p['must_avoid'] ?? ''), 'require_citations' => !empty($p['require_citations']), 'self_review' => !empty($p['self_review'])]];
};

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals($csrf, (string)($_POST['csrf'] ?? ''))) { http_response_code(403); exit; }
    try {
        $action = (string)($_POST['action'] ?? '');
        if (in_array($action, ['template', 'create', 'update', 'activate', 'archive', 'bind', 'clone','provision'], true) && !$isAdmin) throw new InvalidArgumentException('Solo administración puede configurar agentes');
        if(in_array($action,['approve','reject','feedback','cancel','retry'],true)&&!$canAccessRun((int)($_POST['run']??0)))throw new InvalidArgumentException('Ejecución no disponible');
        if(in_array($action,['update','activate','archive','bind','clone','run'],true)){ $target=agent_get($db,$tenant,(int)($_POST['id']??0));if(!$target||agency_internal_key($target['agent_key'])!==$internalMode)throw new InvalidArgumentException('Agente fuera del espacio activo'); }
        if($action==='create'&&agency_internal_key(strtolower(trim((string)($_POST['agent_key']??''))))!==$internalMode)throw new InvalidArgumentException('Identificador fuera del espacio activo');
        switch ($action) {
            case 'provision':
                $report=agency_provision($db,$tenant,$uid,(int)$_POST['model_id'],$internalMode);
                $flash=count($report['created']).' agentes creados, '.count($report['existing']).' existentes. '.($report['errors']?'No creados: '.implode(', ',$report['errors']):'');break;
            case 'template':
                if(agency_internal_key((string)$_POST['template'])!==$internalMode)throw new InvalidArgumentException('Plantilla fuera del espacio activo');
                $id = agent_from_template($db, $tenant, $uid, (string)$_POST['template'], (int)$_POST['model_id'], ['agent_key' => trim((string)($_POST['agent_key'] ?? '')) ?: null, 'language' => (string)($_POST['language'] ?? '')]);
                header('Location: ai-agents.php?agent='.$id.($internalMode?'&internal=1':'')); exit;
            case 'create':
                $id = agent_create($db, $tenant, $uid, $_POST + ['office_worker_id' => $_POST['office_worker_id'] ?? null], $formConfig($_POST));
                header('Location: ai-agents.php?agent='.$id.($internalMode?'&internal=1':'')); exit;
            case 'update':
                $r = agent_update($db, $tenant, $uid, (int)$_POST['id'], $_POST, $formConfig($_POST), (string)($_POST['note'] ?? ''));
                $flash = $r['unchanged'] ? 'Sin cambios en la configuración.' : 'Versión '.$r['version'].' creada y activada.';
                break;
            case 'activate':
                agent_activate_version($db, $tenant, $uid, (int)$_POST['id'], (int)$_POST['version']);
                $flash = 'Versión activada.';
                break;
            case 'bind':
                agent_bind_stage($db, $tenant, $uid, (int)$_POST['id'], ($_POST['stage'] ?? '') === '' ? null : (string)$_POST['stage']);
                $flash = ($_POST['stage'] ?? '') === '' ? 'El agente ya no está vinculado a ninguna etapa.' : 'Agente vinculado: las campañas usarán este agente en la etapa «'.(AGENT_STAGES[$_POST['stage']] ?? '').'».';
                break;
            case 'clone':
                $id=agent_clone_configuration($db,$tenant,$uid,(int)$_POST['id'],(string)($_POST['clone_name']??''),!empty($_POST['clone_worker'])?(int)$_POST['clone_worker']:null);
                header('Location: ai-agents.php?agent='.$id.($internalMode?'&internal=1':''));exit;
            case 'archive':
                agent_archive($db, $tenant, $uid, (int)$_POST['id']);
                header('Location: ai-agents.php'); exit;
            case 'run':
                $brand = (int)($_POST['brand'] ?? 0);
                if($brand&&!in_array($brand,$allowedBrands,true))throw new InvalidArgumentException('Marca no disponible');
                $rid = agent_run_create($db, $tenant, (int)$_POST['id'], $uid, (string)($_POST['task'] ?? ''), $brand ?: null);
                header('Location: ai-agents.php?run='.$rid.($internalMode?'&internal=1':'')); exit;
            case 'approve': case 'reject':
                $rid = (int)$_POST['run'];
                $s = $db->prepare('SELECT pending_action FROM agent_runs WHERE id=? AND tenant_id=?'); $s->execute([$rid, $tenant]);
                $tool = json_decode((string)$s->fetchColumn(), true)['tool'] ?? '';
                if ($action === 'approve' && (agent_tools()[$tool]['risk'] ?? '') === 'cost' && !$isAdmin) throw new InvalidArgumentException('Las acciones con coste las aprueba administración');
                agent_run_decide($db, $tenant, $rid, $uid, $action === 'approve', (string)($_POST['note'] ?? ''));
                header('Location: ai-agents.php?run='.$rid.($internalMode?'&internal=1':'')); exit;
            case 'feedback':
                $rid=(int)$_POST['run'];
                $saved=agent_run_feedback($db,$tenant,$rid,$uid,(string)($_POST['feedback']??''));
                $flash=$saved['duplicate']?'Esta corrección ya forma parte del conocimiento.':'Corrección guardada para este agente y esta marca.';
                break;
            case 'cancel':
                agent_run_cancel($db, $tenant, (int)$_POST['run'], $uid);
                header('Location: ai-agents.php?run='.(int)$_POST['run'].($internalMode?'&internal=1':'')); exit;
            case 'retry':
                agent_run_retry($db, $tenant, (int)$_POST['run'], $uid);
                header('Location: ai-agents.php?run='.(int)$_POST['run'].($internalMode?'&internal=1':'')); exit;
            default: throw new InvalidArgumentException('Acción no válida');
        }
    } catch (InvalidArgumentException | RuntimeException $e) { $error = $e->getMessage(); }
}

$s = $db->prepare("SELECT a.*, v.version, v.model_id, m.label model_label, w.name worker_name FROM agents a LEFT JOIN agent_versions v ON v.id=a.current_version_id LEFT JOIN ai_models m ON m.id=v.model_id LEFT JOIN office_workers w ON w.id=a.office_worker_id AND w.tenant_id=a.tenant_id WHERE a.tenant_id=? ORDER BY a.status='archived', a.name");
$s->execute([$tenant]); $agents = array_values(array_filter($s->fetchAll(),static fn($a)=>agency_internal_key($a['agent_key'])===$internalMode));
$agent = isset($_GET['agent']) ? agent_get($db, $tenant, (int)$_GET['agent']) : null;
if($agent&&agency_internal_key($agent['agent_key'])!==$internalMode)$agent=null;
$run = null; $steps = [];
if (isset($_GET['run']) && $canAccessRun((int)$_GET['run'])) {
    $s = $db->prepare('SELECT r.*, a.name agent_name FROM agent_runs r JOIN agents a ON a.id=r.agent_id AND a.tenant_id=r.tenant_id WHERE r.id=? AND r.tenant_id=?'); $s->execute([(int)$_GET['run'], $tenant]);
    $run = $s->fetch() ?: null;
    if ($run) $steps = agent_run_steps($db, $tenant, (int)$run['id']);
}
$statusLabel = ['queued' => 'En cola', 'running' => 'Trabajando', 'waiting_approval' => 'Espera tu aprobación', 'waiting_children' => 'Coordinando equipo', 'done' => 'Terminado', 'needs_review' => 'Revisar', 'failed' => 'Error', 'blocked' => 'Bloqueado por coste', 'cancelled' => 'Cancelado'];
$riskLabel = ['read' => 'solo lectura', 'write' => 'crea datos', 'cost' => 'puede tener coste'];
$v = $agent['version'] ?? null;
$editing = isset($_GET['edit']) && $isAdmin;
?><!doctype html><html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Agentes IA · Eveliax Studio</title>
<?php if ($run && in_array($run['status'], ['queued', 'running', 'waiting_children'], true)): ?><meta http-equiv="refresh" content="5"><?php endif ?>
<link rel="stylesheet" href="style.css"><link rel="stylesheet" href="studio.css"><link rel="stylesheet" href="workspace.css"><link rel="stylesheet" href="ai-config.css?v=3"><script src="studio.js?v=25" defer></script></head>
<body><main class="campaign-workspace ai-config"><?=auth_banner($db)?>
<header class="workspace-heading"><div><small>INTELIGENCIA</small><h1><?=$internalMode?'Dirección interna':'Equipo creativo especializado'?></h1>
<p>Cada agente tiene instrucciones, un modelo propio asignado, herramientas reales autorizadas, conocimiento y memoria, límites de autonomía y criterios de calidad. Las acciones que crean datos o pueden tener coste piden tu aprobación.</p></div>
<div class="ai-actions"><a class="button secondary" href="ai-agents.php">Todos los agentes</a><a class="button secondary" href="knowledge.php">Conocimiento</a><?php if($isAdmin):?><a class="button secondary" href="custom-models.php">Modelos</a><?php endif;?></div></header>
<?php if ($flash): ?><p class="notice" role="status"><?=h($flash)?></p><?php endif ?>
<?php if ($error): ?><p class="notice error" role="alert"><?=h($error)?></p><?php endif ?>

<?php if ($run): ?>
<section class="card"><h2>Ejecución #<?= (int)$run['id'] ?> · <?=h($run['agent_name'])?> · <span class="pill status-<?=h($run['status'])?>"><?=h($statusLabel[$run['status']] ?? $run['status'])?></span></h2>
<p class="muted"><?=h(mb_strimwidth($run['task'], 0, 400, '…'))?></p>
<p class="ai-meter"><span>Iteraciones <strong><?= (int)$run['iterations'] ?></strong></span><span>Herramientas <strong><?= (int)$run['tool_calls'] ?></strong></span><span>Llamadas al modelo <strong><?= (int)$run['llm_calls'] ?></strong></span><?php if ($run['tainted']): ?><span class="pill warn">Ha leído contenido externo o sospechoso: las acciones con efectos requieren aprobación</span><?php endif ?></p>
<?php if ($run['error']): ?><p class="notice error"><?=h($run['error'])?></p><?php endif ?>
<?php if ($run['status'] === 'waiting_approval'): $p = json_decode((string)$run['pending_action'], true); ?>
<div class="ai-approval"><h3>El agente quiere usar «<?=h(agent_tools()[$p['tool']]['label'] ?? $p['tool'])?>» (<?=h($riskLabel[agent_tools()[$p['tool']]['risk'] ?? 'write'])?>)</h3><p><?=h((string)($p['reason'] ?? ''))?></p><pre><?=h(json_encode($p['input'], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE))?></pre>
<form method="post" class="ai-inline"><input type="hidden" name="csrf" value="<?=h($csrf)?>"><input type="hidden" name="run" value="<?= (int)$run['id'] ?>"><label>Nota (opcional)<input name="note" maxlength="300"></label><button name="action" value="approve">Aprobar</button><button name="action" value="reject" class="secondary">Rechazar</button></form></div><?php endif ?>
<?php
$children=$db->prepare('SELECT r.id,r.status,r.task,a.name FROM agent_runs r JOIN agents a ON a.id=r.agent_id AND a.tenant_id=r.tenant_id WHERE r.tenant_id=? AND r.parent_run_id=? AND r.brand_id <=> ? ORDER BY r.id');
$children->execute([$tenant,$run['id'],$run['brand_id']]);$childRows=$children->fetchAll();
if($childRows):?><section><h3>Equipo coordinado</h3><ul><?php foreach($childRows as $child):?><li><a href="ai-agents.php?run=<?=(int)$child['id']?><?=$internalMode?'&amp;internal=1':''?>"><?=h($child['name'])?> · <?=h($statusLabel[$child['status']]??$child['status'])?></a><p><?=h(mb_strimwidth($child['task'],0,180,'…'))?></p></li><?php endforeach;?></ul></section><?php endif;?>
<?php if ($run['output']): ?><h3>Entrega</h3><pre class="ai-output"><?=h(json_encode(json_decode($run['output'], true), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE))?></pre><?php endif ?>
<?php if ($run['quality']): $q = json_decode($run['quality'], true); ?><p><?= $q['passed'] ? '✓ Control de calidad superado' : '✗ Control de calidad: '.h(implode('; ', $q['failures'])) ?></p><?php endif ?>
<details <?= $run['output'] ? '' : 'open' ?>><summary>Pasos (<?= count($steps) ?>)</summary><ol class="ai-steps"><?php foreach ($steps as $st): ?><li class="<?= $st['ok'] ? '' : 'down' ?>"><strong><?=h($st['kind'])?></strong><?= $st['tool'] ? ' · '.h($st['tool']) : '' ?><?= $st['ms'] !== null ? ' · '.(int)$st['ms'].' ms' : '' ?>
<?php if ($st['input']): ?><pre><?=h(mb_strimwidth(json_encode($st['input'], JSON_UNESCAPED_UNICODE), 0, 600, '…'))?></pre><?php endif ?><?php if ($st['output']): ?><pre><?=h(mb_strimwidth(json_encode($st['output'], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT), 0, 1500, '…'))?></pre><?php endif ?></li><?php endforeach ?></ol></details>
<div class="ai-row-actions"><?php if (in_array($run['status'], ['queued', 'waiting_approval', 'waiting_children', 'running', 'blocked'], true)): ?><form method="post"><input type="hidden" name="csrf" value="<?=h($csrf)?>"><input type="hidden" name="run" value="<?= (int)$run['id'] ?>"><button name="action" value="cancel" class="secondary">Cancelar</button></form><?php endif ?>
<?php if (in_array($run['status'], ['blocked', 'needs_review', 'failed'], true) && !$run['parent_run_id']): ?><form method="post"><input type="hidden" name="csrf" value="<?=h($csrf)?>"><input type="hidden" name="run" value="<?= (int)$run['id'] ?>"><button name="action" value="retry" class="secondary">Reanudar</button></form><?php endif ?>
<a class="button secondary" href="ai-agents.php?agent=<?= (int)$run['agent_id'] ?><?=$internalMode?'&amp;internal=1':''?>">Ver agente</a></div>
<?php if($run['brand_id']&&in_array($run['status'],['done','needs_review','failed'],true)):?>
<details><summary>Enseñar al agente con una corrección</summary><p>Esta preferencia se guardará únicamente para este especialista y esta marca. No modifica los pesos del modelo.</p><form method="post" class="ai-form"><input type="hidden" name="csrf" value="<?=h($csrf)?>"><input type="hidden" name="run" value="<?=(int)$run['id']?>"><label class="wide">Qué debe mantener o cambiar en próximos encargos<textarea name="feedback" rows="3" minlength="5" maxlength="1000" required placeholder="Usa siempre la versión catalana del eslogan…"></textarea></label><button name="action" value="feedback">Guardar aprendizaje</button></form></details>
<?php endif?></section>

<?php elseif ($agent && $v && !$editing): ?>
<section class="card"><h2><?=h($agent['name'])?> <small><code><?=h($agent['agent_key'])?></code> · v<?= (int)$v['version'] ?></small></h2><p><?=h($agent['specialty'])?><?= $agent['description'] ? ' · '.h($agent['description']) : '' ?></p>
<dl class="ai-facts"><div><dt>Modelo</dt><dd><?php foreach ($models as $m) if ((int)$m['id'] === (int)$v['model_id']) echo h($m['label'] ?: $m['model']); ?><?php if ($v['fallback_model_ids']): ?> <small>(+<?= count($v['fallback_model_ids']) ?> alternativa)</small><?php endif ?></dd></div>
<div><dt>Herramientas</dt><dd><?=h(implode(', ', array_map(fn($t) => agent_tools()[$t]['label'] ?? $t, $v['tools'])) ?: 'ninguna')?></dd></div>
<div><dt>Requieren aprobación</dt><dd><?=h(implode(', ', $v['permissions']['approval_tools']) ?: 'ninguna (salvo tras contenido externo)')?></dd></div>
<div><dt>Conocimiento</dt><dd><?= $v['knowledge']['enabled'] ? h(($v['knowledge']['kinds'] ? implode(', ', array_map(fn($k) => KNOWLEDGE_KINDS[$k], $v['knowledge']['kinds'])) : 'todo').($v['knowledge']['use_memory'] ? ' + memoria propia' : '')) : 'sin conocimiento' ?></dd></div>
<div><dt>Límites</dt><dd><?= (int)$v['permissions']['max_iterations'] ?> iteraciones · <?= (int)$v['permissions']['max_tool_calls'] ?> herramientas · <?= (int)$v['permissions']['max_seconds'] ?> s</dd></div>
<div><dt>Entrega</dt><dd><?=h(implode(', ', array_column($v['quality']['output_fields'], 'name')))?><?= $v['quality']['language'] ? ' · '.h($v['quality']['language']) : '' ?><?= $v['quality']['require_citations'] ? ' · con citas' : '' ?><?= !empty($v['quality']['self_review']) ? ' · con autocrítica' : '' ?></dd></div></dl>
<?php if ($isAdmin): ?><form method="post" class="ai-inline"><input type="hidden" name="csrf" value="<?=h($csrf)?>"><input type="hidden" name="action" value="bind"><input type="hidden" name="id" value="<?= (int)$agent['id'] ?>">
<label>Trabaja en las campañas como<select name="stage"><option value="">No participa en campañas</option><?php foreach (AGENT_STAGES as $sk => $sl): ?><option value="<?=$sk?>" <?= ($agent['stage'] ?? '') === $sk ? 'selected' : '' ?>><?=h($sl)?></option><?php endforeach ?></select></label><button class="secondary">Guardar</button></form><?php elseif ($agent['stage']): ?><p>Trabaja en las campañas: <?=h(AGENT_STAGES[$agent['stage']] ?? $agent['stage'])?></p><?php endif ?>
<details><summary>Instrucciones</summary><pre class="ai-output"><?=h($v['instructions'])?></pre></details>
<form method="post" class="ai-form"><input type="hidden" name="csrf" value="<?=h($csrf)?>"><input type="hidden" name="action" value="run"><input type="hidden" name="id" value="<?= (int)$agent['id'] ?>">
<label class="wide">Encargo de prueba<textarea name="task" rows="3" required maxlength="6000" placeholder="Escribe un post para anunciar el menú de otoño"></textarea></label>
<label>Marca<select name="brand"><option value="0">Sin marca</option><?php foreach ($brands as $b): ?><option value="<?= (int)$b['id'] ?>"><?=h($b['name'])?></option><?php endforeach ?></select></label>
<div class="ai-row-actions"><button <?= $agent['status'] === 'active' ? '' : 'disabled' ?>>Encargar</button><?php if ($isAdmin): ?><a class="button secondary" href="ai-agents.php?agent=<?= (int)$agent['id'] ?>&amp;edit=1">Editar configuración</a><?php endif ?></div></form></section>
<?php if($isAdmin&&$agent['status']==='active'):?><section class="card"><details><summary>Clonar especialista</summary><p>Crea otro agente con las mismas capacidades y límites. No copia memoria privada, historial ni asignación automática de campañas.</p><form method="post"><input type="hidden" name="csrf" value="<?=h($csrf)?>"><input type="hidden" name="action" value="clone"><input type="hidden" name="id" value="<?=(int)$agent['id']?>"><label>Nombre del nuevo especialista<input name="clone_name" maxlength="120" required value="<?=h(mb_substr($agent['name'],0,110).' (copia)')?>"></label><label>Puesto de oficina (opcional)<select name="clone_worker"><option value="">Sin asignar</option><?php foreach($workers as $w):?><option value="<?=(int)$w['id']?>"><?=h($w['name'])?></option><?php endforeach;?></select></label><button>Crear especialista independiente</button></form></details></section><?php endif;?>
<?php $score = agent_scorecard($db, $tenant, (int)$agent['id']); $trendLabel = ['better' => 'Mejora', 'worse' => 'Empeora', 'similar' => 'Similar', 'baseline' => 'Referencia', 'insufficient' => 'Datos insuficientes']; ?>
<section class="card"><h2>Evolución de la calidad</h2>
<?php if (!$score): ?><p class="muted">Aún no hay ejecuciones. La evolución se mide con encargos reales: entregas a tiempo, entregas que superan los controles al primer intento, autocrítica, aprobaciones y correcciones humanas.</p>
<?php else: ?><div class="table-scroll"><table class="ai-versions ai-scorecard"><thead><tr><th>Versión</th><th title="60 % entregadas + 40 % superan los controles al primer intento">Puntuación</th><th>Tendencia</th><th>Entregadas</th><th>1.er intento</th><th>Autocrítica pide cambios</th><th>Correcciones humanas</th><th>Aprob. / rechazos</th><th>Iteraciones</th></tr></thead><tbody>
<?php $fmt = fn($x) => $x === null ? '—' : rtrim(rtrim(number_format((float)$x, 1, ',', ''), '0'), ',').' %';
foreach ($score as $sc): ?><tr><td>v<?= (int)$sc['version'] ?> <small class="muted"><?= (int)$sc['finished'] ?>/<?= (int)$sc['runs'] ?></small></td>
<td><?= $sc['score'] === null ? '—' : '<strong>'.h(number_format((float)$sc['score'], 1, ',', '')).'</strong>' ?></td>
<td><span class="pill trend-<?=h($sc['trend'])?>"><?=h($trendLabel[$sc['trend']])?><?= $sc['delta'] !== null ? ' '.($sc['delta'] > 0 ? '+' : '').h(number_format((float)$sc['delta'], 1, ',', '')).' vs v'.(int)$sc['compared_to'] : '' ?></span></td>
<td><?= $fmt($sc['success_rate']) ?></td><td><?= $fmt($sc['first_pass_rate']) ?></td><td><?= $fmt($sc['revision_rate']) ?></td><td><?= $fmt($sc['correction_rate']) ?></td>
<td><?= (int)$sc['approved'] ?> / <?= (int)$sc['rejected'] ?></td><td><?= $sc['avg_iterations'] ?? '—' ?></td></tr><?php endforeach ?></tbody></table></div>
<p class="muted"><small>Se necesitan <?= AGENT_SCORECARD_MIN_RUNS ?> encargos terminados por versión para puntuar y una diferencia de <?= (int)AGENT_SCORECARD_DELTA ?> puntos para hablar de mejora o empeoramiento. Es un indicador interno basado en controles automáticos y decisiones humanas, no una evaluación externa.</small></p><?php endif ?></section>
<section class="card"><h2>Rendimiento por versión</h2><div class="table-scroll"><table class="ai-versions"><thead><tr><th>Versión</th><th>Ejecuciones</th><th>Terminadas</th><th>A revisar</th><th>Errores</th><th>Media</th><th>Tokens</th><th></th></tr></thead><tbody>
<?php foreach (agent_metrics($db, $tenant, (int)$agent['id']) as $mm): ?><tr><td>v<?= (int)$mm['version'] ?></td><td><?= (int)$mm['runs'] ?></td><td><?= (int)$mm['done'] ?></td><td><?= (int)$mm['review'] ?></td><td><?= (int)$mm['failed'] ?></td>
<td><?= $mm['avg_seconds'] !== null ? round((float)$mm['avg_seconds']).' s · '.round((float)$mm['avg_iterations'], 1).' it.' : '—' ?></td><td><?= (int)$mm['tin'] + (int)$mm['tout'] ?></td>
<td><?php if ($isAdmin && (int)$mm['version'] !== (int)$v['version']): $vq=$db->prepare('SELECT id FROM agent_versions WHERE tenant_id=? AND agent_id=? AND version=?');$vq->execute([$tenant,(int)$agent['id'],(int)$mm['version']]);$vid=(int)$vq->fetchColumn(); ?><form method="post"><input type="hidden" name="csrf" value="<?=h($csrf)?>"><input type="hidden" name="id" value="<?= (int)$agent['id'] ?>"><input type="hidden" name="version" value="<?= $vid ?>"><button name="action" value="activate" class="link">Activar</button></form><?php endif ?></td></tr><?php endforeach ?></tbody></table></div></section>
<section class="card"><h2>Últimas ejecuciones</h2><ul class="ai-runs"><?php $s = $db->prepare('SELECT id,task,status,created_at FROM agent_runs WHERE tenant_id=? AND agent_id=? AND (brand_id IN ('.implode(',',array_merge([0],$allowedBrands)).') OR (brand_id IS NULL AND (requested_by='.(int)$uid.' OR '.(int)$isAdmin.'=1))) ORDER BY id DESC LIMIT 15'); $s->execute([$tenant, $agent['id']]);
foreach ($s->fetchAll() as $r): ?><li><a href="ai-agents.php?run=<?= (int)$r['id'] ?>">#<?= (int)$r['id'] ?> · <?=h(mb_strimwidth($r['task'], 0, 80, '…'))?></a> <span class="pill status-<?=h($r['status'])?>"><?=h($statusLabel[$r['status']] ?? $r['status'])?></span></li><?php endforeach ?></ul></section>

<?php else: ?>
<?php if (!$editing): ?>
<section class="card"><h2>Agentes</h2><?php if (!$agents): ?><p class="muted">Todavía no hay agentes. Empieza con una plantilla.</p><?php endif ?>
<div class="ai-list"><?php foreach ($agents as $a): ?><article class="ai-item status-<?= $a['status'] === 'active' ? 'active' : 'retired' ?>"><header><div><a href="ai-agents.php?agent=<?= (int)$a['id'] ?><?=$internalMode?'&amp;internal=1':''?>"><strong><?=h($a['name'])?></strong></a> <code><?=h($a['agent_key'])?></code><br><small><?=h($a['specialty'])?> · v<?= (int)$a['version'] ?> · <?=h((string)$a['model_label'])?><?= $a['worker_name'] ? ' · en la oficina: '.h($a['worker_name']) : '' ?></small></div><span class="pill"><?= $a['status'] === 'active' ? 'Activo' : 'Archivado' ?></span></header></article><?php endforeach ?></div></section>
<?php if ($isAdmin): ?><section class="card"><h2>Configurar equipo especializado</h2><?php if(empty($ctx['acting'])):?><p><a href="ai-agents.php">Equipo creativo</a> · <a href="ai-agents.php?internal=1">Dirección interna</a></p><?php endif;?><?php if($models):?><form method="post" class="ai-form"><input type="hidden" name="csrf" value="<?=h($csrf)?>"><input type="hidden" name="action" value="provision"><label>Modelo del equipo<select name="model_id"><?php foreach($models as $m):if($internalMode&&$m['provider']!=='ollama')continue;?><option value="<?=(int)$m['id']?>"><?=h($m['label']?:$m['model'])?></option><?php endforeach;?></select></label><button>Crear especialistas que faltan</button></form><p>No sustituye agentes existentes ni inicia generaciones.</p><?php endif;?></section><section class="card"><h2>Crear desde una plantilla</h2>
<?php if (!$models): ?><p class="notice error">No hay modelos habilitados para esta empresa.</p><?php else: ?>
<form method="post" class="ai-form"><input type="hidden" name="csrf" value="<?=h($csrf)?>"><input type="hidden" name="action" value="template">
<label>Especialista<select name="template"><?php foreach (agent_templates() as $k => $t): if(agency_internal_key($k)!==$internalMode)continue; ?><option value="<?=h($k)?>"><?=h($t['name'].' · '.$t['specialty'])?></option><?php endforeach ?></select></label>
<label>Modelo<select name="model_id"><?php foreach ($models as $m): ?><option value="<?= (int)$m['id'] ?>"><?=h(($m['label'] ?: $m['model']).($m['custom_version_id'] ? ' (personalizado)' : ''))?></option><?php endforeach ?></select></label>
<label>Identificador (opcional)<input name="agent_key" pattern="[a-z0-9][a-z0-9_\-]{1,58}[a-z0-9]"></label>
<label>Idioma de entrega<select name="language"><option value="">El del encargo</option><option value="ca">Català</option><option value="es">Castellano</option><option value="en">English</option></select></label>
<div class="wide ai-row-actions"><button>Crear agente</button><a class="button secondary" href="ai-agents.php?edit=1">Crear desde cero</a></div></form><?php endif ?></section><?php endif ?>
<?php endif ?>
<?php if ($editing): $e = $agent; $c = $v ?? ['instructions' => '', 'model_id' => $models[0]['id'] ?? 0, 'fallback_model_ids' => [], 'tools' => ['knowledge_search'], 'knowledge' => ['enabled' => true, 'kinds' => [], 'use_memory' => true, 'top_k' => 5, 'exclude_suspicious' => false],
    'permissions' => ['max_iterations' => 6, 'max_tool_calls' => 6, 'max_seconds' => 600, 'approval_tools' => [], 'can_write_memory' => false], 'quality' => ['output_fields' => [['name' => 'answer', 'type' => 'string', 'required' => true]], 'language' => '', 'max_words' => 0, 'must_include' => [], 'must_avoid' => [], 'require_citations' => false]]; ?>
<section class="card"><h2><?= $e ? 'Editar '.h($e['name']).' (se creará una versión nueva)' : 'Nuevo agente' ?></h2>
<form method="post" class="ai-form"><input type="hidden" name="csrf" value="<?=h($csrf)?>"><input type="hidden" name="action" value="<?= $e ? 'update' : 'create' ?>"><input type="hidden" name="id" value="<?= (int)($e['id'] ?? 0) ?>">
<label>Nombre<input name="name" required maxlength="120" value="<?=h((string)($e['name'] ?? ''))?>"></label>
<label>Identificador<input name="agent_key" required pattern="[a-z0-9][a-z0-9_\-]{1,58}[a-z0-9]" value="<?=h((string)($e['agent_key'] ?? ''))?>" <?= $e ? 'readonly' : '' ?>></label>
<label>Especialidad<input name="specialty" required maxlength="160" value="<?=h((string)($e['specialty'] ?? ''))?>"></label>
<label>Miembro de la oficina (avatar)<select name="office_worker_id" <?= $e ? 'disabled' : '' ?>><option value="">Ninguno</option><?php foreach ($workers as $w): ?><option value="<?= (int)$w['id'] ?>" <?= (int)($e['office_worker_id'] ?? 0) === (int)$w['id'] ? 'selected' : '' ?>><?=h($w['name'].' · '.$w['role'])?></option><?php endforeach ?></select></label>
<label class="wide">Descripción<input name="description" maxlength="600" value="<?=h((string)($e['description'] ?? ''))?>"></label>
<label class="wide">Instrucciones<textarea name="instructions" rows="8" required minlength="20" maxlength="8000"><?=h($c['instructions'])?></textarea></label>
<label>Modelo asignado<select name="model_id"><?php foreach ($models as $m): ?><option value="<?= (int)$m['id'] ?>" <?= (int)$c['model_id'] === (int)$m['id'] ? 'selected' : '' ?>><?=h($m['label'] ?: $m['model'])?></option><?php endforeach ?></select></label>
<fieldset><legend>Alternativas permitidas (máx. 3)</legend><?php foreach ($models as $m): ?><label class="check"><input type="checkbox" name="fallbacks[]" value="<?= (int)$m['id'] ?>" <?= in_array((int)$m['id'], array_map('intval', $c['fallback_model_ids']), true) ? 'checked' : '' ?>> <?=h($m['label'] ?: $m['model'])?></label><?php endforeach ?></fieldset>
<fieldset class="wide"><legend>Herramientas y aprobación</legend><?php foreach (agent_tools() as $tn => $td): ?><div class="ai-tool"><label class="check"><input type="checkbox" name="tools[]" value="<?=h($tn)?>" <?= in_array($tn, $c['tools'], true) ? 'checked' : '' ?>> <?=h($td['label'])?> <small>(<?=h($riskLabel[$td['risk']])?>)</small></label>
<?php if ($td['risk'] !== 'read'): ?><label class="check"><input type="checkbox" name="approval[]" value="<?=h($tn)?>" <?= in_array($tn, $c['permissions']['approval_tools'], true) || $td['risk'] === 'cost' ? 'checked' : '' ?> <?= $td['risk'] === 'cost' ? 'disabled' : '' ?>> requiere aprobación<?= $td['risk'] === 'cost' ? ' (siempre)' : '' ?></label><?php endif ?></div><?php endforeach ?></fieldset>
<fieldset class="wide"><legend>Conocimiento y memoria</legend><label class="check"><input type="checkbox" name="k_enabled" value="1" <?= $c['knowledge']['enabled'] ? 'checked' : '' ?>> Usar el conocimiento de la empresa</label>
<?php foreach (KNOWLEDGE_KINDS as $kk => $kl): ?><label class="check"><input type="checkbox" name="k_kinds[]" value="<?=$kk?>" <?= in_array($kk, $c['knowledge']['kinds'], true) ? 'checked' : '' ?>> <?=h($kl)?></label><?php endforeach ?>
<label class="check"><input type="checkbox" name="k_memory" value="1" <?= $c['knowledge']['use_memory'] ? 'checked' : '' ?>> Memoria propia del agente</label><label class="check"><input type="checkbox" name="can_write_memory" value="1" <?= $c['permissions']['can_write_memory'] ? 'checked' : '' ?>> Puede guardar en su memoria</label>
<label class="check"><input type="checkbox" name="k_exclude" value="1" <?= $c['knowledge']['exclude_suspicious'] ? 'checked' : '' ?>> Excluir fragmentos sospechosos</label><label>Fragmentos por búsqueda<input name="k_top" type="number" min="1" max="8" value="<?= (int)$c['knowledge']['top_k'] ?>"></label></fieldset>
<label class="wide">Puede delegar en (identificadores separados por comas; vacío = cualquier agente activo)<input name="delegate_to" value="<?=h(implode(', ', $c['permissions']['delegate_to'] ?? []))?>"></label>
<fieldset class="wide ai-params"><legend>Límites de autonomía</legend><label>Iteraciones<input name="max_iterations" type="number" min="1" max="12" value="<?= (int)$c['permissions']['max_iterations'] ?>"></label><label>Herramientas<input name="max_tool_calls" type="number" min="0" max="20" value="<?= (int)$c['permissions']['max_tool_calls'] ?>"></label><label>Segundos<input name="max_seconds" type="number" min="30" max="1800" value="<?= (int)$c['permissions']['max_seconds'] ?>"></label></fieldset>
<label class="wide">Formato de entrega (un campo por línea: nombre:tipo string|list|number:obligatorio|opcional)<textarea name="fields" rows="4" required><?=h(implode("\n", array_map(fn($f) => $f['name'].':'.$f['type'].':'.($f['required'] ? 'obligatorio' : 'opcional'), $c['quality']['output_fields'])))?></textarea></label>
<label>Idioma<select name="language"><option value="">El del encargo</option><?php foreach (['ca' => 'Català', 'es' => 'Castellano', 'en' => 'English'] as $lk => $ll): ?><option value="<?=$lk?>" <?= $c['quality']['language'] === $lk ? 'selected' : '' ?>><?=$ll?></option><?php endforeach ?></select></label>
<label>Máx. palabras<input name="max_words" type="number" min="0" max="5000" value="<?= (int)$c['quality']['max_words'] ?>"></label>
<label>Debe incluir (comas)<input name="must_include" value="<?=h(implode(', ', $c['quality']['must_include']))?>"></label><label>Debe evitar (comas)<input name="must_avoid" value="<?=h(implode(', ', $c['quality']['must_avoid']))?>"></label>
<label class="check"><input type="checkbox" name="require_citations" value="1" <?= $c['quality']['require_citations'] ? 'checked' : '' ?>> Exigir citas [S#] del conocimiento</label>
<label class="check"><input type="checkbox" name="self_review" value="1" <?= !empty($c['quality']['self_review']) ? 'checked' : '' ?>> Autocrítica antes de entregar <small>(una llamada extra al modelo; como máximo una revisión por encargo)</small></label>
<?php if ($e): ?><label class="wide">Nota de la versión<input name="note" maxlength="300"></label><?php endif ?>
<div class="wide ai-row-actions"><button>Guardar</button><a class="button secondary" href="ai-agents.php<?= $e ? '?agent='.(int)$e['id'] : '' ?>">Cancelar</a></div></form>
<?php if ($e): ?><form method="post" class="ai-inline"><input type="hidden" name="csrf" value="<?=h($csrf)?>"><input type="hidden" name="id" value="<?= (int)$e['id'] ?>"><button name="action" value="archive" class="secondary">Archivar agente</button></form><?php endif ?></section>
<?php endif ?>
<?php endif ?>
</main></body></html>
