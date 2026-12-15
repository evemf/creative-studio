<?php
declare(strict_types=1);
require_once __DIR__.'/../src/VoicePreview.php';
$sample=['id'=>1,'filename'=>'a','sha256'=>'b','transcript'=>'Bon dia','register'=>'conversa','duration_ms'=>10000,'metrics'=>['original'=>['snr_db'=>35]]];
$noisy=array_replace($sample,['id'=>2,'metrics'=>['original'=>['snr_db'=>20]]]);
$long=array_replace($sample,['id'=>3,'duration_ms'=>28000]);
$other=array_replace($sample,['id'=>4,'register'=>'narracio']);
if(array_column(voice_preview_candidates([$noisy,$long,$other,$sample],'conversa'),'id')!==[1,2])throw new RuntimeException('Reference selection');
if(voice_preview_revision($sample)===voice_preview_revision(array_replace($sample,['transcript'=>'Adéu'])))throw new RuntimeException('Reference revision');
if(!str_contains(voice_preview_error(new RuntimeException('HTTP 504')),'temps màxim'))throw new RuntimeException('Timeout diagnostics');
echo "Voice preview reference selection and diagnostics OK\n";
