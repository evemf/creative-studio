<?php
declare(strict_types=1);
// Per-brand permissions inside one client workspace, through real HTTP requests:
// a user restricted to one brand neither sees nor uses the others, and gets the role granted on each brand.
require __DIR__.'/lib.php';
require_once __DIR__.'/../../src/BrandAccess.php';
$db = test_db_fresh(); $env = new HttpEnv($db);
$t = test_tenant($db, 'Agència'); $other = test_tenant($db, 'Altre client');
$pwOwner = http_user($db, $t, 'owner@agency.test');
$pwLim = http_user($db, $t, 'limited@agency.test', 'owner');   // workspace owner, but restricted below
$pwFree = http_user($db, $t, 'free@agency.test', 'editor');
$ins = static function (string $sql, array $a) use ($db): int { $db->prepare($sql)->execute($a); return (int)$db->lastInsertId(); };
$alpha = $ins('INSERT INTO brands(tenant_id,name,context) VALUES(?,?,?)', [$t, 'Marca Alfa', 'Alfa']);
$beta = $ins('INSERT INTO brands(tenant_id,name,context) VALUES(?,?,?)', [$t, 'Marca Beta', 'Beta']);
$foreign = $ins('INSERT INTO brands(tenant_id,name,context) VALUES(?,?,?)', [$other, 'Marca Aliena', 'x']);
$ins("INSERT INTO publications(tenant_id,brand_id,caption,format,platform,status,scheduled_at) VALUES(?,?,?,'feed','instagram','scheduled','2031-01-01 10:00:00')", [$t, $alpha, 'POST-ALFA']);
$ins("INSERT INTO publications(tenant_id,brand_id,caption,format,platform,status,scheduled_at) VALUES(?,?,?,'feed','instagram','scheduled','2031-01-02 10:00:00')", [$t, $beta, 'POST-BETA']);
$metricAlfa=$ins("INSERT INTO publications(tenant_id,brand_id,caption,format,platform,status) VALUES(?,?,?,'feed','instagram','published')",[$t,$alpha,'METRIC-ALFA']);
$metricBeta=$ins("INSERT INTO publications(tenant_id,brand_id,caption,format,platform,status) VALUES(?,?,?,'feed','facebook','published')",[$t,$beta,'METRIC-BETA']);
$metricForeign=$ins("INSERT INTO publications(tenant_id,brand_id,caption,format,platform,status) VALUES(?,?,?,'feed','tiktok','published')",[$other,$foreign,'METRIC-FOREIGN']);
foreach([$metricAlfa,$metricBeta,$metricForeign] as $id){
 $db->prepare("INSERT INTO metric_snapshots(publication_id,metric,day,value) VALUES(?,'views',UTC_DATE(),12)")->execute([$id]);
 $db->prepare("INSERT INTO publication_receipts(publication_id,remote_id) VALUES(?,?)")->execute([$id,(string)$id]);
}
$owner = (int)$db->query("SELECT id FROM users WHERE email='owner@agency.test'")->fetchColumn();
$limId = (int)$db->query("SELECT id FROM users WHERE email='limited@agency.test'")->fetchColumn();

// Grants are validated: brands of another client and the owner role are refused.
$refused = static function (callable $f): bool { try { $f(); return false; } catch (InvalidArgumentException) { return true; } };
check($refused(fn() => brand_access_set($db, $t, $limId, [$foreign => 'editor'], $owner)), 'cannot grant a brand of another client');
check($refused(fn() => brand_access_set($db, $t, $limId, [$alpha => 'owner'], $owner)), 'owner is not a per-brand role');
brand_access_set($db, $t, $limId, [$alpha => 'viewer'], $owner);

$lim = new HttpClient($env); $lim->login('limited@agency.test', $pwLim);
$free = new HttpClient($env); $free->login('free@agency.test', $pwFree);
// Visibility
foreach (['design.php', 'calendar.php', 'publications.php'] as $page) {
    $body = $lim->get($page)['body'];
    check(!str_contains($body, 'Marca Beta'), "restricted user does not see the other brand in $page");
}
$cal = $lim->get('publications.php?scope=all')['body'];
check(!str_contains($cal, 'POST-BETA'), 'restricted user does not see publications of other brands');
$result=$lim->get('overview.php');check($result['status']===200&&str_contains($result['body'],'METRIC-ALFA')&&str_contains($result['body'],'POST-ALFA'),'authorized analytics and scheduled post visible');
check(!str_contains($result['body'],'METRIC-BETA')&&!str_contains($result['body'],'POST-BETA')&&!str_contains($result['body'],'METRIC-FOREIGN'),'analytics and schedule isolated by brand and tenant');
check($lim->get('overview.php?brand='.$beta)['status']===403,'direct unauthorized analytics filter refused');
$full=$free->get('overview.php')['body'];check(str_contains($full,'METRIC-BETA')&&!str_contains($full,'METRIC-FOREIGN'),'unrestricted analytics within tenant only');
$activity=$lim->get('activity.php');$counts=json_decode($activity['body'],true)['publications']??[];check($activity['status']===200&&($counts['scheduled']??0)===1&&($counts['published']??0)===1,'office activity counts scoped to authorized brand');
$activity=$free->get('activity.php');$counts=json_decode($activity['body'],true)['publications']??[];check($activity['status']===200&&($counts['scheduled']??0)===2&&($counts['published']??0)===2,'office activity counts scoped to tenant');
$freeBody = $free->get('design.php')['body'];
check(str_contains($freeBody, 'Marca Alfa') && str_contains($freeBody, 'Marca Beta'), 'unrestricted user keeps every brand');
$blockedJob=$ins("INSERT INTO jobs(tenant_id,brand_id,brief,results,status) VALUES(?,?,?,'{}','manual')",[$t,$beta,'VIDEO-BETA']);
$blockedDraft=$ins("INSERT INTO publications(tenant_id,brand_id,caption,format,platform,status) VALUES(?,?,?,'feed','instagram','draft')",[$t,$beta,'DRAFT-BETA']);
foreach(['design.php?id='.$blockedDraft,'reel.php?id='.$blockedJob,'editor.php?id='.$blockedJob,'subtitles.php?id='.$blockedJob] as $route)check($lim->get($route)['status']===404,'direct unauthorized editor denied: '.$route);
check(!str_contains($lim->get('reel.php')['body'],'VIDEO-BETA'),'video studio hides unauthorized projects');
check(!str_contains($lim->get('design.php')['body'],'DRAFT-BETA'),'design studio hides unauthorized drafts');
// Direct access by id is refused before the page runs.
check($lim->get('brand.php?brand='.$beta)['status'] === 403, 'other brand refused by URL');
check($lim->post('publications.php', ['action' => 'create', 'brand' => (string)$beta, 'caption' => 'x'])['status'] === 403, 'other brand refused in forms');
check($lim->get('brand.php?brand=abc')['status'] === 403, 'malformed brand id refused for restricted users');
check($lim->get('brand.php?brand='.$alpha)['status'] === 200, 'granted brand is reachable');
// Role per brand: viewer on Alfa cannot edit it even though the workspace role is owner.
$r = $lim->post('brand.php', ['business' => '1', 'brand' => (string)$alpha, 'business_name' => 'Hack', 'business_context' => 'x']);
check($db->query('SELECT name FROM brands WHERE id='.$alpha)->fetchColumn() === 'Marca Alfa', 'viewer grant cannot modify the brand ('.$r['status'].')');
// Without a brand in the request a restricted user is at most an editor: no workspace administration.
check($lim->get('admin.php')['status'] === 403, 'restricted user never reaches platform admin');
// Upgrading the grant to admin allows editing the granted brand only.
brand_access_set($db, $t, $limId, [$alpha => 'admin'], $owner);
$lim2 = new HttpClient($env); $lim2->login('limited@agency.test', $pwLim);
$lim2->get('brand.php?brand='.$alpha.'&section=business');
$lim2->post('brand.php', ['business' => '1', 'brand' => (string)$alpha, 'business_name' => 'Alfa Renovada', 'business_context' => 'Context nou']);
check($db->query('SELECT name FROM brands WHERE id='.$alpha)->fetchColumn() === 'Alfa Renovada', 'admin grant can edit its brand');
// Clearing the grants restores full access.
brand_access_set($db, $t, $limId, [], $owner);
$lim3 = new HttpClient($env); $lim3->login('limited@agency.test', $pwLim);
check(str_contains($lim3->get('design.php')['body'], 'Marca Beta'), 'clearing grants restores the whole workspace');
check((int)$db->query("SELECT COUNT(*) FROM audit_log WHERE action='user.brand_access'")->fetchColumn() === 3, 'grant changes are audited');
$env->stop();
echo "HTTP brand access OK ({$GLOBALS['__checks']} checks)\n";
