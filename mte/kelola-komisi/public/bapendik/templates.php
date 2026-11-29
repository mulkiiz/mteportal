<?php
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/helpers.php';

$user = require_role(['bapendik']);
$pdo = getDB();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $aksi = $_POST['aksi'] ?? '';

    if ($aksi === 'tambah_kategori') {
        $namaKat = trim($_POST['nama_kategori'] ?? '');
        $urutan = (int)($_POST['urutan'] ?? 1);
        if (!$namaKat) {
            set_flash('danger', 'Nama kategori/tahap wajib diisi.');
        } else {
            try {
                $pdo->prepare('INSERT INTO mte_tesis_kategori_dokumen (nama_kategori, urutan) VALUES (?, ?)')->execute([$namaKat, $urutan]);
                set_flash('success', "Kategori \"{$namaKat}\" berhasil ditambahkan.");
            } catch (PDOException $ex) {
                set_flash('danger', 'Kategori tersebut sudah ada.');
            }
        }
        header('Location: templates.php');
        exit;
    }

    if ($aksi === 'hapus_kategori') {
        $kid = (int)($_POST['id'] ?? 0);
        $pdo->prepare('DELETE FROM mte_tesis_kategori_dokumen WHERE id = ?')->execute([$kid]);
        set_flash('success', 'Kategori berhasil dihapus.');
        header('Location: templates.php');
        exit;
    }

    if ($aksi === 'upload') {
        $kategori = trim($_POST['kategori'] ?? '');
        $judul = trim($_POST['judul'] ?? '');
        $ket = trim($_POST['keterangan'] ?? '');

        if (!$kategori || !$judul) {
            set_flash('danger', 'Kategori dan Nama form template wajib diisi.');
        } else {
            $u = upload_file($_FILES['file_template'] ?? [], 'templates', 'TPL', ['pdf', 'doc', 'docx', 'dotx', 'xls', 'xlsx'], 20);
            if (!$u['ok']) {
                set_flash('danger', $u['error']);
            } else {
                $pdo->prepare('INSERT INTO mte_tesis_form_templates (kategori, judul, keterangan, file_path, nama_file_asli, diunggah_oleh) VALUES (?, ?, ?, ?, ?, ?)')
                    ->execute([$kategori, $judul, $ket ?: null, $u['path'], $u['orig_name'], $user['id']]);
                set_flash('success', 'Template form berhasil diunggah dan langsung tampil di halaman Mahasiswa.');
            }
        }
        header('Location: templates.php');
        exit;
    }

    if ($aksi === 'hapus') {
        $tid = (int)($_POST['id'] ?? 0);
        $stmt = $pdo->prepare('SELECT * FROM mte_tesis_form_templates WHERE id = ?');
        $stmt->execute([$tid]);
        if ($row = $stmt->fetch()) {
            @unlink(UPLOAD_BASE_DIR . '/' . $row['file_path']);
            $pdo->prepare('DELETE FROM mte_tesis_form_templates WHERE id = ?')->execute([$tid]);
            set_flash('success', 'Template dihapus.');
        }
        header('Location: templates.php');
        exit;
    }
}

$kategoriList = $pdo->query('SELECT * FROM mte_tesis_kategori_dokumen ORDER BY urutan ASC, nama_kategori ASC')->fetchAll();
$templates = $pdo->query('
    SELECT t.*
    FROM mte_tesis_form_templates t
    LEFT JOIN mte_tesis_kategori_dokumen k ON k.nama_kategori = t.kategori
    ORDER BY COALESCE(k.urutan, 999) ASC, t.created_at DESC
')->fetchAll();

$pageTitle = 'Unggah Template Form & Master Kategori - ' . APP_NAME;
require_once __DIR__ . '/../../includes/header.php';
?>
<h4 class="fw-bold mb-1">Kelola Master Kategori &amp; Template Form Mahasiswa</h4>
<p class="text-muted small mb-3">Kelola daftar Kategori / Tahap dokumen dan unggah template resmi agar otomatis muncul di akun Mahasiswa.</p>

<div class="row g-4">
  <div class="col-lg-4">
    <!-- Master Kategori / Tahap -->
    <div class="card p-4 mb-4">
      <h5 class="fw-bold mb-3"><i class="bi bi-tags me-1 text-primary"></i>Master Kategori / Tahap</h5>
      <form method="post" class="mb-3">
        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
        <input type="hidden" name="aksi" value="tambah_kategori">
        <div class="row g-2 mb-2">
          <div class="col-8">
            <input type="text" name="nama_kategori" class="form-control form-control-sm" required placeholder="Nama kategori/tahap baru...">
          </div>
          <div class="col-4">
            <input type="number" name="urutan" class="form-control form-control-sm" value="<?= count($kategoriList) + 1 ?>" min="1" title="Urutan tampil">
          </div>
        </div>
        <button type="submit" class="btn btn-outline-primary btn-sm w-100 fw-semibold">Tambah Kategori</button>
      </form>

      <ul class="list-group list-group-flush small">
        <?php foreach ($kategoriList as $k): ?>
          <li class="list-group-item d-flex justify-content-between align-items-center px-0 py-1">
            <span><strong><?= (int)$k['urutan'] ?>.</strong> <?= e($k['nama_kategori']) ?></span>
            <form method="post" class="d-inline" onsubmit="return confirm('Hapus kategori <?= e($k['nama_kategori']) ?>?');">
              <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
              <input type="hidden" name="aksi" value="hapus_kategori">
              <input type="hidden" name="id" value="<?= (int)$k['id'] ?>">
              <button type="submit" class="btn btn-link text-danger btn-sm p-0"><i class="bi bi-x-circle"></i></button>
            </form>
          </li>
        <?php endforeach; ?>
      </ul>
    </div>

    <!-- Unggah Template Baru -->
    <div class="card p-4">
      <h5 class="fw-bold mb-3"><i class="bi bi-upload me-1 text-success"></i>Unggah Template Baru</h5>
      <form method="post" enctype="multipart/form-data">
        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
        <input type="hidden" name="aksi" value="upload">
        <div class="mb-2">
          <label class="form-label small fw-semibold">Kategori / Tahap</label>
          <select name="kategori" class="form-select form-select-sm" required>
            <?php foreach ($kategoriList as $k): ?>
              <option value="<?= e($k['nama_kategori']) ?>"><?= e($k['nama_kategori']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="mb-2">
          <label class="form-label small fw-semibold">Nama Form Template <span class="text-danger">*</span></label>
          <input type="text" name="judul" class="form-control form-control-sm" required placeholder="Misal: Form Praproposal FNT-1">
        </div>
        <div class="mb-2">
          <label class="form-label small fw-semibold">Keterangan Singkat</label>
          <textarea name="keterangan" rows="2" class="form-control form-control-sm" placeholder="Petunjuk pengisian singkat..."></textarea>
        </div>
        <div class="mb-3">
          <label class="form-label small fw-semibold">File Template (DOCX/DOTX/PDF/XLSX) <span class="text-danger">*</span></label>
          <input type="file" name="file_template" accept=".pdf,.doc,.docx,.dotx,.xls,.xlsx" class="form-control form-control-sm" required>
        </div>
        <button type="submit" class="btn btn-primary btn-sm w-100 fw-semibold">Unggah Template</button>
      </form>
    </div>
  </div>

  <div class="col-lg-8">
    <div class="card p-3">
      <div class="table-responsive">
        <table class="table table-hover align-middle small mb-0">
          <thead class="table-light">
            <tr>
              <th>Kategori / Tahap</th>
              <th>Nama Form</th>
              <th>File</th>
              <th class="text-end">Aksi</th>
            </tr>
          </thead>
          <tbody>
            <?php if (!$templates): ?>
              <tr><td colspan="4" class="text-center text-muted py-4">Belum ada template diunggah.</td></tr>
            <?php else: foreach ($templates as $t): ?>
              <tr>
                <td><span class="badge bg-secondary"><?= e($t['kategori']) ?></span></td>
                <td>
                  <div class="fw-semibold"><?= e($t['judul']) ?></div>
                  <div class="text-muted"><?= e($t['keterangan'] ?: '') ?></div>
                </td>
                <td><code><?= e($t['nama_file_asli']) ?></code></td>
                <td class="text-end text-nowrap">
                  <a href="download.php?type=template&id=<?= (int)$t['id'] ?>" class="btn btn-sm btn-outline-primary">Unduh</a>
                  <form method="post" class="d-inline" onsubmit="return confirm('Hapus template ini?');">
                    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                    <input type="hidden" name="aksi" value="hapus">
                    <input type="hidden" name="id" value="<?= (int)$t['id'] ?>">
                    <button type="submit" class="btn btn-sm btn-outline-danger"><i class="bi bi-trash"></i></button>
                  </form>
                </td>
              </tr>
            <?php endforeach; endif; ?>
          </tbody>
        </table>
      </div>
    </div>
  </div>
</div>
<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
