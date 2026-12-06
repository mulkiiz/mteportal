<?php
declare(strict_types=1);

if (!defined('MTE_PORTAL_ROUTED')) {
    http_response_code(404);
    exit;
}

require_once dirname(__DIR__) . '/kelola-ttd/ttd_lib.php';
date_default_timezone_set('Asia/Jakarta');
header('Content-Type: text/html; charset=UTF-8');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: same-origin-when-cross-origin');
header('Cache-Control: no-store');

$fatal = '';
$error = '';
$flash = null;
mte_portal_session_start();
if (!empty($_SESSION['mte_ttd_pub_flash']) && is_array($_SESSION['mte_ttd_pub_flash'])) {
    $flash = $_SESSION['mte_ttd_pub_flash'];
    unset($_SESSION['mte_ttd_pub_flash']);
}

try {
    mte_ttd_bootstrap();
} catch (Throwable $e) {
    error_log('[MTE TTD Public] ' . $e->getMessage());
    $fatal = 'Layanan verifikasi TTD digital sedang tidak dapat diakses.';
}

$basePortal = mte_portal_base_path();
$ttdRootUrl = $basePortal . '/ttd/';
$logoUrl = $basePortal . '/kelola-komisi/public/assets/logo_unsoed.png';

// 1. Public QR PNG endpoint (used on verification checklist page — public, no login required)
if ($fatal === '' && isset($_GET['qr_kode']) && is_string($_GET['qr_kode'])) {
    $doc = mte_ttd_get_dokumen_by_kode($_GET['qr_kode']);
    if (!$doc) {
        http_response_code(404);
        exit('Kode tidak ditemukan.');
    }
    $png = MteQrCode::toPngBinary(mte_ttd_verify_url((string) $doc['kode_verifikasi']), 8, 2, mte_ttd_logo_path());
    header('Content-Type: image/png');
    header('Content-Length: ' . strlen($png));
    echo $png;
    exit;
}

// 2. Public Final PDF download / inline preview from verification page (public, no login required)
if ($fatal === '' && isset($_GET['dl_final']) && is_string($_GET['dl_final'])) {
    $doc = mte_ttd_get_dokumen_by_kode($_GET['dl_final']);
    if (!$doc || empty($doc['file_final_simpan'])) {
        http_response_code(404);
        exit('Dokumen final belum tersedia untuk diunduh.');
    }
    $inline = !empty($_GET['inline']);
    mte_ttd_stream_pdf(mte_ttd_final_path((string) $doc['file_final_simpan']), (string) $doc['file_final_asli'], $inline);
}

$auth = $fatal === '' ? mte_ttd_current_auth() : null;
$portalAdmin = $fatal === '' ? mte_portal_current_user() : null;

$verifyCode = isset($_GET['v']) && is_string($_GET['v']) ? trim($_GET['v']) : '';
$signToken = isset($_GET['token']) && is_string($_GET['token']) ? trim($_GET['token']) : '';

// Shortcut logout for TTD portal (preserves /admin session if used for switching to signer login)
if ($fatal === '' && isset($_GET['logout'])) {
    unset($_SESSION['mte_ttd_auth_email'], $_SESSION['mte_ttd_pending_otp']);
    $_SESSION['mte_ttd_logged_out'] = true;
    header('Location: ' . $ttdRootUrl, true, 303);
    exit;
}

// Entry from Dashboard Admin: no extra login required when Portal Admin session is active
if ($fatal === '' && (($_GET['from'] ?? '') === 'admin')) {
    if ($portalAdmin) {
        unset($_SESSION['mte_ttd_logged_out'], $_SESSION['mte_ttd_auth_email'], $_SESSION['mte_ttd_pending_otp']);
        header('Location: ' . $ttdRootUrl, true, 303);
        exit;
    }
    header('Location: ' . $basePortal . '/masuk?lanjut=ttd', true, 303);
    exit;
}

// 3. Signer PDF preview/download — requires authenticated signer (or portal admin)
if ($fatal === '' && isset($_GET['dl_token']) && is_string($_GET['dl_token'])) {
    if (!$auth && !$portalAdmin) {
        http_response_code(401);
        exit('Silakan masuk terlebih dahulu.');
    }
    $ctx = mte_ttd_get_step_by_token($_GET['dl_token']);
    if (!$ctx) {
        http_response_code(404);
        exit('Tautan penandatangan tidak valid.');
    }
    $doc = $ctx['dokumen'];
    $inline = !empty($_GET['inline']);
    if (!empty($doc['file_final_simpan']) && $doc['status'] === 'selesai') {
        mte_ttd_stream_pdf(mte_ttd_final_path((string) $doc['file_final_simpan']), (string) $doc['file_final_asli'], $inline);
    }
    mte_ttd_stream_pdf(mte_ttd_master_path((string) $doc['file_master_simpan']), (string) $doc['file_master_asli'], $inline);
}

// Admin Kelola-TTD mode served directly at /ttd/ when Portal Admin is active and not logged out of TTD
if (
    $fatal === ''
    && $verifyCode === ''
    && $signToken === ''
    && $portalAdmin
    && empty($_SESSION['mte_ttd_logged_out'])
    && !$auth
    && empty($_SESSION['mte_ttd_pending_otp'])
) {
    require dirname(__DIR__) . '/kelola-ttd/index.php';
    exit;
}

// 4. Handle POST actions (password + OTP login, password change, logout, or signing decision)
if ($fatal === '' && ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    try {
        mte_portal_require_csrf();
        $aksi = (string) ($_POST['aksi'] ?? $_POST['action'] ?? '');

        if ($aksi === 'cancel_otp') {
            unset($_SESSION['mte_ttd_pending_otp']);
            header('Location: ' . $ttdRootUrl . ($signToken !== '' ? '?token=' . rawurlencode($signToken) : ''), true, 303);
            exit;
        } elseif ($aksi === 'login_password') {
            $emailInput = strtolower(trim((string) ($_POST['email'] ?? '')));
            $passwordInput = (string) ($_POST['password'] ?? '');
            $postToken = trim((string) ($_POST['lanjut_token'] ?? ''));

            // Step 1: Verify registered email AND password first BEFORE sending OTP
            $authorized = mte_ttd_verify_login_password($emailInput, $passwordInput);

            // Step 2: Generate & send 6-digit OTP to the verified registered email
            $otp = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
            [$ok, $mailMsg] = mte_ttd_send_login_otp($authorized['email'], $authorized['nama'], $otp);
            if (!$ok) {
                throw new RuntimeException('Gagal mengirim kode OTP ke ' . $authorized['email'] . ': ' . $mailMsg);
            }

            $_SESSION['mte_ttd_pending_otp'] = [
                'email' => $authorized['email'],
                'nama' => $authorized['nama'],
                'otp_hash' => password_hash($otp, PASSWORD_DEFAULT),
                'expires_at' => time() + 600,
                'lanjut_token' => ($postToken !== '' && preg_match('/^[A-Fa-f0-9]{20,64}$/', $postToken)) ? $postToken : '',
            ];
            $flash = ['success', 'Kode OTP 6 digit telah dikirim ke ' . $authorized['email'] . '.'];
        } elseif ($aksi === 'resend_otp') {
            $pending = $_SESSION['mte_ttd_pending_otp'] ?? null;
            if (!is_array($pending) || empty($pending['email'])) {
                throw new InvalidArgumentException('Sesi OTP tidak ditemukan. Silakan masuk ulang.');
            }
            $authorized = mte_ttd_authorize_email((string) $pending['email']);
            $otp = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
            [$ok, $mailMsg] = mte_ttd_send_login_otp($authorized['email'], $authorized['nama'], $otp);
            if (!$ok) {
                throw new RuntimeException('Gagal mengirim ulang kode OTP: ' . $mailMsg);
            }
            $pending['otp_hash'] = password_hash($otp, PASSWORD_DEFAULT);
            $pending['expires_at'] = time() + 600;
            $_SESSION['mte_ttd_pending_otp'] = $pending;
            $flash = ['success', 'Kode OTP baru telah dikirim ke ' . $authorized['email'] . '.'];
        } elseif ($aksi === 'verify_otp') {
            $pending = $_SESSION['mte_ttd_pending_otp'] ?? null;
            $otpInput = trim((string) ($_POST['otp'] ?? ''));
            if (!is_array($pending) || empty($pending['email']) || empty($pending['otp_hash'])) {
                throw new InvalidArgumentException('Sesi OTP telah berakhir. Silakan ulangi proses masuk.');
            }
            if (time() > (int) ($pending['expires_at'] ?? 0)) {
                unset($_SESSION['mte_ttd_pending_otp']);
                throw new InvalidArgumentException('Kode OTP kedaluwarsa. Silakan masuk kembali.');
            }
            if (!preg_match('/^\d{6}$/', $otpInput) || !password_verify($otpInput, (string) $pending['otp_hash'])) {
                throw new InvalidArgumentException('Kode OTP tidak valid.');
            }

            $authorized = mte_ttd_authorize_email((string) $pending['email']);
            $postToken = trim((string) ($pending['lanjut_token'] ?? ''));

            session_regenerate_id(true);
            $_SESSION['mte_ttd_auth_email'] = $authorized['email'];
            $_SESSION['mte_portal_csrf'] = bin2hex(random_bytes(32));
            unset($_SESSION['mte_ttd_pending_otp'], $_SESSION['mte_ttd_logged_out']);

            if ($postToken !== '' && preg_match('/^[A-Fa-f0-9]{20,64}$/', $postToken)) {
                header('Location: ' . mte_ttd_sign_url($postToken), true, 303);
                exit;
            }
            header('Location: ' . $ttdRootUrl, true, 303);
            exit;
        } elseif ($aksi === 'keluar') {
            unset($_SESSION['mte_ttd_auth_email'], $_SESSION['mte_ttd_pending_otp'], $_SESSION['mte_ttd_pejabat_id']);
            $_SESSION['mte_ttd_logged_out'] = true;
            header('Location: ' . $ttdRootUrl, true, 303);
            exit;
        } elseif ($aksi === 'ubah_sandi') {
            if (!$auth) {
                throw new RuntimeException('Sesi masuk berakhir. Silakan masuk kembali.');
            }
            $currentPass = (string) ($_POST['current_password'] ?? '');
            $newPass = (string) ($_POST['new_password'] ?? '');
            $confirmPass = (string) ($_POST['confirm_password'] ?? '');
            if ($newPass !== $confirmPass) {
                throw new InvalidArgumentException('Konfirmasi kata sandi baru tidak cocok.');
            }
            mte_ttd_change_signer_password($auth['email'], $currentPass, $newPass);
            $_SESSION['mte_ttd_pub_flash'] = ['success', 'Kata sandi berhasil diperbarui.'];
            header('Location: ' . $ttdRootUrl . '?ubah_sandi=1', true, 303);
            exit;
        } elseif ($aksi === 'keputusan_ttd') {
            if (!$auth) {
                throw new RuntimeException('Sesi masuk berakhir. Silakan masuk kembali menggunakan kata sandi dan OTP email Anda.');
            }
            $token = trim((string) ($_POST['token'] ?? ''));
            $ctx = mte_ttd_get_step_by_token($token);
            if (!$ctx) {
                throw new InvalidArgumentException('Tautan persetujuan tidak ditemukan atau sudah tidak berlaku.');
            }
            $step = $ctx['step'];
            $canAct = false;
            if (in_array((int) ($step['pejabat_id'] ?? 0), $auth['pejabat_ids'], true)) {
                $canAct = true;
            } elseif (!empty($step['pejabat_email']) && strtolower(trim((string) $step['pejabat_email'])) === $auth['email']) {
                $canAct = true;
            }
            if (!$canAct) {
                throw new InvalidArgumentException('Akun email Anda (' . $auth['email'] . ') bukan penandatangan untuk urutan ini.');
            }

            $decision = (string) ($_POST['keputusan'] ?? '');
            $catatan = (string) ($_POST['catatan'] ?? '');
            $pin = trim((string) ($_POST['pin'] ?? ''));

            $res = mte_ttd_process_decision((int) $step['id'], $decision, $catatan, $pin, false);
            $msg = !empty($res['selesai_semua'])
                ? 'Terima kasih! Persetujuan Anda berhasil direkam. Seluruh tahapan TTD telah selesai dan Dokumen Final ber-QR telah diterbitkan.'
                : ($decision === 'tolak'
                    ? 'Permintaan revisi telah dikirimkan kembali ke pengelola Prodi MTE.'
                    : 'Terima kasih! Persetujuan Anda berhasil direkam dan notifikasi email telah diteruskan ke penandatangan urutan berikutnya.');
            $_SESSION['mte_ttd_pub_flash'] = ['success', $msg];
            header('Location: ' . mte_ttd_sign_url($token), true, 303);
            exit;
        } else {
            throw new InvalidArgumentException('Permintaan tidak dikenali.');
        }
    } catch (InvalidArgumentException $e) {
        $error = $e->getMessage();
        http_response_code(403);
    } catch (RuntimeException $e) {
        $error = $e->getMessage();
        http_response_code(400);
    } catch (Throwable $e) {
        error_log('[MTE TTD Public POST] ' . $e->getMessage());
        $error = 'Permintaan belum dapat diproses. Silakan coba lagi.';
        http_response_code(500);
    }
}

$csrfToken = mte_portal_csrf_token();
$pendingOtp = ($fatal === '' && !empty($_SESSION['mte_ttd_pending_otp']) && is_array($_SESSION['mte_ttd_pending_otp']))
    ? $_SESSION['mte_ttd_pending_otp']
    : null;

/* ============================================================================
 * MODE A: FRONT LOGIN SCREEN (Password + OTP Email, matching /komisi flow)
 * Shown whenever verifyCode is empty AND signer is not logged in!
 * ============================================================================ */
if ($verifyCode === '' && !$auth && $fatal === ''):
    $formAction = $ttdRootUrl . ($signToken !== '' ? '?token=' . rawurlencode($signToken) : '');
    $lanjutTokenVal = $signToken !== '' ? $signToken : (string) ($pendingOtp['lanjut_token'] ?? '');
?>
<!doctype html>
<html lang="id">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>Masuk · Kelola TTD Digital MTE</title>
<link rel="icon" href="<?= mte_ttd_e($logoUrl) ?>">
<link rel="stylesheet" href="<?= mte_ttd_e($basePortal) ?>/ttd/masuk.css?v=2">
</head>
<body>
<main>
<section class="identity" aria-labelledby="portal-title">
  <div class="brand">
    <img src="<?= mte_ttd_e($logoUrl) ?>" width="50" height="50" alt="">
    <span>Universitas Jenderal Soedirman<br><strong>Fakultas Teknik</strong></span>
  </div>
  <div class="title">
    <p>Magister Teknik Elektro</p>
    <h1 id="portal-title">Kelola TTD Digital</h1>
  </div>
  <canvas id="signal" aria-hidden="true"></canvas>
</section>
<section class="access" aria-labelledby="login-title">
  <a class="back" href="<?= mte_ttd_e($basePortal) ?>/"><span aria-hidden="true">←</span> Portal MTE</a>
  <div class="login">
    <?php if ($pendingOtp): ?>
      <h2 id="login-title">Verifikasi OTP Email</h2>
      <?php if ($error !== ''): ?>
        <div class="login-alert" role="alert"><?= mte_ttd_e($error) ?></div>
      <?php endif; ?>
      <?php if ($flash): ?>
        <div class="login-alert is-ok" role="status"><?= mte_ttd_e($flash[1]) ?></div>
      <?php endif; ?>
      <p>Masukkan kode OTP 6 digit yang dikirim ke <strong><?= mte_ttd_e((string) $pendingOtp['email']) ?></strong>.</p>
      <form method="post" action="<?= mte_ttd_e($formAction) ?>" class="login-form">
        <input type="hidden" name="csrf_token" value="<?= mte_ttd_e($csrfToken) ?>">
        <input type="hidden" name="aksi" value="verify_otp">
        <label class="login-field">Kode OTP (6 Digit)
          <input type="text" name="otp" class="login-otp-input" maxlength="6" pattern="\d{6}" inputmode="numeric" placeholder="000000" required autofocus>
        </label>
        <button type="submit" class="login-btn">Verifikasi &amp; Masuk</button>
      </form>
      <div class="login-actions-row">
        <form method="post" action="<?= mte_ttd_e($formAction) ?>">
          <input type="hidden" name="csrf_token" value="<?= mte_ttd_e($csrfToken) ?>">
          <input type="hidden" name="aksi" value="resend_otp">
          <button type="submit" class="login-btn-secondary">Kirim Ulang OTP</button>
        </form>
        <form method="post" action="<?= mte_ttd_e($formAction) ?>">
          <input type="hidden" name="csrf_token" value="<?= mte_ttd_e($csrfToken) ?>">
          <input type="hidden" name="aksi" value="cancel_otp">
          <button type="submit" class="login-btn-secondary login-btn-danger">Ganti Akun</button>
        </form>
      </div>
    <?php else: ?>
      <h2 id="login-title">Masuk ke portal TTD</h2>
      <?php if ($error !== ''): ?>
        <div class="login-alert" role="alert"><?= mte_ttd_e($error) ?></div>
      <?php endif; ?>
      <?php if ($flash): ?>
        <div class="login-alert is-ok" role="status"><?= mte_ttd_e($flash[1]) ?></div>
      <?php endif; ?>
      <p>Masuk menggunakan email Unsoed yang terdaftar di Portal MTE dan kata sandi, lalu verifikasi OTP email untuk memberi TTD digital.</p>
      <form method="post" action="<?= mte_ttd_e($formAction) ?>" class="login-form">
        <input type="hidden" name="csrf_token" value="<?= mte_ttd_e($csrfToken) ?>">
        <input type="hidden" name="aksi" value="login_password">
        <input type="hidden" name="lanjut_token" value="<?= mte_ttd_e($lanjutTokenVal) ?>">
        <label class="login-field">Email Unsoed
          <input type="email" name="email" autocomplete="username" placeholder="nama@unsoed.ac.id" required autofocus>
        </label>
        <label class="login-field">Kata Sandi
          <input type="password" name="password" autocomplete="current-password" required>
        </label>
        <button type="submit" class="login-btn">Lanjut</button>
      </form>
    <?php endif; ?>

    <?php if ($portalAdmin): ?>
      <p class="login-foot">Sesi Admin Dashboard aktif · <a href="<?= mte_ttd_e($ttdRootUrl) ?>?from=admin">Buka Kelola-TTD Admin →</a></p>
    <?php endif; ?>
  </div>
</section>
</main>
<script>
var canvas = document.getElementById('signal');
function drawSignal() {
  var rect = canvas.getBoundingClientRect();
  var width = rect.width;
  var height = rect.height;
  var scale = Math.min(window.devicePixelRatio || 1, 2);
  canvas.width = Math.round(width * scale);
  canvas.height = Math.round(height * scale);
  var ctx = canvas.getContext('2d');
  if (!ctx) return;
  ctx.scale(scale, scale);
  var waves = [[0, '#80cfc9'], [0.8, '#f4c963']];
  for (var i = 0; i < waves.length; i++) {
    var phase = waves[i][0];
    var color = waves[i][1];
    ctx.beginPath();
    for (var x = 0; x <= width; x++) {
      var t = x / width;
      var y = height * (0.54 + (0.08 + 0.29 * t) * Math.sin(t * 15 + phase) + 0.045 * Math.sin(t * 32));
      if (x === 0) ctx.moveTo(x, y); else ctx.lineTo(x, y);
    }
    ctx.strokeStyle = color;
    ctx.lineWidth = 2.2;
    ctx.stroke();
  }
}
if (typeof ResizeObserver !== 'undefined') {
  new ResizeObserver(drawSignal).observe(canvas);
} else {
  window.addEventListener('resize', drawSignal);
  drawSignal();
}
</script>
</body>
</html>
<?php
    exit;
endif;

/* ============================================================================
 * MODE B & C: PUBLIC QR VERIFICATION (/v/<kode>) OR AUTHENTICATED SIGNER PORTAL
 * ============================================================================ */
$mode = $verifyCode !== '' ? 'verifikasi' : ($signToken !== '' ? 'setuju' : (isset($_GET['ubah_sandi']) ? 'ubah_sandi' : 'portal'));
$verifyDoc = null;
$signCtx = null;
$antreanAktif = [];
$antreanRiwayat = [];

if ($fatal === '') {
    if ($mode === 'verifikasi') {
        $verifyDoc = mte_ttd_get_dokumen_by_kode($verifyCode);
        if (!$verifyDoc) {
            http_response_code(404);
        }
    } elseif ($mode === 'setuju') {
        $signCtx = mte_ttd_get_step_by_token($signToken);
        if (!$signCtx) {
            http_response_code(404);
        }
    } elseif ($auth) {
        $ids = $auth['pejabat_ids'];
        if ($ids) {
            $placeholders = implode(',', array_fill(0, count($ids), '?'));
            $types = str_repeat('i', count($ids)) . 's';
            $params = array_merge($ids, [$auth['email']]);

            $antreanAktif = mte_portal_rows(
                "SELECT a.*, d.judul, d.nomor_dokumen, d.kategori, d.kode_verifikasi, d.status AS doc_status
                 FROM mte_ttd_alur a
                 JOIN mte_ttd_dokumen d ON d.id = a.dokumen_id
                 LEFT JOIN mte_ttd_pejabat p ON p.id = a.pejabat_id
                 WHERE (a.pejabat_id IN ({$placeholders}) OR LOWER(TRIM(COALESCE(p.email, ''))) = ?)
                   AND a.status IN ('aktif', 'menunggu_giliran') AND d.status = 'menunggu'
                 ORDER BY FIELD(a.status, 'aktif', 'menunggu_giliran'), a.id DESC",
                $types,
                $params
            );
            $antreanRiwayat = mte_portal_rows(
                "SELECT a.*, d.judul, d.nomor_dokumen, d.kategori, d.kode_verifikasi, d.status AS doc_status
                 FROM mte_ttd_alur a
                 JOIN mte_ttd_dokumen d ON d.id = a.dokumen_id
                 LEFT JOIN mte_ttd_pejabat p ON p.id = a.pejabat_id
                 WHERE (a.pejabat_id IN ({$placeholders}) OR LOWER(TRIM(COALESCE(p.email, ''))) = ?)
                   AND a.status IN ('disetujui', 'ditolak')
                 ORDER BY a.disetujui_pada DESC LIMIT 30",
                $types,
                $params
            );
        }
    }
}

$pageTitle = $mode === 'verifikasi'
    ? 'Verifikasi Dokumen Digital · MTE UNSOED'
    : ($mode === 'setuju' ? 'Persetujuan TTD Digital · MTE UNSOED' : ($mode === 'ubah_sandi' ? 'Ubah Kata Sandi · MTE UNSOED' : 'Beranda Penandatangan · MTE UNSOED'));
?>
<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="color-scheme" content="light">
    <title><?= mte_ttd_e($pageTitle) ?></title>
    <link rel="icon" type="image/svg+xml" href="<?= mte_ttd_e($assetPath) ?>/unsoed-favicon.svg?v=1">
    <link rel="stylesheet" href="<?= mte_ttd_e($assetPath) ?>/portal-admin.css?v=16">
    <link rel="stylesheet" href="<?= mte_ttd_e($basePortal) ?>/kelola-ttd/ttd.css?v=2">
    <link rel="stylesheet" href="<?= mte_ttd_e($basePortal) ?>/ttd/publik.css?v=2">
</head>
<body class="ttd-pub-body">
<header class="ttd-pub-header">
    <a class="ttd-pub-brand" href="<?= mte_ttd_e($auth ? $ttdRootUrl : ($basePortal . '/')) ?>">
        <img src="<?= mte_ttd_e($logoUrl) ?>" alt="Logo Universitas Jenderal Soedirman">
        <div>
            <strong>Program Studi Magister Teknik Elektro (S2)</strong>
            <small>Fakultas Teknik · Universitas Jenderal Soedirman — Sistem Verifikasi &amp; TTD Digital</small>
        </div>
    </a>
    <div style="display:flex; gap:8px; align-items:center; flex-wrap:wrap;">
        <?php if ($auth): ?>
            <span style="font-size:12px; color:#334f54; font-weight:650; padding-right:4px;"><?= mte_ttd_e($auth['email']) ?></span>
            <?php if ($portalAdmin): ?>
                <a class="admin-button admin-button-primary admin-button-quiet" href="<?= mte_ttd_e($ttdRootUrl) ?>?from=admin"><?php mteIcon($assetPath, 'ttd'); ?> Kelola Master TTD</a>
            <?php endif; ?>
            <?php if ($mode !== 'portal'): ?>
                <a class="admin-button admin-button-quiet" href="<?= mte_ttd_e($ttdRootUrl) ?>">Antrean Saya</a>
            <?php endif; ?>
            <?php if ($mode !== 'ubah_sandi'): ?>
                <a class="admin-button admin-button-quiet" href="<?= mte_ttd_e($ttdRootUrl) ?>?ubah_sandi=1"><?php mteIcon($assetPath, 'akun'); ?> Ubah Sandi</a>
            <?php endif; ?>
            <form method="post" action="<?= mte_ttd_e($ttdRootUrl) ?>" style="margin:0;">
                <input type="hidden" name="csrf_token" value="<?= mte_ttd_e($csrfToken) ?>">
                <input type="hidden" name="action" value="keluar">
                <button class="admin-button admin-button-quiet" type="submit"><?php mteIcon($assetPath, 'keluar'); ?> Keluar</button>
            </form>
        <?php else: ?>
            <a class="admin-button admin-button-quiet" href="<?= mte_ttd_e($ttdRootUrl) ?>">Masuk Penandatangan</a>
            <a class="admin-button admin-button-quiet" href="<?= mte_ttd_e($basePortal) ?>/">Portal MTE</a>
        <?php endif; ?>
    </div>
</header>

<main class="ttd-pub-wrap">
    <?php if ($fatal !== ''): ?>
        <div class="admin-alert admin-alert-error" role="alert"><?= mte_ttd_e($fatal) ?></div>
    <?php else: ?>
        <?php if ($flash): ?>
            <div class="admin-alert admin-alert-<?= mte_ttd_e($flash[0]) ?>" role="status"><?= mte_ttd_e($flash[1]) ?></div>
        <?php endif; ?>
        <?php if ($error !== ''): ?>
            <div class="admin-alert admin-alert-error" role="alert"><?= mte_ttd_e($error) ?></div>
        <?php endif; ?>

        <?php if ($mode === 'verifikasi'): ?>
            <?php if (!$verifyDoc): ?>
                <div class="ttd-banner is-warn" role="alert">
                    <div class="ttd-banner-icon">✕</div>
                    <div>
                        <h1>Kode Verifikasi Tidak Ditemukan</h1>
                        <p>Dokumen dengan kode verifikasi <strong><?= mte_ttd_e($verifyCode) ?></strong> tidak terdaftar dalam sistem TTD Digital Prodi S2 Teknik Elektro Unsoed.</p>
                    </div>
                </div>
            <?php else:
                $isVerifiedDone = ($verifyDoc['status'] === 'selesai');
                $hasFinalPdf = !empty($verifyDoc['file_final_simpan']) && is_file(mte_ttd_final_path((string) $verifyDoc['file_final_simpan']));
                $doneCount = 0;
                foreach ($verifyDoc['alur'] as $st) {
                    if ($st['status'] === 'disetujui') {
                        $doneCount++;
                    }
                }
                $totalSteps = count($verifyDoc['alur']);
                $dlUrl = $ttdRootUrl . '?' . http_build_query(['dl_final' => $verifyDoc['kode_verifikasi']]);
                $inlinePdfUrl = $ttdRootUrl . '?' . http_build_query(['dl_final' => $verifyDoc['kode_verifikasi'], 'inline' => 1]);
                $qrImgUrl = $ttdRootUrl . '?' . http_build_query(['qr_kode' => $verifyDoc['kode_verifikasi']]);
            ?>
                <?php if ($isVerifiedDone): ?>
                    <div class="ttd-banner" role="status">
                        <div class="ttd-banner-icon">✓</div>
                        <div>
                            <h1>Dokumen Terverifikasi Sah Secara Elektronik</h1>
                            <p>Dokumen ini terdaftar resmi di Program Studi S2 Teknik Elektro Unsoed dan telah menyelesaikan seluruh tahapan persetujuan (<?= $doneCount ?> dari <?= $totalSteps ?> penandatangan).</p>
                        </div>
                    </div>
                <?php elseif ($verifyDoc['status'] === 'menunggu'): ?>
                    <div class="ttd-banner is-pending" role="status">
                        <div class="ttd-banner-icon">⋯</div>
                        <div>
                            <h1>Dokumen Sedang Dalam Proses Persetujuan</h1>
                            <p>Saat ini <?= $doneCount ?> dari <?= $totalSteps ?> urutan penandatangan telah memberikan persetujuan. Dokumen final akan tersedia setelah seluruh urutan selesai.</p>
                        </div>
                    </div>
                <?php else: ?>
                    <div class="ttd-banner is-warn" role="status">
                        <div class="ttd-banner-icon">!</div>
                        <div>
                            <h1>Dokumen Belum Diterbitkan Final (Status: <?= mte_ttd_e(ucfirst((string) $verifyDoc['status'])) ?>)</h1>
                            <p>Dokumen ini belum menyelesaikan proses pengesahan penuh atau sedang dalam perbaikan/revisi.</p>
                        </div>
                    </div>
                <?php endif; ?>

                <section class="ttd-pub-card">
                    <div class="ttd-doc-summary">
                        <div>
                            <span class="admin-eyebrow">IDENTITAS DOKUMEN RESMI</span>
                            <h2><?= mte_ttd_e($verifyDoc['judul']) ?></h2>
                            <div class="ttd-kv-grid">
                                <div class="ttd-kv">
                                    <small>Kategori Dokumen</small>
                                    <strong><?= mte_ttd_e($verifyDoc['kategori']) ?></strong>
                                </div>
                                <div class="ttd-kv">
                                    <small>Nomor / Kode / Keterangan</small>
                                    <strong><?= $verifyDoc['nomor_dokumen'] !== '' ? mte_ttd_e($verifyDoc['nomor_dokumen']) : '—' ?></strong>
                                </div>
                                <div class="ttd-kv">
                                    <small>Kode Verifikasi QR</small>
                                    <code><?= mte_ttd_e($verifyDoc['kode_verifikasi']) ?></code>
                                </div>
                                <div class="ttd-kv">
                                    <small>Tanggal Selesai Disetujui</small>
                                    <strong><?= $verifyDoc['diselesaikan_pada'] ? mte_ttd_e(mte_ttd_format_waktu_indo($verifyDoc['diselesaikan_pada'])) : 'Dalam proses' ?></strong>
                                </div>
                            </div>
                        </div>
                    </div>

                    <?php if ($hasFinalPdf): ?>
                        <div class="ttd-btn-row">
                            <a class="admin-button admin-button-primary" href="<?= mte_ttd_e($dlUrl) ?>"><?php mteIcon($assetPath, 'simpan'); ?> Unduh Dokumen Final (PDF)</a>
                            <a class="admin-button" href="<?= mte_ttd_e($inlinePdfUrl) ?>" target="_blank" rel="noopener"><?php mteIcon($assetPath, 'external'); ?> Buka PDF di Tab Baru</a>
                        </div>
                    <?php endif; ?>
                </section>

                <section class="ttd-pub-card">
                    <span class="admin-eyebrow">LAMPIRAN CEKLIST VERIFIKASI</span>
                    <h2>Lampiran: Histori alur persetujuan</h2>
                    <p class="ttd-pub-sub">Daftar urutan pejabat/dosen yang telah memberikan persetujuan tanda tangan atau paraf secara daring:</p>

                    <div class="ttd-checklist-wrap">
                        <table class="ttd-checklist-table">
                            <thead>
                                <tr>
                                    <th style="width:52px; text-align:center;">No</th>
                                    <th>Jabatan</th>
                                    <th>Nama</th>
                                    <th>Jenis</th>
                                    <th>Tanggal Disetujui</th>
                                </tr>
                            </thead>
                            <tbody>
                            <?php foreach ($verifyDoc['alur'] as $st): ?>
                                <tr class="<?= $st['status'] === 'aktif' ? 'is-current' : '' ?>">
                                    <td style="text-align:center;"><strong><?= (int) $st['urutan'] ?></strong></td>
                                    <td><?= mte_ttd_e($st['jabatan']) ?></td>
                                    <td>
                                        <strong><?= mte_ttd_e($st['nama']) ?></strong>
                                        <?php if ($st['nip'] !== ''): ?>
                                            <br><small style="color:#64748b;">NIP. <?= mte_ttd_e($st['nip']) ?></small>
                                        <?php endif; ?>
                                    </td>
                                    <td><span class="ttd-jenis-pill <?= $st['jenis'] === 'Paraf' ? 'is-paraf' : '' ?>"><?= mte_ttd_e($st['jenis']) ?></span></td>
                                    <td>
                                        <?php if ($st['status'] === 'disetujui'): ?>
                                            <span class="ttd-check-ok">✓ Disetujui</span>
                                            <div style="margin-top:4px; font-size:12px; color:#1e293b;"><?= mte_ttd_e(mte_ttd_format_waktu_indo($st['disetujui_pada'])) ?></div>
                                        <?php elseif ($st['status'] === 'aktif'): ?>
                                            <span class="ttd-check-active">● Sedang Ditinjau</span>
                                        <?php elseif ($st['status'] === 'ditolak'): ?>
                                            <span class="ttd-check-reject">! Diminta Revisi</span>
                                        <?php else: ?>
                                            <span class="ttd-check-wait">Menunggu Giliran</span>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>

                    <div class="ttd-lampiran-note">
                        <img src="<?= mte_ttd_e($qrImgUrl) ?>" alt="QR Code Verifikasi Resmi">
                        <div>
                            <p>
                                Dokumen ini telah melalui proses approval secara daring sebelum QR Code dibubuhkan.<br>
                                Scan QR Code yang ada di setiap halaman dokumen ini untuk verifikasi.
                            </p>
                            <?php if ($verifyDoc['sha256_final'] !== ''): ?>
                                <small style="display:block; margin-top:6px; font-family:Consolas,monospace; font-size:10.5px; color:#64748b; word-break:break-all;">
                                    SHA-256 PDF Final: <?= mte_ttd_e($verifyDoc['sha256_final']) ?>
                                </small>
                            <?php endif; ?>
                        </div>
                    </div>
                </section>

                <?php if ($hasFinalPdf): ?>
                    <section class="ttd-pub-card">
                        <div class="ttd-card-head" style="margin-bottom:12px;">
                            <div>
                                <span class="admin-eyebrow">DOKUMEN FINAL TERBIT</span>
                                <h2>Tampilan Dokumen Final (<?= mte_ttd_e($verifyDoc['file_final_asli']) ?>)</h2>
                            </div>
                            <a class="admin-button admin-button-primary" href="<?= mte_ttd_e($dlUrl) ?>"><?php mteIcon($assetPath, 'simpan'); ?> Unduh PDF Final (<?= mte_ttd_e(mte_ttd_format_bytes((int) $verifyDoc['ukuran_final'])) ?>)</a>
                        </div>
                        <iframe class="ttd-pdf-viewer" title="Pratinjau Dokumen Final Terverifikasi" src="<?= mte_ttd_e($inlinePdfUrl) ?>"></iframe>
                    </section>
                <?php endif; ?>
            <?php endif; ?>

        <?php elseif ($mode === 'setuju'): ?>
            <?php if (!$signCtx): ?>
                <div class="ttd-banner is-warn" role="alert">
                    <div class="ttd-banner-icon">✕</div>
                    <div>
                        <h1>Tautan Persetujuan Tidak Ditemukan</h1>
                        <p>Tautan persetujuan ini tidak valid atau telah diperbarui oleh pengelola Prodi MTE.</p>
                    </div>
                </div>
            <?php else:
                $step = $signCtx['step'];
                $doc = $signCtx['dokumen'];
                $wajibPin = !empty($step['pin_hash']);
                $pdfInline = $ttdRootUrl . '?' . http_build_query(['dl_token' => $signToken, 'inline' => 1]);
                $pdfDownload = $ttdRootUrl . '?' . http_build_query(['dl_token' => $signToken]);

                $isStepOwner = false;
                if ($auth) {
                    if (in_array((int) ($step['pejabat_id'] ?? 0), $auth['pejabat_ids'], true)) {
                        $isStepOwner = true;
                    } elseif (!empty($step['pejabat_email']) && strtolower(trim((string) $step['pejabat_email'])) === $auth['email']) {
                        $isStepOwner = true;
                    }
                }
            ?>
                <section class="ttd-pub-card" style="border-left: 4px solid var(--teal);">
                    <span class="admin-eyebrow">PERMOHONAN <?= mte_ttd_e(strtoupper((string) $step['jenis'])) ?> DARING · URUTAN KE-<?= (int) $step['urutan'] ?> DARI <?= count($doc['alur']) ?></span>
                    <h2 style="margin-top:5px; font-size:21px;">Yth. <?= mte_ttd_e($step['nama']) ?></h2>
                    <p class="ttd-pub-sub" style="margin-bottom:12px;">
                        Jabatan pada dokumen ini: <strong><?= mte_ttd_e($step['jabatan']) ?></strong>
                        <?= $step['nip'] !== '' ? ' (NIP. ' . mte_ttd_e($step['nip']) . ')' : '' ?>
                    </p>

                    <div class="ttd-kv-grid" style="margin-bottom:16px;">
                        <div class="ttd-kv">
                            <small>Judul Dokumen</small>
                            <strong><?= mte_ttd_e($doc['judul']) ?></strong>
                        </div>
                        <div class="ttd-kv">
                            <small>Kategori &amp; Nomor / Keterangan</small>
                            <strong><?= mte_ttd_e($doc['kategori']) ?><?= $doc['nomor_dokumen'] !== '' ? ' · ' . mte_ttd_e($doc['nomor_dokumen']) : '' ?></strong>
                        </div>
                        <div class="ttd-kv">
                            <small>Jenis Tindakan</small>
                            <strong><?= mte_ttd_e($step['jenis']) ?></strong>
                        </div>
                    </div>

                    <?php if (!$isStepOwner): ?>
                        <div class="admin-alert admin-alert-error" style="margin-bottom:0;">
                            Anda masuk sebagai <strong><?= mte_ttd_e($auth['email'] ?? '') ?></strong>, sedangkan tahap urutan ke-<?= (int) $step['urutan'] ?> ditujukan untuk <strong><?= mte_ttd_e($step['nama']) ?></strong>. Silakan kembali ke <a href="<?= mte_ttd_e($ttdRootUrl) ?>">Antrean Saya</a>.
                        </div>
                    <?php elseif ($step['status'] === 'aktif' && $doc['status'] === 'menunggu'): ?>
                        <form method="post" class="admin-form" style="max-width:none; background:#f8fbff; border-color:#cfe0fa;">
                            <input type="hidden" name="csrf_token" value="<?= mte_ttd_e($csrfToken) ?>">
                            <input type="hidden" name="action" value="keputusan_ttd">
                            <input type="hidden" name="token" value="<?= mte_ttd_e($signToken) ?>">

                            <h3 style="margin:0 0 8px; font-size:15px; color:#1e3a8a;">Formulir Keputusan Persetujuan</h3>
                            <?php if ($wajibPin): ?>
                                <label>PIN Keamanan Penandatangan <span class="st-required">*</span>
                                    <input type="password" name="pin" maxlength="8" placeholder="Masukkan PIN 4–8 digit Anda" required>
                                </label>
                            <?php endif; ?>
                            <label>Catatan / Komentar (Opsional saat menyetujui, wajib diisi bila meminta revisi)
                                <textarea name="catatan" rows="2" maxlength="1000" placeholder="Tuliskan catatan bila ada koreksi atau pesan..."></textarea>
                            </label>
                            <div class="ttd-btn-row" style="margin-top:6px;">
                                <button type="submit" name="keputusan" value="setujui" class="admin-button ttd-btn-approve">
                                    ✓ Setujui &amp; Rekam <?= mte_ttd_e($step['jenis']) ?>
                                </button>
                                <button type="submit" name="keputusan" value="tolak" class="admin-button admin-button-danger">
                                    Kembalikan untuk Revisi
                                </button>
                            </div>
                        </form>
                    <?php elseif ($step['status'] === 'disetujui'): ?>
                        <div class="admin-alert admin-alert-success" style="margin-bottom:0;">
                            <strong>✓ Sudah Disetujui:</strong> Anda telah memberikan <?= mte_ttd_e($step['jenis']) ?> pada <strong><?= mte_ttd_e(mte_ttd_format_waktu_indo($step['disetujui_pada'])) ?></strong>.
                            <?php if ($doc['status'] === 'selesai'): ?>
                                <div style="margin-top:8px;">
                                    <a class="admin-button admin-button-primary" href="<?= mte_ttd_e(mte_ttd_verify_url((string) $doc['kode_verifikasi'])) ?>">Lihat Halaman Verifikasi &amp; Unduh PDF Final</a>
                                </div>
                            <?php endif; ?>
                        </div>
                    <?php elseif ($step['status'] === 'ditolak'): ?>
                        <div class="admin-alert admin-alert-error" style="margin-bottom:0;">
                            Anda telah mengembalikan dokumen ini untuk direvisi pada <?= mte_ttd_e(mte_ttd_format_waktu_indo($step['disetujui_pada'])) ?>. Catatan: “<?= mte_ttd_e($step['catatan']) ?>”.
                        </div>
                    <?php else: ?>
                        <div class="admin-alert" style="margin-bottom:0;">
                            <strong>Menunggu Urutan Sebelumnya:</strong> Anda berada pada urutan ke-<?= (int) $step['urutan'] ?>. Saat ini dokumen sedang menunggu persetujuan urutan ke-<?= (int) $doc['urutan_aktif'] ?>.
                        </div>
                    <?php endif; ?>
                </section>

                <section class="ttd-pub-card">
                    <div class="ttd-card-head" style="margin-bottom:12px;">
                        <div>
                            <span class="admin-eyebrow">NASKAH DOKUMEN UNTUK DIPERIKSA</span>
                            <h2>Pratinjau Dokumen PDF (<?= (int) $doc['jumlah_halaman'] ?> Halaman)</h2>
                        </div>
                        <a class="admin-button" href="<?= mte_ttd_e($pdfDownload) ?>">Unduh PDF</a>
                    </div>
                    <iframe class="ttd-pdf-viewer" title="Pratinjau Dokumen untuk Penandatangan" src="<?= mte_ttd_e($pdfInline) ?>"></iframe>
                </section>

                <section class="ttd-pub-card">
                    <span class="admin-eyebrow">STATUS ALUR PERSETUJUAN</span>
                    <h2>Urutan Penandatangan Dokumen Ini</h2>
                    <div class="ttd-checklist-wrap" style="margin-top:10px;">
                        <table class="ttd-checklist-table">
                            <thead>
                                <tr>
                                    <th style="width:48px; text-align:center;">No</th>
                                    <th>Jabatan</th>
                                    <th>Nama</th>
                                    <th>Jenis</th>
                                    <th>Status</th>
                                </tr>
                            </thead>
                            <tbody>
                            <?php foreach ($doc['alur'] as $st): ?>
                                <tr class="<?= (int) $st['id'] === (int) $step['id'] ? 'is-current' : '' ?>">
                                    <td style="text-align:center;"><strong><?= (int) $st['urutan'] ?></strong></td>
                                    <td><?= mte_ttd_e($st['jabatan']) ?></td>
                                    <td><strong><?= mte_ttd_e($st['nama']) ?></strong></td>
                                    <td><?= mte_ttd_e($st['jenis']) ?></td>
                                    <td>
                                        <?php if ($st['status'] === 'disetujui'): ?>
                                            <span class="ttd-check-ok">✓ <?= mte_ttd_e(mte_ttd_format_waktu_indo($st['disetujui_pada'])) ?></span>
                                        <?php elseif ($st['status'] === 'aktif'): ?>
                                            <span class="ttd-check-active">● Giliran Saat Ini</span>
                                        <?php elseif ($st['status'] === 'ditolak'): ?>
                                            <span class="ttd-check-reject">! Revisi</span>
                                        <?php else: ?>
                                            <span class="ttd-check-wait">Menunggu Giliran</span>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </section>
            <?php endif; ?>

        <?php elseif ($mode === 'ubah_sandi'): ?>
            <section class="ttd-pub-card" style="max-width:520px; margin:0 auto;">
                <span class="admin-eyebrow">KEAMANAN AKUN PENANDATANGAN</span>
                <h2 style="margin-top:4px;">Ubah Kata Sandi</h2>
                <p class="ttd-pub-sub">Ganti kata sandi akun Anda secara berkala (kata sandi bawaan awal adalah <code>12345678</code>).</p>
                <form method="post" action="<?= mte_ttd_e($ttdRootUrl) ?>?ubah_sandi=1" class="admin-form" style="max-width:none; padding:0; border:0; box-shadow:none;">
                    <input type="hidden" name="csrf_token" value="<?= mte_ttd_e($csrfToken) ?>">
                    <input type="hidden" name="aksi" value="ubah_sandi">
                    <label>Kata Sandi Saat Ini
                        <input type="password" name="current_password" autocomplete="current-password" required>
                    </label>
                    <label>Kata Sandi Baru (minimal 6 karakter)
                        <input type="password" name="new_password" autocomplete="new-password" minlength="6" required>
                    </label>
                    <label>Konfirmasi Kata Sandi Baru
                        <input type="password" name="confirm_password" autocomplete="new-password" minlength="6" required>
                    </label>
                    <div class="admin-form-actions">
                        <button type="submit" class="admin-button admin-button-primary"><?php mteIcon($assetPath, 'simpan'); ?> Simpan Kata Sandi</button>
                        <a class="admin-button" href="<?= mte_ttd_e($ttdRootUrl) ?>">Kembali ke Antrean</a>
                    </div>
                </form>
            </section>

        <?php else: ?>
            <section class="ttd-pub-card">
                <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:12px;">
                    <div>
                        <span class="admin-eyebrow">BERANDA PENANDATANGAN DOKUMEN MTE</span>
                        <h2 style="margin-top:4px;">Selamat datang, <?= mte_ttd_e($auth['nama'] ?? '') ?></h2>
                        <p class="ttd-pub-sub" style="margin-bottom:0;">Masuk melalui email terverifikasi: <strong><?= mte_ttd_e($auth['email'] ?? '') ?></strong></p>
                    </div>
                    <?php if ($portalAdmin): ?>
                        <a class="admin-button admin-button-primary" href="<?= mte_ttd_e($ttdRootUrl) ?>?from=admin"><?php mteIcon($assetPath, 'ttd'); ?> Buka Kelola-TTD (Admin)</a>
                    <?php endif; ?>
                </div>
            </section>

            <section class="ttd-pub-card">
                <span class="admin-eyebrow">ANTREAN PERSETUJUAN TTD / PARAF</span>
                <h2>Dokumen Menunggu Tindakan Anda (<?= count($antreanAktif) ?>)</h2>
                <p class="ttd-pub-sub">Klik <strong>Periksa &amp; Setujui</strong> pada dokumen yang berstatus <em>Giliran Anda</em>.</p>

                <?php if (!$antreanAktif): ?>
                    <div class="admin-empty" style="padding:28px;">
                        Tidak ada dokumen yang sedang menunggu tanda tangan atau paraf Anda saat ini.
                    </div>
                <?php else: ?>
                    <div class="ttd-checklist-wrap">
                        <table class="ttd-checklist-table">
                            <thead>
                                <tr>
                                    <th>Dokumen &amp; Kategori</th>
                                    <th>Jabatan pada Dokumen</th>
                                    <th>Urutan &amp; Status</th>
                                    <th>Aksi</th>
                                </tr>
                            </thead>
                            <tbody>
                            <?php foreach ($antreanAktif as $item): ?>
                                <tr class="<?= $item['status'] === 'aktif' ? 'is-current' : '' ?>">
                                    <td>
                                        <strong><?= mte_ttd_e($item['judul']) ?></strong>
                                        <br><small style="color:#64748b;"><?= mte_ttd_e($item['kategori']) ?><?= $item['nomor_dokumen'] !== '' ? ' · ' . mte_ttd_e($item['nomor_dokumen']) : '' ?></small>
                                    </td>
                                    <td>
                                        <strong><?= mte_ttd_e($item['jabatan']) ?></strong>
                                        <br><small style="color:#64748b;"><?= mte_ttd_e($item['nama']) ?> (<?= mte_ttd_e($item['jenis']) ?>)</small>
                                    </td>
                                    <td>
                                        Urutan #<?= (int) $item['urutan'] ?><br>
                                        <?php if ($item['status'] === 'aktif'): ?>
                                            <span class="ttd-check-active">● Giliran Anda</span>
                                        <?php else: ?>
                                            <span class="ttd-check-wait">Menunggu tahap sebelumnya</span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <a class="admin-button <?= $item['status'] === 'aktif' ? 'admin-button-primary' : '' ?>" href="<?= mte_ttd_e(mte_ttd_sign_url((string) $item['token_akses'])) ?>">
                                            <?= $item['status'] === 'aktif' ? 'Periksa & Setujui' : 'Lihat Pratinjau' ?>
                                        </a>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </section>

            <section class="ttd-pub-card">
                <span class="admin-eyebrow">RIWAYAT PERSETUJUAN</span>
                <h2>Dokumen yang Telah Anda Proses (<?= count($antreanRiwayat) ?>)</h2>
                <?php if (!$antreanRiwayat): ?>
                    <p style="font-size:12.5px; color:#64748b; margin:8px 0 0;">Belum ada riwayat dokumen yang diproses pada akun email ini.</p>
                <?php else: ?>
                    <div class="ttd-checklist-wrap" style="margin-top:12px;">
                        <table class="ttd-checklist-table">
                            <thead>
                                <tr>
                                    <th>Dokumen</th>
                                    <th>Sebagai</th>
                                    <th>Waktu Keputusan</th>
                                    <th>Verifikasi &amp; PDF Final</th>
                                </tr>
                            </thead>
                            <tbody>
                            <?php foreach ($antreanRiwayat as $rw): ?>
                                <tr>
                                    <td>
                                        <strong><?= mte_ttd_e($rw['judul']) ?></strong>
                                        <br><small style="color:#64748b;"><?= mte_ttd_e($rw['kategori']) ?></small>
                                    </td>
                                    <td><?= mte_ttd_e($rw['jabatan']) ?> (Urutan #<?= (int) $rw['urutan'] ?>)</td>
                                    <td>
                                        <?php if ($rw['status'] === 'disetujui'): ?>
                                            <span class="ttd-check-ok">✓ Disetujui</span>
                                        <?php else: ?>
                                            <span class="ttd-check-reject">! Diminta Revisi</span>
                                        <?php endif; ?>
                                        <div style="margin-top:3px; font-size:11.5px; color:#475569;"><?= mte_ttd_e(mte_ttd_format_waktu_indo($rw['disetujui_pada'])) ?></div>
                                    </td>
                                    <td>
                                        <a class="admin-button admin-button-quiet" href="<?= mte_ttd_e(mte_ttd_verify_url((string) $rw['kode_verifikasi'])) ?>" target="_blank" rel="noopener">Ceklist &amp; PDF ↗</a>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </section>
        <?php endif; ?>
    <?php endif; ?>
</main>
</body>
</html>
