<?php
require_once __DIR__ . '/config.php';
$user = require_login();

$pageTitle = 'Dashboard';
$active = 'dashboard';
$sub = '';
include __DIR__ . '/includes/head.php';
?>

<?php if (is_delegate($user)): ?>

    <?php if ($user['allocation_status'] === 'unassigned'): ?>
        <section class="hero-card hero-cta">
            <div class="hero-icon"><?= icon('flag', 34) ?></div>
            <div>
                <h2>Welcome to the chamber, <?= e(explode(' ', $user['full_name'])[0]) ?>!</h2>
                <p>You haven't joined a committee yet. Choose <strong>ScienceMUN</strong> or <strong>Normal MUN</strong> to pick your committee and country — this choice is final once you confirm.</p>
                <a class="btn btn-primary" href="delegate/committee.php"><?= icon('grid', 16) ?> Choose my committee</a>
            </div>
        </section>
    <?php else: ?>
        <?php $committee = get_committee($user['committee_id']); ?>
        <section class="hero-card">
            <div class="hero-icon"><?= icon('shield', 30) ?></div>
            <div>
                <div class="chip-group">
                    <span class="chip chip-<?= $committee['type'] === 'science' ? 'cyan' : 'gold' ?>"><?= e(strtoupper($committee['type'])) ?></span>
                    <span class="chip chip-violet"><?= e($committee['name']) ?></span>
                </div>
                <h2>Welcome back, <?= e(explode(' ', $user['full_name'])[0]) ?>. You represent <span class="grad-text"><?= e($user['country']) ?></span>.</h2>
                <p class="muted"><?= e($committee['agenda'] ?? 'No agenda set yet.') ?></p>
            </div>
        </section>

        <?php
        $sessDash = get_committee_session((int)$user['committee_id']);
        $phaseDash = $sessDash['phase'] ?? ($sessDash['mode'] ?? 'gsl');
        $timerKeyDash = in_array($sessDash['mode'] ?? '', ['mod', 'unmod'], true) ? 'caucus' : 'gsl';
        $timerDash = timer_state((int)$user['committee_id'], $timerKeyDash);
        $spkDash = db()->prepare("SELECT speaker_name, country FROM gsl_entries WHERE committee_id=? AND status='speaking' LIMIT 1");
        $spkDash->execute([$user['committee_id']]);
        $spkRow = $spkDash->fetch();
        $voteDash = active_vote_for((int)$user['committee_id']);
        ?>
        <section class="chamber-now" data-chamber-now data-timer-zone data-committee="<?= (int)$user['committee_id'] ?>" data-timer-key="<?= e($timerKeyDash) ?>">
            <div class="chamber-now-main">
                <p class="eyebrow">Chamber now</p>
                <strong data-now-phase><?= e(PROCEDURE_PHASES[$phaseDash] ?? strtoupper((string)$phaseDash)) ?></strong>
                <span class="chamber-now-speaker" data-now-speaker><?= $spkRow ? e($spkRow['speaker_name'] . ($spkRow['country'] ? ' · ' . $spkRow['country'] : '')) : 'Floor open' ?></span>
            </div>
            <div class="chamber-now-timer">
                <span data-timer-display data-now-timer><?= fmt_time($timerDash['remaining'] ?? 0) ?></span>
                <small><?= $timerDash['running'] ? 'Live' : 'Paused' ?></small>
            </div>
            <p class="chamber-now-vote" data-now-vote <?= $voteDash ? '' : 'hidden' ?>><?= $voteDash ? 'Vote open: ' . e($voteDash['title']) : '' ?></p>
        </section>
    <?php endif; ?>

    <?php
    $statCards = [];
    if ($user['allocation_status'] !== 'unassigned') {
        $st = db()->prepare("SELECT COUNT(*) c FROM placards WHERE delegate_id=? AND status='pending'");
        $st->execute([$user['id']]); $pendingPlacard = (int)$st->fetch()['c'];
        $st = db()->prepare("SELECT COUNT(*) c FROM resolutions WHERE delegate_id=? AND status IN ('draft','submitted')");
        $st->execute([$user['id']]); $myRes = (int)$st->fetch()['c'];
        $st = db()->prepare("SELECT COUNT(*) c FROM block_members WHERE delegate_id=?");
        $st->execute([$user['id']]); $myBlocks = (int)$st->fetch()['c'];
        $st = db()->prepare("SELECT COUNT(*) c FROM votes WHERE delegate_id=?");
        $st->execute([$user['id']]); $myVotes = (int)$st->fetch()['c'];
        $st = db()->prepare("SELECT position FROM gsl_entries WHERE committee_id=? AND delegate_id=? AND status='waiting' ORDER BY position LIMIT 1");
        $st->execute([$user['committee_id'], $user['id']]); $gslRow = $st->fetch();
        $gslPos = $gslRow ? '#' . $gslRow['position'] : '—';
    } else {
        $pendingPlacard = $myRes = $myBlocks = $myVotes = 0; $gslPos = '—';
    }
    ?>
    <div class="stat-grid">
        <div class="stat-card"><?= icon('flag') ?><div><strong><?= $pendingPlacard ?></strong><span>Placard pending</span></div></div>
        <div class="stat-card"><?= icon('file') ?><div><strong><?= $myRes ?></strong><span>My resolutions</span></div></div>
        <div class="stat-card"><?= icon('layers') ?><div><strong><?= $myBlocks ?></strong><span>Blocks joined</span></div></div>
        <div class="stat-card"><?= icon('megaphone') ?><div><strong><?= $gslPos ?></strong><span>GSL position</span></div></div>
    </div>

    <?php if ($user['allocation_status'] !== 'unassigned'): ?>
        <div class="dash-grid">
            <section class="card">
                <h3 class="card-title"><?= icon('flag') ?> Quick actions</h3>
                <div class="quick-grid">
                    <a class="quick" href="delegate/placard.php"><?= icon('flag', 24) ?><strong>Raise Placard</strong><span>Motions &amp; points</span></a>
                    <a class="quick" href="delegate/resolutions.php"><?= icon('file', 24) ?><strong>Draft Resolution</strong><span>Word-style studio</span></a>
                    <a class="quick" href="delegate/blocks.php"><?= icon('layers', 24) ?><strong>Form a Block</strong><span>Alliances &amp; blocs</span></a>
                    <a class="quick" href="delegate/speakers.php"><?= icon('megaphone', 24) ?><strong>Speakers List</strong><span>See the queue</span></a>
                </div>
            </section>

            <section class="card" data-timer-zone data-committee="<?= (int)$user['committee_id'] ?>">
                <h3 class="card-title"><?= icon('clock') ?> Floor timer</h3>
                <div class="big-timer"><span data-timer-display>00:00</span></div>
                <p class="muted center" data-timer-label>No active timer</p>
            </section>
        </div>
    <?php endif; ?>

<?php elseif (is_chair($user)): ?>

    <section class="hero-card hero-cta">
        <div class="hero-icon"><?= icon('zap', 30) ?></div>
        <div>
            <h2>Ready when you are, Chair <?= e(explode(' ', $user['full_name'])[0]) ?>.</h2>
            <p class="muted">Your home base is the Command Center — recognize placards, run the timer, and open the projector from one screen.</p>
            <div class="row-gap" style="margin-top:12px">
                <a class="btn btn-primary" href="chair/floor.php"><?= icon('zap', 15) ?> Open Command Center</a>
                <a class="btn btn-ghost" href="chair/display.php" target="_blank"><?= icon('monitor', 15) ?> Projector</a>
                <a class="btn btn-ghost" href="chair/placards.php"><?= icon('flag', 15) ?> Placards</a>
            </div>
        </div>
    </section>

    <?php
    $committees = my_committees($user);
    $committeeIds = array_map(fn($c) => (int)$c['id'], $committees);
    if (is_admin($user)) {
        $stmt = db()->query("SELECT COUNT(*) c FROM users WHERE role='delegate'"); $dCount = (int)$stmt->fetch()['c'];
        $cCount = count($committees);
        $stmt = db()->query("SELECT COUNT(*) c FROM users WHERE role='delegate' AND allocation_status='unassigned'"); $unassigned = (int)$stmt->fetch()['c'];
        $stmt = db()->query("SELECT COUNT(*) c FROM placards WHERE status='pending'"); $pCount = (int)$stmt->fetch()['c'];
        $stmt = db()->query("SELECT COUNT(*) c FROM resolutions WHERE status='submitted'"); $rCount = (int)$stmt->fetch()['c'];
    } else {
        $dCount = $pCount = $rCount = 0;
        $cCount = count($committees);
        $unassigned = 0;
        foreach ($committeeIds as $id) {
            $st = db()->prepare("SELECT COUNT(*) c FROM users WHERE role='delegate' AND committee_id=? AND allocation_status!='unassigned'");
            $st->execute([$id]); $dCount += (int)$st->fetch()['c'];
            $st = db()->prepare("SELECT COUNT(*) c FROM placards WHERE committee_id=? AND status='pending'");
            $st->execute([$id]); $pCount += (int)$st->fetch()['c'];
            $st = db()->prepare("SELECT COUNT(*) c FROM resolutions WHERE committee_id=? AND status='submitted'");
            $st->execute([$id]); $rCount += (int)$st->fetch()['c'];
        }
    }
    ?>
    <div class="stat-grid">
        <div class="stat-card"><?= icon('users') ?><div><strong><?= $dCount ?></strong><span>Delegates</span></div></div>
        <div class="stat-card accent-amber"><?= icon('flag') ?><div><strong><?= $pCount ?></strong><span>Placards pending</span></div></div>
        <div class="stat-card accent-green"><?= icon('file') ?><div><strong><?= $rCount ?></strong><span>Resolutions to vote</span></div></div>
        <?php if (is_admin($user)): ?>
            <div class="stat-card accent-red"><?= icon('target') ?><div><strong><?= $unassigned ?></strong><span>Unassigned delegates</span></div></div>
        <?php else: ?>
            <div class="stat-card"><?= icon('grid') ?><div><strong><?= $cCount ?></strong><span>My committees</span></div></div>
        <?php endif; ?>
    </div>

    <div class="dash-grid">
        <section class="card">
            <h3 class="card-title"><?= icon('grid') ?> My committees</h3>
            <?php if (!$committees): ?>
                <p class="muted">No committees assigned yet. <?= is_admin($user) ? 'Create one in <a href="admin/committees.php">Committees</a>.' : 'Ask the admin to assign you as chair of a committee.' ?></p>
            <?php else: ?>
                <div class="committee-list">
                    <?php foreach ($committees as $c): ?>
                        <?php
                        $st = db()->prepare("SELECT COUNT(*) c FROM users WHERE committee_id=? AND allocation_status!='unassigned'"); $st->execute([$c['id']]); $dd = $st->fetch()['c'];
                        $st = db()->prepare("SELECT COUNT(*) c FROM placards WHERE committee_id=? AND status='pending'"); $st->execute([$c['id']]); $pp = $st->fetch()['c'];
                        ?>
                        <a class="committee-row" href="chair/floor.php?committee_id=<?= $c['id'] ?>">
                            <div class="comm-ico"><?= icon('shield') ?></div>
                            <div class="comm-main">
                                <strong><?= e($c['name']) ?></strong>
                                <span class="chip chip-<?= $c['type'] === 'science' ? 'cyan' : 'gold' ?>"><?= e($c['type']) ?></span>
                                <p class="muted small"><?= e($c['agenda'] ?? 'No agenda') ?></p>
                            </div>
                            <div class="comm-stats">
                                <span><?= icon('users', 14) ?> <?= $dd ?></span>
                                <?php if ($pp): ?><span class="text-amber"><?= icon('flag', 14) ?> <?= $pp ?> placard</span><?php endif; ?>
                            </div>
                            <span class="comm-arrow"><?= icon('chevron') ?></span>
                        </a>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </section>

        <section class="card">
            <h3 class="card-title"><?= icon('sliders') ?> Chair controls</h3>
            <div class="quick-grid">
                <a class="quick" href="chair/delegates.php"><?= icon('database', 24) ?><strong>Allocations</strong><span>Assign &amp; import</span></a>
                <a class="quick" href="chair/gsl.php"><?= icon('megaphone', 24) ?><strong>Speakers List</strong><span>GSL + timers</span></a>
                <a class="quick" href="chair/placards.php"><?= icon('flag', 24) ?><strong>Placard Inbox</strong><span>Recognize delegates</span></a>
                <a class="quick" href="chair/resolutions.php"><?= icon('file', 24) ?><strong>Resolutions</strong><span>Run the vote</span></a>
                <a class="quick" href="chair/grading.php"><?= icon('award', 24) ?><strong>Grading</strong><span>Score performance</span></a>
                <?php if (is_admin($user)): ?>
                    <a class="quick" href="admin/committees.php"><?= icon('grid', 24) ?><strong>Committees</strong><span>Create &amp; manage</span></a>
                <?php endif; ?>
            </div>
        </section>
    </div>

<?php else: ?>

    <section class="hero-card">
        <div class="hero-icon"><?= icon('shield', 30) ?></div>
        <div>
            <h2>Conference control center</h2>
            <p class="muted">Create committees, manage chairs and delegates, and monitor every committee at a glance.</p>
        </div>
    </section>
    <?php
    $stmt = db()->query("SELECT COUNT(*) c FROM users WHERE role='delegate'"); $dCount = (int)$stmt->fetch()['c'];
    $stmt = db()->query("SELECT COUNT(*) c FROM users WHERE role='chair'"); $chCount = (int)$stmt->fetch()['c'];
    $stmt = db()->query("SELECT COUNT(*) c FROM committees"); $cCount = (int)$stmt->fetch()['c'];
    $stmt = db()->query("SELECT COUNT(*) c FROM placards WHERE status='pending'"); $pCount = (int)$stmt->fetch()['c'];
    $stmt = db()->query("SELECT COUNT(*) c FROM resolutions WHERE status='submitted'"); $rCount = (int)$stmt->fetch()['c'];
    ?>
    <div class="stat-grid">
        <div class="stat-card"><?= icon('users') ?><div><strong><?= $dCount ?></strong><span>Delegates</span></div></div>
        <div class="stat-card accent-violet"><?= icon('award') ?><div><strong><?= $chCount ?></strong><span>Chairs</span></div></div>
        <div class="stat-card accent-cyan"><?= icon('grid') ?><div><strong><?= $cCount ?></strong><span>Committees</span></div></div>
        <div class="stat-card accent-amber"><?= icon('flag') ?><div><strong><?= $pCount ?></strong><span>Placards</span></div></div>
    </div>
    <div class="dash-grid">
        <section class="card">
            <h3 class="card-title"><?= icon('grid') ?> Quick links</h3>
            <div class="quick-grid">
                <a class="quick" href="admin/committees.php"><?= icon('grid', 24) ?><strong>Committees</strong><span>Create normal MUN</span></a>
                <a class="quick" href="admin/users.php"><?= icon('users', 24) ?><strong>Users</strong><span>Manage everyone</span></a>
                <a class="quick" href="chair/delegates.php"><?= icon('database', 24) ?><strong>Allocations</strong><span>Assign &amp; import</span></a>
            </div>
        </section>
    </div>

<?php endif; ?>

<?php include __DIR__ . '/includes/foot.php'; ?>
