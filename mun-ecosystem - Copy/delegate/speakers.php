<?php
require_once __DIR__ . '/../config.php';
$user = require_login();
if (!is_delegate($user)) redirect('../dashboard.php');
$sub = '../';

if ($user['allocation_status'] === 'unassigned') redirect('committee.php');
$cid = $user['committee_id'];

$pageTitle = 'Speakers List';
$active = 'speakers';
include __DIR__ . '/../includes/head.php';

$st = db()->prepare('SELECT * FROM gsl_entries WHERE committee_id=? ORDER BY position');
$st->execute([$cid]);
$gsl = $st->fetchAll();
$speaking = null;
foreach ($gsl as $g) if ($g['status'] === 'speaking') $speaking = $g;

$st = db()->prepare('SELECT * FROM attendance WHERE committee_id=? AND delegate_id=? AND session_label=?');
$st->execute([$cid, $user['id'], today()]);
$att = $st->fetch();
?>
<section class="hero-card hero-cta compact" data-timer-zone data-committee="<?= $cid ?>" data-timer-key="gsl">
    <div class="hero-icon"><?= icon('clock', 30) ?></div>
    <div>
        <h2>Floor timer</h2>
        <p class="muted" data-timer-label>Current speaker countdown</p>
        <div class="big-timer"><span data-timer-display>00:00</span></div>
    </div>
</section>

<div class="dash-grid">
    <section class="card" style="grid-column: span 2">
        <h3 class="card-title"><?= icon('megaphone') ?> General Speakers List</h3>
        <?php if (!$gsl): ?>
            <div class="table-wrap"><table class="table">
                <thead><tr><th>#</th><th>Delegate</th><th>Country</th><th>Status</th></tr></thead>
                <tbody data-gsl-live>
                    <tr><td colspan="4" class="muted">The Chair hasn't opened the speakers list yet. Check back soon.</td></tr>
                </tbody>
            </table></div>
        <?php else: ?>
            <div class="table-wrap"><table class="table">
                <thead><tr><th>#</th><th>Delegate</th><th>Country</th><th>Status</th></tr></thead>
                <tbody data-gsl-live>
                <?php foreach ($gsl as $g): ?>
                    <?php
                    $me = (int)$g['delegate_id'] === (int)$user['id'];
                    ?>
                    <tr class="<?= $g['status'] === 'speaking' ? 'row-live' : '' ?><?= $me ? ' row-me' : '' ?>">
                        <td><strong>#<?= $g['position'] ?></strong></td>
                        <td><?= e($g['speaker_name']) ?><?= $me ? ' <span class="chip chip-cyan">you</span>' : '' ?></td>
                        <td><?= e($g['country']) ?></td>
                        <td>
                            <?php if ($g['status'] === 'speaking'): ?>
                                <span class="status-pill tone-green live-dot">Speaking now</span>
                            <?php elseif ($g['status'] === 'done'): ?>
                                <span class="status-pill tone-muted">Spoke</span>
                            <?php else: ?>
                                <span class="status-pill tone-cyan">In queue</span>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table></div>
        <?php endif; ?>
    </section>

    <section class="card">
        <h3 class="card-title"><?= icon('check') ?> Attendance</h3>
        <?php if ($att): ?>
            <div class="result-banner <?= $att['present'] ? 'pass' : 'fail' ?>">
                <strong><?= $att['present'] ? 'Marked present today' : 'Marked absent today' ?></strong>
                <span><?= e($att['session_label']) ?></span>
            </div>
        <?php else: ?>
            <p class="muted">Attendance hasn't been marked for today yet.</p>
        <?php endif; ?>
    </section>
</div>
<?php include __DIR__ . '/../includes/foot.php'; ?>
