<?php
require_once __DIR__ . '/../includes/chair_comm.php';
$user = require_login();
if (!is_chair($user)) redirect('../dashboard.php');
$sub = '../';
[$committee, $cid, $chairComms] = resolve_chair_committee($user);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $act = $_POST['act'] ?? '';

    if ($act === 'populate' && $cid) {
        $st = db()->prepare('SELECT * FROM gsl_entries WHERE committee_id=?');
        $st->execute([$cid]);
        $existing = array_column($st->fetchAll(), 'delegate_id');
        $delegates = delegates_in_committee($cid);
        $pos = (int)db()->query("SELECT COALESCE(MAX(position),0) m FROM gsl_entries WHERE committee_id=$cid")->fetch()['m'];
        shuffle($delegates);
        $ins = db()->prepare('INSERT INTO gsl_entries (committee_id, delegate_id, speaker_name, country, position, status, added_at) VALUES (?,?,?,?,?,?,?)');
        foreach ($delegates as $d) {
            if (in_array((int)$d['id'], $existing, true)) continue;
            $pos++;
            $ins->execute([$cid, $d['id'], $d['full_name'], $d['country'], $pos, 'waiting', now()]);
        }
        set_flash('success', 'Speakers list populated. Rearrange and start when ready.');
    } elseif ($act === 'add_speaker' && $cid) {
        $name = trim($_POST['speaker_name'] ?? '');
        $country = trim($_POST['speaker_country'] ?? '');
        if ($name !== '') {
            $pos = (int)db()->query("SELECT COALESCE(MAX(position),0)+1 m FROM gsl_entries WHERE committee_id=$cid")->fetch()['m'];
            db()->prepare('INSERT INTO gsl_entries (committee_id, delegate_id, speaker_name, country, position, status, added_at) VALUES (?,NULL,?,?,?,?,?)')
                ->execute([$cid, $name, $country, $pos, 'waiting', now()]);
            set_flash('success', 'Speaker added.');
        }
    } elseif ($act === 'remove_entry' && $cid) {
        $eid = (int)$_POST['entry_id'];
        db()->prepare('DELETE FROM gsl_entries WHERE id=? AND committee_id=?')->execute([$eid, $cid]);
        _renumber($cid);
        set_flash('info', 'Speaker removed.');
    } elseif ($act === 'move' && $cid) {
        $eid = (int)$_POST['entry_id']; $dir = $_POST['dir'] === 'up' ? 'up' : 'down';
        $cur = db()->prepare('SELECT * FROM gsl_entries WHERE id=? AND committee_id=?'); $cur->execute([$eid, $cid]); $row = $cur->fetch();
        if ($row && $row['status'] !== 'speaking') {
            $p = (int)$row['position'];
            $swapP = $dir === 'up' ? $p - 1 : $p + 1;
            $sw = db()->prepare('SELECT * FROM gsl_entries WHERE committee_id=? AND position=?'); $sw->execute([$cid, $swapP]); $other = $sw->fetch();
            if ($other) {
                db()->prepare('UPDATE gsl_entries SET position=? WHERE id=?')->execute([$p, $other['id']]);
                db()->prepare('UPDATE gsl_entries SET position=? WHERE id=?')->execute([$swapP, $row['id']]);
            }
        }
    } elseif ($act === 'start_speaker' && $cid) {
        $eid = (int)$_POST['entry_id'];
        db()->prepare('UPDATE gsl_entries SET status=? WHERE committee_id=? AND status=?')->execute(['waiting', $cid, 'speaking']);
        db()->prepare('UPDATE gsl_entries SET status=? WHERE id=? AND committee_id=?')->execute(['speaking', $eid, $cid]);
        $dur = (int)($_POST['duration'] ?? 90);
        ensure_timer($cid, 'gsl', 'GSL Speaking', $dur);
        db()->prepare('UPDATE timers SET duration=?, running=1, started_at=?, updated_at=? WHERE committee_id=? AND timer_key=?')
            ->execute([$dur, now(), now(), $cid, 'gsl']);
        $row = db()->prepare('SELECT speaker_name, country, delegate_id FROM gsl_entries WHERE id=?');
        $row->execute([$eid]);
        $sp = $row->fetch() ?: [];
        chamber_event($cid, 'speaker', [
            'entry_id' => $eid,
            'status' => 'speaking',
            'speaker_name' => $sp['speaker_name'] ?? '',
            'country' => $sp['country'] ?? '',
            'delegate_id' => (int)($sp['delegate_id'] ?? 0),
        ]);
        set_flash('success', 'Speaker is on the floor — timer started.');
    } elseif ($act === 'finish_speaker' && $cid) {
        $eid = (int)$_POST['entry_id'];
        db()->prepare('UPDATE gsl_entries SET status=? WHERE id=? AND committee_id=?')->execute(['done', $eid, $cid]);
        db()->prepare('UPDATE timers SET running=0, updated_at=? WHERE committee_id=? AND timer_key=?')->execute([now(), $cid, 'gsl']);
        chamber_event($cid, 'speaker', ['entry_id' => $eid, 'status' => 'done']);
        set_flash('info', 'Speaker finished.');
    } elseif ($act === 'clear_gsl' && $cid) {
        db()->prepare('DELETE FROM gsl_entries WHERE committee_id=?')->execute([$cid]);
        set_flash('info', 'Speakers list cleared.');
    } elseif ($act === 'attendance' && $cid) {
        $did = (int)$_POST['delegate_id'];
        $present = (int)($_POST['present'] ?? 0);
        $session = trim($_POST['session_label'] ?? today());
        if ($session === '') $session = today();
        $st = db()->prepare('SELECT id FROM attendance WHERE committee_id=? AND delegate_id=? AND session_label=?');
        $st->execute([$cid, $did, $session]);
        $row = $st->fetch();
        if ($row) db()->prepare('UPDATE attendance SET present=?, marked_by=?, created_at=? WHERE id=?')->execute([$present, $user['id'], now(), $row['id']]);
        else db()->prepare('INSERT INTO attendance (committee_id, delegate_id, session_label, present, marked_by, created_at) VALUES (?,?,?,?,?,?)')->execute([$cid, $did, $session, $present, $user['id'], now()]);
        set_flash('success', 'Attendance updated for ' . e($session) . '.');
    }
    redirect('gsl.php?committee_id=' . $cid);
}

function _renumber(int $cid): void {
    $rows = db()->prepare('SELECT id FROM gsl_entries WHERE committee_id=? ORDER BY position'); $rows->execute([$cid]);
    $i = 0;
    $up = db()->prepare('UPDATE gsl_entries SET position=? WHERE id=?');
    foreach ($rows->fetchAll() as $r) { $i++; $up->execute([$i, $r['id']]); }
}

$pageTitle = 'General Speakers List';
$active = 'gsl';
include __DIR__ . '/../includes/head.php';
render_comm_switcher($cid, $chairComms);
?>
<?php if (!$committee): ?>
    <div class="card"><p class="muted">No committee selected.</p></div>
<?php else: ?>
<?php
$st = db()->prepare('SELECT * FROM gsl_entries WHERE committee_id=? ORDER BY position'); $st->execute([$cid]);
$gsl = $st->fetchAll();
$delegates = delegates_in_committee($cid);
$session = $_GET['session'] ?? today();
$attRows = db()->prepare('SELECT delegate_id, present FROM attendance WHERE committee_id=? AND session_label=?'); $attRows->execute([$cid, $session]);
$attMap = []; foreach ($attRows->fetchAll() as $a) $attMap[$a['delegate_id']] = $a['present'];
$speaking = null; foreach ($gsl as $g) if ($g['status'] === 'speaking') $speaking = $g;
?>

<div class="gsl-layout">
    <section class="card" data-timer-zone data-committee="<?= $cid ?>" data-timer-key="gsl">
        <h3 class="card-title"><?= icon('clock') ?> Speaking timer</h3>
        <div class="big-timer <?= $speaking ? 'live' : '' ?>"><span data-timer-display>00:00</span></div>
        <p class="muted center" data-timer-label>
            <?= $speaking ? e($speaking['speaker_name']) . ' has the floor' : 'No active speaker' ?>
        </p>
        <div class="timer-controls">
            <button class="btn btn-primary" data-timer-action="start"><?= icon('play', 14) ?> Start</button>
            <button class="btn btn-ghost" data-timer-action="pause"><?= icon('pause', 14) ?> Pause</button>
            <button class="btn btn-ghost" data-timer-action="add" data-add="30">+30s</button>
            <button class="btn btn-ghost" data-timer-action="reset"><?= icon('refresh', 14) ?> Reset</button>
            <select class="sel" data-timer-set-duration data-committee="<?= $cid ?>">
                <option value="60">60s</option><option value="90" selected>90s</option>
                <option value="120">2m</option><option value="180">3m</option>
            </select>
        </div>
    </section>

    <section class="card" style="grid-column: span 2">
        <div class="card-row">
            <h3 class="card-title"><?= icon('megaphone') ?> General Speakers List</h3>
            <div class="row-gap">
                <button class="btn btn-ghost btn-sm" data-confirm-form="clear-gsl-form"><?= icon('x', 13) ?> Clear list</button>
                <button class="btn btn-primary btn-sm" data-confirm-form="populate-form"><?= icon('plus', 13) ?> Populate from delegates</button>
            </div>
        </div>
        <form id="populate-form" method="post" class="hidden"><input type="hidden" name="act" value="populate"></form>
        <form id="clear-gsl-form" method="post" class="hidden" data-confirm-msg="Clear the entire speakers list?"><input type="hidden" name="act" value="clear_gsl"></form>

        <details class="add-details">
            <summary><?= icon('plus', 14) ?> Add speaker manually</summary>
            <form method="post" class="inline-form row-gap">
                <input type="hidden" name="act" value="add_speaker">
                <input type="text" name="speaker_name" placeholder="Delegate name" required>
                <input type="text" name="speaker_country" placeholder="Country (optional)">
                <button class="btn btn-ghost btn-sm" type="submit">Add</button>
            </form>
        </details>

        <?php if (!$gsl): ?>
            <p class="muted">The list is empty. Populate it from your delegates or add speakers manually.</p>
        <?php else: ?>
            <div class="table-wrap"><table class="table">
                <thead><tr><th>#</th><th>Delegate</th><th>Country</th><th>Status</th><th class="right">Actions</th></tr></thead>
                <tbody>
                <?php foreach ($gsl as $g): ?>
                    <tr class="<?= $g['status'] === 'speaking' ? 'row-live' : '' ?>" data-gsl-row="<?= (int)$g['id'] ?>">
                        <td><strong>#<?= $g['position'] ?></strong></td>
                        <td><strong><?= e($g['speaker_name']) ?></strong></td>
                        <td><?= e($g['country'] ?: '—') ?></td>
                        <td data-gsl-status data-status="<?= e($g['status']) ?>">
                            <?php if ($g['status'] === 'speaking'): ?>
                                <span class="status-pill tone-green live-dot">Speaking now</span>
                            <?php elseif ($g['status'] === 'done'): ?>
                                <span class="status-pill tone-muted">Spoke</span>
                            <?php else: ?>
                                <span class="status-pill tone-cyan">In queue</span>
                            <?php endif; ?>
                        </td>
                        <td>
                            <div class="row-gap right">
                                <form method="post" class="inline-form"><input type="hidden" name="act" value="move"><input type="hidden" name="entry_id" value="<?= $g['id'] ?>"><input type="hidden" name="dir" value="up"><button class="icon-btn" title="Move up"><?= icon('chevron') ?></button></form>
                                <form method="post" class="inline-form"><input type="hidden" name="act" value="move"><input type="hidden" name="entry_id" value="<?= $g['id'] ?>"><input type="hidden" name="dir" value="down"><button class="icon-btn rot180" title="Move down"><?= icon('chevron') ?></button></form>
                                <?php if ($g['status'] === 'waiting'): ?>
                                    <form method="post" class="inline-form"><input type="hidden" name="act" value="start_speaker"><input type="hidden" name="entry_id" value="<?= $g['id'] ?>"><button class="btn btn-primary btn-sm"><?= icon('play', 12) ?> Start</button></form>
                                <?php elseif ($g['status'] === 'speaking'): ?>
                                    <form method="post" class="inline-form"><input type="hidden" name="act" value="finish_speaker"><input type="hidden" name="entry_id" value="<?= $g['id'] ?>"><button class="btn btn-green btn-sm"><?= icon('check', 12) ?> Finish</button></form>
                                <?php endif; ?>
                                <form method="post" class="inline-form"><input type="hidden" name="act" value="remove_entry"><input type="hidden" name="entry_id" value="<?= $g['id'] ?>"><button class="icon-btn danger" title="Remove"><?= icon('x') ?></button></form>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table></div>
        <?php endif; ?>
    </section>
</div>

<section class="card">
    <div class="card-row">
        <h3 class="card-title"><?= icon('check') ?> Attendance — session <code><?= e($session) ?></code></h3>
        <form method="get" class="inline-form row-gap">
            <input type="hidden" name="committee_id" value="<?= $cid ?>">
            <input type="date" name="session" value="<?= e($session) ?>">
            <button class="btn btn-ghost btn-sm" type="submit">Go</button>
        </form>
    </div>
    <?php if (!$delegates): ?>
        <p class="muted">No delegates in this committee yet.</p>
    <?php else: ?>
        <div class="attendance-grid">
            <?php foreach ($delegates as $d): ?>
                <?php $present = $attMap[$d['id']] ?? null; ?>
                <form method="post" class="att-card <?= $present === 1 ? 'present' : ($present === 0 ? 'absent' : '') ?>">
                    <input type="hidden" name="act" value="attendance">
                    <input type="hidden" name="delegate_id" value="<?= $d['id'] ?>">
                    <input type="hidden" name="session_label" value="<?= e($session) ?>">
                    <div class="att-top">
                        <span class="avatar xs" data-letters><?= e(strtoupper(substr($d['full_name'], 0, 2))) ?></span>
                        <div><strong><?= e($d['full_name']) ?></strong><small class="muted"><?= e($d['country']) ?></small></div>
                    </div>
                    <div class="att-btns">
                        <button type="submit" name="present" value="1" class="<?= $present === 1 ? 'on' : '' ?>">Present</button>
                        <button type="submit" name="present" value="0" class="<?= $present === 0 ? 'on' : '' ?>">Absent</button>
                    </div>
                </form>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</section>
<?php endif; ?>
<?php include __DIR__ . '/../includes/foot.php'; ?>
