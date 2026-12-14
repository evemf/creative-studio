<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit(1);
require __DIR__.'/../src/core.php';
require_once __DIR__.'/../src/AutoProposals.php';
$cmd=$argv[1]??'status';
$opts=[];foreach(array_slice($argv,2) as $arg)if(preg_match('/^--([a-z-]+)=(.+)$/D',$arg,$m))$opts[$m[1]]=$m[2];
$db=db();
try{
 if($cmd==='diagnose'){echo json_encode(auto_proposal_idle_report($db,studio_config()),JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR)."\n";exit;}
 if($cmd==='status'){
  $rows=$db->query("SELECT a.id,a.tenant_id,a.brand_id,a.shared,a.platform,a.topic,a.status,a.order_id,a.error,i.id item_id,i.kind,i.status item_status,i.error item_error,i.result_resource_id,s.created_at shared_at FROM auto_proposal_batches a LEFT JOIN production_items i ON i.order_id=a.order_id AND i.tenant_id=a.tenant_id AND i.brand_id=a.brand_id LEFT JOIN shared_proposal_media s ON s.item_id=i.id ORDER BY a.id DESC,i.position LIMIT 40")->fetchAll();
  echo json_encode($rows,JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR)."\n";exit;
 }
 if($cmd==='queue'){
  $id=auto_proposal_enqueue($db,(int)($opts['tenant']??0),(int)($opts['brand']??0),(int)($opts['user']??0),(string)($opts['platform']??'instagram'),(string)($opts['topic']??'design'),(string)($opts['mode']??'neural'),($opts['shared']??'0')==='1');
  echo "Lote $id en cola. No se ha generado ni facturado todavía.\n";exit;
 }
 if($cmd==='share'){auto_proposal_share($db,(int)($opts['item']??0),(int)($opts['user']??0));echo "Muestra revisada disponible en la colección compartida.\n";exit;}
 if($cmd==='unshare'){
  $u=(int)($opts['user']??0);$q=$db->prepare('SELECT 1 FROM users WHERE id=? AND active=1 AND platform_admin=1');$q->execute([$u]);if(!$q->fetchColumn())throw new InvalidArgumentException('Solo operador');
  $i=(int)($opts['item']??0);$db->prepare('DELETE FROM shared_proposal_media WHERE item_id=?')->execute([$i]);audit($db,$u,null,'proposal.unshare','item:'.$i);echo "Muestra retirada.\n";exit;
 }
 throw new InvalidArgumentException('Comandos: status, diagnose, queue --tenant=N --brand=N --user=N --platform=instagram --topic=design --mode=neural --shared=1, share --item=N --user=N, unshare --item=N --user=N');
}catch(Throwable $e){fwrite(STDERR,$e->getMessage()."\n");exit(1);}
