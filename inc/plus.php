<?php
/* Innovation layer: schema v2 migrations, delegation, SLA auto-escalation, journal watchlist,
   citation generator, achievement badges, NAAC metric mapping. */

function migrate(PDO $pdo): void
{
    global $CFG;
    static $done = false;
    if ($done) return; $done = true;
    $mysql = $CFG['db_driver'] === 'mysql';
    $PK = $mysql ? 'INT AUTO_INCREMENT PRIMARY KEY' : 'INTEGER PRIMARY KEY AUTOINCREMENT';
    $T = $mysql ? ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4' : '';
    try { $v = (int)$pdo->query("SELECT v FROM meta WHERE k='schema'")->fetchColumn(); }
    catch (Throwable $e) { $pdo->exec("CREATE TABLE meta (k VARCHAR(40) PRIMARY KEY, v TEXT)$T"); $v = 1; $pdo->exec("INSERT INTO meta (k,v) VALUES ('schema','1')"); }
    if ($v < 2) {
        foreach ([
            "CREATE TABLE watchlist (id $PK, kind VARCHAR(20), value VARCHAR(255), reason TEXT, added_by VARCHAR(150), active INT DEFAULT 1, created_at VARCHAR(20))$T",
            "CREATE TABLE delegations (id $PK, from_user INT, to_user INT, start_date VARCHAR(10), end_date VARCHAR(10), reason TEXT, active INT DEFAULT 1, created_at VARCHAR(20))$T",
            "ALTER TABLE submissions ADD COLUMN watch_flag TEXT",
            "ALTER TABLE submissions ADD COLUMN esc_key VARCHAR(60)",
        ] as $sql) { try { $pdo->exec($sql); } catch (Throwable $e) {} }
        $pdo->exec("UPDATE meta SET v='2' WHERE k='schema'");
    }
}
function meta_get(string $k): ?string { return val('SELECT v FROM meta WHERE k=?', [$k]); }
function meta_set(string $k, string $v): void
{
    if (meta_get($k) === null) q('INSERT INTO meta (k,v) VALUES (?,?)', [$k, $v]); else q('UPDATE meta SET v=? WHERE k=?', [$v, $k]);
}
const SYSTEM_ACTOR = ['id' => 0, 'name' => 'System · SLA monitor', 'role' => 'system'];

/* ------------------------------------------------------------------ delegation (out-of-office) */
function delegates_of(int $uid, ?string $day = null): array
{
    $day = $day ?? date('Y-m-d');
    return array_map('intval', array_column(all('SELECT to_user FROM delegations WHERE from_user=? AND active=1 AND start_date<=? AND end_date>=?', [$uid, $day, $day]), 'to_user'));
}
function delegators_of(int $uid): array
{
    $d = date('Y-m-d');
    return all('SELECT u.*, d.end_date AS deleg_until FROM delegations d JOIN users u ON u.id=d.from_user WHERE d.to_user=? AND d.active=1 AND d.start_date<=? AND d.end_date>=? AND u.active=1', [$uid, $d, $d]);
}
/** If $u can act on $s only through a delegation, returns the delegating user; else null. */
function acting_for(array $u, array $s): ?array
{
    if (can_act_direct($u, $s)) return null;
    foreach (delegators_of((int)$u['id']) as $d) if (can_act_direct($d, $s)) return $d;
    return null;
}
/** The actor record to log: the real person, labelled with whom they act for. */
function effective_actor(array $u, array $s): array
{
    $d = acting_for($u, $s);
    return $d ? ['id' => $u['id'], 'name' => $u['name'] . ' (on behalf of ' . $d['name'] . ')', 'role' => $d['role']] : $u;
}

/* ------------------------------------------------------------------ SLA auto-escalation */
function escalate_to(int $level, int $schoolId): array
{
    return match ($level) {
        1 => reviewers_for(2, $schoolId),
        2 => reviewers_for(3, $schoolId),
        3 => reviewers_for(4, $schoolId),
        default => array_column(all("SELECT id FROM users WHERE role='admin' AND active=1"), 'id'),
    };
}
/** Runs at most once an hour (lazily, from page loads) unless forced. Returns number escalated. */
function run_escalations(bool $force = false, ?int $nowTs = null): int
{
    global $CFG;
    $nowTs = $nowTs ?? time();
    if (!$force && ($last = meta_get('last_escalation')) && $nowTs - (int)$last < 3600) return 0;
    meta_set('last_escalation', (string)$nowTs);
    $n = 0;
    foreach (all("SELECT * FROM submissions WHERE status='PENDING'") as $s) {
        $lvl = (int)$s['current_level'];
        $age = ($nowTs - strtotime($s['stage_since'])) / 86400;
        if ($age <= ($CFG['sla_days'][$lvl] ?? 5)) continue;
        $key = "L$lvl|" . $s['stage_since'];
        if ($s['esc_key'] === $key) continue;
        $ts = date('Y-m-d H:i:s', $nowTs);
        $up = escalate_to($lvl, (int)$s['school_id']);
        $upNames = implode(', ', array_column(all('SELECT name FROM users WHERE id IN (' . (implode(',', array_map('intval', $up)) ?: '0') . ')'), 'name'));
        $msg = "⏰ SLA breached: {$s['ref_no']} has waited " . round($age, 1) . ' days at ' . LEVELS[$lvl]['label'] . ' (SLA ' . $CFG['sla_days'][$lvl] . ' d).';
        notify(reviewers_for($lvl, (int)$s['school_id']), (int)$s['id'], $msg . ' Please decide today.', $ts);
        notify($up, (int)$s['id'], $msg . ' Escalated to you for follow-up.', $ts);
        update('submissions', ['esc_key' => $key], (int)$s['id']);
        log_action($s, SYSTEM_ACTOR, 'ESCALATED', 'Waited ' . round($age, 1) . ' days at ' . LEVELS[$lvl]['label'] . '. Reminder sent; escalated to ' . ($upNames ?: 'administrator') . '.', [], stage_key($s), stage_key($s), $ts);
        audit('SLA_ESCALATED', 'submission', (int)$s['id'], ['ref' => $s['ref_no'], 'level' => $lvl, 'days' => round($age, 1), 'escalated_to' => $upNames], SYSTEM_ACTOR, $ts);
        $n++;
    }
    return $n;
}

/* ------------------------------------------------------------------ journal / publisher watchlist */
function norm(string $s): string { return trim(preg_replace('/[^a-z0-9]+/', ' ', strtolower($s))); }
function watch_check(array $data): ?string { return watch_check_fresh($data); }

/* ------------------------------------------------------------------ citations */
function cite(array $s, string $style = 'ieee'): string
{
    $d = array_map(fn($v) => e(is_scalar($v) ? (string)$v : ''), json_decode($s['data'] ?? '{}', true) ?: []);
    $au = e(trim((string)$s['authors'])); $ti = e(trim((string)$s['title'])); $ve = e(trim((string)$s['venue']));
    $date = (string)$s['pub_date']; $y = substr($date, 0, 4); $m = strlen($date) >= 7 ? date('M', strtotime(substr($date, 0, 7) . '-01')) : '';
    $doi = trim((string)($d['doi'] ?? e($s['doi'] ?? '')));
    $vol = preg_replace('/\D+/', '', (string)($d['volume'] ?? $d['edition'] ?? '')); $iss = preg_replace('/\D+/', '', (string)($d['issue'] ?? ''));
    $pp = trim(preg_replace('/^pp\.?\s*/i', '', (string)($d['pages'] ?? '')));
    $pub = $d['publisher'] ?? '';
    if ($style === 'apa') {
        return match ($s['ptype']) {
            'journal' => "$au ($y). $ti. <i>$ve</i>" . ($vol ? ", <i>$vol</i>" : '') . ($iss ? "($iss)" : '') . ($pp ? ", $pp" : '') . '.' . ($doi ? " $doi" : ''),
            'conf'    => "$au ($y). $ti. In <i>$ve</i>" . ($pp ? " (pp. $pp)" : '') . ". $pub." . ($doi ? " $doi" : ''),
            'book'    => "$au ($y). <i>$ti</i>. $pub.",
            'chapter' => "$au ($y). $ti. In <i>$ve</i>" . ($pp ? " (pp. $pp)" : '') . ". $pub.",
            'patent'  => "$au ($y). <i>$ti</i> (Patent Application No. " . ($d['application_no'] ?? '') . '). ' . ($d['office'] ?? '') . '.',
            default   => "$au ($y). <i>$ti</i> [" . ($d['work_type'] ?? 'Work') . ']. Copyright ' . ($d['reg_no'] ?? 'filed') . '.',
        };
    }
    return match ($s['ptype']) {
        'journal' => "$au, “$ti,” <i>$ve</i>" . ($vol ? ", vol. $vol" : '') . ($iss ? ", no. $iss" : '') . ($pp ? ", pp. $pp" : '') . ", $m $y" . ($doi ? ", doi: " . preg_replace('~^https?://(dx\.)?doi\.org/~', '', $doi) : '') . '.',
        'conf'    => "$au, “$ti,” in <i>Proc. $ve</i>, " . ($d['venue'] ?? '') . ", $y" . ($pp ? ", pp. $pp" : '') . '.',
        'book'    => "$au, <i>$ti</i>. " . ($d['place'] ?? '') . ": $pub, $y.",
        'chapter' => "$au, “$ti,” in <i>$ve</i>. " . ($d['place'] ?? '') . ": $pub, $y" . ($pp ? ", pp. $pp" : '') . '.',
        'patent'  => "$au, “$ti,” " . ($d['country'] ?? '') . ' Patent Appl. ' . ($d['application_no'] ?? '') . ", $m $y.",
        default   => "$au, “$ti,” " . ($d['work_type'] ?? '') . ' work, Copyright Reg. ' . ($d['reg_no'] ?: 'filed') . ", $y.",
    };
}

/* ------------------------------------------------------------------ achievement badges */
function badges(int $uid): array
{
    $ap = all("SELECT * FROM submissions WHERE user_id=? AND status='APPROVED'", [$uid]);
    $sdg = []; foreach ($ap as $s) foreach (array_filter(explode(',', (string)$s['sdgs'])) as $n) $sdg[$n] = 1;
    $clean = 0; foreach ($ap as $s) if (!val("SELECT 1 FROM actions WHERE submission_id=? AND action IN ('RETURN_FACULTY','RETURN_PREV')", [$s['id']])) $clean++;
    $count = fn($f) => count(array_filter($ap, $f));
    $defs = [
        ['🎯', 'First Approval', 'First publication fully approved', count($ap) >= 1],
        ['🏆', 'Q1 Achiever', 'A Q1 journal paper approved', $count(fn($s) => $s['quartile'] === 'Q1') >= 1],
        ['🔬', 'Scopus Scholar', '3+ Scopus-indexed outputs', $count(fn($s) => $s['indexing'] === 'Scopus') >= 3],
        ['🌐', 'WoS Contributor', 'Web of Science indexed output', $count(fn($s) => $s['indexing'] === 'Web of Science') >= 1],
        ['💡', 'Innovator', 'Patent or copyright approved', $count(fn($s) => in_array($s['ptype'], ['patent', 'copyright'], true)) >= 1],
        ['📚', 'Author', 'Book or book chapter approved', $count(fn($s) => in_array($s['ptype'], ['book', 'chapter'], true)) >= 1],
        ['🌍', 'SDG Champion', 'Work linked to 3+ different SDGs', count($sdg) >= 3],
        ['✨', 'Clean Record', '3+ approvals with zero returns', $clean >= 3],
        ['🚀', 'Prolific', '5+ approved outputs', count($ap) >= 5],
    ];
    return array_map(fn($b) => ['icon' => $b[0], 'name' => $b[1], 'desc' => $b[2], 'earned' => $b[3]], $defs);
}

/* ------------------------------------------------------------------ external quick-check links for reviewers */
function check_links(array $s): array
{
    $d = json_decode($s['data'] ?? '{}', true) ?: [];
    $venue = urlencode((string)$s['venue']); $title = urlencode((string)$s['title']);
    $issn = urlencode(preg_replace('/[^0-9Xx-]/', '', (string)($d['issn'] ?? '')));
    $links = [];
    if ($s['ptype'] === 'journal') {
        $links['SJR (quartile)'] = 'https://www.scimagojr.com/journalsearch.php?q=' . ($issn ?: $venue);
        $links['Scopus sources'] = 'https://www.scopus.com/sources?query=' . $venue;
        $links['UGC CARE list'] = 'https://ugccare.unipune.ac.in/Apps1/User/WebA/SearchList';
        $links['Web of Science MJL'] = 'https://mjl.clarivate.com/search-results?issn=' . $issn . '&hide_exact_match_fl=true';
    }
    if (in_array($s['ptype'], ['journal', 'conf', 'chapter'], true)) {
        $links['Google Scholar'] = 'https://scholar.google.com/scholar?q=' . $title;
        $links['Retraction Watch'] = 'https://retractiondatabase.org/RetractionSearch.aspx#?ttl=' . $title;
    }
    if ($s['ptype'] === 'patent') $links['InPASS (Indian patents)'] = 'https://iprsearch.ipindia.gov.in/PublicSearch/';
    if ($s['ptype'] === 'copyright') $links['Copyright Office'] = 'https://copyright.gov.in/';
    return $links;
}
/* uncached variant, used after the watchlist changes */
function watch_check_fresh(array $data): ?string
{
    $list = all('SELECT * FROM watchlist WHERE active=1');
    $issn = preg_replace('/[^0-9X]/', '', strtoupper(($data['issn'] ?? '') . ' ' . ($data['isbn'] ?? '')));
    $names = norm(implode(' | ', array_filter([$data['journal'] ?? '', $data['conference'] ?? '', $data['proceedings'] ?? '', $data['publisher'] ?? '', $data['book'] ?? ''])));
    $hits = [];
    foreach ($list as $w) {
        $v = $w['kind'] === 'issn' ? preg_replace('/[^0-9X]/', '', strtoupper($w['value'])) : norm($w['value']);
        if ($v !== '' && ($w['kind'] === 'issn' ? str_contains($issn, $v) : str_contains($names, $v))) $hits[] = ucfirst($w['kind']) . ' “' . $w['value'] . '”' . ($w['reason'] ? ' — ' . $w['reason'] : '');
    }
    return $hits ? implode('; ', $hits) : null;
}
