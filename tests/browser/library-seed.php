<?php
declare(strict_types=1);
// Browser fixture: a small shared pack imported through the real importer, then one offline library-agent pass.
require __DIR__.'/../../src/core.php';
require_once __DIR__.'/../../src/SharedLibraryUpload.php';
require_once __DIR__.'/../../src/LibraryAgent.php';
$db = db();
$root = sys_get_temp_dir().'/studio-libseed-'.bin2hex(random_bytes(3));
$dir = $root.'/src'; foreach (['ambient', 'no_bg', 'sequencies_visuals'] as $d) mkdir("$dir/$d", 0700, true);
$beach = imagecreatetruecolor(1080, 1350);
for ($y = 0; $y < 1350; $y++) { $t = $y / 1350; $c = $t < 0.55 ? [(int)(120 + 80 * $t), (int)(180 + 40 * $t), 235] : [(int)(225 - 20 * $t), (int)(200 - 20 * $t), (int)(150 - 10 * $t)]; imageline($beach, 0, $y, 1079, $y, imagecolorallocate($beach, ...$c)); }
imagefilledellipse($beach, 800, 300, 160, 160, imagecolorallocate($beach, 255, 236, 170));
imagepng($beach, "$dir/ambient/platja_estiu.png");
$sign = imagecreatetruecolor(900, 1100); imagesavealpha($sign, true); imagealphablending($sign, false); imagefill($sign, 0, 0, imagecolorallocatealpha($sign, 0, 0, 0, 127)); imagealphablending($sign, true);
imagefilledrectangle($sign, 420, 500, 480, 1100, imagecolorallocate($sign, 196, 150, 90)); imagefilledrectangle($sign, 120, 80, 780, 520, imagecolorallocate($sign, 246, 244, 238));
imagepng($sign, "$dir/no_bg/cartel_blanc.png");
foreach ([1 => 60, 2 => 120, 3 => 200] as $n => $r) { $im = imagecreatetruecolor(800, 800); imagesavealpha($im, true); imagealphablending($im, false); imagefill($im, 0, 0, imagecolorallocatealpha($im, 0, 0, 0, 127)); imagealphablending($im, true);
    imagefilledrectangle($im, 395, 800 - 2 * $r - 140, 405, 700, imagecolorallocate($im, 70, 130, 60)); imagefilledellipse($im, 400, 800 - 2 * $r - 140, $r, $r, imagecolorallocate($im, 240, 190, 40)); imagefilledellipse($im, 400, 720, 300, 80, imagecolorallocate($im, 90, 60, 40));
    imagepng($im, "$dir/sequencies_visuals/seq_girasol_$n.png"); }
$zip = new ZipArchive(); $zip->open("$root/pack.zip", ZipArchive::CREATE);
foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS)) as $f) $zip->addFile((string)$f, 'backgrounds/'.substr((string)$f, strlen($dir) + 1));
$zip->close();
$work = $root.'/work'; mkdir($work);
shared_upload_zip("$root/pack.zip", $work);
$ids = reusable_background_import_pack($db, $work);
shared_upload_cleanup($work);
// Offline: no vision provider configured, so only pixel analysis, derivation and composition run.
$out = library_agent_tick($db, studio_config() + ['allow_api' => false], 0, 8);
echo 'Library seed: ', count($ids), ' originals · ', json_encode($out), "\n";
