<?php
/* Outgoing email: Google Apps Script relay (default, free), Brevo API or SMTP.
   Every message is logged in the `outbox` table (audit-ready), whether it was sent or not. */

function mail_setting(string $k, string $default = ''): string
{
    $env = ['provider' => 'MAIL_PROVIDER', 'webhook_url' => 'MAIL_WEBHOOK_URL', 'secret' => 'MAIL_WEBHOOK_SECRET', 'from_name' => 'MAIL_FROM_NAME',
            'from_email' => 'MAIL_FROM', 'brevo_key' => 'BREVO_API_KEY', 'smtp_host' => 'SMTP_HOST', 'smtp_port' => 'SMTP_PORT',
            'smtp_user' => 'SMTP_USER', 'smtp_pass' => 'SMTP_PASS'][$k] ?? null;
    if ($env && ($v = getenv($env)) !== false && $v !== '') return $v;
    return meta_get('mail_' . $k) ?? $default;
}
function mail_secret(): string
{
    $s = mail_setting('secret');
    if ($s === '') { $s = bin2hex(random_bytes(20)); meta_set('mail_secret', $s); }
    return $s;
}
function mail_ready(): bool
{
    return match (mail_setting('provider', 'none')) {
        'appsscript' => mail_setting('webhook_url') !== '',
        'brevo' => mail_setting('brevo_key') !== '' && mail_setting('from_email') !== '',
        'smtp' => mail_setting('smtp_host') !== '',
        default => false,
    };
}
function portal_url(string $path = ''): string
{
    $b = getenv('PUBLIC_URL') ?: (meta_get('public_url') ?: base_url());
    return rtrim($b, '/') . '/' . ltrim($path, '/');
}

/* Branded HTML layout (crimson header, ADYPU logo). */
function mail_layout(string $heading, string $bodyHtml, string $ctaText = '', string $ctaUrl = ''): string
{
    global $CFG;
    $logo = e(portal_url('assets/img/logo.png'));
    $cta = $ctaText ? '<p style="margin:26px 0 8px"><a href="' . e($ctaUrl) . '" style="background:#b8182a;color:#fff;text-decoration:none;padding:12px 22px;border-radius:10px;font-weight:600;display:inline-block">' . e($ctaText) . '</a></p>' : '';
    return '<!doctype html><html><body style="margin:0;background:#e9edf3;font-family:Segoe UI,Arial,sans-serif;color:#1d2433">'
        . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#e9edf3;padding:24px 0"><tr><td align="center">'
        . '<table role="presentation" width="600" cellpadding="0" cellspacing="0" style="max-width:600px;width:100%;background:#fff;border-radius:14px;overflow:hidden;border:1px solid #dde3ec">'
        . '<tr><td style="background:linear-gradient(135deg,#c21b27,#99151f);background-color:#b8182a;padding:18px 26px"><table width="100%"><tr>'
        . '<td><span style="display:inline-block;background:#fff;border-radius:10px;padding:6px 10px"><img src="' . $logo . '" alt="ADYPU" height="34" style="display:block"></span></td>'
        . '<td align="right" style="color:#fff;font-family:Georgia,serif;font-size:17px;font-weight:700">Research Audit</td></tr></table></td></tr>'
        . '<tr><td style="padding:28px 30px 8px"><h1 style="margin:0 0 14px;font-family:Georgia,serif;font-size:22px;color:#99151f">' . e($heading) . '</h1>'
        . '<div style="font-size:15px;line-height:1.6">' . $bodyHtml . '</div>' . $cta . '</td></tr>'
        . '<tr><td style="padding:18px 30px 26px;font-size:12px;color:#6b7385;border-top:1px solid #eef1f5">' . e($CFG['university']) . ' · Research Approval &amp; Audit System<br>This is an automated message. Please do not share your password with anyone.</td></tr>'
        . '</table></td></tr></table></body></html>';
}

/** Queue + send one email. Returns [ok(bool), error(string)]. */
function send_mail(string $to, string $subject, string $html, ?int $userId = null): array
{
    $provider = mail_setting('provider', 'none');
    $id = insert('outbox', ['to_email' => mb_substr($to, 0, 190), 'subject' => mb_substr($subject, 0, 250), 'body' => $html, 'status' => 'queued',
        'provider' => $provider, 'user_id' => $userId, 'created_at' => now()]);
    if (!mail_ready()) {
        update('outbox', ['status' => 'not_sent', 'error' => 'Email delivery is not configured yet'], $id);
        return [false, 'Email delivery is not configured yet'];
    }
    try {
        $fromName = mail_setting('from_name', 'ADYPU Research Audit');
        switch ($provider) {
            case 'appsscript':
                [$code, $body] = http_post_json(mail_setting('webhook_url'), ['secret' => mail_secret(), 'to' => $to, 'subject' => $subject, 'html' => $html, 'name' => $fromName]);
                $j = json_decode((string)$body, true);
                if (!is_array($j) || empty($j['ok'])) throw new RuntimeException('Apps Script: ' . ($j['error'] ?? ('HTTP ' . $code . ' ' . mb_substr(strip_tags((string)$body), 0, 160))));
                break;
            case 'brevo':
                [$code, $body] = http_post_json('https://api.brevo.com/v3/smtp/email', ['sender' => ['name' => $fromName, 'email' => mail_setting('from_email')],
                    'to' => [['email' => $to]], 'subject' => $subject, 'htmlContent' => $html], ['api-key: ' . mail_setting('brevo_key')]);
                if ($code < 200 || $code >= 300) throw new RuntimeException('Brevo HTTP ' . $code . ': ' . mb_substr((string)$body, 0, 200));
                break;
            case 'smtp':
                smtp_send($to, $subject, $html, $fromName);
                break;
        }
        update('outbox', ['status' => 'sent', 'sent_at' => now()], $id);
        return [true, ''];
    } catch (Throwable $e) {
        update('outbox', ['status' => 'failed', 'error' => mb_substr($e->getMessage(), 0, 500)], $id);
        return [false, $e->getMessage()];
    }
}

function http_post_json(string $url, array $data, array $headers = []): array
{
    $json = json_encode($data, JSON_UNESCAPED_UNICODE);
    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => $json, CURLOPT_RETURNTRANSFER => true, CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_MAXREDIRS => 5, CURLOPT_TIMEOUT => 25, CURLOPT_HTTPHEADER => array_merge(['Content-Type: application/json', 'Accept: application/json'], $headers)]);
        $body = curl_exec($ch);
        if ($body === false) { $err = curl_error($ch); curl_close($ch); throw new RuntimeException('Network error: ' . $err); }
        $code = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE); curl_close($ch);
        return [$code, $body];
    }
    $ctx = stream_context_create(['http' => ['method' => 'POST', 'header' => implode("\r\n", array_merge(['Content-Type: application/json'], $headers)), 'content' => $json, 'timeout' => 25, 'ignore_errors' => true]]);
    $body = @file_get_contents($url, false, $ctx);
    $code = isset($http_response_header[0]) && preg_match('/\s(\d{3})\s/', $http_response_header[0], $m) ? (int)$m[1] : 0;
    if ($body === false) throw new RuntimeException('Network error');
    return [$code, $body];
}

/* Minimal SMTP client (STARTTLS on 587 or SSL on 465). Not usable on hosts that block SMTP ports (e.g. Render free). */
function smtp_send(string $to, string $subject, string $html, string $fromName): void
{
    $host = mail_setting('smtp_host'); $port = (int)mail_setting('smtp_port', '587');
    $user = mail_setting('smtp_user'); $pass = mail_setting('smtp_pass'); $from = mail_setting('from_email', $user);
    $fp = @stream_socket_client(($port === 465 ? 'ssl://' : 'tcp://') . "$host:$port", $errno, $errstr, 15);
    if (!$fp) throw new RuntimeException("SMTP connect failed: $errstr");
    $read = function () use ($fp) { $d = ''; while (($l = fgets($fp, 515)) !== false) { $d .= $l; if (isset($l[3]) && $l[3] === ' ') break; } return $d; };
    $cmd = function (string $c, array $ok) use ($fp, $read) { fwrite($fp, $c . "\r\n"); $r = $read(); if (!in_array((int)substr($r, 0, 3), $ok, true)) throw new RuntimeException('SMTP: ' . trim($r)); return $r; };
    $read(); $cmd('EHLO adypu-research', [250]);
    if ($port !== 465) { $cmd('STARTTLS', [220]); stream_socket_enable_crypto($fp, true, STREAM_CRYPTO_METHOD_TLS_CLIENT); $cmd('EHLO adypu-research', [250]); }
    if ($user !== '') { $cmd('AUTH LOGIN', [334]); $cmd(base64_encode($user), [334]); $cmd(base64_encode($pass), [235]); }
    $cmd("MAIL FROM:<$from>", [250]); $cmd("RCPT TO:<$to>", [250, 251]); $cmd('DATA', [354]);
    $msg = 'From: =?UTF-8?B?' . base64_encode($fromName) . "?= <$from>\r\nTo: <$to>\r\nSubject: =?UTF-8?B?" . base64_encode($subject) . "?=\r\nMIME-Version: 1.0\r\nContent-Type: text/html; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\nDate: " . date('r') . "\r\n\r\n" . chunk_split(base64_encode($html));
    $cmd($msg . "\r\n.", [250]); $cmd('QUIT', [221]); fclose($fp);
}

/* ------------------------------------------------------------------ account emails */
function temp_password(): string
{
    $a = 'ABCDEFGHJKMNPQRSTUVWXYZ'; $d = '23456789'; $p = '';
    for ($i = 0; $i < 4; $i++) $p .= $a[random_int(0, strlen($a) - 1)];
    $p .= '-';
    for ($i = 0; $i < 4; $i++) $p .= $d[random_int(0, strlen($d) - 1)];
    return 'Adypu-' . $p;      // e.g. Adypu-KQMT-4829
}
/** Issue a one-time password for a user (forces change on first sign-in) and email it. Returns [tempPw, mailOk, mailErr]. */
function issue_temp_password(array $user, bool $isNew): array
{
    $pw = temp_password();
    update('users', ['password_hash' => password_hash($pw, PASSWORD_DEFAULT), 'must_change_pw' => 1, 'temp_pw_expires' => date('Y-m-d H:i:s', time() + 7 * 86400)], (int)$user['id']);
    $role = ROLES[$user['role']] ?? $user['role'];
    $sch = $user['school_id'] ? (school((int)$user['school_id'])['name'] ?? '') : 'University level';
    $body = '<p>Dear ' . e($user['name']) . ',</p>'
        . ($isNew ? '<p>Your account on the <b>ADYPU Research Audit</b> portal has been created. You can now record publications, patents, copyrights, funded projects, consultancy and other research outputs, and track their approval.</p>'
                  : '<p>A new one-time password has been issued for your <b>ADYPU Research Audit</b> account.</p>')
        . '<table cellpadding="8" style="background:#f6f7fa;border:1px solid #e3e7ee;border-radius:10px;margin:14px 0;font-size:15px">'
        . '<tr><td style="color:#6b7385">Portal</td><td><a href="' . e(portal_url()) . '">' . e(portal_url()) . '</a></td></tr>'
        . '<tr><td style="color:#6b7385">Login (email)</td><td><b>' . e($user['email']) . '</b>' . ($user['erp_id'] ? ' &nbsp;or ERP ID <b>' . e($user['erp_id']) . '</b>' : '') . '</td></tr>'
        . '<tr><td style="color:#6b7385">One-time password</td><td><b style="font-family:Consolas,monospace;font-size:17px;letter-spacing:1px;color:#99151f">' . e($pw) . '</b></td></tr>'
        . '<tr><td style="color:#6b7385">Role</td><td>' . e($role) . ' · ' . e($sch) . '</td></tr></table>'
        . '<p>For your security this password works <b>once</b>: you will be asked to set your own password as soon as you sign in. It expires in 7 days.</p>';
    [$ok, $err] = send_mail($user['email'], $isNew ? 'Your ADYPU Research Audit login details' : 'Your new one-time password – ADYPU Research Audit',
        mail_layout($isNew ? 'Welcome to ADYPU Research Audit' : 'Your new one-time password', $body, 'Sign in now', portal_url('login.php')), (int)$user['id']);
    audit($isNew ? 'ACCOUNT_CREDENTIALS_ISSUED' : 'PASSWORD_RESET_BY_ADMIN', 'user', (int)$user['id'], ['email' => $user['email'], 'emailed' => $ok, 'mail_error' => $ok ? null : $err]);
    return [$pw, $ok, $err];
}
