<?php
declare(strict_types=1);
// Shared starter library over HTTP: visible before any brand, files only for signed-in users,
// range requests for video, detail with provenance, and personalisation that reuses the file.
require __DIR__.'/lib.php';
require_once TEST_ROOT.'/src/StarterLibrary.php';
$db = test_db_fresh();
$A = test_tenant($db, 'Cliente A'); $B = test_tenant($db, 'Cliente B');
$pwA = http_user($db, $A, 'owner-a@example.test', 'owner');
$pwB = http_user($db, $B, 'owner-b@example.test', 'owner');
$pwRoot=http_user($db,$A,'root@example.test','owner',true);
$env = new HttpEnv($db);
$lib = $env->dir.'/assets/starter-library'; mkdir($lib, 0700, true);

// One photographic hero and its composed piece, as the build script would store them.
$add = function (string $concept, string $role, string $bytes, string $mime, array $extra = []) use ($db, $lib): int {
    $sha = hash('sha256', $bytes); $ext = $mime === 'video/mp4' ? 'mp4' : 'jpg';
    file_put_contents("$lib/$sha.$ext", $bytes);
    $db->prepare("INSERT INTO starter_assets(concept,role,page,variant,status,filename,mime,bytes,width,height,sha256,engine,model,license,prompt,seed,quality,provenance) VALUES(?,?,0,1,'accepted',?,?,?,1024,1280,?,?,?,?,?,?,?,?)")
        ->execute([$concept, $role, "$sha.$ext", $mime, strlen($bytes), $sha, 'Cloudflare Workers AI · FLUX.2 [klein] 4B', CF_KLEIN, 'Apache-2.0', 'test prompt', 42,
            json_encode(['score' => 9.1, 'summary' => 'ok']), json_encode($extra + ['ai_generated' => true])]);
    return (int)$db->lastInsertId();
};
$im = imagecreatetruecolor(1024, 1280); for ($i = 0; $i < 1280; $i += 8) imageline($im, 0, $i, 1023, $i, ($i * 7) % 255 * 0x10101); ob_start(); imagejpeg($im, null, 90); $jpg = (string)ob_get_clean();
$hero = $add('ig-cafe-ritual', 'hero', $jpg, 'image/jpeg');
$comp = $add('ig-cafe-ritual', 'composite', $jpg.' ', 'image/jpeg'); // distinct bytes
$video = $add('ig-team-behind', 'video', str_repeat('v', 5000), 'video/mp4');
$add('ig-team-behind', 'shot', $jpg.'  ', 'image/jpeg');

$guest = new HttpClient($env);
check($guest->get('starter-asset.php?id='.$hero)['status'] === 403, 'library files need a session');
$a = new HttpClient($env); $a->login('owner-a@example.test', $pwA);
// Legacy library pieces (not persisted model recipes) are editable examples, never finished proposals.
$r = $a->get('proposals.php');
check($r['status'] === 200 && !str_contains($r['body'], 'starter-asset.php?id='.$comp), 'finished gallery excludes legacy library examples');
$r = $a->get('proposals.php?templates=1&page=999'); // the page is clamped to the last one, where library examples follow the bundled templates
check($r['status'] === 200 && str_contains($r['body'], 'starter-asset.php?id='.$comp) && str_contains($r['body'], 'El ritual de cada mañana') && str_contains($r['body'], '>Ejemplo<'), 'templates show the library piece as an example before any brand');
check(str_contains($r['body'], 'Fotografía IA') && str_contains($r['body'], 'Montaje · imágenes IA') && !str_contains($r['body'], 'Vídeo con animación IA'), 'examples keep the AI photo and AI-image montage disclosure (no neural motion declared)');
check(str_contains($r['body'], 'starter-preview.php?id=01'), 'bundled templates stay available next to library examples');
$f = $a->get('starter-asset.php?id='.$hero);
check($f['status'] === 200 && $f['body'] === $jpg && str_contains($f['headers'], 'image/jpeg'), 'library file served intact');
$range = $a->request('GET', 'starter-asset.php?id='.$video);
check($range['status'] === 200 && strlen($range['body']) === 5000, 'video served');
check(str_contains(strtolower($range['headers']),'content-disposition: inline; filename="video-'.$video.'.mp4"'),'inline video names are MP4');
$download=$a->get('starter-asset.php?id='.$video.'&download=1');
check(str_contains(strtolower($download['headers']),'content-disposition: attachment; filename="video-'.$video.'.mp4"'),'explicit download names are MP4');
require_once TEST_ROOT.'/src/MediaStream.php';
check(str_contains(media_mp4_disposition('clip.m4v',true),'filename="clip.mp4"'),'legacy M4V name normalized for actual MP4');
$db->exec("UPDATE starter_assets SET status='rejected' WHERE id=$hero");
check($a->get('starter-asset.php?id='.$hero)['status'] === 404, 'rejected files are never served');
$db->exec("UPDATE starter_assets SET status='accepted' WHERE id=$hero");
$d = $a->get('starter.php?id=ig-cafe-ritual');
check($d['status'] === 200 && str_contains($d['body'], 'Generado con IA') && str_contains($d['body'], 'semilla 42') && str_contains($d['body'], 'Crear mi marca'), 'detail shows provenance and brand invitation');

// With a brand: personalisation copies the file into that brand (no generation) and opens the proposals.
$db->prepare('INSERT INTO brands(tenant_id,name,context) VALUES(?,?,?)')->execute([$A, 'Café Lluna', 'cafetería de especialidad']); $brand = (int)$db->lastInsertId();
$d = $a->get('starter.php?id=ig-cafe-ritual');
check(str_contains($d['body'], 'Adaptar a mi marca'), 'adapt offered once a brand exists');
$r = $a->post('starter-adapt.php', ['concept' => 'ig-cafe-ritual', 'brand' => (string)$brand]);
check($r['status'] === 302 && preg_match('/brief=(\d+)/', $r['headers'], $m), 'adaptation creates a brief: '.$r['status'].' '.substr(strip_tags($r['body']), 0, 200));
$res = $db->query("SELECT id,filename,source_provider,source_ref FROM brand_resources WHERE tenant_id=$A AND brand_id=$brand")->fetch();
check($res && $res['source_provider'] === 'starter' && $res['source_ref'] === 'starter:'.$hero && file_get_contents($env->dir.'/assets/'.$res['filename']) === $jpg, 'library photo copied into the brand intact');
$brief = json_decode((string)$db->query('SELECT brief FROM design_briefs WHERE id='.(int)$m[1])->fetchColumn(), true);
check($brief['photos'] === [(int)$res['id']] && $brief['headline'] === 'El ritual de cada mañana', 'brief uses the imported photo');
check((int)$db->query('SELECT COUNT(*) FROM image_jobs')->fetchColumn() === 0, 'no image generation queued');
$a->post('starter-adapt.php', ['concept' => 'ig-cafe-ritual', 'brand' => (string)$brand]);
check((int)$db->query("SELECT COUNT(*) FROM brand_resources WHERE brand_id=$brand AND source_provider='starter'")->fetchColumn() === 1, 'import is idempotent');

// Another tenant cannot adapt into a foreign brand.
$b = new HttpClient($env); $b->login('owner-b@example.test', $pwB);
$b->get('starter.php?id=ig-cafe-ritual');
$r = $b->post('starter-adapt.php', ['concept' => 'ig-cafe-ritual', 'brand' => (string)$brand]);
check($r['status'] === 422 && (int)$db->query("SELECT COUNT(*) FROM brand_resources WHERE tenant_id=$B")->fetchColumn() === 0, 'foreign brand refused');
// A missing physical file must not be advertised as a completed proposal.
$brokenPath=$lib.'/'.hash('sha256',$jpg.' ').'.jpg';unlink($brokenPath);
check(!in_array('ig-cafe-ritual',array_column(starter_library_entries($db,$A),'id'),true),'missing final asset excluded from proposal catalogue');
file_put_contents($brokenPath,$jpg.' ');
// Real MP4 through the shared importer, with the same AJAX contract used by the browser.
$root=new HttpClient($env);$root->login('root@example.test',$pwRoot);
$root->get('shared-library-upload.php');
require_once TEST_ROOT.'/src/MediaTools.php';
$clip=$env->dir.'/test-background.mp4';
media_ffmpeg('/usr/bin/ffmpeg',['-f','lavfi','-i','testsrc2=size=320x480:rate=24','-t','1','-an','-c:v','libx264','-pix_fmt','yuv420p','-movflags','+faststart',$clip],30);
$fields=['csrf'=>$root->csrf,'mode'=>'images','approve'=>'yes','category'=>'video','tags'=>'test, fondo'];
$files=['images[]'=>[$clip,'video/mp4','test-background.mp4']];
$uploaded=$root->request('POST','shared-library-upload.php',$fields,$files,['X-Studio-Upload: 1']);
$reply=json_decode($uploaded['body'],true);
check($uploaded['status']===200&&!empty($reply['ok'])&&count($reply['ids']??[])===1,'real MP4 import acknowledges stored resource: '.$uploaded['status'].' '.substr($uploaded['body'],0,200));
$id=(int)$reply['ids'][0];$row=$db->query('SELECT mime,duration_ms,provenance,filename,sha256 FROM starter_assets WHERE id='.$id)->fetch();
check($row&&$row['mime']==='video/mp4'&&(int)$row['duration_ms']>0&&in_array('background',json_decode($row['provenance'],true)['usage'],true),'imported clip can be reused as a video background');
$again=$root->request('POST','shared-library-upload.php',$fields,$files,['X-Studio-Upload: 1']);
check((json_decode($again['body'],true)['ids']??[])===[$id],'repeat upload returns same original without duplication');
$missing=$lib.'/'.basename(starter_library_path($row));unlink($missing);check(!is_file($missing),'simulate lost shared original');
$recovered=$root->request('POST','shared-library-upload.php',$fields,$files,['X-Studio-Upload: 1']);
check((json_decode($recovered['body'],true)['ids']??[])===[$id]&&is_file($missing)&&hash_file('sha256',$missing)===$row['sha256'],'re-upload restores exact missing bytes with same original id');
require_once TEST_ROOT.'/src/ResourceOrigin.php';
check(!resource_library_visible(['source_provider'=>'starter'],false)&&!resource_library_visible(['source_provider'=>'studio_shared'],false)&&!resource_library_visible(['source_provider'=>'starter'],true),'brand library excludes global working copies for every role');
check($a->get('resources.php?view=shared')['status']===403&&$a->get('starter-asset.php?id='.$id)['status']===403,'client cannot browse catalogue or fetch raw global original');
$global=$root->get('resources.php?view=shared');check($global['status']===200&&str_contains($global['body'],'Importados en esta instancia')&&str_contains($global['body'],'Archivos creativos de Studio'),'operator sees complete global asset inventory');
echo "HTTP starter library OK (".test_checks()." checks)\n";
