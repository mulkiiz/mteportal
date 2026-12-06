<?php
$user = current_user();
$flash = get_flash();
$pageTitle = $pageTitle ?? APP_NAME;
$currentPage = basename($_SERVER['PHP_SELF'] ?? '');
$mtePortalUrl = preg_replace('#/(?:komisi|kelola-komisi(?:/public)?)/?$#', '/', base_url(''));
if (!$mtePortalUrl) {
    $mtePortalUrl = '/';
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title><?= e($pageTitle) ?></title>
  <link rel="icon" type="image/svg+xml" href="<?= e($mtePortalUrl) ?>simulasi_assets/unsoed-favicon.svg?v=1">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css" rel="stylesheet">
  <style>
    :root {
      --mte-ink: #172c35;
      --mte-muted: #718186;
      --mte-primary: #2563eb;
      --mte-primary-dark: #1d4ed8;
      --mte-line: #dfe5f0;
      --mte-surface: #ffffff;
      --mte-tint: #e8f4ee;
      --mte-tint-border: #bed9ce;
      --bs-primary: #2563eb;
      --bs-primary-rgb: 37, 99, 235;
      --bs-link-color: #2563eb;
      --bs-link-hover-color: #1d4ed8;
    }
    html, body { height: 100%; }
    body {
      min-height: 100vh;
      display: flex;
      flex-direction: column;
      background: linear-gradient(180deg, #eaf4ef, #f5f8f6 260px);
      background-attachment: fixed;
      color: var(--mte-ink);
      font-family: Inter, "Segoe UI", Arial, sans-serif;
    }
    .mte-header {
      position: sticky;
      top: 0;
      z-index: 1020;
      display: flex;
      min-height: 74px;
      align-items: center;
      justify-content: space-between;
      gap: 16px;
      padding: 10px max(24px, calc((100% - 1320px) / 2));
      border-bottom: 1px solid var(--mte-line);
      background: #fff;
      box-shadow: 0 2px 12px rgba(23, 63, 53, 0.04);
    }
    .mte-brand {
      display: flex;
      align-items: center;
      gap: 11px;
      color: var(--mte-ink);
      text-decoration: none;
      line-height: 1.4;
    }
    .mte-brand:hover { color: var(--mte-ink); text-decoration: none; }
    .mte-brand-mark {
      display: grid;
      width: 42px;
      height: 42px;
      flex: 0 0 42px;
      place-items: center;
      border-radius: 10px;
      background: linear-gradient(145deg, #3b82f6, #1d4ed8);
      box-shadow: 0 3px 8px rgba(29, 78, 216, 0.2);
      color: #fff;
      font-size: 13px;
      font-weight: 800;
      letter-spacing: -0.5px;
    }
    .mte-brand strong { display: block; font-size: 14px; font-weight: 700; letter-spacing: -0.2px; }
    .mte-brand small { display: block; margin-top: 2px; color: var(--mte-muted); font-size: 11px; }
    .mte-header-actions {
      display: flex;
      align-items: center;
      flex-wrap: wrap;
      gap: 8px;
    }
    .mte-user-pill {
      display: inline-flex;
      align-items: center;
      gap: 8px;
      padding: 5px 10px;
      border: 1px solid var(--mte-line);
      border-radius: 999px;
      background: #f8fafc;
      font-size: 12px;
      color: var(--mte-ink);
    }
    .mte-role-badge {
      padding: 2px 8px;
      border-radius: 999px;
      background: #eaf1ff;
      color: var(--mte-primary-dark);
      font-size: 11px;
      font-weight: 700;
    }
    .mte-btn-quiet {
      display: inline-flex;
      align-items: center;
      gap: 6px;
      min-height: 34px;
      padding: 6px 12px;
      border: 1px solid var(--mte-line);
      border-radius: 8px;
      background: #fff;
      color: var(--mte-ink);
      font-size: 12px;
      font-weight: 600;
      text-decoration: none;
      transition: background 0.15s ease, border-color 0.15s ease;
    }
    .mte-btn-quiet:hover {
      border-color: #a9c8c0;
      background: #f5faf7;
      color: var(--mte-ink);
      text-decoration: none;
    }
    .mte-btn-quiet i { color: var(--mte-primary); }
    .mte-main {
      flex: 1 0 auto;
      padding-top: 24px;
      padding-bottom: 40px;
    }
    .mte-tabs {
      display: flex;
      flex-wrap: wrap;
      gap: 5px;
      padding: 6px;
      margin-bottom: 24px;
      border: 1px solid var(--mte-line);
      border-radius: 11px;
      background: #fff;
      box-shadow: 0 4px 14px rgba(21, 63, 52, 0.03);
    }
    .mte-tabs a {
      display: inline-flex;
      align-items: center;
      gap: 8px;
      padding: 6px 11px;
      border: 1px solid transparent;
      border-radius: 8px;
      color: #334f54;
      font-size: 13px;
      font-weight: 600;
      text-decoration: none;
      transition: background 0.15s ease, border-color 0.15s ease, color 0.15s ease;
    }
    .mte-tabs a:hover,
    .mte-tabs a.active {
      border-color: var(--mte-tint-border);
      background: var(--mte-tint);
      color: var(--mte-primary-dark);
    }
    .mte-nav-icon {
      display: grid;
      width: 28px;
      height: 28px;
      flex: 0 0 28px;
      place-items: center;
      border-radius: 7px;
      background: #edf5f1;
      color: var(--mte-primary);
      font-size: 14px;
    }
    .mte-tabs a.active .mte-nav-icon {
      background: var(--mte-primary);
      color: #fff;
    }
    .card {
      border: 1px solid var(--mte-line);
      border-radius: 12px;
      background: #fff;
      box-shadow: 0 4px 14px rgba(21, 63, 52, 0.04);
    }
    .menu-card {
      transition: transform 0.15s ease, box-shadow 0.15s ease, border-color 0.15s ease;
      text-decoration: none;
      color: inherit;
      display: block;
    }
    .menu-card:hover {
      transform: translateY(-2px);
      border-color: var(--mte-tint-border);
      box-shadow: 0 8px 22px rgba(21, 63, 52, 0.08);
      color: inherit;
    }
    .btn { border-radius: 8px; font-weight: 600; }
    .btn-primary {
      background-color: var(--mte-primary);
      border-color: var(--mte-primary);
    }
    .btn-primary:hover, .btn-primary:focus {
      background-color: var(--mte-primary-dark);
      border-color: var(--mte-primary-dark);
    }
    .form-control, .form-select {
      border-color: #cddfd6;
      border-radius: 7px;
      background-color: #fbfdfc;
    }
    .form-control:focus, .form-select:focus {
      border-color: #8fb1f2;
      box-shadow: 0 0 0 3px rgba(37, 99, 235, 0.14);
      background-color: #fff;
    }
    .table thead th {
      background: #edf5f0;
      color: #334f54;
      border-bottom-color: var(--mte-line);
      font-size: 0.78rem;
      font-weight: 700;
      text-transform: uppercase;
      letter-spacing: 0.03em;
    }
    .table tbody tr:hover { background-color: #f4f9f6; }
    .mte-footer {
      margin-top: auto;
      padding: 16px 24px;
      border-top: 1px solid var(--mte-line);
      background: #fff;
      color: var(--mte-muted);
      font-size: 12px;
      text-align: center;
    }
    @media (max-width: 768px) {
      .mte-header { padding: 10px 14px; flex-wrap: wrap; }
      .mte-tabs { gap: 4px; }
      .mte-tabs a { font-size: 12px; padding: 5px 8px; }
      .mte-nav-icon { width: 24px; height: 24px; flex-basis: 24px; font-size: 12px; }
    }
  </style>
</head>
<body>
<header class="mte-header">
  <a class="mte-brand" href="<?= base_url($user ? ($user['role'] === 'bapendik' ? 'bapendik/dashboard' : 'mahasiswa/dashboard') : '') ?>">
    <span class="mte-brand-mark">MTE</span>
    <span>
      <strong>Magister Teknik Elektro</strong>
      <small>Portal Administrasi Tesis &bull; UNSOED</small>
    </span>
  </a>
  <div class="mte-header-actions">
    <?php if ($user): ?>
      <span class="mte-user-pill">
        <strong><?= e($user['nama']) ?><?= !empty($user['nim']) ? ' (' . e($user['nim']) . ')' : '' ?></strong>
        <span class="mte-role-badge"><?= e(role_label($user['role'])) ?></span>
      </span>
      <?php if ($user['role'] === 'mahasiswa'): ?>
        <a href="<?= base_url('mahasiswa/ubah_sandi') ?>" class="mte-btn-quiet">
          <i class="bi bi-key"></i> Ubah Sandi
        </a>
        <a href="<?= base_url('?logout=1') ?>" class="mte-btn-quiet">
          <i class="bi bi-box-arrow-right"></i> Keluar
        </a>
      <?php else: ?>
        <a href="<?= e($mtePortalUrl) ?>admin/" class="mte-btn-quiet">
          <i class="bi bi-arrow-left"></i> Dashboard MTE
        </a>
      <?php endif; ?>
    <?php else: ?>
      <a href="<?= e($mtePortalUrl) ?>" class="mte-btn-quiet">
        <i class="bi bi-arrow-left"></i> Kembali ke Portal MTE
      </a>
    <?php endif; ?>
  </div>
</header>

<main class="container mte-main">
  <?php if ($user && $user['role'] === 'mahasiswa'): ?>
    <?php
      $navItems = [
          ['mahasiswa/dashboard', 'dashboard.php', 'bi-house-door', 'Beranda'],
          ['mahasiswa/pengajuan', 'pengajuan.php', 'bi-file-earmark-text', 'Pengajuan & SPK'],
          ['mahasiswa/semprop', 'semprop.php', 'bi-easel', 'Semprop'],
          ['mahasiswa/semhas', 'semhas.php', 'bi-journal-check', 'Semhas'],
          ['mahasiswa/ujian_akhir', 'ujian_akhir.php', 'bi-mortarboard', 'Ujian Akhir'],
          ['mahasiswa/lama_tesis', 'lama_tesis.php', 'bi-clock-history', 'Lama Tesis'],
      ];
    ?>
    <nav class="mte-tabs" aria-label="Navigasi Portal Tesis">
      <?php foreach ($navItems as [$path, $file, $icon, $label]): ?>
        <a href="<?= base_url($path) ?>" class="<?= $currentPage === $file ? 'active' : '' ?>">
          <span class="mte-nav-icon"><i class="bi <?= e($icon) ?>"></i></span>
          <?= e($label) ?>
        </a>
      <?php endforeach; ?>
    </nav>
  <?php elseif ($user && $user['role'] === 'bapendik'): ?>
    <div class="row g-3 mb-4">
      <div class="col-lg-2">
        <h5 class="fw-bold mb-2">Menu Komisi</h5>
        <a href="<?= base_url('bapendik/dashboard') ?>" class="card menu-card p-3 border-start border-4 border-primary <?= $currentPage === 'dashboard.php' ? 'bg-primary bg-opacity-10' : '' ?>">
          <div class="text-primary mb-1"><i class="bi bi-people-fill fs-4"></i></div>
          <h6 class="fw-bold mb-0 small">Plot Dosen</h6>
          <div class="text-muted" style="font-size:0.75rem;">Penetapan pembimbing</div>
        </a>
      </div>
      <div class="col-lg-10">
        <h5 class="fw-bold mb-2">Menu Bapendik</h5>
        <div class="row g-2">
          <div class="col-6 col-md-4 col-xl">
            <a href="<?= base_url('bapendik/templates') ?>" class="card menu-card p-3 h-100 border-start border-4 border-secondary <?= $currentPage === 'templates.php' ? 'bg-secondary bg-opacity-10' : '' ?>">
              <div class="text-secondary mb-1"><i class="bi bi-folder-plus fs-4"></i></div>
              <h6 class="fw-bold mb-0 small">Template Form</h6>
              <div class="text-muted" style="font-size:0.75rem;">Unggah form</div>
            </a>
          </div>
          <div class="col-6 col-md-4 col-xl">
            <a href="<?= base_url('bapendik/spk') ?>" class="card menu-card p-3 h-100 border-start border-4 border-primary <?= $currentPage === 'spk.php' ? 'bg-primary bg-opacity-10' : '' ?>">
              <div class="text-primary mb-1"><i class="bi bi-file-earmark-check fs-4"></i></div>
              <h6 class="fw-bold mb-0 small">SPK</h6>
              <div class="text-muted" style="font-size:0.75rem;">Nomor &amp; cetak SPK</div>
            </a>
          </div>
          <div class="col-6 col-md-4 col-xl">
            <a href="<?= base_url('bapendik/semprop') ?>" class="card menu-card p-3 h-100 border-start border-4 border-warning <?= $currentPage === 'semprop.php' ? 'bg-warning bg-opacity-10' : '' ?>">
              <div class="text-warning mb-1"><i class="bi bi-easel fs-4"></i></div>
              <h6 class="fw-bold mb-0 small">Semprop</h6>
              <div class="text-muted" style="font-size:0.75rem;">BA &amp; nilai</div>
            </a>
          </div>
          <div class="col-6 col-md-4 col-xl">
            <a href="<?= base_url('bapendik/semhas') ?>" class="card menu-card p-3 h-100 border-start border-4 border-info <?= $currentPage === 'semhas.php' ? 'bg-info bg-opacity-10' : '' ?>">
              <div class="text-info mb-1"><i class="bi bi-award fs-4"></i></div>
              <h6 class="fw-bold mb-0 small">Semhas</h6>
              <div class="text-muted" style="font-size:0.75rem;">BA &amp; nilai</div>
            </a>
          </div>
          <div class="col-6 col-md-4 col-xl">
            <a href="<?= base_url('bapendik/ujian_akhir') ?>" class="card menu-card p-3 h-100 border-start border-4 border-success <?= $currentPage === 'ujian_akhir.php' ? 'bg-success bg-opacity-10' : '' ?>">
              <div class="text-success mb-1"><i class="bi bi-mortarboard fs-4"></i></div>
              <h6 class="fw-bold mb-0 small">Ujian Akhir</h6>
              <div class="text-muted" style="font-size:0.75rem;">BA &amp; nilai</div>
            </a>
          </div>
          <div class="col-6 col-md-4 col-xl">
            <a href="<?= base_url('bapendik/lama_tesis') ?>" class="card menu-card p-3 h-100 border-start border-4 border-dark <?= $currentPage === 'lama_tesis.php' ? 'bg-dark bg-opacity-10' : '' ?>">
              <div class="text-dark mb-1"><i class="bi bi-clock-history fs-4"></i></div>
              <h6 class="fw-bold mb-0 small">Lama Tesis</h6>
              <div class="text-muted" style="font-size:0.75rem;">Durasi &amp; BA</div>
            </a>
          </div>
        </div>
      </div>
    </div>
  <?php endif; ?>

  <?php if ($flash): ?>
    <div class="alert alert-<?= e($flash['type']) ?> alert-dismissible fade show">
      <?= e($flash['message']) ?>
      <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
  <?php endif; ?>
