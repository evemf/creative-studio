<?php
declare(strict_types=1);
require_once __DIR__.'/Text.php';
require_once __DIR__.'/BrandKit.php';

/**
 * Video project document (reels, stories in video, feed videos).
 * v2 adds per-scene text styling, motion and transitions plus project-level
 * aspect, audio and subtitle settings. v1 documents (scenes with
 * duration/asset/text/visual/color) still validate and gain defaults.
 */
const REEL_ASPECTS = ['9:16', '4:5', '1:1', '16:9'];
const REEL_TEXT_POS = ['top', 'middle', 'bottom'];
const REEL_TEXT_STYLE = ['subtitle', 'title', 'caption', 'none', 'kinetic', 'lower_third', 'editorial'];
const REEL_MOTION = ['none', 'zoom-in', 'zoom-out', 'pan-left', 'pan-right'];
const REEL_TRANSITION = ['cut', 'fade', 'slide', 'zoom'];
const REEL_MAX_SECONDS = 180;

function creative_project(array $input, array $allowed, array $voiceJobs = [], array $audioResources = []): array {
    $scenes = $input['scenes'] ?? [];
    if (!is_array($scenes) || !count($scenes) || count($scenes) > 60) throw new InvalidArgumentException('Entre 1 y 60 escenas');
    $color = static function ($v, string $def): string {
        $v = (string)($v ?? $def);
        if (!preg_match('/^#[a-f0-9]{6}$/iD', $v)) throw new InvalidArgumentException('Color no válido');
        return strtolower($v);
    };
    $pick = static fn($v, array $list, string $def): string => in_array($v, $list, true) ? $v : $def;
    $out = []; $total = 0.0;
    foreach ($scenes as $s) {
        if (!is_array($s)) throw new InvalidArgumentException('Escena no válida');
        $d = $s['duration'] ?? null;
        if (!is_numeric($d) || (float)$d < 0.5 || (float)$d > 30) throw new InvalidArgumentException('Cada escena dura entre 0,5 y 30 segundos');
        $d = round((float)$d * 2) / 2; // half-second steps
        if ($d == floor($d)) $d = (int)$d;
        $total += $d;
        if ($total > REEL_MAX_SECONDS) throw new InvalidArgumentException('El vídeo no puede superar '.REEL_MAX_SECONDS.' segundos');
        $asset = (int)($s['asset'] ?? 0);
        if ($asset && !in_array($asset, $allowed, true)) throw new InvalidArgumentException('Recurso no disponible');
        $text = (string)($s['text'] ?? ''); $visual = (string)($s['visual'] ?? '');
        if (studio_text_length($text) > 2000 || studio_text_length($visual) > 2000) throw new InvalidArgumentException('Texto demasiado largo');
        $logoResource=(int)($s['logoResource']??0);if($logoResource<0||($logoResource&&!in_array($logoResource,$allowed,true)))throw new InvalidArgumentException('Logotipo de escena no disponible');
        $size = (int)($s['textSize'] ?? 0);
        $number=static function($v,float $default,float $min,float $max):float {
            if(!is_numeric($v)||!is_finite((float)$v))return $default;
            return round(max($min,min($max,(float)$v)),3);
        };
        $layers=$s['overlays']??[];if(!is_array($layers)||count($layers)>5)throw new InvalidArgumentException('Máximo 5 capas por escena');
        $overlays=[];
        foreach($layers as $layer){
            if(!is_array($layer))throw new InvalidArgumentException('Capa no válida');
            $rid=(int)($layer['asset']??0);if(!$rid||!in_array($rid,$allowed,true))throw new InvalidArgumentException('Recurso de capa no disponible');
            $pose=static fn(array $p):array=>['x'=>$number($p['x']??50,50,0,100),'y'=>$number($p['y']??50,50,0,100),'scale'=>$number($p['scale']??30,30,5,100),'opacity'=>$number($p['opacity']??1,1,0,1),'rotation'=>$number($p['rotation']??0,0,-180,180)];
            $from=$pose($layer);$end=$layer['end']??null;if($end!==null&&!is_array($end))throw new InvalidArgumentException('Fotograma final no válido');
            $keys=$layer['keyframes']??[];if(!is_array($keys)||count($keys)>12)throw new InvalidArgumentException('Máximo 12 fotogramas intermedios por capa');$frames=[];$last=0;
            foreach($keys as $key){if(!is_array($key)||!is_numeric($key['at']??null)||!is_finite((float)$key['at']))throw new InvalidArgumentException('Fotograma no válido');$at=round((float)$key['at'],6);if($at<=$last||$at>=1)throw new InvalidArgumentException('Fotogramas fuera de orden');$frames[]=['at'=>$at]+$pose($key);$last=$at;}
            $overlays[]=['asset'=>$rid]+$from+['end'=>$end===null?null:$pose($end),'keyframes'=>$frames,'sourceStart'=>$number($layer['sourceStart']??0,0,0,3600),'volume'=>$number($layer['volume']??0,0,0,1),'background'=>$pick($layer['background']??null,['original','green'],'original'),'keyStrength'=>$number($layer['keyStrength']??35,35,10,90)];
        }
        $out[] = [
            'overlays'=>$overlays,
            'clipVolume'=>$number($s['clipVolume']??0,0,0,1),
            'speed' => max(0.25,min(4.0,is_numeric($s['speed'] ?? null)?(float)$s['speed']:1.0)),
            'sourceStart' => max(0,min(3600,is_numeric($s['sourceStart'] ?? null)?(float)$s['sourceStart']:0)),
            'brightness' => max(50,min(150,(int)($s['brightness']??100))),
            'contrast' => max(50,min(150,(int)($s['contrast']??100))),
            'saturation' => max(0,min(200,(int)($s['saturation']??100))),
            'logoResource' => $logoResource,
            'logoPlacement' => $pick($s['logoPlacement']??null,['default','hidden','custom'],'default'),
            'logoX' => max(0,min(100,(float)($s['logoX']??50))),
            'logoY' => max(0,min(100,(float)($s['logoY']??50))),
            'logoWidth' => max(5,min(80,(float)($s['logoWidth']??20))),
            'logoAngle' => max(-45,min(45,(float)($s['logoAngle']??0))),
            'boardStyle' => $pick($s['boardStyle']??null,['none','whiteboard','promo_series','airport_board','lesson_editorial','lesson_culture'],'none'),
            'lessonLabel'=>mb_substr(trim((string)($s['lessonLabel']??'')),0,60),
            'lessonTitle'=>mb_substr(trim((string)($s['lessonTitle']??'')),0,120),
            'lessonFooter'=>mb_substr(trim((string)($s['lessonFooter']??'')),0,100),
            'lessonNumber'=>mb_substr(trim((string)($s['lessonNumber']??'')),0,12),
            'boardAccent' => $color($s['boardAccent']??null,'#227b78'),
            'textAnimation' => $pick($s['textAnimation']??null,['fade','write','pop','none'],'fade'),
            'duration' => $d, 'asset' => $asset, 'text' => $text, 'visual' => $visual,
            'color' => $color($s['color'] ?? null, '#18252b'),
            'textColor' => $color($s['textColor'] ?? null, '#ffffff'),
            'textBg' => $color($s['textBg'] ?? null, '#000000'),
            'textPos' => $pick($s['textPos'] ?? null, REEL_TEXT_POS, 'bottom'),
            'textStyle' => $pick($s['textStyle'] ?? null, REEL_TEXT_STYLE, 'subtitle'),
            'textSize' => $size >= 20 && $size <= 140 ? $size : 0,
            'font' => isset(STUDIO_FONTS[$s['font'] ?? '']) ? $s['font'] : 'modern',
            'motion' => $pick($s['motion'] ?? null, REEL_MOTION, 'none'),
            'transition' => $pick($s['transition'] ?? null, REEL_TRANSITION, 'cut'),
            'transitionDuration' => max(0.1,min(2,(float)($s['transitionDuration']??0.5),$d)),
            'fit' => ($s['fit'] ?? '') === 'contain' ? 'contain' : 'cover',
        ];
    }
    if (isset($input['audio']) && is_array($input['audio'])) {
        foreach (['voice'=>'narration','music'=>'music'] as $old=>$new) if (!isset($input[$new]) && !empty($input['audio'][$old])) $input[$new]=['source'=>'resource','id'=>(int)$input['audio'][$old]];
        $input['musicVolume'] ??= $input['audio']['volume'] ?? 0.2;
    }
    $audio = static function ($a) use ($voiceJobs, $audioResources): ?array {
        if (!is_array($a) || !in_array($a['source'] ?? '', ['upload', 'voice', 'resource'], true)) return null;
        $id = (int)($a['id'] ?? 0);
        if ($a['source'] === 'voice' && !in_array($id, $voiceJobs, true)) throw new InvalidArgumentException('Narración de Voice Studio no disponible');
        if ($a['source'] === 'resource' && !in_array($id, $audioResources, true)) throw new InvalidArgumentException('Audio de biblioteca no disponible');
        return ['source' => $a['source'], 'id' => $id];
    };
    $effects=$input['effects']??[];
    if(!is_array($effects)||count($effects)>12)throw new InvalidArgumentException('Máximo 12 efectos de sonido');
    $effectList=[];
    foreach($effects as $effect){
        if(!is_array($effect)||!is_numeric($effect['start']??null)||!is_numeric($effect['duration']??null)||!is_numeric($effect['offset']??0)||!is_numeric($effect['volume']??1))throw new InvalidArgumentException('Efecto no válido');
        $id=(int)($effect['id']??0);if(!$id||!in_array($id,$audioResources,true))throw new InvalidArgumentException('Efecto de biblioteca no disponible');
        $start=(float)$effect['start'];$duration=(float)$effect['duration'];$offset=(float)($effect['offset']??0);$volume=(float)($effect['volume']??1);
        if(!is_finite($start)||!is_finite($duration)||!is_finite($offset)||!is_finite($volume)||$start<0||$start>180||$duration<0.1||$duration>180||$offset<0||$offset>3600||$volume<0||$volume>1)throw new InvalidArgumentException('Parámetros de audio fuera de rango');
        // Keep cues when the timeline is shortened; out-of-range cues are silent until extended.
        $effectList[]=['id'=>$id,'start'=>round($start,2),'duration'=>round($duration,2),'offset'=>round($offset,2),'volume'=>round($volume,2)];
    }
    $vol = (float)($input['musicVolume'] ?? 0.2);
    return [
        'version' => 2,
        'platform' => $pick($input['platform'] ?? null, ['instagram','facebook','tiktok','linkedin'], 'instagram'),
        'caption' => mb_substr((string)($input['caption'] ?? ''),0,($input['platform']??'')==='linkedin'?3000:2200),
        'script' => mb_substr((string)($input['script'] ?? ''),0,2200),
        'aspect' => $pick($input['aspect'] ?? null, REEL_ASPECTS, '9:16'),
        'subtitles' => (bool)($input['subtitles'] ?? true),
        'narrationVolume' => max(0,min(1,(float)($input['narrationVolume']??1))),
        'musicVolume' => max(0, min(1, $vol)),
        'effects' => $effectList,
        'narration' => $audio($input['narration'] ?? null),
        'music' => ($input['music']['source'] ?? '') === 'voice' ? null : $audio($input['music'] ?? null),
        'logo' => (bool)($input['logo'] ?? false),
        'scenes' => $out,
    ];
}
