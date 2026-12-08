<?php
require __DIR__.'/../src/Agents/Publisher.php';
function verify($v){if(!$v)throw new RuntimeException('Assertion failed');}
$p=['platform'=>'facebook','format'=>'feed','caption'=>'Hola','social_options'=>json_encode(social_options(['external_link'=>'https://example.com/guide']))];
$a=['page_id'=>'123','version'=>'v23.0','token'=>'fake'];
verify(!social_manual_reasons($p));parse_str(facebook_request($p,$a)['body'],$body);verify($body['link']==='https://example.com/guide');
verify(facebook_media_plan($p,$a,[])[0]['fields']['link']===$body['link']);
try{facebook_media_plan($p,$a,[['mime'=>'image/jpeg']]);throw new RuntimeException('Expected rejection');}catch(InvalidArgumentException $e){}
foreach(['instagram','tiktok','linkedin'] as $network){$p['platform']=$network;verify(count(social_manual_reasons($p))===1);}
echo "Native link and cross-network guard OK\n";
