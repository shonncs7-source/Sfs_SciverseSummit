<?php
require_once __DIR__ . '/../config.php';
$user = require_login();
if (!is_admin($user)) redirect('../dashboard.php');
$sub = '../';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $act = $_POST['act'] ?? '';
    if ($act === 'create') {
        $name = trim($_POST['name'] ?? '');
        $agenda = trim($_POST['agenda'] ?? '');
        $chairId = (int)($_POST['chair_id'] ?? 0);
        if (mb_strlen($name) < 3) set_flash('error', 'Committee name needs at least 3 characters.');
        else {
            $st = db()->prepare('SELECT id FROM committees WHERE LOWER(name)=LOWER(?)');
            $st->execute([$name]);
            if ($st->fetch()) set_flash('error', 'A committee with that name already exists.');
            else {
                db()->prepare('INSERT INTO committees (name, type, agenda, chair_id, status, created_at) VALUES (?,?,?,?,?,?)')
                    ->execute([$name, 'normal', $agenda, $chairId ?: null, 'active', now()]);
                $cid = (int)db()->lastInsertId();
                if ($chairId) {
                    db()->prepare('UPDATE users SET committee_id=?, mun_type=?, allocation_status=?, allocation_locked=1, allocated_at=? WHERE id=? AND role=?')
                        ->execute([$cid, 'normal', 'allocated', now(), $chairId, 'chair']);
                }
                db()->prepare('INSERT INTO timers (committee_id, timer_key, label, duration, running, updated_at) VALUES (?,?,?,?,?,?)')
                    ->execute([$cid, 'gsl', 'GSL Speaking', 90, 0, now()]);
                set_flash('success', 'Committee "' . $name . '" created.');
            }
        }
    } elseif ($act === 'update') {
        $cid = (int)$_POST['committee_id'];
        $agenda = trim($_POST['agenda'] ?? '');
        $chairId = (int)($_POST['chair_id'] ?? 0);
        $status = $_POST['status'] === 'active' ? 'active' : 'paused';
        db()->prepare('UPDATE committees SET agenda=?, chair_id=?, status=? WHERE id=?')->execute([$agenda, $chairId ?: null, $status, $cid]);
        if ($chairId) {
            db()->prepare('UPDATE users SET committee_id=?, mun_type=?, allocation_status=?, allocation_locked=1, allocated_at=? WHERE id=? AND role=?')
                ->execute([$cid, 'normal', 'allocated', now(), $chairId, 'chair']);
        }
        set_flash('success', 'Committee updated.');
    } elseif ($act === 'delete') {
        $cid = (int)$_POST['committee_id'];
        db()->prepare('DELETE FROM committees WHERE id=?')->execute([$cid]);
        db()->prepare('UPDATE users SET committee_id=NULL, allocation_status=?, allocated_at=NULL WHERE committee_id=?')->execute(['unassigned', $cid]);
        set_flash('info', 'Committee deleted; its delegates were returned to the pool.');
    }
    redirect('committees.php');
}

$pageTitle = 'Committees';
$active = 'committees';
include __DIR__ . '/../includes/head.php';

$all = db()->query('SELECT * FROM committees ORDER BY type, name')->fetchAll();
$chairs = db()->query("SELECT * FROM users WHERE role='chair' ORDER BY full_name")->fetchAll();
$chairMap = [];
foreach ($chairs as $c) $chairMap[$c['id']] = $c['full_name'];
?>
<div class="dash-grid">
    <section class="card">
        <h3 class="card-title"><?= icon('plus') ?> Create committee <span class="chip">Normal MUN</span></h3>
        <form method="post" class="stack">
            <input type="hidden" name="act" value="create">
            <div class="field"><label>Committee name</label><input type="text" name="name" placeholder="e.g. United Nations Security Council" required></div>
            <div class="field"><label>Agenda</label><input type="text" name="agenda" placeholder="e.g. Global Cybersecurity & Digital Governance"></div>
            <div class="field">
                <label>Assign chair <span class="muted">(optional)</span></label>
                <select name="chair_id">
                    <option value="0">— none yet —</option>
                    <?php foreach ($chairs as $c): ?><option value="<?= $c['id'] ?>"><?= e($c['full_name']) ?></option><?php endforeach; ?>
                </select>
            </div>
            <button class="btn btn-primary btn-block" type="submit"><?= icon('plus', 15) ?> Create committee</button>
        </form>
    </section>

    <section class="card" style="grid-column: span 2">
        <h3 class="card-title"><?= icon('grid') ?> All committees</h3>
        <?php if (!$all): ?>
            <p class="muted">No committees yet. Create your first Normal MUN committee.</p>
        <?php else: ?>
            <div class="table-wrap"><table class="table">
                <thead><tr><th>Committee</th><th>Type</th><th>Chair</th><th>Delegates</th><th>Status</th><th class="right">Manage</th></tr></thead>
                <tbody>
                <?php foreach ($all as $c): ?>
                    <?php $st = db()->prepare("SELECT COUNT(*) c FROM users WHERE committee_id=? AND allocation_status!='unassigned'"); $st->execute([$c['id']]); $dd = $st->fetch()['c']; ?>
                    <tr>
                        <td><strong><?= e($c['name']) ?></strong><small class="muted d-block"><?= e($c['agenda'] ?? '') ?></small></td>
                        <td><span class="chip chip-<?= $c['type'] === 'science' ? 'cyan' : 'gold' ?>"><?= e($c['type']) ?></span></td>
                        <td><?= e($chairMap[$c['chair_id']] ?? '—') ?></td>
                        <td><?= $dd ?></td>
                        <td><span class="status-pill tone-<?= $c['status'] === 'active' ? 'green' : 'red' ?>"><?= e($c['status']) ?></span></td>
                        <td class="right">
                            <details class="edit-details">
                                <summary class="btn btn-ghost btn-sm"><?= icon('sliders', 13) ?> Edit</summary>
                                <form method="post" class="edit-pop">
                                    <input type="hidden" name="act" value="update"><input type="hidden" name="committee_id" value="<?= $c['id'] ?>">
                                    <div class="field"><label>Agenda</label><input type="text" name="agenda" value="<?= e($c['agenda']) ?>"></div>
                                    <div class="field">
                                        <label>Chair</label>
                                        <select name="chair_id">
                                            <option value="0">— none —</option>
                                            <?php foreach ($chairs as $ch): ?><option value="<?= $ch['id'] ?>" <?= $c['chair_id'] == $ch['id'] ? 'selected' : '' ?>><?= e($ch['full_name']) ?></option><?php endforeach; ?>
                                        </select>
                                    </div>
                                    <div class="field">
                                        <label>Status</label>
                                        <select name="status">
                                            <option value="active" <?= $c['status'] === 'active' ? 'selected' : '' ?>>Active</option>
                                            <option value="paused" <?= $c['status'] === 'paused' ? 'selected' : '' ?>>Paused</option>
                                        </select>
                                    </div>
                                    <div class="row-gap">
                                        <button class="btn btn-primary btn-sm" type="submit">Save</button>
                                        <button class="btn btn-danger btn-sm" type="submit" name="act" value="delete" formaction="committees.php" onclick="return confirm('Delete <?= e($c['name']) ?>?')">Delete</button>
                                    </div>
                                </form>
                            </details>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table></div>
        <?php endif; ?>
    </section>
</div>
<?php include __DIR__ . '/../includes/foot.php'; ?>
