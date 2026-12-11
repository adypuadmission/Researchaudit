<?php
require_once __DIR__ . '/icons.php';

/* [href, icon, label, primary?] — primary items sit in the top bar, the rest under "More". */
function nav_items(array $u): array
{
    $rev = is_reviewer($u);
    $items = [['dashboard.php', 'home', $rev ? 'My queue' : 'Dashboard', true]];
    $items[] = ['list.php', 'files', $u['role'] === 'faculty' ? 'My records' : 'Records', true];
    $items[] = ['board.php', 'kanban', 'Board', true];
    $items[] = ['tracker.php', 'activity', 'Tracker', true];
    if ($u['role'] !== 'faculty') $items[] = ['reports.php', 'chart', 'Reports', true];
    if ($u['role'] === 'faculty') $items[] = ['portfolio.php', 'award', 'My portfolio', true];
    else { $items[] = ['list.php?mine=1', 'book', 'My research records', false]; $items[] = ['portfolio.php', 'award', 'My portfolio', false]; }
    if (in_array($u['role'], ['urd', 'iqac', 'admin'], true)) $items[] = ['audit.php', 'shield', 'Audit trail', false];
    if (in_array($u['role'], ['urd', 'iqac', 'admin'], true)) $items[] = ['watchlist.php', 'flag', 'Journal watchlist', false];
    if ($u['role'] === 'admin') {
        $items[] = ['admin.php', 'users', 'Users & schools', false];
        $items[] = ['import_users.php', 'upload', 'Bulk add users', false];
        $items[] = ['mail.php', 'mail', 'Email settings', false];
    }
    $items[] = ['showcase.php', 'cap', 'Research showcase', false];
    $items[] = ['help.php', 'help', 'Help & guide', false];
    return $items;
}

function page_head(string $title, bool $bare = false, string $sub = ''): void
{
    $u = user();
    $self = basename($_SERVER['SCRIPT_NAME']);
    $GLOBALS['__bare'] = $bare || !$u || !empty($u['must_change_pw']);
    ?><!doctype html>
<html lang="en" data-theme="light">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title><?= e($title) ?> · ADYPU Research Audit</title>
<link rel="icon" href="assets/img/crest.png">
<link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=IBM+Plex+Mono:wght@500;600&family=IBM+Plex+Sans:wght@400;500;600;700&family=Playfair+Display:wght@600;700&display=swap" rel="stylesheet">
<link rel="stylesheet" href="assets/style.css?v=7">
<script>try{document.documentElement.dataset.theme=localStorage.getItem('rw-theme')||'light'}catch(e){}</script>
</head>
<body class="<?= $GLOBALS['__bare'] ? 'bare' : '' ?>">
<?php if ($GLOBALS['__bare']): ?>
<main class="bare-main">
<?php else:
    $unread = unread_count((int)$u['id']);
    $items = nav_items($u);
    $prim = array_filter($items, fn($i) => $i[3]);
    $more = array_filter($items, fn($i) => !$i[3]);
    $lvl = role_level($u['role']);
    $qn = 0;
    if ($lvl) $qn = $lvl <= 2 ? (int)val("SELECT COUNT(*) FROM submissions WHERE status='PENDING' AND current_level=? AND school_id=?", [$lvl, $u['school_id']]) : (int)val("SELECT COUNT(*) FROM submissions WHERE status='PENDING' AND current_level=?", [$lvl]);
    $initial = mb_strtoupper(mb_substr(trim(preg_replace('/^(Dr\.?|Prof\.?|Ar\.?|Mr\.?|Ms\.?|Mrs\.?)\s+/i', '', $u['name'])), 0, 1));
?>
<header class="topbar">
  <div class="tb-in">
    <button class="tb-burger" onclick="document.body.classList.toggle('nav-open')" aria-label="Menu"><?= icon('menu', 22) ?></button>
    <a class="brand" href="dashboard.php"><span class="crest"><img src="assets/img/crest.png" alt="ADYPU crest"></span><span class="brand-t">ADYPU Research Audit</span></a>
    <nav class="tb-nav">
      <?php foreach ($prim as [$href, $ic, $lab]): ?><a href="<?= $href ?>" class="<?= $self === $href ? 'on' : '' ?>"><?= icon($ic, 17) ?><span><?= e($lab) ?></span></a><?php endforeach; ?>
      <details class="dd"><summary class="<?= in_array($self, array_column($more, 0), true) ? 'on' : '' ?>"><span>More</span><?= icon('chev', 15) ?></summary>
        <div class="dd-menu"><?php foreach ($more as [$href, $ic, $lab]): ?><a href="<?= $href ?>" class="<?= $self === $href ? 'on' : '' ?>"><?= icon($ic, 17) ?><?= e($lab) ?></a><?php endforeach; ?></div></details>
    </nav>
    <div class="tb-right">
      <?php if ($u['role'] === 'faculty'): ?><a class="tb-cta" href="submit.php"><?= icon('plus', 17) ?><span>New record</span></a>
      <?php elseif ($lvl): ?><a class="tb-cta" href="dashboard.php"><?= icon('inbox', 17) ?><span>Review queue</span><?php if ($qn): ?><em><?= $qn ?></em><?php endif; ?></a>
      <?php elseif ($u['role'] === 'admin'): ?><a class="tb-cta" href="admin.php"><?= icon('users', 17) ?><span>Add users</span></a><?php endif; ?>
      <?php if ($u['role'] !== 'faculty'): ?><a class="tb-ic tb-add" href="submit.php" title="Add my own research record"><?= icon('plus', 19) ?></a><?php endif; ?>
      <a class="tb-ic" href="notifications.php" title="Notifications"><?= icon('bell', 19) ?><?php if ($unread): ?><em><?= $unread > 99 ? '99+' : $unread ?></em><?php endif; ?></a>
      <button class="tb-ic tb-theme" type="button" onclick="toggleTheme()" title="Light / dark"><?= icon('moon', 18) ?></button>
      <details class="dd dd-user"><summary class="tb-av"><span class="av"><?= e($initial) ?></span><?= icon('chev', 14) ?></summary>
        <div class="dd-menu right">
          <div class="dd-who"><b><?= e($u['name']) ?></b><small><?= e(ROLES[$u['role']]) ?><?= $u['school_id'] ? ' · ' . e(school((int)$u['school_id'])['code']) : '' ?></small><small><?= e($u['email']) ?></small></div>
          <a href="account.php"><?= icon('user', 17) ?>My account</a>
          <a href="submit.php"><?= icon('plus', 17) ?>Add my research record</a>
          <a href="list.php?mine=1"><?= icon('book', 17) ?>My research records</a>
          <a href="portfolio.php"><?= icon('award', 17) ?>My portfolio</a>
          <a href="notifications.php"><?= icon('bell', 17) ?>Notifications<?= $unread ? ' (' . $unread . ')' : '' ?></a>
          <a href="help.php"><?= icon('help', 17) ?>Help &amp; guide</a>
          <a href="#" class="dd-theme" onclick="toggleTheme();return false"><?= icon('moon', 17) ?>Light / dark mode</a>
          <a href="logout.php" class="danger"><?= icon('logout', 17) ?>Sign out</a>
        </div></details>
    </div>
  </div>
  <nav class="mnav"><?php foreach ($items as [$href, $ic, $lab]): ?><a href="<?= $href ?>" class="<?= $self === $href ? 'on' : '' ?>"><?= icon($ic, 18) ?><?= e($lab) ?></a><?php endforeach; ?><a href="account.php"><?= icon('user', 18) ?>My account</a><a href="logout.php"><?= icon('logout', 18) ?>Sign out</a></nav>
</header>
<main class="main">
  <div class="ph"><div><h1><?= e($title) ?></h1><?php if ($sub): ?><p><?= $sub ?></p><?php endif; ?></div></div>
<?php endif;
    if ($f = flash()) echo '<div class="flash ' . e($f[1]) . '">' . e($f[0]) . '</div>';
}

function page_foot(string $extraJs = ''): void
{
    ?>
</main>
<?php if (empty($GLOBALS['__bare'])): ?><footer class="foot">Ajeenkya D Y Patil University, Pune · Research Approval &amp; Audit System · <a href="help.php">Help</a> · <a href="showcase.php">Showcase</a></footer><?php endif; ?>
<script src="assets/app.js?v=7"></script>
<?= $extraJs ?>
</body></html><?php
}

function kpi(string $label, $value, string $sub = '', string $cls = '', string $ic = ''): string
{
    return '<div class="kpi ' . $cls . '">' . ($ic ? '<span class="kpi-ic">' . icon($ic, 18) . '</span>' : '') . '<span>' . e($label) . '</span><b>' . e($value) . '</b>' . ($sub ? '<small>' . $sub . '</small>' : '') . '</div>';
}
