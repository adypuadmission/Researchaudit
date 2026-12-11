<?php
require __DIR__ . '/inc/bootstrap.php';
require_once __DIR__ . '/inc/layout.php';
if ($u = user()) redirect(!empty($u['must_change_pw']) ? 'change_password.php' : 'dashboard.php');

$err = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $id = trim($_POST['login'] ?? '');
    $pw = (string)($_POST['password'] ?? '');
    $since = date('Y-m-d H:i:s', time() - 900);
    $fails = (int)val("SELECT COUNT(*) FROM audit_log WHERE event='LOGIN_FAILED' AND ts>? AND (details LIKE ? OR ip=?)", [$since, '%"' . addcslashes($id, '%_') . '"%', ip()]);
    if ($fails >= 5) {
        $err = 'Too many failed attempts. Please wait 15 minutes, or use “Forgot password”.';
        audit('LOGIN_BLOCKED', 'user', 0, ['login' => $id], ['id' => 0, 'name' => $id, 'role' => 'anon']);
    } else {
        $u = one('SELECT * FROM users WHERE (lower(email)=lower(?) OR lower(erp_id)=lower(?)) AND active=1', [$id, $id]);
        if ($u && password_verify($pw, $u['password_hash'])) {
            if (!empty($u['must_change_pw']) && $u['temp_pw_expires'] && $u['temp_pw_expires'] < now()) {
                $err = 'Your one-time password has expired. Click “Forgot password” to get a new code, or ask the administrator.';
                audit('LOGIN_TEMP_EXPIRED', 'user', (int)$u['id'], [], $u);
            } else {
                session_regenerate_id(true);
                $_SESSION['uid'] = (int)$u['id'];
                update('users', ['last_login' => now()], (int)$u['id']);
                audit('LOGIN', 'user', (int)$u['id'], ['first_login' => !empty($u['must_change_pw'])], $u);
                redirect(!empty($u['must_change_pw']) ? 'change_password.php' : 'dashboard.php');
            }
        } else {
            $err = 'Invalid ERP ID / email or password.';
            audit('LOGIN_FAILED', 'user', (int)($u['id'] ?? 0), ['login' => $id], ['id' => 0, 'name' => $id, 'role' => 'anon']);
        }
    }
}
page_head('Sign in', true);
?>
<div class="auth">
  <div class="auth-side">
    <div>
      <span class="logo-box"><img src="assets/img/logo.png" alt="Ajeenkya D Y Patil University"></span>
      <h1>Research Audit</h1>
      <p>One place for every research output of the University — verified by School Research Head, Dean, University Research Dean and IQAC.</p>
      <ul>
        <li><?= icon('book', 20) ?>Publications, patents, copyrights &amp; designs</li>
        <li><?= icon('coins', 20) ?>Funded projects, consultancy &amp; training</li>
        <li><?= icon('shield', 20) ?>Tamper-proof audit trail, NAAC-ready reports</li>
        <li><?= icon('activity', 20) ?>Live status of every file, school by school</li>
      </ul>
    </div>
    <small style="color:rgba(255,255,255,.7);position:relative;z-index:1">Ajeenkya D Y Patil University, Pune</small>
  </div>
  <div class="auth-main">
    <h2>Welcome back</h2>
    <p class="muted" style="margin:0 0 1.3rem">Sign in with your ERP ID or university email.</p>
    <?php if ($err): ?><div class="flash err"><?= e($err) ?></div><?php endif; ?>
    <?php if ($f = flash()) echo '<div class="flash ' . e($f[1]) . '">' . e($f[0]) . '</div>'; ?>
    <form method="post" autocomplete="on">
      <?= csrf_field() ?>
      <label class="f"><span>ERP ID or email</span><input name="login" required autofocus autocomplete="username" value="<?= e($_POST['login'] ?? '') ?>" placeholder="e.g. SE1808 or name@adypu.edu.in"></label>
      <label class="f"><span>Password <a href="forgot.php" style="float:right;font-weight:500">Forgot password?</a></span>
        <span class="pwbox" style="display:block;font-weight:400"><input name="password" type="password" required autocomplete="current-password"><button type="button" onclick="togglePw(this)">Show</button></span></label>
      <button class="btn primary" style="width:100%;justify-content:center;padding:.75rem">Sign in</button>
    </form>
    <p class="muted" style="font-size:.86rem;margin-top:1.2rem">First time here? Use the <b>one-time password</b> from your welcome email — you will set your own password right after.</p>
    <p style="margin:.6rem 0 0;font-size:.9rem"><a href="verify.php"><?= icon('search', 15) ?> Verify a certificate</a> · <a href="showcase.php"><?= icon('cap', 15) ?> Research showcase</a></p>
    <?php if ($CFG['show_demo_logins']): ?>
    <div class="demo-logins" style="margin-top:1.2rem;border-top:1px solid var(--line);padding-top:1rem">
      <b>Demo accounts</b> <small>(password <code><?= e($CFG['demo_password']) ?></code>)</small>
      <table>
        <tr><td>Faculty</td><td><code>faculty1@adypu.demo</code></td></tr>
        <tr><td>Research Head (ENG)</td><td><code>srh.eng@adypu.demo</code></td></tr>
        <tr><td>Dean (ENG)</td><td><code>dean.eng@adypu.demo</code></td></tr>
        <tr><td>Univ. Research Dean</td><td><code>urd@adypu.demo</code></td></tr>
        <tr><td>IQAC / Admin</td><td><code>iqac@adypu.demo</code> · <code>admin@adypu.demo</code></td></tr>
      </table>
    </div>
    <?php endif; ?>
  </div>
</div>
<?php page_foot();
