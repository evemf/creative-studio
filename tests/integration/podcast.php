<?php
declare(strict_types=1);
/**
 * Grounded podcast on a real MySQL/MariaDB: knowledge retrieval, script validation (citations,
 * alternating hosts, language), real FFmpeg assembly with measured timings, storage with
 * provenance, editing and re-render, isolation. Model and voices are declared local fakes;
 * tests/integration/speech_real.php covers the real Piper voices.
 */
require __DIR__.'/bootstrap.php';
require_once TEST_ROOT.'/src/Podcast.php';
$db = test_db_fresh();
$A = test_tenant($db, 'Sakura'); $B = test_tenant($db, 'Otra');
$db->prepare('INSERT INTO brands(tenant_id,name,context) VALUES(?,?,?)')->execute([$A, 'Sakura Ramen', '']); $b = (int)$db->lastInsertId();
$db->exec("UPDATE ai_models SET enabled=1 WHERE provider='ollama' AND model='qwen3.5:9b'");
$config = ['ollama_url' => 'http://127.0.0.1:11434', 'ollama_owned_hardware_confirmed' => true];
knowledge_add($db, $A, $b, null, 'manual', 'El caldo', "El caldo\n\nNuestro caldo tonkotsu hierve durante doce horas con huesos de cerdo.");
$reply = null;
$engine = new IntelligenceEngine($db, new CostEngine($db), $config, function (array $e, array $payload) use (&$reply) {
    $ctx = json_decode($payload['messages'][1]['content'], true);
    preg_match('/\[(S\d+#\d+)\]/', $ctx['documents'], $m);
    $out = $reply ? $reply($m[1] ?? 'S0#0') : null;
    return ['status' => 200, 'body' => ['message' => ['content' => json_encode($out, JSON_UNESCAPED_UNICODE)], 'prompt_eval_count' => 10, 'eval_count' => 10]];
});
$tts = function (string $text, string $lang, string $voice) {
    $f = tempnam(sys_get_temp_dir(), 'pt'); $d = max(0.6, mb_strlen($text) / 15);
    media_ffmpeg('/usr/bin/ffmpeg', ['-f', 'lavfi', '-i', 'sine=frequency='.(str_ends_with($voice, 'pau') ? 140 : 240).":duration=$d", '-ac', '1', '-ar', '22050', '-f', 'wav', $f]);
    $w = file_get_contents($f); @unlink($f); return ['wav' => $w, 'segments' => []];
};
expect(InvalidArgumentException::class, fn() => podcast_create($db, $A, $b, 1, 'Tema', 'fr', 3), 'unsupported language refused');
expect(InvalidArgumentException::class, fn() => podcast_create($db, $A, $b, 1, 'El caldo de ramen', 'ca', 3, ['ca-ona', 'en-joe']), 'voice of another language refused');
expect(InvalidArgumentException::class, fn() => podcast_create($db, $B, $b, 1, 'El caldo de ramen', 'ca', 3), 'tenant B cannot use A brand');
// 1. The model invents a citation first: the script is refused, nothing is rendered.
$reply = fn($c) => ['title' => 'El caldo', 'turns' => [['speaker' => 'A', 'text' => 'Avui parlem del caldo [S99#9].'], ['speaker' => 'B', 'text' => 'Quantes hores bull?'], ['speaker' => 'A', 'text' => 'Dotze hores.'], ['speaker' => 'B', 'text' => 'Gràcies a tots.']]];
$p1 = podcast_create($db, $A, $b, 1, 'Com fem el caldo del ramen', 'ca', 1);
podcast_tick($db, $config, 1, $engine, $tts, null);
check(str_contains((string)$db->query("SELECT error FROM podcasts WHERE id=$p1")->fetchColumn(), 'Ningún proveedor') && $db->query("SELECT status FROM podcasts WHERE id=$p1")->fetchColumn() === 'queued', 'invented citation rejected by validation (retried later)');
$db->exec("UPDATE podcasts SET status='failed' WHERE id=$p1");
// 2. A grounded Catalan script is rendered with both voices.
$reply = fn($c) => ['title' => 'El caldo de dotze hores', 'turns' => [
    ['speaker' => 'A', 'text' => "Benvinguts a la cuina de Sakura. Avui parlem del nostre caldo."],
    ['speaker' => 'B', 'text' => 'I què el fa tan especial?'],
    ['speaker' => 'A', 'text' => "El caldo tonkotsu bull durant dotze hores amb ossos de porc [$c]."],
    ['speaker' => 'B', 'text' => "Dotze hores! Això explica el sabor. Fins aviat i gràcies per escoltar-nos."]]];
$p2 = podcast_create($db, $A, $b, 1, 'Com fem el caldo del ramen', 'ca', 1, null, true, 'pod-test-1');
check(podcast_create($db, $A, $b, 1, 'Com fem el caldo del ramen', 'ca', 1, null, true, 'pod-test-1') === $p2, 'idempotent creation');
podcast_tick($db, $config, 1, $engine, $tts, null);
$row = $db->query("SELECT * FROM podcasts WHERE id=$p2")->fetch();
check($row['status'] === 'done', 'podcast done: '.$row['status'].' '.$row['error']);
$tr = json_decode($row['transcript'], true);
check(count($tr) === 4 && $tr[0]['voice'] === 'ca-ona' && $tr[1]['voice'] === 'ca-pau' && $tr[2]['start'] > $tr[1]['end'], 'turns alternate voices with measured timings');
$file = $db->query('SELECT filename,mime,provenance FROM brand_resources WHERE id='.(int)$row['resource_id'])->fetch();
$probe = media_streams('/usr/bin/ffprobe', asset_root().'/'.$file['filename']);
check($file['mime'] === 'audio/mpeg' && $probe['audio']['codec'] === 'mp3' && abs($probe['duration'] - (float)$row['duration_seconds']) < 0.1 && $probe['duration'] > 5, 'real MP3 of '.round($probe['duration'], 1).' s stored in the library');
check(json_decode($row['sources'], true)[0]['title'] === 'El caldo', 'sources kept for the transcript');
// 3. Editing the script re-renders it; another tenant cannot edit.
$edited = json_decode($row['script'], true); $edited['turns'][3]['text'] = 'Gràcies per escoltar-nos, us esperem a Sakura.';
expect(InvalidArgumentException::class, fn() => podcast_edit_script($db, $B, $p2, $edited), 'tenant B cannot edit');
podcast_edit_script($db, $A, $p2, $edited);
podcast_tick($db, $config, 1, $engine, $tts, null);
check($db->query("SELECT status FROM podcasts WHERE id=$p2")->fetchColumn() === 'done' && str_contains((string)$db->query("SELECT transcript FROM podcasts WHERE id=$p2")->fetchColumn(), 'us esperem'), 'edited script re-rendered');
// 4. Grounded podcast without knowledge fails with a clear reason; no tts configured fails clearly.
$p3 = podcast_create($db, $A, $b, 1, 'Història de la bicicleta a Holanda', 'ca', 1);
podcast_tick($db, $config, 1, $engine, $tts, null);
check(str_contains((string)$db->query("SELECT error FROM podcasts WHERE id=$p3")->fetchColumn(), 'No hay conocimiento'), 'no sources, no invented podcast');
expect(RuntimeException::class, fn() => podcast_render_audio([], ['turns' => [['speaker' => 'A', 'text' => 'x']]], 'ca', ['ca-ona', 'ca-pau']), 'missing speech service reported');
echo 'Podcast integration OK ('.test_checks()." checks; modelo y voces simulados con transporte local declarado; FFmpeg real)\n";
