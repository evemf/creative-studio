<?php
declare(strict_types=1);
require_once __DIR__.'/Agents/Publisher.php';
require_once __DIR__.'/LicenseRegistry.php';
/** Local preflight only; never posts or calls external providers. */
function review_blockers(PDO $db,array $c,array $p,array $assets):array {
 $r=[];
 $q=$db->prepare('SELECT v.requires_export,v.export_revision,d.revision FROM publication_variants v LEFT JOIN studio_documents d ON d.publication_id=v.publication_id AND d.tenant_id=v.tenant_id WHERE v.tenant_id=? AND v.publication_id=?');$q->execute([$p['tenant_id'],$p['id']]);$variant=$q->fetch(PDO::FETCH_ASSOC);
 if($variant&&!empty($variant['requires_export'])&&($variant['revision']===null||$variant['export_revision']===null||(int)$variant['export_revision']!==(int)$variant['revision']))$r[]='Exporta la versión actual del diseño adaptado antes de publicar.';
 if(empty($c['allow_publish']))$r[]='La publicación por API está desactivada por administración.';
 if(!$assets&&(in_array($p['platform'],['instagram','tiktok'],true)||$p['format']==='story'))$r[]='Falta exportar o adjuntar el archivo final.';
 if(!function_exists('curl_init'))$r[]='El servidor necesita PHP cURL.';
 $check=static function(callable $fn)use(&$r):void{try{$fn();}catch(InvalidArgumentException $e){$r[]=$e->getMessage();}catch(Throwable){$r[]='No se pudo validar la configuración local. Revisa las conexiones.';}};
 $check(function()use($assets){foreach($assets as $a){if(!preg_match('/^[a-f0-9]{48}$/D',$a['filename']??'')||!is_file(asset_root().'/'.$a['filename']))throw new InvalidArgumentException('Falta un archivo adjunto.');}});
 $check(fn()=>studio_license_assert_publication(studio_publication_sources($db,(int)$p['tenant_id'],(int)$p['id'])));
 $check(fn()=>social_assert_auto($p));
 $check(function()use($db,$c,$p,$assets){
  if($p['platform']==='tiktok'){
   $kind=tt_media_kind($assets);
   tt_key($c);if(empty($c['tiktok_client_key'])||empty($c['tiktok_client_secret']))throw new InvalidArgumentException('Configura TikTok.');
   $s=$db->prepare("SELECT credential FROM social_connections WHERE tenant_id=? AND brand_id=? AND platform='tiktok'");$s->execute([$p['tenant_id'],$p['brand_id']]);$v=$s->fetchColumn();if(!$v)throw new InvalidArgumentException('Conecta TikTok.');
   $token=tt_open($v,$c);if(empty($token['access_token'])||(($token['expires_at']??0)<=time()&&empty($token['refresh_token'])))throw new InvalidArgumentException('Reconecta TikTok.');
   if($kind==='photo'){foreach($assets as $a)tt_photo_url($a,$c);}else instagram_asset_url($assets[0],$c);
  }elseif($p['platform']==='linkedin'){$a=li_account($db,$c,(int)$p['tenant_id'],(int)$p['brand_id']);if($assets)li_media_plan($p,$a,$assets,$c);else li_payload($p,$a,[]);}
  elseif(in_array($p['platform'],['instagram','facebook'],true)){
   $a=meta_account($db,$c,(int)$p['tenant_id'],(int)$p['brand_id'],$p['platform']);
   if($p['platform']==='instagram')instagram_plan($p,$a,$assets,fn($asset)=>instagram_asset_url($asset,$c));
   else facebook_media_plan($p,$a,$assets);
  }else throw new InvalidArgumentException('Red no compatible.');
 });
 // Network caption rules the API would reject: hashtag/mention caps, length and unfilled placeholders.
 require_once __DIR__.'/SocialCopy.php';
 if(isset(SOCIAL_COPY_RULES[$p['platform']]))array_push($r,...social_copy_blockers($p['platform'],(string)$p['caption'],$p['format']==='story'?'story':'feed'));
 return array_values(array_unique($r));
}

function review_blocker_help(string $reason,int $id,int $brand):array {
 $s=mb_strtolower($reason);
 if(str_contains($s,'licencia')||str_contains($s,'derechos'))return ['label'=>'Revisar derechos','url'=>'licenses.php?brand='.$brand];
 if(str_contains($s,'desactivada por administración')||str_contains($s,'curl'))return ['label'=>'Ver configuración','url'=>'account.php#setup'];
 if(str_contains($s,'asistida'))return ['label'=>'Preparar publicación manual','url'=>'social-assist.php?id='.$id];
 if(preg_match('/conecta|reconecta|token|cuenta|permis|configura tiktok/u',$s))return ['label'=>'Revisar conexión','url'=>'connections.php?brand='.$brand];
 if(str_contains($s,'https')||str_contains($s,'url'))return ['label'=>'Comprobar acceso HTTPS','url'=>'account.php#setup'];
 return ['label'=>'Editar contenido y archivos','url'=>'journey.php?id='.$id];
}
