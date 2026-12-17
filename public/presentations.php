<?php
declare(strict_types=1);
require __DIR__.'/../src/core.php';
require_once __DIR__.'/../src/Presentation.php';
session_boot();
header("Content-Security-Policy: default-src 'self'; img-src 'self'; frame-ancestors 'none'; form-action 'self'");
$db = db();
$ctx = auth_require_role($db, 'editor');
$tenant = (int)$ctx['tenant']; $uid = (int)$ctx['user']['id'];
$csrf = $_SESSION['csrf'] ??= bin2hex(random_bytes(32));
$error = '';
$s = $db->prepare('SELECT id,name FROM brands WHERE tenant_id=?'.brand_access_sql().' ORDER BY name'); $s->execute([$tenant]); $brands = $s->fetchAll();
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals($csrf, (string)($_POST['csrf'] ?? ''))) { http_response_code(403); exit; }
    try {
        if (($_POST['action'] ?? '') === 'create') {
            $id = presentation_create($db, $tenant, (int)($_POST['brand'] ?? 0), $uid, (string)($_POST['topic'] ?? ''), (string)($_POST['language'] ?? 'ca'), (int)($_POST['slides'] ?? 8), !empty($_POST['grounded']));
            header('Location: presentations.php?id='.$id); exit;
        }
        if (($_POST['action'] ?? '') === 'edit') {
            $s = $db->prepare('SELECT outline FROM presentations WHERE id=? AND tenant_id=?'); $s->execute([(int)$_POST['id'], $tenant]);
            $o = json_decode((string)$s->fetchColumn(), true) ?: throw new InvalidArgumentException('Presentación no disponible');
            $o['title'] = (string)($_POST['title'] ?? $o['title']);
            foreach ($o['slides'] as $i => &$sl) {
                $sl['title'] = (string)($_POST['slide_title'][$i] ?? $sl['title']);
                $lines = array_values(array_filter(array_map('trim', explode("\n", (string)($_POST['slide_body'][$i] ?? '')))));
                if (in_array($sl['layout'], ['bullets'], true)) $sl['bullets'] = $lines;
                elseif ($sl['layout'] === 'quote') $sl['quote'] = implode(' ', $lines);
                elseif ($sl['layout'] !== 'two_column') $sl['subtitle'] = implode(' ', $lines);
                $sl['notes'] = (string)($_POST['slide_notes'][$i] ?? $sl['notes']);
            }
            unset($sl);
            presentation_edit_outline($db, $tenant, (int)$_POST['id'], $o);
            header('Location: presentations.php?id='.(int)$_POST['id']); exit;
        }
    } catch (InvalidArgumentException | RuntimeException $e) { $error = $e->getMessage(); }
}
$view = null;
if (isset($_GET['id'])) { $s = $db->prepare('SELECT * FROM presentations WHERE id=? AND tenant_id=?'); $s->execute([(int)$_GET['id'], $tenant]); $view = $s->fetch() ?: null; }
$s = $db->prepare('SELECT id,topic,language,status,created_at FROM presentations WHERE tenant_id=? ORDER BY id DESC LIMIT 20'); $s->execute([$tenant]); $list = $s->fetchAll();
$status = ['queued' => 'Escribiendo', 'rendering' => 'Maquetando', 'done' => 'Lista', 'failed' => 'Error'];
$langs = ['ca' => 'Català', 'es' => 'Castellano', 'en' => 'English'];
$layoutName = ['cover' => 'Portada', 'section' => 'Sección', 'bullets' => 'Puntos', 'two_column' => 'Dos columnas', 'quote' => 'Cita', 'closing' => 'Cierre'];
?><!doctype html><html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Presentaciones · Eveliax Studio</title>
<?php if ($view && in_array($view['status'], ['queued', 'rendering'], true)): ?><meta http-equiv="refresh" content="8"><?php endif ?>
<link rel="stylesheet" href="style.css"><link rel="stylesheet" href="studio.css"><link rel="stylesheet" href="workspace.css"><link rel="stylesheet" href="ai-config.css?v=5"><script src="studio.js?v=25" defer></script></head>
<body><main class="campaign-workspace ai-config"><?=auth_banner($db)?>
<header class="workspace-heading"><div><small>CREAR</small><h1>Presentaciones</h1><p>Del tema a una presentación con tu marca: estructura basada en tus documentos, diseño 16:9, PDF y PowerPoint editable.</p></div>
<div class="ai-actions"><a class="button secondary" href="knowledge.php">Conocimiento</a></div></header>
<?php if ($error): ?><p class="notice error" role="alert"><?=h($error)?></p><?php endif ?>
<?php if ($view): $o = json_decode((string)$view['outline'], true); $sources = json_decode((string)$view['sources'], true) ?: []; ?>
<section class="card"><h2><?=h($o['title'] ?? $view['topic'])?> <span class="pill status-<?= $view['status'] === 'done' ? 'done' : ($view['status'] === 'failed' ? 'failed' : 'waiting_approval') ?>"><?=h($status[$view['status']] ?? $view['status'])?></span></h2>
<p class="muted"><?=h($view['topic'])?> · <?=h($langs[$view['language']])?></p>
<?php if ($view['error']): ?><p class="notice error"><?=h($view['error'])?></p><?php endif ?>
<?php if ($view['pdf_resource_id']): ?><p class="ai-row-actions"><a class="button" href="resources.php?file=<?= (int)$view['pdf_resource_id'] ?>" target="_blank" rel="noopener">Ver PDF</a> <a class="button secondary" href="resources.php?file=<?= (int)$view['pdf_resource_id'] ?>&amp;download">Descargar PDF</a> <a class="button secondary" href="resources.php?file=<?= (int)$view['pptx_resource_id'] ?>&amp;download">Descargar PowerPoint</a></p><?php endif ?>
<?php if ($o): ?><form method="post" class="deck-outline"><input type="hidden" name="csrf" value="<?=h($csrf)?>"><input type="hidden" name="action" value="edit"><input type="hidden" name="id" value="<?= (int)$view['id'] ?>">
<label>Título<input name="title" maxlength="120" value="<?=h($o['title'])?>"></label>
<?php foreach ($o['slides'] as $i => $sl): $body = match ($sl['layout']) { 'bullets' => implode("\n", $sl['bullets']), 'quote' => $sl['quote'], 'two_column' => '', default => $sl['subtitle'] }; ?>
<fieldset class="deck-slide"><legend><?= $i + 1 ?> · <?=h($layoutName[$sl['layout']])?></legend>
<input name="slide_title[<?=$i?>]" maxlength="110" value="<?=h($sl['title'])?>" aria-label="Título de la diapositiva <?= $i + 1 ?>">
<?php if ($sl['layout'] !== 'two_column'): ?><textarea name="slide_body[<?=$i?>]" rows="<?= $sl['layout'] === 'bullets' ? 4 : 2 ?>" aria-label="Contenido (una línea por punto)"><?=h($body)?></textarea><?php else: ?><p class="muted"><?=h(implode(' · ', $sl['left']))?> | <?=h(implode(' · ', $sl['right']))?></p><?php endif ?>
<details><summary>Notas del orador</summary><textarea name="slide_notes[<?=$i?>]" rows="3" maxlength="1500"><?=h($sl['notes'])?></textarea></details></fieldset>
<?php endforeach ?>
<button <?= in_array($view['status'], ['done', 'failed'], true) ? '' : 'disabled' ?>>Guardar y volver a maquetar</button></form><?php endif ?>
<?php if ($sources): ?><details><summary>Fuentes (<?= count($sources) ?>)</summary><ul><?php foreach ($sources as $src): ?><li><code>[<?=h($src['citation'])?>]</code> <?=h($src['title'])?><?= $src['heading'] ? ' › '.h($src['heading']) : '' ?></li><?php endforeach ?></ul></details><?php endif ?>
</section>
<?php endif ?>
<section class="card"><h2>Nueva presentación</h2><?php if (!$brands): ?><p class="notice">Crea primero una marca para aplicar sus colores y tipografías.</p><?php else: ?><form method="post" class="ai-form"><input type="hidden" name="csrf" value="<?=h($csrf)?>"><input type="hidden" name="action" value="create">
<label class="wide">Tema y objetivo<textarea name="topic" rows="3" required minlength="5" maxlength="1000" placeholder="Presentación para inversores sobre la apertura del segundo local"></textarea></label>
<label>Marca<select name="brand"><?php foreach ($brands as $b): ?><option value="<?= (int)$b['id'] ?>"><?=h($b['name'])?></option><?php endforeach ?></select></label>
<label>Idioma<select name="language"><?php foreach ($langs as $k => $l): ?><option value="<?=$k?>"><?=$l?></option><?php endforeach ?></select></label>
<label>Diapositivas<input type="number" name="slides" min="4" max="15" value="8"></label>
<label class="check"><input type="checkbox" name="grounded" value="1" checked> Solo con datos de mis documentos (citados en las notas)</label>
<div class="wide ai-row-actions"><button>Crear presentación</button></div></form><?php endif ?></section>
<?php if ($list): ?><section class="card"><h2>Mis presentaciones</h2><ul class="ai-runs"><?php foreach ($list as $p): ?><li><a href="presentations.php?id=<?= (int)$p['id'] ?>"><?=h(mb_strimwidth($p['topic'], 0, 80, '…'))?></a> <small><?=h($langs[$p['language']])?></small> <span class="pill"><?=h($status[$p['status']] ?? $p['status'])?></span></li><?php endforeach ?></ul></section><?php endif ?>
</main></body></html>
