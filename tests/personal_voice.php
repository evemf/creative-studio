<?php
declare(strict_types=1);
// Pure parts of the personal voice: Catalan numbers, pronunciation normalisation, chunking.
require __DIR__.'/../src/core.php';
require_once __DIR__.'/../src/PersonalVoice.php';
$n = 0; $eq = function ($got, $want, string $what) use (&$n) { $n++; if ($got !== $want) { fwrite(STDERR, "FAIL $what: got [".var_export($got, true)."] want [".var_export($want, true)."]\n"); exit(1); } };
$eq(catalan_number_words(21), 'vint-i-un', '21');
$eq(catalan_number_words(32), 'trenta-dos', '32');
$eq(catalan_number_words(117), 'cent disset', '117');
$eq(catalan_number_words(500), 'cinc-cents', '500');
$eq(catalan_number_words(1999), 'mil nou-cents noranta-nou', '1999');
$eq(catalan_number_words(2026), 'dos mil vint-i-sis', '2026');
$eq(catalan_number_words(3_000_000), 'tres milions', '3M');
$eq(catalan_numeral_words('1.250'), 'mil dos-cents cinquanta', 'thousands dot');
$eq(catalan_numeral_words('3,5'), 'tres coma cinc', 'decimal');
$eq(catalan_text_for_speech('Obrim a les 8:45 i tanquem a les 20:00.'), 'Obrim a les vuit i quaranta-cinc i tanquem a les vint en punt.', 'times');
$eq(catalan_text_for_speech('Hem crescut un 30% i costa 23,50 €.'), 'Hem crescut un trenta per cent i costa vint-i-tres euros amb cinquanta cèntims.', 'percent and euros');
$eq(catalan_text_for_speech('Parlem amb la FCSD i el SEPE.', ['SEPE' => 'sepe']), 'Parlem amb la efa ce essa de i el sepe.', 'acronyms spelled unless in lexicon');
$eq(catalan_text_for_speech('Visiteu Eveliax Studio.', ['Eveliax' => 'Evèliax']), 'Visiteu Evèliax Studio.', 'proper name from lexicon');
$c = personal_voice_chunks("Primera frase. Segona frase!\n\nNou paràgraf amb una idea.");
$eq(count($c), 2, 'chunks grouped by paragraph');
$eq($c[0]['pause'], PERSONAL_VOICE_PAUSE === 0.0 ? 0.0 : PERSONAL_VOICE_PARAGRAPH, 'paragraph pause');
$eq($c[1]['pause'], 0.0, 'no trailing pause');
$long = personal_voice_chunks(str_repeat('Una frase de prova bastant llarga, amb comes i paraules. ', 30));
$eq(max(array_map(fn($x) => mb_strlen($x['text']), $long)) <= PERSONAL_VOICE_CHUNK, true, 'chunks within limit');
echo "Personal voice OK ($n checks)\n";


$previewChunks=personal_voice_chunks(str_repeat('Aquesta és una frase de prova. ',14),140);
if(count($previewChunks)<2||max(array_map(static fn($c)=>mb_strlen($c['text']),$previewChunks))>140)throw new RuntimeException('Preview fragments exceed bounded size');
echo "Voice preview uses bounded production synthesis chunks OK\n";

// A long take must be cut only at a verified transcript boundary. The original
// caption and reference identity are never replaced with an ASR guess.
$words=['Bon','dia','a','tothom.','Avui','parlarem','de','creativitat.'];
$timed=[];foreach($words as $i=>$w)$timed[]=['word'=>$w,'start'=>.15+$i*.9,'end'=>.83+$i*.9];
$excerpt=catalan_voice_reference_excerpt('Bon dia a tothom. Avui parlarem de creativitat. Una altra frase.',[['words'=>$timed]],15.0);
$eq($excerpt['text']??null,'Bon dia a tothom.','short aligned reference');
$eq(($excerpt['end']??99)<4.0,true,'reference waveform ends before next sentence');
$wrong=$timed;$wrong[1]['word']='nit';
$eq(catalan_voice_reference_excerpt('Bon dia a tothom. Avui parlarem de creativitat.',[['words'=>$wrong]],15.0),null,'reject misaligned reference');
$eq(catalan_voice_reference_excerpt('Bon dia a tothom.',[['words'=>$timed]],8.0),null,'already short reference unchanged');
echo "Catalan reference alignment OK\n";
