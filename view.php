<?php
require __DIR__ . '/inc/bootstrap.php';
require_once __DIR__ . '/inc/layout.php';
$u = require_login();
$s = one('SELECT s.*, u.name AS fac_name, u.erp_id, u.email AS fac_email FROM submissions s JOIN users u ON u.id=s.user_id WHERE s.id=?', [(int)($_GET['id'] ?? 0)]);
if (!$s || !can_view($u, $s)) { flash('Submission not found or not in your scope.', 'err'); redirect('dashboard.php'); }

/* ---------- POST: decision or comment */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $comment = trim(mb_substr((string)($_POST['comment'] ?? ''), 0, 3000));
    if (isset($_POST['decision'])) {
        $d = $_POST['decision'];
        if (!can_act($u, $s)) { flash('This item is not waiting for your decision (it may have just moved on).', 'err'); redirect('view.php?id=' . $s['id']); }
        if ($d !== 'forward' && $comment === '') { flash('A comment is required to return or reject.', 'err'); redirect('view.php?id=' . $s['id']); }
        $checks = array_values(array_intersect(array_keys(REVIEW_CHECKLIST), (array)($_POST['check'] ?? [])));
        if ($d === 'forward' && count($checks) < count(REVIEW_CHECKLIST) && $comment === '') {
            flash('Tick every checklist item, or explain in the comment why an item could not be verified.', 'err'); redirect('view.php?id=' . $s['id']);
        }
        $act = wf_decide($s, effective_actor($u, $s), $d, $comment, $checks);
        flash(ACTION_LABELS[$act] . ' — recorded in the audit trail.');
        redirect('view.php?id=' . $s['id']);
    }
    if (isset($_POST['add_comment']) && $comment !== '') {
        log_action($s, $u, 'COMMENT', $comment, [], stage_key($s), stage_key($s), null);
        audit('WORKFLOW_COMMENT', 'submission', (int)$s['id'], ['ref' => $s['ref_no'], 'comment' => $comment]);
        $to = [(int)$s['user_id']];
        if ($s['status'] === 'PENDING') $to = array_merge($to, reviewers_for((int)$s['current_level'], (int)$s['school_id']));
        notify(array_diff($to, [(int)$u['id']]), (int)$s['id'], "💬 {$u['name']} commented on {$s['ref_no']}: “" . mb_strimwidth($comment, 0, 120, '…') . '”');
        flash('Comment added.');
        redirect('view.php?id=' . $s['id']);
    }
}
if (empty($_SESSION['viewed'][$s['id']])) { $_SESSION['viewed'][$s['id']] = 1; audit('SUBMISSION_VIEWED', 'submission', (int)$s['id'], ['ref' => $s['ref_no']]); }

$t = pub_type($s['ptype']);
$data = json_decode($s['data'], true) ?: [];
$actions = all('SELECT * FROM actions WHERE submission_id=? ORDER BY id', [$s['id']]);
$versions = all('SELECT * FROM versions WHERE submission_id=? ORDER BY version', [$s['id']]);
[$score, $notes] = readiness_score($s);
$sc = school((int)$s['school_id']);
$fileOk = null;
if ($pf = fetch_proof($s)) $fileOk = hash('sha256', $pf[0]) === $s['proof_hash'];

/* stepper state */
$lastAt = [];
foreach ($actions as $a) if ((int)$a['level'] >= 1) $lastAt[(int)$a['level']] = $a;
$prevTs = null; $dur = [];
foreach ($actions as $a) { if (in_array($a['action'], ['COMMENT', 'ESCALATED'], true)) continue; if ((int)$a['level'] >= 1 && $prevTs) $dur[(int)$a['level']] = (strtotime($a['created_at']) - strtotime($prevTs)) / 86400; $prevTs = $a['created_at']; }
function step_state(array $s, int $l): string
{
    $cl = (int)$s['current_level'];
    return match ($s['status']) {
        'APPROVED' => 'done',
        'PENDING'  => $l < $cl ? 'done' : ($l === $cl ? 'now' : ''),
        'RETURNED' => $l < (int)$s['returned_from'] ? 'done' : ($l === (int)$s['returned_from'] ? 'ret' : ''),
        'REJECTED' => $l < $cl ? 'done' : ($l === $cl ? 'bad' : ''),
        default => '',
    };
}

page_head($s['ref_no']);
?>
<div class="card">
  <div class="card-h">
    <div>
      <div class="ref"><?= e($s['ref_no']) ?> · v<?= (int)$s['version'] ?> · <?= $t['icon'] ?> <?= e($t['label']) ?> · <?= e(TYPE_GROUPS[$t['group'] ?? 'pub'][0]) ?><?= (float)$s['amount'] > 0 ? ' · <b style="color:var(--ok)">' . inr($s['amount']) . '</b>' : '' ?></div>
      <h2 style="font-size:1.25rem;margin:.2rem 0"><?= e($s['title']) ?></h2>
      <div class="muted"><?= e($s['fac_name']) ?> (<?= e($s['erp_id']) ?>) · <?= e($sc['name']) ?> · <?= e($s['department']) ?> · AY <?= e($s['ay']) ?></div>
    </div>
    <div style="text-align:right">
      <?= status_badge($s) ?><?php if ($s['watch_flag']): ?> <span class="badge b-rejected">🚩 Watchlist</span><?php endif; ?><?php if ($s['dup_of']): ?> <span class="badge b-dup">Possible duplicate</span><?php endif; ?>
      <div style="margin-top:.5rem">Audit-readiness <?= score_chip($score) ?></div>
    </div>
  </div>

  <div class="stepper">
    <div class="step done"><div class="c">✓</div><b>Submitted</b><small><?= fmt_date($s['created_at']) ?></small></div>
    <?php foreach (LEVELS as $l => $L): $st = step_state($s, $l); $a = $lastAt[$l] ?? null; ?>
      <div class="step <?= $st ?>"><div class="c"><?= $st === 'done' ? '✓' : ($st === 'ret' ? '↩' : ($st === 'bad' ? '✕' : $l)) ?></div>
        <b><?= e($L['label']) ?></b>
        <small><?php
          if ($st === 'now') echo 'Waiting ' . human_days(days_since($s['stage_since'])) . (is_overdue($s) ? ' · <span style="color:var(--bad)">overdue</span>' : '');
          elseif ($a && $st) echo e($a['actor_name']) . '<br>' . fmt_date($a['created_at']) . (isset($dur[$l]) ? ' · ' . human_days($dur[$l]) : '');
          else echo '—'; ?></small></div>
    <?php endforeach; ?>
    <?php $fin = $s['status'] === 'APPROVED' ? 'done' : ($s['status'] === 'REJECTED' ? 'bad' : ''); ?>
    <div class="step <?= $fin ?>"><div class="c"><?= $fin === 'bad' ? '✕' : '★' ?></div><b><?= $s['status'] === 'REJECTED' ? 'Rejected' : 'Approved' ?></b><small><?= $s['final_at'] ? fmt_date($s['final_at']) : '—' ?></small></div>
  </div>

  <div class="btns no-print" style="margin-top:1rem">
    <?php if ($s['status'] === 'RETURNED' && (int)$s['user_id'] === (int)$u['id']): ?><a class="btn warn" href="submit.php?id=<?= $s['id'] ?>">✏️ Revise &amp; resubmit</a><?php endif; ?>
    <?php if ($s['status'] === 'APPROVED'): ?><a class="btn ok" href="certificate.php?id=<?= $s['id'] ?>" target="_blank">🏅 Approval certificate</a><?php endif; ?>
    <a class="btn" href="#" onclick="print();return false">🖨️ Print audit sheet</a>
    <a class="btn" href="list.php">← Back to list</a>
  </div>
</div>
<?php
/* journey bar: how long the item spent in each stage */
$seg = []; $prev = null;
foreach ($actions as $a) {
    if (in_array($a['action'], ['COMMENT', 'ESCALATED'], true)) continue;
    if ($prev) $seg[] = [$prev['to_stage'], strtotime($a['created_at']) - strtotime($prev['created_at'])];
    $prev = $a;
}
if ($prev && in_array($s['status'], ['PENDING', 'RETURNED'], true)) $seg[] = [stage_key($s), time() - strtotime($prev['created_at']), true];
$totalSec = max(1, array_sum(array_column($seg, 1)));
$segCol = ['L1' => '#60a5fa', 'L2' => '#3b82f6', 'L3' => '#6366f1', 'L4' => '#8b5cf6', 'RETURNED' => '#f59e0b'];
$segLab = ['L1' => 'Research Head', 'L2' => 'Dean', 'L3' => 'Univ. Research Dean', 'L4' => 'IQAC', 'RETURNED' => 'With faculty (revision)'];
$per = [];
foreach ($seg as $g) $per[$g[0]] = ($per[$g[0]] ?? 0) + $g[1];
if ($seg): ?>
<div class="card">
  <div class="card-h"><h2>🧭 Journey — where the time went</h2><small class="muted">Total <?= human_days($totalSec / 86400) ?> <?= in_array($s['status'], ['PENDING', 'RETURNED'], true) ? '(still running)' : 'from submission to decision' ?></small></div>
  <div class="journey">
    <?php foreach ($seg as $g): $pct = max(2, 100 * $g[1] / $totalSec); ?>
      <i style="width:<?= $pct ?>%;background:<?= $segCol[$g[0]] ?? '#94a3b8' ?>" class="<?= !empty($g[2]) ? 'live' : '' ?>" title="<?= e(($segLab[$g[0]] ?? $g[0]) . ': ' . human_days($g[1] / 86400)) ?>"><?= $pct > 9 ? e(human_days($g[1] / 86400)) : '' ?></i>
    <?php endforeach; ?>
  </div>
  <div class="legend" style="margin-top:.5rem"><?php foreach ($per as $k => $sec): ?><span><i style="background:<?= $segCol[$k] ?? '#94a3b8' ?>"></i><?= e($segLab[$k] ?? $k) ?> · <b><?= human_days($sec / 86400) ?></b></span><?php endforeach; ?></div>
</div>
<?php endif; ?>

<?php if (can_act($u, $s)): $lvl = (int)$s['current_level']; $for = acting_for($u, $s); ?>
<div class="card no-print" style="border:2px solid var(--brand)">
  <div class="card-h"><h2>⚖️ Your decision · Level <?= $lvl ?> — <?= e(LEVELS[$lvl]['label']) ?></h2><small>Waiting <?= human_days(days_since($s['stage_since'])) ?> · SLA <?= (int)$CFG['sla_days'][$lvl] ?> days</small></div>
  <?php if ($u['role'] === 'admin'): ?><div class="alert" style="border-color:var(--warn)">⚖ You are deciding as administrator because the submitter is the only <?= e(LEVELS[$lvl]['label']) ?> (conflict of interest) or the post is vacant. This is recorded in the audit trail.</div><?php endif; ?>
  <?php if ($for): ?><div class="alert" style="border-color:var(--info);background:var(--info-bg)">🤝 You are acting <b>on behalf of <?= e($for['name']) ?></b> (delegation until <?= fmt_date($for['deleg_until']) ?>). Your decision will be recorded as “<?= e($u['name']) ?> (on behalf of <?= e($for['name']) ?>)”.</div><?php endif; ?>
  <?php if ($s['watch_flag']): ?><div class="alert bad">🚩 <b>Watchlist match:</b> <?= e($s['watch_flag']) ?>. Verify carefully before approving.</div><?php endif; ?>
  <form method="post" class="decide">
    <?= csrf_field() ?>
    <div class="grid g2">
      <div class="checklist">
        <b>Verification checklist</b>
        <?php foreach (REVIEW_CHECKLIST as $k => $lab): ?><label><input type="checkbox" name="check[]" value="<?= $k ?>"> <?= e($lab) ?></label><?php endforeach; ?>
      </div>
      <label class="f"><span>Comment <small>(required to return or reject; visible to the faculty and later levels)</small></span>
        <textarea name="comment" rows="5" placeholder="e.g. Verified on Scopus; affiliation present on page 1."></textarea></label>
    </div>
    <div class="btns">
      <button class="btn ok" name="decision" value="forward"><?= $lvl === 4 ? '✅ Final approve (IQAC verified)' : '✅ Approve & forward to ' . e(LEVELS[$lvl + 1]['label']) ?></button>
      <button class="btn warn" name="decision" value="return_faculty">↩ Return to faculty</button>
      <?php if ($lvl > 1): ?><button class="btn" name="decision" value="return_prev">⤴ Send back to <?= e(LEVELS[$lvl - 1]['label']) ?></button><?php endif; ?>
      <button class="btn bad" name="decision" value="reject">✖ Reject</button>
    </div>
  </form>
</div>
<?php endif; ?>

<div class="grid g32">
  <div>
    <div class="card">
      <h2>Publication details</h2>
      <dl class="kv">
        <?php foreach ($t['fields'] as $k => [$label, $fin]): $v = $data[$k] ?? ''; ?>
          <dt><?= e($label) ?></dt><dd><?= $v === '' ? '<span class="muted">—</span>' : ($fin === 'number' && str_contains($label, '₹') ? '<b>' . inr($v) . '</b> <small class="muted">(' . e(number_format((float)$v)) . ')</small>' : (preg_match('~^https?://~', $v) ? '<a href="' . e($v) . '" target="_blank" rel="noopener">' . e($v) . '</a>' : e($v)) )?></dd>
        <?php endforeach; ?>
        <dt><?= is_pub($s['ptype']) ? 'Citation (IEEE)' : 'Summary line' ?></dt><dd style="font-size:.88rem"><?= cite($s) ?></dd>
        <dt>SDG linkage</dt><dd><?= $s['sdgs'] ? e(implode(', ', array_map(fn($n) => "SDG $n – " . SDGS[(int)$n], explode(',', $s['sdgs'])))) : '—' ?></dd>
      </dl>
    </div>

    <div class="card">
      <h2>Approval trail</h2>
      <ul class="tl">
      <?php foreach ($actions as $a): $ck = $a['checklist'] ? json_decode($a['checklist'], true) : []; ?>
        <li class="<?= e($a['action']) ?>">
          <b><?= e(ACTION_LABELS[$a['action']] ?? $a['action']) ?></b>
          <?php if ((int)$a['level'] >= 1): ?><span class="badge b-muted">L<?= (int)$a['level'] ?> · <?= e(LEVELS[(int)$a['level']]['short']) ?></span><?php endif; ?>
          <div class="muted" style="font-size:.85rem"><?= e($a['actor_name']) ?> (<?= e(ROLES[$a['actor_role']] ?? $a['actor_role']) ?>) · <?= fmt_date($a['created_at'], true) ?> · <?= e($a['from_stage']) ?> → <?= e($a['to_stage']) ?></div>
          <?php if ($a['comment']): ?><div class="cm"><?= e($a['comment']) ?></div><?php endif; ?>
          <?php if ($ck): ?><div style="font-size:.8rem;margin-top:.3rem" class="muted">Checklist: <?= e(implode(' · ', array_map(fn($k) => '✓ ' . (REVIEW_CHECKLIST[$k] ?? $k), $ck))) ?></div><?php endif; ?>
        </li>
      <?php endforeach; ?>
      </ul>
      <?php if ($u['role'] !== 'faculty' || (int)$s['user_id'] === (int)$u['id']): ?>
      <form method="post" class="no-print" style="margin-top:.5rem">
        <?= csrf_field() ?>
        <label class="f"><span>Add a comment (does not change the status)</span><textarea name="comment" rows="2" required></textarea></label>
        <button class="btn sm" name="add_comment" value="1">💬 Add comment</button>
      </form>
      <?php endif; ?>
    </div>
  </div>

  <div>
    <?php if ($u['role'] !== 'faculty' || (int)$s['user_id'] === (int)$u['id']): $links = check_links($s); ?>
    <?php if (preg_match('~10\.\d{4,9}/\S+~', (string)$s['doi'])): ?>
    <div class="card" id="xref" data-doi="<?= e($s['doi']) ?>" data-title="<?= e($s['title']) ?>" data-venue="<?= e($s['venue']) ?>" data-year="<?= e(substr((string)$s['pub_date'], 0, 4)) ?>" data-issn="<?= e($data['issn'] ?? $data['isbn'] ?? '') ?>" data-authors="<?= e($s['authors']) ?>">
      <div class="card-h"><h2>🔬 Live DOI verification</h2><button class="btn sm" type="button" onclick="xrefVerify(document.getElementById('xref'))">Re-check</button></div>
      <div class="xout muted">Checking the DOI against Crossref…</div>
    </div>
    <?php endif; ?>
    <?php if ($links): ?>
    <div class="card"><h2>⚡ One-click checks</h2><div class="btns"><?php foreach ($links as $lab => $url): ?><a class="btn sm" href="<?= e($url) ?>" target="_blank" rel="noopener"><?= e($lab) ?> ↗</a><?php endforeach; ?></div></div>
    <?php endif; endif; ?>
    <?php if ($s['watch_flag']): ?><div class="card" style="border:2px solid var(--bad)"><h2>🚩 Watchlist match</h2><p style="margin:0"><?= e($s['watch_flag']) ?></p></div><?php endif; ?>
    <div class="card">
      <h2>Proof &amp; integrity</h2>
      <?php if ($s['proof_file']): ?>
        <p><a class="btn sm" href="download.php?id=<?= $s['id'] ?>">📎 <?= e($s['proof_name']) ?></a></p>
        <div class="chain">SHA-256 <?= e($s['proof_hash']) ?></div>
        <p style="margin:.5rem 0 0"><?= $fileOk === true ? '<span class="badge b-approved">✓ File unchanged since upload</span>' : ($fileOk === false ? '<span class="badge b-rejected">⚠ File changed after upload</span>' : '<span class="badge b-muted">File missing on server</span>') ?></p>
      <?php else: ?><p class="muted">No proof file.</p><?php endif; ?>
      <?php if ($s['proof_link']): ?><p>🔗 <a href="<?= e($s['proof_link']) ?>" target="_blank" rel="noopener">Proof link</a></p><?php endif; ?>
    </div>
    <div class="card">
      <h2>Audit-readiness <?= score_chip($score) ?></h2>
      <?php if ($notes): ?><ul style="margin:.3rem 0 0;padding-left:1.1rem"><?php foreach ($notes as $n): ?><li><?= e($n) ?></li><?php endforeach; ?></ul>
      <?php else: ?><p class="muted">Complete record — nothing missing.</p><?php endif; ?>
      <?php if ($s['dup_of']): ?><div class="alert bad" style="margin-top:.7rem"><b>Possible duplicate.</b> Same DOI or a very similar title exists as <?= e($s['dup_of']) ?>. Co-authors from ADYPU should be counted once in institutional metrics.</div><?php endif; ?>
    </div>
    <div class="card">
      <h2>Version history</h2>
      <?php $prevSnap = null; foreach ($versions as $v): $snap = json_decode($v['snapshot'], true); ?>
        <div style="margin-bottom:.7rem"><b>v<?= (int)$v['version'] ?></b> <small class="muted"><?= fmt_date($v['created_at'], true) ?></small>
        <?php if ($prevSnap):
            $a = json_decode($prevSnap['data'], true) ?: []; $b = json_decode($snap['data'], true) ?: [];
            $chg = [];
            foreach (array_unique(array_merge(array_keys($a), array_keys($b))) as $k) if (($a[$k] ?? '') !== ($b[$k] ?? '')) $chg[] = '<div class="diff"><small>' . e($t['fields'][$k][0] ?? $k) . ':</small> <del>' . e($a[$k] ?? '') . '</del> <ins>' . e($b[$k] ?? '') . '</ins></div>';
            foreach (['proof_hash' => 'Proof file', 'proof_link' => 'Proof link', 'sdgs' => 'SDGs', 'ay' => 'Academic year'] as $k => $lab) if (($prevSnap[$k] ?? '') !== ($snap[$k] ?? '')) $chg[] = '<div class="diff"><small>' . $lab . ' changed</small></div>';
            echo $chg ? implode('', $chg) : '<div class="muted" style="font-size:.85rem">No field changes</div>';
        else: echo '<div class="muted" style="font-size:.85rem">Original submission</div>'; endif; $prevSnap = $snap; ?>
        </div>
      <?php endforeach; ?>
    </div>
  </div>
</div>
<?php page_foot();
