<?php
require_once __DIR__ . '/../includes/chair_comm.php';
$user = require_login();
if (!is_chair($user)) redirect('../dashboard.php');
$sub = '../';
[$committee, $cid, $chairComms] = resolve_chair_committee($user);

const CRITERIA = ['Research & Preparation', 'Speaking & Oratory', 'Diplomacy & Negotiation', 'Participation & Placards', 'Resolution & Teamwork'];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $cid) {
    require_csrf();
    $act = $_POST['act'] ?? '';
    $did = (int)($_POST['delegate_id'] ?? 0);
    $d = get_user($did);
    if ($d && $d['role'] === 'delegate' && (int)$d['committee_id'] === $cid) {
        if ($act === 'save_grade') {
            $crit = [];
            foreach (CRITERIA as $cr) {
                $crit[$cr] = min(10, max(0, (float)($_POST['crit'][$cr] ?? 0)));
            }
            $overall = round(array_sum($crit) / count($crit), 1);
            $comment = trim($_POST['comment'] ?? '');
            $st = db()->prepare('SELECT id FROM grades WHERE delegate_id=?');
            $st->execute([$did]);
            $row = $st->fetch();
            if ($row) {
                db()->prepare('UPDATE grades SET criteria=?, overall=?, comment=?, graded_by=?, updated_at=? WHERE id=?')
                    ->execute([json_encode($crit), $overall, $comment, $user['id'], now(), $row['id']]);
            } else {
                db()->prepare('INSERT INTO grades (committee_id, delegate_id, criteria, overall, comment, graded_by, created_at, updated_at) VALUES (?,?,?,?,?,?,?,?)')
                    ->execute([$cid, $did, json_encode($crit), $overall, $comment, $user['id'], now(), now()]);
            }
            notify_user($did, 'grade', 'Your Chair graded you: ' . number_format($overall, 1) . '/10. Check the feedback.', '../delegate/grades.php');
            set_flash('success', 'Grade saved for ' . $d['full_name'] . '.');
        }
    }
    redirect('grading.php?committee_id=' . $cid);
}

$pageTitle = 'Grading';
$active = 'grading';
include __DIR__ . '/../includes/head.php';
render_comm_switcher($cid, $chairComms);

$delegates = $cid ? delegates_in_committee($cid) : [];
$gradesMap = [];
if ($cid) {
    $st = db()->prepare('SELECT * FROM grades WHERE committee_id=?'); $st->execute([$cid]);
    foreach ($st->fetchAll() as $g) $gradesMap[$g['delegate_id']] = $g;
}
usort($delegates, fn($a, $b) => ($gradesMap[$b['id']]['overall'] ?? -1) <=> ($gradesMap[$a['id']]['overall'] ?? -1));
$editing = isset($_GET['grade']) ? (int)$_GET['grade'] : ($delegates[0]['id'] ?? 0);
$editGrade = $gradesMap[$editing] ?? null;
$editCrit = $editGrade ? json_decode($editGrade['criteria'] ?: '{}', true) : [];
?>
<?php if (!$committee): ?>
    <div class="card"><p class="muted">No committee selected.</p></div>
<?php elseif (!$delegates): ?>
    <div class="card"><p class="muted">No delegates in this committee to grade.</p></div>
<?php else: ?>
<div class="dash-grid">
    <section class="card">
        <h3 class="card-title"><?= icon('users') ?> Delegates &amp; scores</h3>
        <div class="rank-list">
            <?php foreach ($delegates as $i => $d): ?>
                <?php $g = $gradesMap[$d['id']] ?? null; ?>
                <a class="rank-row <?= $editing === (int)$d['id'] ? 'active' : '' ?>" href="?committee_id=<?= $cid ?>&grade=<?= $d['id'] ?>">
                    <span class="rank-num <?= $i === 0 ? 'gold' : '' ?>"><?= $i + 1 ?></span>
                    <span class="avatar sm" data-letters><?= e(strtoupper(substr($d['full_name'], 0, 2))) ?></span>
                    <div class="comm-main">
                        <strong><?= e($d['full_name']) ?></strong>
                        <small class="muted"><?= e($d['country']) ?></small>
                    </div>
                    <span class="score-badge <?= $g && $g['overall'] >= 8 ? 'great' : ($g && $g['overall'] >= 6 ? 'good' : ($g ? 'ok' : 'none')) ?>">
                        <?= $g ? number_format($g['overall'], 1) : '—' ?>
                    </span>
                </a>
            <?php endforeach; ?>
        </div>
    </section>

    <section class="card">
        <?php $ed = get_user($editing); $eg = $gradesMap[$editing] ?? null; $ec = $eg ? (json_decode($eg['criteria'] ?: '{}', true) ?: []) : []; ?>
        <div class="card-row">
            <h3 class="card-title"><?= icon('award') ?> Grade <?= e($ed['full_name'] ?? '') ?></h3>
            <span class="chip chip-<?= $eg ? 'green' : 'amber' ?>"><?= $eg ? 'Saved ' . e($eg['updated_at']) : 'Not graded yet' ?></span>
        </div>
        <form method="post" class="stack">
            <input type="hidden" name="act" value="save_grade">
            <input type="hidden" name="delegate_id" value="<?= $editing ?>">
            <?php foreach (CRITERIA as $cr): ?>
                <div class="crit-slider">
                    <div class="crit-label"><label><?= e($cr) ?></label><output><?= isset($ec[$cr]) ? number_format((float)$ec[$cr], 1) : '0.0' ?></output></div>
                    <input type="range" name="crit[<?= e($cr) ?>]" min="0" max="10" step="0.5" value="<?= $ec[$cr] ?? 0 ?>">
                </div>
            <?php endforeach; ?>
            <div class="field">
                <label>Feedback <span class="muted">(visible to the delegate)</span></label>
                <textarea name="comment" rows="3" placeholder="Strengths, areas to improve…"><?= e($eg['comment'] ?? '') ?></textarea>
            </div>
            <button class="btn btn-primary btn-block" type="submit"><?= icon('check', 15) ?> Save grade</button>
        </form>
    </section>
</div>
<?php endif; ?>
<?php include __DIR__ . '/../includes/foot.php'; ?>
