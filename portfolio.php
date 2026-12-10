<?php
require __DIR__ . '/inc/bootstrap.php';
require_once __DIR__ . '/inc/layout.php';
$u = require_login();
$uid = (int)($_GET['uid'] ?? $u['id']);
$f = one('SELECT * FROM users WHERE id=?', [$uid]);
$ok = $f && ($uid === (int)$u['id'] || is_university_scoped($u) || (is_school_scoped($u) && (int)$u['school_id'] === (int)$f['school_id']));
if (!$ok) { flash('Portfolio not available.', 'err'); redirect('dashboard.php'); }
$style = ($_GET['style'] ?? 'ieee') === 'apa' ? 'apa' : 'ieee';
$ap = all("SELECT * FROM submissions WHERE user_id=? AND status='APPROVED' ORDER BY pub_date DESC", [$uid]);
$all = all('SELECT status, COUNT(*) c FROM submissions WHERE user_id=? GROUP BY status', [$uid]);
$st = array_column($all, 'c', 'status');
$bd = badges($uid);
$groups = [];
foreach (array_keys(pub_types()) as $k) foreach ($ap as $s) if ($s['ptype'] === $k) $groups[pub_label($k)][] = $s;
$fund = array_sum(array_map(fn($s) => in_array($s['ptype'], ['project', 'consultancy', 'training'], true) ? (float)$s['amount'] : 0, $ap));
$sdg = []; foreach ($ap as $s) foreach (array_filter(explode(',', (string)$s['sdgs'])) as $n) $sdg[$n] = ($sdg[$n] ?? 0) + 1;
page_head('Research portfolio · ' . $f['name']);
?>
<div class="hero" style="padding:1.5rem 1.8rem">
  <h1 style="font-size:1.45rem"><?= e($f['name']) ?></h1>
  <p><?= e($f['designation']) ?> · <?= e($f['department']) ?> · <?= $f['school_id'] ? e(school((int)$f['school_id'])['name']) : '' ?> · <?= e($CFG['university']) ?></p>
  <div class="nums"><div><b><?= count($ap) ?></b><span>approved outputs</span></div>
    <div><b><?= count(array_filter($ap, fn($s) => in_array($s['indexing'], ['Scopus', 'Web of Science'], true))) ?></b><span>Scopus / WoS</span></div>
    <div><b><?= count(array_filter($ap, fn($s) => $s['quartile'] === 'Q1' || $s['quartile'] === 'Q2')) ?></b><span>Q1 / Q2</span></div>
    <div><b><?= count(array_filter($ap, fn($s) => in_array($s['ptype'], ['patent', 'copyright', 'design'], true))) ?></b><span>patents &amp; IPR</span></div>
    <div><b><?= inr($fund) ?></b><span>funding + consultancy</span></div>
    <div><b><?= e($f['scopus_h'] ?: '—') ?> / <?= e($f['gs_h'] ?: '—') ?></b><span>h-index Scopus / GS</span></div>
    <div><b><?= (int)($st['PENDING'] ?? 0) ?></b><span>in review</span></div>
    <div><b><?= count(array_filter($bd, fn($b) => $b['earned'])) ?>/<?= count($bd) ?></b><span>badges</span></div></div>
</div>

<div class="card no-print"><h2>🏅 Achievements</h2>
  <div class="badges"><?php foreach ($bd as $b): ?><div class="bdg <?= $b['earned'] ? 'on' : 'off' ?>" title="<?= e($b['desc']) ?>"><div class="i"><?= $b['icon'] ?></div><b><?= e($b['name']) ?></b><small class="muted"><?= e($b['desc']) ?></small></div><?php endforeach; ?></div>
</div>

<div class="card">
  <div class="card-h"><h2>📄 Verified research record <small class="muted">(auto-generated CV: publications, IPR, funding, consultancy, guidance…)</small></h2>
    <div class="btns no-print"><a class="btn sm <?= $style === 'ieee' ? 'primary' : '' ?>" href="?uid=<?= $uid ?>&style=ieee">IEEE</a><a class="btn sm <?= $style === 'apa' ? 'primary' : '' ?>" href="?uid=<?= $uid ?>&style=apa">APA</a>
      <button class="btn sm" onclick="navigator.clipboard.writeText(document.getElementById('cites').innerText).then(()=>this.textContent='✓ Copied')">📋 Copy all</button><button class="btn sm" onclick="print()">🖨️ Print CV</button></div></div>
  <div id="cites">
  <?php if (!$ap): ?><p class="muted">No approved outputs yet.</p><?php endif; ?>
  <?php foreach ($groups as $g => $list): ?>
    <h3 style="margin-top:.8rem"><?= e($g) ?> (<?= count($list) ?>)</h3>
    <ol class="cites"><?php foreach ($list as $s): ?><li><?= cite($s, $style) ?> <span class="muted no-print" style="font-size:.75rem">[<a href="view.php?id=<?= $s['id'] ?>"><?= e($s['ref_no']) ?></a><?= $s['indexing'] ? ' · ' . e($s['indexing']) : '' ?><?= $s['quartile'] && $s['quartile'] !== 'Not ranked' ? ' ' . e($s['quartile']) : '' ?>]</span></li><?php endforeach; ?></ol>
  <?php endforeach; ?>
  </div>
  <?php if ($sdg): ksort($sdg); ?><p class="muted" style="margin-top:1rem">SDG contribution: <?= e(implode(' · ', array_map(fn($n, $c) => "SDG $n – " . SDGS[(int)$n] . " ($c)", array_keys($sdg), $sdg))) ?></p><?php endif; ?>
  <p class="print-only" style="margin-top:1rem;font-size:.8rem">All entries verified through the ADYPU four-level research approval process (School Research Head → School Dean → University Research Dean → IQAC). Generated <?= date('d M Y') ?>.</p>
</div>
<?php page_foot();
