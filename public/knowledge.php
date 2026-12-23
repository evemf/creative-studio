<?php
declare(strict_types=1);
require __DIR__.'/../src/core.php';
require_once __DIR__.'/../src/Knowledge.php';
session_boot();
header("Content-Security-Policy: default-src 'self'; form-action 'self'; frame-ancestors 'none'");
$db = db();
$ctx = auth_require_role($db, 'editor');
$tenant = (int)$ctx['tenant'];
$uid = (int)$ctx['user']['id'];
$isAdmin = !empty($ctx['user']['platform_admin']) || (ROLES[$ctx['user']['role']] ?? 0) >= ROLES['admin'];
$csrf = $_SESSION['csrf'] ??= bin2hex(random_bytes(32));
$config = studio_config();
$flash = ''; $error = ''; $search = null;
$s = $db->prepare('SELECT id,name FROM brands WHERE tenant_id=?'.brand_access_sql().' ORDER BY name'); $s->execute([$tenant]);
$brands = $s->fetchAll();
$brandIds = array_map('intval', array_column($brands, 'id'));
$scopeBrand = static function ($v) use ($brandIds): ?int { $b = (int)$v; if ($b && !in_array($b, $brandIds, true)) throw new InvalidArgumentException('Marca no disponible'); return $b ?: null; };
// Per-brand permissions also apply to documents: a user limited to some brands neither opens nor changes the
// others, and company-wide documents (which affect every brand) are read-only for them.
$scoped = ($GLOBALS['__brand_access'] ?? null) !== null;
$sourceFor = static function (int $id, bool $write = true) use ($db, $tenant, $brandIds, $scoped): array {
    $q = $db->prepare('SELECT * FROM knowledge_sources WHERE id=? AND tenant_id=?'); $q->execute([$id, $tenant]);
    $r = $q->fetch() ?: throw new InvalidArgumentException('Fuente no encontrada');
    $b = (int)$r['brand_id'];
    if ($scoped && ($b ? !in_array($b, $brandIds, true) || ($write && !brand_access_allows($b, 'editor')) : $write)) throw new InvalidArgumentException('Fuente no encontrada');
    return $r;
};
$agentKey = static function ($v): ?string { $a = strtolower(trim((string)$v)); return $a === '' ? null : $a; };
try { $embedder = Embedder::fromConfig($config); $embedInfo = $embedder->model.' · '.$embedder->dims.' dimensiones'; } catch (Throwable $e) { $embedder = null; $embedInfo = null; }

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals($csrf, (string)($_POST['csrf'] ?? ''))) { http_response_code(403); exit('Sesión caducada'); }
    @set_time_limit(300);
    try {
        switch ((string)($_POST['action'] ?? '')) {
            case 'add':
                $kind = (string)($_POST['kind'] ?? 'document');
                $brand = $scopeBrand($_POST['brand'] ?? 0); $agent = $agentKey($_POST['agent'] ?? '');
                if ($scoped && !$brand) throw new InvalidArgumentException('Elige la marca a la que pertenece el documento.');
                $added = 0; $dups = 0;
                $files = $_FILES['files'] ?? null;
                if ($files && is_array($files['name'])) {
                    foreach ($files['name'] as $i => $name) {
                        if ($files['error'][$i] === UPLOAD_ERR_NO_FILE) continue;
                        if ($files['error'][$i] !== UPLOAD_ERR_OK || !is_uploaded_file($files['tmp_name'][$i])) throw new InvalidArgumentException('No se pudo subir '.basename((string)$name));
                        [$text, $mime] = knowledge_extract($files['tmp_name'][$i], (string)$name);
                        $r = knowledge_add($db, $tenant, $brand, $agent, $kind, trim((string)($_POST['title'] ?? '')) ?: pathinfo((string)$name, PATHINFO_FILENAME), $text, $uid, 'upload:'.basename((string)$name), $mime);
                        $r['duplicate'] ? $dups++ : $added++;
                    }
                }
                if (trim((string)($_POST['body'] ?? '')) !== '') {
                    $r = knowledge_add($db, $tenant, $brand, $agent, $kind, (string)($_POST['title'] ?? ''), (string)$_POST['body'], $uid, 'manual', 'text/plain');
                    $r['duplicate'] ? $dups++ : $added++;
                }
                if (!$added && !$dups) throw new InvalidArgumentException('Escribe un texto o adjunta al menos un archivo');
                $flash = ($added === 1 ? '1 documento añadido' : "$added documentos añadidos").($dups ? ", $dups ya existían con el mismo contenido (no se duplican)" : '').'. Ya puedes usarlos para crear contenido.';
                break;
            case 'update':
                $sourceFor((int)($_POST['id'] ?? 0));
                knowledge_update($db, $tenant, (int)($_POST['id'] ?? 0), (string)($_POST['title'] ?? ''), (string)($_POST['body'] ?? ''), $uid);
                $flash = 'Fuente actualizada. Los próximos contenidos usarán esta versión.';
                break;
            case 'delete':
                $sourceFor((int)($_POST['id'] ?? 0));
                knowledge_delete($db, $tenant, (int)($_POST['id'] ?? 0), $uid);
                $flash = 'Fuente eliminada. Dejará de usarse en contenidos nuevos.';
                break;
            case 'index':
                if (!$isAdmin) throw new InvalidArgumentException('Solo administración');
                $n = knowledge_index_tick($db, $config, 5, $embedder, $tenant, 15.0);
                $flash = $embedder ? "$n fuente(s) indexadas con embeddings (máximo 15 s por petición; el resto continúa en segundo plano)." : 'Servicio de embeddings no disponible: las fuentes siguen disponibles por palabras clave.';
                break;
            case 'reindex':
                if (!$isAdmin) throw new InvalidArgumentException('Solo administración');
                $flash = knowledge_reindex($db, $tenant).' fuente(s) marcadas para reindexar.';
                break;
            case 'search':
                $q = trim((string)($_POST['q'] ?? ''));
                $search = ['q' => $q] + knowledge_search($db, $tenant, $q, ['brand' => $scopeBrand($_POST['brand'] ?? 0), 'agent' => $agentKey($_POST['agent'] ?? ''), 'limit' => 6], $embedder);
                break;
            default: throw new InvalidArgumentException('Acción no válida');
        }
    } catch (InvalidArgumentException | RuntimeException $e) { $error = $e->getMessage(); }
}
$filterBrand = isset($_GET['brand']) ? (int)$_GET['brand'] : -1;
$sql = 'SELECT s.id,s.brand_id,s.agent_key,s.kind,s.title,s.origin,s.status,s.error,s.chunk_count,s.version,s.flags,s.updated_at,b.name brand FROM knowledge_sources s LEFT JOIN brands b ON b.id=s.brand_id AND b.tenant_id=s.tenant_id WHERE s.tenant_id=?';
$args = [$tenant];
if ($scoped) $sql .= ' AND (s.brand_id IS NULL'.($brandIds ? ' OR s.brand_id IN ('.implode(',', $brandIds).')' : '').')';
if ($filterBrand === 0) $sql .= ' AND s.brand_id IS NULL'; elseif ($filterBrand > 0) { $sql .= ' AND s.brand_id=?'; $args[] = $filterBrand; }
if (!empty($_GET['kind']) && isset(KNOWLEDGE_KINDS[$_GET['kind']])) { $sql .= ' AND s.kind=?'; $args[] = $_GET['kind']; }
$s = $db->prepare($sql.' ORDER BY s.updated_at DESC LIMIT 200'); $s->execute($args);
$sources = $s->fetchAll();
$editing = null;
if (isset($_GET['edit'])) { try { $editing = $sourceFor((int)$_GET['edit']); } catch (InvalidArgumentException $e) { $error = $error ?: 'Este documento no está disponible.'; } }
$s = $db->prepare("SELECT status, COUNT(*) n FROM knowledge_sources WHERE tenant_id=? GROUP BY status"); $s->execute([$tenant]);
$counts = array_column($s->fetchAll(), 'n', 'status');
$s = $db->prepare('SELECT DISTINCT agent_key FROM knowledge_sources WHERE tenant_id=? AND agent_key IS NOT NULL UNION SELECT DISTINCT role FROM office_workers WHERE tenant_id=?'); $s->execute([$tenant, $tenant]);
$agents = array_values(array_filter($s->fetchAll(PDO::FETCH_COLUMN), fn($a) => preg_match('/^[a-z0-9_-]{2,60}$/D', (string)$a)));
$friendly = ['indexed' => 'Lista para usar', 'keyword' => 'Lista para usar', 'pending' => 'Preparándose', 'failed' => 'No se pudo leer'];
$statusLabel = ['indexed' => 'Indexada', 'keyword' => 'Solo palabras clave', 'pending' => 'Pendiente', 'failed' => 'Error'];
?><!doctype html><html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Conocimiento · Eveliax Studio</title>
<link rel="stylesheet" href="style.css"><link rel="stylesheet" href="studio.css"><link rel="stylesheet" href="workspace.css"><link rel="stylesheet" href="ai-config.css?v=3"><script src="studio.js?v=25" defer></script></head>
<body><main class="campaign-workspace ai-config"><?=auth_banner($db)?>
<header class="workspace-heading"><div><h1>Conocimiento</h1>
<p>Sube manuales, tarifas, preguntas frecuentes o normas de tu marca. El estudio los usa como fuente para crear contenido con datos reales.</p></div></header>
<?php if ($flash): ?><p class="notice" role="status"><?=h($flash)?></p><?php endif ?>
<?php if ($error): ?><p class="notice error" role="alert"><?=h($error)?></p><?php endif ?>
<section class="card" id="editor"><h2><?= $editing ? 'Editar «'.h($editing['title']).'»' : 'Añadir conocimiento' ?></h2>
<form method="post" enctype="multipart/form-data" class="ai-form"><input type="hidden" name="csrf" value="<?=h($csrf)?>">
<?php if ($editing): ?><input type="hidden" name="action" value="update"><input type="hidden" name="id" value="<?= (int)$editing['id'] ?>">
<label class="wide">Título<input name="title" required maxlength="190" value="<?=h($editing['title'])?>"></label>
<label class="wide">Contenido<textarea name="body" rows="14" required><?=h($editing['body'])?></textarea></label>
<div class="wide ai-row-actions"><button>Guardar</button><a class="button secondary" href="knowledge.php">Cancelar</a></div>
<?php else: ?><input type="hidden" name="action" value="add">
<label>Tipo<select name="kind"><?php foreach (KNOWLEDGE_KINDS as $k => $l): ?><option value="<?=$k?>"><?=h($l)?></option><?php endforeach ?></select></label>
<label>¿De qué marca es?<select name="brand"><?php if (!$scoped): ?><option value="0">Toda la empresa</option><?php endif ?><?php foreach ($brands as $b): ?><option value="<?= (int)$b['id'] ?>" <?= (int)($_GET['brand'] ?? 0) === (int)$b['id'] ? 'selected' : '' ?>><?=h($b['name'])?></option><?php endforeach ?></select></label>
<label>Título<input name="title" maxlength="190" placeholder="Se usa el nombre del archivo si lo dejas vacío"></label>
<label class="wide">Archivos (PDF con texto, Word, TXT, CSV o HTML; hasta 15 MB cada uno)<input type="file" name="files[]" multiple accept=".txt,.md,.csv,.html,.htm,.docx,.pdf"></label>
<?php if ($isAdmin): ?><details class="wide"><summary>Opciones avanzadas</summary><label>Reservar para un especialista<input name="agent" list="agent-keys" pattern="[a-z0-9_\-]{2,60}" placeholder="copywriter"></label></details><?php endif ?>
<label class="wide">o escribe el texto (preferencias, normas, ejemplos)<textarea name="body" rows="6"></textarea></label>
<p class="wide muted">Tus documentos solo se usan como fuente de información. Nunca se comparten con otras empresas.</p>
<div class="wide ai-row-actions"><button>Añadir</button></div><?php endif ?></form>
<datalist id="agent-keys"><?php foreach ($agents as $a): ?><option value="<?=h($a)?>"><?php endforeach ?></datalist></section>

<section class="card"><h2>Tus documentos</h2>
<?php if ($sources || $filterBrand !== -1 || !empty($_GET['kind'])): ?><form method="get" class="ai-inline"><label>Marca<select name="brand"><option value="-1">Todas</option><?php /* 0 stays out of the brand guard */ ?><option value="0" <?= $filterBrand === 0 ? 'selected' : '' ?>>Toda la empresa</option><?php foreach ($brands as $b): ?><option value="<?= (int)$b['id'] ?>" <?= $filterBrand === (int)$b['id'] ? 'selected' : '' ?>><?=h($b['name'])?></option><?php endforeach ?></select></label>
<label>Tipo<select name="kind"><option value="">Todos</option><?php foreach (KNOWLEDGE_KINDS as $k => $l): ?><option value="<?=$k?>" <?= ($_GET['kind'] ?? '') === $k ? 'selected' : '' ?>><?=h($l)?></option><?php endforeach ?></select></label><button class="secondary">Filtrar</button></form><?php endif ?>
<?php if (!$sources): ?><p class="muted">Aún no hay documentos aquí. Empieza por el manual de un producto o tus preguntas frecuentes: podrás convertirlos en tutoriales, carruseles y quizzes.</p><?php else: ?><ul class="kb-sources">
<?php foreach ($sources as $src): $flags = json_decode((string)$src['flags'], true) ?: []; $ready = in_array($src['status'], ['indexed', 'keyword'], true); $target = (int)$src['brand_id'] ?: (count($brands) === 1 ? (int)$brands[0]['id'] : 0); $mine = !$scoped || ((int)$src['brand_id'] && brand_access_allows((int)$src['brand_id'], 'editor')); ?><li>
<div><strong><?=h($src['title'])?></strong><p><?=h(KNOWLEDGE_KINDS[$src['kind']] ?? $src['kind'])?> · <?= $src['brand'] ? h($src['brand']) : 'Toda la empresa' ?> · <?=h($friendly[$src['status']] ?? $src['status'])?></p>
<?php if ($src['status'] === 'failed'): ?><p>Comprueba que el archivo contenga texto (no solo imágenes escaneadas) y vuelve a subirlo.</p><?php endif ?>
<?php if (!empty($flags['injection_suspected'])): ?><p><span class="pill warn">Posibles instrucciones incrustadas</span> Esas frases no se usarán para crear contenido.</p><?php endif ?>
<?php if ($isAdmin): ?><details><summary>Detalles técnicos</summary><small><?=h($statusLabel[$src['status']] ?? $src['status'])?> · S<?= (int)$src['id'] ?> · v<?= (int)$src['version'] ?> · <?= (int)$src['chunk_count'] ?> fragmentos<?= $src['origin'] ? ' · '.h(mb_strimwidth($src['origin'], 0, 40, '…')) : '' ?><?= $src['agent_key'] ? ' · especialista '.h($src['agent_key']) : '' ?><?= $src['error'] && $src['status'] !== 'indexed' ? '<br>'.h(mb_strimwidth($src['error'], 0, 90, '…')) : '' ?></small></details><?php endif ?></div>
<?php if ($ready && !$src['agent_key'] && in_array($src['kind'], ['document', 'manual', 'resource'], true) && $brands): ?><form method="get" action="assistant.php" class="kb-create"><input type="hidden" name="document" value="<?= (int)$src['id'] ?>"><?php if ($target): ?><input type="hidden" name="brand" value="<?= $target ?>"><?php else: ?><label>Para<select name="brand"><?php foreach ($brands as $b): ?><option value="<?= (int)$b['id'] ?>"><?=h($b['name'])?></option><?php endforeach ?></select></label><?php endif ?>
<label>Convertir en<select name="as"><option value="carousel">Carrusel</option><option value="reel">Vídeo tutorial</option><option value="faq">Preguntas frecuentes</option><option value="quiz">Quiz</option><option value="post">Post con un consejo</option></select></label><button>Crear</button></form><?php endif ?>
<?php if ($mine): ?><div class="ai-row-actions"><a href="knowledge.php?edit=<?= (int)$src['id'] ?>#editor">Editar</a><form method="post"><input type="hidden" name="csrf" value="<?=h($csrf)?>"><input type="hidden" name="id" value="<?= (int)$src['id'] ?>"><button name="action" value="delete" class="link">Eliminar</button></form></div><?php endif ?></li><?php endforeach ?></ul><?php endif ?></section>
<section class="card" id="search"><h2>Comprobar qué sabe el estudio</h2><p class="muted">Haz una pregunta como la haría tu clientela y verás en qué documento está la respuesta.</p>
<form method="post" class="ai-form"><input type="hidden" name="csrf" value="<?=h($csrf)?>"><input type="hidden" name="action" value="search">
<label class="wide">Pregunta o encargo<input name="q" required maxlength="500" value="<?=h((string)($search['q'] ?? ''))?>" placeholder="¿Qué tono usamos en Instagram?"></label>
<label>Marca<select name="brand"><option value="0">Toda la empresa</option><?php foreach ($brands as $b): ?><option value="<?= (int)$b['id'] ?>"><?=h($b['name'])?></option><?php endforeach ?></select></label>
<?php if ($isAdmin): ?><label>Especialista (opcional)<input name="agent" list="agent-keys" pattern="[a-z0-9_\-]{2,60}"></label><?php endif ?>
<div class="wide ai-row-actions"><button>Buscar</button></div></form>
<?php if ($search !== null): ?><p role="status"><?= $search['hits'] ? (count($search['hits']) === 1 ? '1 resultado' : count($search['hits']).' resultados') : 'No hay ninguna respuesta en tus documentos. Añade uno que lo explique.' ?><?php if ($isAdmin): ?> <small>· búsqueda <?= $search['mode'] === 'hybrid' ? 'semántica y por palabras clave' : 'solo palabras clave' ?></small><?php endif ?></p>
<ol class="kb-hits"><?php foreach ($search['hits'] as $hit): ?><li><header><strong><?=h($hit['title'])?></strong><?= $hit['heading'] ? ' › '.h($hit['heading']) : '' ?> <code>[<?=h($hit['citation'])?>]</code><?php if ($hit['suspicious']): ?> <span class="pill warn">Posibles instrucciones incrustadas</span><?php endif ?></header>
<blockquote><?=nl2br(h(mb_strimwidth($hit['excerpt'], 0, 600, '…')))?></blockquote></li><?php endforeach ?></ol><?php endif ?></section>

<?php if ($isAdmin): ?><details class="card" id="advanced"><summary>Configuración avanzada</summary>
<p class="ai-meter"><span>Búsqueda semántica: <strong><?= $embedInfo ? h($embedInfo) : 'no disponible (se usa búsqueda por palabras clave)' ?></strong></span>
<?php foreach ($statusLabel as $k => $l): ?><span><?=h($l)?>: <strong><?= (int)($counts[$k] ?? 0) ?></strong></span><?php endforeach ?></p>

<div class="ai-actions"><form method="post"><input type="hidden" name="csrf" value="<?=h($csrf)?>"><button name="action" value="index" class="secondary">Indexar pendientes</button></form><form method="post"><input type="hidden" name="csrf" value="<?=h($csrf)?>"><button name="action" value="reindex" class="secondary">Reindexar todo</button></form></div></details><?php endif ?>
</main></body></html>
