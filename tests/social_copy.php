<?php
declare(strict_types=1);
/** Per-network caption rules and the validator that guards AI adaptations (pure, no providers). */
require __DIR__.'/../src/core.php';
require_once __DIR__.'/../src/IntelligenceEngine.php';
require_once __DIR__.'/../src/SocialCopy.php';
$n = 0;
$ok = function (bool $c, string $m) use (&$n) { $n++; if (!$c) { fwrite(STDERR, "FAIL: $m\n"); exit(1); } };
$codes = fn(array $l) => array_column($l['issues'], 'code');

// Stats
$s = social_copy_stats("Tast de cafè dissabte! Vine a provar-lo.\nMés info a https://exemple.cat #cafè #Cafè #barcelona @lumen.cafe correu a info@exemple.cat");
$ok($s['hashtags'] === 3 && $s['duplicate_hashtags'] === ['#cafè'], 'hashtags counted case-insensitively with duplicates');
$ok($s['mentions'] === 1, 'e-mail addresses are not mentions');
$ok($s['links'] === ['https://exemple.cat'] && $s['hook'] === 'Tast de cafè dissabte!', 'links and first-sentence hook');
$ok(social_copy_stats('Preu&#8364; #1')['hashtags'] === 1, 'HTML entity is not a hashtag');

// Blockers
$ok($codes(social_copy_lint('instagram', '   ')) === ['empty'] && social_copy_lint('instagram', '', 'story')['ok'], 'empty blocks except stories');
$long = str_repeat('a', 2201);
$ok(!social_copy_lint('instagram', $long)['ok'] && social_copy_lint('linkedin', $long)['ok'], 'limit per network: 2200 Instagram, 3000 LinkedIn');
$ok(in_array('placeholder', $codes(social_copy_lint('facebook', 'Reserva ara a [ENLLAÇ] o [enlace aquí]')), true), 'placeholder blocks');
$ok(in_array('placeholder', $codes(social_copy_lint('facebook', 'Hola {{nom}}')), true) && social_copy_lint('facebook', 'Oferta [només avui]. Vine!')['ok'], 'real brackets are not placeholders');
$tags31 = 'Nova col·lecció. '.implode(' ', array_map(fn($i) => '#t'.$i, range(1, 31)));
$l = social_copy_lint('instagram', $tags31);
$ok(!$l['ok'] && in_array('hashtags_max', $codes($l), true) && !in_array('hashtags_many', $codes($l), true), 'Instagram >30 hashtags blocks (and only once)');
$ok(social_copy_lint('linkedin', $tags31)['ok'] && in_array('hashtags_many', $codes(social_copy_lint('linkedin', $tags31)), true), 'LinkedIn: many hashtags only warn');
$m21 = 'Gràcies! '.implode(' ', array_map(fn($i) => '@u'.$i, range(1, 21)));
$ok(!social_copy_lint('instagram', $m21)['ok'] && social_copy_lint('facebook', $m21)['ok'], 'Instagram >20 mentions blocks');
$ok(social_copy_blockers('instagram', $tags31) === ['Instagram rechaza más de 30 hashtags; hay 31.'], 'blocker messages');

// Warnings
$ok(in_array('link_not_clickable', $codes(social_copy_lint('instagram', 'Nou menú. https://exemple.cat')), true) && !in_array('link_not_clickable', $codes(social_copy_lint('linkedin', 'Nou menú. https://exemple.cat')), true), 'link warning only where not clickable');
$hook = str_repeat('paraula ', 13).'final.'; // 110 characters
$ok(in_array('hook_beyond_fold', $codes(social_copy_lint('tiktok', $hook)), true) && !in_array('hook_beyond_fold', $codes(social_copy_lint('linkedin', $hook)), true) && !in_array('hook_beyond_fold', $codes(social_copy_lint('facebook', $hook.$hook)), true), 'fold depends on the network');
$ok(social_copy_lint('instagram', "Pa calent cada matí.\nVine al forn del barri. #pa #forn")['issues'] === [], 'good caption has no issues');

// Facts guard
$ok(social_copy_new_facts('Descompte del 20% fins al 15/12', 'Fins al 15/12, un 20% menys!') === [], 'same figures in another order are fine');
$ok(social_copy_new_facts('Descompte del 20%', 'Descompte del 30% i 2x1') === ['30', '2', '1'], 'new figures detected');
$ok(social_copy_new_facts('Preu: 1.200 €', 'Només 1200 €') === [], 'thousands separator normalised');
$ok(social_copy_new_facts('Vine', 'Vine a www.exemple.cat') === ['www.exemple.cat'], 'new link detected');

// Validator of AI output
$src = 'Aquest dissabte fem tast de cafès de Colòmbia a la botiga. Places limitades a 12 persones.';
$good = social_copy_adapt_validate('instagram', 'feed', $src, ['caption' => "Tast de cafès de Colòmbia aquest dissabte!\nNomés 12 places. Reserva amb l'enllaç del perfil. #cafè #specialtycoffee", 'changes' => 'Ganxo curt i crida a l’acció.']);
$ok(str_starts_with($good['caption'], 'Tast') && $good['changes'] !== '', 'valid adaptation accepted');
$rej = function (array $o, string $why) use ($src, $ok) {
    try { social_copy_adapt_validate('instagram', 'feed', $src, $o); $ok(false, $why); } catch (RuntimeException) { $ok(true, $why); }
};
$rej(['caption' => ''], 'empty output rejected');
$rej(['caption' => 'Tast dissabte! 12 places a 15 €.'], 'invented price rejected');
$rej(['caption' => 'Tast dissabte! Reserva a https://exemple.cat'], 'invented link rejected');
$rej(['caption' => 'Tast dissabte! #a #b #c #d #e #f'], 'more hashtags than advised rejected');
$rej(['caption' => str_repeat('Tast de cafè ', 12).'dissabte!'], 'hook beyond the fold rejected');
$rej(['caption' => 'Tast dissabte a [ENLACE]'], 'placeholder rejected');

echo "Social copy rules OK ($n checks)\n";
