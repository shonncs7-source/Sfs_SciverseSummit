<?php
require_once __DIR__ . '/../config.php';
$user = require_login();
if (session_status() === PHP_SESSION_ACTIVE) session_write_close();

$payload = ['ok' => true, 'notif_count' => unread_count($user['id'])];

if (is_delegate($user)) {
    $cid = (int)$user['committee_id'];
    $payload['delegate'] = true;

    if ($cid) {
        $sess = get_committee_session($cid);
        $timerKey = in_array($sess['mode'] ?? '', ['mod', 'unmod'], true) ? 'caucus' : 'gsl';
        $payload['session'] = $sess;
        $payload['timer'] = timer_state($cid, $timerKey);
        $payload['timer_key'] = $timerKey;
        $st = db()->prepare("SELECT status FROM placards WHERE delegate_id=? ORDER BY raised_at DESC LIMIT 1");
        $st->execute([$user['id']]);
        $payload['placard_status'] = $st->fetchColumn() ?: 'none';
        $st = db()->prepare("SELECT COUNT(*) c FROM placards WHERE delegate_id=? AND status='pending'");
        $st->execute([$user['id']]);
        $payload['placard_pending'] = (int)$st->fetch()['c'];

        $st = db()->prepare("SELECT id, placard_type, title, message, status, raised_at, handled_at FROM placards WHERE delegate_id=? ORDER BY raised_at DESC LIMIT 8");
        $st->execute([$user['id']]);
        $payload['placard_history'] = $st->fetchAll() ?: [];

        $vote = active_vote_for($cid);
        if ($vote) {
            $payload['active_vote'] = [
                'res' => (int)$vote['id'],
                'title' => $vote['title'],
                'vote_mode' => $vote['vote_mode'] ?? 'electronic',
                'counts' => resolution_counts((int)$vote['id']),
            ];
        }

        $st = db()->prepare("SELECT speaker_name, country, status FROM gsl_entries WHERE committee_id=? AND status='speaking' LIMIT 1");
        $st->execute([$cid]);
        $payload['speaking'] = $st->fetch() ?: null;
    }
} else {
    $payload['chair'] = true;
    $cid = (int)($_GET['committee_id'] ?? 0);
    if ($cid) {
        $sess = get_committee_session($cid);
        $timerKey = $_GET['key'] ?? (in_array($sess['mode'] ?? '', ['mod', 'unmod'], true) ? 'caucus' : 'gsl');
        $payload['session'] = $sess;
        $payload['placard_count'] = (int)db()->query("SELECT COUNT(*) c FROM placards WHERE committee_id=$cid AND status='pending'")->fetch()['c'];
        $payload['timer'] = timer_state($cid, $timerKey);
        $payload['timer_key'] = $timerKey;
        $st = db()->prepare("SELECT p.id, p.delegate_id, p.placard_type, p.title, p.message, p.raised_at, u.full_name, u.country FROM placards p JOIN users u ON u.id=p.delegate_id WHERE p.committee_id=? AND p.status='pending' ORDER BY p.raised_at ASC");
        $st->execute([$cid]);
        $payload['placard_queue'] = $st->fetchAll() ?: [];
        $vote = active_vote_for($cid);
        if ($vote) {
            $payload['active_vote'] = [
                'res' => (int)$vote['id'],
                'title' => $vote['title'],
                'vote_mode' => $vote['vote_mode'] ?? 'electronic',
                'counts' => resolution_counts((int)$vote['id']),
            ];
        }
        $st = db()->prepare("SELECT speaker_name, country, status FROM gsl_entries WHERE committee_id=? AND status='speaking' LIMIT 1");
        $st->execute([$cid]);
        $payload['speaking'] = $st->fetch() ?: null;
        $payload['amend_count'] = (int)db()->query("SELECT COUNT(*) c FROM amendments WHERE committee_id=$cid AND status='proposed'")->fetch()['c'];
    }
}

if (!empty($_GET['res'])) {
    $rid = (int)$_GET['res'];
    $res = db()->prepare('SELECT * FROM resolutions WHERE id=?'); $res->execute([$rid]);
    if ($res->fetch()) $payload['res_counts'] = resolution_counts($rid);
}

json_out($payload);
