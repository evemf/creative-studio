<?php
declare(strict_types=1);
/**
 * Library agent on a real MariaDB: raw ZIP import (any folder structure, duplicates skipped, originals kept),
 * pixel analysis, private cataloguing only through the platform's own Ollama (never an external provider),
 * tenant-scoped patches, derived cut-outs, editorial refresh into the catalogue, draft import of an editable
 * document, retirement without deleting files, shared view filters and office activity.
 */
require __DIR__.'/bootstrap.php';
require_once TEST_ROOT.'/src/SharedLibraryUpload.php';
require_once TEST_ROOT.'/src/LibraryCatalog.php';
require_once TEST_ROOT.'/src/LibraryAgent.php';
require_once TEST_ROOT.'/src/CatalogueDraft.php';
require_once TEST_ROOT.'/src/OfficeSnapshot.php';
require_once TEST_ROOT.'/src/AutoProposals.php';

$db = test_db_fresh();
$work = sys_get_temp_dir().'/libint-'.bin2hex(random_bytes(3)); mkdir("$work/src/ambient/sub", 0700, true); mkdir("$work/src/no_bg");
$photo = static function (string $path, array $top, array $bottom): void { $i = imagecreatetruecolor(1080, 1350); for ($y = 0; $y < 1350; $y++) { $t = $y / 1350; imageline($i, 0, $y, 1079, $y, imagecolorallocate($i, (int)($top[0] + ($bottom[0] - $top[0]) * $t), (int)($top[1] + ($bottom[1] - $top[1]) * $t), (int)($top[2] + ($bottom[2] - $top[2]) * $t))); } imagepng($i, $path); };
$photo("$work/src/ambient/sub/platja_estiu.png", [120, 180, 235], [225, 200, 150]);
$photo("$work/src/ambient/bosc_tardor.png", [40, 80, 40], [120, 90, 40]);
copy("$work/src/ambient/bosc_tardor.png", "$work/src/ambient/sub/copia.png");
$m = imagecreatetruecolor(800, 800); imagesavealpha($m, true); imagealphablending($m, false); imagefill($m, 0, 0, imagecolorallocatealpha($m, 0, 0, 0, 127));
imagefilledrectangle($m, 100, 100, 700, 700, imagecolorallocate($m, 252, 252, 252)); imagealphablending($m, true); imagefilledellipse($m, 400, 400, 300, 300, imagecolorallocate($m, 200, 60, 40));
imagepng($m, "$work/src/no_bg/pilota.png");
mkdir("$work/src/video"); exec('ffmpeg -nostdin -loglevel error -y -f lavfi -i "gradients=s=540x960:d=4:speed=0.02" -pix_fmt yuv420p -c:v libx264 '.escapeshellarg("$work/src/video/fons_calma.mp4"));
$zip = new ZipArchive(); $zip->open("$work/pack.zip", ZipArchive::CREATE);
foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator("$work/src", FilesystemIterator::SKIP_DOTS)) as $f) $zip->addFile((string)$f, 'Mis fondos/'.substr((string)$f, strlen("$work/src") + 1));
$zip->addFromString('__MACOSX/._x.png', 'junk'); $zip->close();
mkdir("$work/import"); shared_upload_zip("$work/pack.zip", "$work/import"); $ids = reusable_background_import_pack($db, "$work/import"); shared_upload_cleanup("$work/import");
check(count(array_unique($ids)) === 4, 'raw ZIP with nested folders: 4 originals (one video), the duplicate copy and macOS junk skipped');
$rows = reusable_background_rows($db);
$byTitle = []; foreach ($rows as $r) $byTitle[json_decode($r['provenance'], true)['display_title']] = $r;
check(isset($byTitle['platja estiu'], $byTitle['pilota']), 'titles from file names (complementary evidence only)');
check((json_decode($byTitle['pilota']['provenance'], true)['transparent'] ?? false) === true, 'transparent PNG detected');
$again = reusable_background_import_pack($db, (function () use ($work) { mkdir("$work/again"); shared_upload_zip("$work/pack.zip", "$work/again"); return "$work/again"; })());
check(count(reusable_background_rows($db)) === 4, 're-import does not duplicate');

// Two clients with private resources.
$t1 = test_tenant($db, 'Cliente uno'); $t2 = test_tenant($db, 'Cliente dos');
$brands = [];
foreach ([$t1, $t2] as $t) { $db->prepare('INSERT INTO brands(tenant_id,name,context) VALUES(?,?,?)')->execute([$t, 'Marca '.$t, '']); $brands[$t] = (int)$db->lastInsertId(); }
$cfg = studio_config() + ['ollama_url' => 'http://127.0.0.1:11999', 'ollama_owned_hardware_confirmed' => true, 'allow_api' => true];
@mkdir(asset_root(), 0700, true);
foreach ([$t1, $t2] as $t) { $name = bin2hex(random_bytes(24)); $photo(asset_root().'/'.$name, [200, 120, 60], [60, 30, 20]);
    $db->prepare('INSERT INTO brand_resources(tenant_id,brand_id,filename,original_name,mime,bytes,provenance) VALUES(?,?,?,?,?,?,?)')->execute([$t, $brands[$t], $name, 'IMG_0001.png', 'image/png', filesize(asset_root().'/'.$name), '{}']); }

$calls = [];
$http = static function (string $method, string $url, array $headers, string $body, int $timeout) use (&$calls): array {
    $calls[] = $url;
    if (!str_starts_with($url, 'http://127.0.0.1:11999/')) return [500, '{}'];
    $j = json_encode(['description' => 'Taza de café sobre una mesa de madera con luz cálida.', 'tags' => ['café', 'taza'], 'tags_ca' => ['cafè', 'tassa'], 'tags_en' => ['coffee', 'cup'],
        'objects' => ['taza'], 'themes' => ['café'], 'setting' => 'interior', 'mood' => ['calma'], 'style' => 'fotografía', 'composition' => 'centrada', 'text_space' => ['top'], 'uses' => ['reflexión'],
        'actions'=>['verter leche'],'motion'=>['acercamiento de cámara'],'shot'=>'primer plano','concepts' => ['coffee'], 'ideas' => [['genre' => 'question', 'title' => '¿Café o té para empezar?', 'body' => 'Cuéntanos cómo empiezas tu mañana.']]], JSON_UNESCAPED_UNICODE);
    return [200, json_encode(['message' => ['content' => $j]])];
};
$out = resource_tag_batch($db, $cfg, 4, $http);
check($out['visual'] >= 5, 'pixel analysis for shared and private resources');
check(!array_filter($calls, static fn($u) => !str_starts_with($u, 'http://127.0.0.1:11999/')), 'private media only goes to the platform Ollama');
$q = $db->prepare('SELECT provenance FROM brand_resources WHERE tenant_id=?');
foreach ([$t1, $t2] as $t) { $q->execute([$t]); $p = json_decode((string)$q->fetchColumn(), true); check(($p['semantic']['status'] ?? '') === 'ready' && str_contains($p['semantic']['description'], 'café'), "private resource of tenant $t catalogued in its own row"); }
check(str_contains(library_private_search_text($p), 'coffee') && str_contains(library_private_search_text($p), 'cafe'), 'private search text is multilingual');
$shared = json_decode((string)$db->query("SELECT provenance FROM starter_assets WHERE id=".(int)$byTitle['platja estiu']['id'])->fetchColumn(), true);
check(($shared['semantic']['engine'] ?? '') === 'Ollama (servidor propio)', 'shared media without the free Cloudflare quota falls back to the platform Ollama, never a paid route');
check(is_array($shared['visual'] ?? null), 'shared resource keeps its pixel analysis');
$videoSemantic=json_decode((string)$db->query('SELECT provenance FROM starter_assets WHERE id='.(int)$byTitle['fons calma']['id'])->fetchColumn(),true)['semantic'];
check($videoSemantic['version']===RESOURCE_VIDEO_TAGGER_VERSION&&$videoSemantic['frames_analyzed']===3&&in_array('verter leche',$videoSemantic['actions'],true),'video catalogued from multiple frames with searchable actions');
check(str_contains(library_private_search_text(['semantic'=>$videoSemantic]),'verter leche'),'video action keywords indexed');
$view=library_shared_view($db,['q'=>'verter leche','type'=>'video']);check($view['filtered']===1,'shared video searchable by detected action');

// A shared original can be selected independently by both brands without moving the original.
$original=(int)$byTitle['platja estiu']['id'];
$copy1=starter_library_import($db,$t1,$brands[$t1],$original,0);$copy2=starter_library_import($db,$t2,$brands[$t2],$original,0);
check($copy1!==$copy2&&starter_library_import($db,$t1,$brands[$t1],$original,0)===$copy1,'global resource has independent idempotent private copies');
$q=$db->prepare('SELECT tenant_id,brand_id,provenance FROM brand_resources WHERE id=?');$q->execute([$copy2]);$copyRow=$q->fetch();check((int)$copyRow['tenant_id']===$t2&&(int)$copyRow['brand_id']===$brands[$t2]&&json_decode($copyRow['provenance'],true)['scope']==='private-copy','private copy retains correct scope');
expect(InvalidArgumentException::class,fn()=>starter_library_import($db,$t1,$brands[$t2],$original,0),'cannot import into another tenant brand');
// Derived clean cut-out; the original is untouched.
$origSha = hash_file('sha256', starter_library_path($byTitle['pilota']));
library_derive_batch($db, 5); library_derive_batch($db, 5);
$derived = library_derived_rows($db);
check(isset($derived[(int)$byTitle['pilota']['id']]['cutout']), 'white matte removed into a derived cut-out');
check(hash_file('sha256', starter_library_path($byTitle['pilota'])) === $origSha, 'original kept byte for byte');
check(count(reusable_background_rows($db)) === 4, 'derived images are not listed as new originals');
$videoRow = array_values(array_filter(reusable_background_rows($db), static fn($r) => $r['mime'] === 'video/mp4'))[0];
check(isset($derived[(int)$videoRow['id']]['poster']), 'video gets a reference frame');

// Editorial refresh uses persisted model response, not the fixed example bank.
check(library_editorial_refresh($db,20)===0,'no static proposals rendered before recipes exist');
foreach(library_recipe_targets(reusable_background_rows($db),$derived) as $signature=>$target){
 $isVideo=$target['layout']==='video';
 $raw=['recipes'=>[['genre'=>'reflection','title'=>$isVideo?'El valor de una pausa consciente':'Cómo separar lo urgente de lo importante','body'=>$isVideo?'Al terminar una tarea, reserva un instante para decidir qué merece tu atención después.':'Antes de empezar otra tarea, distingue las decisiones reversibles de los compromisos que requieren tiempo.','cta'=>'Revisa tu siguiente decisión.']]];
 $recipes=library_recipe_validate($raw,$target);
 check(count($recipes)===1,'model recipe fixture is admissible');
 $record=['signature'=>$signature,'version'=>LIBRARY_RECIPE_VERSION,'status'=>'ready','recipes'=>$recipes];
 if($isVideo)resource_tag_patch($db,'starter_assets',$target['anchor'],'editorial_recipes',$record); // compatibility with previous release
 else library_recipe_store($db,$target,0,$record);
}
$made = library_editorial_refresh($db, 20);
check($made >= 2, "editorial proposals rendered ($made)");
$catalogue = array_filter(library_editorial_catalogue($db),static fn($e)=>($e['editorial_origin']??'')==='model_recipe');
check(count($catalogue) >= 2, 'proposals listed in the catalogue');
$reels = array_keys(array_filter($catalogue, static fn($c) => $c['kind'] === 'reel'));
check(count($reels) >= 1, 'neutral video planned as a reel');
$reelEntry = array_values(array_filter(starter_library_entries($db, $t1), static fn($e) => $e['id'] === $reels[0]))[0] ?? null;
check($reelEntry && $reelEntry['mime'] === 'video/mp4' && $reelEntry['poster'], 'reel in the catalogue with MP4 and poster');
$vrow = $db->query("SELECT * FROM starter_assets WHERE concept=".$db->quote($reels[0])." AND role='video' AND status='accepted'")->fetch();
exec('ffmpeg -nostdin -hide_banner -i '.escapeshellarg(starter_library_path($vrow)).' 2>&1', $probe);
check((bool)preg_grep('/Video: h264.*1080x1920/', $probe) && (int)$vrow['duration_ms'] >= 7000, 'reel is 1080×1920 H.264 of at least 7 s');
$reelDraft = catalogue_prepare_draft($db, $t1, $brands[$t1], 0, 'starter', $reels[0], 'instagram');
$q = $db->prepare('SELECT mime FROM publication_assets WHERE publication_id=? AND tenant_id=?'); $q->execute([$reelDraft, $t1]);
check($q->fetchColumn() === 'video/mp4', 'reel draft carries the video');
$key = array_key_first(array_filter($catalogue, static fn($c) => $c['kind'] !== 'reel'));
$entries = array_values(array_filter(starter_library_entries($db, $t1), static fn($e) => $e['id'] === $key));
check(count($entries) === 1, 'proposal visible to client one');
$entries2 = array_values(array_filter(starter_library_entries($db, $t2), static fn($e) => $e['id'] === $key));
check(count($entries2) === 1, 'generic proposal visible to client two without brands configured');
$src = catalogue_draft_source($db, $t1, 'starter', $key);
$doc = $src['editable_document'] ?? null;
check(is_array($doc) && !empty($doc['pages']), 'draft source carries the editable document');
$types = array_count_values(array_map(static fn($l) => $l['type'], array_merge(...array_map(static fn($p) => $p['layers'], $doc['pages']))));
check(($types['text'] ?? 0) >= 2 && ($types['image'] ?? 0) >= 1, 'text and image layers stay independent');
// A derived cut-out proposal also imports (its image layers are allowed in drafts).
$pub = catalogue_prepare_draft($db, $t1, $brands[$t1], 0, 'starter', $key, 'instagram');
$q = $db->prepare('SELECT document FROM studio_documents WHERE publication_id=? AND tenant_id=?'); $q->execute([$pub, $t1]);
$draftDoc = json_decode((string)$q->fetchColumn(), true);
check(is_array($draftDoc) && count(array_filter(array_merge(...array_map(static fn($p) => $p['layers'], $draftDoc['pages'])), static fn($l) => $l['type'] === 'text')) >= 2, 'client draft keeps the layered document');
$q->execute([$pub, $t2]); check($q->fetchColumn() === false, 'draft invisible to the other client');
// Brand identity: client one has a kit (logo, accent, fonts); its copy is adapted, client two keeps the generic one.
$logo = imagecreatetruecolor(400, 400); imagesavealpha($logo, true); imagealphablending($logo, false); imagefill($logo, 0, 0, imagecolorallocatealpha($logo, 0, 0, 0, 127)); imagealphablending($logo, true);
imagefilledellipse($logo, 200, 200, 360, 360, imagecolorallocate($logo, 214, 40, 90)); $lname = bin2hex(random_bytes(24)); imagepng($logo, asset_root().'/'.$lname);
$db->prepare("INSERT INTO brand_resources(tenant_id,brand_id,filename,original_name,mime,bytes,provenance) VALUES(?,?,?,?,?,?,'{}')")->execute([$t1, $brands[$t1], $lname, 'logo.png', 'image/png', filesize(asset_root().'/'.$lname)]);
$logoId = (int)$db->lastInsertId();
$db->prepare('INSERT INTO brand_kits(tenant_id,brand_id,colors,heading_font,body_font,logo_resource_id,handle) VALUES(?,?,?,?,?,?,?)')->execute([$t1, $brands[$t1], json_encode(['#1b1b1b', '#d6285a', '#ffffff']), 'classic', 'rounded', $logoId, '@marca']);
$pubB = catalogue_prepare_draft($db, $t1, $brands[$t1], 0, 'starter', $key, 'facebook');
$q = $db->prepare('SELECT document FROM studio_documents WHERE publication_id=? AND tenant_id=?'); $q->execute([$pubB, $t1]);
$bdoc = json_decode((string)$q->fetchColumn(), true); $blayers = array_merge(...array_map(static fn($p) => $p['layers'], $bdoc['pages']));
$logoLayers = array_filter($blayers, static fn($l) => ($l['name'] ?? '') === 'logo-marca' && (int)$l['resource'] === $logoId);
$branded = $logoLayers || array_filter($blayers, static fn($l) => in_array($l['font'] ?? '', ['classic', 'rounded'], true)) || array_filter($blayers, static fn($l) => strtolower($l['color'] ?? '') === '#d6285a');
check((bool)$branded, 'brand identity applied to the client copy (logo, fonts or accent)');
check(design_quality($bdoc, design_media_resolver($db, $t1, $brands[$t1]))['errors'] === 0, 'branded copy keeps quality');
$beforePreview=(int)$db->query('SELECT COUNT(*) FROM brand_resources')->fetchColumn();
$genericDoc=library_editorial_destination($db,$key,'facebook');
[$previewDoc,$previewResolver]=library_editorial_brand_preview($db,$t1,$brands[$t1],$genericDoc);
$previewLayers=array_merge(...array_column($previewDoc['pages'],'layers'));
foreach($previewLayers as $layer)if(($layer['name']??'')==='logo-marca')check($previewResolver($layer)===asset_root().'/'.$lname,'preview resolves the actual logo from the selected brand');
check(design_quality($previewDoc,$previewResolver)['errors']===0,'branded preview keeps quality');
check((int)$db->query('SELECT COUNT(*) FROM brand_resources')->fetchColumn()===$beforePreview,'preview does not copy files to brand library');
try{library_editorial_brand_preview($db,$t2,$brands[$t1],$genericDoc);check(false,'foreign preview refused');}catch(InvalidArgumentException $e){check(true,'foreign preview refused');}
$pubC = catalogue_prepare_draft($db, $t2, $brands[$t2], 0, 'starter', $key, 'facebook');
$q->execute([$pubC, $t2]); $cdoc = json_decode((string)$q->fetchColumn(), true);
check(!array_filter(array_merge(...array_map(static fn($p) => $p['layers'], $cdoc['pages'])), static fn($l) => ($l['name'] ?? '') === 'logo-marca'), 'other client never receives that logo');
$titles = array_map(static fn($c) => $c['title'], $catalogue);
check(!preg_grep('/\.png|_|IMG/i', $titles), 'no file names in proposal titles');

// An explicit editorial request uses the independent recipe store, without modifying original metadata.
$operatorTenant=test_tenant($db,'Operador editorial');
$db->prepare("INSERT INTO users(tenant_id,email,password,role,platform_admin) VALUES(?,?,?,?,1)")->execute([$operatorTenant,'editorial@operator.test',password_hash('test',PASSWORD_DEFAULT),'owner']);
$operator=(int)$db->lastInsertId();
$originalsBefore=array_column(reusable_background_rows($db),'provenance','id');
$request=auto_catalogue_generate($db,$operator,'post','mixed','ca','cafè','instagram','library');
$batchQuery=$db->prepare('SELECT * FROM auto_proposal_batches WHERE id=?');$batchQuery->execute([$request['batch']]);$batch=$batchQuery->fetch();
check($batch['mode']==='auto'&&$batch['content_language']==='ca','shared library request retains explicit format and language');
$generated=0;
$generate=static function(array $target)use(&$generated):array{
 $generated++;
 check($target['brief']==='cafè'&&$target['language']==='ca'&&$target['requested_kind']==='post','model receives intent independently from visual metadata');
 return library_recipe_validate(['recipes'=>[['genre'=>'reflection','title'=>'Una pausa per revisar les prioritats','body'=>'Quan acabes el cafè, pren un moment per distingir allò que pots decidir ara del que necessita més informació.','cta'=>'Revisa la teva pròxima decisió.']]],$target);
};
library_recipe_batch($db,$cfg,$batch,$generate);
check($generated===1,'manual library generation invokes the model once');
check(array_column(reusable_background_rows($db),'provenance','id')===$originalsBefore,'manual editorial generation does not mutate original resource metadata');
$stored=library_recipe_records($db);$manual=[];
foreach($stored as $signature=>$groups)if(isset($groups[$request['batch']]))$manual=$groups[$request['batch']]['recipes'];
check(count($manual)===1&&$manual[0]['lang']==='ca'&&$manual[0]['requested_kind']==='post','independent recipe persisted in Catalan with explicit format');
$afterManual=library_editorial_catalogue($db);
check((bool)array_filter($afterManual,static fn($e)=>$e['title']==='Una pausa per revisar les prioritats'&&$e['kind']==='post'&&$e['language']==='ca'),'new editorial plan projects to the catalogue with its requested format and language');
$batchQuery->execute([$request['batch']]);check($batchQuery->fetch()['status']==='completed','processed library request reports completion of recipes');
check((int)$db->query('SELECT COUNT(*) FROM spend_operations')->fetchColumn()===0,'library generation has no paid spend authorization');
$targets=library_recipe_targets(reusable_background_rows($db),library_derived_rows($db));
check(!library_recipe_rank($targets,'reel','xyzunrelatedtopic',$stored),'unrelated footage not used for an explicit topic');
// Retire an original: its proposals are retired, files and drafts kept.
$before = (int)$db->query("SELECT COUNT(*) FROM starter_assets WHERE concept LIKE 'lib-%' AND status='accepted'")->fetchColumn();
library_shared_retire($db, [(int)$byTitle['platja estiu']['id']]);
library_editorial_refresh($db, 1);
$after = (int)$db->query("SELECT COUNT(*) FROM starter_assets WHERE concept LIKE 'lib-%' AND status='accepted'")->fetchColumn();
check($after < $before, 'proposals of a retired original leave the active catalogue');
check(is_file(starter_library_path($byTitle['platja estiu'])), 'retired original file kept');

// Shared view: counters, multilingual search, filters.
$view = library_shared_view($db, ['q' => 'pilota']);
check($view['stats']['total'] === 3 && $view['filtered'] >= 1, 'shared view counts available originals and finds by name');
$view = library_shared_view($db, ['type' => 'transparent']);
check($view['filtered'] === 1, 'type filter');
library_shared_update($db, (int)$byTitle['pilota']['id'], ['add_tags' => 'deporte, fútbol', 'category' => 'no_bg'], 1);
$p = json_decode((string)$db->query('SELECT provenance FROM starter_assets WHERE id='.(int)$byTitle['pilota']['id'])->fetchColumn(), true);
check(in_array('fútbol', $p['tags'], true) && isset($p['visual']), 'metadata edit keeps analysis');

// Office: library activity visible; private activity of one client is not shown to the other.
library_agent_log($db, $t2, 'analyze', 'private:1', 'done', 'Secreto del cliente dos');
$s1 = office_snapshot($db, $t1);
$details = implode(' ', array_map(static fn($i) => $i['title'], array_filter($s1['production']['items'], static fn($i) => ($i['kind'] ?? '') === 'library')));
check(str_contains($details, 'Componer propuesta'), 'office shows the library agent work');
check(!str_contains($details, 'Secreto del cliente dos'), 'office isolates private activity between clients');
exec('rm -rf '.escapeshellarg($work));
echo 'Library agent integration: ', test_checks(), " checks passed\n";
