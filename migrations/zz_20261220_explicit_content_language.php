<?php
declare(strict_types=1);
// The engine used to infer Catalan from one specific Instagram handle. That brand data now lives
// in the brand profile itself: persist the language such profiles were already resolving to, so
// behaviour is unchanged while the engine no longer contains any brand-specific rule.
return static function(PDO $db):void {
 $rows=$db->query('SELECT tenant_id,brand_id,document FROM brand_profiles')->fetchAll(PDO::FETCH_ASSOC);
 $up=$db->prepare('UPDATE brand_profiles SET document=? WHERE tenant_id=? AND brand_id=?');
 foreach($rows as $r){
  $doc=json_decode((string)$r['document'],true);
  if(!is_array($doc)||(is_string($doc['content_language']??null)&&$doc['content_language']!==''))continue;
  foreach((array)($doc['accounts']??[]) as $a){
   if(is_array($a)&&($a['platform']??'')==='instagram'&&is_string($a['name']??null)&&strcasecmp(ltrim(trim($a['name']),'@'),'evelia__x')===0){
    $doc['content_language']='ca';
    $up->execute([json_encode($doc,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE),$r['tenant_id'],$r['brand_id']]);
    break;
   }
  }
 }
};
