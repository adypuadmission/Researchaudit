<?php
/* First sign-in with a one-time password: the user must choose their own password. */
require __DIR__ . '/inc/bootstrap.php';
require_once __DIR__ . '/inc/layout.php';
$u = require_login();
$forced = !empty($u['must_change_pw']);
if (!$forced) redirect('account.php');
$err = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $new = (string)($_POST['new'] ?? '');
    if (strlen($new) < 8) $err = 'Use at least 8 characters.';
    elseif ($new !== ($_POST['confirm'] ?? '')) $err = 'The two passwords do not match.';
    elseif (password_verify($new, $u['password_hash'])) $err = 'Choose a password different from the one-time password.';
    elseif (!preg_match('/[A-Za-z]/', $new) || !preg_match('/\d/', $new)) $err = 'Use letters and at least one number.';
    else {
        update('users', ['password_hash' => password_hash($new, PASSWORD_DEFAULT), 'must_change_pw' => 0, 'temp_pw_expires' => null], (int)$u['id']);
        audit('PASSWORD_SET_FIRST_LOGIN', 'user', (int)$u['id']);
        session_regenerate_id(true);
        flash('Your password is set. Welcome to ADYPU Research Audit!');
        redirect('dashboard.php?welcome=1');
    }
}
page_head('Set your password', true);
?>
<div class="auth" style="min-height:auto;grid-template-columns:1fr 1fr">
  <div class="auth-side">
    <div><span class="logo-box"><img src="assets/img/logo.png" alt="ADYPU"></span>
      <h1>Welcome, <?= e(explode(' ', preg_replace('/^(Dr\.?|Prof\.?|Ar\.?|Mr\.?|Ms\.?|Mrs\.?)\s+/i', '', $u['name']))[0]) ?>!</h1>
      <p>You signed in with a one-time password. Choose your own password to continue — only you will know it.</p>
      <ul><li><?= icon('check', 20) ?>At least 8 characters</li><li><?= icon('check', 20) ?>Letters and a number (a symbol makes it stronger)</li><li><?= icon('check', 20) ?>Not the same as the one-time password</li></ul></div>
    <small style="color:rgba(255,255,255,.7)"><?= e(ROLES[$u['role']]) ?><?= $u['school_id'] ? ' · ' . e(school((int)$u['school_id'])['name']) : '' ?></small>
  </div>
  <div class="auth-main">
    <h2>Set your password</h2>
    <p class="muted" style="margin:0 0 1rem">Signed in as <b><?= e($u['email']) ?></b></p>
    <?php if ($err): ?><div class="flash err"><?= e($err) ?></div><?php endif; ?>
    <form method="post"><?= csrf_field() ?>
      <label class="f"><span>New password</span><span class="pwbox" style="display:block;font-weight:400"><input type="password" name="new" minlength="8" required autofocus oninput="pwStrength(this)"><button type="button" onclick="togglePw(this)">Show</button></span>
        <div class="strength"><i id="pwbar"></i></div><small id="pwlab"></small></label>
      <label class="f"><span>Confirm new password</span><input type="password" name="confirm" minlength="8" required></label>
      <button class="btn primary" style="width:100%;justify-content:center;padding:.75rem">Save &amp; continue</button>
    </form>
    <p style="margin-top:1rem"><a href="logout.php">Sign out</a></p>
  </div>
</div>
<?php page_foot();
