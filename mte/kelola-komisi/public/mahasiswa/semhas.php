<?php
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/helpers.php';

$user = require_role(['mahasiswa']);
$pdo = getDB();

$stmtEl = $pdo->prepare("SELECT * FROM mte_tesis_pengajuan WHERE mahasiswa_id = ? AND status = 'SPK Terbit' ORDER BY created_at DESC");
$stmtEl->execute([$user['id']]);
$eligible = $stmtEl->fetchAll();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $aksi = $_POST['aksi'] ?? 'ajukan';

    if ($aksi === 'hapus') {
        $sid = (int)($_POST['id'] ?? 0);
        $cek = $pdo->prepare('SELECT s.* FROM mte_tesis_semhas s JOIN mte_tesis_pengajuan p ON p.id = s.pengajuan_id WHERE s.id = ? AND p.mahasiswa_id = ?');
        $cek->execute([$sid, $user['id']]);
        if ($row = $cek->fetch()) {
            @unlink(UPLOAD_BASE_DIR . '/' . $row['file_naskah']);
            @unlink(UPLOAD_BASE_DIR . '/' . $row['file_form_persetujuan']);
            if (!empty($row['file_fts5'])) @unlink(UPLOAD_BASE_DIR . '/' . $row['file_fts5']);
            if (!empty($row['file_ba_ttd'])) @unlink(UPLOAD_BASE_DIR . '/' . $row['file_ba_ttd']);
            $pdo->prepare('DELETE FROM mte_tesis_semhas WHERE id = ?')->execute([$sid]);
            set_flash('success', 'Usulan Seminar Hasil dihapus.');
        }
        header('Location: semhas');
        exit;
    }

    if ($aksi === 'ajukan') {
        $pid = (int)($_POST['pengajuan_id'] ?? 0);
        $judul = trim($_POST['judul_tesis_akhir'] ?? '');
        $cekP = $pdo->prepare("SELECT * FROM mte_tesis_pengajuan WHERE id = ? AND mahasiswa_id = ? AND status = 'SPK Terbit'");
        $cekP->execute([$pid, $user['id']]);
        $pRow = $cekP->fetch();

        if (!$pRow || !$judul) {
            set_flash('danger', 'Pilih pengajuan berstatus SPK Terbit dan isi judul tesis.');
        } else {
            $folder = 'mahasiswa/' . preg_replace('/[^A-Za-z0-9_-]/', '', $pRow['nim']);
            $u1 = upload_file($_FILES['file_naskah'] ?? [], $folder, 'SEMHAS_NASKAH_' . $pRow['nim'], ['pdf'], 20);
            if (!$u1['ok']) {
                set_flash('danger', 'Naskah Seminar Hasil: ' . $u1['error']);
            } else {
                $u2 = upload_file($_FILES['file_form_persetujuan'] ?? [], $folder, 'SEMHAS_FORM_' . $pRow['nim'], ['pdf', 'jpg', 'jpeg', 'png'], 10);
                if (!$u2['ok']) {
                    @unlink(UPLOAD_BASE_DIR . '/' . $u1['path']);
                    set_flash('danger', 'Form Persetujuan: ' . $u2['error']);
                } else {
                    $u3 = upload_file($_FILES['file_fts5'] ?? [], $folder, 'FTS5_INTEGRITAS_' . $pRow['nim'], ['pdf', 'doc', 'docx', 'jpg', 'jpeg', 'png'], 10);
                    if (!$u3['ok']) {
                        @unlink(UPLOAD_BASE_DIR . '/' . $u1['path']);
                        @unlink(UPLOAD_BASE_DIR . '/' . $u2['path']);
                        set_flash('danger', 'FTS-5 Pernyataan Integritas & Deklarasi AI: ' . $u3['error']);
                    } else {
                        $pdo->prepare('INSERT INTO mte_tesis_semhas (pengajuan_id, judul_tesis_akhir, file_naskah, file_form_persetujuan, file_fts5) VALUES (?, ?, ?, ?, ?)')
                            ->execute([$pid, $judul, $u1['path'], $u2['path'], $u3['path']]);
                        set_flash('success', 'Usulan Seminar Hasil (beserta FTS-5) dikirim ke Bapendik untuk penerbitan Nomor BA.');
                    }
                }
            }
        }
        header('Location: semhas');
        exit;
    }

    if ($aksi === 'unggah_ba_ttd') {
        $sid = (int)($_POST['id'] ?? 0);
        $cek = $pdo->prepare("
            SELECT s.*, p.nim FROM mte_tesis_semhas s
            JOIN mte_tesis_pengajuan p ON p.id = s.pengajuan_id
            WHERE s.id = ? AND p.mahasiswa_id = ? AND s.status IN ('BA Terbit - Siap Semhas', 'BA Diunggah - Menunggu Nilai Bapendik')
        ");
        $cek->execute([$sid, $user['id']]);
        if ($sRow = $cek->fetch()) {
            $folder = 'mahasiswa/' . preg_replace('/[^A-Za-z0-9_-]/', '', $sRow['nim']);
            $u = upload_file($_FILES['file_ba_ttd'] ?? [], $folder, 'BA_SEMHAS_TTD_' . $sRow['nim'], ['pdf', 'jpg', 'jpeg', 'png'], 15);
            if (!$u['ok']) {
                set_flash('danger', 'Unggah BA Bertanda Tangan: ' . $u['error']);
            } else {
                $pdo->prepare("UPDATE mte_tesis_semhas SET file_ba_ttd = ?, status = 'BA Diunggah - Menunggu Nilai Bapendik' WHERE id = ?")
                    ->execute([$u['path'], $sid]);
                set_flash('success', 'BA Semhas bertanda tangan berhasil diunggah. Menunggu Bapendik menginput nilai.');
            }
        }
        header('Location: semhas');
        exit;
    }
}

$stmtList = $pdo->prepare('
    SELECT s.*, p.kode_pengajuan, p.nomor_spk
    FROM mte_tesis_semhas s
    JOIN mte_tesis_pengajuan p ON p.id = s.pengajuan_id
    WHERE p.mahasiswa_id = ?
    ORDER BY s.created_at DESC
');
$stmtList->execute([$user['id']]);
$list = $stmtList->fetchAll();

$pageTitle = 'Seminar Hasil - ' . APP_NAME;
require_once __DIR__ . '/../../includes/header.php';
?>
<h4 class="fw-bold mb-3">Seminar Hasil</h4>

<div class="row g-4">
  <div class="col-lg-5">
    <div class="card p-4">
      <h5 class="fw-bold mb-3">Unggah Usulan Seminar Hasil</h5>
      <?php if (!$eligible): ?>
        <div class="alert alert-secondary small mb-0">Menunggu status pengajuan tesis Anda menjadi <strong>SPK Terbit</strong>.</div>
      <?php else: ?>
        <form method="post" enctype="multipart/form-data">
          <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
          <input type="hidden" name="aksi" value="ajukan">
          <div class="mb-2">
            <label class="form-label small fw-semibold">Pengajuan (SPK Terbit)</label>
            <select name="pengajuan_id" class="form-select form-select-sm" required>
              <?php foreach ($eligible as $el): ?>
                <option value="<?= (int)$el['id'] ?>"><?= e($el['kode_pengajuan']) ?> (SPK: <?= e($el['nomor_spk']) ?>)</option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="mb-2"><label class="form-label small fw-semibold">Judul Tesis</label><textarea name="judul_tesis_akhir" rows="2" class="form-control form-control-sm" required><?= e($eligible[0]['judul_tesis'] ?? '') ?></textarea></div>
          <div class="mb-2"><label class="form-label small fw-semibold">Laporan sesuai template FNT-2 (PDF) <span class="text-danger">*</span></label><input type="file" name="file_naskah" accept=".pdf" class="form-control form-control-sm" required></div>
          <div class="mb-2"><label class="form-label small fw-semibold">Usul semhas FTS-2A sudah ttd (PDF) <span class="text-danger">*</span></label><input type="file" name="file_form_persetujuan" accept=".pdf,.jpg,.jpeg,.png" class="form-control form-control-sm" required></div>
          <div class="mb-3"><label class="form-label small fw-semibold">FTS-5 Pernyataan Integritas &amp; Deklarasi AI (PDF) <span class="text-danger">*</span></label><input type="file" name="file_fts5" accept=".pdf,.doc,.docx,.jpg,.jpeg,.png" class="form-control form-control-sm" required></div>
          <button type="submit" class="btn btn-primary btn-sm w-100 fw-semibold">Kirim Usulan Semhas</button>
        </form>
      <?php endif; ?>
    </div>
  </div>

  <div class="col-lg-7">
    <?php if (!$list): ?>
      <div class="card p-5 text-center text-muted small">Belum ada usulan seminar hasil.</div>
    <?php else: foreach ($list as $s): ?>
      <div class="card p-4 mb-3">
        <div class="d-flex justify-content-between align-items-start mb-2">
          <div>
            <span class="small text-muted"><?= e($s['kode_pengajuan']) ?> &bull; SPK: <?= e($s['nomor_spk']) ?></span>
            <h6 class="fw-bold mb-1"><?= e($s['judul_tesis_akhir']) ?></h6>
          </div>
          <span class="badge <?= badge_status($s['status']) ?>"><?= e($s['status']) ?></span>
        </div>

        <?php if (!empty($s['nomor_ba'])): ?>
          <div class="alert alert-light border small py-2 mb-2">
            <strong>Nomor BA (dari Bapendik):</strong> <?= e($s['nomor_ba']) ?><br>
            <strong>Jadwal:</strong> <?= e(tgl_indo($s['tanggal_seminar'])) ?> (<?= e($s['waktu_seminar'] ?: '-') ?>) &bull; Ruang: <?= e($s['ruang_seminar'] ?: '-') ?><br>
            <strong>Penguji:</strong> <?= e($s['penguji_1'] ?: '-') ?><?= $s['penguji_2'] ? ' / ' . e($s['penguji_2']) : '' ?>
          </div>
        <?php endif; ?>

        <?php if ($s['status'] === 'Selesai'): ?>
          <div class="alert alert-success small py-2 mb-2">
            <strong>Hasil:</strong> <?= e($s['hasil_seminar']) ?> <?= $s['nilai_akhir'] ? '(Nilai: ' . e($s['nilai_akhir']) . ')' : '' ?>
            <?= $s['catatan_bapendik'] ? '<br><strong>Catatan:</strong> ' . e($s['catatan_bapendik']) : '' ?>
          </div>
        <?php elseif (!empty($s['catatan_bapendik'])): ?>
          <div class="alert alert-danger small py-2 mb-2"><strong>Catatan Bapendik:</strong> <?= e($s['catatan_bapendik']) ?></div>
        <?php endif; ?>

        <div class="d-flex flex-wrap gap-2 mb-2">
          <a href="download?type=naskah_semhas&id=<?= (int)$s['id'] ?>" class="btn btn-outline-secondary btn-sm">Unduh Naskah</a>
          <a href="download?type=form_semhas&id=<?= (int)$s['id'] ?>" class="btn btn-outline-secondary btn-sm">Unduh Persetujuan</a>
          <?php if (!empty($s['file_fts5'])): ?>
            <a href="download?type=fts5_semhas&id=<?= (int)$s['id'] ?>" class="btn btn-outline-secondary btn-sm">Unduh FTS-5</a>
          <?php endif; ?>
          <?php if (in_array($s['status'], ['BA Terbit - Siap Semhas', 'BA Diunggah - Menunggu Nilai Bapendik', 'Selesai'], true)): ?>
            <a href="../bapendik/cetak_ba_semhas?id=<?= (int)$s['id'] ?>" target="_blank" class="btn btn-primary btn-sm fw-semibold">
              <i class="bi bi-printer me-1"></i>Cetak / Unduh BA Semhas
            </a>
            <a href="../bapendik/cetak_undangan?tahap=semhas&id=<?= (int)$s['id'] ?>" target="_blank" class="btn btn-outline-primary btn-sm fw-semibold">
              <i class="bi bi-envelope-paper me-1"></i>Cetak Undangan (FTS-2C)
            </a>
          <?php endif; ?>
          <?php if (!empty($s['file_ba_ttd'])): ?>
            <a href="download?type=ba_ttd_semhas&id=<?= (int)$s['id'] ?>" class="btn btn-outline-success btn-sm">Unduh BA Bertanda Tangan</a>
          <?php endif; ?>
          <form method="post" class="ms-auto" onsubmit="return confirm('Hapus usulan Semhas ini?');">
            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
            <input type="hidden" name="aksi" value="hapus">
            <input type="hidden" name="id" value="<?= (int)$s['id'] ?>">
            <button type="submit" class="btn btn-outline-danger btn-sm"><i class="bi bi-trash"></i></button>
          </form>
        </div>

        <?php if (in_array($s['status'], ['BA Terbit - Siap Semhas', 'BA Diunggah - Menunggu Nilai Bapendik'], true)): ?>
          <form method="post" enctype="multipart/form-data" class="bg-light p-3 rounded border mt-2">
            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
            <input type="hidden" name="aksi" value="unggah_ba_ttd">
            <input type="hidden" name="id" value="<?= (int)$s['id'] ?>">
            <label class="form-label small fw-semibold mb-1">Unggah Balik BA Semhas Bertanda Tangan (PDF/JPG/PNG)</label>
            <div class="input-group input-group-sm">
              <input type="file" name="file_ba_ttd" accept=".pdf,.jpg,.jpeg,.png" class="form-control" required>
              <button type="submit" class="btn btn-success fw-semibold">Unggah BA TTD</button>
            </div>
          </form>
        <?php endif; ?>
      </div>
    <?php endforeach; endif; ?>
  </div>
</div>
<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
