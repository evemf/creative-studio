<?php
declare(strict_types=1);
require __DIR__.'/../src/core.php';
require_once __DIR__.'/../src/CreativePacks.php';
session_boot();$db=db();if(!auth_context($db)){http_response_code(403);exit;}session_write_close();
try{
 $style=(string)($_GET['style']??'');$page=(int)($_GET['page']??0);if($page<0||$page>4)throw new InvalidArgumentException('Página no disponible');
 $doc=$style==='airport_background'?creative_pack_board_background():creative_pack_sample($style);if($style==='airport_background'&&$page!==0)throw new InvalidArgumentException('Página no disponible');$renderer=new DesignRenderer(static fn()=>null);$im=$renderer->page($doc,$page,360,1);
 header('Content-Type: image/png');header('Cache-Control: private, max-age=3600');header('X-Content-Type-Options: nosniff');echo $renderer->encode($im,'png');imagedestroy($im);
}catch(Throwable $e){error_log('pack preview: '.get_class($e));http_response_code(404);}
