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
        if (isset($_POST['profile'])) brand_profile_save($db,$tenant,(int)$_POST['brand'],$_POST,(int)$ctx['user']['id']); else brand_kit_save($db, $tenant, (int)$_POST['brand'], $_POST, (int)$ctx['user']['id']);
        $flash = 'Kit de marca guardado. Ya está disponible en Design Studio y Video Studio.';
    } catch (InvalidArgumentException $e) { $flash = $e->getMessage(); }
}
$s = $db->prepare('SELECT id,name,context FROM brands WHERE tenant_id=? ORDER BY name');
$s->execute([$tenant]);
$brands = $s->fetchAll();
?><!doctype html><html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Brand DNA</title>
<link rel="stylesheet" href="fonts/fonts.css"><link rel="stylesheet" href="style.css"><link rel="stylesheet" href="studio.css?v=5"><link rel="stylesheet" href="workspace.css?v=1"><link rel="stylesheet" href="voice.css"><link rel="stylesheet" href="identity.css?v=11"><script src="studio.js?v=24" defer></script><script src="brand-ui.js" defer></script><link rel="stylesheet" href="workspace-compact.css?v=1"></head>
<body class="brand-page"><main class="campaign-workspace"><?= auth_banner($db) ?><header class="workspace-heading"><div><h1>Identidad de marca</h1></div><a class="button secondary" href="index.php?view=brands">Gestionar marcas</a></header>
<?php if ($flash): ?><p class="notice" role="status"><?= h($flash) ?></p><?php endif; ?>
<?php if (!$brands): ?><p>Crea primero una <a href="index.php?view=brands">marca</a>.</p><?php endif; ?>
<?php foreach ($brands as $b): $kit = brand_kit($db, $tenant, (int)$b['id']); $images = brand_images($db, $tenant, (int)$b['id']); ?>
<article class="panel brand-card"><h2><?= h($b['name']) ?></h2><details class="brand-context"><summary>Contexto de marca</summary><p><?= nl2br(h($b['context'])) ?></p></details>
<form method="post" class="voice-form"><input type="hidden" name="csrf" value="<?= h($csrf) ?>"><input type="hidden" name="brand" value="<?= (int)$b['id'] ?>">
<fieldset class="wide"><legend>Colores de la marca (hasta 12)</legend><div class="brand-palette"><?php for ($i = 0; $i < 12; $i++): $color=$kit['colors'][$i] ?? ''; ?><label class="brand-swatch"><span><?= h(['Principal','Acento','Fondo'][$i] ?? 'Color '.($i+1)) ?></span><input type="color" value="<?= h($color ?: '#ffffff') ?>" aria-label="Selector de color <?= $i+1 ?>" <?= $canManage ? '' : 'disabled' ?>><input type="text" name="colors[]" value="<?= h($color) ?>" placeholder="Opcional" pattern="#[0-9a-fA-F]{6}" maxlength="7" aria-label="Código hexadecimal <?= $i+1 ?>" <?= $canManage ? '' : 'disabled' ?>></label><?php endfor; ?></div><small>Selecciona un color o introduce su código HEX. Borra el código para quitar un color opcional.</small></fieldset>
<label>Tipografía de titulares<select name="heading_font"><?php foreach (STUDIO_FONTS as $k => [$label, $stack]): ?><option value="<?= $k ?>" <?= $kit['heading_font'] === $k ? 'selected' : '' ?>><?= h($label) ?></option><?php endforeach; ?></select></label>
<label>Tipografía de textos<select name="body_font"><?php foreach (STUDIO_FONTS as $k => [$label, $stack]): ?><option value="<?= $k ?>" <?= $kit['body_font'] === $k ? 'selected' : '' ?>><?= h($label) ?></option><?php endforeach; ?></select></label>
<label>Logo<select name="logo"><option value="">Sin logo</option><?php foreach ($images as $im): ?><option value="<?= (int)$im['id'] ?>" <?= $kit['logo'] === (int)$im['id'] ? 'selected' : '' ?>><?= h($im['original_name']) ?></option><?php endforeach; ?></select></label>
<input type="hidden" name="handle" value="<?= h($kit['handle']) ?>">
<?php if ($canManage): ?><button>Guardar kit de marca</button><?php endif; ?></form>
<?php $profile=brand_profile($db,$tenant,(int)$b['id']); ?>
<form method="post" class="brand-profile"><input type="hidden" name="csrf" value="<?=h($csrf)?>"><input type="hidden" name="brand" value="<?=(int)$b['id']?>"><input type="hidden" name="profile" value="1">
<?php foreach(['accounts'=>'Cuentas sociales','logos'=>'Variantes de logotipo','slogans'=>'Esloganes'] as $group=>$label): ?><fieldset><legend><?=h($label)?></legend><div data-profile-list><?php foreach(array_merge($profile[$group]??[],[[]]) as $i=>$a): ?><div class="profile-row">
<?php if($group==='accounts'): ?><select name="accounts[<?=$i?>][platform]"><?php foreach(['instagram','facebook','tiktok','linkedin','whatsapp'] as $platform):?><option <?=($a['platform']??'')===$platform?'selected':''?>><?=$platform?></option><?php endforeach;?></select><input name="accounts[<?=$i?>][name]" value="<?=h($a['name']??'')?>" placeholder="Usuario, página o teléfono">
<?php elseif($group==='logos'):?><select name="logos[<?=$i?>][id]"><option value="0">Seleccionar recurso</option><?php foreach($images as $im):?><option value="<?=(int)$im['id']?>" <?=($a['id']??0)==$im['id']?'selected':''?>><?=h($im['original_name'])?></option><?php endforeach;?></select><input name="logos[<?=$i?>][usage]" value="<?=h($a['usage']??'')?>" placeholder="Uso: negativo, horizontal…">
<?php else:?><input name="slogans[<?=$i?>][text]" value="<?=h($a['text']??'')?>" placeholder="Eslogan"><input name="slogans[<?=$i?>][language]" value="<?=h($a['language']??'')?>" placeholder="Idioma">
<?php endif;?><button type="button" class="secondary" data-profile-remove>Quitar</button></div><?php endforeach;?></div><?php if($canManage):?><button type="button" class="secondary" data-profile-add>Añadir</button><?php endif;?></fieldset><?php endforeach;?>
<p>Las cuentas aquí son referencias de identidad. Autoriza la publicación en <a href="connections.php">Conexiones sociales</a>.</p><?php if($canManage):?><button>Guardar identidad ampliada</button><?php endif;?></form>
<div class="workspace-links"><?php foreach (['resources.php' => 'Logos, personajes y referencias visuales', 'voice.php' => 'Voces y grabación', 'learning.php' => 'Conocimiento y preferencias'] as $url => $label): ?><a href="<?= $url ?>?brand=<?= (int)$b['id'] ?>"><?= h($label) ?></a> <?php endforeach; ?></div>
</article><?php endforeach; ?>
</main></body></html>
