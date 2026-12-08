<?php
/**
 * Sends email through the SMTP server set in Admin → Site Settings → Email (no library needed),
 * or PHP mail() when no SMTP server is set. Secrets (SMTP password) live in cms_settings as secret_* keys,
 * which are never written to the public cache.
 */
if (!defined('SPH_APP')) { http_response_code(404); exit; }
require_once __DIR__ . '/site.php'; // SPH_SITE_URL

function sph_db_setting(string $k, string $default = ''): string
{
    $v = q('SELECT v FROM cms_settings WHERE k = ?', [$k])->fetchColumn();
    return $v === false || $v === null || $v === '' ? $default : (string)$v;
}

/** Send an email. Returns [true, ''] or [false, 'reason']. */
function sph_mail(string $to, string $subject, string $html, string $text = ''): array
{
    if (!filter_var($to, FILTER_VALIDATE_EMAIL)) return [false, 'Invalid recipient'];
    $fromEmail = sph_db_setting('mail_from', defined('MAIL_FROM') ? MAIL_FROM : 'no-reply@' . preg_replace('/^www\./', '', parse_url(SPH_SITE_URL, PHP_URL_HOST) ?: 'localhost'));
    $fromName = sph_db_setting('mail_from_name', defined('SITE_NAME') ? SITE_NAME : 'Smart Prediction Hub');
    $text = $text !== '' ? $text : trim(html_entity_decode(strip_tags(preg_replace(['~<br\s*/?>~i', '~</p>~i', '~<a [^>]*href="([^"]+)"[^>]*>(.*?)</a>~i'], ["\n", "\n\n", '$2 ($1)'], $html)), ENT_QUOTES));
    $boundary = 'b' . bin2hex(random_bytes(12));
    $encSubject = '=?UTF-8?B?' . base64_encode($subject) . '?=';
    $encName = '=?UTF-8?B?' . base64_encode($fromName) . '?=';
    $headers = [
        'Date: ' . date('r'),
        'From: ' . $encName . ' <' . $fromEmail . '>',
        'Reply-To: ' . (sph_db_setting('contact_email') ?: $fromEmail),
        'Message-ID: <' . bin2hex(random_bytes(10)) . '@' . (explode('@', $fromEmail)[1] ?? 'localhost') . '>',
        'MIME-Version: 1.0',
        'Content-Type: multipart/alternative; boundary="' . $boundary . '"',
    ];
    $body = "--$boundary\r\nContent-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n" . chunk_split(base64_encode($text))
        . "--$boundary\r\nContent-Type: text/html; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n" . chunk_split(base64_encode($html))
        . "--$boundary--\r\n";

    $host = sph_db_setting('smtp_host');
    if ($host === '') {
        $ok = @mail($to, $encSubject, $body, implode("\r\n", $headers), '-f' . $fromEmail);
        return $ok ? [true, ''] : [false, 'PHP mail() failed — set up SMTP in Site Settings → Email'];
    }
    try {
        sph_smtp_send($host, (int)sph_db_setting('smtp_port', '587'), sph_db_setting('smtp_secure', 'tls'), sph_db_setting('smtp_user'),
            sph_db_setting('secret_smtp_pass'), $fromEmail, $to, array_merge(['To: <' . $to . '>', 'Subject: ' . $encSubject], $headers), $body);
        return [true, ''];
    } catch (Throwable $e) {
        error_log('sph_mail: ' . $e->getMessage());
        return [false, $e->getMessage()];
    }
}

/** Minimal SMTP client: SSL (465) or STARTTLS (587), AUTH LOGIN. Throws on any error. */
function sph_smtp_send(string $host, int $port, string $secure, string $user, string $pass, string $from, string $to, array $headers, string $body): void
{
    $remote = ($secure === 'ssl' ? 'ssl://' : 'tcp://') . $host . ':' . $port;
    $ctx = stream_context_create(['ssl' => ['verify_peer' => true, 'verify_peer_name' => true, 'SNI_enabled' => true, 'peer_name' => $host]]);
    $fp = @stream_socket_client($remote, $errno, $errstr, 15, STREAM_CLIENT_CONNECT, $ctx);
    if (!$fp) throw new RuntimeException("Cannot connect to $host:$port ($errstr)");
    stream_set_timeout($fp, 20);
    $read = function () use ($fp): string {
        $data = '';
        while (($line = fgets($fp, 1024)) !== false) {
            $data .= $line;
            if (strlen($line) < 4 || $line[3] === ' ') break;
        }
        return $data;
    };
    $cmd = function (string $c, array $okCodes) use ($fp, $read): string {
        if ($c !== '') fwrite($fp, $c . "\r\n");
        $r = $read();
        if (!in_array((int)substr($r, 0, 3), $okCodes, true)) {
            $shown = str_starts_with($c, 'AUTH') || preg_match('/^[A-Za-z0-9+\/=]{8,}$/', $c) ? '[credentials]' : $c;
            throw new RuntimeException('SMTP error after ' . ($shown ?: 'connect') . ': ' . trim($r));
        }
        return $r;
    };
    $ehloHost = parse_url(SPH_SITE_URL, PHP_URL_HOST) ?: 'localhost';
    $cmd('', [220]);
    $ehlo = $cmd('EHLO ' . $ehloHost, [250]);
    if ($secure === 'tls') {
        $cmd('STARTTLS', [220]);
        if (!stream_socket_enable_crypto($fp, true, STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT | STREAM_CRYPTO_METHOD_TLSv1_3_CLIENT)) throw new RuntimeException('STARTTLS failed');
        $ehlo = $cmd('EHLO ' . $ehloHost, [250]);
    }
    if ($user !== '') {
        $cmd('AUTH LOGIN', [334]);
        $cmd(base64_encode($user), [334]);
        $cmd(base64_encode($pass), [235]);
    }
    $cmd('MAIL FROM:<' . $from . '>', [250]);
    $cmd('RCPT TO:<' . $to . '>', [250, 251]);
    $cmd('DATA', [354]);
    $msg = implode("\r\n", $headers) . "\r\n\r\n" . preg_replace('/^\./m', '..', $body);
    fwrite($fp, $msg . "\r\n.\r\n");
    $cmd('', [250]);
    @fwrite($fp, "QUIT\r\n");
    fclose($fp);
}

/** Branded HTML email wrapper. */
function sph_mail_layout(string $heading, string $bodyHtml, ?string $buttonUrl = null, string $buttonText = ''): string
{
    $site = htmlspecialchars(defined('SITE_NAME') ? SITE_NAME : 'Smart Prediction Hub', ENT_QUOTES);
    $btn = $buttonUrl ? '<p style="margin:28px 0"><a href="' . htmlspecialchars($buttonUrl, ENT_QUOTES) . '" style="background:#6D4AFF;color:#fff;text-decoration:none;padding:13px 26px;border-radius:10px;font-weight:600;display:inline-block">'
        . htmlspecialchars($buttonText, ENT_QUOTES) . '</a></p><p style="font-size:12px;color:#6b7280">If the button does not work, copy this link into your browser:<br><span style="word-break:break-all">'
        . htmlspecialchars($buttonUrl, ENT_QUOTES) . '</span></p>' : '';
    return '<!doctype html><html><body style="margin:0;background:#f4f3fb;font-family:Arial,Helvetica,sans-serif">'
        . '<div style="max-width:560px;margin:0 auto;padding:28px 16px"><div style="background:#0F0C29;color:#fff;border-radius:16px 16px 0 0;padding:20px 26px;font-size:18px;font-weight:700">' . $site . '</div>'
        . '<div style="background:#fff;border-radius:0 0 16px 16px;padding:26px;color:#111827;font-size:15px;line-height:1.6"><h1 style="font-size:21px;margin:0 0 12px">' . htmlspecialchars($heading, ENT_QUOTES) . '</h1>'
        . $bodyHtml . $btn . '</div><p style="text-align:center;font-size:12px;color:#9ca3af;margin-top:16px">' . $site . ' · You get this email because of an action on your account.</p></div></body></html>';
}
