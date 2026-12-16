<?php
declare(strict_types=1);
require __DIR__.'/../src/core.php';
require_once __DIR__.'/../src/ExplorationIdeas.php';
session_boot();$db=db();$ctx=auth_context($db);if(!$ctx){http_response_code(403);exit;}
try{$r=exploration_idea_row($db,(int)$ctx['tenant'],(int)($_GET['id']??0));}catch(Throwable){http_response_code(404);exit;}
session_write_close();header('Content-Type: image/svg+xml; charset=utf-8');header('Cache-Control: private, no-store');header('X-Content-Type-Options: nosniff');header("Content-Security-Policy: default-src 'none'; style-src 'unsafe-inline'");
$esc=fn($s)=>htmlspecialchars($s,ENT_QUOTES|ENT_XML1,'UTF-8');
$words=preg_split('/\s+/u',$r['title']);$lines=[];$line='';foreach($words as $w){if($line!==''&&mb_strlen($line.' '.$w)>23){$lines[]=$line;$line='';}$line.=($line===''?'':' ').$w;}if($line!=='')$lines[]=$line;
// nosemgrep: php.lang.security.injection.echoed-request.echoed-request -- SVG built server-side; every text node escaped with htmlspecialchars(ENT_XML1); CSP default-src none + nosniff.
echo '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 640 800"><rect width="640" height="800" fill="#262b2c"/><circle cx="560" cy="650" r="220" fill="#9d7737" opacity=".3"/><path d="M56 70h78" stroke="#ddba78" stroke-width="8"/><text x="56" y="130" fill="#ddba78" font-family="sans-serif" font-size="21">IDEA · '.$esc(mb_strtoupper($r['kind'])).'</text><g font-family="sans-serif" font-size="38" font-weight="bold" fill="#fff">';
foreach(array_slice($lines,0,9) as $i=>$l)echo '<text x="56" y="'.(210+$i*48).'">'.$esc($l).'</text>';
echo '</g><text x="56" y="745" fill="#eee3d1" font-family="sans-serif" font-size="19">Concepto editorial · sin archivo final</text></svg>';
