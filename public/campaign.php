<?php
declare(strict_types=1);
// Campaign workspace: who is working on what, deliverables, approvals,
// change requests to a specific professional, version history and events.
require __DIR__.'/../src/core.php';
require __DIR__.'/../src/Worker.php';
require_once __DIR__.'/../src/Campaigns.php';
require_once __DIR__.'/../src/NetworkProfiles.php';
require_once __DIR__.'/../src/AgencyCampaign.php';
session_boot();
header("Content-Security-Policy: default-src 'self'; style-src 'self'; form-action 'self'; frame-ancestors 'none'");
$db = db();
$ctx = auth_context($db);
if (!$ctx) { header('Location: index.php'); exit; }
$tenant = (int)$ctx['tenant'];
$csrf = $_SESSION['csrf'] ??= bin2hex(random_bytes(32));
$jobId = (int)($_GET['id'] ?? 0);
$s = $db->prepare('SELECT j.*,b.name brand FROM jobs j JOIN brands b ON b.id=j.brand_id AND b.tenant_id=j.tenant_id WHERE j.id=? AND j.tenant_id=?');
$s->execute([$jobId, $tenant]);
$job = $s->fetch();
if (!$job||!brand_access_allows((int)$job['brand_id'])) { http_response_code(404); exit('Campaña no encontrada'); }
header('Cache-Control: private, no-store');
$o = orchestrator($db);
$s = $db->prepare('SELECT id FROM orch_runs WHERE job_id=? AND tenant_id=?');
$s->execute([$jobId, $tenant]);
$runId = (int)$s->fetchColumn();
if (!$runId && $job['status'] === 'queued') { $runId = orch_adopt_job($db, $o, $job); }
$flash = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $ctx = auth_require_role($db, 'editor');
    $uid = (int)$ctx['user']['id'];
    if(!brand_access_allows((int)$job['brand_id'],'editor')){http_response_code(403);exit('Permiso insuficiente');}
    try {
        if (!hash_equals($csrf, (string)($_POST['csrf'] ?? ''))) throw new OrchestratorError('Sesión caducada; recarga la página');
        if (!$runId) throw new OrchestratorError('Esta campaña no tiene equipo asignado');
        $task = (int)($_POST['task'] ?? 0);
        $feedback = trim((string)($_POST['feedback'] ?? ''));
        if (mb_strlen($feedback) > 4000) throw new OrchestratorError('La indicación supera 4.000 caracteres');
        if ($task) { $selected = $o->task($task); if ((int)$selected['tenant_id'] !== $tenant || (int)$selected['run_id'] !== $runId) throw new OrchestratorError('Tarea no válida'); }
        switch ($_POST['action'] ?? '') {
            case 'prepare_video':
                $publication=agency_prepare_campaign_video($db,$tenant,(int)$job['brand_id'],$jobId,(int)($_POST['piece']??-1),$uid);
                header('Location: publish-review.php?id='.$publication);exit;
            case 'reel_handoff':
                require_once __DIR__.'/../src/ReelHandoff.php';
                $publication = reel_handoff($db,$tenant,$jobId);
                header('Location: journey.php?id='.$publication); exit;
            case 'approve': $o->approve($tenant, $task, $uid); $flash = 'Entregable aprobado.'; break;
            case 'changes':
                if ($feedback === '') throw new OrchestratorError('Indica qué quieres cambiar');
                $o->regenerate($tenant, $task, $feedback, $uid);
                if (!empty($_POST['remember'])) {
                    $t = $o->task($task);
                    $db->prepare('INSERT INTO agent_memory(tenant_id,brand_id,agent,note) VALUES(?,?,?,?)')->execute([$tenant, $job['brand_id'], $t['capability'], mb_substr($feedback, 0, 2000)]);
                }
                $flash = 'Petición enviada al profesional. Solo se rehace su entregable y lo que depende de él.'; break;
            case 'restore': $o->restoreVersion($tenant, $task, (int)($_POST['version'] ?? 0), $uid); $flash = 'Versión restaurada.'; break;
            case 'scene_clips':
                // Clip per scene for the autonomous assembly; then the producer assembles again.
                $t = $o->task($task);
                if ((int)$t['tenant_id'] !== $tenant || (int)$t['run_id'] !== $runId || $t['capability'] !== 'media') throw new OrchestratorError('Tarea no válida');
                foreach ((array)($_POST['clip'] ?? []) as $scene => $res) {
                    try { production_assign_scene($db, $tenant, $runId, (int)$scene, $res === '' ? null : (int)$res, $uid); }
                    catch (InvalidArgumentException $e) { throw new OrchestratorError($e->getMessage()); }
                }
                if (in_array($t['status'], ['done', 'waiting_approval', 'failed'], true)) $o->regenerate($tenant, $task, 'Clips por escena actualizados: vuelve a montar', $uid);
                $flash = 'Clips asignados. El productor vuelve a montar el vídeo.'; break;
            case 'resume': $o->resume($tenant, $runId); $flash = 'Campaña reanudada.'; break;
            case 'cancel': $o->cancel($tenant, $runId, $uid); $flash = 'Campaña cancelada.'; break;
            default: throw new OrchestratorError('Acción no válida');
        }
        audit($db, $uid, $tenant, 'campaign.'.substr((string)$_POST['action'], 0, 20), 'job:'.$jobId, ['task' => $task]);
        header('Location: campaign.php?id='.$jobId.'&ok='.rawurlencode($flash));
        exit;
    } catch (InvalidArgumentException $e) { $flash = $e->getMessage(); }
}
if (isset($_GET['ok'])) $flash = mb_substr((string)$_GET['ok'], 0, 200);
$run = $runId ? $o->run($tenant, $runId) : null;
$tasks = $run ? $o->tasks($tenant, $runId) : [];
$events = $run ? $o->events($tenant, $runId, 40) : [];
$byId = array_column($tasks, null, 'id');
$canEdit = ((ROLES[$ctx['user']['role']] ?? 0) >= ROLES['editor'] || $ctx['user']['platform_admin']) && brand_access_allows((int)$job['brand_id'],'editor');
$delivery=agency_campaign_delivery($db,$tenant,(int)$job['brand_id'],$jobId,json_decode((string)$job['results'],true)?:[]);
$next = null;
foreach ($tasks as $t) if ($t['status'] === 'waiting_approval') { $next = 'Revisa y aprueba: '.orch_task_label($t['capability']); break; }
if (!$next) foreach ($tasks as $t) if ($t['status'] === 'blocked') { $next = $t['block_reason'] === 'authorization' ? 'Autoriza el coste pendiente en Consumo' : 'Revisa el presupuesto de la campaña'; break; }
if (!$next && $run && $run['status'] === 'failed') $next = 'Revisa la incidencia y reanuda la campaña';
if (!$next && $run && $run['status'] === 'running') $next = 'El equipo está trabajando. Puedes cerrar esta página.';
$summary = static function (?string $json): string {
    $d = $json ? json_decode($json, true) : null;
    if (!is_array($d)) return '';
    foreach (['summary', 'caption', 'hook', 'headline', 'composition', 'note'] as $k) if (isset($d[$k]) && is_string($d[$k]) && $d[$k] !== '') return mb_strimwidth($d[$k], 0, 220, '…');
    if (isset($d['objectives'])) return mb_strimwidth(is_string($d['objectives']) ? $d['objectives'] : implode(' · ', array_filter((array)$d['objectives'], 'is_string')), 0, 220, '…');
    return '';
};
$keyLabel = ['objectives' => 'Objetivos', 'audience' => 'Público', 'pillars' => 'Pilares', 'calendar' => 'Calendario', 'title' => 'Título', 'type' => 'Formato', 'date' => 'Fecha',
    'platforms' => 'Redes', 'caption' => 'Texto', 'hook' => 'Gancho', 'scenes' => 'Escenas', 'cta' => 'Llamada a la acción', 'headline' => 'Titular', 'hashtags' => 'Hashtags',
    'palette' => 'Paleta', 'typography' => 'Tipografía', 'composition' => 'Composición', 'duration_seconds' => 'Duración (s)', 'narration' => 'Narración', 'visual' => 'Visual',
    'shot' => 'Plano', 'on_screen_text' => 'Texto en pantalla', 'transition' => 'Transición', 'sources' => 'Fuentes', 'note' => 'Nota', 'url' => 'Enlace', 'errors' => 'Observaciones',
    'returns' => 'Devuelto a', 'status' => 'Estado', 'summary' => 'Resumen', 'duration' => 'Duración total (s)', 'verified' => 'Verificada'];
$render = static function (mixed $v, int $depth = 0) use (&$render, $keyLabel): string {
    if ($depth > 5) return '…';
    if (is_bool($v)) return $v ? 'Sí' : 'No';
    if ($v === null || $v === '' || $v === []) return '<em>—</em>';
    if (!is_array($v)) return nl2br(h((string)$v));
    if (array_is_list($v)) {
        if (!array_filter($v, 'is_array')) return h(implode(' · ', array_map('strval', $v)));
        return '<ol>'.implode('', array_map(fn($x) => '<li>'.$render($x, $depth + 1).'</li>', $v)).'</ol>';
    }
    $out = '<dl>';
    foreach ($v as $k => $x) {
        if ($k === 'status' && is_string($x)) $x = ['awaiting_export' => 'Pendiente de exportar el vídeo', 'pending_checks' => 'Comprobaciones pendientes', 'ready_for_review' => 'Listo para revisión',
            'unverified' => 'Sin fuentes verificadas', 'sources_found' => 'Fuentes encontradas (sin verificar)', 'verified' => 'Verificadas', 'exported' => 'Exportado', 'manual' => 'Manual', 'unavailable' => 'Sin datos'][$x] ?? $x;
        $out .= '<dt>'.h($keyLabel[$k] ?? str_replace('_', ' ', ucfirst((string)$k))).'</dt><dd>'.$render($x, $depth + 1).'</dd>';
    }
    return $out.'</dl>';
};
$eventLabel = ['run.created' => 'Campaña creada', 'task.started' => 'Empieza', 'task.done' => 'Entrega', 'task.waiting_approval' => 'Espera aprobación', 'task.approved' => 'Aprobado',
    'task.retry' => 'Reintento programado', 'task.retry_scheduled' => 'Reintento programado', 'task.failed' => 'Incidencia', 'task.blocked' => 'Bloqueada', 'task.lease_expired' => 'Recuperada tras interrupción',
    'task.regenerate' => 'Cambios solicitados', 'task.returned' => 'Devuelta por calidad', 'task.version_restored' => 'Versión restaurada', 'task.unblocked' => 'Desbloqueada',
    'run.done' => 'Campaña completada', 'run.failed' => 'Campaña con incidencia', 'run.cancelled' => 'Campaña cancelada', 'run.resumed' => 'Campaña reanudada', 'run.stalled' => 'Campaña detenida', 'run.running' => 'En curso'];
?><!doctype html><html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Campaña <?= $jobId ?> · Creative Studio</title>
<link rel="icon" href="studio-eveliax.webp" type="image/webp"><link rel="stylesheet" href="style.css"><link rel="stylesheet" href="studio.css?v=5"><link rel="stylesheet" href="workspace.css?v=1"><link rel="stylesheet" href="identity.css?v=10"><link rel="stylesheet" href="campaign.css?v=1"><link rel="stylesheet" href="agency-delivery.css?v=1"><script src="studio.js?v=24" defer></script><link rel="stylesheet" href="social-preview.css?v=20261223r1"><script src="social-preview.js?v=20261223r1" defer></script><script src="social-preview-launch.js?v=1" defer></script><link rel="stylesheet" href="workspace-compact.css?v=1"></head>
<body><main class="campaign-room"><?= auth_banner($db) ?>
<header class="workspace-heading"><div><small><?= h($job['brand']) ?> · CAMPAÑA #<?= $jobId ?></small><h1>Equipo y producción</h1><p><?= h(mb_strimwidth(campaign_human_brief($job['brief']), 0, 240, '…')) ?></p></div>
<span class="state"><?= h(in_array('waiting_approval', array_column($tasks, 'status'), true) ? 'Pendiente de tu aprobación' : orch_status_label($run['status'] ?? $job['status'])) ?></span></header>
<?php if ($flash): ?><p class="notice" role="status"><?= h($flash) ?></p><?php endif; ?>
<?php if ($next): ?><p class="next-step"><strong>Siguiente paso:</strong> <?= h($next) ?></p><?php endif; ?>
<nav class="workspace-links compact"><?php $originQuery=$db->prepare("SELECT 1 FROM content_series_batches sb JOIN content_series cs ON cs.id=sb.series_id WHERE sb.job_id=? AND cs.tenant_id=? LIMIT 1");$originQuery->execute([$jobId,$tenant]);?><a href="index.php?origin=<?=$originQuery->fetchColumn()?'series':'campaign'?>#campaign-<?= $jobId ?>">Volver a los contenidos</a><a href="calendar.php">Calendario de publicación</a><a href="#delivery">Piezas y publicaciones</a><a href="reel.php?id=<?= $jobId ?>">Montaje de campaña</a><a href="subtitles.php?id=<?= $jobId ?>">Subtítulos (SRT)</a><a href="consumo.php">Consumo y autorizaciones</a></nav>
<?php
$previewQ=$db->prepare("SELECT p.id,p.caption,p.platform FROM campaign_piece_publications m JOIN publications p ON p.id=m.publication_id AND p.tenant_id=m.tenant_id WHERE m.job_id=? AND m.tenant_id=? AND p.brand_id=? AND p.status NOT IN ('trashed','purged') ORDER BY m.piece,p.id");$previewQ->execute([$jobId,$tenant,$job['brand_id']]);$previewPosts=$previewQ->fetchAll();
?><script type="application/json" id="social-launch-profiles"><?=json_encode(studio_social_preview_profiles(),JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT)?></script>
<?php if($previewPosts):?><section><h2>Vista en redes de la campaña</h2><?php foreach($previewPosts as $pp):?><p><?=h(mb_strimwidth((string)$pp['caption'],0,100,'…'))?> · <?=h($pp['platform'])?> <button type="button" class="ssp-launch" data-social-publication="<?=(int)$pp['id']?>">Vista en redes</button></p><?php endforeach;?></section><?php endif;?>
<section class="agency-delivery" id="delivery" aria-labelledby="agency-delivery-heading">
<header><div><h2 id="agency-delivery-heading">Entregables de la campaña</h2><p>Un mismo encargo, sus recursos, ediciones y publicaciones. Las piezas ya preparadas se abren sin duplicarlas.</p></div><strong><?=count($delivery)?> piezas</strong></header>
<?php if(!$delivery):?><p>El equipo todavía no ha entregado piezas. Puedes revisar el encargo y el estado de cada profesional más abajo.</p><?php else:?><div class="agency-delivery-grid">
<?php $states=['idea'=>'Idea','design'=>'Diseños para elegir','draft'=>'Borrador','scheduled'=>'Programada','published'=>'Publicada','sending'=>'Enviando','processing'=>'Procesando','uncertain'=>'Revisar envío','blocked'=>'Bloqueada','failed'=>'Incidencia','trashed'=>'En papelera'];foreach($delivery as $n=>$d):?>
<article id="piece-<?=(int)$d['piece']?>" class="agency-piece"><div class="agency-piece-head"><span class="agency-piece-number"><?=$n+1?></span><span class="agency-piece-state"><?=h($states[$d['state']]??$d['state'])?></span></div>
<h3><?=h($d['title'])?></h3><p><?=h($d['type'])?><?= $d['date']?' · '.h($d['date']):''?> · <?=h(implode(' · ',$d['platforms']))?></p>
<?php if($d['resource']):?><?php if($d['video']):?><video controls preload="none" playsinline src="resources.php?file=<?=(int)$d['resource']?>"></video><?php else:?><img loading="lazy" src="resources.php?file=<?=(int)$d['resource']?>" alt="Recurso de esta pieza"><?php endif;?><?php elseif(!$d['publication']):?><p class="agency-piece-placeholder">Aún no hay recurso producido para esta pieza.</p><?php endif;?>
<div class="agency-piece-actions">
<?php if($canEdit&&$d['can_prepare_video']&&($run['status']??'')==='done'):?><form method="post"><input type="hidden" name="csrf" value="<?=h($csrf)?>"><input type="hidden" name="piece" value="<?=(int)$d['piece']?>"><button name="action" value="prepare_video">Preparar vídeo existente</button></form>
<?php elseif($canEdit||$d['publication']):?><a class="button" href="<?=h(!$canEdit&&$d['publication']?'journey.php?id='.(int)$d['publication']['id']:$d['url'])?>"><?=h(!$canEdit?'Ver publicación':$d['label'])?></a><?php endif;?>
<?php if($canEdit&&$d['edit_url']):?><a href="<?=h($d['edit_url'])?>">Editar idea y recursos</a><?php endif;?>
<?php if($canEdit&&$d['publication']&&$d['state']==='draft'&&!empty($d['publication']['has_design'])):?><a href="design.php?id=<?=(int)$d['publication']['id']?>">Editar diseño</a><?php endif;?>
<?php if($d['publication']&&$d['state']!=='trashed'):?><a href="journey.php?id=<?=(int)$d['publication']['id']?>">Ver recorrido</a><?php endif;?>
</div></article><?php endforeach;?></div><?php endif;?></section>
<?php if (!$run): ?><p>Esta campaña se creó como proyecto manual o ya estaba terminada antes del equipo automático. Sus contenidos siguen disponibles en los editores.</p>
<?php else: ?>
<ol class="task-flow">
<?php foreach ($tasks as $t): $deps = array_filter(array_map('intval', explode(',', (string)$t['deps']))); $versions = $o->versions($tenant, (int)$t['id']); ?>
<li class="task-card status-<?= h($t['status']) ?>" id="task-<?= (int)$t['id'] ?>">
 <header><div><small><?= h(orch_task_label($t['capability'])) ?><?= $t['worker_name'] ? ' · '.h($t['worker_name']) : '' ?></small><h2><?= h(orch_status_label($t['status'])) ?></h2></div>
 <span class="badge">v<?= (int)$t['version'] ?><?= (int)$t['attempts'] > 1 ? ' · intento '.(int)$t['attempts'] : '' ?></span></header>
 <?php if ($deps): ?><p class="deps">Necesita: <?= h(implode(', ', array_map(fn($d) => orch_task_label($byId[$d]['capability'] ?? ''), $deps))) ?></p><?php endif; ?>
 <?php if ($t['error']): ?><p class="notice"><?= h($t['error']) ?></p><?php endif; ?>
 <?php if ($sum = $summary($t['output'])): ?><p class="deliverable"><?= h($sum) ?></p><?php endif; ?>
 <?php if ($t['output']): ?><details><summary>Ver entregable completo</summary><div class="deliverable-full"><?= $render(json_decode($t['output'], true)) ?></div></details><?php endif; ?>
 <?php if ($canEdit): ?>
  <?php if ($t['status'] === 'waiting_approval'): ?><form method="post" class="inline"><input type="hidden" name="csrf" value="<?= h($csrf) ?>"><input type="hidden" name="task" value="<?= (int)$t['id'] ?>"><button name="action" value="approve">Aprobar</button></form><?php endif; ?>
  <?php if (in_array($t['status'], ['done', 'waiting_approval', 'failed'], true)): ?>
  <details class="changes"><summary>Pedir cambios a <?= h($t['worker_name'] ?: orch_task_label($t['capability'])) ?></summary><form method="post"><input type="hidden" name="csrf" value="<?= h($csrf) ?>"><input type="hidden" name="task" value="<?= (int)$t['id'] ?>">
   <label>¿Qué debe cambiar?<textarea name="feedback" maxlength="4000" required placeholder="Ejemplo: tono más cercano, menciona la oferta de enero"></textarea></label>
   <label class="check"><input type="checkbox" name="remember" value="1"> Recordarlo para próximas campañas de esta marca</label>
   <button name="action" value="changes">Enviar al profesional</button></form></details><?php endif; ?>
  <?php if ($t['capability'] === 'media' && is_array($mo = json_decode((string)$t['output'], true)) && !empty($mo['scenes'])):
      $clipsQ = $db->prepare("SELECT id, original_name FROM brand_resources WHERE tenant_id=? AND brand_id=? AND mime='video/mp4' ORDER BY id DESC LIMIT 100");
      $clipsQ->execute([$tenant, $job['brand_id']]); $clipOpts = $clipsQ->fetchAll();
      $asQ = $db->prepare('SELECT scene_index, resource_id FROM orch_scene_assets WHERE run_id=? AND tenant_id=?'); $asQ->execute([$runId, $tenant]);
      $assignedClips = array_column($asQ->fetchAll(), 'resource_id', 'scene_index'); ?>
  <details class="changes"<?= ($mo['status'] ?? '') === 'awaiting_assets' ? ' open' : '' ?>><summary>Clips por escena<?= ($mo['status'] ?? '') === 'exported' ? ' · vídeo verificado' : '' ?></summary>
   <?php if (!empty($mo['reason'])): ?><p class="notice"><?= h((string)$mo['reason']) ?></p><?php endif; ?>
   <?php if (($mo['status'] ?? '') === 'exported'): ?><p><a href="resources.php?file=<?= (int)$mo['resource_id'] ?>">Descargar el montaje verificado</a> · <form method="post"><input type="hidden" name="csrf" value="<?= h($csrf) ?>"><button name="action" value="reel_handoff">Preparar publicación (tras aprobar)</button></form> · <?= h((string)($mo['verified']['duration'] ?? '')) ?> s · <?= h((string)($mo['verified']['width'] ?? '')) ?>×<?= h((string)($mo['verified']['height'] ?? '')) ?></p><?php endif; ?>
   <?php if (!$clipOpts): ?><p class="muted">No hay clips MP4 de esta marca en la biblioteca. Súbelos o genéralos primero.</p><?php else: ?>
   <form method="post"><input type="hidden" name="csrf" value="<?= h($csrf) ?>"><input type="hidden" name="task" value="<?= (int)$t['id'] ?>">
   <?php foreach (array_values($mo['scenes']) as $si => $sc): ?><label>Escena <?= $si + 1 ?> · <?= h(mb_strimwidth((string)($sc['visual'] ?? ''), 0, 80, '…')) ?> (<?= h((string)($sc['duration_seconds'] ?? '')) ?> s)
    <select name="clip[<?= $si ?>]"><option value="">Sin clip</option><?php foreach ($clipOpts as $co): ?><option value="<?= (int)$co['id'] ?>"<?= (int)($assignedClips[$si] ?? 0) === (int)$co['id'] ? ' selected' : '' ?>><?= h($co['original_name']) ?></option><?php endforeach; ?></select></label><?php endforeach; ?>
   <button name="action" value="scene_clips">Guardar y volver a montar</button></form><?php endif; ?>
  </details><?php endif; ?>
  <?php if (count($versions) > 1): ?><details><summary>Versiones (<?= count($versions) ?>)</summary><ul class="versions"><?php foreach ($versions as $v): ?><li>v<?= (int)$v['version'] ?> · <?= h((string)$v['created_at']) ?><?= $v['feedback'] ? ' · «'.h(mb_strimwidth((string)$v['feedback'], 0, 80, '…')).'»' : '' ?>
   <?php if ((int)$v['version'] !== (int)$t['version'] && $t['status'] !== 'running'): ?><form method="post" class="inline"><input type="hidden" name="csrf" value="<?= h($csrf) ?>"><input type="hidden" name="task" value="<?= (int)$t['id'] ?>"><input type="hidden" name="version" value="<?= (int)$v['version'] ?>"><button class="secondary" name="action" value="restore">Restaurar</button></form><?php endif; ?></li><?php endforeach; ?></ul></details><?php endif; ?>
 <?php endif; ?>
</li>
<?php endforeach; ?>
</ol>
<?php if ($canEdit): ?><form method="post" class="plain-form run-actions"><input type="hidden" name="csrf" value="<?= h($csrf) ?>">
<?php if (in_array($run['status'], ['failed', 'cancelled', 'stalled'], true)): ?><button name="action" value="resume">Reanudar campaña</button><?php endif; ?>
<?php if (in_array($run['status'], ['running', 'stalled'], true)): ?><button class="secondary" name="action" value="cancel">Cancelar campaña</button><?php endif; ?></form><?php endif; ?>
<details class="panel"><summary>Actividad reciente</summary><ol class="events"><?php foreach ($events as $e): ?><li><time><?= h((string)$e['created_at']) ?> UTC</time> <?= h($eventLabel[$e['type']] ?? $e['type']) ?><?= $e['task_id'] && isset($byId[$e['task_id']]) ? ' · '.h(orch_task_label($byId[$e['task_id']]['capability'])) : '' ?></li><?php endforeach; ?></ol></details>
<?php endif; ?>
</main></body></html>
