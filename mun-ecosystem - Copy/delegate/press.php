<?php
require_once __DIR__ . '/../config.php';
$user = require_login();
$sub = ($user['role'] === 'delegate' || $user['role'] === 'chair' || $user['role'] === 'admin') ? '../' : '';
// This file lives in /delegate or we put it in root? Put in delegate for press, and allow chairs to view
if (!in_array($user['role'], ['delegate', 'chair', 'admin'], true)) redirect('../dashboard.php');

// Actually place at delegate/press.php - chairs use secretariat for inject. Delegates submit press notes.
if ($user['role'] !== 'delegate') {
    // allow read from chair via redirect
}

$cid = (int)($user['committee_id'] ?? ($_GET['committee_id'] ?? 0));

if ($_SERVER['REQUEST_METHOD'] === 'POST' && is_delegate($user)) {
    require_csrf();
    if (($user['allocation_status'] ?? '') === 'unassigned') redirect('committee.php');
    $headline = trim($_POST['headline'] ?? '');
    $body = trim($_POST['body'] ?? '');
    if ($headline && $body) {
        db()->prepare('INSERT INTO press_notes (committee_id, author_id, headline, body, created_at) VALUES (?,?,?,?,?)')
            ->execute([(int)$user['committee_id'], $user['id'], $headline, $body, now()]);
        chamber_event((int)$user['committee_id'], 'press', ['headline' => $headline, 'author' => $user['full_name']]);
        set_flash('success', 'Press note filed.');
    }
    redirect('press.php');
}

$pageTitle = 'Press & Crisis';
$active = 'press';
if ($user['role'] !== 'delegate') {
    require_once __DIR__ . '/../includes/chair_comm.php';
    [$committee, $cid] = resolve_chair_committee($user);
}
include __DIR__ . '/../includes/head.php';

if (!$cid && is_delegate($user)) {
    echo '<div class="card"><p class="muted">Join a committee first.</p></div>';
    include __DIR__ . '/../includes/foot.php';
    exit;
}

$notes = db()->prepare('SELECT p.*, u.full_name, u.country FROM press_notes p JOIN users u ON u.id=p.author_id WHERE p.committee_id=? OR p.committee_id IS NULL ORDER BY p.id DESC LIMIT 40');
$notes->execute([$cid]);
$notes = $notes->fetchAll();
$crises = db()->prepare('SELECT * FROM crises WHERE active=1 AND (committee_id=? OR committee_id IS NULL) ORDER BY id DESC');
$crises->execute([$cid]);
$crises = $crises->fetchAll();
?>
<section class="hero-card compact">
    <div class="hero-icon"><?= icon('message', 28) ?></div>
    <div>
        <h2>Press corps &amp; crisis desk</h2>
        <p class="muted">File press notes, track crisis updates injected by the Secretariat.</p>
    </div>
</section>

<div class="dash-grid">
    <section class="card">
        <h3 class="card-title"><?= icon('zap') ?> Active crises</h3>
        <div data-crisis-feed>
            <?php if (!$crises): ?><p class="muted">All quiet on the chamber front.</p>
            <?php else: foreach ($crises as $c): ?>
                <div class="crisis-item sev-<?= e($c['severity']) ?>"><strong><?= e($c['title']) ?></strong><p><?= e($c['body']) ?></p></div>
            <?php endforeach; endif; ?>
        </div>
    </section>

    <section class="card">
        <?php if (is_delegate($user)): ?>
            <h3 class="card-title"><?= icon('edit') ?> File a press note</h3>
            <form method="post" class="stack">
                <?= csrf_field() ?>
                <div class="field"><label>Headline</label><input name="headline" required></div>
                <div class="field"><label>Body</label><textarea name="body" rows="4" required></textarea></div>
                <button class="btn btn-primary" type="submit">Publish note</button>
            </form>
            <hr>
        <?php endif; ?>
        <h3 class="card-title"><?= icon('file') ?> Press feed</h3>
        <?php foreach ($notes as $n): ?>
            <div class="list-row" style="margin-bottom:8px">
                <div>
                    <strong><?= e($n['headline']) ?></strong>
                    <small class="muted"><?= e($n['full_name']) ?> · <?= e($n['country']) ?> · <?= e($n['created_at']) ?></small>
                    <p class="small"><?= e($n['body']) ?></p>
                </div>
            </div>
        <?php endforeach; ?>
    </section>
</div>
<?php include __DIR__ . '/../includes/foot.php'; ?>
