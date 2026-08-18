<?php
require_once __DIR__ . '/../includes/chair_comm.php';
$user = require_login();
if (!is_chair($user)) redirect('../dashboard.php');
$sub = '../';
[$committee, $cid, $chairComms] = resolve_chair_committee($user);

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $cid) {
    require_csrf();
    $act = $_POST['act'] ?? '';

    if ($act === 'start_caucus') {
        $mode = $_POST['mode'] === 'unmod' ? 'unmod' : 'mod';
        $label = trim($_POST['label'] ?? ($mode === 'mod' ? 'Moderated Caucus' : 'Unmoderated Caucus'));
        $total = max(60, (int)($_POST['total'] ?? 600));
        $speaker = max(15, (int)($_POST['speaker'] ?? 60));
        set_committee_session($cid, $mode, $label, $speaker, $total, 'active');
        ensure_timer($cid, 'caucus', $label, $total);
        db()->prepare('UPDATE timers SET duration=?, running=1, started_at=?, updated_at=?, label=? WHERE committee_id=? AND timer_key=?')
            ->execute([$total, now(), now(), $label, $cid, 'caucus']);
        if ($mode === 'mod') {
            ensure_timer($cid, 'gsl', 'Speaker', $speaker);
            db()->prepare('UPDATE timers SET duration=?, running=0, started_at=NULL, updated_at=?, label=? WHERE committee_id=? AND timer_key=?')
                ->execute([$speaker, now(), 'Speaker', $cid, 'gsl']);
        }
        set_flash('success', $label . ' started.');
    } elseif ($act === 'end_caucus') {
        set_committee_session($cid, 'gsl', 'General Speakers List', 90, 0, 'idle');
        db()->prepare('UPDATE timers SET running=0, updated_at=? WHERE committee_id=? AND timer_key=?')->execute([now(), $cid, 'caucus']);
        set_flash('info', 'Back to GSL.');
    } elseif ($act === 'recognize_placard') {
        $pid = (int)($_POST['placard_id'] ?? 0);
        $st = db()->prepare('SELECT * FROM placards WHERE id=? AND committee_id=? AND status=?');
        $st->execute([$pid, $cid, 'pending']);
        $p = $st->fetch();
        if ($p) {
            db()->prepare('UPDATE placards SET status=?, handled_at=?, handled_by=? WHERE id=?')->execute(['recognized', now(), $user['id'], $pid]);
            notify_user((int)$p['delegate_id'], 'recognized', 'You have been recognized: ' . $p['title'], '../delegate/speakers.php');
            $d = get_user((int)$p['delegate_id']);
            chamber_event($cid, 'recognized', [
                'placard_id' => $pid,
                'delegate_id' => (int)$p['delegate_id'],
                'full_name' => $d['full_name'] ?? '',
                'country' => $d['country'] ?? '',
                'title' => $p['title'],
            ]);
            set_flash('success', 'Recognized.');
        }
    } elseif ($act === 'decline_placard') {
        $pid = (int)($_POST['placard_id'] ?? 0);
        db()->prepare('UPDATE placards SET status=?, handled_at=?, handled_by=? WHERE id=? AND committee_id=?')
            ->execute(['declined', now(), $user['id'], $pid, $cid]);
        set_flash('info', 'Declined.');
    } elseif ($act === 'start_speaker') {
        $eid = (int)($_POST['entry_id'] ?? 0);
        $dur = max(15, (int)($_POST['duration'] ?? 90));
        db()->prepare('UPDATE gsl_entries SET status=? WHERE committee_id=? AND status=?')->execute(['waiting', $cid, 'speaking']);
        db()->prepare('UPDATE gsl_entries SET status=? WHERE id=? AND committee_id=?')->execute(['speaking', $eid, $cid]);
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
        set_flash('success', 'Speaker on the floor.');
    } elseif ($act === 'finish_speaker') {
        $eid = (int)($_POST['entry_id'] ?? 0);
        db()->prepare('UPDATE gsl_entries SET status=? WHERE id=? AND committee_id=?')->execute(['done', $eid, $cid]);
        db()->prepare('UPDATE timers SET running=0, updated_at=? WHERE committee_id=? AND timer_key=?')->execute([now(), $cid, 'gsl']);
        chamber_event($cid, 'speaker', ['entry_id' => $eid, 'status' => 'done']);
    } elseif ($act === 'attendance_all') {
        $session = trim($_POST['session_label'] ?? today()) ?: today();
        $presentIds = array_map('intval', $_POST['present'] ?? []);
        foreach (delegates_in_committee($cid) as $d) {
            $present = in_array((int)$d['id'], $presentIds, true) ? 1 : 0;
            $st = db()->prepare('SELECT id FROM attendance WHERE committee_id=? AND delegate_id=? AND session_label=?');
            $st->execute([$cid, $d['id'], $session]);
            $row = $st->fetch();
            if ($row) {
                db()->prepare('UPDATE attendance SET present=?, marked_by=?, created_at=? WHERE id=?')->execute([$present, $user['id'], now(), $row['id']]);
            } else {
                db()->prepare('INSERT INTO attendance (committee_id, delegate_id, session_label, present, marked_by, created_at) VALUES (?,?,?,?,?,?)')
                    ->execute([$cid, $d['id'], $session, $present, $user['id'], now()]);
            }
        }
        set_flash('success', 'Attendance saved for ' . $session . '.');
    } elseif ($act === 'roll_vote') {
        $rid = (int)($_POST['res_id'] ?? 0);
        $did = (int)($_POST['delegate_id'] ?? 0);
        $choice = $_POST['choice'] ?? '';
        $res = db()->prepare('SELECT * FROM resolutions WHERE id=? AND committee_id=?');
        $res->execute([$rid, $cid]);
        $r = $res->fetch();
        if ($r && $r['status'] === 'voting' && in_array($choice, ['for', 'against', 'neutral'], true)) {
            $st = db()->prepare('SELECT id FROM votes WHERE resolution_id=? AND delegate_id=?');
            $st->execute([$rid, $did]);
            $ex = $st->fetch();
            if ($ex) db()->prepare('UPDATE votes SET choice=? WHERE id=?')->execute([$choice, $ex['id']]);
            else db()->prepare('INSERT INTO votes (resolution_id, delegate_id, choice, created_at) VALUES (?,?,?,?)')->execute([$rid, $did, $choice, now()]);
        }
    } elseif ($act === 'set_phase') {
        $phase = $_POST['phase'] ?? 'gsl';
        if (!isset(PROCEDURE_PHASES[$phase])) $phase = 'gsl';
        set_procedure_phase($cid, $phase);
        set_flash('success', 'Phase → ' . PROCEDURE_PHASES[$phase]);
    } elseif ($act === 'next_speaker') {
        $dur = max(15, (int)($_POST['duration'] ?? 90));
        $st = db()->prepare("SELECT id FROM gsl_entries WHERE committee_id=? AND status='waiting' ORDER BY position LIMIT 1");
        $st->execute([$cid]);
        $next = $st->fetch();
        if ($next) {
            db()->prepare('UPDATE gsl_entries SET status=? WHERE committee_id=? AND status=?')->execute(['done', $cid, 'speaking']);
            db()->prepare('UPDATE gsl_entries SET status=? WHERE id=? AND committee_id=?')->execute(['speaking', (int)$next['id'], $cid]);
            ensure_timer($cid, 'gsl', 'GSL Speaking', $dur);
            db()->prepare('UPDATE timers SET duration=?, running=1, started_at=?, updated_at=? WHERE committee_id=? AND timer_key=?')
                ->execute([$dur, now(), now(), $cid, 'gsl']);
            $row = db()->prepare('SELECT speaker_name, country, delegate_id FROM gsl_entries WHERE id=?');
            $row->execute([(int)$next['id']]);
            $sp = $row->fetch() ?: [];
            chamber_event($cid, 'speaker', [
                'entry_id' => (int)$next['id'],
                'status' => 'speaking',
                'speaker_name' => $sp['speaker_name'] ?? '',
                'country' => $sp['country'] ?? '',
                'delegate_id' => (int)($sp['delegate_id'] ?? 0),
            ]);
            set_flash('success', 'Next speaker on the floor.');
        } else {
            set_flash('info', 'No waiting speakers on the GSL.');
        }
    }

    redirect('floor.php?committee_id=' . $cid);
}

$pageTitle = 'Command Center';
$active = 'floor';
include __DIR__ . '/../includes/head.php';
render_comm_switcher($cid, $chairComms);

if (!$committee): ?>
    <div class="card"><p class="muted">No committee selected.</p></div>
<?php else:
    $session = get_committee_session($cid);
    $gslTimer = timer_state($cid, 'gsl');
    $caucusTimer = timer_state($cid, 'caucus');
    $pending = active_placards($cid);
    $st = db()->prepare('SELECT * FROM gsl_entries WHERE committee_id=? ORDER BY position');
    $st->execute([$cid]);
    $gsl = $st->fetchAll();
    $speaking = null;
    foreach ($gsl as $g) if ($g['status'] === 'speaking') $speaking = $g;
    $activeVote = active_vote_for($cid);
    $delegates = delegates_in_committee($cid);
    $attSession = today();
    $attRows = db()->prepare('SELECT delegate_id, present FROM attendance WHERE committee_id=? AND session_label=?');
    $attRows->execute([$cid, $attSession]);
    $attMap = [];
    foreach ($attRows->fetchAll() as $a) $attMap[(int)$a['delegate_id']] = (int)$a['present'];
    $proposedAmend = (int)db()->query("SELECT COUNT(*) c FROM amendments WHERE committee_id=$cid AND status='proposed'")->fetch()['c'];
    $phaseKey = $session['phase'] ?? ($session['mode'] === 'mod' ? 'moderated' : ($session['mode'] === 'unmod' ? 'unmoderated' : 'gsl'));
    $phaseHints = [
        'roll_call' => 'Mark attendance, then move to GSL.',
        'gsl' => 'Run the speakers list and recognize placards.',
        'moderated' => 'Call speakers for the moderated caucus topic.',
        'unmoderated' => 'Lobbying time — keep an eye on the clock.',
        'drafting' => 'Delegates should be writing resolutions.',
        'amendments' => 'Review and decide proposed amendments.',
        'voting_bloc' => 'Prepare the chamber for voting procedure.',
        'voting' => 'Run the active vote from Resolutions.',
        'suspended' => 'Session suspended — resume when ready.',
        'adjourned' => 'Committee adjourned.',
    ];
    $phaseHint = $phaseHints[$phaseKey] ?? 'Drive procedure from this screen.';
?>

<section class="floor-hero" data-floor-cockpit data-committee="<?= $cid ?>">
    <div>
        <p class="eyebrow">Live chamber</p>
        <h2><?= e($committee['name']) ?></h2>
        <p class="muted"><?= e($committee['agenda'] ?: 'No agenda set') ?></p>
        <div class="chip-group">
            <span class="chip chip-gold" data-phase-chip><?= e(PROCEDURE_PHASES[$phaseKey] ?? strtoupper((string)$phaseKey)) ?></span>
            <?php if ($session['status'] === 'active' && $session['label']): ?>
                <span class="chip chip-teal" data-session-label><?= e($session['label']) ?></span>
            <?php endif; ?>
            <span class="chip"><?= count($delegates) ?> delegates</span>
            <?php if ($proposedAmend): ?><span class="chip chip-amber"><?= $proposedAmend ?> amendments</span><?php endif; ?>
        </div>
        <p class="phase-hint" data-phase-hint><?= e($phaseHint) ?></p>
        <div class="row-gap" style="margin-top:10px">
            <a class="btn btn-ghost btn-sm" href="motions.php?committee_id=<?= $cid ?>">Procedure</a>
            <a class="btn btn-ghost btn-sm" href="analytics.php?committee_id=<?= $cid ?>">Awards</a>
        </div>
    </div>
    <div class="floor-hero-actions">
        <a class="btn btn-ghost" href="display.php?committee_id=<?= $cid ?>" target="_blank"><?= icon('monitor', 15) ?> Projector</a>
        <a class="btn btn-ghost" href="gsl.php?committee_id=<?= $cid ?>"><?= icon('megaphone', 15) ?> Full GSL</a>
        <a class="btn btn-ghost" href="placards.php?committee_id=<?= $cid ?>"><?= icon('flag', 15) ?> Placards</a>
        <form method="post" class="inline-form">
            <?= csrf_field() ?>
            <input type="hidden" name="act" value="next_speaker">
            <input type="hidden" name="duration" value="<?= (int)($session['speaker_seconds'] ?: 90) ?>">
            <button class="btn btn-primary" type="submit" data-shortcut-next title="Shortcut: N"><?= icon('play', 14) ?> Next speaker</button>
        </form>
    </div>
</section>

<nav class="phase-strip" aria-label="Procedure phases">
    <?php foreach (PROCEDURE_PHASES as $pkey => $plabel): ?>
        <form method="post" class="phase-form">
            <?= csrf_field() ?>
            <input type="hidden" name="act" value="set_phase">
            <input type="hidden" name="phase" value="<?= e($pkey) ?>">
            <button type="submit" class="phase-pill <?= $phaseKey === $pkey ? 'on' : '' ?>" <?= $phaseKey === $pkey ? 'aria-current="true"' : '' ?>><?= e($plabel) ?></button>
        </form>
    <?php endforeach; ?>
</nav>

<p class="shortcut-bar muted small">Shortcuts: <kbd>Space</kbd> start/pause · <kbd>R</kbd> recognize first placard · <kbd>N</kbd> next speaker · <kbd>+</kbd> +30s</p>

<div class="floor-grid" data-floor-zone data-committee="<?= $cid ?>">
    <section class="card floor-timer" data-timer-zone data-committee="<?= $cid ?>" data-timer-key="<?= in_array($session['mode'] ?? '', ['mod', 'unmod'], true) ? 'caucus' : 'gsl' ?>">
        <h3 class="card-title"><?= icon('clock') ?> <?= in_array($session['mode'] ?? '', ['mod', 'unmod'], true) ? 'Caucus timer' : 'Floor timer' ?></h3>
        <div class="big-timer <?= ($gslTimer['running'] || $caucusTimer['running']) ? 'live' : '' ?>">
            <span data-timer-display><?= fmt_time(in_array($session['mode'] ?? '', ['mod', 'unmod'], true) ? $caucusTimer['remaining'] : $gslTimer['remaining']) ?></span>
        </div>
        <p class="muted center" data-timer-label>
            <?= $speaking ? e($speaking['speaker_name']) . ' has the floor' : ($session['label'] ?: 'No active speaker') ?>
        </p>
        <div class="timer-controls">
            <button class="btn btn-primary" data-timer-action="start" data-shortcut-start><?= icon('play', 14) ?> Start</button>
            <button class="btn btn-ghost" data-timer-action="pause" data-shortcut-pause><?= icon('pause', 14) ?> Pause</button>
            <button class="btn btn-ghost" data-timer-action="add" data-add="30" data-shortcut-add><?= icon('clock', 14) ?> +30s</button>
            <button class="btn btn-ghost" data-timer-action="reset"><?= icon('refresh', 14) ?> Reset</button>
        </div>

        <div class="caucus-box">
            <h4><?= icon('zap', 14) ?> Caucus controls</h4>
            <?php if ($session['status'] === 'active' && in_array($session['mode'], ['mod', 'unmod'], true)): ?>
                <p class="muted small"><?= e($session['label']) ?> is live.</p>
                <form method="post"><?= csrf_field() ?><input type="hidden" name="act" value="end_caucus"><button class="btn btn-ghost btn-sm">End caucus → GSL</button></form>
            <?php else: ?>
                <form method="post" class="caucus-form">
                    <?= csrf_field() ?>
                    <input type="hidden" name="act" value="start_caucus">
                    <div class="grid-2">
                        <div class="field">
                            <label>Type</label>
                            <select name="mode">
                                <option value="mod">Moderated</option>
                                <option value="unmod">Unmoderated</option>
                            </select>
                        </div>
                        <div class="field">
                            <label>Topic / label</label>
                            <input type="text" name="label" placeholder="e.g. Operative clause 3">
                        </div>
                        <div class="field">
                            <label>Total (sec)</label>
                            <input type="number" name="total" value="600" min="60">
                        </div>
                        <div class="field">
                            <label>Per speaker (mod)</label>
                            <input type="number" name="speaker" value="60" min="15">
                        </div>
                    </div>
                    <button class="btn btn-primary btn-sm" type="submit"><?= icon('zap', 13) ?> Start caucus</button>
                </form>
            <?php endif; ?>
        </div>
    </section>

    <section class="card">
        <div class="card-row">
            <h3 class="card-title"><?= icon('megaphone') ?> Speakers</h3>
            <a class="btn btn-ghost btn-sm" href="gsl.php?committee_id=<?= $cid ?>">Manage</a>
        </div>
        <?php if (!$gsl): ?>
            <div class="floor-gsl" data-live-gsl><p class="muted">List empty. Populate from the Speakers List page.</p></div>
        <?php else: ?>
            <div class="floor-gsl" data-live-gsl>
                <?php foreach (array_slice(array_values(array_filter($gsl, fn($g) => $g['status'] !== 'done')), 0, 8) as $g): ?>
                    <div class="floor-gsl-row <?= $g['status'] === 'speaking' ? 'is-live' : '' ?>">
                        <strong>#<?= (int)$g['position'] ?></strong>
                        <div>
                            <span><?= e($g['speaker_name']) ?></span>
                            <small class="muted"><?= e($g['country'] ?: '—') ?></small>
                        </div>
                        <?php if ($g['status'] === 'waiting'): ?>
                            <form method="post"><?= csrf_field() ?>
                                <input type="hidden" name="act" value="start_speaker">
                                <input type="hidden" name="entry_id" value="<?= (int)$g['id'] ?>">
                                <input type="hidden" name="duration" value="<?= (int)($session['speaker_seconds'] ?: 90) ?>">
                                <button class="btn btn-primary btn-sm"><?= icon('play', 12) ?></button>
                            </form>
                        <?php elseif ($g['status'] === 'speaking'): ?>
                            <form method="post"><?= csrf_field() ?>
                                <input type="hidden" name="act" value="finish_speaker">
                                <input type="hidden" name="entry_id" value="<?= (int)$g['id'] ?>">
                                <button class="btn btn-green btn-sm"><?= icon('check', 12) ?></button>
                            </form>
                        <?php else: ?>
                            <span class="status-pill tone-muted">Done</span>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </section>

    <section class="card">
        <h3 class="card-title"><?= icon('flag') ?> Placard queue <span class="chip chip-amber" data-placard-count><?= count($pending) ?></span></h3>
        <div class="placard-queue" data-placard-queue data-live-placard-queue data-chair-actions="1">
            <?php if (!$pending): ?>
                <p class="muted">No raised placards.</p>
            <?php else: foreach ($pending as $p): ?>
                <div class="placard-card compact" data-placard-id="<?= (int)$p['id'] ?>">
                    <div class="placard-head">
                        <strong><?= e($p['full_name']) ?></strong>
                        <small class="muted"><?= e($p['country']) ?> · <?= e($p['title']) ?></small>
                    </div>
                    <div class="row-gap">
                        <form method="post"><?= csrf_field() ?>
                            <input type="hidden" name="act" value="recognize_placard">
                            <input type="hidden" name="placard_id" value="<?= (int)$p['id'] ?>">
                            <button class="btn btn-green btn-sm" data-recognize-first><?= icon('check', 12) ?> Recognize</button>
                        </form>
                        <form method="post"><?= csrf_field() ?>
                            <input type="hidden" name="act" value="decline_placard">
                            <input type="hidden" name="placard_id" value="<?= (int)$p['id'] ?>">
                            <button class="btn btn-danger btn-sm"><?= icon('x', 12) ?></button>
                        </form>
                    </div>
                </div>
            <?php endforeach; endif; ?>
        </div>
    </section>

    <section class="card">
        <h3 class="card-title"><?= icon('thumbs-up') ?> Active vote</h3>
        <?php if (!$activeVote): ?>
            <p class="muted">No vote open. Open one from Resolutions.</p>
            <a class="btn btn-ghost btn-sm" href="resolutions.php?committee_id=<?= $cid ?>">Open resolutions</a>
        <?php else:
            $c = resolution_counts((int)$activeVote['id']);
            $total = $c['for'] + $c['against'] + $c['neutral'];
            $isRoll = ($activeVote['vote_mode'] ?? 'electronic') === 'roll_call';
        ?>
            <h4><?= e($activeVote['title']) ?></h4>
            <span class="chip"><?= $isRoll ? 'Roll call' : 'Electronic' ?></span>
            <div class="vote-nums big" data-vote-counts>
                <span class="v-for"><?= icon('thumbs-up', 14) ?> <?= $c['for'] ?> For</span>
                <span class="v-neutral"><?= icon('target', 14) ?> <?= $c['neutral'] ?> Neutral</span>
                <span class="v-against"><?= icon('thumbs-down', 14) ?> <?= $c['against'] ?> Against</span>
            </div>
            <?php if ($isRoll): ?>
                <div class="roll-board">
                    <?php foreach (roll_call_board((int)$activeVote['id'], $cid) as $row): ?>
                        <div class="roll-row <?= $row['choice'] ? 'voted' : '' ?>">
                            <div><strong><?= e($row['country'] ?: $row['full_name']) ?></strong><small class="muted"><?= e($row['full_name']) ?></small></div>
                            <div class="roll-btns">
                                <?php foreach (['for' => 'F', 'against' => 'A', 'neutral' => 'N'] as $ch => $lab): ?>
                                    <form method="post" class="inline-form">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="act" value="roll_vote">
                                        <input type="hidden" name="res_id" value="<?= (int)$activeVote['id'] ?>">
                                        <input type="hidden" name="delegate_id" value="<?= (int)$row['id'] ?>">
                                        <input type="hidden" name="choice" value="<?= $ch ?>">
                                        <button class="roll-btn <?= $row['choice'] === $ch ? 'on' : '' ?>" type="submit"><?= $lab ?></button>
                                    </form>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php else: ?>
                <p class="muted small"><?= $total ?> electronic votes cast so far.</p>
            <?php endif; ?>
        <?php endif; ?>
    </section>
</div>

<section class="card">
    <div class="card-row">
        <h3 class="card-title"><?= icon('check') ?> Roll call attendance · <?= e($attSession) ?></h3>
    </div>
    <?php if (!$delegates): ?>
        <p class="muted">No delegates allocated yet.</p>
    <?php else: ?>
        <form method="post" class="att-bulk">
            <?= csrf_field() ?>
            <input type="hidden" name="act" value="attendance_all">
            <input type="hidden" name="session_label" value="<?= e($attSession) ?>">
            <div class="attendance-grid">
                <?php foreach ($delegates as $d): ?>
                    <?php $present = $attMap[(int)$d['id']] ?? null; ?>
                    <label class="att-card <?= $present === 1 ? 'present' : ($present === 0 ? 'absent' : '') ?>">
                        <input type="checkbox" name="present[]" value="<?= (int)$d['id'] ?>" <?= $present === 1 ? 'checked' : '' ?>>
                        <div class="att-top">
                            <span class="avatar xs" data-letters><?= e(strtoupper(substr($d['full_name'], 0, 2))) ?></span>
                            <div><strong><?= e($d['full_name']) ?></strong><small class="muted"><?= e($d['country']) ?></small></div>
                        </div>
                        <span class="att-mark">Present</span>
                    </label>
                <?php endforeach; ?>
            </div>
            <button class="btn btn-primary" type="submit" style="margin-top:14px"><?= icon('check', 14) ?> Save attendance</button>
        </form>
    <?php endif; ?>
</section>
<?php endif; ?>
<?php include __DIR__ . '/../includes/foot.php'; ?>
