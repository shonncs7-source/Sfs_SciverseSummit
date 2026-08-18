<?php
require_once __DIR__ . '/../includes/chair_comm.php';
$user = require_login();
if (!is_chair($user)) redirect('../dashboard.php');
$sub = '../';
[$committee, $cid, $chairComms] = resolve_chair_committee($user);

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $cid) {
    require_csrf();
    $act = $_POST['act'] ?? '';
    if ($act === 'set_phase') {
        $phase = $_POST['phase'] ?? 'gsl';
        set_procedure_phase($cid, $phase);
        set_flash('success', 'Procedure moved to ' . (PROCEDURE_PHASES[$phase] ?? $phase) . '.');
    } elseif ($act === 'decide_motion') {
        $mid = (int)($_POST['motion_id'] ?? 0);
        $decision = $_POST['decision'] === 'passed' ? 'passed' : 'failed';
        $st = db()->prepare('SELECT * FROM motions WHERE id=? AND committee_id=?');
        $st->execute([$mid, $cid]);
        $m = $st->fetch();
        if ($m) {
            db()->prepare('UPDATE motions SET status=?, decided_at=? WHERE id=?')->execute([$decision, now(), $mid]);
            chamber_event($cid, 'motion', ['id' => $mid, 'status' => $decision, 'title' => $m['title']]);
            // Auto-apply common motions
            if ($decision === 'passed') {
                if ($m['motion_type'] === 'mod_caucus') set_procedure_phase($cid, 'moderated', $m['title']);
                if ($m['motion_type'] === 'unmod_caucus') set_procedure_phase($cid, 'unmoderated', $m['title']);
                if ($m['motion_type'] === 'voting_bloc') set_procedure_phase($cid, 'voting_bloc');
                if ($m['motion_type'] === 'suspend') set_procedure_phase($cid, 'suspended');
                if ($m['motion_type'] === 'adjourn') set_procedure_phase($cid, 'adjourned');
            }
            set_flash('success', 'Motion ' . $decision . '.');
        }
    } elseif ($act === 'open_seconds') {
        $mid = (int)($_POST['motion_id'] ?? 0);
        db()->prepare("UPDATE motions SET status='seconding' WHERE id=? AND committee_id=?")->execute([$mid, $cid]);
        chamber_event($cid, 'motion', ['id' => $mid, 'status' => 'seconding']);
        set_flash('info', 'Delegates may now second this motion.');
    }
    redirect('motions.php?committee_id=' . $cid);
}

$pageTitle = 'Procedure & Motions';
$active = 'motions';
include __DIR__ . '/../includes/head.php';
render_comm_switcher($cid, $chairComms);

if (!$committee): ?>
    <div class="card"><p class="muted">No committee selected.</p></div>
<?php else:
    $session = get_committee_session($cid);
    $phase = $session['phase'] ?? 'gsl';
    $st = db()->prepare("SELECT m.*, u.full_name, u.country FROM motions m JOIN users u ON u.id=m.delegate_id WHERE m.committee_id=? ORDER BY m.id DESC LIMIT 30");
    $st->execute([$cid]);
    $motions = $st->fetchAll();
?>
<section class="floor-hero">
    <div>
        <p class="eyebrow">Procedure engine</p>
        <h2><?= e($committee['name']) ?></h2>
        <p class="muted">Current phase: <strong data-phase-chip><?= e(PROCEDURE_PHASES[$phase] ?? $phase) ?></strong></p>
    </div>
</section>

<section class="card">
    <h3 class="card-title"><?= icon('zap') ?> Set chamber phase</h3>
    <form method="post" class="phase-grid">
        <?= csrf_field() ?>
        <input type="hidden" name="act" value="set_phase">
        <?php foreach (PROCEDURE_PHASES as $key => $label): ?>
            <button class="phase-btn <?= $phase === $key ? 'on' : '' ?>" name="phase" value="<?= e($key) ?>" type="submit"><?= e($label) ?></button>
        <?php endforeach; ?>
    </form>
</section>

<section class="card">
    <h3 class="card-title"><?= icon('megaphone') ?> Motion marketplace</h3>
    <?php if (!$motions): ?>
        <p class="muted">No motions yet. Delegates propose from their Motions page.</p>
    <?php else: ?>
        <div class="list">
            <?php foreach ($motions as $m):
                $sc = db()->prepare('SELECT COUNT(*) c FROM motion_seconds WHERE motion_id=?'); $sc->execute([$m['id']]); $secs = (int)$sc->fetch()['c'];
            ?>
                <div class="list-row">
                    <div>
                        <strong><?= e($m['title']) ?></strong>
                        <small class="muted"><?= e($m['full_name']) ?> · <?= e($m['country']) ?> · <?= e(MOTION_TYPES[$m['motion_type']] ?? $m['motion_type']) ?> · <?= $secs ?>/<?= (int)$m['seconds_needed'] ?> seconds</small>
                        <?php if ($m['detail']): ?><p class="small"><?= e($m['detail']) ?></p><?php endif; ?>
                        <span class="status-pill tone-<?= $m['status'] === 'passed' ? 'green' : ($m['status'] === 'failed' ? 'red' : 'amber') ?>"><?= e($m['status']) ?></span>
                    </div>
                    <div class="row-gap">
                        <?php if (in_array($m['status'], ['proposed'], true)): ?>
                            <form method="post"><?= csrf_field() ?><input type="hidden" name="act" value="open_seconds"><input type="hidden" name="motion_id" value="<?= (int)$m['id'] ?>"><button class="btn btn-ghost btn-sm">Open seconds</button></form>
                        <?php endif; ?>
                        <?php if (in_array($m['status'], ['proposed', 'seconding', 'open'], true)): ?>
                            <form method="post"><?= csrf_field() ?><input type="hidden" name="act" value="decide_motion"><input type="hidden" name="motion_id" value="<?= (int)$m['id'] ?>"><input type="hidden" name="decision" value="passed"><button class="btn btn-green btn-sm">Pass</button></form>
                            <form method="post"><?= csrf_field() ?><input type="hidden" name="act" value="decide_motion"><input type="hidden" name="motion_id" value="<?= (int)$m['id'] ?>"><input type="hidden" name="decision" value="failed"><button class="btn btn-danger btn-sm">Fail</button></form>
                        <?php endif; ?>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</section>
<?php endif; ?>
<?php include __DIR__ . '/../includes/foot.php'; ?>
