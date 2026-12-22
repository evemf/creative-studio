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
                $flash = "$added fuente(s) añadidas".($dups ? ", $dups ya existían con el mismo contenido (no se duplican)" : '').'. Ya se pueden buscar por palabras clave; la búsqueda semántica se activa al indexarlas.';
                break;
            case 'update':
                knowledge_update($db, $tenant, (int)($_POST['id'] ?? 0), (string)($_POST['title'] ?? ''), (string)($_POST['body'] ?? ''), $uid);
                $flash = 'Fuente actualizada; se reindexará reutilizando los fragmentos que no han cambiado.';
                break;
            case 'delete':
                knowledge_delete($db, $tenant, (int)($_POST['id'] ?? 0), $uid);
                $flash = 'Fuente eliminada con todos sus fragmentos.';
                break;
            case 'index':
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
if ($filterBrand === 0) $sql .= ' AND s.brand_id IS NULL'; elseif ($filterBrand > 0) { $sql .= ' AND s.brand_id=?'; $args[] = $filterBrand; }
if (!empty($_GET['kind']) && isset(KNOWLEDGE_KINDS[$_GET['kind']])) { $sql .= ' AND s.kind=?'; $args[] = $_GET['kind']; }
$s = $db->prepare($sql.' ORDER BY s.updated_at DESC LIMIT 200'); $s->execute($args);
$sources = $s->fetchAll();
$editing = null;
if (isset($_GET['edit'])) { $s = $db->prepare('SELECT * FROM knowledge_sources WHERE id=? AND tenant_id=?'); $s->execute([(int)$_GET['edit'], $tenant]); $editing = $s->fetch() ?: null; }
$s = $db->prepare("SELECT status, COUNT(*) n FROM knowledge_sources WHERE tenant_id=? GROUP BY status"); $s->execute([$tenant]);
$counts = array_column($s->fetchAll(), 'n', 'status');
$s = $db->prepare('SELECT DISTINCT agent_key FROM knowledge_sources WHERE tenant_id=? AND agent_key IS NOT NULL UNION SELECT DISTINCT role FROM office_workers WHERE tenant_id=?'); $s->execute([$tenant, $tenant]);
$agents = array_values(array_filter($s->fetchAll(PDO::FETCH_COLUMN), fn($a) => preg_match('/^[a-z0-9_-]{2,60}$/D', (string)$a)));
$statusLabel = ['indexed' => 'Indexada', 'keyword' => 'Solo palabras clave', 'pending' => 'Pendiente', 'failed' => 'Error'];
?><!doctype html><html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Conocimiento y memoria · Eveliax Studio</title>
<link rel="stylesheet" href="style.css"><link rel="stylesheet" href="studio.css"><link rel="stylesheet" href="workspace.css"><link rel="stylesheet" href="ai-config.css?v=2"><script src="studio.js?v=25" defer></script></head>
<body><main class="campaign-workspace ai-config"><?=auth_banner($db)?>
<header class="workspace-heading"><div><small>INTELIGENCIA</small><h1>Conocimiento y memoria</h1>
<p>Documentos, manuales, ejemplos aprobados, preferencias y memoria de los agentes. Solo tu empresa los ve; cada marca y cada agente reciben únicamente lo que les corresponde. Las respuestas citan el fragmento exacto que usan.</p></div>
<div class="ai-actions"><form method="post"><input type="hidden" name="csrf" value="<?=h($csrf)?>"><button name="action" value="index" class="secondary">Indexar pendientes</button></form>
<?php if ($isAdmin): ?><form method="post"><input type="hidden" name="csrf" value="<?=h($csrf)?>"><button name="action" value="reindex" class="secondary">Reindexar todo</button></form><?php endif ?></div></header>
<?php if ($flash): ?><p class="notice" role="status"><?=h($flash)?></p><?php endif ?>
<?php if ($error): ?><p class="notice error" role="alert"><?=h($error)?></p><?php endif ?>
<p class="ai-meter"><span>Búsqueda semántica: <strong><?= $embedInfo ? h($embedInfo) : 'no disponible (se usa búsqueda por palabras clave)' ?></strong></span>
<?php foreach ($statusLabel as $k => $l): ?><span><?=h($l)?>: <strong><?= (int)($counts[$k] ?? 0) ?></strong></span><?php endforeach ?></p>

<section class="card"><h2>Probar la búsqueda</h2>
<form method="post" class="ai-form"><input type="hidden" name="csrf" value="<?=h($csrf)?>"><input type="hidden" name="action" value="search">
<label class="wide">Pregunta o encargo<input name="q" required maxlength="500" value="<?=h((string)($search['q'] ?? ''))?>" placeholder="¿Qué tono usamos en Instagram?"></label>
<label>Marca<select name="brand"><option value="0">Toda la empresa</option><?php foreach ($brands as $b): ?><option value="<?= (int)$b['id'] ?>"><?=h($b['name'])?></option><?php endforeach ?></select></label>
<label>Agente (opcional)<input name="agent" list="agent-keys" pattern="[a-z0-9_\-]{2,60}"></label>
<div class="wide ai-row-actions"><button>Buscar</button></div></form>
<?php if ($search !== null): ?><p class="muted">Modo: <?= $search['mode'] === 'hybrid' ? 'semántico + palabras clave' : ($search['mode'] === 'keyword' ? 'solo palabras clave' : 'sin consulta') ?> · <?= count($search['hits']) ?> fragmento(s)</p>
<ol class="kb-hits"><?php foreach ($search['hits'] as $hit): ?><li><header><code>[<?=h($hit['citation'])?>]</code> <strong><?=h($hit['title'])?></strong><?= $hit['heading'] ? ' › '.h($hit['heading']) : '' ?> <small>caracteres <?= (int)$hit['char_start'] ?>–<?= (int)$hit['char_end'] ?><?= $hit['similarity'] !== null ? ' · similitud '.h((string)$hit['similarity']) : '' ?></small><?php if ($hit['suspicious']): ?> <span class="pill warn">Posibles instrucciones incrustadas</span><?php endif ?></header>
<blockquote><?=nl2br(h(mb_strimwidth($hit['excerpt'], 0, 600, '…')))?></blockquote></li><?php endforeach ?></ol><?php endif ?></section>

<section class="card" id="editor"><h2><?= $editing ? 'Editar «'.h($editing['title']).'»' : 'Añadir conocimiento' ?></h2>
<form method="post" enctype="multipart/form-data" class="ai-form"><input type="hidden" name="csrf" value="<?=h($csrf)?>">
<?php if ($editing): ?><input type="hidden" name="action" value="update"><input type="hidden" name="id" value="<?= (int)$editing['id'] ?>">
<label class="wide">Título<input name="title" required maxlength="190" value="<?=h($editing['title'])?>"></label>
<label class="wide">Contenido<textarea name="body" rows="14" required><?=h($editing['body'])?></textarea></label>
<div class="wide ai-row-actions"><button>Guardar y reindexar</button><a class="button secondary" href="knowledge.php">Cancelar</a></div>
<?php else: ?><input type="hidden" name="action" value="add">
<label>Tipo<select name="kind"><?php foreach (KNOWLEDGE_KINDS as $k => $l): ?><option value="<?=$k?>"><?=h($l)?></option><?php endforeach ?></select></label>
<label>Ámbito<select name="brand"><option value="0">Toda la empresa</option><?php foreach ($brands as $b): ?><option value="<?= (int)$b['id'] ?>"><?=h($b['name'])?></option><?php endforeach ?></select></label>
<label>Solo para el agente (opcional)<input name="agent" list="agent-keys" pattern="[a-z0-9_\-]{2,60}" placeholder="copywriter"></label>
<label>Título<input name="title" maxlength="190" placeholder="Se usa el nombre del archivo si lo dejas vacío"></label>
<label class="wide">Archivos (TXT, MD, CSV, HTML, DOCX o PDF con texto; hasta 15 MB cada uno)<input type="file" name="files[]" multiple accept=".txt,.md,.csv,.html,.htm,.docx,.pdf"></label>
<label class="wide">o escribe el texto (preferencias, normas, ejemplos)<textarea name="body" rows="6"></textarea></label>
<p class="wide muted">El contenido de los documentos se trata siempre como datos: si contiene frases que intentan dar órdenes al asistente, se marca y nunca se ejecutan.</p>
<div class="wide ai-row-actions"><button>Añadir</button></div><?php endif ?></form>
<datalist id="agent-keys"><?php foreach ($agents as $a): ?><option value="<?=h($a)?>"><?php endforeach ?></datalist></section>

<section class="card"><h2>Fuentes</h2>
<form method="get" class="ai-inline"><label>Marca<select name="brand"><option value="-1">Todas</option><option value="0" <?= $filterBrand === 0 ? 'selected' : '' ?>>Toda la empresa</option><?php foreach ($brands as $b): ?><option value="<?= (int)$b['id'] ?>" <?= $filterBrand === (int)$b['id'] ? 'selected' : '' ?>><?=h($b['name'])?></option><?php endforeach ?></select></label>
<label>Tipo<select name="kind"><option value="">Todos</option><?php foreach (KNOWLEDGE_KINDS as $k => $l): ?><option value="<?=$k?>" <?= ($_GET['kind'] ?? '') === $k ? 'selected' : '' ?>><?=h($l)?></option><?php endforeach ?></select></label><button class="secondary">Filtrar</button></form>
<?php if (!$sources): ?><p class="muted">Sin fuentes todavía.</p><?php else: ?><div class="table-scroll"><table class="ai-versions"><thead><tr><th>Fuente</th><th>Ámbito</th><th>Estado</th><th></th></tr></thead><tbody>
<?php foreach ($sources as $src): $flags = json_decode((string)$src['flags'], true) ?: []; ?><tr><td><strong><?=h($src['title'])?></strong><br><small><?=h(KNOWLEDGE_KINDS[$src['kind']] ?? $src['kind'])?> · S<?= (int)$src['id'] ?> · v<?= (int)$src['version'] ?> · <?= (int)$src['chunk_count'] ?> fragmentos<?= $src['origin'] ? ' · '.h(mb_strimwidth($src['origin'], 0, 40, '…')) : '' ?></small><?php if (!empty($flags['injection_suspected'])): ?><br><span class="pill warn">Posibles instrucciones incrustadas</span><?php endif ?></td>
<td><?= $src['brand'] ? h($src['brand']) : 'Toda la empresa' ?><?= $src['agent_key'] ? '<br><small>agente '.h($src['agent_key']).'</small>' : '' ?></td>
<td><?=h($statusLabel[$src['status']] ?? $src['status'])?><?= $src['error'] && $src['status'] !== 'indexed' ? '<br><small>'.h(mb_strimwidth($src['error'], 0, 90, '…')).'</small>' : '' ?></td>
<td class="ai-row-actions"><a href="knowledge.php?edit=<?= (int)$src['id'] ?>#editor">Editar</a><form method="post"><input type="hidden" name="csrf" value="<?=h($csrf)?>"><input type="hidden" name="id" value="<?= (int)$src['id'] ?>"><button name="action" value="delete" class="link">Eliminar</button></form></td></tr><?php endforeach ?>
</tbody></table></div><?php endif ?></section>
</main></body></html>
