<?php
require __DIR__ . '/inc/bootstrap.php';
$u = require_login();
$s = one('SELECT s.*, u.name fac, u.erp_id, u.designation FROM submissions s JOIN users u ON u.id=s.user_id WHERE s.id=?', [(int)($_GET['id'] ?? 0)]);
if (!$s || !can_view($u, $s) || $s['status'] !== 'APPROVED') { http_response_code(404); exit('Certificate available only for approved submissions.'); }
$code = cert_code($s);
$url = base_url() . '/verify.php?ref=' . rawurlencode($s['ref_no']) . '&code=' . $code;
$appr = [];
foreach (all("SELECT * FROM actions WHERE submission_id=? AND action IN ('FORWARD','FINAL_APPROVE') ORDER BY id", [$s['id']]) as $a) $appr[(int)$a['level']] = $a;
audit('CERTIFICATE_GENERATED', 'submission', (int)$s['id'], ['ref' => $s['ref_no'], 'code' => $code]);
$sc = school((int)$s['school_id']);
?><!doctype html><html><head><meta charset="utf-8"><title>Approval Certificate · <?= e($s['ref_no']) ?></title>
<style>
body{font-family:Georgia,"Times New Roman",serif;background:#eee;margin:0;padding:2rem;color:#1a1a1a}
.cert{max-width:900px;margin:auto;background:#fff;padding:3rem 3.4rem;border:12px double #9b1c2e;position:relative}
.cert h1{text-align:center;color:#9b1c2e;letter-spacing:.08em;margin:.2rem 0;font-size:1.9rem}
.uni{text-align:center;font-size:1.15rem;font-weight:bold}.sub{text-align:center;color:#666;font-family:Arial;font-size:.85rem}
.ref{font-family:Consolas,monospace;text-align:center;margin:.8rem 0 1.4rem;color:#555}
.body{font-size:1.05rem;line-height:1.7;text-align:justify}
table{width:100%;border-collapse:collapse;margin:1.2rem 0;font-family:Arial;font-size:.85rem}
td,th{border:1px solid #ccc;padding:.45rem .6rem;text-align:left}th{background:#f6f0e4}
.foot{display:flex;justify-content:space-between;align-items:flex-end;margin-top:1.5rem;font-family:Arial;font-size:.78rem;color:#555}
.seal{position:absolute;right:3rem;top:2.4rem;width:90px;height:90px;border-radius:50%;border:3px solid #c8932f;color:#c8932f;display:grid;place-items:center;text-align:center;font:bold .7rem Arial;transform:rotate(-12deg)}
.btn{display:block;margin:1rem auto;padding:.6rem 1.4rem;font:600 .95rem Arial;background:#9b1c2e;color:#fff;border:0;border-radius:8px;cursor:pointer}
@media print{body{background:#fff;padding:0}.btn{display:none}}
</style></head><body>
<button class="btn" onclick="print()">🖨️ Print / Save as PDF</button>
<div class="cert">
  <div class="seal">IQAC<br>VERIFIED<br>✓</div>
  <div class="uni">Ajeenkya D Y Patil University, Pune</div>
  <div class="sub">Internal Quality Assurance Cell · Research &amp; Development</div>
  <h1>CERTIFICATE OF RESEARCH OUTPUT APPROVAL</h1>
  <div class="ref">Ref. No. <?= e($s['ref_no']) ?> · Verification code <b><?= $code ?></b></div>
  <div class="body">This is to certify that the <?= e(strtolower(pub_label($s['ptype']))) ?> titled <b>“<?= e($s['title']) ?>”</b>
  by <b><?= e($s['fac']) ?></b> (ERP <?= e($s['erp_id']) ?>), <?= e($s['department']) ?>, <?= e($sc['name']) ?>,
  <?= $s['venue'] ? 'published / recorded in <i>' . e($s['venue']) . '</i>' : '' ?><?= $s['indexing'] ? ' (' . e($s['indexing']) . ($s['quartile'] ? ', ' . e($s['quartile']) : '') . ')' : '' ?>,
  has been verified through the University's four-level approval process and is accepted as a research output of the University for the academic year <b><?= e($s['ay']) ?></b>.</div>
  <table><tr><th>Level</th><th>Authority</th><th>Approved by</th><th>Date</th></tr>
  <?php foreach (LEVELS as $l => $L): $a = $appr[$l] ?? null; ?><tr><td><?= $l ?></td><td><?= e($L['label']) ?></td><td><?= e($a['actor_name'] ?? '—') ?></td><td><?= $a ? fmt_date($a['created_at'], true) : '—' ?></td></tr><?php endforeach; ?>
  </table>
  <div class="foot">
    <div>DOI / ID: <?= e($s['doi'] ?: '—') ?><br>Proof SHA-256: <span style="font-family:Consolas;font-size:.7rem"><?= e($s['proof_hash']) ?></span><br>
    Issued <?= fmt_date($s['final_at'], true) ?>. Electronically generated; no signature required.<br>Verify at: <?= e($url) ?></div>
    <div id="qr"></div>
  </div>
</div>
<script src="assets/vendor/qrcode.min.js"></script>
<script>try{new QRCode(document.getElementById('qr'),{text:<?= json_encode($url) ?>,width:96,height:96})}catch(e){}</script>
</body></html>
