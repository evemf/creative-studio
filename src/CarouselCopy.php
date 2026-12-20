<?php
declare(strict_types=1);

/** Authored internal carousel pages. No arbitrary markup, truncation or caption splitting. */
function carousel_copy_key(string $text):string {
 return trim((string)preg_replace('/[^\p{L}\p{N}]+/u',' ',mb_strtolower($text,'UTF-8')));
}
function carousel_copy_normalize(mixed $raw):array {
 if(!is_array($raw)||!array_is_list($raw)||count($raw)<2||count($raw)>4)return [];
 $slides=[];$titles=[];$bodies=[];
 foreach($raw as $slide){
  if(!is_array($slide))return [];
  $title=$slide['title']??null;$body=$slide['body']??null;
  if(!is_string($title)||!is_string($body)||!preg_match('//u',$title.$body)||preg_match('/[\x00-\x1F\x7F<>]/u',$title.$body))return [];
  $title=trim($title);$body=trim($body);
  if(mb_strlen($title)<4||mb_strlen($title)>64||mb_strlen($body)<20||mb_strlen($body)>140||preg_match('~(?:https?://|#|…$|\.\.\.$)~u',$title.' '.$body))return [];
  $tk=carousel_copy_key($title);$bk=carousel_copy_key($body);
  if($tk===$bk||isset($titles[$tk])||isset($bodies[$bk])||count(explode(' ',$bk))<5)return [];
  $titles[$tk]=true;$bodies[$bk]=true;$slides[]=['title'=>$title,'body'=>$body];
 }
 return $slides;
}
function carousel_copy_text(array $slides):string {
 return implode(' ',array_map(static fn($s)=>$s['title'].' '.$s['body'],$slides));
}
