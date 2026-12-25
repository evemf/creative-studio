<?php
declare(strict_types=1);
require __DIR__.'/../src/core.php';
require __DIR__.'/../src/CreativeProject.php';
require __DIR__.'/../src/Assets.php';
require_once __DIR__.'/../src/ReelVoice.php';
require_once __DIR__.'/../src/TalkingReel.php';
require_once __DIR__.'/../src/PresenterLesson.php';
require_once __DIR__.'/../src/MediaGeneration.php';
require_once __DIR__.'/../src/CinematicDirection.php';
require_once __DIR__.'/../src/LicenseRegistry.php';
require_once __DIR__.'/../src/ResourceOrigin.php';
require_once __DIR__.'/../src/NetworkProfiles.php';
require_once __DIR__.'/../src/AgencyCampaign.php';
session_boot();
header("Content-Security-Policy: default-src 'self'; media-src 'self' blob:; img-src 'self' blob:; frame-ancestors 'none'; form-action 'self'");
$db = db();
$ctx = auth_context($db);
if (!$ctx) { header('Location: index.php'); exit; }
$tenant = $ctx['tenant'];
$uid = (int)$ctx['user']['id'];
$canEdit = $ctx['user']['platform_admin'] || (ROLES[$ctx['user']['role']] ?? 0) >= ROLES['editor'];
$csrf = $_SESSION['csrf'] ??= bin2hex(random_bytes(32));
$id = (int)($_GET['id'] ?? 0);
$audioDir = asset_root().'/audio';

function reel_json(int $status, array $body): never { http_response_code($status); header('Content-Type: application/json'); echo json_encode($body); exit; }

// ---------- project list + creation (no campaign needed)
if (!$id) {
    $s = $db->prepare('SELECT id,name FROM brands WHERE tenant_id=?'.brand_access_sql().' ORDER BY name');
    $s->execute([$tenant]);
    $brands = $s->fetchAll();
    $error = '';
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        try {
            if (!hash_equals($csrf, (string)($_POST['csrf'] ?? ''))) throw new InvalidArgumentException('Solicitud no válida');
            if (!$canEdit) throw new InvalidArgumentException('Tu rol no permite crear vídeos');
            $title = trim((string)($_POST['title'] ?? '')) ?: 'Reel sin título';
            if (mb_strlen($title) > 200) throw new InvalidArgumentException('Título demasiado largo');
            $brand = (int)($_POST['brand'] ?? 0);
            if (!in_array($brand, array_map('intval', array_column($brands, 'id')), true)) throw new InvalidArgumentException('Elige una marca');
            $resources=$_POST['resources']??[];if(!is_array($resources)||count($resources)>20)throw new InvalidArgumentException('Selecciona hasta 20 recursos');
            if(isset($_POST['resource'])&&(int)$_POST['resource'])$resources[]=$_POST['resource'];
            $resources=array_values(array_unique(array_filter(array_map('intval',$resources))));
            if(count($resources)>20)throw new InvalidArgumentException('Selecciona hasta 20 recursos');
            $q=$db->prepare("SELECT id,mime FROM brand_resources WHERE id=? AND tenant_id=? AND brand_id=? AND mime IN ('video/mp4','image/png','image/jpeg','image/webp')");
            $scenes=[];foreach($resources as $resource){$q->execute([$resource,$tenant,$brand]);$asset=$q->fetch();if(!$asset)throw new InvalidArgumentException('Recurso no disponible');$scenes[]=['asset'=>$resource,'duration'=>$asset['mime']==='video/mp4'?5:3,'text'=>'','motion'=>'none','transition'=>$scenes?'fade':'cut'];}
            $aspect = in_array($_POST['aspect'] ?? '', REEL_ASPECTS, true) ? $_POST['aspect'] : '9:16';
            $lesson=null;if(!$scenes&&($_POST['template']??'')==='presenter'){$style=(string)($_POST['lesson_style']??'minimal');if($style==='photo_chalk'&&$aspect!=='9:16')throw new InvalidArgumentException('Elige 9:16 para la fotografía de pizarra.');$background=$style==='photo_chalk'?teaching_photo_resource($db,(int)$tenant,$brand):0;$lesson=presenter_lesson_document($aspect,(string)($_POST['language']??'es'),$style,$background);if($title==='Reel sin título')$title=$lesson['scenes'][0]['text'];}
            $db->beginTransaction();
            // Manual projects never enter the AI pipeline (status 'manual', stage beyond the last).
            $db->prepare("INSERT INTO jobs(tenant_id,brand_id,brief,results,status,stage) VALUES(?,?,?,'{}','manual',9)")->execute([$tenant, $brand, $title]);
            $new = (int)$db->lastInsertId();
            $aspect = in_array($_POST['aspect'] ?? '', REEL_ASPECTS, true) ? $_POST['aspect'] : '9:16';
            $doc = creative_project(['aspect' => $aspect, 'scenes' => [['duration' => 3, 'text' => '', 'textStyle' => 'title', 'textPos' => 'middle'], ['duration' => 4, 'text' => ''], ['duration' => 3, 'text' => '', 'textStyle' => 'title', 'textPos' => 'middle']]], []);
            if($scenes)$doc=creative_project(['aspect'=>$aspect,'scenes'=>$scenes],$resources);
            elseif($lesson!==null)$doc=$lesson;
            $db->prepare('INSERT INTO creative_projects(job_id,tenant_id,document,revision) VALUES(?,?,?,1)')->execute([$new, $tenant, json_encode($doc)]);
            audit($db, $uid, $tenant, 'reel.create', 'job:'.$new);
            $db->commit();
            header('Location: reel.php?id='.$new); exit;
        } catch (Throwable $e) { if($db->inTransaction())$db->rollBack(); $error=$e instanceof InvalidArgumentException?$e->getMessage():'No se pudo crear el proyecto'; }
    }
    $s = $db->prepare("SELECT j.id,j.brief,j.status,b.name brand,p.revision FROM jobs j JOIN brands b ON b.id=j.brand_id AND b.tenant_id=j.tenant_id
        LEFT JOIN creative_projects p ON p.job_id=j.id AND p.tenant_id=j.tenant_id
        WHERE j.tenant_id=?".brand_access_sql('b')." AND (p.job_id IS NOT NULL OR j.status='manual' OR JSON_LENGTH(JSON_EXTRACT(j.results,'$.script.scenes'))>0) ORDER BY j.id DESC LIMIT 100");
    $s->execute([$tenant]);
    $projects = $s->fetchAll();
    ?><!doctype html><html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Video Studio</title>
<link rel="stylesheet" href="fonts/fonts.css"><link rel="stylesheet" href="style.css"><link rel="stylesheet" href="studio.css?v=5"><link rel="stylesheet" href="workspace.css?v=1"><link rel="stylesheet" href="reel.css?v=3"><link rel="stylesheet" href="identity.css?v=10"><script src="studio.js?v=24" defer></script><link rel="stylesheet" href="creative-polish.css?v=1"><link rel="stylesheet" href="workspace-compact.css?v=1"></head>
<body><main class="campaign-workspace"><p><a href="skills.php">Especialidades y modelos utilizados</a> · <a href="generate.php">Modelos multimedia configurados</a> · <a href="providers.php">Proveedores opcionales</a></p><?= auth_banner($db) ?><header class="workspace-heading"><div><small>VÍDEO</small><h1>Editor de vídeo</h1><p><a href="video-director.php">Crear vídeo con IA</a> · <a href="scene-motion.php">Animar objetos</a> · <a href="avatar-presenter.php">Mi presentador digital IA</a> · <a href="avatar-live.php">Captura facial 3D</a> · <a href="talking-reel.php">Grabar reel con cámara y teleprompter</a> · <a href="premium-voice.php">Generar locución premium</a></p></div></header>
<?php if ($error): ?><p class="notice"><?= h($error) ?></p><?php endif; ?>
<?php if ($canEdit): ?><section class="panel"><h2>Nuevo vídeo</h2><?php if (!$brands): ?><p>Crea primero una <a href="index.php?view=brands">marca</a>.</p><?php else: ?>
<form method="post" class="reel-new"><input type="hidden" name="csrf" value="<?= h($csrf) ?>">
<label>Título<input name="title" maxlength="200" placeholder="Ej.: 3 consejos para…"></label>
<label>Marca<select name="brand"><?php foreach ($brands as $b): ?><option value="<?= (int)$b['id'] ?>" <?= (int)($_GET['brand']??0)===(int)$b['id']?'selected':''?>><?= h($b['name']) ?></option><?php endforeach; ?></select></label>
<label>Formato<select name="aspect"><option value="9:16">Reel / Story (9:16)</option><option value="4:5">Feed vertical (4:5)</option><option value="16:9">Horizontal (16:9)</option><option value="1:1">Feed cuadrado (1:1)</option></select></label>
<label>Tipo de proyecto<select name="template"><option value="">Vídeo libre</option><option value="presenter" <?=($_GET['template']??'')==='presenter'?'selected':''?>>Microformación · presentador opcional</option></select></label><label>Estilo de microformación<select name="lesson_style"><?php foreach(presenter_lesson_styles() as $key=>$label):?><option value="<?=h($key)?>" <?=$key==='photo_chalk'&&!is_file(teaching_photo_path())?'disabled':''?> <?=($_GET['lesson_style']??'editorial')===$key?'selected':''?>><?=h($label)?><?=$key==='photo_chalk'?' · 9:16':''?></option><?php endforeach;?></select></label><label>Idioma de la plantilla<select name="language"><option value="es">Castellano</option><option value="ca">Català</option><option value="en">English</option><option value="fr">Français</option></select></label><p>El diseño, el presentador y el audio son independientes: añade una imagen o vídeo de avatar, voz en off, música, ambos o silencio desde el editor. <a href="teaching.php">Ver todas las plantillas formativas</a>. No se generan voces ni clips automáticamente.</p><button>Crear vídeo</button></form><?php endif; ?></section><?php endif; ?>
<section class="panel"><h2>Proyectos</h2><?php if (!$projects): ?><p>Aún no hay vídeos. Crea uno o genera una campaña con guion.</p><?php endif; ?>
<?php foreach ($projects as $p): ?><div class="ops-line"><a href="reel.php?id=<?= (int)$p['id'] ?>"><strong><?= h(mb_strimwidth($p['brief'], 0, 90, '…')) ?></strong></a><small><?= h($p['brand']) ?> · <?= $p['status'] === 'manual' ? 'Proyecto manual' : 'Desde campaña' ?> · <?= $p['revision'] ? 'versión '.(int)$p['revision'] : 'sin guardar' ?></small></div><?php endforeach; ?>
</section></main></body></html><?php
    exit;
}

// ---------- open a project
$s = $db->prepare('SELECT j.* FROM jobs j JOIN tenants t ON t.id=j.tenant_id AND t.active=1 WHERE j.id=? AND j.tenant_id=?');
$s->execute([$id, $tenant]);
$j = $s->fetch();
if (!$j || !brand_access_allows((int)$j['brand_id'])) { http_response_code(404); exit('Proyecto no encontrado'); }
$canEdit=$canEdit&&brand_access_allows((int)$j['brand_id'],'editor');
$campaignOrigin=$j['status']!=='manual'?['job'=>$id,'piece'=>-1]:null;
if(!$campaignOrigin){$q=$db->prepare('SELECT p.id FROM publication_video_projects v JOIN publications p ON p.id=v.publication_id AND p.tenant_id=? AND p.brand_id=? WHERE v.job_id=? LIMIT 1');$q->execute([$tenant,(int)$j['brand_id'],$id]);if($pub=$q->fetchColumn())$campaignOrigin=agency_campaign_origin($db,$tenant,(int)$j['brand_id'],(int)$pub);}
$s = $db->prepare("SELECT id,original_name,mime,source_provider,provenance FROM brand_resources WHERE tenant_id=? AND brand_id=? AND mime IN ('image/jpeg','image/png','image/webp','video/mp4') ORDER BY id DESC");
$s->execute([$tenant, $j['brand_id']]);
$assets = $s->fetchAll();
foreach($assets as &$asset){$asset['origin']=resource_origin($asset);$meta=json_decode((string)($asset['provenance']??''),true);if(is_string($meta['display_title']??null)&&$meta['display_title']!=='')$asset['original_name']=$meta['display_title'];unset($asset['provenance'],$asset['source_provider']);}unset($asset);
if(isset($_GET['library_refresh'])){header('Cache-Control: no-store');reel_json(200,['assets'=>$assets]);}
$allowed = array_map('intval', array_column($assets, 'id'));
$logoVariants=[];$imageIds=[];foreach($assets as $a)if(in_array($a['mime'],['image/png','image/jpeg'],true))$imageIds[]=(int)$a['id'];foreach(brand_profile($db,(int)$tenant,(int)$j['brand_id'])['logos']??[] as $l)if(in_array((int)($l['id']??0),$imageIds,true))$logoVariants[]=['id'=>(int)$l['id'],'usage'=>(string)($l['usage']??'Variante')];
$s = $db->prepare("SELECT id,text,language,created_at FROM voice_jobs WHERE tenant_id=? AND brand_id=? AND status='done' ORDER BY id DESC LIMIT 50");
$s->execute([$tenant, $j['brand_id']]);
$narrations = $s->fetchAll();
$q = $db->prepare("SELECT id,original_name FROM brand_resources WHERE tenant_id=? AND brand_id=? AND mime LIKE 'audio/%' ORDER BY id DESC");
$q->execute([$tenant,$j['brand_id']]); $audioResources=$q->fetchAll(); $audioIds=array_map('intval',array_column($audioResources,'id'));
$voiceIds = array_map('intval', array_column($narrations, 'id'));

// ---------- private narration job status
if(isset($_GET['personal_voice_jobs'])){header('Cache-Control: no-store');reel_json(200,['jobs'=>reel_voice_list($db,(int)$tenant,(int)$j['brand_id'],$id)]);}

if(isset($_GET['scene_video_jobs'])){
 header('Cache-Control: no-store');
 $q=$db->prepare("SELECT m.id,m.status,m.resource_id,m.reference_resource_id,r.original_name FROM media_generation m LEFT JOIN brand_resources r ON r.id=m.resource_id AND r.tenant_id=m.tenant_id AND r.brand_id=m.brand_id WHERE m.tenant_id=? AND m.brand_id=? AND m.kind='video' AND m.engine_route<>'runway-gen45' ORDER BY m.id DESC LIMIT 10");
 $q->execute([$tenant,$j['brand_id']]);reel_json(200,['jobs'=>$q->fetchAll(PDO::FETCH_ASSOC)]);
}
// Extract only the selected source segment for browser audio mixing, never a paid inference request.
if(isset($_GET['clip_audio'])){
    require_once __DIR__.'/../src/MediaTools.php';
    $clip=(int)$_GET['clip_audio'];$start=filter_var($_GET['start']??0,FILTER_VALIDATE_FLOAT);$duration=filter_var($_GET['duration']??0,FILTER_VALIDATE_FLOAT);
    if($start===false||$duration===false||!is_finite($start)||!is_finite($duration)||$start<0||$start>3600||$duration<0.1||$duration>120)reel_json(400,['error'=>'Segmento no válido']);
    $q=$db->prepare("SELECT filename FROM brand_resources WHERE tenant_id=? AND brand_id=? AND id=? AND mime='video/mp4'");$q->execute([$tenant,$j['brand_id'],$clip]);$name=$q->fetchColumn();
    if(!$name||!preg_match('/^[a-f0-9]{48}$/D',$name)||!is_file($source=asset_root().'/'.$name))reel_json(404,['error'=>'Clip no disponible']);
    session_write_close();$cfg=studio_config();$tmp=null;$lock=null;
    try{
       $lock=fopen(asset_root().'/.clip-audio-'.(int)$tenant,'c');if(!$lock||!flock($lock,LOCK_EX|LOCK_NB))throw new RuntimeException('Extracción ocupada');
       $info=media_streams($cfg['ffprobe_binary']??'/usr/bin/ffprobe',$source);
       if(!$info['audio']||$start>=$info['duration']){http_response_code(204);}else{
         $tmp=tempnam(asset_root(),'clip-audio-');if(!$tmp)throw new RuntimeException('Sin almacenamiento temporal');
         media_ffmpeg($cfg['ffmpeg_binary']??'/usr/bin/ffmpeg',['-ss',(string)$start,'-i',$source,'-t',(string)$duration,'-map','0:a:0','-vn','-ac','2','-ar','44100','-c:a','pcm_s16le','-f','wav',$tmp],60);
         if(filesize($tmp)<=44){http_response_code(204);}else{header('Content-Type: audio/wav');header('Content-Length: '.filesize($tmp));header('Cache-Control: private, no-store');header('X-Content-Type-Options: nosniff');readfile($tmp);}
       }
    }catch(Throwable $e){http_response_code(503);header('Content-Type: application/json');echo json_encode(['error'=>'No se pudo extraer el audio. Comprueba FFmpeg y el clip.']);}
    finally{if($tmp&&is_file($tmp))@unlink($tmp);if(is_resource($lock))fclose($lock);}exit;
}
// ---------- audio streaming
if (isset($_GET['audio'])) {
    $kind = $_GET['audio'] === 'music' ? 'music' : 'narration';
    $voice = (int)($_GET['voice'] ?? 0);
    if ($voice) {
        if (!in_array($voice, $voiceIds, true)) { http_response_code(404); exit; }
        $q = $db->prepare("SELECT output_file f, output_mime m FROM voice_jobs WHERE id=? AND tenant_id=?");
        $q->execute([$voice, $tenant]);
        $row = $q->fetch(); $dir = voice_root().'/generated';
    } else {
        $q = $db->prepare('SELECT filename f, mime m FROM project_audio WHERE job_id=? AND tenant_id=? AND kind=?');
        $q->execute([$id, $tenant, $kind]);
        $row = $q->fetch(); $dir = $audioDir;
    }
    if (!$row || !preg_match('/^[a-f0-9]{48}$/D', (string)$row['f']) || !is_file($p = $dir.'/'.$row['f'])) { http_response_code(404); exit; }
    header('Content-Type: '.$row['m']); header('Content-Length: '.filesize($p)); header('Cache-Control: private, max-age=300');
    readfile($p); exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals($csrf, (string)($_POST['csrf'] ?? ''))) reel_json(403, ['error' => 'Sesión caducada: recarga la página']);
    if (!$canEdit) reel_json(403, ['error' => 'Tu rol solo permite ver este proyecto']);
    $action = (string)($_POST['action'] ?? 'save');
    try {
        if($action==='piper_voice'){if(!is_string($_POST['script']??null)||!is_string($_POST['voice']??null))throw new InvalidArgumentException('Guion o voz no válidos.');$r=talking_reel_piper($db,studio_config(),(int)$tenant,(int)$j['brand_id'],$uid,$_POST['script'],$_POST['voice']);reel_json(200,['resource'=>$r]);}
        if($action==='personal_voice'){if(!is_string($_POST['script']??null))throw new InvalidArgumentException('Text no vàlid');$speed=filter_var($_POST['speed']??1,FILTER_VALIDATE_FLOAT);if($speed===false)throw new InvalidArgumentException('Velocitat no vàlida');$request=reel_voice_enqueue($db,(int)$tenant,(int)$j['brand_id'],$id,$uid,$_POST['script'],(float)$speed);reel_json(202,['request'=>$request]);}
        if($action==='scene_video'){
            if(($_POST['consent']??'')!=='yes'||!is_string($_POST['prompt']??null))throw new InvalidArgumentException('Confirma los derechos y describe el movimiento.');
            $reference=(int)($_POST['reference']??0);
            $q=$db->prepare("SELECT id,original_name,source_provider,source_license,source_author,source_url,provenance FROM brand_resources WHERE tenant_id=? AND brand_id=? AND id=? AND mime IN ('image/jpeg','image/png')");
            $q->execute([$tenant,$j['brand_id'],$reference]);$source=$q->fetch();if(!$source)throw new InvalidArgumentException('Selecciona una imagen de esta marca.');
            studio_license_assert_sources([studio_license_resource($source)]);
            $c=studio_config();$routes=array_filter(media_generation_routes($c),fn($r)=>$r['kind']==='video'&&!empty($r['reference']));
            if(!$routes)throw new InvalidArgumentException('No hay motor propio de imagen a vídeo configurado. No se utilizará un proveedor de pago.');
            $profile=$_POST['quality']??'quality';if(!is_string($profile)||!in_array($profile,['economy','balanced','quality'],true))throw new InvalidArgumentException('Perfil de generación no válido.');
            $choice=creative_route_select($routes,'video',true,$profile);if(!isset($routes[$choice]))throw new InvalidArgumentException('Ruta de vídeo no disponible.');
            $camera=$_POST['camera']??'locked';$framing=$_POST['framing']??'auto';
            if(!is_string($camera)||!is_string($framing))throw new InvalidArgumentException('Dirección de cámara no válida.');
            $prompt=cinematic_motion_prompt($_POST['prompt'],$camera,$framing);
            $request=media_generation_enqueue($db,(int)$tenant,(int)$j['brand_id'],'video',$prompt,$c,substr($choice,6),$reference);
            audit($db,$uid,(int)$tenant,'reel.scene_video','media_generation:'.$request,['project'=>$id,'reference'=>$reference,'route'=>$choice,'quality'=>$profile,'camera'=>$camera,'framing'=>$framing]);reel_json(202,['request'=>$request,'route'=>$routes[$choice]['label']??$choice]);
        }
        if ($action === 'audio') {
            $kind = ($_POST['kind'] ?? '') === 'music' ? 'music' : 'narration';
            $f = $_FILES['audio'] ?? [];
            if (($f['error'] ?? 1) !== UPLOAD_ERR_OK || !is_uploaded_file($f['tmp_name'])) throw new InvalidArgumentException('No se recibió el audio');
            $size = filesize($f['tmp_name']);
            $mime = (new finfo(FILEINFO_MIME_TYPE))->file($f['tmp_name']);
            if (!$size || $size > 20 * 1024 * 1024) throw new InvalidArgumentException('El audio no puede superar 20 MB');
            if (!in_array($mime, ['audio/mpeg', 'audio/wav', 'audio/x-wav', 'audio/mp4', 'audio/x-m4a', 'audio/webm', 'video/webm', 'audio/ogg', 'application/ogg', 'audio/aac'], true)) throw new InvalidArgumentException('Formato de audio no admitido');
            if (!is_dir($audioDir) && !mkdir($audioDir, 0700, true)) throw new RuntimeException('Almacenamiento no disponible');
            $name = bin2hex(random_bytes(24));
            if (!move_uploaded_file($f['tmp_name'], $audioDir.'/'.$name)) throw new RuntimeException('No se pudo guardar');
            $db->beginTransaction();
            $q = $db->prepare('SELECT filename FROM project_audio WHERE job_id=? AND tenant_id=? AND kind=? FOR UPDATE');
            $q->execute([$id, $tenant, $kind]);
            $old = $q->fetchColumn();
            $db->prepare('INSERT INTO project_audio(tenant_id,job_id,kind,filename,mime,bytes) VALUES(?,?,?,?,?,?) ON DUPLICATE KEY UPDATE filename=VALUES(filename),mime=VALUES(mime),bytes=VALUES(bytes)')
                ->execute([$tenant, $id, $kind, $name, $mime, $size]);
            $db->commit();
            if ($old && preg_match('/^[a-f0-9]{48}$/D', $old)) @unlink($audioDir.'/'.$old);
            reel_json(200, ['ok' => true, 'kind' => $kind]);
        }
        if ($action === 'audio_delete') {
            $kind = ($_POST['kind'] ?? '') === 'music' ? 'music' : 'narration';
            $q = $db->prepare('SELECT filename FROM project_audio WHERE job_id=? AND tenant_id=? AND kind=?');
            $q->execute([$id, $tenant, $kind]);
            if ($old = $q->fetchColumn()) {
                $db->prepare('DELETE FROM project_audio WHERE job_id=? AND tenant_id=? AND kind=?')->execute([$id, $tenant, $kind]);
                if (preg_match('/^[a-f0-9]{48}$/D', $old)) @unlink($audioDir.'/'.$old);
            }
            reel_json(200, ['ok' => true]);
        }
        if (strlen((string)($_POST['document'] ?? '')) > 400000) throw new InvalidArgumentException('Proyecto demasiado grande');
        $doc = creative_project(json_decode((string)$_POST['document'], true, 512, JSON_THROW_ON_ERROR), $allowed, $voiceIds, $audioIds);
        foreach($doc['scenes'] as $scene)if(!empty($scene['logoResource'])&&!in_array((int)$scene['logoResource'],$imageIds,true))throw new InvalidArgumentException('El logotipo de escena debe ser una imagen de la marca');
        $videoIds=array_map('intval',array_column(array_filter($assets,static fn($a)=>$a['mime']==='video/mp4'),'id'));
        foreach($doc['scenes'] as $scene){$used=[];foreach($scene['overlays'] as $layer){$rid=(int)$layer['asset'];if(in_array($rid,$videoIds,true)){if($rid===(int)$scene['asset']||isset($used[$rid]))throw new InvalidArgumentException('No repitas el mismo vídeo en varias capas de una escena');$used[$rid]=true;}elseif(!in_array($rid,$imageIds,true))throw new InvalidArgumentException('Capa no disponible para esta marca');}}
        $db->beginTransaction();
        $db->prepare('SELECT id FROM jobs WHERE id=? AND tenant_id=? FOR UPDATE')->execute([$id, $tenant]);
        $q = $db->prepare('SELECT revision FROM creative_projects WHERE job_id=? AND tenant_id=? FOR UPDATE');
        $q->execute([$id, $tenant]);
        $current = (int)$q->fetchColumn();
        if ($current !== (int)($_POST['revision'] ?? -1)) throw new InvalidArgumentException('Otra persona ha guardado cambios en este vídeo. Recarga para ver la última versión.');
        $db->prepare('INSERT INTO creative_projects(job_id,tenant_id,document,revision) VALUES(?,?,?,1) ON DUPLICATE KEY UPDATE document=VALUES(document),revision=revision+1')
            ->execute([$id, $tenant, json_encode($doc, JSON_THROW_ON_ERROR)]);
        if (isset($_POST['title']) && $j['status'] === 'manual') {
            $title = trim((string)$_POST['title']);
            if ($title !== '' && mb_strlen($title) <= 200) $db->prepare('UPDATE jobs SET brief=? WHERE id=? AND tenant_id=?')->execute([$title, $id, $tenant]);
        }
        $db->commit();
        reel_json(200, ['revision' => $current + 1]);
    } catch (InvalidArgumentException | JsonException $e) {
        if ($db->inTransaction()) $db->rollBack();
        reel_json(400, ['error' => $e->getMessage()]);
    } catch (Throwable $e) {
        if ($db->inTransaction()) $db->rollBack();
        error_log('reel.php: '.$e->getMessage());
        reel_json(500, ['error' => 'No se pudo guardar. Inténtalo de nuevo.']);
    }
}

$s = $db->prepare('SELECT document,revision FROM creative_projects WHERE job_id=? AND tenant_id=?');
$s->execute([$id, $tenant]);
$saved = $s->fetch();
$r = json_decode($j['results'], true) ?: [];
if ($saved) {
    $doc = creative_project(json_decode($saved['document'], true), $allowed, $voiceIds, $audioIds);
} else {
    // Import the producer's actual scene assignments into the editable timeline.
    $q = $db->prepare('SELECT a.scene_index,a.resource_id FROM orch_scene_assets a JOIN orch_runs o ON o.id=a.run_id AND o.tenant_id=a.tenant_id JOIN brand_resources b ON b.id=a.resource_id AND b.tenant_id=o.tenant_id AND b.brand_id=o.brand_id WHERE o.job_id=? AND o.tenant_id=? AND o.brand_id=?');
    $q->execute([$id,$tenant,$j['brand_id']]);
    $sceneAssets=[];
    foreach($q->fetchAll(PDO::FETCH_ASSOC) as $a){
        $resource=(int)$a['resource_id'];
        if(in_array($resource,$allowed,true))$sceneAssets[(int)$a['scene_index']]=$resource;
    }
    $fromScript=[];
    foreach(array_values($r['media']['scenes'] ?? $r['script']['scenes'] ?? []) as $i=>$sc){
        if(!is_array($sc))continue;
        $fromScript[]=['text'=>(string)($sc['narration']??''),'visual'=>(string)($sc['visual']??''),'duration'=>min(30,max(1,(float)($sc['duration_seconds']??4))),'asset'=>$sceneAssets[$i]??0,'motion'=>'none','transition'=>'cut'];
    }
    $doc = creative_project(['scenes' => $fromScript ?: [['duration' => 3, 'text' => '', 'textStyle' => 'title', 'textPos' => 'middle']]], $allowed, $voiceIds, $audioIds);
}
$q = $db->prepare('SELECT kind FROM project_audio WHERE job_id=? AND tenant_id=?');
$q->execute([$id, $tenant]);
$uploadedAudio = $q->fetchAll(PDO::FETCH_COLUMN);
require_once __DIR__.'/../src/SocialPreviewIdentity.php';
$kit = brand_kit($db, $tenant, (int)$j['brand_id']);
if(!$saved||!array_key_exists('caption',json_decode($saved['document']??'{}',true)?:[]))$doc['caption']=(string)($r['copy']['caption']??'');
$piperReady=false;try{$piperReady=$canEdit&&speech_service()!==null;}catch(Throwable){}
$personalVoice=$canEdit?personal_voice_status($db,(int)$tenant,$uid):['ok'=>false,'reason'=>'Accés de lectura'];
require_once __DIR__.'/../src/I18n.php';
$editorLabels=[];foreach(['select','cancel','montage','collage','pick','count','metadata','invalid','limit','changed','audio','done','replace','collageDone','safe'] as $key)$editorLabels[$key]=studio_translate('editor.selection.'.$key);
$payload = ['editorLabels'=>$editorLabels,'logoVariants'=>$logoVariants,'personalVoice'=>$personalVoice,'job' => $id, 'brand'=>(int)$j['brand_id'], 'csrf' => $csrf, 'revision' => (int)($saved['revision'] ?? 0), 'document' => $doc, 'assets' => $assets, 'narrations' => $narrations, 'audioResources'=>$audioResources,
    'uploadedAudio' => $uploadedAudio, 'kit' => $kit, 'fonts' => studio_fonts_for_js(), 'canEdit' => $canEdit, 'manual' => $j['status'] === 'manual',
    'socialAccounts'=>social_preview_accounts(brand_profile($db,$tenant,(int)$j['brand_id']),(string)($kit['name']??'Tu marca')),'previewProfiles'=>studio_social_preview_profiles(), 'title' => $j['brief'], 'caption' => (string)($r['copy']['caption'] ?? ''), 'conversion' => (bool)(studio_config()['allow_media_conversion'] ?? false)];
?><!doctype html><html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Video Studio · <?= h(mb_strimwidth($j['brief'], 0, 40, '…')) ?></title>
<link rel="stylesheet" href="style.css"><link rel="stylesheet" href="studio.css?v=5"><link rel="stylesheet" href="workspace.css?v=1"><link rel="stylesheet" href="reel.css?v=12"><link rel="stylesheet" href="identity.css?v=10">
<script src="studio.js?v=24" defer></script><script src="mic.js" defer></script><link rel="stylesheet" href="social-preview.css?v=20261225identity"><script src="social-preview.js?v=20261225identity" defer></script><script src="quick-editor.js?v=1" defer></script><script src="reel-encoder.js?v=2" defer></script><script src="reel-edit-core.js?v=2" defer></script><script src="reel.js?v=20261225identity3" defer></script><link rel="stylesheet" href="creative-polish.css?v=1"><link rel="stylesheet" href="quick-editor.css?v=20261217"><link rel="stylesheet" href="editor-chrome.css?v=1"></head>
<body><main class="video-app"><?= auth_banner($db) ?>
<script type="application/json" id="project-data"><?= json_encode($payload, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) ?></script>
<header class="video-top">
 <a href="reel.php" class="back">← Vídeos</a><?php if($campaignOrigin):?><a href="<?=h(agency_campaign_url($campaignOrigin))?>" class="back">Volver a campaña</a><?php endif;?>
 <input id="title" maxlength="200" aria-label="Título del vídeo" value="<?= h($j['brief']) ?>" <?= $j['status'] === 'manual' && $canEdit ? '' : 'readonly' ?>>
 <span id="save-state" role="status">Sin cambios</span>
 <button id="undo" title="Deshacer (Ctrl+Z)" aria-label="Deshacer">↶</button><button id="redo" title="Rehacer (Ctrl+Shift+Z)" aria-label="Rehacer">↷</button>
 <button id="save" class="secondary">Guardar</button>
 <button id="render" class="primary">Exportar vídeo</button><button id="go-publish" class="secondary">Revisar y programar</button>
</header>
<div class="video-body">
 <section class="video-stage">
  <div class="player"><canvas id="reel" width="720" height="1280" aria-label="Vista previa del vídeo; admite arrastrar recursos de la biblioteca"></canvas></div>
  <button type="button" id="reel-social-preview">Vista en redes</button><div class="transport"><button id="play" aria-label="Reproducir">▶</button><input id="scrub" type="range" min="0" max="1000" value="0" aria-label="Posición"><span id="clock">0:00 / 0:00</span></div>
  <div class="timeline-controls"><button id="split-scene">Dividir</button><button id="move-left">← Escena</button><button id="move-right">Escena →</button><label>Zoom <input id="timeline-zoom" type="range" min="1" max="4" step="0.5" value="1"></label></div><div class="timeline-scroll"><div id="timeline-ruler" class="timeline-ruler"></div><div class="timeline" id="timeline" aria-label="Escenas"></div><div id="audio-lanes"></div></div>
  <div class="timeline-actions"><?php if($canEdit):?><a class="creative-link" href="avatar-live.php?project=<?=$id?>&amp;brand=<?=(int)$j['brand_id']?>" title="Guarda el vídeo antes de abrir el estudio de avatares">+ Avatar con voz catalana</a><?php endif;?><a class="creative-link" href="social-resources.php" target="_blank" rel="noopener noreferrer">Recursos de redes ↗</a> <a class="creative-link" href="sticker-lab.php" target="_blank" rel="noopener">Crear recursos ↗</a><button id="add-scene">+ Escena</button><button id="dup-scene">Duplicar</button><button id="del-scene">Eliminar</button>
   <label>Plantilla <select id="template"><option value="">Elegir…</option><option value="hook">Gancho + 3 consejos</option><option value="producto">Presentación de producto</option><option value="historia">Storytelling</option><option value="antesdespues">Antes y después</option><option value="evento">Anuncio de evento</option><option value="testimonio">Cita / opinión real</option></select></label></div>
  <p id="status" role="status"></p>
 </section>
 <aside class="video-panel">
  <nav class="tabs" role="tablist"><button data-tab="scene" class="active">Escena</button><button data-tab="audio">Audio</button><button data-tab="generation">Animar</button><button data-tab="project">Proyecto</button></nav>
  <section data-pane="scene" class="pane"></section>
  <section data-pane="audio" class="pane" hidden>
   <h3>Narración</h3><p><a href="talking-reel.php?brand=<?=(int)$j['brand_id']?>">Grabar un nuevo reel con cámara y teleprompter</a></p>
   <div class="reel-personal-voice"><strong>Veu Eveliax · català</strong><p class="hint">Convierte un guion en una locución con la voz autorizada de Evelia. La síntesis se procesa en el servidor privado, sin activar GPU facturable.</p>
   <?php if($personalVoice['ok']):?><label>Guió de la locució<textarea id="personal-script" maxlength="500" rows="4" placeholder="Escriu aquí el guió en català…"><?=h(mb_substr($doc['script']??'',0,500))?></textarea></label><button type="button" class="secondary" id="personal-from-scenes">Copiar textos de las escenas</button><label>Velocitat<select id="personal-speed"><option value="0.9">Pausada</option><option value="1" selected>Natural</option><option value="1.1">Àgil</option></select></label><button type="button" id="personal-generate">Generar locució</button><?php else:?><p class="hint"><?=h($personalVoice['reason'])?></p><?php endif;?>
   <button type="button" class="secondary" id="personal-refresh">Actualizar locuciones</button><div id="personal-requests" aria-live="polite"></div></div>
   <details class="reel-personal-voice"><summary>Voces catalanas genéricas · Ona y Pau</summary><p class="hint">Ona y Pau son voces sintéticas distintas de la tuya. Servicio CPU privado, sin pago por generación. Se guarda el motor y perfil realmente devuelto por el servicio: revisa la atribución.</p><?php if($piperReady):?><label>Texto en català<textarea id="piper-script" maxlength="500" rows="4"><?=h(mb_substr($doc['script']??'',0,500))?></textarea></label><label>Voz<select id="piper-voice"><option value="ca-ona">Ona · femenina</option><option value="ca-pau">Pau · masculina</option></select></label><button type="button" id="piper-generate">Generar locución de prueba</button><div id="piper-result" aria-live="polite"></div><?php else:?><p class="hint">Piper no está configurado. No se usará una voz alternativa ni un servicio de pago.</p><?php endif;?></details>
   <p class="hint">Graba tu voz aquí (por ejemplo en catalán, con tu acento), sube un audio o usa una narración de Voice Studio. Se guarda con el proyecto.</p>
   <div id="mic" class="mic-controls"><button type="button" data-record>● Grabar narración</button><button type="button" data-stop disabled>■ Detener</button><audio controls hidden></audio><span role="status"></span></div>
   <button id="save-recording" hidden>Guardar grabación en el proyecto</button>
   <label>Subir narración<input type="file" id="narration-file" accept="audio/*"></label>
   <label>Narración de Voice Studio<select id="voice-narration"><option value="">—</option></select></label>
   <label>Narración de biblioteca<select id="library-narration"><option value="">—</option></select></label><div id="narration-current" class="hint"></div>
   <button id="fit-narration" class="secondary">Ajustar duraciones a la narración</button>
   <label>Volumen de narración<input id="narration-volume" type="range" min="0" max="1" step="0.05"></label>
   <h3>Música</h3><p class="hint">Audio propio o con licencia para la red de destino. Las pistas y efectos nativos pueden requerir el acabado en la aplicación oficial.</p><div class="timeline-actions"><a class="creative-link" href="music.php" target="_blank" rel="noopener noreferrer">Crear música original ↗</a><a class="creative-link" href="sound.php" target="_blank" rel="noopener noreferrer">Efectos y ambientes ↗</a><a class="creative-link" href="social-resources.php" target="_blank" rel="noopener noreferrer">Catálogos y licencias ↗</a></div>
   <p class="hint">Usa solo música con licencia para redes sociales.</p>
   <label>Subir música<input type="file" id="music-file" accept="audio/*"></label>
   <label>Música de biblioteca<select id="library-music"><option value="">—</option></select></label><div id="music-current" class="hint"></div>
   <label>Volumen de la música <input id="music-volume" type="range" min="0" max="1" step="0.05"></label><section class="reel-effects"><h3>Efectos de sonido</h3><p class="hint">Añade sonidos de la biblioteca en el instante del cursor. Ajusta el inicio, recorte, duración y volumen independientemente de la música y la narración.</p><label>Audio de biblioteca<select id="effect-resource"><option value="">Selecciona un sonido</option></select></label><button type="button" class="secondary" id="effect-add">＋ Añadir efecto en el cursor</button><div id="effect-list"></div><a href="resources.php?brand=<?=(int)$j['brand_id']?>" target="_blank" rel="noopener">Subir más sonidos a la biblioteca ↗</a></section>
  </section>
  <section data-pane="generation" class="pane" hidden>
   <h3>Dirección de escena neuronal</h3><p class="hint">Describe lo que sucede dentro de la escena y elige cámara y encuadre. El motor propio interpreta estas instrucciones; no son controles físicos exactos. El original se conserva y no se activa ningún proveedor facturable.</p>
   <p id="scene-video-source" class="hint"></p><label>Acción del sujeto<textarea id="scene-motion-prompt" rows="3" maxlength="1000" placeholder="La persona abre el cuaderno y empieza a escribir…"></textarea></label><label>Movimiento de cámara<select id="scene-camera"><?php foreach(cinematic_camera_options() as $key=>$option):?><option value="<?=h($key)?>"><?=h($option[0])?></option><?php endforeach;?></select></label><label>Encuadre<select id="scene-framing"><?php foreach(cinematic_framing_options() as $key=>$option):?><option value="<?=h($key)?>"><?=h($option[0])?></option><?php endforeach;?></select></label><label>Perfil del motor<select id="scene-quality"><option value="quality">Máxima calidad disponible</option><option value="balanced">Equilibrado</option><option value="economy">Más rápido</option></select></label>
   <label class="check"><input type="checkbox" id="scene-video-consent"> Tengo autorización para procesar esta imagen.</label>
   <button id="scene-video-generate" type="button">Generar clip</button><button id="scene-video-refresh" type="button" class="secondary">Consultar resultados</button><div id="scene-video-jobs" aria-live="polite"></div>
  </section>
  <section data-pane="project" class="pane" hidden>
   <label>Formato<select id="aspect"><option value="9:16">Reel / Story (9:16)</option><option value="4:5">Feed vertical (4:5)</option><option value="16:9">Horizontal (16:9)</option><option value="1:1">Cuadrado (1:1)</option></select></label>
   <label class="check"><input type="checkbox" id="subtitles"> Mostrar textos en pantalla</label>
   <label class="check"><input type="checkbox" id="logo"> Logo de la marca en la esquina</label>
   <p class="hint"><a href="brand.php">Editar colores, tipografías y logo de la marca</a></p>
   <h3>Texto y destino</h3><p class="hint">Este texto acompaña al vídeo en la red social. Los textos que aparecen dentro del vídeo se editan en cada escena.</p><label>Red de destino<select id="export-platform"><option value="instagram">Instagram</option><option value="facebook">Facebook</option><option value="tiktok">TikTok</option><option value="linkedin">LinkedIn</option></select></label><p class="hint" id="network-note"></p>
   <label>Texto de la publicación<textarea id="export-caption" maxlength="2200" rows="5"></textarea></label>
   <p id="publish-status" class="hint" role="status" aria-live="polite">Al preparar la publicación se renderiza y adjunta el vídeo automáticamente, sin descargarlo.</p><button id="draft-export" <?=$canEdit?'':'disabled'?>>Preparar y revisar publicación</button>
   <a id="draft-link" href="publications.php" hidden>Continuar publicación</a>
   <a class="button secondary" href="subtitles.php?id=<?= $id ?>">Descargar subtítulos (SRT)</a>
  </section>
 </aside>
</div>
</main></body></html>
