<?php
require __DIR__ . '/inc/bootstrap.php';
$u = require_login();
$s = one('SELECT * FROM submissions WHERE id=?', [(int)($_GET['id'] ?? 0)]);
if (!$s || !can_view($u, $s) || !$s['proof_file']) { http_response_code(404); exit('Not found'); }
$path = $CFG['upload_dir'] . '/' . basename($s['proof_file']);
if (!is_file($path)) { http_response_code(404); exit('File missing'); }
audit('PROOF_DOWNLOADED', 'submission', (int)$s['id'], ['ref' => $s['ref_no'], 'file' => $s['proof_name']]);
$mime = (new finfo(FILEINFO_MIME_TYPE))->file($path);
header('Content-Type: ' . $mime);
header('Content-Disposition: inline; filename="' . preg_replace('/[^A-Za-z0-9._-]/', '_', $s['proof_name']) . '"');
header('Content-Length: ' . filesize($path));
readfile($path);
