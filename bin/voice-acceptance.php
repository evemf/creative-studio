<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit(1);
require __DIR__.'/../src/core.php';
require_once __DIR__.'/../src/VoiceAcceptance.php';
voice_acceptance_tick(db(),studio_config());
