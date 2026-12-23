<?php
declare(strict_types=1);
/**
 * From production to draft: the composed piece, its stored layers and the editable draft are the same document, another
 * network gets its own composition, and what one brand's team decides never reaches another brand. MariaDB and GD only.
 */
require __DIR__.'/bootstrap.php';
require_once TEST_ROOT.'/src/CatalogueDraft.php';
require_once TEST_ROOT.'/src/DirectProduction.php';
require_once TEST_ROOT.'/src/CompositionEngine.php';
$db = test_db_fresh(); $root = asset_root(); @mkdir($root, 0700, true);
$t = test_tenant($db, 'Agencia');
$db->prepare("INSERT INTO users(tenant_id,email,password,role) VALUES(?,?,?,'owner')")->execute([$t, 'c@example.test', 'x']); $user = (int)$db->lastInsertId();
$brands = []; foreach (['Taller Olmo' => 'Artesanía cálida y natural hecha a mano', 'Kick Gym' => 'Gimnasio enérgico, atrevido y divertido'] as $name => $ctx) { $db->prepare('INSERT INTO brands(tenant_id,name,context) VALUES(?,?,?)')->execute([$t, $name, $ctx]); $brands[] = (int)$db->lastInsertId(); }
[$a, $b] = $brands;
brand_kit_save($db, $t, $a, ['colors' => ['#5b2c2c', '#c8a66a', '#f7f1e8'], 'heading_font' => 'editorial', 'body_font' => 'modern'], $user);

mt_srand(3); $im = imagecreatetruecolor(1200, 1500); imagefill($im, 0, 0, imagecolorallocate($im, 70, 84, 88));
for ($i = 0; $i < 400; $i++) imagefilledellipse($im, mt_rand(420, 800), mt_rand(620, 980), 36, 36, imagecolorallocate($im, mt_rand(160, 240), mt_rand(80, 150), mt_rand(30, 90)));
$file = bin2hex(random_bytes(24)); imagejpeg($im, "$root/$file", 92); imagedestroy($im);
$db->prepare("INSERT INTO brand_resources(tenant_id,brand_id,filename,original_name,mime,bytes,provenance,source_license) VALUES(?,?,?,?,?,?,'{}','Original del cliente')")->execute([$t, $a, $file, 'foto.jpg', 'image/jpeg', filesize("$root/$file")]); $photo = (int)$db->lastInsertId();

$spec = ['auto_proposal' => true, 'platform' => 'instagram', 'title' => 'Lo hecho a mano no tiene prisa', 'visual_hook' => 'Lo hecho a mano no tiene prisa', 'social_caption' => 'Cada pieza guarda el gesto de quien la hizo y el tiempo que le dedicó. Ven a verlo al taller.', 'screen_body' => 'Cada pieza guarda el gesto de quien la hizo.', 'image_prompt' => 'hands crafting', 'width' => 1080, 'height' => 1350];
$out = tempnam(sys_get_temp_dir(), 'studio-bc-').'.jpg';
$layout = production_compose_still("$root/$file", $out, 'post', $spec, 1080, 1350, brand_visual_kit($db, $t, $a), ['resource' => $photo, 'logo_path' => null, 'history' => [], 'seed' => 'x']);
check(isset($spec['composition']['document'], $layout['hook'], $layout['editorial_body']), 'automatic still made by the composition engine: '.($spec['composition']['family'] ?? 'none'));
check(production_qa_image($out, 1080, 1350, $layout)['passed'], 'passes production quality control');
check(str_contains(json_encode($spec['composition']['document'], JSON_UNESCAPED_UNICODE), 'Taller Olmo'), 'the brand signs inside the composition');
$prov = ['image_resource' => $photo, 'visual_hook' => $spec['visual_hook'], 'screen_body' => $spec['screen_body'], 'editorial_layout' => $spec['editorial_layout'], 'composition' => $spec['composition']];
$result = production_store($db, $t, $a, $out, 'image/jpeg', 'post.jpg', $prov);

$db->prepare("INSERT INTO production_orders(tenant_id,brand_id,user_id,request,language,plan,status) VALUES(?,?,?,'x','es','{}','done')")->execute([$t, $a, $user]); $order = (int)$db->lastInsertId();
$item = static function (int $brand, array $spec, ?int $resource, ?string $sha) use ($db, $t, $order): int { static $p = 0; $db->prepare("INSERT INTO production_items(order_id,tenant_id,brand_id,position,kind,spec,status,result_resource_id,result_sha256,qa) VALUES(?,?,?,?,'post',?,'review',?,?,'{}')")->execute([$order, $t, $brand, $p++, json_encode($spec), $resource, $sha]); return (int)$db->lastInsertId(); };

// Same network: the draft opens exactly the stored document.
$db->prepare("INSERT INTO publications(tenant_id,brand_id,caption,platform,format,status) VALUES(?,?,'x','instagram','feed','draft')")->execute([$t, $a]); $pub = (int)$db->lastInsertId();
$name = bin2hex(random_bytes(24)); copy($out, "$root/$name"); $db->prepare("INSERT INTO publication_assets(publication_id,tenant_id,filename,mime,bytes,position) VALUES(?,?,?,'image/jpeg',?,1)")->execute([$pub, $t, $name, filesize($out)]);
proposal_seed_image_document($db, $t, $a, $pub, $prov);
$q = $db->prepare('SELECT document FROM studio_documents WHERE publication_id=?'); $q->execute([$pub]); $draft = json_decode((string)$q->fetchColumn(), true);
check($draft == studio_document($spec['composition']['document']), 'preview, export and editable draft share one document');
$resolve = design_media_resolver($db, $t, $a); $again = (new DesignRenderer($resolve))->page($draft, 0, 108, 2); $was = imagescale(imagecreatefromjpeg($out), 108, 135); $d = 0;
for ($y = 0; $y < 135; $y += 3) for ($x = 0; $x < 108; $x += 3) { $p = imagecolorat($again, $x, $y); $r = imagecolorat($was, $x, $y); $d += abs(($p >> 16 & 255) - ($r >> 16 & 255)) + abs(($p & 255) - ($r & 255)); }
check($d / (45 * 36 * 2) < 9, 'the draft renders like the produced file');

// Another network: composed again in its frame.
$made = catalogue_composition_destination($db, $t, $a, ['path' => $out, 'provenance' => $prov], 'tiktok', 'post');
check($made !== null && $made[0]['format'] === 'story', 'TikTok gets a native vertical composition');
check(catalogue_composition_destination($db, $t, $a, ['path' => $out, 'provenance' => $prov], 'instagram', 'post') === null, 'the original network keeps its piece untouched');
check(composition_stored($spec['composition'], [$photo + 999]) === null, 'layers pointing to resources outside the piece are refused');

// Learning: brand A discards one family; brand B does not notice.
$before = brand_visual_kit($db, $t, $a)['visual']['families']['collage']; $foreign = brand_visual_kit($db, $t, $b)['visual'];
for ($i = 0; $i < 4; $i++) { $id = $item($a, ['composition' => ['family' => 'collage', 'document' => $spec['composition']['document']]], null, null); $db->prepare("INSERT INTO creative_feedback(tenant_id,brand_id,item_id,actor_id,rating) VALUES(?,?,?,?,'negative')")->execute([$t, $a, $id, $user]); }
$after = brand_visual_kit($db, $t, $a)['visual'];
check($after['learned'] === 4 && $after['families']['collage'] < $before, 'repeated discards lower that family for the brand');
check(brand_visual_kit($db, $t, $b)['visual'] == $foreign, 'decisions of one brand never reach another');
check(composition_history($db, $t, $b) === [] && composition_history($db, $t, $a) !== [], 'recent structures are tracked per brand');
// Automatic designs teach too.
$db->prepare("INSERT INTO design_briefs(tenant_id,brand_id,user_id,brief) VALUES(?,?,?,'{}')")->execute([$t, $b, $user]); $brief = (int)$db->lastInsertId();
$db->prepare("INSERT INTO design_proposals(brief_id,tenant_id,position,concept,document,meta) VALUES(?,?,0,'composition','{\"pages\":[]}','{\"family\":\"glyph_poster\"}')")->execute([$brief, $t]); $design = (string)$db->lastInsertId();
require_once TEST_ROOT.'/src/ProposalActions.php'; proposal_dismiss_set($db, $t, $user, 'design', $design, true);
$taught = brand_visual_kit($db, $t, $b)['visual'];
check($taught['learned'] === 1 && $taught['families']['glyph_poster'] < $foreign['families']['glyph_poster'], 'a discarded automatic design lowers its family');
check(brand_visual_kit($db, $t, $a)['visual'] == $after, 'and again only for its own brand');
foreach ([$a, $b] as $id) { $kit = brand_visual_kit($db, $t, $id); foreach (array_keys(BRAND_STYLE_SAMPLES) as $n) check(composition_style_sample($kit, [], 'Hecho a mano con calma', $n) !== null, 'brand page sample composed'); }
@unlink($out);
echo 'Brand composition from production to draft OK ('.test_checks()." checks)\n";
