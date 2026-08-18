<?php
require_once __DIR__ . '/../includes/chair_comm.php';
$user = require_login();
if (!is_chair($user)) redirect('../dashboard.php');
$sub = '../';
[$committee, $cid, $chairComms] = resolve_chair_committee($user);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $act = $_POST['act'] ?? '';

    if ($act === 'allocate') {
        $did = (int)$_POST['delegate_id'];
        $toCid = (int)($_POST['to_committee'] ?? 0);
        $country = trim($_POST['country'] ?? '');
        $delegate = get_user($did);
        $target = get_committee($toCid);
        if ($delegate && $delegate['role'] === 'delegate' && $target) {
            if ($country === '') $country = $delegate['country'] ?: (COUNTRIES[array_rand(COUNTRIES)]);
            db()->prepare('UPDATE users SET mun_type=?, committee_id=?, country=?, allocation_status=?, allocation_locked=1, allocated_by=?, allocated_at=? WHERE id=?')
                ->execute([$target['type'], $toCid, $country, 'allocated', $user['id'], now(), $did]);
            db()->prepare('INSERT INTO allocations (delegate_id, committee_id, country, method, allocated_by, created_at) VALUES (?,?,?,?,?,?)')
                ->execute([$did, $toCid, $country, 'chair', $user['id'], now()]);
            notify_user($did, 'alloc', 'You have been allocated to ' . $target['name'] . ' as ' . $country . '.', '../delegate/committee.php');
            set_flash('success', $delegate['full_name'] . ' allocated to ' . $target['name'] . ' (' . $country . ').');
        } else set_flash('error', 'Could not allocate. Check the delegate and committee.');
    } elseif ($act === 'import') {
        $toCid = (int)$_POST['committee_id'];
        $target = get_committee($toCid);
        $raw = trim($_POST['pasted'] ?? '');
        $upload = $_FILES['file']['tmp_name'] ?? null;
        if ($upload && is_uploaded_file($upload)) $raw .= "\n" . file_get_contents($upload);
        $lines = preg_split('/\r?\n/', $raw);
        $created = 0; $assigned = 0; $failed = 0; $results = [];
        foreach ($lines as $line) {
            $line = trim($line);
            if ($line === '') continue;
            $parts = str_getcsv($line);
            $name = trim($parts[0] ?? '');
            $email = strtolower(trim($parts[1] ?? ''));
            $country = trim($parts[2] ?? '');
            $commName = trim($parts[3] ?? '');
            if ($name === '' || $email === '') { $failed++; continue; }
            if ($country === '') $country = COUNTRIES[array_rand(COUNTRIES)];
            $c = $target;
            if ($commName !== '') {
                $st = db()->prepare('SELECT * FROM committees WHERE LOWER(name)=LOWER(?)');
                $st->execute([$commName]);
                $c = $st->fetch() ?: $target;
            }
            if (!$c) { $failed++; continue; }
            $st = db()->prepare('SELECT * FROM users WHERE email=?');
            $st->execute([$email]);
            $existing = $st->fetch();
            if ($existing) {
                db()->prepare('UPDATE users SET committee_id=?, country=?, mun_type=?, allocation_status=?, allocation_locked=1, allocated_by=?, allocated_at=? WHERE id=?')
                    ->execute([$c['id'], $country, $c['type'], 'import', $user['id'], now(), $existing['id']]);
                db()->prepare('INSERT INTO allocations (delegate_id, committee_id, country, method, allocated_by, created_at) VALUES (?,?,?,?,?,?)')
                    ->execute([$existing['id'], $c['id'], $country, 'import', $user['id'], now()]);
                $assigned++;
                $results[] = [$existing['full_name'], $email, 'Existing (re-assigned)', '-'];
            } else {
                $pass = default_password_for($name);
                $uname = strtolower(preg_replace('/[^A-Za-z0-9]/', '', explode('@', $email)[0])) . mt_rand(10, 99);
                db()->prepare('INSERT INTO users (role, full_name, email, username, password, mun_type, committee_id, country, allocation_status, allocation_locked, allocated_by, allocated_at, created_at) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?)')
                    ->execute(['delegate', $name, $email, $uname, password_hash($pass, PASSWORD_DEFAULT), $c['type'], $c['id'], $country, 'import', 1, $user['id'], now(), now()]);
                $newId = (int)db()->lastInsertId();
                db()->prepare('INSERT INTO allocations (delegate_id, committee_id, country, method, allocated_by, created_at) VALUES (?,?,?,?,?,?)')
                    ->execute([$newId, $c['id'], $country, 'import', $user['id'], now()]);
                $created++;
                $results[] = [$name, $email, $country . ' · ' . $c['name'], $pass];
            }
        }
        $_SESSION['import_results'] = $results;
        $_SESSION['import_summary'] = [$created, $assigned, $failed];
        set_flash('success', "Import complete — $created created, $assigned re-assigned, $failed skipped.");
        redirect('delegates.php?committee_id=' . $toCid);
    } elseif ($act === 'unassign') {
        $did = (int)$_POST['delegate_id'];
        db()->prepare('UPDATE users SET allocation_status=?, committee_id=?, country=? WHERE id=? AND role=?')->execute(['unassigned', null, null, $did, 'delegate']);
        set_flash('info', 'Delegate returned to the unassigned pool.');
    }
    redirect('delegates.php?committee_id=' . ($_POST['committee_id'] ?? $cid));
}

$pageTitle = 'Delegates & Allocations';
$active = 'delegates';
include __DIR__ . '/../includes/head.php';
render_comm_switcher($cid, $chairComms);

$assigned = $cid ? delegates_in_committee($cid) : [];
$unassigned = unassigned_delegates();
$allComms = db()->query('SELECT * FROM committees ORDER BY type, name')->fetchAll();
$importResults = $_SESSION['import_results'] ?? null;
$importSummary = $_SESSION['import_summary'] ?? null;
unset($_SESSION['import_results'], $_SESSION['import_summary']);
?>
<?php if (!$committee): ?>
    <div class="card"><p class="muted">No committee selected or assigned to you. <?= is_admin($user) ? 'Create one in <a href="../admin/committees.php">Committees</a>.' : 'Ask the admin to assign a committee.' ?></p></div>
<?php else: ?>
<?php if ($importResults !== null): ?>
    <section class="card">
        <h3 class="card-title"><?= icon('check') ?> Import results</h3>
        <p class="muted"><?= $importSummary[0] ?> created · <?= $importSummary[1] ?> re-assigned · <?= $importSummary[2] ?> skipped. Share the temporary passwords below.</p>
        <div class="table-wrap"><table class="table">
            <thead><tr><th>Name</th><th>Email</th><th>Placement</th><th>Temp password</th></tr></thead>
            <tbody>
            <?php foreach ($importResults as $r): ?>
                <tr><td><?= e($r[0]) ?></td><td><?= e($r[1]) ?></td><td><?= e($r[2]) ?></td><td><code><?= e($r[3]) ?></code></td></tr>
            <?php endforeach; ?>
            </tbody>
        </table></div>
    </section>
<?php endif; ?>

<div class="dash-grid">
    <section class="card">
        <h3 class="card-title"><?= icon('database') ?> Assign a delegate</h3>
        <form method="post" class="stack">
            <input type="hidden" name="act" value="allocate">
            <input type="hidden" name="committee_id" value="<?= $cid ?>">
            <div class="field">
                <label>Delegate</label>
                <select name="delegate_id" required>
                    <option value="">— choose —</option>
                    <?php foreach (array_merge($assigned, $unassigned) as $d): ?>
                        <option value="<?= $d['id'] ?>"><?= e($d['full_name']) ?> <?= $d['allocation_status'] === 'unassigned' ? '(unassigned)' : '(' . e($d['country']) . ')' ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="field">
                <label>Committee</label>
                <select name="to_committee" onchange="var c=this.options[this.selectedIndex];document.getElementById('imp_committee').value=c.value" required>
                    <option value="">— choose —</option>
                    <?php foreach ($allComms as $c): ?>
                        <option value="<?= $c['id'] ?>"><?= e($c['name']) ?> (<?= e($c['type']) ?>)</option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="field">
                <label>Country</label>
                <select name="country" id="alloc_country">
                    <option value="">— assign a country —</option>
                    <?php foreach (COUNTRIES as $c): ?><option value="<?= e($c) ?>"><?= e($c) ?></option><?php endforeach; ?>
                </select>
            </div>
            <button class="btn btn-primary btn-block" type="submit"><?= icon('check', 15) ?> Allocate delegate</button>
        </form>
    </section>

    <section class="card">
        <h3 class="card-title"><?= icon('file') ?> Import delegates <span class="chip">CSV · TXT</span></h3>
        <form method="post" enctype="multipart/form-data" class="stack">
            <input type="hidden" name="act" value="import">
            <input type="hidden" name="committee_id" value="<?= $cid ?>" id="imp_committee">
            <div class="field">
                <label>Paste list <span class="muted">or upload a file below</span></label>
                <textarea name="pasted" rows="5" placeholder="Full Name,email,Country,Committee&#10;Aarav Mehta,aarav@demo.com,India,Physics&#10;Zara Khan,zara@demo.com,France,UNESCO"></textarea>
            </div>
            <div class="field">
                <label>Upload CSV / TXT</label>
                <input type="file" name="file" accept=".csv,.txt">
            </div>
            <p class="form-hint">One delegate per line: <code>Name,email,Country</code> or <code>Name,email,Country,Committee</code>. New delegates get password <code>name+2026</code>.</p>
            <button class="btn btn-primary btn-block" type="submit"><?= icon('upload', 15) ?> Import delegates</button>
        </form>
    </section>
</div>

<section class="card">
    <h3 class="card-title"><?= icon('users') ?> Delegates in <?= e($committee['name']) ?></h3>
    <?php if (!$assigned): ?>
        <p class="muted">No delegates allocated to this committee yet. Assign them above or use the importer.</p>
    <?php else: ?>
        <div class="table-wrap"><table class="table">
            <thead><tr><th>Delegate</th><th>Country</th><th>Email</th><th>Allocation</th><th></th></tr></thead>
            <tbody>
            <?php foreach ($assigned as $d): ?>
                <tr>
                    <td><strong><?= e($d['full_name']) ?></strong></td>
                    <td><?= e($d['country']) ?></td>
                    <td class="muted"><?= e($d['email']) ?></td>
                    <td><span class="chip chip-cyan"><?= e(ucfirst($d['allocation_status'])) ?></span></td>
                    <td>
                        <form method="post" class="inline-form" onsubmit="return confirm('Return <?= e($d['full_name']) ?> to the unassigned pool?')">
                            <input type="hidden" name="act" value="unassign">
                            <input type="hidden" name="delegate_id" value="<?= $d['id'] ?>">
                            <input type="hidden" name="committee_id" value="<?= $cid ?>">
                            <button class="btn btn-danger btn-sm"><?= icon('x', 13) ?> Unassign</button>
                        </form>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table></div>
    <?php endif; ?>
</section>
<?php endif; ?>
<?php include __DIR__ . '/../includes/foot.php'; ?>
