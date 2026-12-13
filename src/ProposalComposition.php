<?php
declare(strict_types=1);
/** Editorial geometry in actual canvas pixels, excluding mobile chrome and the visual centre. */
function proposal_headline_geometry(int $w,int $h):array {
 $vertical=$h/$w>1.5;
 $x=(int)round($w*.075);
 $bottom=(int)round($h*($vertical?.77:.92));
 $height=(int)round($w*.145);
 $y=$bottom-$height;
 return ['x'=>$x,'y'=>$y,'w'=>(int)round($w*($vertical?.72:.85)),'h'=>$height,'fade_y'=>(int)round($h*($vertical?.53:.57)),'bottom'=>$bottom,'max_size'=>(int)round($w*.054)];
}
function proposal_headline_useful(string $text,string $brand=''):bool {
 $s=mb_strtolower(trim(preg_replace('/\s+/u',' ',$text)??''));
 if(mb_strlen($s)<5||mb_strlen($s)>60)return false;
 $b=mb_strtolower(trim($brand));
 $s=rtrim($s,'.!?');
 if($b!==''&&($s===$b||in_array($s,['descubre '.$b,'descobreix '.$b,'discover '.$b,'conoce '.$b,'coneix '.$b],true)))return false;
 return !preg_match('/^(descubre|descobreix|discover|conoce|coneix)\s+eveliax$/iu',$s);
}
