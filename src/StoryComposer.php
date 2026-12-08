<?php
declare(strict_types=1);
require_once __DIR__.'/DesignStudio.php';
function story_styles():array{return ['editorial'=>'Editorial','light'=>'Revista clara','split'=>'Producto y mensaje','poster'=>'Cartel tipográfico','frame'=>'Fotografía enmarcada','abstract'=>'Ilustración geométrica original'];}
function story_ink(string $hex):string{ $v=[];foreach([1,3,5] as $i){$c=hexdec(substr($hex,$i,2))/255;$v[]=$c<=.04045?$c/12.92:(($c+.055)/1.055)**2.4;}return .2126*$v[0]+.7152*$v[1]+.0722*$v[2]>.179?'#111111':'#ffffff'; }
function story_document(string $text,int $resource,string $style='editorial',array $kit=[]):array {
 $text=trim($text);if($text===''||studio_text_length($text)>180||!isset(story_styles()[$style])||($style!=='abstract'&&$resource<1))throw new InvalidArgumentException('Introduce entre 1 y 180 caracteres y elige una imagen o la ilustración original.');
 $colors=array_values(array_filter($kit['colors']??[],fn($c)=>is_string($c)&&preg_match('/^#[a-f0-9]{6}$/iD',$c)));$bg=$colors[0]??($style==='light'?'#f5efe4':'#191a1e');$accent=$colors[1]??'#b69a61';$fg=story_ink($bg);$font=$kit['heading_font']??'modern';
 $rect=fn($x,$y,$w,$h,$c)=>['type'=>'rect','x'=>$x,'y'=>$y,'w'=>$w,'h'=>$h,'color'=>$c];
 $img=fn($x,$y,$w,$h)=>['type'=>'image','resource'=>$resource,'x'=>$x,'y'=>$y,'w'=>$w,'h'=>$h,'fit'=>'cover'];
 $txt=fn($x,$y,$w,$h,$size)=>['type'=>'text','x'=>$x,'y'=>$y,'w'=>$w,'h'=>$h,'text'=>$text,'size'=>$size,'weight'=>800,'color'=>$fg,'font'=>$font,'lineHeight'=>1.15];
 $size=studio_text_length($text)>100?48:64;
 $layers=match($style){
 'editorial','light'=>[$img(0,0,1080,1000),$rect(80,1090,110,12,$accent),$txt(80,1150,920,510,$size)],
 'split'=>[$img(80,280,920,780),$rect(80,1120,920,8,$accent),$txt(80,1190,920,480,$size)],
 'poster'=>[$txt(80,300,920,570,$size),$img(80,920,920,720),$rect(80,240,150,12,$accent)],
 'frame'=>[$rect(48,250,984,890,$accent),$img(80,282,920,826),$txt(80,1210,920,470,$size)],
 'abstract'=>[['type'=>'circle','x'=>120,'y'=>280,'w'=>600,'h'=>600,'color'=>$accent],['type'=>'circle','x'=>530,'y'=>580,'w'=>400,'h'=>400,'color'=>$fg,'opacity'=>.3],$rect(80,1100,110,12,$accent),$txt(80,1160,920,510,$size)]};
 return studio_document(['format'=>'story','pages'=>[['background'=>$bg,'layers'=>$layers]]]);
}
