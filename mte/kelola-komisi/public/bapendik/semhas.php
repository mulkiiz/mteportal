<?php
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/helpers.php';

$user = require_role(['bapendik']);
$pdo = getDB();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $aksi = $_POST['aksi'] ?? '';
    $id = (int)($_POST['id'] ?? 0);

    if ($aksi === 'hapus') {
        $stmt = $pdo->prepare('SELECT * FROM mte_tesis_semhas WHERE id = ?');
        $stmt->execute([$id]);
        if ($row = $stmt->fetch()) {
            @unlink(UPLOAD_BASE_DIR . '/' . $row['file_naskah']);
            @unlink(UPLOAD_BASE_DIR . '/' . $row['file_form_persetujuan']);
            if (!empty($row['file_fts5'])) @unlink(UPLOAD_BASE_DIR . '/' . $row['file_fts5']);
            if (!empty($row['file_ba_ttd'])) @unlink(UPLOAD_BASE_DIR . '/' . $row['file_ba_ttd']);
            $pdo->prepare('DELETE FROM mte_tesis_semhas WHERE id = ?')->execute([$id]);
            set_flash('success', 'Usulan Seminar Hasil dihapus.');
        }
        header('Location: semhas');
        exit;
    }

    if ($aksi === 'revisi') {
        $cat = trim($_POST['catatan_bapendik'] ?? '');
        $pdo->prepare("UPDATE mte_tesis_semhas SET status = 'Revisi Berkas', catatan_bapendik = ? WHERE id = ?")->execute([$cat, $id]);
        set_flash('warning', 'Dikembalikan ke mahasiswa untuk revisi berkas Semhas.');
        header('Location: semhas?id=' . $id);
        exit;
    }

    if ($aksi === 'jadwalkan_ba') {
        $noBa = trim($_POST['nomor_ba'] ?? '');
        $tgl = trim($_POST['tanggal_seminar'] ?? '');
        $waktu = trim($_POST['waktu_seminar'] ?? '');
        $ruang = trim($_POST['ruang_seminar'] ?? '');
        $p1 = trim($_POST['penguji_1'] ?? '');
        $p2 = trim($_POST['penguji_2'] ?? '');

        if (!$noBa || !$tgl || !$waktu || !$ruang || !$p1) {
            set_flash('danger', 'Nomor BA, Tanggal, Waktu, Ruang, dan Penguji 1 wajib diisi.');
        } else {
            $pdo->prepare("
                UPDATE mte_tesis_semhas SET
                    nomor_ba = ?, tanggal_seminar = ?, waktu_seminar = ?, ruang_seminar = ?,
                    penguji_1 = ?, penguji_2 = ?, status = 'BA Terbit - Siap Semhas'
                WHERE id = ?
            ")->execute([$noBa, $tgl, $waktu, $ruang, $p1, $p2 ?: null, $id]);
            set_flash('success', 'Nomor BA & jadwal Semhas diterbitkan. BA kini muncul di halaman Mahasiswa.');
        }
        header('Location: semhas?id=' . $id);
        exit;
    }

    if ($aksi === 'selesai') {
        $hasil = $_POST['hasil_seminar'] ?? 'Layak';
        $nilai = trim($_POST['nilai_akhir'] ?? '');
        $cat = trim($_POST['catatan_bapendik'] ?? '');
        $pdo->prepare("UPDATE mte_tesis_semhas SET hasil_seminar = ?, nilai_akhir = ?, catatan_bapendik = ?, status = 'Selesai' WHERE id = ?")
            ->execute([$hasil, $nilai ?: null, $cat ?: null, $id]);
        set_flash('success', 'Nilai & hasil Semhas berhasil disimpan.');
        header('Location: semhas?id=' . $id);
        exit;
    }
}

$rows = $pdo->query('
    SELECT s.*, p.nama, p.nim, p.nomor_spk, p.pembimbing_utama_tetap, p.pembimbing_pendamping_tetap
    FROM mte_tesis_semhas s
    JOIN mte_tesis_pengajuan p ON p.id = s.pengajuan_id
    ORDER BY s.updated_at DESC
')->fetchAll();

$selected = null;
$selId = (int)($_GET['id'] ?? 0);
foreach ($rows as $r) {
    if ((int)$r['id'] === $selId) {
        $selected = $r;
        break;
    }
}

$pageTitle = 'Semhas & Nomor BA - ' . APP_NAME;
require_once __DIR__ . '/../../includes/header.php';
?>
<h4 class="fw-bold mb-1">Seminar Hasil &amp; Penomoran BA (Bapendik)</h4>
<p class="text-muted small mb-3">1) Periksa Naskah, Persetujuan &amp; FTS-5 lalu input Nomor BA &amp; jadwal &rarr; 2) Mahasiswa cetak BA &amp; unggah balik BA TTD &rarr; 3) Bapendik input nilai.</p>

<div class="row g-4">
  <div class="col-lg-7">
    <div class="card p-3">
      <div class="table-responsive">
        <table class="table table-hover align-middle small mb-0">
          <thead class="table-light">
            <tr>
              <th>Mahasiswa</th>
              <th>Nomor BA</th>
              <th>Jadwal</th>
              <th>Status</th>
              <th class="text-end">Aksi</th>
            </tr>
          </thead>
          <tbody>
            <?php if (!$rows): ?>
              <tr><td colspan="5" class="text-center text-muted py-4">Belum ada berkas seminar hasil.</td></tr>
            <?php else: foreach ($rows as $r): ?>
              <tr>
                <td><div class="fw-semibold"><?= e($r['nama']) ?></div><div class="text-muted"><?= e($r['nim']) ?></div></td>
                <td><?= e($r['nomor_ba'] ?: '-') ?></td>
                <td><?= $r['tanggal_seminar'] ? e(date('d/m/Y', strtotime($r['tanggal_seminar']))) . '<br><span class="text-muted">' . e($r['ruang_seminar']) . '</span>' : '-' ?></td>
                <td><span class="badge <?= badge_status($r['status']) ?>"><?= e($r['status']) ?></span></td>
                <td class="text-end text-nowrap">
                  <a href="?id=<?= (int)$r['id'] ?>" class="btn btn-sm btn-primary">Kelola</a>
                  <?php if (in_array($r['status'], ['BA Terbit - Siap Semhas', 'BA Diunggah - Menunggu Nilai Bapendik', 'Selesai'], true)): ?>
                    <a href="cetak_ba_semhas?id=<?= (int)$r['id'] ?>" target="_blank" class="btn btn-sm btn-success" title="Cetak BA (FTS-2B)"><i class="bi bi-printer"></i></a>
                    <a href="cetak_undangan?tahap=semhas&id=<?= (int)$r['id'] ?>" target="_blank" class="btn btn-sm btn-outline-primary" title="Cetak Undangan (FTS-2C)"><i class="bi bi-envelope-paper"></i></a>
                  <?php endif; ?>
                </td>
              </tr>
            <?php endforeach; endif; ?>
          </tbody>
        </table>
      </div>
    </div>
  </div>

  <div class="col-lg-5">
    <?php if (!$selected): ?>
      <div class="card p-4 text-center text-muted small">Pilih salah satu usulan Semhas di sebelah kiri.</div>
    <?php else: ?>
      <div class="card p-4">
        <div class="d-flex justify-content-between align-items-start mb-2">
          <div>
            <h6 class="fw-bold mb-0"><?= e($selected['nama']) ?> (<?= e($selected['nim']) ?>)</h6>
            <div class="small text-muted">SPK: <?= e($selected['nomor_spk']) ?></div>
          </div>
          <span class="badge <?= badge_status($selected['status']) ?>"><?= e($selected['status']) ?></span>
        </div>

        <div class="d-flex flex-wrap gap-2 mb-3">
          <a href="download?type=naskah_semhas&id=<?= (int)$selected['id'] ?>" class="btn btn-outline-secondary btn-sm">Unduh Naskah</a>
          <a href="download?type=form_semhas&id=<?= (int)$selected['id'] ?>" class="btn btn-outline-secondary btn-sm">Unduh Persetujuan</a>
          <?php if (!empty($selected['file_fts5'])): ?>
            <a href="download?type=fts5_semhas&id=<?= (int)$selected['id'] ?>" class="btn btn-outline-secondary btn-sm">Unduh FTS-5</a>
          <?php endif; ?>
          <?php if (in_array($selected['status'], ['BA Terbit - Siap Semhas', 'BA Diunggah - Menunggu Nilai Bapendik', 'Selesai'], true)): ?>
            <a href="cetak_ba_semhas?id=<?= (int)$selected['id'] ?>" target="_blank" class="btn btn-success btn-sm fw-semibold"><i class="bi bi-printer me-1"></i>Cetak BA</a>
            <a href="cetak_undangan?tahap=semhas&id=<?= (int)$selected['id'] ?>" target="_blank" class="btn btn-primary btn-sm fw-semibold"><i class="bi bi-envelope-paper me-1"></i>Cetak Undangan (FTS-2C)</a>
          <?php endif; ?>
          <?php if (!empty($selected['file_ba_ttd'])): ?>
            <a href="download?type=ba_ttd_semhas&id=<?= (int)$selected['id'] ?>" class="btn btn-info btn-sm text-dark fw-semibold"><i class="bi bi-file-earmark-check me-1"></i>Unduh BA TTD Mhs</a>
          <?php endif; ?>
          <form method="post" class="ms-auto" onsubmit="return confirm('Hapus usulan Semhas ini?');">
            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
            <input type="hidden" name="aksi" value="hapus">
            <input type="hidden" name="id" value="<?= (int)$selected['id'] ?>">
            <button type="submit" class="btn btn-outline-danger btn-sm"><i class="bi bi-trash"></i></button>
          </form>
        </div>

        <form method="post" class="border-top pt-3 mb-3">
          <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
          <input type="hidden" name="id" value="<?= (int)$selected['id'] ?>">
          <h6 class="fw-bold mb-2">1. Input Nomor BA &amp; Penjadwalan</h6>
          <div class="mb-2"><label class="form-label small fw-semibold">Nomor BA (dari Bapendik) <span class="text-danger">*</span></label><input type="text" name="nomor_ba" class="form-control form-control-sm" placeholder="BA-SH/001/MTE/2026" value="<?= e($selected['nomor_ba']) ?>"></div>
          <div class="row g-2 mb-2">
            <div class="col-6"><label class="form-label small fw-semibold">Tanggal</label><input type="date" name="tanggal_seminar" class="form-control form-control-sm" value="<?= e($selected['tanggal_seminar']) ?>"></div>
            <div class="col-6"><label class="form-label small fw-semibold">Waktu</label><input type="text" name="waktu_seminar" class="form-control form-control-sm" placeholder="09.00 WIB" value="<?= e($selected['waktu_seminar']) ?>"></div>
          </div>
          <div class="mb-2"><label class="form-label small fw-semibold">Ruang</label><input type="text" name="ruang_seminar" class="form-control form-control-sm" placeholder="Ruang Sidang" value="<?= e($selected['ruang_seminar']) ?>"></div>
          <div class="row g-2 mb-2">
            <div class="col-6"><label class="form-label small fw-semibold">Penguji 1</label><input type="text" name="penguji_1" class="form-control form-control-sm" value="<?= e($selected['penguji_1']) ?>"></div>
            <div class="col-6"><label class="form-label small fw-semibold">Penguji 2 (Opsional)</label><input type="text" name="penguji_2" class="form-control form-control-sm" value="<?= e($selected['penguji_2']) ?>"></div>
          </div>
          <div class="mb-2"><label class="form-label small fw-semibold">Catatan Revisi (jika dikembalikan)</label><input type="text" name="catatan_bapendik" class="form-control form-control-sm" value="<?= e($selected['catatan_bapendik']) ?>"></div>
          <div class="d-flex gap-2">
            <button type="submit" name="aksi" value="jadwalkan_ba" class="btn btn-primary btn-sm flex-fill">Terbitkan Nomor BA &amp; Jadwal</button>
            <button type="submit" name="aksi" value="revisi" class="btn btn-outline-danger btn-sm">Revisi</button>
          </div>
        </form>

        <?php if (in_array($selected['status'], ['BA Diunggah - Menunggu Nilai Bapendik', 'Selesai'], true)): ?>
          <form method="post" class="border-top pt-3">
            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
            <input type="hidden" name="aksi" value="selesai">
            <input type="hidden" name="id" value="<?= (int)$selected['id'] ?>">
            <h6 class="fw-bold text-success mb-2">2. Input Nilai &amp; Hasil Semhas</h6>
            <div class="row g-2 mb-2">
              <div class="col-7">
                <label class="form-label small fw-semibold">Keputusan</label>
                <select name="hasil_seminar" class="form-select form-select-sm">
                  <?php foreach (['Layak', 'Layak dengan Revisi', 'Mengulang'] as $opt): ?>
                    <option value="<?= $opt ?>" <?= $selected['hasil_seminar'] === $opt ? 'selected' : '' ?>><?= $opt ?></option>
                  <?php endforeach; ?>
                </select>
              </div>
              <div class="col-5">
                <label class="form-label small fw-semibold">Nilai Akhir</label>
                <input type="text" name="nilai_akhir" class="form-control form-control-sm" placeholder="A / 85" value="<?= e($selected['nilai_akhir']) ?>">
              </div>
            </div>
            <div class="mb-2"><label class="form-label small fw-semibold">Catatan</label><textarea name="catatan_bapendik" rows="2" class="form-control form-control-sm"><?= e($selected['catatan_bapendik']) ?></textarea></div>
            <button type="submit" class="btn btn-success btn-sm w-100 fw-semibold">Simpan Nilai Semhas</button>
          </form>
        <?php elseif ($selected['status'] === 'BA Terbit - Siap Semhas'): ?>
          <div class="alert alert-info small mb-0">
            Nomor BA sudah terbit dan tampil di Mahasiswa. Form input nilai akan terbuka setelah Mahasiswa mengunggah balik BA bertanda tangan.
          </div>
        <?php endif; ?>
      </div>
    <?php endif; ?>
  </div>
</div>
<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
