<?php
$mteAdminUserId = 0;
if (!empty($_COOKIE['MTEPORTALSESSID']) && preg_match('/^[A-Za-z0-9,-]{16,128}$/', $_COOKIE['MTEPORTALSESSID'])) {
    session_name('MTEPORTALSESSID');
    session_id($_COOKIE['MTEPORTALSESSID']);
    @session_start(['read_and_close' => true, 'use_cookies' => 0]);
    $mteAdminUserId = (int)($_SESSION['mte_portal_user_id'] ?? 0);
    $_SESSION = [];
}
ini_set('session.use_cookies', '1');

session_name('PHPSESSID');
if (!empty($_COOKIE['PHPSESSID']) && preg_match('/^[A-Za-z0-9,-]{16,128}$/', $_COOKIE['PHPSESSID'])) {
    session_id($_COOKIE['PHPSESSID']);
} else {
    session_id(session_create_id());
}
session_set_cookie_params([
    'lifetime' => 0,
    'path' => '/',
    'httponly' => true,
    'samesite' => 'Lax',
]);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/mailer.php';

if (isset($_GET['logout'])) {
    unset($_SESSION['user'], $_SESSION['pending_otp']);
    $_SESSION['komisi_logged_out'] = true;
    header('Location: ' . base_url(''));
    exit;
}

$fromAdmin = (($_GET['from'] ?? '') === 'admin');
if ($fromAdmin) {
    unset($_SESSION['komisi_logged_out']);
}

if ($mteAdminUserId > 0 && (empty($_SESSION['komisi_logged_out']) || $fromAdmin)) {
    $chkAdmin = getDB()->prepare('SELECT id FROM mte_portal_users WHERE id = ? AND active = 1 LIMIT 1');
    $chkAdmin->execute([$mteAdminUserId]);
    if ($chkAdmin->fetchColumn()) {
        $cur = current_user();
        if (!$cur || ($cur['role'] ?? '') !== 'bapendik') {
            $bpdStmt = getDB()->query("SELECT id, nama, email, role, nim, no_hp FROM mte_tesis_users WHERE role = 'bapendik' ORDER BY id ASC LIMIT 1");
            if ($bpdUser = $bpdStmt->fetch()) {
                $_SESSION['user'] = $bpdUser;
            }
        }
        if ($fromAdmin) {
            header('Location: ' . base_url('bapendik/dashboard'));
            exit;
        }
    }
}

if ($user = current_user()) {
    header('Location: ' . base_url($user['role'] === 'bapendik' ? 'bapendik/dashboard' : 'mahasiswa/dashboard'));
    exit;
}

function issue_login_otp(array $pendingData): array {
    $otp = str_pad((string)random_int(0, 999999), 6, '0', STR_PAD_LEFT);
    $pendingData['otp_hash'] = password_hash($otp, PASSWORD_DEFAULT);
    $pendingData['expires_at'] = time() + 600;
    [$ok, $msg] = send_otp_email($pendingData['email'], $pendingData['nama'], $otp);
    if ($ok) {
        $_SESSION['pending_otp'] = $pendingData;
    }
    return [$ok, $msg];
}

function fetch_user_with_profile(PDO $pdo, int $userId): ?array {
    $stmt = $pdo->prepare('
        SELECT u.*,
               COALESCE(m.nama_lengkap, u.nama) AS nama,
               COALESCE(m.nim, u.nim) AS nim,
               COALESCE(m.no_hp, u.no_hp) AS no_hp,
               m.id AS mahasiswa_profile_id
        FROM mte_tesis_users u
        LEFT JOIN mte_tesis_mahasiswa m ON m.user_id = u.id
        WHERE u.id = ?
        LIMIT 1
    ');
    $stmt->execute([$userId]);
    $row = $stmt->fetch();
    if ($row) {
        unset($row['password_hash']);
    }
    return $row ?: null;
}

$error = '';
$info = '';
$pdo = getDB();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $aksi = $_POST['aksi'] ?? 'login_password';

    if ($aksi === 'cancel_otp') {
        unset($_SESSION['pending_otp']);
        header('Location: ./');
        exit;
    }

    if ($aksi === 'resend_otp') {
        $pending = $_SESSION['pending_otp'] ?? null;
        if (!$pending) {
            $error = 'Sesi OTP tidak ditemukan. Silakan masuk ulang.';
        } else {
            [$ok, $msg] = issue_login_otp($pending);
            if ($ok) {
                $info = 'Kode OTP baru telah dikirim ke ' . $pending['email'] . '.';
            } else {
                $error = $msg;
            }
        }
    } elseif ($aksi === 'verify_otp') {
        $pending = $_SESSION['pending_otp'] ?? null;
        $otpInput = trim($_POST['otp'] ?? '');
        if (!$pending) {
            $error = 'Sesi OTP telah berakhir. Silakan ulangi proses masuk.';
        } elseif (time() > (int)$pending['expires_at']) {
            unset($_SESSION['pending_otp']);
            $error = 'Kode OTP kedaluwarsa. Silakan masuk kembali.';
        } elseif (!preg_match('/^\d{6}$/', $otpInput) || !password_verify($otpInput, $pending['otp_hash'])) {
            $error = 'Kode OTP tidak valid.';
        } else {
            $userId = $pending['user_id'] ? (int)$pending['user_id'] : 0;
            if ($userId === 0 && !empty($pending['mhs_id'])) {
                $pdo->beginTransaction();
                try {
                    $chk = $pdo->prepare('SELECT id FROM mte_tesis_users WHERE email = ? LIMIT 1');
                    $chk->execute([$pending['email']]);
                    $existingId = $chk->fetchColumn();
                    if ($existingId) {
                        $userId = (int)$existingId;
                    } else {
                        $defaultHash = password_hash('12345678', PASSWORD_BCRYPT);
                        $pdo->prepare('INSERT INTO mte_tesis_users (nama, email, password_hash, role, nim, no_hp) VALUES (?, ?, ?, "mahasiswa", ?, ?)')
                            ->execute([$pending['nama'], $pending['email'], $defaultHash, $pending['nim'], $pending['no_hp']]);
                        $userId = (int)$pdo->lastInsertId();
                    }
                    $pdo->prepare('UPDATE mte_tesis_mahasiswa SET user_id = ? WHERE id = ?')
                        ->execute([$userId, (int)$pending['mhs_id']]);
                    $pdo->commit();
                } catch (Throwable $e) {
                    $pdo->rollBack();
                    $error = 'Gagal mengaktifkan akun mahasiswa.';
                    $userId = 0;
                }
            }

            if ($userId > 0) {
                $userRow = fetch_user_with_profile($pdo, $userId);
                if ($userRow) {
                    unset($_SESSION['pending_otp']);
                    $_SESSION['user'] = $userRow;
                    header('Location: ' . base_url('mahasiswa/dashboard'));
                    exit;
                }
                $error = 'Akun pengguna tidak ditemukan.';
            }
        }
    } else {
        $email = trim($_POST['email'] ?? '');
        $password = $_POST['password'] ?? '';

        $stmt = $pdo->prepare('
            SELECT u.*,
                   COALESCE(m.nama_lengkap, u.nama) AS nama_tampil,
                   COALESCE(m.nim, u.nim) AS nim_tampil,
                   COALESCE(m.no_hp, u.no_hp) AS no_hp_tampil,
                   m.id AS mhs_id
            FROM mte_tesis_users u
            LEFT JOIN mte_tesis_mahasiswa m ON m.user_id = u.id
            WHERE u.email = ?
            LIMIT 1
        ');
        $stmt->execute([$email]);
        $user = $stmt->fetch();

        if ($user) {
            if (!password_verify($password, $user['password_hash'])) {
                $error = 'Email atau kata sandi salah.';
            } elseif ($user['role'] === 'bapendik') {
                unset($user['password_hash']);
                $user['nama'] = $user['nama_tampil'];
                $user['nim'] = $user['nim_tampil'];
                $user['no_hp'] = $user['no_hp_tampil'];
                $_SESSION['user'] = $user;
                header('Location: ' . base_url('bapendik/dashboard'));
                exit;
            } else {
                [$ok, $msg] = issue_login_otp([
                    'user_id' => (int)$user['id'],
                    'mhs_id'  => $user['mhs_id'] ? (int)$user['mhs_id'] : null,
                    'email'   => $user['email'],
                    'nama'    => $user['nama_tampil'],
                    'nim'     => $user['nim_tampil'],
                    'no_hp'   => $user['no_hp_tampil'],
                ]);
                if ($ok) {
                    $info = 'Kode OTP 6 digit telah dikirim ke ' . $user['email'] . '.';
                } else {
                    $error = $msg;
                }
            }
        } else {
            // Cek master mahasiswa jika belum pernah mengaktifkan akun di mte_tesis_users
            $stmtM = $pdo->prepare('SELECT * FROM mte_tesis_mahasiswa WHERE email = ? LIMIT 1');
            $stmtM->execute([$email]);
            $mhs = $stmtM->fetch();
            if ($mhs && $password === '12345678') {
                [$ok, $msg] = issue_login_otp([
                    'user_id' => null,
                    'mhs_id'  => (int)$mhs['id'],
                    'email'   => $mhs['email'],
                    'nama'    => $mhs['nama_lengkap'],
                    'nim'     => $mhs['nim'],
                    'no_hp'   => $mhs['no_hp'],
                ]);
                if ($ok) {
                    $info = 'Kode OTP 6 digit telah dikirim ke ' . $mhs['email'] . '.';
                } else {
                    $error = $msg;
                }
            } else {
                $error = 'Email atau kata sandi salah.';
            }
        }
    }
}

$pendingOtp = $_SESSION['pending_otp'] ?? null;
$pageTitle = 'Masuk - ' . APP_NAME;
require_once __DIR__ . '/../includes/header.php';
?>
<div class="row g-4 align-items-center">
  <div class="col-lg-7">
    <div class="card p-4">
      <span class="badge bg-primary mb-2 align-self-start">Portal Tesis v1</span>
      <h3 class="fw-bold mb-3">Portal Administrasi Tesis</h3>
      <ul class="list-unstyled vstack gap-2 small text-muted mb-0">
        <li><i class="bi bi-check-circle-fill text-success me-2"></i><strong>Template Form Terpusat:</strong> Bapendik mengunggah seluruh template form resmi, dan mahasiswa mengunduhnya langsung dari beranda mahasiswa.</li>
        <li><i class="bi bi-check-circle-fill text-success me-2"></i><strong>Pengajuan &amp; Cetak SPK:</strong> Mahasiswa mengunggah berkas pengajuan; Bapendik memverifikasi, menetapkan pembimbing &amp; Nomor SPK, serta mencetak SPK.</li>
        <li><i class="bi bi-check-circle-fill text-success me-2"></i><strong>Keamanan 2 Lapis (Mahasiswa):</strong> Login mahasiswa menggunakan kata sandi dan kode OTP yang dikirim ke email Unsoed terdaftar.</li>
      </ul>
    </div>
  </div>
  <div class="col-lg-5">
    <div class="card p-4">
      <?php if ($pendingOtp): ?>
        <h4 class="fw-bold mb-2">Verifikasi OTP Email</h4>
        <p class="small text-muted mb-3">
          Masukkan kode OTP 6 digit yang dikirim ke <strong><?= e($pendingOtp['email']) ?></strong>.
        </p>
        <?php if ($error): ?><div class="alert alert-danger small py-2"><?= e($error) ?></div><?php endif; ?>
        <?php if ($info): ?><div class="alert alert-success small py-2"><?= e($info) ?></div><?php endif; ?>
        <form method="post" class="mb-2">
          <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
          <input type="hidden" name="aksi" value="verify_otp">
          <div class="mb-3">
            <label class="form-label small fw-semibold">Kode OTP (6 Digit)</label>
            <input type="text" name="otp" class="form-control text-center fw-bold fs-5" maxlength="6" pattern="\d{6}" inputmode="numeric" placeholder="000000" required autofocus>
          </div>
          <button type="submit" class="btn btn-primary w-100 fw-semibold">Verifikasi &amp; Masuk</button>
        </form>
        <div class="d-flex justify-content-between gap-2 mt-2">
          <form method="post" class="flex-fill">
            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
            <input type="hidden" name="aksi" value="resend_otp">
            <button type="submit" class="btn btn-outline-secondary btn-sm w-100">Kirim Ulang OTP</button>
          </form>
          <form method="post" class="flex-fill">
            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
            <input type="hidden" name="aksi" value="cancel_otp">
            <button type="submit" class="btn btn-outline-danger btn-sm w-100">Ganti Akun</button>
          </form>
        </div>
      <?php else: ?>
        <h4 class="fw-bold mb-3">Masuk ke Portal Tesis</h4>
        <?php if ($error): ?><div class="alert alert-danger small py-2"><?= e($error) ?></div><?php endif; ?>
        <?php if ($info): ?><div class="alert alert-info small py-2"><?= e($info) ?></div><?php endif; ?>
        <form method="post">
          <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
          <input type="hidden" name="aksi" value="login_password">
          <div class="mb-3">
            <label class="form-label small fw-semibold">Email Unsoed</label>
            <input type="email" name="email" class="form-control" required placeholder="nama@mhs.unsoed.ac.id">
          </div>
          <div class="mb-3">
            <label class="form-label small fw-semibold">Kata Sandi</label>
            <input type="password" name="password" class="form-control" required>
          </div>
          <button type="submit" class="btn btn-primary w-100 fw-semibold">Lanjut</button>
        </form>
      <?php endif; ?>
    </div>
  </div>
</div>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
