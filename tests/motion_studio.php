<?php
declare(strict_types=1);
// Animated pieces: narrative, structural variety, real movement, a legible first frame and editable scenes.
require __DIR__.'/../src/core.php';
require_once __DIR__.'/../src/MotionStudio.php';
require_once __DIR__.'/../src/StoryProposals.php';
function motion_ok(bool $v, string $m): void { static $n = 0; if (!$v) throw new RuntimeException('Motion: '.$m); $GLOBALS['motion_checks'] = ++$n; }
$dir = sys_get_temp_dir().'/motion-test-'.getmypid(); mkdir($dir, 0700);
try {
    $photo = "$dir/photo.png"; $im = imagecreatetruecolor(1080, 1920);
    for ($y = 0; $y < 1920; $y += 40) imagefilledrectangle($im, 0, $y, 1080, $y + 39, imagecolorallocate($im, 70 + intdiv($y, 16), 110, 90));
    imagefilledellipse($im, 540, 1250, 620, 620, imagecolorallocate($im, 225, 190, 120)); imagepng($im, $photo); imagedestroy($im);
    $resolve = static fn(array $l) => $l['resource'] === 9 ? $photo : null;
    $kit = ['name' => 'Taller Nord', 'colors' => ['#1f3b4d', '#e07a3f', '#f4ede1'], 'heading_font' => 'modern', 'body_font' => 'modern', 'logo' => 0];
    $kit['visual'] = brand_visual_system(['id' => 0, 'name' => $kit['name'], 'context' => 'Taller de bicicletas'], ['tone' => 'cercano'], $kit);

    $script = motion_script('Tu bici te avisa antes de romperse', 'Un ruido al pedalear suele ser la cadena. Límpiala y engrásala una vez al mes.', 'Pide cita', $kit['name']);
    motion_ok($script[0]['role'] === 'hook' && end($script)['role'] === 'close' && count($script) >= 3, 'opens with a hook, develops and closes');
    foreach ($script as $s) motion_ok(trim($s['text']) !== '' && !str_ends_with($s['text'], '…'), 'whole sentences only');
    $board = motion_storyboard($script, $kit, 'instagram', 'story', 'test', [9], $resolve);
    motion_ok($board !== null && count($board['scenes']) === count($script) && count($board['transitions']) === count($script) - 1, 'one designed scene per beat');
    $families = array_column($board['scenes'], 'family');
    for ($i = 1; $i < count($families); $i++) motion_ok($families[$i] !== $families[$i - 1], 'consecutive scenes do not repeat structure: '.implode(',', $families));
    foreach ($board['scenes'] as $s) motion_ok($s['document']['format'] === 'story' && in_array('headline', array_column($s['document']['pages'][0]['layers'], 'name'), true), 'editable vertical scene');

    $n = 0; $edit = motion_editor_scenes(array_column($board['scenes'], 'document'), array_map(static fn($s) => ['duration' => $s['seconds'], 'asset' => 0], $board['scenes']), $resolve, static function (string $bytes, string $name) use (&$n): int { motion_ok((getimagesizefromstring($bytes)['mime'] ?? '') === 'image/jpeg' && $name !== '', 'scene background'); return 100 + ++$n; });
    motion_ok(array_column($edit, 'text') === array_column($board['scenes'], 'text') && array_column($edit, 'asset') === range(101, 100 + count($edit)), 'the editor keeps the text of each scene editable');

    // One scene is enough to prove motion; the joined piece is covered by the production test.
    $hook = $board['scenes'][0]; $hook['seconds'] = 1.6; $file = "$dir/hook.mp4";
    motion_scene_render('/usr/bin/ffmpeg', $hook, $kit['visual'], $resolve, $dir, $file);
    $frame = static function (string $at) use ($file, $dir): GdImage { exec('/usr/bin/ffmpeg -loglevel error -y -ss '.$at.' -i '.escapeshellarg($file).' -frames:v 1 -vf scale=108:-1 '.escapeshellarg("$dir/f.png"), $o, $c); if ($c) throw new RuntimeException('frame'); return imagecreatefrompng("$dir/f.png"); };
    $diff = static function (GdImage $a, GdImage $b): float { $d = 0; $k = 0; for ($y = 0; $y < imagesy($a); $y += 3) for ($x = 0; $x < imagesx($a); $x += 3) { $p = imagecolorat($a, $x, $y); $q = imagecolorat($b, $x, $y); $d += abs(($p >> 8 & 255) - ($q >> 8 & 255)); $k++; } return $d / $k; };
    $first = $frame('0'); $mid = $frame('0.8'); $end = $frame('1.45');
    motion_ok($diff($first, $mid) > .5, 'the scene moves'); motion_ok($diff($mid, $end) > .05, 'and stays alive while it is read');
    $exact = imagescale((new DesignRenderer($resolve))->page($hook['document'], 0, 1080, 1), 108);
    motion_ok($diff($end, $exact) < 14, 'the animation settles on the design itself');

    foreach ([9, 0] as $resource) {
        $options = story_alternatives($kit, 'Abrimos también los sábados. Trae tu bici y la revisamos contigo.', $resource, $resolve);
        motion_ok(count($options) === 3 && count(array_unique(array_column($options, 'family'))) === 3, 'three distinct stories, resource '.$resource);
        foreach ($options as $o) foreach ($o['document']['pages'][0]['layers'] as $l) if ($l['type'] === 'text' && $l['name'] === 'headline') motion_ok($l['y'] >= 200 && $l['y'] + $l['h'] <= 1680, 'headline clear of the interface');
    }
    try { story_alternatives($kit, str_repeat('a', 181), 0, $resolve); motion_ok(false, 'length'); } catch (InvalidArgumentException) {}
} finally { exec('rm -rf '.escapeshellarg($dir)); }
echo 'Motion studio OK ('.$GLOBALS['motion_checks']." checks)\n";
