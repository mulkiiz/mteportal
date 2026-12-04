<?php
// Pengiriman email OTP mahasiswa MTE menumpang mailer SIMONJU yang sudah berfungsi
// (SSL/465) beserta konfigurasinya, agar email sampai ke inbox seperti SIMONJU.
// Tidak menyalin kredensial maupun menulis ulang logika TLS — cukup memakai yang sudah ada.

function mhs_simonju_mailer_path(): ?string
{
    // .../htdocs/mte/mahasiswa  ->  .../htdocs/simonju/includes/mailer.php
    $p = dirname(__DIR__, 2) . '/simonju/includes/mailer.php';
    return is_file($p) ? $p : null;
}

function mhs_mail_available(): bool
{
    $p = mhs_simonju_mailer_path();
    if (!$p) {
        return false;
    }
    require_once $p; // memuat juga config.smtp.php (konstanta SMTP_*)
    return function_exists('send_smtp_mail');
}

function mhs_send_mail(string $to, string $toName, string $subject, string $body): void
{
    $p = mhs_simonju_mailer_path();
    if (!$p) {
        throw new RuntimeException('Mailer SIMONJU tidak ditemukan (htdocs/simonju/includes/mailer.php).');
    }
    require_once $p;
    if (!function_exists('send_smtp_mail')) {
        throw new RuntimeException('Fungsi send_smtp_mail tidak tersedia pada mailer SIMONJU.');
    }
    $res = send_smtp_mail($to, $toName, $subject, $body, false);
    $ok = is_array($res) ? !empty($res[0]) : (bool) $res;
    if (!$ok) {
        $msg = (is_array($res) && isset($res[1])) ? (string) $res[1] : 'Gagal mengirim email.';
        throw new RuntimeException($msg);
    }
}

function mte_mhs_send_otp(string $email, string $nama, string $otp): void
{
    $subject = 'Kode OTP Login Portal Komisi Tesis MTE';
    $body = "Yth. {$nama},\n\n"
        . "Kode OTP Anda untuk login ke Portal Komisi Tesis MTE UNSOED:\n\n"
        . "    {$otp}\n\n"
        . "Kode ini berlaku selama 10 menit.\n"
        . "Jika Anda tidak meminta kode ini, abaikan email ini.\n\n"
        . "— Portal Komisi Tesis MTE UNSOED";
    mhs_send_mail($email, $nama, $subject, $body);
}
