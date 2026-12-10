<?php
declare(strict_types=1);
/**
 * Semantic search cost on synthetic vectors, ONLY against the disposable *_test database:
 *   STUDIO_TEST_DSN=...dbname=studio_test... php bin/knowledge-bench.php 20000
 * Compares loading every float vector (previous method) with the two-stage search
 * (1-bit Hamming pre-filter + exact rescoring) and reports time, peak memory and recall@10.
 */
if (PHP_SAPI !== 'cli') exit(1);
require __DIR__.'/../tests/integration/bootstrap.php';   // refuses any database whose name does not end in _test
require_once __DIR__.'/../src/KnowledgeBase.php';
$n = max(1000, min(100000, (int)($argv[1] ?? 20000)));
$dims = 1024;
$db = test_db_fresh();
$t = test_tenant($db, 'Bench');
$db->prepare('INSERT INTO brands(tenant_id,name,context) VALUES(?,?,?)')->execute([$t, 'B', '']); $b = (int)$db->lastInsertId();
$db->prepare("INSERT INTO knowledge_sources(tenant_id,brand_id,kind,title,body,content_sha256,scope_key,status) VALUES(?,?,'document','bench','x',?,?,'indexed')")->execute([$t, $b, hash('sha256', 'x'), 'b'.$b]);
$src = (int)$db->lastInsertId();
mt_srand(42);
// Clustered vectors (like real topics): 200 centroids plus noise.
$centroids = [];
for ($c = 0; $c < 200; $c++) { $v = []; for ($i = 0; $i < $dims; $i++) $v[] = mt_rand(-1000, 1000) / 1000; $centroids[] = embedding_normalize($v); }
$vec = function () use ($centroids, $dims): array { $c = $centroids[mt_rand(0, 199)]; for ($i = 0; $i < $dims; $i++) $c[$i] += mt_rand(-400, 400) / 1000 * 0.08; return embedding_normalize($c); };
$t0 = microtime(true);
for ($start = 0; $start < $n; $start += 200) {
    $rows = min(200, $n - $start); $args = [];
    for ($j = 0; $j < $rows; $j++) { $v = $vec(); array_push($args, $src, $t, $b, $start + $j, 'chunk '.($start + $j), 0, 1, hash('sha256', (string)($start + $j)), embedding_pack($v), knowledge_vector_bits($v), 'qwen3-embedding:0.6b', $dims); }
    $db->prepare('INSERT INTO knowledge_chunks(source_id,tenant_id,brand_id,position,text,char_start,char_end,chunk_sha256,embedding,embedding_bits,embedding_model,dims) VALUES '.implode(',', array_fill(0, $rows, '(?,?,?,?,?,?,?,?,?,?,?,?)')))->execute($args);
}
printf("Seeded %d chunks of %d dims in %.1f s\n", $n, $dims, microtime(true) - $t0);
$embedder = new Embedder('qwen3-embedding:0.6b', $dims, function (array $p) use ($vec) { return ['status' => 200, 'body' => ['embeddings' => array_map(fn() => $vec(), $p['input'])]]; });
$where = 'c.tenant_id=? AND (c.brand_id IS NULL OR c.brand_id=?) AND (c.agent_key IS NULL)';
$recall = []; $full = ['ms' => [], 'mem' => []]; $two = ['ms' => [], 'mem' => []];
for ($q = 0; $q < 5; $q++) {
    $qv = $vec();
    // Previous method: every float vector in memory at once.
    gc_collect_cycles(); $m0 = memory_get_usage(); memory_reset_peak_usage(); $t1 = hrtime(true);
    $s = $db->prepare("SELECT c.id, c.embedding FROM knowledge_chunks c JOIN knowledge_sources s ON s.id=c.source_id WHERE $where LIMIT 100000");
    $s->execute([$t, $b]);
    $all = $s->fetchAll(); $exact = [];
    foreach ($all as $r) $exact[(int)$r['id']] = embedding_dot($qv, embedding_unpack($r['embedding']));
    unset($all); arsort($exact);
    $full['ms'][] = (hrtime(true) - $t1) / 1e6; $full['mem'][] = (memory_get_peak_usage() - $m0) / 1048576;
    // Two-stage.
    gc_collect_cycles(); $m0 = memory_get_usage(); memory_reset_peak_usage(); $t1 = hrtime(true);
    $stats = ['scanned' => 0, 'rescored' => 0];
    $cand = knowledge_semantic_candidates($db, $where, [$t, $b], $embedder, $qv, 200, $stats);
    $two['ms'][] = (hrtime(true) - $t1) / 1e6; $two['mem'][] = (memory_get_peak_usage() - $m0) / 1048576;
    $top = array_slice(array_keys($exact), 0, 10);
    $recall[] = count(array_intersect($top, array_slice(array_keys($cand), 0, 10))) / 10;
    unset($exact);
}
$avg = fn(array $x) => array_sum($x) / count($x);
printf("Carga completa : %7.0f ms  pico %6.1f MB\n", $avg($full['ms']), $avg($full['mem']));
printf("Dos fases      : %7.0f ms  pico %6.1f MB  (escaneados %d, reevaluados %d)\n", $avg($two['ms']), $avg($two['mem']), $stats['scanned'], $stats['rescored']);
printf("recall@10 de dos fases frente a la búsqueda exacta: %.2f\n", $avg($recall));
