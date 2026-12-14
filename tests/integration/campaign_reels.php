<?php
declare(strict_types=1);
require __DIR__.'/bootstrap.php';
require_once TEST_ROOT.'/src/CampaignImages.php';
$db=test_db_fresh();$tenant=test_tenant($db,'Campaign reel test');
$db->prepare("INSERT INTO users(tenant_id,email,password,role) VALUES(?,?,?,'owner')")->execute([$tenant,'media-owner@test','x']);
$db->prepare('INSERT INTO brands(tenant_id,name,context) VALUES(?,?,?)')->execute([$tenant,'Test brand','Test']);$brand=(int)$db->lastInsertId();
$db->prepare('INSERT INTO brand_profiles(tenant_id,brand_id,document) VALUES(?,?,?)')->execute([$tenant,$brand,'{"creative_sources":["ai"]}']);
$results=['strategy'=>['calendar'=>[['title'=>'Vertical reel','type'=>'reel','visuals'=>'A neutral landscape','scenes'=>[['visual'=>'Sunrise over rolling hills','duration_seconds'=>5],['visual'=>'Stream flowing among rocks','duration_seconds'=>5],['visual'=>'Birds flying across the sky','duration_seconds'=>5]]],['title'=>'Manual exclusion','type'=>'story']]]];
$db->prepare("INSERT INTO jobs(tenant_id,brand_id,brief,stage,status,results) VALUES(?,?,?,1,'review',?)")->execute([$tenant,$brand,'Test',json_encode($results)]);$job=(int)$db->lastInsertId();
$db->prepare('INSERT INTO campaign_art_edits(tenant_id,job_id,piece,document) VALUES(?,?,?,?)')->execute([$tenant,$job,1,'{"image_id":0,"media_manual_none":true}']);
$base=['enabled'=>true,'operator_confirmed'=>true,'commercial_license_confirmed'=>true,'cost_class'=>'self_hosted','billing_mode'=>'owned_hardware','no_external_billing_confirmed'=>true,'url'=>'http://127.0.0.1:8188'];
$cfg=['campaign_auto_images'=>true,'media_routes'=>['test-video'=>$base+['kind'=>'video','workflow'=>['1'=>['class_type'=>'CLIPTextEncode','inputs'=>['text'=>'__PROMPT__']]]]]];
campaign_images_tick($db,$cfg,4,$tenant);$pieces=campaign_edit_items($db,$tenant,$job,$results,false);
check(count($pieces[0]['reel_scenes']??[])===3,'storyboard persisted');check(empty($pieces[0]['video_id']),'no pretend video');
for($i=0;$i<4;$i++)campaign_images_tick($db,$cfg,4,$tenant);
$pieces=campaign_edit_items($db,$tenant,$job,$results,false);check(count(array_filter($pieces[0]['reel_scenes'],fn($s)=>!empty($s['video_job_id'])))===3,'three separately queued shots');
check((int)$db->query('SELECT COUNT(*) FROM media_generation')->fetchColumn()===3,'no duplicate jobs on repeat tick');
check(empty($pieces[1]['media_job_id']),'intentional omission preserved');
$db->exec("UPDATE media_generation SET status='uncertain' WHERE id=(SELECT MIN(id) FROM (SELECT id FROM media_generation) q)");
campaign_images_tick($db,$cfg,4,$tenant);
$pieces=campaign_edit_items($db,$tenant,$job,$results,false);check($pieces[0]['creative_state']==='reel_blocked'&&empty($pieces[0]['video_id']),'uncertain shot blocks final output');
check((int)$db->query('SELECT COUNT(*) FROM media_generation')->fetchColumn()===3,'uncertain submission not repeated');
echo 'Campaign storyboard admission and dependency regression: '.test_checks()." checks\n";

 // Old campaign with no storyboard and no authorized provider must recover locally.
 $legacy=['strategy'=>['calendar'=>[['title'=>'Automatiza tu negocio','type'=>'reel','caption'=>'Revisa las tareas repetitivas. Empieza por una tarea sencilla.','visuals'=>'Equipo trabajando']]]];
 $db->prepare("INSERT INTO jobs(tenant_id,brand_id,brief,stage,status,results) VALUES(?,?,?,1,'review',?)")->execute([$tenant,$brand,'Legacy',json_encode($legacy)]);$legacyJob=(int)$db->lastInsertId();
 $localCfg=['allow_autonomous_render'=>true,'campaign_auto_images'=>false,'media_routes'=>[]];
 if(is_executable('/usr/bin/ffmpeg')&&is_executable('/usr/bin/ffprobe')){
  $db->prepare('INSERT INTO campaign_art_edits(tenant_id,job_id,piece,document) VALUES(?,?,?,?)')->execute([$tenant,$legacyJob,0,json_encode(['creative_state'=>'reel_blocked','reel_next_at'=>time()+900,'creative_error'=>'Ningún proveedor autorizado'])]);
  for($i=0;$i<6;$i++)campaign_images_tick($db,$localCfg,4,$tenant);
  $piece=campaign_edit_items($db,$tenant,$legacyJob,$legacy,false)[0];
  check(!empty($piece['video_id']),'legacy no-provider reel exported');
  check(($piece['reel_qa']['production_mode']??'')==='editorial_montage','local export honestly identified');
  check((int)$db->query('SELECT COUNT(*) FROM media_generation')->fetchColumn()===3,'local montage created no paid or neural jobs');
  echo "No-provider campaign recovery: ".test_checks()." checks\n";
 }


require_once TEST_ROOT.'/src/CampaignArt.php';
$scenes=$pieces[0]['reel_scenes'];
$input=['action'=>'regenerate_scene:0','title'=>'Vertical reel','storyboard_revision'=>campaign_reel_revision($scenes),'scene_visual'=>['A new sunrise across rolling hills'],'scene_shot'=>['wide']];
try{campaign_art_save($db,$cfg,$tenant,$job,0,$input);throw new LogicException('Uncertain scene must not regenerate');}catch(InvalidArgumentException){}
check((int)$db->query('SELECT COUNT(*) FROM media_generation')->fetchColumn()===3,'uncertain scene edit does not duplicate work');
$db->exec("UPDATE media_generation SET status='failed' WHERE status='uncertain'");
campaign_art_save($db,$cfg,$tenant,$job,0,$input);
$updated=campaign_edit_items($db,$tenant,$job,$results,false)[0]['reel_scenes'];
check(!isset($updated[0]['video_job_id'])&&!empty($updated[0]['regenerate_requested']),'only selected failed shot reset');
check($updated[1]===$scenes[1]&&$updated[2]===$scenes[2],'independent queued shots retained');
try{campaign_art_save($db,$cfg,$tenant,$job,0,$input);throw new LogicException('Stale revision must fail');}catch(InvalidArgumentException){}
check((int)$db->query('SELECT COUNT(*) FROM media_generation')->fetchColumn()===3,'edit creates no immediate generation');
echo "Selective storyboard revision: ".test_checks()." checks\n";
