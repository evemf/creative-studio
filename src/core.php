<?php
declare(strict_types=1);
require_once __DIR__.'/SecureResponse.php';
require_once __DIR__.'/workflow.php';
require_once __DIR__.'/Providers.php';
require_once __DIR__.'/Intelligence.php';
require_once __DIR__.'/Learning.php';
require_once __DIR__.'/Auth.php';
require_once __DIR__.'/CostEngine.php';
require_once __DIR__.'/IntelligenceEngine.php';
require_once __DIR__.'/Services.php';
require_once __DIR__.'/Gpu.php';
require_once __DIR__.'/Voice.php';
require_once __DIR__.'/BrandKit.php';
foreach (['Registry','Research','Analytics','Production'] as $file) require_once __DIR__.'/Agents/'.$file.'.php';
const STAGES=['strategy','research','script','copy','creative','media','quality','publisher','analytics'];
/** Path of the active configuration (STUDIO_CONFIG overrides it for isolated test instances). */
function studio_config_path(): string { $p=getenv('STUDIO_CONFIG'); return is_string($p)&&$p!==''?$p:dirname(__DIR__).'/config.php'; }
function studio_campaign_settings_path(): string { $p=getenv('STUDIO_CAMPAIGN_SETTINGS'); return is_string($p)&&$p!==''?$p:dirname(studio_config_path()).'/.campaign-images.json'; }
/** Configuration loaded once per process. */
function studio_config(): array { static $c=null; if($c===null){$f=studio_config_path(); if(!is_file($f))throw new RuntimeException('Falta config.php: copia config.example.php y ejecuta el asistente (bin/preflight.php).'); $c=require $f; if(!is_array($c))throw new RuntimeException('config.php no devuelve un array'); $override=studio_campaign_settings_path(); if(is_file($override)){ $settings=json_decode(file_get_contents($override),true,512,JSON_THROW_ON_ERROR); if(!is_array($settings)||!is_bool($settings['campaign_auto_images']??null))throw new RuntimeException('Configuración de imágenes inválida'); $c['campaign_auto_images']=$settings['campaign_auto_images']; }} return $c; }
/** Single setting that never throws (unit tests run without config.php). */
function studio_setting(string $k, mixed $d=null): mixed { try{return studio_config()[$k]??$d;}catch(Throwable){return $d;} }
/** One PDO connection per process/request. */
function db(): PDO { static $pdo=null; if($pdo instanceof PDO)return $pdo; $c=studio_config(); return $pdo=new PDO($c['dsn'],$c['user'],$c['password'],[PDO::ATTR_EMULATE_PREPARES=>false,PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]); }
function h(string $s):string{return htmlspecialchars($s,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}
function agent(string $stage,array $context,array $c):array {
 if($stage==='research') return research_agent($context,null,$c);
 if($stage==='media') return media_agent($context);
 if($stage==='quality') return quality_agent($context);
 if($stage==='publisher') return ['status'=>'blocked','reason'=>'Manual approval and official API integration required'];
 if($stage==='analytics') return analytics_agent($context);
 return intelligence_run($stage,$context,$c);

}
function reserve_call(PDO $db,int $tenant,array $config):void {
 $limit=(int)($config['monthly_api_calls']??0); if($limit<1||!($config['allow_api']??false))throw new RuntimeException('API quota disabled');
 $period=gmdate('Y-m'); $db->beginTransaction();try{
 $db->prepare('INSERT INTO api_usage(tenant_id,period,calls) VALUES(?,?,0) ON DUPLICATE KEY UPDATE calls=calls')->execute([$tenant,$period]);
 $s=$db->prepare('UPDATE api_usage SET calls=calls+1 WHERE tenant_id=? AND period=? AND calls<?');$s->execute([$tenant,$period,$limit]);if($s->rowCount()!==1)throw new RuntimeException('Monthly API quota exhausted');$db->commit();
 }catch(Throwable $e){$db->rollBack();throw $e;}
}
function validate_design(array $d):array {
 $out=['title'=>trim((string)($d['title']??'')),'subtitle'=>trim((string)($d['subtitle']??'')),'background'=>(string)($d['background']??'#ffffff'),'foreground'=>(string)($d['foreground']??'#111111'),'format'=>(string)($d['format']??'square')];
 if(strlen($out['title'])>240||strlen($out['subtitle'])>600)throw new InvalidArgumentException('Text too long');
 foreach(['background','foreground'] as $k)if(!preg_match('/^#[0-9a-fA-F]{6}$/D',$out[$k]))throw new InvalidArgumentException('Invalid color');
 if(!in_array($out['format'],['square','story','portrait'],true))throw new InvalidArgumentException('Invalid format');return $out;
}

/** Compact, accessible social identity. Keep text labels in forms and instructions. */
function platform_badge(string $platform): string {
 $key=strtolower(trim($platform));
 $names=['instagram'=>'Instagram','facebook'=>'Facebook','linkedin'=>'LinkedIn','tiktok'=>'TikTok'];
 if(!isset($names[$key]))return '<span class="platform-unknown">'.h($platform).'</span>';
 $name=h($names[$key]);
 return '<img class="platform-logo" src="visual/platform-'.$key.'.svg" width="24" height="24" alt="'.$name.'" title="'.$name.'">';
}
function platform_badges(array $platforms): string {
 $out=[];foreach($platforms as $p){if(!is_string($p)||trim($p)==='')continue;$key=strtolower(trim($p));$out[$key]=platform_badge($key);}
 return $out?'<span class="platform-badges">'.implode('', $out).'</span>':'';
}
