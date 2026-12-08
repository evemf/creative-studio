<?php
require_once __DIR__.'/../src/TechnologyRadar.php';
$r=['full_name'=>'owner/repo','license'=>['spdx_id'=>'MIT'],'stargazers_count'=>120];
if(radar_candidate($r,'image-generation')!==['owner/repo','image-generation','','MIT',120,''])throw new RuntimeException('candidate');
foreach(['../bad','https://evil.test/a','a/b/c'] as $name)if(radar_candidate(['full_name'=>$name],'video-generation')!==null)throw new RuntimeException('invalid repo');
if(radar_candidate($r+['archived'=>true],'image-generation')!==null)throw new RuntimeException('archived');
echo "Radar candidate OK\n";
