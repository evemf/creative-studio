<?php require __DIR__.'/../src/Agents/Instagram.php';
foreach(['image/jpeg','video/mp4'] as $mime){$p=instagram_plan(['format'=>'story','caption'=>'x'],['id'=>'123','version'=>'v23.0','token'=>'x'],[['mime'=>$mime]],fn()=> 'https://example.com/a');if($p[0]['fields']['media_type']!=='STORIES'||isset($p[0]['fields']['caption'])||count($p)!==2)throw new Exception('story');}echo "Stories plan OK\n";
