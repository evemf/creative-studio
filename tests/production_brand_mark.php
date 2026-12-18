<?php
declare(strict_types=1);
// The brand mark goes only where it is legible and clear of the composition's text, never on a white box.
require __DIR__.'/../src/ProductionBrandMark.php';
function mark_check(bool $ok,string $why):void{if(!$ok){fwrite(STDERR,"FAIL: $why\n");exit(1);}}
$dir=sys_get_temp_dir().'/mark-'.bin2hex(random_bytes(4));mkdir($dir);
$solid=function(int $w,int $h,array $rgb){$im=imagecreatetruecolor($w,$h);imagefill($im,0,0,imagecolorallocate($im,...$rgb));return $im;};
// Opaque JPEG logo on white (like a scanned mark) and a transparent dark logo.
$im=$solid(300,120,[255,255,255]);imagefilledrectangle($im,40,30,260,90,imagecolorallocate($im,20,20,20));imagejpeg($im,"$dir/opaque.jpg",95);
$im=imagecreatetruecolor(300,120);imagesavealpha($im,true);imagealphablending($im,false);imagefill($im,0,0,imagecolorallocatealpha($im,0,0,0,127));imagefilledrectangle($im,40,30,260,90,imagecolorallocate($im,25,30,60));imagepng($im,"$dir/dark.png");
$isClear=fn(GdImage $c,int $x,int $y)=>(imagecolorat($c,$x,$y)>>24)===127;
// No white box: outside the logo pixels the canvas stays transparent, even right next to the mark.
$c=production_brand_mark_canvas("$dir/dark.png",1080,1350,'photo',$solid(1080,1350,[240,236,228]));
mark_check($c!==null,'dark mark on a pale photo is placed');
$opaque=0;for($x=0;$x<540;$x+=3)for($y=0;$y<300;$y+=3)if(!$isClear($c,$x,$y)&&((imagecolorat($c,$x,$y)&0xffffff)===0xffffff))$opaque++;
mark_check($opaque===0,'no white backing box ('.$opaque.')');
mark_check(production_brand_mark_canvas("$dir/dark.png",1080,1350,'photo',$solid(1080,1350,[15,18,30]))===null,'dark mark on a dark photo is left out');
mark_check(production_brand_mark_canvas("$dir/opaque.jpg",1080,1350,'photo',$solid(1080,1350,[40,60,50]))===null,'opaque white-backed logo is not pasted on a dark photo');
mark_check(production_brand_mark_canvas("$dir/opaque.jpg",1080,1350,'photo',$solid(1080,1350,[250,250,250]))!==null,'opaque logo placed where its backdrop blends in');
mark_check(production_brand_mark_canvas("$dir/dark.png",1080,1920,'meme',$solid(1080,1920,[240,240,240]))===null,'memes carry no stamped logo');
// Text at the bottom (lower): the mark goes to the top; text at the top (upper): to the bottom.
$bg=$solid(1080,1350,[240,236,228]);
$c=production_brand_mark_canvas("$dir/dark.png",1080,1350,'lower',$bg);$top=false;for($y=0;$y<400;$y+=4)for($x=0;$x<1080;$x+=8)if(!$isClear($c,$x,$y))$top=true;
mark_check($top,'lower layout keeps the mark at the top');
$c=production_brand_mark_canvas("$dir/dark.png",1080,1350,'upper',$bg);$high=false;for($y=0;$y<500;$y+=4)for($x=0;$x<1080;$x+=8)if(!$isClear($c,$x,$y))$high=true;
mark_check(!$high,'upper layout keeps the mark away from the top text');
// Only the dark half is legible: the mark moves to the other corner instead of being dropped.
$split=$solid(1080,1350,[15,18,30]);imagefilledrectangle($split,540,0,1079,1349,imagecolorallocate($split,240,236,228));
$c=production_brand_mark_canvas("$dir/dark.png",1080,1350,'lower',$split);$right=false;for($y=0;$y<400;$y+=4)for($x=540;$x<1080;$x+=8)if(!$isClear($c,$x,$y))$right=true;
mark_check($c!==null&&$right,'mark moves to the legible corner');
array_map('unlink',glob("$dir/*"));rmdir($dir);
echo "Production brand mark OK\n";
