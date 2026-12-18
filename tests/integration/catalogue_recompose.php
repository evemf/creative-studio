<?php
declare(strict_types=1);
/**
 * Shared catalogue stills made by an older compositor are recomposed from their own original with the
 * current one: the approval pin follows the piece so it stays listed, the work is idempotent, a blown
 * original is withdrawn instead of offered, and client pieces are never touched. Real DB, GD, fonts.
 */
require __DIR__.'/bootstrap.php';
require_once TEST_ROOT.'/src/DirectProduction.php';
require_once TEST_ROOT.'/src/AutoProposals.php';

$db = test_db_fresh();
$root = asset_root(); @mkdir($root, 0700, true);
$store = static function (GdImage $im) use ($root): array { $name = bin2hex(random_bytes(24)); imagejpeg($im, "$root/$name", 92); return [$name, filesize("$root/$name"), hash_file('sha256', "$root/$name")]; };
$t = test_tenant($db, 'Operador');
$db->prepare("INSERT INTO users(tenant_id,email,password,role) VALUES(?,?,?,'owner')")->execute([$t, 'op@example.test', 'x']); $user = (int)$db->lastInsertId();
$db->prepare('INSERT INTO brands(tenant_id,name,context) VALUES(?,?,?)')->execute([$t, AUTO_CATALOGUE_NAME, AUTO_CATALOGUE_CONTEXT]); $catalogue = (int)$db->lastInsertId();
$db->prepare('INSERT INTO brands(tenant_id,name,context) VALUES(?,?,?)')->execute([$t, 'Cliente', 'Una tienda']); $client = (int)$db->lastInsertId();

$piece = function (int $brand, GdImage $orig, bool $shared, string $hook) use ($db, $t, $user, $store): array {
    [$oName, $oBytes] = $store($orig);
    $db->prepare("INSERT INTO brand_resources(tenant_id,brand_id,filename,original_name,mime,bytes,provenance) VALUES(?,?,?,?,?,?,'{}')")->execute([$t, $brand, $oName, 'original.jpg', 'image/jpeg', $oBytes]); $original = (int)$db->lastInsertId();
    // The old render: a green panel over the subject, as the previous compositor produced.
    $flat = imagecreatetruecolor(1080, 1350); imagecopy($flat, $orig, 0, 0, 0, 0, 1080, 1350); imagefilledrectangle($flat, 80, 140, 1000, 380, imagecolorallocate($flat, 30, 60, 50));
    [$fName, $fBytes, $fSha] = $store($flat);
    $db->prepare('INSERT INTO brand_resources(tenant_id,brand_id,filename,original_name,mime,bytes,provenance) VALUES(?,?,?,?,?,?,?)')->execute([$t, $brand, $fName, 'render.jpg', 'image/jpeg', $fBytes, json_encode(['image_resource' => $original])]); $result = (int)$db->lastInsertId();
    $db->prepare("INSERT INTO production_orders(tenant_id,brand_id,user_id,request,language,plan,status) VALUES(?,?,?,'x','es','{}','done')")->execute([$t, $brand, $user]); $order = (int)$db->lastInsertId();
    $spec = ['kind' => 'post', 'width' => 1080, 'height' => 1350, 'title' => $hook, 'visual_hook' => $hook, 'editorial_layout' => 'label', 'auto_proposal' => true, 'shared_editorial' => $shared];
    $db->prepare("INSERT INTO production_items(order_id,tenant_id,brand_id,position,kind,spec,status,result_resource_id,result_sha256,qa) VALUES(?,?,?,0,'post',?,'review',?,?,?)")->execute([$order, $t, $brand, json_encode($spec), $result, $fSha, json_encode(['catalogue_admission' => ['state' => 'accepted']])]); $item = (int)$db->lastInsertId();
    $db->prepare("INSERT INTO auto_proposal_batches(tenant_id,brand_id,user_id,day_key,platform,topic,mode,shared,status,order_id,sequence) VALUES(?,?,?,CURDATE(),'instagram','craft','neural',?,'dispatched',?,?)")->execute([$t, $brand, $user, $shared ? 1 : 0, $order, $order]); $batch = (int)$db->lastInsertId();
    if ($shared) $db->prepare('INSERT INTO shared_proposal_media(item_id,batch_id,approved_by,sha256) VALUES(?,?,?,?)')->execute([$item, $batch, $user, $fSha]);
    return [$item, $result, $fSha];
};
// A calm dark upper half and a detailed lower half: room for a headline without a panel.
$calm = imagecreatetruecolor(1080, 1350); imagefill($calm, 0, 0, imagecolorallocate($calm, 28, 34, 40));
for ($i = 0; $i < 700; $i++) imagefilledellipse($calm, random_int(0, 1079), random_int(760, 1349), 26, 26, imagecolorallocate($calm, random_int(40, 220), random_int(40, 220), random_int(40, 220)));
// A blown sky: the upper half is flat white.
$blown = imagecreatetruecolor(1080, 1350); imagefill($blown, 0, 0, imagecolorallocate($blown, 60, 80, 50)); imagefilledrectangle($blown, 0, 0, 1079, 620, imagecolorallocate($blown, 255, 255, 255));

[$good, $oldResult] = $piece($catalogue, $calm, true, 'Lo que hay detrás del acabado');
[$bad] = $piece($catalogue, $blown, true, 'La naturaleza en detalle');
[$private, $privateResult] = $piece($client, $calm, false, 'Pieza de un cliente');
check(count(shared_proposal_rows($db)) === 2, 'both shared pieces listed before');

check(production_catalogue_recompose($db, ['ffmpeg_binary' => '/usr/bin/ffmpeg'], 5) === 1, 'one shared piece recomposed, the blown one not');
$row = $db->query("SELECT result_resource_id,result_sha256,spec FROM production_items WHERE id=$good")->fetch();
$spec = json_decode($row['spec'], true);
check((int)$row['result_resource_id'] !== $oldResult && (int)$spec['composition_revision'] === PRODUCTION_COMPOSITION_REVISION, 'new rendering stored with the current revision');
$pin = $db->query("SELECT sha256 FROM shared_proposal_media WHERE item_id=$good")->fetchColumn();
check($pin === $row['result_sha256'], 'approval pin follows the recomposed piece');
$rows = shared_proposal_rows($db);
check(count($rows) === 1 && (int)$rows[0]['id'] === $good, 'recomposed piece still listed; blown one withdrawn');
$prov = json_decode((string)$db->query("SELECT provenance FROM brand_resources WHERE id=".(int)$row['result_resource_id'])->fetchColumn(), true);
check((int)$prov['recomposed_from'] === $oldResult && isset($prov['image_resource']), 'provenance keeps the original and the replaced render');
$im = imagecreatefromjpeg($root.'/'.$db->query("SELECT filename FROM brand_resources WHERE id=".(int)$row['result_resource_id'])->fetchColumn());
$c = imagecolorat($im, 540, 260); check(!(abs((($c >> 16) & 255) - 30) < 6 && abs((($c >> 8) & 255) - 60) < 6 && abs(($c & 255) - 50) < 6), 'the old green panel is gone');
$flags = json_decode((string)$db->query("SELECT spec FROM production_items WHERE id=$bad")->fetchColumn(), true)['quality_flags'] ?? [];
check(!empty($flags['exposure']['overexposed']), 'blown original flagged with its measurement');
check((int)$db->query("SELECT result_resource_id FROM production_items WHERE id=$private")->fetchColumn() === $privateResult, 'client pieces are never recomposed');
check(production_catalogue_recompose($db, ['ffmpeg_binary' => '/usr/bin/ffmpeg'], 5) === 0, 'idempotent: nothing left to recompose');
echo "Catalogue recomposition OK (".test_checks()." checks)\n";
