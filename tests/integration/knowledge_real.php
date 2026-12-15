<?php
declare(strict_types=1);
/**
 * Real Qwen3-Embedding through the private Ollama, on the disposable *_test database only.
 * Variants: qwen3-embedding:0.6b@1024 (native), qwen3-embedding:4b@2560 (native) and @1024 (MRL).
 * Checks the returned size and normalisation, indexing and cross-lingual retrieval (ca/es/en).
 *   bash bin/ollama-tunnel.sh usuario@contabo         (local 127.0.0.1:11434, nothing exposed)
 *   STUDIO_TEST_OLLAMA_URL=http://127.0.0.1:11434 php tests/integration/knowledge_real.php
 *   STUDIO_TEST_EMBEDDING_VARIANTS="qwen3-embedding:0.6b@1024" to run a subset.
 */
require __DIR__.'/bootstrap.php';
require_once TEST_ROOT.'/src/KnowledgeBase.php';
$url = rtrim((string)getenv('STUDIO_TEST_OLLAMA_URL'), '/');
if (!preg_match('~^http://(127\.0\.0\.1|localhost):\d{2,5}$~D', $url)) { echo "BLOCKED: Ollama no disponible: configura STUDIO_TEST_OLLAMA_URL (túnel local al servidor propio)\n"; exit(77); }
$variants = preg_split('/[\s,]+/', trim((string)(getenv('STUDIO_TEST_EMBEDDING_VARIANTS') ?: 'qwen3-embedding:0.6b@1024 qwen3-embedding:4b@2560 qwen3-embedding:4b@1024')));
$docs = ['Horario' => 'Abrimos de martes a domingo, de ocho de la mañana a ocho de la tarde. Los lunes cerramos por descanso del personal.',
    'Precios' => 'El menú de mediodía cuesta catorce euros e incluye primer plato, segundo, postre y bebida.',
    'Tono' => 'In every post we speak informally, close to the customer, and we never use technical jargon.',
    'Origen del cafè' => 'El nostre cafè ve de petites cooperatives d\'Etiòpia i el torrem cada setmana a Gràcia.'];
$cases = ['A quina hora obriu els dilluns?' => 'Horario', 'How much is the lunch menu?' => 'Precios', '¿Cómo debemos escribir en redes?' => 'Tono', 'Where does your coffee come from?' => 'Origen del cafè'];
$report = [];
foreach ($variants as $variant) {
    [$model, $dims] = explode('@', $variant) + [1 => ''];
    $emb = Embedder::fromConfig(['ollama_url' => $url, 'ollama_owned_hardware_confirmed' => true, 'embedding_model' => $model, 'embedding_dimensions' => (int)$dims]);
    $t0 = hrtime(true);
    $v = $emb->embed(['Abrimos de martes a domingo.']);
    $first = (hrtime(true) - $t0) / 1e9;
    check(count($v[0]) === (int)$dims && abs(embedding_dot($v[0], $v[0]) - 1) < 1e-3, "$variant: $dims normalised dimensions");
    $db = test_db_fresh();
    $A = test_tenant($db, 'Real');
    $db->prepare('INSERT INTO brands(tenant_id,name,context) VALUES(?,?,?)')->execute([$A, 'Cafè', '']); $b = (int)$db->lastInsertId();
    foreach ($docs as $t => $d) knowledge_add($db, $A, $b, null, 'manual', $t, $d);
    $t0 = hrtime(true);
    knowledge_index_tick($db, [], 10, $emb);
    $indexS = (hrtime(true) - $t0) / 1e9;
    check(!(int)$db->query("SELECT COUNT(*) FROM knowledge_chunks WHERE dims<>$dims OR embedding IS NULL OR embedding_bits IS NULL")->fetchColumn(), "$variant: every chunk stored with its size and bits");
    $ok = 0; $t0 = hrtime(true);
    foreach ($cases as $q => $expected) {
        $r = knowledge_search($db, $A, $q, ['brand' => $b, 'limit' => 3], $emb);
        $got = $r['hits'][0]['title'] ?? '—';
        check($r['mode'] === 'hybrid' && $got === $expected, "$variant «{$q}» → $expected (obtenido: $got)");
        $ok += $got === $expected ? 1 : 0;
    }
    $report[$variant] = sprintf('primer embedding %.1f s (incluye carga), indexado %.1f s, %d/%d aciertos, %.0f ms por consulta', $first, $indexS, $ok, count($cases), (hrtime(true) - $t0) / 1e6 / count($cases));
}
foreach ($report as $k => $line) echo "$k: $line\n";
echo 'Knowledge real embeddings OK ('.test_checks()." checks; Qwen3-Embedding real vía Ollama)\n";
