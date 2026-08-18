<?php
require_once __DIR__ . '/../config.php';
$user = require_login();

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    require_csrf();
}

header('Content-Type: application/json; charset=utf-8');

if (!ai_available()) {
    json_out(['ok' => false, 'error' => 'AI assistant is not configured. Set SCIMUN_AI_KEY in your environment or config.'], 503);
}

$action = $_POST['action'] ?? $_GET['action'] ?? '';
$message = trim($_POST['message'] ?? '');

if ($message === '') json_out(['ok' => false, 'error' => 'Please enter a message.'], 400);

$role = $user['role'];
$committee = is_delegate($user) ? get_committee($user['committee_id']) : null;
$country = $user['country'] ?? '';

$systemBase = "You are SciMUN AI, the world's first AI-powered Model United Nations assistant embedded directly inside a live MUN conference platform. You help delegates, chairs, and admins with MUN procedures, diplomacy, and conference strategy.

Rules:
- Be concise (2-4 short paragraphs max unless asked for detail).
- Use professional diplomatic language.
- Reference MUN parliamentary procedure (Robert's Rules) when relevant.
- If a delegate asks about their country's position, provide a realistic stance based on real-world geopolitics.
- Never fabricate facts. Say 'I recommend researching this further' when uncertain.
- Format with bullet points or numbered lists when appropriate.";

$contextParts = [];
if ($committee) {
    $contextParts[] = "Committee: {$committee['name']} ({$committee['type']})";
    $contextParts[] = "Agenda: " . ($committee['agenda'] ?? 'Not specified');
}
if ($role === 'delegate' && $country) {
    $contextParts[] = "Delegate represents: $country";
}

if ($action === 'review_resolution') {
    $title = trim($_POST['title'] ?? '');
    $preamble = trim($_POST['preamble'] ?? '');
    $clauses = $_POST['clauses'] ?? [];
    $clauses = array_values(array_filter(array_map('trim', $clauses)));
    $clausesText = implode("\n", array_map(fn($i, $c) => chr(65 + $i) . ". " . $c, array_keys($clauses), $clauses));

    $systemPrompt = $systemBase . "\n\nYou are reviewing a draft MUN resolution. Evaluate it for:
1. MUN formatting compliance (proper preamble topics, operative clause verbs)
2. Actionability and realism of proposals
3. Diplomatic tone and language
4. Overall quality score (1-10)
5. Specific improvements with examples

Be specific and constructive. Show the delegate exactly what to fix.";

    $contextParts[] = "RESOLUTION TO REVIEW:\nTitle: $title\nPreamble: $preamble\nOperative Clauses:\n$clausesText";

    $messages = [['role' => 'user', 'content' => "Please review this draft resolution and provide detailed feedback with a quality score.\n\n" . implode("\n", $contextParts)]];
    $result = ai_chat($messages, $systemPrompt);
    json_out(['ok' => true, 'response' => $result ?? 'AI service temporarily unavailable. Please try again.']);

} elseif ($action === 'speech_prep') {
    $type = trim($_POST['speech_type'] ?? 'opening');
    $topic = trim($_POST['topic'] ?? '');

    $speechTypes = [
        'opening' => 'opening statement',
        'closing' => 'closing statement',
        'motion' => 'motion speech (e.g., motion to open/close debate, motion for moderated/unmoderated caucus)',
        'pois' => 'Point of Information (POI) responses',
        'reply' => 'right of reply',
    ];
    $typeLabel = $speechTypes[$type] ?? $speechTypes['opening'];

    $systemPrompt = $systemBase . "\n\nYou are helping a delegate prepare a $typeLabel. The speech should be 1-2 minutes when read aloud (about 150-200 words).";

    $prompt = "Write a $typeLabel" . ($topic ? " about: $topic" : "") . ".\n" . implode("\n", $contextParts);
    $messages = [['role' => 'user', 'content' => $prompt]];
    $result = ai_chat($messages, $systemPrompt, 0.8, 800);
    json_out(['ok' => true, 'response' => $result ?? 'AI service temporarily unavailable. Please try again.']);

} elseif ($action === 'country_position') {
    $targetCountry = trim($_POST['target_country'] ?? $country);
    $topic = trim($_POST['topic'] ?? '');

    $systemPrompt = $systemBase . "\n\nProvide a realistic country position briefing for a MUN delegate. Include:
1. Official government stance
2. Key arguments to make
3. Relevant treaties/agreements the country has signed
4. Potential allies and opponents
5. Draft resolution suggestions";

    $prompt = "Give me a position briefing for " . ($targetCountry ?: 'my country') . ($topic ? " on the topic: $topic" : "") . ".\n" . implode("\n", $contextParts);
    $messages = [['role' => 'user', 'content' => $prompt]];
    $result = ai_chat($messages, $systemPrompt, 0.6, 1200);
    json_out(['ok' => true, 'response' => $result ?? 'AI service temporarily unavailable. Please try again.']);

} elseif ($action === 'strategy') {
    $question = trim($_POST['question'] ?? '');

    $systemPrompt = $systemBase . "\n\nProvide strategic MUN advice. Consider parliamentary procedure, diplomatic tactics, coalition building, and effective negotiation strategies.";

    $prompt = $question;
    if ($contextParts) $prompt .= "\n\nContext: " . implode("\n", $contextParts);
    $messages = [['role' => 'user', 'content' => $prompt]];
    $result = ai_chat($messages, $systemPrompt);
    json_out(['ok' => true, 'response' => $result ?? 'AI service temporarily unavailable. Please try again.']);

} else {
    $systemPrompt = $systemBase;
    $prompt = $message;
    if ($contextParts) $prompt .= "\n\nContext: " . implode("\n", $contextParts);
    $messages = [['role' => 'user', 'content' => $prompt]];
    $result = ai_chat($messages, $systemPrompt);
    json_out(['ok' => true, 'response' => $result ?? 'AI service temporarily unavailable. Please try again.']);
}
