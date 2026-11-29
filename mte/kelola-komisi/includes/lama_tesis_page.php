<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/helpers.php';

$user = require_login();
$pdo = getDB();

$sql = "
    SELECT p.*,
           sp.id AS semprop_id, sp.nomor_ba AS sp_nomor_ba, sp.status AS sp_status, sp.tanggal_seminar AS sp_tgl, sp.file_ba_ttd AS sp_ba_ttd,
           sh.id AS semhas_id, sh.nomor_ba AS sh_nomor_ba, sh.status AS sh_status, sh.tanggal_seminar AS sh_tgl, sh.file_ba_ttd AS sh_ba_ttd,
           ua.id AS ujian_id, ua.nomor_ba AS ua_nomor_ba, ua.status AS ua_status, ua.tanggal_ujian AS ua_tgl, ua.file_ba_ttd AS ua_ba_ttd, ua.hasil_ujian AS ua_hasil, ua.nilai_akhir AS ua_nilai
    FROM mte_tesis_pengajuan p
    LEFT JOIN mte_tesis_semprop sp ON sp.id = (SELECT id FROM mte_tesis_semprop WHERE pengajuan_id = p.id ORDER BY id DESC LIMIT 1)
    LEFT JOIN mte_tesis_semhas sh ON sh.id = (SELECT id FROM mte_tesis_semhas WHERE pengajuan_id = p.id ORDER BY id DESC LIMIT 1)
    LEFT JOIN mte_tesis_ujian_akhir ua ON ua.id = (SELECT id FROM mte_tesis_ujian_akhir WHERE pengajuan_id = p.id ORDER BY id DESC LIMIT 1)
";

if ($user['role'] === 'mahasiswa') {
    $stmt = $pdo->prepare($sql . ' WHERE p.mahasiswa_id = ? ORDER BY p.created_at DESC');
    $stmt->execute([$user['id']]);
    $rows = $stmt->fetchAll();
} else {
    $rows = $pdo->query($sql . ' ORDER BY p.created_at DESC')->fetchAll();
}

$pageTitle = 'Lama Tesis & Rekap BA - ' . APP_NAME;
require_once __DIR__ . '/header.php';
?>
<div class="d-flex justify-content-between align-items-center mb-3">
  <div>
    <h4 class="fw-bold mb-0">Lama Tesis &amp; Rekap Seluruh Berita Acara</h4>
    <p class="text-muted small mb-0">Identitas mahasiswa, seluruh dokumen SPK/BA yang dapat diunduh, serta durasi penyelesaian tesis.</p>
  </div>
</div>

<?php if (!$rows): ?>
  <div class="card p-5 text-center text-muted small">Belum ada data pengajuan tesis.</div>
<?php else: foreach ($rows as $r): ?>
  <?php
    $durasi = hitung_lama_tesis($r['tanggal_spk'], $r['ua_tgl'], $r['ua_status']);
    if (($r['lama_tesis'] ?? null) !== $durasi['db_value']) {
        $pdo->prepare('UPDATE mte_tesis_pengajuan SET lama_tesis = ? WHERE id = ?')->execute([$durasi['db_value'], (int)$r['id']]);
    }
  ?>
  <div class="card p-4 mb-3">
    <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 border-bottom pb-3 mb-3">
      <div>
        <span class="small text-muted"><?= e($r['kode_pengajuan']) ?> &bull; SPK: <?= e($r['nomor_spk'] ?: '-') ?></span>
        <h5 class="fw-bold mb-1"><?= e($r['nama']) ?> (<?= e($r['nim']) ?>)</h5>
        <div class="small text-muted">
          Semester <?= (int)$r['semester'] ?> &bull; <?= e($r['email_unsoed']) ?> &bull; HP: <?= e($r['no_hp']) ?>
        </div>
      </div>
      <div class="text-end">
        <div class="small text-muted">Lama Tesis</div>
        <div class="fs-5 fw-bold <?= $durasi['selesai'] ? 'text-success' : 'text-primary' ?>">
          <i class="bi bi-clock-history me-1"></i><?= e($durasi['label']) ?>
        </div>
        <span class="badge <?= $durasi['selesai'] ? 'bg-success' : 'bg-info text-dark' ?>">
          <?= $durasi['selesai'] ? 'Selesai (Lulus Ujian Akhir)' : 'Sedang Berjalan' ?>
        </span>
      </div>
    </div>

    <div class="row g-3 small mb-3">
      <div class="col-md-8">
        <div><strong>Judul Tesis:</strong> <?= e($r['judul_tesis']) ?></div>
        <div class="mt-1"><strong>Pembimbing Utama:</strong> <?= e($r['pembimbing_utama_tetap'] ?: $r['usulan_pembimbing_utama']) ?></div>
        <div><strong>Pembimbing Pendamping:</strong> <?= e($r['pembimbing_pendamping_tetap'] ?: ($r['usulan_pembimbing_pendamping'] ?: '-')) ?></div>
      </div>
      <div class="col-md-4">
        <div><strong>Mulai (Tanggal SPK):</strong> <?= e(tgl_indo($r['tanggal_spk'])) ?></div>
        <div><strong>Selesai (Ujian Akhir):</strong> <?= $r['ua_status'] === 'Selesai' ? e(tgl_indo($r['ua_tgl'])) : '-' ?></div>
        <?php if (!empty($r['ua_hasil'])): ?>
          <div><strong>Hasil Akhir:</strong> <?= e($r['ua_hasil']) ?> <?= $r['ua_nilai'] ? '(Nilai: ' . e($r['ua_nilai']) . ')' : '' ?></div>
        <?php endif; ?>
      </div>
    </div>

    <div class="bg-light p-3 rounded border">
      <div class="small fw-bold mb-2 text-secondary">Unduh / Cetak Seluruh SPK &amp; Berita Acara:</div>
      <div class="d-flex flex-wrap gap-2">
        <?php if ($r['status'] === 'SPK Terbit'): ?>
          <a href="<?= base_url('bapendik/cetak_spk.php?id=' . (int)$r['id']) ?>" target="_blank" class="btn btn-sm btn-outline-primary text-nowrap">
            <i class="bi bi-printer me-1"></i>SPK &amp; Logbook
          </a>
        <?php endif; ?>

        <?php if (!empty($r['semprop_id']) && !empty($r['sp_nomor_ba'])): ?>
          <a href="<?= base_url('bapendik/cetak_ba_semprop.php?id=' . (int)$r['semprop_id']) ?>" target="_blank" class="btn btn-sm btn-outline-warning text-dark text-nowrap" title="Nomor BA: <?= e($r['sp_nomor_ba']) ?>">
            <i class="bi bi-printer me-1"></i>BA Semprop
          </a>
          <?php if (!empty($r['sp_ba_ttd'])): ?>
            <a href="download.php?type=ba_ttd&id=<?= (int)$r['semprop_id'] ?>" class="btn btn-sm btn-warning text-dark text-nowrap">
              <i class="bi bi-download me-1"></i>BA Semprop TTD
            </a>
          <?php endif; ?>
        <?php endif; ?>

        <?php if (!empty($r['semhas_id']) && !empty($r['sh_nomor_ba'])): ?>
          <a href="<?= base_url('bapendik/cetak_ba_semhas.php?id=' . (int)$r['semhas_id']) ?>" target="_blank" class="btn btn-sm btn-outline-info text-dark text-nowrap" title="Nomor BA: <?= e($r['sh_nomor_ba']) ?>">
            <i class="bi bi-printer me-1"></i>BA Semhas
          </a>
          <?php if (!empty($r['sh_ba_ttd'])): ?>
            <a href="download.php?type=ba_ttd_semhas&id=<?= (int)$r['semhas_id'] ?>" class="btn btn-sm btn-info text-dark text-nowrap">
              <i class="bi bi-download me-1"></i>BA Semhas TTD
            </a>
          <?php endif; ?>
        <?php endif; ?>

        <?php if (!empty($r['ujian_id']) && !empty($r['ua_nomor_ba'])): ?>
          <a href="<?= base_url('bapendik/cetak_ba_ujian_akhir.php?id=' . (int)$r['ujian_id']) ?>" target="_blank" class="btn btn-sm btn-outline-success text-nowrap" title="Nomor BA: <?= e($r['ua_nomor_ba']) ?>">
            <i class="bi bi-printer me-1"></i>BA Ujian Akhir
          </a>
          <?php if (!empty($r['ua_ba_ttd'])): ?>
            <a href="download.php?type=ba_ttd_ujian&id=<?= (int)$r['ujian_id'] ?>" class="btn btn-sm btn-success text-nowrap">
              <i class="bi bi-download me-1"></i>BA Ujian Akhir TTD
            </a>
          <?php endif; ?>
        <?php endif; ?>
      </div>
    </div>
  </div>
<?php endforeach; endif; ?>
<?php require_once __DIR__ . '/footer.php'; ?>
