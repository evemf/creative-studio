<?php
declare(strict_types=1);
/** Tiempo de Sabadell para la oficina. Fuente: MET Norway (CC BY 4.0 / NLOD), citada en la interfaz. */
const OFFICE_WEATHER_URL='https://api.met.no/weatherapi/locationforecast/2.0/compact?lat=41.5463&lon=2.1086';

/** Reduce la respuesta a la hora en curso. Devuelve null si el dato no cubre el momento pedido. */
function office_weather_parse(string $json,int $now):?array {
 $data=json_decode($json,true);$best=null;
 foreach($data['properties']['timeseries']??[] as $row){$t=strtotime((string)($row['time']??''));if($t===false)continue;if($t<=$now||$best===null)$best=[$t,$row['data']??[]];if($t>$now)break;}
 if($best===null||abs($now-$best[0])>5400)return null;
 $d=$best[1]['instant']['details']??[];$next=$best[1]['next_1_hours']??$best[1]['next_6_hours']??[];$symbol=(string)($next['summary']['symbol_code']??'');
 if(!preg_match('/^[a-z_]{3,60}$/',$symbol)||!isset($d['air_temperature']))return null;
 return ['symbol'=>$symbol,'temperature'=>round((float)$d['air_temperature'],1),'cloud'=>(float)($d['cloud_area_fraction']??0),'wind'=>(float)($d['wind_speed']??0),'precipitation'=>(float)($next['details']['precipitation_amount']??0),'at'=>gmdate('c',$best[0])];
}

/** @return array{status:int,body:string,expires:int,modified:string} */
function office_weather_fetch(string $modified):array {
 $out=['status'=>0,'body'=>'','expires'=>0,'modified'=>''];$ch=curl_init(OFFICE_WEATHER_URL);$headers=['Accept: application/json'];if($modified!=='')$headers[]='If-Modified-Since: '.$modified;
 curl_setopt_array($ch,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_TIMEOUT=>6,CURLOPT_CONNECTTIMEOUT=>3,CURLOPT_ENCODING=>'',CURLOPT_FOLLOWLOCATION=>false,CURLOPT_PROTOCOLS=>CURLPROTO_HTTPS,CURLOPT_USERAGENT=>'CreativeStudio/1.0 https://studio.eveliax.com',CURLOPT_HTTPHEADER=>$headers,
  CURLOPT_HEADERFUNCTION=>static function($c,string $line)use(&$out):int{if(stripos($line,'Expires:')===0)$out['expires']=(int)strtotime(trim(substr($line,8)));elseif(stripos($line,'Last-Modified:')===0)$out['modified']=trim(substr($line,14));return strlen($line);}]);
 $body=curl_exec($ch);$out['status']=(int)curl_getinfo($ch,CURLINFO_RESPONSE_CODE);$out['body']=is_string($body)?$body:'';return $out;
}

/** Una sola consulta compartida por todos los clientes; nunca antes de lo que indica Expires ni de 10 minutos. */
function office_weather(?callable $fetch=null,?int $now=null,?string $file=null):?array {
 $now??=time();$fetch??='office_weather_fetch';$file??=sys_get_temp_dir().'/studio-office-weather-v1.json';
 $h=@fopen($file,'c+');if(!$h)return null;
 try{
  $locked=flock($h,LOCK_EX|LOCK_NB);if(!$locked)flock($h,LOCK_SH);
  $cache=json_decode((string)stream_get_contents($h),true);if(!is_array($cache))$cache=['next'=>0,'modified'=>'','body'=>''];
  if($locked&&$now>=(int)($cache['next']??0)){
   $r=$fetch((string)($cache['modified']??''));
   if($r['status']===200&&office_weather_parse($r['body'],$now)!==null){$cache['body']=$r['body'];$cache['modified']=$r['modified'];}
   $ok=in_array($r['status'],[200,304],true);$cache['next']=$ok?max($now+600,min($now+7200,(int)$r['expires']))+random_int(0,60):$now+600;
   ftruncate($h,0);rewind($h);fwrite($h,json_encode($cache,JSON_THROW_ON_ERROR));fflush($h);
  }
  return office_weather_parse((string)($cache['body']??''),$now);
 }finally{flock($h,LOCK_UN);fclose($h);}
}
