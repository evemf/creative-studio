<?php
declare(strict_types=1);
require __DIR__.'/../src/core.php';
require_once __DIR__.'/../src/DesignProposals.php';
session_boot();
header("Content-Security-Policy: default-src 'self'; img-src 'self' blob: data:; frame-ancestors 'none'; form-action 'self'; base-uri 'none'");
$db = db();
$ctx = auth_require_role($db, 'editor');
$tenant = (int)$ctx['tenant'];
$uid = (int)$ctx['user']['id'];
$config = studio_config();
$csrf = $_SESSION['csrf'] ??= bin2hex(random_bytes(32));
$q = $db->prepare('SELECT id,name FROM brands WHERE tenant_id=? AND '.workspace_public_brand_sql().' ORDER BY name');
$q->execute([$tenant]);
$brands = $q->fetchAll();
$seed = []; $seedBrand = (int)($_GET['brand']??0);
if(!in_array($seedBrand,array_map('intval',array_column($brands,'id')),true))$seedBrand=0;
if($seedBrand&&!empty($_GET['photo'])){$s=$db->prepare("SELECT id FROM brand_resources WHERE tenant_id=? AND brand_id=? AND id=? AND mime IN ('image/jpeg','image/png')");$s->execute([$tenant,$seedBrand,(int)$_GET['photo']]);if($photo=$s->fetchColumn())$seed['image_id']=(int)$photo;}
if (isset($_GET['campaign'], $_GET['piece'])) {
    require_once __DIR__.'/../src/Campaigns.php';
    $q = $db->prepare('SELECT brand_id,results FROM jobs WHERE id=? AND tenant_id=?');
    $q->execute([(int)$_GET['campaign'],$tenant]); $job = $q->fetch();
    if($job&&!brand_access_allows((int)$job['brand_id'],'editor')){http_response_code(403);exit('Permiso insuficiente');}
    $seed = $job ? (campaign_edit_items($db,$tenant,(int)$_GET['campaign'],json_decode($job['results'],true)?:[])[(int)$_GET['piece']]??[]) : [];
    if (!$seed) { http_response_code(404); exit('Propuesta no disponible'); }
    $seedBrand = (int)$job['brand_id'];
}
$starter=null;$starterTarget=null;
if(is_string($_GET['starter']??null)){
 require_once __DIR__.'/../src/StarterProposals.php';
 try{$starter=starter_proposal($_GET['starter']);}catch(InvalidArgumentException $e){http_response_code(404);exit('Idea no disponible');}
 $starterKind=studio_proposal_kind($starter['kind'],$starter['platform']);$starterTarget=is_string($_GET['network']??null)?$_GET['network']:$starter['platform'];if(!in_array($starterTarget,studio_proposal_networks($starterKind),true))$starterTarget=studio_proposal_networks($starterKind)[0];
 if($starterKind==='reel'){header('Location: assistant.php?'.http_build_query(['starter'=>$_GET['starter'],'brand'=>$seedBrand,'network'=>$starterTarget]).'#creative-composer');exit;}
 $seed=array_replace($seed,['title'=>$starter['title'],'caption'=>$starter['caption'],'type'=>$starterKind,'slides'=>array_map(fn($p)=>['text'=>$p],$starter['points']??[])]);
}
$seedPoints=[];
foreach($seed['slides']??[] as $slide){if(is_array($slide)&&is_string($slide['text']??null)&&trim($slide['text'])!=='')$seedPoints[]=mb_substr(trim($slide['text']),0,140);}
$seedPoints=array_slice($seedPoints,0,8);
$seedType=strtolower((string)($seed['type']??''));
$seedPiece=in_array($seedType,['carousel','carrusel'],true)&&count($seedPoints)>=2?'educational':'post';
$seedFormat=in_array($seedType,['carousel','carrusel'],true)?'carousel':(in_array($seedType,['story','reel'],true)?'story':'portrait');
if($starterTarget!==null)$seedFormat=studio_network_format($starterTarget,studio_proposal_format($starterKind,$starterTarget,$seedFormat));
$error = '';
$notice = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        if (!hash_equals($csrf, (string)($_POST['csrf'] ?? ''))) throw new InvalidArgumentException('Sesión caducada: recarga la página');
        $action = (string)($_POST['action'] ?? 'create');
        if ($action === 'create') {
            $input=$_POST;$input['format']=studio_network_format((string)($input['platform']??'instagram'),(string)($input['format']??'portrait'));$id = design_brief_create($db, $config, $tenant, (int)($_POST['brand'] ?? 0), $uid, $input);
            studio_local_redirect('graphic-create.php',['brief'=>(int)$id]);
        }
        if ($action === 'more') {
            $s = $db->prepare('SELECT brand_id, brief, variation FROM design_briefs WHERE id=? AND tenant_id=?');
            $s->execute([(int)$_POST['brief'], $tenant]);
            $b = $s->fetch() ?: throw new InvalidArgumentException('Encargo no disponible');if(!brand_access_allows((int)$b['brand_id'],'editor'))throw new InvalidArgumentException('Encargo no disponible');
            $input = json_decode($b['brief'], true);
            $input['points'] = implode("\n", $input['points']);
            $id = design_brief_create($db, $config, $tenant, (int)$b['brand_id'], $uid, $input, (int)$b['variation'] + 1);
            if (is_array($input['source_material'] ?? null)) { require_once __DIR__.'/../src/SourceTransform.php'; source_transform_attach_design($db, $tenant, $id, $input['source_material']); }
            studio_local_redirect('graphic-create.php',['brief'=>(int)$id]);
        }
        $proposal = (int)($_POST['proposal'] ?? 0);
        if ($action === 'edit') { $pub = design_proposal_choose($db, $config, $tenant, $uid, $proposal); header('Location: design.php?id='.$pub); exit; }
        if ($action === 'adapt') { $pub = design_proposal_choose($db, $config, $tenant, $uid, $proposal, (string)($_POST['format'] ?? '')); header('Location: design.php?id='.$pub); exit; }
        if ($action === 'publish') {
            $pub = design_proposal_choose($db, $config, $tenant, $uid, $proposal);
            design_publication_export($db, $tenant, $uid, $pub, !empty($_POST['force']));
            header('Location: publish-review.php?id='.$pub); exit;
        }
        throw new InvalidArgumentException('Acción no válida');
    } catch (DomainException $e) {
        $q = json_decode($e->getMessage(), true);
        $error = 'La revisión ha encontrado problemas que conviene corregir antes de publicar: '.implode(' ', array_map(fn($i) => $i['message'], array_filter($q['issues'] ?? [], fn($i) => $i['level'] === 'error'))).' Ábrela en el editor o usa «Publicar igualmente».';
    } catch (InvalidArgumentException | RuntimeException $e) {
        $error = $e->getMessage();
    } catch (Throwable $e) {
        error_log('graphic-create: '.$e->getMessage());
        $error = 'No se pudo completar la acción. Inténtalo de nuevo.';
    }
}

$briefId = (int)($_GET['brief'] ?? 0);
$ready = (int)($_GET['ready'] ?? 0);
$brief = null; $proposals = [];
if ($briefId) {
    $s = $db->prepare('SELECT b.*, br.name brand_name FROM design_briefs b JOIN brands br ON br.id=b.brand_id AND br.tenant_id=b.tenant_id WHERE b.id=? AND b.tenant_id=?'.brand_access_sql('br'));
    $s->execute([$briefId, $tenant]);
    $brief = $s->fetch() ?: null;
    if ($brief) {
        $s = $db->prepare('SELECT * FROM design_proposals WHERE brief_id=? AND tenant_id=? ORDER BY position');
        $s->execute([$briefId, $tenant]);
        $proposals = $s->fetchAll();
    }
}
$readyInfo = $ready ? design_instagram_ready($db, $tenant, $ready) : null;
$engine = design_engine_available($db, $config);
$s = $db->prepare("SELECT id, brand_id, original_name FROM brand_resources WHERE tenant_id=? AND mime IN ('image/jpeg','image/png') ORDER BY id DESC LIMIT 120");
$s->execute([$tenant]);
$photos = $s->fetchAll();
$s = $db->prepare('SELECT b.id, b.brief, b.created_at, br.name FROM design_briefs b JOIN brands br ON br.id=b.brand_id AND br.tenant_id=b.tenant_id WHERE b.tenant_id=?'.brand_access_sql('br').' ORDER BY b.id DESC LIMIT 8');
$s->execute([$tenant]);
$recent = $s->fetchAll();
$v = (string)filemtime(__FILE__);
?><!doctype html><html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Estudio gráfico · Encargo</title>
<link rel="stylesheet" href="fonts/fonts.css"><link rel="stylesheet" href="style.css"><link rel="stylesheet" href="studio.css"><link rel="stylesheet" href="identity.css?v=10"><link rel="stylesheet" href="graphic-create.css?v=<?= $v ?>">
<script src="studio.js?v=24" defer></script><script src="graphic-create.js?v=<?= $v ?>" defer></script><link rel="stylesheet" href="workspace-compact.css?v=1"></head>
<body><main class="gx">
<?= auth_banner($db) ?>
<header class="gx-head"><h1><?= $brief?'Variantes de diseño':'Estudio gráfico' ?></h1>
<nav class="gx-links"><a href="creative-packs.php">Colecciones creativas</a><a href="design.php">Mis diseños</a><a href="image-studio.php">Laboratorio de imagen</a><?php if ($ctx['user']['platform_admin']): ?><a href="image-engines.php">Motores de imagen</a><?php endif; ?></nav>
<p class="gx-engine <?= $engine ? 'on' : 'off' ?>" role="status"><?= $engine ? 'Motor de imágenes activo.' : 'Motor de imágenes no configurado. Diseño sin generación neuronal.' ?><?php if (!$engine && $ctx['user']['platform_admin']): ?> <a href="image-engines.php">Configurar</a><?php endif; ?></p></header>
<?php if ($error): ?><p class="gx-alert" role="alert"><?= h($error) ?></p><?php endif; ?>

<?php if ($readyInfo): ?>
<section class="gx-ready"><h2><?= $readyInfo['ready'] ? 'Composición exportada · revisa la red de destino' : 'Casi lista' ?></h2><ul><?php foreach ($readyInfo['checks'] as $c): ?><li class="<?= $c['ok'] ? 'ok' : 'ko' ?>"><?= h($c['label']) ?></li><?php endforeach; ?></ul>
<p><a class="gx-btn" href="journey.php?id=<?= $ready ?>">Revisar texto y programar</a> <a class="gx-btn ghost" href="design.php?id=<?= $ready ?>">Seguir editando</a></p></section>
<?php endif; ?>

<?php if ($brief): $b = json_decode($brief['brief'], true); ?>
<?php if(isset($b['campaign_origin']['job'],$b['campaign_origin']['piece'])):?><a class="gx-back" href="campaign.php?id=<?=(int)$b['campaign_origin']['job']?>#piece-<?=(int)$b['campaign_origin']['piece']?>">← Volver a la campaña</a><?php else:?><a class="gx-back" href="proposals.php?brand=<?=(int)$brief['brand_id']?>">← Volver a las ideas de contenido</a><?php endif;?><section class="gx-brief-summary"><div><p class="gx-variant-context">UNA IDEA · <?=count($proposals)?> <?=count($proposals)===1?'DISEÑO':'DISEÑOS'?></p><small><?= h($brief['brand_name']) ?> · <?= h(CD_PIECES[$b['piece']]) ?> · <?= h(CD_FORMATS[$b['format']]) ?></small><?php if(is_array($b['source_material']??null)):$sm=$b['source_material'];?><small class="gx-source-trace">Basado en tu texto · <?=h((string)($sm['mode_label']??''))?><?=!empty($sm['omitted_units'])?' · '.(int)$sm['omitted_units'].' frases no caben en 8 diapositivas: revísalas en el editor':''?></small><?php endif;?><h2><?= h($b['headline']) ?></h2></div>
<form method="post"><input type="hidden" name="csrf" value="<?= h($csrf) ?>"><input type="hidden" name="action" value="more"><input type="hidden" name="brief" value="<?= $briefId ?>"><button class="gx-btn ghost"><?=isset($b['pack_style'])?'Crear otra versión':'Generar otros tres diseños'?></button></form>
<?php if(isset($b['pack_style'])&&$b['pack_style']!=='newspaper'):?><a class="gx-btn ghost" href="creative-packs.php?brief=<?=$briefId?>">Convertir a reel u otro formato</a><?php endif;?><a class="gx-btn ghost" href="assistant.php?brand=<?=(int)$brief['brand_id']?>">Crear otra idea</a></section>
<p class="gx-variant-explanation">Estas composiciones comparten el mismo mensaje y formato. Elige la que más te guste, edítala o prepara su publicación.</p><section class="gx-gallery" aria-label="Variantes visuales de la misma idea" data-brief="<?= $briefId ?>">
<?php foreach ($proposals as $p): $m = json_decode($p['meta'], true); $doc = json_decode($p['document'], true); $q = $m['quality']; $readiness=design_readiness($q); ?>
<article class="gx-card" data-proposal="<?= (int)$p['id'] ?>" data-revision="<?= (int)$p['revision'] ?>">
 <div class="gx-preview"><img src="graphic-preview.php?proposal=<?= (int)$p['id'] ?>&amp;page=0&amp;r=<?= (int)$p['revision'] ?>" alt="Propuesta: <?= h($m['name']) ?>" loading="lazy" width="540" height="<?= (int)(540 * DESIGN_FORMATS[$doc['format']][1] / 1080) ?>">
 <?php if (count($doc['pages']) > 1): ?><div class="gx-pages"><?php foreach ($doc['pages'] as $i => $_): if ($i === 0) continue; ?><img src="graphic-preview.php?proposal=<?= (int)$p['id'] ?>&amp;page=<?= $i ?>&amp;w=180&amp;r=<?= (int)$p['revision'] ?>" alt="Página <?= $i + 1 ?>" loading="lazy" width="90"><?php endforeach; ?></div><?php endif; ?></div>
 <div class="gx-body"><p class="gx-tag"><?= h(['photo' => 'Fotografía', 'typography' => 'Tipografía', 'data' => 'Infografía', 'illustration' => 'Ilustración', 'product' => 'Publicidad'][$m['family']] ?? '') ?></p>
 <h3><?= h($m['name']) ?></h3>
 <p class="gx-score s<?= $q['score'] >= 90 ? 'a' : ($q['score'] >= 70 ? 'b' : 'c') ?>"><strong><?= (int)$q['score'] ?></strong>/100 · Revisión técnica</p><p role="status"><?=h($readiness['label'])?></p><?php if(!$readiness['publish']):?><p>Abre el editor para completar o sustituir las imágenes antes de preparar la publicación.</p><?php endif;?>
 <div class="gx-jobs" data-jobs="<?= h(json_encode(array_values($m['jobs'] ?? []))) ?>"><?php foreach ($m['job_errors'] ?? [] as $err): ?><p class="gx-warn"><?= h($err) ?></p><?php endforeach; ?></div>
 <details><summary>Revisión de diseño</summary><ul><?php foreach ($m['rationale'] as $r): ?><li><?= h($r) ?></li><?php endforeach; ?><?php foreach ($m['autofix'] as $r): ?><li class="fix">Corrección automática: <?= h($r) ?></li><?php endforeach; ?><?php foreach ($q['issues'] as $i): if ($i['level'] === 'info') continue; ?><li class="<?= h($i['level']) ?>"><?= h($i['message']) ?></li><?php endforeach; ?></ul>
 <p class="gx-swatches"><?php foreach (['bg', 'ink', 'accent', 'soft'] as $k): ?><span data-c="<?= h($m['palette'][$k]) ?>" title="<?= h($m['palette'][$k]) ?>"></span><?php endforeach; ?></p></details>
 <form method="post" class="gx-actions"><input type="hidden" name="csrf" value="<?= h($csrf) ?>"><input type="hidden" name="proposal" value="<?= (int)$p['id'] ?>">
  <button class="gx-btn" name="action" value="publish" <?=$readiness['publish']?'':'disabled'?>>Elegir diseño y preparar publicación</button><?php if(!$readiness['publish']):?><a href="?brief=<?=(int)$briefId?>">Actualizar estado de las imágenes</a><?php endif;?>
  <button class="gx-btn ghost" name="action" value="edit">Editar</button>
  <label class="gx-adapt">Adaptar a <select name="format"><?php foreach (CD_FORMATS as $k => $label): if ($k === $b['format']) continue; ?><option value="<?= $k ?>"><?= h($label) ?></option><?php endforeach; ?></select></label>
  <button class="gx-btn ghost" name="action" value="adapt">Adaptar</button>
  <?php if ($q['errors']): ?><label class="gx-force"><input type="checkbox" name="force" value="1"> Publicar igualmente</label><?php endif; ?>
 </form></div>
</article>
<?php endforeach; ?>
</section>
<?php else: ?>
<form method="post" class="gx-form" id="gx-form"><input type="hidden" name="csrf" value="<?= h($csrf) ?>"><input type="hidden" name="action" value="create"><?php if(isset($_GET['campaign'],$_GET['piece'])):?><input type="hidden" name="campaign_origin[job]" value="<?=(int)$_GET['campaign']?>"><input type="hidden" name="campaign_origin[piece]" value="<?=(int)$_GET['piece']?>"><?php endif;?>
<fieldset><legend>1. Formato y marca</legend>
 <label>Red de destino<select name="platform"><?php foreach(['instagram'=>'Instagram','facebook'=>'Facebook','tiktok'=>'TikTok','linkedin'=>'LinkedIn'] as $pk=>$pl):?><option value="<?=h($pk)?>" <?=($starterTarget??$seed['platforms'][0]??'instagram')===$pk?'selected':''?>><?=h($pl)?></option><?php endforeach;?></select></label><label>Marca<select name="brand" id="gx-brand" required><?php foreach ($brands as $br): ?><option value="<?= (int)$br['id'] ?>" <?= $seedBrand===(int)$br['id']?'selected':'' ?>><?= h($br['name']) ?></option><?php endforeach; ?></select></label>
 <div class="gx-chips" role="radiogroup" aria-label="Tipo de pieza"><?php foreach (CD_PIECES as $k => $label): ?><label><input type="radio" name="piece" value="<?= $k ?>" <?= $k === $seedPiece ? 'checked' : '' ?>><span><?= h($label) ?></span></label><?php endforeach; ?></div>
 <div class="gx-chips formats" role="radiogroup" aria-label="Formato"><?php foreach (CD_FORMATS as $k => $label): ?><label data-format-option="<?=h($k)?>"><input type="radio" name="format" value="<?= $k ?>" <?= $k === $seedFormat ? 'checked' : '' ?>><span><i class="shape <?= $k ?>"></i><?= h($label) ?></span></label><?php endforeach; ?></div>
</fieldset>
<fieldset><legend>2. Contenido</legend><label>Dirección artística<select name="pack_style"><option value="">Automática · varias propuestas</option><option value="airport_board">Terminal · Pizarra verde</option><option value="whiteboard">Pizarra blanca · microformación</option><option value="promo_series">Promoción · gráfica bold</option><option value="newspaper">Periódico · edición de papel</option></select><small>Periódico: titular serif, columnas y foto opcional; todos los textos son editables. La maquetación es local, sin coste de IA. Las fotos siguen la fuente elegida abajo.</small></label>
 <label>Titular <small>lo que debe quedar claro en un segundo</small><input name="headline" value="<?= h(mb_substr($seed['title']??'',0,120)) ?>" maxlength="120" required placeholder="Ej. El café que madruga contigo"></label>
 <label>Texto de apoyo <small>opcional</small><textarea name="body" maxlength="400" rows="2" placeholder="Ej. Tueste propio cada lunes."><?= h(mb_substr($seed['caption']??'',0,400)) ?></textarea></label>
 <div class="gx-row"><label>Antetítulo <small>opcional</small><input name="kicker" maxlength="40" placeholder="Ej. Novedad"></label>
 <label>Llamada a la acción <small>opcional</small><input name="cta" maxlength="40" placeholder="Ej. Reserva mesa"></label>
 <label data-piece="promo product">Oferta o precio<input name="offer" maxlength="16" placeholder="Ej. -30%"></label></div>
 <label data-piece="infographic educational carousel vertical_carousel">Puntos o datos <small>uno por línea. Para cifras: «72% | piden café de especialidad»</small><textarea name="points" rows="4"><?= h(implode("\n",$seedPoints)) ?></textarea></label>
</fieldset>
<fieldset><legend>3. Imágenes</legend><p><a href="stock.php?return=graphic&amp;kind=image&amp;brand=<?= (int)($seedBrand?:($brands[0]['id']??0)) ?>">Buscar memes, reacciones e imágenes externas →</a> · <a href="resources.php?brand=<?=(int)$seedBrand?>">Subir recursos propios</a></p>
 <div class="gx-chips" role="radiogroup" aria-label="Imágenes"><?php foreach (['auto' => 'Que decida la dirección de arte', 'generate' => 'Generar imágenes nuevas', 'brand' => 'Solo recursos de mi biblioteca', 'none' => 'Sin imágenes'] as $k => $label): ?><label><input type="radio" name="image_mode" value="<?= $k ?>" <?= $k === 'auto' ? 'checked' : '' ?>><span><?= h($label) ?></span></label><?php endforeach; ?></div>
 <label>¿Qué debe aparecer en la imagen? <small>opcional; si lo dejas vacío se usa el mensaje</small><input name="visual" value="<?= h(mb_substr($seed['visuals']??'',0,500)) ?>" maxlength="500" placeholder="Ej. taza de cerámica con espresso sobre mesa de mármol, luz de mañana"></label>
 <div class="gx-photos" id="gx-photos" aria-label="Fotos de la marca (referencia o uso directo, hasta 4)"><?php foreach ($photos as $ph): ?><label data-brand="<?= (int)$ph['brand_id'] ?>"><input type="checkbox" name="photos[]" value="<?= (int)$ph['id'] ?>" <?= (int)($seed['image_id']??0)===(int)$ph['id']?'checked':'' ?>><img src="resources.php?file=<?= (int)$ph['id'] ?>" alt="<?= h($ph['original_name']) ?>" loading="lazy"></label><?php endforeach; ?><?php if (!$photos): ?><p>Sin fotos todavía: <a href="resources.php">súbelas a la biblioteca de la marca</a>.</p><?php endif; ?></div>
</fieldset>
<button class="gx-btn big" type="submit">Crear diseños para esta idea</button>
</form>
<?php if ($recent): ?><section class="gx-recent"><h2>Encargos recientes</h2><?php foreach ($recent as $r): $rb = json_decode($r['brief'], true); ?><a href="graphic-create.php?brief=<?= (int)$r['id'] ?>"><strong><?= h($rb['headline']) ?></strong><small><?= h($r['name']) ?> · <?= h(CD_PIECES[$rb['piece']]) ?> · <?= h(CD_FORMATS[$rb['format']]) ?></small></a><?php endforeach; ?></section><?php endif; ?>
<?php endif; ?>
</main></body></html>
