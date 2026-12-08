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
