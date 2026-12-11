<?php
/* Core: config, DB, schema, auth, CSRF, audit hash-chain, workflow engine, analytics helpers. */
declare(strict_types=1);

$CFG = require __DIR__ . '/../config.php';
date_default_timezone_set($CFG['timezone']);
require_once __DIR__ . '/fields.php';
require_once __DIR__ . '/plus.php';
require_once __DIR__ . '/mailer.php';

/* Sessions live in the database, so sign-ins survive restarts (Render free sleeps after 15 idle minutes). */
final class DbSessionHandler implements SessionHandlerInterface
{
    private bool $ready = false;
    private function pdo(): PDO
    {
        $pdo = db();
        if (!$this->ready) {
            try { $pdo->query('SELECT 1 FROM sessions LIMIT 1'); }
            catch (Throwable $e) { $pdo->exec('CREATE TABLE sessions (id VARCHAR(128) PRIMARY KEY, data TEXT, ts INT)'); }
            $this->ready = true;
        }
        return $pdo;
    }
    public function open(string $path, string $name): bool { return true; }
    public function close(): bool { return true; }
    public function read(string $id): string|false
    {
        $st = $this->pdo()->prepare('SELECT data FROM sessions WHERE id=? AND ts>?');
        $st->execute([$id, time() - (int)ini_get('session.gc_maxlifetime')]);
        return (string)($st->fetchColumn() ?: '');
    }
    public function write(string $id, string $data): bool
    {
        $pdo = $this->pdo();
        $pdo->prepare('DELETE FROM sessions WHERE id=?')->execute([$id]);
        return $pdo->prepare('INSERT INTO sessions (id, data, ts) VALUES (?,?,?)')->execute([$id, $data, time()]);
    }
    public function destroy(string $id): bool { $this->pdo()->prepare('DELETE FROM sessions WHERE id=?')->execute([$id]); return true; }
    public function gc(int $max): int|false { $st = $this->pdo()->prepare('DELETE FROM sessions WHERE ts<?'); $st->execute([time() - $max]); return $st->rowCount(); }
}

header('X-Frame-Options: SAMEORIGIN');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: same-origin');

/* ------------------------------------------------------------------ roles & levels */
const ROLES = [
    'faculty' => 'Faculty',
    'srh'     => 'School Research Head',
    'dean'    => 'School Dean',
    'urd'     => 'University Research Dean',
    'iqac'    => 'IQAC',
    'admin'   => 'Administrator',
];
const LEVELS = [
    1 => ['role' => 'srh',  'label' => 'School Research Head',     'short' => 'Research Head'],
    2 => ['role' => 'dean', 'label' => 'School Dean',              'short' => 'Dean'],
    3 => ['role' => 'urd',  'label' => 'University Research Dean', 'short' => 'Univ. Research Dean'],
    4 => ['role' => 'iqac', 'label' => 'IQAC Verification',        'short' => 'IQAC'],
];
const ACTION_LABELS = [
    'SUBMIT'         => 'Submitted',
    'RESUBMIT'       => 'Resubmitted after revision',
    'FORWARD'        => 'Approved & forwarded',
    'FINAL_APPROVE'  => 'Final approval (IQAC verified)',
    'RETURN_FACULTY' => 'Returned to faculty for revision',
    'RETURN_PREV'    => 'Sent back to previous level',
    'REJECT'         => 'Rejected',
    'COMMENT'        => 'Comment added',
    'WITHDRAW'       => 'Withdrawn by faculty',
    'ESCALATED'      => 'SLA breached — escalated',
];
const REVIEW_CHECKLIST = [
    'affiliation' => 'ADYPU affiliation verified on the publication',
    'indexing'    => 'Indexing / quartile verified on the official database',
    'proof'       => 'Proof document matches the details entered',
    'duplicate'   => 'Not a duplicate of another ADYPU entry',
    'predatory'   => 'Journal / publisher is not on a predatory or cloned list',
];

/* ------------------------------------------------------------------ database */
function db(): PDO
{
    static $pdo = null;
    global $CFG;
    if ($pdo) return $pdo;
    if ($CFG['db_driver'] === 'mysql') {
        $m = $CFG['mysql'];
        $opt = [];
        if (!empty($m['ssl'])) {
            foreach (['/etc/ssl/certs/ca-certificates.crt', '/etc/pki/tls/certs/ca-bundle.crt', '/etc/ssl/cert.pem'] as $ca) if (is_file($ca)) { $opt[PDO::MYSQL_ATTR_SSL_CA] = $ca; break; }
            $opt[PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT] = true;
        }
        $pdo = new PDO("mysql:host={$m['host']};port={$m['port']};dbname={$m['dbname']};charset=utf8mb4", $m['user'], $m['pass'], $opt);
        $pdo->exec("SET time_zone = '+05:30'");
    } else {
        $dir = dirname($CFG['sqlite_path']);
        if (!is_dir($dir)) mkdir($dir, 0775, true);
        $pdo = new PDO('sqlite:' . $CFG['sqlite_path']);
        $pdo->exec('PRAGMA journal_mode=WAL; PRAGMA foreign_keys=ON;');
    }
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
    $fresh = ensure_schema($pdo);
    migrate($pdo);
    if ($fresh) {
        require_once __DIR__ . '/seed.php';
        seed_base($pdo);
        if ($CFG['seed_demo_data']) seed_demo();
    }
    return $pdo;
}
function q(string $sql, array $p = []): PDOStatement { $s = db()->prepare($sql); $s->execute($p); return $s; }
function one(string $sql, array $p = []): ?array { $r = q($sql, $p)->fetch(); return $r ?: null; }
function all(string $sql, array $p = []): array { return q($sql, $p)->fetchAll(); }
function val(string $sql, array $p = []) { $r = q($sql, $p)->fetchColumn(); return $r === false ? null : $r; }
function insert(string $table, array $row): int
{
    $cols = array_keys($row);
    q("INSERT INTO $table (" . implode(',', $cols) . ") VALUES (" . implode(',', array_fill(0, count($cols), '?')) . ")", array_values($row));
    return (int)db()->lastInsertId();
}
function update(string $table, array $row, int $id): void
{
    $set = implode(',', array_map(fn($c) => "$c=?", array_keys($row)));
    q("UPDATE $table SET $set WHERE id=?", [...array_values($row), $id]);
}

function ensure_schema(PDO $pdo): bool
{
    global $CFG;
    try { $pdo->query('SELECT 1 FROM audit_log LIMIT 1'); return false; } catch (Throwable $e) {}
    $mysql = $CFG['db_driver'] === 'mysql';
    $PK = $mysql ? 'INT AUTO_INCREMENT PRIMARY KEY' : 'INTEGER PRIMARY KEY AUTOINCREMENT';
    $T = $mysql ? ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4' : '';
    $sql = [
        "CREATE TABLE schools (id $PK, code VARCHAR(20) NOT NULL UNIQUE, name VARCHAR(190) NOT NULL, departments TEXT, active INT DEFAULT 1)$T",
        "CREATE TABLE users (id $PK, name VARCHAR(150) NOT NULL, email VARCHAR(190) NOT NULL UNIQUE, erp_id VARCHAR(40), password_hash VARCHAR(255) NOT NULL,
            role VARCHAR(20) NOT NULL, school_id INT NULL, department VARCHAR(150), designation VARCHAR(120), active INT DEFAULT 1,
            created_at VARCHAR(20), last_login VARCHAR(20))$T",
        "CREATE TABLE submissions (id $PK, ref_no VARCHAR(60) UNIQUE, user_id INT NOT NULL, school_id INT NOT NULL, department VARCHAR(150),
            ay VARCHAR(10), ptype VARCHAR(20), title TEXT, venue TEXT, authors TEXT, pub_date VARCHAR(20), indexing VARCHAR(255), quartile VARCHAR(60),
            doi TEXT, data TEXT, sdgs VARCHAR(100), proof_file VARCHAR(255), proof_name VARCHAR(255), proof_hash VARCHAR(64), proof_link TEXT,
            status VARCHAR(20) NOT NULL, current_level INT NOT NULL DEFAULT 1, returned_from INT NULL, version INT DEFAULT 1,
            dup_of TEXT, score INT DEFAULT 0, created_at VARCHAR(20), updated_at VARCHAR(20), stage_since VARCHAR(20), final_at VARCHAR(20))$T",
        "CREATE TABLE actions (id $PK, submission_id INT NOT NULL, level INT, actor_id INT, actor_name VARCHAR(255), actor_role VARCHAR(20),
            action VARCHAR(30), comment TEXT, checklist TEXT, from_stage VARCHAR(20), to_stage VARCHAR(20), created_at VARCHAR(20), ip VARCHAR(64))$T",
        "CREATE TABLE versions (id $PK, submission_id INT NOT NULL, version INT, snapshot TEXT, by_user INT, created_at VARCHAR(20))$T",
        "CREATE TABLE notifications (id $PK, user_id INT, submission_id INT, message TEXT, is_read INT DEFAULT 0, created_at VARCHAR(20))$T",
        "CREATE TABLE audit_log (id $PK, ts VARCHAR(20), user_id INT, user_name VARCHAR(150), role VARCHAR(20), event VARCHAR(60), entity VARCHAR(30),
            entity_id INT, details TEXT, ip VARCHAR(64), ua VARCHAR(255), prev_hash VARCHAR(64), hash VARCHAR(64))$T",
        "CREATE INDEX ix_sub_status ON submissions(status, current_level)",
        "CREATE INDEX ix_sub_school ON submissions(school_id)",
        "CREATE INDEX ix_act_sub ON actions(submission_id)",
        "CREATE INDEX ix_notif_user ON notifications(user_id, is_read)",
    ];
    foreach ($sql as $s) $pdo->exec($s);
    return true;
}

/* ------------------------------------------------------------------ helpers */
function e($s): string { return htmlspecialchars((string)($s ?? ''), ENT_QUOTES, 'UTF-8'); }
function now(): string { return date('Y-m-d H:i:s'); }
function ip(): string { return substr($_SERVER['REMOTE_ADDR'] ?? 'cli', 0, 64); }
function redirect(string $url): never { header("Location: $url"); exit; }
function flash(?string $msg = null, string $type = 'ok')
{
    if ($msg !== null) { $_SESSION['flash'] = [$msg, $type]; return null; }
    $f = $_SESSION['flash'] ?? null; unset($_SESSION['flash']); return $f;
}
function fmt_date(?string $d, bool $time = false): string
{
    if (!$d) return '—';
    $t = strtotime($d);
    return $time ? date('d M Y, h:i A', $t) : date('d M Y', $t);
}
function days_since(?string $d): float { return $d ? max(0, (time() - strtotime($d)) / 86400) : 0; }
function human_days(float $d): string
{
    if ($d < 1 / 24) return 'just now';
    if ($d < 1) return round($d * 24) . ' h';
    return round($d, 1) . ' d';
}
function school(int $id): ?array { static $c = []; return $c[$id] ??= one('SELECT * FROM schools WHERE id=?', [$id]); }
function schools(bool $activeOnly = true): array { return all('SELECT * FROM schools' . ($activeOnly ? ' WHERE active=1' : '') . ' ORDER BY id'); }
function base_url(): string
{
    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
    $dir = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/')), '/');
    return ($https ? 'https' : 'http') . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost') . $dir;
}

/* ------------------------------------------------------------------ CSRF */
function csrf_token(): string { return $_SESSION['csrf'] ??= bin2hex(random_bytes(16)); }
function csrf_field(): string { return '<input type="hidden" name="csrf" value="' . csrf_token() . '">'; }
function csrf_check(): void
{
    if (!hash_equals($_SESSION['csrf'] ?? '', $_POST['csrf'] ?? '')) { http_response_code(400); exit('Session expired. Please go back and reload the page.'); }
}

/* ------------------------------------------------------------------ auth */
function user(): ?array
{
    static $u = false;
    if ($u !== false) return $u;
    $u = isset($_SESSION['uid']) ? one('SELECT * FROM users WHERE id=? AND active=1', [$_SESSION['uid']]) : null;
    return $u;
}
function require_login(): array
{
    $u = user();
    if (!$u) redirect('login.php');
    // a one-time password must be replaced before anything else
    if (!empty($u['must_change_pw']) && !in_array(basename($_SERVER['SCRIPT_NAME'] ?? ''), ['change_password.php', 'logout.php'], true)) redirect('change_password.php');
    return $u;
}
function require_role(array $roles): array
{
    $u = require_login();
    if (!in_array($u['role'], $roles, true)) { http_response_code(403); require_once __DIR__ . '/layout.php'; page_head('Access denied'); echo '<div class="card"><h2>Access denied</h2><p>Your role does not have access to this page.</p></div>'; page_foot(); exit; }
    return $u;
}
function is_reviewer(array $u): bool { return in_array($u['role'], ['srh', 'dean', 'urd', 'iqac'], true); }
function role_level(string $role): ?int { foreach (LEVELS as $l => $d) if ($d['role'] === $role) return $l; return null; }
function is_school_scoped(array $u): bool { return in_array($u['role'], ['srh', 'dean'], true); }
function is_university_scoped(array $u): bool { return in_array($u['role'], ['urd', 'iqac', 'admin'], true); }

function can_view(array $u, array $s, bool $viaDelegation = true): bool
{
    if ((int)$s['user_id'] === (int)$u['id']) return true;
    if ($viaDelegation) foreach (delegators_of((int)$u['id']) as $d) if (can_view($d, $s, false)) return true;
    if (is_university_scoped($u)) return true;
    if (is_school_scoped($u)) return (int)$u['school_id'] === (int)$s['school_id'];
    return false;
}
function can_act(array $u, array $s): bool
{
    if ((int)$s['user_id'] === (int)$u['id']) return false;                 // nobody reviews their own record
    if ((int)($s['entered_by'] ?? 0) === (int)$u['id']) return false;       // nor one they entered for someone else
    if (can_act_direct($u, $s)) return true;
    $d = acting_for($u, $s);
    return $d !== null && (int)$d['id'] !== (int)$s['user_id'];             // nor through a delegation
}
/** True when nobody except the submitter holds the reviewer role for the current level (conflict of interest, or a vacant post). */
function needs_admin(array $s): bool
{
    if ($s['status'] !== 'PENDING') return false;
    $others = array_filter(reviewers_for((int)$s['current_level'], (int)$s['school_id']), fn($id) => (int)$id !== (int)$s['user_id']);
    return !$others;
}
function can_act_direct(array $u, array $s): bool
{
    if ($s['status'] !== 'PENDING') return false;
    if ((int)$s['user_id'] === (int)$u['id']) return false;
    if ((int)($s['entered_by'] ?? 0) === (int)$u['id']) return false;
    if ($u['role'] === 'admin') return needs_admin($s);
    $lvl = (int)$s['current_level'];
    if (!isset(LEVELS[$lvl]) || LEVELS[$lvl]['role'] !== $u['role']) return false;
    if ($lvl <= 2) return (int)$u['school_id'] === (int)$s['school_id'];
    return true;
}
/* SQL fragment limiting submissions to what a user may see */
function scope_sql(array $u, string $alias = 's'): array
{
    if (is_university_scoped($u)) return ['1=1', []];
    if (is_school_scoped($u)) return ["$alias.school_id=?", [(int)$u['school_id']]];
    return ["$alias.user_id=?", [(int)$u['id']]];
}

/* ------------------------------------------------------------------ tamper-evident audit log (SHA-256 hash chain) */
function audit_hash(array $r): string
{
    return hash('sha256', implode('|', [$r['prev_hash'], $r['ts'], $r['user_id'], $r['event'], $r['entity'], $r['entity_id'], $r['details']]));
}
function audit(string $event, string $entity = '', int $entityId = 0, array $details = [], ?array $actor = null, ?string $ts = null): void
{
    $actor = $actor ?? user();
    $prev = val('SELECT hash FROM audit_log ORDER BY id DESC LIMIT 1') ?? str_repeat('0', 64);
    $r = [
        'ts' => $ts ?? now(), 'user_id' => (int)($actor['id'] ?? 0), 'user_name' => mb_substr((string)($actor['name'] ?? 'system'), 0, 150),
        'role' => $actor['role'] ?? 'system', 'event' => $event, 'entity' => $entity, 'entity_id' => $entityId,
        'details' => json_encode($details, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        'ip' => ip(), 'ua' => substr($_SERVER['HTTP_USER_AGENT'] ?? 'cli', 0, 255), 'prev_hash' => $prev,
    ];
    $r['hash'] = audit_hash($r);
    insert('audit_log', $r);
}
/* returns [ok(bool), checked(int), firstBrokenId|null] */
function audit_verify(): array
{
    $prev = str_repeat('0', 64); $n = 0;
    foreach (q('SELECT * FROM audit_log ORDER BY id')->fetchAll() as $r) {
        $n++;
        if ($r['prev_hash'] !== $prev || audit_hash($r) !== $r['hash']) return [false, $n, (int)$r['id']];
        $prev = $r['hash'];
    }
    return [true, $n, null];
}

/* ------------------------------------------------------------------ notifications */
function notify(array $userIds, int $sid, string $msg, ?string $ts = null): void
{
    foreach (array_unique($userIds) as $uid) if ($uid) insert('notifications', ['user_id' => $uid, 'submission_id' => $sid, 'message' => $msg, 'is_read' => 0, 'created_at' => $ts ?? now()]);
}
function reviewers_for(int $level, int $schoolId): array
{
    if (!isset(LEVELS[$level])) return [];
    $role = LEVELS[$level]['role'];
    $ids = $level <= 2
        ? array_column(all('SELECT id FROM users WHERE role=? AND school_id=? AND active=1', [$role, $schoolId]), 'id')
        : array_column(all('SELECT id FROM users WHERE role=? AND active=1', [$role]), 'id');
    foreach ($ids as $id) $ids = array_merge($ids, delegates_of((int)$id));
    return array_values(array_unique($ids));
}
function unread_count(int $uid): int { return (int)val('SELECT COUNT(*) FROM notifications WHERE user_id=? AND is_read=0', [$uid]); }

/* ------------------------------------------------------------------ stage helpers */
function stage_key(array $s): string
{
    return match ($s['status']) {
        'PENDING' => 'L' . $s['current_level'],
        default => $s['status'],
    };
}
function stage_label(array $s): string
{
    return match ($s['status']) {
        'PENDING'   => 'Pending · ' . LEVELS[(int)$s['current_level']]['label'],
        'RETURNED'  => 'Returned for revision',
        'REJECTED'  => 'Rejected',
        'APPROVED'  => 'Approved & IQAC verified',
        'WITHDRAWN' => 'Withdrawn',
        default => $s['status'],
    };
}
function status_badge(array $s): string
{
    $cls = match ($s['status']) { 'PENDING' => 'b-pending', 'RETURNED' => 'b-returned', 'REJECTED' => 'b-rejected', 'APPROVED' => 'b-approved', default => 'b-muted' };
    $over = is_overdue($s) ? ' <span class="badge b-overdue" title="Past SLA">OVERDUE</span>' : '';
    return '<span class="badge ' . $cls . '">' . e(stage_label($s)) . '</span>' . $over;
}
function is_overdue(array $s): bool
{
    global $CFG;
    return $s['status'] === 'PENDING' && days_since($s['stage_since']) > ($CFG['sla_days'][(int)$s['current_level']] ?? 5);
}
/* progress 0..100 through the 4 levels */
function progress_pct(array $s): int
{
    return match ($s['status']) {
        'APPROVED' => 100, 'REJECTED' => 100,
        'RETURNED' => (int)round(((int)($s['returned_from'] ?? 1) - 1) / 4 * 100),
        default => (int)round(((int)$s['current_level'] - 1) / 4 * 100),
    };
}
function progress_bar(array $s): string
{
    $out = '<div class="pipe" title="' . e(stage_label($s)) . '">';
    for ($l = 1; $l <= 4; $l++) {
        $c = 'todo';
        if ($s['status'] === 'APPROVED') $c = 'done';
        elseif ($s['status'] === 'REJECTED') $c = $l < (int)$s['current_level'] ? 'done' : ($l === (int)$s['current_level'] ? 'bad' : 'todo');
        elseif ($s['status'] === 'RETURNED') { $rl = (int)($s['returned_from'] ?? 1); $c = $l < $rl ? 'done' : ($l === $rl ? 'ret' : 'todo'); }
        elseif ($s['status'] === 'PENDING') $c = $l < (int)$s['current_level'] ? 'done' : ($l === (int)$s['current_level'] ? 'now' : 'todo');
        $out .= '<i class="' . $c . '" title="' . e(LEVELS[$l]['label']) . '"></i>';
    }
    return $out . '</div>';
}

/* ------------------------------------------------------------------ audit-readiness score & duplicate detection */
function readiness_score(array $s): array
{
    $data = json_decode($s['data'] ?? '{}', true) ?: [];
    $t = pub_type($s['ptype']);
    $notes = []; $score = 0;
    $req = array_filter($t['fields'], fn($f) => $f[2]);
    $filled = count(array_filter(array_keys($req), fn($k) => trim((string)($data[$k] ?? '')) !== ''));
    $score += (int)round(35 * $filled / max(1, count($req)));
    if ($filled < count($req)) $notes[] = (count($req) - $filled) . ' required field(s) empty';
    $optional = array_filter($t['fields'], fn($f) => !$f[2]);
    if ($optional) { $of = count(array_filter(array_keys($optional), fn($k) => trim((string)($data[$k] ?? '')) !== '')); $score += (int)round(10 * $of / count($optional)); }
    if (!empty($s['proof_file'])) $score += 25; else $notes[] = 'No proof file uploaded';
    if (!empty($s['proof_link'])) $score += 5; else $notes[] = 'No proof link';
    if (preg_match('~10\.\d{4,9}/\S+~', (string)$s['doi'])) $score += 10; elseif (in_array($s['ptype'], ['journal', 'conf'], true)) $notes[] = 'DOI not in standard 10.xxxx/ format';
    else $score += 10;
    $aff = $data['affiliation'] ?? ($data['institution'] ?? 'Yes');
    if (stripos((string)$aff, 'no') === 0) $notes[] = 'ADYPU affiliation not printed'; else $score += 10;
    if (!empty($s['sdgs'])) $score += 5;
    if (!empty($s['watch_flag'])) { $score -= 25; $notes[] = 'Watchlist match: ' . $s['watch_flag']; }
    if (!empty($s['dup_of'])) { $score -= 15; $notes[] = 'Possible duplicate of ' . $s['dup_of']; }
    return [max(0, min(100, $score)), $notes];
}
function score_chip(int $sc): string
{
    $c = $sc >= 80 ? 'good' : ($sc >= 60 ? 'mid' : 'low');
    return '<span class="score ' . $c . '" title="Audit-readiness score">' . $sc . '</span>';
}
function norm_title(string $t): string { return trim(preg_replace('/[^a-z0-9 ]+/', '', preg_replace('/\s+/', ' ', strtolower($t)))); }
function find_duplicates(string $title, string $doi, int $excludeId = 0, string $ptype = ''): array
{
    $hits = []; $nt = norm_title($title); $doi = strtolower(trim($doi));
    foreach (all("SELECT id, ref_no, title, doi FROM submissions WHERE id<>? AND ptype=? AND status NOT IN ('REJECTED','WITHDRAWN')", [$excludeId, $ptype]) as $r) {
        $same = $doi !== '' && strlen($doi) > 6 && strtolower(trim((string)$r['doi'])) === $doi;
        similar_text($nt, norm_title((string)$r['title']), $pct);
        if ($same || $pct >= 88) $hits[] = $r['ref_no'];
    }
    return $hits;
}

/* ------------------------------------------------------------------ reference numbers & snapshots */
function make_ref(array $school, string $ay, string $ptype): string
{
    $n = (int)val('SELECT COUNT(*) FROM submissions WHERE school_id=? AND ay=?', [$school['id'], $ay]) + 1;
    do {
        $ref = sprintf('ADYPU/%s/%s/%s/%04d', strtoupper($school['code']), $ay, pub_type($ptype)['code'] ?? strtoupper(substr($ptype, 0, 4)), $n++);
    } while (val('SELECT 1 FROM submissions WHERE ref_no=?', [$ref]));
    return $ref;
}
function snapshot(int $sid, int $by, ?string $ts = null): void
{
    $s = one('SELECT * FROM submissions WHERE id=?', [$sid]);
    $keep = array_intersect_key($s, array_flip(['ay', 'ptype', 'department', 'title', 'data', 'sdgs', 'proof_name', 'proof_hash', 'proof_link']));
    insert('versions', ['submission_id' => $sid, 'version' => $s['version'], 'snapshot' => json_encode($keep, JSON_UNESCAPED_UNICODE), 'by_user' => $by, 'created_at' => $ts ?? now()]);
}

/* ------------------------------------------------------------------ workflow engine */
function log_action(array $s, array $actor, string $action, string $comment, array $checklist, string $from, string $to, ?string $ts): void
{
    insert('actions', [
        'submission_id' => $s['id'], 'level' => in_array($action, ['SUBMIT', 'RESUBMIT', 'WITHDRAW', 'COMMENT', 'ESCALATED'], true) ? 0 : (int)$s['current_level'],
        'actor_id' => $actor['id'], 'actor_name' => $actor['name'], 'actor_role' => $actor['role'], 'action' => $action,
        'comment' => $comment, 'checklist' => $checklist ? json_encode($checklist) : null,
        'from_stage' => $from, 'to_stage' => $to, 'created_at' => $ts ?? now(), 'ip' => ip(),
    ]);
}

/** Reviewer decision. $decision: forward | return_faculty | return_prev | reject */
function wf_decide(array $s, array $actor, string $decision, string $comment, array $checklist = [], ?string $ts = null): string
{
    $ts = $ts ?? now();
    $lvl = (int)$s['current_level'];
    $from = stage_key($s);
    $owner = (int)$s['user_id'];
    switch ($decision) {
        case 'forward':
            if ($lvl >= 4) {
                $upd = ['status' => 'APPROVED', 'current_level' => 5, 'final_at' => $ts];
                $act = 'FINAL_APPROVE';
                $msg = "✅ {$s['ref_no']} approved and verified by IQAC.";
            } else {
                $upd = ['status' => 'PENDING', 'current_level' => $lvl + 1];
                $act = 'FORWARD';
                $msg = "{$s['ref_no']} approved by " . LEVELS[$lvl]['label'] . ' and forwarded to ' . LEVELS[$lvl + 1]['label'] . '.';
            }
            break;
        case 'return_faculty':
            $upd = ['status' => 'RETURNED', 'returned_from' => $lvl];
            $act = 'RETURN_FACULTY';
            $msg = "↩ {$s['ref_no']} returned to you by " . LEVELS[$lvl]['label'] . ' for revision.';
            break;
        case 'return_prev':
            if ($lvl <= 1) throw new RuntimeException('Level 1 cannot send back to a previous level.');
            $upd = ['status' => 'PENDING', 'current_level' => $lvl - 1];
            $act = 'RETURN_PREV';
            $msg = "{$s['ref_no']} sent back from " . LEVELS[$lvl]['label'] . ' to ' . LEVELS[$lvl - 1]['label'] . ' for re-check.';
            break;
        case 'reject':
            $upd = ['status' => 'REJECTED', 'final_at' => $ts];
            $act = 'REJECT';
            $msg = "✖ {$s['ref_no']} rejected by " . LEVELS[$lvl]['label'] . '.';
            break;
        default:
            throw new RuntimeException('Unknown decision');
    }
    $upd['stage_since'] = $ts; $upd['updated_at'] = $ts;
    update('submissions', $upd, (int)$s['id']);
    $new = one('SELECT * FROM submissions WHERE id=?', [$s['id']]);
    log_action($s, $actor, $act, $comment, $checklist, $from, stage_key($new), $ts);
    audit('WORKFLOW_' . $act, 'submission', (int)$s['id'], ['ref' => $s['ref_no'], 'from' => $from, 'to' => stage_key($new), 'comment' => $comment, 'checklist' => $checklist]
        + (($actor['role'] ?? '') === 'admin' ? ['admin_stood_in_for' => LEVELS[$lvl]['label'], 'reason' => 'conflict of interest / no other reviewer'] : []), $actor, $ts);
    $to = [$owner];
    if ($new['status'] === 'PENDING') $to = array_merge($to, reviewers_for((int)$new['current_level'], (int)$new['school_id']));
    if ($comment !== '') $msg .= ' Comment: “' . mb_strimwidth($comment, 0, 140, '…') . '”';
    notify($to, (int)$s['id'], $msg, $ts);
    notify_admins_if_needed($new, $ts);
    return $act;
}

/** Faculty submission (new or resubmission). Returns submission id. */
function notify_admins_if_needed(array $s, string $ts): void
{
    if (!needs_admin($s)) return;
    $admins = array_values(array_filter(array_column(all("SELECT id FROM users WHERE role='admin' AND active=1"), 'id'), fn($id) => (int)$id !== (int)$s['user_id']));
    if ($admins) notify($admins, (int)$s['id'], "⚖ {$s['ref_no']} needs an administrator at " . LEVELS[(int)$s['current_level']]['label'] . ' level: the submitter is the only reviewer there (conflict of interest).', $ts);
}
function wf_submit(array $actor, array $row, ?array $existing = null, ?string $ts = null): int
{
    global $CFG;
    $ts = $ts ?? now();
    $note = (string)($row['_note'] ?? ''); unset($row['_note']);
    $dups = find_duplicates((string)($row['title'] ?? $existing['title'] ?? ''), (string)($row['doi'] ?? $existing['doi'] ?? ''), (int)($existing['id'] ?? 0), (string)($row['ptype'] ?? $existing['ptype'] ?? ''));
    $row['dup_of'] = $dups ? implode(', ', array_slice($dups, 0, 5)) . (count($dups) > 5 ? ' +' . (count($dups) - 5) . ' more' : '') : null;
    $wd = isset($row['data']) ? (json_decode($row['data'], true) ?: []) : (json_decode($existing['data'] ?? '{}', true) ?: []);
    $row['watch_flag'] = watch_check($wd);
    if (!$existing) {
        $sc = school((int)$row['school_id']);
        $row += ['ref_no' => make_ref($sc, $row['ay'], $row['ptype']), 'user_id' => $actor['id'], 'status' => 'PENDING', 'current_level' => 1, 'version' => 1, 'created_at' => $ts, 'updated_at' => $ts, 'stage_since' => $ts];
        $tmp = $row; [$row['score']] = readiness_score($tmp);
        $id = insert('submissions', $row);
        $s = one('SELECT * FROM submissions WHERE id=?', [$id]);
        snapshot($id, (int)$actor['id'], $ts);
        log_action(['id' => $id, 'current_level' => 1], $actor, 'SUBMIT', '', [], 'DRAFT', 'L1', $ts);
        audit('SUBMISSION_CREATED', 'submission', $id, ['ref' => $s['ref_no'], 'type' => $row['ptype'], 'title' => $row['title'], 'proof_sha256' => $row['proof_hash'] ?? null, 'possible_duplicate' => $row['dup_of']]
            + ((int)$s['user_id'] !== (int)$actor['id'] ? ['entered_on_behalf_of' => (int)$s['user_id']] : []), $actor, $ts);
        notify(reviewers_for(1, (int)$row['school_id']), $id, "📥 New {$s['ref_no']} from {$actor['name']} awaits your review.", $ts);
        notify_admins_if_needed($s, $ts);
        if ((int)$s['user_id'] !== (int)$actor['id']) notify([(int)$s['user_id']], $id, "📝 {$actor['name']} entered {$s['ref_no']} on your behalf. It is now with the " . LEVELS[1]['label'] . '.', $ts);
        return $id;
    }
    $resume = $CFG['resume_at_returning_level'] ? (int)($existing['returned_from'] ?: 1) : 1;
    $row += ['status' => 'PENDING', 'current_level' => $resume, 'version' => (int)$existing['version'] + 1, 'updated_at' => $ts, 'stage_since' => $ts];
    $tmp = array_merge($existing, $row); [$row['score']] = readiness_score($tmp);
    update('submissions', $row, (int)$existing['id']);
    snapshot((int)$existing['id'], (int)$actor['id'], $ts);
    $s = one('SELECT * FROM submissions WHERE id=?', [$existing['id']]);
    log_action(array_merge($s, ['current_level' => $resume]), $actor, 'RESUBMIT', $note, [], 'RETURNED', 'L' . $resume, $ts);
    audit('SUBMISSION_RESUBMITTED', 'submission', (int)$s['id'], ['ref' => $s['ref_no'], 'version' => $s['version'], 'resumed_at_level' => $resume], $actor, $ts);
    notify(reviewers_for($resume, (int)$s['school_id']), (int)$s['id'], "🔁 {$s['ref_no']} (v{$s['version']}) resubmitted by {$actor['name']} after revision.", $ts);
    notify_admins_if_needed($s, $ts);
    return (int)$s['id'];
}

/* ------------------------------------------------------------------ analytics */
/* Time spent at each level, from the action history: [level => [durations in days]] (optionally per school) */
function turnaround(?int $schoolId = null, ?string $ay = null): array
{
    $where = []; $p = [];
    if ($schoolId) { $where[] = 's.school_id=?'; $p[] = $schoolId; }
    if ($ay) { $where[] = 's.ay=?'; $p[] = $ay; }
    $rows = all('SELECT a.submission_id, a.level, a.action, a.created_at FROM actions a JOIN submissions s ON s.id=a.submission_id WHERE a.action NOT IN (\'COMMENT\',\'ESCALATED\')'
        . ($where ? ' AND ' . implode(' AND ', $where) : '') . ' ORDER BY a.submission_id, a.id', $p);
    $out = [1 => [], 2 => [], 3 => [], 4 => []]; $prev = [];
    foreach ($rows as $r) {
        $sid = $r['submission_id'];
        if ((int)$r['level'] >= 1 && isset($prev[$sid])) $out[(int)$r['level']][] = (strtotime($r['created_at']) - strtotime($prev[$sid])) / 86400;
        $prev[$sid] = $r['created_at'];
    }
    return $out;
}
function avg(array $a): float { return $a ? array_sum($a) / count($a) : 0.0; }

/* ------------------------------------------------------------------ certificate verification codes */
function app_secret(): string
{
    global $CFG;
    if ($env = getenv('APP_SECRET')) return $env;
    $f = dirname($CFG['sqlite_path']) . '/secret.key';
    if (!is_file($f)) { if (!is_dir(dirname($f))) mkdir(dirname($f), 0775, true); file_put_contents($f, bin2hex(random_bytes(32))); }
    return trim((string)file_get_contents($f));
}
function cert_code(array $s): string
{
    return strtoupper(substr(hash_hmac('sha256', $s['ref_no'] . '|' . $s['final_at'] . '|' . $s['proof_hash'], app_secret()), 0, 12));
}

/* Start the session last: on a fresh database the first read creates and seeds the schema, which needs everything above. */
if (session_status() === PHP_SESSION_NONE) {
    ini_set('session.gc_maxlifetime', '28800');   // 8 hours of inactivity
    session_set_save_handler(new DbSessionHandler(), true);
    if (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https') $_SERVER['HTTPS'] = 'on'; // behind Render / proxies
    session_name('ADYPURW');
    session_set_cookie_params([
        'httponly' => true, 'samesite' => 'Lax',
        'secure' => (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off'),
    ]);
    session_start();
}
