<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    exit(1);
}

// Never allow integration tests to inherit the live application config.
putenv("STUDIO_CONFIG");
$root = dirname(__DIR__);
$fail = 0;
$pass = 0;
$blocked = 0;

$extensions = [
    'mbstring',
    'pdo_mysql',
    'curl',
    'sodium',
    'fileinfo',
    'gd'
];

foreach ($extensions as $ext) {
    if (!extension_loaded($ext)) {
        echo "BLOCKED extension $ext\n";
        $blocked++;
    }
}

function run_test(string $test): ?bool
{
    $command = escapeshellarg(PHP_BINARY)
        .' -d display_errors=stderr'
        .' -d error_reporting=-1 '
        .escapeshellarg($test)
        .' 2>&1';

    $output = [];
    $code = 0;

    exec($command, $output, $code);

    $text = implode(PHP_EOL, $output);

    if ($text !== '') {
        echo $text.PHP_EOL;
    }

    $hasErrors = preg_match(
        '/^(?:PHP\s+)?(?:Fatal error|Warning|Parse error|Notice|Deprecated|ERR\b)/mi',
        $text
    ) === 1;

    if ($code === 77 && !$hasErrors && preg_match('/^BLOCKED:/m', $text)) {
        echo 'BLOCKED '.basename($test).PHP_EOL;
        return null;
    }
    $ok = $code === 0 && !$hasErrors && !preg_match('/^(?:SKIP|BLOCKED)\b/mi', $text);

    echo ($ok ? 'PASS ' : 'FAIL ')
        .basename($test).PHP_EOL;

    return $ok;
}

foreach (glob($root.'/tests/*.php') as $test) {
    $result=run_test($test); if ($result===null) $blocked++; elseif ($result) $pass++; else $fail++;
}

if (!getenv('STUDIO_TEST_DSN')) {
    echo "BLOCKED integration: configure isolated STUDIO_TEST_DSN\n";
    $blocked++;
} else {
    $helpers = [
        'bootstrap.php',
        'reserve_worker.php', 'fake_llm.php', 'lib.php'
    ];

    foreach (array_merge(glob($root.'/tests/integration/*.php'),glob($root.'/tests/http/*.php')) as $test) {
        if (in_array(basename($test), $helpers, true)) {
            continue;
        }

        $result=run_test($test); if ($result===null) $blocked++; elseif ($result) $pass++; else $fail++;
    }
}

echo "PASS=$pass FAIL=$fail BLOCKED=$blocked\n";

exit($fail || $blocked ? 1 : 0);
