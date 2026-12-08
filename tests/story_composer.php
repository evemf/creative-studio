<?php
require __DIR__.'/../src/StoryComposer.php';
$d=story_document('Una història en català',42);if($d['format']!=='story'||$d['pages'][0]['layers'][0]['resource']!==42||$d['pages'][0]['layers'][2]['text']!=='Una història en català')throw new RuntimeException('Story incorrecta');foreach([['',1],['test',0],[str_repeat('a',181),1]] as [$t,$r]){try{story_document($t,$r);throw new RuntimeException('Aceptó datos inválidos');}catch(InvalidArgumentException $e){}}echo "Story composer OK\n";
