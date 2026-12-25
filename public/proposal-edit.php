<?php
declare(strict_types=1);
require __DIR__.'/../src/core.php';
require_once __DIR__.'/../src/Assets.php';
require_once __DIR__.'/../src/CreativeProject.php';
require_once __DIR__.'/../src/PublicationVideo.php';
session_boot();$db=db();$ctx=auth_require_role($db,'editor');$tenant=(int)$ctx['tenant'];$id=(int)($_GET['id']??0);
$q=$db->prepare("SELECT id FROM publications WHERE id=? AND tenant_id=? AND status='draft' AND brand_id IN (SELECT id FROM brands WHERE tenant_id=".(int)$tenant.brand_access_sql().")");$q->execute([$id,$tenant]);if(!$q->fetchColumn()){http_response_code(404);exit('Borrador no disponible');}
$assets=asset_list($db,$tenant,$id);
if(count($assets)===1&&$assets[0]['mime']==='video/mp4'){
 // Opening a video creates/recovers an editable project; use a CSRF-protected POST rather than a GET mutation.
 header('Location: journey.php?id='.$id.'#edit-video');exit;
}
header('Location: design.php?id='.$id);exit;
