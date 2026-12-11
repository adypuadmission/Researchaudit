<?php
require __DIR__ . '/inc/bootstrap.php';
require_once __DIR__ . '/inc/layout.php';
$u = require_login();

$existing = null;
$isAdmin = $u['role'] === 'admin';
if (!empty($_GET['id'])) {
    $existing = one('SELECT * FROM submissions WHERE id=? AND (user_id=? OR entered_by=?)', [(int)$_GET['id'], $u['id'], $u['id']]);
    if (!$existing || $existing['status'] !== 'RETURNED') { flash('Only submissions returned to you for revision can be edited.', 'err'); redirect('list.php'); }
}
/* Every account can record its own research. Administrators can also enter a record for any faculty member. */
$forId = $existing ? (int)$existing['user_id'] : ($isAdmin ? (int)($_POST['for_user'] ?? $_GET['for'] ?? 0) : 0);
$owner = $forId && $forId !== (int)$u['id'] ? one('SELECT * FROM users WHERE id=? AND active=1', [$forId]) : null;
if ($forId && $forId !== (int)$u['id'] && !$owner) { flash('That person was not found or is inactive.', 'err'); redirect('submit.php'); }
$who = $owner ?? $u;
/* University-level accounts (Admin, IQAC, URD) pick the school the work belongs to. */
$fixedSchool = (int)($existing['school_id'] ?? $who['school_id'] ?? 0);
$sid = $fixedSchool ?: (int)($_POST['school_id'] ?? ($_SESSION['last_school'] ?? 0));
$sc = $sid ? school($sid) : null;
$depts = [];
foreach ($fixedSchool ? [school($fixedSchool)] : schools() as $x) foreach (array_filter(array_map('trim', explode(',', (string)$x['departments']))) as $d) $depts[$d] = $d;
$types = pub_types();
$errors = [];
$vals = $existing ? json_decode($existing['data'], true) : [];
$ptype = $existing['ptype'] ?? ($_POST['ptype'] ?? (isset($_GET['type']) && pub_type((string)$_GET['type']) ? (string)$_GET['type'] : 'journal'));
$sdgSel = $existing ? array_filter(explode(',', (string)$existing['sdgs'])) : [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $ptype = $_POST['ptype'] ?? '';
    $t = pub_type($ptype);
    if (!$t) $errors[] = 'Choose a publication type.';
    $ay = $_POST['ay'] ?? '';
    if (!in_array($ay, academic_years(), true)) $errors[] = 'Choose a valid academic year.';
    $dept = trim($_POST['department'] ?? '');
    if (!$fixedSchool) { $sid = (int)($_POST['school_id'] ?? 0); if (!$sid || !school($sid)) $errors[] = 'Choose the school this work belongs to.'; else $_SESSION['last_school'] = $sid; }
    $vals = array_map(fn($v) => trim((string)$v), $_POST['f'][$ptype] ?? []);
    $sdgSel = array_values(array_filter(array_map('intval', $_POST['sdg'] ?? []), fn($n) => isset(SDGS[$n])));
    if ($t) foreach ($t['fields'] as $k => [$label, $in, $req, $opts]) {
        $v = $vals[$k] ?? '';
        if ($req && $v === '') $errors[] = "$label is required.";
        if ($v !== '' && $opts && !in_array($v, $opts, true)) $errors[] = "$label has an invalid value.";
        if ($v !== '' && $in === 'number' && (!is_numeric($v) || $v < 0)) $errors[] = "$label must be a number (no commas or ₹ sign).";
        $vals[$k] = mb_substr($v, 0, 1000);
    }
    if (empty($_POST['declare'])) $errors[] = 'Please accept the declaration.';
    $link = trim($_POST['proof_link'] ?? '');
    if ($link !== '' && !filter_var($link, FILTER_VALIDATE_URL)) $errors[] = 'Proof link must be a valid URL.';

    // proof upload (mandatory for new submissions)
    $file = null;
    if (!empty($_FILES['proof_file']['name'])) {
        $f = $_FILES['proof_file'];
        $ext = strtolower(pathinfo($f['name'], PATHINFO_EXTENSION));
        $mime = (new finfo(FILEINFO_MIME_TYPE))->file($f['tmp_name']);
        if ($f['error'] !== UPLOAD_ERR_OK) $errors[] = 'Proof upload failed (error ' . $f['error'] . ').';
        elseif ($f['size'] > $CFG['max_upload_mb'] * 1048576) $errors[] = "Proof file is larger than {$CFG['max_upload_mb']} MB.";
        elseif (!in_array($ext, $CFG['allowed_ext'], true) || !in_array($mime, ['application/pdf', 'image/jpeg', 'image/png'], true)) $errors[] = 'Proof must be a PDF, JPG or PNG.';
        else $file = $f + ['ext' => $ext];
    } elseif (!$existing) $errors[] = 'Upload the proof document (first page / acceptance / certificate).';

    if (!$errors) {
        $row = ['school_id' => $sid, 'department' => $dept, 'ay' => $ay, 'ptype' => $ptype] + ($owner && !$existing ? ['user_id' => (int)$owner['id'], 'entered_by' => (int)$u['id']] : []) + build_row($ptype, $vals)
             + ['data' => json_encode($vals, JSON_UNESCAPED_UNICODE), 'sdgs' => implode(',', $sdgSel), 'proof_link' => $link];
        if ($file) $row += store_proof((string)file_get_contents($file['tmp_name']), $file['name'], $file['ext']);
        if ($existing) $row['_note'] = trim($_POST['note'] ?? '');
        $id = wf_submit($u, $row, $existing);
        $s = one('SELECT * FROM submissions WHERE id=?', [$id]);
        $msg = $existing ? "Resubmitted {$s['ref_no']} (version {$s['version']})." : ($owner ? "Entered for {$owner['name']}. Reference {$s['ref_no']}." : "Submitted. Your reference number is {$s['ref_no']}.");
        if ($s['dup_of']) { flash($msg . " Note: it looks similar to {$s['dup_of']} — reviewers will check this.", 'warn'); }
        else flash($msg . ' It is now with the ' . LEVELS[(int)$s['current_level']]['label'] . '.');
        redirect('view.php?id=' . $id);
    }
}

page_head($existing ? 'Revise & resubmit · ' . $existing['ref_no'] : 'New research record');
if ($existing) {
    $last = one("SELECT * FROM actions WHERE submission_id=? AND action='RETURN_FACULTY' ORDER BY id DESC LIMIT 1", [$existing['id']]);
    if ($last) echo '<div class="alert"><b>Returned by ' . e(LEVELS[(int)$last['level']]['label']) . ' (' . e($last['actor_name']) . ') on ' . fmt_date($last['created_at'], true) . ':</b><br>' . nl2br(e($last['comment'])) . '</div>';
}
if ($errors) echo '<div class="flash err">' . implode('<br>', array_map('e', $errors)) . '</div>';
?>
<form method="post" enctype="multipart/form-data">
<?= csrf_field() ?>
<?php if ($isAdmin && !$existing):
  $people = all("SELECT u.id, u.name, u.role, u.erp_id, s.code FROM users u LEFT JOIN schools s ON s.id=u.school_id WHERE u.active=1 AND u.id<>? ORDER BY s.code IS NULL, s.code, u.name", [$u['id']]); ?>
<div class="card" style="border:2px solid var(--brand)">
  <div class="card-h"><h2><?= icon('users') ?> Whose record is this?</h2><small>Administrators can enter a record for any faculty member. It goes through the same approval path, the faculty member sees it as theirs, and the audit trail shows that you entered it.</small></div>
  <label class="f" style="max-width:560px"><span>Entering for</span>
    <select name="for_user" onchange="location.href='submit.php?for='+this.value+(new URLSearchParams(location.search).get('type')?'&type='+new URLSearchParams(location.search).get('type'):'')">
      <option value="0">Myself — <?= e($u['name']) ?></option>
      <?php foreach ($people as $x): ?><option value="<?= $x['id'] ?>" <?= $forId === (int)$x['id'] ? 'selected' : '' ?>><?= e($x['name']) ?> · <?= e($x['code'] ?? 'University') ?> · <?= e(ROLES[$x['role']]) ?><?= $x['erp_id'] ? ' · ' . e($x['erp_id']) : '' ?></option><?php endforeach; ?>
    </select></label>
  <?php if ($owner): ?><div class="alert info" style="margin:0">You are entering this record <b>on behalf of <?= e($owner['name']) ?></b>. They will be notified and can follow it on their dashboard. You will not be able to approve it yourself.</div><?php endif; ?>
</div>
<?php endif; ?>
<div class="card">
  <div class="card-h"><h2>1. Academic year &amp; department</h2><small>Academic year runs June to May.</small></div>
  <div class="fgrid">
    <label class="f"><span>Academic year <i>*</i></span><select name="ay" required>
      <?php foreach (academic_years() as $i => $ay): ?><option value="<?= $ay ?>" <?= (($existing['ay'] ?? $_POST['ay'] ?? current_ay()) === $ay) ? 'selected' : '' ?>><?= $ay ?><?= $i === 0 ? ' (current)' : '' ?></option><?php endforeach; ?>
    </select></label>
    <?php if (!$fixedSchool): ?>
    <label class="f"><span>School <i>*</i> <small>(your account is university-level, so choose where this work belongs)</small></span><select name="school_id" required>
      <option value="">— choose —</option><?php foreach (schools() as $x): ?><option value="<?= $x['id'] ?>" <?= $sid === (int)$x['id'] ? 'selected' : '' ?>><?= e($x['name']) ?></option><?php endforeach; ?>
    </select></label>
    <?php endif; ?>
    <label class="f"><span>Department<?= $fixedSchool ? ' · ' . e(school($fixedSchool)['name']) : '' ?></span><input name="department" list="deptlist" value="<?= e($existing['department'] ?? $_POST['department'] ?? $who['department'] ?? '') ?>" placeholder="e.g. Computer Engineering">
      <datalist id="deptlist"><?php foreach ($depts as $d): ?><option value="<?= e($d) ?>"><?php endforeach; ?></datalist></label>
  </div>
</div>

<div class="card" id="xfill" style="border:1.5px dashed var(--brand2)">
  <div class="card-h"><h2>⚡ Quick fill from DOI</h2><small>Journal papers, conference papers, books and chapters with a DOI</small></div>
  <div class="doi-fill"><input type="text" placeholder="Paste a DOI, e.g. 10.1109/ACCESS.2024.1234567 or https://doi.org/…" onkeydown="if(event.key==='Enter'){event.preventDefault();xrefFill()}"><button type="button" class="btn primary" onclick="xrefFill()">Fetch details</button></div>
  <div class="xmsg muted">We look the DOI up on Crossref and fill the title, authors, journal, ISSN, volume, issue, pages and date for you. Filled fields turn green.</div>
</div>

<div class="card">
  <div class="card-h"><h2>2. What are you reporting?</h2><small>Publications, IPR, funding, consultancy and every other research parameter. The fields below change to match.</small></div>
  <?php foreach (TYPE_GROUPS as $gk => [$gl, $gi]): ?>
  <div style="margin:.4rem 0 .9rem"><b style="font-size:.85rem;color:var(--muted);text-transform:uppercase;letter-spacing:.05em"><?= $gi ?> <?= e($gl) ?></b>
  <div class="types" style="margin-top:.4rem">
  <?php foreach (types_in($gk) as $k): $t = $types[$k]; ?>
    <label><input type="radio" name="ptype" value="<?= $k ?>" data-group="<?= $gk ?>" <?= $ptype === $k ? 'checked' : '' ?>><span><?= $t['icon'] ?> <b><?= e($t['label']) ?></b><br><small><?= count($t['fields']) ?> fields</small></span></label>
  <?php endforeach; ?>
  </div></div>
  <?php endforeach; ?>
</div>

<div class="card">
  <div class="card-h"><h2>3. Details</h2><small>IQAC / NAAC format. Amounts in ₹ without commas. Fields with <i style="color:var(--bad)">*</i> are required.</small></div>
  <?php foreach ($types as $k => $t): ?>
  <div data-type="<?= $k ?>" <?= $ptype === $k ? '' : 'hidden' ?>>
    <div class="fgrid">
    <?php foreach ($t['fields'] as $fk => [$label, $in, $req, $opts, $ph]):
        $v = $ptype === $k ? ($vals[$fk] ?? '') : ''; $nm = "f[$k][$fk]"; $r = $req ? 'data-req' : ''; ?>
      <label class="f" <?= $in === 'textarea' ? 'style="grid-column:1/-1"' : '' ?>><span><?= e($label) ?><?= $req ? ' <i>*</i>' : '' ?></span>
      <?php if ($in === 'select'): ?>
        <select name="<?= $nm ?>" <?= $r ?>><option value="">Choose</option><?php foreach ($opts as $o): ?><option <?= $v === $o ? 'selected' : '' ?>><?= e($o) ?></option><?php endforeach; ?></select>
      <?php elseif ($in === 'textarea'): ?>
        <textarea name="<?= $nm ?>" placeholder="<?= e($ph) ?>" <?= $r ?>><?= e($v) ?></textarea>
      <?php else: ?>
        <input type="<?= $in ?>" name="<?= $nm ?>" value="<?= e($v) ?>" placeholder="<?= e($ph) ?>" <?= $in === 'number' ? 'min="0" step="any"' : '' ?> <?= $r ?>>
      <?php endif; ?>
      </label>
    <?php endforeach; ?>
    </div>
  </div>
  <?php endforeach; ?>
  <h3 style="margin-top:.6rem">SDG linkage <small>(if applicable)</small></h3>
  <div class="sdgs">
    <?php foreach (SDGS as $n => $name): ?><label><input type="checkbox" name="sdg[]" value="<?= $n ?>" <?= in_array((string)$n, array_map('strval', $sdgSel), true) ? 'checked' : '' ?>> SDG <?= $n ?> – <?= e($name) ?></label><?php endforeach; ?>
  </div>
</div>

<div class="card">
  <div class="card-h"><h2>4. Proof</h2><small>First page, certificate, sanction letter, agreement or invoice · PDF / JPG / PNG, max <?= (int)$CFG['max_upload_mb'] ?> MB. A SHA-256 fingerprint is recorded for audit.</small></div>
  <div class="fgrid">
    <label class="f"><span>Proof file <?= $existing ? '(leave empty to keep the current file)' : '<i>*</i>' ?></span><input type="file" name="proof_file" accept=".pdf,.jpg,.jpeg,.png" <?= $existing ? '' : 'required' ?>>
      <?php if ($existing && $existing['proof_name']): ?><small>Current: <?= e($existing['proof_name']) ?> · <span class="chain"><?= e(substr($existing['proof_hash'], 0, 16)) ?>…</span></small><?php endif; ?></label>
    <label class="f"><span>Proof link</span><input type="url" name="proof_link" placeholder="https://drive.google.com/..." value="<?= e($existing['proof_link'] ?? $_POST['proof_link'] ?? '') ?>"></label>
  </div>
  <?php if ($existing): ?>
  <label class="f"><span>Note to reviewers — what did you change?</span><textarea name="note" placeholder="e.g. Corrected the quartile to Q2 and uploaded the first page with affiliation."><?= e($_POST['note'] ?? '') ?></textarea></label>
  <?php endif; ?>
  <label class="checklist"><label><input type="checkbox" name="declare" value="1" required> I declare that the information above is true, the publication carries my ADYPU affiliation, and it has not been submitted earlier by me for the same academic year. I understand this declaration is recorded in the audit trail.</label></label>
  <div class="btns" style="margin-top:.8rem">
    <button class="btn primary"><?= $existing ? '🔁 Resubmit for approval' : '📤 Submit for approval' ?></button>
    <a class="btn" href="<?= $existing ? 'view.php?id=' . $existing['id'] : 'list.php' ?>">Cancel</a>
  </div>
  <p class="muted" style="margin:.8rem 0 0">Every record type follows the same route: <b>School Research Head</b> → <b>School Dean</b> → <b>University Research Dean</b> → <b>IQAC</b>. You will be notified at every step.</p>
</div>
</form>
<?php page_foot();
