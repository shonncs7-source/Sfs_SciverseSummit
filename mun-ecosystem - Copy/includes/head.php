<?php
require_once __DIR__ . '/../config.php';

if (!isset($user)) $user = current_user();
if (!isset($pageTitle)) $pageTitle = SITE_NAME;
if (!isset($active)) $active = '';

$dir = trim(dirname($_SERVER['SCRIPT_NAME'] ?? ''), '/\\');
$sub = ($dir === '' || $dir === '.') ? '' : str_repeat('../', count(array_filter(preg_split('#[\\\\/]#', $dir))));
$s = $sub;
$GLOBALS['sub'] = $sub;
$GLOBALS['s'] = $s;

function nav_for(array $u, int $cid = 0): array {
    $s = $GLOBALS['sub'] ?? $GLOBALS['s'] ?? '';
    $qs = $cid ? '?committee_id=' . $cid : '';
    $nav = [];
    if ($u['role'] === 'admin') {
        $nav = [
            ['key' => 'dashboard', 'href' => $s . 'dashboard.php', 'label' => 'Dashboard', 'icon' => 'home'],
            ['key' => 'secretariat', 'href' => $s . 'admin/secretariat.php', 'label' => 'Secretariat Desk', 'icon' => 'monitor'],
            ['key' => 'committees', 'href' => $s . 'admin/committees.php', 'label' => 'Committees', 'icon' => 'grid'],
            ['key' => 'users', 'href' => $s . 'admin/users.php', 'label' => 'Users', 'icon' => 'users'],
            ['key' => 'backup', 'href' => $s . 'admin/backup.php', 'label' => 'Backup', 'icon' => 'download'],
            ['sep' => true],
            ['key' => 'floor', 'href' => $s . 'chair/floor.php' . $qs, 'label' => 'Command Center', 'icon' => 'zap'],
            ['key' => 'motions', 'href' => $s . 'chair/motions.php' . $qs, 'label' => 'Procedure & Motions', 'icon' => 'megaphone'],
            ['key' => 'delegates', 'href' => $s . 'chair/delegates.php' . $qs, 'label' => 'Allocations', 'icon' => 'database'],
            ['key' => 'gsl', 'href' => $s . 'chair/gsl.php' . $qs, 'label' => 'Speakers List', 'icon' => 'megaphone'],
            ['key' => 'placards', 'href' => $s . 'chair/placards.php' . $qs, 'label' => 'Placard Inbox', 'icon' => 'flag'],
            ['key' => 'resolutions', 'href' => $s . 'chair/resolutions.php' . $qs, 'label' => 'Resolutions', 'icon' => 'file'],
            ['key' => 'analytics', 'href' => $s . 'chair/analytics.php' . $qs, 'label' => 'Awards & Analytics', 'icon' => 'award'],
            ['key' => 'grading', 'href' => $s . 'chair/grading.php' . $qs, 'label' => 'Grading', 'icon' => 'award'],
        ];
    } elseif ($u['role'] === 'chair') {
        $nav = [
            ['key' => 'floor', 'href' => $s . 'chair/floor.php' . $qs, 'label' => 'Command Center', 'icon' => 'zap'],
            ['key' => 'placards', 'href' => $s . 'chair/placards.php' . $qs, 'label' => 'Placards', 'icon' => 'flag'],
            ['key' => 'gsl', 'href' => $s . 'chair/gsl.php' . $qs, 'label' => 'Speakers', 'icon' => 'megaphone'],
            ['key' => 'motions', 'href' => $s . 'chair/motions.php' . $qs, 'label' => 'Procedure', 'icon' => 'sliders'],
            ['key' => 'resolutions', 'href' => $s . 'chair/resolutions.php' . $qs, 'label' => 'Resolutions', 'icon' => 'file'],
            ['sep' => true],
            ['key' => 'delegates', 'href' => $s . 'chair/delegates.php' . $qs, 'label' => 'Delegates', 'icon' => 'users'],
            ['key' => 'analytics', 'href' => $s . 'chair/analytics.php' . $qs, 'label' => 'Awards', 'icon' => 'award'],
            ['key' => 'grading', 'href' => $s . 'chair/grading.php' . $qs, 'label' => 'Grading', 'icon' => 'edit'],
            ['key' => 'dashboard', 'href' => $s . 'dashboard.php', 'label' => 'Overview', 'icon' => 'home'],
        ];
    } else {
        $nav = [
            ['key' => 'dashboard', 'href' => $s . 'dashboard.php', 'label' => 'Dashboard', 'icon' => 'home'],
            ['key' => 'committee', 'href' => $s . 'delegate/committee.php', 'label' => 'My Committee', 'icon' => 'grid'],
            ['key' => 'placard', 'href' => $s . 'delegate/placard.php', 'label' => 'Raise Placard', 'icon' => 'flag'],
            ['key' => 'motions', 'href' => $s . 'delegate/motions.php', 'label' => 'Motions', 'icon' => 'megaphone'],
            ['key' => 'resolutions', 'href' => $s . 'delegate/resolutions.php', 'label' => 'Resolutions', 'icon' => 'file'],
            ['key' => 'blocks', 'href' => $s . 'delegate/blocks.php', 'label' => 'Blocks & Alliances', 'icon' => 'layers'],
            ['key' => 'speakers', 'href' => $s . 'delegate/speakers.php', 'label' => 'Speakers List', 'icon' => 'megaphone'],
            ['key' => 'press', 'href' => $s . 'delegate/press.php', 'label' => 'Press & Crisis', 'icon' => 'message'],
            ['key' => 'grades', 'href' => $s . 'delegate/grades.php', 'label' => 'My Grades', 'icon' => 'award'],
        ];
    }
    return $nav;
}

$cid = isset($cid) ? $cid : 0;
$nav = nav_for($user, (int)$cid);
$badge = unread_count($user['id']);
$roleLabel = $user['role'] === 'admin' ? 'Administrator' : ($user['role'] === 'chair' ? 'Committee Chair' : 'Delegate');
$roleTone = $user['role'] === 'admin' ? 'tone-gold' : ($user['role'] === 'chair' ? 'tone-violet' : 'tone-cyan');
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title><?= e($pageTitle) ?> · <?= e(SITE_NAME) ?></title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Cormorant+Garamond:wght@500;600;700&family=Manrope:wght@500;600;700;800&display=swap" rel="stylesheet">
<link rel="stylesheet" href="<?= $sub ?>assets/css/style.css">
<meta name="csrf-token" content="<?= e(csrf_token()) ?>">
<link rel="manifest" href="<?= $sub ?>manifest.webmanifest">
<meta name="theme-color" content="#07131c">
</head>
<body<?php
  $bodyBits = [];
  if (!empty($user['id'])) $bodyBits[] = 'data-uid="' . (int)$user['id'] . '"';
  if (!empty($cid)) $bodyBits[] = 'data-committee="' . (int)$cid . '"';
  elseif (!empty($user['committee_id'])) $bodyBits[] = 'data-committee="' . (int)$user['committee_id'] . '"';
  if (!empty($user['role'])) $bodyBits[] = 'data-live-role="' . e($user['role'] === 'admin' ? 'chair' : $user['role']) . '"';
  echo $bodyBits ? ' ' . implode(' ', $bodyBits) : '';
?>>
<div class="aurora" aria-hidden="true"><span class="blob b1"></span><span class="blob b2"></span><span class="blob b3"></span></div>

<aside class="sidebar" id="sidebar">
    <div class="brand">
        <div class="brand-mark"><?= icon('shield', 20) ?></div>
        <div class="brand-text"><strong>SciMUN</strong><span>Chamber <?= defined('APP_VERSION') ? APP_VERSION : '2026' ?></span></div>
    </div>
    <div class="side-user">
        <div class="avatar" data-letters><?= e(strtoupper(substr($user['full_name'], 0, 2))) ?></div>
        <div class="su-meta">
            <strong><?= e(explode(' ', $user['full_name'])[0]) ?></strong>
            <span class="<?= $roleTone ?>"><?= e($roleLabel) ?></span>
        </div>
    </div>
    <nav class="side-nav">
        <?php foreach ($nav as $item): ?>
            <?php if (!empty($item['sep'])): ?><div class="nav-sep"></div><?php continue; endif; ?>
            <a href="<?= e($item['href']) ?>" class="nav-item <?= $active === $item['key'] ? 'active' : '' ?>">
                <?= icon($item['icon']) ?>
                <span><?= e($item['label']) ?></span>
                <?php if ($item['key'] === 'placards' && $user['role'] !== 'delegate'): ?>
                    <em class="nav-count" data-placard-count></em>
                <?php elseif ($item['key'] === 'placard' && $user['role'] === 'delegate'): ?>
                    <em class="nav-count" data-placard-status></em>
                <?php endif; ?>
            </a>
        <?php endforeach; ?>
    </nav>
    <div class="side-foot">
        <a href="<?= $s ?>logout.php" class="nav-item logout"><?= icon('logout') ?> <span>Sign out</span></a>
    </div>
</aside>

<div class="main">
    <header class="topbar">
        <button class="icon-btn menu-btn" data-menu-toggle aria-label="Menu"><?= icon('grid') ?></button>
        <div class="topbar-title"><h1><?= e($pageTitle) ?></h1></div>
        <div class="topbar-actions">
            <div class="topbar-clock" aria-hidden="true">
                <span class="tc-time" data-wall-clock>--:--:--</span>
                <span class="tc-date" data-wall-date></span>
            </div>
            <a href="<?= $s ?>notifications.php" class="icon-btn" aria-label="Notifications">
                <?= icon('bell') ?>
                <?php if ($badge): ?><span class="badge-dot"><?= min($badge, 99) ?></span><?php endif; ?>
            </a>
            <a href="<?= $s ?>profile.php" class="avatar sm" data-letters title="<?= e($user['full_name']) ?>"><?= e(strtoupper(substr($user['full_name'], 0, 2))) ?></a>
        </div>
    </header>

    <?php foreach (get_flashes() as $f): ?>
        <div class="toast toast-<?= e($f['type']) ?>">
            <?= icon($f['type'] === 'success' ? 'check' : 'x', 16) ?>
            <span><?= e($f['msg']) ?></span>
            <button class="toast-x" data-toast-x>×</button>
        </div>
    <?php endforeach; ?>

    <main class="content">
