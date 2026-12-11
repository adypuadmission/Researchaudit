<?php
/* Admin: add many users at once from Excel (saved as CSV) or pasted rows. Each new user is emailed a one-time password. */
require __DIR__ . '/inc/bootstrap.php';
require_once __DIR__ . '/inc/layout.php';
$u = require_role(['admin']);

const IMPORT_COLS = ['name', 'email', 'erp_id', 'role', 'school_code', 'department', 'designation'];
const ROLE_ALIASES = ['faculty' => 'faculty', 'staff' => 'faculty', 'teacher' => 'faculty', 'professor' => 'faculty',
    'srh' => 'srh', 'research head' => 'srh', 'school research head' => 'srh', 'rh' => 'srh',
    'dean' => 'dean', 'school dean' => 'dean', 'urd' => 'urd', 'university research dean' => 'urd', 'research dean' => 'urd',
    'iqac' => 'iqac', 'admin' => 'admin', 'administrator' => 'admin'];

if (isset($_GET['template'])) {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="ADYPU_Research_Audit_users_template.csv"');
    $o = fopen('php://output', 'w');
    fwrite($o, "\xEF\xBB\xBF");
    fputcsv($o, IMPORT_COLS);
    $sc = schools()[0]['code'] ?? 'ENG';
    fputcsv($o, ['Dr. Example Faculty', 'example.faculty@adypu.edu.in', 'SE1001', 'faculty', $sc, 'Computer Engineering', 'Assistant Professor']);
    fputcsv($o, ['Dr. Example Head', 'example.head@adypu.edu.in', 'SE1002', 'research head', $sc, '', 'Professor']);
    exit;
}
if (isset($_GET['download']) && !empty($_SESSION['import_creds'])) {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="ADYPU_Research_Audit_login_details_' . date('Ymd_His') . '.csv"');
    $o = fopen('php://output', 'w');
    fwrite($o, "\xEF\xBB\xBF");
    fputcsv($o, ['Name', 'Login email', 'ERP ID', 'Role', 'School', 'One-time password', 'Emailed', 'Portal']);
    foreach ($_SESSION['import_creds'] as $c) fputcsv($o, [...$c, portal_url()]);
    audit('IMPORT_CREDENTIALS_DOWNLOADED', 'user', 0, ['rows' => count($_SESSION['import_creds'])]);
    unset($_SESSION['import_creds']);       // one download only
    exit;
}

function parse_rows(string $text): array
{
    $text = preg_replace('/^\xEF\xBB\xBF/', '', str_replace(["\r\n", "\r"], "\n", $text));
    $lines = array_values(array_filter(explode("\n", $text), fn($l) => trim($l) !== ''));
    if (!$lines) return [];
    $delim = substr_count($lines[0], "\t") > substr_count($lines[0], ',') ? "\t" : ',';
    $rows = array_map(fn($l) => array_map('trim', str_getcsv($l, $delim)), $lines);
    $head = array_map(fn($h) => strtolower(preg_replace('/[^a-z_]/i', '', str_replace([' ', '-'], '_', $h))), $rows[0]);
    $map = [];
    $syn = ['fullname' => 'name', 'name' => 'name', 'email' => 'email', 'emailid' => 'email', 'mail' => 'email', 'erp_id' => 'erp_id', 'erpid' => 'erp_id', 'erp' => 'erp_id', 'employee_id' => 'erp_id',
            'role' => 'role', 'school_code' => 'school_code', 'school' => 'school_code', 'schoolcode' => 'school_code', 'department' => 'department', 'dept' => 'department', 'designation' => 'designation'];
    foreach ($head as $i => $h) if (isset($syn[$h])) $map[$syn[$h]] = $i;
    if (!isset($map['name'], $map['email'])) { $map = array_flip(IMPORT_COLS); } else array_shift($rows);   // no header → assume template order
    $out = [];
    foreach ($rows as $r) { $x = []; foreach (IMPORT_COLS as $c) $x[$c] = isset($map[$c]) ? trim($r[$map[$c]] ?? '') : ''; $out[] = $x; }
    return $out;
}
function validate_rows(array $rows): array
{
    $codes = []; foreach (schools(false) as $sc) { $codes[strtolower($sc['code'])] = (int)$sc['id']; $codes[strtolower($sc['name'])] = (int)$sc['id']; }
    $seen = [];
    foreach ($rows as &$r) {
        $r['errors'] = [];
        $r['email'] = strtolower($r['email']);
        $role = ROLE_ALIASES[strtolower(trim($r['role']))] ?? ($r['role'] === '' ? 'faculty' : null);
        $r['role_key'] = $role;
        $r['school_id'] = $codes[strtolower($r['school_code'])] ?? null;
        if ($r['name'] === '') $r['errors'][] = 'name missing';
        if (!filter_var($r['email'], FILTER_VALIDATE_EMAIL)) $r['errors'][] = 'invalid email';
        if (!$role) $r['errors'][] = 'unknown role “' . $r['role'] . '”';
        if ($role && in_array($role, ['faculty', 'srh', 'dean'], true) && !$r['school_id']) $r['errors'][] = $r['school_code'] === '' ? 'school code missing' : 'unknown school “' . $r['school_code'] . '”';
        if (isset($seen[$r['email']])) $r['errors'][] = 'repeated in file';
        $seen[$r['email']] = 1;
        $r['exists'] = $r['email'] && val('SELECT 1 FROM users WHERE lower(email)=?', [$r['email']]);
        if (!$r['exists'] && $r['erp_id'] !== '' && val('SELECT 1 FROM users WHERE lower(erp_id)=lower(?)', [$r['erp_id']])) $r['errors'][] = 'ERP ID already used';
    }
    return $rows;
}

$results = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $a = $_POST['act'] ?? '';
    if ($a === 'preview') {
        $text = '';
        if (!empty($_FILES['csv']['tmp_name']) && is_uploaded_file($_FILES['csv']['tmp_name'])) {
            if ($_FILES['csv']['size'] > 1024 * 1024) { flash('File too large (max 1 MB).', 'err'); redirect('import_users.php'); }
            if (preg_match('/\.xlsx?$/i', $_FILES['csv']['name'])) { flash('Please save the Excel sheet as CSV (File → Save As → CSV UTF-8) and upload that, or copy the rows from Excel and paste them in the box.', 'err'); redirect('import_users.php'); }
            $text = file_get_contents($_FILES['csv']['tmp_name']);
        } else $text = (string)($_POST['paste'] ?? '');
        $rows = validate_rows(parse_rows($text));
        if (!$rows) { flash('No rows found. Use the template or paste rows copied from Excel.', 'err'); redirect('import_users.php'); }
        if (count($rows) > 300) { flash('Please import at most 300 users at a time.', 'err'); redirect('import_users.php'); }
        $_SESSION['import_rows'] = $rows;
        redirect('import_users.php?step=2');
    } elseif ($a === 'commit' && !empty($_SESSION['import_rows'])) {
        @set_time_limit(0);
        $send = isset($_POST['send']) && mail_ready();
        $results = ['created' => 0, 'skipped' => 0, 'emailed' => 0, 'failed' => 0];
        $creds = [];
        foreach ($_SESSION['import_rows'] as $r) {
            if ($r['errors'] || $r['exists']) { $results['skipped']++; continue; }
            $id = insert('users', ['name' => $r['name'], 'email' => $r['email'], 'erp_id' => $r['erp_id'] ?: null, 'role' => $r['role_key'],
                'school_id' => in_array($r['role_key'], ['faculty', 'srh', 'dean'], true) ? $r['school_id'] : null, 'department' => $r['department'] ?: null,
                'designation' => $r['designation'] ?: null, 'active' => 1, 'password_hash' => password_hash(bin2hex(random_bytes(16)), PASSWORD_DEFAULT), 'created_at' => now()]);
            audit('USER_CREATED', 'user', $id, ['email' => $r['email'], 'role' => $r['role_key'], 'via' => 'bulk import']);
            $nu = one('SELECT * FROM users WHERE id=?', [$id]);
            if ($send) {
                [$pw, $ok] = issue_temp_password($nu, true);
            } else {
                $pw = temp_password();
                update('users', ['password_hash' => password_hash($pw, PASSWORD_DEFAULT), 'must_change_pw' => 1, 'temp_pw_expires' => date('Y-m-d H:i:s', time() + 7 * 86400)], $id);
                audit('ACCOUNT_CREDENTIALS_ISSUED', 'user', $id, ['email' => $r['email'], 'emailed' => false, 'via' => 'bulk import slip']);
                $ok = false;
            }
            $results['created']++; $ok ? $results['emailed']++ : ($send ? $results['failed']++ : null);
            $creds[] = [$r['name'], $r['email'], $r['erp_id'], ROLES[$r['role_key']], $nu['school_id'] ? school((int)$nu['school_id'])['code'] : 'University', $pw, $ok ? 'yes' : 'no'];
        }
        unset($_SESSION['import_rows']);
        $_SESSION['import_creds'] = $creds;
        $_SESSION['import_result'] = $results;
        audit('USERS_BULK_IMPORTED', 'user', 0, $results);
        redirect('import_users.php?step=3');
    } elseif ($a === 'cancel') { unset($_SESSION['import_rows']); redirect('import_users.php'); }
}

$step = (int)($_GET['step'] ?? 1);
page_head('Bulk add users', false, 'Add a whole school or department at once. Every new user gets an email with their login and a one-time password.');
?>
<div class="btns" style="margin-bottom:1rem"><span class="seg">
  <a class="<?= $step === 1 ? 'on' : '' ?>" href="import_users.php">1 · Upload</a><a class="<?= $step === 2 ? 'on' : '' ?>">2 · Check</a><a class="<?= $step === 3 ? 'on' : '' ?>">3 · Done</a></span>
  <a class="btn" href="admin.php"><?= icon('users', 16) ?> Users &amp; schools</a></div>

<?php if ($step === 2 && !empty($_SESSION['import_rows'])):
  $rows = $_SESSION['import_rows'];
  $ok = count(array_filter($rows, fn($r) => !$r['errors'] && !$r['exists']));
  $ex = count(array_filter($rows, fn($r) => $r['exists']));
  $bad = count(array_filter($rows, fn($r) => $r['errors'] && !$r['exists'])); ?>
<div class="kpis"><?= kpi('Rows read', count($rows), '', 'accent', 'files') ?><?= kpi('Will be created', $ok, '', 'ok', 'check') ?><?= kpi('Already have an account', $ex, 'skipped', 'info', 'user') ?><?= kpi('Need fixing', $bad, 'skipped', $bad ? 'bad' : 'ok', 'flag') ?></div>
<div class="card">
  <div class="card-h"><h2>Check before creating</h2><input placeholder="Search…" data-search="#itbl"></div>
  <div class="tbl-wrap"><table id="itbl"><thead><tr><th>#</th><th>Name</th><th>Email / ERP</th><th>Role</th><th>School</th><th>Result</th></tr></thead><tbody>
  <?php foreach ($rows as $i => $r): ?><tr style="<?= $r['errors'] || $r['exists'] ? 'opacity:.7' : '' ?>"><td><?= $i + 1 ?></td><td><b><?= e($r['name']) ?></b><div class="ref"><?= e($r['designation']) ?> <?= e($r['department']) ?></div></td>
    <td><?= e($r['email']) ?><div class="ref"><?= e($r['erp_id']) ?></div></td><td><?= $r['role_key'] ? e(ROLES[$r['role_key']]) : e($r['role']) ?></td><td><?= e($r['school_code'] ?: '—') ?></td>
    <td><?= $r['errors'] ? '<span class="badge b-rejected">' . e(implode(', ', $r['errors'])) . '</span>' : ($r['exists'] ? '<span class="badge b-muted">exists — skip</span>' : '<span class="badge b-approved">ready</span>') ?></td></tr>
  <?php endforeach; ?></tbody></table></div>
  <form method="post" style="margin-top:1rem"><?= csrf_field() ?><input type="hidden" name="act" value="commit">
    <label class="checklist"><label><input type="checkbox" name="send" value="1" <?= mail_ready() ? 'checked' : 'disabled' ?>> Email each new user their login details and one-time password <?= mail_ready() ? '' : '<small>(email is off — <a href="mail.php">switch on</a>; you will get a credentials sheet instead)</small>' ?></label></label>
    <div class="btns"><button class="btn primary" <?= $ok ? '' : 'disabled' ?> onclick="this.disabled=true;this.textContent='Creating accounts… please wait';this.form.submit()"><?= icon('users', 16) ?> Create <?= $ok ?> account(s)</button></div>
  </form>
  <form method="post" style="margin-top:.5rem"><?= csrf_field() ?><input type="hidden" name="act" value="cancel"><button class="btn sm">Start over</button></form>
</div>

<?php elseif ($step === 3 && !empty($_SESSION['import_result'])): $r = $_SESSION['import_result']; unset($_SESSION['import_result']); ?>
<div class="kpis"><?= kpi('Accounts created', $r['created'], '', 'ok', 'check') ?><?= kpi('Welcome emails sent', $r['emailed'], '', 'info', 'mail') ?><?= kpi('Email failed', $r['failed'], $r['failed'] ? 'see Email settings → Outbox' : '', $r['failed'] ? 'bad' : 'ok', 'flag') ?><?= kpi('Skipped', $r['skipped'], 'existing or invalid rows', 'accent', 'files') ?></div>
<div class="card">
  <h2><?= icon('check') ?> Done</h2>
  <p>New users sign in with their email or ERP ID and the one-time password, then set their own password. One-time passwords expire in 7 days.</p>
  <?php if (!empty($_SESSION['import_creds'])): ?>
  <div class="alert info"><b>Credentials sheet:</b> download it now if anyone did not get the email. It can be downloaded <b>only once</b> and contains passwords — keep it private and delete it after sharing.</div>
  <a class="btn primary" href="import_users.php?download=1"><?= icon('download', 16) ?> Download login details (CSV)</a>
  <?php endif; ?>
  <a class="btn" href="admin.php"><?= icon('users', 16) ?> View users</a>
</div>

<?php else: ?>
<div class="grid g32">
  <div class="card">
    <h2><?= icon('upload') ?> Upload or paste</h2>
    <form method="post" enctype="multipart/form-data"><?= csrf_field() ?><input type="hidden" name="act" value="preview">
      <label class="f"><span>CSV file (from Excel: File → Save As → <b>CSV UTF-8</b>)</span><input type="file" name="csv" accept=".csv,.txt,.xlsx,.xls"></label>
      <p class="muted" style="text-align:center;margin:.3rem 0">— or —</p>
      <label class="f"><span>Paste rows copied straight from Excel (with the header row)</span>
        <textarea name="paste" rows="8" placeholder="name	email	erp_id	role	school_code	department	designation&#10;Dr. A. Patil	a.patil@adypu.edu.in	SE1808	faculty	ENG	Computer Engineering	Associate Professor"></textarea></label>
      <button class="btn primary">Check the list →</button>
    </form>
  </div>
  <div class="card">
    <h2><?= icon('help') ?> Columns</h2>
    <a class="btn" href="import_users.php?template=1"><?= icon('download', 16) ?> Download template</a>
    <table style="margin-top:.8rem">
      <tr><td><b>name</b></td><td>Full name with title</td></tr>
      <tr><td><b>email</b></td><td>University email (login)</td></tr>
      <tr><td><b>erp_id</b></td><td>Optional — can also be used to sign in</td></tr>
      <tr><td><b>role</b></td><td><code>faculty</code> (default), <code>research head</code>, <code>dean</code>, <code>urd</code>, <code>iqac</code>, <code>admin</code></td></tr>
      <tr><td><b>school_code</b></td><td>Needed for faculty, research heads, deans:<br><small><?= e(implode(' · ', array_map(fn($s) => $s['code'], schools()))) ?></small></td></tr>
      <tr><td><b>department, designation</b></td><td>Optional</td></tr>
    </table>
    <p class="muted" style="margin-top:.8rem">Existing emails are skipped, so you can re-upload the same sheet safely.</p>
  </div>
</div>
<?php endif; page_foot();
