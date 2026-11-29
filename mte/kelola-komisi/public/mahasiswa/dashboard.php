<?php
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/helpers.php';

$user = require_role(['mahasiswa']);
$pdo = getDB();

$kategoriList = $pdo->query('SELECT * FROM mte_tesis_kategori_dokumen ORDER BY urutan ASC, nama_kategori ASC')->fetchAll();
$filterKat = trim($_GET['kategori'] ?? '');

if ($filterKat !== '') {
    $stmtT = $pdo->prepare('SELECT * FROM mte_tesis_form_templates WHERE kategori = ? ORDER BY created_at DESC');
    $stmtT->execute([$filterKat]);
    $templates = $stmtT->fetchAll();
} else {
    $templates = $pdo->query('
        SELECT t.*
        FROM mte_tesis_form_templates t
        LEFT JOIN mte_tesis_kategori_dokumen k ON k.nama_kategori = t.kategori
        ORDER BY COALESCE(k.urutan, 999) ASC, t.created_at DESC
    ')->fetchAll();
}

$pageTitle = 'Beranda Mahasiswa - ' . APP_NAME;
require_once __DIR__ . '/../../includes/header.php';
?>
<h4 class="fw-bold mb-3">Menu Utama Mahasiswa</h4>
<div class="row g-3 mb-4">
  <div class="col-md-6 col-lg">
    <a href="pengajuan.php" class="card menu-card p-3 h-100 border-start border-4 border-primary">
      <div class="d-flex align-items-center gap-2">
        <div class="bg-primary bg-opacity-10 text-primary rounded p-2"><i class="bi bi-journal-text fs-4"></i></div>
        <div><h6 class="fw-bold mb-0">Pengajuan &amp; SPK</h6><div class="small text-muted">Topik &amp; cetak SPK</div></div>
      </div>
    </a>
  </div>
  <div class="col-md-6 col-lg">
    <a href="semprop.php" class="card menu-card p-3 h-100 border-start border-4 border-warning">
      <div class="d-flex align-items-center gap-2">
        <div class="bg-warning bg-opacity-10 text-warning rounded p-2"><i class="bi bi-easel fs-4"></i></div>
        <div><h6 class="fw-bold mb-0">Semprop</h6><div class="small text-muted">Cetak &amp; unggah BA</div></div>
      </div>
    </a>
  </div>
  <div class="col-md-6 col-lg">
    <a href="semhas.php" class="card menu-card p-3 h-100 border-start border-4 border-info">
      <div class="d-flex align-items-center gap-2">
        <div class="bg-info bg-opacity-10 text-info rounded p-2"><i class="bi bi-award fs-4"></i></div>
        <div><h6 class="fw-bold mb-0">Semhas</h6><div class="small text-muted">FTS-5, BA &amp; nilai</div></div>
      </div>
    </a>
  </div>
  <div class="col-md-6 col-lg">
    <a href="ujian_akhir.php" class="card menu-card p-3 h-100 border-start border-4 border-success">
      <div class="d-flex align-items-center gap-2">
        <div class="bg-success bg-opacity-10 text-success rounded p-2"><i class="bi bi-mortarboard fs-4"></i></div>
        <div><h6 class="fw-bold mb-0">Ujian Akhir</h6><div class="small text-muted">Sidang &amp; BA akhir</div></div>
      </div>
    </a>
  </div>
  <div class="col-md-6 col-lg">
    <a href="lama_tesis.php" class="card menu-card p-3 h-100 border-start border-4 border-dark">
      <div class="d-flex align-items-center gap-2">
        <div class="bg-dark bg-opacity-10 text-dark rounded p-2"><i class="bi bi-clock-history fs-4"></i></div>
        <div><h6 class="fw-bold mb-0">Lama Tesis</h6><div class="small text-muted">Durasi &amp; semua BA</div></div>
      </div>
    </a>
  </div>
</div>

<div class="card p-4">
  <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <div>
      <h5 class="fw-bold mb-0">Daftar Template Form Resmi (dari Bapendik)</h5>
      <p class="text-muted small mb-0">Unduh template sesuai Kategori / Tahap, cetak &amp; lengkapi tanda tangan di luar sistem.</p>
    </div>
    <div class="d-flex flex-wrap gap-1">
      <a href="dashboard.php" class="btn btn-sm <?= $filterKat === '' ? 'btn-dark' : 'btn-outline-dark' ?>">Semua</a>
      <?php foreach ($kategoriList as $k): ?>
        <a href="?kategori=<?= urlencode($k['nama_kategori']) ?>" class="btn btn-sm <?= $filterKat === $k['nama_kategori'] ? 'btn-primary' : 'btn-outline-primary' ?>">
          <?= e($k['nama_kategori']) ?>
        </a>
      <?php endforeach; ?>
    </div>
  </div>

  <?php if (!$templates): ?>
    <div class="text-center text-muted py-4 small">
      <i class="bi bi-folder2-open fs-2 d-block mb-2"></i>
      Belum ada template form pada kategori ini.
    </div>
  <?php else: ?>
    <div class="table-responsive">
      <table class="table table-hover align-middle small mb-0">
        <thead class="table-light">
          <tr>
            <th>Kategori / Tahap</th>
            <th>Nama Form Template</th>
            <th>Keterangan</th>
            <th>File</th>
            <th class="text-end">Unduh</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($templates as $t): ?>
            <tr>
              <td><span class="badge bg-secondary"><?= e($t['kategori']) ?></span></td>
              <td class="fw-semibold"><?= e($t['judul']) ?></td>
              <td class="text-muted"><?= e($t['keterangan'] ?: '-') ?></td>
              <td><code><?= e($t['nama_file_asli']) ?></code></td>
              <td class="text-end">
                <a href="download.php?type=template&id=<?= (int)$t['id'] ?>" class="btn btn-sm btn-success">
                  <i class="bi bi-download me-1"></i>Unduh
                </a>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</div>
<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
