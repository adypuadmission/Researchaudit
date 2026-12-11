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
        $pdo->exec("UPDATE meta SET v='2' WHERE k='schema'"); $v = 2;
    }
    if ($v < 3) {
        $cols = ["ALTER TABLE submissions ADD COLUMN amount REAL DEFAULT 0", "ALTER TABLE submissions ADD COLUMN amount_recv REAL DEFAULT 0"];
        foreach (array_keys(METRIC_FIELDS) as $c) $cols[] = "ALTER TABLE users ADD COLUMN $c VARCHAR(60)";
        $cols[] = "ALTER TABLE users ADD COLUMN metrics_updated VARCHAR(20)";
        foreach ($cols as $sql) { try { $pdo->exec($sql); } catch (Throwable $e) {} }
        $pdo->exec("UPDATE meta SET v='3' WHERE k='schema'"); $v = 3;
    }
    if ($v < 4) {
        $blob = $mysql ? 'LONGBLOB' : 'BLOB';
        try { $pdo->exec("CREATE TABLE files (id $PK, sha256 VARCHAR(64), name VARCHAR(255), mime VARCHAR(100), size INT, data $blob, created_at VARCHAR(20))$T"); } catch (Throwable $e) {}
        $pdo->exec("UPDATE meta SET v='4' WHERE k='schema'"); $v = 4;
    }
    if ($v < 5) {
        foreach (["ALTER TABLE users ADD COLUMN must_change_pw INT DEFAULT 0", "ALTER TABLE users ADD COLUMN temp_pw_expires VARCHAR(20)",
                  "ALTER TABLE users ADD COLUMN otp_hash VARCHAR(255)", "ALTER TABLE users ADD COLUMN otp_expires VARCHAR(20)", "ALTER TABLE users ADD COLUMN otp_tries INT DEFAULT 0",
                  "CREATE TABLE outbox (id $PK, to_email VARCHAR(190), subject VARCHAR(255), body TEXT, status VARCHAR(20), provider VARCHAR(20), error TEXT, user_id INT NULL, created_at VARCHAR(20), sent_at VARCHAR(20))$T"]
                 as $sql) { try { $pdo->exec($sql); } catch (Throwable $e) {} }
        $pdo->exec("UPDATE meta SET v='5' WHERE k='schema'");
    }
    if ($v < 6) {
        try { $pdo->exec('ALTER TABLE submissions ADD COLUMN entered_by INT NULL'); } catch (Throwable $e) {}
        $pdo->exec("UPDATE meta SET v='6' WHERE k='schema'");
    }
}
function meta_get(string $k): ?string { return val('SELECT v FROM meta WHERE k=?', [$k]); }
function meta_set(string $k, string $v): void
{
    if (meta_get($k) === null) q('INSERT INTO meta (k,v) VALUES (?,?)', [$k, $v]); else q('UPDATE meta SET v=? WHERE k=?', [$v, $k]);
}
/* Research identity & citation metrics kept on each faculty profile (NIRF / NAAC research parameters). */
const METRIC_FIELDS = [
    'orcid' => ['ORCID iD', '0000-0000-0000-0000'], 'scopus_id' => ['Scopus Author ID', ''], 'wos_id' => ['Web of Science ResearcherID', ''],
    'vidwan_id' => ['Vidwan ID', ''], 'gs_url' => ['Google Scholar profile URL', 'https://scholar.google.com/…'],
    'scopus_h' => ['Scopus h-index', ''], 'scopus_cites' => ['Scopus citations', ''], 'gs_h' => ['Google Scholar h-index', ''],
    'gs_i10' => ['Google Scholar i10-index', ''], 'gs_cites' => ['Google Scholar citations', ''],
];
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
    $amt = (float)($s['amount'] ?? 0) > 0 ? ' · ' . inr($s['amount']) : '';
    $when = $date ? date('M Y', strtotime(strlen($date) === 7 ? "$date-01" : $date)) : '';
    switch ($s['ptype']) {
        case 'patent':    return "$au, “$ti,” " . ($d['jurisdiction'] ?? '') . ' Patent ' . (($d['patent_no'] ?? '') ?: 'Appl. No. ' . ($d['application_no'] ?? '')) . ', ' . ($d['status'] ?? '') . ", filed $when.$amt";
        case 'copyright': return "$au, “$ti,” " . ($d['class_of_work'] ?? '') . ' — ' . (($d['reg_no'] ?? '') ? 'Reg. No. ' . $d['reg_no'] : 'Diary No. ' . ($d['diary_no'] ?? '')) . ', ' . ($d['status'] ?? '') . ", $when.";
        case 'design':    return "$au, “$ti,” Design Appl. " . ($d['design_no'] ?? '') . ' (Locarno ' . ($d['loc_class'] ?? '') . '), ' . ($d['status'] ?? '') . ", $when.";
        case 'project':   return "<i>$ti</i> — " . ($d['role'] ?? 'PI') . ", funded by $ve (" . ($d['scheme'] ?? '') . "), sanctioned $when, " . ($d['duration'] ?? '') . " months$amt.";
        case 'consultancy': return "<i>$ti</i> — consultancy for $ve, $when$amt.";
        case 'training':  return "<i>$ti</i> — " . ($d['category'] ?? '') . " for $ve, " . ($d['participants'] ?? '') . " participants, $when$amt.";
        case 'phd':       return "Ph.D. " . strtolower($d['role'] ?? 'guide') . " — $au, “$ti,” $ve, " . ($d['status'] ?? '') . ", registered $when.";
        case 'award':     return "<i>$ti</i> — " . ($d['type'] ?? '') . " by $ve (" . ($d['level'] ?? '') . "), $when$amt.";
        case 'talk':      return ($d['role'] ?? 'Speaker') . ", “$ti,” " . ($d['event'] ?? '') . ', ' . ($d['organizer'] ?? '') . " (" . ($d['level'] ?? '') . "), $when.";
        case 'editorial': return ($d['role'] ?? '') . ", <i>$ti</i>, $ve (" . ($d['indexing'] ?? '') . "), since $when.";
        case 'event':     return ($d['role'] ?? '') . ", <i>$ti</i> — " . ($d['event_type'] ?? '') . ' on ' . ($d['theme'] ?? '') . ', ' . ($d['participants'] ?? '') . " participants, $when$amt.";
        case 'mou':       return ($d['activity'] ?? 'MoU') . " with $ve — <i>$ti</i>, $when$amt.";
        case 'startup':   return "<i>$ti</i> — " . ($d['stage'] ?? '') . ", $ve, $when$amt.";
    }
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
        ['💡', 'Innovator', 'Patent, copyright or design approved', $count(fn($s) => in_array($s['ptype'], ['patent', 'copyright', 'design'], true)) >= 1],
        ['📚', 'Author', 'Book or book chapter approved', $count(fn($s) => in_array($s['ptype'], ['book', 'chapter'], true)) >= 1],
        ['🌍', 'SDG Champion', 'Work linked to 3+ different SDGs', count($sdg) >= 3],
        ['✨', 'Clean Record', '3+ approvals with zero returns', $clean >= 3],
        ['🚀', 'Prolific', '5+ approved outputs', count($ap) >= 5],
        ['💰', 'Funded PI', 'Externally funded research project', $count(fn($s) => $s['ptype'] === 'project' && !str_contains((string)$s['indexing'], 'Seed')) >= 1],
        ['🤝', 'Industry Consultant', 'Consultancy or corporate training delivered', $count(fn($s) => in_array($s['ptype'], ['consultancy', 'training'], true)) >= 1],
        ['🎓', 'Research Guide', 'Ph.D. scholar awarded or guided', $count(fn($s) => $s['ptype'] === 'phd') >= 1],
        ['🌟', 'Award Winner', 'National / international recognition', $count(fn($s) => $s['ptype'] === 'award') >= 1],
        ['🎙️', 'Thought Leader', 'Invited talk or keynote', $count(fn($s) => $s['ptype'] === 'talk') >= 1],
        ['🔗', 'Connector', 'MoU, collaboration or startup', $count(fn($s) => in_array($s['ptype'], ['mou', 'startup'], true)) >= 1],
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
    if ($s['ptype'] === 'copyright') $links['Copyright Office (status)'] = 'https://copyright.gov.in/frmStatusGenUser.aspx';
    if ($s['ptype'] === 'design') $links['Design search'] = 'https://search.ipindia.gov.in/DesignSearch/';
    if ($s['ptype'] === 'patent') $links['Patent e-Register'] = 'https://iprsearch.ipindia.gov.in/RQStatus/PatentCertificateRQ.aspx';
    if ($s['ptype'] === 'startup') $links['Startup India (DPIIT)'] = 'https://www.startupindia.gov.in/';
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

/* ------------------------------------------------------------------ research parameters (NIRF / NAAC Criterion III) */
const PARAM_ROWS = [
    // key => [label, group heading, money?]
    'pub_journal'   => ['Journal papers', 'Publications', false],
    'pub_scopus'    => ['  · Scopus / Web of Science indexed', 'Publications', false],
    'pub_q12'       => ['  · Q1 + Q2 journals', 'Publications', false],
    'pub_conf'      => ['Conference papers', 'Publications', false],
    'pub_books'     => ['Books & book chapters', 'Publications', false],
    'pat_filed'     => ['Patents filed', 'Patents & IPR', false],
    'pat_pub'       => ['Patents published', 'Patents & IPR', false],
    'pat_granted'   => ['Patents granted', 'Patents & IPR', false],
    'pat_comm'      => ['Patents licensed / commercialised', 'Patents & IPR', false],
    'copy_filed'    => ['Copyrights filed', 'Patents & IPR', false],
    'copy_reg'      => ['Copyrights registered', 'Patents & IPR', false],
    'design'        => ['Design registrations', 'Patents & IPR', false],
    'ipr_rev'       => ['IPR revenue', 'Patents & IPR', true],
    'proj_n'        => ['Funded research projects', 'Funding & Consultancy', false],
    'proj_govt'     => ['  · Government-funded', 'Funding & Consultancy', false],
    'proj_amt'      => ['Research funding sanctioned', 'Funding & Consultancy', true],
    'proj_recv'     => ['Research funding received', 'Funding & Consultancy', true],
    'seed'          => ['Institutional seed money', 'Funding & Consultancy', true],
    'cons_n'        => ['Consultancy projects', 'Funding & Consultancy', false],
    'cons_amt'      => ['Consultancy revenue', 'Funding & Consultancy', true],
    'trg_n'         => ['Corporate training / EDPs', 'Funding & Consultancy', false],
    'trg_amt'       => ['Training / EDP revenue', 'Funding & Consultancy', true],
    'phd_awarded'   => ['Ph.D. awarded', 'Research Profile', false],
    'phd_ongoing'   => ['Ph.D. ongoing (registered)', 'Research Profile', false],
    'awards'        => ['Awards & recognitions', 'Research Profile', false],
    'awards_natint' => ['  · National / International', 'Research Profile', false],
    'talks'         => ['Invited talks / keynotes', 'Research Profile', false],
    'editorial'     => ['Editorial / reviewer roles', 'Research Profile', false],
    'events'        => ['Conferences / workshops organised', 'Extension & Collaboration', false],
    'events_3_2_2'  => ['  · on Research Methodology / IPR / Entrepreneurship', 'Extension & Collaboration', false],
    'mous'          => ['MoUs signed', 'Extension & Collaboration', false],
    'collab'        => ['Collaborative activities (exchange, joint research…)', 'Extension & Collaboration', false],
    'startups'      => ['Startups / technology transfers', 'Extension & Collaboration', false],
    'gs_cites'      => ['Google Scholar citations (faculty)', 'Citation metrics', false],
    'scopus_cites'  => ['Scopus citations (faculty)', 'Citation metrics', false],
    'scopus_h'      => ['Average Scopus h-index', 'Citation metrics', false],
];
/** $rows: approved submissions; returns [school_id => [param => value]] plus 'total'. */
function research_params(array $rows, array $schoolIds): array
{
    $z = array_fill_keys(array_keys(PARAM_ROWS), 0);
    $out = []; foreach ($schoolIds as $id) $out[$id] = $z; $out['total'] = $z;
    $pubStatus = ['Published', 'Examination requested', 'FER issued', 'FER replied', 'Granted', 'Commercialized'];
    foreach ($rows as $s) {
        if ($s['status'] !== 'APPROVED' || !isset($out[$s['school_id']])) continue;
        $d = json_decode($s['data'], true) ?: []; $a = (float)($s['amount'] ?? 0); $inc = [];
        switch ($s['ptype']) {
            case 'journal': $inc['pub_journal'] = 1; if (in_array($s['indexing'], ['Scopus', 'Web of Science'], true)) $inc['pub_scopus'] = 1; if (in_array($s['quartile'], ['Q1', 'Q2'], true)) $inc['pub_q12'] = 1; break;
            case 'conf': $inc['pub_conf'] = 1; break;
            case 'book': case 'chapter': $inc['pub_books'] = 1; break;
            case 'patent': $inc['pat_filed'] = 1; $st = $d['status'] ?? '';
                if (in_array($st, $pubStatus, true)) $inc['pat_pub'] = 1;
                if (in_array($st, ['Granted', 'Commercialized'], true)) $inc['pat_granted'] = 1;
                if (in_array($d['commercialized'] ?? 'No', ['Licensed', 'Commercialised', 'Technology transferred'], true) || $st === 'Commercialized') $inc['pat_comm'] = 1;
                $inc['ipr_rev'] = $a; break;
            case 'copyright': $inc['copy_filed'] = 1; if (in_array($d['status'] ?? '', ['Registered', 'Granted'], true)) $inc['copy_reg'] = 1; $inc['ipr_rev'] = $a; break;
            case 'design': $inc['design'] = 1; break;
            case 'project':
                if (($d['agency_type'] ?? '') === 'Institutional Seed Money') { $inc['seed'] = $a; break; }
                $inc['proj_n'] = 1; $inc['proj_amt'] = $a; $inc['proj_recv'] = (float)($s['amount_recv'] ?? 0);
                if (str_starts_with($d['agency_type'] ?? '', 'Government')) $inc['proj_govt'] = 1; break;
            case 'consultancy': $inc['cons_n'] = 1; $inc['cons_amt'] = $a; break;
            case 'training': $inc['trg_n'] = 1; $inc['trg_amt'] = $a; break;
            case 'phd': if (($d['status'] ?? '') === 'Awarded') $inc['phd_awarded'] = 1; else $inc['phd_ongoing'] = 1; break;
            case 'award': $inc['awards'] = 1; if (in_array($d['level'] ?? '', ['National', 'International'], true)) $inc['awards_natint'] = 1; break;
            case 'talk': $inc['talks'] = 1; break;
            case 'editorial': $inc['editorial'] = 1; break;
            case 'event': $inc['events'] = 1; if (in_array($d['theme'] ?? '', ['Research Methodology', 'IPR', 'Entrepreneurship'], true)) $inc['events_3_2_2'] = 1; break;
            case 'mou': if (($d['activity'] ?? '') === 'MoU') $inc['mous'] = 1; else $inc['collab'] = 1; break;
            case 'startup': $inc['startups'] = 1; break;
        }
        foreach ($inc as $k => $v) { $out[$s['school_id']][$k] += $v; $out['total'][$k] += $v; }
    }
    // citation metrics from faculty profiles
    $hs = [];
    foreach (all("SELECT school_id, gs_cites, scopus_cites, scopus_h FROM users WHERE role='faculty' AND active=1") as $u) {
        $sid = $u['school_id']; if (!isset($out[$sid])) continue;
        foreach (['gs_cites', 'scopus_cites'] as $k) { $out[$sid][$k] += (int)$u[$k]; $out['total'][$k] += (int)$u[$k]; }
        if ($u['scopus_h'] !== null && $u['scopus_h'] !== '') { $hs[$sid][] = (int)$u['scopus_h']; $hs['total'][] = (int)$u['scopus_h']; }
    }
    foreach ($hs as $k => $list) $out[$k]['scopus_h'] = round(avg($list), 1);
    return $out;
}


/* ------------------------------------------------------------------ proof file storage (disk or database) */
/** Stores an uploaded proof; returns ['proof_file' => ref, 'proof_name' => …, 'proof_hash' => sha256]. */
function store_proof(string $bytes, string $origName, string $ext): array
{
    global $CFG;
    $hash = hash('sha256', $bytes);
    $name = mb_substr(basename($origName), 0, 200);
    if ($CFG['files_in_db']) {
        $mime = ['pdf' => 'application/pdf', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png'][$ext] ?? 'application/octet-stream';
        $st = db()->prepare('INSERT INTO files (sha256, name, mime, size, data, created_at) VALUES (?,?,?,?,?,?)');
        $st->bindValue(1, $hash); $st->bindValue(2, $name); $st->bindValue(3, $mime); $st->bindValue(4, strlen($bytes), PDO::PARAM_INT);
        $st->bindValue(5, $bytes, PDO::PARAM_LOB); $st->bindValue(6, now()); $st->execute();
        return ['proof_file' => 'db:' . db()->lastInsertId(), 'proof_name' => $name, 'proof_hash' => $hash];
    }
    if (!is_dir($CFG['upload_dir'])) mkdir($CFG['upload_dir'], 0775, true);
    $file = bin2hex(random_bytes(16)) . '.' . $ext;
    file_put_contents($CFG['upload_dir'] . '/' . $file, $bytes);
    return ['proof_file' => $file, 'proof_name' => $name, 'proof_hash' => $hash];
}
/** Returns [bytes, mime] or null. */
function fetch_proof(array $s): ?array
{
    global $CFG;
    $ref = (string)($s['proof_file'] ?? '');
    if ($ref === '') return null;
    if (str_starts_with($ref, 'db:')) {
        $r = one('SELECT data, mime FROM files WHERE id=?', [(int)substr($ref, 3)]);
        if (!$r) return null;
        $data = is_resource($r['data']) ? stream_get_contents($r['data']) : $r['data'];
        return [$data, $r['mime']];
    }
    $path = $CFG['upload_dir'] . '/' . basename($ref);
    return is_file($path) ? [file_get_contents($path), (new finfo(FILEINFO_MIME_TYPE))->file($path)] : null;
}
