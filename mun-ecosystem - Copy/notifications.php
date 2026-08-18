<?php
require_once __DIR__ . '/config.php';
$user = require_login();
$pageTitle = 'Notifications';
$active = '';
$sub = '';
include __DIR__ . '/includes/head.php';

db()->prepare("UPDATE notifications SET read = 1 WHERE user_id = ?")->execute([$user['id']]);
$st = db()->prepare('SELECT * FROM notifications WHERE user_id = ? ORDER BY created_at DESC LIMIT 50');
$st->execute([$user['id']]);
$notes = $st->fetchAll();
?>
<div class="card">
    <h3 class="card-title"><?= icon('bell') ?> Notifications</h3>
    <?php if (!$notes): ?>
        <p class="muted">You're all caught up. Nothing here yet.</p>
    <?php else: ?>
        <div class="note-list">
            <?php foreach ($notes as $n): ?>
                <?php $tone = $n['type'] === 'recognized' ? 'green' : ($n['type'] === 'vote' ? 'violet' : ($n['type'] === 'grade' ? 'gold' : 'cyan')); ?>
                <div class="note-item">
                    <span class="note-dot tone-<?= $tone ?>"><?= icon('bell', 14) ?></span>
                    <div>
                        <p><?= e($n['message']) ?></p>
                        <small class="muted"><?= e($n['created_at']) ?></small>
                    </div>
                    <?php if ($n['link']): ?><a class="btn btn-ghost btn-sm" href="<?= e($n['link']) ?>">Open</a><?php endif; ?>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</div>
<?php include __DIR__ . '/includes/foot.php'; ?>
