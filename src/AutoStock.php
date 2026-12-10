<?php
declare(strict_types=1);
require_once __DIR__.'/StockMedia.php';
require_once __DIR__.'/Campaigns.php';
require_once __DIR__.'/MediaTools.php';

/** Only send public, generic search phrases; never send brand documents or customer names. */
const AUTO_STOCK_TOPICS=[
 'nature'=>'forest landscape','coffee'=>'coffee beans','food'=>'fresh vegetables','work'=>'desk workspace',
 'travel'=>'mountain landscape','sport'=>'running track','education'=>'books library','craft'=>'woodworking tools',
 'technology'=>'computer keyboard','wellness'=>'green leaves','design'=>'abstract texture','sea'=>'ocean waves'
];
function auto_stock_rank(array $items,string $query,int $w,int $h):array {
 $wanted=campaign_resource_tokens($query);$ranked=[];
 foreach($items as $item){
  if(($item['license']??'')!=='cc0')continue;
  $matches=count(array_intersect($wanted,campaign_resource_tokens((string)$item['title'])));
  if(!$matches)continue;
  $iw=(int)($item['width']??0);$ih=(int)($item['height']??0);
  if(min($iw,$ih)<480)continue;
  $item['rank']=$matches*10-abs(log(($iw/$ih)/($w/$h)))*4+min(3,min($iw,$ih)/720);
  $ranked[]=$item;
 }
 usort($ranked,fn($a,$b)=>($b['rank']<=>$a['rank'])?:strcmp($a['id'],$b['id']));
 return $ranked;
}
/** Select from explicit CC0 results. The output remains a proposal, not clearance to publish. */
function auto_stock_usable(string $file,string $kind):bool {
 try{
  if($kind==='image'){$d=@getimagesize($file);return $d&&in_array($d['mime'],['image/jpeg','image/png'],true)&&min($d[0],$d[1])>=480;}
  $p=media_streams('/usr/bin/ffprobe',$file);return !empty($p['video'])&&min($p['video']['width'],$p['video']['height'])>=480&&$p['duration']>=8;
 }catch(Throwable $e){return false;}
}
function auto_stock_select(PDO $db,array $cfg,int $tenant,int $brand,int $user,string $topic,string $kind,int $w,int $h):?array {
 if(!isset(AUTO_STOCK_TOPICS[$topic])||!in_array($kind,['image','video'],true)||$w<1||$h<1)throw new InvalidArgumentException('Tema o formato no válido');
 $query=AUTO_STOCK_TOPICS[$topic];
 $s=$db->prepare('SELECT b.id FROM brands b JOIN tenants t ON t.id=b.tenant_id AND t.active=1 WHERE b.id=? AND b.tenant_id=?');$s->execute([$brand,$tenant]);if(!$s->fetchColumn())throw new InvalidArgumentException('Marca no disponible');
 $lock=substr('auto-stock:'.hash('sha256',"$tenant:$brand:$topic:$kind"),0,64);
 $s=$db->prepare('SELECT GET_LOCK(?,0)');$s->execute([$lock]);if(!$s->fetchColumn())return null;
 try{
  // Existing matching library resources first. No remote search for a suitable asset.
  $s=$db->prepare("SELECT id,original_name,mime,filename,source_provider,source_license FROM brand_resources WHERE tenant_id=? AND brand_id=? AND ".($kind==='video'?"mime='video/mp4'":"mime IN ('image/jpeg','image/png')")." ORDER BY id DESC LIMIT 200");
  $s->execute([$tenant,$brand]);$rows=$s->fetchAll();
  $rid=campaign_resource_match(['title'=>$query,'visuals'=>''],$rows);
  if($rid)foreach($rows as $r)if((int)$r['id']===$rid&&preg_match('/^[a-f0-9]{48}$/D',$r['filename'])&&is_file(asset_root().'/'.$r['filename'])&&auto_stock_usable(asset_root().'/'.$r['filename'],$kind))return ['resource'=>$rid,'source'=>'library','review_required'=>true];
  $found=stock_search($db,$cfg,'commons',$kind,$query);
  foreach(array_slice(auto_stock_rank($found['items'],$query,$w,$h),0,2) as $item){
   try{
    $rid=stock_import($db,$tenant,$brand,$user,$found['cache'],(string)$item['id']);
    $q=$db->prepare('SELECT filename FROM brand_resources WHERE tenant_id=? AND brand_id=? AND id=?');$q->execute([$tenant,$brand,$rid]);$file=$q->fetchColumn();
    if(!is_string($file)||!preg_match('/^[a-f0-9]{48}$/D',$file)||!auto_stock_usable(asset_root().'/'.$file,$kind))continue;
    $db->prepare("UPDATE brand_resources SET provenance=JSON_SET(COALESCE(provenance,JSON_OBJECT()),'$.origin','stock_auto','$.source_url',?,'$.license','CC0','$.rights_review_required',true) WHERE id=? AND tenant_id=? AND brand_id=?")->execute([$item['source'],$rid,$tenant,$brand]);
    return ['resource'=>$rid,'source'=>'commons','license'=>'CC0','source_url'=>$item['source'],'review_required'=>true];
   }catch(InvalidArgumentException|RuntimeException $e){error_log('Auto stock candidate refused: '.get_class($e));}
  }
  return null;
 }finally{$db->prepare('SELECT RELEASE_LOCK(?)')->execute([$lock]);}
}
