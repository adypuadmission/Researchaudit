<?php
require __DIR__ . '/inc/bootstrap.php';
require_once __DIR__ . '/inc/layout.php';
$u = require_login();
if ($_SERVER['REQUEST_METHOD'] === 'POST' && in_array($u['role'], ['urd', 'iqac', 'admin'], true)) {
    csrf_check(); $n = run_escalations(true);
    audit('SLA_CHECK_RUN', 'system', 0, ['escalated' => $n]);
    flash("SLA check complete: $n item(s) newly escalated."); redirect('tracker.php');
}
run_escalations();
$ay = $_GET['ay'] ?? current_ay();
$ayW = $ay === 'all' ? '1=1' : 's.ay=?';
$ayP = $ay === 'all' ? [] : [$ay];

$subs = all("SELECT s.id, s.school_id, s.status, s.current_level, s.stage_since, s.created_at, s.final_at, s.returned_from FROM submissions s WHERE $ayW", $ayP);
$schools = schools();
$stages = ['L1', 'L2', 'L3', 'L4', 'RETURNED', 'REJECTED', 'APPROVED'];
$mx = []; $uni = array_fill_keys($stages, 0); $uni['total'] = 0; $uni['overdue'] = 0;
foreach ($schools as $sc) { $mx[$sc['id']] = array_fill_keys($stages, 0) + ['total' => 0, 'overdue' => 0, 'ages' => []]; }
foreach ($subs as $s) {
    $k = stage_key($s); $sid = $s['school_id'];
    if (!isset($mx[$sid])) continue;
    $mx[$sid][$k] = ($mx[$sid][$k] ?? 0) + 1; $mx[$sid]['total']++;
    $uni[$k] = ($uni[$k] ?? 0) + 1; $uni['total']++;
    if (is_overdue($s)) { $mx[$sid]['overdue']++; $uni['overdue']++; }
    if ($s['status'] === 'PENDING') $mx[$sid]['ages'][] = days_since($s['stage_since']);
}
/* turnaround per level (university) and per school (overall) */
$tat = turnaround(null, $ay === 'all' ? null : $ay);
$tatSchool = [];
foreach ($schools as $sc) { $t = turnaround((int)$sc['id'], $ay === 'all' ? null : $ay); $tatSchool[$sc['id']] = avg(array_merge(...array_values($t))); }

/* bottleneck = level with the largest (pending count × average age) */
$pendAge = [1 => [], 2 => [], 3 => [], 4 => []];
foreach ($subs as $s) if ($s['status'] === 'PENDING') $pendAge[(int)$s['current_level']][] = days_since($s['stage_since']);
$load = array_map(fn($a) => count($a) * (avg($a) + 0.5), $pendAge);
$hot = max($load) > 0 ? array_search(max($load), $load) : null;

/* smart insights */
$ins = [];
$pendingTotal = $uni['L1'] + $uni['L2'] + $uni['L3'] + $uni['L4'];
if ($hot) $ins[] = ['bad', "Bottleneck: <b>" . e(LEVELS[$hot]['label']) . "</b> holds " . count($pendAge[$hot]) . " item(s), waiting " . round(avg($pendAge[$hot]), 1) . " days on average (SLA " . $CFG['sla_days'][$hot] . " d)."];
if ($uni['overdue']) {
    $worst = null; foreach ($mx as $sid => $r) if ($r['overdue'] && (!$worst || $r['overdue'] > $mx[$worst]['overdue'])) $worst = $sid;
    $ins[] = ['warn', "<b>{$uni['overdue']}</b> item(s) are past SLA; most of them in <b>" . e(school($worst)['name']) . "</b> ({$mx[$worst]['overdue']})."];
} else $ins[] = ['ok', 'No item is past its SLA. 👏'];
$lvAvg = array_map('avg', $tat);
$fast = array_keys(array_filter($lvAvg), min(array_filter($lvAvg) ?: [0]))[0] ?? null;
if ($fast) $ins[] = ['ok', 'Fastest level: <b>' . e(LEVELS[$fast]['label']) . '</b> decides in ' . round($lvAvg[$fast], 1) . ' days on average.'];
$done = $uni['APPROVED'] + $uni['REJECTED'];
if ($uni['total']) $ins[] = ['info', round(100 * $uni['APPROVED'] / $uni['total']) . '% of submissions are fully approved; ' . round(100 * $pendingTotal / $uni['total']) . '% are still moving; ' . ($uni['RETURNED']) . ' are with faculty for revision.'];
$active = array_filter($mx, fn($r) => $r['total'] > 0);
$silent = array_filter($schools, fn($sc) => $mx[$sc['id']]['total'] === 0);
if ($silent) $ins[] = ['warn', count($silent) . ' school(s) have no submissions this year: ' . e(implode(', ', array_column($silent, 'code'))) . '.'];

/* monthly trend (last 6 months) */
$months = []; for ($i = 5; $i >= 0; $i--) $months[date('Y-m', strtotime("first day of -$i month"))] = [0, 0];
foreach ($subs as $s) { $m = substr($s['created_at'], 0, 7); if (isset($months[$m])) $months[$m][0]++; if ($s['status'] === 'APPROVED' && isset($months[substr((string)$s['final_at'], 0, 7)])) $months[substr($s['final_at'], 0, 7)][1]++; }

/* oldest pending (not for faculty) */
$oldest = $u['role'] === 'faculty' ? [] : all("SELECT s.*, u.name fac FROM submissions s JOIN users u ON u.id=s.user_id WHERE s.status='PENDING' AND $ayW ORDER BY s.stage_since LIMIT 10", $ayP);

$col = ['L1' => '#60a5fa', 'L2' => '#3b82f6', 'L3' => '#6366f1', 'L4' => '#8b5cf6', 'RETURNED' => '#f59e0b', 'REJECTED' => '#ef4444', 'APPROVED' => '#16a34a'];
$lab = ['L1' => 'Research Head', 'L2' => 'School Dean', 'L3' => 'Univ. Research Dean', 'L4' => 'IQAC', 'RETURNED' => 'Returned', 'REJECTED' => 'Rejected', 'APPROVED' => 'Approved'];
$maxPend = max(1, ...array_map(fn($r) => max($r['L1'], $r['L2'], $r['L3'], $r['L4']), $mx));
$canDrill = $u['role'] !== 'faculty';

page_head('Live status tracker');
?>
<div class="card no-print"><form class="filters" method="get">
  <label>Academic year<select name="ay" onchange="this.form.submit()"><option value="all" <?= $ay === 'all' ? 'selected' : '' ?>>All years</option><?php foreach (academic_years() as $y): ?><option <?= $ay === $y ? 'selected' : '' ?>><?= $y ?></option><?php endforeach; ?></select></label>
  <span class="muted">Live as of <?= date('d M Y, h:i A') ?> · <?= $uni['total'] ?> submission(s)</span>
  <a class="btn" href="#" onclick="print();return false">🖨️ Print</a>
  <a class="btn" href="board.php">🗂️ Board view</a>
</form>
<?php if (in_array($u['role'], ['urd', 'iqac', 'admin'], true)): $last = meta_get('last_escalation'); ?>
<form method="post" style="margin-top:.6rem"><?= csrf_field() ?><button class="btn sm">⏰ Run SLA escalation check now</button> <small class="muted">Runs automatically every hour. Last run: <?= $last ? date('d M, h:i A', (int)$last) : 'never' ?>.</small></form>
<?php endif; ?></div>

<div class="card">
  <div class="card-h"><h2>🏛️ University pipeline — where everything is right now</h2><span class="legend"><span><i style="background:var(--bad)"></i>bottleneck</span></span></div>
  <div class="funnel" style="grid-template-columns:repeat(7,minmax(0,1fr))">
    <div class="fstage"><span>Submitted</span><b><?= $uni['total'] ?></b><small>total</small></div>
    <?php foreach (LEVELS as $l => $L): ?>
      <div class="fstage <?= $hot === $l ? 'hot' : '' ?>"><span>L<?= $l ?> · <?= e($L['short']) ?></span><b><?= $uni["L$l"] ?></b><small><?= $pendAge[$l] ? 'avg wait ' . round(avg($pendAge[$l]), 1) . ' d' : 'clear' ?></small></div>
    <?php endforeach; ?>
    <div class="fstage" style="background:var(--warn-bg)"><span>Returned</span><b><?= $uni['RETURNED'] ?></b><small>with faculty</small></div>
    <div class="fstage" style="background:var(--ok-bg)"><span>Approved</span><b><?= $uni['APPROVED'] ?></b><small><?= $uni['REJECTED'] ?> rejected</small></div>
  </div>
  <div class="bar" style="height:14px;margin-top:1rem">
    <?php foreach ($stages as $k): if ($uni[$k]): ?><i style="width:<?= 100 * $uni[$k] / max(1, $uni['total']) ?>%;background:<?= $col[$k] ?>" title="<?= $lab[$k] ?>: <?= $uni[$k] ?>"></i><?php endif; endforeach; ?>
  </div>
  <div class="legend" style="margin-top:.5rem"><?php foreach ($stages as $k): ?><span><i style="background:<?= $col[$k] ?>"></i><?= $lab[$k] ?> (<?= $uni[$k] ?>)</span><?php endforeach; ?></div>
</div>

<div class="grid g32">
  <div class="card">
    <h2>🏫 School-wise status board</h2>
    <div class="tbl-wrap"><table class="heat">
      <tr><th>School</th><th class="num">Total</th><th>L1 RH</th><th>L2 Dean</th><th>L3 URD</th><th>L4 IQAC</th><th>Ret.</th><th>Rej.</th><th>Appr.</th><th>Overdue</th><th style="min-width:140px">Progress</th><th class="num">Avg TAT</th></tr>
      <?php foreach ($schools as $sc): $r = $mx[$sc['id']]; $mine = (int)$u['school_id'] === (int)$sc['id']; ?>
      <tr <?= $mine ? 'style="outline:2px solid var(--brand2)"' : '' ?>>
        <td><b><?= e($sc['code']) ?></b> <small class="muted"><?= e(str_replace('School of ', '', $sc['name'])) ?></small></td>
        <td class="num"><b><?= $r['total'] ?></b></td>
        <?php foreach (['L1', 'L2', 'L3', 'L4'] as $k): $v = $r[$k]; $a = $v ? .15 + .75 * $v / $maxPend : 0; ?>
          <td class="h" style="background:rgba(59,130,246,<?= $a ?>);<?= $a > .55 ? 'color:#fff' : '' ?>"><?= $v && $canDrill ? '<a style="color:inherit" href="list.php?school=' . $sc['id'] . '&stage=' . $k . '">' . $v . '</a>' : ($v ?: '·') ?></td>
        <?php endforeach; ?>
        <td class="h" style="color:var(--warn)"><?= $r['RETURNED'] ?: '·' ?></td>
        <td class="h" style="color:var(--bad)"><?= $r['REJECTED'] ?: '·' ?></td>
        <td class="h" style="color:var(--ok)"><?= $r['APPROVED'] ?: '·' ?></td>
        <td class="h"><?= $r['overdue'] ? '<span class="badge b-overdue">' . $r['overdue'] . '</span>' : '·' ?></td>
        <td><div class="bar"><?php foreach ($stages as $k): if ($r[$k]): ?><i style="width:<?= 100 * $r[$k] / $r['total'] ?>%;background:<?= $col[$k] ?>"></i><?php endif; endforeach; ?></div>
          <small class="muted"><?= $r['total'] ? round(100 * $r['APPROVED'] / $r['total']) . '% approved' : 'no submissions' ?></small></td>
        <td class="num"><?= $tatSchool[$sc['id']] ? round($tatSchool[$sc['id']], 1) . ' d' : '—' ?></td>
      </tr>
      <?php endforeach; ?>
      <tr style="font-weight:700;background:var(--soft)"><td>University</td><td class="num"><?= $uni['total'] ?></td><?php foreach (['L1', 'L2', 'L3', 'L4', 'RETURNED', 'REJECTED', 'APPROVED'] as $k): ?><td class="h"><?= $uni[$k] ?></td><?php endforeach; ?><td class="h"><?= $uni['overdue'] ?></td><td></td><td class="num"><?= round(avg(array_merge(...array_values($tat))), 1) ?> d</td></tr>
    </table></div>
    <small class="muted">RH = School Research Head · URD = University Research Dean · TAT = average days per decision. Darker blue = more items waiting.<?= $canDrill ? ' Click a number to open those items.' : '' ?></small>
  </div>
  <div>
    <div class="card">
      <h2>💡 Smart insights</h2>
      <?php foreach ($ins as [$c, $t]): ?><div class="alert <?= $c === 'bad' ? 'bad' : ($c === 'ok' ? 'ok' : '') ?>" style="<?= $c === 'info' ? 'border-color:var(--info);background:var(--info-bg)' : '' ?>"><?= $t ?></div><?php endforeach; ?>
    </div>
    <div class="card">
      <h2>⏱️ Average days per level vs SLA</h2>
      <canvas id="tatChart" height="200"></canvas>
    </div>
  </div>
</div>

<div class="grid g2">
  <div class="card"><h2>📊 School-wise stage distribution</h2><canvas id="schoolChart" height="240"></canvas></div>
  <div class="card"><h2>📈 Monthly trend — submitted vs approved</h2><canvas id="trendChart" height="240"></canvas></div>
</div>

<?php if ($oldest): ?>
<div class="card">
  <h2>⏳ Longest-waiting items — who needs to act</h2>
  <div class="tbl-wrap"><table>
    <tr><th>Publication</th><th>School</th><th>Waiting at</th><th>Waiting on</th><th>For</th></tr>
    <?php foreach ($oldest as $s): $who = all('SELECT name FROM users WHERE id IN (' . (implode(',', reviewers_for((int)$s['current_level'], (int)$s['school_id'])) ?: '0') . ')'); ?>
    <tr><td><a class="t-title" href="view.php?id=<?= $s['id'] ?>"><?= e(mb_strimwidth($s['title'], 0, 70, '…')) ?></a><div class="ref"><?= e($s['ref_no']) ?> · <?= e($s['fac']) ?></div></td>
      <td><?= e(school((int)$s['school_id'])['code']) ?></td><td><?= progress_bar($s) ?><small><?= e(LEVELS[(int)$s['current_level']]['label']) ?></small></td>
      <td><?= e(implode(', ', array_column($who, 'name')) ?: '⚠ No user assigned to this role') ?></td>
      <td><b><?= human_days(days_since($s['stage_since'])) ?></b> <?= is_overdue($s) ? '<span class="badge b-overdue">OVERDUE</span>' : '' ?></td></tr>
    <?php endforeach; ?>
  </table></div>
</div>
<?php endif;
$esc = all("SELECT a.*, s.ref_no, s.id sid FROM actions a JOIN submissions s ON s.id=a.submission_id WHERE a.action='ESCALATED' ORDER BY a.id DESC LIMIT 8");
if ($esc && $canDrill): ?>
<div class="card"><h2>⏰ Escalation log</h2>
  <table><tr><th>When</th><th>Item</th><th>What happened</th></tr>
  <?php foreach ($esc as $a): ?><tr><td><?= fmt_date($a['created_at'], true) ?></td><td><a href="view.php?id=<?= $a['sid'] ?>" class="ref"><?= e($a['ref_no']) ?></a></td><td><small><?= e($a['comment']) ?></small></td></tr><?php endforeach; ?></table></div>
<?php endif;

$js = '<script src="assets/vendor/chart.umd.js"></script><script>
const dk=document.documentElement.dataset.theme==="dark";Chart.defaults.color=dk?"#98a2b3":"#667085";Chart.defaults.borderColor=dk?"#263049":"#e4e7ec";
new Chart(document.getElementById("schoolChart"),{type:"bar",data:{labels:' . json_encode(array_column($schools, 'code')) . ',datasets:' . json_encode(array_map(fn($k) => ['label' => $lab[$k], 'backgroundColor' => $col[$k], 'data' => array_map(fn($sc) => $mx[$sc['id']][$k], $schools)], $stages)) . '},options:{plugins:{legend:{position:"bottom",labels:{boxWidth:10}}},scales:{x:{stacked:true},y:{stacked:true,ticks:{precision:0}}}}});
new Chart(document.getElementById("tatChart"),{type:"bar",data:{labels:' . json_encode(array_values(array_map(fn($L) => $L['short'], LEVELS))) . ',datasets:[{label:"Avg days",backgroundColor:"#9b1c2e",data:' . json_encode(array_values(array_map(fn($a) => round(avg($a), 2), $tat))) . '},{label:"SLA days",backgroundColor:"#c8932f55",borderColor:"#c8932f",borderWidth:1,data:' . json_encode(array_values($CFG['sla_days'])) . '}]},options:{plugins:{legend:{position:"bottom",labels:{boxWidth:10}}}}});
new Chart(document.getElementById("trendChart"),{type:"line",data:{labels:' . json_encode(array_map(fn($m) => date('M y', strtotime("$m-01")), array_keys($months))) . ',datasets:[{label:"Submitted",borderColor:"#3b82f6",backgroundColor:"#3b82f622",fill:true,tension:.35,data:' . json_encode(array_column(array_values($months), 0)) . '},{label:"Approved",borderColor:"#16a34a",backgroundColor:"#16a34a22",fill:true,tension:.35,data:' . json_encode(array_column(array_values($months), 1)) . '}]},options:{plugins:{legend:{position:"bottom",labels:{boxWidth:10}}},scales:{y:{ticks:{precision:0}}}}});
</script>';
page_foot($js);
