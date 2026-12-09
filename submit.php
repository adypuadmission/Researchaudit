<?php
require __DIR__ . '/inc/bootstrap.php';
require_once __DIR__ . '/inc/layout.php';
$u = require_role(['faculty']);

$existing = null;
if (!empty($_GET['id'])) {
    $existing = one('SELECT * FROM submissions WHERE id=? AND user_id=?', [(int)$_GET['id'], $u['id']]);
    if (!$existing || $existing['status'] !== 'RETURNED') { flash('Only submissions returned to you for revision can be edited.', 'err'); redirect('list.php'); }
}
$sc = school((int)$u['school_id']);
$depts = array_filter(array_map('trim', explode(',', (string)$sc['departments'])));
$types = pub_types();
$errors = [];
$vals = $existing ? json_decode($existing['data'], true) : [];
$ptype = $existing['ptype'] ?? ($_POST['ptype'] ?? 'journal');
$sdgSel = $existing ? array_filter(explode(',', (string)$existing['sdgs'])) : [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $ptype = $_POST['ptype'] ?? '';
    $t = pub_type($ptype);
    if (!$t) $errors[] = 'Choose a publication type.';
    $ay = $_POST['ay'] ?? '';
    if (!in_array($ay, academic_years(), true)) $errors[] = 'Choose a valid academic year.';
    $dept = trim($_POST['department'] ?? '');
    $vals = array_map(fn($v) => trim((string)$v), $_POST['f'][$ptype] ?? []);
    $sdgSel = array_values(array_filter(array_map('intval', $_POST['sdg'] ?? []), fn($n) => isset(SDGS[$n])));
    if ($t) foreach ($t['fields'] as $k => [$label, $in, $req, $opts]) {
        $v = $vals[$k] ?? '';
        if ($req && $v === '') $errors[] = "$label is required.";
        if ($v !== '' && $opts && !in_array($v, $opts, true)) $errors[] = "$label has an invalid value.";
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
        $map = $t['map'];
        $row = [
            'school_id' => $u['school_id'], 'department' => $dept, 'ay' => $ay, 'ptype' => $ptype,
            'title' => $vals[$map['title']] ?? '', 'venue' => $vals[$map['venue']] ?? '', 'authors' => $vals[$map['authors']] ?? '',
            'pub_date' => $vals[$map['date']] ?? '', 'indexing' => $vals[$map['indexing']] ?? '', 'quartile' => $vals[$map['quartile'] ?? ''] ?? '',
            'doi' => $vals[$map['doi']] ?? '', 'data' => json_encode($vals, JSON_UNESCAPED_UNICODE), 'sdgs' => implode(',', $sdgSel), 'proof_link' => $link,
        ];
        if ($file) {
            $name = bin2hex(random_bytes(16)) . '.' . $file['ext'];
            if (!is_dir($CFG['upload_dir'])) mkdir($CFG['upload_dir'], 0775, true);
            move_uploaded_file($file['tmp_name'], $CFG['upload_dir'] . '/' . $name);
            $row += ['proof_file' => $name, 'proof_name' => mb_substr(basename($file['name']), 0, 200), 'proof_hash' => hash_file('sha256', $CFG['upload_dir'] . '/' . $name)];
        }
        if ($existing) $row['_note'] = trim($_POST['note'] ?? '');
        $id = wf_submit($u, $row, $existing);
        $s = one('SELECT * FROM submissions WHERE id=?', [$id]);
        $msg = $existing ? "Resubmitted {$s['ref_no']} (version {$s['version']})." : "Submitted. Your reference number is {$s['ref_no']}.";
        if ($s['dup_of']) { flash($msg . " Note: it looks similar to {$s['dup_of']} — reviewers will check this.", 'warn'); }
        else flash($msg . ' It is now with the ' . LEVELS[(int)$s['current_level']]['label'] . '.');
        redirect('view.php?id=' . $id);
    }
}

page_head($existing ? 'Revise & resubmit · ' . $existing['ref_no'] : 'New publication submission');
if ($existing) {
    $last = one("SELECT * FROM actions WHERE submission_id=? AND action='RETURN_FACULTY' ORDER BY id DESC LIMIT 1", [$existing['id']]);
    if ($last) echo '<div class="alert"><b>Returned by ' . e(LEVELS[(int)$last['level']]['label']) . ' (' . e($last['actor_name']) . ') on ' . fmt_date($last['created_at'], true) . ':</b><br>' . nl2br(e($last['comment'])) . '</div>';
}
if ($errors) echo '<div class="flash err">' . implode('<br>', array_map('e', $errors)) . '</div>';
?>
<form method="post" enctype="multipart/form-data">
<?= csrf_field() ?>
<div class="card">
  <div class="card-h"><h2>1. Academic year &amp; department</h2><small>Academic year runs June to May.</small></div>
  <div class="fgrid">
    <label class="f"><span>Academic year <i>*</i></span><select name="ay" required>
      <?php foreach (academic_years() as $i => $ay): ?><option value="<?= $ay ?>" <?= (($existing['ay'] ?? $_POST['ay'] ?? current_ay()) === $ay) ? 'selected' : '' ?>><?= $ay ?><?= $i === 0 ? ' (current)' : '' ?></option><?php endforeach; ?>
    </select></label>
    <label class="f"><span>Department · <?= e($sc['name']) ?></span><select name="department">
      <?php foreach ($depts as $d): ?><option <?= (($existing['department'] ?? $_POST['department'] ?? $u['department']) === $d) ? 'selected' : '' ?>><?= e($d) ?></option><?php endforeach; ?>
    </select></label>
  </div>
</div>

<div class="card" id="xfill" style="border:1.5px dashed var(--brand2)">
  <div class="card-h"><h2>⚡ Quick fill from DOI</h2><small>Journal papers, conference papers, books and chapters with a DOI</small></div>
  <div class="doi-fill"><input type="text" placeholder="Paste a DOI, e.g. 10.1109/ACCESS.2024.1234567 or https://doi.org/…" onkeydown="if(event.key==='Enter'){event.preventDefault();xrefFill()}"><button type="button" class="btn primary" onclick="xrefFill()">Fetch details</button></div>
  <div class="xmsg muted">We look the DOI up on Crossref and fill the title, authors, journal, ISSN, volume, issue, pages and date for you. Filled fields turn green.</div>
</div>

<div class="card">
  <div class="card-h"><h2>2. Type of publication</h2><small>The fields below change to match.</small></div>
  <div class="types">
  <?php foreach ($types as $k => $t): ?>
    <label><input type="radio" name="ptype" value="<?= $k ?>" <?= $ptype === $k ? 'checked' : '' ?>><span><?= $t['icon'] ?> <b><?= e($t['label']) ?></b><br><small><?= count($t['fields']) ?> fields</small></span></label>
  <?php endforeach; ?>
  </div>
</div>

<div class="card">
  <div class="card-h"><h2>3. Details</h2><small>From the IQAC format. Fields with <i style="color:var(--bad)">*</i> are required.</small></div>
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
        <input type="<?= $in ?>" name="<?= $nm ?>" value="<?= e($v) ?>" placeholder="<?= e($ph) ?>" <?= $r ?>>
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
  <div class="card-h"><h2>4. Proof</h2><small>PDF / JPG / PNG, max <?= (int)$CFG['max_upload_mb'] ?> MB. A SHA-256 fingerprint is recorded for audit.</small></div>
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
  <p class="muted" style="margin:.8rem 0 0">Route: <b>School Research Head</b> → <b>School Dean</b> → <b>University Research Dean</b> → <b>IQAC</b>. You will be notified at every step.</p>
</div>
</form>
<?php page_foot();
