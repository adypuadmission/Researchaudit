<?php
require __DIR__ . '/inc/bootstrap.php';
require_once __DIR__ . '/inc/layout.php';
if (empty($CFG['public_showcase']) && !user()) redirect('login.php');
$ay = $_GET['ay'] ?? 'all'; $sch = (int)($_GET['school'] ?? 0); $pt = $_GET['ptype'] ?? ''; $qq = trim($_GET['q'] ?? '');
$w = ["s.status='APPROVED'"]; $p = [];
if ($ay !== 'all') { $w[] = 's.ay=?'; $p[] = $ay; }
if ($sch) { $w[] = 's.school_id=?'; $p[] = $sch; }
if ($pt !== '') { $w[] = 's.ptype=?'; $p[] = $pt; }
if ($qq !== '') { $w[] = '(s.title LIKE ? OR u.name LIKE ? OR s.venue LIKE ?)'; array_push($p, "%$qq%", "%$qq%", "%$qq%"); }
$rows = all('SELECT s.*, u.name fac FROM submissions s JOIN users u ON u.id=s.user_id WHERE ' . implode(' AND ', $w) . ' ORDER BY s.final_at DESC', $p);

$ayW = $ay !== 'all' ? ' AND s.ay=?' : ''; $ayP = $ay !== 'all' ? [$ay] : [];
$schoolRank = all("SELECT sc.id, sc.code, sc.name, COUNT(s.id) n, (SELECT COUNT(*) FROM users f WHERE f.role='faculty' AND f.active=1 AND f.school_id=sc.id) fac
   FROM schools sc LEFT JOIN submissions s ON s.school_id=sc.id AND s.status='APPROVED'$ayW WHERE sc.active=1 GROUP BY sc.id, sc.code, sc.name ORDER BY n DESC", $ayP);
$top = all("SELECT u.id, u.name, sc.code, COUNT(*) n, SUM(CASE WHEN s.quartile='Q1' THEN 1 ELSE 0 END) q1 FROM submissions s JOIN users u ON u.id=s.user_id JOIN schools sc ON sc.id=s.school_id
   WHERE s.status='APPROVED'$ayW GROUP BY u.id, u.name, sc.code ORDER BY n DESC, q1 DESC LIMIT 8", $ayP);
$tot = (int)val("SELECT COUNT(*) FROM submissions s WHERE s.status='APPROVED'$ayW", $ayP);
$idx = (int)val("SELECT COUNT(*) FROM submissions s WHERE s.status='APPROVED' AND s.indexing IN ('Scopus','Web of Science')$ayW", $ayP);
$ip = (int)val("SELECT COUNT(*) FROM submissions s WHERE s.status='APPROVED' AND s.ptype IN ('patent','copyright','design')$ayW", $ayP);
$fundAmt = (float)val("SELECT COALESCE(SUM(s.amount),0) FROM submissions s WHERE s.status='APPROVED' AND s.ptype IN ('project','consultancy','training')$ayW", $ayP);
$sdgN = []; foreach (all("SELECT sdgs FROM submissions s WHERE s.status='APPROVED'$ayW", $ayP) as $r) foreach (array_filter(explode(',', (string)$r['sdgs'])) as $n) $sdgN[$n] = 1;

page_head('Research showcase', !user());
?>
<div class="hero">
  <h1>🎓 <?= e($CFG['university']) ?> — Research Showcase</h1>
  <p>Publications, patents, funded projects, consultancy and more. Every item here passed four levels of review: School Research Head, School Dean, University Research Dean and IQAC.</p>
  <div class="nums"><div><b><?= $tot ?></b><span>verified outputs</span></div><div><b><?= $idx ?></b><span>Scopus / WoS</span></div><div><b><?= $ip ?></b><span>patents, copyrights &amp; designs</span></div><div><b><?= inr($fundAmt) ?></b><span>funding &amp; consultancy</span></div><div><b><?= count($sdgN) ?>/17</b><span>SDGs addressed</span></div><div><b><?= count(array_filter($schoolRank, fn($r) => $r['n'] > 0)) ?></b><span>schools contributing</span></div></div>
</div>

<div class="grid g2">
  <div class="card"><h2>🏫 School leaderboard</h2>
    <?php foreach ($schoolRank as $i => $r): ?><div class="rank"><span class="n"><?= $i + 1 ?></span><span><b><?= e($r['name']) ?></b><br><small class="muted"><?= $r['fac'] ? round($r['n'] / $r['fac'], 2) . ' per faculty' : '' ?></small></span><b><?= $r['n'] ?></b></div><?php endforeach; ?>
  </div>
  <div class="card"><h2>🌟 Top contributors</h2>
    <?php if (!$top): ?><p class="muted">No approved outputs yet.</p><?php endif; ?>
    <?php foreach ($top as $i => $r): ?><div class="rank"><span class="n"><?= $i + 1 ?></span><span><?= user() ? '<a href="portfolio.php?uid=' . $r['id'] . '">' . e($r['name']) . '</a>' : '<b>' . e($r['name']) . '</b>' ?><br><small class="muted"><?= e($r['code']) ?><?= $r['q1'] ? ' · ' . $r['q1'] . ' × Q1' : '' ?></small></span><b><?= $r['n'] ?></b></div><?php endforeach; ?>
  </div>
</div>

<div class="card"><form class="filters" method="get">
  <label>Search<input name="q" value="<?= e($qq) ?>" placeholder="Title, author, journal"></label>
  <label>Year<select name="ay"><option value="all">All years</option><?php foreach (academic_years() as $y): ?><option <?= $ay === $y ? 'selected' : '' ?>><?= $y ?></option><?php endforeach; ?></select></label>
  <label>School<select name="school"><option value="0">All</option><?php foreach (schools() as $sc): ?><option value="<?= $sc['id'] ?>" <?= $sch === (int)$sc['id'] ? 'selected' : '' ?>><?= e($sc['name']) ?></option><?php endforeach; ?></select></label>
  <label>Type<select name="ptype"><option value="">All</option><?php foreach (pub_types() as $k => $t): ?><option value="<?= $k ?>" <?= $pt === $k ? 'selected' : '' ?>><?= e($t['label']) ?></option><?php endforeach; ?></select></label>
  <button class="btn primary">Show</button><span class="muted"><?= count($rows) ?> output(s)</span>
</form></div>

<div class="pubgrid">
<?php foreach ($rows as $s): $d = json_decode($s['data'], true) ?: []; $doi = $d['doi'] ?? ''; ?>
  <div class="pub">
    <span class="tag"><?= pub_type($s['ptype'])['icon'] ?> <?= e(pub_label($s['ptype'])) ?> · <?= e(school((int)$s['school_id'])['code']) ?></span>
    <h3><?= e($s['title']) ?></h3>
    <small><?= e($s['authors']) ?></small>
    <small class="muted"><i><?= e($s['venue']) ?></i> · <?= e($s['pub_date']) ?></small>
    <div><?php if ($s['indexing']): ?><span class="badge b-pending"><?= e($s['indexing']) ?></span><?php endif; ?> <?php if ($s['quartile'] && $s['quartile'] !== 'Not ranked'): ?><span class="badge b-approved"><?= e($s['quartile']) ?></span><?php endif; ?>
      <?php if ((float)$s['amount'] > 0): ?><span class="badge b-approved"><?= inr($s['amount']) ?></span><?php endif; ?>
      <?php foreach (array_filter(explode(',', (string)$s['sdgs'])) as $n): ?><span class="badge b-muted" title="<?= e(SDGS[(int)$n]) ?>">SDG <?= (int)$n ?></span><?php endforeach; ?></div>
    <?php if (preg_match('~^https?://~', $doi)): ?><a href="<?= e($doi) ?>" target="_blank" rel="noopener" style="font-size:.82rem">Open publication ↗</a><?php endif; ?>
  </div>
<?php endforeach; ?>
</div>
<?php if (!user()): ?><p style="text-align:center;margin-top:1.5rem"><a href="login.php">Staff sign in →</a></p><?php endif;
page_foot();
