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
        $stmt = $pdo->prepare('SELECT * FROM mte_tesis_pengajuan WHERE id = ?');
        $stmt->execute([$id]);
        if ($row = $stmt->fetch()) {
            @unlink(UPLOAD_BASE_DIR . '/' . $row['file_fnt1']);
            @unlink(UPLOAD_BASE_DIR . '/' . $row['file_bukti_aktif']);
            $pdo->prepare('DELETE FROM mte_tesis_pengajuan WHERE id = ?')->execute([$id]);
            set_flash('success', 'Pengajuan dihapus.');
        }
        header('Location: dashboard.php');
        exit;
    }

    if ($aksi === 'revisi') {
        $cat = trim($_POST['catatan_bapendik'] ?? '');
        $pdo->prepare("UPDATE mte_tesis_pengajuan SET status = 'Revisi Berkas', catatan_bapendik = ? WHERE id = ?")->execute([$cat, $id]);
        set_flash('warning', 'Dikembalikan ke mahasiswa untuk revisi.');
        header('Location: dashboard.php?id=' . $id);
        exit;
    }

    if ($aksi === 'plot_dosen') {
        $utama = trim($_POST['pembimbing_utama_tetap'] ?? '');
        $pend = trim($_POST['pembimbing_pendamping_tetap'] ?? '');
        $ekst = trim($_POST['pembimbing_eksternal_tetap'] ?? '');
        $cat = trim($_POST['catatan_bapendik'] ?? '');

        if (!$utama) {
            set_flash('danger', 'Pembimbing Utama wajib dipilih.');
        } else {
            $pdo->prepare("
                UPDATE mte_tesis_pengajuan SET
                    pembimbing_utama_tetap = ?, pembimbing_pendamping_tetap = ?, pembimbing_eksternal_tetap = ?,
                    catatan_bapendik = ?,
                    status = IF(status = 'SPK Terbit', 'SPK Terbit', 'Menunggu SPK Bapendik')
                WHERE id = ?
            ")->execute([$utama, $pend ?: null, $ekst ?: null, $cat ?: null, $id]);
            set_flash('success', 'Plot dosen pembimbing tersimpan. Selanjutnya Bapendik dapat menerbitkan SPK melalui menu SPK.');
        }
        header('Location: dashboard.php?id=' . $id);
        exit;
    }
}

$rows = $pdo->query('SELECT * FROM mte_tesis_pengajuan ORDER BY updated_at DESC')->fetchAll();
$dosenList = $pdo->query("SELECT title FROM mte_portal_content WHERE section = 'dosen' AND is_active = 1 ORDER BY sort_order ASC, id ASC")->fetchAll(PDO::FETCH_COLUMN);
$selected = null;
$selId = (int)($_GET['id'] ?? 0);
foreach ($rows as $r) {
    if ((int)$r['id'] === $selId) {
        $selected = $r;
        break;
    }
}

$pageTitle = 'Beranda Bapendik - ' . APP_NAME;
require_once __DIR__ . '/../../includes/header.php';
?>
<h5 class="fw-bold mb-2">Plot Dosen Pembimbing (Komisi)</h5>
<div class="row g-4">
  <div class="col-lg-7">
    <div class="card p-3">
      <div class="table-responsive">
        <table class="table table-hover align-middle small mb-0">
          <thead class="table-light">
            <tr>
              <th>Mahasiswa</th>
              <th>Judul Tesis</th>
              <th>Pembimbing Utama</th>
              <th>Status</th>
              <th class="text-end">Aksi</th>
            </tr>
          </thead>
          <tbody>
            <?php if (!$rows): ?>
              <tr><td colspan="5" class="text-center text-muted py-4">Belum ada pengajuan tesis.</td></tr>
            <?php else: foreach ($rows as $r): ?>
              <tr>
                <td><div class="fw-semibold"><?= e($r['nama']) ?></div><div class="text-muted"><?= e($r['nim']) ?></div></td>
                <td style="max-width:220px;"><?= e($r['judul_tesis']) ?></td>
                <td><?= e($r['pembimbing_utama_tetap'] ?: ($r['usulan_pembimbing_utama'] ?: '-')) ?></td>
                <td><span class="badge <?= badge_status($r['status']) ?>"><?= e($r['status']) ?></span></td>
                <td class="text-end text-nowrap">
                  <a href="?id=<?= (int)$r['id'] ?>" class="btn btn-sm btn-primary">Plot Dosen</a>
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
      <div class="card p-4 text-center text-muted small">Pilih salah satu pengajuan di sebelah kiri untuk verifikasi berkas dan plot dosen pembimbing.</div>
    <?php else: ?>
      <div class="card p-4">
        <div class="d-flex justify-content-between align-items-start mb-2">
          <div>
            <h6 class="fw-bold mb-0"><?= e($selected['nama']) ?> (<?= e($selected['nim']) ?>)</h6>
            <div class="small text-muted"><?= e($selected['kode_pengajuan']) ?> &bull; Sem. <?= (int)$selected['semester'] ?></div>
          </div>
          <span class="badge <?= badge_status($selected['status']) ?>"><?= e($selected['status']) ?></span>
        </div>
        <p class="small mb-2"><strong>Judul:</strong> <?= e($selected['judul_tesis']) ?></p>
        <div class="d-flex flex-wrap gap-2 mb-3">
          <a href="download.php?type=fnt1&id=<?= (int)$selected['id'] ?>" class="btn btn-outline-secondary btn-sm">Unduh FNT-1</a>
          <a href="download.php?type=bukti&id=<?= (int)$selected['id'] ?>" class="btn btn-outline-secondary btn-sm">Unduh Transkrip+KRS</a>
          <form method="post" class="ms-auto" onsubmit="return confirm('Hapus pengajuan ini?');">
            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
            <input type="hidden" name="aksi" value="hapus">
            <input type="hidden" name="id" value="<?= (int)$selected['id'] ?>">
            <button type="submit" class="btn btn-outline-danger btn-sm"><i class="bi bi-trash"></i></button>
          </form>
        </div>

        <form method="post" class="border-top pt-3">
          <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
          <input type="hidden" name="id" value="<?= (int)$selected['id'] ?>">
          <?php
            $valUtama = (string)($selected['pembimbing_utama_tetap'] ?: $selected['usulan_pembimbing_utama']);
            $valPend = (string)($selected['pembimbing_pendamping_tetap'] ?: $selected['usulan_pembimbing_pendamping']);
          ?>
          <div class="mb-2">
            <label class="form-label small fw-semibold">Pembimbing Utama (FNT-1)</label>
            <select name="pembimbing_utama_tetap" class="form-select form-select-sm" required>
              <option value="">-- Pilih Pembimbing Utama --</option>
              <?php if ($valUtama !== '' && !in_array($valUtama, $dosenList, true)): ?>
                <option value="<?= e($valUtama) ?>" selected><?= e($valUtama) ?></option>
              <?php endif; ?>
              <?php foreach ($dosenList as $dsn): ?>
                <option value="<?= e($dsn) ?>" <?= $valUtama === $dsn ? 'selected' : '' ?>><?= e($dsn) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="mb-2">
            <label class="form-label small fw-semibold">Pembimbing Pendamping</label>
            <select name="pembimbing_pendamping_tetap" class="form-select form-select-sm">
              <option value="">-- Tidak Ada / Opsional --</option>
              <?php if ($valPend !== '' && !in_array($valPend, $dosenList, true)): ?>
                <option value="<?= e($valPend) ?>" selected><?= e($valPend) ?></option>
              <?php endif; ?>
              <?php foreach ($dosenList as $dsn): ?>
                <option value="<?= e($dsn) ?>" <?= $valPend === $dsn ? 'selected' : '' ?>><?= e($dsn) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="mb-2"><label class="form-label small fw-semibold">Pembimbing Eksternal (Opsional)</label><input type="text" name="pembimbing_eksternal_tetap" class="form-control form-control-sm" value="<?= e($selected['pembimbing_eksternal_tetap']) ?>"></div>
          <div class="mb-3"><label class="form-label small fw-semibold">Catatan Komisi</label><textarea name="catatan_bapendik" rows="2" class="form-control form-control-sm"><?= e($selected['catatan_bapendik']) ?></textarea></div>
          <div class="d-flex gap-2">
            <button type="submit" name="aksi" value="plot_dosen" class="btn btn-primary btn-sm flex-fill fw-semibold">Simpan Plot Dosen</button>
            <button type="submit" name="aksi" value="revisi" class="btn btn-outline-danger btn-sm">Revisi</button>
          </div>
        </form>
      </div>
    <?php endif; ?>
  </div>
</div>
<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
