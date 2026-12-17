<?php
declare(strict_types=1);
require __DIR__.'/../src/core.php';require_once __DIR__.'/../src/OfficeAvatarAssets.php';
session_boot();$db=db();$ctx=auth_context($db);if(!$ctx){http_response_code(403);exit;}
try{$id=(int)($_GET['avatar']??0);$slot=(string)($_GET['slot']??'');$hash=(string)($_GET['v']??'');office_avatar_key($id,$slot);
 $draft=($_GET['draft']??'')==='1';if($draft&&empty($ctx['user']['platform_admin'])){http_response_code(403);exit;}
 $q=$db->prepare($draft?'SELECT draft_hash FROM office_avatar_assets WHERE avatar_id=? AND slot=?':'SELECT active_hash FROM office_avatar_assets WHERE avatar_id=? AND slot=?');$q->execute([$id,$slot]);if($q->fetchColumn()!==$hash)throw new RuntimeException('No disponible');
 $bytes=studio_regular_bytes(asset_root().'/office-avatar-assets',$hash.'.png','/^[a-f0-9]{64}\.png$/D',32*1024*1024);session_write_close();header('Cache-Control: private, '.($draft?'no-store':'max-age=300'));studio_raster_response($bytes,'image/png');
}catch(Throwable $e){http_response_code(404);}
