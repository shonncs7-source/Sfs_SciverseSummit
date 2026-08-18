<?php
require_once __DIR__ . '/../config.php';
$user = require_role(['admin']);
$sub = '../';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $act = $_POST['act'] ?? '';
    if ($act === 'announce') {
        $title = trim($_POST['title'] ?? '');
        $body = trim($_POST['body'] ?? '');
        $audience = $_POST['audience'] ?? 'all';
        $cid = (int)($_POST['committee_id'] ?? 0) ?: null;
        if ($title && $body) {
            db()->prepare('INSERT INTO announcements (audience, committee_id, title, body, created_by, created_at) VALUES (?,?,?,?,?,?)')
                ->execute([$audience, $cid, $title, $body, $user['id'], now()]);
            // notify relevant users
            if ($audience === 'all') {
                foreach (db()->query('SELECT id FROM users')->fetchAll() as $u) notify_user((int)$u['id'], 'announce', $title, '../notifications.php');
            } elseif ($audience === 'delegates') {
                foreach (db()->query("SELECT id FROM users WHERE role='delegate'")->fetchAll() as $u) notify_user((int)$u['id'], 'announce', $title, '../notifications.php');
            } elseif ($audience === 'chairs') {
                foreach (db()->query("SELECT id FROM users WHERE role IN ('chair','admin')")->fetchAll() as $u) notify_user((int)$u['id'], 'announce', $title, '../notifications.php');
            } elseif ($cid) {
                $st = db()->prepare("SELECT id FROM users WHERE committee_id=?");
                $st->execute([$cid]);
                foreach ($st->fetchAll() as $u) notify_user((int)$u['id'], 'announce', $title, '../notifications.php');
            }
            set_flash('success', 'Announcement sent.');
        }
    } elseif ($act === 'crisis') {
        $title = trim($_POST['title'] ?? '');
        $body = trim($_POST['body'] ?? '');
        $sev = $_POST['severity'] ?? 'info';
        $cid = (int)($_POST['committee_id'] ?? 0) ?: null;
        if ($title && $body) {
            db()->prepare('INSERT INTO crises (committee_id, title, body, severity, active, created_by, created_at) VALUES (?,?,?,?,1,?,?)')
                ->execute([$cid, $title, $body, $sev, $user['id'], now()]);
            if ($cid) chamber_event($cid, 'crisis', ['title' => $title, 'severity' => $sev]);
            set_flash('success', 'Crisis injected.');
        }
    } elseif ($act === 'clear_crisis') {
        db()->prepare('UPDATE crises SET active=0 WHERE id=?')->execute([(int)$_POST['crisis_id']]);
        set_flash('info', 'Crisis cleared.');
    }
    redirect('secretariat.php');
}

$pageTitle = 'Secretariat Desk';
$active = 'secretariat';
include __DIR__ . '/../includes/head.php';

$comms = db()->query('SELECT * FROM committees ORDER BY type, name')->fetchAll();
$health = [];
foreach ($comms as $c) {
    $id = (int)$c['id'];
    $pending = (int)db()->query("SELECT COUNT(*) c FROM placards WHERE committee_id=$id AND status='pending'")->fetch()['c'];
    $gsl = (int)db()->query("SELECT COUNT(*) c FROM gsl_entries WHERE committee_id=$id AND status='waiting'")->fetch()['c'];
    $voting = (int)db()->query("SELECT COUNT(*) c FROM resolutions WHERE committee_id=$id AND status='voting'")->fetch()['c'];
    $sess = get_committee_session($id);
    $health[] = [
        'c' => $c,
        'pending' => $pending,
        'gsl' => $gsl,
        'voting' => $voting,
        'phase' => $sess['phase'] ?? $sess['mode'] ?? 'gsl',
    ];
}
$crises = db()->query("SELECT * FROM crises WHERE active=1 ORDER BY id DESC")->fetchAll();
$anns = db()->query('SELECT * FROM announcements ORDER BY id DESC LIMIT 10')->fetchAll();
?>
<section class="floor-hero">
    <div>
        <p class="eyebrow">Conference operations</p>
        <h2>Secretariat desk</h2>
        <p class="muted">Live committee health, announcements, and crisis injections across the conference.</p>
    </div>
</section>

<section class="card">
    <h3 class="card-title"><?= icon('monitor') ?> Committee health</h3>
    <div class="table-wrap"><table class="table">
        <thead><tr><th>Committee</th><th>Phase</th><th>Placards</th><th>GSL waiting</th><th>Live votes</th><th></th></tr></thead>
        <tbody>
        <?php foreach ($health as $h): ?>
            <tr>
                <td><strong><?= e($h['c']['name']) ?></strong></td>
                <td><span class="chip"><?= e(PROCEDURE_PHASES[$h['phase']] ?? $h['phase']) ?></span></td>
                <td><?= (int)$h['pending'] ?></td>
                <td><?= (int)$h['gsl'] ?></td>
                <td><?= (int)$h['voting'] ?></td>
                <td><a class="btn btn-ghost btn-sm" href="../chair/floor.php?committee_id=<?= (int)$h['c']['id'] ?>">Open floor</a></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table></div>
</section>

<div class="dash-grid">
    <section class="card">
        <h3 class="card-title"><?= icon('bell') ?> Broadcast announcement</h3>
        <form method="post" class="stack">
            <?= csrf_field() ?>
            <input type="hidden" name="act" value="announce">
            <div class="field"><label>Audience</label>
                <select name="audience">
                    <option value="all">Everyone</option>
                    <option value="delegates">Delegates</option>
                    <option value="chairs">Chairs</option>
                    <option value="committee">One committee</option>
                </select>
            </div>
            <div class="field"><label>Committee (if one)</label>
                <select name="committee_id"><option value="0">—</option>
                    <?php foreach ($comms as $c): ?><option value="<?= (int)$c['id'] ?>"><?= e($c['name']) ?></option><?php endforeach; ?>
                </select>
            </div>
            <div class="field"><label>Title</label><input name="title" required></div>
            <div class="field"><label>Message</label><textarea name="body" rows="3" required></textarea></div>
            <button class="btn btn-primary" type="submit">Send</button>
        </form>
        <hr>
        <?php foreach ($anns as $a): ?>
            <div class="list-row"><div><strong><?= e($a['title']) ?></strong><small class="muted"><?= e($a['created_at']) ?> · <?= e($a['audience']) ?></small></div></div>
        <?php endforeach; ?>
    </section>

    <section class="card">
        <h3 class="card-title"><?= icon('zap') ?> Inject crisis</h3>
        <form method="post" class="stack">
            <?= csrf_field() ?>
            <input type="hidden" name="act" value="crisis">
            <div class="field"><label>Committee (blank = all)</label>
                <select name="committee_id"><option value="0">All chambers</option>
                    <?php foreach ($comms as $c): ?><option value="<?= (int)$c['id'] ?>"><?= e($c['name']) ?></option><?php endforeach; ?>
                </select>
            </div>
            <div class="field"><label>Severity</label>
                <select name="severity"><option value="info">Info</option><option value="alert">Alert</option><option value="critical">Critical</option></select>
            </div>
            <div class="field"><label>Title</label><input name="title" required placeholder="FLASH: Border incident"></div>
            <div class="field"><label>Body</label><textarea name="body" rows="3" required></textarea></div>
            <button class="btn btn-primary" type="submit">Inject</button>
        </form>
        <hr>
        <div data-crisis-feed>
        <?php foreach ($crises as $c): ?>
            <div class="crisis-item sev-<?= e($c['severity']) ?>">
                <strong><?= e($c['title']) ?></strong>
                <p><?= e($c['body']) ?></p>
                <form method="post"><?= csrf_field() ?><input type="hidden" name="act" value="clear_crisis"><input type="hidden" name="crisis_id" value="<?= (int)$c['id'] ?>"><button class="btn btn-ghost btn-sm">Clear</button></form>
            </div>
        <?php endforeach; ?>
        </div>
    </section>
</div>
<?php include __DIR__ . '/../includes/foot.php'; ?>
