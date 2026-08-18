<?php
require_once __DIR__ . '/config.php';
$user = require_login();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $act = $_POST['act'] ?? '';
    if ($act === 'info') {
        $name = trim($_POST['full_name'] ?? '');
        $country = trim($_POST['country'] ?? '');
        if (mb_strlen($name) >= 3) {
            db()->prepare('UPDATE users SET full_name = ?, country = ? WHERE id = ?')->execute([$name, $country, $user['id']]);
            set_flash('success', 'Profile updated.');
        } else {
            set_flash('error', 'Name is too short.');
        }
    } elseif ($act === 'password') {
        $old = $_POST['old'] ?? '';
        $np = $_POST['new'] ?? '';
        $np2 = $_POST['new2'] ?? '';
        if (!password_verify($old, $user['password'])) set_flash('error', 'Current password is incorrect.');
        elseif (strlen($np) < 6) set_flash('error', 'New password must be at least 6 characters.');
        elseif ($np !== $np2) set_flash('error', 'Passwords do not match.');
        else {
            db()->prepare('UPDATE users SET password = ? WHERE id = ?')->execute([password_hash($np, PASSWORD_DEFAULT), $user['id']]);
            set_flash('success', 'Password changed.');
        }
    }
    redirect('profile.php');
}

$pageTitle = 'My Profile';
$active = '';
$sub = '';
include __DIR__ . '/includes/head.php';
?>
<div class="profile-layout">
    <section class="card profile-hero">
        <div class="avatar big" data-letters><?= e(strtoupper(substr($user['full_name'], 0, 2))) ?></div>
        <h2><?= e($user['full_name']) ?></h2>
        <p class="muted"><?= e($user['email']) ?> · @<?= e($user['username']) ?></p>
        <div class="chip-group center">
            <span class="chip chip-<?= $user['role'] === 'admin' ? 'gold' : ($user['role'] === 'chair' ? 'violet' : 'cyan') ?>"><?= e(ucfirst($user['role'])) ?></span>
            <?php if (is_delegate($user)): ?>
                <span class="chip"><?= e($user['allocation_status'] === 'unassigned' ? 'No committee yet' : $user['country'] . ' · ' . committee_name($user['committee_id'])) ?></span>
            <?php endif; ?>
        </div>
    </section>

    <div class="dash-grid">
        <section class="card">
            <h3 class="card-title"><?= icon('users') ?> Profile details</h3>
            <form method="post" class="stack">
                <input type="hidden" name="act" value="info">
                <div class="field"><label>Full name</label><input type="text" name="full_name" value="<?= e($user['full_name']) ?>" required></div>
                <?php if (is_delegate($user)): ?>
                    <div class="field">
                        <label>Country (in committee)</label>
                        <select name="country">
                            <option value="<?= e($user['country']) ?>"><?= e($user['country'] ?: '— keep current —') ?></option>
                            <?php foreach (COUNTRIES as $c): ?><option value="<?= e($c) ?>"><?= e($c) ?></option><?php endforeach; ?>
                        </select>
                    </div>
                <?php endif; ?>
                <button class="btn btn-primary" type="submit"><?= icon('check', 15) ?> Save changes</button>
            </form>
        </section>
        <section class="card">
            <h3 class="card-title"><?= icon('shield') ?> Change password</h3>
            <form method="post" class="stack">
                <input type="hidden" name="act" value="password">
                <div class="field"><label>Current password</label><input type="password" name="old" required></div>
                <div class="field"><label>New password</label><input type="password" name="new" required minlength="6"></div>
                <div class="field"><label>Repeat new password</label><input type="password" name="new2" required></div>
                <button class="btn btn-ghost" type="submit"><?= icon('refresh', 15) ?> Update password</button>
            </form>
        </section>
    </div>
</div>
<?php include __DIR__ . '/includes/foot.php'; ?>
