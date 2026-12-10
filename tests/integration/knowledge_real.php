<?php
declare(strict_types=1);
/**
 * Real Qwen3-Embedding through Ollama: dimensions, normalisation, and semantic retrieval
 * across ca/es/en on a real MySQL. Needs a private Ollama reachable from this machine, e.g.
 *   ssh -N -L 11434:127.0.0.1:11434 <contabo>   (Ollama must stay unexposed to the Internet)
 *   STUDIO_TEST_OLLAMA_URL=http://127.0.0.1:11434 php tests/integration/knowledge_real.php
 */
require __DIR__.'/bootstrap.php';
require_once TEST_ROOT.'/src/KnowledgeBase.php';
$url = rtrim((string)getenv('STUDIO_TEST_OLLAMA_URL'), '/');
if (!preg_match('~^http://(127\.0\.0\.1|localhost):\d+$~', $url)) { echo "BLOCKED: Ollama no disponible: configura STUDIO_TEST_OLLAMA_URL (túnel local al servidor propio)\n"; exit(77); }
$model = getenv('STUDIO_TEST_EMBEDDING_MODEL') ?: 'qwen3-embedding:0.6b';
$emb = Embedder::fromConfig(['ollama_url' => $url, 'ollama_owned_hardware_confirmed' => true, 'embedding_model' => $model]);
$t0 = hrtime(true);
$v = $emb->embed(['Abrimos de martes a domingo.']);
check(count($v[0]) === 1024 && abs(embedding_dot($v[0], $v[0]) - 1) < 1e-3, "$model: 1024 normalised dimensions");
$db = test_db_fresh();
$A = test_tenant($db, 'Real');
$db->prepare('INSERT INTO brands(tenant_id,name,context) VALUES(?,?,?)')->execute([$A, 'Cafè', '']); $b = (int)$db->lastInsertId();
$docs = ['Horario' => 'Abrimos de martes a domingo, de ocho de la mañana a ocho de la tarde. Los lunes cerramos por descanso del personal.',
    'Precios' => 'El menú de mediodía cuesta catorce euros e incluye primer plato, segundo, postre y bebida.',
    'Tono' => 'In every post we speak informally, close to the customer, and we never use technical jargon.',
    'Origen del cafè' => 'El nostre cafè ve de petites cooperatives d\'Etiòpia i el torrem cada setmana a Gràcia.'];
foreach ($docs as $t => $d) knowledge_add($db, $A, $b, null, 'manual', $t, $d);
knowledge_index_tick($db, [], 10, $emb);
$cases = ['A quina hora obriu els dilluns?' => 'Horario', 'How much is the lunch menu?' => 'Precios', '¿Cómo debemos escribir en redes?' => 'Tono', 'Where does your coffee come from?' => 'Origen del cafè'];
foreach ($cases as $q => $expected) {
    $r = knowledge_search($db, $A, $q, ['brand' => $b, 'limit' => 3], $emb);
    check($r['mode'] === 'hybrid' && ($r['hits'][0]['title'] ?? '') === $expected, "«$q» → $expected (obtenido: ".($r['hits'][0]['title'] ?? '—').')');
}
printf("Embeddings reales %s: %.1f s en total\n", $model, (hrtime(true) - $t0) / 1e9);
echo 'Knowledge real embeddings OK ('.test_checks()." checks; Qwen3-Embedding real vía Ollama)\n";
