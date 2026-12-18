<?php
declare(strict_types=1);
// UTF-8 code point operations for document validation; no global polyfills.
function studio_text_length(string $value): int {
    $n=preg_match_all('/./us',$value);
    if($n===false) throw new InvalidArgumentException('UTF-8 inválido');
    return $n;
}
function studio_text_prefix(string $value,int $length): string {
    if($length<0) throw new InvalidArgumentException('Longitud inválida');
    if(!preg_match('//u',$value)) throw new InvalidArgumentException('UTF-8 inválido');
    if($length===0)return '';
    preg_match('/^.{0,'.$length.'}/us',$value,$m);
    return $m[0]??'';
}
/**
 * Text that is drawn on an image. Bundled editorial fonts have no colour emoji, so pictographs became
 * empty boxes in the raster and differed from the browser preview. They belong in the social caption.
 */
function studio_render_text(string $value): string {
    if(!preg_match('//u',$value)) throw new InvalidArgumentException('UTF-8 inválido');
    $clean=preg_replace('/[\x{1F000}-\x{1FAFF}\x{2600}-\x{2712}\x{2714}-\x{27BF}\x{2B00}-\x{2BFF}\x{1F1E6}-\x{1F1FF}\x{FE0E}\x{FE0F}\x{200D}\x{20E3}\x{E0020}-\x{E007F}]/u','',$value)??$value;
    if($clean===$value)return $value;
    return trim(preg_replace('/[ \t]{2,}/u',' ',preg_replace('/[ \t]+$/mu','',$clean)??$clean)??$clean);
}
