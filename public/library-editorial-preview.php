<?php
declare(strict_types=1);
require __DIR__.'/../src/core.php';
require_once __DIR__.'/../src/LibraryEditorial.php';
require_once __DIR__.'/../src/NetworkProfiles.php';
session_boot();$db=db();$ctx=auth_context($db);if(!$ctx){http_response_code(403);exit;}session_write_close();
$brand=filter_var($_GET['brand']??0,FILTER_VALIDATE_INT);if($brand===false||$brand<0){http_response_code(400);exit;}
$id=(string)($_GET['id']??'');$network=(string)($_GET['network']??'instagram');$page=max(0,(int)($_GET['page']??0));
try{
 $doc=library_editorial_destination($db,$id,$network);
 if(!isset($doc['pages'][$page]))throw new InvalidArgumentException('Página no disponible');
 $resolve=starter_library_resolver($db);
 if($brand){[$doc,$resolve]=library_editorial_brand_preview($db,(int)$ctx['tenant'],$brand,$doc);}
 $r=new DesignRenderer($resolve);$jpg=$r->encode($r->page($doc,$page,540,1),'jpeg',88);
 header('Content-Type: image/jpeg');header($brand?'Cache-Control: private, no-store':'Cache-Control: private, max-age=300');header('X-Content-Type-Options: nosniff');studio_raster_response($jpg,'image/jpeg');
}catch(Throwable $e){http_response_code(422);error_log('Library editorial preview: '.$e->getMessage());}
