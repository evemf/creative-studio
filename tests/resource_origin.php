<?php
declare(strict_types=1);
require __DIR__.'/../src/ResourceOrigin.php';
$cases=[
 [[], 'unknown'],
 [['provenance'=>'{"origin":"manual_upload"}'],'brand'],
 [['provenance'=>'{"origin":"brand_logo_upload"}'],'brand'],
 [['source_provider'=>'starter','provenance'=>'{"ai_generated":true}'],'starter'],
 [['source_provider'=>'pexels'],'stock'],
 [['source_provider'=>'commons'],'stock'],
 [['source_provider'=>'openverse'],'stock'],
 [['provenance'=>'{"generated":true,"model":"FLUX"}'],'ai'],
 [['provenance'=>'{"origin":"studio_edit"}'],'edited'],
 [['provenance'=>'{"composed_with":"ffmpeg/gd","generated":true}'],'edited'],
 [['original_name'=>'logo.png'],'unknown'],
 [['provenance'=>'invalid'],'unknown'],
];
foreach($cases as [$row,$expected])if(resource_origin($row)!==$expected)throw new RuntimeException('Unexpected resource origin: '.$expected);
echo "Resource origin and legacy provenance checks OK\n";
