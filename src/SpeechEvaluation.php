<?php
declare(strict_types=1);
/** Ordered word edit distance. Includes short and repeated words, ignores case
 * and punctuation, retains accents. Not a measurement of naturalness. */
function speech_eval_words(string $s):array {
    return preg_split('/[^\p{L}\p{M}\p{N}]+/u',mb_strtolower($s),-1,PREG_SPLIT_NO_EMPTY)?:[];
}
function speech_eval_distance(string $reference,string $heard):array {
    $a=speech_eval_words($reference);$b=speech_eval_words($heard);
    $prev=range(0,count($b));
    foreach($a as $i=>$w){$cur=[$i+1];foreach($b as $j=>$v)$cur[]=min($prev[$j+1]+1,$cur[$j]+1,$prev[$j]+($w===$v?0:1));$prev=$cur;}
    return ['words'=>count($a),'edits'=>$prev[count($b)]];
}
function speech_eval_corpus():array {
    return [
      'ca'=>['Bon dia. Avui aprendrem a fer pa de massa mare a casa.','La Júlia i en Jordi treballen a Sabadell. Què en penseu?','El taller comença a les vuit i dura dues hores.'],
      'es'=>['Buenos días. Hoy aprenderemos a hacer pan de masa madre en casa.','¿Qué tal si mañana visitamos Zaragoza con Julia y Jorge?','La reunión empieza a las ocho y cuesta veintitrés euros.'],
      'en'=>['Good morning. Today we will learn to bake sourdough bread at home.','Could George and Julia share their thoughts about the project?','The workshop starts at eight and costs twenty-three euros.']
    ];
}
