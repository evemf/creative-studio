<?php
declare(strict_types=1);
// Graphic department over real HTTP: brief → three proposals → previews → status →
// Instagram draft with server export; editor review/autofix/export; image job API;
// engines page restricted to superadministration; isolation and CSRF.
require __DIR__.'/lib.php';
require_once TEST_ROOT.'/src/DesignProposals.php';
require_once TEST_ROOT.'/src/ImageEngine.php';

$db = test_db_fresh();
$A = test_tenant($db, 'Cliente A');
$B = test_tenant($db, 'Cliente B');
$pwA = http_user($db, $A, 'editor-a@example.test', 'editor');
$pwB = http_user($db, $B, 'owner-b@example.test');
$pwV = http_user($db, $A, 'viewer-a@example.test', 'viewer');
$pwR = http_user($db, $A, 'root@example.test', 'owner', true);
$db->prepare('INSERT INTO brands(tenant_id,name,context) VALUES(?,?,?)')->execute([$A, 'Lumen Café', 'Cafetería de especialidad']); $brand = (int)$db->lastInsertId();
$env = new HttpEnv($db);

$v = new HttpClient($env); $v->login('viewer-a@example.test', $pwV);
check($v->get('graphic-create.php')['status'] === 403, 'viewer cannot open the brief page');

$a = new HttpClient($env); $a->login('editor-a@example.test', $pwA);
$r = $a->get('graphic-create.php');
check($r['status'] === 200 && str_contains($r['body'], 'Crear diseños para esta idea') && str_contains($r['body'], 'Motor de imágenes no configurado'), 'brief form shows honest engine status');
check(str_contains($r['headers'], "default-src 'self'"), 'CSP on brief page');
check($a->request('POST', 'graphic-create.php', ['action' => 'create', 'brand' => $brand, 'piece' => 'post', 'format' => 'portrait', 'headline' => 'Hola'])['status'] !== 302, 'create without CSRF rejected');
$r = $a->post('graphic-create.php', ['action' => 'create', 'brand' => (string)$brand, 'piece' => 'promo', 'format' => 'story', 'headline' => 'Desayuno <b>completo</b>', 'body' => 'Café y croissant.', 'offer' => '-30%', 'cta' => 'Reserva', 'image_mode' => 'auto']);
check(in_array($r['status'], [302, 303], true) && preg_match('/brief=(\d+)/', $r['headers'], $m), 'brief created and redirected');
$briefId = (int)$m[1];
$r = $a->get('graphic-create.php?brief='.$briefId);
check(substr_count($r['body'], 'class="gx-card"') === 3, 'three proposal cards');
check(str_contains($r['body'], 'Desayuno &lt;b&gt;completo&lt;/b&gt;') && !str_contains($r['body'], '<b>completo</b>'), 'copy escaped');
check(str_contains($r['body'], 'Revisión de diseño'), 'rationale shown');
preg_match_all('/data-proposal="(\d+)"/', $r['body'], $pm);
$pids = array_map('intval', $pm[1]);
$img = $a->get('graphic-preview.php?proposal='.$pids[0].'&page=0');
check($img['status'] === 200 && str_contains($img['headers'], 'image/png') && getimagesizefromstring($img['body'])[0] === 540, 'server preview PNG');
$st = json_decode($a->get('graphic-status.php?brief='.$briefId.'&jobs=')['body'], true);
check(count($st['revisions']) === 3, 'status endpoint lists proposal revisions');

$b = new HttpClient($env); $b->login('owner-b@example.test', $pwB);
check($b->get('graphic-preview.php?proposal='.$pids[0])['status'] === 404, 'other tenant cannot see preview');
$r = $b->get('graphic-create.php?brief='.$briefId);
check(!str_contains($r['body'], 'gx-card'), 'other tenant cannot open the brief');
$a->get('graphic-create.php?brief='.$briefId);
$r = $b->post('graphic-create.php', ['action' => 'edit', 'proposal' => (string)$pids[0]]);
check($r['status'] === 200 && str_contains($r['body'], 'Propuesta no disponible'), 'other tenant cannot choose');

// Publish: choose + server export + readiness checklist.
$a->get('graphic-create.php?brief='.$briefId);
$r = $a->post('graphic-create.php', ['action' => 'publish', 'proposal' => (string)$pids[0]]);
check($r['status'] === 302 && preg_match('/Location: publish-review\.php\?id=(\d+)/i', $r['headers'], $m), 'publish hands off to the publication review');
$pub = (int)$m[1];
$r = $a->get('publish-review.php?id='.$pub);
check($r['status'] === 200 && str_contains($r['body'], 'Revisar y programar'), 'publication review opens for the exported draft');
$r = $a->get('graphic-create.php?ready='.$pub);
check(str_contains($r['body'], 'Composición exportada · revisa la red de destino'), 'export ready, destination reviewed: '.strip_tags(substr($r['body'], strpos($r['body'], 'gx-ready') ?: 0, 600)));
$asset = $db->query("SELECT filename FROM publication_assets WHERE publication_id=$pub")->fetchColumn();
check(getimagesize($env->dir.'/assets/'.$asset)[1] === 1920, 'story exported at 1080x1920');
check($db->query("SELECT format FROM publications WHERE id=$pub")->fetchColumn() === 'story', 'story draft');

// Editor: server review, autofix and export on the chosen draft.
$r = $a->get('design.php?id='.$pub);
check($r['status'] === 200 && str_contains($r['body'], 'IA de imagen') && str_contains($r['body'], 'fonts/fonts.css'), 'editor shows image tools and fonts');
$doc = json_decode($db->query("SELECT document FROM studio_documents WHERE publication_id=$pub")->fetchColumn(), true);
$broken = $doc; $broken['pages'][0]['layers'][] = ['type' => 'text', 'name' => 'tiny', 'text' => 'Texto diminuto ilegible', 'x' => 80, 'y' => 1000, 'w' => 900, 'h' => 30, 'size' => 14, 'color' => '#ffffff', 'font' => 'modern', 'weight' => 400];
$r = $a->post('design.php?id='.$pub, ['action' => 'review', 'document' => json_encode($broken)]);
$q = json_decode($r['body'], true)['quality'] ?? null;
check($q && $q['errors'] >= 1, 'review finds the tiny text');
$r = $a->post('design.php?id='.$pub, ['action' => 'autofix', 'document' => json_encode($broken)]);
$fx = json_decode($r['body'], true);
check($fx['quality']['errors'] === 0 && $fx['changes'], 'autofix resolves it: '.json_encode($fx['changes'] ?? $r['body']));
$rev = (int)$db->query("SELECT revision FROM studio_documents WHERE publication_id=$pub")->fetchColumn();
$a->post('design.php?id='.$pub, ['action' => 'save', 'revision' => (string)$rev, 'document' => json_encode($fx['document'])]);
$r = $a->post('design.php?id='.$pub, ['action' => 'server_export', 'document' => '{}']);
$j = json_decode($r['body'], true);
check($r['status'] === 200 && $j['ready']['ready'], 'editor server export ready');
check($b->post('design.php?id='.$pub, ['action' => 'server_export', 'document' => '{}'])['status'] >= 400, 'other tenant cannot export');

// Image job API: local retouch end to end, then isolation.
$im = imagecreatetruecolor(300, 300); imagefill($im, 0, 0, imagecolorallocate($im, 90, 120, 160)); ob_start(); imagepng($im); $bytes = ob_get_clean();
$fn = bin2hex(random_bytes(24)); file_put_contents($env->dir.'/assets/'.$fn, $bytes);
$db->prepare("INSERT INTO brand_resources(tenant_id,brand_id,filename,original_name,mime,bytes) VALUES(?,?,?,?,'image/png',?)")->execute([$A, $brand, $fn, 'foto.png', strlen($bytes)]); $res = (int)$db->lastInsertId();
$a->get('image-studio.php');
check(str_contains($a->get('image-studio.php')['body'], 'Laboratorio de imagen'), 'image lab opens');
$r = $a->post('image-job.php', ['brand' => (string)$brand, 'operation' => 'retouch', 'source' => (string)$res, 'format' => 'portrait', 'nonce' => '1']);
$job = json_decode($r['body'], true)['job'] ?? null;
check($r['status'] === 200 && $job, 'retouch job queued: '.$r['body']);
for ($i = 0; $i < 5 && $job['status'] !== 'completed'; $i++) $job = json_decode($a->get('image-job.php?id='.$job['id'].'&advance=1')['body'], true)['job'];
check($job['status'] === 'completed' && $job['resource'] > 0, 'retouch completed through HTTP');
check($b->get('image-job.php?id='.$job['id'])['status'] === 404, 'other tenant cannot read job');
$r = $a->post('image-job.php', ['brand' => (string)$brand, 'operation' => 'generate', 'prompt' => 'una taza', 'format' => 'portrait']);
check($r['status'] === 400 && str_contains(json_decode($r['body'], true)['error'], 'No se ha realizado ningún cargo'), 'generation refused honestly without engine');

// Engines page: superadministration only, credentials never echoed.
check($a->get('image-engines.php')['status'] === 403, 'editor cannot open engines');
$root = new HttpClient($env); $root->login('root@example.test', $pwR);
$r = $root->get('image-engines.php');
check($r['status'] === 200 && str_contains($r['body'], 'FLUX.2 [klein] 4B') && str_contains($r['body'], 'No configurado / bloqueado'), 'engines page (HTTP '.$r['status'].')');
$r = $root->post('image-engines.php', ['action' => 'save', 'engine' => 'cloudflare', 'account_id' => str_repeat('a', 32), 'daily_cap' => '9000', 'secret' => 'cf-secret-token-0123456789-abcdef']);
check($r['status'] === 200 && str_contains($r['body'], 'Conexión guardada') && str_contains($r['body'], 'Credencial guardada · cifrada'), 'disabled engine credentials saved');
check(image_engine_state($db, 'cloudflare')['enabled'] === false, 'saving credentials does not enable engine');
check(!str_contains($root->get('image-engines.php')['body'], 'cf-secret-token'), 'token not echoed');
$r = $root->post('image-engines.php', ['action' => 'test', 'engine' => 'local']);
check(str_contains($r['body'], 'Prueba real superada'), 'local engine real test');
$r = $root->post('image-engines.php', ['action' => 'test', 'engine' => 'cloudflare']);
check(str_contains($r['body'], 'Prueba fallida') && str_contains($r['body'], 'desactivado'), 'blocked engine test explains why, no call made');
// An already scheduled design must never send the gallery to a read-only editor.
$db->prepare("UPDATE publications SET status='scheduled' WHERE id=? AND tenant_id=?")->execute([$pub,$A]);
$fields=['action'=>'gallery','source'=>'design','id'=>(string)$pids[0],'network'=>'instagram','op'=>'edit'];
$r=$a->post('assistant.php',$fields);
check($r['status']===302&&preg_match('/Location: design\.php\?id=(\d+)/i',$r['headers'],$match),'gallery opens editable design');
$new=(int)$match[1];
check($new!==$pub&&$db->query("SELECT status FROM publications WHERE id=$new")->fetchColumn()==='draft','original scheduled publication preserved');
check($db->query("SELECT status FROM publications WHERE id=$pub")->fetchColumn()==='scheduled','original state unchanged');
$r=$a->post('assistant.php',$fields);
check($r['status']===302&&str_contains($r['headers'],'design.php?id='.$new),'reuses editable copy');
echo 'HTTP graphic flow OK ('.test_checks()." checks)\n";
