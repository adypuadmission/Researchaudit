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
            $row = ['name' => trim($_POST['name']), 'email' => strtolower(trim($_POST['email'])), 'erp_id' => trim($_POST['erp_id']) ?: null, 'role' => $role,
                    'school_id' => $sid, 'department' => trim($_POST['department'] ?? '') ?: null, 'designation' => trim($_POST['designation'] ?? '') ?: null, 'active' => isset($_POST['active']) ? 1 : 0];
            if ($row['name'] === '' || !filter_var($row['email'], FILTER_VALIDATE_EMAIL)) throw new RuntimeException('Name and a valid email are required.');
            $pw = (string)($_POST['password'] ?? '');
            if ($pw !== '') { if (strlen($pw) < 8) throw new RuntimeException('Password must be at least 8 characters.'); $row['password_hash'] = password_hash($pw, PASSWORD_DEFAULT); }
            if ($id) {
                $before = one('SELECT name,email,erp_id,role,school_id,active FROM users WHERE id=?', [$id]);
                update('users', $row, $id);
                audit('USER_UPDATED', 'user', $id, ['before' => $before, 'after' => array_diff_key($row, ['password_hash' => 1]), 'password_reset' => $pw !== '']);
            } else {
                if ($pw === '') throw new RuntimeException('Set an initial password for the new user.');
                $id = insert('users', $row + ['created_at' => now()]);
                audit('USER_CREATED', 'user', $id, array_diff_key($row, ['password_hash' => 1]));
            }
            flash('User saved.');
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

page_head('Users & schools');
?>
<?php if ($gaps): ?><div class="alert bad"><b>Approval chain gaps — items will get stuck:</b><br><?= e(implode(' · ', $gaps)) ?></div>
<?php else: ?><div class="alert ok">✓ Every school has a Research Head and a Dean, and university-level reviewers exist. The approval chain is complete.</div><?php endif; ?>
<div class="btns" style="margin-bottom:1rem"><a class="btn <?= $tab === 'users' ? 'primary' : '' ?>" href="?tab=users">👥 Users</a><a class="btn <?= $tab === 'schools' ? 'primary' : '' ?>" href="?tab=schools">🏫 Schools &amp; departments</a><a class="btn <?= $tab === 'deleg' ? 'primary' : '' ?>" href="?tab=deleg">🤝 Delegations</a><a class="btn" href="watchlist.php">🚩 Watchlist</a></div>

<?php if ($tab === 'users'): ?>
<div class="grid g32">
  <div class="card">
    <div class="card-h"><h2><?= count($users) ?> user(s)</h2>
      <form method="get" class="filters"><input type="hidden" name="tab" value="users"><select name="frole" onchange="this.form.submit()"><option value="">All roles</option><?php foreach (ROLES as $k => $l): ?><option value="<?= $k ?>" <?= $fr === $k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select><input placeholder="Search…" data-search="#utbl"></form></div>
    <div class="tbl-wrap"><table id="utbl"><thead><tr><th>Name</th><th>Login</th><th>Role</th><th>School</th><th>Last login</th><th></th></tr></thead><tbody>
    <?php foreach ($users as $x): ?><tr style="<?= $x['active'] ? '' : 'opacity:.5' ?>"><td><b><?= e($x['name']) ?></b><div class="ref"><?= e($x['department']) ?></div></td><td><?= e($x['email']) ?><div class="ref"><?= e($x['erp_id']) ?></div></td>
      <td><span class="badge b-muted"><?= e(ROLES[$x['role']]) ?></span></td><td><?= e($x['code'] ?? 'University') ?></td><td><small><?= fmt_date($x['last_login'], true) ?></small></td>
      <td><a class="btn sm" href="?tab=users&edit=<?= $x['id'] ?>">Edit</a></td></tr><?php endforeach; ?>
    </tbody></table></div>
  </div>
  <div class="card">
    <h2><?= $edit ? 'Edit user' : 'Add user' ?></h2>
    <form method="post"><?= csrf_field() ?><input type="hidden" name="act" value="user_save"><input type="hidden" name="tab" value="users"><input type="hidden" name="id" value="<?= (int)($edit['id'] ?? 0) ?>">
      <label class="f"><span>Full name</span><input name="name" required value="<?= e($edit['name'] ?? '') ?>"></label>
      <label class="f"><span>Email</span><input name="email" type="email" required value="<?= e($edit['email'] ?? '') ?>"></label>
      <label class="f"><span>ERP ID</span><input name="erp_id" value="<?= e($edit['erp_id'] ?? '') ?>"></label>
      <label class="f"><span>Role</span><select name="role"><?php foreach (ROLES as $k => $l): ?><option value="<?= $k ?>" <?= ($edit['role'] ?? 'faculty') === $k ? 'selected' : '' ?>><?= e($l) ?><?= ($lv = role_level($k)) ? " (Level $lv)" : '' ?></option><?php endforeach; ?></select></label>
      <label class="f"><span>School <small>(faculty, research head, dean)</small></span><select name="school_id"><option value="0">— University level —</option><?php foreach (schools(false) as $sc): ?><option value="<?= $sc['id'] ?>" <?= (int)($edit['school_id'] ?? 0) === (int)$sc['id'] ? 'selected' : '' ?>><?= e($sc['name']) ?></option><?php endforeach; ?></select></label>
      <label class="f"><span>Department</span><input name="department" value="<?= e($edit['department'] ?? '') ?>"></label>
      <label class="f"><span>Designation</span><input name="designation" value="<?= e($edit['designation'] ?? '') ?>"></label>
      <label class="f"><span><?= $edit ? 'Reset password (leave empty to keep)' : 'Initial password' ?></span><input name="password" type="text" minlength="8" autocomplete="new-password"></label>
      <label class="checklist"><label><input type="checkbox" name="active" value="1" <?= ($edit['active'] ?? 1) ? 'checked' : '' ?>> Active (inactive users cannot sign in; their history is kept)</label></label>
      <div class="btns"><button class="btn primary">Save user</button><?php if ($edit): ?><a class="btn" href="?tab=users">Cancel</a><?php endif; ?></div>
    </form>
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
