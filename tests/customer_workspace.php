<?php
declare(strict_types=1);
require __DIR__.'/../src/CustomerWorkspace.php';
function workspace_check(bool $ok, string $reason): void { if (!$ok) throw new RuntimeException($reason); }
$brands = [['id'=>8,'name'=>'A'],['id'=>'21','name'=>'B']];
workspace_check(customer_workspace_brand($brands,'21')===21,'Valid brand not recognised');
foreach ([null,0,'0',-1,'-1','abc','8abc',[],['8'],900] as $bad) {
    workspace_check(customer_workspace_brand($brands,$bad)===0,'Invalid or foreign brand accepted');
}
workspace_check(customer_workspace_link('contents.php?view=production',21)==='contents.php?view=production&brand=21','Content tab lost brand');
workspace_check(customer_workspace_link('series.php?recipe=daily#series-create',21)==='series.php?recipe=daily&brand=21#series-create','Automation lost anchor');
workspace_check(customer_workspace_link('proposals.php?brand=0',21)==='proposals.php?brand=0','Explicit all-brand option overridden');
workspace_check(customer_workspace_link('https://example.test/contents.php',21)==='https://example.test/contents.php','External link rewritten');
workspace_check(customer_workspace_link('settings.php',21)==='settings.php','Unscoped page rewritten');
workspace_check(customer_workspace_link('calendar.php',0)==='calendar.php','All brands restricted');
$home=file_get_contents(__DIR__.'/../public/home.php');
workspace_check(str_contains($home,'data-workspace-brand="<?=$activeBrand?>"'),'Home scope not rendered');
workspace_check(substr_count($home,'(?=0 OR ')===7,'Home activity queries lost brand filtering');
$contents=file_get_contents(__DIR__.'/../public/partials/content-tabs.php');
workspace_check(str_contains($contents,"$". "contentLink('saved-proposals.php')"),'Saved tab loses selected brand');
workspace_check(str_contains($contents,"$". "contentLink('contents.php?view=production')"),'Production tab loses selected brand');
echo "Customer workspace, brand scope and navigation OK\n";

foreach(['create.php','tools.php','private-voice.php','digital-double.php','avatar-live.php','video-director.php','scene-motion.php'] as $page)workspace_check(customer_workspace_link($page,21)===$page.'?brand=21','Studio loses active brand: '.$page);
workspace_check(customer_workspace_link('avatar.php#personal',21)==='avatar.php?brand=21#personal','Avatar creation loses selected brand or anchor');
