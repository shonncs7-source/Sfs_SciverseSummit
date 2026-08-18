<?php
/**
 * Live chamber snapshot (fast poll).
 * SSE long-streams are disabled — PHP built-in server is single-threaded and
 * long-lived connections freeze the whole conference kit.
 *
 * GET ?committee_id=&after=
 */
require_once __DIR__ . '/../config.php';
$user = require_login();
if (session_status() === PHP_SESSION_ACTIVE) session_write_close();

$cid = (int)($_GET['committee_id'] ?? 0);
$after = (int)($_GET['after'] ?? 0);

if (!$cid) {
    if (is_delegate($user) && $user['committee_id']) $cid = (int)$user['committee_id'];
}
if (!$cid) json_out(['ok' => false, 'error' => 'committee_id required'], 400);

$committee = get_committee($cid);
if (!$committee) json_out(['ok' => false, 'error' => 'Committee not found'], 404);

if (is_delegate($user) && (int)$user['committee_id'] !== $cid) {
    json_out(['ok' => false, 'error' => 'Not your committee'], 403);
}
if (is_chair($user) && !is_admin($user)) {
    $mine = array_map(fn($c) => (int)$c['id'], my_committees($user));
    if (!in_array($cid, $mine, true) && (int)($committee['chair_id'] ?? 0) !== (int)$user['id']) {
        if (!in_array($cid, $mine, true)) json_out(['ok' => false, 'error' => 'Not your committee'], 403);
    }
}

function live_snapshot(array $user, int $cid): array {
    $session = get_committee_session($cid);
    $phase = $session['phase'] ?? $session['mode'] ?? 'gsl';
    $timerKey = in_array($session['mode'] ?? '', ['mod', 'unmod'], true) ? 'caucus' : 'gsl';

    $gslRows = db()->prepare("SELECT id, delegate_id, speaker_name, country, position, status FROM gsl_entries WHERE committee_id=? ORDER BY position LIMIT 40");
    $gslRows->execute([$cid]);
    $gsl = $gslRows->fetchAll();
    $spk = null;
    $queue = [];
    foreach ($gsl as $g) {
        if ($g['status'] === 'speaking') $spk = $g;
        if ($g['status'] !== 'done') $queue[] = $g;
    }

    $pending = active_placards($cid);
    $vote = active_vote_for($cid);

    // Single query for open motions (no N+1)
    $st = db()->prepare("SELECT m.id, m.motion_type, m.title, m.status, m.seconds_needed,
        (SELECT COUNT(*) FROM motion_seconds s WHERE s.motion_id = m.id) AS seconds_count
        FROM motions m
        WHERE m.committee_id=? AND m.status IN ('proposed','seconding','open')
        ORDER BY m.id DESC LIMIT 6");
    $st->execute([$cid]);
    $motions = $st->fetchAll();

    $payload = [
        'ok' => true,
        'committee_id' => $cid,
        'phase' => $phase,
        'phase_label' => PROCEDURE_PHASES[$phase] ?? $phase,
        'session' => [
            'mode' => $session['mode'] ?? 'gsl',
            'phase' => $phase,
            'label' => $session['label'] ?? '',
            'status' => $session['status'] ?? 'idle',
            'speaker_seconds' => (int)($session['speaker_seconds'] ?? 90),
        ],
        'timer' => timer_state($cid, $timerKey),
        'timer_key' => $timerKey,
        'speaking' => $spk,
        'gsl_queue' => array_map(static fn($g) => [
            'id' => (int)$g['id'],
            'delegate_id' => $g['delegate_id'] !== null ? (int)$g['delegate_id'] : null,
            'speaker_name' => $g['speaker_name'],
            'country' => $g['country'],
            'position' => (int)$g['position'],
            'status' => $g['status'],
        ], $queue),
        'gsl_all' => array_map(static fn($g) => [
            'id' => (int)$g['id'],
            'delegate_id' => $g['delegate_id'] !== null ? (int)$g['delegate_id'] : null,
            'speaker_name' => $g['speaker_name'],
            'country' => $g['country'],
            'position' => (int)$g['position'],
            'status' => $g['status'],
        ], $gsl),
        'placard_count' => count($pending),
        'placard_queue' => array_map(static fn($p) => [
            'id' => (int)$p['id'],
            'full_name' => $p['full_name'],
            'country' => $p['country'],
            'title' => $p['title'],
            'placard_type' => $p['placard_type'],
            'raised_at' => $p['raised_at'],
        ], $pending),
        'motions' => $motions,
        'notif_count' => unread_count((int)$user['id']),
        'server_time' => now(),
    ];

    if ($vote) {
        $payload['active_vote'] = [
            'res' => (int)$vote['id'],
            'title' => $vote['title'],
            'vote_mode' => $vote['vote_mode'] ?? 'electronic',
            'counts' => resolution_counts((int)$vote['id']),
        ];
    }

    if (is_delegate($user)) {
        $st = db()->prepare("SELECT id, status, title, handled_at FROM placards WHERE delegate_id=? ORDER BY raised_at DESC LIMIT 1");
        $st->execute([$user['id']]);
        $mine = $st->fetch() ?: null;
        $payload['my_placard'] = $mine;
        $payload['placard_pending'] = ($mine && $mine['status'] === 'pending') ? 1 : 0;
        $payload['floor_flash'] = ($mine && $mine['status'] === 'recognized' && $mine['handled_at'] && (time() - strtotime($mine['handled_at'])) < 45);
    }

    // Structural hash (ignore ticking timer remaining) so clients can skip DOM work
    $payload['rev'] = md5(json_encode([
        $phase,
        $spk['id'] ?? null,
        array_column($gsl, 'status'),
        array_column($gsl, 'id'),
        array_column($pending, 'id'),
        $vote['id'] ?? null,
        $payload['active_vote']['counts'] ?? null,
        $payload['notif_count'],
        $payload['timer']['running'] ?? 0,
        $payload['timer']['duration'] ?? 0,
        $payload['timer']['label'] ?? '',
    ]));

    return $payload;
}

// Ignore stream=1 — long SSE blocks php -S for the whole conference
$snap = live_snapshot($user, $cid);
$snap['events'] = latest_chamber_events($cid, $after, 20);
json_out($snap);
