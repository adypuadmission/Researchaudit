<?php
function nav_items(array $u): array
{
    $items = [['dashboard.php', '🏠', is_reviewer($u) ? 'My approval queue' : 'Dashboard']];
    if ($u['role'] === 'faculty') $items[] = ['submit.php', '➕', 'New record'];
    $items[] = ['list.php', '📚', $u['role'] === 'faculty' ? 'My research records' : 'All research records'];
    $items[] = ['board.php', '🗂️', 'Mission control board'];
    $items[] = ['tracker.php', '📍', 'Live status tracker'];
    if ($u['role'] !== 'faculty') $items[] = ['reports.php', '📊', 'School-wise reports'];
    if (in_array($u['role'], ['urd', 'iqac', 'admin'], true)) $items[] = ['audit.php', '🛡️', 'Audit trail'];
    if (in_array($u['role'], ['urd', 'iqac', 'admin'], true)) $items[] = ['watchlist.php', '🚩', 'Journal watchlist'];
    if ($u['role'] === 'admin') $items[] = ['admin.php', '⚙️', 'Users & schools'];
    if ($u['role'] === 'faculty') $items[] = ['portfolio.php', '🏅', 'My portfolio & badges'];
    $items[] = ['showcase.php', '🎓', 'Research showcase'];
    $items[] = ['notifications.php', '🔔', 'Notifications'];
    $items[] = ['account.php', '👤', 'My account'];
    return $items;
}

function page_head(string $title, bool $bare = false): void
{
    global $CFG;
    $u = user();
    $self = basename($_SERVER['SCRIPT_NAME']);
    $GLOBALS['__bare'] = $bare || !$u;
    ?><!doctype html>
<html lang="en" data-theme="light">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title><?= e($title) ?> · <?= e($CFG['app_name']) ?></title>
<link rel="stylesheet" href="assets/style.css">
<script>try{document.documentElement.dataset.theme=localStorage.getItem('rw-theme')||'light'}catch(e){}</script>
</head>
<body class="<?= $bare ? 'bare' : '' ?>">
<?php if ($bare || !$u): ?>
<main class="bare-main">
<?php else: $unread = unread_count((int)$u['id']); ?>
<aside class="side" id="side">
  <a class="brand" href="dashboard.php"><span class="logo">A</span><span><b>ADYPU</b> Research<small>Approval &amp; Audit</small></span></a>
  <nav>
  <?php foreach (nav_items($u) as [$href, $ico, $lab]): ?>
    <a href="<?= $href ?>" class="<?= $self === $href ? 'on' : '' ?>"><span><?= $ico ?></span><?= e($lab) ?><?php if ($href === 'notifications.php' && $unread): ?><em class="dot"><?= $unread ?></em><?php endif; ?></a>
  <?php endforeach; ?>
  </nav>
  <div class="who">
    <b><?= e($u['name']) ?></b>
    <small><?= e(ROLES[$u['role']]) ?><?= $u['school_id'] ? ' · ' . e(school((int)$u['school_id'])['code']) : '' ?></small>
    <div class="who-actions"><button type="button" onclick="toggleTheme()" title="Light / dark">🌓</button><a href="logout.php">Sign out</a></div>
  </div>
</aside>
<div class="wrap">
<header class="top">
  <button class="menu" onclick="document.getElementById('side').classList.toggle('open')">☰</button>
  <h1><?= e($title) ?></h1>
  <a class="bell" href="notifications.php" title="Notifications">🔔<?php if ($unread): ?><em><?= $unread ?></em><?php endif; ?></a>
</header>
<main class="main">
<?php endif;
    if ($f = flash()) echo '<div class="flash ' . e($f[1]) . '">' . e($f[0]) . '</div>';
}

function page_foot(string $extraJs = ''): void
{
    ?>
</main>
<?php if (empty($GLOBALS['__bare'])): ?></div><?php endif; ?>
<script src="assets/app.js"></script>
<?= $extraJs ?>
</body></html><?php
}

function kpi(string $label, $value, string $sub = '', string $cls = ''): string
{
    return '<div class="kpi ' . $cls . '"><span>' . e($label) . '</span><b>' . e($value) . '</b>' . ($sub ? '<small>' . $sub . '</small>' : '') . '</div>';
}
