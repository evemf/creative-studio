<?php
declare(strict_types=1);
require __DIR__.'/../src/core.php';require_once __DIR__.'/../src/OfficeAvatarAssets.php';
session_boot();$db=db();$ctx=auth_context($db);if(!$ctx){http_response_code(403);exit;}
try{$id=(int)($_GET['avatar']??0);$slot=(string)($_GET['slot']??'');$hash=(string)($_GET['v']??'');office_avatar_key($id,$slot);
 $draft=($_GET['draft']??'')==='1';if($draft&&empty($ctx['user']['platform_admin'])){http_response_code(403);exit;}
 $q=$db->prepare('SELECT '.($draft?'draft_hash':'active_hash').' FROM office_avatar_assets WHERE avatar_id=? AND slot=?');$q->execute([$id,$slot]);if($q->fetchColumn()!==$hash)throw new RuntimeException('No disponible');
 if(!preg_match('/^[a-f0-9]{64}$/D',$hash))throw new RuntimeException('No disponible');$path=office_avatar_path($hash);if(is_link($path)||!is_file($path))throw new RuntimeException('No disponible');session_write_close();header('Content-Type: image/png');header('X-Content-Type-Options: nosniff');header('Cache-Control: private, '.($draft?'no-store':'max-age=300'));readfile($path);
}catch(Throwable $e){http_response_code(404);}
