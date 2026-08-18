<?php
require_once __DIR__ . '/../config.php';
$user = require_role(['admin']);

if (isset($_GET['download'])) {
    require_csrf_get_or_post();
    if (!db_ready()) {
        set_flash('error', 'Database not found.');
        redirect('backup.php');
    }
    $name = 'scimun-backup-' . date('Ymd-His') . '.db';
    header('Content-Type: application/octet-stream');
    header('Content-Disposition: attachment; filename="' . $name . '"');
    header('Content-Length: ' . filesize(DB_FILE));
    readfile(DB_FILE);
    exit;
}

function require_csrf_get_or_post(): void {
    $sent = $_GET['csrf'] ?? $_POST['csrf'] ?? '';
    if (!is_string($sent) || !hash_equals(csrf_token(), $sent)) {
        http_response_code(403);
        exit('Invalid security token.');
    }
}

$pageTitle = 'Backup & Export';
$active = 'backup';
$sub = '../';
include __DIR__ . '/../includes/head.php';

$size = db_ready() ? filesize(DB_FILE) : 0;
$tables = [];
if (db_ready()) {
    $rows = db()->query("SELECT name FROM sqlite_master WHERE type='table' AND name NOT LIKE 'sqlite_%' ORDER BY name")->fetchAll();
    foreach ($rows as $r) {
        $n = $r['name'];
        $c = (int)db()->query("SELECT COUNT(*) c FROM `$n`")->fetch()['c'];
        $tables[] = ['name' => $n, 'rows' => $c];
    }
}
?>
<section class="hero-card">
    <div class="hero-icon"><?= icon('download', 28) ?></div>
    <div>
        <h2>Conference backup</h2>
        <p class="muted">Download a full SQLite snapshot of committees, delegates, votes, grades and notifications. Store it somewhere safe before major sessions.</p>
        <?php if (db_ready()): ?>
            <a class="btn btn-primary" href="backup.php?download=1&csrf=<?= urlencode(csrf_token()) ?>"><?= icon('download', 15) ?> Download database (<?= number_format($size / 1024, 1) ?> KB)</a>
        <?php else: ?>
            <p class="muted">No database found — run install first.</p>
        <?php endif; ?>
    </div>
</section>

<section class="card">
    <h3 class="card-title"><?= icon('database') ?> Tables</h3>
    <?php if (!$tables): ?>
        <p class="muted">Nothing to show.</p>
    <?php else: ?>
        <div class="table-wrap"><table class="table">
            <thead><tr><th>Table</th><th>Rows</th></tr></thead>
            <tbody>
            <?php foreach ($tables as $t): ?>
                <tr><td><code><?= e($t['name']) ?></code></td><td><?= (int)$t['rows'] ?></td></tr>
            <?php endforeach; ?>
            </tbody>
        </table></div>
    <?php endif; ?>
</section>
<?php include __DIR__ . '/../includes/foot.php'; ?>
