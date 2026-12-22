<?php
declare(strict_types=1);
require __DIR__.'/../src/core.php';
require_once __DIR__.'/../src/AdminNavigation.php';
require_once __DIR__.'/../src/CustomModels.php';
session_boot();
header("Content-Security-Policy: default-src 'self'; frame-ancestors 'none'; form-action 'self'");
$db = db();
$ctx = auth_require_role($db, 'admin');
$isRoot = !empty($ctx['user']['platform_admin']);
$platform = $isRoot && ($_GET['scope'] ?? $_POST['scope'] ?? '') === 'platform';
$tenant = $platform ? 0 : (int)$ctx['tenant'];
$uid = (int)$ctx['user']['id'];
$csrf = $_SESSION['csrf'] ??= bin2hex(random_bytes(32));
$config = studio_config();
$self = 'custom-models.php'.($platform ? '?scope=platform' : '');
$flash = ''; $error = ''; $evalReport = null;

if (isset($_GET['modelfile'])) {
    $s = $db->prepare('SELECT ollama_name, modelfile FROM custom_model_versions WHERE id=? AND tenant_id=?');
    $s->execute([(int)$_GET['modelfile'], $tenant]);
    $v = $s->fetch();
    if (!$v) { http_response_code(404); exit; }
    header('Content-Type: text/plain; charset=utf-8');
    header('Content-Disposition: attachment; filename="'.preg_replace('/[^a-z0-9.-]+/', '-', $v['ollama_name']).'.Modelfile"');
    echo "# Creative Studio · ".$v['ollama_name']."\n# Uso en el servidor de Ollama: ollama create ".$v['ollama_name']." -f <este archivo>\n".$v['modelfile'];
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals($csrf, (string)($_POST['csrf'] ?? ''))) { http_response_code(403); exit; }
    @set_time_limit(600);
    $id = (int)($_POST['id'] ?? 0);
    try {
        switch ((string)($_POST['action'] ?? '')) {
            case 'save':
                $params = [];
                foreach (array_keys(CUSTOM_MODEL_PARAMS) as $k) $params[$k] = trim((string)($_POST['p_'.$k] ?? ''));
                $cases = [];
                foreach (preg_split('/\R/u', trim((string)($_POST['cases'] ?? ''))) ?: [] as $line) {
                    if (trim($line) === '') continue;
                    // prompt | idioma | máx. palabras | debe incluir (;) | debe evitar (;)
                    $f = array_map('trim', explode('|', $line));
                    $cases[] = ['prompt' => $f[0], 'language' => $f[1] ?? '', 'max_words' => (int)($f[2] ?? 0),
                        'must_include' => array_filter(explode(';', $f[3] ?? '')), 'must_avoid' => array_filter(explode(';', $f[4] ?? ''))];
                }
                $id = custom_model_save($db, $tenant, $uid, ['slug' => $_POST['slug'] ?? '', 'name' => $_POST['name'] ?? '', 'specialization' => $_POST['specialization'] ?? '',
                    'method' => $_POST['method'] ?? 'instructions', 'base_model' => $_POST['base_model'] ?? '', 'system_prompt' => $_POST['system_prompt'] ?? '',
                    'parameters' => $params, 'think' => $_POST['think'] ?? 'off', 'adapter_ref' => $_POST['adapter_ref'] ?? '', 'eval_cases' => $cases], $id ?: null);
                $flash = 'Definición guardada. Constrúyela para crear una versión utilizable.';
                break;
            case 'build':
                $r = custom_model_build($db, $config, $tenant, $uid, $id);
                $flash = $r['unchanged'] ? 'Sin cambios: la versión activa ya corresponde a esta configuración.' : 'Versión '.$r['version'].' creada en Ollama como '.$r['ollama_name'].' (reutiliza los pesos del modelo base).';
                break;
            case 'activate':
                custom_model_activate($db, $config, $tenant, $uid, $id, (int)($_POST['version'] ?? 0));
                $flash = 'Versión activada.';
                break;
            case 'evaluate':
                $evalReport = custom_model_evaluate($db, $config, $tenant, $uid, $id, null, (int)$ctx['tenant']);
                $flash = count(array_filter($evalReport, fn($r) => $r['passed'])).' de '.count($evalReport).' casos superados.';
                break;
            case 'retire':
                if (($_POST['confirm'] ?? '') !== 'retirar') throw new InvalidArgumentException('Escribe «retirar» para confirmar');
                $left = custom_model_retire($db, $config, $tenant, $uid, $id);
                $flash = 'Modelo retirado.'.($left ? ' No se pudo borrar de Ollama: '.implode(', ', $left) : '');
                break;
            default:
                throw new InvalidArgumentException('Acción no válida');
        }
    } catch (InvalidArgumentException | RuntimeException $e) {
        $error = $e->getMessage();
    }
}

$bases = custom_model_bases($db);
$s = $db->prepare("SELECT * FROM custom_models WHERE tenant_id=? ORDER BY status='retired', name");
$s->execute([$tenant]);
$models = $s->fetchAll();
$editing = null;
if (isset($_GET['edit'])) foreach ($models as $m) if ((int)$m['id'] === (int)$_GET['edit'] && $m['status'] !== 'retired') $editing = $m;
$versions = [];
$s = $db->prepare('SELECT * FROM custom_model_versions WHERE tenant_id=? ORDER BY version DESC');
$s->execute([$tenant]);
foreach ($s->fetchAll() as $v) $versions[(int)$v['custom_model_id']][] = $v;
$latestEval = [];
foreach ($db->query("SELECT model_key, value, passed, created_at FROM model_evaluations WHERE model_key LIKE 'custom:%' AND task='suite' ORDER BY id")->fetchAll() as $e) $latestEval[$e['model_key']] = $e;
$ollamaOk = null;
try { OllamaAdmin::fromConfig($config); $ollamaOk = true; } catch (RuntimeException $e) { $ollamaOk = $e->getMessage(); }
$e = $editing;
$p = $e ? json_decode($e['parameters'], true) : ['temperature' => 0.7, 'top_p' => 0.9, 'num_ctx' => 8192];
$caseLines = $e ? implode("\n", array_map(fn($c) => implode(' | ', [$c['prompt'], $c['language'], $c['max_words'] ?: '', implode(';', $c['must_include']), implode(';', $c['must_avoid'])]), json_decode((string)$e['eval_cases'], true) ?: [])) : '';
$statusLabel = ['draft' => 'Borrador', 'active' => 'Activo', 'retired' => 'Retirado', 'building' => 'Construyendo', 'failed' => 'Fallida', 'superseded' => 'Anterior'];
?><!doctype html><html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Modelos personalizados · Eveliax Studio</title>
<link rel="stylesheet" href="style.css"><link rel="stylesheet" href="studio.css"><link rel="stylesheet" href="workspace.css"><link rel="stylesheet" href="ai-config.css?v=1"><script src="studio.js?v=25" defer></script><link rel="stylesheet" href="platform-nav.css?v=2"></head>
<body><main class="campaign-workspace ai-config"><?=auth_banner($db)?><?=platform_navigation($db,'custom-models.php')?>
<header class="workspace-heading"><div><small><?= $platform ? 'PLATAFORMA' : 'TU EMPRESA' ?> · INTELIGENCIA</small><h1>Modelos personalizados</h1>
<p>Especializa un modelo abierto del servidor propio con instrucciones, parámetros y, más adelante, conocimiento. <strong>No es un reentrenamiento:</strong> cada versión es un Modelfile que reutiliza los pesos del modelo base.</p></div>
<div class="ai-actions"><?php if ($isRoot): ?><a class="button secondary" href="custom-models.php<?= $platform ? '' : '?scope=platform' ?>"><?= $platform ? 'Modelos de mi empresa' : 'Modelos de plataforma' ?></a><?php endif ?><a class="button" href="<?=h($self)?><?= $platform ? '&' : '?' ?>edit=0#editor">Nuevo modelo</a></div></header>
<?php if ($flash): ?><p class="notice" role="status"><?=h($flash)?></p><?php endif ?>
<?php if ($error): ?><p class="notice error" role="alert"><?=h($error)?></p><?php endif ?>
<?php if ($ollamaOk !== true): ?><p class="notice error">Ollama no disponible para gestión: <?=h((string)$ollamaOk)?></p><?php endif ?>
<?php if (!$bases): ?><p class="notice">No hay modelos base aprobados. La superadministración debe habilitar un modelo Ollama propio con licencia comercial.</p><?php endif ?>

<section class="ai-methods" aria-label="Qué significa cada método">
<?php foreach (['instructions' => 'Instrucciones, ejemplos de estilo y parámetros de inferencia. Mismos pesos.', 'rag' => 'Instrucciones + fragmentos recuperados de tu conocimiento en cada petición. Mismos pesos.', 'lora' => 'Adaptador entrenado fuera de la plataforma e importado en el servidor. Cambia el comportamiento con pocos pesos extra.', 'training' => 'Entrenamiento completo: no disponible en esta plataforma.'] as $k => $d): ?>
<div class="ai-method<?= $k === 'training' ? ' is-off' : '' ?>"><strong><?=h(CUSTOM_MODEL_METHODS[$k] ?? 'Entrenamiento real')?></strong><span><?=h($d)?></span></div><?php endforeach ?></section>

<section class="card"><h2>Modelos</h2>
<?php if (!$models): ?><p class="muted">Todavía no hay modelos personalizados.</p><?php endif ?>
<div class="ai-list">
<?php foreach ($models as $m): $mv = $versions[(int)$m['id']] ?? []; ?>
<article class="ai-item status-<?=h($m['status'])?>"><header><div><strong><?=h($m['name'])?></strong> <code><?=h($m['slug'])?></code><br><small><?=h(CUSTOM_MODEL_METHODS[$m['method']])?> · base <?=h($m['base_model'])?> · razonamiento <?=h($m['think'])?></small></div><span class="pill"><?=h($statusLabel[$m['status']] ?? $m['status'])?></span></header>
<?php if ($m['specialization']): ?><p><?=h($m['specialization'])?></p><?php endif ?>
<?php if ($mv): ?><table class="ai-versions"><thead><tr><th>Versión</th><th>Nombre en Ollama</th><th>Estado</th><th>Evaluación</th><th></th></tr></thead><tbody>
<?php foreach ($mv as $v): $ev = $latestEval['custom:'.$m['id'].':v'.$v['version']] ?? null; ?><tr><td>v<?= (int)$v['version'] ?></td><td><code><?=h($v['ollama_name'])?></code></td><td><?=h($statusLabel[$v['status']] ?? $v['status'])?><?= $v['error'] ? '<br><small>'.h($v['error']).'</small>' : '' ?></td>
<td><?= $ev ? h(round((float)$ev['value'] * 100).' % · '.substr($ev['created_at'], 0, 10)) : '—' ?></td>
<td class="ai-row-actions"><a href="<?=h($self)?><?= $platform ? '&' : '?' ?>modelfile=<?= (int)$v['id'] ?>">Modelfile</a><?php if ($v['status'] === 'superseded' && $m['status'] !== 'retired'): ?><form method="post"><input type="hidden" name="csrf" value="<?=h($csrf)?>"><input type="hidden" name="scope" value="<?= $platform ? 'platform' : '' ?>"><input type="hidden" name="id" value="<?= (int)$m['id'] ?>"><input type="hidden" name="version" value="<?= (int)$v['id'] ?>"><button name="action" value="activate" class="link">Activar</button></form><?php endif ?></td></tr><?php endforeach ?>
</tbody></table><?php endif ?>
<?php if ($m['status'] !== 'retired'): ?><div class="ai-row-actions">
<a class="button secondary" href="<?=h($self)?><?= $platform ? '&' : '?' ?>edit=<?= (int)$m['id'] ?>#editor">Editar</a>
<form method="post"><input type="hidden" name="csrf" value="<?=h($csrf)?>"><input type="hidden" name="scope" value="<?= $platform ? 'platform' : '' ?>"><input type="hidden" name="id" value="<?= (int)$m['id'] ?>"><button name="action" value="build" <?= $ollamaOk === true ? '' : 'disabled' ?>>Construir versión</button></form>
<form method="post"><input type="hidden" name="csrf" value="<?=h($csrf)?>"><input type="hidden" name="scope" value="<?= $platform ? 'platform' : '' ?>"><input type="hidden" name="id" value="<?= (int)$m['id'] ?>"><button name="action" value="evaluate" class="secondary" <?= $m['active_version_id'] ? '' : 'disabled' ?>>Evaluar</button></form>
<details><summary>Retirar</summary><form method="post" class="ai-inline"><input type="hidden" name="csrf" value="<?=h($csrf)?>"><input type="hidden" name="scope" value="<?= $platform ? 'platform' : '' ?>"><input type="hidden" name="id" value="<?= (int)$m['id'] ?>"><label>Escribe «retirar»<input name="confirm" required pattern="retirar"></label><button name="action" value="retire" class="secondary">Retirar y borrar de Ollama</button></form></details>
</div><?php endif ?></article>
<?php endforeach ?></div></section>

<?php if ($evalReport): ?><section class="card"><h2>Resultado de la evaluación</h2><ol class="ai-eval"><?php foreach ($evalReport as $r): ?><li class="<?= $r['passed'] ? 'ok' : 'down' ?>"><strong><?= $r['passed'] ? 'Superado' : 'No superado' ?></strong> · <?= (int)$r['latency_ms'] ?> ms
<ul><?php foreach ($r['checks'] as $k => $ok): ?><li><?= $ok ? '✓' : '✗' ?> <?=h($k)?></li><?php endforeach ?></ul><?php if ($r['error']): ?><p class="muted"><?=h($r['error'])?></p><?php endif ?><blockquote><?=h($r['answer'])?></blockquote></li><?php endforeach ?></ol></section><?php endif ?>

<?php if (isset($_GET['edit'])): ?>
<section class="card" id="editor"><h2><?= $e ? 'Editar '.h($e['name']) : 'Nuevo modelo personalizado' ?></h2>
<form method="post" class="ai-form"><input type="hidden" name="csrf" value="<?=h($csrf)?>"><input type="hidden" name="scope" value="<?= $platform ? 'platform' : '' ?>"><input type="hidden" name="id" value="<?= (int)($e['id'] ?? 0) ?>">
<label>Nombre<input name="name" required maxlength="120" value="<?=h((string)($e['name'] ?? ''))?>"></label>
<label>Identificador<input name="slug" required pattern="[a-z0-9][a-z0-9\-]{1,38}[a-z0-9]" value="<?=h((string)($e['slug'] ?? ''))?>" <?= $e ? 'readonly' : '' ?>></label>
<label class="wide">Especialidad<input name="specialization" maxlength="300" value="<?=h((string)($e['specialization'] ?? ''))?>" placeholder="Copys breves para Instagram en catalán con el tono de la marca"></label>
<label>Método<select name="method"><?php foreach (CUSTOM_MODEL_METHODS as $k => $l): ?><option value="<?=$k?>" <?= ($e['method'] ?? 'instructions') === $k ? 'selected' : '' ?>><?=h($l)?></option><?php endforeach ?></select></label>
<label>Modelo base<select name="base_model" required><?php foreach ($bases as $b): ?><option value="<?=h($b['model'])?>" <?= ($e['base_model'] ?? '') === $b['model'] ? 'selected' : '' ?>><?=h($b['label'].' · '.$b['license'])?></option><?php endforeach ?></select></label>
<label>Razonamiento<select name="think"><?php foreach (['off' => 'Desactivado (más rápido)', 'low' => 'Bajo', 'medium' => 'Medio', 'high' => 'Alto', 'on' => 'Activado'] as $k => $l): ?><option value="<?=$k?>" <?= ($e['think'] ?? 'off') === $k ? 'selected' : '' ?>><?=h($l)?></option><?php endforeach ?></select></label>
<label>Adaptador LoRA (solo método LoRA)<input name="adapter_ref" value="<?=h((string)($e['adapter_ref'] ?? ''))?>" placeholder="/models/adapters/marca.gguf"></label>
<label class="wide">Instrucciones de sistema<textarea name="system_prompt" rows="8" required minlength="20" maxlength="8000"><?=h((string)($e['system_prompt'] ?? ''))?></textarea></label>
<fieldset class="wide ai-params"><legend>Parámetros de inferencia</legend><?php foreach (CUSTOM_MODEL_PARAMS as $k => [$min, $max]): ?><label><?=h($k)?><input name="p_<?=$k?>" inputmode="decimal" value="<?=h((string)($p[$k] ?? ''))?>" placeholder="<?=h("$min–$max")?>"></label><?php endforeach ?></fieldset>
<label class="wide">Casos de evaluación (uno por línea: consulta | idioma ca/es/en | máx. palabras | debe incluir; … | debe evitar; …)<textarea name="cases" rows="4"><?=h($caseLines)?></textarea></label>
<div class="wide ai-row-actions"><button name="action" value="save">Guardar definición</button><a class="button secondary" href="<?=h($self)?>">Cancelar</a></div></form></section>
<?php endif ?>
</main></body></html>
