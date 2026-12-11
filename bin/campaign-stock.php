<?php
declare(strict_types=1);
// Bounded stock/library pass only. No publishing or AI generation.
if(PHP_SAPI!=='cli')exit(1);
require __DIR__.'/../src/core.php';
require_once __DIR__.'/../src/CampaignImages.php';
$c=studio_config();$c['campaign_auto_images']=false;$c['generation_free_only']=true;$c['stock_auto']=true;$c['_campaign_stock_pass']=true;
try{campaign_images_tick(db(),$c);echo "Selección de recursos existentes y gratuitos finalizada. No se han solicitado generaciones IA ni publicaciones. Revisa las tarjetas de campaña.\n";}catch(Throwable $e){fwrite(STDERR,"No se pudo completar la selección: ".get_class($e)."\n");exit(1);}
