<?php
require_once __DIR__ . '/../config.php';
$user = require_login();
if (!is_delegate($user)) redirect('../dashboard.php');
$sub = '../';

if ($user['allocation_status'] === 'unassigned') {
    set_flash('info', 'Join a committee before drafting resolutions.');
    redirect('committee.php');
}

$editId = (int)($_GET['id'] ?? 0);
$editing = null;
if ($editId) {
    $st = db()->prepare('SELECT * FROM resolutions WHERE id=?');
    $st->execute([$editId]);
    $row = $st->fetch();
    if ($row && can_edit_resolution($user, $row) && (int)$row['committee_id'] === (int)$user['committee_id']) {
        $editing = $row;
    }
}

if (isset($_GET['new']) && $_GET['new'] === '1' && !$editing) {
    $editId = 0;
    $editing = [
        'id' => 0,
        'committee_id' => $user['committee_id'],
        'delegate_id' => $user['id'],
        'title' => '',
        'preamble' => '',
        'operative' => '[]',
        'sponsors' => '',
        'status' => 'draft',
        'created_at' => '',
        'submitted_at' => null,
        'voted_at' => null,
    ];
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $act = $_POST['act'] ?? 'save';

    if ($act === 'invite_collab') {
        $rid = (int)($_POST['res_id'] ?? 0);
        $did = (int)($_POST['delegate_id'] ?? 0);
        $st = db()->prepare('SELECT * FROM resolutions WHERE id=? AND delegate_id=?');
        $st->execute([$rid, $user['id']]);
        $res = $st->fetch();
        $invitee = get_user($did);
        if ($res && $invitee && (int)$invitee['committee_id'] === (int)$user['committee_id'] && $invitee['role'] === 'delegate') {
            try {
                db()->prepare('INSERT INTO resolution_collabs (resolution_id, delegate_id, role, joined_at) VALUES (?,?,?,?)')
                    ->execute([$rid, $did, 'editor', now()]);
            } catch (Throwable $e) {}
            notify_user($did, 'collab', $user['full_name'] . ' invited you to co-draft: ' . $res['title'], '../delegate/resolutions.php?id=' . $rid);
            set_flash('success', 'Co-drafter invited.');
        } else {
            set_flash('error', 'Could not invite that delegate.');
        }
        redirect('resolutions.php?id=' . $rid);
    }

    if ($act === 'propose_amend') {
        $rid = (int)($_POST['res_id'] ?? 0);
        $text = trim($_POST['amend_text'] ?? '');
        $clause = trim($_POST['clause_ref'] ?? '');
        $st = db()->prepare("SELECT * FROM resolutions WHERE id=? AND committee_id=? AND status IN ('submitted','voting')");
        $st->execute([$rid, $user['committee_id']]);
        $res = $st->fetch();
        if (!$res || $text === '') {
            set_flash('error', 'Could not propose amendment.');
        } else {
            db()->prepare('INSERT INTO amendments (resolution_id, committee_id, delegate_id, clause_ref, text, status, created_at) VALUES (?,?,?,?,?,?,?)')
                ->execute([$rid, $user['committee_id'], $user['id'], $clause, $text, 'proposed', now()]);
            $chair = get_committee($user['committee_id']);
            if ($chair && $chair['chair_id']) {
                notify_user((int)$chair['chair_id'], 'amendment', $user['full_name'] . ' proposed an amendment on: ' . $res['title'], '../chair/resolutions.php?committee_id=' . $chair['id']);
            }
            set_flash('success', 'Amendment proposed to the Chair.');
        }
        redirect('resolutions.php?view=' . $rid);
    }

    $title = trim($_POST['title'] ?? '');
    $preamble = trim($_POST['preamble'] ?? '');
    $operative = $_POST['clauses'] ?? [];
    $sponsors = trim($_POST['sponsors'] ?? '');

    $operative = array_values(array_filter(array_map('trim', $operative), fn($c) => $c !== ''));
    $operativeJson = json_encode($operative);

    if ($title === '') {
        set_flash('error', 'Give your resolution a title.');
        redirect('resolutions.php' . ($editId ? '?id=' . $editId : ''));
    }

    if ($act === 'submit') {
        if (count($operative) === 0) {
            set_flash('error', 'Add at least one operative clause before submitting.');
            redirect('resolutions.php?id=' . $editId);
        }
        if ($editId) {
            $st = db()->prepare('SELECT * FROM resolutions WHERE id=?'); $st->execute([$editId]); $own = $st->fetch();
            if (!$own || !can_edit_resolution($user, $own)) { set_flash('error', 'Not allowed.'); redirect('resolutions.php'); }
            db()->prepare('UPDATE resolutions SET title=?, preamble=?, operative=?, sponsors=?, status=?, submitted_at=? WHERE id=?')
                ->execute([$title, $preamble, $operativeJson, $sponsors, 'submitted', now(), $editId]);
            $rid = $editId;
        } else {
            db()->prepare('INSERT INTO resolutions (committee_id, delegate_id, title, preamble, operative, sponsors, status, created_at, submitted_at) VALUES (?,?,?,?,?,?,?,?,?)')
                ->execute([$user['committee_id'], $user['id'], $title, $preamble, $operativeJson, $sponsors, 'submitted', now(), now()]);
            $rid = (int)db()->lastInsertId();
        }
        $chair = get_committee($user['committee_id']);
        if ($chair && $chair['chair_id']) notify_user($chair['chair_id'], 'resolution', $user['full_name'] . ' submitted a resolution: ' . $title, '../chair/resolutions.php?committee_id=' . $chair['id']);
        set_flash('success', 'Resolution submitted to the Chair for voting.');
    } else {
        if ($editId) {
            $st = db()->prepare('SELECT * FROM resolutions WHERE id=?'); $st->execute([$editId]); $own = $st->fetch();
            if (!$own || !can_edit_resolution($user, $own)) { set_flash('error', 'Not allowed.'); redirect('resolutions.php'); }
            db()->prepare('UPDATE resolutions SET title=?, preamble=?, operative=?, sponsors=?, locked_by=?, locked_at=? WHERE id=?')
                ->execute([$title, $preamble, $operativeJson, $sponsors, $user['id'], now(), $editId]);
        } else {
            db()->prepare('INSERT INTO resolutions (committee_id, delegate_id, title, preamble, operative, sponsors, status, created_at) VALUES (?,?,?,?,?,?,?,?)')
                ->execute([$user['committee_id'], $user['id'], $title, $preamble, $operativeJson, $sponsors, 'draft', now()]);
        }
        set_flash('success', 'Draft saved.');
    }
    redirect('resolutions.php');
}

$pageTitle = 'Resolutions';
$active = 'resolutions';

$st = db()->prepare('SELECT * FROM resolutions WHERE delegate_id=? ORDER BY created_at DESC');
$st->execute([$user['id']]);
$mine = $st->fetchAll();
$st = db()->prepare('SELECT r.* FROM resolutions r JOIN resolution_collabs c ON c.resolution_id=r.id WHERE c.delegate_id=? ORDER BY r.created_at DESC');
$st->execute([$user['id']]);
foreach ($st->fetchAll() as $r) {
    $ids = array_column($mine, 'id');
    if (!in_array($r['id'], $ids, true)) $mine[] = $r;
}
$st = db()->prepare('SELECT * FROM resolutions WHERE committee_id=? AND status != ? ORDER BY created_at DESC LIMIT 10');
$st->execute([$user['committee_id'], 'draft']);
$chamber = $st->fetchAll();

include __DIR__ . '/../includes/head.php';

if (!empty($_GET['view'])) {
    $st = db()->prepare('SELECT * FROM resolutions WHERE id=? AND committee_id=?');
    $st->execute([(int)$_GET['view'], $user['committee_id']]);
    $view = $st->fetch();
    if (!$view) { set_flash('error', 'Resolution not found.'); redirect('resolutions.php'); }
    $vc = json_decode($view['operative'] ?: '[]', true) ?: [];
    $counts = resolution_counts($view['id']);
    ?>
    <div class="doc-paper">
        <div class="doc-org"><?= e(committee_name($view['committee_id'])) ?> · Resolution <?= $view['id'] ?></div>
        <h2 class="doc-title-big"><?= e($view['title']) ?></h2>
        <div class="chip-group">
            <span class="chip chip-<?= $view['status'] === 'passed' ? 'green' : ($view['status'] === 'failed' ? 'red' : ($view['status'] === 'voting' ? 'amber' : 'cyan')) ?>"><?= e(ucfirst($view['status'])) ?></span>
            <span class="chip">Sponsored by <?= e($view['sponsors'] ?: (get_user($view['delegate_id'])['full_name'] ?? '—')) ?></span>
        </div>
        <?php if ($view['preamble']): ?>
            <div class="doc-preamble-view"><h3>The General Assembly,</h3><?= nl2br(e($view['preamble'])) ?></div>
        <?php endif; ?>
        <div class="doc-clauses-view">
            <?php foreach ($vc as $i => $cl): ?><p><span class="clause-num"><?= chr(65 + $i) ?>.</span><?= e($cl) ?></p><?php endforeach; ?>
        </div>
        <?php if (in_array($view['status'], ['voting', 'passed', 'failed'], true)): ?>
            <div class="vote-summary">
                <div class="vbar"><span class="v-f" style="width:<?= round($counts['for'] / max(1, $counts['for'] + $counts['against'] + $counts['neutral']) * 100) ?>%"></span></div>
                <div class="vote-nums"><span class="v-for"><?= $counts['for'] ?> For</span><span class="v-neutral"><?= $counts['neutral'] ?> Neutral</span><span class="v-against"><?= $counts['against'] ?> Against</span></div>
            </div>
        <?php endif; ?>
        <div class="row-gap">
            <a class="btn btn-ghost" href="resolutions.php"><?= icon('chevron') ?> Back</a>
            <button class="btn btn-ghost" data-download-doc data-doc-title="<?= e($view['title']) ?>"><?= icon('file', 15) ?> Word (.doc)</button>
            <?php if ($view['status'] === 'voting' && ($view['vote_mode'] ?? 'electronic') === 'electronic'): ?>
                <a class="btn btn-primary" href="voting.php?res=<?= (int)$view['id'] ?>"><?= icon('thumbs-up', 15) ?> Cast vote</a>
            <?php endif; ?>
        </div>
    </div>
    <?php if (in_array($view['status'], ['submitted', 'voting'], true)): ?>
        <section class="card" style="margin-top:16px">
            <h3 class="card-title"><?= icon('edit') ?> Propose an amendment</h3>
            <form method="post" class="stack">
                <?= csrf_field() ?>
                <input type="hidden" name="act" value="propose_amend">
                <input type="hidden" name="res_id" value="<?= (int)$view['id'] ?>">
                <div class="field">
                    <label>Clause reference <span class="muted">(optional)</span></label>
                    <input type="text" name="clause_ref" placeholder="e.g. Operative clause B">
                </div>
                <div class="field">
                    <label>Amendment text</label>
                    <textarea name="amend_text" rows="3" required placeholder="Use [-strike-] and {+insert+} for diffs, e.g. Replace [-old clause-] with {+new clause+}"></textarea>
                </div>
                <button class="btn btn-primary" type="submit"><?= icon('plus', 14) ?> Submit amendment</button>
            </form>
            <?php $ams = amendments_for((int)$view['id']); if ($ams): ?>
                <hr>
                <div class="list">
                    <?php foreach ($ams as $a): ?>
                        <div class="list-row">
                            <span class="status-pill tone-<?= $a['status'] === 'adopted' ? 'green' : ($a['status'] === 'rejected' ? 'red' : 'amber') ?>"><?= e(ucfirst($a['status'])) ?></span>
                            <div><strong><?= e($a['full_name']) ?></strong><small class="muted"><?= e($a['text']) ?></small></div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </section>
    <?php endif; ?>
    <?php
    include __DIR__ . '/../includes/foot.php';
    exit;
}

if ($editing && in_array($editing['status'], ['draft', 'submitted'], true)) {
    $clauses = json_decode($editing['operative'] ?: '[]', true) ?: [];
    ?>
    <div class="res-editor">
        <div class="editor-topbar">
            <span class="chip chip-<?= $editing['status'] === 'draft' ? 'amber' : 'green' ?>"><?= e(ucfirst($editing['status'])) ?></span>
            <div class="row-gap">
                <button type="button" class="btn btn-ghost btn-sm" data-ai-review="res" data-res-form-ref="res" style="color:var(--violet)"><?= icon('target', 15) ?> AI Review</button>
                <button class="btn btn-ghost btn-sm" data-preview-toggle><?= icon('eye', 15) ?> Preview</button>
                <button class="btn btn-ghost btn-sm" data-download-doc><?= icon('file', 15) ?> Word (.doc)</button>
                <button class="btn btn-ghost btn-sm" onclick="window.print()"><?= icon('grid', 15) ?> Print</button>
            </div>
        </div>

        <form method="post" class="doc-body" data-res-form>
            <input type="hidden" name="act" value="save">
            <div class="doc-head">
                <div class="doc-org"><?= e(committee_name($user['committee_id'])) ?> · <?= e(strtoupper($user['country'])) ?> · <?= e($user['full_name']) ?></div>
                <div class="field">
                    <label>Resolution title</label>
                    <input class="doc-title" type="text" name="title" placeholder="Draft resolution on…" value="<?= e($editing['title']) ?>" required>
                </div>
            </div>
            <div class="field">
                <label>Preamble <span class="muted">(be it resolved… why this matters)</span></label>
                <textarea class="doc-preamble" name="preamble" rows="5" placeholder="Noting the urgent need for…, Concerned by…, Reaffirming…"><?= e($editing['preamble']) ?></textarea>
            </div>

            <div class="doc-clauses" data-clause-zone>
                <div class="doc-sec-label"><span>Operative clauses</span><button type="button" class="btn btn-primary btn-sm" data-add-clause><?= icon('plus', 14) ?> Add clause</button></div>
                <?php foreach ($clauses as $i => $cl): ?>
                    <div class="clause" data-clause data-idx="<?= $i ?>">
                        <span class="clause-num" data-clause-num><?= chr(65 + $i) ?>.</span>
                        <textarea name="clauses[]" rows="2" placeholder="Emphasizes / Requests / Calls upon…"><?= e($cl) ?></textarea>
                        <div class="clause-tools">
                            <button type="button" class="icon-btn" data-clause-up title="Move up"><?= icon('chevron') ?></button>
                            <button type="button" class="icon-btn rot180" data-clause-down title="Move down"><?= icon('chevron') ?></button>
                            <button type="button" class="icon-btn danger" data-clause-remove title="Remove"><?= icon('x') ?></button>
                        </div>
                    </div>
                <?php endforeach; ?>
                <?php if (!$clauses): ?>
                    <div class="clause" data-clause data-idx="0">
                        <span class="clause-num" data-clause-num>A.</span>
                        <textarea name="clauses[]" rows="2" placeholder="Emphasizes / Requests / Calls upon…"></textarea>
                        <div class="clause-tools">
                            <button type="button" class="icon-btn" data-clause-up title="Move up"><?= icon('chevron') ?></button>
                            <button type="button" class="icon-btn rot180" data-clause-down title="Move down"><?= icon('chevron') ?></button>
                            <button type="button" class="icon-btn danger" data-clause-remove title="Remove"><?= icon('x') ?></button>
                        </div>
                    </div>
                <?php endif; ?>
            </div>

            <div class="field">
                <label>Sponsors <span class="muted">(comma separated)</span></label>
                <input type="text" name="sponsors" placeholder="Aarav Mehta (India), Zara Khan (France)" value="<?= e($editing['sponsors']) ?>">
            </div>

            <div class="editor-actions">
                <a class="btn btn-ghost" href="resolutions.php"><?= icon('x', 15) ?> Close</a>
                <button class="btn btn-ghost" type="submit"><?= icon('check', 15) ?> Save draft</button>
                <button class="btn btn-primary" type="submit" name="act" value="submit" onclick="return confirm('Submit this resolution to the Chair for voting? You can no longer edit it.')"><?= icon('file', 15) ?> Submit for voting</button>
            </div>
        </form>

        <div class="doc-preview hidden" data-doc-preview></div>
    </div>
    <?php if (!empty($editing['id']) && (int)$editing['delegate_id'] === (int)$user['id']): 
        $peers = delegates_in_committee((int)$user['committee_id']);
        $cols = db()->prepare('SELECT c.*, u.full_name, u.country FROM resolution_collabs c JOIN users u ON u.id=c.delegate_id WHERE c.resolution_id=?');
        $cols->execute([(int)$editing['id']]);
        $collabs = $cols->fetchAll();
    ?>
    <section class="card" style="margin-top:16px">
        <h3 class="card-title"><?= icon('users') ?> Co-draft war room</h3>
        <p class="muted small">Invite allies to edit this draft with you. Last save wins — coordinate in the chamber.</p>
        <form method="post" class="row-gap">
            <?= csrf_field() ?>
            <input type="hidden" name="act" value="invite_collab">
            <input type="hidden" name="res_id" value="<?= (int)$editing['id'] ?>">
            <select name="delegate_id" required class="sel grow">
                <option value="">Invite delegate…</option>
                <?php foreach ($peers as $p): if ((int)$p['id'] === (int)$user['id']) continue; ?>
                    <option value="<?= (int)$p['id'] ?>"><?= e($p['full_name']) ?> (<?= e($p['country']) ?>)</option>
                <?php endforeach; ?>
            </select>
            <button class="btn btn-primary btn-sm" type="submit">Invite</button>
        </form>
        <?php if ($collabs): ?>
            <div class="list" style="margin-top:12px">
                <?php foreach ($collabs as $c): ?>
                    <div class="list-row"><span class="chip chip-teal">editor</span><div><strong><?= e($c['full_name']) ?></strong><small class="muted"><?= e($c['country']) ?></small></div></div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </section>
    <?php endif; ?>
    <?php
} else {
    ?>
    <div class="row-gap" style="margin-bottom:16px">
        <a class="btn btn-primary" href="?new=1"><?= icon('plus', 16) ?> New resolution</a>
    </div>

    <section class="card">
        <h3 class="card-title"><?= icon('file') ?> My resolutions</h3>
        <?php if (!$mine): ?>
            <p class="muted">You haven't written any resolutions yet. Click <strong>New resolution</strong> to open the drafting studio.</p>
        <?php else: ?>
            <div class="table-wrap"><table class="table">
                <thead><tr><th>Title</th><th>Status</th><th>Submitted</th><th></th></tr></thead>
                <tbody>
                <?php foreach ($mine as $r): ?>
                    <?php $tone = $r['status'] === 'passed' ? 'green' : ($r['status'] === 'failed' ? 'red' : ($r['status'] === 'voting' ? 'amber' : 'cyan')); ?>
                    <tr>
                        <td><strong><?= e($r['title']) ?></strong></td>
                        <td><span class="status-pill tone-<?= $tone ?>"><?= e(ucfirst($r['status'])) ?></span></td>
                        <td class="muted"><?= e($r['submitted_at'] ?: $r['created_at']) ?></td>
                        <td>
                            <div class="row-gap right">
                                <?php if (in_array($r['status'], ['draft', 'submitted'], true)): ?><a class="btn btn-ghost btn-sm" href="?id=<?= $r['id'] ?>"><?= icon('file', 13) ?> Open</a><?php endif; ?>
                                <a class="btn btn-ghost btn-sm" href="?view=<?= $r['id'] ?>"><?= icon('eye', 13) ?> View</a>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table></div>
        <?php endif; ?>
    </section>

    <section class="card">
        <h3 class="card-title"><?= icon('users') ?> Chamber resolutions</h3>
        <?php if (!$chamber): ?>
            <p class="muted">Nothing on the floor yet.</p>
        <?php else: ?>
            <div class="list">
                <?php foreach ($chamber as $r): ?>
                    <?php $c = resolution_counts($r['id']); ?>
                    <?php $tone = $r['status'] === 'passed' ? 'green' : ($r['status'] === 'failed' ? 'red' : ($r['status'] === 'voting' ? 'amber' : 'cyan')); ?>
                    <div class="list-row">
                        <div>
                            <strong><?= e($r['title']) ?></strong>
                            <small class="muted">by <?= e(get_user($r['delegate_id'])['full_name'] ?? 'Delegate') ?> · <span class="status-pill tone-<?= $tone ?>"><?= e($r['status']) ?></span></small>
                        </div>
                        <?php if ($r['status'] === 'voting'): ?>
                            <div class="vote-mini">
                                <span class="v-for"><?= $c['for'] ?> ✓</span>
                                <span class="v-against"><?= $c['against'] ?> ✗</span>
                                <span class="v-neutral"><?= $c['neutral'] ?> ⊘</span>
                                <a class="btn btn-primary btn-sm" href="voting.php?res=<?= $r['id'] ?>">Vote</a>
                            </div>
                        <?php else: ?>
                            <a class="btn btn-ghost btn-sm" href="?view=<?= $r['id'] ?>"><?= icon('eye', 13) ?> View</a>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </section>
    <?php
}
?>
<?php include __DIR__ . '/../includes/foot.php'; ?>
