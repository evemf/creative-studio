<?php
declare(strict_types=1);
require __DIR__.'/../src/NeuralJobs.php';
function lip_check(bool $ok):void{if(!$ok)throw new RuntimeException('Lip sync contract failed');}
lip_check(neural_capability(AVATAR_LIP_ENGINE)==='lip_sync');
lip_check(neural_timeout('standard',AVATAR_LIP_ENGINE)===AVATAR_LIP_TIMEOUT);
$a=[];$b=[];for($i=0;$i<24000;$i++){$a[]=(int)(sin($i*.17)*12000)&65535;$b[]=(int)(sin($i*.31)*12000)&65535;}
lip_check(avatar_lip_audio_match($a,$a)>.99);
lip_check(avatar_lip_audio_match($a,$b)<.8);
lip_check(avatar_lip_audio_match($a,array_fill(0,count($a),0))===0.0);
echo "Lip sync routing and waveform preservation contracts OK\n";
