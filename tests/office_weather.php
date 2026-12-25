<?php
declare(strict_types=1);
require __DIR__.'/../src/OfficeWeather.php';
$now=1798207200;$row=static fn(int $t,string $s,float $c)=>['time'=>gmdate('Y-m-d\TH:i:s\Z',$t),'data'=>['instant'=>['details'=>['air_temperature'=>9.44,'cloud_area_fraction'=>$c,'wind_speed'=>3.2]],'next_1_hours'=>['summary'=>['symbol_code'=>$s],'details'=>['precipitation_amount'=>.8]]]];
$json=json_encode(['properties'=>['timeseries'=>[$row($now-1800,'rain',98),$row($now+1800,'clearsky_day',0)]]]);
$check=static function(bool $ok,string $m):void{if(!$ok){fwrite(STDERR,"FALLO: $m\n");exit(1);}};
$w=office_weather_parse($json,$now);$check($w!==null&&$w['symbol']==='rain'&&$w['temperature']===9.4&&$w['precipitation']===.8,'hora en curso');
$check(office_weather_parse($json,$now+90000)===null,'dato caducado');$check(office_weather_parse('<html>',$now)===null,'respuesta inválida');
$file=tempnam(sys_get_temp_dir(),'weather-test-');$calls=0;$fetch=static function(string $m)use(&$calls,$json,$now):array{$calls++;return ['status'=>$calls===1?200:500,'body'=>$calls===1?$json:'','expires'=>$now+1200,'modified'=>'x'];};
$check(office_weather($fetch,$now,$file)['symbol']==='rain','primera consulta');office_weather($fetch,$now+300,$file);$check($calls===1,'respeta la caché');
$check(office_weather($fetch,$now+1400,$file)!==null&&$calls===2,'conserva el dato si falla el servicio');office_weather($fetch,$now+1500,$file);$check($calls===2,'no insiste tras un fallo');unlink($file);
echo "Office weather OK\n";
