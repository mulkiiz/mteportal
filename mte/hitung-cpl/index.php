<?php
// Hitung-CPL · capaian CPL mahasiswa dan prodi (Portal MTE Unsoed)
// Alur: tiap akhir semester, setelah dosen menginput nilai di SIA → Sinkron akhir semester
// (pilih semester → cek master bobot → unggah & pratinjau → simpan & kunci).
if (!defined('MTE_PORTAL_ROUTED')) {
    http_response_code(404);
    exit;
}
require_once __DIR__ . '/cpl_lib.php';
date_default_timezone_set('Asia/Jakarta');
header('Content-Type: text/html; charset=UTF-8');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: same-origin');
header('Cache-Control: no-store');

$oleh = (string) ($adminUser['username'] ?? 'admin');
$views = ['prodi' => ['Capaian prodi', 'cpl'], 'mahasiswa' => ['Per mahasiswa', 'dosen'], 'sinkron' => ['Sinkron akhir semester', 'dokumen'], 'bobot' => ['Master bobot', 'kurikulum'], 'setting' => ['Setting prodi', 'akun'], 'metode' => ['Metode', 'ppm']];
$view = isset($_GET['view']) && is_string($_GET['view']) && isset($views[$_GET['view']]) ? $_GET['view'] : 'prodi';

function mte_cpl_link(array $params = []): string
{
    $params = array_filter($params, function ($v) { return $v !== null && $v !== ''; });
    return './' . ($params ? '?' . http_build_query($params) : '');
}
function mte_cpl_csrf(): string
{
    return '<input type="hidden" name="csrf_token" value="' . mte_cpl_e(mte_portal_csrf_token()) . '">';
}
function mte_cpl_redirect(array $params, string $message, string $type = 'success'): void
{
    mte_portal_session_start();
    $_SESSION['mte_cpl_flash'] = [$type, $message];
    header('Location: ' . mte_cpl_link($params), true, 303);
    exit;
}
function mte_cpl_status_pill(string $status): string
{
    $map = [
        'tercapai' => ['ok', '✓ Tercapai'],
        'belum' => ['fail', '! Belum tercapai'],
        'sementara' => ['prov', '◔ Sementara'],
        'kosong' => ['none', '– Belum ada data'],
    ];
    $m = $map[$status] ?? $map['kosong'];
    return '<span class="cpl-pill ' . $m[0] . '">' . mte_cpl_e($m[1]) . '</span>';
}
/** Batang SVG (lolos CSP tanpa style inline). */
function mte_cpl_bar(?float $val, float $ambang, string $status): string
{
    $w = $val === null ? 0 : max(0, min(100, $val));
    $valClass = $status === 'sementara' ? 'cpl-bar-hatch' : 'cpl-bar-val';
    return '<svg class="cpl-bar is-' . mte_cpl_e($status) . '" viewBox="0 0 100 10" preserveAspectRatio="none" role="img" aria-label="Nilai ' . mte_cpl_num($val) . ' dari 100, ambang ' . mte_cpl_num($ambang, 0) . '">'
        . '<rect class="cpl-bar-bg" x="0" y="1" width="100" height="8" rx="2"/>'
        . '<rect class="' . $valClass . '" x="0" y="1" width="' . number_format($w, 3, '.', '') . '" height="8" rx="2"' . ($valClass === 'cpl-bar-hatch' ? ' fill="url(#cpl-hatch)"' : '') . '/>'
        . '<rect class="cpl-bar-tick" x="' . number_format(max(0, min(99.4, $ambang - 0.3)), 2, '.', '') . '" y="0" width="0.6" height="10"/></svg>';
}
function mte_cpl_lock_badge(array $r): string
{
    if (empty($r['kunci'])) {
        return '';
    }
    return '<span class="cpl-pill lock" title="Dikunci ' . mte_cpl_e($r['kunci']['dikunci_pada']) . ' (' . mte_cpl_e($r['kunci']['cara']) . ')">Terkunci</span>' . (!empty($r['berubah']) ? '<span class="cpl-pill prov" title="Data berubah setelah dikunci">Data berubah</span>' : '');
}
function mte_cpl_issue_label(string $jenis): string
{
    $map = ['berubah_setelah_kunci' => 'Berubah setelah dikunci', 'cpmk_belum_diunggah' => 'CPMK belum diunggah', 'bobot_sia_beda' => 'Porsi SIA ≠ master', 'total_prosentase' => 'Total prosentase ≠ 100%', 'cpmk_di_luar_master' => 'CPMK di luar master', 'mk_tidak_dikenal' => 'MK tidak dikenal', 'bobot_belum_ada' => 'Bobot belum ada', 'komponen_tak_terbaca' => 'Komponen tak terbaca', 'mk_diulang' => 'MK diulang'];
    return $map[$jenis] ?? $jenis;
}

$flash = null;
$error = '';
$fatal = '';
mte_portal_session_start();
if (!empty($_SESSION['mte_cpl_flash'])) {
    $flash = $_SESSION['mte_cpl_flash'];
    unset($_SESSION['mte_cpl_flash']);
}

$ready = false;
try {
    $ready = mte_cpl_tables_ready();
} catch (Throwable $e) {
    error_log('[MTE CPL] ' . $e->getMessage());
    $fatal = 'Koneksi database belum tersedia.';
}
// Pemasangan dari halaman (tanpa impor SQL manual)
if (!$ready && $fatal === '' && ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && ($_POST['action'] ?? '') === 'pasang') {
    try {
        mte_portal_require_csrf();
        $contoh = ($_POST['mode'] ?? '') === 'contoh';
        mte_cpl_pasang($contoh);
        mte_cpl_redirect(['view' => $contoh ? 'prodi' : 'setting'], $contoh ? 'Tabel Hitung-CPL, master kurikulum, dan data contoh 8 mahasiswa berhasil dipasang.' : 'Tabel Hitung-CPL dan master kurikulum berhasil dipasang (tanpa data mahasiswa). Lanjutkan dengan Sinkron akhir semester.');
    } catch (Throwable $e) {
        error_log('[MTE CPL] ' . $e->getMessage());
        $error = 'Pemasangan gagal: ' . $e->getMessage() . ' Pastikan akun database aplikasi boleh membuat tabel.';
    }
}
// Pembaruan struktur tabel otomatis bila modul diperbarui
if ($ready) {
    try {
        if (mte_cpl_migrasi()) {
            $flash = $flash ?: ['success', 'Struktur tabel Hitung-CPL diperbarui otomatis ke versi ' . MTE_CPL_VERSI_SKEMA . '.'];
        }
        $patch = mte_cpl_patch_data();
        if ($patch) {
            $flash = $flash ?: ['success', 'Master bobot diperbarui: ' . implode('; ', $patch) . '.'];
        }
    } catch (Throwable $e) {
        error_log('[MTE CPL] ' . $e->getMessage());
        $error = 'Pembaruan struktur tabel otomatis gagal: ' . $e->getMessage();
    }
}

$filter = [
    'angkatan' => isset($_GET['angkatan']) && preg_match('/^\d{4}$/', (string) $_GET['angkatan']) ? (string) $_GET['angkatan'] : '',
    'status' => isset($_GET['status']) && in_array($_GET['status'], ['aktif', 'lulus', 'cuti', 'keluar', 'semua'], true) ? (string) $_GET['status'] : 'semua',
];
$filterParams = ['angkatan' => $filter['angkatan'], 'status' => $filter['status'] !== 'semua' ? $filter['status'] : ''];

// ---------------------------------------------------------------- unduh template
if ($ready && isset($_GET['unduh']) && in_array($_GET['unduh'], ['template_csv', 'template_json'], true)) {
    $contoh = [
        ['H2A026000', 'NAMA MAHASISWA', '2026', 'aktif', 'MTE25111', 'Komputasi Numeris', 'NAMA DOSEN PENGAMPU', 'CPMK/Sub CPMK 01', '85.00', '25.00'],
        ['H2A026000', 'NAMA MAHASISWA', '2026', 'aktif', 'MTE25111', 'Komputasi Numeris', 'NAMA DOSEN PENGAMPU', 'CPMK/Sub CPMK 02', '80.00', '25.00'],
    ];
    if ($_GET['unduh'] === 'template_csv') {
        header('Content-Type: text/csv; charset=UTF-8');
        header('Content-Disposition: attachment; filename="template_nilai_cpmk.csv"');
        $out = fopen('php://output', 'w');
        fwrite($out, "\xEF\xBB\xBF");
        fputcsv($out, ['nim', 'nama', 'angkatan', 'status', 'kode_mk', 'nama_mk', 'pengampu', 'komponen', 'nilai', 'prosentase'], ';');
        foreach ($contoh as $r) {
            fputcsv($out, $r, ';');
        }
        fclose($out);
    } else {
        header('Content-Type: application/json; charset=UTF-8');
        header('Content-Disposition: attachment; filename="template_nilai_cpmk.json"');
        echo json_encode(['mahasiswa' => [['nim' => 'H2A026000', 'nama' => 'NAMA MAHASISWA', 'angkatan' => 2026, 'status' => 'aktif', 'komponen' => array_map(function ($r) {
            return ['kode_mk' => $r[4], 'nama_mk' => $r[5], 'pengampu' => $r[6], 'komponen' => $r[7], 'nilai' => (float) $r[8], 'prosentase' => (float) $r[9]];
        }, $contoh)]]], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }
    exit;
}

// ---------------------------------------------------------------- aksi
$pilihanSemester = [];
if ($ready && $fatal === '') {
    try {
        $pilihanSemester = mte_cpl_pilihan_semester();
    } catch (Throwable $e) {
        error_log('[MTE CPL] ' . $e->getMessage());
    }
}
$taWizard = isset($_GET['ta']) && is_string($_GET['ta']) && isset($pilihanSemester[$_GET['ta']]) ? $_GET['ta'] : null;

if ($ready && ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    $action = (string) ($_POST['action'] ?? '');
    try {
        mte_portal_require_csrf();
        $taPost = (string) ($_POST['ta'] ?? '');
        $taValid = isset($pilihanSemester[$taPost]) && $pilihanSemester[$taPost]['status'] !== 'ditutup';
        $susulanPost = !empty($_POST['susulan']) && isset($pilihanSemester[$taPost]) && $pilihanSemester[$taPost]['status'] === 'ditutup';
        if ($action === 'simpan_versi') {
            if (!$taValid) {
                throw new InvalidArgumentException('Semester tidak valid atau sudah dikunci.');
            }
            $mk = (string) ($_POST['kode_mk'] ?? '');
            $rows = [];
            $pert = (array) ($_POST['pertemuan'] ?? []);
            $cpls = (array) ($_POST['cpl'] ?? []);
            foreach ($pert as $i => $p) {
                $rows[] = ['pertemuan' => is_scalar($p) ? (string) $p : '', 'cpl' => isset($cpls[$i]) && is_scalar($cpls[$i]) ? (string) $cpls[$i] : ''];
            }
            mte_cpl_simpan_versi($mk, $taPost, $rows, '', (string) ($_POST['alasan_revisi'] ?? ''), $oleh, true, (string) ($_POST['pencocokan'] ?? 'nomor'));
            mte_cpl_redirect(['view' => 'sinkron', 'ta' => $taPost, 'langkah' => '2', 'ubah' => '1'], 'Bobot ' . $mk . ' disimpan ' . date('d-m-Y H:i') . ' WIB, berlaku mulai ' . mte_cpl_label_semester($taPost) . '. Nilai semester sebelumnya dan CPL terkunci tidak berubah.');
        } elseif ($action === 'pratinjau') {
            if (!$taValid && !$susulanPost) {
                throw new InvalidArgumentException('Semester tidak valid atau sudah dikunci.');
            }
            $f = $_FILES['berkas'] ?? null;
            if (!$f || !is_uploaded_file($f['tmp_name'] ?? '') || (int) $f['size'] > 5 * 1024 * 1024) {
                throw new InvalidArgumentException('Pilih berkas CSV atau JSON (maksimal 5 MB).');
            }
            $isi = (string) file_get_contents($f['tmp_name']);
            $nama = (string) ($f['name'] ?? 'berkas');
            if (preg_match('/\.json$/i', $nama) || preg_match('/^\s*[\[{]/', $isi)) {
                $payload = json_decode($isi, true);
                if (!is_array($payload)) {
                    throw new InvalidArgumentException('Berkas JSON tidak valid.');
                }
                if (!isset($payload['mahasiswa'])) {
                    $payload = ['mahasiswa' => $payload];
                }
            } else {
                $payload = mte_cpl_parse_csv($isi);
            }
            if (empty($payload['mahasiswa'])) {
                throw new InvalidArgumentException('Berkas tidak memuat data mahasiswa.');
            }
            $_SESSION['mte_cpl_unggah'] = ['ta' => $taPost, 'payload' => $payload, 'nama' => substr($nama, 0, 120), 'waktu' => date('d-m-Y H:i'), 'susulan' => $susulanPost];
            mte_cpl_redirect(['view' => 'sinkron', 'ta' => $taPost, 'langkah' => '3', 'susulan' => $susulanPost ? '1' : ''], 'Berkas "' . $nama . '" terbaca. Periksa hasil pencocokan sebelum disimpan.');
        } elseif ($action === 'batal_unggah') {
            unset($_SESSION['mte_cpl_unggah']);
            mte_cpl_redirect(['view' => 'sinkron', 'ta' => $taPost, 'langkah' => '3', 'susulan' => $susulanPost ? '1' : ''], 'Unggahan dibatalkan.', 'warn');
        } elseif ($action === 'simpan_unggah') {
            $u = $_SESSION['mte_cpl_unggah'] ?? null;
            $isSusulan = !empty($u['susulan']);
            if (!$u || $u['ta'] !== $taPost || ($isSusulan ? !$susulanPost : !$taValid)) {
                throw new InvalidArgumentException('Tidak ada unggahan yang menunggu untuk semester ini.');
            }
            $res = $isSusulan ? mte_cpl_susulan($u['payload'], $taPost, $oleh) : mte_cpl_selesai_semester($u['payload'], $taPost, $oleh);
            unset($_SESSION['mte_cpl_unggah']);
            $_SESSION['mte_cpl_hasil'] = ['ta' => $taPost, 'susulan' => $isSusulan, 'res' => ['mahasiswa' => $res['mahasiswa'], 'baris' => $res['baris'], 'peringatan' => $res['peringatan'], 'dikunci' => $res['dikunci_final']], 'berkas' => $u['nama']];
            mte_cpl_redirect(['view' => 'sinkron', 'ta' => $taPost, 'langkah' => '4'], mte_cpl_label_semester($taPost) . ($isSusulan ? ': nilai susulan tersimpan dan dikunci.' : ' selesai disinkron dan dikunci.'));
        } elseif ($action === 'remedial') {
            $mid = (int) ($_POST['mahasiswa_id'] ?? 0);
            $nilai = [];
            foreach ((array) ($_POST['nilai'] ?? []) as $urut => $v) {
                if (is_scalar($v) && trim((string) $v) !== '') {
                    $nilai[(int) $urut] = (string) $v;
                }
            }
            $r = mte_cpl_remedial($mid, (string) ($_POST['kode_mk'] ?? ''), (string) ($_POST['kode_ta'] ?? ''), $nilai, (string) ($_POST['alasan'] ?? ''), $oleh);
            $cplBalik = isset($_POST['cpl']) && is_string($_POST['cpl']) && preg_match('/^CP-\d{2}$/', $_POST['cpl']) ? $_POST['cpl'] : '';
            mte_cpl_redirect(['view' => 'mahasiswa', 'id' => $mid, 'cpl' => $cplBalik], 'Remedial tersimpan: ' . $r['komponen'] . ' komponen diperbarui.' . ($r['cpl'] ? ' CPL terkunci diperbarui: ' . implode('; ', $r['cpl']) . '.' : ' Tidak ada CPL terkunci yang berubah.'));
        } elseif ($action === 'kosongkan_mhs') {
            if (trim((string) ($_POST['konfirmasi'] ?? '')) !== 'RESET') {
                throw new InvalidArgumentException('Ketik RESET (huruf besar) untuk mengosongkan data mahasiswa.');
            }
            $x = mte_cpl_kosongkan_mahasiswa();
            unset($_SESSION['mte_cpl_unggah'], $_SESSION['mte_cpl_hasil']);
            mte_cpl_redirect(['view' => 'setting'], 'Data mahasiswa dikosongkan: ' . $x['mhs'] . ' mahasiswa, ' . $x['nilai'] . ' komponen nilai, ' . $x['kunci'] . ' kunci CPL dihapus. Master bobot (' . $x['versi'] . ' versi) dan pengaturan dipertahankan.');
        } elseif ($action === 'buka_semester') {
            $kode = (string) ($_POST['kode_ta'] ?? '');
            mte_cpl_buka_semester($kode, $oleh);
            mte_cpl_redirect(['view' => 'setting'], mte_cpl_label_semester($kode) . ' dibuka. Lanjutkan di tab Sinkron akhir semester setelah dosen selesai menginput nilai di SIA.');
        } elseif ($action === 'hapus_semester') {
            $kode = (string) ($_POST['kode_ta'] ?? '');
            mte_cpl_hapus_semester($kode);
            mte_cpl_redirect(['view' => 'setting'], mte_cpl_label_semester($kode) . ' dihapus dari daftar.', 'warn');
        } elseif ($action === 'simpan_pengaturan') {
            mte_cpl_simpan_pengaturan($_POST);
            mte_cpl_redirect(['view' => 'setting'], 'Ambang dan target tersimpan.');
        } else {
            throw new InvalidArgumentException('Aksi tidak dikenal.');
        }
    } catch (InvalidArgumentException $e) {
        $error = $e->getMessage();
    } catch (RuntimeException $e) {
        $error = $e->getMessage();
    } catch (Throwable $e) {
        error_log('[MTE CPL] ' . $e->getMessage());
        $error = 'Perubahan gagal disimpan. Periksa koneksi database.';
    }
}

// ---------------------------------------------------------------- data
$ctx = null;
$hitung = null;
$periode = [];
$angkatanList = [];
$autoKunci = 0;
if ($ready && $fatal === '') {
    try {
        $ctx = mte_cpl_context();
        $periode = mte_cpl_periode_all();
        $angkatanList = array_map(function ($r) { return (string) $r['angkatan']; }, mte_portal_rows('SELECT DISTINCT angkatan FROM mte_cpl_mahasiswa WHERE angkatan IS NOT NULL ORDER BY angkatan DESC'));
        if (in_array($view, ['prodi', 'mahasiswa'], true) || isset($_GET['export'])) {
            $autoKunci = mte_cpl_kunci_periode_tertutup($ctx, $oleh);
            $hitung = mte_cpl_hitung_semua($ctx, $filter);
        }
    } catch (Throwable $e) {
        error_log('[MTE CPL] ' . $e->getMessage());
        $fatal = 'Data CPL belum dapat dimuat. Periksa koneksi database atau instalasi tabel modul.';
    }
}

// ---------------------------------------------------------------- ekspor CSV
if ($hitung && isset($_GET['export']) && in_array($_GET['export'], ['matriks', 'prodi'], true)) {
    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="cpl_' . $_GET['export'] . ($filter['angkatan'] ? '_' . $filter['angkatan'] : '') . '_' . date('Ymd_His') . '.csv"');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF");
    $cell = function ($v) { $v = (string) $v; return preg_match('/^[\s]*[=+@\-\t\r\n]/u', $v) ? "'" . $v : $v; };
    if ($_GET['export'] === 'prodi') {
        fputcsv($out, ['Angkatan', 'CPL', 'Fokus', 'Mahasiswa', 'Mahasiswa final', 'Rerata', 'Min', 'Maks', '% >= ambang', 'Cakupan rerata %', 'Status'], ';');
        foreach ($hitung['prodi'] as $p) {
            fputcsv($out, [$filter['angkatan'] ?: 'semua', $p['kode'], $cell($p['fokus']), $p['jumlah_mhs'], $p['jumlah_final'], mte_cpl_num($p['rerata']), mte_cpl_num($p['min']), mte_cpl_num($p['max']), mte_cpl_num($p['persen_tercapai']), mte_cpl_num($p['cakupan_rerata'] * 100), $p['status']], ';');
        }
    } else {
        $head = ['NIM', 'Nama', 'Angkatan'];
        foreach ($ctx['cpl'] as $k => $c) {
            $head[] = $k . ' nilai';
            $head[] = $k . ' cakupan %';
            $head[] = $k . ' status';
            $head[] = $k . ' terkunci';
        }
        fputcsv($out, $head, ';');
        foreach ($hitung['mahasiswa'] as $h) {
            $row = [$cell($h['mhs']['nim']), $cell($h['mhs']['nama']), $h['mhs']['angkatan']];
            foreach ($ctx['cpl'] as $k => $c) {
                $r = $h['cpl'][$k];
                $row[] = mte_cpl_num($r['nilai']);
                $row[] = mte_cpl_num($r['cakupan'] * 100);
                $row[] = $r['status'];
                $row[] = $r['kunci'] ? 'ya' : 'tidak';
            }
            fputcsv($out, $row, ';');
        }
    }
    fclose($out);
    exit;
}

header("Content-Security-Policy: default-src 'none'; script-src 'self'; style-src 'self'; img-src 'self' data:; form-action 'self'; base-uri 'none'; frame-ancestors 'none'");
$ambang = $ctx ? (float) $ctx['set']['ambang_cpl'] : 70.0;
$target = $ctx ? (float) $ctx['set']['target_persen_mhs'] : 80.0;
$mhsDetail = null;
if ($hitung && $view === 'mahasiswa' && isset($_GET['id'])) {
    $mhsDetail = $hitung['mahasiswa'][(int) $_GET['id']] ?? null;
    if (!$mhsDetail && mte_portal_one('SELECT id FROM mte_cpl_mahasiswa WHERE id=?', 'i', [(int) $_GET['id']])) {
        $tmp = mte_cpl_hitung_semua($ctx, ['status' => 'semua']);
        $mhsDetail = $tmp['mahasiswa'][(int) $_GET['id']] ?? null;
    }
}
$tutupSet = $ready && $fatal === '' ? mte_cpl_periode_ditutup() : [];
include __DIR__ . '/tampilan.php';
