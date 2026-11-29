<?php
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/helpers.php';

$user = require_role(['mahasiswa']);
$pdo = getDB();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $currentPass = $_POST['current_password'] ?? '';
    $newPass     = $_POST['new_password'] ?? '';
    $confirmPass = $_POST['confirm_password'] ?? '';

    $stmtU = $pdo->prepare('SELECT password_hash FROM mte_tesis_users WHERE id = ? LIMIT 1');
    $stmtU->execute([(int)$user['id']]);
    $hash = $stmtU->fetchColumn();

    if (!$hash || !password_verify($currentPass, $hash)) {
        set_flash('danger', 'Kata sandi saat ini tidak sesuai.');
    } elseif (strlen($newPass) < 6) {
        set_flash('danger', 'Kata sandi baru minimal 6 karakter.');
    } elseif ($newPass !== $confirmPass) {
        set_flash('danger', 'Konfirmasi kata sandi baru tidak cocok.');
    } else {
        $pdo->prepare('UPDATE mte_tesis_users SET password_hash = ? WHERE id = ?')
            ->execute([password_hash($newPass, PASSWORD_BCRYPT), (int)$user['id']]);
        set_flash('success', 'Kata sandi berhasil diperbarui.');
    }
    header('Location: ubah_sandi.php');
    exit;
}

$pageTitle = 'Ubah Kata Sandi - ' . APP_NAME;
require_once __DIR__ . '/../../includes/header.php';
?>
<div class="row justify-content-center">
  <div class="col-md-6 col-lg-5">
    <div class="card p-4">
      <h4 class="fw-bold mb-1">Ubah Kata Sandi</h4>
      <p class="small text-muted mb-3">Ganti kata sandi akun mahasiswa Anda secara berkala demi keamanan.</p>
      <form method="post">
        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
        <div class="mb-2">
          <label class="form-label small fw-semibold">Kata Sandi Saat Ini</label>
          <input type="password" name="current_password" class="form-control form-control-sm" required>
        </div>
        <div class="mb-2">
          <label class="form-label small fw-semibold">Kata Sandi Baru (min. 6 karakter)</label>
          <input type="password" name="new_password" class="form-control form-control-sm" minlength="6" required>
        </div>
        <div class="mb-3">
          <label class="form-label small fw-semibold">Konfirmasi Kata Sandi Baru</label>
          <input type="password" name="confirm_password" class="form-control form-control-sm" minlength="6" required>
        </div>
        <div class="d-flex gap-2">
          <button type="submit" class="btn btn-primary btn-sm flex-fill fw-semibold">Simpan Kata Sandi</button>
          <a href="dashboard.php" class="btn btn-outline-secondary btn-sm">Kembali</a>
        </div>
      </form>
    </div>
  </div>
</div>
<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
