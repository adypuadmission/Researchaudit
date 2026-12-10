<?php
require __DIR__ . '/inc/bootstrap.php';
$u = require_login();
$s = one('SELECT * FROM submissions WHERE id=?', [(int)($_GET['id'] ?? 0)]);
if (!$s || !can_view($u, $s) || !$s['proof_file']) { http_response_code(404); exit('Not found'); }
$pf = fetch_proof($s);
if (!$pf) { http_response_code(404); exit('File missing'); }
audit('PROOF_DOWNLOADED', 'submission', (int)$s['id'], ['ref' => $s['ref_no'], 'file' => $s['proof_name']]);
header('Content-Type: ' . $pf[1]);
header('Content-Disposition: inline; filename="' . preg_replace('/[^A-Za-z0-9._-]/', '_', $s['proof_name']) . '"');
header('Content-Length: ' . strlen($pf[0]));
echo $pf[0];
