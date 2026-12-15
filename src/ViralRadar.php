<?php
declare(strict_types=1);
require_once __DIR__.'/OpenResearch.php';
require_once __DIR__.'/MediaTools.php';

/** Only external watch pages, never media download URLs or user-selected network destinations. */
function viral_watch_url(string $url): ?string {
 $p=parse_url(trim($url)); if(!is_array($p)||($p['scheme']??'')!=='https'||isset($p['user'])||isset($p['pass'])||isset($p['port']))return null;
 $host=strtolower($p['host']??'');$path=$p['path']??''; $id='';
 if(in_array($host,['youtube.com','www.youtube.com','m.youtube.com'],true)){
  if(preg_match('~^/shorts/([A-Za-z0-9_-]{11})/?$~D',$path,$m))return 'https://www.youtube.com/shorts/'.$m[1];
  if($path==='/watch'){parse_str($p['query']??'',$q);$id=$q['v']??'';}
 }elseif($host==='youtu.be'&&preg_match('~^/([A-Za-z0-9_-]{11})/?$~D',$path,$m))$id=$m[1];
 elseif(in_array($host,['instagram.com','www.instagram.com'],true)&&preg_match('~^/(reel|p)/([A-Za-z0-9_-]{1,64})/?$~D',$path,$m))return 'https://www.instagram.com/'.$m[1].'/'.$m[2].'/';
 elseif(in_array($host,['tiktok.com','www.tiktok.com'],true)&&preg_match('~^/@([A-Za-z0-9_.]{1,32})/video/([0-9]{1,24})/?$~D',$path,$m))return 'https://www.tiktok.com/@'.$m[1].'/video/'.$m[2];
 if(is_string($id)&&preg_match('/^[A-Za-z0-9_-]{11}$/D',$id))return 'https://www.youtube.com/watch?v='.$id;
 return null;
}
function viral_search_results(string $raw):array {
 $data=json_decode($raw,true,32,JSON_THROW_ON_ERROR);$out=[];
 foreach(array_slice(is_array($data['results']??null)?$data['results']:[],0,60) as $hit){
  if(!is_array($hit)||!is_string($hit['url']??null)||!($url=viral_watch_url($hit['url']))||isset($out[$url]))continue;
  $out[$url]=['url'=>$url,'title'=>mb_substr(strip_tags(is_string($hit['title']??null)?$hit['title']:''),0,240),'note'=>mb_substr(strip_tags(is_string($hit['content']??null)?$hit['content']:''),0,350),'metrics_verified'=>false];
  if(count($out)>=20)break;
 }return array_values($out);
}
function viral_search(array $config,string $query,string $network):array {
 $query=trim($query);if($query===''||!preg_match('//u',$query)||mb_strlen($query)>120)throw new InvalidArgumentException('Introduce un tema de hasta 120 caracteres.');
 $suffix=match($network){'youtube'=>' site:youtube.com/shorts','instagram'=>' site:instagram.com/reel','tiktok'=>' site:tiktok.com','all'=>'',default=>throw new InvalidArgumentException('Red no válida')};
 $url=open_research_url($config,mb_strcut($query.' viral '.$suffix,0,180));if(!$url)throw new RuntimeException('El buscador SearXNG no está configurado.');
 $raw='';$ch=curl_init($url.'&categories=videos');
 curl_setopt_array($ch,[CURLOPT_CONNECTTIMEOUT=>4,CURLOPT_TIMEOUT=>12,CURLOPT_FOLLOWLOCATION=>false,CURLOPT_PROTOCOLS=>CURLPROTO_HTTP|CURLPROTO_HTTPS,CURLOPT_HTTPHEADER=>['Accept: application/json'],CURLOPT_WRITEFUNCTION=>static function($ch,$chunk)use(&$raw){if(strlen($raw)+strlen($chunk)>2000000)return 0;$raw.=$chunk;return strlen($chunk);}]);
 try{$ok=curl_exec($ch);$status=curl_getinfo($ch,CURLINFO_RESPONSE_CODE);}finally{curl_close($ch);}
 if(!$ok||$status!==200)throw new RuntimeException('No se pudo consultar el buscador. Puedes introducir un enlace manualmente.');
 return array_values(array_filter(viral_search_results($raw),static fn($r)=>$network==='all'||str_contains((string)parse_url($r['url'],PHP_URL_HOST),$network.'.com')));
}
/** Estimate editing rhythm from 2 fps grayscale samples. A visual change is not necessarily a cut. */
function viral_frame_changes(string $raw,int $pixels=576):array {
 if($pixels<1||strlen($raw)%$pixels!==0||strlen($raw)>$pixels*122)throw new InvalidArgumentException('Muestras inválidas');
 $n=intdiv(strlen($raw),$pixels);$changes=[];
 for($i=1;$i<$n;$i++){
  $sum=0;for($j=0;$j<$pixels;$j++)$sum+=abs(ord($raw[$i*$pixels+$j])-ord($raw[($i-1)*$pixels+$j]));
  if($sum/$pixels>=35)$changes[]=round($i/2,1);
 }
 return ['sample_count'=>$n,'visual_changes_seconds'=>$changes,'sample_interval_seconds'=>0.5];
}
function viral_measure(array $config,string $path):array {
 if(!is_file($path)||filesize($path)>50*1024*1024)throw new InvalidArgumentException('Referencia: máximo 50 MB.');
 $p=media_streams((string)($config['ffprobe_binary']??'/usr/bin/ffprobe'),$path);
 if(!$p['video']||!is_finite($p['duration'])||$p['duration']<=0||$p['duration']>180)throw new InvalidArgumentException('Referencia: vídeo de hasta 180 segundos.');
 $tmp=tempnam(sys_get_temp_dir(),'viral-');if($tmp===false)throw new RuntimeException('Temporal no disponible');
 try{
  media_ffmpeg((string)($config['ffmpeg_binary']??'/usr/bin/ffmpeg'),['-protocol_whitelist','file','-threads','2','-i',$path,'-t','60','-map','0:v:0','-an','-sn','-dn','-vf','fps=2,scale=32:18:flags=area,format=gray','-frames:v','120','-threads','1','-f','rawvideo',$tmp],30);
  $raw=file_get_contents($tmp,false,null,0,576*122);if(!is_string($raw)||$raw==='')throw new RuntimeException('No se pudieron analizar fotogramas');
  return ['duration_seconds'=>round($p['duration'],2),'width'=>$p['video']['width'],'height'=>$p['video']['height'],'has_audio'=>$p['audio']!==null,'analyzed_seconds'=>min(60,$p['duration'])]+viral_frame_changes($raw);
 }finally{@unlink($tmp);}
}
function viral_text(mixed $v,int $limit,bool $required=true):string {
 if(!is_string($v)||!preg_match('//u',$v)||mb_strlen($v)>$limit||($required&&trim($v)===''))throw new InvalidArgumentException('Revisa los textos y sus límites.');
 return trim($v);
}
function viral_validate_plan(array $v):array {
 $out=[];foreach(['style','concept','hook','storyboard','direction','caption'] as $k)$out[$k]=viral_text($v[$k]??null,$k==='storyboard'?1400:500);
 return $out;
}
function viral_production_brief(array $plan,string $language,int $duration):string {
 if(!in_array($language,['ca','es','en','fr'],true)||!in_array($duration,[10,15,20,30],true))throw new InvalidArgumentException('Idioma o duración no válidos');
 $p=viral_validate_plan($plan);
 return 'Crea un reel original de '.$duration.' segundos en '.['ca'=>'catalán','es'=>'castellano','en'=>'inglés','fr'=>'francés'][$language].'. Vídeo vertical 9:16. No reutilices el vídeo, audio, personajes, guion ni fotogramas de terceros. Respeta los recursos e identidad de la marca. Concepto: '.$p['concept']."\nGancho: ".$p['hook']."\nStoryboard: ".$p['storyboard']."\nDirección visual y ritmo: ".$p['direction']."\nTexto de publicación: ".$p['caption'];
}
