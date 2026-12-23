<?php
declare(strict_types=1);
/** Sample pieces composed with the brand's own visual system and its own words. Nothing is stored or published. */
require __DIR__.'/../src/core.php';
require_once __DIR__.'/../src/CompositionEngine.php';
session_boot();$db=db();$ctx=auth_context($db);if(!$ctx){http_response_code(403);exit;}session_write_close();
$tenant=(int)$ctx['tenant'];$brand=filter_var($_GET['brand']??0,FILTER_VALIDATE_INT);$n=filter_var($_GET['n']??0,FILTER_VALIDATE_INT);
$q=$db->prepare('SELECT id,context FROM brands WHERE id=? AND tenant_id=? AND '.workspace_public_brand_sql());$q->execute([(int)$brand,$tenant]);$row=$q->fetch(PDO::FETCH_ASSOC);
if(!$row||!isset(BRAND_STYLE_SAMPLES[$n])){http_response_code(404);exit;}
try{
 $kit=brand_visual_kit($db,$tenant,(int)$brand);
 $doc=composition_style_sample($kit,brand_semantic(brand_profile($db,$tenant,(int)$brand)),(string)$row['context'],$n);
 if(!$doc)throw new RuntimeException('Sin composición');
 $r=new DesignRenderer(design_media_resolver($db,$tenant,(int)$brand));$jpg=$r->encode($r->page($doc,0,360,2),'jpeg',88);
 header('Cache-Control: private, no-store');header('X-Content-Type-Options: nosniff');studio_raster_response($jpg,'image/jpeg');
}catch(Throwable $e){http_response_code(422);error_log('Brand style preview: '.$e->getMessage());}
