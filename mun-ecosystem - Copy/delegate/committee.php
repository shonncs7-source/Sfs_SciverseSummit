<?php
require_once __DIR__ . '/../config.php';
$user = require_login();
if (!is_delegate($user)) redirect('../dashboard.php');
$sub = '../';
$error = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $munType = $_POST['mun_type'] ?? '';
    $committeeId = (int)($_POST['committee_id'] ?? 0);
    $country = trim($_POST['country'] ?? '');

    $c = get_committee($committeeId);
    if ($user['allocation_status'] !== 'unassigned') {
        $error = 'Your allocation is already locked.';
    } elseif (!in_array($munType, ['science', 'normal'], true)) {
        $error = 'Please choose ScienceMUN or Normal MUN.';
    } elseif (!$c || $c['type'] !== $munType) {
        $error = 'Please choose a valid committee.';
    } elseif ($country === '' || !in_array($country, COUNTRIES, true)) {
        $error = 'Please pick your country.';
    } else {
        $taken = db()->prepare("SELECT id FROM users WHERE committee_id=? AND country=? AND allocation_status!='unassigned' AND id!=?");
        $taken->execute([$committeeId, $country, $user['id']]);
        if ($taken->fetch()) {
            $error = 'That country is already taken in this committee.';
        } else {
            db()->prepare('UPDATE users SET mun_type=?, committee_id=?, country=?, allocation_status=?, allocation_locked=1, allocated_by=?, allocated_at=? WHERE id=?')
                ->execute([$munType, $committeeId, $country, 'self', $user['id'], now(), $user['id']]);
            db()->prepare('INSERT INTO allocations (delegate_id, committee_id, country, method, allocated_by, created_at) VALUES (?,?,?,?,?,?)')
                ->execute([$user['id'], $committeeId, $country, 'self', $user['id'], now()]);
            if ($c['chair_id']) {
                notify_user((int)$c['chair_id'], 'join', $user['full_name'] . ' (' . $country . ') joined your committee ' . $c['name'], '../chair/delegates.php?committee_id=' . $c['id']);
            }
            set_flash('success', 'Welcome to ' . $c['name'] . '! Your committee and country are now locked in.');
            redirect('../dashboard.php');
        }
    }
}

$pageTitle = 'My Committee';
$active = 'committee';

if ($user['allocation_status'] !== 'unassigned') {
    $committee = get_committee($user['committee_id']);
    include __DIR__ . '/../includes/head.php';
    ?>
    <section class="hero-card">
        <div class="hero-icon"><?= icon('shield', 30) ?></div>
        <div>
            <div class="chip-group">
                <span class="chip chip-<?= $committee['type'] === 'science' ? 'teal' : 'gold' ?>"><?= e(strtoupper($committee['type'])) ?>MUN</span>
                <span class="chip chip-gold"><?= e($committee['name']) ?></span>
                <span class="chip chip-green">Representing <?= e($user['country']) ?></span>
            </div>
            <h2>You're in the room.</h2>
            <p class="muted">Your allocation is permanent — only your Chair can reassign you.</p>
        </div>
    </section>
    <div class="dash-grid">
        <section class="card">
            <h3 class="card-title"><?= icon('grid') ?> Committee details</h3>
            <dl class="kv">
                <dt>Committee</dt><dd><?= e($committee['name']) ?></dd>
                <dt>Type</dt><dd><?= e($committee['type'] === 'science' ? 'ScienceMUN' : 'Normal MUN') ?></dd>
                <dt>Agenda</dt><dd><?= e($committee['agenda'] ?? 'To be announced.') ?></dd>
                <dt>Your country</dt><dd><?= e($user['country']) ?></dd>
            </dl>
        </section>
        <section class="card">
            <h3 class="card-title"><?= icon('megaphone') ?> Get started</h3>
            <div class="quick-grid">
                <a class="quick" href="placard.php"><?= icon('flag', 24) ?><strong>Raise a placard</strong><span>Get recognized</span></a>
                <a class="quick" href="resolutions.php"><?= icon('file', 24) ?><strong>Draft a resolution</strong><span>Open the studio</span></a>
                <a class="quick" href="blocks.php"><?= icon('layers', 24) ?><strong>Form alliances</strong><span>Build a bloc</span></a>
            </div>
        </section>
    </div>
    <?php
    include __DIR__ . '/../includes/foot.php';
    exit;
}

$step = (int)($_GET['step'] ?? 1);
$munType = $_GET['type'] ?? ($_POST['mun_type'] ?? '');
$committeeId = (int)($_GET['committee_id'] ?? ($_POST['committee_id'] ?? 0));
if (!in_array($munType, ['science', 'normal'], true)) $munType = '';
if ($step < 1 || $step > 3) $step = 1;
if ($step >= 2 && $munType === '') $step = 1;
if ($step >= 3 && !$committeeId) $step = 2;

$science = db()->query("SELECT * FROM committees WHERE type='science' AND status='active' ORDER BY name")->fetchAll();
$normal = db()->query("SELECT * FROM committees WHERE type='normal' AND status='active' ORDER BY name")->fetchAll();
$chosen = $committeeId ? get_committee($committeeId) : null;
$taken = [];
if ($committeeId) {
    $st = db()->prepare("SELECT country FROM users WHERE committee_id=? AND allocation_status!='unassigned' AND country IS NOT NULL");
    $st->execute([$committeeId]);
    $taken = array_column($st->fetchAll(), 'country');
}

include __DIR__ . '/../includes/head.php';
?>
<section class="onboard">
    <div class="steps">
        <span class="step <?= $step === 1 ? 'on' : '' ?>">1 · MUN type</span>
        <span class="step <?= $step === 2 ? 'on' : '' ?>">2 · Committee</span>
        <span class="step <?= $step === 3 ? 'on' : '' ?>">3 · Country</span>
    </div>

    <?php if ($error): ?>
        <div class="toast toast-error"><?= icon('x', 16) ?><span><?= e($error) ?></span></div>
    <?php endif; ?>

    <?php if ($step === 1): ?>
        <section class="card">
            <h2>Which conference are you in?</h2>
            <p class="muted">ScienceMUN for STEM committees, or a classic Normal MUN committee.</p>
            <div class="type-pick">
                <a class="type-card" href="?step=2&type=science">
                    <?= icon('zap', 28) ?>
                    <strong>ScienceMUN</strong>
                    <span>Physics, Chemistry, Biology, Computer</span>
                </a>
                <a class="type-card" href="?step=2&type=normal">
                    <?= icon('globe', 28) ?>
                    <strong>Normal MUN</strong>
                    <span>UNESCO and traditional councils</span>
                </a>
            </div>
        </section>
    <?php elseif ($step === 2): ?>
        <section class="card">
            <h2>Pick your committee</h2>
            <p class="muted"><?= $munType === 'science' ? 'ScienceMUN committees' : 'Normal MUN committees' ?></p>
            <div class="comm-cards">
                <?php foreach (($munType === 'science' ? $science : $normal) as $c): ?>
                    <a class="comm-card" href="?step=3&type=<?= e($munType) ?>&committee_id=<?= (int)$c['id'] ?>">
                        <div class="comm-ico"><?= icon('grid') ?></div>
                        <strong><?= e($c['name']) ?></strong>
                        <span class="muted small"><?= e($c['agenda'] ?: 'Agenda TBA') ?></span>
                    </a>
                <?php endforeach; ?>
            </div>
            <a class="btn btn-ghost btn-sm" href="?step=1"><?= icon('chevron') ?> Back</a>
        </section>
    <?php else: ?>
        <section class="card">
            <h2>Represent <?= e($chosen['name'] ?? 'your committee') ?></h2>
            <p class="muted">Choose a country that is still available. This choice locks when you confirm.</p>
            <form method="post" class="stack">
                <?= csrf_field() ?>
                <input type="hidden" name="mun_type" value="<?= e($munType) ?>">
                <input type="hidden" name="committee_id" value="<?= (int)$committeeId ?>">
                <div class="field">
                    <label>Country</label>
                    <select name="country" required>
                        <option value="">Select country…</option>
                        <?php foreach (COUNTRIES as $co): ?>
                            <option value="<?= e($co) ?>" <?= in_array($co, $taken, true) ? 'disabled' : '' ?>>
                                <?= e($co) ?><?= in_array($co, $taken, true) ? ' (taken)' : '' ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="row-gap">
                    <button class="btn btn-primary" type="submit"><?= icon('check', 15) ?> Confirm allocation</button>
                    <a class="btn btn-ghost" href="?step=2&type=<?= e($munType) ?>">Back</a>
                </div>
            </form>
        </section>
    <?php endif; ?>
</section>
<?php include __DIR__ . '/../includes/foot.php'; ?>
