<?php
declare(strict_types=1);
require_once __DIR__.'/../src/workflow.php';
require_once __DIR__.'/../src/AutoProposals.php';
function studio_hardening_assert(bool $ok,string $label):void {
 if(!$ok)throw new RuntimeException('FAIL: '.$label);
 echo "OK: ".$label.PHP_EOL;
}
$proxy=['172.18.0.2'];
studio_hardening_assert(studio_request_https(['HTTPS'=>'on']), 'direct TLS');
studio_hardening_assert(!studio_request_https(['HTTPS'=>'off']), 'plain HTTP');
studio_hardening_assert(studio_request_https(['REMOTE_ADDR'=>'172.18.0.2','HTTP_X_FORWARDED_PROTO'=>'https'],$proxy), 'trusted reverse proxy');
studio_hardening_assert(!studio_request_https(['REMOTE_ADDR'=>'203.0.113.8','HTTP_X_FORWARDED_PROTO'=>'https'],$proxy), 'spoofed TLS header rejected');
studio_hardening_assert(!studio_request_https(['REMOTE_ADDR'=>'172.18.0.2','HTTP_X_FORWARDED_PROTO'=>'https,http'],$proxy), 'ambiguous forwarding rejected');
studio_hardening_assert(!studio_request_https(['REMOTE_ADDR'=>'172.18.0.2','HTTP_X_FORWARDED_PROTO'=>'http'],$proxy), 'HTTP forwarded rejected');
studio_hardening_assert(!studio_request_https(['HTTP_X_FORWARDED_PROTO'=>'https'],['']), 'missing peer rejected');
$styles=[];
for($i=1;$i<=6;$i++)$styles[]=auto_proposal_art_direction($i,'post');
studio_hardening_assert(count(array_unique($styles))===6,'six distinct art directions');
studio_hardening_assert(auto_proposal_art_direction(13,'post')===auto_proposal_art_direction(13,'post'),'same batch stable on retries');
studio_hardening_assert(auto_proposal_art_direction(13,'post')!==auto_proposal_art_direction(13,'story_image'),'different art direction by format');
require_once __DIR__.'/../src/Migrations.php';
$schemaRoot=dirname(__DIR__);
studio_hardening_assert(is_file($schemaRoot.'/schema.sql')&&filesize($schemaRoot.'/schema.sql')>0,'tracked base schema exists');
$ignore=file_get_contents($schemaRoot.'/.dockerignore');
studio_hardening_assert(str_contains($ignore,"*.sql\n")&&str_contains($ignore,"!/schema.sql\n")&&strpos($ignore,"!/schema.sql\n")>strpos($ignore,"*.sql\n"),'only tracked schema exempt from SQL dump exclusion');
$dbWithoutConnection=new class extends PDO {public function __construct() {}};
$missing=false;
try {schema_apply_base($dbWithoutConnection,$schemaRoot.'/schema-does-not-exist.sql');}
catch(RuntimeException $e){$missing=$e->getMessage()==='Base schema missing or unreadable';}
studio_hardening_assert($missing,'missing base schema fails before database writes');
// Semgrep remediation (2026-12-16): sinks reached by request data stay closed.
$root=dirname(__DIR__);
foreach(['brand-intake','catalan-voice','production-status','proposal-bulk','proposal-favorite','proposal-more','voice','teaching','campaign-art','voice-finetune-io','shared-library-upload'] as $page){
 $code=file_get_contents($root.'/public/'.$page.'.php');
 studio_hardening_assert(!preg_match('/echo\s*json_encode\(/',$code),"$page answers JSON through studio_json()");
}
studio_hardening_assert(!str_contains(file_get_contents($root.'/public/shared-library-upload.php'),'echo $j'),'upload progress is re-encoded, never echoed raw');
// The page size may be a literal or a bound integer; the offset is always a bound integer, never concatenated.
foreach(['index.php','publications.php','partials/content-production.php'] as $page){
 $code=file_get_contents($root.'/public/'.$page);
 studio_hardening_assert(preg_match('/LIMIT (\?|\d+) OFFSET \?/',$code)===1&&(str_contains($code,'studio_execute_paged(')||str_contains($code,'PDO::PARAM_INT'))&&!preg_match('/LIMIT \'\.\$|OFFSET \$offset|OFFSET \'\.\$/',$code),"$page binds LIMIT/OFFSET as integers");
}
foreach(['public/partials/content-production.php','public/partials/shared-library.php','public/meta-connect.php','public/instagram-connect.php'] as $file){
 preg_match_all('/<\?=\s*\$[A-Za-z_]+[^?]*\?>/',file_get_contents($root.'/'.$file),$raw);
 studio_hardening_assert($raw[0]===[],"$file prints no raw variables");
}
$annotated=0;
foreach(new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root.'/public',FilesystemIterator::SKIP_DOTS)) as $f){
 if($f->getExtension()!=='php')continue;
 foreach(file($f->getPathname()) as $line)if(str_contains($line,'nosemgrep')){$annotated++;studio_hardening_assert((bool)preg_match('/nosemgrep: [a-z0-9.-]+(, [a-z0-9.-]+)* -- \S.{20,}/',$line),'nosemgrep in '.basename($f->getPathname()).' names its rule and justifies it');}
}
studio_hardening_assert($annotated<60,'false-positive annotations stay targeted ('.$annotated.'; zero once every finding has a real fix)');
studio_hardening_assert(!preg_match('/^\s*#?\s*(exclude|paths-ignore)/m',(string)@file_get_contents($root.'/.semgrepignore')),'no Semgrep path exclusions');
require_once $root.'/src/StarterProposals.php';
$_GET['id']='../../config';ob_start();$starterCode=file_get_contents($root.'/public/starter.php');ob_end_clean();
studio_hardening_assert(str_contains($starterCode,"preg_match('/^[a-z0-9_-]{1,80}\$/D',\$_GET['id'])"),'starter ids are restricted before reaching file paths');
$py=trim((string)shell_exec('command -v python3'));
if($py!==''){
 $check=<<<'PY'
import importlib.util, sys, types
for m in ("runpod","huggingface_hub"):
    sys.modules[m]=types.ModuleType(m)
sys.modules["huggingface_hub"].hf_hub_download=lambda *a,**k:None
sys.modules["runpod"].serverless=types.SimpleNamespace(start=lambda *a,**k:None)
import pathlib
orig=pathlib.Path.read_text
pathlib.Path.read_text=lambda self,*a,**k:"zipvoice.bin.train_zipvoice" if str(self)=="/opt/recipe-modules.txt" else orig(self,*a,**k)
spec=importlib.util.spec_from_file_location("h",sys.argv[1]);h=importlib.util.module_from_spec(spec);spec.loader.exec_module(h)
bad=["file:///etc/passwd","http://studio.example/voice-finetune-io.php?t=1","https://169.254.169.254/latest/meta-data","https://user:pw@studio.example/voice-finetune-io.php?t=1","ftp://studio.example/voice-finetune-io.php?t=1"]
for u in bad:
    try: h.transfer_url(u); print("ACCEPTED",u); sys.exit(1)
    except RuntimeError: pass
assert h.transfer_url("https://studio.example/voice-finetune-io.php?t=1.get.2.ab")
assert not any(type(x).__name__ in ("HTTPHandler","FileHandler","FTPHandler","DataHandler") for x in h._OPENER.handlers)
print("ok")
PY;
 $tmp=tempnam(sys_get_temp_dir(),'zv');file_put_contents($tmp,$check);
 $out=trim((string)shell_exec(escapeshellarg($py).' '.escapeshellarg($tmp).' '.escapeshellarg($root.'/gpu-workers/zipvoice-finetune/handler.py').' 2>&1'));@unlink($tmp);
 studio_hardening_assert($out==='ok','fine-tune worker rejects non-Studio, non-HTTPS and credentialed transfer URLs ('.$out.')');
}
echo "Security and proposal regression tests completed.".PHP_EOL;
