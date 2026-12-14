<?php
declare(strict_types=1);
/**
 * Authorised identity generation on a real MySQL/MariaDB database: consent, references, an
 * identity job through Cloudflare (declared local transport) and the identity check on the
 * platform's own worker. By default the worker is a declared local transport too. With
 *   STUDIO_TEST_IMAGE_URL=http://127.0.0.1:PORT  STUDIO_TEST_IMAGE_TOKEN=...  STUDIO_TEST_FACE_DIR=/dir
 * (dir with same_a.jpg, same_b.jpg, other.jpg of real people you may process) section 5 runs
 * real YuNet + SFace inference through the platform code.
 */
require __DIR__.'/bootstrap.php';
require_once TEST_ROOT.'/src/DesignProposals.php';
require_once TEST_ROOT.'/src/AvatarIdentity.php';

$db = test_db_fresh();
$A = test_tenant($db, 'Retrat'); $B = test_tenant($db, 'Altre');
$db->prepare('INSERT INTO users(tenant_id,email,password) VALUES(?,?,?)')->execute([$A, 'a@test', 'x']); $ua = (int)$db->lastInsertId();
$db->prepare('INSERT INTO users(tenant_id,email,password) VALUES(?,?,?)')->execute([$A, 'a2@test', 'x']); $ua2 = (int)$db->lastInsertId();
$db->prepare('INSERT INTO brands(tenant_id,name,context) VALUES(?,?,?)')->execute([$A, 'Retrat Studio', 'Fotografia']); $brand = (int)$db->lastInsertId();
$faces = getenv('STUDIO_TEST_FACE_DIR') ?: '';
$jpeg = function (int $seed) use ($faces): string {   // reference portraits (synthetic unless a face dir is given)
    $p = tempnam(sys_get_temp_dir(), 'ref');
    if ($faces !== '' && is_file("$faces/same_a.jpg")) { copy("$faces/same_a.jpg", $p); return $p; }
    $im = imagecreatetruecolor(600, 800); imagefill($im, 0, 0, imagecolorallocate($im, 40 + $seed * 30, 80, 120)); imagejpeg($im, $p); return $p;
};

// ---- 1. Consent and references.
expect(InvalidArgumentException::class, fn() => avatar_create($db, $A, $brand, $ua, 'Eva', 'Eva M.', false), 'no consent, no identity');
$av = avatar_create($db, $A, $brand, $ua, 'Eva', 'Eva M.', true);
foreach (['front', 'left', 'right', 'three_quarter'] as $i => $pose) avatar_save_reference($db, $A, $brand, $av, $ua, $pose, $jpeg($i));
require_once TEST_ROOT.'/src/AvatarVideo.php';
$db->prepare("UPDATE users SET role='editor' WHERE id=?")->execute([$ua]);
$videoRef=avatar_video_reference($db,$A,$brand,$av,$ua);
check(is_file($videoRef['path']),'avatar video uses private reference');
expect(InvalidArgumentException::class,fn()=>avatar_video_reference($db,$A,$brand,$av,$ua2),'other account cannot animate avatar');
expect(InvalidArgumentException::class,fn()=>avatar_video_reference($db,$B,$brand,$av,$ua),'other tenant cannot animate avatar');
expect(InvalidArgumentException::class,fn()=>avatar_video_reference($db,$A,$brand,$av,$ua,str_repeat('0',64)),'changed reference rejected');
$refs = avatar_job_references($db, $A, $brand, $av);
check($refs['poses'] === ['front', 'left', 'right', 'three_quarter'] && count($refs['paths']) === 4, 'references with their poses');
expect(InvalidArgumentException::class, fn() => avatar_owned($db, $A, $brand, $av, $ua2), 'another user of the same tenant cannot use the identity');

// ---- 2. Engines: Cloudflare generates, the own worker verifies. Both through declared local transports.
$config = array_replace(studio_config(), ['image_engine_secrets' => ['cloudflare' => str_repeat('k', 40), 'worker' => str_repeat('w', 40)]]);
image_engine_save($db, 'cloudflare', ['account_id' => str_repeat('a', 32), 'daily_cap' => 2000, 'attestation' => 'provider_hard_limit', 'evidence' => 'Panel: plan Workers Free, sin método de pago', 'enabled' => 1], $ua);
$calls = []; $faceReply = [200, ['threshold' => 0.363, 'candidate_faces' => 1, 'references_used' => 2, 'best' => ['cosine_mean' => 0.71]]];
$http = function (string $method, string $url, array $headers, mixed $body) use (&$calls, &$faceReply): array {
    $calls[] = ['url' => $url, 'headers' => $headers, 'body' => $body];
    if (str_ends_with($url, '/v1/face-identity')) return [$faceReply[0], json_encode($faceReply[1])];
    $im = imagecreatetruecolor(512, 512); imagefill($im, 0, 0, imagecolorallocate($im, 200, 160, 140)); ob_start(); imagejpeg($im); $b = ob_get_clean();
    return [200, json_encode(['success' => true, 'result' => ['image' => base64_encode($b)]])];
};
$job = fn(string $prompt) => image_job_enqueue($db, $config, $A, $brand, $ua, ['operation' => 'reference', 'prompt' => $prompt, 'width' => 512, 'height' => 512], $av);
$prov = fn(int $j) => json_decode((string)$db->query('SELECT r.provenance FROM image_jobs j JOIN brand_resources r ON r.id=j.result_resource_id WHERE j.id='.$j)->fetchColumn(), true);
$faceCalls = function () use (&$calls): array { return array_values(array_filter($calls, fn($c) => str_ends_with($c['url'], '/v1/face-identity'))); };

// Worker not configured: the job completes, the check is honestly "unavailable", nothing is sent.
$j1 = $job('Retrat a la llum del matí');
image_job_run($db, $config, $j1, $http);
$v = image_job_view($db, $A, $j1);
check($v['status'] === 'completed' && str_starts_with((string)$v['error'], 'Identidad sin verificar') && $prov($j1)['identity_check']['status'] === 'unavailable' && !$faceCalls(), 'no worker: completed, marked unverified, no biometric data sent');

// Worker on third-party free hosting: references are never sent.
image_engine_save($db, 'worker', ['url' => 'http://127.0.0.1:7860', 'attestation' => 'free_hardware', 'evidence' => 'Hugging Face Space CPU basic gratuito', 'enabled' => 1], $ua);
$j2 = $job('Retrat de perfil amb fons blau');
image_job_run($db, $config, $j2, $http);
check($prov($j2)['identity_check']['status'] === 'skipped' && str_contains($prov($j2)['identity_check']['reason'], 'infraestructura propia') && !$faceCalls(), 'third-party hosting: biometric references not sent');

// Own hosting: real check request; frontal references only.
image_engine_save($db, 'worker', ['url' => 'http://127.0.0.1:7860', 'attestation' => 'fixed_hosting', 'evidence' => 'Servidor propio Contabo, tarifa fija mensual', 'enabled' => 1], $ua);
$j3 = $job('Retrat somrient en un taller');
image_job_run($db, $config, $j3, $http);
$fc = $faceCalls();
$c3 = $prov($j3)['identity_check'];
check(count($fc) === 1 && in_array('Authorization: Bearer '.str_repeat('w', 40), $fc[0]['headers'], true) && substr_count((string)$fc[0]['body'], 'form-data; name="references"') === 2 && substr_count((string)$fc[0]['body'], 'form-data; name="candidate"') === 1, 'one request: candidate + the two frontal references (front, three-quarter), with the worker token');
check($c3['status'] === 'checked' && $c3['match'] === true && $c3['cosine'] === 0.71 && image_job_view($db, $A, $j3)['error'] === '', 'matching identity: completed without remarks');

// ---- 3. Mismatch: kept for review and never placed in a design automatically.
$bid = design_brief_create($db, $config, $A, $brand, $ua, ['piece' => 'post', 'format' => 'portrait', 'headline' => 'Retrats de tardor', 'image_mode' => 'none']);
$pid = (int)$db->query("SELECT id FROM design_proposals WHERE brief_id=$bid ORDER BY position LIMIT 1")->fetchColumn();
$doc = json_decode((string)$db->query("SELECT document FROM design_proposals WHERE id=$pid")->fetchColumn(), true);
$doc['pages'][0]['layers'][] = ['type' => 'rect', 'name' => 'slot:hero', 'x' => 0, 'y' => 0, 'w' => 100, 'h' => 100];
$db->prepare('UPDATE design_proposals SET document=? WHERE id=?')->execute([json_encode($doc), $pid]);
$faceReply = [200, ['threshold' => 0.363, 'candidate_faces' => 1, 'references_used' => 2, 'best' => ['cosine_mean' => 0.18]]];
$j4 = $job('Retrat per a la portada');
$db->prepare("UPDATE image_jobs SET proposal_id=?, slot='hero' WHERE id=?")->execute([$pid, $j4]);
image_job_run($db, $config, $j4, $http);
$v4 = image_job_view($db, $A, $j4);
$doc = json_decode((string)$db->query("SELECT document FROM design_proposals WHERE id=$pid")->fetchColumn(), true);
$names = array_column($doc['pages'][0]['layers'], 'name');
check($v4['status'] === 'completed' && $v4['resource'] && str_contains((string)$v4['error'], 'no coincide') && str_contains((string)$v4['error'], '0,18'), 'mismatch kept with an explicit review note: '.$v4['error']);
check(in_array('slot:hero', $names, true) && !in_array('image:hero', $names, true), 'mismatching person is not placed in the design');
$faceReply = [200, ['threshold' => 0.363, 'candidate_faces' => 0, 'references_used' => 2, 'best' => null]];
$j5 = $job('Persona d’esquena mirant el mar');
image_job_run($db, $config, $j5, $http);
check(str_contains((string)image_job_view($db, $A, $j5)['error'], 'ninguna cara') && $prov($j5)['identity_check']['cosine'] === null, 'no face found: review, never a pass');
$faceReply = [503, ['detail' => 'Ocupado']];
$j6 = $job('Retrat amb barret');
image_job_run($db, $config, $j6, $http);
check(image_job_view($db, $A, $j6)['status'] === 'completed' && $prov($j6)['identity_check']['status'] === 'unavailable', 'busy worker: the generation is not lost, the check is reported unavailable');

// ---- 4. Pure note and isolation.
check(image_identity_note(['status' => 'checked', 'match' => true]) === '', 'note: pass is silent');
check(str_starts_with(image_identity_note(['status' => 'error', 'reason' => 'x']), 'Revisión'), 'note: worker errors block placement');
expect(InvalidArgumentException::class, fn() => image_job_enqueue($db, $config, $B, $brand, $ua, ['operation' => 'reference', 'prompt' => 'Retrat', 'width' => 512, 'height' => 512], $av), 'another tenant cannot generate the identity');
avatar_revoke($db, $A, $brand, $av, $ua);
expect(InvalidArgumentException::class,fn()=>avatar_video_reference($db,$A,$brand,$av,$ua),'revoked reference cannot be animated');
$j7 = (int)$db->query("SELECT id FROM image_jobs WHERE tenant_id=$A ORDER BY id DESC LIMIT 1")->fetchColumn();
$db->prepare("UPDATE image_jobs SET status='queued', result_resource_id=NULL WHERE id=?")->execute([$j7]);
image_job_run($db, $config, $j7, $http);
check(image_job_view($db, $A, $j7)['status'] === 'failed' && str_contains((string)image_job_view($db, $A, $j7)['error'], 'Consentimiento'), 'revoked consent stops pending generations');

// ---- 5. Optional: real YuNet + SFace inference through the platform code.
$url = getenv('STUDIO_TEST_IMAGE_URL') ?: ''; $tok = getenv('STUDIO_TEST_IMAGE_TOKEN') ?: '';
if ($url !== '' && $tok !== '' && $faces !== '' && is_file("$faces/same_b.jpg") && is_file("$faces/other.jpg")) {
    $realCfg = array_replace($config, ['image_engine_secrets' => ['worker' => $tok] + $config['image_engine_secrets']]);
    image_engine_save($db, 'worker', ['url' => $url, 'attestation' => 'owned_hardware', 'evidence' => 'Contenedor local de pruebas en este equipo', 'enabled' => 1], $ua);
    $same = image_identity_check($db, $realCfg, ["$faces/same_a.jpg"], (string)file_get_contents("$faces/same_b.jpg"));
    $other = image_identity_check($db, $realCfg, ["$faces/same_a.jpg"], (string)file_get_contents("$faces/other.jpg"));
    check($same['status'] === 'checked' && $same['match'] && $other['status'] === 'checked' && !$other['match'], 'REAL inference: same person matches ('.$same['cosine'].'), different person does not ('.$other['cosine'].')');
    echo "Real worker: same={$same['cosine']} other={$other['cosine']} threshold={$same['threshold']}\n";
} else echo "Real worker section not run (set STUDIO_TEST_IMAGE_URL, STUDIO_TEST_IMAGE_TOKEN and STUDIO_TEST_FACE_DIR)\n";

echo 'Avatar identity integration OK ('.test_checks()." checks; Cloudflare simulado con transporte local declarado)\n";
