<?php
declare(strict_types=1);
require __DIR__.'/../src/core.php';
require_once __DIR__.'/../src/Assets.php';
require_once __DIR__.'/../src/NetworkProfiles.php';
require_once __DIR__.'/../src/BrandKit.php';
require_once __DIR__.'/../src/WorkspaceScope.php';
require_once __DIR__.'/../src/SocialPreviewIdentity.php';
session_boot();header('Content-Type: application/json; charset=utf-8');header('Cache-Control: no-store');header('X-Content-Type-Options: nosniff');header("Content-Security-Policy: default-src 'none'; frame-ancestors 'none'");
$db=db();$ctx=auth_context($db);if(!$ctx){http_response_code(403);echo '{}';exit;}
$tenant=(int)$ctx['tenant'];$id=filter_var($_GET['id']??null,FILTER_VALIDATE_INT);
$q=$db->prepare("SELECT p.*,b.name brand FROM publications p JOIN brands b ON b.id=p.brand_id AND b.tenant_id=p.tenant_id WHERE p.id=? AND p.tenant_id=? AND p.status NOT IN ('trashed','purged') AND ".workspace_public_brand_sql('b').brand_access_sql('b'));
$q->execute([$id?:0,$tenant]);$p=$q->fetch();if(!$p){http_response_code(404);echo '{}';exit;}
$assets=asset_list($db,$tenant,(int)$p['id']);$items=[];foreach($assets as $a){if(str_starts_with($a['mime'],'image/')||$a['mime']==='video/mp4')$items[]=['url'=>'assets.php?id='.(int)$a['id'],'mime'=>$a['mime']];}
$kind=$p['format']==='story'?'story':(count($items)>1||$p['format']==='carousel'?'carousel':(($items[0]['mime']??'')==='video/mp4'?'reel':'post'));
$kind=studio_proposal_kind($kind,$p['platform'],$items[0]['mime']??'');$kit=brand_kit($db,$tenant,(int)$p['brand_id']);$accounts=social_preview_accounts(brand_profile($db,$tenant,(int)$p['brand_id']),$p['brand']);
echo json_encode(['profiles'=>studio_social_preview_profiles(),'platform'=>$p['platform'],'kind'=>$kind,'account'=>$p['brand'],'accounts'=>$accounts,'avatar'=>!empty($kit['logo'])?'resources.php?file='.(int)$kit['logo']:null,'caption'=>$p['caption'],'items'=>$items],JSON_THROW_ON_ERROR);
