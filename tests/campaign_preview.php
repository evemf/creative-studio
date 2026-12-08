<?php
require __DIR__.'/../src/CampaignPreview.php';
$s=campaign_preview_svg(['title'=>'¿Qué es una API? <script>alert(1)</script>','type'=>'reel'],['colors'=>['#ffffff','bad']],0);
if(str_contains($s,'<script>')||!str_contains($s,'&lt;script&gt;')||campaign_preview_ink('#ffffff')!=='#000000'||campaign_preview_ink('#000000')!=='#ffffff')throw new RuntimeException('Preview validation failed');
echo "PASS campaign preview\n";
