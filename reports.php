<?php
require __DIR__ . '/inc/bootstrap.php';
require_once __DIR__ . '/inc/layout.php';
$u = require_role(['srh', 'dean', 'urd', 'iqac', 'admin']);

$f = ['ay' => $_GET['ay'] ?? current_ay(), 'school' => (int)($_GET['school'] ?? 0), 'ptype' => $_GET['ptype'] ?? '', 'stage' => $_GET['stage'] ?? '',
      'indexing' => $_GET['indexing'] ?? '', 'from' => $_GET['from'] ?? '', 'to' => $_GET['to'] ?? '', 'q' => trim($_GET['q'] ?? '')];
if (is_school_scoped($u)) $f['school'] = (int)$u['school_id'];
$w = ['1=1']; $p = [];
if ($f['ay'] !== '' && $f['ay'] !== 'all') { $w[] = 's.ay=?'; $p[] = $f['ay']; }
if ($f['school']) { $w[] = 's.school_id=?'; $p[] = $f['school']; }
if ($f['ptype'] !== '') { $w[] = 's.ptype=?'; $p[] = $f['ptype']; }
if ($f['indexing'] !== '') { $w[] = 's.indexing=?'; $p[] = $f['indexing']; }
if ($f['from'] !== '') { $w[] = 's.created_at>=?'; $p[] = $f['from'] . ' 00:00:00'; }
if ($f['to'] !== '') { $w[] = 's.created_at<=?'; $p[] = $f['to'] . ' 23:59:59'; }
if (preg_match('/^L([1-4])$/', $f['stage'], $m)) { $w[] = "s.status='PENDING' AND s.current_level=?"; $p[] = (int)$m[1]; }
elseif (in_array($f['stage'], ['PENDING', 'APPROVED', 'RETURNED', 'REJECTED'], true)) { $w[] = 's.status=?'; $p[] = $f['stage']; }
if ($f['q'] !== '') { $w[] = '(s.title LIKE ? OR s.ref_no LIKE ? OR u.name LIKE ?)'; array_push($p, "%{$f['q']}%", "%{$f['q']}%", "%{$f['q']}%"); }
$rows = all('SELECT s.*, u.name fac, u.erp_id FROM submissions s JOIN users u ON u.id=s.user_id WHERE ' . implode(' AND ', $w) . ' ORDER BY s.school_id, s.created_at', $p);
if ($f['stage'] === 'OVERDUE') $rows = array_values(array_filter($rows, 'is_overdue'));

/* approver of each level (latest forward) for the register */
$appr = [];
if ($rows) {
    $ids = implode(',', array_map('intval', array_column($rows, 'id')));
    foreach (all("SELECT submission_id, level, actor_name, created_at, action FROM actions WHERE submission_id IN ($ids) AND action IN ('FORWARD','FINAL_APPROVE') ORDER BY id") as $a)
        $appr[$a['submission_id']][(int)$a['level']] = $a;
}

/* ---------- CSV exports */
if (($_GET['export'] ?? '') === 'csv') {
    audit('REPORT_EXPORTED', 'report', 0, ['format' => 'csv-register', 'filters' => array_filter($f), 'rows' => count($rows)]);
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="ADYPU_Research_Register_' . date('Ymd_His') . '.csv"');
    $o = fopen('php://output', 'w'); fwrite($o, "\xEF\xBB\xBF");
    $head = ['Ref No', 'Academic Year', 'School', 'Department', 'Faculty', 'ERP ID', 'Type', 'Title', 'Authors', 'Journal/Conference/Publisher', 'Date', 'Indexing', 'Quartile', 'DOI/ID', 'SDGs', 'Status', 'Current Stage', 'Version', 'Audit Score', 'Possible Duplicate Of'];
    foreach (LEVELS as $l => $L) { $head[] = $L['label'] . ' – Approved By'; $head[] = $L['label'] . ' – Date'; }
    array_push($head, 'Submitted On', 'Final Decision On', 'Proof File SHA-256', 'Proof Link');
    fputcsv($o, $head);
    foreach ($rows as $s) {
        $r = [$s['ref_no'], $s['ay'], school((int)$s['school_id'])['name'], $s['department'], $s['fac'], $s['erp_id'], pub_label($s['ptype']), $s['title'], $s['authors'], $s['venue'], $s['pub_date'], $s['indexing'], $s['quartile'], $s['doi'],
              $s['sdgs'] ? 'SDG ' . str_replace(',', ', SDG ', $s['sdgs']) : '', $s['status'], stage_label($s), $s['version'], $s['score'], $s['dup_of']];
        foreach (LEVELS as $l => $L) { $a = $appr[$s['id']][$l] ?? null; $r[] = $a['actor_name'] ?? ''; $r[] = $a['created_at'] ?? ''; }
        array_push($r, $s['created_at'], $s['final_at'], $s['proof_hash'], $s['proof_link']);
        fputcsv($o, $r);
    }
    exit;
}

/* ---------- NAAC SSR metric templates (approved items only) */
if (($_GET['export'] ?? '') === 'naac') {
    $m = $_GET['metric'] ?? '3.4.5';
    $ap = array_values(array_filter($rows, fn($s) => $s['status'] === 'APPROVED'));
    audit('REPORT_EXPORTED', 'report', 0, ['format' => "naac-$m", 'filters' => array_filter($f)]);
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="NAAC_' . str_replace('.', '_', $m) . '_' . preg_replace('/\W/', '', $f['ay']) . '.csv"');
    $o = fopen('php://output', 'w'); fwrite($o, "\xEF\xBB\xBF"); $i = 0;
    $year = fn($s) => substr((string)$s['pub_date'], 0, 4);
    if ($m === '3.4.3') {
        fputcsv($o, ['Sl. No.', 'Name of the Patenter / Author', 'Patent / Registration Number', 'Title of the Patent / Work', 'Year of Award / Publication', 'Status', 'Ref. No. (internal)']);
        foreach ($ap as $s) if (in_array($s['ptype'], ['patent', 'copyright'], true)) { $d = json_decode($s['data'], true);
            fputcsv($o, [++$i, $s['authors'], ($d['patent_no'] ?? '') ?: ($d['application_no'] ?? $d['reg_no'] ?? ''), $s['title'], $year($s), $d['status'] ?? '', $s['ref_no']]); }
    } elseif ($m === '3.4.6') {
        fputcsv($o, ['Sl. No.', 'Name of the teacher', 'Title of the book / chapters published', 'Title of the paper', 'Title of the proceedings of the conference', 'Name of the conference', 'National / International', 'Year of publication', 'ISBN / ISSN number of the proceeding', 'Affiliating Institute at the time of publication', 'Name of the publisher', 'Ref. No. (internal)']);
        foreach ($ap as $s) if (in_array($s['ptype'], ['book', 'chapter', 'conf'], true)) { $d = json_decode($s['data'], true);
            fputcsv($o, [++$i, $s['fac'], $s['ptype'] === 'book' ? $s['title'] : ($s['ptype'] === 'chapter' ? ($d['book'] ?? '') . ' — ' . $s['title'] : ''), $s['ptype'] === 'conf' ? $s['title'] : '',
                $d['proceedings'] ?? '', $d['conference'] ?? '', $d['conf_type'] ?? $d['publisher_type'] ?? $d['pub_type'] ?? '', $year($s), $d['isbn'] ?? '', $d['institution'] ?? $CFG['university'], $d['publisher'] ?? '', $s['ref_no']]); }
    } else {
        fputcsv($o, ['Sl. No.', 'Title of paper', 'Name of the author/s', 'Department of the teacher', 'Name of journal', 'Year of publication', 'ISSN number', 'Link to the article / DOI', 'Listed in UGC CARE / Scopus / Web of Science', 'Quartile', 'Ref. No. (internal)']);
        foreach ($ap as $s) if ($s['ptype'] === 'journal') { $d = json_decode($s['data'], true);
            fputcsv($o, [++$i, $s['title'], $s['authors'], $s['department'], $s['venue'], $year($s), $d['issn'] ?? '', $d['doi'] ?? '', $s['indexing'], $s['quartile'], $s['ref_no']]); }
    }
    exit;
}

/* ---------- aggregates */
$schoolList = $f['school'] ? [school($f['school'])] : schools();
$sum = [];
foreach ($schoolList as $sc) $sum[$sc['id']] = ['sc' => $sc, 'faculty' => (int)val("SELECT COUNT(*) FROM users WHERE role='faculty' AND active=1 AND school_id=?", [$sc['id']]),
    'total' => 0, 'APPROVED' => 0, 'PENDING' => 0, 'RETURNED' => 0, 'REJECTED' => 0, 'overdue' => 0, 'types' => [], 'Scopus' => 0, 'Web of Science' => 0, 'UGC CARE' => 0, 'Q1' => 0, 'Q2' => 0, 'score' => []];
$sdg = []; $typeIdx = []; $dept = [];
foreach ($rows as $s) {
    if (!isset($sum[$s['school_id']])) continue;
    $r = &$sum[$s['school_id']];
    $r['total']++; $r[$s['status']]++; if (is_overdue($s)) $r['overdue']++;
    $r['score'][] = (int)$s['score'];
    if ($s['status'] === 'APPROVED') {
        $r['types'][$s['ptype']] = ($r['types'][$s['ptype']] ?? 0) + 1;
        if (isset($r[$s['indexing']]) && in_array($s['indexing'], ['Scopus', 'Web of Science', 'UGC CARE'], true)) $r[$s['indexing']]++;
        if (in_array($s['quartile'], ['Q1', 'Q2'], true)) $r[$s['quartile']]++;
        foreach (array_filter(explode(',', (string)$s['sdgs'])) as $n) $sdg[$n] = ($sdg[$n] ?? 0) + 1;
        $typeIdx[pub_label($s['ptype'])][$s['indexing'] ?: '—'] = ($typeIdx[pub_label($s['ptype'])][$s['indexing'] ?: '—'] ?? 0) + 1;
    }
    $dk = $s['department'] ?: '—';
    $dept[$dk] ??= ['total' => 0, 'APPROVED' => 0, 'PENDING' => 0, 'RETURNED' => 0, 'REJECTED' => 0];
    $dept[$dk]['total']++; $dept[$dk][$s['status']]++;
    unset($r);
}
$tot = fn($k) => array_sum(array_column($sum, $k));
$approvedTotal = $tot('APPROVED');
$idxSet = [];
foreach ($typeIdx as $t) $idxSet += array_flip(array_keys($t));
ksort($sdg);

page_head('School-wise reports');
?>
<div class="card no-print">
  <form class="filters" method="get">
    <label>Academic year<select name="ay"><option value="all" <?= $f['ay'] === 'all' ? 'selected' : '' ?>>All</option><?php foreach (academic_years() as $y): ?><option <?= $f['ay'] === $y ? 'selected' : '' ?>><?= $y ?></option><?php endforeach; ?></select></label>
    <?php if (!is_school_scoped($u)): ?><label>School<select name="school"><option value="0">All schools</option><?php foreach (schools() as $sc): ?><option value="<?= $sc['id'] ?>" <?= $f['school'] === (int)$sc['id'] ? 'selected' : '' ?>><?= e($sc['name']) ?></option><?php endforeach; ?></select></label><?php endif; ?>
    <label>Type<select name="ptype"><option value="">All</option><?php foreach (pub_types() as $k => $t): ?><option value="<?= $k ?>" <?= $f['ptype'] === $k ? 'selected' : '' ?>><?= e($t['label']) ?></option><?php endforeach; ?></select></label>
    <label>Status<select name="stage"><option value="">All</option><?php foreach (['APPROVED' => 'Approved', 'PENDING' => 'Pending', 'L1' => '· at Research Head', 'L2' => '· at Dean', 'L3' => '· at Univ. Research Dean', 'L4' => '· at IQAC', 'OVERDUE' => 'Overdue', 'RETURNED' => 'Returned', 'REJECTED' => 'Rejected'] as $k => $l): ?><option value="<?= $k ?>" <?= $f['stage'] === $k ? 'selected' : '' ?>><?= $l ?></option><?php endforeach; ?></select></label>
    <label>Indexing<select name="indexing"><option value="">All</option><?php foreach (['Scopus', 'Web of Science', 'UGC CARE', 'IEEE Xplore', 'Others', 'Non-Indexed', 'Non-indexed', 'Filed', 'Published', 'Granted', 'Registered'] as $x): ?><option <?= $f['indexing'] === $x ? 'selected' : '' ?>><?= $x ?></option><?php endforeach; ?></select></label>
    <label>Submitted from<input type="date" name="from" value="<?= e($f['from']) ?>"></label>
    <label>to<input type="date" name="to" value="<?= e($f['to']) ?>"></label>
    <button class="btn primary">Apply</button>
    <a class="btn" href="?<?= e(http_build_query(array_filter($f) + ['export' => 'csv'])) ?>">⬇ Excel / CSV register</a>
    <a class="btn" href="#" onclick="print();return false">🖨️ Print / PDF</a>
  </form>
  <div class="btns" style="margin-top:.7rem"><span class="muted" style="align-self:center">NAAC SSR templates (approved only):</span>
    <?php foreach (['3.4.5' => 'Journal papers', '3.4.6' => 'Books, chapters & proceedings', '3.4.3' => 'Patents & copyrights'] as $m => $l): ?><a class="btn sm" href="?<?= e(http_build_query(array_filter($f) + ['export' => 'naac', 'metric' => $m])) ?>">⬇ <?= $m ?> · <?= $l ?></a><?php endforeach; ?></div>
</div>

<div class="print-only"><h2><?= e($CFG['university']) ?> — Research Publications Report</h2><p>Academic year <?= e($f['ay']) ?> · <?= $f['school'] ? e(school($f['school'])['name']) : 'All schools' ?> · generated <?= date('d M Y, h:i A') ?> by <?= e($u['name']) ?> (<?= e(ROLES[$u['role']]) ?>)</p></div>

<div class="kpis">
  <?= kpi('Submissions', $tot('total'), 'in this report', 'accent') ?>
  <?= kpi('Approved (counted)', $approvedTotal, $tot('total') ? round(100 * $approvedTotal / $tot('total')) . '% approval rate' : '', 'ok') ?>
  <?= kpi('In pipeline', $tot('PENDING'), $tot('overdue') . ' overdue', $tot('overdue') ? 'warn' : 'info') ?>
  <?= kpi('Returned', $tot('RETURNED'), 'awaiting faculty', 'warn') ?>
  <?= kpi('Rejected', $tot('REJECTED'), '', 'bad') ?>
  <?= kpi('Approved per faculty', $tot('faculty') ? round($approvedTotal / $tot('faculty'), 2) : '—', $tot('faculty') . ' faculty accounts', 'info') ?>
</div>

<div class="card">
  <div class="card-h"><h2>🏫 School-wise summary</h2><small class="muted">Type and indexing columns count approved items only — the figures you can report to NAAC / NIRF.</small></div>
  <div class="tbl-wrap"><table>
    <tr><th>School</th><th class="num">Faculty</th><th class="num">Submitted</th><th class="num">Approved</th><th class="num">Pending</th><th class="num">Returned</th><th class="num">Rejected</th><th class="num">Overdue</th>
      <?php foreach (pub_types() as $k => $t): ?><th class="num"><?= e($t['label']) ?></th><?php endforeach; ?>
      <th class="num">Scopus</th><th class="num">WoS</th><th class="num">UGC CARE</th><th class="num">Q1</th><th class="num">Q2</th><th class="num">Per faculty</th><th class="num">Avg score</th></tr>
    <?php foreach ($sum as $r): ?>
    <tr><td><b><?= e($r['sc']['code']) ?></b> <small class="muted"><?= e(str_replace('School of ', '', $r['sc']['name'])) ?></small></td>
      <td class="num"><?= $r['faculty'] ?></td><td class="num"><b><?= $r['total'] ?></b></td><td class="num" style="color:var(--ok)"><b><?= $r['APPROVED'] ?></b></td>
      <td class="num"><?= $r['PENDING'] ?></td><td class="num"><?= $r['RETURNED'] ?></td><td class="num"><?= $r['REJECTED'] ?></td><td class="num"><?= $r['overdue'] ?: '' ?></td>
      <?php foreach (pub_types() as $k => $t): ?><td class="num"><?= $r['types'][$k] ?? 0 ?></td><?php endforeach; ?>
      <td class="num"><?= $r['Scopus'] ?></td><td class="num"><?= $r['Web of Science'] ?></td><td class="num"><?= $r['UGC CARE'] ?></td><td class="num"><?= $r['Q1'] ?></td><td class="num"><?= $r['Q2'] ?></td>
      <td class="num"><?= $r['faculty'] ? round($r['APPROVED'] / $r['faculty'], 2) : '—' ?></td><td class="num"><?= $r['score'] ? round(avg($r['score'])) : '—' ?></td></tr>
    <?php endforeach; ?>
    <?php if (count($sum) > 1): ?>
    <tr style="font-weight:700;background:var(--soft)"><td>Total</td><td class="num"><?= $tot('faculty') ?></td><td class="num"><?= $tot('total') ?></td><td class="num"><?= $approvedTotal ?></td><td class="num"><?= $tot('PENDING') ?></td><td class="num"><?= $tot('RETURNED') ?></td><td class="num"><?= $tot('REJECTED') ?></td><td class="num"><?= $tot('overdue') ?></td>
      <?php foreach (pub_types() as $k => $t): ?><td class="num"><?= array_sum(array_map(fn($r) => $r['types'][$k] ?? 0, $sum)) ?></td><?php endforeach; ?>
      <td class="num"><?= $tot('Scopus') ?></td><td class="num"><?= $tot('Web of Science') ?></td><td class="num"><?= $tot('UGC CARE') ?></td><td class="num"><?= $tot('Q1') ?></td><td class="num"><?= $tot('Q2') ?></td><td class="num"><?= $tot('faculty') ? round($approvedTotal / $tot('faculty'), 2) : '—' ?></td><td></td></tr>
    <?php endif; ?>
  </table></div>
</div>

<div class="grid g2">
  <div class="card">
    <h2>📚 Approved: type × indexing</h2>
    <?php if (!$typeIdx): ?><p class="muted">No approved items for these filters.</p><?php else: ?>
    <div class="tbl-wrap"><table><tr><th>Type</th><?php foreach (array_keys($idxSet) as $i): ?><th class="num"><?= e($i) ?></th><?php endforeach; ?><th class="num">Total</th></tr>
    <?php foreach ($typeIdx as $t => $vals): ?><tr><td><?= e($t) ?></td><?php foreach (array_keys($idxSet) as $i): ?><td class="num"><?= $vals[$i] ?? '' ?></td><?php endforeach; ?><td class="num"><b><?= array_sum($vals) ?></b></td></tr><?php endforeach; ?>
    </table></div><?php endif; ?>
  </div>
  <div class="card">
    <h2>🌍 SDG mapping (approved)</h2>
    <?php if (!$sdg): ?><p class="muted">No SDG-linked approved items.</p><?php else: $mxs = max($sdg); foreach ($sdg as $n => $c): ?>
      <div style="display:grid;grid-template-columns:230px 1fr 30px;gap:.5rem;align-items:center;font-size:.85rem;margin-bottom:.25rem"><span>SDG <?= $n ?> – <?= e(SDGS[(int)$n]) ?></span><div class="bar"><i style="width:<?= 100 * $c / $mxs ?>%;background:var(--brand2)"></i></div><b><?= $c ?></b></div>
    <?php endforeach; endif; ?>
  </div>
</div>

<?php if ($f['school'] && $dept): ?>
<div class="card">
  <h2>🏷️ Department-wise · <?= e(school($f['school'])['name']) ?></h2>
  <table><tr><th>Department</th><th class="num">Submitted</th><th class="num">Approved</th><th class="num">Pending</th><th class="num">Returned</th><th class="num">Rejected</th><th style="width:30%">Approval</th></tr>
  <?php foreach ($dept as $d => $r): ?><tr><td><?= e($d) ?></td><td class="num"><?= $r['total'] ?></td><td class="num"><?= $r['APPROVED'] ?></td><td class="num"><?= $r['PENDING'] ?></td><td class="num"><?= $r['RETURNED'] ?></td><td class="num"><?= $r['REJECTED'] ?></td>
    <td><div class="bar"><i style="width:<?= 100 * $r['APPROVED'] / $r['total'] ?>%;background:var(--ok)"></i><i style="width:<?= 100 * $r['PENDING'] / $r['total'] ?>%;background:var(--info)"></i><i style="width:<?= 100 * $r['RETURNED'] / $r['total'] ?>%;background:var(--warn)"></i><i style="width:<?= 100 * $r['REJECTED'] / $r['total'] ?>%;background:var(--bad)"></i></div></td></tr><?php endforeach; ?>
  </table>
</div>
<?php endif; ?>

<div class="card">
  <div class="card-h"><h2>🧾 Audit register — <?= count($rows) ?> record(s)</h2><input class="no-print" placeholder="Search register…" data-search="#reg" style="max-width:240px"></div>
  <div class="tbl-wrap"><table id="reg">
    <thead><tr><th>Ref</th><th>Publication</th><th>Faculty</th><th>Indexing</th><th>Status</th><?php foreach (LEVELS as $L): ?><th><?= e($L['short']) ?></th><?php endforeach; ?><th>Score</th></tr></thead>
    <tbody>
    <?php foreach ($rows as $s): ?>
    <tr><td class="ref"><?= e($s['ref_no']) ?></td>
      <td><a class="t-title" href="view.php?id=<?= $s['id'] ?>"><?= e(mb_strimwidth($s['title'], 0, 70, '…')) ?></a><div class="ref"><?= e(pub_label($s['ptype'])) ?> · <?= e(mb_strimwidth((string)$s['venue'], 0, 40, '…')) ?></div></td>
      <td><?= e($s['fac']) ?><div class="ref"><?= e(school((int)$s['school_id'])['code']) ?> · <?= e($s['department']) ?></div></td>
      <td><?= e($s['indexing']) ?> <?= e($s['quartile']) ?></td><td><?= status_badge($s) ?></td>
      <?php foreach (LEVELS as $l => $L): $a = $appr[$s['id']][$l] ?? null; ?><td style="font-size:.78rem"><?= $a ? '✓ ' . e($a['actor_name']) . '<br><span class="muted">' . fmt_date($a['created_at']) . '</span>' : '<span class="muted">—</span>' ?></td><?php endforeach; ?>
      <td><?= score_chip((int)$s['score']) ?></td></tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
</div>
<?php page_foot();
