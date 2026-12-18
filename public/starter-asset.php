<?php
declare(strict_types=1);
// Shared starter library files: platform-owned, identical for every client, only for signed-in users.
require __DIR__.'/../src/core.php';
require_once __DIR__.'/../src/StarterLibrary.php';
session_boot();
$db = db();
$ctx=auth_context($db);if (!$ctx) { http_response_code(403); exit; }
session_write_close();
$s = $db->prepare("SELECT * FROM starter_assets WHERE id=? AND status='accepted'");
$s->execute([(int)($_GET['id'] ?? 0)]);
$a = $s->fetch();
// Completed proposal media and its own preview shots remain available. Raw reusable catalogue assets do not.
if($a && !auth_can_view_starter_asset($ctx,$a)){http_response_code(403);exit;}

try { $path = $a ? starter_library_path($a) : ''; } catch (RuntimeException) { $path = ''; }
if (!$a || !is_file($path)) { http_response_code(404); exit; }
if (isset($_GET['thumb'])) { require_once __DIR__.'/../src/LibraryIntelligence.php'; if (library_send_thumbnail($path, (string)$a['sha256'], (string)$a['mime'], (int)$_GET['thumb'])) exit; if($a['mime']==='video/mp4'){http_response_code(404);exit;} }
$etag = '"'.$a['sha256'].'"';
header('Content-Type: '.$a['mime']);
if($a['mime']==='video/mp4'){require_once __DIR__.'/../src/MediaStream.php';header('Content-Disposition: '.media_mp4_disposition('video-'.$a['id'],isset($_GET['download'])));}
header('X-Content-Type-Options: nosniff');
header("Content-Security-Policy: default-src 'none'; sandbox");
header('Cache-Control: private, max-age=604800, immutable');
header('ETag: '.$etag);
header('Accept-Ranges: bytes');
if (($_SERVER['HTTP_IF_NONE_MATCH'] ?? '') === $etag) { http_response_code(304); exit; }
$size = (int)filesize($path); $start = 0; $end = $size - 1;
if (preg_match('/^bytes=(\d*)-(\d*)$/D', (string)($_SERVER['HTTP_RANGE'] ?? ''), $m) && ($m[1] !== '' || $m[2] !== '')) {
    if ($m[1] === '') { $start = max(0, $size - (int)$m[2]); } else { $start = (int)$m[1]; if ($m[2] !== '') $end = min($end, (int)$m[2]); }
    if ($start > $end || $start >= $size) { http_response_code(416); header('Content-Range: bytes */'.$size); exit; }
    http_response_code(206);
    header("Content-Range: bytes $start-$end/$size");
}
header('Content-Length: '.($end - $start + 1));
$f = fopen($path, 'rb'); fseek($f, $start); $left = $end - $start + 1;
while ($left > 0 && !feof($f)) { $chunk = fread($f, min(262144, $left)); echo $chunk; $left -= strlen($chunk); }
fclose($f);
