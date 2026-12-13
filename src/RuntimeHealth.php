<?php
declare(strict_types=1);
require_once __DIR__.'/Assets.php';
/** Local evidence of cron activity. Does not imply jobs succeeded or providers work. */
function runtime_health_path(string $kind):string {
 if(!in_array($kind,['worker','publisher'],true))throw new InvalidArgumentException('Proceso desconocido');
 return asset_root().'/.runtime-'.$kind.'.json';
}
function runtime_health_mark(string $kind,string $phase):void {
 if(!in_array($phase,['started','finished','disabled'],true))return;
 try {
  $root=asset_root();if(!is_dir($root)&&!@mkdir($root,0700,true)&&!is_dir($root))return;
  $tmp=tempnam($root,'.runtime-');if($tmp===false)return;
  try{if(@chmod($tmp,0600)&&file_put_contents($tmp,json_encode(['phase'=>$phase,'at'=>time()],JSON_THROW_ON_ERROR),LOCK_EX)!==false)@rename($tmp,runtime_health_path($kind));}finally{if(is_file($tmp))@unlink($tmp);}
 }catch(Throwable $e){error_log('Runtime heartbeat unavailable');}
}
function runtime_health_status(string $kind,?int $now=null):array {
 $path=runtime_health_path($kind);$raw=is_file($path)?@file_get_contents($path,false,null,0,2048):false;$data=is_string($raw)?json_decode($raw,true):null;
 if(!is_array($data)||!is_int($data['at']??null)||!in_array($data['phase']??null,['started','finished','disabled'],true))return ['state'=>'unknown','detail'=>'Sin evidencia de ejecución reciente'];
 $now??=time();$age=$now-$data['at'];if($age<0||$age>900)return ['state'=>'stale','detail'=>'Última señal: '.gmdate('Y-m-d H:i:s',$data['at']).' UTC'];
 if($data['phase']==='disabled')return ['state'=>'disabled','detail'=>$kind==='worker'?'Worker desactivado':'Proceso ejecutado, publicación desactivada'];
 return ['state'=>'recent','detail'=>'Señal reciente: '.gmdate('Y-m-d H:i:s',$data['at']).' UTC · '.($data['phase']==='started'?'inicio de ciclo':'fin de ciclo')];
}
