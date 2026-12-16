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

$db = test_db_fresh();
$work = sys_get_temp_dir().'/libint-'.bin2hex(random_bytes(3)); mkdir("$work/src/ambient/sub", 0700, true); mkdir("$work/src/no_bg");
$photo = static function (string $path, array $top, array $bottom): void { $i = imagecreatetruecolor(1080, 1350); for ($y = 0; $y < 1350; $y++) { $t = $y / 1350; imageline($i, 0, $y, 1079, $y, imagecolorallocate($i, (int)($top[0] + ($bottom[0] - $top[0]) * $t), (int)($top[1] + ($bottom[1] - $top[1]) * $t), (int)($top[2] + ($bottom[2] - $top[2]) * $t))); } imagepng($i, $path); };
$photo("$work/src/ambient/sub/platja_estiu.png", [120, 180, 235], [225, 200, 150]);
$photo("$work/src/ambient/bosc_tardor.png", [40, 80, 40], [120, 90, 40]);
copy("$work/src/ambient/bosc_tardor.png", "$work/src/ambient/sub/copia.png");
$m = imagecreatetruecolor(800, 800); imagesavealpha($m, true); imagealphablending($m, false); imagefill($m, 0, 0, imagecolorallocatealpha($m, 0, 0, 0, 127));
imagefilledrectangle($m, 100, 100, 700, 700, imagecolorallocate($m, 252, 252, 252)); imagealphablending($m, true); imagefilledellipse($m, 400, 400, 300, 300, imagecolorallocate($m, 200, 60, 40));
imagepng($m, "$work/src/no_bg/pilota.png");
$zip = new ZipArchive(); $zip->open("$work/pack.zip", ZipArchive::CREATE);
foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator("$work/src", FilesystemIterator::SKIP_DOTS)) as $f) $zip->addFile((string)$f, 'Mis fondos/'.substr((string)$f, strlen("$work/src") + 1));
$zip->addFromString('__MACOSX/._x.png', 'junk'); $zip->close();
mkdir("$work/import"); shared_upload_zip("$work/pack.zip", "$work/import"); $ids = reusable_background_import_pack($db, "$work/import"); shared_upload_cleanup("$work/import");
check(count(array_unique($ids)) === 3, 'raw ZIP with nested folders: 3 originals, the duplicate copy and macOS junk skipped');
$rows = reusable_background_rows($db);
$byTitle = []; foreach ($rows as $r) $byTitle[json_decode($r['provenance'], true)['display_title']] = $r;
check(isset($byTitle['platja estiu'], $byTitle['pilota']), 'titles from file names (complementary evidence only)');
check((json_decode($byTitle['pilota']['provenance'], true)['transparent'] ?? false) === true, 'transparent PNG detected');
$again = reusable_background_import_pack($db, (function () use ($work) { mkdir("$work/again"); shared_upload_zip("$work/pack.zip", "$work/again"); return "$work/again"; })());
check(count(reusable_background_rows($db)) === 3, 're-import does not duplicate');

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
        'concepts' => ['coffee'], 'ideas' => [['genre' => 'question', 'title' => '¿Café o té para empezar?', 'body' => 'Cuéntanos cómo empiezas tu mañana.']]], JSON_UNESCAPED_UNICODE);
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

// Derived clean cut-out; the original is untouched.
$origSha = hash_file('sha256', starter_library_path($byTitle['pilota']));
library_derive_batch($db, 5);
$derived = library_derived_rows($db);
check(isset($derived[(int)$byTitle['pilota']['id']]['cutout']), 'white matte removed into a derived cut-out');
check(hash_file('sha256', starter_library_path($byTitle['pilota'])) === $origSha, 'original kept byte for byte');
check(count(reusable_background_rows($db)) === 3, 'derived images are not listed as new originals');

// Editorial refresh: complete compositions in the catalogue, editable in a draft.
$made = library_editorial_refresh($db, 6);
check($made >= 2, "editorial proposals rendered ($made)");
$catalogue = library_editorial_catalogue($db);
check(count($catalogue) >= 2, 'proposals listed in the catalogue');
$key = array_key_first($catalogue);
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
$titles = array_map(static fn($c) => $c['title'], $catalogue);
check(!preg_grep('/\.png|_|IMG/i', $titles), 'no file names in proposal titles');

// Retire an original: its proposals are retired, files and drafts kept.
$before = (int)$db->query("SELECT COUNT(*) FROM starter_assets WHERE concept LIKE 'lib-%' AND status='accepted'")->fetchColumn();
library_shared_retire($db, [(int)$byTitle['platja estiu']['id']]);
library_editorial_refresh($db, 1);
$after = (int)$db->query("SELECT COUNT(*) FROM starter_assets WHERE concept LIKE 'lib-%' AND status='accepted'")->fetchColumn();
check($after < $before, 'proposals of a retired original leave the active catalogue');
check(is_file(starter_library_path($byTitle['platja estiu'])), 'retired original file kept');

// Shared view: counters, multilingual search, filters.
$view = library_shared_view($db, ['q' => 'pilota']);
check($view['stats']['total'] === 2 && $view['filtered'] >= 1, 'shared view counts available originals and finds by name');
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
