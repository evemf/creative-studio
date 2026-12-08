<?php
declare(strict_types=1);
function radar_topics(): array { return ['image-generation','video-generation','text-to-speech','image-editing','video-editing','audio-processing','marketing-automation','social-media','seo','web-analytics','graphic-design']; }
function radar_candidate(array $r,string $topic): ?array {
 $name=$r['full_name']??''; if(!is_string($name)||!preg_match('~^[A-Za-z0-9_.-]+/[A-Za-z0-9_.-]+$~D',$name)||preg_match('~(?:^|/)(?:\.|\.\.)(?:/|$)~D',$name)||!empty($r['archived'])||!empty($r['fork']))return null;
 return [$name,$topic,substr((string)($r['description']??''),0,1000),substr((string)($r['license']['spdx_id']??'UNKNOWN'),0,80),max(0,(int)($r['stargazers_count']??0)),substr((string)($r['pushed_at']??''),0,32)];
}
function radar_refresh(PDO $db): void {
 if(!$db->query("SELECT GET_LOCK('studio_technology_radar',0)")->fetchColumn())return;
 try {
 $last=$db->query('SELECT attempted_at FROM technology_radar_state WHERE id=1')->fetchColumn();
 if($last && strtotime($last.' UTC')>time()-86400)return;
 $db->exec("INSERT INTO technology_radar_state(id,attempted_at,status) VALUES(1,UTC_TIMESTAMP(),'running') ON DUPLICATE KEY UPDATE attempted_at=UTC_TIMESTAMP(),status='running'");
 $save=$db->prepare('INSERT INTO technology_candidates(repo,topic,description,license,stars,pushed_at,seen_at) VALUES(?,?,?,?,?,?,UTC_TIMESTAMP()) ON DUPLICATE KEY UPDATE description=VALUES(description),license=VALUES(license),stars=VALUES(stars),pushed_at=VALUES(pushed_at),seen_at=UTC_TIMESTAMP()');
 foreach(radar_topics() as $topic){
 $url='https://api.github.com/search/repositories?'.http_build_query(['q'=>'topic:'.$topic.' stars:>100 archived:false fork:false','sort'=>'updated','per_page'=>12]);
 $ch=curl_init($url);curl_setopt_array($ch,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_TIMEOUT=>8,CURLOPT_CONNECTTIMEOUT=>3,CURLOPT_FOLLOWLOCATION=>false,CURLOPT_USERAGENT=>'CreativeStudio-TechnologyRadar',CURLOPT_HTTPHEADER=>['Accept: application/vnd.github+json']]);
 $raw=curl_exec($ch);$code=curl_getinfo($ch,CURLINFO_HTTP_CODE);curl_close($ch);
 if($code!==200||!is_string($raw))throw new RuntimeException('GitHub no disponible: HTTP '.$code);
 $data=json_decode($raw,true,512,JSON_THROW_ON_ERROR);foreach($data['items']??[] as $r){$v=radar_candidate($r,$topic);if($v)$save->execute($v);}
 }
 $db->exec("UPDATE technology_radar_state SET status='ok',success_at=UTC_TIMESTAMP() WHERE id=1");
 }catch(Throwable $e){$db->exec("UPDATE technology_radar_state SET status='error' WHERE id=1");throw $e;}finally{$db->query("SELECT RELEASE_LOCK('studio_technology_radar')");}
}
