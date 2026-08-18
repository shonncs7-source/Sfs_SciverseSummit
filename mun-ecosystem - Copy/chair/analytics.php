<?php
require_once __DIR__ . '/../includes/chair_comm.php';
$user = require_login();
if (!is_chair($user)) redirect('../dashboard.php');
$sub = '../';
[$committee, $cid, $chairComms] = resolve_chair_committee($user);

$pageTitle = 'Awards & Analytics';
$active = 'analytics';
include __DIR__ . '/../includes/head.php';
render_comm_switcher($cid, $chairComms);

if (!$committee): ?>
    <div class="card"><p class="muted">No committee selected.</p></div>
<?php else:
    $rows = speaker_analytics($cid);
    $awards = [
        'Best Delegate' => $rows[0] ?? null,
        'Outstanding Delegate' => $rows[1] ?? null,
        'Honorable Mention' => $rows[2] ?? null,
        'Best Speaker' => null,
        'Most Diplomatic' => null,
    ];
    $bestSpeaker = $rows; usort($bestSpeaker, fn($a,$b) => $b['speeches'] <=> $a['speeches']);
    $awards['Best Speaker'] = $bestSpeaker[0] ?? null;
    $mostDip = $rows; usort($mostDip, fn($a,$b) => ($b['recognized'] + $b['amendments']) <=> ($a['recognized'] + $a['amendments']));
    $awards['Most Diplomatic'] = $mostDip[0] ?? null;
?>
<section class="floor-hero">
    <div>
        <p class="eyebrow">End-of-session pack</p>
        <h2><?= e($committee['name']) ?> analytics</h2>
        <p class="muted">Speeches, placards, amendments, resolutions and votes — scored for fair awards.</p>
    </div>
    <button class="btn btn-primary" onclick="window.print()"><?= icon('file', 14) ?> Print awards pack</button>
</section>

<section class="card">
    <h3 class="card-title"><?= icon('award') ?> Suggested awards</h3>
    <div class="award-grid">
        <?php foreach ($awards as $title => $row): if (!$row) continue; ?>
            <div class="award-card">
                <span class="eyebrow"><?= e($title) ?></span>
                <strong><?= e($row['country'] ?: $row['full_name']) ?></strong>
                <small class="muted"><?= e($row['full_name']) ?> · score <?= (int)$row['score'] ?></small>
            </div>
        <?php endforeach; ?>
    </div>
</section>

<section class="card">
    <h3 class="card-title"><?= icon('users') ?> Delegate leaderboard</h3>
    <div class="table-wrap"><table class="table">
        <thead><tr><th>#</th><th>Delegate</th><th>Speeches</th><th>Placards</th><th>Recognized</th><th>Amendments</th><th>Resolutions</th><th>Votes</th><th>Score</th></tr></thead>
        <tbody>
        <?php foreach ($rows as $i => $r): ?>
            <tr>
                <td><?= $i + 1 ?></td>
                <td><strong><?= e($r['full_name']) ?></strong><br><small class="muted"><?= e($r['country']) ?></small></td>
                <td><?= (int)$r['speeches'] ?></td>
                <td><?= (int)$r['placards'] ?></td>
                <td><?= (int)$r['recognized'] ?></td>
                <td><?= (int)$r['amendments'] ?></td>
                <td><?= (int)$r['resolutions'] ?></td>
                <td><?= (int)$r['votes'] ?></td>
                <td><strong><?= (int)$r['score'] ?></strong></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table></div>
</section>
<?php endif; ?>
<?php include __DIR__ . '/../includes/foot.php'; ?>
