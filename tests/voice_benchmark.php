<?php
declare(strict_types=1);
// Pure parts of the personal-voice benchmark: held-out set, segmentation, pace, comparison.
require __DIR__.'/../src/core.php';
require_once __DIR__.'/../src/PersonalVoice.php';
$n = 0; $eq = function ($got, $want, string $what) use (&$n) { $n++; if ($got !== $want) { fwrite(STDERR, "FAIL $what: got [".var_export($got, true)."] want [".var_export($want, true)."]\n"); exit(1); } };

// Held out: never part of what the owner recorded, one per register, one chunk each.
$eq(array_keys(VOICE_BENCHMARK_SET), array_keys(CATALAN_REGISTERS), 'one sentence per register');
$words = fn(string $t) => array_unique(preg_split('/[^\p{L}·]+/u', mb_strtolower($t), -1, PREG_SPLIT_NO_EMPTY));
foreach (VOICE_BENCHMARK_SET as $s) foreach (CATALAN_PROMPTS as $p) { $a = $words($s); $c = $words($p); if (count(array_intersect($a, $c)) / count(array_unique(array_merge($a, $c))) > 0.3) $eq($s, 'distinct', 'benchmark overlaps a guided prompt'); }
$eq(count(personal_voice_chunks(implode("\n\n", VOICE_BENCHMARK_SET))), count(VOICE_BENCHMARK_SET), 'one chunk per sentence, so timings delimit sentences');
$covered = []; foreach (CATALAN_PHONETIC_FEATURES as $k => $re) if (preg_match($re, mb_strtolower(implode(' ', VOICE_BENCHMARK_SET)))) $covered[] = $k;
foreach (['l·l', 'ny', 'ix', 'ç', 'apòstrof', 'nombres', 'pregunta', 'exclamació', 'í/ú', 'ò'] as $f) $eq(in_array($f, $covered, true), true, "covers $f");
$eq(strlen(voice_benchmark_set_hash()), 12, 'set hash');

// Intelligibility reads numbers the same way on both sides.
$eq(voice_wer_spoken('Obrim a les 10 amb un 20 % de descompte', 'obrim a les deu amb un vint per cent de descompte'), 0.0, 'digits vs words');
$eq(voice_wer_spoken('Bon dia a tothom', 'bon dia tothom'), 0.25, 'deletion counted');
$eq(voice_word_count('L’equip d’en Pau, il·lusionat!'), 4, 'Catalan word count keeps apostrophes and l·l');

// Owner pace: needs ≥ 20 s of voiced speech; pauses are not speaking rate.
$take = fn(string $t, float $d, float $ratio = 1.0) => ['transcript' => $t, 'metrics' => ['normalized' => ['duration' => $d, 'speech_ratio' => $ratio]]];
$eq(voice_owner_wpm([$take('una dues tres', 5.0)]), null, 'too little speech');
$eq(voice_owner_wpm(array_fill(0, 4, $take(str_repeat('paraula ', 15), 6.0))), 150.0, '60 words in 24 s');
$eq(voice_owner_wpm(array_fill(0, 4, $take(str_repeat('paraula ', 15), 12.0, 0.5))), 150.0, 'pauses discounted');

$items = [['register' => 'conversa', 'text' => 'Hola a tots', 'start' => 0.0, 'end' => 1.0, 'wer' => 0.0], ['register' => 'narracio', 'text' => 'Plou sobre les teulades', 'start' => 1.3, 'end' => 2.3, 'wer' => 0.25]];
$s = voice_benchmark_summary($items, 2.3, 4.6, 140.0);
$eq([$s['wer_mean'], $s['wer_max'], $s['worst'], $s['rtf'], $s['wpm'], $s['pace_ratio']], [0.125, 0.25, 'narracio', 2.0, 210.0, 1.5], 'summary');
$eq(voice_benchmark_summary([['register' => 'x', 'text' => 'a b', 'start' => 0.0, 'end' => 1.0, 'wer' => null]], 1.0, 1.0, null)['wer_mean'], null, 'no transcriber → no WER, never zero');

// Comparison before activation.
$b = fn(?float $wer, ?float $pace, string $set = '') => ['set' => $set ?: voice_benchmark_set_hash(), 'wer_mean' => $wer, 'pace_ratio' => $pace];
$eq(count(voice_benchmark_compare([], null)), 1, 'no benchmark → warn');
$eq(voice_benchmark_compare(['benchmark' => $b(0.1, 1.0)], ['benchmark' => $b(0.08, 1.0)]), [], 'within tolerance');
$eq(count(voice_benchmark_compare(['benchmark' => $b(0.2, 1.0)], ['benchmark' => $b(0.08, 1.0)])), 1, 'worse intelligibility');
$eq(voice_benchmark_compare(['benchmark' => $b(0.2, 1.0)], ['benchmark' => $b(0.08, 1.0, 'otherset0000')]), [], 'different sets are never compared');
$eq(count(voice_benchmark_compare(['benchmark' => $b(0.1, 1.4)], null)), 1, 'pace far from the owner');
$r = fn(int $x) => ['similarity' => $x, 'pronunciation' => $x, 'naturalness' => $x];
$eq(count(voice_benchmark_compare(['benchmark' => $b(0.1, 1.0), 'owner_rating' => $r(3)], ['benchmark' => $b(0.1, 1.0), 'owner_rating' => $r(4)])), 1, 'owner rates it lower');
echo "Voice benchmark OK ($n checks)\n";
