<?php
require_once __DIR__ . '/../config.php';
$user = require_login();
if (!is_admin($user)) redirect('../dashboard.php');
$sub = '../';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $act = $_POST['act'] ?? '';
    $uid = (int)($_POST['user_id'] ?? 0);
    $target = get_user($uid);
    if ($target && $uid !== (int)$user['id']) {
        if ($act === 'role') {
            $role = $_POST['role'] ?? '';
            if (in_array($role, ['admin', 'chair', 'delegate'], true)) {
                db()->prepare('UPDATE users SET role=? WHERE id=?')->execute([$role, $uid]);
                if ($role === 'chair') {
                    db()->prepare('UPDATE users SET allocation_status=? WHERE id=? AND role=?')->execute(['unassigned', $uid, 'chair']);
                }
                set_flash('success', $target['full_name'] . ' is now ' . $role . '.');
            }
        } elseif ($act === 'delete') {
            db()->prepare('DELETE FROM block_members WHERE delegate_id=?')->execute([$uid]);
            db()->prepare('DELETE FROM grades WHERE delegate_id=?')->execute([$uid]);
            db()->prepare('DELETE FROM votes WHERE delegate_id=?')->execute([$uid]);
            db()->prepare('DELETE FROM notifications WHERE user_id=?')->execute([$uid]);
            db()->prepare('DELETE FROM users WHERE id=?')->execute([$uid]);
            set_flash('info', 'User deleted.');
        }
    }
    redirect('users.php');
}

$pageTitle = 'Users';
$active = 'users';
include __DIR__ . '/../includes/head.php';

$q = trim($_GET['q'] ?? '');
if ($q) {
    $st = db()->prepare("SELECT * FROM users WHERE full_name LIKE ? OR email LIKE ? ORDER BY role, full_name");
    $st->execute(['%' . $q . '%', '%' . $q . '%']);
    $users = $st->fetchAll();
} else {
    $users = db()->query('SELECT * FROM users ORDER BY role, full_name')->fetchAll();
}
$roleCounts = ['delegate' => 0, 'chair' => 0, 'admin' => 0];
foreach ($users as $u) $roleCounts[$u['role']]++;
?>
<form method="get" class="row-gap" style="margin-bottom:16px">
    <input type="search" name="q" placeholder="Search name or email…" value="<?= e($q) ?>" class="grow">
    <button class="btn btn-ghost" type="submit"><?= icon('refresh', 15) ?> Search</button>
</form>

<section class="card">
    <h3 class="card-title"><?= icon('users') ?> All users <span class="chip"><?= count($users) ?></span></h3>
    <div class="table-wrap"><table class="table">
        <thead><tr><th>User</th><th>Role</th><th>Committee</th><th>Country</th><th class="right">Manage</th></tr></thead>
        <tbody>
        <?php foreach ($users as $u): ?>
            <tr>
                <td>
                    <div class="cell-user">
                        <span class="avatar sm" data-letters><?= e(strtoupper(substr($u['full_name'], 0, 2))) ?></span>
                        <div><strong><?= e($u['full_name']) ?></strong><small class="muted d-block"><?= e($u['email']) ?></small></div>
                    </div>
                </td>
                <td><span class="chip chip-<?= $u['role'] === 'admin' ? 'gold' : ($u['role'] === 'chair' ? 'violet' : 'cyan') ?>"><?= e($u['role']) ?></span></td>
                <td><?= e(committee_name($u['committee_id'])) ?></td>
                <td><?= e($u['country'] ?: '—') ?></td>
                <td>
                    <?php if ((int)$u['id'] !== (int)$user['id']): ?>
                        <details class="edit-details">
                            <summary class="btn btn-ghost btn-sm"><?= icon('sliders', 13) ?> Manage</summary>
                            <form method="post" class="edit-pop">
                                <input type="hidden" name="user_id" value="<?= $u['id'] ?>">
                                <div class="field">
                                    <label>Role</label>
                                    <select name="role">
                                        <?php foreach (['delegate', 'chair', 'admin'] as $r): ?>
                                            <option value="<?= $r ?>" <?= $u['role'] === $r ? 'selected' : '' ?>><?= e(ucfirst($r)) ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <button class="btn btn-primary btn-sm btn-block" type="submit" name="act" value="role"><?= icon('check', 13) ?> Set role</button>
                                <button class="btn btn-danger btn-sm btn-block" type="submit" name="act" value="delete" onclick="return confirm('Delete <?= e($u['full_name']) ?>? This cannot be undone.')"><?= icon('x', 13) ?> Delete</button>
                            </form>
                        </details>
                    <?php endif; ?>
                </td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table></div>
</section>
<?php include __DIR__ . '/../includes/foot.php'; ?>
