<?php
declare(strict_types=1);
require_once __DIR__.'/MediaTools.php';
require_once __DIR__.'/Text.php';
/** Intentional text-led microlearning, not a substitute for missing cinematic assets. */
function educational_scene_text(array $scene): string {
    $text=trim((string)($scene['on_screen_text']??''));
    if($text==='' || studio_text_length($text)>160 || preg_match('/[\x00-\x08\x0B-\x1F]/',$text)) throw new InvalidArgumentException('Texto de escena ausente o demasiado largo (160 caracteres).');
    $lines=[];$line='';
    foreach(preg_split('/\s+/u',$text) as $word){
        if(studio_text_length($word)>18)throw new InvalidArgumentException('Palabra demasiado larga para la composición.');
        if(studio_text_length(trim($line.' '.$word))>18){$lines[]=$line;$line=$word;}else $line=trim($line.' '.$word);
    }
    $lines[]=$line;if(count($lines)>12)throw new InvalidArgumentException('Demasiadas líneas.');return implode("\n",$lines);
}
function educational_clip(string $ffmpeg,array $scene,string $output,string $color,int $index):void {
    $text=educational_scene_text($scene);$seconds=(float)($scene['duration_seconds']??0);
    if($seconds<1||$seconds>30||!is_finite($seconds))throw new InvalidArgumentException('Duración inválida');
    if(!preg_match('/^#[0-9a-f]{6}$/iD',$color))$color='#233c35';
    $rgb=sscanf(substr($color,1),'%2x%2x%2x');$lum=0;foreach($rgb as $i=>$v){$v/=255;$lum+=([.2126,.7152,.0722][$i])*($v<=.04045?$v/12.92:(($v+.055)/1.055)**2.4);}$fg=$lum>.179?'black':'white';
    $file=tempnam('/tmp','studio-text-');if($file===false)throw new RuntimeException('Temporal no disponible');
    try{if(file_put_contents($file,$text)===false)throw new RuntimeException('No se pudo escribir texto');
        $progress="drawbox=x=64:y=1150:w=592:h=8:color=$fg@0.18:t=fill,drawbox=x=64:y=1150:w=592:h=8:color=$fg:t=fill:enable='gte(t,$seconds-0.25)'";
        $filter="drawbox=x=64:y=210:w=592:h=5:color=$fg:t=fill,drawtext=fontfile=".media_font_file().":fontsize=42:fontcolor=$fg:textfile=$file:expansion=none:line_spacing=12:x=(w-text_w)/2:y=(h-text_h)/2-35*(1-min(t/0.4\\,1)),drawbox=x=64:y=1060:w=592:h=5:color=$fg:t=fill,drawtext=fontfile=".media_font_file().":fontsize=24:fontcolor=$fg:text=".($index+1).":x=64:y=1090,$progress,fade=t=in:st=0:d=0.25";
        media_ffmpeg($ffmpeg,['-f','lavfi','-i','color=c=0x'.substr($color,1).':s=720x1280:r=25','-t',(string)$seconds,'-vf',$filter,'-an','-c:v','libx264','-threads','2','-pix_fmt','yuv420p',$output]);
    }finally{@unlink($file);}
}
