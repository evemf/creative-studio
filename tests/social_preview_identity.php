<?php
require_once __DIR__.'/../src/SocialPreviewIdentity.php';
$x=social_preview_accounts(['accounts'=>[['platform'=>'instagram','name'=>'@marca_ig'],['platform'=>'facebook','name'=>'Marca Facebook'],['platform'=>'instagram','name'=>'@otra']]],'Marca');
if($x['instagram']['name']!=='@marca_ig'||$x['facebook']['name']!=='Marca Facebook'||$x['tiktok']['configured']||$x['tiktok']['name']!=='Marca'||count($x['instagram']['alternatives'])!==2)throw new RuntimeException('Identity resolution failed');
echo "Social preview identity OK\n";
