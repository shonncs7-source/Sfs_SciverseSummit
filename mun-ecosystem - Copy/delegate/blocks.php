<?php
require_once __DIR__ . '/../config.php';
$user = require_login();
if (!is_delegate($user)) redirect('../dashboard.php');
$sub = '../';

if ($user['allocation_status'] === 'unassigned') {
    set_flash('info', 'Join a committee before forming blocks.');
    redirect('committee.php');
}
$cid = $user['committee_id'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $act = $_POST['act'] ?? '';
    if ($act === 'create') {
        $name = trim($_POST['name'] ?? '');
        $desc = trim($_POST['description'] ?? '');
        if (mb_strlen($name) < 3) set_flash('error', 'Block name needs at least 3 characters.');
        else {
            $code = strtoupper(substr(md5(uniqid('', true)), 0, 6));
            db()->prepare('INSERT INTO blocks (committee_id, founder_id, name, code, description, created_at) VALUES (?,?,?,?,?,?)')
                ->execute([$cid, $user['id'], $name, $code, $desc, now()]);
            $bid = (int)db()->lastInsertId();
            db()->prepare('INSERT INTO block_members (block_id, delegate_id, role, joined_at) VALUES (?,?,?,?)')->execute([$bid, $user['id'], 'leader', now()]);
            set_flash('success', 'Block "' . $name . '" created! Share the code ' . $code . ' with allies.');
        }
    } elseif ($act === 'join') {
        $code = strtoupper(trim($_POST['code'] ?? ''));
        $st = db()->prepare('SELECT * FROM blocks WHERE code=? AND committee_id=?');
        $st->execute([$code, $cid]);
        $b = $st->fetch();
        if (!$b) set_flash('error', 'No block found with that code.');
        else {
            $st = db()->prepare('SELECT id FROM block_members WHERE block_id=? AND delegate_id=?');
            $st->execute([$b['id'], $user['id']]);
            if ($st->fetch()) set_flash('info', 'You are already in that block.');
            else {
                db()->prepare('INSERT INTO block_members (block_id, delegate_id, role, joined_at) VALUES (?,?,?,?)')->execute([$b['id'], $user['id'], 'member', now()]);
                notify_user($b['founder_id'], 'block', $user['full_name'] . ' joined your block "' . $b['name'] . '".', '../delegate/blocks.php');
                set_flash('success', 'You joined "' . $b['name'] . '".');
            }
        }
    } elseif ($act === 'leave') {
        $bid = (int)$_POST['block_id'];
        db()->prepare('DELETE FROM block_members WHERE block_id=? AND delegate_id=? AND role != ?')->execute([$bid, $user['id'], 'leader']);
        db()->prepare('DELETE FROM block_members WHERE block_id=? AND delegate_id=?')->execute([$bid, $user['id']]);
        set_flash('success', 'You left the block.');
    } elseif ($act === 'remove_member') {
        $bid = (int)$_POST['block_id']; $mid = (int)$_POST['member_id'];
        $st = db()->prepare("SELECT id FROM block_members WHERE block_id=? AND delegate_id=? AND role='leader'");
        $st->execute([$bid, $user['id']]);
        if ($st->fetch()) {
            db()->prepare('DELETE FROM block_members WHERE block_id=? AND delegate_id=? AND role != ?')->execute([$bid, $mid, 'leader']);
            set_flash('success', 'Member removed.');
        }
    } elseif ($act === 'delete') {
        $bid = (int)$_POST['block_id'];
        $st = db()->prepare("SELECT id FROM block_members WHERE block_id=? AND delegate_id=? AND role='leader'");
        $st->execute([$bid, $user['id']]);
        if ($st->fetch()) {
            db()->prepare('DELETE FROM block_members WHERE block_id=?')->execute([$bid]);
            db()->prepare('DELETE FROM blocks WHERE id=?')->execute([$bid]);
            set_flash('success', 'Block deleted.');
        }
    }
    redirect('blocks.php');
}

$pageTitle = 'Blocks & Alliances';
$active = 'blocks';
include __DIR__ . '/../includes/head.php';

$blocks = db()->prepare('SELECT * FROM blocks WHERE committee_id=? ORDER BY created_at DESC');
$blocks->execute([$cid]);
$all = $blocks->fetchAll();

$myIds = [];
$st = db()->prepare('SELECT block_id, role FROM block_members WHERE delegate_id=?');
$st->execute([$user['id']]);
foreach ($st->fetchAll() as $m) $myIds[$m['block_id']] = $m['role'];

function member_list(int $bid): array {
    $st = db()->prepare('SELECT m.delegate_id, m.role, u.full_name, u.country FROM block_members m JOIN users u ON u.id=m.delegate_id WHERE m.block_id=? ORDER BY m.joined_at');
    $st->execute([$bid]);
    return $st->fetchAll();
}
?>
<div class="dash-grid">
    <section class="card">
        <h3 class="card-title"><?= icon('layers') ?> Create a block</h3>
        <form method="post" class="stack">
            <input type="hidden" name="act" value="create">
            <div class="field"><label>Block / alliance name</label><input type="text" name="name" placeholder="e.g. The Quantum Pact" required></div>
            <div class="field"><label>Mission statement <span class="muted">(optional)</span></label><textarea name="description" rows="3" placeholder="What does your bloc stand for?"></textarea></div>
            <button class="btn btn-primary btn-block" type="submit"><?= icon('plus', 16) ?> Found my block</button>
        </form>
        <hr>
        <h3 class="card-title"><?= icon('bookmark') ?> Join by code</h3>
        <form method="post" class="stack">
            <input type="hidden" name="act" value="join">
            <div class="field"><label>Block code</label><input type="text" name="code" placeholder="e.g. A1B2C3" maxlength="8" required></div>
            <button class="btn btn-ghost btn-block" type="submit"><?= icon('check', 15) ?> Join block</button>
        </form>
    </section>

    <section class="card" style="grid-column: span 2">
        <h3 class="card-title"><?= icon('users') ?> Blocks in <?= e(committee_name($cid)) ?></h3>
        <?php if (!$all): ?>
            <p class="muted">No blocks formed yet. Be the first to found an alliance!</p>
        <?php else: ?>
            <div class="block-grid">
                <?php foreach ($all as $b): ?>
                    <?php $members = member_list($b['id']); $founder = get_user($b['founder_id']); $myRole = $myIds[$b['id']] ?? null; ?>
                    <div class="block-card <?= $myRole ? 'mine' : '' ?>">
                        <div class="block-head">
                            <div class="comm-ico"><?= icon('shield') ?></div>
                            <div>
                                <strong><?= e($b['name']) ?></strong>
                                <span class="muted small">founded by <?= e($founder['full_name'] ?? '?') ?></span>
                            </div>
                            <?php if ($myRole): ?><span class="chip chip-<?= $myRole === 'leader' ? 'gold' : 'cyan' ?>"><?= e(ucfirst($myRole)) ?></span><?php endif; ?>
                        </div>
                        <?php if ($b['description']): ?><p class="muted small"><?= e($b['description']) ?></p><?php endif; ?>
                        <div class="block-members">
                            <?php foreach ($members as $m): ?>
                                <div class="b-member">
                                    <span class="avatar xs" data-letters><?= e(strtoupper(substr($m['full_name'], 0, 2))) ?></span>
                                    <span><?= e($m['full_name']) ?> <small class="muted"><?= e($m['country']) ?></small><?= $m['role'] === 'leader' ? ' <span class="star">★</span>' : '' ?></span>
                                    <?php if ($myRole === 'leader' && $m['role'] !== 'leader'): ?>
                                        <form method="post" class="inline-form">
                                            <input type="hidden" name="act" value="remove_member">
                                            <input type="hidden" name="block_id" value="<?= $b['id'] ?>">
                                            <input type="hidden" name="member_id" value="<?= $m['delegate_id'] ?>">
                                            <button class="icon-btn danger" title="Remove member"><?= icon('x') ?></button>
                                        </form>
                                    <?php endif; ?>
                                </div>
                            <?php endforeach; ?>
                        </div>
                        <div class="block-foot">
                            <span class="chip chip-violet"><?= icon('bookmark', 12) ?> Code: <?= e($b['code']) ?></span>
                            <div class="row-gap">
                                <button class="btn btn-ghost btn-sm" data-copy="<?= e($b['code']) ?>"><?= icon('check', 13) ?> Copy code</button>
                                <?php if ($myRole === 'leader'): ?>
                                    <form method="post" class="inline-form" onsubmit="return confirm('Delete this block and all its members?')">
                                        <input type="hidden" name="act" value="delete"><input type="hidden" name="block_id" value="<?= $b['id'] ?>">
                                        <button class="btn btn-danger btn-sm">Delete</button>
                                    </form>
                                <?php elseif ($myRole): ?>
                                    <form method="post" class="inline-form" onsubmit="return confirm('Leave this block?')">
                                        <input type="hidden" name="act" value="leave"><input type="hidden" name="block_id" value="<?= $b['id'] ?>">
                                        <button class="btn btn-danger btn-sm">Leave</button>
                                    </form>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </section>
</div>

<?php if ($all): ?>
<section class="card">
    <h3 class="card-title"><?= icon('layers') ?> Bloc graph</h3>
    <p class="muted small">Alliances in this committee — node size scales with membership.</p>
    <div class="bloc-graph">
        <?php
        $n = count($all);
        foreach ($all as $i => $b):
            $members = member_list((int)$b['id']);
            $angle = $n ? (360 / $n) * $i : 0;
            $rad = deg2rad($angle);
            $x = 50 + cos($rad) * 34;
            $y = 50 + sin($rad) * 34;
            $size = 56 + min(40, count($members) * 8);
        ?>
            <div class="bloc-node <?= isset($myIds[$b['id']]) ? 'mine' : '' ?>" style="left:<?= $x ?>%;top:<?= $y ?>%;width:<?= $size ?>px;height:<?= $size ?>px;margin-left:-<?= $size/2 ?>px;margin-top:-<?= $size/2 ?>px">
                <strong><?= e($b['name']) ?></strong>
                <span><?= count($members) ?></span>
            </div>
        <?php endforeach; ?>
        <div class="bloc-center"><?= e(committee_name($cid)) ?></div>
    </div>
</section>
<?php endif; ?>
<?php include __DIR__ . '/../includes/foot.php'; ?>
