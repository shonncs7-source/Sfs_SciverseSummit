<?php
require_once __DIR__ . '/../config.php';
$user = require_login();
if (!is_delegate($user)) redirect('../dashboard.php');
$sub = '../';

if ($user['allocation_status'] === 'unassigned') redirect('committee.php');

$st = db()->prepare('SELECT * FROM grades WHERE delegate_id=? ORDER BY updated_at DESC LIMIT 1');
$st->execute([$user['id']]);
$grade = $st->fetch();

$pageTitle = 'My Grades';
$active = 'grades';
include __DIR__ . '/../includes/head.php';
$criteria = $grade ? (json_decode($grade['criteria'] ?: '{}', true) ?: []) : [];
?>
<section class="card grade-hero">
    <div class="grade-ring" style="--pct: <?= $grade ? round($grade['overall'], 1) : 0 ?>%">
        <div><strong><?= $grade ? number_format($grade['overall'], 1) : '—' ?></strong><span>/10</span></div>
    </div>
    <div>
        <h2>Performance score</h2>
        <p class="muted"><?= $grade ? 'Updated ' . e($grade['updated_at']) . ' by your Chair.' : 'Your Chair hasn\'t graded you yet. Keep speaking, raising points and drafting resolutions!' ?></p>
        <?php if ($grade): ?><div class="chip-group"><span class="chip chip-cyan"><?= e(committee_name($grade['committee_id'])) ?></span></div><?php endif; ?>
    </div>
</section>

<?php if ($grade): ?>
    <div class="dash-grid">
        <section class="card">
            <h3 class="card-title"><?= icon('sliders') ?> Criteria breakdown</h3>
            <?php if (!$criteria): ?>
                <p class="muted">No criteria breakdown.</p>
            <?php else: ?>
                <div class="criterion-list">
                    <?php foreach ($criteria as $name => $score): ?>
                        <div class="criterion">
                            <span><?= e($name) ?></span>
                            <div class="cbar"><span style="width: <?= (float)$score * 10 ?>%"></span></div>
                            <strong><?= number_format((float)$score, 1) ?></strong>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </section>
        <section class="card">
            <h3 class="card-title"><?= icon('message') ?> Chair feedback</h3>
            <blockquote class="quote"><?= e($grade['comment'] ?: 'No comment left yet.') ?></blockquote>
        </section>
    </div>
<?php endif; ?>
<?php include __DIR__ . '/../includes/foot.php'; ?>
