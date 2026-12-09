<?php
require __DIR__ . '/inc/bootstrap.php';
require_once __DIR__ . '/inc/layout.php';
$ref = trim($_GET['ref'] ?? ''); $code = strtoupper(trim($_GET['code'] ?? ''));
$s = $ref ? one('SELECT s.*, u.name fac FROM submissions s JOIN users u ON u.id=s.user_id WHERE s.ref_no=?', [$ref]) : null;
$valid = $s && $s['status'] === 'APPROVED' && $code !== '' && hash_equals(cert_code($s), $code);
if ($ref) audit('CERTIFICATE_VERIFY', 'submission', (int)($s['id'] ?? 0), ['ref' => $ref, 'result' => $valid ? 'valid' : 'invalid'], ['id' => 0, 'name' => 'public', 'role' => 'public']);
page_head('Verify certificate', true);
?>
<div style="max-width:640px;margin:4vh auto">
  <h1 style="text-align:center;font-size:1.4rem">🔎 Verify a research approval certificate</h1>
  <p class="muted" style="text-align:center"><?= e($CFG['university']) ?></p>
  <div class="card"><form method="get" class="fgrid">
    <label class="f"><span>Reference number</span><input name="ref" value="<?= e($ref) ?>" placeholder="ADYPU/ENG/2026-27/JOUR/0001" required></label>
    <label class="f"><span>Verification code</span><input name="code" value="<?= e($code) ?>" placeholder="12 characters" required></label>
    <button class="btn primary">Verify</button></form></div>
  <?php if ($ref): ?>
    <?php if ($valid): ?>
    <div class="card" style="border:2px solid var(--ok)"><h2 style="color:var(--ok)">✓ Genuine certificate</h2><dl class="kv">
      <dt>Title</dt><dd><?= e($s['title']) ?></dd><dt>Faculty</dt><dd><?= e($s['fac']) ?></dd><dt>School</dt><dd><?= e(school((int)$s['school_id'])['name']) ?></dd>
      <dt>Type</dt><dd><?= e(pub_label($s['ptype'])) ?></dd><dt>Indexing</dt><dd><?= e($s['indexing']) ?> <?= e($s['quartile']) ?></dd><dt>Academic year</dt><dd><?= e($s['ay']) ?></dd>
      <dt>Final approval</dt><dd><?= fmt_date($s['final_at'], true) ?> (IQAC)</dd></dl></div>
    <?php else: ?><div class="alert bad"><b>✖ Not verified.</b> The reference number and code do not match an approved record. The certificate may be altered, or the item is not yet approved.</div><?php endif; ?>
  <?php endif; ?>
  <p style="text-align:center"><a href="login.php">Staff sign in →</a></p>
</div>
<?php page_foot();
