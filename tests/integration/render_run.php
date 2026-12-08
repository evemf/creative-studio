<?php
declare(strict_types=1);
// Media stage of the orchestrator with real FFmpeg: assigned clips → verified MP4 in the library.
require __DIR__.'/bootstrap.php';
require_once TEST_ROOT.'/src/OrchestratorRuntime.php';

$ffmpeg = '/usr/bin/ffmpeg';
foreach (['/usr/local/bin/ffmpeg', '/usr/bin/ffmpeg'] as $f) if (is_executable($f) && is_executable(dirname($f).'/ffprobe')) { $ffmpeg = $f; break; }
if (!is_executable($ffmpeg) || !is_executable(dirname($ffmpeg).'/ffprobe')) { fwrite(STDERR, "FAIL: FFmpeg/ffprobe no disponibles: la prueba no puede certificarse\n"); exit(1); }

$db = test_db_fresh();
$tA = test_tenant($db, 'Render A');
$tB = test_tenant($db, 'Render B');
foreach ([$tA, $tB] as $t) $db->prepare("INSERT INTO brands(tenant_id,name,context) VALUES(?,?,'')")->execute([$t, 'Marca '.$t]);
$bA = (int)$db->query("SELECT id FROM brands WHERE tenant_id=$tA")->fetchColumn();
$bB = (int)$db->query("SELECT id FROM brands WHERE tenant_id=$tB")->fetchColumn();
$root = asset_root();
@mkdir($root, 0700, true);

// Real source clips in the library (different sizes: the render must normalise them).
$clip = function (int $tenant, int $brand, string $color, string $size, int $seconds) use ($db, $ffmpeg, $root): int {
    $name = bin2hex(random_bytes(24));
    media_ffmpeg($ffmpeg, ['-f', 'lavfi', '-i', "color=c=$color:s=$size:d=$seconds", '-c:v', 'libx264', '-pix_fmt', 'yuv420p', '-f', 'mp4', $root.'/'.$name]);
    $db->prepare("INSERT INTO brand_resources(tenant_id,brand_id,filename,original_name,mime,bytes) VALUES(?,?,?,?,'video/mp4',?)")->execute([$tenant, $brand, $name, $color.'.mp4', filesize($root.'/'.$name)]);
    return (int)$db->lastInsertId();
};
$red = $clip($tA, $bA, 'red', '320x240', 2);
$blue = $clip($tA, $bA, 'blue', '240x320', 1);
$foreign = $clip($tB, $bB, 'green', '240x320', 2);
$png = $root.'/'.bin2hex(random_bytes(24));
imagepng(imagecreatetruecolor(8, 8), $png);
$db->prepare("INSERT INTO brand_resources(tenant_id,brand_id,filename,original_name,mime,bytes) VALUES(?,?,?,?,'image/png',?)")->execute([$tA, $bA, basename($png), 'logo.png', filesize($png)]);
$image = (int)$db->lastInsertId();

// Campaign run with the creative stages already delivered; media and quality pending.
$prev = [
    'strategy' => ['objectives' => ['x'], 'audience' => 'x', 'pillars' => ['x'], 'calendar' => ['x']],
    'research' => ['status' => 'unverified'],
    'script' => ['hook' => 'Hola', 'cta' => 'Compra', 'scenes' => [
        ['duration_seconds' => 2, 'narration' => 'Escena uno', 'visual' => 'Plano rojo'],
        ['duration_seconds' => 1.5, 'narration' => 'Escena dos', 'visual' => 'Plano azul'],
    ]],
    'copy' => ['caption' => 'Texto', 'headline' => 'Titular', 'cta' => 'Compra', 'hashtags' => ['#a']],
    'creative' => ['palette' => ['#fff'], 'typography' => 'Sans', 'composition' => 'Centrada'],
];
$spec = orch_campaign_spec();
foreach ($spec as &$t) if (isset($prev[$t['key']])) $t['output'] = $prev[$t['key']];
unset($t);
$config = ['ffmpeg_binary' => $ffmpeg, 'ffprobe_binary' => dirname($ffmpeg).'/ffprobe', 'allow_autonomous_render' => true];
$o = orchestrator($db, $config);
$run = $o->createRun($tA, $bA, $spec, ['brief' => 'Prueba de montaje']);
$mediaTask = (int)$db->query("SELECT id FROM orch_tasks WHERE run_id=$run AND capability='media'")->fetchColumn();
$media = fn() => json_decode((string)$db->query("SELECT output FROM orch_tasks WHERE id=$mediaTask")->fetchColumn(), true);

// Assignment rules: same tenant and brand, video or still image.
expect(InvalidArgumentException::class, fn() => production_assign_scene($db, $tA, $run, 0, $foreign, 1), 'clip of another client refused');
expect(InvalidArgumentException::class, fn() => production_assign_scene($db, $tB, $run, 0, $image, 1), 'foreign tenant cannot assign a still');
expect(InvalidArgumentException::class, fn() => production_assign_scene($db, $tB, $run, 0, $foreign, 1), 'other client cannot touch this run');

// No clips: honest status, no placeholder, no file.
$before = (int)$db->query("SELECT COUNT(*) FROM brand_resources WHERE tenant_id=$tA")->fetchColumn();
for ($i = 0; $i < 4 && $o->tick() !== null; $i++);
$m = $media();
check(($m['status'] ?? '') === 'awaiting_assets' && $m['missing_scenes'] === [1, 2], 'missing clips reported per scene: '.json_encode($m));
check((int)$db->query("SELECT COUNT(*) FROM brand_resources WHERE tenant_id=$tA")->fetchColumn() === $before, 'no file created without clips');
$quality = json_decode((string)$db->query("SELECT output FROM orch_tasks WHERE run_id=$run AND capability='quality'")->fetchColumn(), true);
check(in_array('Archivo final no validado', $quality['errors'] ?? [], true), 'quality blocks without verified file');

// Assign clips and ask the producer to assemble again (partial regeneration).
production_assign_scene($db, $tA, $run, 0, $image, 1);
production_assign_scene($db, $tA, $run, 0, $red, 1);
production_assign_scene($db, $tA, $run, 1, $blue, 1);
$o->regenerate($tA, $mediaTask, 'Clips asignados', 1);
for ($i = 0; $i < 4 && $o->tick() !== null; $i++);
$m = $media();
check(($m['status'] ?? '') === 'exported' && $m['verified']['codec'] === 'h264' && $m['verified']['width'] === 720 && $m['verified']['height'] === 1280, 'exported only with verified file: '.json_encode($m['verified'] ?? $m));
check(abs($m['verified']['duration'] - 3.5) <= 0.5, 'duration matches scenes (3.5 s)');
$res = $db->query('SELECT * FROM brand_resources WHERE id='.(int)$m['resource_id'])->fetch();
check($res && (int)$res['tenant_id'] === $tA && (int)$res['brand_id'] === $bA && hash_file('sha256', $root.'/'.$res['filename']) === $m['sha256'], 'render stored in the brand library with checksum');
check(!glob($root.'/*.part.mp4'), 'no temporary files left');
$quality = json_decode((string)$db->query("SELECT output FROM orch_tasks WHERE run_id=$run AND capability='quality'")->fetchColumn(), true);
check(!in_array('Archivo final no validado', $quality['errors'] ?? [], true), 'quality accepts the verified file');

// A deleted clip is never replaced: the stage reports it.
unlink($root.'/'.$db->query("SELECT filename FROM brand_resources WHERE id=$blue")->fetchColumn());
$o->regenerate($tA, $mediaTask, 'Otra vez', 1);
for ($i = 0; $i < 4 && $o->tick() !== null; $i++);
check(($media()['status'] ?? '') === 'awaiting_assets' && $media()['missing_scenes'] === [2], 'missing file detected, no substitute');

// Disabled autonomous render: manual export path, not 'exported'.
$o2 = orchestrator($db, ['allow_autonomous_render' => false] + $config);
$run2 = $o2->createRun($tA, $bA, $spec, ['brief' => 'Sin render']);
for ($i = 0; $i < 4 && $o2->tick() !== null; $i++);
$m2 = json_decode((string)$db->query("SELECT output FROM orch_tasks WHERE run_id=$run2 AND capability='media'")->fetchColumn(), true);
check(($m2['status'] ?? '') === 'awaiting_export', 'render disabled: manual export required');
echo 'Render run integration OK ('.test_checks()." checks)\n";
