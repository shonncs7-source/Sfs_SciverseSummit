<?php
require_once __DIR__ . '/config.php';

if (db_ready() && empty($_GET['force'])) {
    redirect('index.php');
}

$db = db();
$db->exec('PRAGMA journal_mode = WAL');

$schema = <<<'SQL'
CREATE TABLE IF NOT EXISTS users (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    role TEXT NOT NULL DEFAULT 'delegate',
    full_name TEXT NOT NULL,
    email TEXT UNIQUE NOT NULL,
    username TEXT UNIQUE,
    password TEXT NOT NULL,
    mun_type TEXT,
    committee_id INTEGER,
    country TEXT,
    allocation_status TEXT NOT NULL DEFAULT 'unassigned',
    allocation_locked INTEGER NOT NULL DEFAULT 0,
    allocated_by INTEGER,
    allocated_at TEXT,
    created_at TEXT NOT NULL
);

CREATE TABLE IF NOT EXISTS committees (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    name TEXT NOT NULL,
    type TEXT NOT NULL DEFAULT 'normal',
    agenda TEXT,
    chair_id INTEGER,
    status TEXT NOT NULL DEFAULT 'active',
    created_at TEXT NOT NULL
);

CREATE TABLE IF NOT EXISTS allocations (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    delegate_id INTEGER NOT NULL,
    committee_id INTEGER NOT NULL,
    country TEXT,
    method TEXT NOT NULL DEFAULT 'chair',
    allocated_by INTEGER,
    created_at TEXT NOT NULL
);

CREATE TABLE IF NOT EXISTS gsl_entries (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    committee_id INTEGER NOT NULL,
    delegate_id INTEGER,
    speaker_name TEXT,
    country TEXT,
    position INTEGER NOT NULL DEFAULT 0,
    status TEXT NOT NULL DEFAULT 'waiting',
    added_at TEXT NOT NULL
);

CREATE TABLE IF NOT EXISTS attendance (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    committee_id INTEGER NOT NULL,
    delegate_id INTEGER NOT NULL,
    session_label TEXT NOT NULL,
    present INTEGER NOT NULL DEFAULT 0,
    marked_by INTEGER,
    created_at TEXT NOT NULL,
    UNIQUE(committee_id, delegate_id, session_label)
);

CREATE TABLE IF NOT EXISTS placards (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    committee_id INTEGER NOT NULL,
    delegate_id INTEGER NOT NULL,
    placard_type TEXT NOT NULL DEFAULT 'point',
    title TEXT,
    message TEXT,
    status TEXT NOT NULL DEFAULT 'pending',
    raised_at TEXT NOT NULL,
    handled_at TEXT,
    handled_by INTEGER
);

CREATE TABLE IF NOT EXISTS resolutions (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    committee_id INTEGER NOT NULL,
    delegate_id INTEGER NOT NULL,
    title TEXT NOT NULL,
    preamble TEXT,
    operative TEXT,
    sponsors TEXT,
    status TEXT NOT NULL DEFAULT 'draft',
    vote_mode TEXT NOT NULL DEFAULT 'electronic',
    created_at TEXT NOT NULL,
    submitted_at TEXT,
    voted_at TEXT
);

CREATE TABLE IF NOT EXISTS votes (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    resolution_id INTEGER NOT NULL,
    delegate_id INTEGER NOT NULL,
    choice TEXT NOT NULL,
    created_at TEXT NOT NULL,
    UNIQUE(resolution_id, delegate_id)
);

CREATE TABLE IF NOT EXISTS grades (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    committee_id INTEGER NOT NULL,
    delegate_id INTEGER NOT NULL,
    criteria TEXT,
    overall REAL DEFAULT 0,
    comment TEXT,
    graded_by INTEGER,
    created_at TEXT NOT NULL,
    updated_at TEXT NOT NULL
);

CREATE TABLE IF NOT EXISTS blocks (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    committee_id INTEGER NOT NULL,
    founder_id INTEGER NOT NULL,
    name TEXT NOT NULL,
    code TEXT UNIQUE NOT NULL,
    description TEXT,
    created_at TEXT NOT NULL
);

CREATE TABLE IF NOT EXISTS block_members (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    block_id INTEGER NOT NULL,
    delegate_id INTEGER NOT NULL,
    role TEXT NOT NULL DEFAULT 'member',
    joined_at TEXT NOT NULL,
    UNIQUE(block_id, delegate_id)
);

CREATE TABLE IF NOT EXISTS timers (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    committee_id INTEGER NOT NULL,
    timer_key TEXT NOT NULL,
    label TEXT,
    duration INTEGER NOT NULL DEFAULT 0,
    running INTEGER NOT NULL DEFAULT 0,
    started_at TEXT,
    updated_at TEXT NOT NULL,
    UNIQUE(committee_id, timer_key)
);

CREATE TABLE IF NOT EXISTS notifications (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    user_id INTEGER NOT NULL,
    type TEXT,
    message TEXT NOT NULL,
    link TEXT DEFAULT '',
    read INTEGER NOT NULL DEFAULT 0,
    created_at TEXT NOT NULL
);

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

CREATE TABLE IF NOT EXISTS committee_sessions (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    committee_id INTEGER NOT NULL,
    mode TEXT NOT NULL DEFAULT 'gsl',
    label TEXT,
    speaker_seconds INTEGER DEFAULT 60,
    total_seconds INTEGER DEFAULT 600,
    status TEXT NOT NULL DEFAULT 'idle',
    updated_at TEXT NOT NULL,
    UNIQUE(committee_id)
);
SQL;

$db->exec($schema);

function seed_user(array $data): int {
    $st = db()->prepare('SELECT id FROM users WHERE email = ?');
    $st->execute([$data['email']]);
    $row = $st->fetch();
    if ($row) return (int)$row['id'];
    $st = db()->prepare('INSERT INTO users (role, full_name, email, username, password, created_at) VALUES (?,?,?,?,?,?)');
    $st->execute([$data['role'], $data['full_name'], $data['email'], $data['username'], $data['password'], now()]);
    return (int)db()->lastInsertId();
}

function seed_committee(string $name, string $type, string $agenda, ?int $chairId): int {
    $st = db()->prepare('SELECT id FROM committees WHERE LOWER(name) = LOWER(?)');
    $st->execute([$name]);
    $row = $st->fetch();
    if ($row) return (int)$row['id'];
    db()->prepare('INSERT INTO committees (name, type, agenda, chair_id, status, created_at) VALUES (?,?,?,?,?,?)')
        ->execute([$name, $type, $agenda, $chairId, 'active', now()]);
    return (int)db()->lastInsertId();
}

function seed_timer(int $cid): void {
    $st = db()->prepare('SELECT id FROM timers WHERE committee_id=? AND timer_key=?');
    $st->execute([$cid, 'gsl']);
    if (!$st->fetch()) {
        db()->prepare('INSERT INTO timers (committee_id, timer_key, label, duration, running, updated_at) VALUES (?,?,?,?,?,?)')
            ->execute([$cid, 'gsl', 'GSL Speaking', 90, 0, now()]);
    }
}

function seed_allocation(int $did, int $cid, string $country, string $method, int $by): void {
    $st = db()->prepare('SELECT id FROM allocations WHERE delegate_id=? AND committee_id=?');
    $st->execute([$did, $cid]);
    if (!$st->fetch()) {
        db()->prepare('INSERT INTO allocations (delegate_id, committee_id, country, method, allocated_by, created_at) VALUES (?,?,?,?,?,?)')
            ->execute([$did, $cid, $country, $method, $by, now()]);
    }
}

$adminId = seed_user(['role' => 'admin', 'full_name' => 'Conference Administrator', 'email' => 'admin@scimun.com', 'username' => 'admin', 'password' => password_hash('admin123', PASSWORD_DEFAULT)]);
$chairId = seed_user(['role' => 'chair', 'full_name' => 'Sam Carter', 'email' => 'chair@scimun.com', 'username' => 'chair', 'password' => password_hash('chair123', PASSWORD_DEFAULT)]);
$aaravId = seed_user(['role' => 'delegate', 'full_name' => 'Aarav Mehta', 'email' => 'aarav@demo.com', 'username' => 'aarav', 'password' => password_hash('demo123', PASSWORD_DEFAULT)]);
$zaraId = seed_user(['role' => 'delegate', 'full_name' => 'Zara Khan', 'email' => 'zara@demo.com', 'username' => 'zara', 'password' => password_hash('demo123', PASSWORD_DEFAULT)]);

$scienceAgendas = [
    'Physics' => 'Quantum Technologies & Energy Futures',
    'Chemistry' => 'Sustainable Chemistry & Climate Solutions',
    'Biology' => 'Global Health, Biotech & Pandemics',
    'Computer' => 'Artificial Intelligence & Digital Governance',
];
$physicsId = 0;
foreach (SCIENCE_COMMITTEES as $i => $sc) {
    $id = seed_committee($sc, 'science', $scienceAgendas[$sc], $chairId);
    if ($i === 0) $physicsId = $id;
}
$unescoId = seed_committee('UNESCO', 'normal', 'Education, Science & Culture for Peace', null);

seed_allocation($aaravId, $physicsId, 'India', 'self', $aaravId);
seed_allocation($zaraId, $unescoId, 'France', 'chair', $chairId);

db()->prepare('UPDATE users SET mun_type=?, committee_id=?, country=?, allocation_status=?, allocation_locked=1, allocated_by=?, allocated_at=? WHERE id=?')
    ->execute(['science', $physicsId, 'India', 'self', $aaravId, now(), $aaravId]);
db()->prepare('UPDATE users SET mun_type=?, committee_id=?, country=?, allocation_status=?, allocation_locked=1, allocated_by=?, allocated_at=? WHERE id=?')
    ->execute(['normal', $unescoId, 'France', 'allocated', $chairId, now(), $zaraId]);

seed_timer($physicsId);
seed_timer($unescoId);

set_flash('success', 'SciMUN Ecosystem installed successfully. Log in below!');
redirect('index.php');
