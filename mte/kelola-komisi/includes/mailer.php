<?php
if (!defined('SMTP_HOST')) {
    require_once __DIR__ . '/../config/smtp.php';
}

/**
 * Kirim email melalui SMTP SSL (port 465) dengan verifikasi CA dari cacert.pem.
 *
 * @return array{0: bool, 1: string}
 */
function send_smtp_mail(string $to, string $toName, string $subject, string $body, bool $isHtml = false): array
{
    $host     = SMTP_HOST;
    $port     = SMTP_PORT;
    $username = SMTP_USER;
    $password = SMTP_PASS;
    $from     = SMTP_FROM;
    $fromName = SMTP_FROM_NAME;

    $caFile = __DIR__ . '/cacert.pem';
    $sslOpts = is_file($caFile)
        ? [
            'verify_peer'      => true,
            'verify_peer_name' => true,
            'cafile'           => $caFile,
        ]
        : [
            'verify_peer'       => false,
            'verify_peer_name'  => false,
            'allow_self_signed' => true,
        ];

    $ctx = stream_context_create(['ssl' => $sslOpts]);
    $sock = @stream_socket_client(
        "ssl://{$host}:{$port}",
        $errno,
        $errstr,
        30,
        STREAM_CLIENT_CONNECT,
        $ctx
    );
    if (!$sock) {
        return [false, "Gagal koneksi SMTP ({$host}:{$port}): {$errstr} ({$errno})"];
    }

    stream_set_timeout($sock, 15);

    $read = function () use ($sock): string {
        $out = '';
        while (($line = fgets($sock, 512)) !== false) {
            $out = $line;
            if (strlen($line) >= 4 && $line[3] === ' ') {
                break;
            }
        }
        return $out;
    };

    $cmd = function (string $c) use ($sock, $read): string {
        fwrite($sock, $c . "\r\n");
        return $read();
    };

    $greeting = $read();
    if (substr($greeting, 0, 3) !== '220') {
        fclose($sock);
        return [false, "SMTP greeting error: {$greeting}"];
    }

    $ehlo = $cmd('EHLO localhost');
    while (strlen($ehlo) >= 4 && $ehlo[3] === '-') {
        $ehlo = $read();
    }
    if (substr($ehlo, 0, 3) !== '250') {
        fclose($sock);
        return [false, "EHLO gagal: {$ehlo}"];
    }

    $cmd('AUTH LOGIN');
    $cmd(base64_encode($username));
    $auth = $cmd(base64_encode($password));
    if (substr($auth, 0, 3) !== '235') {
        fclose($sock);
        return [false, "AUTH SMTP gagal: {$auth}"];
    }

    $cmd("MAIL FROM:<{$from}>");
    $rcpt = $cmd("RCPT TO:<{$to}>");
    if (substr($rcpt, 0, 3) !== '250') {
        fclose($sock);
        return [false, "RCPT gagal untuk {$to}: {$rcpt}"];
    }

    $dataPrompt = $cmd('DATA');
    if (substr($dataPrompt, 0, 3) !== '354') {
        fclose($sock);
        return [false, "DATA gagal: {$dataPrompt}"];
    }

    $encFrom    = '=?UTF-8?B?' . base64_encode($fromName) . '?=';
    $encTo      = '=?UTF-8?B?' . base64_encode($toName)   . '?=';
    $encSubject = '=?UTF-8?B?' . base64_encode($subject)  . '?=';
    $date       = date('r');

    $msg  = "Date: {$date}\r\n";
    $msg .= "From: {$encFrom} <{$from}>\r\n";
    $msg .= "To: {$encTo} <{$to}>\r\n";
    $msg .= "Subject: {$encSubject}\r\n";
    $msg .= "MIME-Version: 1.0\r\n";

    if ($isHtml) {
        $boundary = 'bnd_' . bin2hex(random_bytes(8));
        $plain = trim(html_entity_decode(
            strip_tags(preg_replace('/<br\s*\/?>/i', "\n", $body)),
            ENT_QUOTES | ENT_HTML5,
            'UTF-8'
        ));
        $msg .= "Content-Type: multipart/alternative; boundary=\"{$boundary}\"\r\n\r\n";
        $msg .= "--{$boundary}\r\n";
        $msg .= "Content-Type: text/plain; charset=UTF-8\r\n";
        $msg .= "Content-Transfer-Encoding: base64\r\n\r\n";
        $msg .= chunk_split(base64_encode($plain)) . "\r\n";
        $msg .= "--{$boundary}\r\n";
        $msg .= "Content-Type: text/html; charset=UTF-8\r\n";
        $msg .= "Content-Transfer-Encoding: base64\r\n\r\n";
        $msg .= chunk_split(base64_encode($body)) . "\r\n";
        $msg .= "--{$boundary}--\r\n";
    } else {
        $msg .= "Content-Type: text/plain; charset=UTF-8\r\n";
        $msg .= "Content-Transfer-Encoding: base64\r\n\r\n";
        $msg .= chunk_split(base64_encode($body));
    }

    fwrite($sock, $msg . "\r\n.\r\n");
    $sendResp = $read();

    $cmd('QUIT');
    fclose($sock);

    if (substr($sendResp, 0, 3) !== '250') {
        return [false, "Pengiriman email gagal: {$sendResp}"];
    }
    return [true, "Email berhasil dikirim ke {$to}."];
}

function send_otp_email(string $to, string $nama, string $otp): array
{
    $safeNama = htmlspecialchars($nama, ENT_QUOTES, 'UTF-8');
    $safeOtp  = htmlspecialchars($otp, ENT_QUOTES, 'UTF-8');
    $subject  = 'Kode OTP Masuk - Portal Tesis MTE Unsoed';
    $html = "<div style=\"font-family:Inter,'Segoe UI',Arial,sans-serif;max-width:480px;margin:0 auto;padding:24px;border:1px solid #dfe5f0;border-radius:12px;\">"
          . "<h3 style=\"margin:0 0 12px;color:#172c35;\">Verifikasi Masuk Portal Tesis MTE</h3>"
          . "<p style=\"margin:0 0 12px;color:#334f54;font-size:14px;\">Halo <strong>{$safeNama}</strong>,</p>"
          . "<p style=\"margin:0 0 16px;color:#334f54;font-size:14px;\">Gunakan kode OTP berikut untuk menyelesaikan login Anda (berlaku 10 menit):</p>"
          . "<div style=\"padding:14px 18px;background:#eaf1ff;border:1px solid #bfdbfe;border-radius:8px;text-align:center;font-size:26px;font-weight:800;letter-spacing:6px;color:#1d4ed8;\">{$safeOtp}</div>"
          . "<p style=\"margin:16px 0 0;color:#718186;font-size:12px;\">Jika Anda tidak merasa mencoba masuk, abaikan email ini.</p>"
          . "</div>";
    return send_smtp_mail($to, $nama, $subject, $html, true);
}
