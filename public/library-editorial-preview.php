<?php
declare(strict_types=1);
require __DIR__.'/../src/core.php';
require_once __DIR__.'/../src/LibraryEditorial.php';
require_once __DIR__.'/../src/NetworkProfiles.php';
session_boot();$db=db();if(!auth_context($db)){http_response_code(403);exit;}session_write_close();
$id=(string)($_GET['id']??'');$network=(string)($_GET['network']??'instagram');$page=max(0,(int)($_GET['page']??0));
try{
 $p=library_editorial_plans(reusable_background_rows($db))[$id]??throw new InvalidArgumentException('Propuesta no disponible');
 $format=studio_proposal_format($p['kind'],$network,'portrait');$doc=library_editorial_document($p,$format);
 if(!isset($doc['pages'][$page]))throw new InvalidArgumentException('Página no disponible');
 $resolve=starter_library_resolver($db);[$doc,$changes]=design_autofix($doc,$resolve);
 $r=new DesignRenderer($resolve);$jpg=$r->encode($r->page($doc,$page,null,.5),'jpeg',88);
 header('Content-Type: image/jpeg');header('Cache-Control: private, max-age=300');header('X-Content-Type-Options: nosniff');echo $jpg;
}catch(Throwable $e){http_response_code(422);error_log('Library editorial preview: '.$e->getMessage());}
