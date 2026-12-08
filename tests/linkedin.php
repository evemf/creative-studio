<?php
require __DIR__.'/../src/LinkedIn.php';require __DIR__.'/../src/publications.php';
$p=['caption'=>'Hola LinkedIn','platform'=>'linkedin','format'=>'feed'];$a=['sub'=>'abc_123'];$v=li_payload($p,$a);if($v['author']!=='urn:li:person:abc_123'||$v['specificContent']['com.linkedin.ugc.ShareContent']['shareMediaCategory']!=='NONE')exit(1);
foreach([[['mime'=>'image/jpeg']],[]] as $i=>$assets){try{li_payload($i?array_merge($p,['caption'=>str_repeat('a',3001)]):$p,$a,$assets);exit(1);}catch(InvalidArgumentException $e){}}
if(publication_fields($p)[1]!=='linkedin')exit(1);$c=['oauth_encryption_key'=>base64_encode(random_bytes(32))];if(tt_open(tt_seal($a,$c),$c)!==$a)exit(1);echo "LinkedIn payload and encryption OK\n";
