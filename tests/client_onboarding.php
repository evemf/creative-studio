<?php
declare(strict_types=1);
require __DIR__.'/../src/ClientOnboarding.php';
foreach(['Abcdef1!','X9$abcde','Àbcdef1!'] as $v)if(!client_password_valid($v))throw new RuntimeException('Valid password rejected');
foreach(['abcde1!x','ABCDEFG!','Abcdef12','Aa1!','Aa1!'.str_repeat('x',72)] as $v)if(client_password_valid($v))throw new RuntimeException('Weak password accepted');
$a=client_password_generate();$b=client_password_generate();if($a===$b||!client_password_valid($a)||!client_password_valid($b))throw new RuntimeException('Generation failure');
$m=client_welcome_message('<script>Brand</script>','client@example.test','A7!demo&abc','https://studio.eveliax.com');
if(str_contains($m['html'],'<script>')||!str_contains($m['html'],'A7!demo&amp;abc')||!str_contains($m['plain'],'A7!demo&abc'))throw new RuntimeException('Email escaping');
$calls=0;$fake=function($to,$subject,$body,$headers)use(&$calls){$calls++;if($to!=='client@example.test'||!str_contains($headers['Content-Type'],'multipart/alternative')||!str_contains($body,'text/plain')||!str_contains($body,'text/html'))throw new RuntimeException('Bad message');return true;};
$cfg=['public_url'=>'https://studio.eveliax.com','password_reset_from'=>'studio@example.test'];
if(!client_welcome_send($cfg,'Brand','client@example.test',$a,$fake)||$calls!==1)throw new RuntimeException('Transport not called');
if(client_welcome_send(['public_url'=>'http://localhost'],'Brand','client@example.test',$a,$fake)||$calls!==1)throw new RuntimeException('Unconfigured transport accepted');
echo "Client onboarding password and mail checks OK\n";

$raw=str_repeat('a',64);$url=client_activation_url($cfg,$raw);
if($url!=='https://studio.eveliax.com/recover.php?token='.$raw)throw new RuntimeException('Invalid activation URL');
$sent=client_activation_send($cfg,'Brand','client@example.test',$url,static function($to,$subject,$body,$headers)use($url){$plain=base64_decode($body);return $to==='client@example.test'&&str_contains($plain,$url)&&str_contains($plain,'48 horas')&&!str_contains($plain,'Contraseña temporal');});
if(!$sent||client_activation_send($cfg,'Brand','client@example.test','https://other.example/recover.php?token='.$raw,static fn()=>true))throw new RuntimeException('Activation transport invalid');
try{client_activation_url(['public_url'=>'http://example.test'],$raw);throw new RuntimeException('Insecure activation URL');}catch(InvalidArgumentException $e){}
echo "One-use activation invitation transport OK\n";
