<?php
require __DIR__ . '/inc/bootstrap.php';
require_once __DIR__ . '/inc/layout.php';
$u = require_login();
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['metrics'])) {
    csrf_check();
    $row = []; $bad = [];
    foreach (METRIC_FIELDS as $k => [$lab]) {
        $v = trim(mb_substr((string)($_POST[$k] ?? ''), 0, 60));
        if (in_array($k, ['scopus_h', 'scopus_cites', 'gs_h', 'gs_i10', 'gs_cites'], true) && $v !== '' && !ctype_digit($v)) $bad[] = $lab;
        if ($k === 'orcid' && $v !== '' && !preg_match('/^\d{4}-\d{4}-\d{4}-\d{3}[\dX]$/', $v)) $bad[] = $lab;
        $row[$k] = $v === '' ? null : $v;
    }
    if ($bad) flash('Please check: ' . implode(', ', $bad) . '.', 'err');
    else {
        $before = array_intersect_key($u, METRIC_FIELDS);
        update('users', $row + ['metrics_updated' => now()], (int)$u['id']);
        audit('RESEARCH_METRICS_UPDATED', 'user', (int)$u['id'], ['before' => array_filter($before), 'after' => array_filter($row)]);
        flash('Research identity and citation metrics saved.');
    }
    redirect('account.php#metrics');
}
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['deleg'])) {
    csrf_check();
    if ($_POST['deleg'] === 'add' && is_reviewer($u)) {
        $to = (int)($_POST['to_user'] ?? 0); $a = $_POST['start'] ?? ''; $b = $_POST['end'] ?? '';
        if (!$to || $to === (int)$u['id'] || !one('SELECT 1 FROM users WHERE id=? AND active=1', [$to]) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $a) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $b) || $b < $a) flash('Choose a colleague and a valid date range.', 'err');
        else {
            $id = insert('delegations', ['from_user' => $u['id'], 'to_user' => $to, 'start_date' => $a, 'end_date' => $b, 'reason' => trim($_POST['reason'] ?? ''), 'active' => 1, 'created_at' => now()]);
            $tn = val('SELECT name FROM users WHERE id=?', [$to]);
            audit('DELEGATION_CREATED', 'delegation', $id, ['to' => $tn, 'from_date' => $a, 'to_date' => $b, 'reason' => $_POST['reason'] ?? '']);
            insert('notifications', ['user_id' => $to, 'submission_id' => 0, 'message' => "🤝 {$u['name']} (" . ROLES[$u['role']] . ") delegated approvals to you from " . fmt_date($a) . ' to ' . fmt_date($b) . '. They appear in your queue.', 'is_read' => 0, 'created_at' => now()]);
            flash("Approvals delegated to $tn from " . fmt_date($a) . ' to ' . fmt_date($b) . '.');
        }
    } elseif ($_POST['deleg'] === 'revoke') {
        $d = one('SELECT * FROM delegations WHERE id=? AND (from_user=? OR ?=1)', [(int)$_POST['id'], $u['id'], $u['role'] === 'admin' ? 1 : 0]);
        if ($d) { update('delegations', ['active' => 0], (int)$d['id']); audit('DELEGATION_REVOKED', 'delegation', (int)$d['id']); flash('Delegation revoked.'); }
    }
    redirect('account.php');
}
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $cur = (string)($_POST['current'] ?? ''); $new = (string)($_POST['new'] ?? '');
    if (!password_verify($cur, $u['password_hash'])) flash('Current password is wrong.', 'err');
    elseif (strlen($new) < 8 || $new !== ($_POST['confirm'] ?? '')) flash('New password must be at least 8 characters and match the confirmation.', 'err');
    else { update('users', ['password_hash' => password_hash($new, PASSWORD_DEFAULT)], (int)$u['id']); audit('PASSWORD_CHANGED', 'user', (int)$u['id']); flash('Password changed.'); }
    redirect('account.php');
}
$mine = all('SELECT event, ts, ip FROM audit_log WHERE user_id=? ORDER BY id DESC LIMIT 15', [$u['id']]);
page_head('My account');
?>
<div class="grid g2">
  <div class="card"><h2>Profile</h2><dl class="kv">
    <dt>Name</dt><dd><?= e($u['name']) ?></dd><dt>Email</dt><dd><?= e($u['email']) ?></dd><dt>ERP ID</dt><dd><?= e($u['erp_id']) ?></dd>
    <dt>Role</dt><dd><?= e(ROLES[$u['role']]) ?><?= ($l = role_level($u['role'])) ? " · approval level $l" : '' ?></dd>
    <dt>School</dt><dd><?= $u['school_id'] ? e(school((int)$u['school_id'])['name']) : 'University level' ?></dd><dt>Department</dt><dd><?= e($u['department']) ?: '—' ?></dd>
  </dl><p class="muted">Profile details are maintained by the administrator.</p></div>
  <div class="card"><h2>Change password</h2>
    <form method="post"><?= csrf_field() ?>
      <label class="f"><span>Current password</span><input type="password" name="current" required></label>
      <label class="f"><span>New password (min. 8)</span><input type="password" name="new" minlength="8" required></label>
      <label class="f"><span>Confirm new password</span><input type="password" name="confirm" minlength="8" required></label>
      <button class="btn primary">Update password</button></form></div>
</div>
<?php if ($u['role'] === 'faculty' || is_reviewer($u)): ?>
<div class="card" id="metrics"><div class="card-h"><h2>🆔 Research identity &amp; citation metrics</h2><small class="muted"><?= $u['metrics_updated'] ? 'Last updated ' . fmt_date($u['metrics_updated'], true) : 'Not yet updated' ?> · used in NIRF / NAAC reports</small></div>
  <form method="post"><?= csrf_field() ?><input type="hidden" name="metrics" value="1">
    <div class="fgrid" style="grid-template-columns:repeat(5,minmax(0,1fr))">
    <?php foreach (METRIC_FIELDS as $k => [$lab, $ph]): ?><label class="f"><span><?= e($lab) ?></span><input name="<?= $k ?>" value="<?= e($u[$k] ?? '') ?>" placeholder="<?= e($ph) ?>"></label><?php endforeach; ?>
    </div>
    <button class="btn primary">Save metrics</button> <small class="muted">Update once a semester from Scopus and Google Scholar. Changes are recorded in the audit trail.</small>
  </form></div>
<?php endif; ?>
<?php if (is_reviewer($u)):
    $mine_d = all('SELECT d.*, u.name tn FROM delegations d JOIN users u ON u.id=d.to_user WHERE d.from_user=? ORDER BY d.id DESC LIMIT 10', [$u['id']]);
    $cands = all("SELECT id, name, role, school_id FROM users WHERE active=1 AND id<>? AND role<>'admin' ORDER BY (school_id=?) DESC, role<>'faculty' DESC, name", [$u['id'], (int)$u['school_id']]); ?>
<div class="card"><h2>🤝 Out of office — delegate my approvals</h2>
  <p class="muted" style="margin-top:0">While you are away, the colleague you choose sees your queue and can decide for you. Every decision is recorded as “their name (on behalf of you)”.</p>
  <form method="post" class="filters"><?= csrf_field() ?><input type="hidden" name="deleg" value="add">
    <label>Delegate to<select name="to_user" required><option value="">Choose…</option><?php foreach ($cands as $c): ?><option value="<?= $c['id'] ?>"><?= e($c['name']) ?> — <?= e(ROLES[$c['role']]) ?><?= $c['school_id'] ? ' · ' . e(school((int)$c['school_id'])['code']) : '' ?></option><?php endforeach; ?></select></label>
    <label>From<input type="date" name="start" value="<?= date('Y-m-d') ?>" required></label><label>To<input type="date" name="end" required></label>
    <label>Reason<input name="reason" placeholder="Conference / leave"></label><button class="btn primary">Delegate</button></form>
  <?php if ($mine_d): ?><table style="margin-top:.8rem"><tr><th>To</th><th>Period</th><th>Reason</th><th>Status</th><th></th></tr>
  <?php foreach ($mine_d as $d): $live = $d['active'] && $d['start_date'] <= date('Y-m-d') && $d['end_date'] >= date('Y-m-d'); ?><tr><td><?= e($d['tn']) ?></td><td><?= fmt_date($d['start_date']) ?> → <?= fmt_date($d['end_date']) ?></td><td><?= e($d['reason']) ?></td>
    <td><?= !$d['active'] ? '<span class="badge b-muted">revoked</span>' : ($live ? '<span class="badge b-approved">active now</span>' : '<span class="badge b-pending">scheduled / ended</span>') ?></td>
    <td><?php if ($d['active']): ?><form method="post"><?= csrf_field() ?><input type="hidden" name="deleg" value="revoke"><input type="hidden" name="id" value="<?= $d['id'] ?>"><button class="btn sm">Revoke</button></form><?php endif; ?></td></tr><?php endforeach; ?></table><?php endif; ?>
</div>
<?php endif; ?>
<div class="card"><h2>My recent activity</h2><table><tr><th>When</th><th>Event</th><th>IP</th></tr>
<?php foreach ($mine as $m): ?><tr><td><?= fmt_date($m['ts'], true) ?></td><td><?= e($m['event']) ?></td><td class="ref"><?= e($m['ip']) ?></td></tr><?php endforeach; ?></table></div>
<?php page_foot();
