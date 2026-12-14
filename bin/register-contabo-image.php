<?php
declare(strict_types=1);
// Privileged CLI only; token is read from stdin, never argv or output.
if (PHP_SAPI !== 'cli') exit(1);
require __DIR__.'/../src/core.php';
require_once __DIR__.'/../src/ImageEngine.php';
if (($argv[1]??'')!=='--confirm-fixed-hosting' || !ctype_digit($argv[2]??'')) {
    fwrite(STDERR,"Uso: php bin/register-contabo-image.php --confirm-fixed-hosting <superadmin_id> (token por stdin)\n"); exit(2);
}
$tmp=null;
try {
    $token=trim(stream_get_contents(STDIN,257));
    if (!preg_match('/^[a-f0-9]{64}$/D',$token)) throw new RuntimeException('Token inválido');
    $db=db();$c=studio_config();$uid=(int)$argv[2];
    $q=$db->prepare('SELECT id FROM users WHERE id=? AND active=1 AND platform_admin=1');
    $q->execute([$uid]);if(!$q->fetchColumn())throw new RuntimeException('Superadministrador activo requerido');
    $url='http://eveliax-image:7860';
    $state=image_engine_state($db,'worker');
    if (!empty($state['settings']['url']) && $state['settings']['url']!==$url) throw new RuntimeException('Ya hay otro worker configurado; no se sustituye automáticamente');
    $tmp=tempnam(sys_get_temp_dir(),'imgprobe-');
    if($tmp===false)throw new RuntimeException('Temporal no disponible');
    $im=imagecreatetruecolor(128,128);
    imagefill($im,0,0,0xf0f0f0);
    imagefilledellipse($im,64,64,70,90,0x354e72);
    imagepng($im,$tmp);imagedestroy($im);
    $settings=['url'=>$url];
    foreach(['remove_bg'=>128,'upscale'=>256,'retouch'=>128] as $op=>$size){
        $bytes=image_worker_execute($settings,$token,$op,['scale'=>2],$tmp,null);
        $info=@getimagesizefromstring($bytes);
        if(!$info || $info['mime']!=='image/png'||$info[0]!==$size||$info[1]!==$size) throw new RuntimeException('Respuesta inválida: '.$op);
        echo 'OK '.$op.PHP_EOL;
    }
    $db->beginTransaction();
    try {
        image_engine_save($db,'worker',['url'=>$url,'daily_cap'=>$state['settings']['daily_cap']??500,'attestation'=>'fixed_hosting','evidence'=>'VPS Contabo de cuota fija, confirmado por operador '.gmdate('Y-m-d'),'advanced_retouch'=>1,'enabled'=>1],$uid);
        service_store_key($db,$c,'image_worker',$token,$uid);
        $db->commit();
    } catch(Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
    echo "Worker propio conectado y autorizado; no se han usado GPUs de pago.\n";
} catch(Throwable $e){fwrite(STDERR,'No se ha registrado el worker: '.$e->getMessage().PHP_EOL);exit(1);}
finally{if(is_string($tmp)&&is_file($tmp))unlink($tmp);}
