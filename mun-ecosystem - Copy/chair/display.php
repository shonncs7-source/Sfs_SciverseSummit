<?php
require_once __DIR__ . '/../includes/chair_comm.php';
$user = require_login();
if (!is_chair($user)) redirect('../dashboard.php');
[$committee, $cid] = resolve_chair_committee($user);
if (!$committee) {
    echo 'No committee selected.';
    exit;
}
$session = get_committee_session($cid);
$key = in_array($session['mode'], ['mod', 'unmod'], true) ? 'caucus' : 'gsl';
$timer = timer_state($cid, $key);
$st = db()->prepare("SELECT * FROM gsl_entries WHERE committee_id=? AND status='speaking' LIMIT 1");
$st->execute([$cid]);
$speaking = $st->fetch() ?: null;
$vote = active_vote_for($cid);
$pending = count(active_placards($cid));
$sub = '../';
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title><?= e($committee['name']) ?> · Chamber Display</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Cormorant+Garamond:wght@500;600;700&family=Manrope:wght@500;600;700;800&display=swap" rel="stylesheet">
<link rel="stylesheet" href="../assets/css/style.css">
<meta name="csrf-token" content="<?= e(csrf_token()) ?>">
</head>
<body class="display-body" data-display data-committee="<?= (int)$cid ?>" data-timer-key="<?= e($key) ?>" data-live-role="chair" data-uid="<?= (int)$user['id'] ?>">
    <div class="display-bg" aria-hidden="true"></div>
    <header class="display-top">
        <div>
            <p class="eyebrow">SciMUN Chamber</p>
            <h1><?= e($committee['name']) ?></h1>
        </div>
        <div class="display-meta">
            <span class="chip chip-gold" data-phase-chip><?= e(strtoupper($session['phase'] ?? $session['mode'])) ?></span>
            <?php if ($session['label']): ?><span class="chip chip-teal"><?= e($session['label']) ?></span><?php endif; ?>
            <?php if ($pending): ?><span class="chip chip-amber" data-placard-count><?= $pending ?></span><?php endif; ?>
        </div>
    </header>

    <div class="display-ticker" data-placard-ticker>Waiting for placards…</div>

    <main class="display-main" data-timer-zone data-committee="<?= (int)$cid ?>" data-timer-key="<?= e($key) ?>">
        <section class="display-speaker">
            <p class="eyebrow">Now speaking</p>
            <h2 data-display-speaker><?= $speaking ? e($speaking['speaker_name']) : 'Floor open' ?></h2>
            <p class="display-country" data-display-country><?= $speaking ? e($speaking['country'] ?: '') : e($committee['agenda'] ?: '') ?></p>
        </section>
        <section class="display-clock">
            <div class="display-timer" data-timer-display><?= fmt_time((int)$timer['remaining']) ?></div>
            <p data-timer-label><?= $timer['running'] ? 'Live' : 'Paused' ?></p>
        </section>
    </main>

    <?php if ($vote): $c = resolution_counts((int)$vote['id']); ?>
    <footer class="display-vote" data-vote-zone data-res="<?= (int)$vote['id'] ?>">
        <strong><?= e($vote['title']) ?></strong>
        <div class="vote-nums big" data-vote-counts>
            <span class="v-for"><?= $c['for'] ?> For</span>
            <span class="v-neutral"><?= $c['neutral'] ?> Neutral</span>
            <span class="v-against"><?= $c['against'] ?> Against</span>
        </div>
    </footer>
    <?php else: ?>
    <footer class="display-foot">
        <span><?= e($committee['agenda'] ?: 'Model United Nations') ?></span>
        <span>SciMUN Chamber <?= APP_VERSION ?></span>
    </footer>
    <?php endif; ?>

    <script src="../assets/js/app.js"></script>
    <script src="../assets/js/live.js"></script>
</body>
</html>
