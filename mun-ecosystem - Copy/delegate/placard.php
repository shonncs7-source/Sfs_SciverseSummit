<?php
require_once __DIR__ . '/../config.php';
$user = require_login();
if (!is_delegate($user)) redirect('../dashboard.php');
$sub = '../';

if ($user['allocation_status'] === 'unassigned') {
    set_flash('info', 'Join a committee before raising placards.');
    redirect('committee.php');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['act'] ?? '') === 'raise') {
    require_csrf();
    $type = $_POST['type'] ?? 'point';
    $title = trim($_POST['title'] ?? '');
    $msg = trim($_POST['message'] ?? '');
    $types = ['motion' => 'Motion', 'point' => 'Point of Information', 'order' => 'Point of Order', 'reply' => 'Right to Reply', 'question' => 'Question', 'note' => 'Note to Chair'];
    if (!isset($types[$type])) $type = 'point';
    if ($title === '') $title = $types[$type];

    $st = db()->prepare("SELECT COUNT(*) c FROM placards WHERE delegate_id=? AND status='pending'");
    $st->execute([$user['id']]);
    if ($st->fetch()['c'] > 0) {
        set_flash('error', 'You already have a placard raised — wait for the Chair to respond.');
    } else {
        db()->prepare('INSERT INTO placards (committee_id, delegate_id, placard_type, title, message, raised_at) VALUES (?,?,?,?,?,?)')
            ->execute([$user['committee_id'], $user['id'], $type, $title, $msg, now()]);
        chamber_event((int)$user['committee_id'], 'placard', [
            'delegate_id' => (int)$user['id'],
            'full_name' => $user['full_name'],
            'country' => $user['country'],
            'title' => $title,
            'placard_type' => $type,
        ]);
        $chair = get_committee($user['committee_id']);
        if ($chair && $chair['chair_id']) {
            notify_user($chair['chair_id'], 'placard', $user['full_name'] . ' raised a placard: ' . $title, '../chair/placards.php?committee_id=' . $chair['id']);
        }
        set_flash('success', 'Your placard is raised. The Chair will recognize you when they see it.');
    }
    redirect('placard.php');
}

$pageTitle = 'Raise Placard';
$active = 'placard';
include __DIR__ . '/../includes/head.php';

$st = db()->prepare("SELECT * FROM placards WHERE delegate_id=? ORDER BY raised_at DESC LIMIT 5");
$st->execute([$user['id']]);
$mine = $st->fetchAll();
$pending = current(array_filter($mine, fn($p) => $p['status'] === 'pending')) ?: null;
$last = $mine[0] ?? null;

$sessP = get_committee_session((int)$user['committee_id']);
$phaseP = $sessP['phase'] ?? ($sessP['mode'] ?? 'gsl');
$timerKeyP = in_array($sessP['mode'] ?? '', ['mod', 'unmod'], true) ? 'caucus' : 'gsl';
$timerP = timer_state((int)$user['committee_id'], $timerKeyP);
$spkP = db()->prepare("SELECT speaker_name, country FROM gsl_entries WHERE committee_id=? AND status='speaking' LIMIT 1");
$spkP->execute([$user['committee_id']]);
$spkRowP = $spkP->fetch();
$voteP = active_vote_for((int)$user['committee_id']);
?>
<section class="chamber-now compact" data-chamber-now data-timer-zone data-committee="<?= (int)$user['committee_id'] ?>" data-timer-key="<?= e($timerKeyP) ?>">
    <div class="chamber-now-main">
        <p class="eyebrow">Chamber now</p>
        <strong data-now-phase><?= e(PROCEDURE_PHASES[$phaseP] ?? strtoupper((string)$phaseP)) ?></strong>
        <span class="chamber-now-speaker" data-now-speaker><?= $spkRowP ? e($spkRowP['speaker_name'] . ($spkRowP['country'] ? ' · ' . $spkRowP['country'] : '')) : 'Floor open' ?></span>
    </div>
    <div class="chamber-now-timer">
        <span data-timer-display data-now-timer><?= fmt_time($timerP['remaining'] ?? 0) ?></span>
        <small><?= !empty($timerP['running']) ? 'Live' : 'Paused' ?></small>
    </div>
    <p class="chamber-now-vote" data-now-vote <?= $voteP ? '' : 'hidden' ?>><?= $voteP ? 'Vote open: ' . e($voteP['title']) : '' ?></p>
</section>

<section class="hero-card hero-cta compact" data-placard-banner>
    <?php if ($last && $last['status'] === 'recognized'): ?>
        <div class="hero-icon tone-green"><?= icon('check', 30) ?></div>
        <div>
            <h2>You have the floor!</h2>
            <p class="muted">The Chair recognized your placard: <strong><?= e($last['title']) ?></strong>. Head to the Speakers List to see your turn.</p>
            <a class="btn btn-primary" href="speakers.php"><?= icon('megaphone', 15) ?> View speakers list</a>
        </div>
    <?php elseif ($last && $last['status'] === 'declined'): ?>
        <div class="hero-icon"><?= icon('x', 30) ?></div>
        <div>
            <h2>Placard declined</h2>
            <p class="muted">The Chair passed on your last placard. Raise a new one any time.</p>
            <a class="btn btn-ghost" href="placard.php"><?= icon('refresh', 15) ?> Raise again</a>
        </div>
    <?php elseif ($pending): ?>
        <div class="hero-icon tone-amber"><?= icon('clock', 30) ?></div>
        <div>
            <h2>Placard raised — waiting…</h2>
            <p class="muted"><strong><?= e($pending['title']) ?></strong> is in the Chair's queue. Hold tight, we'll notify you the moment you're recognized.</p>
        </div>
    <?php else: ?>
        <div class="hero-icon"><?= icon('flag', 30) ?></div>
        <div>
            <h2>Raise your electronic placard</h2>
            <p class="muted">Tap a category, add a short line, and your placard flies straight to the Chair. Perfect for motions, points and questions.</p>
        </div>
    <?php endif; ?>
</section>

<div class="dash-grid">
    <section class="card">
        <h3 class="card-title"><?= icon('flag') ?> Raise a placard</h3>
        <form method="post" class="stack">
            <input type="hidden" name="act" value="raise">
            <div class="field">
                <label>What are you raising?</label>
                <div class="pill-grid">
                    <?php $t = ['motion' => 'Motion', 'point' => 'Point of Info', 'order' => 'Point of Order', 'reply' => 'Right to Reply', 'question' => 'Question', 'note' => 'Note to Chair']; ?>
                    <?php foreach ($t as $k => $label): ?>
                        <label class="pill">
                            <input type="radio" name="type" value="<?= $k ?>" <?= ($_POST['type'] ?? 'point') === $k ? 'checked' : '' ?>>
                            <span><?= e($label) ?></span>
                        </label>
                    <?php endforeach; ?>
                </div>
            </div>
            <div class="field">
                <label>Title <span class="muted">(shown to the Chair)</span></label>
                <input type="text" name="title" placeholder="e.g. Motion to open debate" value="<?= e($_POST['title'] ?? '') ?>">
            </div>
            <div class="field">
                <label>Details <span class="muted">(optional)</span></label>
                <textarea name="message" rows="3" placeholder="A sentence so the Chair knows what you want."><?= e($_POST['message'] ?? '') ?></textarea>
            </div>
            <button class="btn btn-primary btn-block" type="submit" <?= $pending ? 'disabled' : '' ?>><?= icon('flag', 16) ?> <?= $pending ? 'Placard already raised' : 'Raise placard' ?></button>
        </form>
    </section>

    <section class="card">
        <h3 class="card-title"><?= icon('clock') ?> My recent placards</h3>
        <?php if (!$mine): ?>
            <p class="muted">Nothing yet — you've never raised a placard.</p>
        <?php else: ?>
            <div class="list">
                <?php foreach ($mine as $p): ?>
                    <?php $tone = $p['status'] === 'recognized' ? 'green' : ($p['status'] === 'declined' ? 'red' : 'amber'); ?>
                    <div class="list-row">
                        <span class="status-pill tone-<?= $tone ?>"><?= e(ucfirst($p['status'])) ?></span>
                        <div>
                            <strong><?= e($p['title']) ?></strong>
                            <small class="muted"><?= e(ucwords(str_replace('_', ' ', $p['placard_type']))) ?> · <?= e($p['raised_at']) ?></small>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </section>
</div>
<?php include __DIR__ . '/../includes/foot.php'; ?>
