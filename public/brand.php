<?php
declare(strict_types=1);
require __DIR__.'/../src/core.php';
session_boot();
header("Content-Security-Policy: default-src 'self'; img-src 'self' blob:; frame-ancestors 'none'; form-action 'self'");
$db = db();
$ctx = auth_context($db);
if (!$ctx) { header('Location: index.php'); exit; }
$tenant = $ctx['tenant'];
$canManage = $ctx['user']['platform_admin'] || (ROLES[$ctx['user']['role']] ?? 0) >= ROLES['admin'];
$csrf = $_SESSION['csrf'] ??= bin2hex(random_bytes(32));
$flash = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        if (!hash_equals($csrf, (string)($_POST['csrf'] ?? ''))) throw new InvalidArgumentException('Solicitud no válida');
        if (!$canManage) throw new InvalidArgumentException('Tu rol no permite editar la marca');
        if(isset($_POST['business'])){
            $id=(int)($_POST['brand']??0);
            $name=$_POST['business_name']??null;$context=$_POST['business_context']??null;
            if(!is_string($name)||!is_string($context)||!preg_match('//u',$name)||!preg_match('//u',$context)||trim($name)===''||mb_strlen($name)>150||mb_strlen($context)>20000)throw new InvalidArgumentException('Revisa el nombre y la información del negocio.');
            $db->beginTransaction();
            try{
                $q=$db->prepare('SELECT id FROM brands WHERE id=? AND tenant_id=? FOR UPDATE');$q->execute([$id,$tenant]);
                if(!$q->fetchColumn())throw new InvalidArgumentException('Marca no disponible');
                $db->prepare('UPDATE brands SET name=?,context=? WHERE id=? AND tenant_id=?')->execute([trim($name),trim($context),$id,$tenant]);
                audit($db,(int)$ctx['user']['id'],$tenant,'brand.business_saved','brand:'.$id);
                $db->commit();
            }catch(Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
        }elseif (isset($_POST['profile'])) brand_profile_save($db,$tenant,(int)$_POST['brand'],$_POST,(int)$ctx['user']['id']); else brand_kit_save($db, $tenant, (int)$_POST['brand'], $_POST, (int)$ctx['user']['id']);
        $flash = isset($_POST['business'])?'Información del negocio guardada.':'Identidad de marca guardada.';
    } catch (InvalidArgumentException $e) { $flash = $e->getMessage(); }
}
$s = $db->prepare('SELECT id,name,context FROM brands WHERE tenant_id=? ORDER BY name');
$s->execute([$tenant]);
$brands = $s->fetchAll();
$selected=(int)($_POST['brand']??$_GET['brand']??($brands[0]['id']??0));
if(!in_array($selected,array_map('intval',array_column($brands,'id')),true))$selected=(int)($brands[0]['id']??0);
$sections=['visual'=>'Identidad visual','business'=>'Negocio y tono','verbal'=>'Logos, redes y eslóganes','library'=>'Recursos y conocimiento'];
$section=is_string($_GET['section']??null)?$_GET['section']:'visual';
if($_SERVER['REQUEST_METHOD']==='POST')$section=isset($_POST['business'])?'business':(isset($_POST['profile'])?'verbal':'visual');
if(!isset($sections[$section]))$section='visual';
?><!doctype html><html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Mi marca · Eveliax Studio</title>
<link rel="stylesheet" href="fonts/fonts.css"><link rel="stylesheet" href="style.css"><link rel="stylesheet" href="studio.css?v=5"><link rel="stylesheet" href="workspace.css?v=1"><link rel="stylesheet" href="voice.css"><link rel="stylesheet" href="identity.css?v=11"><script src="studio.js?v=27" defer></script><script src="brand-ui.js?v=2" defer></script><link rel="stylesheet" href="workspace-compact.css?v=1"><link rel="stylesheet" href="brand-center.css?v=5"></head>
<body class="brand-page"><main class="campaign-workspace"><?=auth_banner($db)?>
<header class="workspace-heading brand-heading"><div><p class="brand-eyebrow">ESPACIO DE MARCA</p><h1>Mi marca</h1><p>Configura cómo debe conocer y representar tu negocio el estudio.</p></div><div class="brand-header-actions"><?php if($ctx['user']['platform_admin']):?><a class="button secondary" href="workspaces.php">Cambiar espacio de trabajo</a><?php endif;?><a class="button secondary" href="index.php?view=brands">Gestionar marcas</a></div></header>
<?php if($flash):?><p class="notice" role="status"><?=h($flash)?></p><?php endif;?>
<?php if(!$brands):?><section class="panel"><h2>Configura tu primera marca</h2><a href="index.php?view=brands">Crear marca →</a></section><?php endif;?>
<?php foreach($brands as $b):if((int)$b['id']!==$selected)continue;$kit=brand_kit($db,$tenant,$selected);$images=brand_images($db,$tenant,$selected);$profile=brand_profile($db,$tenant,$selected);?>
<div class="brand-overview"><div class="brand-summary"><?php if($kit['logo']):?><img src="resources.php?file=<?=(int)$kit['logo']?>" alt="Logo de <?=h($b['name'])?>"><?php else:?><span class="brand-initial" aria-hidden="true"><?=h(mb_strtoupper(mb_substr($b['name'],0,1)))?></span><?php endif;?><div><h2><?=h($b['name'])?></h2><?php if($canManage):?><a class="brand-edit-name" href="brand.php?brand=<?=$selected?>&amp;section=business">Editar nombre comercial</a><?php endif;?><p><?=$kit['configured']?'Kit visual guardado':'Kit visual pendiente'?> · <?=trim($b['context'])!==''?'Contexto del negocio guardado':'Contexto pendiente'?></p></div></div>
<?php if(count($brands)>1):?><form method="get" class="brand-picker"><input type="hidden" name="section" value="<?=h($section)?>"><label>Marca activa<select name="brand"><?php foreach($brands as $opt):?><option value="<?=(int)$opt['id']?>" <?=(int)$opt['id']===$selected?'selected':''?>><?=h($opt['name'])?></option><?php endforeach;?></select></label><button>Cambiar</button></form><?php endif;?>
<a class="button secondary" href="resources.php?brand=<?=$selected?>">Subir recursos →</a></div>
<nav class="brand-sections" aria-label="Configuración de marca"><?php foreach($sections as $key=>$label):?><a href="brand.php?<?=h(http_build_query(['brand'=>$selected,'section'=>$key]))?>" <?=$key===$section?'aria-current="page"':''?>><?=h($label)?></a><?php endforeach;?></nav>
<article class="panel brand-card">
<?php if($section==='visual'):?>
<section id="visual" class="brand-section"><header class="brand-section-head"><div><h3>Identidad visual</h3><p>Colores, tipografías y logotipo de tus publicaciones.</p></div></header>
<form method="post" class="voice-form"><input type="hidden" name="csrf" value="<?= h($csrf) ?>"><input type="hidden" name="brand" value="<?= (int)$b['id'] ?>">
<fieldset class="brand-color-field"><legend>Paleta de colores</legend><div class="brand-palette"><?php for($i=0;$i<max(3,count($kit['colors']));$i++):$color=$kit['colors'][$i]??'';?><label class="brand-swatch"><span><?= h(['Principal','Acento','Fondo'][$i] ?? 'Color '.($i+1)) ?></span><input type="color" value="<?= h($color ?: '#ffffff') ?>" aria-label="Selector de color <?= $i+1 ?>" <?= $canManage ? '' : 'disabled' ?>><input type="text" name="colors[]" value="<?= h($color) ?>" placeholder="Opcional" pattern="#[0-9a-fA-F]{6}" maxlength="7" aria-label="Código hexadecimal <?= $i+1 ?>" <?= $canManage ? '' : 'disabled' ?>></label><?php endfor;?></div><?php if(count($kit['colors'])<12&&$canManage):?><details class="brand-extra-colors"><summary>+ Añadir colores (hasta 12)</summary><div class="brand-palette"><?php for($i=max(3,count($kit['colors']));$i<12;$i++):$color='';?><label class="brand-swatch"><span><?= h(['Principal','Acento','Fondo'][$i] ?? 'Color '.($i+1)) ?></span><input type="color" value="<?= h($color ?: '#ffffff') ?>" aria-label="Selector de color <?= $i+1 ?>" <?= $canManage ? '' : 'disabled' ?>><input type="text" name="colors[]" value="<?= h($color) ?>" placeholder="Opcional" pattern="#[0-9a-fA-F]{6}" maxlength="7" aria-label="Código hexadecimal <?= $i+1 ?>" <?= $canManage ? '' : 'disabled' ?>></label><?php endfor;?></div></details><?php endif;?><small>Haz clic en el color o edita su HEX. Vacía el código para eliminarlo.</small></fieldset>
<div class="brand-visual-settings"><label>Tipografía de titulares<select name="heading_font" <?=$canManage?'':'disabled'?>><?php foreach (STUDIO_FONTS as $k => [$label, $stack]): ?><option value="<?= $k ?>" <?= $kit['heading_font'] === $k ? 'selected' : '' ?>><?= h($label) ?></option><?php endforeach; ?></select></label>
<label>Tipografía de textos<select name="body_font" <?=$canManage?'':'disabled'?>><?php foreach (STUDIO_FONTS as $k => [$label, $stack]): ?><option value="<?= $k ?>" <?= $kit['body_font'] === $k ? 'selected' : '' ?>><?= h($label) ?></option><?php endforeach; ?></select></label>
<label>Logotipo principal<select name="logo" <?=$canManage?'':'disabled'?>><option value="">Sin logo</option><?php foreach ($images as $im): ?><option value="<?= (int)$im['id'] ?>" <?= $kit['logo'] === (int)$im['id'] ? 'selected' : '' ?>><?= h($im['original_name']) ?></option><?php endforeach; ?></select></label>
<label>Usuario de marca (opcional)<input name="handle" value="<?=h($kit['handle'])?>" placeholder="@tumarca" maxlength="60" <?=$canManage?'':'readonly'?>></label>
<p class="brand-signature-help">Para firmar los nuevos diseños solo con el logotipo, selecciona un logo y deja vacío el usuario de marca. El nombre comercial se conserva para gestionar el negocio; no se añade como firma escrita al diseño gráfico.</p><div class="brand-font-sample"><small>MUESTRA TIPOGRÁFICA · NO ES UNA PUBLICACIÓN</small><strong data-font-preview="heading_font" class="brand-font-<?=h($kit['heading_font'])?>"><?=h($b['name'])?></strong><p data-font-preview="body_font" class="brand-font-<?=h($kit['body_font'])?>">Así se verá el texto de tus publicaciones.</p></div></div>
<?php if ($canManage): ?><button>Guardar kit de marca</button><?php endif; ?></form>
</section><?php elseif($section==='business'):?><section id="business" class="brand-section"><header class="brand-section-head"><div><h3>Negocio y tono</h3><p>Información que utiliza el estudio para preparar contenidos relevantes.</p></div></header><form method="post" class="brand-business"><input type="hidden" name="csrf" value="<?=h($csrf)?>"><input type="hidden" name="brand" value="<?=(int)$b['id']?>"><input type="hidden" name="business" value="1"><label>Nombre comercial<input name="business_name" maxlength="150" required value="<?=h($b['name'])?>" <?=$canManage?'':'readonly'?>></label><div class="brand-context-grid"><label>Información comercial y directrices<textarea name="business_context" rows="9" maxlength="20000" <?=$canManage?'':'readonly'?>><?=h($b['context'])?></textarea></label><aside class="brand-guide"><h4>Qué conviene incluir</h4><p>Productos, servicios y precios reales.</p><p>Público, objetivos y promociones vigentes.</p><p>Tono, idiomas y expresiones preferidas.</p><p>Contacto y reglas de uso de marca.</p><a href="knowledge.php?brand=<?=$selected?>">Añadir documentos de referencia →</a></aside></div><?php if($canManage):?><button>Guardar información del negocio</button><?php endif;?></form></section><?php elseif($section==='verbal'):?><section id="verbal" class="brand-section"><header class="brand-section-head"><div><h3>Logos, redes y eslóganes</h3><p>Gestiona las referencias complementarias de tu identidad.</p></div></header>
<form method="post" class="brand-profile"><input type="hidden" name="csrf" value="<?=h($csrf)?>"><input type="hidden" name="brand" value="<?=(int)$b['id']?>"><input type="hidden" name="profile" value="1">
<?php foreach(['accounts'=>'Cuentas sociales','logos'=>'Variantes de logotipo','slogans'=>'Esloganes'] as $group=>$label): ?><fieldset><legend><?=h($label)?></legend><div data-profile-list><?php foreach(($profile[$group]??[])?:[[]] as $i=>$a): ?><div class="profile-row">
<?php if($group==='accounts'): ?><select aria-label="Red social" name="accounts[<?=$i?>][platform]" <?=$canManage?'':'disabled'?>><?php foreach(['instagram','facebook','tiktok','linkedin','whatsapp'] as $platform):?><option <?=($a['platform']??'')===$platform?'selected':''?>><?=$platform?></option><?php endforeach;?></select><input aria-label="Cuenta" <?=$canManage?'':'readonly'?> name="accounts[<?=$i?>][name]" value="<?=h($a['name']??'')?>" placeholder="Usuario, página o teléfono">
<?php elseif($group==='logos'):?><select aria-label="Logotipo alternativo" name="logos[<?=$i?>][id]" <?=$canManage?'':'disabled'?>><option value="0">Seleccionar recurso</option><?php foreach($images as $im):?><option value="<?=(int)$im['id']?>" <?=($a['id']??0)==$im['id']?'selected':''?>><?=h($im['original_name'])?></option><?php endforeach;?></select><input aria-label="Uso del logotipo" <?=$canManage?'':'readonly'?> name="logos[<?=$i?>][usage]" value="<?=h($a['usage']??'')?>" placeholder="Uso: negativo, horizontal…">
<?php else:?><input aria-label="Eslogan" <?=$canManage?'':'readonly'?> name="slogans[<?=$i?>][text]" value="<?=h($a['text']??'')?>" placeholder="Eslogan"><input aria-label="Idioma" <?=$canManage?'':'readonly'?> name="slogans[<?=$i?>][language]" value="<?=h($a['language']??'')?>" placeholder="Idioma">
<?php endif;?><?php if($canManage):?><button type="button" class="secondary" data-profile-remove>Quitar</button><?php endif;?></div><?php endforeach;?></div><?php if($canManage):?><button type="button" class="secondary" data-profile-add>+ Añadir</button><?php endif;?></fieldset><?php endforeach;?>
<p>Las cuentas aquí son referencias de identidad. Autoriza la publicación en <a href="connections.php">Conexiones sociales</a>.</p><?php if($canManage):?><button>Guardar identidad ampliada</button><?php endif;?></form>
</section><?php else:?><section id="library" class="brand-section"><header class="brand-section-head"><div><h3>Recursos y conocimiento</h3><p>Material que tus contenidos pueden reutilizar.</p></div></header><div class="brand-library-grid"><?php foreach(['resources.php'=>['Imágenes y vídeos','Logos, fotografías, vídeos y referencias visuales'],'voice.php'=>['Voces y grabaciones','Narración y recursos de audio'],'knowledge.php'=>['Conocimiento del negocio','Documentos, manuales y fuentes de referencia'],'learning.php'=>['Preferencias y aprendizaje','Criterios y ejemplos para mejorar propuestas']] as $url=>[$title,$description]):?><a href="<?=h($url)?>?brand=<?=$selected?>"><strong><?=h($title)?></strong><small><?=h($description)?></small><span>Abrir →</span></a><?php endforeach;?></div></section><?php endif;?>
</article><?php endforeach; ?>
</main></body></html>
