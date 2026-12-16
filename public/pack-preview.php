<?php
declare(strict_types=1);
require __DIR__.'/../src/core.php';
require_once __DIR__.'/../src/CreativePacks.php';
session_boot();$db=db();if(!auth_context($db)){http_response_code(403);exit;}$saved=$_SESSION['creative_pack_preview']??null;session_write_close();
try{
 $style=(string)($_GET['style']??'');$page=(int)($_GET['page']??0);if($page<0||$page>9)throw new InvalidArgumentException('Página no disponible');
 $key=$_GET['preview']??null;if(is_string($key)){if(!is_array($saved)||!hash_equals($saved['key'],$key))throw new InvalidArgumentException('Vista caducada');$doc=$saved['document'];}else $doc=$style==='airport_background'?creative_pack_board_background():creative_pack_sample($style);if(!isset($doc['pages'][$page]))throw new InvalidArgumentException('Página no disponible');if($style==='airport_background'&&$page!==0)throw new InvalidArgumentException('Página no disponible');$renderer=new DesignRenderer(static fn()=>null);$im=$renderer->page($doc,$page,360,1);
// nosemgrep: php.lang.security.injection.echoed-request.echoed-request -- binary PNG produced by the server renderer, sent as image/png with nosniff.
 header('Content-Type: image/png');header(is_string($key)?'Cache-Control: no-store':'Cache-Control: private, max-age=3600');header('X-Content-Type-Options: nosniff');echo $renderer->encode($im,'png');imagedestroy($im);
}catch(Throwable $e){error_log('pack preview: '.get_class($e));http_response_code(404);}
