<?php
declare(strict_types=1);
/** Editorial geometry in actual canvas pixels, excluding mobile chrome and the visual centre. */
function proposal_headline_geometry(int $w,int $h):array {
 $vertical=$h/$w>1.5;
 $x=(int)round($w*.075);
 $bottom=(int)round($h*($vertical?.77:.92));
 $height=(int)round($w*.145);
 $y=$bottom-$height;
 return ['x'=>$x,'y'=>$y,'w'=>(int)round($w*($vertical?.72:.85)),'h'=>$height,'fade_y'=>(int)round($h*($vertical?.53:.57)),'bottom'=>$bottom,'max_size'=>(int)round($w*.054)];
}
function proposal_headline_useful(string $text,string $brand=''):bool {
 $s=mb_strtolower(trim(preg_replace('/\s+/u',' ',$text)??''));
 if(mb_strlen($s)<5||mb_strlen($s)>60)return false;
 $b=mb_strtolower(trim($brand));
 $s=rtrim($s,'.!?');
 if($b!==''&&($s===$b||in_array($s,['descubre '.$b,'descobreix '.$b,'discover '.$b,'conoce '.$b,'coneix '.$b],true)))return false;
 return !preg_match('/^(descubre|descobreix|discover|conoce|coneix)\s+eveliax$/iu',$s);
}

/** Rebuild the design from the unflattened original and editable headline/scrim layers. */
function proposal_image_document(int $resource,int $w,int $h,string $hook,array $kit):array {
 require_once __DIR__.'/DesignStudio.php';
 require_once __DIR__.'/CreativeDirector.php';
 $format=$h/$w>1.5?'story':($h>$w?'portrait':($w>$h?'wide':'square'));
 [$W,$H]=DESIGN_FORMATS[$format];$g=proposal_headline_geometry($W,$H);
 $roles=cd_brand_roles($kit);
 $layers=[['type'=>'image','name'=>'image:original','resource'=>$resource,'x'=>0,'y'=>0,'w'=>$W,'h'=>$H,'fit'=>'cover']];
 if(trim($hook)!==''){
  $layers[]=cd_rect('headline-scrim',0,$g['fade_y'],$W,$H-$g['fade_y'],$roles['dark'],['fade'=>'down','opacity'=>.93]);
  $layers[]=cd_fit(cd_text('headline',$hook,$g['x'],$g['y'],$g['w'],$g['h'],$kit['heading_font']??'modern',800,'#ffffff',['lineHeight'=>1.12,'shadow'=>true]),40,$g['max_size']);
 }
 return studio_document(['format'=>$format,'pages'=>[['background'=>$roles['dark'],'layers'=>$layers]]]);
}
/** Read the verified original, never the flattened composite, when making a draft editable. */
function proposal_seed_image_document(PDO $db,int $tenant,int $brand,int $publication,array $provenance):void {
 $id=(int)($provenance['image_resource']??0);if(!$id)return;
 require_once __DIR__.'/LicenseRegistry.php';
 $q=$db->prepare("SELECT * FROM brand_resources WHERE id=? AND tenant_id=? AND brand_id=? AND mime IN ('image/jpeg','image/png')");
 $q->execute([$id,$tenant,$brand]);$r=$q->fetch();if(!$r)return;
 studio_license_assert_sources([studio_license_resource($r)]);
 $name=$r['filename'];
 if(!is_string($name)||!preg_match('/^[a-f0-9]{48}$/D',$name)||!is_file(asset_root().'/'.$name))return;
 $q=$db->prepare('SELECT name FROM brands WHERE tenant_id=? AND id=?');$q->execute([$tenant,$brand]);$brandName=(string)$q->fetchColumn();
 $hook=trim((string)($provenance['visual_hook']??''));if(!proposal_headline_useful($hook,$brandName))$hook='';
 $q=$db->prepare('SELECT filename FROM publication_assets WHERE publication_id=? AND tenant_id=? ORDER BY position LIMIT 1');$q->execute([$publication,$tenant]);$output=$q->fetchColumn();
 if(!is_string($output)||!preg_match('/^[a-f0-9]{48}$/D',$output)||!($dim=@getimagesize(asset_root().'/'.$output)))return;
 $doc=proposal_image_document($id,(int)$dim[0],(int)$dim[1],$hook,brand_kit($db,$tenant,$brand));
 $db->prepare('INSERT INTO studio_documents(publication_id,tenant_id,document,revision) VALUES(?,?,?,1) ON DUPLICATE KEY UPDATE revision=revision')->execute([$publication,$tenant,json_encode($doc,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE)]);
}
