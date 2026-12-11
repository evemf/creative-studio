<?php
declare(strict_types=1);
// Starter library catalogue, licence policy for autonomous selection and visual QA helpers (no network, no DB).
require __DIR__.'/../src/StarterLibrary.php';
require_once __DIR__.'/../src/StockSelection.php';
$fail = static function (string $m) { fwrite(STDERR, "FAIL: $m\n"); exit(1); };

// Catalogue covers every network, format and editorial goal requested.
$cat = starter_library_catalog();
$platforms = array_unique(array_column($cat, 'platform')); sort($platforms);
if ($platforms !== ['facebook', 'instagram', 'linkedin', 'tiktok']) $fail('platforms');
foreach (['post', 'story', 'carousel', 'reel'] as $k) if (!in_array($k, array_column($cat, 'kind'), true)) $fail("kind $k");
foreach (['comercial', 'educativo', 'informativo', 'entretenimiento', 'branding', 'merchandising', 'packaging'] as $g) if (!in_array($g, array_column($cat, 'goal'), true)) $fail("goal $g");
foreach (['photo', 'illustration', 'mockup'] as $s) if (!in_array($s, array_column($cat, 'style'), true)) $fail("style $s");
foreach ($cat as $id => $c) {
    if (!preg_match('/^[a-z]{2}-[a-z0-9-]+$/D', $id)) $fail("id $id");
    if ($c['kind'] === 'reel' && (count($c['shots'] ?? []) < 2 || count($c['shots']) !== count($c['lines'] ?? []))) $fail("reel $id shots/lines");
    if ($c['kind'] !== 'reel' && !str_contains($c['prompt'], 'No text')) $fail("prompt $id must forbid text");
    if ($c['kind'] !== 'reel') cd_brief(['platform' => $c['platform'], 'piece' => $c['piece'], 'format' => $c['format'], 'headline' => $c['headline'], 'points' => $c['points'] ?? [], 'body' => $c['body'] ?? '']);
}
// Seeds: reproducible per concept/variant, different across variants.
if (starter_library_seed('a', 1, 0) !== starter_library_seed('a', 1, 0) || starter_library_seed('a', 1, 0) === starter_library_seed('a', 2, 0)) $fail('seed');
echo "Starter catalogue OK (".count($cat)." concepts)\n";

// Automatic publishing preparation permits only verified CC0/public-domain resources; others require manual review.
$cases = ['cc0' => true, 'pd-old-100' => false, 'pd' => true, 'cc-by-4.0' => false, 'cc-by-sa-4.0' => false, 'cc-by-nc-2.0' => false, 'gfdl' => false, 'pexels' => false];
foreach ($cases as $code => $auto) if (stock_license_policy($code)['auto'] !== $auto) $fail("licence $code");
if (stock_license_policy('cc0', 'personality rights')['auto']) $fail('restrictions must block automatic use');
if (!stock_license_policy('cc-by-4.0')['obligations']) $fail('CC BY must carry attribution obligation');
if (stock_url('commons', 'https://thumb.wikimedia.org.evil.test/wikipedia/commons/thumb/a.jpg', 'thumb') || !stock_url('commons', 'https://thumb.wikimedia.org/wikipedia/commons/thumb/a/ab/x.jpg/330px-x.jpg', 'thumb')) $fail('commons thumb host');
if (stock_url('commons', 'https://commons.wikimedia.org/w/index.php', 'api')) $fail('commons api path');
echo "Licence policy OK\n";

// Visual helpers on real pixels.
$tmp = sys_get_temp_dir().'/stl-test-'.bin2hex(random_bytes(4));
$im = imagecreatetruecolor(1200, 1500);
for ($y = 0; $y < 1500; $y += 50) for ($x = 0; $x < 1200; $x += 50) imagefilledrectangle($im, $x, $y, $x + 49, $y + 49, (($x + $y) / 50) % 2 ? 0x202020 : 0xe0d0c0);
imagejpeg($im, $tmp.'a.jpg', 90);
$flat = imagecreatetruecolor(1200, 1500); imagefill($flat, 0, 0, 0x808080); imagejpeg($flat, $tmp.'b.jpg', 90);
$a = vision_metrics($tmp.'a.jpg'); $b = vision_metrics($tmp.'b.jpg');
if ($a['width'] !== 1200 || $a['sharpness'] < 100 || vision_technical_issues($a)) $fail('detailed image should pass technical gate');
if (!vision_technical_issues($b)) $fail('flat image must fail technical gate');
if (vision_hamming($a['dhash'], $a['dhash']) !== 0 || vision_hamming($a['dhash'], $b['dhash']) === 0) $fail('dhash');
$g1 = imagecreatetruecolor(900, 900); $g2 = imagecreatetruecolor(900, 900);
for ($x = 0; $x < 900; $x++) { $v = (int)($x / 900 * 255); imageline($g1, $x, 0, $x, 899, $v * 0x10101); imageline($g2, 899 - $x, 0, 899 - $x, 899, $v * 0x10101); }
imagejpeg($g1, $tmp.'c.jpg', 90); imagejpeg($g2, $tmp.'d.jpg', 90);
if (vision_hamming(vision_metrics($tmp.'c.jpg')['dhash'], vision_metrics($tmp.'d.jpg')['dhash']) < 40) $fail('mirrored composition must be distant');
@unlink($tmp.'d.jpg');
foreach (['a', 'b', 'c'] as $s) @unlink($tmp.$s.'.jpg');
if ((vision_json("```json\n{\"score\": 8}\n```")['score'] ?? 0) !== 8 || vision_json('sin json') !== null) $fail('vision_json');
echo "Visual QA helpers OK\n";

// Logo is composited unchanged inside the print area (proportions preserved).
$mock = imagecreatetruecolor(1000, 1000); imagefill($mock, 0, 0, 0xf0f0f0); imagejpeg($mock, $tmp.'m.jpg', 95);
$logo = imagecreatetruecolor(400, 100); imagefill($logo, 0, 0, 0xff0000); imagepng($logo, $tmp.'l.png');
$out = imagecreatefromstring(starter_library_mockup_with_logo($tmp.'m.jpg', [0.25, 0.25, 0.5, 0.5], $tmp.'l.png'));
$red = static fn($x, $y) => ((imagecolorat($out, $x, $y) >> 16) & 255) > 200 && ((imagecolorat($out, $x, $y) >> 8) & 255) < 60;
if (!$red(500, 500) || $red(500, 440) || $red(300, 500)) $fail('logo placement/proportions');
@unlink($tmp.'m.jpg'); @unlink($tmp.'l.png');
echo "Mockup logo placement OK\n";

 // The four formerly look-alike samples must use distinct composition recipes.
 $examples=['li-guide-doc','li-data-illustration','ig-tote-mockup','ig-coffee-pack'];$directions=[];
 foreach($examples as $id){
    $c=$cat[$id];$direction=starter_library_direction($c);$directions[]=$direction['concept'];
    $brief=cd_brief(['platform'=>$c['platform'],'piece'=>$c['piece'],'format'=>$c['format'],'headline'=>$c['headline'],'points'=>$c['points']??[],'body'=>$c['body']??'','photos'=>[1],'image_mode'=>'brand']);
    $p=cd_proposals($brief,['kit'=>starter_library_kit($c),'brand'=>['name'=>'','context'=>''],'engine'=>false,'variation'=>0,'art_direction'=>$direction]);
    if(count($p)!==1||$p[0]['concept']!==$direction['concept']||$p[0]['slots'])$fail('curated direction '.$id);
    $media=array_filter($p[0]['document']['pages'][0]['layers'],fn($l)=>$l['type']==='image'&&$l['resource']===1);
    if(!$media)$fail('curated direction lost original image '.$id);
 }
 if(count(array_unique($directions))!==count($examples))$fail('catalogue samples must not use the same composition');
 echo "Curated artwork diversity and no-generation composition OK\n";
