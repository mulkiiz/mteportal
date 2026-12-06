<?php
declare(strict_types=1);

if (!defined('MTE_PORTAL_ROUTED')) {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/ttd_lib.php';
date_default_timezone_set('Asia/Jakarta');
header('Content-Type: text/html; charset=UTF-8');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: same-origin');
header('Cache-Control: no-store');

function mte_ttd_admin_link(array $params = []): string
{
    $clean = [];
    foreach ($params as $k => $v) {
        if ($v !== null && $v !== '') {
            $clean[$k] = $v;
        }
    }
    return './' . ($clean ? '?' . http_build_query($clean) : '');
}

function mte_ttd_csrf_field(): string
{
    return '<input type="hidden" name="csrf_token" value="' . mte_ttd_e(mte_portal_csrf_token()) . '">';
}

function mte_ttd_redirect(array $params, string $message, string $type = 'success'): void
{
    mte_portal_session_start();
    $_SESSION['mte_ttd_flash'] = [$type, $message];
    header('Location: ' . mte_ttd_admin_link($params), true, 303);
    exit;
}

$fatal = '';
$error = '';
$flash = null;
mte_portal_session_start();
if (!empty($_SESSION['mte_ttd_flash']) && is_array($_SESSION['mte_ttd_flash'])) {
    $flash = $_SESSION['mte_ttd_flash'];
    unset($_SESSION['mte_ttd_flash']);
}

try {
    mte_ttd_bootstrap();
} catch (Throwable $e) {
    error_log('[MTE TTD] Bootstrap error: ' . $e->getMessage());
    $fatal = 'Tabel modul Kelola-TTD belum dapat disiapkan. Periksa koneksi database portal MTE.';
}

// Binary endpoints: download/preview PDF or QR PNG
if ($fatal === '' && isset($_GET['qr_png'])) {
    $doc = mte_ttd_get_dokumen(mte_ttd_id($_GET['qr_png']));
    if (!$doc) {
        http_response_code(404);
        exit('Dokumen tidak ditemukan.');
    }
    $png = MteQrCode::toPngBinary(mte_ttd_verify_url((string) $doc['kode_verifikasi']), 10, 2, mte_ttd_logo_path());
    header('Content-Type: image/png');
    if (!empty($_GET['dl'])) {
        header('Content-Disposition: attachment; filename="QR_' . $doc['kode_verifikasi'] . '.png"');
    }
    header('Content-Length: ' . strlen($png));
    echo $png;
    exit;
}

if ($fatal === '' && isset($_GET['berkas'])) {
    $doc = mte_ttd_get_dokumen(mte_ttd_id($_GET['id'] ?? ''));
    if (!$doc) {
        http_response_code(404);
        exit('Dokumen tidak ditemukan.');
    }
    $inline = empty($_GET['unduh']);
    if ($_GET['berkas'] === 'final' && !empty($doc['file_final_simpan'])) {
        mte_ttd_stream_pdf(mte_ttd_final_path((string) $doc['file_final_simpan']), (string) $doc['file_final_asli'], $inline);
    }
    mte_ttd_stream_pdf(mte_ttd_master_path((string) $doc['file_master_simpan']), (string) $doc['file_master_asli'], $inline);
}

$views = ['dokumen', 'form', 'detail', 'pejabat', 'pengaturan'];
$reqView = $_GET['view'] ?? 'dokumen';
$view = is_string($reqView) && in_array($reqView, $views, true) ? $reqView : 'dokumen';
$adminName = (string) ($adminUser['display_name'] ?? $adminUser['username'] ?? 'Admin Prodi MTE');
$adminId = (int) ($adminUser['id'] ?? 1);
$postedForm = null;
$postedPejabat = null;

if ($fatal === '' && ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    try {
        mte_portal_require_csrf();
        $action = (string) ($_POST['action'] ?? '');

        if ($action === 'simpan_dokumen') {
            $postedForm = $_POST;
            $view = 'form';
            $savedId = mte_ttd_save_dokumen($_POST, $_FILES['file_master'] ?? null, $adminId, $adminName);
            mte_ttd_redirect(['view' => 'detail', 'id' => $savedId], 'Dokumen master dan urutan penandatangan berhasil disimpan.');
        } elseif ($action === 'aktifkan_alur') {
            $docId = mte_ttd_id($_POST['id'] ?? '');
            mte_ttd_activate_draf($docId, $adminName);
            mte_ttd_redirect(['view' => 'detail', 'id' => $docId], 'Alur persetujuan diaktifkan. Penandatangan urutan pertama siap memberikan persetujuan.');
        } elseif ($action === 'setujui_admin') {
            $docId = mte_ttd_id($_POST['dokumen_id'] ?? '');
            $alurId = mte_ttd_id($_POST['alur_id'] ?? '');
            $decision = (string) ($_POST['keputusan'] ?? 'setujui');
            $catatan = (string) ($_POST['catatan'] ?? '');
            $res = mte_ttd_process_decision($alurId, $decision, $catatan, '', true, $adminName);
            $msg = !empty($res['selesai_semua'])
                ? 'Seluruh urutan persetujuan telah lengkap! Dokumen PDF Final ber-QR dan Lampiran Histori otomatis diterbitkan.'
                : ($decision === 'tolak' ? 'Status dokumen diubah menjadi Perlu Revisi.' : 'Persetujuan berhasil direkam dan giliran diteruskan ke urutan berikutnya.');
            mte_ttd_redirect(['view' => 'detail', 'id' => $docId], $msg);
        } elseif ($action === 'kirim_email_giliran') {
            $docId = mte_ttd_id($_POST['id'] ?? '');
            $mailRes = mte_ttd_notify_active_step($docId, true);
            mte_ttd_redirect(['view' => 'detail', 'id' => $docId], $mailRes['message']);
        } elseif ($action === 'regenerate_final') {
            $docId = mte_ttd_id($_POST['id'] ?? '');
            mte_ttd_generate_final_pdf($docId, $adminName);
            mte_ttd_redirect(['view' => 'detail', 'id' => $docId], 'Dokumen PDF Final (QR kiri bawah + Lampiran Histori Persetujuan) berhasil diperbarui.');
        } elseif ($action === 'unggah_final_manual') {
            $docId = mte_ttd_id($_POST['id'] ?? '');
            mte_ttd_upload_manual_final($docId, $_FILES['file_final_manual'] ?? null, $adminName);
            mte_ttd_redirect(['view' => 'detail', 'id' => $docId], 'Berkas PDF final pengganti berhasil diunggah.');
        } elseif ($action === 'hapus_dokumen') {
            $docId = mte_ttd_id($_POST['id'] ?? '');
            mte_ttd_delete_dokumen($docId);
            mte_ttd_redirect(['view' => 'dokumen'], 'Dokumen beserta riwayat persetujuannya telah dihapus.');
        } elseif ($action === 'simpan_pejabat') {
            $postedPejabat = $_POST;
            $view = 'pejabat';
            mte_ttd_save_pejabat($_POST);
            mte_ttd_redirect(['view' => 'pejabat'], 'Data penandatangan berhasil disimpan.');
        } elseif ($action === 'simpan_pengaturan') {
            $view = 'pengaturan';
            $baseUrl = mte_ttd_text($_POST['base_url_publik'] ?? '', 200, 'Base URL Publik QR');
            if ($baseUrl !== '' && (!preg_match('#^https?://#i', $baseUrl) || filter_var($baseUrl, FILTER_VALIDATE_URL) === false)) {
                throw new InvalidArgumentException('Base URL Publik harus diawali http:// atau https:// (contoh: https://mte.ft.unsoed.ac.id).');
            }
            $clientId = mte_ttd_text($_POST['google_client_id'] ?? '', 200, 'Google Client ID');
            mte_ttd_set_setting('base_url_publik', rtrim($baseUrl, '/'));
            mte_ttd_set_setting('google_client_id', $clientId);
            if (!empty($_POST['regenerate_semua'])) {
                $selesaiDocs = mte_portal_rows("SELECT id FROM mte_ttd_dokumen WHERE status='selesai' AND sumber_final='otomatis'");
                foreach ($selesaiDocs as $sd) {
                    mte_ttd_generate_final_pdf((int) $sd['id'], $adminName);
                }
                mte_ttd_redirect(['view' => 'pengaturan'], 'Pengaturan disimpan & ' . count($selesaiDocs) . ' dokumen PDF final berhasil diperbarui dengan URL QR baru.');
            }
            mte_ttd_redirect(['view' => 'pengaturan'], 'Pengaturan modul Kelola-TTD berhasil disimpan.');
        } else {
            throw new InvalidArgumentException('Aksi tidak dikenali.');
        }
    } catch (InvalidArgumentException $e) {
        $error = $e->getMessage();
        http_response_code(422);
    } catch (RuntimeException $e) {
        $error = $e->getMessage();
        http_response_code(400);
    } catch (Throwable $e) {
        error_log('[MTE TTD] ' . $e->getMessage());
        $error = 'Permintaan belum dapat diproses: ' . $e->getMessage();
        http_response_code(500);
    }
}

$stats = ['total' => 0, 'menunggu' => 0, 'selesai' => 0, 'revisi' => 0, 'draf' => 0];
$filter = [
    'status' => isset($_GET['status']) && isset(mte_ttd_status_list()[$_GET['status']]) ? (string) $_GET['status'] : '',
    'kategori' => isset($_GET['kategori']) && isset(mte_ttd_kategori_list()[$_GET['kategori']]) ? (string) $_GET['kategori'] : '',
    'q' => isset($_GET['q']) && is_string($_GET['q']) ? trim(mb_substr($_GET['q'], 0, 120, 'UTF-8')) : '',
];
$dokumenList = [];
$pejabatAktif = [];
$pejabatSemua = [];
$detailDoc = null;
$formDoc = null;
$editPejabat = null;

if ($fatal === '') {
    try {
        $stats = mte_ttd_stats();
        $pejabatSemua = mte_ttd_pejabat_list(false);
        $pejabatAktif = mte_ttd_pejabat_list(true);

        if ($view === 'dokumen') {
            $dokumenList = mte_ttd_list_dokumen($filter);
        } elseif ($view === 'detail') {
            $detailDoc = mte_ttd_get_dokumen(mte_ttd_id($_GET['id'] ?? ''));
            if (!$detailDoc) {
                http_response_code(404);
                $error = 'Dokumen tidak ditemukan.';
                $view = 'dokumen';
                $dokumenList = mte_ttd_list_dokumen($filter);
            }
        } elseif ($view === 'form') {
            $editId = mte_ttd_id($_GET['id'] ?? ($postedForm['id'] ?? ''));
            $existingDoc = $editId > 0 ? mte_ttd_get_dokumen($editId) : null;
            $defaultKoor = null;
            foreach ($pejabatAktif as $p) {
                if (stripos((string) $p['jabatan_default'], 'Koordinator Program Studi') !== false) {
                    $defaultKoor = $p;
                    break;
                }
            }
            $formDoc = [
                'id' => $existingDoc ? (int) $existingDoc['id'] : 0,
                'judul' => $existingDoc['judul'] ?? '',
                'nomor_dokumen' => $existingDoc['nomor_dokumen'] ?? '',
                'kategori' => $existingDoc['kategori'] ?? 'RPS',
                'posisi_qr' => $existingDoc['posisi_qr'] ?? 'kiri_bawah',
                'keterangan' => $existingDoc['keterangan'] ?? '',
                'file_master_asli' => $existingDoc['file_master_asli'] ?? '',
                'status' => $existingDoc['status'] ?? 'menunggu',
                'alur' => $existingDoc ? $existingDoc['alur'] : [
                    ['pejabat_id' => '', 'jabatan' => 'Dosen Pengampu', 'nama' => '', 'nip' => '', 'jenis' => 'Tanda Tangan'],
                    [
                        'pejabat_id' => $defaultKoor['id'] ?? '',
                        'jabatan' => 'Koordinator Program Studi S2 Teknik Elektro',
                        'nama' => $defaultKoor['nama'] ?? '',
                        'nip' => $defaultKoor['nip'] ?? '',
                        'jenis' => 'Tanda Tangan',
                    ],
                ],
            ];
            if ($postedForm) {
                foreach (['judul', 'nomor_dokumen', 'kategori', 'posisi_qr', 'keterangan'] as $fKey) {
                    if (isset($postedForm[$fKey]) && is_string($postedForm[$fKey])) {
                        $formDoc[$fKey] = $postedForm[$fKey];
                    }
                }
                if (!empty($postedForm['alur']) && is_array($postedForm['alur'])) {
                    $formDoc['alur'] = array_values($postedForm['alur']);
                }
            }
        } elseif ($view === 'pejabat') {
            if (!empty($_GET['edit'])) {
                $editPejabat = mte_portal_one('SELECT * FROM mte_ttd_pejabat WHERE id=?', 'i', [mte_ttd_id($_GET['edit'])]);
            }
            if ($postedPejabat && $editPejabat) {
                $editPejabat = array_merge($editPejabat, $postedPejabat, ['email' => $editPejabat['email'] ?? '']);
                $editPejabat['aktif'] = !empty($postedPejabat['aktif']) ? 1 : 0;
                $editPejabat['is_pengelola'] = !empty($postedPejabat['is_pengelola']) ? 1 : 0;
            }
        }
    } catch (Throwable $e) {
        error_log('[MTE TTD] Load error: ' . $e->getMessage());
        $fatal = 'Data modul Kelola-TTD belum dapat dimuat.';
    }
}

$activeTab = in_array($view, ['form', 'detail'], true) ? 'dokumen' : $view;
$tabs = [
    'dokumen' => ['Dokumen & Alur TTD', 'ttd'],
    'pejabat' => ['Master Penandatangan', 'dosen'],
    'pengaturan' => ['Pengaturan QR', 'qr'],
];
?>
<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="color-scheme" content="light">
    <title>Kelola TTD Digital · MTE UNSOED</title>
    <link rel="icon" type="image/svg+xml" href="<?= mte_ttd_e($assetPath) ?>/unsoed-favicon.svg?v=1">
    <link rel="stylesheet" href="<?= mte_ttd_e($assetPath) ?>/st-base.css?v=1">
    <link rel="stylesheet" href="<?= mte_ttd_e($assetPath) ?>/portal-admin.css?v=16">
    <link rel="stylesheet" href="<?= mte_ttd_e($assetPath) ?>/portal-brand.css?v=2">
    <link rel="stylesheet" href="ttd.css?v=2">
    <script src="ttd.js?v=2" defer></script>
</head>
<body class="ttd-app admin-page">
<header class="admin-header no-print">
    <a class="admin-brand" href="<?= mte_ttd_e(mte_ttd_admin_link()) ?>">
        <?php mteAdminBrand('Kelola tanda tangan digital & verifikasi QR'); ?>
    </a>
    <nav class="admin-header-actions" aria-label="Navigasi Pengelolaan MTE">
        <a class="admin-button admin-button-quiet" href="<?= mte_ttd_e(mte_portal_url('/ttd/')) ?>" target="_blank" rel="noopener"><?php mteIcon($assetPath, 'external'); ?> Portal Penandatangan</a>
        <?php if (empty($adminUser['via_ttd_google'])): ?>
            <a class="admin-button admin-button-quiet ttd-dashboard-link" href="<?= mte_ttd_e(mte_portal_url('/admin/')) ?>"><?php mteIcon($assetPath, 'arrow'); ?> Dashboard MTE</a>
            <form method="post" action="<?= mte_ttd_e(mte_portal_url('/admin/')) ?>">
                <?= mte_ttd_csrf_field() ?>
                <input type="hidden" name="action" value="logout">
                <button class="admin-button admin-button-quiet" type="submit"><?php mteIcon($assetPath, 'keluar'); ?> Keluar</button>
            </form>
        <?php else: ?>
            <form method="post" action="<?= mte_ttd_e(mte_portal_url('/ttd/')) ?>">
                <?= mte_ttd_csrf_field() ?>
                <input type="hidden" name="action" value="keluar">
                <button class="admin-button admin-button-quiet" type="submit"><?php mteIcon($assetPath, 'keluar'); ?> Keluar (<?= mte_ttd_e((string) $adminUser['username']) ?>)</button>
            </form>
        <?php endif; ?>
    </nav>
</header>

<main class="ttd-main">
    <div class="ttd-page-head no-print">
        <div class="admin-title">
            <span class="admin-title-icon"><?php mteIcon($assetPath, 'ttd'); ?></span>
            <div>
                <span class="admin-eyebrow">LAYANAN DOKUMEN DIGITAL PRODI</span>
                <h1>Kelola TTD Digital</h1>
                <p>Unggah master dokumen prodi, atur urutan persetujuan berjenjang (Dosen, Kaprodi, Kajur, hingga Dekan), dan terbitkan QR verifikasi otomatis.</p>
            </div>
        </div>
        <div class="ttd-head-actions">
            <?php if ($view !== 'form'): ?>
                <a class="admin-button admin-button-primary" href="<?= mte_ttd_e(mte_ttd_admin_link(['view' => 'form'])) ?>"><?php mteIcon($assetPath, 'tambah'); ?> Unggah Master &amp; Atur TTD</a>
            <?php else: ?>
                <a class="admin-button" href="<?= mte_ttd_e(mte_ttd_admin_link(['view' => 'dokumen'])) ?>">Kembali ke Daftar</a>
            <?php endif; ?>
        </div>
    </div>

    <nav class="ttd-tabs no-print" aria-label="Menu Kelola TTD">
        <?php foreach ($tabs as $tabKey => $tabMeta): ?>
            <a href="<?= mte_ttd_e(mte_ttd_admin_link(['view' => $tabKey])) ?>" class="<?= $activeTab === $tabKey ? 'active' : '' ?>" <?= $activeTab === $tabKey ? 'aria-current="page"' : '' ?>>
                <span class="admin-nav-icon"><?php mteIcon($assetPath, $tabMeta[1]); ?></span>
                <span><?= mte_ttd_e($tabMeta[0]) ?></span>
            </a>
        <?php endforeach; ?>
    </nav>

    <?php if ($fatal !== ''): ?>
        <div class="admin-alert admin-alert-error" role="alert"><?= mte_ttd_e($fatal) ?></div>
    <?php else: ?>
        <?php if ($flash): ?>
            <div class="admin-alert admin-alert-<?= mte_ttd_e($flash[0]) ?>" role="status"><?= mte_ttd_e($flash[1]) ?></div>
        <?php endif; ?>
        <?php if ($error !== ''): ?>
            <div class="admin-alert admin-alert-error" role="alert"><?= mte_ttd_e($error) ?></div>
        <?php endif; ?>

        <?php if ($view === 'dokumen'): ?>
            <section class="ttd-stats" aria-label="Ringkasan dokumen TTD">
                <div class="ttd-stat-card"><span>Total Master Dokumen</span><strong><?= (int) $stats['total'] ?></strong></div>
                <div class="ttd-stat-card"><span>Menunggu Giliran TTD</span><strong><?= (int) $stats['menunggu'] ?></strong></div>
                <div class="ttd-stat-card"><span>Selesai &amp; Terbit QR</span><strong><?= (int) $stats['selesai'] ?></strong></div>
                <div class="ttd-stat-card"><span>Perlu Revisi / Draf</span><strong><?= (int) ($stats['revisi'] + $stats['draf']) ?></strong></div>
            </section>

            <form method="get" class="ttd-filters no-print">
                <input type="hidden" name="view" value="dokumen">
                <label>Status
                    <select name="status">
                        <option value="">Semua status</option>
                        <?php foreach (mte_ttd_status_list() as $sKey => $sLabel): ?>
                            <option value="<?= mte_ttd_e($sKey) ?>" <?= $filter['status'] === $sKey ? 'selected' : '' ?>><?= mte_ttd_e($sLabel) ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <label>Kategori
                    <select name="kategori">
                        <option value="">Semua kategori</option>
                        <?php foreach (mte_ttd_kategori_list() as $kKey => $kLabel): ?>
                            <option value="<?= mte_ttd_e($kKey) ?>" <?= $filter['kategori'] === $kKey ? 'selected' : '' ?>><?= mte_ttd_e($kKey) ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <label class="ttd-grow">Cari dokumen / kode QR / penandatangan
                    <input type="text" name="q" value="<?= mte_ttd_e($filter['q']) ?>" placeholder="Contoh: Komputasi Numeris, MTE25111, Mulki...">
                </label>
                <button type="submit" class="admin-button admin-button-primary">Terapkan</button>
                <a class="admin-button" href="<?= mte_ttd_e(mte_ttd_admin_link(['view' => 'dokumen'])) ?>">Reset</a>
            </form>

            <?php if (!$dokumenList): ?>
                <div class="admin-empty">
                    Belum ada dokumen pada daftar ini. Klik <strong>Unggah Master &amp; Atur TTD</strong> untuk mengunggah PDF dokumen prodi beserta urutan penandatangannya.
                </div>
            <?php else: ?>
                <div class="admin-table-wrap">
                    <table class="admin-table">
                        <thead>
                            <tr>
                                <th>Dokumen &amp; Kategori</th>
                                <th>Kode Verifikasi QR</th>
                                <th>Progres Urutan TTD</th>
                                <th>Status</th>
                                <th>Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                        <?php foreach ($dokumenList as $row):
                            $totAlur = max(1, (int) $row['total_alur']);
                            $doneAlur = (int) $row['selesai_alur'];
                            $pct = min(100, (int) round(($doneAlur / $totAlur) * 100));
                            $statusLabels = mte_ttd_status_list();
                            $vUrl = mte_ttd_verify_url((string) $row['kode_verifikasi']);
                        ?>
                            <tr>
                                <td>
                                    <strong><a href="<?= mte_ttd_e(mte_ttd_admin_link(['view' => 'detail', 'id' => (int) $row['id']])) ?>"><?= mte_ttd_e($row['judul']) ?></a></strong>
                                    <small>
                                        <?= mte_ttd_e($row['kategori']) ?>
                                        <?= $row['nomor_dokumen'] !== '' ? ' · No: ' . mte_ttd_e($row['nomor_dokumen']) : '' ?>
                                        · <?= (int) $row['jumlah_halaman'] ?> hal. master
                                    </small>
                                </td>
                                <td>
                                    <code><?= mte_ttd_e($row['kode_verifikasi']) ?></code>
                                    <small><a href="<?= mte_ttd_e($vUrl) ?>" target="_blank" rel="noopener">Buka halaman ceklist ↗</a></small>
                                </td>
                                <td>
                                    <span class="ttd-progress-text"><?= $doneAlur ?> dari <?= (int) $row['total_alur'] ?> tahap disetujui</span>
                                    <div class="ttd-progress-bar <?= $row['status'] === 'selesai' ? 'is-done' : '' ?>"><span style="width:<?= $pct ?>%"></span></div>
                                    <?php if (!empty($row['penandatangan_aktif']) && $row['status'] === 'menunggu'): ?>
                                        <small>Giliran aktif: <strong><?= mte_ttd_e((string) $row['penandatangan_aktif']) ?></strong></small>
                                    <?php elseif ($row['status'] === 'selesai'): ?>
                                        <small>Selesai: <?= mte_ttd_e(mte_ttd_format_waktu_indo($row['diselesaikan_pada'])) ?></small>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <span class="ttd-badge is-<?= mte_ttd_e($row['status']) ?>"><?= mte_ttd_e($statusLabels[$row['status']] ?? $row['status']) ?></span>
                                </td>
                                <td>
                                    <div class="admin-row-actions">
                                        <a href="<?= mte_ttd_e(mte_ttd_admin_link(['view' => 'detail', 'id' => (int) $row['id']])) ?>"><?php mteIcon($assetPath, 'dokumen'); ?> Kelola Alur</a>
                                        <?php if (!empty($row['file_final_simpan'])): ?>
                                            <a href="<?= mte_ttd_e(mte_ttd_admin_link(['berkas' => 'final', 'id' => (int) $row['id'], 'unduh' => 1])) ?>"><?php mteIcon($assetPath, 'simpan'); ?> PDF Final</a>
                                        <?php endif; ?>
                                        <a href="<?= mte_ttd_e(mte_ttd_admin_link(['view' => 'form', 'id' => (int) $row['id']])) ?>"><?php mteIcon($assetPath, 'ubah'); ?> Ubah</a>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>

        <?php elseif ($view === 'form' && $formDoc): ?>
            <?php
            $isEdit = (int) $formDoc['id'] > 0;
            $jabatanOptions = mte_ttd_jabatan_list();
            ?>
            <script type="application/json" id="ttd-pejabat-json"><?= json_encode($pejabatAktif, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?></script>

            <form method="post" enctype="multipart/form-data" class="admin-form admin-form-wide">
                <?= mte_ttd_csrf_field() ?>
                <input type="hidden" name="action" value="simpan_dokumen">
                <input type="hidden" name="id" value="<?= (int) $formDoc['id'] ?>">

                <div class="admin-form-heading">
                    <div>
                        <span class="admin-eyebrow"><?= $isEdit ? 'UBAH DOKUMEN & URUTAN TTD' : 'UNGGAH DOKUMEN BARU' ?></span>
                        <h2><?= $isEdit ? 'Perbarui Master Dokumen & Urutan Penandatangan' : 'Unggah Master Dokumen & Pilih Urutan Penandatangan' ?></h2>
                    </div>
                    <a href="<?= mte_ttd_e($isEdit ? mte_ttd_admin_link(['view' => 'detail', 'id' => (int) $formDoc['id']]) : mte_ttd_admin_link(['view' => 'dokumen'])) ?>">Batal</a>
                </div>

                <div class="admin-form-grid">
                    <label>Judul Dokumen <span class="st-required">*</span>
                        <input type="text" name="judul" maxlength="255" placeholder="Contoh: RPS Komputasi Numeris (MTE25111)" value="<?= mte_ttd_e($formDoc['judul']) ?>" required>
                    </label>
                    <label>Kategori Dokumen
                        <select name="kategori">
                            <?php foreach (mte_ttd_kategori_list() as $kVal => $kText): ?>
                                <option value="<?= mte_ttd_e($kVal) ?>" <?= $formDoc['kategori'] === $kVal ? 'selected' : '' ?>><?= mte_ttd_e($kText) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </label>
                </div>

                <label>Nomor / Kode Dokumen / Keterangan
                    <input type="text" name="nomor_dokumen" maxlength="255" placeholder="Contoh: MTE25111/RPS/2025, Nomor Surat, atau keterangan singkat dokumen" value="<?= mte_ttd_e($formDoc['nomor_dokumen']) ?>">
                </label>

                <label>Berkas Master Dokumen (PDF tanpa TTD) <?= $isEdit ? '' : '<span class="st-required">*</span>' ?>
                    <small>Format PDF maksimal 15 MB. Penanda QR Code standar otomatis dibubuhkan di kiri bawah tiap halaman dan halaman <em>Lampiran: Histori alur persetujuan</em> ditambahkan di akhir dokumen setelah seluruh urutan menyetujui.<?= $isEdit ? ' Kosongkan bila tidak mengganti berkas master.' : '' ?></small>
                    <input type="file" name="file_master" accept="application/pdf,.pdf" <?= $isEdit ? '' : 'required' ?>>
                </label>
                <?php if ($isEdit && $formDoc['file_master_asli'] !== ''): ?>
                    <p class="admin-current-file">Berkas master saat ini: <strong><?= mte_ttd_e($formDoc['file_master_asli']) ?></strong></p>
                <?php endif; ?>

                <div class="ttd-card" style="margin-top:8px; background:#f8fbff;">
                    <div class="ttd-card-head">
                        <div>
                            <span class="admin-eyebrow">ALUR PERSETUJUAN BERJENJANG (INPUT OLEH PRODI)</span>
                            <h2>Urutan Penandatangan / Paraf</h2>
                            <p>Penandatangan nomor 1 akan menerima giliran pertama, disusul nomor 2, dan seterusnya hingga selesai. Tidak ada gambar cap/TTD di halaman 1; seluruh riwayat terekam resmi di halaman lampiran akhir.</p>
                        </div>
                        <button type="button" class="admin-button" id="ttd-add-step"><?php mteIcon($assetPath, 'tambah'); ?> Tambah Urutan</button>
                    </div>

                    <div class="ttd-presets">
                        <span class="ttd-presets-label">Template Cepat:</span>
                        <button type="button" class="ttd-preset-btn" data-preset="rps-2">RPS 2 TTD (Dosen → Koorprodi)</button>
                        <button type="button" class="ttd-preset-btn" data-preset="rps-3">RPS 3 TTD (Dosen 2 → Dosen 1 → Koorprodi)</button>
                        <button type="button" class="ttd-preset-btn" data-preset="prodi-kajur">Koorprodi → Ketua Jurusan</button>
                        <button type="button" class="ttd-preset-btn" data-preset="prodi-kajur-dekan">Koorprodi → Ketua Jurusan → Dekan</button>
                        <button type="button" class="ttd-preset-btn" data-preset="dosen-prodi-kajur">Dosen → Koorprodi → Ketua Jurusan</button>
                    </div>

                    <p id="ttd-reorder-status" role="status" class="visually-hidden"></p>

                    <div id="ttd-alur-container" class="ttd-alur-list">
                        <?php foreach (array_values($formDoc['alur']) as $idx => $step):
                            $curJab = trim((string) ($step['jabatan'] ?? 'Dosen Pengampu'));
                            if ($curJab === '__lainnya__') {
                                $curJab = trim((string) ($step['jabatan_custom'] ?? ''));
                            }
                            $isCustomJab = $curJab !== '' && !in_array($curJab, $jabatanOptions, true);
                        ?>
                            <div class="ttd-alur-row">
                                <span class="ttd-step-num"><?= $idx + 1 ?></span>
                                <div>
                                    <label>Pilih dari Master Penandatangan
                                        <select data-field="pejabat_id" name="alur[<?= $idx ?>][pejabat_id]">
                                            <option value="">— Pilih dosen / pejabat (atau ketik manual) —</option>
                                            <?php foreach ($pejabatAktif as $pj): ?>
                                                <option value="<?= (int) $pj['id'] ?>" <?= (int) ($step['pejabat_id'] ?? 0) === (int) $pj['id'] ? 'selected' : '' ?>>
                                                    <?= mte_ttd_e($pj['nama']) ?> (<?= mte_ttd_e($pj['jabatan_default']) ?>)
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                    </label>
                                </div>
                                <div>
                                    <label>Jabatan pada Dokumen Ini <span class="st-required">*</span>
                                        <select data-field="jabatan" name="alur[<?= $idx ?>][jabatan]" required>
                                            <?php foreach ($jabatanOptions as $jOpt): ?>
                                                <option value="<?= mte_ttd_e($jOpt) ?>" <?= (!$isCustomJab && $curJab === $jOpt) ? 'selected' : '' ?>><?= mte_ttd_e($jOpt) ?></option>
                                            <?php endforeach; ?>
                                            <option value="__lainnya__" <?= $isCustomJab ? 'selected' : '' ?>>+ Ketik Jabatan Lainnya...</option>
                                        </select>
                                    </label>
                                    <input type="text" class="ttd-sub-nip" data-field="jabatan_custom" name="alur[<?= $idx ?>][jabatan_custom]" maxlength="200" placeholder="Ketik nama jabatan..." aria-label="Jabatan lainnya" value="<?= $isCustomJab ? mte_ttd_e($curJab) : '' ?>" <?= $isCustomJab ? '' : 'hidden' ?>>
                                </div>
                                <div>
                                    <label>Nama Lengkap &amp; Gelar <span class="st-required">*</span>
                                        <input type="text" data-field="nama" name="alur[<?= $idx ?>][nama]" maxlength="200" placeholder="Nama beserta gelar akademik" value="<?= mte_ttd_e($step['nama'] ?? '') ?>" required>
                                    </label>
                                    <input type="text" class="ttd-sub-nip" data-field="nip" name="alur[<?= $idx ?>][nip]" maxlength="40" placeholder="NIP (opsional)" aria-label="NIP penandatangan" value="<?= mte_ttd_e($step['nip'] ?? '') ?>">
                                </div>
                                <div>
                                    <label>Jenis
                                        <select data-field="jenis" name="alur[<?= $idx ?>][jenis]">
                                            <option value="Tanda Tangan" <?= ($step['jenis'] ?? 'Tanda Tangan') === 'Tanda Tangan' ? 'selected' : '' ?>>Tanda Tangan</option>
                                            <option value="Paraf" <?= ($step['jenis'] ?? '') === 'Paraf' ? 'selected' : '' ?>>Paraf</option>
                                        </select>
                                    </label>
                                </div>
                                <div class="ttd-row-controls">
                                    <button type="button" class="ttd-icon-btn" data-move="up" title="Geser naik urutan" aria-label="Geser naik urutan">↑</button>
                                    <button type="button" class="ttd-icon-btn" data-move="down" title="Geser turun urutan" aria-label="Geser turun urutan">↓</button>
                                    <button type="button" class="ttd-icon-btn is-danger" data-remove-row title="Hapus urutan ini" aria-label="Hapus urutan ini">×</button>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>

                    <template id="ttd-alur-template">
                        <div class="ttd-alur-row">
                            <span class="ttd-step-num">1</span>
                            <div>
                                <label>Pilih dari Master Penandatangan
                                    <select data-field="pejabat_id">
                                        <option value="">— Pilih dosen / pejabat (atau ketik manual) —</option>
                                        <?php foreach ($pejabatAktif as $pj): ?>
                                            <option value="<?= (int) $pj['id'] ?>"><?= mte_ttd_e($pj['nama']) ?> (<?= mte_ttd_e($pj['jabatan_default']) ?>)</option>
                                        <?php endforeach; ?>
                                    </select>
                                </label>
                            </div>
                            <div>
                                <label>Jabatan pada Dokumen Ini <span class="st-required">*</span>
                                    <select data-field="jabatan" required>
                                        <?php foreach ($jabatanOptions as $jOpt): ?>
                                            <option value="<?= mte_ttd_e($jOpt) ?>"><?= mte_ttd_e($jOpt) ?></option>
                                        <?php endforeach; ?>
                                        <option value="__lainnya__">+ Ketik Jabatan Lainnya...</option>
                                    </select>
                                </label>
                                <input type="text" class="ttd-sub-nip" data-field="jabatan_custom" maxlength="200" placeholder="Ketik nama jabatan..." aria-label="Jabatan lainnya" hidden>
                            </div>
                            <div>
                                <label>Nama Lengkap &amp; Gelar <span class="st-required">*</span>
                                    <input type="text" data-field="nama" maxlength="200" placeholder="Nama beserta gelar akademik" required>
                                </label>
                                <input type="text" class="ttd-sub-nip" data-field="nip" maxlength="40" placeholder="NIP (opsional)" aria-label="NIP penandatangan">
                            </div>
                            <div>
                                <label>Jenis
                                    <select data-field="jenis">
                                        <option value="Tanda Tangan">Tanda Tangan</option>
                                        <option value="Paraf">Paraf</option>
                                    </select>
                                </label>
                            </div>
                            <div class="ttd-row-controls">
                                <button type="button" class="ttd-icon-btn" data-move="up" title="Geser naik urutan" aria-label="Geser naik urutan">↑</button>
                                <button type="button" class="ttd-icon-btn" data-move="down" title="Geser turun urutan" aria-label="Geser turun urutan">↓</button>
                                <button type="button" class="ttd-icon-btn is-danger" data-remove-row title="Hapus urutan ini" aria-label="Hapus urutan ini">×</button>
                            </div>
                        </div>
                    </template>

                    <?php if ($isEdit): ?>
                        <label class="admin-check" style="margin-top:8px;">
                            <input type="checkbox" name="reset_persetujuan" value="1">
                            <span>Ulangi persetujuan dari urutan ke-1 (centang bila isi dokumen direvisi dan wajib disetujui ulang dari awal)</span>
                        </label>
                    <?php endif; ?>
                </div>

                <div class="admin-form-actions">
                    <button type="submit" name="mode_simpan" value="mulai" class="admin-button admin-button-primary"><?php mteIcon($assetPath, 'simpan'); ?> Simpan &amp; Aktifkan Alur TTD</button>
                    <button type="submit" name="mode_simpan" value="draf" class="admin-button">Simpan sebagai Draf</button>
                    <a class="admin-button" href="<?= mte_ttd_e(mte_ttd_admin_link(['view' => 'dokumen'])) ?>">Batal</a>
                </div>
            </form>

        <?php elseif ($view === 'detail' && $detailDoc):
            $vUrl = mte_ttd_verify_url((string) $detailDoc['kode_verifikasi']);
            $hasFinal = !empty($detailDoc['file_final_simpan']) && is_file(mte_ttd_final_path((string) $detailDoc['file_final_simpan']));
            $statusLabels = mte_ttd_status_list();
        ?>
            <div class="ttd-detail-grid">
                <div>
                    <section class="ttd-card">
                        <div class="ttd-card-head">
                            <div>
                                <span class="ttd-badge is-<?= mte_ttd_e($detailDoc['status']) ?>"><?= mte_ttd_e($statusLabels[$detailDoc['status']] ?? $detailDoc['status']) ?></span>
                                <h2><?= mte_ttd_e($detailDoc['judul']) ?></h2>
                                <p>
                                    <?= mte_ttd_e($detailDoc['kategori']) ?>
                                    <?= $detailDoc['nomor_dokumen'] !== '' ? ' · Nomor: ' . mte_ttd_e($detailDoc['nomor_dokumen']) : '' ?>
                                    · Master <?= (int) $detailDoc['jumlah_halaman'] ?> halaman (<?= mte_ttd_e(mte_ttd_format_bytes((int) $detailDoc['ukuran_master'])) ?>)
                                </p>
                            </div>
                            <div class="ttd-head-actions">
                                <a class="admin-button" href="<?= mte_ttd_e(mte_ttd_admin_link(['view' => 'form', 'id' => (int) $detailDoc['id']])) ?>"><?php mteIcon($assetPath, 'ubah'); ?> Ubah / Revisi</a>
                                <?php if (in_array($detailDoc['status'], ['draf', 'revisi'], true)): ?>
                                    <form method="post">
                                        <?= mte_ttd_csrf_field() ?>
                                        <input type="hidden" name="action" value="aktifkan_alur">
                                        <input type="hidden" name="id" value="<?= (int) $detailDoc['id'] ?>">
                                        <button type="submit" class="admin-button admin-button-primary">Aktifkan Alur TTD</button>
                                    </form>
                                <?php endif; ?>
                            </div>
                        </div>

                        <?php if ($detailDoc['keterangan'] !== ''): ?>
                            <p style="margin:0 0 14px; padding:10px 12px; background:#f8fafc; border-left:3px solid var(--teal); border-radius:4px; font-size:12px;">
                                <?= nl2br(mte_ttd_e($detailDoc['keterangan']), false) ?>
                            </p>
                        <?php endif; ?>

                        <h3 style="margin:0 0 10px; font-size:14px;">Urutan Penandatangan &amp; Tautan Persetujuan</h3>
                        <div class="admin-table-wrap">
                            <table class="admin-table">
                                <thead>
                                    <tr>
                                        <th style="width:48px;">No</th>
                                        <th>Jabatan &amp; Nama Penandatangan</th>
                                        <th>Jenis</th>
                                        <th>Status &amp; Waktu</th>
                                        <th>Tautan Giliran / Aksi</th>
                                    </tr>
                                </thead>
                                <tbody>
                                <?php foreach ($detailDoc['alur'] as $step):
                                    $signLink = mte_ttd_sign_url((string) $step['token_akses']);
                                    $linkInputId = 'sign-link-' . (int) $step['id'];
                                    $waPhone = preg_replace('/[^0-9]/', '', (string) ($step['pejabat_wa'] ?? ''));
                                    if (strpos($waPhone, '08') === 0) {
                                        $waPhone = '62' . substr($waPhone, 1);
                                    }
                                    $waMsg = "Yth. " . $step['nama'] . ",\nMohon berkenan memberikan " . $step['jenis'] . " secara daring untuk dokumen Prodi S2 Teknik Elektro Unsoed:\n*" . $detailDoc['judul'] . "*\n(Urutan ke-" . (int) $step['urutan'] . " sebagai " . $step['jabatan'] . ").\n\nTautan persetujuan:\n" . $signLink;
                                    $waHref = ($waPhone !== '' ? 'https://wa.me/' . $waPhone : 'https://wa.me/') . '?text=' . rawurlencode($waMsg);
                                ?>
                                    <tr>
                                        <td style="min-width:auto; text-align:center;"><strong><?= (int) $step['urutan'] ?></strong></td>
                                        <td>
                                            <strong><?= mte_ttd_e($step['nama']) ?></strong>
                                            <small><?= mte_ttd_e($step['jabatan']) ?><?= $step['nip'] !== '' ? ' · NIP ' . mte_ttd_e($step['nip']) : '' ?></small>
                                            <?php if ($step['catatan'] !== ''): ?>
                                                <small style="color:#1e3a8a;">Catatan: “<?= mte_ttd_e($step['catatan']) ?>”</small>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <span class="ttd-jenis-pill <?= $step['jenis'] === 'Paraf' ? 'is-paraf' : '' ?>"><?= mte_ttd_e($step['jenis']) ?></span>
                                        </td>
                                        <td>
                                            <?php if ($step['status'] === 'disetujui'): ?>
                                                <span class="ttd-badge is-disetujui">✓ Disetujui</span>
                                                <small><?= mte_ttd_e(mte_ttd_format_waktu_indo($step['disetujui_pada'])) ?></small>
                                            <?php elseif ($step['status'] === 'aktif'): ?>
                                                <span class="ttd-badge is-aktif">● Giliran Aktif</span>
                                                <?php if (!empty($step['notifikasi_terkirim_pada'])): ?>
                                                    <small style="color:#146337;">✉ Email terkirim <?= mte_ttd_e(mte_ttd_format_waktu_indo($step['notifikasi_terkirim_pada'])) ?></small>
                                                <?php elseif (!empty($step['pejabat_email'])): ?>
                                                    <small>Email: <?= mte_ttd_e((string) $step['pejabat_email']) ?></small>
                                                <?php else: ?>
                                                    <small style="color:#b45309;">Email belum diisi di Master Penandatangan</small>
                                                <?php endif; ?>
                                            <?php elseif ($step['status'] === 'ditolak'): ?>
                                                <span class="ttd-badge is-ditolak">! Minta Revisi</span>
                                                <small><?= mte_ttd_e(mte_ttd_format_waktu_indo($step['disetujui_pada'])) ?></small>
                                            <?php else: ?>
                                                <span class="ttd-badge is-menunggu_giliran">Menunggu urutan sebelumnya</span>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <?php if ($step['status'] !== 'disetujui'): ?>
                                                <input type="hidden" id="<?= mte_ttd_e($linkInputId) ?>" value="<?= mte_ttd_e($signLink) ?>">
                                                <div style="display:flex; flex-wrap:wrap; gap:6px; align-items:center;">
                                                    <?php if ($step['status'] === 'aktif'): ?>
                                                        <form method="post" style="margin:0;">
                                                            <?= mte_ttd_csrf_field() ?>
                                                            <input type="hidden" name="action" value="kirim_email_giliran">
                                                            <input type="hidden" name="id" value="<?= (int) $detailDoc['id'] ?>">
                                                            <button type="submit" class="copy-button" title="Kirim notifikasi email ke <?= mte_ttd_e((string) ($step['pejabat_email'] ?? '')) ?>">✉ Kirim Email</button>
                                                        </form>
                                                    <?php endif; ?>
                                                    <span class="copy">
                                                        <button type="button" class="copy-button" command="--copy" commandfor="<?= mte_ttd_e($linkInputId) ?>">Salin Link TTD</button>
                                                        <span class="tip" role="status"></span>
                                                    </span>
                                                    <a class="copy-button" href="<?= mte_ttd_e($signLink) ?>" target="_blank" rel="noopener">Buka ↗</a>
                                                    <a class="copy-button" href="<?= mte_ttd_e($waHref) ?>" target="_blank" rel="noopener">WA</a>
                                                </div>
                                                <?php if ($step['status'] === 'aktif'): ?>
                                                    <div class="ttd-inline-Override">
                                                        <details>
                                                            <summary>Rekam persetujuan oleh Admin</summary>
                                                            <form method="post" style="margin-top:6px; display:flex; gap:5px; flex-wrap:wrap;">
                                                                <?= mte_ttd_csrf_field() ?>
                                                                <input type="hidden" name="action" value="setujui_admin">
                                                                <input type="hidden" name="dokumen_id" value="<?= (int) $detailDoc['id'] ?>">
                                                                <input type="hidden" name="alur_id" value="<?= (int) $step['id'] ?>">
                                                                <input type="text" name="catatan" placeholder="Catatan opsional..." style="height:30px; padding:4px 8px; font-size:11px; border:1px solid #cbd5e1; border-radius:5px;">
                                                                <button type="submit" name="keputusan" value="setujui" class="copy-button" style="background:#18745d; color:#fff; border-color:#18745d;">✓ Setujui Tahap #<?= (int) $step['urutan'] ?></button>
                                                            </form>
                                                        </details>
                                                    </div>
                                                <?php endif; ?>
                                            <?php else: ?>
                                                <small style="color:#146337; font-weight:650;">Tercatat di Lampiran</small>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    </section>

                    <section class="ttd-card">
                        <div class="ttd-card-head">
                            <div>
                                <span class="admin-eyebrow">PRATINJAU BERKAS PDF</span>
                                <h2><?= $hasFinal ? 'Pratinjau Dokumen Final (QR Kiri Bawah + Lampiran Histori)' : 'Pratinjau Dokumen Master (Menunggu Penyelesaian TTD)' ?></h2>
                            </div>
                            <div class="ttd-head-actions">
                                <a class="admin-button" href="<?= mte_ttd_e(mte_ttd_admin_link(['berkas' => 'master', 'id' => (int) $detailDoc['id'], 'unduh' => 1])) ?>">Unduh Master</a>
                                <?php if ($hasFinal): ?>
                                    <a class="admin-button admin-button-primary" href="<?= mte_ttd_e(mte_ttd_admin_link(['berkas' => 'final', 'id' => (int) $detailDoc['id'], 'unduh' => 1])) ?>"><?php mteIcon($assetPath, 'simpan'); ?> Unduh PDF Final</a>
                                <?php endif; ?>
                            </div>
                        </div>
                        <iframe class="ttd-pdf-frame" title="Pratinjau Dokumen PDF" src="<?= mte_ttd_e(mte_ttd_admin_link(['berkas' => $hasFinal ? 'final' : 'master', 'id' => (int) $detailDoc['id']])) ?>"></iframe>
                    </section>
                </div>

                <div>
                    <section class="ttd-card">
                        <span class="admin-eyebrow">VERIFIKASI QR &amp; DOKUMEN FINAL</span>
                        <h2 style="margin:4px 0 12px; font-size:17px;">Barcode / QR Ceklist Persetujuan</h2>

                        <div class="ttd-qr-showcase">
                            <img src="<?= mte_ttd_e(mte_ttd_admin_link(['qr_png' => (int) $detailDoc['id']])) ?>" alt="QR Code Verifikasi <?= mte_ttd_e($detailDoc['kode_verifikasi']) ?>">
                            <div>
                                <strong style="display:block; font-size:13px; margin-bottom:4px;">Kode: <?= mte_ttd_e($detailDoc['kode_verifikasi']) ?></strong>
                                <p style="margin:0 0 8px; font-size:11.5px; color:#526675; line-height:1.5;">
                                    Saat QR di kiri bawah dokumen di-scan, pengunjung diarahkan ke halaman ceklist persetujuan dan dapat mengunduh PDF finalnya.
                                </p>
                                <div style="display:flex; gap:6px; flex-wrap:wrap;">
                                    <input type="hidden" id="verify-url-val" value="<?= mte_ttd_e($vUrl) ?>">
                                    <span class="copy">
                                        <button type="button" class="copy-button" command="--copy" commandfor="verify-url-val">Salin URL Ceklist</button>
                                        <span class="tip" role="status"></span>
                                    </span>
                                    <a class="copy-button" href="<?= mte_ttd_e($vUrl) ?>" target="_blank" rel="noopener">Lihat Ceklist ↗</a>
                                    <a class="copy-button" href="<?= mte_ttd_e(mte_ttd_admin_link(['qr_png' => (int) $detailDoc['id'], 'dl' => 1])) ?>">Unduh PNG</a>
                                </div>
                            </div>
                        </div>

                        <div class="ttd-meta-list">
                            <div class="ttd-meta-box">
                                <small>Sumber PDF Final</small>
                                <strong>
                                    <?php
                                    if ($detailDoc['sumber_final'] === 'otomatis') {
                                        echo 'Otomatis (QR + Lampiran)';
                                    } elseif ($detailDoc['sumber_final'] === 'unggah_manual') {
                                        echo 'Unggahan Manual Admin';
                                    } else {
                                        echo 'Menunggu Seluruh TTD';
                                    }
                                    ?>
                                </strong>
                            </div>
                            <div class="ttd-meta-box">
                                <small>Penanda QR</small>
                                <strong>Standar (Kiri Bawah + Lampiran)</strong>
                            </div>
                            <div class="ttd-meta-box" style="grid-column: 1 / -1;">
                                <small>SHA-256 Dokumen Final</small>
                                <code class="ttd-hash"><?= $detailDoc['sha256_final'] !== '' ? mte_ttd_e($detailDoc['sha256_final']) : 'Belum diterbitkan' ?></code>
                            </div>
                        </div>

                        <div style="display:flex; flex-wrap:wrap; gap:8px; padding-top:10px; border-top:1px solid #edf2fc;">
                            <form method="post">
                                <?= mte_ttd_csrf_field() ?>
                                <input type="hidden" name="action" value="regenerate_final">
                                <input type="hidden" name="id" value="<?= (int) $detailDoc['id'] ?>">
                                <button type="submit" class="admin-button">
                                    <?= $hasFinal ? 'Generate Ulang PDF ber-QR' : 'Terbitkan Pratinjau PDF ber-QR' ?>
                                </button>
                            </form>
                            <button type="button" class="admin-button" data-open-dialog="dlg-manual-final">Unggah PDF Final Pengganti</button>
                        </div>
                    </section>

                    <section class="ttd-card">
                        <span class="admin-eyebrow">JEJAK AUDIT</span>
                        <h2 style="margin:4px 0 12px; font-size:16px;">Log Aktivitas Dokumen</h2>
                        <?php if (empty($detailDoc['logs'])): ?>
                            <p style="font-size:12px; color:var(--muted);">Belum ada log aktivitas.</p>
                        <?php else: ?>
                            <ul style="margin:0; padding-left:18px; font-size:11.5px; line-height:1.6; color:#334858;">
                                <?php foreach (array_slice($detailDoc['logs'], 0, 12) as $lg): ?>
                                    <li style="margin-bottom:7px;">
                                        <strong><?= mte_ttd_e($lg['aktor']) ?></strong> — <?= mte_ttd_e($lg['detail']) ?>
                                        <br><small style="color:#728391;"><?= mte_ttd_e(mte_ttd_format_waktu_indo($lg['dibuat_pada'])) ?></small>
                                    </li>
                                <?php endforeach; ?>
                            </ul>
                        <?php endif; ?>

                        <form method="post" data-confirm="Hapus permanen dokumen ini beserta seluruh riwayat persetujuannya?" style="margin-top:16px; padding-top:14px; border-top:1px solid #f1e4e2;">
                            <?= mte_ttd_csrf_field() ?>
                            <input type="hidden" name="action" value="hapus_dokumen">
                            <input type="hidden" name="id" value="<?= (int) $detailDoc['id'] ?>">
                            <button type="submit" class="admin-button admin-button-danger"><?php mteIcon($assetPath, 'hapus'); ?> Hapus Dokumen</button>
                        </form>
                    </section>
                </div>
            </div>

            <dialog id="dlg-manual-final" class="ttd-dialog" closedby="any" aria-labelledby="dlg-manual-title">
                <div class="ttd-dialog-body">
                    <h1 id="dlg-manual-title">Unggah PDF Final Pengganti</h1>
                    <p style="font-size:12px; color:#526675; line-height:1.6; margin:0 0 14px;">
                        Secara bawaan, sistem otomatis membuat berkas PDF Final lengkap dengan QR kiri bawah &amp; Lampiran Histori. Gunakan fitur ini hanya bila Prodi ingin mengganti berkas unduhan pada halaman ceklist dengan PDF final eksternal (mis. TTE Srikandi/BSrE).
                    </p>
                    <form method="post" enctype="multipart/form-data" class="admin-form" style="padding:0; border:0; box-shadow:none;">
                        <?= mte_ttd_csrf_field() ?>
                        <input type="hidden" name="action" value="unggah_final_manual">
                        <input type="hidden" name="id" value="<?= (int) $detailDoc['id'] ?>">
                        <label>Pilih Berkas PDF Final (Maks. 15 MB)
                            <input type="file" name="file_final_manual" accept="application/pdf,.pdf" required>
                        </label>
                        <div class="admin-form-actions">
                            <button type="submit" class="admin-button admin-button-primary">Unggah &amp; Gunakan PDF Ini</button>
                            <button type="button" class="admin-button" data-close-dialog autofocus>Batal</button>
                        </div>
                    </form>
                </div>
            </dialog>

        <?php elseif ($view === 'pejabat'): ?>
            <div class="ttd-card-head" style="border:0; margin-bottom:10px; padding:0;">
                <div>
                    <h2 style="margin:0; font-size:20px;">Master Penandatangan (Dosen, Kaprodi, Kajur, Dekan, Tendik)</h2>
                    <p style="margin:4px 0 0; font-size:12px; color:#526675;">Daftar pejabat dan dosen terdaftar. Penambahan dosen atau perubahan email login sementara dilakukan langsung melalui database.</p>
                </div>
            </div>

            <?php if ($editPejabat !== null): ?>
                <form method="post" class="admin-form" style="margin-bottom:20px;">
                    <?= mte_ttd_csrf_field() ?>
                    <input type="hidden" name="action" value="simpan_pejabat">
                    <input type="hidden" name="id" value="<?= (int) ($editPejabat['id'] ?? 0) ?>">
                    <div class="admin-form-heading">
                        <div>
                            <span class="admin-eyebrow">UBAH PENANDATANGAN</span>
                            <h2>Data Pejabat / Dosen Penandatangan</h2>
                        </div>
                        <a href="<?= mte_ttd_e(mte_ttd_admin_link(['view' => 'pejabat'])) ?>">Tutup Form</a>
                    </div>
                    <div class="admin-form-grid">
                        <label>Nama Lengkap beserta Gelar <span class="st-required">*</span>
                            <input type="text" name="nama" maxlength="200" placeholder="Contoh: Dr. Ir. Mulki Indana Zulfa, M.T." value="<?= mte_ttd_e($editPejabat['nama'] ?? '') ?>" required>
                        </label>
                        <label>NIP
                            <input type="text" name="nip" maxlength="40" placeholder="Contoh: 198612082015041001" value="<?= mte_ttd_e($editPejabat['nip'] ?? '') ?>">
                        </label>
                    </div>
                    <div class="admin-form-grid">
                        <label>Jabatan Default <span class="st-required">*</span>
                            <input type="text" name="jabatan_default" list="ttd-jabatan-datalist" maxlength="200" placeholder="Pilih atau ketik jabatan default" value="<?= mte_ttd_e($editPejabat['jabatan_default'] ?? '') ?>" required>
                            <datalist id="ttd-jabatan-datalist">
                                <?php foreach (mte_ttd_jabatan_list() as $jDef): ?>
                                    <option value="<?= mte_ttd_e($jDef) ?>"></option>
                                <?php endforeach; ?>
                            </datalist>
                        </label>
                        <label>Unit / Fakultas
                            <input type="text" name="unit" maxlength="160" placeholder="Contoh: Jurusan Teknik Elektro / FT Unsoed" value="<?= mte_ttd_e($editPejabat['unit'] ?? '') ?>">
                        </label>
                    </div>
                    <div class="admin-form-grid admin-form-grid-3">
                        <label>Email Google / Unsoed (Login &amp; Notifikasi)
                            <small>Dikelola langsung melalui database (tidak dapat ditambah/diubah dari portal).</small>
                            <input type="email" value="<?= mte_ttd_e($editPejabat['email'] ?? '') ?>" placeholder="Belum diisi di DB" disabled readonly>
                        </label>
                        <label>No. WhatsApp (Opsional)
                            <input type="text" name="no_wa" maxlength="40" placeholder="081234567890" value="<?= mte_ttd_e($editPejabat['no_wa'] ?? '') ?>">
                        </label>
                        <label>Urutan Tampil Dropdown
                            <input type="number" name="urutan_tampil" min="1" max="9999" value="<?= (int) ($editPejabat['urutan_tampil'] ?? 50) ?>">
                        </label>
                    </div>
                    <div class="admin-form-grid">
                        <label>PIN Persetujuan Opsional (4–8 digit angka)
                            <small><?= !empty($editPejabat['pin_hash']) ? 'PIN saat ini aktif. Kosongkan bila tidak ingin mengganti PIN.' : 'Opsional: kosongkan bila cukup diverifikasi melalui login Google email Unsoed.' ?></small>
                            <input type="password" name="pin_baru" pattern="[0-9]{4,8}" maxlength="8" autocomplete="new-password" placeholder="Opsional">
                        </label>
                        <div style="padding-top:16px;">
                            <label class="admin-check">
                                <input type="checkbox" name="aktif" value="1" <?= !empty($editPejabat['aktif']) ? 'checked' : '' ?>>
                                <span>Aktif (diizinkan masuk ke Portal TTD via Google Login)</span>
                            </label>
                            <label class="admin-check">
                                <input type="checkbox" name="is_pengelola" value="1" <?= !empty($editPejabat['is_pengelola']) ? 'checked' : '' ?>>
                                <span>Hak Pengelola Prodi (bisa mengelola master dokumen &amp; urutan TTD)</span>
                            </label>
                            <?php if (!empty($editPejabat['pin_hash'])): ?>
                                <label class="admin-check">
                                    <input type="checkbox" name="hapus_pin" value="1">
                                    <span>Hapus PIN tambahan</span>
                                </label>
                            <?php endif; ?>
                        </div>
                    </div>
                    <div class="admin-form-actions">
                        <button type="submit" class="admin-button admin-button-primary"><?php mteIcon($assetPath, 'simpan'); ?> Simpan Penandatangan</button>
                        <a class="admin-button" href="<?= mte_ttd_e(mte_ttd_admin_link(['view' => 'pejabat'])) ?>">Batal</a>
                    </div>
                </form>
            <?php endif; ?>

            <div class="admin-table-wrap">
                <table class="admin-table">
                    <thead>
                        <tr>
                            <th>Nama Lengkap &amp; Gelar</th>
                            <th>Jabatan Default &amp; Unit</th>
                            <th>NIP</th>
                            <th>Kontak &amp; Keamanan</th>
                            <th>Status</th>
                            <th>Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($pejabatSemua as $pj): ?>
                        <tr>
                            <td><strong><?= mte_ttd_e($pj['nama']) ?></strong></td>
                            <td>
                                <strong><?= mte_ttd_e($pj['jabatan_default']) ?></strong>
                                <small><?= mte_ttd_e($pj['unit']) ?></small>
                            </td>
                            <td><?= $pj['nip'] !== '' ? mte_ttd_e($pj['nip']) : '<span style="color:#94a3b8;">—</span>' ?></td>
                            <td>
                                <small><?= $pj['email'] !== '' ? '✉ <strong>' . mte_ttd_e($pj['email']) . '</strong>' : '<span style="color:#b45309;">Email Google belum diisi</span>' ?></small>
                                <small>
                                    <?= $pj['no_wa'] !== '' ? 'WA: ' . mte_ttd_e($pj['no_wa']) . ' · ' : '' ?>
                                    <?= !empty($pj['is_pengelola']) ? '★ Pengelola Prodi' : 'Penandatangan' ?>
                                </small>
                            </td>
                            <td>
                                <span class="admin-status <?= (int) $pj['aktif'] === 1 ? 'is-live' : '' ?>"><?= (int) $pj['aktif'] === 1 ? 'Aktif' : 'Nonaktif' ?></span>
                            </td>
                            <td>
                                <div class="admin-row-actions">
                                    <a href="<?= mte_ttd_e(mte_ttd_admin_link(['view' => 'pejabat', 'edit' => (int) $pj['id']])) ?>"><?php mteIcon($assetPath, 'ubah'); ?> Ubah</a>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

        <?php elseif ($view === 'pengaturan'): ?>
            <form method="post" class="admin-form">
                <?= mte_ttd_csrf_field() ?>
                <input type="hidden" name="action" value="simpan_pengaturan">
                <div class="admin-form-heading">
                    <div>
                        <span class="admin-eyebrow">KONFIGURASI VERIFIKASI QR &amp; GOOGLE LOGIN</span>
                        <h2>Pengaturan QR Code &amp; Akses Email Google Unsoed</h2>
                    </div>
                </div>
                <label>Base URL Publik Portal MTE (Opsional)
                    <small>Kosongkan agar otomatis mengikuti alamat akses saat ini (<code><?= mte_ttd_e(rtrim(mte_ttd_detect_origin() . mte_portal_base_path(), '/')) ?></code>). Saat diunggah ke server kampus, isi dengan <code>https://mte.ft.unsoed.ac.id</code> agar seluruh QR Code &amp; tautan email merujuk ke domain resmi.</small>
                    <input type="url" name="base_url_publik" maxlength="200" placeholder="https://mte.ft.unsoed.ac.id" value="<?= mte_ttd_e(mte_ttd_get_setting('base_url_publik', '')) ?>">
                </label>
                <p style="margin:2px 0 12px; font-size:12px; color:#3d555d;">
                    Contoh format tautan QR saat ini: <code><?= mte_ttd_e(mte_ttd_verify_url('MTE26CONTOH')) ?></code>
                </p>
                <label>Email Pengelola Tambahan (Hanya via DB)
                    <small>Penambahan email di portal dinonaktifkan. Nilai di bawah hanya tampilan baca-saja dari database.</small>
                    <textarea rows="2" disabled readonly placeholder="Tidak ada (dikelola langsung melalui database)"><?= mte_ttd_e(mte_ttd_get_setting('pengelola_emails', '')) ?></textarea>
                </label>
                <label>Google OAuth Client ID (Opsional)
                    <small>Kosongkan untuk memakai Client ID resmi Portal MTE (sama seperti <code>/tesis/</code>: <code>861149601426-c4f3ohosevp7pk7248in0jsqs9prn4e5.apps.googleusercontent.com</code>).</small>
                    <input type="text" name="google_client_id" maxlength="200" placeholder="861149601426-c4f3ohosevp7pk7248in0jsqs9prn4e5.apps.googleusercontent.com" value="<?= mte_ttd_e(mte_ttd_get_setting('google_client_id', '')) ?>">
                </label>
                <label class="admin-check">
                    <input type="checkbox" name="regenerate_semua" value="1" checked>
                    <span>Perbarui otomatis seluruh berkas PDF Final berstatus Selesai agar memakai Base URL di atas</span>
                </label>
                <div class="admin-form-actions">
                    <button type="submit" class="admin-button admin-button-primary"><?php mteIcon($assetPath, 'simpan'); ?> Simpan Pengaturan</button>
                </div>
            </form>
        <?php endif; ?>
    <?php endif; ?>
</main>
</body>
</html>
