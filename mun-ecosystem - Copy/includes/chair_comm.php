<?php
require_once __DIR__ . '/../config.php';

function resolve_chair_committee(array $user): array {
    $cid = (int)($_GET['committee_id'] ?? 0);
    if (is_admin($user)) {
        $all = db()->query('SELECT * FROM committees ORDER BY type, name')->fetchAll();
        if ($cid) foreach ($all as $c) if ((int)$c['id'] === $cid) return [$c, $cid, $all];
        return [($all[0] ?? null), $all[0]['id'] ?? 0, $all];
    }
    $mine = my_committees($user);
    if ($cid) foreach ($mine as $c) if ((int)$c['id'] === $cid) return [$c, $cid, $mine];
    return [($mine[0] ?? null), $mine[0]['id'] ?? 0, $mine];
}

function render_comm_switcher(int $cid, array $list): void {
    if (count($list) < 2) return;
    ?>
    <form method="get" class="comm-switch">
        <?php $qs = $_GET; unset($qs['committee_id']); foreach ($qs as $k => $v) if (is_string($v)) echo '<input type="hidden" name="' . e($k) . '" value="' . e($v) . '">'; ?>
        <label for="committee_switch"><?= icon('grid', 15) ?> Committee</label>
        <select id="committee_switch" name="committee_id" onchange="this.form.submit()">
            <?php foreach ($list as $c): ?>
                <option value="<?= $c['id'] ?>" <?= (int)$c['id'] === $cid ? 'selected' : '' ?>>
                    <?= e($c['name']) ?> (<?= e($c['type']) ?>)
                </option>
            <?php endforeach; ?>
        </select>
    </form>
    <?php
}
