<?php
declare(strict_types=1);
// SIMULATED OpenAI-compatible endpoint for end-to-end tests of the internal flow
// (UI → orchestrator → Intelligence/Cost Engine → HTTP transport). It does NOT
// certify any real AI provider. Router for `php -S`.
$req = json_decode((string)file_get_contents('php://input'), true) ?: [];
$system = (string)($req['messages'][0]['content'] ?? '');
$user = json_decode((string)($req['messages'][1]['content'] ?? '{}'), true) ?: [];
$rev = isset($user['revision_request']) ? ' (revisado: '.$user['revision_request'].')' : '';
$out = match (true) {
    str_contains($system, 'objectives, audience, pillars') => ['objectives' => ['Captar reservas'], 'audience' => 'Familias', 'pillars' => ['Producto'], 'calendar' => [['title' => 'Reel 1', 'type' => 'reel', 'date' => '2030-01-10', 'platforms' => ['instagram'], 'caption' => 'Hola']]],
    str_contains($system, 'hook, scenes') => ['hook' => 'Gancho', 'cta' => 'Reserva', 'scenes' => [['duration_seconds' => 4, 'narration' => 'Bon dia', 'visual' => 'Fachada', 'shot' => 'general', 'on_screen_text' => 'Hola', 'transition' => 'corte']]],
    (str_contains($system, 'caption, headline') || str_contains($system, '"caption":"post text"')) => ['caption' => 'Texto de prueba'.$rev, 'headline' => 'Titular', 'cta' => 'Reserva', 'hashtags' => ['#prueba']],
    (str_contains($system, 'palette, typography') || str_contains($system, '"palette":["#hex"]')) => ['palette' => ['#ffffff', '#c9a227'], 'typography' => ['heading' => 'Serif', 'body' => 'Sans'], 'composition' => 'Centrada', 'scenes' => []],
    default => null,
};
header('Content-Type: application/json');
if ($out === null) { http_response_code(400); echo '{"error":"unknown stage"}'; return; }
// Native Ollama chat (/api/chat) or OpenAI-compatible shape, depending on the route called.
if (str_starts_with((string)($_SERVER['REQUEST_URI'] ?? ''), '/api/chat')) {
    if (($req['stream'] ?? true) !== false || ($req['format'] ?? '') !== 'json' || !array_key_exists('think', $req)) { http_response_code(400); echo '{"error":"native contract"}'; return; }
    echo json_encode(['model' => $req['model'] ?? '', 'message' => ['role' => 'assistant', 'content' => json_encode($out, JSON_UNESCAPED_UNICODE)], 'done' => true, 'prompt_eval_count' => 10, 'eval_count' => 10], JSON_UNESCAPED_UNICODE);
    return;
}
echo json_encode(['choices' => [['message' => ['content' => json_encode($out, JSON_UNESCAPED_UNICODE)]]], 'usage' => ['prompt_tokens' => 10, 'completion_tokens' => 10]], JSON_UNESCAPED_UNICODE);
