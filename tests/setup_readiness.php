<?php
require __DIR__.'/../src/SetupReadiness.php';
$r=setup_readiness([],[],['001']);if($r[0][1]!=='blocked'||$r[4][1]!=='protected'||$r[5][1]!=='protected')exit(1);
$r=setup_readiness(['oauth_encryption_key'=>base64_encode(random_bytes(32)),'media_signing_key'=>bin2hex(random_bytes(32)),'public_url'=>'https://example.com','generation_free_only'=>false],['001'],['001']);if(array_column(array_slice($r,0,5),1)!==['ready','ready','ready','ready','review'])exit(1);
$t=setup_readiness(['billing_mode'=>'transfer'],[],[]);if($t[6][1]!=='blocked')throw new RuntimeException('Unconfirmed real transfer must be blocked');
echo "Setup readiness OK\n";
