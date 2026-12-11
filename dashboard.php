<?php
require __DIR__ . '/inc/bootstrap.php';
require_once __DIR__ . '/inc/layout.php';
$u = require_login();
$lvl = role_level($u['role']);
run_escalations();

/* bulk approve & forward (reviewers) — every item is still logged individually */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $lvl) {
    csrf_check();
    if (empty($_POST['bulk_confirm'])) { flash('Confirm that you verified the checklist for every selected item.', 'err'); redirect('dashboard.php'); }
    $n = 0;
    foreach ((array)($_POST['ids'] ?? []) as $id) {
        $s = one('SELECT * FROM submissions WHERE id=?', [(int)$id]);
        if ($s && can_act($u, $s)) { wf_decide($s, effective_actor($u, $s), 'forward', trim((string)($_POST['comment'] ?? '')) ?: 'Bulk approval after checklist verification.', array_keys(REVIEW_CHECKLIST)); $n++; }
    }
    flash("$n item(s) approved and forwarded. Each one is recorded separately in the audit trail.");
    redirect('dashboard.php');
}

[$w, $p] = scope_sql($u);
$cnt = fn(string $extra, array $xp = []) => (int)val("SELECT COUNT(*) FROM submissions s WHERE $w AND $extra", [...$p, ...$xp]);
page_head(is_reviewer($u) ? 'My approval queue' : ($u['role'] === 'admin' ? 'University overview' : 'Dashboard'));
?>
<?php $dels = delegators_of((int)$u['id']);
if ($dels):
    $dq = array_values(array_filter(all("SELECT s.*, u.name fac FROM submissions s JOIN users u ON u.id=s.user_id WHERE s.status='PENDING' ORDER BY s.stage_since"), fn($s) => acting_for($u, $s) !== null)); ?>
<div class="card" style="border:2px solid var(--info)">
  <div class="card-h"><h2>🤝 Delegated to you — <?= count($dq) ?> item(s)</h2><small class="muted">On behalf of <?= e(implode(', ', array_map(fn($d) => $d['name'] . ' until ' . fmt_date($d['deleg_until']), $dels))) ?></small></div>
  <?php if (!$dq): ?><p class="muted">Nothing waiting right now.</p><?php else: ?>
  <table><tr><th>Publication</th><th>Faculty</th><th>Level</th><th>Waiting</th><th></th></tr>
  <?php foreach ($dq as $s): ?><tr><td><a class="t-title" href="view.php?id=<?= $s['id'] ?>"><?= e(mb_strimwidth($s['title'], 0, 75, '…')) ?></a><div class="ref"><?= e($s['ref_no']) ?></div></td><td><?= e($s['fac']) ?></td><td><?= e(LEVELS[(int)$s['current_level']]['label']) ?></td>
    <td><?= human_days(days_since($s['stage_since'])) ?><?= is_overdue($s) ? ' <span class="badge b-overdue">OVERDUE</span>' : '' ?></td><td><a class="btn sm primary" href="view.php?id=<?= $s['id'] ?>">Review</a></td></tr><?php endforeach; ?>
  </table><?php endif; ?>
</div>
<?php endif; ?>
<?php
$first = explode(' ', trim(preg_replace('/^(Dr\.?|Prof\.?|Ar\.?|Mr\.?|Ms\.?|Mrs\.?)\s+/i', '', $u['name'])))[0];
$hr = (int)date('G'); $greet = $hr < 12 ? 'Good morning' : ($hr < 17 ? 'Good afternoon' : 'Good evening');
$ay = current_ay();
$tot = $cnt("s.ay=?", [$ay]); $appr = $cnt("s.ay=? AND s.status='APPROVED'", [$ay]);
$pct = $tot ? (int)round($appr * 100 / $tot) : 0;
$pend = $cnt("s.status='PENDING'");
if (isset($_GET['welcome'])) echo '<div class="flash ok">🎉 You are all set. ' . ($u['role'] === 'faculty' ? 'Add your first research record with <b>New record</b>.' : 'Your queue appears below.') . '</div>';
?>
<section class="hero2">
  <div>
    <h2><?= $greet ?>, <?= e($first) ?></h2>
    <p><?= $u['role'] === 'faculty' ? 'Record every paper, patent, grant and consultancy once — the approval path and NAAC reports take care of themselves.'
          : ($lvl ? 'Items move faster when each level decides within its SLA. Here is what needs you today.' : 'University-wide view of every research record and where it stands.') ?></p>
    <div class="chips">
      <span class="chip red"><?= icon('user', 14) ?><?= e(ROLES[$u['role']]) ?><?= $lvl ? ' · Level ' . $lvl : '' ?></span>
      <span class="chip"><?= icon('school', 14) ?><?= $u['school_id'] ? e(school((int)$u['school_id'])['name']) : 'University level' ?></span>
      <span class="chip"><?= icon('clock', 14) ?>AY <?= e($ay) ?></span>
      <?php if ($pend): ?><span class="chip"><?= icon('activity', 14) ?><?= $pend ?> in approval</span><?php endif; ?>
    </div>
  </div>
  <div class="ring" style="--p:<?= $pct ?>" title="Approved share of AY <?= e($ay) ?> records in your scope"><div><b><?= $pct ?>%</b><small><?= $appr ?>/<?= $tot ?> approved</small></div></div>
</section>

<?php if ($u['role'] === 'admin'):
  $steps = [
    ['Change your own password', 'Use My account → password.', (bool)val("SELECT 1 FROM audit_log WHERE user_id=? AND event IN ('PASSWORD_CHANGED','PASSWORD_SET_FIRST_LOGIN','PASSWORD_RESET_BY_OTP')", [$u['id']]), 'account.php'],
    ['Switch on automatic emails', 'Welcome mails with one-time passwords.', mail_ready(), 'mail.php'],
    ['Assign real people to the Research Head / Dean / URD / IQAC accounts', 'Edit each placeholder account with the person’s name and email.', !val("SELECT 1 FROM users WHERE role IN ('srh','dean','urd','iqac') AND last_login IS NULL AND (email LIKE 'srh.%' OR email LIKE 'dean.%' OR email LIKE 'iqac@%' OR email LIKE 'urd@%')"), 'admin.php?frole=srh'],
    ['Add faculty accounts', 'One by one, or all at once from Excel.', (int)val("SELECT COUNT(*) FROM users WHERE role='faculty'") > 0, 'import_users.php'],
    ['First research record submitted', 'Ask a faculty member to try it.', (int)val('SELECT COUNT(*) FROM submissions') > 0, 'list.php'],
  ];
  $doneN = count(array_filter($steps, fn($x) => $x[2]));
  if ($doneN < count($steps)): ?>
<div class="card">
  <div class="card-h"><h2><?= icon('sparkle') ?> Getting started · <?= $doneN ?>/<?= count($steps) ?> done</h2><div class="bar" style="width:180px;height:8px;background:var(--line);border-radius:8px;overflow:hidden"><i style="display:block;height:100%;background:var(--brand);width:<?= round($doneN * 100 / count($steps)) ?>%"></i></div></div>
  <?php foreach ($steps as [$t, $d, $ok, $href]): ?>
  <div class="todo <?= $ok ? 'done' : '' ?>"><span class="dot2"><?= $ok ? icon('check', 16) : '' ?></span><div style="flex:1"><b><?= e($t) ?></b><small class="muted"><?= e($d) ?></small></div><?php if (!$ok): ?><a class="btn sm primary" href="<?= $href ?>">Do it</a><?php endif; ?></div>
  <?php endforeach; ?>
</div>
<?php endif; endif; ?>

<?php if ($u['role'] === 'faculty'): ?>
<div class="card">
  <div class="card-h"><h2><?= icon('plus') ?> Add a record</h2><a class="btn sm" href="help.php">How does approval work?</a></div>
  <div class="qadd">
  <?php foreach (pub_types() as $k => $t): if (!in_array($t['group'] ?? 'pub', ['pub', 'ipr', 'fund'], true)) continue; ?>
    <a href="submit.php?type=<?= e($k) ?>"><span class="qi"><?= icon(GROUP_ICONS[$t['group'] ?? 'pub'] ?? 'book', 17) ?></span><?= e($t['label']) ?></a>
  <?php endforeach; ?>
    <a href="submit.php"><span class="qi"><?= icon('sparkle', 17) ?></span>More types…</a>
  </div>
</div>
<?php endif; ?>

<?php if ($u['role'] !== 'faculty'):
  $own = all('SELECT * FROM submissions WHERE user_id=? ORDER BY updated_at DESC', [$u['id']]);
  $ownRet = array_filter($own, fn($s) => $s['status'] === 'RETURNED'); ?>
<div class="card">
  <div class="card-h"><h2><?= icon('book') ?> My own research <small class="muted">— you are faculty too</small></h2>
    <div class="btns"><?php if ($own): ?><a class="btn" href="list.php?mine=1">All <?= count($own) ?> record(s)</a><?php endif; ?><?php if ($u['role'] === 'admin'): ?><a class="btn" href="submit.php?for="><?= icon('users', 16) ?> Enter for a faculty member</a><?php endif; ?><a class="btn primary" href="submit.php"><?= icon('plus', 16) ?> Add my record</a></div></div>
  <?php if ($ownRet): ?><div class="alert"><b><?= count($ownRet) ?> returned to you for revision:</b> <?php foreach ($ownRet as $s): ?><a href="submit.php?id=<?= $s['id'] ?>"><?= e(mb_strimwidth($s['title'], 0, 60, '…')) ?></a> · <?php endforeach; ?></div><?php endif; ?>
  <?php if (!$own): ?>
    <div class="qadd"><?php foreach (pub_types() as $k => $t): if (!in_array($t['group'] ?? 'pub', ['pub', 'ipr', 'fund'], true)) continue; ?><a href="submit.php?type=<?= e($k) ?>"><span class="qi"><?= icon(GROUP_ICONS[$t['group'] ?? 'pub'] ?? 'book', 17) ?></span><?= e($t['label']) ?></a><?php endforeach; ?><a href="submit.php"><span class="qi"><?= icon('sparkle', 17) ?></span>More types…</a></div>
    <p class="muted" style="margin:.7rem 0 0;font-size:.86rem">Your records go through the same approval path. You never review your own record: if you are the only reviewer at a level, an administrator decides that step instead, and the audit trail notes it.</p>
  <?php else: ?>
    <div class="tbl-wrap"><table><tr><th>Record</th><th>Type</th><th>Progress</th><th>Status</th></tr>
    <?php foreach (array_slice($own, 0, 5) as $s): ?><tr><td><a class="t-title" href="view.php?id=<?= $s['id'] ?>"><?= e(mb_strimwidth($s['title'], 0, 70, '…')) ?></a><div class="ref"><?= e($s['ref_no']) ?></div></td><td><?= e(pub_label($s['ptype'])) ?></td><td><?= progress_bar($s) ?></td><td><?= status_badge($s) ?></td></tr><?php endforeach; ?>
    </table></div>
  <?php endif; ?>
</div>
<?php if ($u['role'] === 'admin'):
  $coi = array_values(array_filter(all("SELECT s.*, u.name fac FROM submissions s JOIN users u ON u.id=s.user_id WHERE s.status='PENDING' ORDER BY s.stage_since"), fn($s) => can_act($u, $s)));
  if ($coi): ?>
<div class="card" style="border:2px solid var(--warn)">
  <div class="card-h"><h2><?= icon('shield') ?> Waiting for an administrator — <?= count($coi) ?></h2><small class="muted">The submitter is the only reviewer at this level (or the post is vacant), so an administrator decides instead.</small></div>
  <table><tr><th>Record</th><th>Submitted by</th><th>Level</th><th>Waiting</th><th></th></tr>
  <?php foreach ($coi as $s): ?><tr><td><a class="t-title" href="view.php?id=<?= $s['id'] ?>"><?= e(mb_strimwidth($s['title'], 0, 70, '…')) ?></a><div class="ref"><?= e($s['ref_no']) ?></div></td><td><?= e($s['fac']) ?></td><td><?= e(LEVELS[(int)$s['current_level']]['label']) ?></td><td><?= human_days(days_since($s['stage_since'])) ?></td><td><a class="btn sm primary" href="view.php?id=<?= $s['id'] ?>">Decide</a></td></tr><?php endforeach; ?>
  </table>
</div>
<?php endif; endif; ?>
<div class="tiles" style="margin-bottom:1.1rem">
<?php if (in_array($u['role'], ['urd', 'iqac', 'admin'], true)):
  foreach (schools() as $sc):
    $sa = (int)val("SELECT COUNT(*) FROM submissions WHERE school_id=? AND ay=?", [$sc['id'], $ay]);
    $sp = (int)val("SELECT COUNT(*) FROM submissions WHERE school_id=? AND status='PENDING'", [$sc['id']]);
    $sv = (int)val("SELECT COUNT(*) FROM submissions WHERE school_id=? AND ay=? AND status='APPROVED'", [$sc['id'], $ay]); ?>
  <a class="tile <?= $sa ? '' : 'dim' ?>" href="reports.php?school=<?= $sc['id'] ?>"><div class="ti"><?= icon('school', 26) ?></div><h3><?= e($sc['name']) ?></h3>
    <div class="tv"><?= $sa ? '<b>' . $sv . '</b> / ' . $sa . ' approved' : 'No records yet' ?></div>
    <div class="bar"><i style="width:<?= $sa ? round($sv * 100 / $sa) : 0 ?>%"></i></div><small class="muted"><?= $sp ?> pending</small></a>
<?php endforeach; else:
  foreach (TYPE_GROUPS as $g => [$gl]):
    $in = types_in($g); if (!$in) continue;
    $ph = implode(',', array_fill(0, count($in), '?'));
    $ga = (int)val("SELECT COUNT(*) FROM submissions s WHERE $w AND s.ay=? AND s.ptype IN ($ph)", [...$p, $ay, ...$in]);
    $gv = (int)val("SELECT COUNT(*) FROM submissions s WHERE $w AND s.ay=? AND s.status='APPROVED' AND s.ptype IN ($ph)", [...$p, $ay, ...$in]); ?>
  <a class="tile <?= $ga ? '' : 'dim' ?>" href="list.php?group=<?= $g ?>"><div class="ti"><?= icon(GROUP_ICONS[$g] ?? 'book', 26) ?></div><h3><?= e($gl) ?></h3>
    <div class="tv"><?= $ga ? '<b>' . $gv . '</b> / ' . $ga . ' approved' : 'Nothing this year' ?></div><div class="bar"><i style="width:<?= $ga ? round($gv * 100 / $ga) : 0 ?>%"></i></div><small class="muted">AY <?= e($ay) ?></small></a>
<?php endforeach; endif; ?>
</div>
<?php endif; ?>

<?php if ($u['role'] === 'faculty'):
    $mine = all('SELECT * FROM submissions WHERE user_id=? ORDER BY updated_at DESC', [$u['id']]);
    $ret = array_filter($mine, fn($s) => $s['status'] === 'RETURNED'); ?>
  <div class="kpis">
    <?= kpi('My submissions', count($mine), 'all years', 'accent') ?>
    <?= kpi('In approval', count(array_filter($mine, fn($s) => $s['status'] === 'PENDING')), 'moving through levels', 'info') ?>
    <?= kpi('Action needed', count($ret), 'returned to you', 'warn') ?>
    <?= kpi('Approved', count(array_filter($mine, fn($s) => $s['status'] === 'APPROVED')), 'IQAC verified', 'ok') ?>
    <?= kpi('Rejected', count(array_filter($mine, fn($s) => $s['status'] === 'REJECTED')), '', 'bad') ?>
  </div>
  <?php if ($ret): ?>
  <div class="card" style="border-color:var(--warn)">
    <h2><?= icon('flag') ?> Returned to you — please revise</h2>
    <?php foreach ($ret as $s): $c = one("SELECT * FROM actions WHERE submission_id=? AND action='RETURN_FACULTY' ORDER BY id DESC LIMIT 1", [$s['id']]); ?>
      <div class="alert"><b><a href="view.php?id=<?= $s['id'] ?>"><?= e($s['title']) ?></a></b> <span class="ref"><?= e($s['ref_no']) ?></span><br>
      <small><?= e(LEVELS[(int)$s['returned_from']]['label'] ?? '') ?> · <?= fmt_date($c['created_at'] ?? null) ?>:</small> “<?= e($c['comment'] ?? '') ?>”
      <div style="margin-top:.4rem"><a class="btn sm warn" href="submit.php?id=<?= $s['id'] ?>">Revise &amp; resubmit</a></div></div>
    <?php endforeach; ?>
  </div>
  <?php endif; ?>
  <div class="card">
    <div class="card-h"><h2>Where are my submissions?</h2><div class="btns"><a class="btn" href="portfolio.php"><?= icon('award', 16) ?> My portfolio</a><a class="btn primary" href="submit.php"><?= icon('plus', 16) ?> New record</a></div></div>
    <?php if (!$mine): ?><div class="empty">No submissions yet. Click <b>New submission</b> to add your first publication.</div><?php else: ?>
    <div class="tbl-wrap"><table>
      <tr><th>Publication</th><th>Type</th><th>Progress</th><th>Status</th><th>At this stage</th><th>Score</th></tr>
      <?php foreach ($mine as $s): ?>
      <tr><td><a class="t-title" href="view.php?id=<?= $s['id'] ?>"><?= e(mb_strimwidth($s['title'], 0, 80, '…')) ?></a><div class="ref"><?= e($s['ref_no']) ?></div></td>
        <td><?= e(pub_label($s['ptype'])) ?></td><td><?= progress_bar($s) ?></td><td><?= status_badge($s) ?></td>
        <td><?= $s['status'] === 'PENDING' ? human_days(days_since($s['stage_since'])) : fmt_date($s['updated_at']) ?></td><td><?= score_chip((int)$s['score']) ?></td></tr>
      <?php endforeach; ?>
    </table></div><?php endif; ?>
  </div>

<?php else:
    /* reviewers and admin */
    if ($lvl) {
        $qs = $lvl <= 2 ? all("SELECT s.*, u.name fac FROM submissions s JOIN users u ON u.id=s.user_id WHERE s.status='PENDING' AND s.current_level=? AND s.school_id=? ORDER BY s.stage_since", [$lvl, $u['school_id']])
                        : all("SELECT s.*, u.name fac FROM submissions s JOIN users u ON u.id=s.user_id WHERE s.status='PENDING' AND s.current_level=? ORDER BY s.stage_since", [$lvl]);
    } else {
        $qs = all("SELECT s.*, u.name fac FROM submissions s JOIN users u ON u.id=s.user_id WHERE s.status='PENDING' ORDER BY s.stage_since LIMIT 50");
    }
    $over = count(array_filter($qs, 'is_overdue'));
    $mineDone = (int)val("SELECT COUNT(*) FROM actions WHERE actor_id=? AND level>=1 AND action<>'COMMENT'", [$u['id']]);
    $myTat = [];
    if ($lvl) foreach (all("SELECT a.submission_id, a.created_at FROM actions a WHERE a.actor_id=? AND a.level>=1 AND a.action<>'COMMENT'", [$u['id']]) as $a) {
        $prev = val("SELECT created_at FROM actions WHERE submission_id=? AND created_at<? AND action NOT IN ('COMMENT','ESCALATED') ORDER BY created_at DESC, id DESC LIMIT 1", [$a['submission_id'], $a['created_at']]);
        if ($prev) $myTat[] = (strtotime($a['created_at']) - strtotime($prev)) / 86400;
    } ?>
  <div class="kpis">
    <?= kpi($lvl ? 'Waiting for me' : 'Pending (all levels)', count($qs), $lvl ? 'Level ' . $lvl . ' · ' . LEVELS[$lvl]['label'] : 'university-wide', 'info') ?>
    <?= kpi('Overdue', $over, 'past SLA', $over ? 'bad' : 'ok') ?>
    <?php if ($lvl): ?><?= kpi('Decided by me', $mineDone, 'all time', 'accent') ?><?= kpi('My avg. turnaround', $myTat ? round(avg($myTat), 1) . ' d' : '—', 'SLA ' . $CFG['sla_days'][$lvl] . ' days', $myTat && avg($myTat) > $CFG['sla_days'][$lvl] ? 'warn' : 'ok') ?><?php endif; ?>
    <?= kpi('Approved in scope', $cnt("s.status='APPROVED' AND s.ay=?", [current_ay()]), 'AY ' . current_ay(), 'ok') ?>
    <?= kpi('Returned in scope', $cnt("s.status='RETURNED'"), 'with faculty', 'warn') ?>
  </div>

  <div class="card">
    <div class="card-h"><h2><?= icon($lvl ? 'inbox' : 'clock') ?> <?= $lvl ? 'Waiting for your decision' : 'Oldest pending items (university)' ?></h2>
      <input placeholder="Search…" data-search="#qtbl" style="max-width:240px"></div>
    <?php if (!$qs): ?><div class="empty">🎉 Nothing is waiting for you. Your queue is clear.</div><?php else: ?>
    <form method="post">
    <?= csrf_field() ?>
    <div class="tbl-wrap"><table id="qtbl">
      <thead><tr><?php if ($lvl): ?><th><input type="checkbox" id="chkAll" title="Select all"></th><?php endif; ?><th>Publication</th><th>Faculty</th><?php if (!$lvl || $lvl > 2): ?><th>School</th><?php endif; ?><th>Level</th><th>Waiting</th><th>Score</th><th></th></tr></thead>
      <tbody>
      <?php foreach ($qs as $s): ?>
      <tr><?php if ($lvl): ?><td><input type="checkbox" name="ids[]" value="<?= $s['id'] ?>" style="width:auto"></td><?php endif; ?>
        <td><a class="t-title" href="view.php?id=<?= $s['id'] ?>"><?= e(mb_strimwidth($s['title'], 0, 75, '…')) ?></a>
          <div class="ref"><?= e($s['ref_no']) ?> · <?= e(pub_label($s['ptype'])) ?><?= $s['version'] > 1 ? ' · v' . $s['version'] . ' (resubmitted)' : '' ?></div>
          <?php if ($s['dup_of']): ?><span class="badge b-dup">Possible duplicate</span><?php endif; ?></td>
        <td><?= e($s['fac']) ?><div class="ref"><?= e($s['department']) ?></div></td>
        <?php if (!$lvl || $lvl > 2): ?><td><?= e(school((int)$s['school_id'])['code']) ?></td><?php endif; ?>
        <td><?= progress_bar($s) ?><small><?= e(LEVELS[(int)$s['current_level']]['short']) ?></small></td>
        <td><?= human_days(days_since($s['stage_since'])) ?><?= is_overdue($s) ? ' <span class="badge b-overdue">OVERDUE</span>' : '' ?></td>
        <td><?= score_chip((int)$s['score']) ?></td>
        <td><a class="btn sm <?= $lvl ? 'primary' : '' ?>" href="view.php?id=<?= $s['id'] ?>"><?= $lvl ? 'Review' : 'Open' ?></a></td></tr>
      <?php endforeach; ?>
      </tbody>
    </table></div>
    <?php if ($lvl): ?>
    <details style="margin-top:.8rem"><summary><b>Bulk approve &amp; forward selected</b> <small class="muted">— for routine, already-verified items only</small></summary>
      <div class="grid g2" style="margin-top:.6rem">
        <label class="f"><span>Common comment (optional)</span><input name="comment" placeholder="e.g. Verified on Scopus/WoS on <?= date('d M Y') ?>"></label>
        <label class="checklist" style="align-self:center"><label><input type="checkbox" name="bulk_confirm" value="1"> I have verified all <?= count(REVIEW_CHECKLIST) ?> checklist items for every selected item.</label></label>
      </div>
      <button class="btn ok" onclick="return confirm('Approve and forward all selected items? Each decision is permanently logged.')">✅ Approve &amp; forward selected</button>
    </details>
    <?php endif; ?>
    </form>
    <?php endif; ?>
  </div>

  <?php if ($lvl):
    $recent = all("SELECT a.*, s.ref_no, s.title, s.id sid FROM actions a JOIN submissions s ON s.id=a.submission_id WHERE a.actor_id=? AND a.level>=1 ORDER BY a.id DESC LIMIT 8", [$u['id']]); ?>
  <div class="card">
    <h2>My recent decisions</h2>
    <?php if (!$recent): ?><p class="muted">No decisions yet.</p><?php else: ?>
    <table><tr><th>When</th><th>Publication</th><th>Decision</th><th>Comment</th></tr>
    <?php foreach ($recent as $a): ?><tr><td><?= fmt_date($a['created_at'], true) ?></td><td><a href="view.php?id=<?= $a['sid'] ?>"><?= e(mb_strimwidth($a['title'], 0, 60, '…')) ?></a><div class="ref"><?= e($a['ref_no']) ?></div></td>
      <td><?= e(ACTION_LABELS[$a['action']] ?? $a['action']) ?></td><td><small><?= e(mb_strimwidth((string)$a['comment'], 0, 90, '…')) ?></small></td></tr><?php endforeach; ?>
    </table><?php endif; ?>
  </div>
  <?php endif; ?>
  <p class="btns"><a class="btn" href="board.php"><?= icon('kanban', 16) ?> Board</a><a class="btn" href="tracker.php"><?= icon('activity', 16) ?> Live tracker</a><a class="btn" href="reports.php"><?= icon('chart', 16) ?> School-wise reports</a></p>
<?php endif;
page_foot();
