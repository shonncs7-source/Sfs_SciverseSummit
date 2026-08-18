<?php
declare(strict_types=1);

define('APP_ROOT', __DIR__);
define('DB_FILE', APP_ROOT . '/data/scimun.db');
define('SITE_NAME', 'SciMUN Ecosystem');
define('SHOW_DEMO_ACCOUNTS', getenv('SCIMUN_SHOW_DEMOS') === '1');
define('APP_VERSION', '10.6.1');

const PROCEDURE_PHASES = [
    'roll_call' => 'Roll Call',
    'gsl' => 'General Speakers List',
    'moderated' => 'Moderated Caucus',
    'unmoderated' => 'Unmoderated Caucus',
    'drafting' => 'Drafting',
    'amendments' => 'Amendments',
    'voting_bloc' => 'Voting Bloc',
    'voting' => 'Voting',
    'suspended' => 'Suspended',
    'adjourned' => 'Adjourned',
];

const MOTION_TYPES = [
    'mod_caucus' => 'Motion for Moderated Caucus',
    'unmod_caucus' => 'Motion for Unmoderated Caucus',
    'close_debate' => 'Motion to Close Debate',
    'table' => 'Motion to Table',
    'introduce_draft' => 'Motion to Introduce Draft',
    'amendment' => 'Motion to Amend',
    'voting_bloc' => 'Motion to Enter Voting Bloc',
    'suspend' => 'Motion to Suspend',
    'adjourn' => 'Motion to Adjourn',
    'other' => 'Other Motion',
];

if (getenv('SCIMUN_TZ')) {
    @date_default_timezone_set(getenv('SCIMUN_TZ'));
} elseif (ini_get('date.timezone')) {
    date_default_timezone_set(ini_get('date.timezone'));
} else {
    date_default_timezone_set('UTC');
}

if (session_status() === PHP_SESSION_NONE) {
    ini_set('session.use_strict_mode', '1');
    ini_set('session.cookie_httponly', '1');
    ini_set('session.cookie_samesite', 'Lax');
    if (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') {
        ini_set('session.cookie_secure', '1');
    }
    session_start();
}

function db(): PDO {
    static $pdo = null;
    if ($pdo === null) {
        $dir = dirname(DB_FILE);
        if (!is_dir($dir)) { @mkdir($dir, 0777, true); }
        $pdo = new PDO('sqlite:' . DB_FILE);
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
        $pdo->exec('PRAGMA foreign_keys = ON');
        $pdo->exec('PRAGMA journal_mode = WAL');
        $pdo->exec('PRAGMA busy_timeout = 5000');
        $pdo->exec('PRAGMA synchronous = NORMAL');
        ensure_schema($pdo);
    }
    return $pdo;
}

function db_ready(): bool {
    return file_exists(DB_FILE) && filesize(DB_FILE) > 0;
}

function table_columns(PDO $pdo, string $table): array {
    try {
        $rows = $pdo->query("PRAGMA table_info($table)")->fetchAll();
        return array_column($rows, 'name');
    } catch (Throwable $e) {
        return [];
    }
}

function ensure_schema(PDO $pdo): void {
    static $done = false;
    if ($done || !file_exists(DB_FILE) || filesize(DB_FILE) === 0) return;
    $done = true;

    $resCols = table_columns($pdo, 'resolutions');
    if ($resCols && !in_array('vote_mode', $resCols, true)) {
        $pdo->exec("ALTER TABLE resolutions ADD COLUMN vote_mode TEXT NOT NULL DEFAULT 'electronic'");
    }
    if ($resCols && !in_array('locked_by', $resCols, true)) {
        $pdo->exec("ALTER TABLE resolutions ADD COLUMN locked_by INTEGER");
        $pdo->exec("ALTER TABLE resolutions ADD COLUMN locked_at TEXT");
    }

    $sessCols = table_columns($pdo, 'committee_sessions');
    if ($sessCols && !in_array('phase', $sessCols, true)) {
        $pdo->exec("ALTER TABLE committee_sessions ADD COLUMN phase TEXT NOT NULL DEFAULT 'gsl'");
    }

    $pdo->exec(<<<'SQL'
CREATE TABLE IF NOT EXISTS amendments (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    resolution_id INTEGER NOT NULL,
    committee_id INTEGER NOT NULL,
    delegate_id INTEGER NOT NULL,
    clause_ref TEXT,
    text TEXT NOT NULL,
    status TEXT NOT NULL DEFAULT 'proposed',
    created_at TEXT NOT NULL,
    decided_at TEXT,
    decided_by INTEGER
);
SQL);

    $pdo->exec(<<<'SQL'
CREATE TABLE IF NOT EXISTS committee_sessions (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    committee_id INTEGER NOT NULL,
    mode TEXT NOT NULL DEFAULT 'gsl',
    phase TEXT NOT NULL DEFAULT 'gsl',
    label TEXT,
    speaker_seconds INTEGER DEFAULT 60,
    total_seconds INTEGER DEFAULT 600,
    status TEXT NOT NULL DEFAULT 'idle',
    updated_at TEXT NOT NULL,
    UNIQUE(committee_id)
);
SQL);

    $pdo->exec(<<<'SQL'
CREATE TABLE IF NOT EXISTS motions (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    committee_id INTEGER NOT NULL,
    delegate_id INTEGER NOT NULL,
    motion_type TEXT NOT NULL,
    title TEXT NOT NULL,
    detail TEXT,
    status TEXT NOT NULL DEFAULT 'proposed',
    seconds_needed INTEGER NOT NULL DEFAULT 1,
    created_at TEXT NOT NULL,
    decided_at TEXT
);
SQL);

    $pdo->exec(<<<'SQL'
CREATE TABLE IF NOT EXISTS motion_seconds (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    motion_id INTEGER NOT NULL,
    delegate_id INTEGER NOT NULL,
    created_at TEXT NOT NULL,
    UNIQUE(motion_id, delegate_id)
);
SQL);

    $pdo->exec(<<<'SQL'
CREATE TABLE IF NOT EXISTS resolution_collabs (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    resolution_id INTEGER NOT NULL,
    delegate_id INTEGER NOT NULL,
    role TEXT NOT NULL DEFAULT 'editor',
    joined_at TEXT NOT NULL,
    UNIQUE(resolution_id, delegate_id)
);
SQL);

    $pdo->exec(<<<'SQL'
CREATE TABLE IF NOT EXISTS chamber_events (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    committee_id INTEGER NOT NULL,
    event_type TEXT NOT NULL,
    payload TEXT,
    created_at TEXT NOT NULL
);
SQL);

    $pdo->exec(<<<'SQL'
CREATE TABLE IF NOT EXISTS crises (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    committee_id INTEGER,
    title TEXT NOT NULL,
    body TEXT NOT NULL,
    severity TEXT NOT NULL DEFAULT 'info',
    active INTEGER NOT NULL DEFAULT 1,
    created_by INTEGER,
    created_at TEXT NOT NULL
);
SQL);

    $pdo->exec(<<<'SQL'
CREATE TABLE IF NOT EXISTS press_notes (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    committee_id INTEGER,
    author_id INTEGER NOT NULL,
    headline TEXT NOT NULL,
    body TEXT NOT NULL,
    created_at TEXT NOT NULL
);
SQL);

    $pdo->exec(<<<'SQL'
CREATE TABLE IF NOT EXISTS announcements (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    audience TEXT NOT NULL DEFAULT 'all',
    committee_id INTEGER,
    title TEXT NOT NULL,
    body TEXT NOT NULL,
    created_by INTEGER,
    created_at TEXT NOT NULL
);
SQL);

    // Hot-path indexes for live chamber queries
    $pdo->exec('CREATE INDEX IF NOT EXISTS idx_gsl_committee_pos ON gsl_entries(committee_id, position)');
    $pdo->exec('CREATE INDEX IF NOT EXISTS idx_gsl_committee_status ON gsl_entries(committee_id, status)');
    $pdo->exec('CREATE INDEX IF NOT EXISTS idx_placards_committee_status ON placards(committee_id, status)');
    $pdo->exec('CREATE INDEX IF NOT EXISTS idx_placards_delegate_status ON placards(delegate_id, status)');
    $pdo->exec('CREATE INDEX IF NOT EXISTS idx_chamber_events_cid_id ON chamber_events(committee_id, id)');
    $pdo->exec('CREATE INDEX IF NOT EXISTS idx_timers_cid_key ON timers(committee_id, timer_key)');
    $pdo->exec('CREATE INDEX IF NOT EXISTS idx_votes_resolution ON votes(resolution_id)');
    $pdo->exec('CREATE INDEX IF NOT EXISTS idx_notif_user_read ON notifications(user_id, read)');
}

function chamber_event(int $committee_id, string $type, array $payload = []): void {
    db()->prepare('INSERT INTO chamber_events (committee_id, event_type, payload, created_at) VALUES (?,?,?,?)')
        ->execute([$committee_id, $type, json_encode($payload), now()]);
    $st = db()->prepare('SELECT id FROM chamber_events WHERE committee_id=? ORDER BY id DESC LIMIT 200');
    $st->execute([$committee_id]);
    $keep = array_column($st->fetchAll(), 'id');
    if (count($keep) >= 200) {
        // trim older rows occasionally
        $minKeep = min(array_map('intval', $keep));
        db()->prepare('DELETE FROM chamber_events WHERE committee_id=? AND id < ?')->execute([$committee_id, $minKeep]);
    }
}

function latest_chamber_events(int $committee_id, int $afterId = 0, int $limit = 40): array {
    $st = db()->prepare('SELECT * FROM chamber_events WHERE committee_id=? AND id>? ORDER BY id ASC LIMIT ?');
    $st->bindValue(1, $committee_id, PDO::PARAM_INT);
    $st->bindValue(2, $afterId, PDO::PARAM_INT);
    $st->bindValue(3, $limit, PDO::PARAM_INT);
    $st->execute();
    $rows = $st->fetchAll();
    foreach ($rows as &$r) {
        $r['payload'] = json_decode($r['payload'] ?: '{}', true) ?: [];
    }
    return $rows;
}

function set_procedure_phase(int $committee_id, string $phase, string $label = ''): void {
    if (!isset(PROCEDURE_PHASES[$phase])) $phase = 'gsl';
    $mode = match ($phase) {
        'moderated' => 'mod',
        'unmoderated' => 'unmod',
        'voting', 'voting_bloc' => 'voting',
        default => 'gsl',
    };
    $st = db()->prepare('SELECT id FROM committee_sessions WHERE committee_id=?');
    $st->execute([$committee_id]);
    if ($st->fetch()) {
        db()->prepare('UPDATE committee_sessions SET mode=?, phase=?, label=?, status=?, updated_at=? WHERE committee_id=?')
            ->execute([$mode, $phase, $label ?: PROCEDURE_PHASES[$phase], 'active', now(), $committee_id]);
    } else {
        db()->prepare('INSERT INTO committee_sessions (committee_id, mode, phase, label, speaker_seconds, total_seconds, status, updated_at) VALUES (?,?,?,?,60,600,?,?)')
            ->execute([$committee_id, $mode, $phase, $label ?: PROCEDURE_PHASES[$phase], 'active', now()]);
    }
    chamber_event($committee_id, 'phase', ['phase' => $phase, 'label' => $label ?: PROCEDURE_PHASES[$phase]]);
}

function speaker_analytics(int $committee_id): array {
    $delegates = delegates_in_committee($committee_id);
    $out = [];
    foreach ($delegates as $d) {
        $id = (int)$d['id'];
        $st = db()->prepare("SELECT COUNT(*) c FROM gsl_entries WHERE committee_id=? AND delegate_id=? AND status IN ('done','speaking')");
        $st->execute([$committee_id, $id]);
        $speeches = (int)$st->fetch()['c'];
        $st = db()->prepare("SELECT COUNT(*) c FROM placards WHERE committee_id=? AND delegate_id=?");
        $st->execute([$committee_id, $id]);
        $placards = (int)$st->fetch()['c'];
        $st = db()->prepare("SELECT COUNT(*) c FROM placards WHERE committee_id=? AND delegate_id=? AND status='recognized'");
        $st->execute([$committee_id, $id]);
        $recognized = (int)$st->fetch()['c'];
        $st = db()->prepare("SELECT COUNT(*) c FROM amendments WHERE committee_id=? AND delegate_id=?");
        $st->execute([$committee_id, $id]);
        $amends = (int)$st->fetch()['c'];
        $st = db()->prepare("SELECT COUNT(*) c FROM resolutions WHERE committee_id=? AND delegate_id=? AND status!='draft'");
        $st->execute([$committee_id, $id]);
        $res = (int)$st->fetch()['c'];
        $st = db()->prepare('SELECT COUNT(*) c FROM votes WHERE delegate_id=? AND resolution_id IN (SELECT id FROM resolutions WHERE committee_id=?)');
        $st->execute([$id, $committee_id]);
        $votes = (int)$st->fetch()['c'];
        $score = $speeches * 3 + $recognized * 2 + $amends * 2 + $res * 4 + $votes;
        $out[] = [
            'id' => $id,
            'full_name' => $d['full_name'],
            'country' => $d['country'],
            'speeches' => $speeches,
            'placards' => $placards,
            'recognized' => $recognized,
            'amendments' => $amends,
            'resolutions' => $res,
            'votes' => $votes,
            'score' => $score,
        ];
    }
    usort($out, fn($a, $b) => $b['score'] <=> $a['score']);
    return $out;
}

function csrf_token(): string {
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

function csrf_field(): string {
    return '<input type="hidden" name="csrf" value="' . e(csrf_token()) . '">';
}

function require_csrf(): void {
    $sent = $_POST['csrf'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
    if (!is_string($sent) || $sent === '' || !hash_equals(csrf_token(), $sent)) {
        if (str_contains($_SERVER['HTTP_ACCEPT'] ?? '', 'application/json')
            || str_starts_with($_SERVER['SCRIPT_NAME'] ?? '', '/api')
            || str_contains($_SERVER['SCRIPT_NAME'] ?? '', '/api/')) {
            json_out(['ok' => false, 'error' => 'Invalid CSRF token'], 403);
        }
        http_response_code(403);
        exit('Invalid security token. Go back and try again.');
    }
}

function login_allowed(): bool {
    $bucket = $_SESSION['login_bucket'] ?? ['n' => 0, 't' => time()];
    if (time() - (int)$bucket['t'] > 900) {
        $bucket = ['n' => 0, 't' => time()];
    }
    $_SESSION['login_bucket'] = $bucket;
    return (int)$bucket['n'] < 12;
}

function login_fail(): void {
    $bucket = $_SESSION['login_bucket'] ?? ['n' => 0, 't' => time()];
    if (time() - (int)$bucket['t'] > 900) {
        $bucket = ['n' => 0, 't' => time()];
    }
    $bucket['n'] = (int)$bucket['n'] + 1;
    $bucket['t'] = time();
    $_SESSION['login_bucket'] = $bucket;
}

function login_ok(): void {
    unset($_SESSION['login_bucket']);
    session_regenerate_id(true);
}

function e(?string $v): string {
    return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
}

function now(): string {
    return date('Y-m-d H:i:s');
}

function today(): string {
    return date('Y-m-d');
}

function redirect(string $path): void {
    header('Location: ' . $path);
    exit;
}

function json_out(array $data, int $code = 200): void {
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data);
    exit;
}

function set_flash(string $type, string $msg): void {
    $_SESSION['flash'][] = ['type' => $type, 'msg' => $msg];
}

function get_flashes(): array {
    $f = $_SESSION['flash'] ?? [];
    unset($_SESSION['flash']);
    return $f;
}

function current_user(): ?array {
    if (empty($_SESSION['uid'])) return null;
    $st = db()->prepare('SELECT * FROM users WHERE id = ?');
    $st->execute([$_SESSION['uid']]);
    $u = $st->fetch();
    if (!$u) { unset($_SESSION['uid']); return null; }
    return $u;
}

function require_login(): array {
    $u = current_user();
    if (!$u) redirect('index.php');
    return $u;
}

function require_role(array $roles): array {
    $u = require_login();
    if (!in_array($u['role'], $roles, true)) {
        redirect('dashboard.php');
    }
    return $u;
}

function is_admin(array $u): bool { return $u['role'] === 'admin'; }
function is_chair(array $u): bool { return in_array($u['role'], ['chair', 'admin'], true); }
function is_delegate(array $u): bool { return $u['role'] === 'delegate'; }

function get_user(int $id): ?array {
    $st = db()->prepare('SELECT * FROM users WHERE id = ?');
    $st->execute([$id]);
    return $st->fetch() ?: null;
}

function get_committee(?int $id): ?array {
    if (!$id) return null;
    $st = db()->prepare('SELECT * FROM committees WHERE id = ?');
    $st->execute([$id]);
    return $st->fetch() ?: null;
}

function committee_name(?int $id): string {
    $c = get_committee($id);
    return $c ? $c['name'] : '—';
}

function my_committees(array $u): array {
    if (($u['role'] ?? '') === 'admin') {
        return db()->query('SELECT * FROM committees ORDER BY type, name')->fetchAll();
    }
    $st = db()->prepare('SELECT * FROM committees WHERE chair_id = ? ORDER BY type, name');
    $st->execute([(int)$u['id']]);
    $rows = $st->fetchAll();
    // Fallback: if chair has users.committee_id set, include that committee too
    if (!$rows && !empty($u['committee_id'])) {
        $c = get_committee((int)$u['committee_id']);
        if ($c) $rows = [$c];
    }
    return $rows;
}

function active_vote_for(int $committee_id): ?array {
    $st = db()->prepare("SELECT * FROM resolutions WHERE committee_id = ? AND status = 'voting' ORDER BY id DESC LIMIT 1");
    $st->execute([$committee_id]);
    return $st->fetch() ?: null;
}

function resolution_counts(int $res_id): array {
    $st = db()->prepare('SELECT choice, COUNT(*) c FROM votes WHERE resolution_id = ? GROUP BY choice');
    $st->execute([$res_id]);
    $c = ['for' => 0, 'against' => 0, 'neutral' => 0];
    foreach ($st->fetchAll() as $r) { $c[$r['choice']] = (int)$r['c']; }
    return $c;
}

function delegates_in_committee(int $committee_id): array {
    $st = db()->prepare("SELECT * FROM users WHERE role='delegate' AND committee_id = ? AND allocation_status != 'unassigned' ORDER BY full_name");
    $st->execute([$committee_id]);
    return $st->fetchAll();
}

function unassigned_delegates(): array {
    $st = db()->query("SELECT * FROM users WHERE role='delegate' AND allocation_status = 'unassigned' ORDER BY full_name");
    return $st->fetchAll();
}

function timer_state(int $committee_id, string $key): array {
    $st = db()->prepare('SELECT * FROM timers WHERE committee_id = ? AND timer_key = ?');
    $st->execute([$committee_id, $key]);
    $t = $st->fetch();
    if (!$t) {
        return ['running' => 0, 'remaining' => 0, 'duration' => 0, 'label' => ''];
    }
    $remaining = (int)$t['duration'];
    if ($t['running'] && $t['started_at']) {
        $elapsed = strtotime(now()) - strtotime($t['started_at']);
        $remaining = max(0, (int)$t['duration'] - $elapsed);
    }
    return ['running' => (int)$t['running'], 'remaining' => $remaining, 'duration' => (int)$t['duration'], 'label' => (string)$t['label']];
}

function active_placards(int $committee_id): array {
    $st = db()->prepare("SELECT p.*, u.full_name, u.country FROM placards p JOIN users u ON u.id = p.delegate_id WHERE p.committee_id = ? AND p.status = 'pending' ORDER BY p.raised_at ASC");
    $st->execute([$committee_id]);
    return $st->fetchAll();
}

function notify_user(int $uid, string $type, string $message, string $link = ''): void {
    $st = db()->prepare('INSERT INTO notifications (user_id, type, message, link, created_at) VALUES (?,?,?,?,?)');
    $st->execute([$uid, $type, $message, $link, now()]);
}

function unread_count(int $uid): int {
    $st = db()->prepare('SELECT COUNT(*) c FROM notifications WHERE user_id = ? AND read = 0');
    $st->execute([$uid]);
    return (int)$st->fetch()['c'];
}

function fmt_time(int $sec): string {
    $m = intdiv($sec, 60); $s = $sec % 60;
    return sprintf('%02d:%02d', $m, $s);
}

function get_committee_session(int $committee_id): array {
    $st = db()->prepare('SELECT * FROM committee_sessions WHERE committee_id=?');
    $st->execute([$committee_id]);
    $row = $st->fetch();
    if ($row) {
        if (empty($row['phase'])) $row['phase'] = $row['mode'] === 'mod' ? 'moderated' : ($row['mode'] === 'unmod' ? 'unmoderated' : 'gsl');
        return $row;
    }
    return [
        'committee_id' => $committee_id,
        'mode' => 'gsl',
        'phase' => 'gsl',
        'label' => '',
        'speaker_seconds' => 60,
        'total_seconds' => 600,
        'status' => 'idle',
    ];
}

function set_committee_session(int $committee_id, string $mode, string $label = '', int $speakerSec = 60, int $totalSec = 600, string $status = 'active'): void {
    $st = db()->prepare('SELECT id FROM committee_sessions WHERE committee_id=?');
    $st->execute([$committee_id]);
    if ($st->fetch()) {
        db()->prepare('UPDATE committee_sessions SET mode=?, label=?, speaker_seconds=?, total_seconds=?, status=?, updated_at=? WHERE committee_id=?')
            ->execute([$mode, $label, $speakerSec, $totalSec, $status, now(), $committee_id]);
    } else {
        db()->prepare('INSERT INTO committee_sessions (committee_id, mode, label, speaker_seconds, total_seconds, status, updated_at) VALUES (?,?,?,?,?,?,?)')
            ->execute([$committee_id, $mode, $label, $speakerSec, $totalSec, $status, now()]);
    }
}

function ensure_timer(int $committee_id, string $key, string $label, int $duration = 90): void {
    $st = db()->prepare('SELECT id FROM timers WHERE committee_id=? AND timer_key=?');
    $st->execute([$committee_id, $key]);
    if (!$st->fetch()) {
        db()->prepare('INSERT INTO timers (committee_id, timer_key, label, duration, running, updated_at) VALUES (?,?,?,?,0,?)')
            ->execute([$committee_id, $key, $label, $duration, now()]);
    }
}

function amendment_diff_html(string $text): string {
    // Supports markers: [-deleted-] and {+inserted+} or plain text
    $html = e($text);
    $html = preg_replace('/\[-(.+?)-\]/s', '<span class="del">$1</span>', $html) ?? $html;
    $html = preg_replace('/\{\+(.+?)\+\}/s', '<span class="ins">$1</span>', $html) ?? $html;
    return $html;
}

function amendments_for(int $resolution_id): array {
    $st = db()->prepare('SELECT a.*, u.full_name, u.country FROM amendments a JOIN users u ON u.id=a.delegate_id WHERE a.resolution_id=? ORDER BY a.created_at DESC');
    $st->execute([$resolution_id]);
    return $st->fetchAll();
}

function can_edit_resolution(array $user, array $res): bool {
    if ((int)$res['delegate_id'] === (int)$user['id']) return true;
    $st = db()->prepare('SELECT id FROM resolution_collabs WHERE resolution_id=? AND delegate_id=?');
    $st->execute([(int)$res['id'], (int)$user['id']]);
    return (bool)$st->fetch();
}


function roll_call_board(int $resolution_id, int $committee_id): array {
    $delegates = delegates_in_committee($committee_id);
    $st = db()->prepare('SELECT delegate_id, choice FROM votes WHERE resolution_id=?');
    $st->execute([$resolution_id]);
    $map = [];
    foreach ($st->fetchAll() as $v) $map[(int)$v['delegate_id']] = $v['choice'];
    $board = [];
    foreach ($delegates as $d) {
        $board[] = [
            'id' => (int)$d['id'],
            'full_name' => $d['full_name'],
            'country' => $d['country'],
            'choice' => $map[(int)$d['id']] ?? null,
        ];
    }
    return $board;
}

const COUNTRIES = [
    'India','United States','United Kingdom','France','Germany','China','Russia','Japan','Brazil','Canada',
    'Australia','Italy','Spain','Mexico','South Africa','Nigeria','Egypt','Kenya','Singapore','South Korea',
    'Indonesia','Turkey','Saudi Arabia','Argentina','Sweden','Norway','Netherlands','Switzerland','Pakistan','Bangladesh',
    'United Arab Emirates','Israel','Poland','Portugal','Greece','Thailand','Vietnam','Philippines','New Zealand','Ireland',
];

const SCIENCE_COMMITTEES = ['Physics', 'Chemistry', 'Biology', 'Computer'];

function default_password_for(string $name): string {
    return strtolower(preg_replace('/[^A-Za-z0-9]/', '', $name)) . '2026';
}

function icon(string $name, int $size = 18): string {
    $paths = [
        'home' => '<path d="M3 9l9-7 9 7v11a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"/><polyline points="9 22 9 12 15 12 15 22"/>',
        'grid' => '<rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/><rect x="14" y="14" width="7" height="7" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/>',
        'users' => '<path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/>',
        'file' => '<path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="16" y1="13" x2="8" y2="13"/><line x1="16" y1="17" x2="8" y2="17"/>',
        'bell' => '<path d="M18 8A6 6 0 0 0 6 8c0 7-3 9-3 9h18s-3-2-3-9"/><path d="M13.73 21a2 2 0 0 1-3.46 0"/>',
        'clock' => '<circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/>',
        'award' => '<circle cx="12" cy="8" r="7"/><polyline points="8.21 13.89 7 23 12 20 17 23 15.79 13.88"/>',
        'flag' => '<path d="M4 15s1-1 4-1 5 2 8 2 4-1 4-1V3s-1 1-4 1-5-2-8-2-4 1-4 1z"/><line x1="4" y1="22" x2="4" y2="15"/>',
        'layers' => '<polygon points="12 2 2 7 12 12 22 7 12 2"/><polyline points="2 17 12 22 22 17"/><polyline points="2 12 12 17 22 12"/>',
        'megaphone' => '<path d="M3 11l18-5v12L3 14v-3z"/><path d="M11.6 16.8a3 3 0 1 1-5.8-1.6"/>',
        'database' => '<ellipse cx="12" cy="5" rx="9" ry="3"/><path d="M21 12c0 1.66-4 3-9 3s-9-1.34-9-3"/><path d="M3 5v14c0 1.66 4 3 9 3s9-1.34 9-3V5"/>',
        'sliders' => '<line x1="4" y1="21" x2="4" y2="14"/><line x1="4" y1="10" x2="4" y2="3"/><line x1="12" y1="21" x2="12" y2="12"/><line x1="12" y1="8" x2="12" y2="3"/><line x1="20" y1="21" x2="20" y2="16"/><line x1="20" y1="12" x2="20" y2="3"/><line x1="1" y1="14" x2="7" y2="14"/><line x1="9" y1="8" x2="15" y2="8"/><line x1="17" y1="16" x2="23" y2="16"/>',
        'logout' => '<path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><polyline points="16 17 21 12 16 7"/><line x1="21" y1="12" x2="9" y2="12"/>',
        'check' => '<polyline points="20 6 9 17 4 12"/>',
        'x' => '<line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/>',
        'plus' => '<line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/>',
        'chevron' => '<polyline points="6 9 12 15 18 9"/>',
        'refresh' => '<path d="M23 4v6h-6"/><path d="M1 20v-6h6"/><path d="M3.51 9a9 9 0 0 1 14.85-3.36L23 10"/><path d="M1 14l4.64 4.36A9 9 0 0 0 20.49 15"/>',
        'message' => '<path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/>',
        'thumbs-up' => '<path d="M14 9V5a3 3 0 0 0-3-3l-4 9v11h11.28a2 2 0 0 0 2-1.7l1.38-9a2 2 0 0 0-2-2.3z"/><line x1="7" y1="22" x2="7" y2="11"/>',
        'thumbs-down' => '<path d="M10 15v4a3 3 0 0 0 3 3l4-9V2H5.72a2 2 0 0 0-2 1.7l-1.38 9a2 2 0 0 0 2 2.3z"/><line x1="17" y1="2" x2="17" y2="13"/>',
        'target' => '<circle cx="12" cy="12" r="10"/><circle cx="12" cy="12" r="6"/><circle cx="12" cy="12" r="2"/>',
        'bookmark' => '<path d="M19 21l-7-5-7 5V5a2 2 0 0 1 2-2h10a2 2 0 0 1 2 2z"/>',
        'shield' => '<path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/>',
        'upload' => '<path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="17 8 12 3 7 8"/><line x1="12" y1="3" x2="12" y2="15"/>',
        'eye' => '<path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/>',
        'play' => '<polygon points="5 3 19 12 5 21 5 3"/>',
        'pause' => '<rect x="6" y="4" width="4" height="16"/><rect x="14" y="4" width="4" height="16"/>',
        'monitor' => '<rect x="2" y="3" width="20" height="14" rx="2"/><line x1="8" y1="21" x2="16" y2="21"/><line x1="12" y1="17" x2="12" y2="21"/>',
        'zap' => '<polygon points="13 2 3 14 12 14 11 22 21 10 12 10 13 2"/>',
        'download' => '<path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" y1="15" x2="12" y2="3"/>',
        'edit' => '<path d="M12 20h9"/><path d="M16.5 3.5a2.121 2.121 0 0 1 3 3L7 19l-4 1 1-4L16.5 3.5z"/>',
        'users2' => '<path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/>',
        'globe' => '<circle cx="12" cy="12" r="10"/><line x1="2" y1="12" x2="22" y2="12"/><path d="M12 2a15.3 15.3 0 0 1 4 10 15.3 15.3 0 0 1-4 10 15.3 15.3 0 0 1-4-10 15.3 15.3 0 0 1 4-10z"/>',
    ];
    $p = $paths[$name] ?? $paths['grid'];
    return '<svg class="ic" width="' . $size . '" height="' . $size . '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">' . $p . '</svg>';
}

$aiKey = getenv('SCIMUN_AI_KEY') ?: '';
$aiUrl = getenv('SCIMUN_AI_URL') ?: 'https://api.openai.com/v1/chat/completions';
$aiModel = getenv('SCIMUN_AI_MODEL') ?: 'gpt-4o-mini';
if (file_exists(__DIR__ . '/ai_config.php')) require __DIR__ . '/ai_config.php';
define('AI_API_KEY', $aiKey);
define('AI_API_URL', $aiUrl);
define('AI_MODEL', $aiModel);

function ai_available(): bool {
    return AI_API_KEY !== '' && AI_API_URL !== '';
}

function ai_chat(array $messages, string $systemPrompt = '', float $temperature = 0.7, int $maxTokens = 1500): ?string {
    if (!ai_available()) return null;
    if (!function_exists('curl_init')) return null;
    $payload = ['model' => AI_MODEL, 'temperature' => $temperature, 'max_tokens' => $maxTokens, 'messages' => []];
    if ($systemPrompt) $payload['messages'][] = ['role' => 'system', 'content' => $systemPrompt];
    foreach ($messages as $m) $payload['messages'][] = $m;
    $ch = curl_init();
    curl_setopt_array($ch, [
        CURLOPT_URL => AI_API_URL,
        CURLOPT_POST => true,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER => [
            'Content-Type: application/json',
            'Authorization: Bearer ' . AI_API_KEY,
        ],
        CURLOPT_POSTFIELDS => json_encode($payload),
        CURLOPT_TIMEOUT => 30,
    ]);
    $resp = curl_exec($ch);
    $err = curl_error($ch);
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    if ($err || $code !== 200) return null;
    $data = json_decode($resp, true);
    return $data['choices'][0]['message']['content'] ?? null;
}
