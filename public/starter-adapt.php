<?php
declare(strict_types=1);
// Personalise a shared library concept for a brand: reuse the existing files (no new generation),
// apply the brand kit through the art director and, for mockups, place the ORIGINAL logo.
require __DIR__.'/../src/core.php';
require_once __DIR__.'/../src/StarterLibrary.php';
require_once __DIR__.'/../src/DesignProposals.php';
require_once __DIR__.'/../src/NetworkProfiles.php';
require_once __DIR__.'/../src/StarterReel.php';
session_boot();
$db = db();
$ctx = auth_require_role($db, 'editor');
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST' || !hash_equals((string)($_SESSION['csrf'] ?? ''), (string)($_POST['csrf'] ?? ''))) { http_response_code(400); exit('Sesión caducada: recarga la página'); }
$tenant = (int)$ctx['tenant']; $uid = (int)$ctx['user']['id']; $config = studio_config();
$concept = (string)($_POST['concept'] ?? ''); $brand = (int)($_POST['brand'] ?? 0);
$c = starter_library_catalog()[$concept] ?? null;
if (!$c) { http_response_code(404); exit('Idea no disponible'); }
try {
    $variant=(int)($_POST['variant']??0);
    $select=static fn(array $rows)=>array_values(array_filter($rows,fn($a)=>!$variant||(int)$a['variant']===$variant));
    if ($c['kind'] === 'reel') {
        $network=$_POST['network']??$c['platform'];if(!is_string($network))throw new InvalidArgumentException('Red de destino inválida');studio_proposal_target('reel',$network);
        $shots=[];
        foreach($select(starter_library_assets($db,$concept,'shot')) as $a){$page=(int)$a['page'];if(!isset($shots[$page])&&isset($c['shots'][$page]))$shots[$page]=$a;}
        if(count($shots)!==count($c['shots']))throw new InvalidArgumentException('No están disponibles todos los planos originales. No se puede editar el texto incrustado de la muestra.');
        $ids=[];foreach($shots as $page=>$a)$ids[$page]=starter_library_import($db,$tenant,$brand,(int)$a['id'],$uid);
        $doc=starter_reel_document($c,$ids,brand_kit($db,$tenant,$brand),$network);
        $db->beginTransaction();
        try{
            $db->prepare("INSERT INTO jobs(tenant_id,brand_id,brief,results,status,stage) VALUES(?,?,?,?,'manual',9)")->execute([$tenant,$brand,$c['title'],json_encode(['copy'=>['caption'=>$doc['caption']],'starter'=>['concept'=>$concept,'variant'=>$variant]],JSON_THROW_ON_ERROR)]);
            $new=(int)$db->lastInsertId();
            $db->prepare('INSERT INTO creative_projects(job_id,tenant_id,document,revision) VALUES(?,?,?,1)')->execute([$new,$tenant,json_encode($doc,JSON_THROW_ON_ERROR)]);
            audit($db,$uid,$tenant,'starter.reel_adapted','job:'.$new,['concept'=>$concept,'network'=>$network,'variant'=>$variant]);
            $db->commit();
        }catch(Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
        header('Location: reel.php?id='.$new);exit;
    }
    $network=$_POST['network']??$c['platform'];if(!is_string($network))throw new InvalidArgumentException('Red de destino inválida');
    $kind=studio_proposal_kind($c['kind'],$c['platform']);studio_proposal_target($kind,$network);$format=studio_network_format($network,studio_proposal_format($kind,$network,$c['format']));
    $hero = $select(starter_library_assets($db, $concept, 'hero'))[0] ?? throw new InvalidArgumentException('Este concepto aún no tiene imágenes en la biblioteca');
    $photo = starter_library_import($db, $tenant, $brand, (int)$hero['id'], $uid);
    $kit = brand_kit($db, $tenant, $brand);
    $prov = json_decode((string)$hero['provenance'], true) ?: [];
    if ($c['style'] === 'mockup' && $kit['logo'] && is_array($prov['print_area'] ?? null)) {
        $q = $db->prepare("SELECT filename FROM brand_resources WHERE id=? AND tenant_id=? AND brand_id=? AND mime IN ('image/png','image/jpeg')");
        $q->execute([$kit['logo'], $tenant, $brand]);
        $logo = $q->fetchColumn();
        if (is_string($logo) && preg_match('/^[a-f0-9]{48}$/D', $logo)) {
            $bytes = starter_library_mockup_with_logo(starter_library_path($hero), $prov['print_area'], asset_root().'/'.$logo);
            $photo = image_store_resource($db, $tenant, $brand, $bytes, 'Mockup con logotipo · '.$c['title'], ['operation' => 'mockup', 'engine' => 'Composición GD (logotipo original sin redibujar)',
                'source_starter' => (int)$hero['id'], 'logo_resource' => (int)$kit['logo'], 'print_area' => $prov['print_area'], 'print_ready' => false, 'ai_generated' => true]);
        }
    }
    $brief = ['platform' => $network, 'piece' => $c['piece'], 'format' => $format, 'headline' => $c['headline'], 'body' => $c['body'] ?? '', 'cta' => $c['cta'] ?? '',
        'offer' => $c['offer'] ?? '', 'points' => implode("\n", $c['points'] ?? []), 'photos' => [$photo], 'image_mode' => 'brand','reuse_only'=>true];
    $id = design_brief_create($db, $config, $tenant, $brand, $uid, $brief);
    audit($db, $uid, $tenant, 'starter.adapted', 'brief:'.$id, ['concept' => $concept]);
    header('Location: graphic-create.php?brief='.$id); exit;
} catch (InvalidArgumentException $e) {
    http_response_code(422); exit(h($e->getMessage()));
}
