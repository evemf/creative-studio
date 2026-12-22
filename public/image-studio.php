<?php
declare(strict_types=1);
require __DIR__.'/../src/core.php';
require_once __DIR__.'/../src/ImageEngine.php';
// Image lab: generate, edit and retouch brand images with the engines the platform selects.
session_boot();
header("Content-Security-Policy: default-src 'self'; img-src 'self' blob: data:; frame-ancestors 'none'; form-action 'self'; base-uri 'none'");
$db = db();
$ctx = auth_require_role($db, 'editor');
$tenant = (int)$ctx['tenant'];
$config = studio_config();
$background=($_GET['purpose']??'')==='background';$defaultOperation=$background?'generate':'retouch';
$csrf = $_SESSION['csrf'] ??= bin2hex(random_bytes(32));
$s = $db->prepare('SELECT id,name FROM brands WHERE tenant_id=?'.brand_access_sql().' ORDER BY name'); $s->execute([$tenant]); $brands = $s->fetchAll();
$s = $db->prepare("SELECT id,brand_id,original_name,provenance FROM brand_resources WHERE tenant_id=? AND mime IN ('image/jpeg','image/png') ORDER BY id DESC LIMIT 160"); $s->execute([$tenant]); $images = $s->fetchAll();
$routes = [];
foreach (IMAGE_OPERATIONS as $op => $label) { try { $r = image_engine_route($db, $config, $op, in_array($op, ['edit', 'inpaint', 'outpaint', 'reference'], true) ? 1 : 0); $routes[$op] = ['ok' => true, 'engine' => $r['label'], 'model' => $r['model'], 'license' => $r['license']]; } catch (Throwable $e) { $routes[$op] = ['ok' => false, 'why' => $e->getMessage()]; } }
$payload = ['csrf' => $csrf, 'routes' => $routes, 'ops' => IMAGE_OPERATIONS];
?><!doctype html><html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Laboratorio de imagen</title>
<link rel="stylesheet" href="fonts/fonts.css"><link rel="stylesheet" href="style.css"><link rel="stylesheet" href="studio.css"><link rel="stylesheet" href="identity.css?v=10"><link rel="stylesheet" href="graphic-create.css?v=2"><link rel="stylesheet" href="image-studio.css?v=1">
<script src="studio.js?v=24" defer></script><script src="image-studio.js?v=27" defer></script><link rel="stylesheet" href="workspace-compact.css?v=1"><link rel="stylesheet" href="production-studio.css?v=2"></head>
<body><main class="gx">
<script type="application/json" id="lab-data"><?= json_encode($payload, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE) ?></script>
<?= auth_banner($db) ?>
<header class="gx-head"><h1><?=$background?'Crear fondo con IA':'Laboratorio de imagen'?></h1>
<nav class="gx-links"><a href="graphic-create.php">Nuevo encargo creativo</a><a href="design.php">Mis diseños</a><a href="resources.php">Biblioteca</a><a href="scene-motion.php">Animar objetos</a></nav></header>
<?php if($background):?><p>Describe una escena sin texto ni marcas de agua. El motor elegido generará una imagen nueva para la marca seleccionada; el original se guardará en su biblioteca para añadir texto editable o animarlo después.</p><?php endif;?>
<div class="lab">
<form class="gx-form" id="lab-form">
 <fieldset><legend>Operación</legend>
 <label>Marca<select name="brand" id="lab-brand"><?php foreach ($brands as $b): ?><option value="<?= (int)$b['id'] ?>"><?= h($b['name']) ?></option><?php endforeach; ?></select></label>
 <div class="gx-chips" role="radiogroup" aria-label="Operación"><?php foreach (IMAGE_OPERATIONS as $op => $label): ?><label><input type="radio" name="operation" value="<?= $op ?>" <?= $op === $defaultOperation ? 'checked' : '' ?>><span><?= h($label) ?><?= $routes[$op]['ok'] ? '' : ' ·  no disponible' ?></span></label><?php endforeach; ?></div>
 <p class="gx-job" id="lab-route" role="status"></p>
 <label data-ops="generate">Escena publicitaria de marca<select name="brand_scene"><option value="">Generación libre</option><option value="street">Marquesina urbana y persona con café</option><option value="coffee">Vaso de café en contexto</option><option value="packaging">Packaging de producto</option><option value="retail">Escaparate y rótulo</option><option value="screen">Pantalla o móvil</option><option value="event">Evento y cartel</option></select><small>La escena se genera con colores de marca y superficie libre para aplicar después tu logotipo original.</small></label>
 <label data-ops="generate reference edit inpaint outpaint">Descripción o instrucción<textarea name="prompt" rows="3" maxlength="2000" placeholder="<?=$background?'Ej. fondo editorial de una cafetería luminosa, espacio negativo para titulares, sin texto ni logotipos':'Ej. cambia el fondo por una cocina luminosa de madera clara'?>"></textarea></label>
 <label data-ops="generate reference outpaint">Formato de destino<select name="format"><option value="portrait">Post 4:5</option><option value="square">Post 1:1</option><option value="story">Story 9:16</option><option value="wide">Horizontal 16:9</option></select></label>
 <label data-ops="upscale">Factor<select name="scale"><option value="2">×2</option><option value="4">×4 (solo worker neuronal)</option></select></label>
 </fieldset>
 <fieldset data-ops="edit inpaint outpaint remove_bg upscale retouch reference"><legend id="lab-pick-legend">Imagen de la biblioteca</legend>
 <div class="gx-photos" id="lab-images"><?php foreach ($images as $im): $prov = json_decode((string)$im['provenance'], true); ?><label data-brand="<?= (int)$im['brand_id'] ?>" title="<?= h($im['original_name'].($prov ? ' · '.$prov['engine'] : '')) ?>"><input type="checkbox" value="<?= (int)$im['id'] ?>"><img src="resources.php?file=<?= (int)$im['id'] ?>" alt="<?= h($im['original_name']) ?>" loading="lazy"></label><?php endforeach; ?></div>
 </fieldset>
 <fieldset data-ops="inpaint" hidden><legend>Pinta la zona a cambiar</legend><div class="lab-mask"><canvas id="lab-canvas" aria-label="Lienzo para marcar la zona"></canvas></div><label>Grosor del pincel<input type="range" id="lab-brush" min="10" max="160" value="60"></label><button type="button" class="gx-btn ghost" id="lab-clear">Borrar máscara</button></fieldset>
 <button class="gx-btn big" id="lab-run">Ejecutar</button>
</form>
<section class="lab-result" aria-live="polite"><h2>Resultado</h2><div id="lab-out"><p>El resultado aparecerá aquí junto al original.</p></div></section>
</div>
</main></body></html>
