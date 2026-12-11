<?php
declare(strict_types=1);
require_once __DIR__.'/CreativeProject.php';
require_once __DIR__.'/NetworkProfiles.php';

/** Build an editable timeline from clean source shots, never the flattened preview MP4. */
function starter_reel_document(array $concept,array $shots,array $kit,string $network):array {
    studio_network($network);
    if(($concept['kind']??'')!=='reel'||empty($concept['shots'])||count($shots)!==count($concept['shots']))throw new InvalidArgumentException('Faltan planos originales de esta propuesta. No se puede editar el texto incrustado del vídeo final.');
    $scenes=[];$ids=[];
    foreach($concept['shots'] as $i=>$visual){
        $asset=(int)($shots[$i]??0);
        if($asset<=0)throw new InvalidArgumentException('Falta el plano '.($i+1));
        $ids[]=$asset;
        $scenes[]=['asset'=>$asset,'duration'=>$i===0?4.5:4,'text'=>(string)($concept['lines'][$i]??''),'visual'=>(string)$visual,
          'textStyle'=>'subtitle','textPos'=>'bottom','textColor'=>'#ffffff','textBg'=>'#000000','font'=>$kit['body_font']??'modern',
          'motion'=>$i%2?'zoom-out':'zoom-in','transition'=>$i?'fade':'cut','fit'=>'cover'];
    }
    return creative_project(['aspect'=>'9:16','platform'=>$network,'caption'=>(string)($concept['body']??implode("\n",$concept['lines']??[])),'subtitles'=>true,'logo'=>!empty($kit['logo']),'scenes'=>$scenes],$ids);
}
