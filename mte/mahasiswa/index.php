<?php
if (!defined('MTE_PORTAL_ROUTED')) {
    // Self-bootstrap when accessed directly (Apache DirectoryIndex bypass)
    define('MTE_PORTAL_ROUTED', true);
    require_once dirname(__DIR__) . '/includes/portal_lib.php';

    // Variables normally set by the front controller
    $jalurScript = str_replace('\\', '/', (string) ($_SERVER['SCRIPT_NAME'] ?? ''));
    $basePath = rtrim(str_replace('\\', '/', dirname(dirname($jalurScript))), '/');
    if ($basePath === '.' || $basePath === '/') { $basePath = ''; }
    $assetPath = $basePath . '/simulasi_assets';

    // Helper functions normally defined in the front controller
    if (!function_exists('mteEscape')) {
        function mteEscape(string $teks): string {
            return htmlspecialchars($teks, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        }
    }
    if (!function_exists('mteAdminBrand')) {
        function mteAdminBrand(string $subtitle): void {
            ?>
            <span class="admin-brand-mark">MTE</span>
            <span><strong>Magister Teknik Elektro</strong><small><?= mteEscape($subtitle) ?></small></span>
            <?php
        }
    }
    if (!function_exists('mteIcon')) {
        function mteIcon(string $assetPath, string $name): void {
            $iconHref = mteEscape($assetPath . '/portal-icons.svg?v=3#' . rawurlencode($name));
            ?>
            <svg class="ui-icon" width="18" height="18" aria-hidden="true" focusable="false" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><use href="<?= $iconHref ?>"/></svg>
            <?php
        }
    }
    header('X-Robots-Tag: noindex, nofollow');
}
require_once dirname(__DIR__) . '/kelola-komisi/komisi_lib.php';
date_default_timezone_set('Asia/Jakarta');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: no-store');

/* ---- helpers ---- */
function mhs_link(array $params = []): string
{
    return './' . ($params ? '?' . http_build_query($params) : '');
}
function mhs_csrf_field(): string
{
    return '<input type="hidden" name="csrf_token" value="' . mtk_escape(mte_portal_csrf_token()) . '">';
}
function mhs_redirect(string $msg): void
{
    $_SESSION['mte_mhs_flash'] = $msg;
    header('Location: ' . mhs_link());
    exit;
}
function mhs_badge(string $value, string $label): string
{
    return '<span class="komisi-badge is-' . mtk_escape($value) . '">' . mtk_escape($label) . '</span>';
}

/* ---- bootstrap ---- */
$fatal = '';
try {
    mtk_bootstrap();
} catch (Throwable $e) {
    error_log('[MTE Mhs] bootstrap: ' . $e->getMessage());
    $fatal = 'Modul komisi belum dapat dimuat. Hubungi admin.';
}

/* ---- session ---- */
mte_portal_session_start();
$mhsId = $_SESSION['mte_mhs_id'] ?? 0;
$mhsEmail = $_SESSION['mte_mhs_email'] ?? '';
$view = 'login';

if ($mhsId && $fatal === '') {
    $check = mte_portal_one('SELECT id FROM mte_komisi_mahasiswa WHERE id=?', 'i', [$mhsId]);
    if ($check) {
        $view = 'dashboard';
    } else {
        unset($_SESSION['mte_mhs_id'], $_SESSION['mte_mhs_email']);
        $mhsId = 0;
    }
}

$error = '';
$flash = $_SESSION['mte_mhs_flash'] ?? '';
unset($_SESSION['mte_mhs_flash']);
$otpSent = false;
$otpEmail = '';

/* ---- POST ---- */
if ($fatal === '' && ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    try {
        mte_portal_require_csrf();
        $action = $_POST['action'] ?? '';

        if ($action === 'send_otp') {
            $email = trim($_POST['email'] ?? '');
            if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
                throw new InvalidArgumentException('Masukkan alamat email yang valid.');
            }
            $row = mte_portal_one('SELECT id, nama FROM mte_komisi_mahasiswa WHERE email=?', 's', [$email]);
            if (!$row) {
                throw new InvalidArgumentException('Email tidak terdaftar di sistem komisi tesis. Hubungi admin prodi.');
            }
            $otp = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
            $_SESSION['mte_mhs_otp'] = $otp;
            $_SESSION['mte_mhs_otp_email'] = $email;
            $_SESSION['mte_mhs_otp_id'] = (int) $row['id'];
            $_SESSION['mte_mhs_otp_time'] = time();
            require_once __DIR__ . '/mailer.php';
            mte_mhs_send_otp($email, $row['nama'], $otp);
            $otpSent = true;
            $otpEmail = $email;

        } elseif ($action === 'verify_otp') {
            $code = trim($_POST['otp'] ?? '');
            $sessOtp = $_SESSION['mte_mhs_otp'] ?? '';
            $sessTime = $_SESSION['mte_mhs_otp_time'] ?? 0;
            if ($sessOtp === '' || $code === '') {
                throw new InvalidArgumentException('Masukkan kode OTP yang dikirim ke email Anda.');
            }
            if (time() - $sessTime > 600) {
                unset($_SESSION['mte_mhs_otp'], $_SESSION['mte_mhs_otp_email'], $_SESSION['mte_mhs_otp_id'], $_SESSION['mte_mhs_otp_time']);
                throw new InvalidArgumentException('Kode OTP sudah kedaluwarsa. Silakan minta ulang.');
            }
            if (!hash_equals($sessOtp, $code)) {
                throw new InvalidArgumentException('Kode OTP tidak sesuai. Periksa email Anda.');
            }
            $_SESSION['mte_mhs_id'] = $_SESSION['mte_mhs_otp_id'];
            $_SESSION['mte_mhs_email'] = $_SESSION['mte_mhs_otp_email'];
            unset($_SESSION['mte_mhs_otp'], $_SESSION['mte_mhs_otp_email'], $_SESSION['mte_mhs_otp_id'], $_SESSION['mte_mhs_otp_time']);
            mhs_redirect('Login berhasil. Selamat datang!');

        } elseif ($action === 'logout') {
            unset($_SESSION['mte_mhs_id'], $_SESSION['mte_mhs_email']);
            mhs_redirect('Anda telah keluar.');

        } elseif ($action === 'save_praproposal') {
            if (!$mhsId) {
                throw new RuntimeException('Silakan login terlebih dahulu.');
            }
            mtk_save_praproposal($mhsId, $_POST);
            mhs_redirect('Data pra-proposal berhasil disimpan.');

        } elseif ($action === 'save_link_drive') {
            if (!$mhsId) {
                throw new RuntimeException('Silakan login terlebih dahulu.');
            }
            $jenis = $_POST['jenis'] ?? '';
            $linkDrive = trim($_POST['link_drive'] ?? '');
            mtk_save_link_drive($mhsId, $jenis, $linkDrive);
            mhs_redirect('Link Google Drive untuk tahap "' . (mtk_tahap_defs()[$jenis] ?? '') . '" berhasil disimpan.');

        } else {
            throw new InvalidArgumentException('Aksi tidak dikenali.');
        }
    } catch (InvalidArgumentException $e) {
        $error = $e->getMessage();
        if (str_contains($action ?? '', 'otp')) {
            $otpSent = ($action === 'verify_otp');
            $otpEmail = $_SESSION['mte_mhs_otp_email'] ?? ($_POST['email'] ?? '');
        }
    } catch (RuntimeException $e) {
        $error = $e->getMessage();
    } catch (Throwable $e) {
        error_log('[MTE Mhs] ' . $e->getMessage());
        $error = 'Terjadi kesalahan. Silakan coba lagi.';
    }
}

/* ---- data dashboard ---- */
$mhs = null;
$dosen = [];
if ($view === 'dashboard' && $mhsId) {
    try {
        $mhs = mtk_mahasiswa($mhsId);
        if (!$mhs) {
            $view = 'login';
            unset($_SESSION['mte_mhs_id'], $_SESSION['mte_mhs_email']);
        } else {
            $dosen = mtk_dosen_list();
        }
    } catch (Throwable $e) {
        error_log('[MTE Mhs] ' . $e->getMessage());
        $fatal = 'Data belum dapat dimuat. Silakan coba lagi.';
    }
}
$formsBaseUrl = '../kelola-komisi/forms';
?><!doctype html>
<html lang="id">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="color-scheme" content="light">
<title>Portal Mahasiswa · Komisi Tesis MTE UNSOED</title>
<link rel="icon" type="image/svg+xml" href="<?= mtk_escape($assetPath) ?>/unsoed-favicon.svg?v=1">
<link rel="stylesheet" href="<?= mtk_escape($assetPath) ?>/portal-admin.css?v=16">
<link rel="stylesheet" href="<?= mtk_escape($assetPath) ?>/portal-brand.css?v=2">
<link rel="stylesheet" href="mhs.css?v=2">
</head>
<body class="admin-page mhs-app">
<header class="admin-header no-print">
    <a class="admin-brand" href="<?= mtk_escape(mhs_link()) ?>">
        <?php mteAdminBrand('Portal mahasiswa · komisi tesis'); ?>
    </a>
    <?php if ($mhsId): ?>
    <div class="admin-header-actions">
        <span class="mhs-user"><?= mtk_escape($mhsEmail) ?></span>
        <form method="post">
            <?= mhs_csrf_field() ?>
            <input type="hidden" name="action" value="logout">
            <button class="admin-button admin-button-quiet" type="submit"><?php mteIcon($assetPath, 'keluar'); ?> Keluar</button>
        </form>
    </div>
    <?php endif; ?>
</header>
<main class="mhs-main">

<?php if ($flash): ?><div class="admin-alert admin-alert-success" role="status"><?= mtk_escape($flash) ?></div><?php endif; ?>
<?php if ($error): ?><div class="admin-alert admin-alert-error" role="alert"><?= mtk_escape($error) ?></div><?php endif; ?>

<?php if ($fatal): ?>
    <div class="admin-alert admin-alert-error" role="alert"><?= mtk_escape($fatal) ?></div>

<?php elseif ($view === 'login'): ?>
    <div class="mhs-login-box">
        <h1>Login Mahasiswa</h1>
        <p>Masukkan email yang terdaftar di sistem komisi tesis. Kode OTP akan dikirim ke email Anda.</p>
        <?php if (!$otpSent): ?>
            <form method="post" class="login-form">
                <?= mhs_csrf_field() ?>
                <input type="hidden" name="action" value="send_otp">
                <label>Email
                    <input type="email" name="email" required placeholder="nama@mhs.unsoed.ac.id" autofocus value="<?= mtk_escape($otpEmail) ?>">
                </label>
                <button type="submit" class="admin-button admin-button-primary mhs-full">Kirim kode OTP</button>
            </form>
        <?php else: ?>
            <form method="post" class="login-form">
                <?= mhs_csrf_field() ?>
                <input type="hidden" name="action" value="verify_otp">
                <p class="mhs-otp-info">Kode OTP telah dikirim ke <strong><?= mtk_escape($otpEmail) ?></strong>. Berlaku 10 menit.</p>
                <label>Kode OTP (6 digit)
                    <input type="text" name="otp" required maxlength="6" inputmode="numeric" pattern="[0-9]{6}" placeholder="000000" autofocus autocomplete="one-time-code">
                </label>
                <button type="submit" class="admin-button admin-button-primary mhs-full">Verifikasi</button>
            </form>
            <form method="post" class="mhs-resend">
                <?= mhs_csrf_field() ?>
                <input type="hidden" name="action" value="send_otp">
                <input type="hidden" name="email" value="<?= mtk_escape($otpEmail) ?>">
                <button type="submit" class="admin-button admin-button-quiet">Kirim ulang OTP</button>
            </form>
        <?php endif; ?>
    </div>

<?php elseif ($view === 'dashboard' && $mhs): ?>
    <?php
    $tPra = $mhs['tahap']['praproposal'];
    $spkNomor = $tPra['nomor_spk'] ?? '';
    $spkForms = mtk_available_forms('_spk'); // kosong, tapi FTS-4A diambil manual di bawah
    // Cek apakah FTS-4A ada di disk
    $spkFile = 'FTS-4A_SPK_Pembimbing_Tesis.docx';
    $spkFileExists = is_file(dirname(__DIR__) . '/kelola-komisi/forms/' . $spkFile);
    // Tahapan selain praproposal
    $tahapLanjutan = ['proposal' => 'Seminar Proposal', 'hasil' => 'Seminar Hasil', 'ujian' => 'Ujian Tesis'];
    ?>

    <div class="mhs-welcome">
        <h1>Halo, <?= mtk_escape($mhs['nama']) ?>!</h1>
        <p class="komisi-muted"><?= mtk_escape($mhs['nim']) ?><?= $mhs['angkatan'] !== '' ? ' · Angkatan ' . mtk_escape($mhs['angkatan']) : '' ?><?= $mhs['peminatan'] !== '' ? ' · ' . mtk_escape(mtk_peminatan()[$mhs['peminatan']]) : '' ?></p>
        <?= mhs_badge($mhs['status'], mtk_status_mhs()[$mhs['status']]) ?>
    </div>

    <h2 class="mhs-section-title">Tahapan Pelaksanaan Tesis</h2>

    <?php // ===== STEP 1: PRA-PROPOSAL ===== ?>
    <section class="mhs-stage">
        <div class="mhs-stage-head">
            <h3><span class="mhs-stage-no">1</span> Pra-Proposal</h3>
            <?= mhs_badge($tPra['status'], mtk_status_tahap()[$tPra['status']]) ?>
        </div>
        <div class="mhs-stage-body">
            <p class="mhs-help">Isi judul tesis, pilih dosen pembimbing utama, unggah semua berkas persyaratan (termasuk FNT-1) ke <strong>Google Drive</strong>, lalu paste link Drive di bawah.</p>

            <?php // Template form downloads praproposal ?>
            <?php $formsPra = mtk_available_forms('praproposal'); ?>
            <?php if ($formsPra): ?>
            <div class="mhs-forms-block">
                <strong>📋 Unduh template form:</strong>
                <div class="mhs-forms-list">
                    <?php foreach ($formsPra as $f): ?>
                        <a class="mhs-form-link" href="<?= mtk_escape($formsBaseUrl . '/' . $f['file']) ?>" download>
                            📄 <?= mtk_escape($f['label']) ?>
                        </a>
                    <?php endforeach; ?>
                </div>
            </div>
            <?php endif; ?>

            <form method="post" class="admin-form mhs-praproposal-form">
                <?= mhs_csrf_field() ?>
                <input type="hidden" name="action" value="save_praproposal">

                <label>Judul Tesis <span class="komisi-req">*</span>
                    <textarea name="judul" rows="2" maxlength="500" required placeholder="Masukkan judul atau rencana topik tesis Anda"><?= mtk_escape($mhs['judul']) ?></textarea>
                </label>

                <label>Dosen Pembimbing Utama <span class="komisi-req">*</span>
                    <select name="pembimbing1" required>
                        <option value="">— pilih dosen —</option>
                        <?php
                        $opsi = $dosen;
                        if ($mhs['pembimbing1'] !== '' && !in_array($mhs['pembimbing1'], $opsi, true)) {
                            $opsi[] = $mhs['pembimbing1'];
                        }
                        foreach ($opsi as $nama): ?>
                            <option value="<?= mtk_escape($nama) ?>" <?= $mhs['pembimbing1'] === $nama ? 'selected' : '' ?>><?= mtk_escape($nama) ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>

                <?php $drivePra = $tPra['link_drive'] ?? ''; ?>
                <label>Link Google Drive Berkas Pra-Proposal
                    <input type="url" name="link_drive" value="<?= mtk_escape($drivePra) ?>" placeholder="https://drive.google.com/drive/folders/..." maxlength="500">
                </label>
                <small class="komisi-muted">Paste link folder Google Drive yang berisi semua berkas persyaratan pra-proposal (FNT-1, dll.).</small>

                <div class="komisi-form-actions" style="margin-top:.75rem">
                    <button type="submit" class="admin-button admin-button-primary">Simpan Pra-Proposal</button>
                </div>
            </form>

            <?php // Info from admin/komisi ?>
            <?php if ($tPra['catatan'] !== ''): ?><p class="mhs-stage-extra"><strong>Catatan dari komisi:</strong> <?= nl2br(mtk_escape($tPra['catatan'])) ?></p><?php endif; ?>
        </div>
    </section>

    <?php // ===== STEP SPK: SPK PEMBIMBING TESIS ===== ?>
    <section class="mhs-stage mhs-stage-spk">
        <div class="mhs-stage-head">
            <h3><span class="mhs-stage-no">📋</span> SPK Pembimbing Tesis</h3>
            <?php if ($spkNomor !== ''): ?>
                <span class="komisi-badge is-lulus">Terbit</span>
            <?php else: ?>
                <span class="komisi-badge is-belum">Menunggu</span>
            <?php endif; ?>
        </div>
        <div class="mhs-stage-body">
            <div class="komisi-meta">
                <div><small>Pembimbing I (Ketua Komisi)</small><strong><?= $mhs['pembimbing1'] !== '' ? mtk_escape($mhs['pembimbing1']) : '<span class="komisi-muted">Belum ditetapkan</span>' ?></strong></div>
                <div><small>Pembimbing II (Pendamping)</small><strong><?= $mhs['pembimbing2'] !== '' ? mtk_escape($mhs['pembimbing2']) : '<span class="komisi-muted">Menunggu penetapan komisi</span>' ?></strong></div>
            </div>

            <?php if ($spkNomor !== ''): ?>
                <dl class="mhs-stage-info mhs-stage-nomor">
                    <div><dt>Nomor SPK</dt><dd><?= mtk_escape($spkNomor) ?></dd></div>
                </dl>
                <?php if ($spkFileExists): ?>
                <div class="mhs-forms-block">
                    <strong>📄 Unduh template SPK:</strong>
                    <div class="mhs-forms-list">
                        <a class="mhs-form-link" href="<?= mtk_escape($formsBaseUrl . '/' . $spkFile) ?>" download>
                            📄 FTS-4A — SPK Pembimbing Tesis
                        </a>
                    </div>
                </div>
                <?php endif; ?>
            <?php else: ?>
                <p class="komisi-muted">SPK akan diterbitkan oleh bapendik setelah komisi pembimbing disetujui. Nomor SPK dan template form akan muncul di sini.</p>
            <?php endif; ?>
        </div>
    </section>

    <?php // ===== STEP 2–4: SEMINAR PROPOSAL, SEMINAR HASIL, UJIAN TESIS ===== ?>
    <?php $nomor = 1; foreach ($tahapLanjutan as $jenis => $label): $t = $mhs['tahap'][$jenis]; $nomor++; ?>
        <?php $forms = mtk_available_forms($jenis); ?>
        <section class="mhs-stage">
            <div class="mhs-stage-head">
                <h3><span class="mhs-stage-no"><?= $nomor ?></span> <?= mtk_escape($label) ?></h3>
                <?= mhs_badge($t['status'], mtk_status_tahap()[$t['status']]) ?>
            </div>
            <div class="mhs-stage-body">
                <?php // Template form downloads ?>
                <?php if ($forms): ?>
                <div class="mhs-forms-block">
                    <strong>📋 Unduh template form:</strong>
                    <div class="mhs-forms-list">
                        <?php foreach ($forms as $f): ?>
                            <a class="mhs-form-link" href="<?= mtk_escape($formsBaseUrl . '/' . $f['file']) ?>" download>
                                📄 <?= mtk_escape($f['label']) ?>
                            </a>
                        <?php endforeach; ?>
                    </div>
                </div>
                <?php endif; ?>

                <?php // Drive link input ?>
                <div class="mhs-drive-block">
                    <strong>📁 Link Google Drive berkas Anda:</strong>
                    <?php $drive = $t['link_drive'] ?? ''; ?>
                    <?php if ($drive !== ''): ?>
                        <p class="mhs-drive-current">
                            <a href="<?= mtk_escape($drive) ?>" target="_blank" rel="noopener"><?= mtk_escape(mb_strimwidth($drive, 0, 70, '…', 'UTF-8')) ?></a>
                        </p>
                    <?php endif; ?>
                    <form method="post" class="admin-form mhs-drive-form">
                        <?= mhs_csrf_field() ?>
                        <input type="hidden" name="action" value="save_link_drive">
                        <input type="hidden" name="jenis" value="<?= mtk_escape($jenis) ?>">
                        <div class="mhs-drive-row">
                            <input type="url" name="link_drive" value="<?= mtk_escape($drive) ?>" placeholder="https://drive.google.com/drive/folders/..." maxlength="500">
                            <button type="submit" class="admin-button admin-button-primary">Simpan</button>
                        </div>
                        <small class="komisi-muted">Paste link folder Google Drive yang berisi berkas tahap ini.</small>
                    </form>
                </div>

                <?php // Info from admin ?>
                <dl class="mhs-stage-info">
                    <div><dt>Tanggal</dt><dd><?= $t['tanggal'] ? mtk_escape(date('d M Y', strtotime($t['tanggal']))) : '—' ?></dd></div>
                    <div><dt>Tempat</dt><dd><?= $t['tempat'] !== '' ? mtk_escape($t['tempat']) : '—' ?></dd></div>
                    <div><dt>Nilai</dt><dd><?= $t['nilai'] !== '' ? mtk_escape($t['nilai']) : '—' ?></dd></div>
                </dl>
                <?php if ($t['penguji'] !== ''): ?><p class="mhs-stage-extra"><strong>Penguji:</strong> <?= mtk_escape($t['penguji']) ?></p><?php endif; ?>
                <?php if ($t['catatan'] !== ''): ?><p class="mhs-stage-extra"><strong>Catatan:</strong> <?= nl2br(mtk_escape($t['catatan'])) ?></p><?php endif; ?>

                <?php // Nomor BA & SPK from bapendik ?>
                <?php $ba = $t['nomor_ba'] ?? ''; $spk = $t['nomor_spk'] ?? ''; ?>
                <?php if ($ba !== '' || $spk !== ''): ?>
                <dl class="mhs-stage-info mhs-stage-nomor">
                    <?php if ($ba !== ''): ?><div><dt>No. Berita Acara</dt><dd><?= mtk_escape($ba) ?></dd></div><?php endif; ?>
                    <?php if ($spk !== ''): ?><div><dt>No. SPK</dt><dd><?= mtk_escape($spk) ?></dd></div><?php endif; ?>
                </dl>
                <?php endif; ?>
            </div>
        </section>
    <?php endforeach; ?>

<?php endif; ?>
</main>
<footer class="mhs-footer">Magister Teknik Elektro · Universitas Jenderal Soedirman</footer>
</body>
</html>
