<?php
require_once __DIR__ . '/../config.php';
$user = require_login();
if (!is_delegate($user)) redirect('../dashboard.php');
$sub = '../';
if ($user['allocation_status'] === 'unassigned') redirect('committee.php');
$cid = (int)$user['committee_id'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $act = $_POST['act'] ?? '';
    if ($act === 'propose') {
        $type = $_POST['motion_type'] ?? 'other';
        if (!isset(MOTION_TYPES[$type])) $type = 'other';
        $title = trim($_POST['title'] ?? '') ?: MOTION_TYPES[$type];
        $detail = trim($_POST['detail'] ?? '');
        $need = max(1, (int)($_POST['seconds_needed'] ?? 1));
        db()->prepare('INSERT INTO motions (committee_id, delegate_id, motion_type, title, detail, status, seconds_needed, created_at) VALUES (?,?,?,?,?,?,?,?)')
            ->execute([$cid, $user['id'], $type, $title, $detail, 'proposed', $need, now()]);
        $mid = (int)db()->lastInsertId();
        chamber_event($cid, 'motion', ['id' => $mid, 'status' => 'proposed', 'title' => $title, 'country' => $user['country']]);
        $chair = get_committee($cid);
        if ($chair && $chair['chair_id']) notify_user((int)$chair['chair_id'], 'motion', $user['full_name'] . ' proposed: ' . $title, '../chair/motions.php?committee_id=' . $cid);
        set_flash('success', 'Motion proposed to the Chair.');
    } elseif ($act === 'second') {
        $mid = (int)($_POST['motion_id'] ?? 0);
        $st = db()->prepare("SELECT * FROM motions WHERE id=? AND committee_id=? AND status='seconding'");
        $st->execute([$mid, $cid]);
        $m = $st->fetch();
        if ($m && (int)$m['delegate_id'] !== (int)$user['id']) {
            try {
                db()->prepare('INSERT INTO motion_seconds (motion_id, delegate_id, created_at) VALUES (?,?,?)')->execute([$mid, $user['id'], now()]);
            } catch (Throwable $e) {}
            $c = db()->prepare('SELECT COUNT(*) c FROM motion_seconds WHERE motion_id=?'); $c->execute([$mid]);
            $count = (int)$c->fetch()['c'];
            if ($count >= (int)$m['seconds_needed']) {
                db()->prepare("UPDATE motions SET status='open' WHERE id=?")->execute([$mid]);
                chamber_event($cid, 'motion', ['id' => $mid, 'status' => 'open', 'title' => $m['title']]);
            }
            set_flash('success', 'Second recorded.');
        }
    }
    redirect('motions.php');
}

$pageTitle = 'Motions';
$active = 'motions';
include __DIR__ . '/../includes/head.php';

$st = db()->prepare("SELECT m.*, u.full_name, u.country FROM motions m JOIN users u ON u.id=m.delegate_id WHERE m.committee_id=? ORDER BY m.id DESC LIMIT 40");
$st->execute([$cid]);
$motions = $st->fetchAll();
$session = get_committee_session($cid);
?>
<section class="hero-card compact">
    <div class="hero-icon"><?= icon('megaphone', 28) ?></div>
    <div>
        <h2>Motion marketplace</h2>
        <p class="muted">Phase: <strong data-phase-chip><?= e(PROCEDURE_PHASES[$session['phase'] ?? 'gsl'] ?? 'GSL') ?></strong> — propose a motion, wait for seconds, Chair rules.</p>
    </div>
</section>

<div class="dash-grid">
    <section class="card">
        <h3 class="card-title"><?= icon('plus') ?> Propose a motion</h3>
        <form method="post" class="stack">
            <?= csrf_field() ?>
            <input type="hidden" name="act" value="propose">
            <div class="field">
                <label>Type</label>
                <select name="motion_type">
                    <?php foreach (MOTION_TYPES as $k => $lab): ?>
                        <option value="<?= e($k) ?>"><?= e($lab) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="field">
                <label>Title</label>
                <input type="text" name="title" placeholder="Optional custom title">
            </div>
            <div class="field">
                <label>Details</label>
                <textarea name="detail" rows="3" placeholder="Total time, speaking time, topic…"></textarea>
            </div>
            <div class="field">
                <label>Seconds needed</label>
                <input type="number" name="seconds_needed" value="1" min="1" max="10">
            </div>
            <button class="btn btn-primary" type="submit"><?= icon('flag', 14) ?> Propose motion</button>
        </form>
    </section>

    <section class="card">
        <h3 class="card-title"><?= icon('layers') ?> Live motions</h3>
        <?php if (!$motions): ?>
            <p class="muted">No motions yet.</p>
        <?php else: foreach ($motions as $m):
            $sc = db()->prepare('SELECT COUNT(*) c FROM motion_seconds WHERE motion_id=?'); $sc->execute([$m['id']]); $secs = (int)$sc->fetch()['c'];
            $iSeconded = db()->prepare('SELECT id FROM motion_seconds WHERE motion_id=? AND delegate_id=?'); $iSeconded->execute([$m['id'], $user['id']]);
        ?>
            <div class="list-row" style="margin-bottom:8px">
                <div>
                    <strong><?= e($m['title']) ?></strong>
                    <small class="muted"><?= e($m['country']) ?> · <?= e($m['status']) ?> · <?= $secs ?>/<?= (int)$m['seconds_needed'] ?> seconds</small>
                </div>
                <?php if ($m['status'] === 'seconding' && (int)$m['delegate_id'] !== (int)$user['id'] && !$iSeconded->fetch()): ?>
                    <form method="post"><?= csrf_field() ?><input type="hidden" name="act" value="second"><input type="hidden" name="motion_id" value="<?= (int)$m['id'] ?>"><button class="btn btn-primary btn-sm">Second</button></form>
                <?php endif; ?>
            </div>
        <?php endforeach; endif; ?>
    </section>
</div>
<?php include __DIR__ . '/../includes/foot.php'; ?>
