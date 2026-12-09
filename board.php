<?php
require __DIR__ . '/inc/bootstrap.php';
require_once __DIR__ . '/inc/layout.php';
$u = require_login();
run_escalations();
[$w, $p] = scope_sql($u);
$school = (int)($_GET['school'] ?? 0);
if ($school && is_university_scoped($u)) { $w .= ' AND s.school_id=?'; $p[] = $school; }
$rows = all("SELECT s.*, u.name fac FROM submissions s JOIN users u ON u.id=s.user_id WHERE $w AND (s.status IN ('PENDING','RETURNED') OR (s.final_at >= ?)) ORDER BY s.stage_since", [...$p, date('Y-m-d', strtotime('-30 days'))]);
$cols = ['L1' => '1 · Research Head', 'L2' => '2 · School Dean', 'L3' => '3 · Univ. Research Dean', 'L4' => '4 · IQAC', 'RETURNED' => '↩ With faculty', 'DONE' => '✓ Decided (30 days)'];
$by = array_fill_keys(array_keys($cols), []);
foreach ($rows as $s) { $k = in_array($s['status'], ['APPROVED', 'REJECTED'], true) ? 'DONE' : stage_key($s); $by[$k][] = $s; }
$by['DONE'] = array_reverse($by['DONE']);
$myCol = ($l = role_level($u['role'])) ? "L$l" : ($u['role'] === 'faculty' ? 'RETURNED' : '');

page_head('Mission control board');
?>
<div class="card no-print"><form class="filters" method="get">
  <?php if (is_university_scoped($u)): ?><label>School<select name="school" onchange="this.form.submit()"><option value="0">All schools</option><?php foreach (schools() as $sc): ?><option value="<?= $sc['id'] ?>" <?= $school === (int)$sc['id'] ? 'selected' : '' ?>><?= e($sc['name']) ?></option><?php endforeach; ?></select></label><?php endif; ?>
  <label>Find<input placeholder="Title, ref, faculty…" oninput="const q=this.value.toLowerCase();document.querySelectorAll('.kcard').forEach(c=>c.hidden=!c.innerText.toLowerCase().includes(q))"></label>
  <span class="legend"><span><i style="background:var(--info)"></i>in review</span><span><i style="background:var(--bad)"></i>overdue (glowing)</span><span><i style="background:var(--warn)"></i>returned</span><span><i style="background:var(--ok)"></i>approved</span></span>
</form></div>
<div class="board">
<?php foreach ($cols as $k => $lab): ?>
  <div class="col <?= $k === $myCol ? 'mine' : '' ?>">
    <h3><?= e($lab) ?> <em><?= count($by[$k]) ?></em></h3>
    <?php if (!$by[$k]): ?><div class="empty" style="padding:1rem">—</div><?php endif; ?>
    <?php foreach ($by[$k] as $s):
        $age = days_since($s['stage_since']); $sla = $CFG['sla_days'][(int)$s['current_level']] ?? 5;
        $cls = $s['status'] === 'RETURNED' ? 'ret' : ($s['status'] === 'APPROVED' ? 'ok' : ($s['status'] === 'REJECTED' ? 'over' : (is_overdue($s) ? 'over' : ''))); ?>
      <a class="kcard <?= $cls ?>" href="view.php?id=<?= $s['id'] ?>">
        <span class="ref"><?= e(school((int)$s['school_id'])['code']) ?> · <?= e(pub_label($s['ptype'])) ?><?= $s['version'] > 1 ? ' · v' . $s['version'] : '' ?></span>
        <b><?= e(mb_strimwidth($s['title'], 0, 80, '…')) ?></b>
        <div class="meta"><span><?= e($s['fac']) ?></span><?= score_chip((int)$s['score']) ?></div>
        <?php if ($s['status'] === 'PENDING'): ?>
          <div class="age" title="<?= round($age, 1) ?> of <?= $sla ?> SLA days"><i style="width:<?= min(100, 100 * $age / $sla) ?>%;background:<?= $age > $sla ? 'var(--bad)' : ($age > $sla * .6 ? 'var(--warn)' : 'var(--ok)') ?>"></i></div>
          <div class="meta"><span><?= human_days($age) ?> here</span><?= is_overdue($s) ? '<span class="badge b-overdue">OVERDUE</span>' : '' ?></div>
        <?php elseif ($s['status'] === 'RETURNED'): ?><div class="meta"><span>returned <?= human_days($age) ?> ago</span></div>
        <?php else: ?><div class="meta"><span><?= $s['status'] === 'APPROVED' ? '✓ approved' : '✖ rejected' ?> <?= fmt_date($s['final_at']) ?></span></div><?php endif; ?>
        <?php if ($s['watch_flag']): ?><span class="badge b-rejected">🚩 watchlist</span><?php endif; ?><?php if ($s['dup_of']): ?> <span class="badge b-dup">duplicate?</span><?php endif; ?>
      </a>
    <?php endforeach; ?>
  </div>
<?php endforeach; ?>
</div>
<?php page_foot();
