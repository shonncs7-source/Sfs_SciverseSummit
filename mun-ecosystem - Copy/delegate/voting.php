<?php
require_once __DIR__ . '/../config.php';
$user = require_login();
if (!is_delegate($user)) redirect('../dashboard.php');
$sub = '../';

if ($user['allocation_status'] === 'unassigned') redirect('committee.php');

$resId = (int)($_GET['res'] ?? 0);
$st = db()->prepare('SELECT * FROM resolutions WHERE id=? AND committee_id=?');
$st->execute([$resId, $user['committee_id']]);
$res = $st->fetch();

if (!$res) { set_flash('error', 'Resolution not found.'); redirect('resolutions.php'); }

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $choice = $_POST['choice'] ?? '';
    if ($res['status'] !== 'voting') {
        set_flash('error', 'Voting is not open for this resolution.');
    } elseif (!in_array($choice, ['for', 'against', 'neutral'], true)) {
        set_flash('error', 'Please choose For, Against or Neutral.');
    } else {
        $st = db()->prepare('SELECT id FROM votes WHERE resolution_id=? AND delegate_id=?');
        $st->execute([$resId, $user['id']]);
        $existing = $st->fetch();
        if ($existing) {
            db()->prepare('UPDATE votes SET choice=? WHERE id=?')->execute([$choice, $existing['id']]);
        } else {
            db()->prepare('INSERT INTO votes (resolution_id, delegate_id, choice, created_at) VALUES (?,?,?,?)')->execute([$resId, $user['id'], $choice, now()]);
        }
        set_flash('success', 'Your vote for "' . $res['title'] . '" has been recorded.');
    }
    redirect('voting.php?res=' . $resId);
}

$myVote = null;
$st = db()->prepare('SELECT choice FROM votes WHERE resolution_id=? AND delegate_id=?');
$st->execute([$resId, $user['id']]);
$myVote = $st->fetchColumn();
$counts = resolution_counts($resId);
$total = $counts['for'] + $counts['against'] + $counts['neutral'];
$closed = in_array($res['status'], ['passed', 'failed'], true);
$passed = $res['status'] === 'passed';
$voting = $res['status'] === 'voting';

$pageTitle = 'Vote on Resolution';
$active = 'resolutions';
include __DIR__ . '/../includes/head.php';
$vc = json_decode($res['operative'] ?: '[]', true) ?: [];
?>
<section class="card vote-card" data-vote-zone data-res="<?= $resId ?>" data-committee="<?= $user['committee_id'] ?>">
    <div class="chip-group">
        <span class="chip chip-<?= $res['status'] === 'passed' ? 'green' : ($res['status'] === 'failed' ? 'red' : 'amber') ?>"><?= e(ucfirst($res['status'])) ?></span>
        <span class="chip"><?= $total ?> votes cast</span>
    </div>
    <h2><?= e($res['title']) ?></h2>
    <p class="muted"><?= e($res['sponsors'] ?: '') ?></p>
    <?php if ($res['preamble']): ?><div class="doc-preamble-view"><h3>The General Assembly,</h3><?= nl2br(e($res['preamble'])) ?></div><?php endif; ?>
    <div class="doc-clauses-view">
        <?php foreach ($vc as $i => $cl): ?><p><span class="clause-num"><?= chr(65 + $i) ?>.</span><?= e($cl) ?></p><?php endforeach; ?>
    </div>

    <?php if ($voting): ?>
        <h3 class="card-title"><?= icon('thumbs-up') ?> Cast your vote</h3>
        <div class="vote-btns">
            <button class="vote-btn for <?= $myVote === 'for' ? 'chosen' : '' ?>" data-vote="for">
                <?= icon('thumbs-up', 20) ?><strong>For</strong><span>I support this</span>
            </button>
            <button class="vote-btn neutral <?= $myVote === 'neutral' ? 'chosen' : '' ?>" data-vote="neutral">
                <?= icon('target', 20) ?><strong>Neutral</strong><span>I abstain</span>
            </button>
            <button class="vote-btn against <?= $myVote === 'against' ? 'chosen' : '' ?>" data-vote="against">
                <?= icon('thumbs-down', 20) ?><strong>Against</strong><span>I oppose this</span>
            </button>
        </div>
        <p class="muted center"><?= $myVote ? 'Vote recorded. Click a different option to change your vote before voting closes.' : 'One vote per delegate — the Chair decides when voting closes.' ?></p>
        <form method="post" data-vote-form class="hidden">
            <input type="hidden" name="choice" value="">
        </form>
    <?php elseif ($closed): ?>
        <div class="result-banner <?= $passed ? 'pass' : 'fail' ?>">
            <strong><?= $passed ? 'RESOLUTION ADOPTED' : 'RESOLUTION REJECTED' ?></strong>
            <span><?= $counts['for'] ?> For · <?= $counts['against'] ?> Against · <?= $counts['neutral'] ?> Neutral</span>
        </div>
    <?php endif; ?>

    <div class="vote-summary">
        <div class="vbar">
            <?php if ($total): ?>
                <span class="v-f" style="width:<?= round($counts['for'] / $total * 100, 1) ?>%"></span>
                <span class="v-n" style="width:<?= round($counts['neutral'] / $total * 100, 1) ?>%"></span>
                <span class="v-a" style="width:<?= round($counts['against'] / $total * 100, 1) ?>%"></span>
            <?php endif; ?>
        </div>
        <div class="vote-nums">
            <span class="v-for"><?= icon('thumbs-up', 13) ?> <?= $counts['for'] ?> For</span>
            <span class="v-neutral"><?= icon('target', 13) ?> <?= $counts['neutral'] ?> Neutral</span>
            <span class="v-against"><?= icon('thumbs-down', 13) ?> <?= $counts['against'] ?> Against</span>
        </div>
    </div>
    <div class="row-gap"><a class="btn btn-ghost" href="resolutions.php"><?= icon('chevron') ?> Back to resolutions</a></div>
</section>
<?php include __DIR__ . '/../includes/foot.php'; ?>
