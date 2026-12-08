<?php
declare(strict_types=1);
require_once __DIR__.'/TikTok.php';
function provider_accounts_catalog():array{return [
'higgsfield'=>['Higgsfield','https://open.higgsfield.ai/api-keys','https://open.higgsfield.ai/explore/video','Vídeo e imagen'],
'elevenlabs'=>['ElevenLabs','https://elevenlabs.io/app/settings/api-keys','https://elevenlabs.io/docs/overview/models','Locución multilingüe'],
'runway'=>['Runway','https://dev.runwayml.com/','https://dev.runwayml.com/','Vídeo e imagen']];}
function provider_account_save(PDO $db,array $c,int $tenant,string $provider,string $key):void {
if(!isset(provider_accounts_catalog()[$provider])||strlen($key)<12||strlen($key)>4096||preg_match('/[\x00-\x20\x7f]/',$key))throw new InvalidArgumentException('Credencial inválida');
$db->prepare('INSERT INTO tenant_ai_credentials(tenant_id,provider,credential) VALUES(?,?,?) ON DUPLICATE KEY UPDATE credential=VALUES(credential)')->execute([$tenant,$provider,tt_seal(['key'=>$key,'tenant'=>$tenant,'provider'=>$provider],$c)]);
}
function provider_account_key(PDO $db,array $c,int $tenant,string $provider):string {
$s=$db->prepare('SELECT credential FROM tenant_ai_credentials WHERE tenant_id=? AND provider=?');$s->execute([$tenant,$provider]);$raw=$s->fetchColumn();if(!$raw)throw new RuntimeException('Proveedor no configurado');$v=tt_open($raw,$c);if(($v['tenant']??null)!==$tenant||($v['provider']??null)!==$provider)throw new RuntimeException('Credencial incompatible');return $v['key'];}
