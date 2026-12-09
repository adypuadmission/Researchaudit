<?php
require __DIR__ . '/inc/bootstrap.php';
require_once __DIR__ . '/inc/layout.php';
$u = require_role(['urd', 'iqac', 'admin']);

[$ok, $checked, $broken] = audit_verify();
$f = ['event' => $_GET['event'] ?? '', 'user' => trim($_GET['user'] ?? ''), 'from' => $_GET['from'] ?? '', 'to' => $_GET['to'] ?? '', 'ref' => trim($_GET['ref'] ?? '')];
$w = ['1=1']; $p = [];
if ($f['event'] !== '') { $w[] = 'event=?'; $p[] = $f['event']; }
if ($f['user'] !== '') { $w[] = 'user_name LIKE ?'; $p[] = "%{$f['user']}%"; }
if ($f['from'] !== '') { $w[] = 'ts>=?'; $p[] = $f['from'] . ' 00:00:00'; }
if ($f['to'] !== '') { $w[] = 'ts<=?'; $p[] = $f['to'] . ' 23:59:59'; }
if ($f['ref'] !== '') { $w[] = 'details LIKE ?'; $p[] = '%' . $f['ref'] . '%'; }
$where = implode(' AND ', $w);

if (($_GET['export'] ?? '') === 'csv') {
    audit('AUDIT_LOG_EXPORTED', 'audit', 0, ['filters' => array_filter($f)]);
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="ADYPU_Audit_Trail_' . date('Ymd_His') . '.csv"');
    $o = fopen('php://output', 'w'); fwrite($o, "\xEF\xBB\xBF");
    fputcsv($o, ['#', 'Timestamp', 'User', 'Role', 'Event', 'Entity', 'Entity ID', 'Details', 'IP', 'User agent', 'Previous hash', 'Record hash']);
    foreach (q("SELECT * FROM audit_log WHERE $where ORDER BY id", $p) as $r) fputcsv($o, [$r['id'], $r['ts'], $r['user_name'], $r['role'], $r['event'], $r['entity'], $r['entity_id'], $r['details'], $r['ip'], $r['ua'], $r['prev_hash'], $r['hash']]);
    exit;
}

$page = max(1, (int)($_GET['page'] ?? 1)); $per = 50;
$total = (int)val("SELECT COUNT(*) FROM audit_log WHERE $where", $p);
$rows = all("SELECT * FROM audit_log WHERE $where ORDER BY id DESC LIMIT $per OFFSET " . (($page - 1) * $per), $p);
$events = array_column(all('SELECT DISTINCT event FROM audit_log ORDER BY event'), 'event');
$stats = all('SELECT event, COUNT(*) c FROM audit_log GROUP BY event ORDER BY c DESC LIMIT 8');

page_head('Audit trail');
?>
<?php if ($ok): ?>
  <div class="alert ok"><b>🛡️ Audit chain intact.</b> All <?= $checked ?> records were re-hashed just now and every SHA-256 link matches. No record has been edited or deleted since it was written.</div>
<?php else: ?>
  <div class="alert bad"><b>⚠ Audit chain broken at record #<?= $broken ?>.</b> A record was changed or removed outside the application. Preserve a database backup and inform IQAC.</div>
<?php endif; ?>

<div class="kpis">
  <?= kpi('Audit records', $checked, 'append-only, hash-chained', 'accent') ?>
  <?php foreach (array_slice($stats, 0, 5) as $st): ?><?= kpi(str_replace('_', ' ', $st['event']), $st['c'], '', 'info') ?><?php endforeach; ?>
</div>

<div class="card no-print"><form class="filters" method="get">
  <label>Event<select name="event"><option value="">All</option><?php foreach ($events as $ev): ?><option <?= $f['event'] === $ev ? 'selected' : '' ?>><?= e($ev) ?></option><?php endforeach; ?></select></label>
  <label>User<input name="user" value="<?= e($f['user']) ?>"></label>
  <label>Ref no / text<input name="ref" value="<?= e($f['ref']) ?>" placeholder="ADYPU/ENG/…"></label>
  <label>From<input type="date" name="from" value="<?= e($f['from']) ?>"></label>
  <label>To<input type="date" name="to" value="<?= e($f['to']) ?>"></label>
  <button class="btn primary">Filter</button> <a class="btn" href="audit.php">Reset</a>
  <a class="btn" href="?<?= e(http_build_query(array_filter($f) + ['export' => 'csv'])) ?>">⬇ Export CSV</a>
</form></div>

<div class="card">
  <div class="card-h"><h2><?= $total ?> record(s)</h2><small class="muted">Page <?= $page ?> of <?= max(1, (int)ceil($total / $per)) ?></small></div>
  <div class="tbl-wrap"><table>
    <tr><th>#</th><th>When</th><th>Who</th><th>Event</th><th>Details</th><th>IP</th><th>Hash</th></tr>
    <?php foreach ($rows as $r): $d = json_decode((string)$r['details'], true) ?: []; ?>
    <tr><td class="ref"><?= (int)$r['id'] ?></td><td style="white-space:nowrap"><?= fmt_date($r['ts'], true) ?></td>
      <td><?= e($r['user_name']) ?><div class="ref"><?= e(ROLES[$r['role']] ?? $r['role']) ?></div></td>
      <td><span class="badge <?= str_contains($r['event'], 'REJECT') || str_contains($r['event'], 'FAIL') || str_contains($r['event'], 'BLOCK') ? 'b-rejected' : (str_contains($r['event'], 'RETURN') ? 'b-returned' : (str_contains($r['event'], 'APPROVE') || str_contains($r['event'], 'FORWARD') ? 'b-approved' : 'b-muted')) ?>"><?= e($r['event']) ?></span></td>
      <td style="font-size:.82rem;max-width:460px"><?php if ($r['entity'] === 'submission' && $r['entity_id']): ?><a href="view.php?id=<?= (int)$r['entity_id'] ?>"><?= e($d['ref'] ?? '#' . $r['entity_id']) ?></a> <?php endif; ?>
        <?= e(implode(' · ', array_map(fn($k, $v) => "$k: " . (is_array($v) ? implode(', ', $v) : (string)$v), array_keys(array_diff_key($d, ['ref' => 1])), array_diff_key($d, ['ref' => 1])))) ?></td>
      <td class="ref"><?= e($r['ip']) ?></td>
      <td class="chain" title="prev <?= e($r['prev_hash']) ?>"><?= e(substr($r['hash'], 0, 12)) ?>…</td></tr>
    <?php endforeach; ?>
  </table></div>
  <div class="btns" style="margin-top:.8rem">
    <?php if ($page > 1): ?><a class="btn sm" href="?<?= e(http_build_query(array_filter($f) + ['page' => $page - 1])) ?>">← Newer</a><?php endif; ?>
    <?php if ($page * $per < $total): ?><a class="btn sm" href="?<?= e(http_build_query(array_filter($f) + ['page' => $page + 1])) ?>">Older →</a><?php endif; ?>
  </div>
</div>
<div class="card"><h3>How the audit trail protects you</h3>
<p class="muted" style="margin:0">Every login, submission, decision, comment, file upload, export and admin change is written once to this log and never updated. Each record stores the SHA-256 hash of the record before it, so changing or deleting any old record breaks the chain and shows the red banner above. Proof files carry their own SHA-256 fingerprint, checked each time a submission is opened.</p></div>
<?php page_foot();
