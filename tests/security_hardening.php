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
echo "Security and proposal regression tests completed.".PHP_EOL;
