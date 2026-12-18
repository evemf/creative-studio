<?php
declare(strict_types=1);
/**
 * A directed shot's result on real MySQL/MariaDB with real FFmpeg (no GPU, no network): the worker's MP4 is
 * measured, a missing camera move is added in post only when allowed and labelled, and the commercial verdict
 * (candidate / rejected) is stored on the job and the resource. A near-static clip like job #7 is never quality video.
 */
require __DIR__.'/bootstrap.php';
require_once TEST_ROOT.'/src/NeuralJobs.php';
require_once TEST_ROOT.'/tests/fixtures/motion_clips.php';
$db = test_db_fresh(); $config = studio_config(); $ffmpeg = (string)($config['ffmpeg_binary'] ?? '/usr/bin/ffmpeg');
$t = test_tenant($db, 'Directed'); $db->prepare("INSERT INTO users(tenant_id,email,password) VALUES(?,?,?)")->execute([$t, 'd@test', 'x']); $u = (int)$db->lastInsertId();
$db->prepare('INSERT INTO brands(tenant_id,name,context) VALUES(?,?,?)')->execute([$t, 'Marca', '']); $brand = (int)$db->lastInsertId();
$dir = sys_get_temp_dir().'/studio-directed-'.bin2hex(random_bytes(4)); mkdir($dir);
register_shutdown_function(static function () use ($dir) { foreach (glob("$dir/*") ?: [] as $f) @unlink($f); @rmdir($dir); });
$job = function (array $direction) use ($db, $t, $brand, $u): array {
 $db->prepare("INSERT INTO neural_jobs(tenant_id,brand_id,user_id,idem_key,kind,workflow,preset,prompt,seed,direction,status) VALUES(?,?,?,?,'video','wan22_ti2v','standard','A florist arranging tulips',1,?,'running')")
  ->execute([$t, $brand, $u, bin2hex(random_bytes(20)), json_encode(neural_direction($direction, 'standard'))]);
 return $db->query('SELECT * FROM neural_jobs WHERE id='.(int)$db->lastInsertId())->fetch(PDO::FETCH_ASSOC);
};
$store = function (array $j, string $file) use ($db, $config): array {
 $rid = neural_store_result($db, $config, $j, ['files' => [['filename' => 'wan22_00001_.mp4', 'mime' => 'video/mp4', 'b64' => base64_encode((string)file_get_contents($file))]]]);
 $db->prepare("UPDATE neural_jobs SET status='done',result_resource_id=? WHERE id=?")->execute([$rid, $j['id']]); // as the worker does after storing
 $r = $db->query("SELECT * FROM brand_resources WHERE id=$rid")->fetch(PDO::FETCH_ASSOC);
 return [json_decode((string)$r['provenance'], true), $db->query('SELECT id,quality_status,quality_note FROM neural_jobs WHERE id='.(int)$j['id'])->fetch(PDO::FETCH_ASSOC), $r];
};
$clip = fn(string $f, callable $cam, int $blobs) => motion_fixture_clip($ffmpeg, "$dir/$f", 352, 640, 24, 121, $cam, $blobs, 0, null, 7, [704, 1280]);

// 1. Like #7: a photograph with an almost invisible push-in (2 %), nothing in the scene moves.
$clip('weak.mp4', fn($x) => [1 + 0.02 * $x, 0, 0], 0);
[$prov, $j] = $store($job(['camera' => 'push_in', 'motion' => 'natural']), "$dir/weak.mp4");
check($j['quality_status'] === 'rejected' && str_contains($j['quality_note'], 'no se mueven por sí mismos'), 'near-static clip rejected commercially, reason named: '.$j['quality_note']);
check($prov['validation'] === ['technical' => 'passed', 'commercial' => 'rejected', 'human_review_required' => true], 'technical pass kept apart from the commercial verdict');
$vc = array_values(array_filter($prov['post_processing'], fn($p) => $p['step'] === 'virtual_camera'))[0] ?? null;
check($vc && $vc['kept'] === true && $prov['camera_motion_source'] === 'virtual_post' && str_contains($vc['note'], 'postproducción'), 'missing push-in added in post and labelled as such');
check($prov['neural_quality']['motion']['camera']['zoom_total'] >= 0.06, 'the delivered file has a measurable push-in');
$v = neural_job_view($db, $t, (int)$j['id']);
check($v['quality'] === 'rejected' && str_contains((string)$v['quality_note'], 'Calidad comercial no alcanzada'), 'job view exposes the commercial verdict');

// 2. Camera assist disabled: the shortfall is reported, never hidden.
[$prov, $j] = $store($job(['camera' => 'push_in', 'motion' => 'still', 'camera_assist' => false]), "$dir/weak.mp4");
check($j['quality_status'] === 'rejected' && $prov['camera_motion_source'] === 'neural' && str_contains($j['quality_note'], 'acercamiento'), 'no assist: missing camera move reported');

// 3. Clear push-in with independent scene motion: commercial candidate, pending human review, not approved.
$clip('good.mp4', fn($x) => [1 + 0.14 * $x, 0, 0], 14);
[$prov, $j, $res] = $store($job(['camera' => 'push_in', 'motion' => 'natural']), "$dir/good.mp4");
check($j['quality_status'] === 'candidate' && $prov['camera_motion_source'] === 'neural' && $prov['neural_quality']['commercial']['approved'] === false, 'real motion: candidate, still pending visual review');
check(!array_filter($prov['post_processing'], fn($p) => $p['step'] === 'virtual_camera'), 'no post camera added when the model already moved');
check((int)$res['bytes'] === filesize(asset_root().'/'.$res['filename']), 'stored size matches the delivered file');
check(neural_motion_probe((string)($config['ffprobe_binary'] ?? '/usr/bin/ffprobe'), "$dir/good.mp4") === ['width' => 704, 'height' => 1280, 'fps' => 24.0, 'frames' => 121], 'probe reads size, fps and frame count');
// The free re-measurement CLI on a stored resource: no spend, no database change.
$before = $db->query('SELECT COUNT(*) FROM neural_jobs')->fetchColumn().'/'.$db->query('SELECT COUNT(*) FROM brand_resources')->fetchColumn();
$cmd = [PHP_BINARY, TEST_ROOT.'/bin/neural-video-qa.php', (string)$res['id'], '--camera=push_in', '--motion=natural'];
$p = proc_open($cmd, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes); $txt = stream_get_contents($pipes[1]); $err = stream_get_contents($pipes[2]); $rc = proc_close($p);
check($rc === 0 && str_contains($txt, 'Calidad comercial: candidata') && str_contains($txt, '704×1280'), 'QA CLI re-measures a stored clip: '.$txt.$err);
check($before === $db->query('SELECT COUNT(*) FROM neural_jobs')->fetchColumn().'/'.$db->query('SELECT COUNT(*) FROM brand_resources')->fetchColumn(), 'QA CLI changes nothing');
// Benchmark: the plan prices the matrix without queuing; a wrong confirmation queues nothing.
$run = function (array $a): array { $p = proc_open(array_merge([PHP_BINARY, TEST_ROOT.'/bin/video-benchmark.php'], $a), [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pp); $o = stream_get_contents($pp[1]).stream_get_contents($pp[2]); return [proc_close($p), $o]; };
$jobs = (int)$db->query('SELECT COUNT(*) FROM neural_jobs')->fetchColumn();
[$rc, $txt] = $run(['--plan', '--profiles=standard']);
check($rc === 0 && substr_count($txt, 'standard ') === 4 && str_contains($txt, 'Nada se ha encolado'), 'benchmark plan: 4 scenarios priced, nothing queued');
[$rc, $txt] = $run(['--enqueue', '--profiles=standard', "--tenant=$t", "--brand=$brand", "--actor=$u", '--confirm-max-usd=0.001']);
check($rc === 1 && str_contains($txt, 'No se encola nada') && (int)$db->query('SELECT COUNT(*) FROM neural_jobs')->fetchColumn() === $jobs, 'benchmark refuses a maximum that does not match the plan');
[$rc, $txt] = $run(['--report']);
check($rc === 0 && str_contains($txt, 'rejected') && str_contains($txt, 'candidate'), 'benchmark report compares measured results');
echo "Neural directed quality OK (".test_checks()." checks)\n";
