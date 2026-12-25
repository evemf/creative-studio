<?php
declare(strict_types=1);
/** Preview identity is descriptive, not an authorization or verification of a social account. */
function social_preview_accounts(array $profile,string $name):array{
 $out=[];
 foreach(['instagram','facebook','tiktok','linkedin'] as $network){
  $names=[];foreach($profile['accounts']??[] as $account){if(!is_array($account)||($account['platform']??null)!==$network||!is_string($account['name']??null))continue;$value=trim($account['name']);if($value!==''&&!in_array($value,$names,true))$names[]=$value;}
  $out[$network]=['name'=>$names[0]??$name,'configured'=>(bool)$names,'alternatives'=>$names];
 }
 return $out;
}
