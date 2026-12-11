<?php
/* Forgot password: 6-digit one-time code by email, valid 10 minutes, 5 attempts. */
require __DIR__ . '/inc/bootstrap.php';
require_once __DIR__ . '/inc/layout.php';
if (user()) redirect('dashboard.php');

$step = $_SESSION['fp_uid'] ?? null ? 2 : 1;
$err = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    if (($_POST['act'] ?? '') === 'send') {
        $id = trim($_POST['login'] ?? '');
        $u = $id !== '' ? one('SELECT * FROM users WHERE (lower(email)=lower(?) OR lower(erp_id)=lower(?)) AND active=1', [$id, $id]) : null;
        $recent = (int)val("SELECT COUNT(*) FROM audit_log WHERE event='PASSWORD_OTP_SENT' AND ts>? AND (entity_id=? OR ip=?)", [date('Y-m-d H:i:s', time() - 900), (int)($u['id'] ?? -1), ip()]);
        if ($recent >= 3) {
            $err = 'Too many codes requested. Please wait 15 minutes.';
        } else {
            if ($u) {
                $code = str_pad((string)random_int(0, 999999), 6, '0', STR_PAD_LEFT);
                update('users', ['otp_hash' => password_hash($code, PASSWORD_DEFAULT), 'otp_expires' => date('Y-m-d H:i:s', time() + 600), 'otp_tries' => 0], (int)$u['id']);
                $body = '<p>Dear ' . e($u['name']) . ',</p><p>Use this one-time code to reset your password. It is valid for <b>10 minutes</b>.</p>'
                    . '<p style="font-family:Consolas,monospace;font-size:30px;letter-spacing:8px;font-weight:700;color:#99151f;background:#f6f7fa;border:1px solid #e3e7ee;border-radius:12px;padding:14px 20px;display:inline-block">' . $code . '</p>'
                    . '<p>If you did not ask for this, ignore this email — your password stays the same.</p>';
                [$ok, $merr] = send_mail($u['email'], 'Your password reset code: ' . $code, mail_layout('Password reset code', $body), (int)$u['id']);
                audit('PASSWORD_OTP_SENT', 'user', (int)$u['id'], ['emailed' => $ok, 'error' => $ok ? null : $merr], ['id' => 0, 'name' => $u['email'], 'role' => 'anon']);
                $_SESSION['fp_uid'] = (int)$u['id'];
                if (!$ok) { unset($_SESSION['fp_uid']); $err = 'We could not send the email right now. Please ask the administrator to reset your password.'; }
            } else {
                $_SESSION['fp_uid'] = 0;   // same response whether or not the account exists
                audit('PASSWORD_OTP_UNKNOWN', 'user', 0, ['login' => $id], ['id' => 0, 'name' => $id, 'role' => 'anon']);
            }
            if (!$err) { flash('If that account exists, a 6-digit code has been emailed to it. Check your inbox (and spam folder).'); redirect('forgot.php'); }
        }
    } elseif (($_POST['act'] ?? '') === 'reset') {
        $uid = (int)($_SESSION['fp_uid'] ?? 0);
        $u = $uid ? one('SELECT * FROM users WHERE id=? AND active=1', [$uid]) : null;
        $code = preg_replace('/\D/', '', $_POST['code'] ?? '');
        $new = (string)($_POST['new'] ?? '');
        if (strlen($new) < 8 || $new !== ($_POST['confirm'] ?? '')) $err = 'New password must be at least 8 characters and match the confirmation.';
        elseif (!$u || !$u['otp_hash'] || $u['otp_expires'] < now()) $err = 'The code is invalid or has expired. Request a new one.';
        elseif ((int)$u['otp_tries'] >= 5) $err = 'Too many wrong attempts. Request a new code.';
        elseif (!password_verify($code, $u['otp_hash'])) {
            update('users', ['otp_tries' => (int)$u['otp_tries'] + 1], $uid);
            audit('PASSWORD_OTP_WRONG', 'user', $uid, [], ['id' => 0, 'name' => $u['email'], 'role' => 'anon']);
            $err = 'That code is not correct. ' . (4 - (int)$u['otp_tries']) . ' attempt(s) left.';
        } else {
            update('users', ['password_hash' => password_hash($new, PASSWORD_DEFAULT), 'otp_hash' => null, 'otp_expires' => null, 'otp_tries' => 0, 'must_change_pw' => 0, 'temp_pw_expires' => null], $uid);
            audit('PASSWORD_RESET_BY_OTP', 'user', $uid, [], $u);
            unset($_SESSION['fp_uid']);
            flash('Password changed. You can sign in now.');
            redirect('login.php');
        }
    } elseif (($_POST['act'] ?? '') === 'restart') {
        unset($_SESSION['fp_uid']); redirect('forgot.php');
    }
}
$step = isset($_SESSION['fp_uid']) ? 2 : 1;
page_head('Reset password', true);
?>
<div class="auth" style="min-height:auto">
  <div class="auth-side">
    <div><span class="logo-box"><img src="assets/img/logo.png" alt="ADYPU"></span>
      <h1>Reset your password</h1><p>We email a 6-digit one-time code to your registered university email. The code works once and expires in 10 minutes.</p></div>
    <small style="color:rgba(255,255,255,.7)">Ajeenkya D Y Patil University, Pune</small>
  </div>
  <div class="auth-main">
    <?php if ($err): ?><div class="flash err"><?= e($err) ?></div><?php endif; ?>
    <?php if ($f = flash()) echo '<div class="flash ' . e($f[1]) . '">' . e($f[0]) . '</div>'; ?>
    <?php if (!mail_ready()): ?><div class="alert info">Email is not switched on yet — please ask the administrator to reset your password from <b>Users &amp; schools</b>.</div><?php endif; ?>
    <?php if ($step === 1): ?>
      <h2>Step 1 · Get a code</h2>
      <form method="post"><?= csrf_field() ?><input type="hidden" name="act" value="send">
        <label class="f"><span>ERP ID or email</span><input name="login" required autofocus placeholder="e.g. SE1808 or name@adypu.edu.in"></label>
        <button class="btn primary" style="width:100%;justify-content:center;padding:.75rem" <?= mail_ready() ? '' : 'disabled' ?>>Email me a code</button></form>
    <?php else: ?>
      <h2>Step 2 · Enter the code</h2>
      <form method="post"><?= csrf_field() ?><input type="hidden" name="act" value="reset">
        <label class="f"><span>6-digit code from the email</span><input class="otp" name="code" inputmode="numeric" maxlength="7" required autofocus placeholder="••••••"></label>
        <label class="f"><span>New password (min. 8 characters)</span><input type="password" name="new" minlength="8" required oninput="pwStrength(this)"><div class="strength"><i id="pwbar"></i></div><small id="pwlab"></small></label>
        <label class="f"><span>Confirm new password</span><input type="password" name="confirm" minlength="8" required></label>
        <button class="btn primary" style="width:100%;justify-content:center;padding:.75rem">Set new password</button></form>
      <form method="post" style="margin-top:.7rem"><?= csrf_field() ?><input type="hidden" name="act" value="restart"><button class="btn sm">Didn’t get it? Send a new code</button></form>
    <?php endif; ?>
    <p style="margin-top:1.2rem"><a href="login.php">← Back to sign in</a></p>
  </div>
</div>
<?php page_foot();
