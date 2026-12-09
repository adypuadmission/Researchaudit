<?php
require __DIR__ . '/inc/bootstrap.php';
require_once __DIR__ . '/inc/layout.php';
$u = require_login();
if ($_SERVER['REQUEST_METHOD'] === 'POST') { csrf_check(); q('UPDATE notifications SET is_read=1 WHERE user_id=?', [$u['id']]); redirect('notifications.php'); }
if (isset($_GET['open'])) {
    $n = one('SELECT * FROM notifications WHERE id=? AND user_id=?', [(int)$_GET['open'], $u['id']]);
    if ($n) { q('UPDATE notifications SET is_read=1 WHERE id=?', [$n['id']]); redirect('view.php?id=' . (int)$n['submission_id']); }
}
$rows = all('SELECT * FROM notifications WHERE user_id=? ORDER BY id DESC LIMIT 100', [$u['id']]);
page_head('Notifications');
?>
<div class="card">
  <div class="card-h"><h2><?= unread_count((int)$u['id']) ?> unread</h2>
    <form method="post"><?= csrf_field() ?><button class="btn sm">Mark all as read</button></form></div>
  <?php if (!$rows): ?><div class="empty">No notifications yet.</div><?php endif; ?>
  <?php foreach ($rows as $n): ?>
    <a href="?open=<?= $n['id'] ?>" style="display:block;text-decoration:none;color:inherit;padding:.7rem .8rem;border-bottom:1px solid var(--line);<?= $n['is_read'] ? '' : 'background:var(--info-bg);border-radius:8px' ?>">
      <?= $n['is_read'] ? '' : '<b>● </b>' ?><?= e($n['message']) ?><br><small class="muted"><?= fmt_date($n['created_at'], true) ?> · <?= human_days(days_since($n['created_at'])) ?> ago</small></a>
  <?php endforeach; ?>
</div>
<?php page_foot();
