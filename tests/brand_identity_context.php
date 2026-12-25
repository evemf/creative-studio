<?php
require_once __DIR__.'/../src/BrandIdentityContext.php';
$brand=['name'=>'Marca','context'=>'Alimentación natural'];
$profile=['slogans'=>[['text'=>'Natural','language'=>'ca']],'content_language'=>'ca','editorial_hashtags'=>['#natural']];
$kit=['colors'=>['#008800'],'heading_font'=>'modern','body_font'=>'modern','handle'=>'@marca','logo'=>7];
$c=brand_identity_context($brand,$profile,$kit);
if($c['name']!=='Marca'||$c['content_language']!=='ca'||$c['logo_resource']!==7||$c['slogans']!==$profile['slogans']||strlen($c['signature'])!==64)throw new RuntimeException('Brand identity context lost declared fields');
echo "Shared brand identity contract OK\n";
