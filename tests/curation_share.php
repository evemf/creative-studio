<?php
require_once __DIR__.'/../src/CurationShare.php';
if(!isset(curation_share_modes('instagram','post')['story'])||isset(curation_share_modes('linkedin','post')['story']))throw new RuntimeException('Share mode compatibility');
if(curation_share_text('  Una reflexió  ')!=='Una reflexió')throw new RuntimeException('Comment normalization');
echo "Curation share OK\n";
