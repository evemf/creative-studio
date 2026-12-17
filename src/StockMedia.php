<?php
declare(strict_types=1);
require_once __DIR__.'/Assets.php';
require_once __DIR__.'/Services.php';

const STOCK_PROVIDERS=['commons'=>'Wikimedia Commons · CC0 / dominio público','openverse'=>'Openverse · CC0 (Wikimedia y StockSnap)','pexels'=>'Pexels','pixabay'=>'Pixabay'];
const STOCK_LICENSES=['commons'=>'https://creativecommons.org/publicdomain/zero/1.0/','openverse'=>'https://creativecommons.org/publicdomain/zero/1.0/','pexels'=>'https://www.pexels.com/license/','pixabay'=>'https://pixabay.com/service/license-summary/'];
const STOCK_MAX_BYTES=50*1024*1024;

function stock_url(string $provider,string $url,string $purpose):bool {
 $p=parse_url($url);
 if(!is_array($p)||($p['scheme']??'')!=='https'||isset($p['user'])||isset($p['pass'])||isset($p['port'])||isset($p['fragment']))return false;
 $host=strtolower($p['host']??'');$path=$p['path']??'';
 if($provider==='openverse')return match($purpose){
 'api'=>$host==='api.openverse.org'&&$path==='/v1/images/',
 'source'=>($host==='commons.wikimedia.org'&&str_starts_with($path,'/wiki/File:'))||($host==='stocksnap.io'&&preg_match('~^/photo/[a-zA-Z0-9-]+$~D',$path)),
 'media'=>($host==='upload.wikimedia.org'&&str_starts_with($path,'/wikipedia/commons/'))||($host==='cdn.stocksnap.io'&&preg_match('~^/(?:img-thumbs/[0-9]+w|img)/[a-zA-Z0-9_-]+\.(?:jpg|jpeg|png)$~iD',$path)),
 'thumb'=>stock_url('openverse',$url,'media'),
 default=>false};
 if($provider==='commons')return match($purpose){
 'api'=>$host==='commons.wikimedia.org'&&$path==='/w/api.php',
 'source'=>$host==='commons.wikimedia.org'&&str_starts_with($path,'/wiki/File:'),
 'media'=>$host==='upload.wikimedia.org'&&str_starts_with($path,'/wikipedia/commons/'),
 'thumb'=>in_array($host,['upload.wikimedia.org','thumb.wikimedia.org'],true)&&str_starts_with($path,'/wikipedia/commons/thumb/'),
 default=>false};
 if($purpose==='thumb')return stock_url($provider,$url,'media');
 if($purpose==='api')return $provider==='pexels'?$host==='api.pexels.com':($provider==='pixabay'&&$host==='pixabay.com'&&str_starts_with($path,'/api/'));
 if($purpose==='source')return $provider==='pexels'?in_array($host,['www.pexels.com','pexels.com'],true):($provider==='pixabay'&&in_array($host,['pixabay.com','www.pixabay.com'],true));
 if($purpose!=='media')return false;
 if($provider==='pexels')return in_array($host,['images.pexels.com','videos.pexels.com'],true)&&$path!=='';
 return $provider==='pixabay'&&($host==='cdn.pixabay.com'||($host==='pixabay.com'&&str_starts_with($path,'/get/')))&&$path!=='';
}
function stock_http(string $provider,string $url,array $headers,string $purpose,int $limit,$stream=null):string {
 if(!stock_url($provider,$url,$purpose))throw new InvalidArgumentException('URL de proveedor no permitida');
 $ch=curl_init($url);$size=0;$data='';
 curl_setopt_array($ch,[CURLOPT_HTTPHEADER=>$headers,CURLOPT_USERAGENT=>'EveliaxStudio/1.0 (licensed media search)',CURLOPT_CONNECTTIMEOUT=>5,CURLOPT_TIMEOUT=>$purpose==='api'?15:90,CURLOPT_FOLLOWLOCATION=>false,CURLOPT_PROTOCOLS=>CURLPROTO_HTTPS,CURLOPT_WRITEFUNCTION=>static function($ch,$chunk)use(&$size,&$data,$stream,$limit){$size+=strlen($chunk);if($size>$limit)return 0;if(is_resource($stream))return fwrite($stream,$chunk);$data.=$chunk;return strlen($chunk);}]);
 try{$ok=curl_exec($ch);$status=(int)curl_getinfo($ch,CURLINFO_RESPONSE_CODE);if($ok===false||$status!==200)throw new RuntimeException($status===429?'Cuota temporal alcanzada.':'El proveedor no ha devuelto un recurso válido (HTTP '.$status.').');return $data;}finally{curl_close($ch);}
}
function stock_query(string $q):string {
 $q=trim($q);if(!preg_match('//u',$q)||mb_strlen($q)<2||mb_strlen($q)>100||preg_match('/[\x00-\x1f\x7f]/',$q))throw new InvalidArgumentException('Introduce entre 2 y 100 caracteres de búsqueda.');return $q;
}
/** Explicit public-domain mark or CC0; ambiguous copyright claims are rejected. */
function stock_commons_free_license(array $meta):?array {
 if(trim(strip_tags((string)($meta['Restrictions']['value']??'')))!==''||in_array(strtolower(trim((string)($meta['AttributionRequired']['value']??''))),['true','1','yes'],true))return null;
 $label=strtolower(trim((string)($meta['LicenseShortName']['value']??'')));
 $code=strtolower(trim((string)($meta['License']['value']??'')));
 $url=rtrim((string)($meta['LicenseUrl']['value']??''),'/');
 $url=preg_replace('~^http:~','https:',$url);
 if($url==='https://creativecommons.org/publicdomain/zero/1.0'&& (in_array($label,['cc0','cc0 1.0','cc0 1.0 universal'],true)||in_array($code,['cc0','cc-zero','cc-zero-1.0'],true)))return ['code'=>'cc0','url'=>$url.'/'];
 if($url==='https://creativecommons.org/publicdomain/mark/1.0'&&(in_array($label,['public domain','public domain mark','pdm'],true)||in_array($code,['pd','pdm','public domain'],true)))return ['code'=>'pd','url'=>$url.'/'];
 return null;
}
function stock_results(string $provider,string $kind,array $data,string $query):array {
 $out=[];
 if($provider==='commons'){
  foreach(array_slice((array)($data['query']['pages']??[]),0,50) as $r){
   $f=$r['imageinfo'][0]??[];$m=$f['extmetadata']??[];
   $license=stock_commons_free_license($m);if(!$license)continue;
   $mime=$f['mime']??'';$id=(string)($r['pageid']??'');$src=(string)($f['descriptionurl']??'');$media=(string)($f['url']??'');
   if(!preg_match('/^[0-9]{1,20}$/D',$id)||!stock_url($provider,$src,'source')||!stock_url($provider,$media,'media'))continue;
   if($kind==='video'?!in_array($mime,['video/mp4','video/webm','video/ogg','application/ogg'],true):!in_array($mime,['image/jpeg','image/png'],true))continue;
   if((int)($f['size']??0)>STOCK_MAX_BYTES||min((int)($f['width']??0),(int)($f['height']??0))<480)continue;
   $out[]=['id'=>$id,'kind'=>$kind,'title'=>mb_substr(str_replace('File:','',(string)($r['title']??$query)),0,180),'author'=>mb_substr(strip_tags((string)($m['Artist']['value']??'')),0,150),'source'=>$src,'media'=>$media,'preview'=>stock_url($provider,(string)($f['thumburl']??''),'thumb')?(string)$f['thumburl']:'','license'=>$license['code'],'license_url'=>$license['url'],'width'=>(int)$f['width'],'height'=>(int)$f['height']];
  }
  return $out;
 }
 if($provider==='openverse'){
  if($kind!=='image')return [];
  foreach(array_slice((array)($data['results']??[]),0,50) as $r){
   if(!is_array($r)||($r['license']??'')!=='cc0'||!in_array($r['source']??'',['wikimedia','stocksnap'],true))continue;
   $uuid=(string)($r['id']??'');if(!preg_match('/^[a-f0-9-]{36}$/D',$uuid))continue;
   $src=(string)($r['foreign_landing_url']??'');$media=(string)($r['url']??'');
   if(!stock_url($provider,$src,'source')||!stock_url($provider,$media,'media')||!preg_match('/\.(?:png|jpe?g)$/iD',(string)parse_url($media,PHP_URL_PATH)))continue;
   $out[]=['id'=>$uuid,'kind'=>'image','title'=>mb_substr((string)($r['title']??$query),0,180),'author'=>mb_substr((string)($r['creator']??''),0,150),'source'=>$src,'media'=>$media,'preview'=>$media,'license'=>'cc0','origin'=>$r['source']];
  }
  return $out;
 }
 $rows=$provider==='pexels'?($kind==='image'?($data['photos']??[]):($data['videos']??[])):($data['hits']??[]);
 foreach(array_slice((array)$rows,0,15) as $r){
  if(!is_array($r)||!preg_match('/^[0-9]{1,20}$/D',(string)($r['id']??'')))continue;
  $src=(string)($provider==='pexels'?($r['url']??''):($r['pageURL']??''));
  $author=(string)($provider==='pexels'?($r['photographer']??$r['user']['name']??''):($r['user']??''));
  $name=(string)($provider==='pexels'?($r['alt']??$query):($r['tags']??$query));
  if($kind==='image'){
   $preview=(string)($provider==='pexels'?($r['src']['medium']??''):($r['webformatURL']??''));
   $media=(string)($provider==='pexels'?($r['src']['large2x']??$r['src']['large']??''):($r['largeImageURL']??''));
  }else if($provider==='pexels'){
   $preview=(string)($r['image']??'');$media='';$best=0;
   foreach((array)($r['video_files']??[]) as $f){$edge=max((int)($f['width']??0),(int)($f['height']??0));$link=(string)($f['link']??'');if(($f['file_type']??'')==='video/mp4'&&$edge>=480&&$edge<=1920&&$edge>$best&&stock_url($provider,$link,'media')){$best=$edge;$media=$link;}}
  }else{
   $f=[];foreach(['medium','small','large','tiny'] as $quality){$v=$r['videos'][$quality]??null;if(!is_array($v))continue;$edge=max((int)($v['width']??0),(int)($v['height']??0));$size=(int)($v['size']??0);if($edge<480||$edge>1920||$size<1||$size>STOCK_MAX_BYTES||!stock_url($provider,(string)($v['url']??''),'media'))continue;$f=$v;break;}$media=(string)($f['url']??'');$preview=(string)($f['thumbnail']??'');
  }
  if(!stock_url($provider,$src,'source')||!stock_url($provider,$media,'media'))continue;
  if(!stock_url($provider,$preview,'media'))$preview='';
  $out[]=['id'=>(string)$r['id'],'kind'=>$kind,'title'=>mb_substr(trim($name)?:$query,0,180),'author'=>mb_substr(trim($author),0,150),'source'=>$src,'media'=>$media,'preview'=>$preview,'duration'=>$kind==='video'?max(0,(int)($r['duration']??0)):0];
 }
 return $out;
}
/** Cache public search responses for 24h, including empty results. */
function stock_search(PDO $db,array $cfg,string $provider,string $kind,string $query,int $page=1,?callable $http=null):array {
 if(!isset(STOCK_PROVIDERS[$provider])||!in_array($kind,['image','video'],true))throw new InvalidArgumentException('Proveedor o formato inválido');
 $query=stock_query($query);$page=max(1,min(10,$page));$hash=hash('sha256',json_encode(['v6',$provider,$kind,mb_strtolower($query),$page],JSON_THROW_ON_ERROR));
 if($provider==='openverse'&&$kind!=='image')throw new InvalidArgumentException('Openverse CC0 admite imágenes en esta integración');
 $key=in_array($provider,['commons','openverse'],true)?'':service_key($db,$cfg,$provider);if(!in_array($provider,['commons','openverse'],true)&&$key==='')throw new InvalidArgumentException('El administrador debe configurar la API de '.STOCK_PROVIDERS[$provider].'.');
 $q=$db->prepare('SELECT document FROM stock_search_cache WHERE cache_key=? AND expires_at>UTC_TIMESTAMP()');$q->execute([$hash]);$cached=$q->fetchColumn();
 if(is_string($cached))return ['cache'=>$hash,'items'=>json_decode($cached,true,512,JSON_THROW_ON_ERROR)];
 if($provider==='commons'){$url='https://commons.wikimedia.org/w/api.php?'.http_build_query(['action'=>'query','generator'=>'search','gsrnamespace'=>6,'gsrsearch'=>$query.' filetype:'.($kind==='video'?'video':'bitmap'),'gsrlimit'=>50,'gsroffset'=>($page-1)*50,'prop'=>'imageinfo','iiprop'=>'url|size|mime|extmetadata','iiurlwidth'=>480,'format'=>'json','formatversion'=>2]);$headers=['Accept: application/json'];}
 elseif($provider==='openverse'){$url='https://api.openverse.org/v1/images/?'.http_build_query(['q'=>$query,'license'=>'cc0','source'=>'wikimedia,stocksnap','page_size'=>20,'page'=>$page]);$headers=['Accept: application/json'];}
 elseif($provider==='pexels'){$url='https://api.pexels.com/'.($kind==='image'?'v1/search':'v1/videos/search').'?'.http_build_query(['query'=>$query,'per_page'=>15,'page'=>$page]);$headers=['Authorization: '.$key];}
 else{$url='https://pixabay.com/api/'.($kind==='video'?'videos/':'').'?'.http_build_query(['key'=>$key,'q'=>$query,'per_page'=>15,'page'=>$page,'safesearch'=>'true']+($kind==='image'?['image_type'=>'photo']:[]));$headers=[];}
 $raw=($http??'stock_http')($provider,$url,$headers,'api',2*1024*1024);$data=json_decode($raw,true,512,JSON_THROW_ON_ERROR);if(!is_array($data)||isset($data['error'])||isset($data['detail']))throw new RuntimeException('Respuesta de búsqueda no válida');
 $items=stock_results($provider,$kind,$data,$query);
 $db->prepare("INSERT INTO stock_search_cache(cache_key,provider,document,expires_at) VALUES(?,?,?,DATE_ADD(UTC_TIMESTAMP(),INTERVAL 24 HOUR)) ON DUPLICATE KEY UPDATE document=VALUES(document),expires_at=VALUES(expires_at)")->execute([$hash,$provider,json_encode($items,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE)]);
 if(!$items&&$provider!=='pixabay')$db->prepare('UPDATE stock_search_cache SET expires_at=DATE_ADD(UTC_TIMESTAMP(),INTERVAL 5 MINUTE) WHERE cache_key=?')->execute([$hash]);
 $db->exec("DELETE FROM stock_search_cache WHERE expires_at<UTC_TIMESTAMP() LIMIT 100");
 return ['cache'=>$hash,'items'=>$items];
}
/** Validate explicit user-selected clip ranges; full asset remains the default. */
function stock_clip_range(mixed $start,mixed $duration):?array {
 if($start===''&&$duration==='')return null;
 if(!is_string($start)||!is_string($duration)||!preg_match('/^[0-9]{1,4}$/D',$start)||!preg_match('/^[0-9]{1,2}$/D',$duration))throw new InvalidArgumentException('Indica segundos enteros para el inicio y la duración.');
 $s=(int)$start;$d=(int)$duration;
 if($s>3600||$d<1||$d>30)throw new InvalidArgumentException('Inicio entre 0 y 3600 s; duración entre 1 y 30 s.');
 return ['start'=>$s,'duration'=>$d];
}
function stock_import(PDO $db,int $tenant,int $brand,int $actor,string $cache,string $id,?array $clip=null):int {
 if(!preg_match('/^[a-f0-9]{64}$/D',$cache)||!preg_match('/^(?:[0-9]{1,20}|[a-f0-9-]{36})$/D',$id))throw new InvalidArgumentException('Selección no válida');
 $q=$db->prepare('SELECT b.id FROM brands b JOIN tenants t ON t.id=b.tenant_id AND t.active=1 WHERE b.id=? AND b.tenant_id=?');$q->execute([$brand,$tenant]);if(!$q->fetchColumn())throw new InvalidArgumentException('Marca no disponible');
 $q=$db->prepare('SELECT provider,document FROM stock_search_cache WHERE cache_key=? AND expires_at>UTC_TIMESTAMP()');$q->execute([$cache]);$row=$q->fetch();if(!$row)throw new InvalidArgumentException('La búsqueda ha caducado. Vuelve a buscar.');
 $provider=$row['provider'];$item=null;foreach(json_decode($row['document'],true,512,JSON_THROW_ON_ERROR) as $x)if($x['id']===$id){$item=$x;break;}
 if(!$item||!isset(STOCK_PROVIDERS[$provider])||!stock_url($provider,$item['media'],'media')||!stock_url($provider,$item['source'],'source'))throw new InvalidArgumentException('Recurso no disponible');
 $dedup=$db->prepare('SELECT id FROM brand_resources WHERE tenant_id=? AND brand_id=? AND source_provider=? AND source_ref=?');
 if($provider==='openverse'&&($item['license']??'')!=='cc0')throw new InvalidArgumentException('Solo se permite CC0 en Openverse');
 $licenseUrl=STOCK_LICENSES[$provider];
 if($provider==='commons'){
  $licenseUrl=match($item['license']??''){'cc0'=>STOCK_LICENSES['commons'],'pd'=>'https://creativecommons.org/publicdomain/mark/1.0/',default=>throw new InvalidArgumentException('Licencia de Commons no admitida')};
  if(($item['license_url']??'')!==$licenseUrl)throw new InvalidArgumentException('La licencia del recurso no está confirmada');
 }
 if($clip!==null){
  if($item['kind']!=='video'||!is_int($clip['start']??null)||!is_int($clip['duration']??null))throw new InvalidArgumentException('Solo se pueden recortar vídeos.');
  $clip=stock_clip_range((string)$clip['start'],(string)$clip['duration']);
  if(!empty($item['duration'])&&$clip['start']>=(int)$item['duration'])throw new InvalidArgumentException('El inicio supera la duración del vídeo.');
 }
 $ref=$item['kind'].':'.$id.($clip===null?'':':'.$clip['start'].':'.$clip['duration']);$args=[$tenant,$brand,$provider,$ref];$dedup->execute($args);if($existing=$dedup->fetchColumn())return (int)$existing;
 asset_require_space(STOCK_MAX_BYTES);$root=asset_root();if(!is_dir($root)&&!mkdir($root,0700,true))throw new RuntimeException('Almacenamiento no disponible');
 $name=bin2hex(random_bytes(24));$path=$root.'/'.$name;$keep=false;
 $f=fopen($path,'xb');if(!$f)throw new RuntimeException('No se pudo crear archivo');
 try{
  try{if(!chmod($path,0600))throw new RuntimeException('No se pudo proteger archivo');stock_http($provider,$item['media'],[],'media',STOCK_MAX_BYTES,$f);}finally{fclose($f);}
  if($item['kind']==='video'&&($provider==='commons'||$clip!==null)){
   require_once __DIR__.'/StockSelection.php';
   $converted=stock_normalize_video($path,$clip['duration']??60,$clip['start']??0);
   try{if(!rename($converted,$path))throw new RuntimeException('No se pudo guardar el clip convertido');chmod($path,0600);}finally{if(is_file($converted))@unlink($converted);}
  }
  clearstatcache(true,$path);$mime=asset_type($path);$bytes=filesize($path);if(!$bytes||$bytes>STOCK_MAX_BYTES||($item['kind']==='video'?$mime!=='video/mp4':!str_starts_with($mime,'image/')))throw new InvalidArgumentException('El archivo no coincide con el tipo seleccionado');
  $db->beginTransaction();$q=$db->prepare('SELECT id FROM brands WHERE id=? AND tenant_id=? FOR UPDATE');$q->execute([$brand,$tenant]);if(!$q->fetchColumn())throw new InvalidArgumentException('Marca no disponible');
  $dedup->execute($args);if($existing=$dedup->fetchColumn()){$db->commit();return (int)$existing;}
  $ext=match($mime){'video/mp4'=>'.mp4','image/png'=>'.png',default=>'.jpg'};
  $prov=['origin'=>'stock','library_keep'=>true,'rights_review_required'=>true,'display_title'=>mb_substr($item['title'],0,180),'description'=>mb_substr($item['title'],0,180),'tags'=>array_values(array_filter(array_map('trim',explode(',',mb_substr($item['title'],0,180))))),'source_original_id'=>$id,'clip'=>$clip,'acquired'=>gmdate('c')];
  $db->prepare('INSERT INTO brand_resources(tenant_id,brand_id,filename,original_name,mime,bytes,provenance,source_provider,source_ref,source_url,source_author,source_license,source_imported_at) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,UTC_TIMESTAMP())')->execute([$tenant,$brand,$name,mb_substr($item['title'],0,180).($clip===null?'':' · '.$clip['start'].'s-'.$clip['duration'].'s').$ext,$mime,$bytes,json_encode($prov,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE),$provider,$ref,$item['source'],$item['author'],$licenseUrl]);
  $resource=(int)$db->lastInsertId();audit($db,$actor,$tenant,'stock.imported','resource:'.$resource,['provider'=>$provider,'ref'=>$ref]);$db->commit();$keep=true;return $resource;
 }finally{if($db->inTransaction())$db->rollBack();if(!$keep&&is_file($path))unlink($path);}
}
