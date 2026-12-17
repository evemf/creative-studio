<?php
declare(strict_types=1);
/*
 * Local, reproducible profile of the main views with realistic volumes (not part of the audit).
 *   STUDIO_TEST_DSN=... php tests/perf/views.php [--json]
 * For each page: median wall time over 5 warm requests and the number of SQL statements the request ran
 * (global Questions delta on the exclusive *_test database). Figures are comparable between commits on
 * the same machine; they are not production measurements.
 */
require __DIR__.'/../http/lib.php';
require_once __DIR__.'/../../src/CreativeDirector.php';
$db = test_db_fresh();
$env = new HttpEnv($db);
$t = test_tenant($db, 'Perf');
$pw = http_user($db, $t, 'perf@example.test');
$uid = (int)$db->query("SELECT id FROM users WHERE email='perf@example.test'")->fetchColumn();
$ins = static function (string $sql, array $a) use ($db): int { $db->prepare($sql)->execute($a); return (int)$db->lastInsertId(); };
$brands = [];
foreach (['EveliaX', 'Cafè Gràcia', 'Taller Nord'] as $name) $brands[] = $ins('INSERT INTO brands(tenant_id,name,context) VALUES(?,?,?)', [$t, $name, 'Context de prova '.$name]);
$db->beginTransaction();
// 300 resources (rows only: thumbnails of missing files answer quickly, as in a cold cache)
for ($i = 0; $i < 300; $i++) $ins('INSERT INTO brand_resources(tenant_id,brand_id,filename,original_name,mime,bytes) VALUES(?,?,?,?,?,?)', [$t, $brands[$i % 3], bin2hex(random_bytes(24)), "foto-$i.jpg", 'image/jpeg', 200000]);
// 400 publications across statuses and months
$st = ['draft', 'scheduled', 'published', 'failed'];
for ($i = 0; $i < 400; $i++) $ins("INSERT INTO publications(tenant_id,brand_id,caption,format,platform,status,scheduled_at) VALUES(?,?,?,'feed','instagram',?,?)", [$t, $brands[$i % 3], "Publicació $i sobre tecnologia i cultura", $st[$i % 4], gmdate('Y-m-d H:i:s', strtotime('2026-12-01') + $i * 3600 * 7)]);
// 240 editable designs (real composer documents)
$brief = cd_brief(['platform' => 'instagram', 'piece' => 'educational', 'format' => 'carousel', 'headline' => 'Tres usos de la IA', 'points' => ['Resumeix correus.', 'Genera esborranys.', 'Classifica factures.'], 'cta' => 'Prova-ho', 'image_mode' => 'none', 'pack_style' => 'whiteboard']);
$doc = json_encode(cd_proposals($brief, ['kit' => ['colors' => ['#233c35', '#c69b61', '#f4efe5'], 'heading_font' => 'impact', 'body_font' => 'modern', 'logo' => null, 'handle' => '', 'configured' => true], 'brand' => ['name' => 'x', 'context' => ''], 'engine' => false, 'variation' => 1])[0]['document']);
for ($i = 0; $i < 240; $i++) {
    $b = $ins('INSERT INTO design_briefs(tenant_id,brand_id,user_id,brief) VALUES(?,?,?,?)', [$t, $brands[$i % 3], $uid, json_encode(['headline' => "Disseny $i"])]);
    $ins('INSERT INTO design_proposals(brief_id,tenant_id,position,concept,document,meta) VALUES(?,?,?,?,?,?)', [$b, $t, 0, 'whiteboard', $doc, json_encode(['name' => "Proposta $i", 'quality' => ['score' => 90, 'errors' => 0]])]);
}
// 60 production orders with 4 items each
for ($o = 0; $o < 60; $o++) {
    $order = $ins("INSERT INTO production_orders(tenant_id,brand_id,user_id,request,language,plan,status) VALUES(?,?,?,?,'ca','{}','completed')", [$t, $brands[$o % 3], $uid, "Encàrrec $o"]);
    for ($k = 0; $k < 4; $k++) $ins("INSERT INTO production_items(order_id,tenant_id,brand_id,position,kind,spec,status) VALUES(?,?,?,?,'image',?,'review')", [$order, $t, $brands[$o % 3], $k, json_encode(['title' => "Peça $o.$k", 'social_caption' => 'Text de prova', 'auto_proposal' => true])]);
}
$db->commit();
$c = new HttpClient($env); $c->login('perf@example.test', $pw);
$pages = ['home.php', 'proposals.php', 'proposals.php?templates=1', 'contents.php', 'publications.php', 'calendar.php', 'resources.php', 'brand.php', 'design.php'];
$questions = static fn(): int => (int)$db->query("SHOW GLOBAL STATUS LIKE 'Questions'")->fetch(PDO::FETCH_NUM)[1];
$rows = [];
foreach ($pages as $p) {
    $c->get($p); // warm opcache and session
    $times = []; $queries = [];
    for ($i = 0; $i < 5; $i++) {
        $q0 = $questions(); $t0 = hrtime(true);
        $r = $c->get($p);
        $times[] = (hrtime(true) - $t0) / 1e6; $queries[] = $questions() - $q0 - 1;
    }
    sort($times); sort($queries);
    $rows[$p] = ['status' => $r['status'], 'ms' => round($times[2], 1), 'queries' => $queries[2], 'kb' => round(strlen($r['body']) / 1024, 1)];
}
$env->stop();
if (in_array('--json', $argv, true)) { echo json_encode($rows, JSON_PRETTY_PRINT)."\n"; exit; }
printf("%-28s %6s %9s %8s %8s\n", 'page', 'status', 'median ms', 'queries', 'KB');
foreach ($rows as $p => $r) printf("%-28s %6d %9.1f %8d %8.1f\n", $p, $r['status'], $r['ms'], $r['queries'], $r['kb']);
