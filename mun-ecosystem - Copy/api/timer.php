<?php
require_once __DIR__ . '/../config.php';
$user = require_login();

$cid = (int)($_REQUEST['committee_id'] ?? 0);
$key = $_REQUEST['key'] ?? 'gsl';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    if (!is_chair($user)) json_out(['ok' => false, 'error' => 'Chair access only'], 403);
    $action = $_POST['action'] ?? '';
    $committee = get_committee($cid);
    if (!$committee) json_out(['ok' => false, 'error' => 'Committee not found'], 404);

    $st = db()->prepare('SELECT * FROM timers WHERE committee_id=? AND timer_key=?');
    $st->execute([$cid, $key]);
    $t = $st->fetch();
    if (!$t) {
        db()->prepare('INSERT INTO timers (committee_id, timer_key, label, duration, running, started_at, updated_at) VALUES (?,?,?,0,0,NULL,?)')
            ->execute([$cid, $key, 'Timer', now()]);
        $t = ['duration' => 0, 'running' => 0, 'started_at' => null];
    }

    if ($action === 'start') {
        $t['running'] = 1;
        $t['started_at'] = now();
        if ((int)$t['duration'] <= 0) $t['duration'] = 90;
    } elseif ($action === 'pause') {
        $remaining = max(0, (int)$t['duration'] - (strtotime(now()) - strtotime($t['started_at'] ?: now())));
        $t['duration'] = $remaining;
        $t['running'] = 0;
        $t['started_at'] = null;
    } elseif ($action === 'reset') {
        $t['duration'] = 0;
        $t['running'] = 0;
        $t['started_at'] = null;
    } elseif ($action === 'add') {
        $add = max(1, (int)($_POST['seconds'] ?? 30));
        if ($t['running'] && $t['started_at']) {
            $t['duration'] = max(0, (int)$t['duration'] - (strtotime(now()) - strtotime($t['started_at'])));
            $t['started_at'] = now();
        }
        $t['duration'] += $add;
    } elseif ($action === 'set') {
        $t['duration'] = max(0, (int)($_POST['duration'] ?? 90));
        $t['started_at'] = null;
        $t['running'] = 0;
    } else {
        json_out(['ok' => false, 'error' => 'Unknown action'], 400);
    }

    db()->prepare('UPDATE timers SET duration=?, running=?, started_at=?, updated_at=? WHERE committee_id=? AND timer_key=?')
        ->execute([(int)$t['duration'], (int)$t['running'], $t['started_at'], now(), $cid, $key]);
    json_out(['ok' => true]);
}

$committee = get_committee($cid);
if ($committee && is_chair($user)) {
    $mine = my_committees($user);
    $allowed = is_admin($user) ? true : in_array($cid, array_map(fn($c) => (int)$c['id'], $mine), true);
    if (!$allowed) json_out(['ok' => false, 'error' => 'Not your committee'], 403);
}

json_out(timer_state($cid, $key));
