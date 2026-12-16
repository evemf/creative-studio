<?php
declare(strict_types=1);
require __DIR__.'/../src/ProposalFeed.php';
foreach([[0,0,false,true],[5,3,false,true],[6,0,false,false],[0,4,false,false],[0,0,true,false]] as [$inventory,$daily,$recent,$expected]){
 if(proposal_feed_needed($inventory,$daily,$recent)!==$expected)throw new RuntimeException('Automatic replenishment policy failed');
}
echo "Proposal replenishment policy OK\n";

if(proposal_feed_channels(['instagram'],'all')!==['instagram']||proposal_feed_channels(['linkedin'],'story')!==['instagram','facebook'])throw new RuntimeException('Invalid automatic channel preference');

foreach([
 [['post'=>20,'reel'=>0,'story'=>0,'carousel'=>0],'all','story'],
 [['post'=>20,'reel'=>0,'story'=>2,'carousel'=>4],'all','reel'],
 [['post'=>4,'reel'=>4,'story'=>3,'carousel'=>4],'all','story'],
 [['post'=>4,'reel'=>4,'story'=>4,'carousel'=>4],'all',null],
 [['post'=>4,'reel'=>4,'story'=>0,'carousel'=>4],'linkedin',null]
] as [$counts,$network,$expected])if(proposal_feed_next_format($counts,$network)!==$expected)throw new RuntimeException('Format reserve selection failed');

if(proposal_feed_channels(['linkedin'],'story',true)!==[]||proposal_feed_channels(['tiktok'],'reel',true)!==['tiktok']||proposal_feed_channels([],'post',true)!==[])throw new RuntimeException('Strict brand channel routing failed');
