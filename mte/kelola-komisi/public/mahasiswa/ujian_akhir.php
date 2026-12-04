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
        $uid = (int)($_POST['id'] ?? 0);
        $cek = $pdo->prepare('SELECT u.* FROM mte_tesis_ujian_akhir u JOIN mte_tesis_pengajuan p ON p.id = u.pengajuan_id WHERE u.id = ? AND p.mahasiswa_id = ?');
        $cek->execute([$uid, $user['id']]);
        if ($row = $cek->fetch()) {
            foreach (['file_naskah', 'file_form_persetujuan', 'file_sertifikat_step', 'file_artikel_fnt3', 'file_bukti_publikasi', 'file_ba_ttd'] as $col) {
                if (!empty($row[$col])) @unlink(UPLOAD_BASE_DIR . '/' . $row[$col]);
            }
            $pdo->prepare('DELETE FROM mte_tesis_ujian_akhir WHERE id = ?')->execute([$uid]);
            set_flash('success', 'Usulan Ujian Akhir dihapus.');
        }
        header('Location: ujian_akhir');
        exit;
    }

    if ($aksi === 'ajukan') {
        $pid = (int)($_POST['pengajuan_id'] ?? 0);
        $judul = trim($_POST['judul_tesis_final'] ?? '');
        $cekP = $pdo->prepare("SELECT * FROM mte_tesis_pengajuan WHERE id = ? AND mahasiswa_id = ? AND status = 'SPK Terbit'");
        $cekP->execute([$pid, $user['id']]);
        $pRow = $cekP->fetch();

        if (!$pRow || !$judul) {
            set_flash('danger', 'Pilih pengajuan berstatus SPK Terbit dan isi judul tesis final.');
        } else {
            $folder = 'mahasiswa/' . preg_replace('/[^A-Za-z0-9_-]/', '', $pRow['nim']);
            $specs = [
                'file_form_persetujuan' => ['UJIAN_FTS3A_', 'Usul ujian akhir sudah ttd FTS-3A (PDF)', 10],
                'file_sertifikat_step'  => ['UJIAN_STEP_',  'Sertifikat STEP (PDF)', 10],
                'file_artikel_fnt3'     => ['UJIAN_FNT3_',  'Artikel ilmiah sesuai FNT-3 (PDF)', 20],
                'file_bukti_publikasi'  => ['UJIAN_PUB_',   'Bukti semua publikasi terbit (PDF)', 15],
            ];
            $uploaded = [];
            $errMsg = null;
            foreach ($specs as $field => [$prefix, $label, $maxMb]) {
                $res = upload_file($_FILES[$field] ?? [], $folder, $prefix . $pRow['nim'], ['pdf'], $maxMb);
                if (!$res['ok']) {
                    $errMsg = $label . ': ' . $res['error'];
                    break;
                }
                $uploaded[$field] = $res['path'];
            }
            if ($errMsg !== null) {
                foreach ($uploaded as $path) {
                    @unlink(UPLOAD_BASE_DIR . '/' . $path);
                }
                set_flash('danger', $errMsg);
            } else {
                $pdo->prepare('INSERT INTO mte_tesis_ujian_akhir (pengajuan_id, judul_tesis_final, file_form_persetujuan, file_sertifikat_step, file_artikel_fnt3, file_bukti_publikasi) VALUES (?, ?, ?, ?, ?, ?)')
                    ->execute([
                        $pid,
                        $judul,
                        $uploaded['file_form_persetujuan'],
                        $uploaded['file_sertifikat_step'],
                        $uploaded['file_artikel_fnt3'],
                        $uploaded['file_bukti_publikasi'],
                    ]);
                set_flash('success', 'Usulan Ujian Akhir dikirim ke Bapendik untuk penerbitan Nomor BA.');
            }
        }
        header('Location: ujian_akhir');
        exit;
    }

    if ($aksi === 'unggah_ba_ttd') {
        $uid = (int)($_POST['id'] ?? 0);
        $cek = $pdo->prepare("
            SELECT u.*, p.nim FROM mte_tesis_ujian_akhir u
            JOIN mte_tesis_pengajuan p ON p.id = u.pengajuan_id
            WHERE u.id = ? AND p.mahasiswa_id = ? AND u.status IN ('BA Terbit - Siap Ujian Akhir', 'BA Diunggah - Menunggu Nilai Bapendik')
        ");
        $cek->execute([$uid, $user['id']]);
        if ($uRow = $cek->fetch()) {
            $folder = 'mahasiswa/' . preg_replace('/[^A-Za-z0-9_-]/', '', $uRow['nim']);
            $u = upload_file($_FILES['file_ba_ttd'] ?? [], $folder, 'BA_UJIAN_TTD_' . $uRow['nim'], ['pdf', 'jpg', 'jpeg', 'png'], 15);
            if (!$u['ok']) {
                set_flash('danger', 'Unggah BA Bertanda Tangan: ' . $u['error']);
            } else {
                $pdo->prepare("UPDATE mte_tesis_ujian_akhir SET file_ba_ttd = ?, status = 'BA Diunggah - Menunggu Nilai Bapendik' WHERE id = ?")
                    ->execute([$u['path'], $uid]);
                set_flash('success', 'BA Ujian Akhir bertanda tangan berhasil diunggah. Menunggu Bapendik menginput nilai.');
            }
        }
        header('Location: ujian_akhir');
        exit;
    }
}

$stmtList = $pdo->prepare('
    SELECT u.*, p.kode_pengajuan, p.nomor_spk
    FROM mte_tesis_ujian_akhir u
    JOIN mte_tesis_pengajuan p ON p.id = u.pengajuan_id
    WHERE p.mahasiswa_id = ?
    ORDER BY u.created_at DESC
');
$stmtList->execute([$user['id']]);
$list = $stmtList->fetchAll();

$pageTitle = 'Ujian Akhir - ' . APP_NAME;
require_once __DIR__ . '/../../includes/header.php';
?>
<h4 class="fw-bold mb-3">Ujian Akhir (Sidang Tesis)</h4>

<div class="row g-4">
  <div class="col-lg-5">
    <div class="card p-4">
      <h5 class="fw-bold mb-3">Unggah Usulan Ujian Akhir</h5>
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
          <div class="mb-2"><label class="form-label small fw-semibold">Judul Tesis Final</label><textarea name="judul_tesis_final" rows="2" class="form-control form-control-sm" required><?= e($eligible[0]['judul_tesis'] ?? '') ?></textarea></div>
          <div class="mb-2"><label class="form-label small fw-semibold">Usul ujian akhir sudah ttd FTS-3A (PDF)</label><input type="file" name="file_form_persetujuan" accept=".pdf" class="form-control form-control-sm" required></div>
          <div class="mb-2"><label class="form-label small fw-semibold">Sertifikat STEP (PDF)</label><input type="file" name="file_sertifikat_step" accept=".pdf" class="form-control form-control-sm" required></div>
          <div class="mb-2"><label class="form-label small fw-semibold">Artikel ilmiah sesuai FNT-3 (PDF)</label><input type="file" name="file_artikel_fnt3" accept=".pdf" class="form-control form-control-sm" required></div>
          <div class="mb-3"><label class="form-label small fw-semibold">Bukti semua publikasi terbit (PDF)</label><input type="file" name="file_bukti_publikasi" accept=".pdf" class="form-control form-control-sm" required></div>
          <button type="submit" class="btn btn-primary btn-sm w-100 fw-semibold">Kirim Usulan Ujian Akhir</button>
        </form>
      <?php endif; ?>
    </div>
  </div>

  <div class="col-lg-7">
    <?php if (!$list): ?>
      <div class="card p-5 text-center text-muted small">Belum ada usulan ujian akhir.</div>
    <?php else: foreach ($list as $u): ?>
      <div class="card p-4 mb-3">
        <div class="d-flex justify-content-between align-items-start mb-2">
          <div>
            <span class="small text-muted"><?= e($u['kode_pengajuan']) ?> &bull; SPK: <?= e($u['nomor_spk']) ?></span>
            <h6 class="fw-bold mb-1"><?= e($u['judul_tesis_final']) ?></h6>
          </div>
          <span class="badge <?= badge_status($u['status']) ?>"><?= e($u['status']) ?></span>
        </div>

        <?php if (!empty($u['nomor_ba'])): ?>
          <div class="alert alert-light border small py-2 mb-2">
            <strong>Nomor BA (dari Bapendik):</strong> <?= e($u['nomor_ba']) ?><br>
            <strong>Jadwal:</strong> <?= e(tgl_indo($u['tanggal_ujian'])) ?> (<?= e($u['waktu_ujian'] ?: '-') ?>) &bull; Ruang: <?= e($u['ruang_ujian'] ?: '-') ?><br>
            <strong>Penguji:</strong> <?= e($u['penguji_1'] ?: '-') ?><?= $u['penguji_2'] ? ' / ' . e($u['penguji_2']) : '' ?>
          </div>
        <?php endif; ?>

        <?php if ($u['status'] === 'Selesai'): ?>
          <div class="alert alert-success small py-2 mb-2">
            <strong>Hasil:</strong> <?= e($u['hasil_ujian']) ?> <?= $u['nilai_akhir'] ? '(Nilai: ' . e($u['nilai_akhir']) . ')' : '' ?>
            <?= $u['catatan_bapendik'] ? '<br><strong>Catatan:</strong> ' . e($u['catatan_bapendik']) : '' ?>
          </div>
        <?php elseif (!empty($u['catatan_bapendik'])): ?>
          <div class="alert alert-danger small py-2 mb-2"><strong>Catatan Bapendik:</strong> <?= e($u['catatan_bapendik']) ?></div>
        <?php endif; ?>

        <div class="d-flex flex-wrap gap-2 mb-2">
          <a href="download?type=form_ujian&id=<?= (int)$u['id'] ?>" class="btn btn-outline-secondary btn-sm">Unduh FTS-3A</a>
          <?php if (!empty($u['file_sertifikat_step'])): ?>
            <a href="download?type=step_ujian&id=<?= (int)$u['id'] ?>" class="btn btn-outline-secondary btn-sm">Unduh STEP</a>
          <?php endif; ?>
          <?php if (!empty($u['file_artikel_fnt3'])): ?>
            <a href="download?type=artikel_ujian&id=<?= (int)$u['id'] ?>" class="btn btn-outline-secondary btn-sm">Unduh Artikel FNT-3</a>
          <?php endif; ?>
          <?php if (!empty($u['file_bukti_publikasi'])): ?>
            <a href="download?type=publikasi_ujian&id=<?= (int)$u['id'] ?>" class="btn btn-outline-secondary btn-sm">Unduh Bukti Publikasi</a>
          <?php endif; ?>
          <?php if (!empty($u['file_naskah'])): ?>
            <a href="download?type=naskah_ujian&id=<?= (int)$u['id'] ?>" class="btn btn-outline-secondary btn-sm">Unduh Naskah</a>
          <?php endif; ?>
          <?php if (in_array($u['status'], ['BA Terbit - Siap Ujian Akhir', 'BA Diunggah - Menunggu Nilai Bapendik', 'Selesai'], true)): ?>
            <a href="../bapendik/cetak_ba_ujian_akhir?id=<?= (int)$u['id'] ?>" target="_blank" class="btn btn-primary btn-sm fw-semibold">
              <i class="bi bi-printer me-1"></i>Cetak / Unduh BA Ujian Akhir
            </a>
            <a href="../bapendik/cetak_undangan?tahap=ujian_akhir&id=<?= (int)$u['id'] ?>" target="_blank" class="btn btn-outline-primary btn-sm fw-semibold">
              <i class="bi bi-envelope-paper me-1"></i>Cetak Undangan (FTS-3C)
            </a>
          <?php endif; ?>
          <?php if (!empty($u['file_ba_ttd'])): ?>
            <a href="download?type=ba_ttd_ujian&id=<?= (int)$u['id'] ?>" class="btn btn-outline-success btn-sm">Unduh BA Bertanda Tangan</a>
          <?php endif; ?>
          <form method="post" class="ms-auto" onsubmit="return confirm('Hapus usulan Ujian Akhir ini?');">
            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
            <input type="hidden" name="aksi" value="hapus">
            <input type="hidden" name="id" value="<?= (int)$u['id'] ?>">
            <button type="submit" class="btn btn-outline-danger btn-sm"><i class="bi bi-trash"></i></button>
          </form>
        </div>

        <?php if (in_array($u['status'], ['BA Terbit - Siap Ujian Akhir', 'BA Diunggah - Menunggu Nilai Bapendik'], true)): ?>
          <form method="post" enctype="multipart/form-data" class="bg-light p-3 rounded border mt-2">
            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
            <input type="hidden" name="aksi" value="unggah_ba_ttd">
            <input type="hidden" name="id" value="<?= (int)$u['id'] ?>">
            <label class="form-label small fw-semibold mb-1">Unggah Balik BA Ujian Akhir Bertanda Tangan (PDF/JPG/PNG)</label>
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
