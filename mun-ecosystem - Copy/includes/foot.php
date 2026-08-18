    </main>
    <footer class="foot">
        <span><?= e(SITE_NAME) ?> · Chamber <?= defined('APP_VERSION') ? APP_VERSION : '' ?></span>
        <span>Delegate · Chair · Admin</span>
    </footer>
</div>

<?php
$s = $s ?? $sub ?? ($GLOBALS['s'] ?? $GLOBALS['sub'] ?? '');
?>
<?php if (!empty($user) && is_delegate($user) && ($user['allocation_status'] ?? '') !== 'unassigned'): ?>
<div class="mobile-raise" data-mobile-raise>
    <?php
    $stP = db()->prepare("SELECT COUNT(*) c FROM placards WHERE delegate_id=? AND status='pending'");
    $stP->execute([$user['id']]);
    $pendingRaise = (int)$stP->fetch()['c'];
    $activeVoteMob = !empty($user['committee_id']) ? active_vote_for((int)$user['committee_id']) : null;
    $sessMob = !empty($user['committee_id']) ? get_committee_session((int)$user['committee_id']) : null;
    $phaseMob = $sessMob['phase'] ?? ($sessMob['mode'] ?? 'gsl');
    $phaseMobLabel = PROCEDURE_PHASES[$phaseMob] ?? strtoupper((string)$phaseMob);
    ?>
    <div class="mobile-raise-status">
        <span data-mobile-status><?= e($phaseMobLabel) ?></span>
    </div>
    <?php if ($pendingRaise): ?>
        <div class="pending-note">Placard raised — waiting on Chair</div>
    <?php else: ?>
        <form method="post" action="<?= e($s) ?>delegate/placard.php" class="mobile-raise-grid">
            <?= csrf_field() ?>
            <input type="hidden" name="act" value="raise">
            <button type="submit" name="type" value="point" class="primary"><?= icon('flag', 16) ?> Point</button>
            <button type="submit" name="type" value="motion"><?= icon('megaphone', 16) ?> Motion</button>
            <button type="submit" name="type" value="order"><?= icon('zap', 16) ?> Order</button>
            <?php if ($activeVoteMob && ($activeVoteMob['vote_mode'] ?? 'electronic') === 'electronic'): ?>
                <a href="<?= e($s) ?>delegate/voting.php?res=<?= (int)$activeVoteMob['id'] ?>"><?= icon('thumbs-up', 16) ?> Vote</a>
            <?php else: ?>
                <a href="<?= e($s) ?>delegate/speakers.php"><?= icon('clock', 16) ?> GSL</a>
            <?php endif; ?>
        </form>
    <?php endif; ?>
</div>
<script>document.body.classList.add('has-mobile-raise');</script>
<?php endif; ?>

<div id="toast-root" aria-live="polite"></div>

<!-- AI Chat Widget -->
<button class="ai-fab" aria-label="AI Assistant">
    <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
        <path d="M12 2a4 4 0 0 1 4 4v2a4 4 0 0 1-8 0V6a4 4 0 0 1 4-4z"/>
        <path d="M18 10h2a2 2 0 0 1 2 2v1a6 6 0 0 1-6 6h-1"/>
        <path d="M6 10H4a2 2 0 0 0-2 2v1a6 6 0 0 0 6 6h1"/>
        <path d="M9 16v2a2 2 0 0 0 2 2h2a2 2 0 0 0 2-2v-2"/>
    </svg>
</button>

<div class="ai-chat-panel hidden">
    <div class="ai-chat-header">
        <div class="ai-badge">
            <svg viewBox="0 0 24 24" fill="none" stroke="#fff" stroke-width="2"><path d="M12 2a4 4 0 0 1 4 4v2a4 4 0 0 1-8 0V6a4 4 0 0 1 4-4z"/><path d="M18 10h2a2 2 0 0 1 2 2v1a6 6 0 0 1-6 6h-1"/></svg>
        </div>
        <div>
            <h3>SciMUN AI</h3>
            <span class="ai-status">MUN co-pilot &amp; debate coach</span>
        </div>
        <button class="ai-chat-close" aria-label="Close">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
        </button>
    </div>
    <div class="ai-chat-body"></div>
    <div class="ai-chat-quick">
        <span class="ai-chip" data-ai-action="strategy">How do I build a bloc?</span>
        <span class="ai-chip" data-ai-action="speech_prep">Draft my opening statement</span>
        <span class="ai-chip" data-ai-action="country_position">My country's position</span>
        <span class="ai-chip" data-ai-action="strategy">POI tips</span>
        <span class="ai-chip" data-ai-action="strategy">Parliamentary procedure help</span>
    </div>
    <div class="ai-chat-input">
        <input type="text" placeholder="Ask anything about MUN…" autocomplete="off">
        <button>Send</button>
    </div>
</div>

<script src="<?= $sub ?>assets/js/app.js"></script>
<script src="<?= $sub ?>assets/js/live.js"></script>
<script>
if ('serviceWorker' in navigator) {
  navigator.serviceWorker.register('<?= $sub ?>sw.js').catch(function () {});
}
</script>
</body>
</html>
