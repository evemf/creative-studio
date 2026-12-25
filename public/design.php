<?php
declare(strict_types=1);
require __DIR__.'/../src/core.php';
require __DIR__.'/../src/Assets.php';
require __DIR__.'/../src/DesignStudio.php';
require_once __DIR__.'/../src/DesignProposals.php';
require_once __DIR__.'/../src/EditorialPresets.php';
require_once __DIR__.'/../src/NetworkProfiles.php';
require_once __DIR__.'/../src/ContentLanguage.php';
require_once __DIR__.'/../src/LanguageDetect.php';
require_once __DIR__.'/../src/AgencyCampaign.php';
session_boot();
header("Content-Security-Policy: default-src 'self'; img-src 'self' blob: data:; frame-ancestors 'none'; form-action 'self'");
$db = db();
$ctx = auth_context($db);
if (!$ctx) { header('Location: index.php'); exit; }
$tenant = $ctx['tenant'];
$uid = (int)$ctx['user']['id'];
$canEdit = $ctx['user']['platform_admin'] || (ROLES[$ctx['user']['role']] ?? 0) >= ROLES['editor'];
$csrf = $_SESSION['csrf'] ??= bin2hex(random_bytes(32));
$id = (int)($_GET['id'] ?? 0);
const NEW_FORMATS = ['post' => ['Post cuadrado', 'square', 1, 'feed'], 'vertical' => ['Post vertical 4:5', 'portrait', 1, 'feed'], 'carousel' => ['Carrusel (5 páginas)', 'portrait', 5, 'carousel'],
    'story' => ['Story', 'story', 1, 'story'], 'cover' => ['Portada de reel', 'story', 1, 'feed'], 'wide' => ['Horizontal (LinkedIn, YouTube)', 'wide', 1, 'feed']];

function design_json(int $status, array $body): never { http_response_code($status); header('Content-Type: application/json'); echo json_encode($body); exit; }

// ---------- list + create without needing an existing draft
if (!$id) {
    $s = $db->prepare('SELECT id,name FROM brands WHERE tenant_id=?'.brand_access_sql().' ORDER BY name'); $s->execute([$tenant]); $brands = $s->fetchAll();
    $error = '';
    $templateId=$_POST['template']??$_GET['template']??'';if(!is_string($templateId))$templateId='';$preset=editorial_presets()[$templateId]??null;$targetBrand=(int)($_GET['brand']??$_POST['brand']??0);$targetNetwork=$_GET['network']??$_POST['platform']??'instagram';if(!is_string($targetNetwork))$targetNetwork='instagram';
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        try {
            if (!hash_equals($csrf, (string)($_POST['csrf'] ?? ''))) throw new InvalidArgumentException('Solicitud no válida');
            if (!$canEdit) throw new InvalidArgumentException('Tu rol no permite crear diseños');
            $kind = (string)($_POST['kind'] ?? 'post');
            if(!$preset&&!is_string($_POST['platform']??null))throw new InvalidArgumentException('Elige una red de destino');
            $brand = (int)($_POST['brand'] ?? 0);
            if (!in_array($brand, array_map('intval', array_column($brands, 'id')), true)) throw new InvalidArgumentException('Elige una marca');
            $platform=(string)($_POST['platform']??'instagram');studio_network($platform);
            if($preset){$format='portrait';$pages=1;$pubFormat='feed';}
            else [, $format, $pages, $pubFormat]=studio_design_launch_option($platform,$kind);
            $kit = brand_kit($db, $tenant, $brand);
            if($templateId!==''&&!$preset)throw new InvalidArgumentException('Plantilla no disponible');
            if($preset){studio_proposal_target($preset['kind'],$platform);$format=studio_proposal_format($preset['kind'],$platform,$preset['format']);if($format==='carousel')$format='portrait';if($format==='vertical_carousel')$format='story';$pubFormat=$preset['kind']==='story'?'story':'feed';}
            $db->beginTransaction();
            $db->prepare("INSERT INTO publications(tenant_id,brand_id,caption,platform,format,status) VALUES(?,?,?,?,?,'draft')")->execute([$tenant, $brand, $preset['title']??'', $platform, $pubFormat]);
            $new = (int)$db->lastInsertId();
            $bg = $kit['colors'][2] ?? '#f4efe5';
            $doc = $preset?editorial_preset_document($templateId,$kit,$format):studio_document(['format' => $format, 'pages' => array_fill(0, $pages, ['background' => $bg, 'layers' => []])]);
            $db->prepare('INSERT INTO studio_documents(publication_id,tenant_id,document,revision) VALUES(?,?,?,1)')->execute([$new, $tenant, json_encode($doc)]);
            $db->commit();
            audit($db, $uid, $tenant, 'design.create', 'publication:'.$new, ['kind' => $kind]);
            header('Location: design.php?id='.$new.($preset?'':'&start=1')); exit;
        } catch (InvalidArgumentException $e) { if ($db->inTransaction()) $db->rollBack(); $error = $e->getMessage(); }
    }
    if($preset&&$canEdit&&$_SERVER['REQUEST_METHOD']==='GET'){
      $chosen=$targetBrand?: (count($brands)===1?(int)$brands[0]['id']:0);
      if($chosen&&in_array($chosen,array_map('intval',array_column($brands,'id')),true)&&in_array($targetNetwork,studio_proposal_networks($preset['kind']),true)){
        $directPreset=true;
      }
    }
    $s = $db->prepare("SELECT p.id,p.caption,p.platform,p.updated_at,b.name brand,d.revision FROM publications p JOIN brands b ON b.id=p.brand_id AND b.tenant_id=p.tenant_id LEFT JOIN studio_documents d ON d.publication_id=p.id AND d.tenant_id=p.tenant_id WHERE p.tenant_id=? AND p.status='draft'".brand_access_sql('b')." ORDER BY p.id DESC LIMIT 200");
    $s->execute([$tenant]); $posts = $s->fetchAll();
    ?><!doctype html><html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Design Studio</title>
<link rel="stylesheet" href="fonts/fonts.css"><link rel="stylesheet" href="style.css"><link rel="stylesheet" href="studio.css?v=5"><link rel="stylesheet" href="workspace.css?v=1"><link rel="stylesheet" href="design.css?v=direct-21"><link rel="stylesheet" href="identity.css?v=10"><script src="studio.js?v=24" defer></script><link rel="stylesheet" href="creative-polish.css?v=1"><link rel="stylesheet" href="creative-workbench.css?v=1"><link rel="stylesheet" href="workspace-compact.css?v=1"><link rel="stylesheet" href="production-studio.css?v=2"><link rel="stylesheet" href="design-launch.css?v=1"><script src="design-launch.js?v=2" defer></script></head>
<body><main class="campaign-workspace"><p><a href="skills.php">Especialidades y modelos utilizados</a> · <a href="generate.php">Modelos multimedia configurados</a> · <a href="providers.php">Proveedores opcionales</a></p><?= auth_banner($db) ?><header class="workspace-heading"><div><small>DISEÑO</small><h1>Diseños</h1></div></header>
<?php if ($error): ?><p class="notice"><?= h($error) ?></p><?php endif; ?>
<?php if ($canEdit): ?><section class="panel design-launch-panel"><h2><?= $preset?'Personalizar plantilla':'Nuevo diseño' ?></h2><p><a href="graphic-create.php">Crear tres propuestas con dirección artística</a> · <a href="reel.php?brand=<?=$targetBrand?>">Crear vídeo o reel</a> · <a href="avatar-live.php?brand=<?=$targetBrand?>">Crear avatar con voz catalana</a></p><?php if (!$brands): ?><p>Crea primero una <a href="index.php?view=brands">marca</a>.</p><?php else: ?>
<form method="post" class="design-new" id="design-new-form" <?=!empty($directPreset)?'data-direct-preset="1"':''?>><input type="hidden" name="csrf" value="<?= h($csrf) ?>">
<?php if($preset):?><input type="hidden" name="template" value="<?=h($templateId)?>"><input type="hidden" name="kind" value="post"><div class="ops-line design-preset-summary"><img src="editorial-preview.php?id=<?=h($templateId)?>" alt="Vista previa de plantilla" width="100"><div><strong><?=h($preset['name'])?></strong><small>Capas y textos editables. Se adapta a los colores de la marca.</small></div></div><?php else:?><div class="format-picker" role="radiogroup" aria-label="Formato"><?php foreach(array_keys(STUDIO_NETWORK_PROFILES) as $network):foreach(studio_design_launch_options($network) as $k=>[$label,$fmt]):?><label class="format-option" data-network="<?=h($network)?>" <?=$network===$targetNetwork?'':'hidden'?>><input type="radio" name="kind" value="<?=h($k)?>" <?=$network===$targetNetwork?'':'disabled'?>><span class="shape <?=h($fmt)?>"></span><?=h($label)?></label><?php endforeach;endforeach;?></div><p class="hint" id="design-network-note">Los reels, vídeos y avatares se editan en el estudio audiovisual. Las imágenes verticales de TikTok son publicaciones del feed, no stories.</p><?php endif;?>
<label>Marca<select name="brand"><?php foreach ($brands as $b): ?><option value="<?= (int)$b['id'] ?>" <?=$targetBrand===(int)$b['id']?'selected':''?>><?= h($b['name']) ?></option><?php endforeach; ?></select></label>
<label>Red social<select name="platform"><?php foreach($preset?studio_proposal_networks($preset['kind']):['instagram','facebook','linkedin','tiktok'] as $network):?><option value="<?=h($network)?>" <?=$network===$targetNetwork?'selected':''?>><?=h(studio_network($network)['name'])?></option><?php endforeach;?></select></label>
<button><?= $preset?'Abrir editor':'Crear diseño' ?></button><p class="design-launch-status" role="status" hidden></p></form><?php endif; ?></section><?php endif; ?>
<section class="panel"><h2>Borradores</h2><?php if (!$posts): ?><p>No hay borradores todavía.</p><?php endif; ?>
<?php foreach ($posts as $p): ?><div class="ops-line"><a href="design.php?id=<?= (int)$p['id'] ?>"><strong>#<?= (int)$p['id'] ?> · <?= h(mb_strimwidth($p['caption'] ?: 'Diseño sin texto', 0, 90, '…')) ?></strong></a><small><?= h($p['brand']) ?> · <?= h($p['platform']) ?> · <?= $p['revision'] ? 'versión '.(int)$p['revision'] : 'sin diseño' ?></small></div><?php endforeach; ?>
</section></main></body></html><?php
    exit;
}

// ---------- open a draft
$s = $db->prepare('SELECT * FROM publications WHERE id=? AND tenant_id=?');
$s->execute([$id, $tenant]);
$post = $s->fetch();
if (!$post || !brand_access_allows((int)$post['brand_id'])) { http_response_code(404); exit('Borrador no encontrado'); }
$brand = (int)$post['brand_id'];
$canEdit=$canEdit&&brand_access_allows($brand,'editor');
$editable = $canEdit && $post['status'] === 'draft';
$campaignOrigin=agency_campaign_origin($db,$tenant,$brand,$id);
if(isset($_GET['library_refresh'])){header('Cache-Control: no-store');design_json(200,['resources'=>brand_images($db,$tenant,$brand)]);}
$assetsOf = fn() => array_values(array_map(fn($a) => ['id' => (int)$a['id'], 'position' => (int)$a['position']], array_filter(asset_list($db, $tenant, $id), fn($a) => str_starts_with($a['mime'], 'image/'))));

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals($csrf, (string)($_POST['csrf'] ?? ''))) design_json(403, ['error' => 'Sesión caducada: recarga la página']);
    if (!$editable) design_json(403, ['error' => 'Este diseño es de solo lectura']);
    $action = (string)($_POST['action'] ?? 'save');
    try {
        if($action==='caption'){ $caption=(string)($_POST['caption']??'');if(!preg_match('//u',$caption)||mb_strlen($caption)>studio_network_caption_limit($post['platform']))throw new InvalidArgumentException('Texto demasiado largo para la red seleccionada');$q=$db->prepare("UPDATE publications SET caption=? WHERE id=? AND tenant_id=? AND status='draft'");$q->execute([$caption,$id,$tenant]);design_json(200,['ok'=>true]); }
        if ($action === 'upload' || $action === 'attach') {
            asset_upload($db, $tenant, $id, $_FILES['assets'] ?? []);
            design_json(200, ['ok' => true, 'assets' => $assetsOf()]);
        }
        if ($action === 'video_snapshot') {require_once __DIR__.'/../src/QuickDesignVideo.php';$job=quick_design_video($db,$tenant,$uid,$id,(int)($_POST['revision']??-1));design_json(200,['job'=>$job]);}
        if ($action === 'server_export') {
            if(isset($_POST['revision'])){$q=$db->prepare('SELECT revision FROM studio_documents WHERE publication_id=? AND tenant_id=?');$q->execute([$id,$tenant]);if((int)$q->fetchColumn()!==(int)$_POST['revision'])throw new InvalidArgumentException('El diseño ha cambiado. Guarda la versión actual.');}
            try { $r = design_publication_export($db, $tenant, $uid, $id, !empty($_POST['force'])); }
            catch (DomainException $e) { design_json(409, ['error' => 'La revisión encontró problemas', 'quality' => json_decode($e->getMessage(), true)]); }
            design_json(200, ['ok' => true, 'assets' => $assetsOf(), 'quality' => $r['quality'], 'ready' => design_instagram_ready($db, $tenant, $id)]);
        }
        if (strlen((string)($_POST['document'] ?? '')) > 600000) throw new InvalidArgumentException('Diseño demasiado grande');
        if ($action === 'review' || $action === 'autofix') {
            $doc = studio_document(json_decode((string)$_POST['document'], true, 512, JSON_THROW_ON_ERROR));
            $resolve = design_media_resolver($db, $tenant, $brand);
            if ($action === 'review') design_json(200, ['quality' => design_quality($doc, $resolve)]);
            [$fixed, $changes] = design_autofix($doc, $resolve);
            design_json(200, ['document' => $fixed, 'changes' => $changes, 'quality' => design_quality($fixed, $resolve)]);
        }
        $doc = studio_document(json_decode((string)$_POST['document'], true, 512, JSON_THROW_ON_ERROR));
        [$usedAssets, $usedResources] = studio_document_media($doc);
        $allowedAssets = array_column($assetsOf(), 'id');
        $allowedResources = array_map('intval', array_column(brand_images($db, $tenant, $brand), 'id'));
        if (array_diff($usedAssets, $allowedAssets) || array_diff($usedResources, $allowedResources)) throw new InvalidArgumentException('Una imagen del diseño ya no está disponible');
        $db->beginTransaction();
        $q = $db->prepare("SELECT id FROM publications WHERE id=? AND tenant_id=? AND status='draft' FOR UPDATE"); $q->execute([$id, $tenant]);
        if (!$q->fetchColumn()) throw new InvalidArgumentException('Solo se pueden editar borradores');
        $q = $db->prepare('SELECT revision FROM studio_documents WHERE publication_id=? AND tenant_id=? FOR UPDATE'); $q->execute([$id, $tenant]);
        $rev = (int)$q->fetchColumn();
        if ($rev !== (int)($_POST['revision'] ?? -1)) throw new InvalidArgumentException('Otra persona ha guardado cambios en este diseño. Recarga para ver la última versión.');
        $db->prepare('INSERT INTO studio_documents(publication_id,tenant_id,document,revision) VALUES(?,?,?,1) ON DUPLICATE KEY UPDATE document=VALUES(document),revision=revision+1')->execute([$id, $tenant, json_encode($doc, JSON_THROW_ON_ERROR)]);
        $db->commit();
        design_json(200, ['revision' => $rev + 1]);
    } catch (InvalidArgumentException | JsonException $e) {
        if ($db->inTransaction()) $db->rollBack();
        design_json(400, ['error' => $e->getMessage()]);
    } catch (Throwable $e) {
        if ($db->inTransaction()) $db->rollBack();
        error_log('design.php: '.$e->getMessage());
        design_json(500, ['error' => 'No se pudo guardar. Inténtalo de nuevo.']);
    }
}

$s = $db->prepare('SELECT document,revision FROM studio_documents WHERE publication_id=? AND tenant_id=?');
$s->execute([$id, $tenant]);
$saved = $s->fetch();
$doc = null;
if ($saved) { try { $doc = studio_document(json_decode($saved['document'], true, 512, JSON_THROW_ON_ERROR)); } catch (Throwable) { $doc = null; } }
$kit = brand_kit($db, $tenant, $brand);
if(!$saved){
 $images=array_values(array_filter(asset_list($db,$tenant,$id),fn($a)=>in_array($a['mime'],['image/jpeg','image/png'],true)));
 if($images){$format=$post['format']==='story'?'story':'portrait';[$w,$h]=DESIGN_FORMATS[$format];$pages=[];foreach($images as $a){$pages[]=['background'=>'#ffffff','layers'=>[['type'=>'image','x'=>0,'y'=>0,'w'=>$w,'h'=>$h,'asset'=>(int)$a['id'],'fit'=>'contain']]];}$doc=studio_document(['format'=>$format,'pages'=>$pages]);}
}
require_once __DIR__.'/../src/I18n.php';require_once __DIR__.'/../src/CompositionEngine.php';
$editorLabels=[];foreach(['select','cancel','montage','collage','pick','count','metadata','invalid','limit','changed','audio','done','replace','collageDone','safe'] as $key)$editorLabels[$key]=studio_translate('editor.selection.'.$key);
$bn = $db->prepare('SELECT name FROM brands WHERE id=? AND tenant_id=?'); $bn->execute([$brand, $tenant]);
require_once __DIR__.'/../src/SocialPreviewIdentity.php';$previewBrandName=(string)$bn->fetchColumn();
$payload = ['brandName' => $previewBrandName,'socialAccounts'=>social_preview_accounts(brand_profile($db,$tenant,$brand),$previewBrandName), 'editorLabels'=>$editorLabels,'id' => $id, 'brand' => $brand, 'csrf' => $csrf, 'revision' => (int)($saved['revision'] ?? 0), 'document' => $doc, 'assets' => $assetsOf(), 'resources' => brand_images($db, $tenant, $brand),
    'kit' => $kit, 'fonts' => studio_fonts_for_js(), 'formats' => DESIGN_FORMATS, 'editable' => $editable, 'caption' => (string)($post['caption'] ?? ''), 'platform' => $post['platform'], 'publicationFormat' => $post['format'], 'previewProfiles' => studio_social_preview_profiles(), 'frame' => composition_frame((string)$post['platform'], 'story'), 'masks' => DESIGN_MASKS, 'start' => isset($_GET['start'])];
?><!doctype html><html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Design Studio · #<?= $id ?></title>
<link rel="icon" href="favicon.ico"><link rel="stylesheet" href="fonts/fonts.css"><link rel="stylesheet" href="design.css?v=direct-21"><link rel="stylesheet" href="identity.css?v=10"><script src="design-quality.js?v=1" defer></script><link rel="stylesheet" href="social-preview.css?v=20261225identity"><script src="social-preview.js?v=20261225identity" defer></script><script src="quick-editor.js?v=1" defer></script><script src="design-effects.js?v=1" defer></script><script src="design.js?v=20261225identity2" defer></script><link rel="stylesheet" href="creative-polish.css?v=1"><link rel="stylesheet" href="creative-workbench.css?v=1"><link rel="stylesheet" href="production-studio.css?v=2"><link rel="stylesheet" href="quick-editor.css?v=20261217"><link rel="stylesheet" href="editor-chrome.css?v=1"></head>
<body class="design-app">
<script type="application/json" id="design-data"><?= json_encode($payload, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) ?></script>
<header class="top"><a class="brand" href="design.php"><img src="studio-eveliax.webp" alt="Volver a Design Studio"></a><span class="crumb">/ Design / #<?= $id ?> · <?=h(STUDIO_CONTENT_LANGUAGES[$post['content_language']??studio_detect_language((string)$post['caption'])??'']??'Idioma sin identificar')?></span><?php if($canEdit&&$saved):?><a class="cw-secondary" href="content-variant.php?source=publication&amp;id=<?=$id?>">Cambiar idioma</a><?php endif;?><span class="grow"></span>
<span id="status" role="status"><?=h($_SESSION['proposal_editor_notice']??'Listo')?></span><?php unset($_SESSION['proposal_editor_notice']);?>
<button id="undo" title="Deshacer (Ctrl+Z)" aria-label="Deshacer">↶</button><button id="redo" title="Rehacer (Ctrl+Shift+Z)" aria-label="Rehacer">↷</button>
<button id="save">Guardar</button><button id="attach" class="primary" title="Prepara las páginas y conserva los originales; no publica">Revisar y programar</button>
<div class="menu"><button id="export-menu" aria-haspopup="true" class="primary">Descargar ↓</button><div class="menu-list" hidden><button id="export">Esta página · JPG</button><button id="export-png">Esta página · PNG</button><button id="export-all">Todas las páginas · JPG</button></div></div>
<?php if($campaignOrigin):?><a href="<?=h(agency_campaign_url($campaignOrigin))?>">Volver a campaña</a><?php endif;?><a href="journey.php?id=<?= $id ?>">Volver a mi publicación</a></header>
<?= auth_banner($db) ?><main class="workspace"><?php if(isset($_SESSION['proposal_editor_notice'])):?><p role="alert" class="notice"><?=h($_SESSION['proposal_editor_notice'])?></p><?php unset($_SESSION['proposal_editor_notice']);endif;?>
<nav class="rail" aria-label="Herramientas">
 <button data-panel="quick-edit" class="active">✎<span>Editar</span></button><button data-panel="templates">▦<span>Plantillas</span></button><button data-panel="typography">T<span>Texto</span></button>
 <button data-panel="elements">◇<span>Elementos</span></button><button data-panel="stickers">☺<span>Stickers</span></button>
 <button data-panel="resources">▧<span>Imágenes</span></button><button data-panel="ai-image">✦<span>IA imagen</span></button><button data-panel="brand">◐<span>Marca</span></button><button data-panel="page-settings">◉<span>Formato</span></button>
</nav>
<aside class="library">
 <section id="quick-edit" class="panel"><h2>Editar contenido</h2><p>Modifica los textos directamente. Selecciona una foto o forma para cambiar sus propiedades.</p><div id="quick-texts"></div><h3>Fondo de página</h3><div id="quick-background"></div><div class="direct-actions"><button type="button" id="quick-add-text">+ Texto</button><button type="button" id="quick-add-image">+ Imagen</button><button type="button" id="quick-add-shape">+ Forma</button><button type="button" id="quick-add-cta">+ Botón</button><button type="button" id="quick-add-emoji">+ Emoji</button><button type="button" id="quick-add-avatar">+ Avatar / foto</button></div><label class="direct-caption">Texto de publicación y hashtags<textarea id="quick-caption" rows="4" maxlength="<?=studio_network_caption_limit($post['platform'])?>"><?=h($post['caption'])?></textarea></label><p id="quick-caption-status" role="status"></p></section><section id="templates" class="panel" hidden><small>EMPIEZA A CREAR</small><h2>Plantillas</h2><p>Se adaptan al formato y usan los colores de tu marca.</p><label class="catalog-search">Buscar plantillas<input id="template-search" type="search" placeholder="Ej. promoción, editorial…"></label><select id="template-category" aria-label="Categoría de plantilla"><option value="all">Todas las categorías</option><option value="editorial">Editorial y educación</option><option value="commercial">Promoción y producto</option><option value="social">Comunidad y stories</option><option value="photo">Fotografía y collage</option></select><p id="template-count" role="status"></p><div class="template-grid" id="template-grid"></div>
  <h3>Control de calidad</h3><button id="design-preflight" class="tile">Revisar todas las páginas</button><div id="design-preflight-results" role="status" aria-live="polite"></div><h3>Variantes de composición</h3><button id="variant-editorial" class="tile">Editorial · claro</button><button id="variant-dark" class="tile">Editorial · contraste</button><button id="variant-photo" class="tile">Fotografía de marca</button><p class="hint">Motor local Canvas · sin IA ni coste por generación. Utiliza el texto y recursos existentes.</p><h3>Automatización</h3><button id="auto-caption" class="tile">Diseñar desde el texto del borrador</button><button id="auto-carousel" class="tile">Convertir texto en carrusel</button><p class="hint">Usa el texto existente y los colores de marca, sin llamadas de IA.</p><h3>Packs</h3><button id="carousel-kit" class="tile">Carrusel completo (portada + 3 + cierre)</button></section>
 <section id="typography" class="panel" hidden><h2>Texto</h2><button id="add-text" class="tile headline">Añadir titular</button><button id="add-subtitle" class="tile">Añadir subtítulo</button><button id="add-body" class="tile">Añadir párrafo</button><button id="add-label" class="tile">Añadir etiqueta</button><button id="add-list" class="tile">Añadir lista</button></section>
 <section id="elements" class="panel" hidden><h2>Elementos</h2><p>Recursos vectoriales editables</p><div id="element-catalog" class="element-catalog"></div><h3>Formas básicas</h3><button id="add-rect" class="tile">▰ Rectángulo</button><button id="add-round" class="tile">▢ Tarjeta redondeada</button><button id="add-circle" class="tile">● Círculo</button><button id="add-line" class="tile">― Línea</button><button id="add-badge" class="tile">✸ Insignia</button></section>
 <section id="stickers" class="panel" hidden><h2>Stickers de story</h2><a class="creative-link" href="social-resources.php" target="_blank" rel="noopener noreferrer">Recursos de redes ↗</a> <a class="creative-link" href="sticker-lab.php" target="_blank" rel="noopener">Crear stickers propios ↗</a><p class="hint">Son elementos visuales editables. Ubicaciones, encuestas, enlaces y menciones dibujados no son metadatos ni funciones interactivas. Comprueba los campos de publicación o añade el sticker nativo desde la aplicación oficial.</p>
  <div class="sticker-grid"><button data-sticker="link">🔗 Enlace</button><button data-sticker="question">❓ Pregunta</button><button data-sticker="poll">📊 Encuesta</button><button data-sticker="countdown">⏳ Cuenta atrás</button><button data-sticker="mention">@ Mención</button><button data-sticker="hashtag"># Hashtag</button><button data-sticker="location">📍 Ubicación</button></div></section>
 <section id="ai-image" class="panel" hidden><small>DEPARTAMENTO GRÁFICO</small><h2>IA de imagen</h2><p class="hint">Selecciona una imagen del lienzo (o un hueco de imagen). El motor lo elige la plataforma; el resultado se guarda en la biblioteca con su procedencia.</p>
  <div class="ai-tools"><button class="tile" data-ai="retouch">Retoque automático</button><button class="tile" data-ai="remove_bg">Quitar el fondo</button><button class="tile" data-ai="upscale">Mejorar resolución</button><button class="tile" data-ai="outpaint">Ampliar encuadre al formato</button></div>
  <label>Instrucción o descripción<textarea id="ai-prompt" rows="3" maxlength="2000" placeholder="Ej. cambia el fondo por un estudio blanco con sombra suave"></textarea></label>
  <div class="ai-tools"><button class="tile" data-ai="edit">Editar la imagen seleccionada</button><button class="tile" data-ai="generate">Generar imagen nueva</button></div>
  <p id="ai-status" role="status" aria-live="polite"></p>
  <h3>Revisión profesional</h3><p class="hint">Contraste medido sobre la foto, legibilidad, zonas seguras de Instagram, superposiciones y jerarquía.</p>
  <button class="tile" id="server-review">Revisar diseño</button><button class="tile" id="server-autofix">Corregir automáticamente</button><div id="server-review-out" role="status" aria-live="polite"></div>
  <h3>Exportar</h3><button class="tile" id="server-export">Exportar a la publicación de Instagram</button><div id="server-export-out" role="status" aria-live="polite"></div></section>
 <section id="resources" class="panel" hidden><h2>Imágenes</h2><?php if($editable):?><p><a class="creative-link" href="stock.php?brand=<?=(int)$brand?>&amp;kind=image" target="_blank" rel="noopener">Buscar memes y fotos externas ↗</a> <button type="button" class="secondary" id="refresh-external-images">Actualizar biblioteca</button></p><?php endif;?><a class="creative-link" href="generate.php">Generar imágenes</a> <a class="creative-link" href="engine-options.php">Alternativas</a>
  <label class="upload tile">⬆ Subir imágenes<input type="file" id="upload" accept="image/jpeg,image/png" multiple hidden></label>
  <h3>De este borrador</h3><div class="asset-grid" id="asset-grid"></div>
  <h3>Biblioteca de la marca</h3><div class="asset-grid" id="resource-grid"></div><p class="hint"><a href="resources.php">Gestionar la biblioteca</a> · <a href="photo.php">Retocar foto</a></p></section>
 <section id="brand" class="panel" hidden><h2>Kit de marca</h2><div class="swatches" id="brand-colors"></div><p class="hint">Pulsa un color para aplicarlo al elemento seleccionado (o al fondo si no hay ninguno).</p><div id="brand-logo"></div><p class="hint"><a href="brand.php">Editar colores, tipografías y logo</a></p></section>
 <section id="page-settings" class="panel" hidden><h2>Formato</h2><label>Dimensiones<select id="format"><option value="square">Post cuadrado 1080×1080</option><option value="portrait">Post vertical 1080×1350</option><option value="story">Story / Reel 1080×1920</option><option value="wide">Horizontal 1920×1080</option></select></label>
  <label>Fondo<input id="background" type="color"></label><label>Degradado hasta<input id="background2" type="color"></label><label class="check"><input type="checkbox" id="gradient"> Usar degradado</label></section>
</aside>
<section class="stage">
 <div class="context"><button id="phone-toggle" aria-pressed="true">Marco móvil</button><button id="safe-toggle" aria-pressed="true">Zona segura</button><button id="preview-toggle" aria-pressed="false">Previsualizar</button><button type="button" id="social-preview-open">Vista en redes</button><span class="grow"></span><button id="focus-mode" aria-pressed="false">Lienzo amplio</button><button id="duplicate">Duplicar</button><button id="center-layer">Centrar elemento</button><button id="copy-page-style">Copiar fondo a todas</button><button id="remove">Eliminar</button></div>
 <div class="artboard"><div id="phone-frame"><canvas id="art" tabindex="0" aria-label="Lienzo de diseño. Flechas para mover, Supr para eliminar."></canvas><div id="social-overlay" aria-hidden="true"><div class="story-progress"></div><div class="story-user">◉ &nbsp; <?= h($kit['handle'] ?: 'Tu marca') ?> <span>···</span></div><div class="story-safe"></div><div class="story-reply">Enviar mensaje &nbsp; ♡</div></div></div></div>
 <div class="pages"><button id="prev" aria-label="Página anterior">‹</button><div id="page-thumbs"></div><button id="next" aria-label="Página siguiente">›</button><button id="add-page">+ Página</button><button id="duplicate-page">Duplicar</button><button id="delete-page">Eliminar</button><span id="page"></span></div>
 <footer class="bottom"><span>Doble clic en un texto para editarlo · Mayús + flechas mueve 10 px</span><span class="grow"></span><label>Zoom <input id="zoom" type="range" min="50" max="150" value="100"></label><span id="zoom-value">100%</span></footer>
</section>
<aside class="inspector" id="inspector"></aside>
</main></body></html>
