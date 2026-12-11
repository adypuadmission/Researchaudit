<?php
require __DIR__ . '/inc/bootstrap.php';
require_once __DIR__ . '/inc/layout.php';
$u = require_login();
$mine = $u['role'] === 'faculty' || !empty($_GET['mine']);
[$w, $p] = $mine ? ['s.user_id=?', [(int)$u['id']]] : scope_sql($u);
$f = ['ay' => $_GET['ay'] ?? '', 'ptype' => $_GET['ptype'] ?? '', 'stage' => $_GET['stage'] ?? '', 'school' => (int)($_GET['school'] ?? 0), 'q' => trim($_GET['q'] ?? '')];
if ($f['ay'] !== '') { $w .= ' AND s.ay=?'; $p[] = $f['ay']; }
if ($f['ptype'] !== '') { $w .= ' AND s.ptype=?'; $p[] = $f['ptype']; }
elseif (($g = $_GET['group'] ?? '') !== '' && isset(TYPE_GROUPS[$g]) && ($in = types_in($g))) { $w .= ' AND s.ptype IN (' . implode(',', array_fill(0, count($in), '?')) . ')'; array_push($p, ...$in); }
if ($f['school']) { $w .= ' AND s.school_id=?'; $p[] = $f['school']; }
if (preg_match('/^L([1-4])$/', $f['stage'], $m)) { $w .= " AND s.status='PENDING' AND s.current_level=?"; $p[] = (int)$m[1]; }
elseif (in_array($f['stage'], ['PENDING', 'APPROVED', 'RETURNED', 'REJECTED'], true)) { $w .= ' AND s.status=?'; $p[] = $f['stage']; }
elseif ($f['stage'] === 'OVERDUE') { $w .= " AND s.status='PENDING'"; }
if ($f['q'] !== '') { $w .= ' AND (s.title LIKE ? OR s.ref_no LIKE ? OR u.name LIKE ? OR s.doi LIKE ?)'; array_push($p, "%{$f['q']}%", "%{$f['q']}%", "%{$f['q']}%", "%{$f['q']}%"); }
$rows = all("SELECT s.*, u.name fac, u.erp_id FROM submissions s JOIN users u ON u.id=s.user_id WHERE $w ORDER BY s.updated_at DESC", $p);
if ($f['stage'] === 'OVERDUE') $rows = array_values(array_filter($rows, 'is_overdue'));

page_head($mine ? 'My research records' : 'All submissions in my scope');
?>
<div class="card no-print">
  <form class="filters" method="get"><?php if (!empty($_GET['mine'])): ?><input type="hidden" name="mine" value="1"><?php endif; ?>
    <label>Search<input name="q" value="<?= e($f['q']) ?>" placeholder="Title, ref, faculty, DOI"></label>
    <label>Academic year<select name="ay"><option value="">All</option><?php foreach (academic_years() as $ay): ?><option <?= $f['ay'] === $ay ? 'selected' : '' ?>><?= $ay ?></option><?php endforeach; ?></select></label>
    <label>Type<select name="ptype"><option value="">All</option><?php foreach (TYPE_GROUPS as $gk => [$gl]): ?><optgroup label="<?= e($gl) ?>"><?php foreach (types_in($gk) as $k): ?><option value="<?= $k ?>" <?= $f['ptype'] === $k ? 'selected' : '' ?>><?= e(pub_label($k)) ?></option><?php endforeach; ?></optgroup><?php endforeach; ?></select></label>
    <label>Stage<select name="stage"><option value="">All</option>
      <?php foreach (['PENDING' => 'Pending (any level)', 'L1' => 'Pending · Research Head', 'L2' => 'Pending · Dean', 'L3' => 'Pending · Univ. Research Dean', 'L4' => 'Pending · IQAC', 'OVERDUE' => 'Overdue (past SLA)', 'RETURNED' => 'Returned', 'APPROVED' => 'Approved', 'REJECTED' => 'Rejected'] as $k => $lab): ?>
        <option value="<?= $k ?>" <?= $f['stage'] === $k ? 'selected' : '' ?>><?= $lab ?></option><?php endforeach; ?></select></label>
    <?php if (is_university_scoped($u)): ?><label>School<select name="school"><option value="0">All</option><?php foreach (schools() as $sc): ?><option value="<?= $sc['id'] ?>" <?= $f['school'] === (int)$sc['id'] ? 'selected' : '' ?>><?= e($sc['name']) ?></option><?php endforeach; ?></select></label><?php endif; ?>
    <button class="btn primary">Filter</button> <a class="btn" href="list.php">Reset</a>
    <?php if ($u['role'] !== 'faculty'): ?><a class="btn" href="reports.php?<?= e(http_build_query(array_filter($f))) ?>&export=csv">⬇ Export CSV</a><?php endif; ?>
  </form>
</div>
<div class="card">
  <div class="card-h"><h2><?= count($rows) ?> record(s)</h2><a class="btn primary" href="submit.php"><?= icon('plus', 16) ?> New record</a></div>
  <?php if (!$rows): ?><div class="empty">No records match these filters.</div><?php else: ?>
  <div class="tbl-wrap"><table>
    <tr><th>Ref / Publication</th><?php if (!$mine): ?><th>Faculty</th><th>School</th><?php endif; ?><th>Type</th><th>Indexing / Status</th><th>AY</th><th>Progress</th><th>Status</th><th>Score</th></tr>
    <?php foreach ($rows as $s): ?>
    <tr><td><a class="t-title" href="view.php?id=<?= $s['id'] ?>"><?= e(mb_strimwidth($s['title'], 0, 80, '…')) ?></a><div class="ref"><?= e($s['ref_no']) ?></div><?= $s['dup_of'] ? '<span class="badge b-dup">Possible duplicate</span>' : '' ?></td>
      <?php if (!$mine): ?><td><?= e($s['fac']) ?><div class="ref"><?= e($s['department']) ?></div></td><td><?= e(school((int)$s['school_id'])['code']) ?></td><?php endif; ?>
      <td><?= e(pub_label($s['ptype'])) ?></td><td><?= e($s['indexing']) ?><?= $s['quartile'] ? ' · ' . e($s['quartile']) : '' ?><?= (float)$s['amount'] > 0 ? '<br><b style="color:var(--ok)">' . inr($s['amount']) . '</b>' : '' ?></td><td><?= e($s['ay']) ?></td>
      <td><?= progress_bar($s) ?></td><td><?= status_badge($s) ?></td><td><?= score_chip((int)$s['score']) ?></td></tr>
    <?php endforeach; ?>
  </table></div><?php endif; ?>
</div>
<?php page_foot();
