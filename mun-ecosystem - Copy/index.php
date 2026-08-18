<?php
require_once __DIR__ . '/config.php';

if (!db_ready()) redirect('install.php');
if (current_user()) {
    $u = current_user();
    if (is_chair($u)) redirect('chair/floor.php');
    if (is_delegate($u)) redirect('dashboard.php');
    redirect('dashboard.php');
}

$error = null;
$gate = $_GET['as'] ?? 'chair'; // default to chair-friendly entry
if (!in_array($gate, ['chair', 'delegate'], true)) $gate = 'chair';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $action = $_POST['action'] ?? '';
    if ($action === 'login') {
        if (!login_allowed()) {
            $error = 'Too many login attempts. Wait 15 minutes and try again.';
        } else {
            $email = trim($_POST['email'] ?? '');
            $pass = $_POST['password'] ?? '';
            $st = db()->prepare('SELECT * FROM users WHERE email = ? OR username = ?');
            $st->execute([$email, $email]);
            $u = $st->fetch();
            if ($u && password_verify($pass, $u['password'])) {
                login_ok();
                $_SESSION['uid'] = (int)$u['id'];
                $first = explode(' ', $u['full_name'])[0];
                if ($u['role'] === 'chair' || $u['role'] === 'admin') {
                    set_flash('success', 'Welcome, Chair ' . $first . '. Opening your command center…');
                    redirect('chair/floor.php');
                }
                set_flash('success', 'Welcome back, ' . $first . '!');
                if ($u['role'] === 'delegate' && ($u['allocation_status'] ?? '') === 'unassigned') {
                    redirect('delegate/committee.php');
                }
                redirect('dashboard.php');
            }
            login_fail();
            $error = 'Invalid email or password. Try again, or use Chair quick start below.';
        }
    } elseif ($action === 'quick_chair') {
        // One-tap demo chair entry for conference kits
        $st = db()->prepare("SELECT * FROM users WHERE email = ? AND role IN ('chair','admin')");
        $st->execute(['chair@scimun.com']);
        $u = $st->fetch();
        if ($u && password_verify('chair123', $u['password'])) {
            login_ok();
            $_SESSION['uid'] = (int)$u['id'];
            set_flash('success', 'Signed in as Chair. You’re in the command center.');
            redirect('chair/floor.php');
        }
        $error = 'Demo chair account is missing. Run install / launch.bat first.';
    } elseif ($action === 'register') {
        $role = $_POST['role'] ?? 'chair';
        $fullName = trim($_POST['full_name'] ?? '');
        $email = strtolower(trim($_POST['email'] ?? ''));
        $pass = $_POST['password'] ?? '';
        $pass2 = $_POST['password2'] ?? '';

        if (!in_array($role, ['delegate', 'chair'], true)) $role = 'chair';
        if (mb_strlen($fullName) < 3) $error = 'Please enter your full name.';
        elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) $error = 'Please enter a valid email.';
        elseif (strlen($pass) < 8) $error = 'Password must be at least 8 characters.';
        elseif ($pass !== $pass2) $error = 'Passwords do not match.';
        else {
            $st = db()->prepare('SELECT id FROM users WHERE email = ?');
            $st->execute([$email]);
            if ($st->fetch()) {
                $error = 'An account with this email already exists. Sign in instead.';
            } else {
                $username = strtolower(preg_replace('/[^A-Za-z0-9]/', '', explode('@', $email)[0])) . mt_rand(10, 99);
                $st = db()->prepare('INSERT INTO users (role, full_name, email, username, password, created_at) VALUES (?,?,?,?,?,?)');
                $st->execute([$role, $fullName, $email, $username, password_hash($pass, PASSWORD_DEFAULT), now()]);
                login_ok();
                $_SESSION['uid'] = (int)db()->lastInsertId();
                set_flash('success', 'Account ready. Welcome to SciMUN!');
                if ($role === 'chair') redirect('chair/floor.php');
                redirect('delegate/committee.php');
            }
        }
    }
}
$tab = $_GET['tab'] ?? 'login';
$prefillEmail = $gate === 'chair' ? 'chair@scimun.com' : '';
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Chair sign-in · <?= e(SITE_NAME) ?></title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Cormorant+Garamond:wght@500;600;700&family=Manrope:wght@500;600;700;800&display=swap" rel="stylesheet">
<link rel="stylesheet" href="assets/css/style.css">
<meta name="csrf-token" content="<?= e(csrf_token()) ?>">
</head>
<body class="auth-body">
<div class="aurora" aria-hidden="true"><span class="blob b1"></span><span class="blob b2"></span><span class="blob b3"></span></div>

<div class="auth-wrap">
    <section class="auth-hero">
        <div class="brand brand-lg">
            <div class="brand-mark"><?= icon('shield', 22) ?></div>
            <div class="brand-text"><strong>SciMUN</strong><span>Chamber <?= APP_VERSION ?></span></div>
        </div>
        <h1><?= $gate === 'chair' ? 'Run the<br>chamber.' : 'Take the<br>floor.' ?></h1>
        <p><?= $gate === 'chair'
            ? 'Sign in once, land in Command Center — placards, timer, GSL, caucus and votes in one place.'
            : 'Raise placards, draft resolutions, second motions, and vote from your phone or laptop.' ?></p>
        <ul class="hero-points">
            <?php if ($gate === 'chair'): ?>
                <li><?= icon('zap') ?> Instant Command Center after login</li>
                <li><?= icon('flag') ?> Live placard queue &amp; recognize flash</li>
                <li><?= icon('monitor') ?> Projector / display mode</li>
                <li><?= icon('megaphone') ?> Procedure, motions &amp; voting</li>
            <?php else: ?>
                <li><?= icon('flag') ?> One-tap electronic placard</li>
                <li><?= icon('file') ?> Resolution studio &amp; co-draft</li>
                <li><?= icon('megaphone') ?> Motions &amp; speakers list</li>
                <li><?= icon('thumbs-up') ?> Live voting on your phone</li>
            <?php endif; ?>
        </ul>
    </section>

    <section class="auth-card">
        <div class="gate-pick" role="tablist" aria-label="Sign in as">
            <a class="gate-btn <?= $gate === 'chair' ? 'on' : '' ?>" href="?as=chair&tab=<?= e($tab) ?>"><?= icon('award', 16) ?> Chair</a>
            <a class="gate-btn <?= $gate === 'delegate' ? 'on' : '' ?>" href="?as=delegate&tab=<?= e($tab) ?>"><?= icon('flag', 16) ?> Delegate</a>
        </div>

        <div class="auth-tabs">
            <button class="auth-tab <?= $tab === 'login' ? 'active' : '' ?>" data-tab="login">Sign In</button>
            <button class="auth-tab <?= $tab === 'register' ? 'active' : '' ?>" data-tab="register">Create Account</button>
        </div>

        <?php if ($error): ?>
            <div class="toast toast-error"><?= icon('x', 16) ?><span><?= e($error) ?></span></div>
        <?php endif; ?>

        <form id="tab-login" method="post" class="auth-form <?= $tab === 'login' ? '' : 'hidden' ?>">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="login">
            <div class="field">
                <label>Email</label>
                <input type="text" name="email" required autofocus
                       placeholder="<?= $gate === 'chair' ? 'chair@scimun.com' : 'you@school.edu' ?>"
                       value="<?= e($_POST['email'] ?? $prefillEmail) ?>">
            </div>
            <div class="field">
                <label>Password</label>
                <input type="password" name="password" required placeholder="Your password"
                       value="<?= $gate === 'chair' && empty($_POST) ? 'chair123' : '' ?>">
            </div>
            <button class="btn btn-primary btn-block" type="submit">
                <?= icon($gate === 'chair' ? 'zap' : 'logout', 16) ?>
                <?= $gate === 'chair' ? 'Enter Command Center' : 'Enter as Delegate' ?>
            </button>
        </form>

        <?php if ($gate === 'chair' && $tab === 'login'): ?>
            <form method="post" class="quick-start">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="quick_chair">
                <button class="btn btn-ghost btn-block" type="submit"><?= icon('play', 15) ?> One-tap Chair demo</button>
                <p class="form-hint center">Uses <code>chair@scimun.com</code> · skips typing. Perfect for testing.</p>
            </form>
        <?php endif; ?>

        <form id="tab-register" method="post" class="auth-form <?= $tab === 'register' ? '' : 'hidden' ?>">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="register">
            <input type="hidden" name="role" value="<?= e($gate) ?>">
            <p class="form-hint" style="margin-top:0;margin-bottom:12px">Creating a <strong><?= e(ucfirst($gate)) ?></strong> account. Switch above to change.</p>
            <div class="field">
                <label>Full name</label>
                <input type="text" name="full_name" required placeholder="<?= $gate === 'chair' ? 'e.g. Sam Carter' : 'e.g. Maya Rodriguez' ?>">
            </div>
            <div class="field">
                <label>Email</label>
                <input type="email" name="email" required placeholder="you@school.edu">
            </div>
            <div class="grid-2">
                <div class="field">
                    <label>Password</label>
                    <input type="password" name="password" required placeholder="Min. 8 characters">
                </div>
                <div class="field">
                    <label>Confirm</label>
                    <input type="password" name="password2" required placeholder="Repeat">
                </div>
            </div>
            <button class="btn btn-primary btn-block" type="submit"><?= icon('plus', 16) ?> Create <?= e($gate) ?> account</button>
        </form>
    </section>
</div>

<script src="assets/js/app.js"></script>
</body>
</html>
