<?php
// Billable submissions never leave without a live SpendGuard ticket (no database needed).
require_once __DIR__.'/../src/Gpu.php';
require_once __DIR__.'/../src/Runway.php';
require_once __DIR__.'/../src/ElevenLabs.php';
$called = false;
$transport = function () use (&$called) { $called = true; return ['status' => 200, 'body' => '{}']; };
foreach ([
    fn() => runway_request('test', 'text_to_video', [], null, null, $transport),
    fn() => compute_require_external_authorization('ElevenLabs'),
    fn() => compute_require_external_authorization('RunPod'),
] as $f) {
    try { $f(); throw new LogicException('Not blocked'); }
    catch (RuntimeException $e) { if (!str_contains($e->getMessage(), 'bloqueado')) throw $e; }
}
if ($called) throw new LogicException('Transport called');
// RunPod::submit cannot be called without a ticket: the parameters are mandatory and typed.
$p = (new ReflectionMethod(RunPod::class, 'submit'))->getParameters();
if ($p[2]->getType()?->getName() !== 'PDO' || $p[3]->getType()?->getName() !== 'SpendTicket' || $p[3]->allowsNull() || $p[3]->isOptional()) throw new LogicException('RunPod submit must require a SpendTicket');
$e = (new ReflectionFunction('eleven_generate'))->getParameters();
if ($e[8]->getName() !== 'requestKey' || $e[8]->isOptional()) throw new LogicException('ElevenLabs must require an idempotency key');
echo "External submissions blocked\n";
