<?php
require __DIR__ . '/inc/bootstrap.php';
require_once __DIR__ . '/inc/layout.php';
if (user()) redirect('dashboard.php');

$err = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $id = trim($_POST['login'] ?? '');
    $pw = (string)($_POST['password'] ?? '');
    $since = date('Y-m-d H:i:s', time() - 900);
    $fails = (int)val("SELECT COUNT(*) FROM audit_log WHERE event='LOGIN_FAILED' AND ts>? AND (details LIKE ? OR ip=?)", [$since, '%"' . addcslashes($id, '%_') . '"%', ip()]);
    if ($fails >= 5) {
        $err = 'Too many failed attempts. Please wait 15 minutes.';
        audit('LOGIN_BLOCKED', 'user', 0, ['login' => $id], ['id' => 0, 'name' => $id, 'role' => 'anon']);
    } else {
        $u = one('SELECT * FROM users WHERE (lower(email)=lower(?) OR lower(erp_id)=lower(?)) AND active=1', [$id, $id]);
        if ($u && password_verify($pw, $u['password_hash'])) {
            session_regenerate_id(true);
            $_SESSION['uid'] = (int)$u['id'];
            update('users', ['last_login' => now()], (int)$u['id']);
            audit('LOGIN', 'user', (int)$u['id'], [], $u);
            redirect('dashboard.php');
        }
        $err = 'Invalid ERP ID / email or password.';
        audit('LOGIN_FAILED', 'user', (int)($u['id'] ?? 0), ['login' => $id], ['id' => 0, 'name' => $id, 'role' => 'anon']);
    }
}
page_head('Sign in', true);
?>
<div class="login-card">
  <div style="text-align:center;margin-bottom:1.2rem">
    <div class="logo" style="margin:0 auto .6rem;width:54px;height:54px;font-size:1.6rem">A</div>
    <h1 style="font-size:1.35rem;margin:0"><?= e($CFG['app_name']) ?></h1>
    <small><?= e($CFG['app_tagline']) ?> · <?= e($CFG['university']) ?></small>
  </div>
  <div class="card">
    <?php if ($err): ?><div class="flash err"><?= e($err) ?></div><?php endif; ?>
    <form method="post">
      <?= csrf_field() ?>
      <label class="f"><span>ERP ID or email</span><input name="login" required autofocus value="<?= e($_POST['login'] ?? '') ?>"></label>
      <label class="f"><span>Password</span><input name="password" type="password" required></label>
      <button class="btn primary" style="width:100%;justify-content:center">Sign in</button>
    </form>
    <p style="text-align:center;margin:.9rem 0 0"><a href="verify.php">🔎 Verify a certificate</a> · <a href="showcase.php">🎓 Research showcase</a></p>
  </div>
  <?php if ($CFG['show_demo_logins']): ?>
  <div class="card demo-logins">
    <h3>Demo accounts <small>(password <code><?= e($CFG['demo_password']) ?></code>)</small></h3>
    <table>
      <tr><td>Faculty (Engineering)</td><td><code>faculty1@adypu.demo</code></td></tr>
      <tr><td>L1 · School Research Head (ENG)</td><td><code>srh.eng@adypu.demo</code></td></tr>
      <tr><td>L2 · School Dean (ENG)</td><td><code>dean.eng@adypu.demo</code></td></tr>
      <tr><td>Delegate of the ENG Dean (this week)</td><td><code>assocdean.eng@adypu.demo</code></td></tr>
      <tr><td>L3 · University Research Dean</td><td><code>urd@adypu.demo</code></td></tr>
      <tr><td>L4 · IQAC</td><td><code>iqac@adypu.demo</code></td></tr>
      <tr><td>Administrator</td><td><code>admin@adypu.demo</code></td></tr>
    </table>
    <small>Other schools: <code>srh.mgt@…</code>, <code>dean.law@…</code> etc. Turn this box off in <code>config.php</code> before go-live.</small>
  </div>
  <?php endif; ?>
</div>
<?php page_foot();
