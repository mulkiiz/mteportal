<?php
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/helpers.php';

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $nama = trim($_POST['nama'] ?? '');
    $nim = strtoupper(trim($_POST['nim'] ?? ''));
    $email = strtolower(trim($_POST['email'] ?? ''));
    $no_hp = trim($_POST['no_hp'] ?? '');
    $password = $_POST['password'] ?? '';

    if (!$nama || !$nim || !$email || !$no_hp || strlen($password) < 6) {
        $error = 'Semua kolom wajib diisi dan kata sandi minimal 6 karakter.';
    } else {
        $pdo = getDB();
        $cek = $pdo->prepare('SELECT id FROM mte_tesis_users WHERE email = ?');
        $cek->execute([$email]);
        if ($cek->fetch()) {
            $error = 'Email sudah terdaftar.';
        } else {
            $pdo->beginTransaction();
            try {
                $pdo->prepare('INSERT INTO mte_tesis_users (nama, email, password_hash, role, nim, no_hp) VALUES (?, ?, ?, "mahasiswa", ?, ?)')
                    ->execute([$nama, $email, password_hash($password, PASSWORD_BCRYPT), $nim, $no_hp]);
                $newUserId = (int)$pdo->lastInsertId();

                $cekMhs = $pdo->prepare('SELECT id FROM mte_tesis_mahasiswa WHERE nim = ? OR email = ? LIMIT 1');
                $cekMhs->execute([$nim, $email]);
                if ($mhsId = $cekMhs->fetchColumn()) {
                    $pdo->prepare('UPDATE mte_tesis_mahasiswa SET user_id = ?, nama_lengkap = ?, no_hp = ? WHERE id = ?')
                        ->execute([$newUserId, $nama, $no_hp, (int)$mhsId]);
                } else {
                    $parts = preg_split('/\s+/', $nama, 2);
                    $pdo->prepare('INSERT INTO mte_tesis_mahasiswa (user_id, firstname, lastname, nama_lengkap, email, nim, no_hp) VALUES (?, ?, ?, ?, ?, ?, ?)')
                        ->execute([$newUserId, $parts[0], $parts[1] ?? null, $nama, $email, $nim, $no_hp]);
                }
                $pdo->commit();
                set_flash('success', 'Registrasi berhasil! Silakan masuk.');
                header('Location: ../index.php');
                exit;
            } catch (Throwable $e) {
                $pdo->rollBack();
                $error = 'Gagal menyimpan data registrasi mahasiswa.';
            }
        }
    }
}

$pageTitle = 'Daftar Mahasiswa - ' . APP_NAME;
require_once __DIR__ . '/../../includes/header.php';
?>
<div class="row justify-content-center">
  <div class="col-md-6">
    <div class="card p-4">
      <h4 class="fw-bold mb-3">Registrasi Akun Mahasiswa</h4>
      <?php if ($error): ?><div class="alert alert-danger small"><?= e($error) ?></div><?php endif; ?>
      <form method="post">
        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
        <div class="mb-3"><label class="form-label small fw-semibold">Nama Lengkap</label><input type="text" name="nama" class="form-control" required></div>
        <div class="row">
          <div class="col-md-6 mb-3"><label class="form-label small fw-semibold">NIM</label><input type="text" name="nim" class="form-control" required></div>
          <div class="col-md-6 mb-3"><label class="form-label small fw-semibold">No. HP</label><input type="text" name="no_hp" class="form-control" required></div>
        </div>
        <div class="mb-3"><label class="form-label small fw-semibold">Email Unsoed</label><input type="email" name="email" class="form-control" required></div>
        <div class="mb-3"><label class="form-label small fw-semibold">Kata Sandi (min. 6 karakter)</label><input type="password" name="password" class="form-control" required minlength="6"></div>
        <div class="d-flex justify-content-between align-items-center">
          <a href="../index.php" class="small text-decoration-none">&larr; Kembali</a>
          <button type="submit" class="btn btn-primary">Daftar</button>
        </div>
      </form>
    </div>
  </div>
</div>
<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
