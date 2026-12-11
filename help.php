<?php
require __DIR__ . '/inc/bootstrap.php';
require_once __DIR__ . '/inc/layout.php';
$u = require_login();
$r = $u['role'];
page_head('Help & guide', false, 'Everything you need, in a few short steps.');
?>
<div class="card">
  <h2><?= icon('activity') ?> How a record moves</h2>
  <div class="flow" style="display:flex;flex-wrap:wrap;gap:.5rem;align-items:center">
    <?php $st = ['Faculty submits', 'School Research Head', 'School Dean', 'University Research Dean', 'IQAC verifies'];
    foreach ($st as $i => $x): ?><span class="chip <?= $i === 0 || $i === 4 ? 'red' : '' ?>"><?= $i ? 'L' . $i . ' · ' : '' ?><?= e($x) ?></span><?= $i < 4 ? icon('chev', 16) : '' ?><?php endforeach; ?>
  </div>
  <p class="muted" style="margin:.8rem 0 0">At every level the reviewer can <b>approve &amp; forward</b> (with a comment), <b>return</b> it to the faculty or to the previous level with a comment, or <b>reject</b> it with a reason. Every step is time-stamped in a tamper-proof audit trail.</p>
</div>

<div class="grid g2">
<?php if ($r === 'faculty'): ?>
  <div class="card"><h2><?= icon('plus') ?> Add a research record</h2><div class="steps-help">
    <div><div><b>Click “New record”</b><p class="muted">Top-right red button, or a quick-add tile on your dashboard.</p></div></div>
    <div><div><b>Paste the DOI (for papers)</b><p class="muted">Title, authors, journal, ISSN, volume and date fill in automatically.</p></div></div>
    <div><div><b>Pick the type and complete the fields</b><p class="muted">Patent, copyright, grant, consultancy… the form changes to match.</p></div></div>
    <div><div><b>Attach proof (PDF) and submit</b><p class="muted">It goes to your School Research Head. You get a notification at every step.</p></div></div>
  </div></div>
  <div class="card"><h2><?= icon('flag') ?> If it comes back to you</h2><div class="steps-help">
    <div><div><b>Read the reviewer’s comment</b><p class="muted">Shown on your dashboard under “Returned to you”.</p></div></div>
    <div><div><b>Click “Revise &amp; resubmit”</b><p class="muted">Correct the details or proof. A new version is created; the old one stays in history.</p></div></div>
    <div><div><b>Track it live</b><p class="muted">The progress bar shows exactly which level has it and for how many days.</p></div></div>
  </div></div>
<?php elseif (is_reviewer($u)): ?>
  <div class="card"><h2><?= icon('inbox') ?> Review an item</h2><div class="steps-help">
    <div><div><b>Open your queue</b><p class="muted">“Review queue” button, top-right. Oldest items first; overdue ones are flagged.</p></div></div>
    <div><div><b>Check the proof and the checklist</b><p class="muted">Indexing, author affiliation, proof file, duplicates and the journal watchlist are shown for you.</p></div></div>
    <div><div><b>Decide with a comment</b><p class="muted">Approve &amp; forward, return to faculty / previous level, or reject.</p></div></div>
  </div></div>
  <div class="card"><h2><?= icon('user') ?> Going on leave?</h2><div class="steps-help">
    <div><div><b>My account → Out-of-office</b><p class="muted">Choose a colleague and dates. Your queue is delegated, and every decision records who acted for whom.</p></div></div>
    <div><div><b>SLA reminders</b><p class="muted">Items past the time limit for your level are escalated automatically.</p></div></div>
  </div></div>
<?php endif; ?>
<?php if ($r === 'admin'): ?>
  <div class="card"><h2><?= icon('users') ?> Create accounts</h2><div class="steps-help">
    <div><div><b>Switch on email once</b><p class="muted"><a href="mail.php">Email settings</a> → Google Apps Script (3 minutes).</p></div></div>
    <div><div><b>Add one person</b><p class="muted"><a href="admin.php">Users &amp; schools</a> → fill name, email, role, school → <b>Create &amp; send login</b>.</p></div></div>
    <div><div><b>Or add many</b><p class="muted"><a href="import_users.php">Bulk add users</a> → upload the CSV template or paste from Excel.</p></div></div>
    <div><div><b>They sign in</b><p class="muted">With the one-time password from the email, then set their own password.</p></div></div>
  </div></div>
  <div class="card"><h2><?= icon('shield') ?> Roles &amp; who sees what</h2>
    <table>
      <tr><td><b>Faculty</b></td><td>Own records only</td></tr>
      <tr><td><b>School Research Head</b> (L1)</td><td>Own school’s queue</td></tr>
      <tr><td><b>School Dean</b> (L2)</td><td>Own school’s queue</td></tr>
      <tr><td><b>University Research Dean</b> (L3)</td><td>All schools</td></tr>
      <tr><td><b>IQAC</b> (L4)</td><td>All schools, final verification, NAAC exports</td></tr>
      <tr><td><b>Admin</b></td><td>Users, schools, settings, audit trail</td></tr>
    </table>
    <p class="muted">Every school needs one active Research Head and one Dean, otherwise items get stuck — the Users page warns you.</p></div>
<?php endif; ?>
</div>

<div class="card">
  <h2><?= icon('help') ?> Frequently asked</h2>
  <details class="faq"><summary>I forgot my password.</summary><p>On the sign-in page click <b>Forgot password?</b>, enter your email or ERP ID and type the 6-digit code that arrives by email (valid 10 minutes). Or ask the administrator to send you a new one-time password.</p></details>
  <details class="faq"><summary>My one-time password doesn’t work.</summary><p>It works once and expires after 7 days. Use <b>Forgot password?</b> or ask the administrator to reset it. Copy it exactly — it looks like <code>Adypu-KQMT-4829</code>.</p></details>
  <details class="faq"><summary>Can I sign in with my ERP ID?</summary><p>Yes — your email or your ERP ID both work.</p></details>
  <details class="faq"><summary>Who can see my records?</summary><p>You, the reviewers of your school (Research Head, Dean), the University Research Dean, IQAC and the administrator. Approved records can appear on the public research showcase.</p></details>
  <details class="faq"><summary>Is anything ever deleted?</summary><p>No. Revisions create new versions and every decision is chained in the audit trail, so the history can be verified at any time.</p></details>
  <details class="faq"><summary>Where are the NAAC / NIRF reports?</summary><p><b>Reports</b> → choose the year and school → download the Criterion III tables or the research-parameters sheet.</p></details>
</div>
<?php page_foot();
