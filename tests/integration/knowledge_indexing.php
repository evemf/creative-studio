<?php
declare(strict_types=1);
/**
 * Indexing guarantees on a real MySQL/MariaDB: idempotent re-runs, in-place model switch,
 * recovery with bounded retries, per-source lock shared by request and worker, large sources
 * deferred to the worker, and linear-time chunking. Embeddings come from declared local fakes.
 */
require __DIR__.'/bootstrap.php';
require_once TEST_ROOT.'/src/KnowledgeBase.php';
$db = test_db_fresh();
$A = test_tenant($db, 'A');
$db->prepare('INSERT INTO brands(tenant_id,name,context) VALUES(?,?,?)')->execute([$A, 'Marca', '']); $b = (int)$db->lastInsertId();
$calls = 0; $fail = null;
$make = function (string $model, int $dims) use (&$calls, &$fail): Embedder {
    return new Embedder($model, $dims, function (array $p) use (&$calls, &$fail, $dims) {
        if ($fail) throw $fail;
        $calls += count($p['input']);
        return ['status' => 200, 'body' => ['embeddings' => array_map(fn($t) => array_map(fn($i) => sin($i + crc32($t) % 97), range(1, $dims)), $p['input'])]];
    });
};
$small = $make('qwen3-embedding:0.6b', 1024);
$text = "# Guía\n\n".str_repeat("Atendemos a cada cliente con calma y explicamos la carta sin prisas. ", 60);
$src = knowledge_add($db, $A, $b, null, 'manual', 'Guía', $text);
check($src['indexed_now'] && $db->query('SELECT status FROM knowledge_sources WHERE id='.$src['id'])->fetchColumn() === 'keyword', 'small source chunked inside the request (keywords)');
knowledge_index_tick($db, [], 10, $small);
$ids = $db->query('SELECT GROUP_CONCAT(id ORDER BY id) FROM knowledge_chunks WHERE source_id='.$src['id'])->fetchColumn();
$calls = 0;
check(knowledge_index_source($db, $src['id'], $small) === 'unchanged' && $calls === 0, 'same content and model: nothing recomputed');
check($db->query('SELECT GROUP_CONCAT(id ORDER BY id) FROM knowledge_chunks WHERE source_id='.$src['id'])->fetchColumn() === $ids, 'chunk rows untouched (stable ids)');
knowledge_reindex($db, $A);
knowledge_index_tick($db, [], 10, $small);
check($calls === 0 && $db->query('SELECT status FROM knowledge_sources WHERE id='.$src['id'])->fetchColumn() === 'indexed', 'reindex without changes is free');

// Model switch: vectors recomputed in place, chunks kept.
$big = $make('qwen3-embedding:4b', 2560);
knowledge_reindex($db, $A);
knowledge_index_tick($db, [], 10, $big);
$row = $db->query('SELECT COUNT(*) n, MIN(dims) d, MIN(embedding_model) m, MIN(LENGTH(embedding_bits)) bits FROM knowledge_chunks WHERE source_id='.$src['id'])->fetch();
check((int)$row['d'] === 2560 && $row['m'] === 'qwen3-embedding:4b' && (int)$row['bits'] === 320, 'switched to 4b@2560 in place (320-byte bit vectors)');
check($db->query('SELECT GROUP_CONCAT(id ORDER BY id) FROM knowledge_chunks WHERE source_id='.$src['id'])->fetchColumn() === $ids, 'model switch kept chunk rows');
check(knowledge_search($db, $A, 'atendemos a cada cliente', ['brand' => $b], $big)['mode'] === 'hybrid', 'search uses the active model');
check(knowledge_search($db, $A, 'atendemos a cada cliente', ['brand' => $b], $small)['stats']['scanned'] === 0, 'vectors of another model/size are never compared');

// Recovery: a failing embedding service retries with backoff, then marks the source failed.
$s2 = knowledge_add($db, $A, $b, null, 'document', 'Otra', 'Texto nuevo sobre reservas de grupo para cenas de empresa.');
$fail = new RuntimeException('conexión reiniciada');
for ($i = 1; $i <= KNOWLEDGE_MAX_ATTEMPTS; $i++) {
    $db->exec("UPDATE knowledge_sources SET next_attempt_at='2000-01-01 00:00:00', indexed_at=NULL WHERE id=".$s2['id']);
    knowledge_index_tick($db, [], 10, $big);
    $r = $db->query('SELECT status, attempts, next_attempt_at>UTC_TIMESTAMP() later FROM knowledge_sources WHERE id='.$s2['id'])->fetch();
    check((int)$r['attempts'] === $i && $r['status'] === ($i < KNOWLEDGE_MAX_ATTEMPTS ? 'pending' : 'failed'), "attempt $i recorded (".$r['status'].')');
}
check((int)$db->query('SELECT COUNT(*) FROM knowledge_chunks WHERE source_id='.$s2['id'].' AND embedding IS NOT NULL')->fetchColumn() === 0, 'failed indexing left no partial vectors');
check(knowledge_search($db, $A, 'reservas de grupo', ['brand' => $b])['hits'][0]['source_id'] === $s2['id'], 'failed source still searchable by keywords');
$fail = null;
knowledge_reindex($db, $A);
knowledge_index_tick($db, [], 10, $big);
check($db->query('SELECT status FROM knowledge_sources WHERE id='.$s2['id'])->fetchColumn() === 'indexed', 'recovers once the service works');

// Lock shared by request and worker: a source being indexed elsewhere is skipped, not duplicated.
$other = test_pdo();
$other->query("SELECT GET_LOCK(CONCAT(DATABASE(),':kb:',".(int)$src['id']."),0)");
knowledge_update($db, $A, $src['id'], 'Guía', $text.' Novedad.');
check($db->query('SELECT status FROM knowledge_sources WHERE id='.$src['id'])->fetchColumn() === 'pending', 'request does not wait for a source locked by the worker');
knowledge_add($db, $A, $b, null, 'preference', 'Otra pendiente', 'Preferimos fotos con luz natural.');
check(knowledge_index_tick($db, [], 10, $big) === 1 && $db->query('SELECT status FROM knowledge_sources WHERE id='.$src['id'])->fetchColumn() === 'pending', 'worker skips the locked source and processes the rest');
$other->query("SELECT RELEASE_LOCK(CONCAT(DATABASE(),':kb:',".(int)$src['id']."))");
knowledge_index_tick($db, [], 10, $big);
check($db->query('SELECT status FROM knowledge_sources WHERE id='.$src['id'])->fetchColumn() === 'indexed', 'indexed after the lock is released');
check((int)$db->query('SELECT COUNT(*) FROM (SELECT position FROM knowledge_chunks WHERE source_id='.$src['id'].' GROUP BY position HAVING COUNT(*)>1) d')->fetchColumn() === 0, 'no duplicated chunks');

// Large source: deferred to the worker; chunking is linear.
$large = str_repeat("Párrafo de ejemplo con acentos: ñandú, cigüeña, l·l. ".str_repeat('Contenido ', 80)."\n\n", 2200);
check(strlen($large) > KNOWLEDGE_SYNC_INDEX_BYTES && strlen($large) <= KNOWLEDGE_MAX_BYTES, 'large source of '.round(strlen($large) / 1e6, 2).' MB');
$t0 = microtime(true);
$s3 = knowledge_add($db, $A, $b, null, 'document', 'Grande', $large);
check(!$s3['indexed_now'] && microtime(true) - $t0 < 2.0, 'request returns at once for large sources ('.round(microtime(true) - $t0, 2).' s)');
$t0 = microtime(true);
$chunks = knowledge_chunk(knowledge_clean($large));
$secs = microtime(true) - $t0;
$clean = knowledge_clean($large);
$sample = $chunks[intdiv(count($chunks), 2)];
check($secs < 3.0 && mb_substr($clean, $sample['start'], $sample['end'] - $sample['start']) === $sample['text'], sprintf('%d chunks in %.2f s with exact character offsets', count($chunks), $secs));
knowledge_index_tick($db, [], 10, null);
check($db->query('SELECT status FROM knowledge_sources WHERE id='.$s3['id'])->fetchColumn() === 'keyword', 'worker indexes the large source');
echo 'Knowledge indexing OK ('.test_checks()." checks; embeddings simulados con transporte local declarado)\n";
