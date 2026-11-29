<?php
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/helpers.php';

$user = require_role(['mahasiswa']);
$pdo = getDB();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $aksi = $_POST['aksi'] ?? 'ajukan';

    if ($aksi === 'ajukan') {
        $nama = trim($_POST['nama'] ?? '');
        $nim = strtoupper(trim($_POST['nim'] ?? ''));
        $email = strtolower(trim($_POST['email_unsoed'] ?? ''));
        $no_hp = trim($_POST['no_hp'] ?? '');
        $semester = (int)($_POST['semester'] ?? 1);
        $judul = trim($_POST['judul_tesis'] ?? '');
        $utama = trim($_POST['usulan_pembimbing_utama'] ?? '');
        $pendamping = trim($_POST['usulan_pembimbing_pendamping'] ?? '');

        if (!$nama || !$nim || !$email || !$no_hp || !$judul || !$utama) {
            set_flash('danger', 'Lengkapi seluruh kolom wajib.');
        } else {
            $folder = 'mahasiswa/' . preg_replace('/[^A-Za-z0-9_-]/', '', $nim);
            $u1 = upload_file($_FILES['file_fnt1'] ?? [], $folder, 'FNT1_' . $nim, ['pdf'], 15);
            if (!$u1['ok']) {
                set_flash('danger', 'Berkas FNT-1: ' . $u1['error']);
            } else {
                $u2 = upload_file($_FILES['file_bukti_aktif'] ?? [], $folder, 'BUKTI_' . $nim, ['pdf'], 10);
                if (!$u2['ok']) {
                    @unlink(UPLOAD_BASE_DIR . '/' . $u1['path']);
                    set_flash('danger', 'Transkrip + KRS terakhir: ' . $u2['error']);
                } else {
                    $kode = 'TS-' . date('Ym') . '-' . strtoupper(bin2hex(random_bytes(2)));
                    $pdo->prepare("
                        INSERT INTO mte_tesis_pengajuan (
                            kode_pengajuan, mahasiswa_id, nama, nim, email_unsoed, no_hp, semester,
                            judul_tesis, usulan_pembimbing_utama, usulan_pembimbing_pendamping,
                            file_fnt1, file_bukti_aktif
                        ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                    ")->execute([$kode, $user['id'], $nama, $nim, $email, $no_hp, $semester, $judul, $utama, $pendamping ?: null, $u1['path'], $u2['path']]);
                    set_flash('success', "Pengajuan {$kode} berhasil dikirim ke Bapendik.");
                }
            }
        }
        header('Location: pengajuan.php');
        exit;
    }

    if ($aksi === 'revisi') {
        $id = (int)($_POST['id'] ?? 0);
        $stmt = $pdo->prepare("SELECT * FROM mte_tesis_pengajuan WHERE id = ? AND mahasiswa_id = ? AND status = 'Revisi Berkas'");
        $stmt->execute([$id, $user['id']]);
        $row = $stmt->fetch();
        if ($row) {
            $folder = 'mahasiswa/' . preg_replace('/[^A-Za-z0-9_-]/', '', $row['nim']);
            $f1 = $row['file_fnt1'];
            $f2 = $row['file_bukti_aktif'];
            if (!empty($_FILES['file_fnt1']['name'])) {
                $u1 = upload_file($_FILES['file_fnt1'], $folder, 'FNT1_REV_' . $row['nim'], ['pdf'], 15);
                if ($u1['ok']) $f1 = $u1['path'];
            }
            if (!empty($_FILES['file_bukti_aktif']['name'])) {
                $u2 = upload_file($_FILES['file_bukti_aktif'], $folder, 'BUKTI_REV_' . $row['nim'], ['pdf'], 10);
                if ($u2['ok']) $f2 = $u2['path'];
            }
            $judul = trim($_POST['judul_tesis'] ?? $row['judul_tesis']);
            $pdo->prepare("UPDATE mte_tesis_pengajuan SET judul_tesis = ?, file_fnt1 = ?, file_bukti_aktif = ?, status = 'Menunggu Verifikasi Bapendik' WHERE id = ?")
                ->execute([$judul, $f1, $f2, $id]);
            set_flash('success', 'Perbaikan berkas berhasil dikirim.');
        }
        header('Location: pengajuan.php');
        exit;
    }
}

$stmt = $pdo->prepare('SELECT * FROM mte_tesis_pengajuan WHERE mahasiswa_id = ? ORDER BY created_at DESC');
$stmt->execute([$user['id']]);
$list = $stmt->fetchAll();

$dosenList = $pdo->query("SELECT title FROM mte_portal_content WHERE section = 'dosen' AND is_active = 1 ORDER BY sort_order ASC, id ASC")->fetchAll(PDO::FETCH_COLUMN);

$pageTitle = 'Pengajuan Tesis - ' . APP_NAME;
require_once __DIR__ . '/../../includes/header.php';
?>
<h4 class="fw-bold mb-3">Pengajuan Tesis &amp; Informasi SPK</h4>

<div class="row g-4">
  <div class="col-lg-5">
    <div class="card p-4">
      <h5 class="fw-bold mb-3">Ajukan Topik / Praproposal</h5>
      <form method="post" enctype="multipart/form-data">
        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
        <input type="hidden" name="aksi" value="ajukan">
        <div class="mb-2"><label class="form-label small fw-semibold">Nama Lengkap</label><input type="text" name="nama" class="form-control form-control-sm" required value="<?= e($user['nama']) ?>"></div>
        <div class="row g-2 mb-2">
          <div class="col-6"><label class="form-label small fw-semibold">NIM</label><input type="text" name="nim" class="form-control form-control-sm" required value="<?= e($user['nim']) ?>"></div>
          <div class="col-6"><label class="form-label small fw-semibold">Semester</label><input type="number" name="semester" min="1" max="10" class="form-control form-control-sm" required value="2"></div>
        </div>
        <div class="row g-2 mb-2">
          <div class="col-6"><label class="form-label small fw-semibold">Email Unsoed</label><input type="email" name="email_unsoed" class="form-control form-control-sm" required value="<?= e($user['email']) ?>"></div>
          <div class="col-6"><label class="form-label small fw-semibold">No. HP</label><input type="text" name="no_hp" class="form-control form-control-sm" required value="<?= e($user['no_hp']) ?>"></div>
        </div>
        <div class="mb-2"><label class="form-label small fw-semibold">Judul / Topik Tesis</label><textarea name="judul_tesis" rows="2" class="form-control form-control-sm" required></textarea></div>
        <div class="mb-2">
          <label class="form-label small fw-semibold">Usulan Pembimbing Utama</label>
          <select name="usulan_pembimbing_utama" class="form-select form-select-sm" required>
            <option value="">-- Pilih Pembimbing Utama --</option>
            <?php foreach ($dosenList as $dsn): ?>
              <option value="<?= e($dsn) ?>"><?= e($dsn) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="mb-2">
          <label class="form-label small fw-semibold">Usulan Pembimbing Pendamping (Opsional)</label>
          <select name="usulan_pembimbing_pendamping" class="form-select form-select-sm">
            <option value="">-- Tidak Ada / Opsional --</option>
            <?php foreach ($dosenList as $dsn): ?>
              <option value="<?= e($dsn) ?>"><?= e($dsn) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="mb-2"><label class="form-label small fw-semibold">Berkas FNT-1 / Praproposal (PDF)</label><input type="file" name="file_fnt1" accept=".pdf" class="form-control form-control-sm" required></div>
        <div class="mb-3"><label class="form-label small fw-semibold">transkrip+KRS terakhir (digabung, PDF)</label><input type="file" name="file_bukti_aktif" accept=".pdf" class="form-control form-control-sm" required></div>
        <button type="submit" class="btn btn-primary btn-sm w-100 fw-semibold">Kirim Pengajuan</button>
      </form>
    </div>
  </div>

  <div class="col-lg-7">
    <?php if (!$list): ?>
      <div class="card p-5 text-center text-muted small">Belum ada pengajuan tesis.</div>
    <?php else: foreach ($list as $p): ?>
      <div class="card p-4 mb-3">
        <div class="d-flex justify-content-between align-items-start mb-2">
          <div>
            <span class="small text-muted"><?= e($p['kode_pengajuan']) ?></span>
            <h6 class="fw-bold mb-1"><?= e($p['judul_tesis']) ?></h6>
          </div>
          <span class="badge <?= badge_status($p['status']) ?>"><?= e($p['status']) ?></span>
        </div>

        <?php if ($p['status'] === 'SPK Terbit'): ?>
          <div class="alert alert-success small py-2 mb-2">
            <strong>Nomor SPK:</strong> <?= e($p['nomor_spk']) ?> (<?= e(tgl_indo($p['tanggal_spk'])) ?>)<br>
            <strong>Pembimbing Utama:</strong> <?= e($p['pembimbing_utama_tetap']) ?><br>
            <strong>Pembimbing Pendamping:</strong> <?= e($p['pembimbing_pendamping_tetap'] ?: '-') ?>
          </div>
        <?php elseif (!empty($p['catatan_bapendik'])): ?>
          <div class="alert alert-light border small py-2 mb-2"><strong>Catatan Bapendik:</strong> <?= e($p['catatan_bapendik']) ?></div>
        <?php endif; ?>

        <div class="d-flex flex-wrap gap-2">
          <a href="download.php?type=fnt1&id=<?= (int)$p['id'] ?>" class="btn btn-outline-secondary btn-sm">Unduh FNT-1</a>
          <a href="download.php?type=bukti&id=<?= (int)$p['id'] ?>" class="btn btn-outline-secondary btn-sm">Unduh Bukti Aktif</a>
          <?php if ($p['status'] === 'SPK Terbit'): ?>
            <a href="../bapendik/cetak_spk.php?id=<?= (int)$p['id'] ?>" target="_blank" class="btn btn-success btn-sm fw-semibold">
              <i class="bi bi-printer me-1"></i>Cetak / Unduh SPK
            </a>
          <?php endif; ?>
        </div>

        <?php if ($p['status'] === 'Revisi Berkas'): ?>
          <hr>
          <form method="post" enctype="multipart/form-data" class="bg-light p-3 rounded">
            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
            <input type="hidden" name="aksi" value="revisi">
            <input type="hidden" name="id" value="<?= (int)$p['id'] ?>">
            <div class="mb-2"><label class="form-label small fw-semibold">Judul Tesis</label><input type="text" name="judul_tesis" class="form-control form-control-sm" value="<?= e($p['judul_tesis']) ?>"></div>
            <div class="row g-2 mb-2">
              <div class="col-6"><label class="form-label small">FNT-1 Baru</label><input type="file" name="file_fnt1" class="form-control form-control-sm"></div>
              <div class="col-6"><label class="form-label small">Bukti Baru</label><input type="file" name="file_bukti_aktif" class="form-control form-control-sm"></div>
            </div>
            <button type="submit" class="btn btn-danger btn-sm">Kirim Perbaikan</button>
          </form>
        <?php endif; ?>
      </div>
    <?php endforeach; endif; ?>
  </div>
</div>
<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
