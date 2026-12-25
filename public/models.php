<?php
declare(strict_types=1);
require __DIR__.'/../src/core.php';
require_once __DIR__.'/../src/AdminNavigation.php';
require_once __DIR__.'/../src/ModelRegistry.php';
require_once __DIR__.'/../src/ImageAcceptance.php';
require_once __DIR__.'/../src/ModelAcceptance.php';
require_once __DIR__.'/../src/OllamaAcceptance.php';
require_once __DIR__.'/../src/BuildInfo.php';
require_once __DIR__.'/../src/VoiceAcceptance.php';
session_boot();
$db = db();
auth_require_platform_admin($db);
$ctx = auth_context($db);
$build = studio_build_info();
header('Cache-Control: no-store');
header("Content-Security-Policy: default-src 'self'; frame-ancestors 'none'; form-action 'self'");
$_SESSION['csrf'] ??= bin2hex(random_bytes(32));
$csrf = $_SESSION['csrf'];
$config = studio_config();
$flash = ''; $error = ''; $gpuProbe=null; $gpuRepair=null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals($csrf, (string)($_POST['csrf'] ?? ''))) { http_response_code(403); exit; }
    @set_time_limit(600);
    try {
        if (($_POST['action'] ?? '') === 'check_updates') {
            $r = model_check_updates($db);
            $flash = count(array_filter($r, fn($x) => !empty($x['update']))).' modelo(s) con revisión nueva; '.count(array_filter($r, fn($x) => isset($x['error']))).' sin respuesta.';
            audit($db, (int)$ctx['user']['id'], null, 'models.check_updates', 'registry', []);
        } elseif (($_POST['action'] ?? '') === 'probe_runpod') {
            $gpuProbe=model_runpod_probe($db,$config);
            audit($db,(int)$ctx['user']['id'],null,'models.probe_runpod','registry',[]);
        } elseif (($_POST['action'] ?? '') === 'repair_runpod') {
            require_once __DIR__.'/../src/RuntimeRepair.php';
            $gpuRepair=runtime_runpod_repair($db,$config,true);
            $flash='Comprobación de los cuatro servicios completada. Precios sincronizados: '.$gpuRepair['catalogue_synced'].'. No se han enviado trabajos de pago.';
            audit($db,(int)$ctx['user']['id'],null,'models.repair_runpod','registry',['catalogue_synced'=>$gpuRepair['catalogue_synced'],'balance_refreshed'=>$gpuRepair['balance_refreshed']]);
        } elseif (($_POST['action'] ?? '') === 'gpu_acceptance') {
            if(!empty($ctx['acting'])||($_POST['confirm']??'')!=='yes')throw new InvalidArgumentException('Confirma la prueba desde tu propio espacio, no desde un cliente delegado.');
            $id=model_acceptance_enqueue($db,$config,(int)$ctx['tenant'],(int)($_POST['brand']??0),(int)$ctx['user']['id'],(string)($_POST['capability']??''),(string)($_POST['nonce']??''),(string)($_POST['quote_hash']??''),(int)($_POST['max']??-1),(string)($_POST['currency']??''));
            header('Location: models.php?queued='.$id.'#gpu-operations');exit;
        } elseif (($_POST['action'] ?? '') === 'evaluate_image') {
            $engine=(string)($_POST['engine']??'');if(!in_array($engine,['cloudflare','worker'],true))throw new InvalidArgumentException('Motor no válido');
            $model=$engine==='cloudflare'?(string)($_POST['image_model']??CF_KLEIN):null;
            $r=image_engine_test($db,$config,$engine,(int)$ctx['user']['id'],$model);
            if($r['ok'])$flash='Prueba real: '.$r['detail'];else $error='Prueba fallida: '.$r['detail'];
            audit($db,(int)$ctx['user']['id'],null,'models.evaluate','image:'.$engine,['ok'=>$r['ok'],'model_keys'=>$r['model_keys']??[]]);
        } elseif (($_POST['action'] ?? '') === 'evaluate_ollama') {
            $target=(string)($_POST['ollama_model']??'');
            $r=model_evaluate_ollama($db,$config,(int)$ctx['user']['id'],$target);
            if($r['ok'])$flash=$target.' · '.$r['detail'];else $error=$target.' · '.$r['detail'];
        } elseif (in_array($_POST['action']??'', ['evaluate_zipvoice','evaluate_speech','evaluate_all_speech'],true)) {
            $action=$_POST['action'];
            $targets=match($action){
                'evaluate_zipvoice'=>['zipvoice'],
                'evaluate_all_speech'=>array_map(static fn($v)=>'speech:'.$v,array_keys(SPEECH_VOICES)),
                default=>['speech:'.(string)($_POST['voice']??'es-dave')]
            };
            $ids=voice_acceptance_enqueue($db,$config,(int)$ctx['user']['id'],$targets);
            audit($db,(int)$ctx['user']['id'],null,'models.evaluate_queued','speech',['runs'=>$ids]);
            header('Location: models.php?voice_queued=1#model-services',true,303);exit;
        } else throw new InvalidArgumentException('Acción no válida');
    } catch (InvalidArgumentException | RuntimeException $e) { $error = $e->getMessage(); }
}
$health = model_runtime_health($db, $config);
$voiceAttempts=voice_acceptance_latest($db);
if(isset($_GET['voice_queued']))$flash='Prueba registrada en la cola. Puedes salir de la página y volver para consultar el resultado.';
$checks = [];
foreach ($db->query('SELECT * FROM model_checks')->fetchAll() as $c) $checks[$c['model_key']] = $c;
$evals = model_latest_evaluations($db);
$operations=model_operations($db,$config,(int)$ctx['tenant'],$health);
$brandQuery=$db->prepare('SELECT id,name FROM brands WHERE tenant_id=? AND '.workspace_public_brand_sql().' ORDER BY name');$brandQuery->execute([(int)$ctx['tenant']]);$testBrands=$brandQuery->fetchAll(PDO::FETCH_ASSOC);
if(isset($_GET['queued'])&&is_scalar($_GET['queued'])){$accept=$db->prepare('SELECT capability FROM model_acceptance_runs WHERE id=? AND tenant_id=?');$accept->execute([(int)$_GET['queued'],(int)$ctx['tenant']]);if($accept->fetchColumn())$flash='Prueba registrada. Consulta el último encargo en su tarjeta de GPU; no es necesario solicitar otra.';}
$configured=count(array_filter($operations,static fn($op)=>!empty($op['endpoint'])));$withResult=count(array_filter($operations,static fn($op)=>!empty($op['evidence']['output'])));$readyToTest=count(array_filter($operations,static fn($op)=>!empty($op['runtime']['ok'])&&$op['quote']&&$op['account_room']&&$op['grant']&&$op['budget']));
$tasks = ['image' => 'Imagen', 'image_edit' => 'Edición de imagen', 'video' => 'Vídeo', 'avatar' => 'Avatares', 'voice' => 'Voz', 'speech_to_text' => 'Transcripción', 'sound' => 'Efectos y ambientes', 'music' => 'Música', 'language' => 'Lenguaje', 'embedding' => 'Embeddings (conocimiento)', 'vision' => 'Visión'];
$status = ['integrated' => 'Integrado', 'candidate' => 'Candidato'];
$groups = [];
$registry=model_registry();
foreach ($registry as $k => $m) {
    $groups[$m['task']][$k] = $m;
}
?><!doctype html><html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Centro de modelos · Eveliax Studio</title>
<link rel="stylesheet" href="style.css"><link rel="stylesheet" href="studio.css"><link rel="stylesheet" href="workspace.css"><link rel="stylesheet" href="models.css?v=6"><script src="studio.js?v=25" defer></script><link rel="stylesheet" href="platform-nav.css?v=2"></head>
<body><main class="campaign-workspace models-center"><?=auth_banner($db)?><?=platform_navigation($db,'models.php')?>
<header class="workspace-heading"><div><small>PLATAFORMA</small><h1>Centro de modelos</h1><p class="models-build">Versión desplegada: <code><?=h($build['commit']!==''?substr($build['commit'],0,12):'sin identificar')?></code><?php if($build['branch']!==''):?> · <?=h($build['branch'])?><?php endif;?> · <a href="version.php">Identidad del despliegue</a></p><p>Motores neuronales abiertos: licencia verificada, versión fijada, estado del servicio que los ejecuta y evaluaciones reales. Las consultas no lanzan GPU. Las pruebas gratuitas explícitas consumen únicamente la cuota autorizada.</p></div>
</header>
<?php if ($flash): ?><p class="notice" role="status"><?=h($flash)?></p><?php endif ?>
<?php if ($error): ?><p class="notice error" role="alert"><?=h($error)?></p><?php endif ?>
<nav class="models-overview" aria-label="Resumen operativo"><a href="#gpu-operations"><strong><?=$configured?> / <?=count($operations)?></strong><span>Rutas GPU con endpoint</span></a><a href="#gpu-operations"><strong><?=$withResult?></strong><span>Resultados GPU conservados</span></a><a href="#gpu-operations"><strong><?=$readyToTest?></strong><span>Rutas con requisitos económicos cubiertos</span></a><a href="#model-services"><strong>Servicios</strong><span>Imagen, voz y lenguaje</span></a><a href="#model-catalogue"><strong>Catálogo</strong><span>Modelos, licencias y versiones</span></a></nav>
<p class="models-guide">Una prueba técnica superada no equivale a calidad artística. La autorización para una nueva generación es independiente de los resultados anteriores.</p>
<details class="models-action-section models-disclosure" aria-labelledby="model-actions-heading"><summary id="model-actions-heading">Herramientas de diagnóstico <span>Actualizaciones y GPU</span></summary>
<p>Comprueba el catálogo y la infraestructura GPU.</p>
<div class="models-actions">
<article class="models-action-card"><header><span class="models-action-category">Catálogo</span><h3>Actualizaciones</h3><p>Consulta si existen nuevas revisiones de los modelos registrados.</p></header><div class="models-action-controls"><form method="post"><input type="hidden" name="csrf" value="<?=h($csrf)?>"><button name="action" value="check_updates" class="secondary">Comprobar actualizaciones</button></form></div></article>
<article class="models-action-card"><header><span class="models-action-category">Infraestructura</span><h3>Servicios GPU</h3><p>Comprueba y repara la configuración sin enviar trabajos de pago.</p></header><div class="models-action-controls"><form method="post"><input type="hidden" name="csrf" value="<?=h($csrf)?>"><button name="action" value="repair_runpod" class="secondary">Comprobar y reparar GPU</button></form><a href="spend.php?gpu_batch=1#tarifas">Configurar tarifas en bloque →</a></div></article>
</div></details>
<section class="card models-configuration"><header class="models-section-heading"><h2>Configuración y aceptación</h2><p>La conexión y la evaluación son independientes. Las pruebas se guardan en la base de datos de este entorno; los resultados se conservan con su fecha, sin caducidad diaria. Los cambios de perfil de síntesis requieren una evaluación de la nueva voz; los fallos reales siguen visibles. La conexión y las protecciones económicas se comprueban por separado. No se repiten automáticamente ni se lanzan trabajos de pago.</p></header><nav class="models-quick-links" aria-label="Configuración de motores"><a href="image-studio.php?purpose=background"><strong>Crear fondo con IA</strong><span>Texto a imagen →</span></a><a href="image-engines.php"><strong>Imagen y edición</strong><span>Configurar / probar motores →</span></a><a href="video-director.php"><strong>Crear vídeo neuronal</strong><span>Dirigir planos →</span></a><a href="admin.php?tab=gpu"><strong>Infraestructura GPU</strong><span>Configurar servicios →</span></a><a href="spend.php"><strong>Saldo y tarifas</strong><span>Revisar costes →</span></a><a href="catalan-voice.php"><strong>Voz catalana</strong><span>Abrir estudio →</span></a></nav></section>
<section class="card" id="model-services"><h2>Servicios que ejecutan los modelos</h2><details class="models-explanation"><summary>Cómo se evalúan las voces</summary><p>La evaluación v4 utiliza ocho frases por voz, con palabras cortas, nombres, preguntas, números escritos y contrastes fonéticos. WER mide ediciones de palabra (menor es mejor; objetivo ≤ 5 %). En castellano e inglés, los números enteros escritos con cifras se comparan con su forma hablada; se conserva el WER estricto. Las pruebas anteriores se actualizan con una nueva evaluación. Evalúa la síntesis (Piper o Matxa) y Whisper conjuntamente, no naturalidad ni precisión aislada de cada motor. Los resultados de protocolos anteriores no son comparables.</p></details><ul class="models-health">
<?php foreach ($health as $k => $hh): if(str_starts_with($k,'runpod:'))continue;$state=$hh['state']??($hh['ok']?'ready':'error'); ?><li class="<?=h($state)?>"><strong><?=h($k)?> · <span class="models-state state-<?=h($state)?>"><?=h(model_health_label($hh))?></span></strong><details class="models-service-detail" <?=in_array($state,['error','not_configured'],true)?'open':''?>><summary>Diagnóstico del servicio</summary><p><?=h($hh['detail'])?></p></details><?php if(in_array($k,['speech','zipvoice','ollama'],true)):?><small class="models-connection"><?=!empty($hh['ok'])?'Conexión disponible · aceptación separada':'Conexión no disponible o protegida'?></small><?php endif;?><?php if($k==='speech'&&!empty($hh['voice_evidence'])):?><details class="models-voice-results" <?= $voiceAttempts?'open':''?>><summary>Resultados por voz (WER)</summary><ul><?php foreach($hh['voice_evidence'] as $voiceId=>$voiceResult):$run=$voiceAttempts['speech:'.$voiceId]??null;$runStatus=$run['status']??'';?><li><strong><?=h($voiceResult['label'])?></strong><span><?php if(in_array($runStatus,['queued','running','error','interrupted'],true)):?><?=h(match($runStatus){'queued'=>(($run['stage']??'')==='waiting'?'Esperando servicio':'En cola'),'running'=>'Evaluando','error'=>'Error técnico',default=>'Interrumpida'})?> · <?php endif;?><?=h(match($voiceResult['state']){'passed'=>'Verificada','failed'=>'Prueba fallida','profile_changed'=>'Perfil cambiado · requiere evaluación',default=>'Sin WER registrado'})?><?= $voiceResult['wer']!==null?' · '.h((string)round($voiceResult['wer']*100,1)).' %':''?><?= !empty($voiceResult['evaluated_at'])?' · '.h(substr((string)$voiceResult['evaluated_at'],0,10)).' UTC':''?></span></li><?php endforeach;?></ul></details><?php endif;?><?php if($k==='speech'||$k==='zipvoice'):?>
<?php $attempts=array_filter($voiceAttempts,static fn($r)=>$k==='speech'?str_starts_with($r['target'],'speech:'):$r['target']==='zipvoice');?>
<?php if($attempts):?><details open class="models-service-detail"><summary>Últimos intentos</summary><?php foreach($attempts as $attempt):?><p><strong><?=h($attempt['target']==='zipvoice'?'ZipVoice-CA':(SPEECH_VOICES[substr($attempt['target'],7)][1]??'Voz'))?></strong><small> <?=h(voice_acceptance_label($attempt))?></small></p><?php endforeach;?></details><?php endif;?>
<a href="models.php#model-services">Actualizar resultados</a>
<?php endif;?><?php if($k==='speech'):?><form method="post"><input type="hidden" name="csrf" value="<?=h($csrf)?>"><label>Voz <select name="voice"><?php foreach(SPEECH_VOICES as $id=>$v):?><option value="<?=h($id)?>" <?=($id===($_POST['voice']??'es-dave'))?'selected':''?>><?=h($v[1].' · '.$v[0])?></option><?php endforeach;?></select></label><button name="action" value="evaluate_speech" <?=$health['speech']['ok'] ? '' : 'disabled'?>>Evaluar voz</button><button name="action" value="evaluate_all_speech" class="secondary" <?=$health['speech']['ok']?'':'disabled'?>>Evaluar todas las voces</button></form><small>Pruebas en segundo plano, una por una. Puedes cerrar esta página; el intento queda registrado.</small><?php elseif($k==='zipvoice'):?><form method="post"><input type="hidden" name="csrf" value="<?=h($csrf)?>"><button name="action" value="evaluate_zipvoice" <?=!empty($health['zipvoice']['ok'])&&!empty($health['speech']['ok'])?'':'disabled'?>>Evaluar ZipVoice-CA</button></form><small>Prueba sintética de inteligibilidad; no mide el parecido con tu voz.</small><?php endif;?><?php if($k==='ollama'):?><form method="post"><input type="hidden" name="csrf" value="<?=h($csrf)?>"><label>Modelo <select name="ollama_model"><?php foreach(ollama_acceptance_targets() as $target):$available=in_array($target,$hh['installed_tags']??[],true);?><option value="<?=h($target)?>" <?=$available?'':'disabled'?>><?=h($target.($available?'':' · no descargado'))?></option><?php endforeach;?></select></label><button name="action" value="evaluate_ollama" <?=empty($hh['ok'])||empty($hh['installed_tags'])?'disabled':''?>>Probar inferencia real</button></form><small>Una prueba cada vez. Los modelos no descargados son alternativas disponibles en el catálogo, no errores de conexión. Si el proxy agota el tiempo, recarga el centro o usa la CLI.</small><?php endif;?><?php if(in_array($k,['image:cloudflare','image:worker'],true)):?><form method="post"><input type="hidden" name="csrf" value="<?=h($csrf)?>"><input type="hidden" name="engine" value="<?=h(substr($k,6))?>"><?php if($k==='image:cloudflare'):?><label>Modelo <select name="image_model"><option value="<?=h(CF_KLEIN)?>">FLUX.2 [klein] 4B</option><option value="<?=h(CF_SCHNELL)?>">FLUX.1 [schnell]</option></select></label><?php endif;?><button name="action" value="evaluate_image" <?=empty($hh['ok'])?'disabled':''?>>Probar inferencia real</button></form><a href="image-engines.php">Configurar / ver resultado →</a><?php endif;?></li><?php endforeach ?></ul></section>
<section class="card" id="gpu-operations"><h2>GPU · preparación operativa</h2><p>Diagnóstico del espacio de trabajo actual. Los importes corresponden a una prueba breve de referencia, no autorizan un envío. La reserva final comprueba de nuevo todas las protecciones. La evidencia histórica no garantiza disponibilidad actual ni calidad artística.</p><div class="model-ops-grid">
<?php foreach($operations as $cap=>$op):$ep=$op['endpoint'];$q=$op['quote'];$ev=$op['evidence'];$runtime=$op['runtime'];$isTraining=$cap==='voice_finetune';$latestStatus=$ev['latest']['status']??'';$active=in_array($latestStatus,['queued','running','authorization','uncertain'],true);$canTest=$q&&$op['grant']&&$op['budget']&&$op['account_room']&&!empty($runtime['ok']);$state=!$ep?'not_configured':($active?'running':(($runtime['state']??'')==='error'?'error':(!$canTest&&!$isTraining?'blocked':($ev['output']?'verified':'configured'))));?>
<article class="model-op" data-state="<?=h($state)?>">
<header><strong><?=h($op['spec']['label'])?></strong><span class="models-state state-<?=h($state)?>"><?=h(match($state){'not_configured'=>'SIN CONFIGURAR','running'=>'PRUEBA EN CURSO','verified'=>'RESULTADO TÉCNICO','error'=>'ERROR','blocked'=>'BLOQUEADO',default=>'POR VALIDAR'})?></span></header>
<small><?=h($ep['label']??'Sin endpoint habilitado')?></small>
<?php if($ep):?><div class="models-axes"><span><b>Resultado</b><?= $ev['output']?'Conservado · calidad por revisar':($active?'Pendiente de finalizar':'Sin inferencia acreditada') ?></span><span><b>Nueva prueba</b><?= $isTraining?'Configuración específica':($canTest?'Requisitos cubiertos': 'Requiere configuración o presupuesto') ?></span></div><?php endif;?>
<?php if($ep&&!$canTest&&!$isTraining&&!$active):?><p class="models-job">Siguiente paso: <?=h(!$op['tariff']?'verificar tarifa':(!$q?'obtener cotización':(!$op['account_room']?'revisar modo gratuito, parada, saldo y recarga automática':(!$op['grant']?'autorizar una nueva prueba':(!$op['budget']?'revisar presupuesto y política':'comprobar servicio')))))?>.</p><?php endif;?>
<?php if($ev['output']):?><a class="models-result-link" href="<?=h($ev['output']['url'])?>">Ver último resultado →</a><?php if(in_array($cap,['video','video_av','speech_video','lip_sync'],true)):?><a href="<?=h($ev['output']['url'].'&download=1')?>">Descargar MP4 ↓</a><?php endif;?><?php endif;?>
<details class="models-op-detail"><summary>Configuración y comprobaciones</summary><p><?=h($runtime['detail'])?></p>
<?php if(!empty($op['blockers'])&&!$isTraining):?><details class="models-op-detail" open><summary>Qué impide generar</summary><ul><?php foreach($op['blockers'] as $reason):?><li><?=h($reason)?></li><?php endforeach;?></ul><a href="spend.php#presupuestos">Resolver autorización y presupuesto →</a></details><?php endif;?><ul class="model-op-checks">
<li><?= $ep?'✓':'○' ?> Endpoint habilitado</li>
<li><?= $op['tariff']?'✓':'○' ?> Tarifa vigente</li>
<?php if(!$isTraining):?>
<li><?= $q?'✓':'○' ?> Máximo de prueba: <?= $q?h(number_format((int)$q['max_total']/1000000,6,',','.').' '.$q['currency']):'sin cotización' ?></li>
<li><?= $op['account_room']?'✓':'○' ?> Saldo y techo suficientes para esta prueba</li>
<li><?= $op['grant']?'✓':'○' ?> Autorización suficiente (<?=h($op['spec']['payer'])?>)</li>
<li><?= $op['budget']?'✓':'○' ?> Presupuesto mensual y política</li>
<?php endif;?>
<li><?= $ev['output']?'✓':'○' ?> Resultado real conservado en este espacio</li>
<?php if($ev['output']):?><li><?= $ev['output']['library']?'✓ Guardado en biblioteca':'✓ Audio descargable' ?> · <?=h($ev['output']['at'])?></li><?php endif;?>
</ul></details>
<?php if($ev['latest']):?><p class="models-job">Último encargo #<?=(int)$ev['latest']['id']?> · <?=h(match($latestStatus){'queued'=>'En cola','running'=>'En procesamiento','authorization'=>'Pendiente de autorización','uncertain'=>'Resultado sin confirmar','done'=>'Finalizado','failed'=>'Fallido',default=>$latestStatus})?><?php if($active):?> · <a href="models.php#gpu-operations">Actualizar estado</a><?php endif;?></p><?php if($ev['latest']['error']):?><details><summary>Detalle del último error</summary><p><?=h($ev['latest']['error'])?></p></details><?php endif;?>
<?php if($latestStatus==='done'&&array_key_exists('quality_status',$ev['latest'])):$qs=$ev['latest']['quality_status'];?><p class="model-op-quality">Validación técnica: superada. Calidad audiovisual: <strong><?=h(match($qs){'candidate'=>'candidata, pendiente de revisión visual','rejected'=>'no alcanzada','technical'=>'no medida (encargo sin dirección de cámara)',default=>'no medida'})?></strong><?php if(!empty($ev['latest']['quality_note'])):?> · <?=h($ev['latest']['quality_note'])?><?php endif;?></p><?php endif;?><?php endif;?>
<?php if(!in_array($cap,['lip_sync','speech_video'],true)&&!$isTraining&&$q&&$op['grant']&&$op['budget']&&$op['account_room']&&!empty($runtime['ok'])&&!empty($testBrands)&&empty($ctx['acting'])&&!$active):?>
<details><summary>Ejecutar prueba real con GPU</summary><form method="post" class="model-op-checks"><input type="hidden" name="csrf" value="<?=h($csrf)?>"><input type="hidden" name="capability" value="<?=h($cap)?>"><input type="hidden" name="nonce" value="<?=bin2hex(random_bytes(32))?>"><input type="hidden" name="quote_hash" value="<?=h(spend_quote_hash($q))?>"><input type="hidden" name="max" value="<?=(int)$q['max_total']?>"><input type="hidden" name="currency" value="<?=h($q['currency'])?>"><label>Marca de prueba <select name="brand" required><option value="">Selecciona…</option><?php foreach($testBrands as $b):?><option value="<?=(int)$b['id']?>"><?=h($b['name'])?></option><?php endforeach;?></select></label><label><input type="checkbox" name="confirm" value="yes" required> Confirmo una prueba sintética con máximo <?=h(number_format((int)$q['max_total']/1000000,6,',','.').' '.$q['currency'])?>, sujeta a las autorizaciones y al presupuesto existentes.</label><button name="action" value="gpu_acceptance">Solicitar una prueba</button></form></details>
<?php endif;?>
<div class="model-op-actions"><a href="<?=h($op['spec']['url'])?>">Abrir estudio →</a><?php if(!$ep):?><a href="admin.php?tab=gpu">Configurar endpoint →</a><?php elseif(!$op['tariff']):?><a href="spend.php?gpu_tariff=<?=(int)$ep['id']?>#tarifas">Configurar tarifa →</a><?php elseif(!$op['account_room']&&!$isTraining):?><a href="spend.php#cuenta">Revisar saldo →</a><?php elseif(!$op['grant']&&!$isTraining):?><a href="spend.php?gpu_grant=<?=(int)$ep['id']?>#solicitar">Preparar autorización de prueba →</a><?php elseif(!$op['budget']&&!$isTraining):?><a href="admin.php?tab=budget">Revisar presupuesto →</a><?php endif;?></div><details class="models-op-detail"><summary>Todos los ajustes</summary><div class="model-op-actions"><a href="<?= $ep?'spend.php?gpu_tariff='.$ep['id'].'#tarifas':'admin.php?tab=gpu' ?>">Configurar <?= $ep?'tarifa':'endpoint' ?> →</a><a href="spend.php#cuenta">Saldo y techo →</a><?php if($ep&&$q&&!$op['grant']):?><a href="spend.php?gpu_grant=<?=(int)$ep['id']?>#solicitar">Preparar autorización de prueba →</a><?php endif;?><a href="admin.php?tab=budget">Presupuesto →</a></div></details>
</article><?php endforeach;?></div>
<details><summary>Rutas opcionales</summary><p>GPU de imagen: <?=h($health['runpod:image']['detail']??'Sin configurar')?>. FLUX y el worker de edición tienen rutas independientes.</p></details></section>
<?php if($gpuRepair!==null):?><section class="card"><h2>Resultado de la reparación GPU</h2><p>Saldo actualizado: <?=$gpuRepair['balance_refreshed']?'sí':'no'?> · precios sincronizados: <?=(int)$gpuRepair['catalogue_synced']?>. No se han creado permisos ni se han lanzado inferencias.</p><?php foreach(['account_error','remote_error'] as $field)if($gpuRepair[$field]):?><p><?=h($gpuRepair[$field])?></p><?php endif;?><ul class="models-health"><?php foreach($gpuRepair['routes'] as $cap=>$r):?><li class="<?=$r['blockers']?'protected':'ready'?>"><strong><?=h($r['label'])?> · <?=h($cap)?></strong><?php if($r['blockers']):?><?php foreach($r['blockers'] as $why):?><span><?=h($why)?></span><?php endforeach;?><?php else:?><span>Configuración y cotización comprobadas. Inferencia pendiente.</span><?php endif;?><?php if($r['quote']):?><span>Máximo de prueba: <?=h(number_format($r['quote']['max_micros']/1000000,6,',','.').' '.$r['quote']['currency'])?></span><?php endif;?></li><?php endforeach;?></ul></section><?php endif;?>
<?php if($gpuProbe!==null):?><section class="card"><h2>Conexiones RunPod</h2><p>HTTP 200 verifica conectividad, no generación ni calidad. No se envían trabajos.</p><?php if(!$gpuProbe):?><p>Sin endpoints registrados.</p><?php endif;?><ul class="models-health"><?php foreach($gpuProbe as $r):?><li class="<?=$r['http']===200?'ready':'error'?>"><strong><?=h($r['label'])?> · <?=h($r['capability'])?></strong><span><?=h($r['detail'])?> · <?=$r['enabled']?'habilitado':'deshabilitado'?></span><span>Listos: <?=$r['workers']['ready']?> · iniciando: <?=$r['workers']['initializing']?> · incidencias: <?=$r['workers']['unhealthy']?></span></li><?php endforeach;?></ul></section><?php endif;?>
<section id="model-catalogue" class="models-catalogue"><h2>Catálogo técnico</h2><p>Integrado indica que existe código; no garantiza que el servicio esté configurado ni que haya pasado una prueba real. Las evaluaciones históricas se conservan.</p>
<?php foreach ($tasks as $task => $label): if (empty($groups[$task])) continue; ?>
<details class="card models-disclosure"><summary><?=h($label)?> <span><?=count($groups[$task])?> modelos</span></summary><div class="table-scroll"><table class="models-table"><thead><tr><th>Modelo</th><th>Estado</th><th>Licencia de pesos</th><th>Dónde se ejecuta</th><th>Versión</th><th>Evaluación</th></tr></thead><tbody>
<?php foreach ($groups[$task] as $k => $m): $c = $checks[$k] ?? null; ?>
<tr class="st-<?=h($m['status'])?>"><td><strong><?=h($m['label'])?></strong><?php if ($m['repo']): ?><br><a href="https://huggingface.co/<?=h($m['repo'])?>" rel="noopener noreferrer" target="_blank"><?=h($m['repo'])?></a><?php endif ?><br><small><?=h($m['notes'])?></small></td>
<td><span class="pill"><?=h($status[$m['status']])?></span></td><td><?=h($m['weights'])?></td><td><?=h($m['runtime'])?></td>
<td><code><?=h((string)$m['revision'])?></code><?php if ($c): ?><br><small><?= $c['error'] ? 'sin respuesta' : ($c['update_available'] ? 'nueva: <code>'.h(substr((string)$c['latest_revision'], 0, 12)).'</code>' : 'al día') ?> · <?=h(substr($c['checked_at'], 0, 10))?></small><?php endif ?></td>
<td><?php foreach ($evals[$k] ?? [] as $e): ?><div class="<?=$e['passed'] ? 'ok' : 'down'?>"><?=h($e['task'])?> · <?=h($e['metric'])?>: <?=h(rtrim(rtrim($e['value'], '0'), '.'))?> <?=h($e['unit'])?> <small><?=h(substr($e['created_at'], 0, 10))?></small><?php if(in_array($e['metric'],['roundtrip_wer_v2','roundtrip_wer_v3','roundtrip_wer_v4','synthetic_reference_wer_v1','synthetic_reference_wer_v2'],true)): $d=json_decode((string)$e['detail'],true);?><details><summary>Ver frases y transcripción</summary><?php foreach($d['samples']??[] as $sample):?><p>Texto: <?=h($sample['reference'])?><br>Oído: <?=h($sample['heard'])?><br>Ediciones: <?=(int)$sample['edits']?>/<?=(int)$sample['words']?><?php if(isset($sample['raw_edits'])):?> · sin normalizar: <?=(int)$sample['raw_edits']?><?php endif;?></p><?php endforeach;?></details><?php elseif($e['metric']==='technical_inference_v1'): $d=json_decode((string)$e['detail'],true); if(!empty($d['detail'])):?><details><summary>Ver resultado técnico</summary><p><?=h((string)$d['detail'])?></p></details><?php endif; endif;?></div><?php endforeach; if (empty($evals[$k])): ?><small>Sin evaluación real</small><?php endif ?></td></tr>
<?php endforeach ?></tbody></table></div></details>
<?php endforeach ?></section>
</main></body></html>
