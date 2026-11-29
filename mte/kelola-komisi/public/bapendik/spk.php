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

    if ($aksi === 'terbit_spk') {
        $noSpk = trim($_POST['nomor_spk'] ?? '');
        $tglSpk = trim($_POST['tanggal_spk'] ?? '');
        $cat = trim($_POST['catatan_bapendik'] ?? '');

        $stmtCek = $pdo->prepare('SELECT pembimbing_utama_tetap FROM mte_tesis_pengajuan WHERE id = ?');
        $stmtCek->execute([$id]);
        $pembUtama = $stmtCek->fetchColumn();

        if (!$pembUtama) {
            set_flash('danger', 'Dosen pembimbing belum ditetapkan oleh Komisi (Menu Komisi > Plot Dosen).');
        } elseif (!$noSpk || !$tglSpk) {
            set_flash('danger', 'Nomor SPK dan Tanggal SPK wajib diisi.');
        } else {
            $pdo->prepare("
                UPDATE mte_tesis_pengajuan SET
                    nomor_spk = ?, tanggal_spk = ?, catatan_bapendik = ?, status = 'SPK Terbit'
                WHERE id = ?
            ")->execute([$noSpk, $tglSpk, $cat ?: null, $id]);
            sync_lama_tesis($pdo, $id);
            set_flash('success', 'SPK berhasil diterbitkan! Anda dapat langsung mencetak SPK.');
        }
        header('Location: spk.php?id=' . $id);
        exit;
    }
}

$rows = $pdo->query("
    SELECT * FROM mte_tesis_pengajuan
    ORDER BY FIELD(status, 'Menunggu SPK Bapendik', 'SPK Terbit', 'Menunggu Verifikasi Bapendik', 'Revisi Berkas'), updated_at DESC
")->fetchAll();

$selected = null;
$selId = (int)($_GET['id'] ?? 0);
foreach ($rows as $r) {
    if ((int)$r['id'] === $selId) {
        $selected = $r;
        break;
    }
}

$pageTitle = 'Penerbitan SPK - ' . APP_NAME;
require_once __DIR__ . '/../../includes/header.php';
?>
<h5 class="fw-bold mb-2">Penerbitan &amp; Cetak SPK (Bapendik)</h5>
<div class="row g-4">
  <div class="col-lg-7">
    <div class="card p-3">
      <div class="table-responsive">
        <table class="table table-hover align-middle small mb-0">
          <thead class="table-light">
            <tr>
              <th>Mahasiswa</th>
              <th>Pembimbing Utama</th>
              <th>Status</th>
              <th>No. &amp; Tgl SPK</th>
              <th class="text-end">Aksi</th>
            </tr>
          </thead>
          <tbody>
            <?php if (!$rows): ?>
              <tr><td colspan="5" class="text-center text-muted py-4">Belum ada data pengajuan tesis.</td></tr>
            <?php else: foreach ($rows as $r): ?>
              <tr>
                <td><div class="fw-semibold"><?= e($r['nama']) ?></div><div class="text-muted"><?= e($r['nim']) ?></div></td>
                <td><?= e($r['pembimbing_utama_tetap'] ?: '-') ?></td>
                <td><span class="badge <?= badge_status($r['status']) ?>"><?= e($r['status']) ?></span></td>
                <td>
                  <div><?= e($r['nomor_spk'] ?: '-') ?></div>
                  <div class="text-muted" style="font-size:0.75rem;"><?= $r['tanggal_spk'] ? e(tgl_indo($r['tanggal_spk'])) : '-' ?></div>
                </td>
                <td class="text-end text-nowrap">
                  <a href="?id=<?= (int)$r['id'] ?>" class="btn btn-sm btn-primary">Update SPK</a>
                  <?php if ($r['status'] === 'SPK Terbit'): ?>
                    <a href="cetak_spk.php?id=<?= (int)$r['id'] ?>" target="_blank" class="btn btn-sm btn-success" title="Cetak SPK"><i class="bi bi-printer"></i></a>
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
      <div class="card p-4 text-center text-muted small">Pilih salah satu data di sebelah kiri untuk menginput Nomor SPK &amp; Tanggal SPK.</div>
    <?php else: ?>
      <div class="card p-4">
        <div class="d-flex justify-content-between align-items-start mb-2">
          <div>
            <h6 class="fw-bold mb-0"><?= e($selected['nama']) ?> (<?= e($selected['nim']) ?>)</h6>
            <div class="small text-muted"><?= e($selected['kode_pengajuan']) ?> &bull; Sem. <?= (int)$selected['semester'] ?></div>
          </div>
          <span class="badge <?= badge_status($selected['status']) ?>"><?= e($selected['status']) ?></span>
        </div>

        <div class="bg-light p-2 rounded border small mb-3">
          <div><strong>Judul:</strong> <?= e($selected['judul_tesis']) ?></div>
          <div class="mt-1"><strong>Pembimbing Utama:</strong> <?= e($selected['pembimbing_utama_tetap'] ?: '-') ?></div>
          <div><strong>Pembimbing Pendamping:</strong> <?= e($selected['pembimbing_pendamping_tetap'] ?: '-') ?></div>
          <?php if (!empty($selected['pembimbing_eksternal_tetap'])): ?>
            <div><strong>Pembimbing Eksternal:</strong> <?= e($selected['pembimbing_eksternal_tetap']) ?></div>
          <?php endif; ?>
        </div>

        <?php if ($selected['status'] === 'SPK Terbit'): ?>
          <div class="mb-3">
            <a href="cetak_spk.php?id=<?= (int)$selected['id'] ?>" target="_blank" class="btn btn-success btn-sm fw-semibold">
              <i class="bi bi-printer me-1"></i>Cetak SPK
            </a>
          </div>
        <?php endif; ?>

        <form method="post" class="border-top pt-3">
          <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
          <input type="hidden" name="id" value="<?= (int)$selected['id'] ?>">
          <input type="hidden" name="aksi" value="terbit_spk">
          <div class="row g-2 mb-2">
            <div class="col-7">
              <label class="form-label small fw-semibold">Nomor SPK <span class="text-danger">*</span></label>
              <input type="text" name="nomor_spk" class="form-control form-control-sm" placeholder="123/UN23.14/HK.02/2026" required value="<?= e($selected['nomor_spk']) ?>">
            </div>
            <div class="col-5">
              <label class="form-label small fw-semibold">Tanggal SPK <span class="text-danger">*</span></label>
              <input type="date" name="tanggal_spk" class="form-control form-control-sm" required value="<?= e($selected['tanggal_spk'] ?: date('Y-m-d')) ?>">
            </div>
          </div>
          <div class="mb-3">
            <label class="form-label small fw-semibold">Catatan Bapendik</label>
            <textarea name="catatan_bapendik" rows="2" class="form-control form-control-sm"><?= e($selected['catatan_bapendik']) ?></textarea>
          </div>
          <button type="submit" class="btn btn-primary btn-sm w-100 fw-semibold">Simpan &amp; Terbitkan SPK</button>
        </form>
      </div>
    <?php endif; ?>
  </div>
</div>
<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
