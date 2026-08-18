<?php
require_once __DIR__ . '/../includes/chair_comm.php';
$user = require_login();
if (!is_chair($user)) redirect('../dashboard.php');
$sub = '../';
[$committee, $cid, $chairComms] = resolve_chair_committee($user);

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $cid) {
    require_csrf();
    $act = $_POST['act'] ?? '';
    $rid = (int)($_POST['res_id'] ?? 0);
    $st = db()->prepare('SELECT * FROM resolutions WHERE id=? AND committee_id=?');
    $st->execute([$rid, $cid]);
    $res = $st->fetch();

    if ($act === 'amend_decide') {
        $aid = (int)($_POST['amend_id'] ?? 0);
        $decision = $_POST['decision'] === 'adopted' ? 'adopted' : 'rejected';
        $st = db()->prepare('SELECT * FROM amendments WHERE id=? AND committee_id=?');
        $st->execute([$aid, $cid]);
        $am = $st->fetch();
        if ($am && $am['status'] === 'proposed') {
            db()->prepare('UPDATE amendments SET status=?, decided_at=?, decided_by=? WHERE id=?')
                ->execute([$decision, now(), $user['id'], $aid]);
            notify_user((int)$am['delegate_id'], 'amendment', 'Your amendment was ' . $decision . '.', '../delegate/resolutions.php?view=' . (int)$am['resolution_id']);
            set_flash('success', 'Amendment ' . $decision . '.');
        }
        redirect('resolutions.php?committee_id=' . $cid);
    }

    if ($res) {
        if ($act === 'open_voting') {
            if ($res['status'] !== 'voting') {
                $mode = $_POST['vote_mode'] === 'roll_call' ? 'roll_call' : 'electronic';
                db()->prepare('UPDATE resolutions SET status=?, voted_at=?, vote_mode=? WHERE id=?')->execute(['voting', now(), $mode, $rid]);
                $st = db()->prepare("SELECT id FROM users WHERE role='delegate' AND committee_id=? AND allocation_status!='unassigned'");
                $st->execute([$cid]);
                foreach ($st->fetchAll() as $d) {
                    $link = $mode === 'electronic'
                        ? '../delegate/voting.php?res=' . $rid
                        : '../delegate/resolutions.php?view=' . $rid;
                    notify_user($d['id'], 'vote', 'Voting is now OPEN (' . str_replace('_', ' ', $mode) . ') on: ' . $res['title'], $link);
                }
                set_flash('success', 'Voting opened in ' . str_replace('_', ' ', $mode) . ' mode.');
            }
        } elseif ($act === 'close_voting') {
            if ($res['status'] === 'voting') {
                $c = resolution_counts($rid);
                $passed = $c['for'] > $c['against'] ? 'passed' : 'failed';
                db()->prepare('UPDATE resolutions SET status=? WHERE id=?')->execute([$passed, $rid]);
                $verdict = $passed === 'passed' ? 'ADOPTED' : 'REJECTED';
                $st = db()->prepare("SELECT id FROM users WHERE role='delegate' AND committee_id=? AND allocation_status!='unassigned'");
                $st->execute([$cid]);
                foreach ($st->fetchAll() as $d) {
                    notify_user($d['id'], 'vote', 'Resolution "' . $res['title'] . '" was ' . $verdict . ' (' . $c['for'] . ' for, ' . $c['against'] . ' against, ' . $c['neutral'] . ' neutral).', '../delegate/resolutions.php');
                }
                set_flash('success', 'Voting closed — resolution ' . $verdict . '!');
            }
        } elseif ($act === 'delete') {
            db()->prepare('DELETE FROM votes WHERE resolution_id=?')->execute([$rid]);
            db()->prepare('DELETE FROM amendments WHERE resolution_id=?')->execute([$rid]);
            db()->prepare('DELETE FROM resolutions WHERE id=?')->execute([$rid]);
            set_flash('info', 'Resolution deleted.');
        }
    }
    redirect('resolutions.php?committee_id=' . $cid);
}

$pageTitle = 'Resolutions & Voting';
$active = 'resolutions';
include __DIR__ . '/../includes/head.php';
render_comm_switcher($cid, $chairComms);

$st = db()->prepare("SELECT * FROM resolutions WHERE committee_id=? AND status != 'draft' ORDER BY CASE status WHEN 'voting' THEN 0 WHEN 'submitted' THEN 1 ELSE 2 END, created_at DESC");
$st->execute([$cid]);
$res = $st->fetchAll();
$activeVote = $cid ? active_vote_for($cid) : null;
?>
<?php if (!$committee): ?>
    <div class="card"><p class="muted">No committee selected.</p></div>
<?php else: ?>
<?php if ($activeVote): ?>
    <?php $c = resolution_counts($activeVote['id']); $total = $c['for'] + $c['against'] + $c['neutral']; ?>
    <section class="card vote-live">
        <div class="card-row">
            <h3 class="card-title"><?= icon('thumbs-up') ?> Voting in progress</h3>
            <form method="post" onsubmit="return confirm('Close voting on this resolution?')">
                <?= csrf_field() ?>
                <input type="hidden" name="act" value="close_voting"><input type="hidden" name="res_id" value="<?= $activeVote['id'] ?>">
                <button class="btn btn-primary"><?= icon('check', 14) ?> Close voting</button>
            </form>
        </div>
        <h3><?= e($activeVote['title']) ?></h3>
        <div class="vbar">
            <?php if ($total): ?>
                <span class="v-f" style="width:<?= round($c['for'] / $total * 100) ?>%"></span>
                <span class="v-n" style="width:<?= round($c['neutral'] / $total * 100) ?>%"></span>
                <span class="v-a" style="width:<?= round($c['against'] / $total * 100) ?>%"></span>
            <?php endif; ?>
        </div>
        <div class="vote-nums big" data-vote-counts>
            <span class="v-for"><?= icon('thumbs-up', 14) ?> <?= $c['for'] ?> For</span>
            <span class="v-neutral"><?= icon('target', 14) ?> <?= $c['neutral'] ?> Neutral</span>
            <span class="v-against"><?= icon('thumbs-down', 14) ?> <?= $c['against'] ?> Against</span>
        </div>
    </section>
<?php endif; ?>

<section class="card">
    <h3 class="card-title"><?= icon('file') ?> Resolutions on the floor</h3>
    <?php if (!$res): ?>
        <p class="muted">No resolutions submitted yet. Delegates will submit their drafts here.</p>
    <?php else: ?>
        <div class="list">
            <?php foreach ($res as $r): ?>
                <?php $c = resolution_counts($r['id']); $author = get_user($r['delegate_id']); ?>
                <?php $tone = $r['status'] === 'passed' ? 'green' : ($r['status'] === 'failed' ? 'red' : ($r['status'] === 'voting' ? 'amber' : 'cyan')); ?>
                <div class="res-row">
                    <div class="res-main">
                        <strong><?= e($r['title']) ?></strong>
                        <small class="muted">by <?= e($author['full_name'] ?? '?') ?> <?= $r['sponsors'] ? '· sponsored by ' . e($r['sponsors']) : '' ?></small>
                        <div class="chip-group">
                            <span class="status-pill tone-<?= $tone ?>"><?= e(ucfirst($r['status'])) ?></span>
                            <?php if ($r['status'] !== 'submitted'): ?>
                                <span class="chip"><?= $c['for'] ?>✓ · <?= $c['neutral'] ?>⊘ · <?= $c['against'] ?>✗</span>
                            <?php endif; ?>
                        </div>
                    </div>
                    <div class="row-gap">
                        <details class="view-res">
                            <summary><?= icon('eye', 13) ?> View</summary>
                            <div class="doc-paper mini">
                                <?php $vc = json_decode($r['operative'] ?: '[]', true) ?: []; ?>
                                <h4><?= e($r['title']) ?></h4>
                                <?php if ($r['preamble']): ?><p class="muted small"><?= nl2br(e($r['preamble'])) ?></p><?php endif; ?>
                                <?php foreach ($vc as $i => $cl): ?><p class="small"><span class="clause-num"><?= chr(65 + $i) ?>.</span><?= e($cl) ?></p><?php endforeach; ?>
                            </div>
                        </details>
                        <?php if ($r['status'] === 'submitted'): ?>
                            <form method="post" class="row-gap">
                                <?= csrf_field() ?>
                                <input type="hidden" name="act" value="open_voting">
                                <input type="hidden" name="res_id" value="<?= $r['id'] ?>">
                                <select name="vote_mode" class="sel">
                                    <option value="electronic">Electronic</option>
                                    <option value="roll_call">Roll call</option>
                                </select>
                                <button class="btn btn-primary btn-sm"><?= icon('thumbs-up', 13) ?> Open voting</button>
                            </form>
                        <?php elseif ($r['status'] === 'voting'): ?>
                            <span class="muted">voting live · <?= e(str_replace('_', ' ', $r['vote_mode'] ?? 'electronic')) ?>…</span>
                        <?php else: ?>
                            <form method="post" onsubmit="return confirm('Delete this resolution?')"><?= csrf_field() ?><input type="hidden" name="act" value="delete"><input type="hidden" name="res_id" value="<?= $r['id'] ?>"><button class="btn btn-danger btn-sm"><?= icon('x', 13) ?> Delete</button></form>
                        <?php endif; ?>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</section>

<?php
$st = db()->prepare("SELECT a.*, u.full_name, u.country, r.title AS res_title FROM amendments a JOIN users u ON u.id=a.delegate_id JOIN resolutions r ON r.id=a.resolution_id WHERE a.committee_id=? AND a.status='proposed' ORDER BY a.created_at ASC");
$st->execute([$cid]);
$amends = $st->fetchAll();
?>
<section class="card">
    <h3 class="card-title"><?= icon('edit') ?> Proposed amendments</h3>
    <?php if (!$amends): ?>
        <p class="muted">No pending amendments.</p>
    <?php else: ?>
        <div class="list">
            <?php foreach ($amends as $a): ?>
                <div class="list-row">
                    <div>
                        <strong><?= e($a['full_name']) ?> · <?= e($a['country']) ?></strong>
                        <small class="muted">on <?= e($a['res_title']) ?><?= $a['clause_ref'] ? ' · ' . e($a['clause_ref']) : '' ?></small>
                        <div class="amend-diff"><?= amendment_diff_html((string)$a['text']) ?></div>
                    </div>
                    <div class="row-gap">
                        <form method="post"><?= csrf_field() ?>
                            <input type="hidden" name="act" value="amend_decide">
                            <input type="hidden" name="amend_id" value="<?= (int)$a['id'] ?>">
                            <input type="hidden" name="decision" value="adopted">
                            <button class="btn btn-green btn-sm">Adopt</button>
                        </form>
                        <form method="post"><?= csrf_field() ?>
                            <input type="hidden" name="act" value="amend_decide">
                            <input type="hidden" name="amend_id" value="<?= (int)$a['id'] ?>">
                            <input type="hidden" name="decision" value="rejected">
                            <button class="btn btn-danger btn-sm">Reject</button>
                        </form>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</section>
<?php endif; ?>
<?php include __DIR__ . '/../includes/foot.php'; ?>
