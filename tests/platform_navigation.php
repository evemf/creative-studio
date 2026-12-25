<?php
declare(strict_types=1);
function h($v):string{return htmlspecialchars((string)$v,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}
require __DIR__.'/../src/AdminNavigation.php';
function nav_assert(bool $ok):void{if(!$ok)throw new RuntimeException('Navigation contract failed');}
nav_assert(platform_nav_render(null,'models.php')==='');
nav_assert(platform_nav_render(['user'=>['platform_admin'=>0]],'models.php')==='');
$ctx=['user'=>['platform_admin'=>1]];
$menu=platform_nav_render($ctx,'models.php');
nav_assert(str_contains($menu,'href="models.php" aria-current="page"'));
nav_assert(substr_count($menu,'aria-current="page"')===1);
nav_assert(substr_count($menu,'<details ' )===4&&substr_count($menu,'<summary ' )===4);
nav_assert(str_contains($menu,'platform-nav-location')&&str_contains($menu,'<strong>Centro de modelos</strong>'));
nav_assert(!str_contains($menu,'<details open'));
nav_assert(str_contains($menu,'href="admin.php?tab=gpu"')&&str_contains($menu,'href="spend.php"'));
nav_assert(!str_contains($menu,'catalan-voice.php')&&str_contains(platform_nav_render($ctx,'catalan-voice.php',true),'href="catalan-voice.php" aria-current="page"'));
foreach(platform_nav_groups(true) as $links)foreach($links as $url=>$label)nav_assert(is_file(__DIR__.'/../public/'.explode('?',$url)[0]));
nav_assert(str_contains($menu,'href="resources.php?view=shared"')&&str_contains($menu,'href="shared-library-upload.php"'));
nav_assert(str_contains(platform_nav_render($ctx,'shared-library-upload.php'),'href="shared-library-upload.php" aria-current="page"'));
$tools=require __DIR__.'/../src/ToolDirectory.php';foreach($tools as $items)foreach($items as $item)nav_assert(is_file(__DIR__.'/../public/'.explode('?',$item[1])[0]));
nav_assert(str_contains(file_get_contents(__DIR__.'/../public/resources.php'),'href="shared-library-upload.php"'));
echo "Platform navigation links, active state and role visibility OK\n";

// Global catalogue permissions are independent of client workspace role.
require_once __DIR__.'/../src/Auth.php';
foreach(['viewer','editor','admin'] as $role){
 $client=['user'=>['platform_admin'=>0,'role'=>$role]];
 nav_assert(!auth_can_browse_global_library($client));
 nav_assert(!auth_can_view_starter_asset($client,['concept'=>'chatgpt-background','role'=>'background']));
 nav_assert(!auth_can_view_starter_asset($client,['concept'=>'library-derived','role'=>'cutout']));
 nav_assert(auth_can_view_starter_asset($client,['concept'=>'lib-example','role'=>'composite']));
 nav_assert(auth_can_view_starter_asset($client,['concept'=>'lib-example','role'=>'video']));
}
nav_assert(!auth_can_browse_global_library(null));
nav_assert(!auth_can_view_starter_asset(null,['concept'=>'lib-example','role'=>'composite']));
nav_assert(auth_can_browse_global_library($ctx));
nav_assert(auth_can_view_starter_asset($ctx,['concept'=>'chatgpt-background','role'=>'background']));
nav_assert(!auth_can_view_starter_asset(['user'=>['platform_admin'=>0]],['concept'=>'unknown','role'=>'original']));
echo "Global library and proposal media authorization OK\n";

require_once __DIR__.'/../src/ResourceOrigin.php';
nav_assert(resource_library_kept(['provenance'=>'{"origin":"manual_upload"}']));
nav_assert(!resource_library_kept(['provenance'=>'{"origin":"production_item:5","generated":true}']));
nav_assert(!resource_library_kept(['source_provider'=>'starter','provenance'=>'{}']));
nav_assert(resource_library_kept(['source_provider'=>'starter','provenance'=>'{"library_keep":true}']));
nav_assert(!resource_library_kept(['source_provider'=>'starter','provenance'=>'{"library_keep":false}']));
echo "Saved brand material is separate from working files\n";

foreach(['connections.php','instagram-connect.php','meta-connect.php','linkedin-connect.php'] as $page)nav_assert(str_contains(file_get_contents(__DIR__.'/../public/'.$page),'workspace_public_brand_sql('));
nav_assert(str_contains(file_get_contents(__DIR__.'/../src/SocialConnections.php'),"workspace_public_brand_sql('b')"));
nav_assert(workspace_is_catalogue(['name'=>AUTO_CATALOGUE_NAME]));
echo "Internal catalogue excluded from social account endpoints\n";

$delegated=['user'=>['platform_admin'=>1,'role'=>'owner'],'acting'=>true];
nav_assert(!auth_can_browse_global_library($delegated));
nav_assert(platform_nav_render($delegated,'models.php')==='');
nav_assert(auth_can_view_starter_asset($delegated,['concept'=>'lib-example','role'=>'composite']));
nav_assert(!auth_can_view_starter_asset($delegated,['concept'=>'chatgpt-background','role'=>'background']));
echo "Delegated workspace excludes operator catalogue and navigation\n";
