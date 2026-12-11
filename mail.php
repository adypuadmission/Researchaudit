<?php
/* Admin: switch on automatic emails (Google Apps Script relay recommended), test, and see every email sent. */
require __DIR__ . '/inc/bootstrap.php';
require_once __DIR__ . '/inc/layout.php';
$u = require_role(['admin']);

$envLocked = fn(string $k) => in_array($k, ['provider', 'webhook_url', 'from_name', 'brevo_key', 'from_email', 'smtp_host'], true)
    && (getenv(['provider' => 'MAIL_PROVIDER', 'webhook_url' => 'MAIL_WEBHOOK_URL', 'from_name' => 'MAIL_FROM_NAME', 'brevo_key' => 'BREVO_API_KEY', 'from_email' => 'MAIL_FROM', 'smtp_host' => 'SMTP_HOST'][$k]) ?: '') !== '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $a = $_POST['act'] ?? '';
    if ($a === 'save') {
        $prov = $_POST['provider'] ?? 'none';
        if (!in_array($prov, ['none', 'appsscript', 'brevo', 'smtp'], true)) $prov = 'none';
        $url = trim($_POST['webhook_url'] ?? '');
        if ($url !== '' && !preg_match('#^https://script\.google(usercontent)?\.com/#', $url) && $prov === 'appsscript') { flash('The web-app URL should start with https://script.google.com/macros/s/…', 'err'); redirect('mail.php'); }
        foreach (['provider' => $prov, 'webhook_url' => $url, 'from_name' => trim($_POST['from_name'] ?? 'ADYPU Research Audit'), 'from_email' => trim($_POST['from_email'] ?? ''),
                  'smtp_host' => trim($_POST['smtp_host'] ?? ''), 'smtp_port' => trim($_POST['smtp_port'] ?? '587'), 'smtp_user' => trim($_POST['smtp_user'] ?? '')] as $k => $v)
            if (!$envLocked($k)) meta_set('mail_' . $k, $v);
        foreach (['brevo_key', 'smtp_pass'] as $k) if (($v = trim($_POST[$k] ?? '')) !== '') meta_set('mail_' . $k, $v);   // blank = keep current
        if (($pu = trim($_POST['public_url'] ?? '')) !== '') meta_set('public_url', rtrim($pu, '/'));
        audit('MAIL_SETTINGS_SAVED', 'meta', 0, ['provider' => $prov, 'webhook_set' => $url !== '']);
        flash(mail_ready() ? 'Saved. Email is ON — now send yourself a test email.' : 'Saved. Email stays OFF until the provider details are complete.', mail_ready() ? 'ok' : 'warn');
    } elseif ($a === 'test') {
        $to = filter_var(trim($_POST['to'] ?? ''), FILTER_VALIDATE_EMAIL) ?: $u['email'];
        [$ok, $err] = send_mail($to, 'Test email – ADYPU Research Audit', mail_layout('Email is working ✓', '<p>This is a test message from the ADYPU Research Audit portal. New users will now receive their login details and one-time password automatically.</p><p>Sent ' . date('d M Y, h:i A') . '.</p>', 'Open the portal', portal_url()), (int)$u['id']);
        audit('MAIL_TEST', 'meta', 0, ['to' => $to, 'ok' => $ok, 'error' => $ok ? null : $err]);
        flash($ok ? "Test email sent to $to. Check the inbox (and the spam folder the first time)." : 'Test failed: ' . $err, $ok ? 'ok' : 'err');
    } elseif ($a === 'resend') {
        $m = one('SELECT * FROM outbox WHERE id=?', [(int)$_POST['id']]);
        if ($m) {
            if (str_contains($m['subject'], 'login details') || str_contains($m['subject'], 'one-time password')) {
                flash('Login emails contain a one-time password, so they cannot be re-sent as they are. Use the envelope button on Users & schools to issue a fresh one.', 'warn');
            } else {
                [$ok, $err] = send_mail($m['to_email'], $m['subject'], $m['body'], $m['user_id'] ? (int)$m['user_id'] : null);
                flash($ok ? 'Re-sent.' : 'Still failing: ' . $err, $ok ? 'ok' : 'err');
            }
        }
    } elseif ($a === 'new_secret') {
        meta_set('mail_secret', bin2hex(random_bytes(20)));
        audit('MAIL_SECRET_ROTATED', 'meta', 0, []);
        flash('New secret created. Paste the updated script into Apps Script and deploy a new version, otherwise emails will fail.', 'warn');
    }
    redirect('mail.php' . (isset($_POST['tab']) ? '?tab=' . urlencode($_POST['tab']) : ''));
}

$prov = mail_setting('provider', 'none');
$tab = $_GET['tab'] ?? 'setup';
$sent = (int)val("SELECT COUNT(*) FROM outbox WHERE status='sent'");
$failed = (int)val("SELECT COUNT(*) FROM outbox WHERE status IN ('failed','not_sent')");
$today = (int)val("SELECT COUNT(*) FROM outbox WHERE status='sent' AND sent_at>=?", [date('Y-m-d 00:00:00')]);
$secret = mail_secret();
$script = <<<JS
// ADYPU Research Audit – email relay (Google Apps Script)
// Sends the portal's emails from this Google Workspace mailbox.
const SECRET = '$secret';

function doPost(e) {
  try {
    const d = JSON.parse(e.postData.contents);
    if (d.secret !== SECRET) return reply({ ok: false, error: 'Wrong secret' });
    if (!d.to || !d.subject) return reply({ ok: false, error: 'Missing to/subject' });
    MailApp.sendEmail({ to: d.to, subject: d.subject, htmlBody: d.html, name: d.name || 'ADYPU Research Audit' });
    return reply({ ok: true, quotaLeft: MailApp.getRemainingDailyQuota() });
  } catch (err) {
    return reply({ ok: false, error: String(err) });
  }
}

function doGet() { return reply({ ok: true, service: 'ADYPU Research Audit mail relay' }); }

// Run this once from the editor to grant the "send email" permission.
function authorize() { Logger.log('Emails left today: ' + MailApp.getRemainingDailyQuota()); }

function reply(o) {
  return ContentService.createTextOutput(JSON.stringify(o)).setMimeType(ContentService.MimeType.JSON);
}
JS;

page_head('Email settings', false, 'Switch on automatic emails: welcome mails with login details and one-time passwords and password-reset codes.');
?>
<div class="kpis">
  <?= kpi('Status', mail_ready() ? 'ON' : 'OFF', mail_ready() ? ['appsscript' => 'Google Apps Script', 'brevo' => 'Brevo', 'smtp' => 'SMTP'][$prov] : 'follow the 4 steps below', mail_ready() ? 'ok' : 'bad', 'mail') ?>
  <?= kpi('Sent', $sent, $today . ' today', 'info', 'check') ?>
  <?= kpi('Not delivered', $failed, $failed ? '<a href="?tab=outbox">see why →</a>' : 'all good', $failed ? 'warn' : 'ok', 'clock') ?>
  <?= kpi('Portal link in emails', parse_url(portal_url(), PHP_URL_HOST) ?: '—', 'used in every email', 'accent', 'link') ?>
</div>
<div class="btns" style="margin-bottom:1rem"><span class="seg"><a class="<?= $tab === 'setup' ? 'on' : '' ?>" href="?tab=setup">Set up</a><a class="<?= $tab === 'outbox' ? 'on' : '' ?>" href="?tab=outbox">Outbox (<?= (int)val('SELECT COUNT(*) FROM outbox') ?>)</a></span></div>

<?php if ($tab === 'outbox'): $rows = all('SELECT * FROM outbox ORDER BY id DESC LIMIT 200'); ?>
<div class="card"><div class="card-h"><h2>Every email the portal tried to send</h2><input placeholder="Search…" data-search="#otbl"></div>
  <div class="tbl-wrap"><table id="otbl"><thead><tr><th>When</th><th>To</th><th>Subject</th><th>Status</th><th></th></tr></thead><tbody>
  <?php foreach ($rows as $m): ?><tr><td><small><?= fmt_date($m['created_at'], true) ?></small></td><td><?= e($m['to_email']) ?></td><td><?= e($m['subject']) ?></td>
    <td><?= $m['status'] === 'sent' ? '<span class="badge b-approved">Sent</span>' : '<span class="badge b-rejected">' . e(str_replace('_', ' ', $m['status'])) . '</span><div class="ref">' . e(mb_substr((string)$m['error'], 0, 120)) . '</div>' ?></td>
    <td><?php if ($m['status'] !== 'sent'): ?><form method="post"><?= csrf_field() ?><input type="hidden" name="act" value="resend"><input type="hidden" name="tab" value="outbox"><input type="hidden" name="id" value="<?= $m['id'] ?>"><button class="btn sm">Retry</button></form><?php endif; ?></td></tr>
  <?php endforeach; if (!$rows): ?><tr><td colspan="5" class="muted">No emails yet.</td></tr><?php endif; ?>
  </tbody></table></div></div>
<?php else: ?>
<div class="grid g32">
  <div class="card">
    <h2><?= icon('sparkle') ?> Google Apps Script — free, sends from your university mailbox</h2>
    <p class="muted">Takes about 3 minutes. Emails go out from the Google Workspace account you do this with (for example <b>associatedeanacademic@adypu.edu.in</b>), up to 1,500 a day.</p>
    <div class="steps-help">
      <div><div><b>Open Apps Script</b><p>Signed in with the university mailbox, open <a href="https://script.google.com/home/projects/create" target="_blank" rel="noopener">script.google.com → New project</a>. Name it “ADYPU Research Audit mail”.</p></div></div>
      <div><div><b>Paste this script</b><p>Delete everything in the editor, paste the code below and press <b>Save</b>. Then choose <b>authorize</b> in the function list and click <b>Run</b> → allow the permission to send email.</p>
        <div style="position:relative"><button type="button" class="btn sm" style="position:absolute;right:.5rem;top:.5rem" onclick="copyText(document.getElementById('gas').textContent,this)"><?= icon('files', 14) ?> Copy code</button>
        <pre id="gas" style="max-height:260px;overflow:auto;background:#1d2433;color:#e8ecf3;padding:1rem;border-radius:10px;font:12.5px/1.5 var(--fm)"><?= e($script) ?></pre></div>
        <small class="muted">The code contains this portal’s private secret, so only requests from this portal are accepted. Keep it to yourself.</small></div></div>
      <div><div><b>Deploy as a web app</b><p><b>Deploy → New deployment</b> → type <b>Web app</b> → Execute as: <b>Me</b> → Who has access: <b>Anyone</b> → <b>Deploy</b>. Copy the <b>Web app URL</b> (it ends in <code>/exec</code>).</p></div></div>
      <div><div><b>Paste the URL here, save, then send a test</b><p>Use the form on the right. When the test email arrives, the portal is ready.</p></div></div>
    </div>
    <form method="post" style="margin-top:.6rem" onsubmit="return confirm('Create a new secret? The current Apps Script will stop working until you paste the new code and deploy again.')"><?= csrf_field() ?><input type="hidden" name="act" value="new_secret"><button class="btn sm"><?= icon('key', 14) ?> Rotate secret</button></form>
  </div>
  <div>
    <div class="card">
      <h2>Settings</h2>
      <form method="post"><?= csrf_field() ?><input type="hidden" name="act" value="save">
        <label class="f"><span>Send emails with</span><select name="provider" id="prov" onchange="document.querySelectorAll('[data-p]').forEach(x=>x.hidden=x.dataset.p!==this.value)" <?= $envLocked('provider') ? 'disabled' : '' ?>>
          <?php foreach (['appsscript' => 'Google Apps Script (recommended)', 'brevo' => 'Brevo API', 'smtp' => 'SMTP server', 'none' => 'Off — show login slips only'] as $k => $l): ?><option value="<?= $k ?>" <?= $prov === $k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select></label>
        <div data-p="appsscript" <?= $prov === 'appsscript' || $prov === 'none' ? '' : 'hidden' ?>>
          <label class="f"><span>Apps Script web-app URL</span><input name="webhook_url" value="<?= e(mail_setting('webhook_url')) ?>" placeholder="https://script.google.com/macros/s/…/exec" <?= $envLocked('webhook_url') ? 'disabled' : '' ?>></label></div>
        <div data-p="brevo" <?= $prov === 'brevo' ? '' : 'hidden' ?>>
          <label class="f"><span>Brevo API key <small>(leave blank to keep)</small></span><input name="brevo_key" type="password" autocomplete="off"></label></div>
        <div data-p="smtp" <?= $prov === 'smtp' ? '' : 'hidden' ?>>
          <div class="alert info">Render’s free plan blocks SMTP ports — use Apps Script there.</div>
          <label class="f"><span>SMTP host</span><input name="smtp_host" value="<?= e(mail_setting('smtp_host')) ?>"></label>
          <label class="f"><span>Port</span><input name="smtp_port" value="<?= e(mail_setting('smtp_port', '587')) ?>"></label>
          <label class="f"><span>Username</span><input name="smtp_user" value="<?= e(mail_setting('smtp_user')) ?>"></label>
          <label class="f"><span>Password <small>(leave blank to keep)</small></span><input name="smtp_pass" type="password" autocomplete="off"></label></div>
        <div data-p="brevo" <?= $prov === 'brevo' ? '' : 'hidden' ?>><label class="f"><span>From email</span><input name="from_email" value="<?= e(mail_setting('from_email')) ?>"></label></div>
        <label class="f"><span>Sender name</span><input name="from_name" value="<?= e(mail_setting('from_name', 'ADYPU Research Audit')) ?>"></label>
        <label class="f"><span>Portal address used in emails</span><input name="public_url" value="<?= e(portal_url()) ?>" placeholder="https://adypu-research-audit.onrender.com"></label>
        <button class="btn primary">Save settings</button>
      </form>
    </div>
    <div class="card">
      <h2><?= icon('mail') ?> Send a test email</h2>
      <form method="post" class="filters"><?= csrf_field() ?><input type="hidden" name="act" value="test">
        <label style="flex:1">To<input name="to" type="email" value="<?= e($u['email']) ?>"></label><button class="btn primary" <?= mail_ready() ? '' : 'disabled' ?>>Send test</button></form>
      <?php if (!mail_ready()): ?><small class="muted">Save the settings first.</small><?php endif; ?>
    </div>
    <div class="card"><h2>What gets emailed</h2>
      <ul class="clean" style="margin:0;padding-left:1.1rem;line-height:1.8">
        <li>New account → login email/ERP ID + one-time password (valid 7 days, must be changed at first sign-in)</li>
        <li>Admin reset → a fresh one-time password</li>
        <li>“Forgot password” → a 6-digit code valid for 10 minutes</li>
        <li>Every email is logged in the Outbox (audit-ready)</li></ul></div>
  </div>
</div>
<?php endif; page_foot();
