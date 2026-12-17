<?php
declare(strict_types=1);
require __DIR__.'/../src/core.php';
require_once __DIR__.'/../src/EditorialPresets.php';
require_once __DIR__.'/../src/NetworkProfiles.php';
require_once __DIR__.'/../src/DesignSvg.php';
session_boot();$db=db();if(!auth_context($db)){http_response_code(403);exit;}session_write_close();
try{$id=is_string($_GET['id']??null)?$_GET['id']:'';$aspect=is_string($_GET['aspect']??null)?$_GET['aspect']:'';$format=studio_preview_format_for_aspect($aspect);$doc=editorial_preset_document($id,[],$format);$page=(int)($_GET['page']??0);if(!isset($doc['pages'][$page]))throw new InvalidArgumentException('Página no disponible');
 if(($_GET['svg']??'')==='1'&&design_svg_supported($doc)){design_svg_response(design_svg_page($doc,$page),($_GET['download']??'')==='1');exit;}
 $r=new DesignRenderer(static fn(array $layer)=>null);$im=$r->page($doc,$page,360,2);$png=$r->encode($im,'png');imagedestroy($im);
// nosemgrep: php.lang.security.injection.echoed-request.echoed-request -- binary PNG produced by the server renderer, sent as image/png with nosniff.
 header('Content-Type: image/png');header('Cache-Control: private, max-age=3600');header('X-Content-Type-Options: nosniff');echo $png;
}catch(Throwable $e){error_log('Editorial preview: '.$e->getMessage());http_response_code(404);}
