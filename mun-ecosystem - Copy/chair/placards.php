<?php
require_once __DIR__ . '/../includes/chair_comm.php';
$user = require_login();
if (!is_chair($user)) redirect('../dashboard.php');
$sub = '../';
[$committee, $cid, $chairComms] = resolve_chair_committee($user);

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $cid) {
    require_csrf();
    $act = $_POST['act'] ?? '';
    $pid = (int)($_POST['placard_id'] ?? 0);
    $st = db()->prepare('SELECT * FROM placards WHERE id=? AND committee_id=?');
    $st->execute([$pid, $cid]);
    $p = $st->fetch();
    if ($p && in_array($act, ['recognize', 'decline'], true)) {
        $status = $act === 'recognize' ? 'recognized' : 'declined';
        db()->prepare('UPDATE placards SET status=?, handled_at=?, handled_by=? WHERE id=?')->execute([$status, now(), $user['id'], $pid]);
        if ($act === 'recognize') {
            notify_user($p['delegate_id'], 'recognized', 'You have been recognized! Placard: ' . $p['title'] . '. You have the floor.', '../delegate/speakers.php');
            chamber_event($cid, 'recognized', [
                'placard_id' => (int)$p['id'],
                'delegate_id' => (int)$p['delegate_id'],
                'full_name' => get_user((int)$p['delegate_id'])['full_name'] ?? '',
                'country' => get_user((int)$p['delegate_id'])['country'] ?? '',
                'title' => $p['title'],
            ]);
            if (!empty($_POST['to_gsl']) && $p['delegate_id'] !== null) {
                $st = db()->prepare("SELECT id FROM gsl_entries WHERE committee_id=? AND delegate_id=? AND status IN ('waiting','speaking')");
                $st->execute([$cid, $p['delegate_id']]);
                if (!$st->fetch()) {
                    $d = get_user($p['delegate_id']);
                    $pos = (int)db()->query("SELECT COALESCE(MAX(position),0)+1 m FROM gsl_entries WHERE committee_id=$cid")->fetch()['m'];
                    db()->prepare('INSERT INTO gsl_entries (committee_id, delegate_id, speaker_name, country, position, status, added_at) VALUES (?,?,?,?,?,?,?)')
                        ->execute([$cid, $d['id'], $d['full_name'], $d['country'], $pos, 'waiting', now()]);
                }
            }
        }
        set_flash($act === 'recognize' ? 'success' : 'info', 'Placard ' . ($act === 'recognize' ? 'recognized' : 'declined') . '.');
    }
    redirect('placards.php?committee_id=' . $cid);
}

$pageTitle = 'Placard Inbox';
$active = 'placards';
include __DIR__ . '/../includes/head.php';
render_comm_switcher($cid, $chairComms);

$pending = $cid ? active_placards($cid) : [];
$st = db()->prepare('SELECT p.*, u.full_name FROM placards p JOIN users u ON u.id=p.delegate_id WHERE p.committee_id=? AND p.status != ? ORDER BY p.handled_at DESC LIMIT 12');
$st->execute([$cid, 'pending']);
$history = $st->fetchAll();
?>
<?php if (!$committee): ?>
    <div class="card"><p class="muted">No committee selected.</p></div>
<?php else: ?>
<div class="dash-grid">
    <section class="card">
        <h3 class="card-title"><?= icon('flag') ?> Live queue <span class="chip chip-amber"><?= count($pending) ?> waiting</span></h3>
        <?php if (!$pending): ?>
            <p class="muted">No placards raised right now. Delegates' electronic placards will land here in real time.</p>
        <?php else: ?>
            <div class="placard-queue" data-placard-queue>
                <?php foreach ($pending as $p): ?>
                    <div class="placard-card" data-placard="<?= $p['id'] ?>">
                        <div class="placard-head">
                            <span class="avatar sm" data-letters><?= e(strtoupper(substr($p['full_name'], 0, 2))) ?></span>
                            <div>
                                <strong><?= e($p['full_name']) ?></strong>
                                <small class="muted"><?= e($p['country']) ?> · <?= e(ucwords(str_replace('_', ' ', $p['placard_type']))) ?></small>
                            </div>
                            <span class="chip tone-amber"><?= icon('clock', 12) ?> <?= e($p['raised_at']) ?></span>
                        </div>
                        <h4><?= e($p['title']) ?></h4>
                        <?php if ($p['message']): ?><p class="muted small"><?= e($p['message']) ?></p><?php endif; ?>
                        <form method="post" class="placard-actions">
                            <input type="hidden" name="placard_id" value="<?= $p['id'] ?>">
                            <label class="check"><input type="checkbox" name="to_gsl" value="1" checked> also add to speakers list</label>
                            <div class="row-gap">
                                <button class="btn btn-green btn-sm" type="submit" name="act" value="recognize"><?= icon('check', 13) ?> Recognize</button>
                                <button class="btn btn-danger btn-sm" type="submit" name="act" value="decline"><?= icon('x', 13) ?> Decline</button>
                            </div>
                        </form>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </section>

    <section class="card">
        <h3 class="card-title"><?= icon('clock') ?> Recently handled</h3>
        <?php if (!$history): ?>
            <p class="muted">Nothing handled yet.</p>
        <?php else: ?>
            <div class="list">
                <?php foreach ($history as $h): ?>
                    <div class="list-row">
                        <span class="status-pill tone-<?= $h['status'] === 'recognized' ? 'green' : 'red' ?>"><?= e(ucfirst($h['status'])) ?></span>
                        <div>
                            <strong><?= e($h['full_name']) ?> · <?= e($h['title']) ?></strong>
                            <small class="muted"><?= e($h['handled_at']) ?></small>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </section>
</div>
<?php endif; ?>
<?php include __DIR__ . '/../includes/foot.php'; ?>
