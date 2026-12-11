<?php
require __DIR__ . '/inc/bootstrap.php';
require_once __DIR__ . '/inc/layout.php';
$u = require_role(['admin']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $a = $_POST['act'] ?? '';
    try {
        if ($a === 'user_save') {
            $id = (int)($_POST['id'] ?? 0);
            $role = $_POST['role'] ?? 'faculty';
            if (!isset(ROLES[$role])) throw new RuntimeException('Invalid role');
            $sid = (int)($_POST['school_id'] ?? 0) ?: null;
            if (in_array($role, ['faculty', 'srh', 'dean'], true) && !$sid) throw new RuntimeException('Faculty, School Research Head and Dean need a school.');
            if (!in_array($role, ['faculty', 'srh', 'dean'], true)) $sid = null;
            $row = ['name' => trim($_POST['name']), 'email' => strtolower(trim($_POST['email'])), 'erp_id' => trim($_POST['erp_id'] ?? '') ?: null, 'role' => $role,
                    'school_id' => $sid, 'department' => trim($_POST['department'] ?? '') ?: null, 'designation' => trim($_POST['designation'] ?? '') ?: null, 'active' => isset($_POST['active']) ? 1 : 0];
            if ($row['name'] === '' || !filter_var($row['email'], FILTER_VALIDATE_EMAIL)) throw new RuntimeException('Name and a valid email are required.');
            if (val('SELECT 1 FROM users WHERE lower(email)=? AND id<>?', [$row['email'], $id])) throw new RuntimeException('That email is already used by another account.');
            if ($row['erp_id'] && val('SELECT 1 FROM users WHERE lower(erp_id)=lower(?) AND id<>?', [$row['erp_id'], $id])) throw new RuntimeException('That ERP ID is already used by another account.');
            if ($id) {
                $before = one('SELECT name,email,erp_id,role,school_id,active FROM users WHERE id=?', [$id]);
                update('users', $row, $id);
                audit('USER_UPDATED', 'user', $id, ['before' => $before, 'after' => $row]);
                $sendNow = isset($_POST['send_now']) && ($before['email'] !== $row['email']);
                flash('User saved.');
            } else {
                $id = insert('users', $row + ['password_hash' => password_hash(bin2hex(random_bytes(16)), PASSWORD_DEFAULT), 'created_at' => now()]);
                audit('USER_CREATED', 'user', $id, $row);
                $sendNow = true;
            }
            if ($sendNow) {
                $nu = one('SELECT * FROM users WHERE id=?', [$id]);
                [$tpw, $ok, $merr] = issue_temp_password($nu, true);
                $_SESSION['slips'] = [['name' => $nu['name'], 'email' => $nu['email'], 'erp' => $nu['erp_id'], 'role' => ROLES[$nu['role']], 'pw' => $tpw, 'emailed' => $ok, 'err' => $merr]];
                flash($ok ? "Account ready — login details emailed to {$nu['email']}." : "Account ready. Email could not be sent ({$merr}) — share the login slip below.", $ok ? 'ok' : 'warn');
            }
        } elseif ($a === 'resend') {
            $nu = one('SELECT * FROM users WHERE id=?', [(int)$_POST['id']]);
            if ($nu) {
                [$tpw, $ok, $merr] = issue_temp_password($nu, empty($nu['last_login']));
                $_SESSION['slips'] = [['name' => $nu['name'], 'email' => $nu['email'], 'erp' => $nu['erp_id'], 'role' => ROLES[$nu['role']], 'pw' => $tpw, 'emailed' => $ok, 'err' => $merr]];
                flash($ok ? "New one-time password emailed to {$nu['email']}." : "New one-time password created, but the email failed ({$merr}). Share the slip below.", $ok ? 'ok' : 'warn');
            }
        } elseif ($a === 'school_save') {
            $id = (int)($_POST['id'] ?? 0);
            $row = ['code' => strtoupper(trim($_POST['code'])), 'name' => trim($_POST['name']), 'departments' => trim($_POST['departments']), 'active' => isset($_POST['active']) ? 1 : 0];
            if ($row['code'] === '' || $row['name'] === '') throw new RuntimeException('Code and name are required.');
            if ($id) { update('schools', $row, $id); audit('SCHOOL_UPDATED', 'school', $id, $row); } else { $id = insert('schools', $row); audit('SCHOOL_CREATED', 'school', $id, $row); }
            flash('School saved.');
        }
    } catch (Throwable $ex) {
        flash(str_contains($ex->getMessage(), 'UNIQUE') || str_contains($ex->getMessage(), 'Duplicate') ? 'That email / code already exists.' : $ex->getMessage(), 'err');
    }
    redirect('admin.php' . (isset($_POST['tab']) ? '?tab=' . urlencode($_POST['tab']) : ''));
}

$tab = $_GET['tab'] ?? 'users';
$edit = isset($_GET['edit']) ? one('SELECT * FROM users WHERE id=?', [(int)$_GET['edit']]) : null;
$editS = isset($_GET['school']) ? one('SELECT * FROM schools WHERE id=?', [(int)$_GET['school']]) : null;
$fr = $_GET['frole'] ?? '';
$users = all('SELECT u.*, s.code FROM users u LEFT JOIN schools s ON s.id=u.school_id' . ($fr ? ' WHERE u.role=?' : '') . ' ORDER BY u.role, s.code, u.name', $fr ? [$fr] : []);
/* coverage check: every school must have a Research Head and a Dean */
$gaps = [];
foreach (schools() as $sc) foreach (['srh', 'dean'] as $r) if (!val('SELECT 1 FROM users WHERE role=? AND school_id=? AND active=1', [$r, $sc['id']])) $gaps[] = ROLES[$r] . ' missing for ' . $sc['name'];
foreach (['urd', 'iqac'] as $r) if (!val('SELECT 1 FROM users WHERE role=? AND active=1', [$r])) $gaps[] = ROLES[$r] . ' account missing';

page_head('Users & schools', false, 'Create accounts, assign roles and schools. New users get their login and a one-time password by email.');
?>
<?php if ($gaps): ?><div class="alert bad"><b>Approval chain gaps — items will get stuck:</b><br><?= e(implode(' · ', $gaps)) ?></div>
<?php else: ?><div class="alert ok">✓ Every school has a Research Head and a Dean, and university-level reviewers exist. The approval chain is complete.</div><?php endif; ?>
<div class="btns" style="margin-bottom:1rem"><span class="seg"><a class="<?= $tab === 'users' ? 'on' : '' ?>" href="?tab=users">Users</a><a class="<?= $tab === 'schools' ? 'on' : '' ?>" href="?tab=schools">Schools &amp; departments</a><a class="<?= $tab === 'deleg' ? 'on' : '' ?>" href="?tab=deleg">Delegations</a></span>
  <a class="btn" href="import_users.php"><?= icon('upload', 16) ?> Bulk add users</a><a class="btn" href="mail.php"><?= icon('mail', 16) ?> Email settings</a><a class="btn" href="watchlist.php"><?= icon('flag', 16) ?> Watchlist</a></div>

<?php if ($tab === 'users'):
  $slips = $_SESSION['slips'] ?? []; unset($_SESSION['slips']);
  if ($slips): ?>
  <div class="card" style="border-color:var(--brand)">
    <div class="card-h"><h2><?= icon('key') ?> Login slip<?= count($slips) > 1 ? 's' : '' ?></h2><div class="btns no-print"><button class="btn sm" onclick="print()"><?= icon('printer', 15) ?> Print</button></div></div>
    <?php foreach ($slips as $sl): $txt = "ADYPU Research Audit\nPortal: " . portal_url() . "\nLogin: {$sl['email']}" . ($sl['erp'] ? " (or ERP ID {$sl['erp']})" : '') . "\nOne-time password: {$sl['pw']}\nYou will set your own password at first sign-in. Valid for 7 days."; ?>
    <div class="slip"><table>
      <tr><td class="muted">Name</td><td><b><?= e($sl['name']) ?></b> · <?= e($sl['role']) ?></td></tr>
      <tr><td class="muted">Portal</td><td><?= e(portal_url()) ?></td></tr>
      <tr><td class="muted">Login</td><td><b><?= e($sl['email']) ?></b><?= $sl['erp'] ? ' or ERP ID <b>' . e($sl['erp']) . '</b>' : '' ?></td></tr>
      <tr><td class="muted">One-time password</td><td><span class="pw"><?= e($sl['pw']) ?></span> <small class="muted">(works once · 7 days)</small></td></tr>
      <tr><td class="muted">Email</td><td><?= $sl['emailed'] ? '<span class="badge b-approved">✓ Sent</span>' : '<span class="badge b-returned">Not sent</span> <small>' . e($sl['err']) . '</small>' ?></td></tr></table>
      <button class="btn sm no-print" type="button" onclick='copyText(<?= json_encode($txt) ?>,this)'><?= icon('files', 15) ?> Copy login details</button></div>
    <?php endforeach; ?>
    <small class="muted">This slip is shown only once. The password is never stored in readable form.</small>
  </div>
  <?php endif;
  $q = trim($_GET['q'] ?? ''); $fs = (int)($_GET['fschool'] ?? 0);
  $users = array_values(array_filter($users, fn($x) => (!$fs || (int)$x['school_id'] === $fs) && ($q === '' || stripos($x['name'] . ' ' . $x['email'] . ' ' . $x['erp_id'], $q) !== false)));
  $pending = count(array_filter($users, fn($x) => !empty($x['must_change_pw']) && $x['active'])); ?>
<div class="kpis">
  <?= kpi('Accounts', count($users), 'shown', 'accent', 'users') ?>
  <?= kpi('Faculty', count(array_filter($users, fn($x) => $x['role'] === 'faculty')), '', 'info', 'cap') ?>
  <?= kpi('Reviewers', count(array_filter($users, fn($x) => role_level($x['role']))), 'Research Heads, Deans, URD, IQAC', 'ok', 'shield') ?>
  <?= kpi('Awaiting first sign-in', $pending, 'one-time password not used yet', $pending ? 'warn' : 'ok', 'clock') ?>
  <?= kpi('Email', mail_ready() ? 'On' : 'Off', mail_ready() ? 'welcome mails are sent' : '<a href="mail.php">switch on →</a>', mail_ready() ? 'ok' : 'bad', 'mail') ?>
</div>
<div class="grid g32">
  <div class="card">
    <div class="card-h"><h2><?= count($users) ?> user(s)</h2>
      <form method="get" class="filters"><input type="hidden" name="tab" value="users">
        <label>Role<select name="frole" onchange="this.form.submit()"><option value="">All roles</option><?php foreach (ROLES as $k => $l): ?><option value="<?= $k ?>" <?= $fr === $k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select></label>
        <label>School<select name="fschool" onchange="this.form.submit()"><option value="0">All</option><?php foreach (schools(false) as $sc): ?><option value="<?= $sc['id'] ?>" <?= $fs === (int)$sc['id'] ? 'selected' : '' ?>><?= e($sc['code']) ?></option><?php endforeach; ?></select></label>
        <label>Search<input name="q" value="<?= e($q) ?>" placeholder="Name, email, ERP"></label></form></div>
    <div class="tbl-wrap"><table id="utbl"><thead><tr><th>Name</th><th>Login</th><th>Role</th><th>School</th><th>Status</th><th></th></tr></thead><tbody>
    <?php foreach ($users as $x):
      $placeholder = empty($x['last_login']) && preg_match('/^(srh\.|dean\.|iqac@|urd@)/', $x['email']);
      $st = !$x['active'] ? '<span class="badge b-muted">Inactive</span>' : (!empty($x['must_change_pw']) ? '<span class="badge b-returned">Awaiting first sign-in</span>' : ($x['last_login'] ? '<span class="badge b-approved">Active</span><div class="ref">' . fmt_date($x['last_login'], true) . '</div>' : '<span class="badge b-muted">Never signed in</span>')); ?>
      <tr style="<?= $x['active'] ? '' : 'opacity:.55' ?>"><td><b><?= e($x['name']) ?></b><?= $placeholder ? ' <span class="badge b-dup">placeholder — assign a person</span>' : '' ?><div class="ref"><?= e($x['designation']) ?><?= $x['department'] ? ' · ' . e($x['department']) : '' ?></div></td>
      <td><?= e($x['email']) ?><div class="ref"><?= e($x['erp_id']) ?></div></td>
      <td><span class="badge b-muted"><?= e(ROLES[$x['role']]) ?><?= ($lv = role_level($x['role'])) ? ' · L' . $lv : '' ?></span></td><td><?= e($x['code'] ?? 'University') ?></td><td><?= $st ?></td>
      <td style="white-space:nowrap"><a class="btn sm" href="?tab=users&edit=<?= $x['id'] ?>">Edit</a> <a class="btn sm" href="submit.php?for=<?= $x['id'] ?>" title="Enter a research record for <?= e($x['name']) ?>"><?= icon('plus', 14) ?></a>
        <?php if ((int)$x['id'] !== (int)$u['id']): ?><form method="post" style="display:inline" onsubmit="return confirm('Create a new one-time password for <?= e($x['name']) ?> and email it to <?= e($x['email']) ?>? Their current password stops working.')"><?= csrf_field() ?><input type="hidden" name="act" value="resend"><input type="hidden" name="tab" value="users"><input type="hidden" name="id" value="<?= $x['id'] ?>"><button class="btn sm" title="Send a new one-time password"><?= icon('mail', 14) ?></button></form><?php endif; ?></td></tr>
    <?php endforeach; ?>
    </tbody></table></div>
  </div>
  <div class="card">
    <h2><?= $edit ? 'Edit user' : 'Add a user' ?></h2>
    <?php if (!$edit): ?><p class="muted" style="margin-top:-.3rem">A one-time password is created automatically<?= mail_ready() ? ' and emailed with the login details' : ' — you will get a login slip to share' ?>. Need many at once? <a href="import_users.php">Bulk add from Excel/CSV →</a></p><?php endif; ?>
    <form method="post"><?= csrf_field() ?><input type="hidden" name="act" value="user_save"><input type="hidden" name="tab" value="users"><input type="hidden" name="id" value="<?= (int)($edit['id'] ?? 0) ?>">
      <label class="f"><span>Full name</span><input name="name" required value="<?= e($edit['name'] ?? '') ?>" placeholder="Dr. Firstname Lastname"></label>
      <label class="f"><span>Email</span><input name="email" type="email" required value="<?= e($edit['email'] ?? '') ?>" placeholder="name@adypu.edu.in"></label>
      <label class="f"><span>ERP ID</span><input name="erp_id" value="<?= e($edit['erp_id'] ?? '') ?>" placeholder="e.g. SE1808"></label>
      <label class="f"><span>Role</span><select name="role"><?php foreach (ROLES as $k => $l): ?><option value="<?= $k ?>" <?= ($edit['role'] ?? 'faculty') === $k ? 'selected' : '' ?>><?= e($l) ?><?= ($lv = role_level($k)) ? " (approval level $lv)" : '' ?></option><?php endforeach; ?></select></label>
      <label class="f"><span>School <small>(Faculty, Research Head, Dean)</small></span><select name="school_id"><option value="0">— University level —</option><?php foreach (schools(false) as $sc): ?><option value="<?= $sc['id'] ?>" <?= (int)($edit['school_id'] ?? 0) === (int)$sc['id'] ? 'selected' : '' ?>><?= e($sc['name']) ?></option><?php endforeach; ?></select></label>
      <label class="f"><span>Department</span><input name="department" value="<?= e($edit['department'] ?? '') ?>"></label>
      <label class="f"><span>Designation</span><input name="designation" value="<?= e($edit['designation'] ?? '') ?>"></label>
      <label class="checklist"><label><input type="checkbox" name="active" value="1" <?= ($edit['active'] ?? 1) ? 'checked' : '' ?>> Active (inactive users cannot sign in; their history is kept)</label></label>
      <?php if ($edit): ?><label class="checklist"><label><input type="checkbox" name="send_now" value="1" checked> If the email changed, send login details with a new one-time password to the new address</label></label><?php endif; ?>
      <div class="btns"><button class="btn primary"><?= $edit ? 'Save changes' : icon('mail', 16) . ' Create &amp; send login' ?></button><?php if ($edit): ?><a class="btn" href="?tab=users">Cancel</a><?php endif; ?></div>
    </form>
    <?php if ($edit && (int)$edit['id'] !== (int)$u['id']): ?>
    <form method="post" style="margin-top:.8rem;border-top:1px solid var(--line);padding-top:.8rem" onsubmit="return confirm('Send a new one-time password to <?= e($edit['email']) ?>?')"><?= csrf_field() ?><input type="hidden" name="act" value="resend"><input type="hidden" name="tab" value="users"><input type="hidden" name="id" value="<?= $edit['id'] ?>">
      <button class="btn"><?= icon('key', 16) ?> Reset &amp; email a new one-time password</button></form>
    <?php endif; ?>
  </div>
</div>
<?php elseif ($tab === 'deleg'): $ds = all('SELECT d.*, a.name fn, a.role fr, b.name tn FROM delegations d JOIN users a ON a.id=d.from_user JOIN users b ON b.id=d.to_user ORDER BY d.id DESC'); ?>
<div class="card"><h2>All delegations</h2><p class="muted">Reviewers create their own delegations from <b>My account</b>. You can revoke any of them here.</p>
  <table><tr><th>From</th><th>To</th><th>Period</th><th>Reason</th><th>Status</th><th></th></tr>
  <?php foreach ($ds as $d): $live = $d['active'] && $d['start_date'] <= date('Y-m-d') && $d['end_date'] >= date('Y-m-d'); ?><tr><td><?= e($d['fn']) ?><div class="ref"><?= e(ROLES[$d['fr']]) ?></div></td><td><?= e($d['tn']) ?></td><td><?= fmt_date($d['start_date']) ?> → <?= fmt_date($d['end_date']) ?></td><td><?= e($d['reason']) ?></td>
    <td><?= !$d['active'] ? '<span class="badge b-muted">revoked</span>' : ($live ? '<span class="badge b-approved">active now</span>' : '<span class="badge b-pending">scheduled / ended</span>') ?></td>
    <td><?php if ($d['active']): ?><form method="post" action="account.php"><?= csrf_field() ?><input type="hidden" name="deleg" value="revoke"><input type="hidden" name="id" value="<?= $d['id'] ?>"><button class="btn sm">Revoke</button></form><?php endif; ?></td></tr><?php endforeach; ?>
  </table></div>
<?php else: ?>
<div class="grid g32">
  <div class="card"><h2>Schools</h2>
    <table><tr><th>Code</th><th>Name</th><th>Departments</th><th></th></tr>
    <?php foreach (schools(false) as $sc): ?><tr style="<?= $sc['active'] ? '' : 'opacity:.5' ?>"><td><b><?= e($sc['code']) ?></b></td><td><?= e($sc['name']) ?></td><td><small><?= e($sc['departments']) ?></small></td><td><a class="btn sm" href="?tab=schools&school=<?= $sc['id'] ?>">Edit</a></td></tr><?php endforeach; ?>
    </table></div>
  <div class="card"><h2><?= $editS ? 'Edit school' : 'Add school' ?></h2>
    <form method="post"><?= csrf_field() ?><input type="hidden" name="act" value="school_save"><input type="hidden" name="tab" value="schools"><input type="hidden" name="id" value="<?= (int)($editS['id'] ?? 0) ?>">
      <label class="f"><span>Code (used in reference numbers)</span><input name="code" required maxlength="8" value="<?= e($editS['code'] ?? '') ?>"></label>
      <label class="f"><span>Name</span><input name="name" required value="<?= e($editS['name'] ?? '') ?>"></label>
      <label class="f"><span>Departments (comma separated)</span><textarea name="departments"><?= e($editS['departments'] ?? '') ?></textarea></label>
      <label class="checklist"><label><input type="checkbox" name="active" value="1" <?= ($editS['active'] ?? 1) ? 'checked' : '' ?>> Active</label></label>
      <button class="btn primary">Save school</button>
    </form></div>
</div>
<?php endif;
page_foot();
