<?php
declare(strict_types=1);
/** Deployed build identity: commit, branch and build time. Public, so only these
 * three validated values are exposed (no paths, hosts, versions of PHP or secrets).
 * Sources, in order: build-info.json stamped by the Docker build (Coolify passes
 * SOURCE_COMMIT/COOLIFY_BRANCH), runtime environment, then the local .git checkout. */
function studio_build_info(?string $root=null):array {
 $root??=dirname(__DIR__);
 $commit='';$branch='';$built='';$source='unknown';
 $file=$root.'/build-info.json';
 if(is_file($file)&&filesize($file)<4096){$j=json_decode((string)file_get_contents($file),true);
  if(is_array($j)){$commit=(string)($j['commit']??'');$branch=(string)($j['branch']??'');$built=(string)($j['built_at']??'');$source='build';}}
 if(!preg_match('/^[a-f0-9]{7,40}$/D',$commit)){
  foreach(['STUDIO_BUILD_COMMIT','SOURCE_COMMIT'] as $k){$v=strtolower((string)getenv($k));if(preg_match('/^[a-f0-9]{7,40}$/D',$v)){$commit=$v;$source='environment';break;}}
  if($branch===''){$branch=(string)(getenv('STUDIO_BUILD_BRANCH')?:getenv('COOLIFY_BRANCH')?:'');}
 }
 if(!preg_match('/^[a-f0-9]{7,40}$/D',$commit)&&is_file($root.'/.git/HEAD')){
  $head=trim((string)file_get_contents($root.'/.git/HEAD'));
  if(preg_match('#^ref: refs/heads/([A-Za-z0-9._/-]{1,100})$#D',$head,$m)){$branch=$m[1];$ref=$root.'/.git/refs/heads/'.$m[1];
   $commit=is_file($ref)?trim((string)file_get_contents($ref)):'';
   if($commit===''&&is_file($root.'/.git/packed-refs')&&preg_match('/^([a-f0-9]{40}) refs\/heads\/'.preg_quote($m[1],'/').'$/m',(string)file_get_contents($root.'/.git/packed-refs'),$pm))$commit=$pm[1];
  }elseif(preg_match('/^[a-f0-9]{40}$/D',$head))$commit=$head;
  $source='checkout';
 }
 $commit=preg_match('/^[a-f0-9]{7,40}$/D',$commit)?$commit:'';
 $branch=preg_match('#^[A-Za-z0-9._/-]{1,100}$#D',$branch)?$branch:'';
 $ts=$built!==''?strtotime($built):false;$built=$ts?gmdate('Y-m-d\TH:i:s\Z',$ts):'';
 $version=($built!==''?gmdate('Y.m.d',(int)$ts):'dev').($commit!==''?'+'.substr($commit,0,7):'');
 return ['version'=>$version,'commit'=>$commit,'branch'=>$branch,'built_at'=>$built,'source'=>$commit===''?'unknown':$source];
}
