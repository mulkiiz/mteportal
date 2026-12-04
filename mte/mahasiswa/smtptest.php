<?php
// Tes kirim email via mailer SIMONJU. Buka: /mte/mahasiswa/smtptest.php?to=alamat@tujuan
// HAPUS berkas ini setelah selesai.
require_once __DIR__ . '/../includes/portal_lib.php';
require_once __DIR__ . '/mailer.php';
header('Content-Type: text/plain; charset=utf-8');
header('Cache-Control: no-store');

echo "== Tes email Portal Mahasiswa MTE (via mailer SIMONJU) ==\n\n";
$path = mhs_simonju_mailer_path();
echo 'Path mailer : ' . ($path ?: '(tidak ditemukan)') . "\n";
echo 'Tersedia    : ' . (mhs_mail_available() ? 'ya' : 'tidak') . "\n\n";
if (!mhs_mail_available()) {
    echo "[GAGAL] Mailer SIMONJU tidak ditemukan.\n";
    exit;
}
$to = isset($_GET['to']) && trim((string) $_GET['to']) !== '' ? trim((string) $_GET['to']) : (defined('SMTP_FROM') ? SMTP_FROM : '');
if (!filter_var($to, FILTER_VALIDATE_EMAIL)) {
    echo "Tambahkan ?to=alamat@tujuan pada URL untuk mengirim tes.\n";
    exit;
}
echo "Mengirim tes ke: $to ...\n\n";
try {
    mhs_send_mail($to, 'Tes MTE', 'Tes Email Portal MTE', "Email tes dari Portal Mahasiswa MTE via mailer SIMONJU.\r\nBila Anda menerima ini, OTP sudah siap digunakan.");
    echo "[OK] Terkirim. Cek inbox (atau spam) $to.\n";
} catch (Throwable $e) {
    echo '[GAGAL] ' . $e->getMessage() . "\n";
}
