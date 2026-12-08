<?php
declare(strict_types=1);
/**
 * Graphic department, end to end on a real MySQL/MariaDB database:
 * engine registry and cost blocking, selection, quota ledger, queue (lease,
 * retries, idempotency), multi-tenant isolation, art-directed proposals,
 * slot filling, server export to an Instagram draft, adaptation to formats,
 * and the acceptance circuit for story / post / carousel / promo / infographic / education.
 * Cloudflare is replaced by a declared local transport (no credentials here);
 * local GD operations and rendering are real.
 */
require __DIR__.'/bootstrap.php';
require_once TEST_ROOT.'/src/DesignProposals.php';

$db = test_db_fresh();
$config = studio_config();
$A = test_tenant($db, 'Lumen'); $B = test_tenant($db, 'Otra');
$db->prepare("INSERT INTO users(tenant_id,email,password) VALUES(?,?,?)")->execute([$A, 'a@test', 'x']); $ua = (int)$db->lastInsertId();
$db->prepare("INSERT INTO users(tenant_id,email,password) VALUES(?,?,?)")->execute([$B, 'b@test', 'x']); $ub = (int)$db->lastInsertId();
$db->prepare('INSERT INTO brands(tenant_id,name,context) VALUES(?,?,?)')->execute([$A, 'Lumen Café', 'Cafetería de especialidad en Gràcia']); $brandA = (int)$db->lastInsertId();
$db->prepare('INSERT INTO brands(tenant_id,name,context) VALUES(?,?,?)')->execute([$B, 'Otra marca', '']); $brandB = (int)$db->lastInsertId();
brand_kit_save($db, $A, $brandA, ['colors' => ['#1f3a5f', '#f2b134', '#f6f1e7'], 'heading_font' => 'editorial', 'body_font' => 'modern', 'handle' => 'lumen'], $ua);

/** Store a GD image as a brand resource (as an upload would). */
$resource = function (int $tenant, int $brand, GdImage $im) use ($db): int {
    ob_start(); imagepng($im); $bytes = ob_get_clean();
    return image_store_resource($db, $tenant, $brand, $bytes, 'test', ['source' => 'test']);
};
$photo = imagecreatetruecolor(1200, 1500);
for ($y = 0; $y < 1500; $y++) imageline($photo, 0, $y, 1200, $y, imagecolorallocate($photo, 60 + (int)($y / 10), 80, 120));
imagefilledellipse($photo, 600, 700, 500, 500, imagecolorallocate($photo, 230, 190, 120));
$photoA = $resource($A, $brandA, $photo);
$product = imagecreatetruecolor(600, 600); imagefill($product, 0, 0, imagecolorallocate($product, 250, 250, 250));
imagefilledrectangle($product, 230, 150, 370, 480, imagecolorallocate($product, 40, 120, 70)); imagefilledrectangle($product, 270, 100, 330, 150, imagecolorallocate($product, 30, 30, 30));
$productA = $resource($A, $brandA, $product);
$photoB = $resource($B, $brandB, $photo);

// ---- 1. Without configured engines: only the local engine; generation is refused with the reason, never faked.
check(image_engine_blocker($db, $config, 'local') === null, 'local engine always available');
check(str_contains((string)image_engine_blocker($db, $config, 'cloudflare'), 'desactivado'), 'cloudflare blocked by default');
expect(RuntimeException::class, fn() => image_engine_route($db, $config, 'generate'), 'generate refused without engine');
check(image_engine_route($db, $config, 'retouch')['engine'] === 'local', 'retouch routed to local');
check(image_engine_route($db, $config, 'remove_bg')['model'] === 'gd-flat-background', 'remove_bg falls back to labelled flat-background');

$briefId = design_brief_create($db, $config, $A, $brandA, $ua, ['piece' => 'post', 'format' => 'portrait', 'headline' => 'El café que madruga contigo', 'body' => 'Tueste propio cada lunes.', 'cta' => 'Ven a probarlo', 'image_mode' => 'auto']);
$props = $db->query("SELECT * FROM design_proposals WHERE brief_id=$briefId ORDER BY position")->fetchAll();
check(count($props) === 3, 'three proposals');
$families = array_map(fn($p) => json_decode($p['meta'], true)['family'], $props);
check(count(array_unique($families)) >= 2, 'at least two visual families without images: '.implode(',', $families));
check(!in_array('photo', $families, true), 'no photo concept without photos or engine');
foreach ($props as $p) {
    $m = json_decode($p['meta'], true);
    check($m['quality']['errors'] === 0, 'proposal '.$p['concept'].' passes review: '.json_encode($m['quality']['issues']));
    check(!$m['slots'] && !$m['jobs'], 'no image jobs without engine');
    check(count($m['rationale']) >= 3, 'rationale explained');
    $doc = studio_document(json_decode($p['document'], true));
    $names = array_column($doc['pages'][0]['layers'], 'name');
    check(in_array('headline', $names, true), 'editable headline layer in '.$p['concept']);
}
check(count(array_unique(array_column($props, 'concept'))) === 3, 'distinct concepts');
$strategies = array_map(fn($p) => json_decode($p['meta'], true)['strategy'], $props);
check(count(array_unique($strategies)) === 3, 'distinct colour strategies');

// Variation gives other ideas.
$b2 = design_brief_create($db, $config, $A, $brandA, $ua, ['piece' => 'post', 'format' => 'portrait', 'headline' => 'El café que madruga contigo', 'body' => 'Tueste propio cada lunes.', 'image_mode' => 'auto'], 1);
check((int)$db->query("SELECT variation FROM design_briefs WHERE id=$b2")->fetchColumn() === 1, 'variation stored');

// With brand photos: photo concepts use the real photo.
$b3 = design_brief_create($db, $config, $A, $brandA, $ua, ['piece' => 'product', 'format' => 'square', 'headline' => 'Nueva taza de cerámica', 'offer' => '24 €', 'photos' => [$photoA], 'image_mode' => 'brand']);
$used = 0;
foreach ($db->query("SELECT document FROM design_proposals WHERE brief_id=$b3")->fetchAll(PDO::FETCH_COLUMN) as $d)
    foreach (json_decode($d, true)['pages'][0]['layers'] as $l) if ($l['type'] === 'image' && $l['resource'] === $photoA) $used++;
check($used >= 1, 'brand photo used directly');
expect(InvalidArgumentException::class, fn() => design_brief_create($db, $config, $A, $brandA, $ua, ['piece' => 'post', 'format' => 'portrait', 'headline' => 'x y', 'photos' => [$photoB]]), 'foreign photo refused');
expect(InvalidArgumentException::class, fn() => design_brief_create($db, $config, $B, $brandA, $ub, ['piece' => 'post', 'format' => 'portrait', 'headline' => 'x y']), 'foreign brand refused');

// ---- 2. Local operations on real pixels.
$job = image_job_enqueue($db, $config, $A, $brandA, $ua, ['operation' => 'retouch', 'source' => $photoA]);
check(image_job_enqueue($db, $config, $A, $brandA, $ua, ['operation' => 'retouch', 'source' => $photoA]) === $job, 'idempotent enqueue');
expect(InvalidArgumentException::class, fn() => image_job_enqueue($db, $config, $B, $brandB, $ub, ['operation' => 'retouch', 'source' => $photoA]), 'tenant B cannot process A image');
check(image_jobs_work($db, $config, 5, $B) === 0, 'tenant-scoped processing ignores other tenants');
image_jobs_work($db, $config, 5, $A);
$v = image_job_view($db, $A, $job);
check($v['status'] === 'completed' && $v['resource'] > 0, 'retouch completed');
check(image_job_view($db, $B, $job) === null, 'job invisible to tenant B');
$prov = json_decode((string)$db->query('SELECT provenance FROM brand_resources WHERE id='.$v['resource'])->fetchColumn(), true);
check($prov['model'] === 'gd-retouch' && $prov['source'] === $photoA, 'provenance stored');
$cut = image_job_enqueue($db, $config, $A, $brandA, $ua, ['operation' => 'remove_bg', 'source' => $productA]);
image_jobs_work($db, $config, 5, $A);
$cv = image_job_view($db, $A, $cut);
check($cv['status'] === 'completed', 'flat background removed: '.$cv['error']);
$cutIm = imagecreatefrompng(image_resource_path($db, $A, $brandA, $cv['resource']));
check(((imagecolorat($cutIm, 10, 10) >> 24) & 0x7F) === 127, 'background transparent');
check(((imagecolorat($cutIm, 300, 300) >> 24) & 0x7F) === 0, 'subject opaque');
$busy = image_job_enqueue($db, $config, $A, $brandA, $ua, ['operation' => 'remove_bg', 'source' => $photoA]);
image_jobs_work($db, $config, 5, $A);
check(str_contains(image_job_view($db, $A, $busy)['error'], 'no es liso'), 'busy background refused honestly');

// Inpaint compositing keeps unmasked pixels; outpaint keeps the centre.
$tmp = sys_get_temp_dir().'/gs-'.getmypid();
@mkdir($tmp);
$src = imagecreatetruecolor(400, 400); imagefill($src, 0, 0, imagecolorallocate($src, 10, 200, 10)); imagepng($src, "$tmp/src.png");
$mask = imagecreatetruecolor(400, 400); imagefill($mask, 0, 0, 0); imagefilledrectangle($mask, 150, 150, 250, 250, imagecolorallocate($mask, 255, 255, 255)); imagepng($mask, "$tmp/mask.png");
$edit = imagecreatetruecolor(256, 256); imagefill($edit, 0, 0, imagecolorallocate($edit, 200, 10, 10)); ob_start(); imagepng($edit); $editBytes = ob_get_clean();
$out = imagecreatefromstring(image_composite_inpaint("$tmp/src.png", $editBytes, "$tmp/mask.png"));
$c = imagecolorat($out, 20, 20); check(abs((($c >> 8) & 255) - 200) < 6 && (($c >> 16) & 255) < 20, 'outside mask unchanged');
$c = imagecolorat($out, 200, 200); check((($c >> 16) & 255) > 180, 'inside mask edited');
$gen = imagecreatetruecolor(512, 640); imagefill($gen, 0, 0, imagecolorallocate($gen, 0, 0, 255)); ob_start(); imagepng($gen); $genBytes = ob_get_clean();
$o = imagecreatefromstring(image_composite_outpaint("$tmp/src.png", $genBytes, [800, 1000]));
check(imagesx($o) === 800 && imagesy($o) === 1000, 'outpaint target size');
$c = imagecolorat($o, 400, 500); check((($c >> 8) & 255) > 190, 'outpaint centre is original');
$c = imagecolorat($o, 400, 20); check(($c & 255) > 200, 'outpaint border generated');

// ---- 3. Cloudflare through a declared local transport: cost attestation, routing, quota, retries, slots.
$requests = [];
$fakeStatus = 200;
$fake = function (string $method, string $url, array $headers, mixed $body) use (&$requests, &$fakeStatus): array {
    $requests[] = ['url' => $url, 'headers' => $headers, 'body' => $body];
    if ($fakeStatus !== 200) return [$fakeStatus, json_encode(['success' => false, 'errors' => [['message' => $fakeStatus === 429 ? 'daily free allocation of neurons exceeded' : 'internal']]])];
    $w = is_array($body) ? (int)$body['width'] : 1024; $h = is_array($body) ? (int)$body['height'] : 1024;
    $im = imagecreatetruecolor($w, $h); imagefill($im, 0, 0, imagecolorallocate($im, 120, 90, 60)); ob_start(); imagejpeg($im); $b = ob_get_clean();
    return [200, json_encode(['success' => true, 'result' => ['image' => base64_encode($b)]])];
};
$cfgCf = array_replace($config, ['image_engine_secrets' => ['cloudflare' => str_repeat('k', 40)]]);
image_engine_save($db, 'cloudflare', ['account_id' => str_repeat('a', 32), 'daily_cap' => 2000, 'enabled' => 1], $ua);
check(str_contains((string)image_engine_blocker($db, $cfgCf, 'cloudflare'), 'Sin declaración de coste autorizado'), 'enabled but unattested stays blocked');
expect(InvalidArgumentException::class, fn() => image_engine_save($db, 'cloudflare', ['account_id' => str_repeat('a', 32), 'attestation' => 'provider_hard_limit', 'evidence' => 'x', 'enabled' => 1], $ua), 'attestation needs evidence');
expect(InvalidArgumentException::class, fn() => image_engine_save($db, 'cloudflare', ['account_id' => str_repeat('a', 32), 'daily_cap' => 50000, 'attestation' => 'provider_hard_limit', 'evidence' => 'Panel: plan Workers Free', 'enabled' => 1], $ua), 'cap above free allocation refused');
image_engine_save($db, 'cloudflare', ['account_id' => str_repeat('a', 32), 'daily_cap' => 2000, 'attestation' => 'provider_hard_limit', 'evidence' => 'Panel: plan Workers Free, sin método de pago', 'enabled' => 1], $ua);
check(image_engine_blocker($db, $cfgCf, 'cloudflare') === null, 'cloudflare available after attestation');
$route = image_engine_route($db, $cfgCf, 'generate');
check($route['engine'] === 'cloudflare' && $route['model'] === CF_KLEIN, 'klein chosen for generation');
check(image_engine_route($db, $cfgCf, 'reference', 3)['model'] === CF_KLEIN, 'reference with 3 photos → klein');
expect(RuntimeException::class, fn() => image_engine_route($db, $cfgCf, 'reference', 5), '5 references refused');
check(image_engine_units('cloudflare', CF_KLEIN, 1024, 1280, 1) === (int)ceil(6 * 26.05 + 5.37), 'neuron estimate from published tile rate');
$db->prepare("UPDATE image_engines SET attested_at=? WHERE id='cloudflare'")->execute([gmdate('Y-m-d', strtotime('-120 days'))]);
check(str_contains((string)image_engine_blocker($db, $cfgCf, 'cloudflare'), 'caducado'), 'expired attestation blocks');
$db->exec("UPDATE image_engines SET attested_at=UTC_DATE() WHERE id='cloudflare'");
(new SpendGuard($db))->stop('cloudflare', ['id' => $ua, 'platform_admin' => true], 'test');
check(str_contains((string)image_engine_blocker($db, $cfgCf, 'cloudflare'), 'emergencia'), 'emergency stop honoured');
(new SpendGuard($db))->resume('cloudflare', ['id' => $ua, 'platform_admin' => true]);

$bc = design_brief_create($db, $cfgCf, $A, $brandA, $ua, ['piece' => 'post', 'format' => 'portrait', 'headline' => 'Tueste de invierno', 'body' => 'Notas de cacao y naranja.', 'image_mode' => 'generate', 'visual' => 'bolsa de café sobre mesa de madera']);
$cprops = $db->query("SELECT * FROM design_proposals WHERE brief_id=$bc ORDER BY position")->fetchAll();
$jobs = [];
foreach ($cprops as $p) foreach (json_decode($p['meta'], true)['jobs'] as $slot => $j) $jobs[] = [$p['id'], $slot, $j];
check(count($jobs) >= 1, 'generation jobs created for image concepts');
image_jobs_work($db, $cfgCf, 10, $A, $fake);
foreach ($jobs as [$pid, $slot, $j]) {
    $v = image_job_view($db, $A, $j);
    check($v['status'] === 'completed', 'generated job '.$j.': '.json_encode($v, JSON_UNESCAPED_UNICODE));
    $doc = json_decode($db->query("SELECT document FROM design_proposals WHERE id=$pid")->fetchColumn(), true);
    $has = false; $pending = false;
    foreach ($doc['pages'] as $pg) foreach ($pg['layers'] as $l) { if ($l['name'] === 'image:'.$slot && $l['resource'] === $v['resource']) $has = true; if ($l['name'] === 'slot:'.$slot) $pending = true; }
    check($has && !$pending, 'slot filled in proposal');
}
$req = $requests[0];
check(str_contains($req['url'], '/accounts/'.str_repeat('a', 32).'/ai/run/'.CF_KLEIN), 'Workers AI URL');
check(in_array('Authorization: Bearer '.str_repeat('k', 40), $req['headers'], true), 'bearer token sent');
check(is_array($req['body']) && str_contains($req['body']['prompt'], 'No text') && (int)$req['body']['width'] % 16 === 0, 'multipart prompt and size');
$units = (int)$db->query("SELECT units FROM image_engine_usage WHERE engine='cloudflare' AND day=UTC_DATE()")->fetchColumn();
check($units > 0 && $units <= 2000, 'neuron ledger updated: '.$units);

// Reference generation sends the photos as input images (≤ 512 px).
$ref = image_job_enqueue($db, $cfgCf, $A, $brandA, $ua, ['operation' => 'reference', 'prompt' => 'la taza en una mesa de mármol', 'references' => [$photoA, $productA]]);
image_jobs_work($db, $cfgCf, 1, $A, $fake);
$last = end($requests)['body'];
check(isset($last['input_image_0'], $last['input_image_1']) && $last['input_image_0'] instanceof CURLStringFile, 'reference images attached');
$info = getimagesizefromstring($last['input_image_0']->data);
check(max($info[0], $info[1]) <= 512, 'reference resized to provider limit');

// Provider quota exhausted: job waits for the daily reset, engine marked exhausted, nothing fails.
$fakeStatus = 429;
$q = image_job_enqueue($db, $cfgCf, $A, $brandA, $ua, ['operation' => 'generate', 'prompt' => 'una cafetera de cobre', 'idem' => 'q1']);
image_jobs_work($db, $cfgCf, 1, $A, $fake);
$row = $db->query("SELECT status,next_at FROM image_jobs WHERE id=$q")->fetch();
check($row['status'] === 'queued' && strtotime($row['next_at'].' UTC') > time() + 60, 'quota → waits for reset');
check(str_contains((string)image_engine_blocker($db, $cfgCf, 'cloudflare'), 'agotada'), 'engine marked exhausted');
$db->exec("UPDATE image_engines SET exhausted_until=NULL");
// Local cap: never send more than the configured daily cap.
$db->exec("UPDATE image_engine_usage SET units=1990 WHERE engine='cloudflare'");
$fakeStatus = 200;
$c2 = image_job_enqueue($db, $cfgCf, $A, $brandA, $ua, ['operation' => 'generate', 'prompt' => 'tetera blanca', 'idem' => 'cap']);
$before = count($requests);
image_jobs_work($db, $cfgCf, 1, $A, $fake);
check(count($requests) === $before && $db->query("SELECT status FROM image_jobs WHERE id=$c2")->fetchColumn() === 'queued', 'local cap prevents the call');
$db->exec("UPDATE image_engine_usage SET units=0 WHERE engine='cloudflare'");
// Transient errors retry with backoff, then fail after 3 attempts.
$fakeStatus = 500;
$t = image_job_enqueue($db, $cfgCf, $A, $brandA, $ua, ['operation' => 'generate', 'prompt' => 'molinillo', 'idem' => 't']);
for ($i = 0; $i < 3; $i++) { $db->exec("UPDATE image_jobs SET next_at=UTC_TIMESTAMP() WHERE id=$t"); image_jobs_work($db, $cfgCf, 1, $A, $fake); }
check($db->query("SELECT status FROM image_jobs WHERE id=$t")->fetchColumn() === 'failed', 'failed after 3 attempts');
// Crashed worker: expired lease is reclaimed.
$fakeStatus = 200;
$db->exec("UPDATE image_jobs SET status='running', lease_until=UTC_TIMESTAMP()-INTERVAL 1 MINUTE, next_at=UTC_TIMESTAMP(), attempts=0 WHERE id=$q");
image_jobs_work($db, $cfgCf, 1, $A, $fake);
check($db->query("SELECT status FROM image_jobs WHERE id=$q")->fetchColumn() === 'completed', 'expired lease recovered');

// ---- 4. Choose, edit, export to an Instagram draft, adapt to other formats.
$p0 = (int)$cprops[0]['id'];
$pub = design_proposal_choose($db, $cfgCf, $A, $ua, $p0);
check(design_proposal_choose($db, $cfgCf, $A, $ua, $p0) === $pub, 'choose is idempotent');
expect(InvalidArgumentException::class, fn() => design_proposal_choose($db, $cfgCf, $B, $ub, $p0), 'tenant B cannot choose A proposal');
$exp = design_publication_export($db, $A, $ua, $pub);
$assets = $db->query("SELECT filename,mime FROM publication_assets WHERE publication_id=$pub")->fetchAll();
check(count($assets) === 1 && $assets[0]['mime'] === 'image/jpeg', 'one JPEG attached');
$dim = getimagesize(asset_root().'/'.$assets[0]['filename']);
check($dim[0] === 1080 && $dim[1] === 1350, 'exported at 1080x1350');
$ready = design_instagram_ready($db, $A, $pub);
check($ready['ready'], 'draft ready for Instagram: '.json_encode($ready));
design_publication_export($db, $A, $ua, $pub);
check((int)$db->query("SELECT COUNT(*) FROM publication_assets WHERE publication_id=$pub")->fetchColumn() === 1, 're-export replaces');
$story = design_proposal_choose($db, $cfgCf, $A, $ua, $p0, 'story');
$sd = json_decode($db->query("SELECT document FROM studio_documents WHERE publication_id=$story")->fetchColumn(), true);
check($sd['format'] === 'story' && $db->query("SELECT format FROM publications WHERE id=$story")->fetchColumn() === 'story', 'adapted to story');
check(design_quality(studio_document($sd), design_media_resolver($db, $A, $brandA))['errors'] === 0, 'adapted design passes review');
$car = design_proposal_choose($db, $cfgCf, $A, $ua, $p0, 'carousel');
check(count(json_decode($db->query("SELECT document FROM studio_documents WHERE publication_id=$car")->fetchColumn(), true)['pages']) >= 3, 'adapted to carousel');

// ---- 5. Acceptance circuit for every piece type (engine off: only real resources).
$cases = [
    ['piece' => 'announcement', 'format' => 'story', 'headline' => 'Abrimos los domingos', 'body' => 'De 9 a 14 h a partir de enero.', 'cta' => 'Te esperamos'],
    ['piece' => 'post', 'format' => 'square', 'headline' => 'Hecho a mano, cada día', 'body' => 'Repostería de mantequilla.', 'photos' => [$photoA]],
    ['piece' => 'educational', 'format' => 'carousel', 'headline' => '5 claves para un buen espresso', 'points' => "Molienda fina\n18 g de café para 36 g de bebida\nAgua a 93 °C\nExtracción de 25 a 30 s\nLimpia el portafiltro", 'cta' => 'Guárdalo'],
    ['piece' => 'promo', 'format' => 'story', 'headline' => 'Desayuno completo', 'body' => 'Café y croissant.', 'offer' => '-30%', 'cta' => 'Reserva'],
    ['piece' => 'infographic', 'format' => 'portrait', 'headline' => 'Lo que dice tu taza', 'points' => "72% | piden café de especialidad\n3,5 | tazas por semana\n18 min | de estancia media", 'body' => 'Fuente: encuesta interna (n=412).'],
    ['piece' => 'quote', 'format' => 'square', 'headline' => 'Aquí el café sabe a barrio.', 'body' => 'Marta, clienta desde 2019'],
];
foreach ($cases as $case) {
    $id = design_brief_create($db, $config, $A, $brandA, $ua, $case + ['image_mode' => 'auto']);
    $ps = $db->query("SELECT id,concept,meta FROM design_proposals WHERE brief_id=$id")->fetchAll();
    check(count($ps) === 3, $case['piece'].': three proposals');
    check(count(array_unique(array_map(fn($p) => json_decode($p['meta'], true)['family'], $ps))) >= 2, $case['piece'].': differentiated');
    foreach ($ps as $p) {
        $pub = design_proposal_choose($db, $config, $A, $ua, (int)$p['id']);
        design_publication_export($db, $A, $ua, $pub);
        $r = design_instagram_ready($db, $A, $pub);
        check($r['ready'], $case['piece'].' / '.$p['concept'].' ready: '.json_encode($r['checks']));
    }
}
exec('rm -rf '.escapeshellarg($tmp));
echo 'Graphic studio integration OK ('.test_checks()." checks; Cloudflare simulado con transporte local declarado)\n";
