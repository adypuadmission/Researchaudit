<?php
require __DIR__ . '/inc/bootstrap.php';
require_once __DIR__ . '/inc/layout.php';
$u = require_role(['iqac', 'urd', 'admin']);
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    if (($_POST['act'] ?? '') === 'add') {
        $kind = in_array($_POST['kind'] ?? '', ['journal', 'publisher', 'issn'], true) ? $_POST['kind'] : 'journal';
        $val = trim($_POST['value'] ?? '');
        if ($val !== '') {
            $id = insert('watchlist', ['kind' => $kind, 'value' => mb_substr($val, 0, 250), 'reason' => trim($_POST['reason'] ?? ''), 'added_by' => $u['name'], 'active' => 1, 'created_at' => now()]);
            audit('WATCHLIST_ADDED', 'watchlist', $id, ['kind' => $kind, 'value' => $val, 'reason' => $_POST['reason'] ?? '']);
            // re-screen everything still open
            $n = 0;
            foreach (all("SELECT id, data FROM submissions WHERE status IN ('PENDING','RETURNED')") as $s) {
                $hit = watch_check_fresh(json_decode($s['data'], true) ?: []);
                update('submissions', ['watch_flag' => $hit], (int)$s['id']); if ($hit) $n++;
            }
            flash("Added. Re-screened all open submissions: $n now flagged.");
        }
    } elseif (($_POST['act'] ?? '') === 'toggle') {
        $w = one('SELECT * FROM watchlist WHERE id=?', [(int)$_POST['id']]);
        if ($w) { update('watchlist', ['active' => $w['active'] ? 0 : 1], (int)$w['id']); audit($w['active'] ? 'WATCHLIST_DISABLED' : 'WATCHLIST_ENABLED', 'watchlist', (int)$w['id'], ['value' => $w['value']]); flash('Updated.'); }
    }
    redirect('watchlist.php');
}
$rows = all('SELECT * FROM watchlist ORDER BY active DESC, id DESC');
$flagged = all("SELECT id, ref_no, title, watch_flag, status FROM submissions WHERE watch_flag IS NOT NULL AND watch_flag<>'' ORDER BY id DESC");
page_head('Journal & publisher watchlist');
?>
<div class="alert">🚩 Every new or resubmitted entry is screened automatically against this list (journal name, publisher, ISSN/ISBN). Matches get a red flag, lose 25 audit-readiness points and show a warning to every approver. Build it from UGC CARE omissions, cloned/hijacked journal alerts and your own IQAC findings.</div>
<div class="grid g32">
  <div class="card"><h2>Watchlist (<?= count($rows) ?>)</h2>
    <table><tr><th>Type</th><th>Value</th><th>Reason</th><th>Added</th><th></th></tr>
    <?php foreach ($rows as $w): ?><tr style="<?= $w['active'] ? '' : 'opacity:.45' ?>"><td><span class="badge b-muted"><?= e($w['kind']) ?></span></td><td><b><?= e($w['value']) ?></b></td><td><small><?= e($w['reason']) ?></small></td><td><small><?= e($w['added_by']) ?><br><?= fmt_date($w['created_at']) ?></small></td>
      <td><form method="post"><?= csrf_field() ?><input type="hidden" name="act" value="toggle"><input type="hidden" name="id" value="<?= $w['id'] ?>"><button class="btn sm"><?= $w['active'] ? 'Disable' : 'Enable' ?></button></form></td></tr><?php endforeach; ?>
    </table></div>
  <div class="card"><h2>Add entry</h2>
    <form method="post"><?= csrf_field() ?><input type="hidden" name="act" value="add">
      <label class="f"><span>Match on</span><select name="kind"><option value="journal">Journal / conference name (contains)</option><option value="publisher">Publisher (contains)</option><option value="issn">ISSN / ISBN (exact)</option></select></label>
      <label class="f"><span>Value</span><input name="value" required></label>
      <label class="f"><span>Reason / source</span><input name="reason" placeholder="e.g. Cloned journal alert, removed from UGC CARE"></label>
      <button class="btn primary">Add &amp; re-screen</button></form></div>
</div>
<div class="card"><h2>Currently flagged submissions (<?= count($flagged) ?>)</h2>
  <?php if (!$flagged): ?><p class="muted">None.</p><?php endif; ?>
  <table><?php foreach ($flagged as $s): ?><tr><td class="ref"><?= e($s['ref_no']) ?></td><td><a href="view.php?id=<?= $s['id'] ?>"><?= e($s['title']) ?></a></td><td><small><?= e($s['watch_flag']) ?></small></td><td><?= e($s['status']) ?></td></tr><?php endforeach; ?></table></div>
<?php page_foot();
