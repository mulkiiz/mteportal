<?php
declare(strict_types=1);

$reqPath = parse_url((string) ($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_PATH);
if (is_string($reqPath) && basename($reqPath) === 'ttd_lib.php') {
    http_response_code(404);
    exit;
}

require_once dirname(__DIR__) . '/includes/portal_lib.php';
require_once __DIR__ . '/pdf_qr_engine.php';

function mte_ttd_e($value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function mte_ttd_id($value): int
{
    return is_scalar($value) && preg_match('/^[1-9][0-9]{0,9}$/D', (string) $value) ? (int) $value : 0;
}

function mte_ttd_text($value, int $max, string $label, bool $required = false): string
{
    if (!is_scalar($value) && $value !== null) {
        throw new InvalidArgumentException($label . ' tidak valid.');
    }
    $str = trim((string) $value);
    $len = function_exists('mb_strlen') ? mb_strlen($str, 'UTF-8') : strlen($str);
    if ($len > $max) {
        throw new InvalidArgumentException($label . ' maksimal ' . $max . ' karakter.');
    }
    if ($required && $str === '') {
        throw new InvalidArgumentException($label . ' wajib diisi.');
    }
    return $str;
}

function mte_ttd_storage_root(): string
{
    $cfg = mte_config();
    if (!empty($cfg['ttd_upload_dir']) && is_string($cfg['ttd_upload_dir'])) {
        return rtrim($cfg['ttd_upload_dir'], '/\\');
    }
    $stDir = (string) ($cfg['st_upload_dir'] ?? '');
    if ($stDir !== '') {
        return dirname($stDir) . '/ttd_files';
    }
    return dirname(__DIR__, 3) . '/mte-private/ttd_files';
}

function mte_ttd_master_path(string $savedName): string
{
    return mte_ttd_storage_root() . '/master/' . basename($savedName);
}

function mte_ttd_final_path(string $savedName): string
{
    return mte_ttd_storage_root() . '/final/' . basename($savedName);
}

function mte_ttd_logo_path(): ?string
{
    $candidate = dirname(__DIR__) . '/kelola-komisi/public/assets/logo_unsoed.png';
    return is_file($candidate) ? $candidate : null;
}

function mte_ttd_ensure_dirs(): void
{
    foreach (['master', 'final'] as $sub) {
        $dir = mte_ttd_storage_root() . '/' . $sub;
        if (!is_dir($dir) && !mkdir($dir, 0755, true) && !is_dir($dir)) {
            throw new RuntimeException('Folder penyimpanan dokumen TTD belum dapat dibuat.');
        }
    }
}

function mte_ttd_kategori_list(): array
{
    return [
        'RPS' => 'RPS (Rencana Pembelajaran Semester)',
        'SK / Surat Tugas' => 'SK / Surat Tugas',
        'Surat Pengantar' => 'Surat Pengantar / Permohonan',
        'Berita Acara' => 'Berita Acara',
        'Kurikulum / Pedoman' => 'Dokumen Kurikulum / Pedoman',
        'Lainnya' => 'Dokumen Akademik Lainnya',
    ];
}

function mte_ttd_status_list(): array
{
    return [
        'menunggu' => 'Proses TTD',
        'selesai' => 'Selesai & Terbit QR',
        'revisi' => 'Perlu Revisi',
        'draf' => 'Draf',
        'dibatalkan' => 'Dibatalkan',
    ];
}

function mte_ttd_jabatan_list(): array
{
    $base = [
        'Dosen Pengampu',
        'Koordinator Program Studi S2 Teknik Elektro',
        'Ketua Jurusan Teknik Elektro',
        'Sekretaris Jurusan Teknik Elektro',
        'Dekan Fakultas Teknik',
        'Wakil Dekan Bidang Akademik FT',
        'Ketua Komisi Studi Akhir',
        'Dosen Pembimbing Utama',
        'Dosen Pembimbing Pendamping',
        'Dosen Penguji',
    ];
    try {
        $rows = mte_portal_rows("SELECT DISTINCT jabatan_default FROM mte_ttd_pejabat WHERE aktif=1 AND jabatan_default <> '' ORDER BY urutan_tampil ASC");
        foreach ($rows as $r) {
            $j = trim((string) $r['jabatan_default']);
            if ($j !== '' && !in_array($j, $base, true)) {
                $base[] = $j;
            }
        }
    } catch (Throwable $ignored) {
    }
    return $base;
}

function mte_ttd_posisi_qr_list(): array
{
    return [
        'kiri_bawah' => 'Kiri bawah setiap halaman + Lampiran akhir (Standar)',
        'kanan_bawah' => 'Kanan bawah setiap halaman + Lampiran akhir',
        'tanpa_qr_halaman' => 'Hanya halaman Lampiran akhir (tanpa QR halaman isi)',
    ];
}

function mte_ttd_format_waktu_indo(?string $datetime, bool $twoLineForPdf = false): string
{
    if (!$datetime || $datetime === '0000-00-00 00:00:00') {
        return '-';
    }
    $ts = strtotime($datetime);
    if ($ts === false) {
        return $datetime;
    }
    $hariMap = [
        0 => 'Minggu',
        1 => 'Senin',
        2 => 'Selasa',
        3 => 'Rabu',
        4 => 'Kamis',
        5 => 'Jumat',
        6 => 'Sabtu',
    ];
    $bulanMap = [
        1 => 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni',
        'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember',
    ];
    $hari = $hariMap[(int) date('w', $ts)] ?? '';
    $tgl = (int) date('j', $ts) . ' ' . ($bulanMap[(int) date('n', $ts)] ?? '') . ' ' . date('Y', $ts);
    $jam = date('H:i', $ts);
    return $twoLineForPdf
        ? ($hari . ', ' . $tgl . "\n" . $jam)
        : ($hari . ', ' . $tgl . ' ' . $jam);
}

function mte_ttd_detect_origin(): string
{
    $https = !empty($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off';
    $scheme = $https ? 'https' : 'http';
    $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
    if (!is_string($host) || !preg_match('/^[A-Za-z0-9._:-]+$/', $host)) {
        $host = 'localhost';
    }
    return $scheme . '://' . $host;
}

function mte_ttd_public_base_url(): string
{
    $custom = trim(mte_ttd_get_setting('base_url_publik', ''));
    if ($custom !== '' && preg_match('#^https?://#i', $custom)) {
        return rtrim($custom, '/');
    }
    return rtrim(mte_ttd_detect_origin() . mte_portal_base_path(), '/');
}

function mte_ttd_verify_url(string $kodeVerifikasi): string
{
    return mte_ttd_public_base_url() . '/v/' . rawurlencode($kodeVerifikasi);
}

function mte_ttd_sign_url(string $tokenAkses): string
{
    return mte_ttd_public_base_url() . '/ttd/setuju/' . rawurlencode($tokenAkses);
}

function mte_ttd_get_setting(string $key, string $default = ''): string
{
    try {
        $row = mte_portal_one('SELECT nilai FROM mte_ttd_pengaturan WHERE kunci=?', 's', [$key]);
        return $row ? (string) $row['nilai'] : $default;
    } catch (Throwable $e) {
        return $default;
    }
}

function mte_ttd_set_setting(string $key, string $value): void
{
    mte_portal_exec(
        'INSERT INTO mte_ttd_pengaturan (kunci, nilai) VALUES (?, ?) ON DUPLICATE KEY UPDATE nilai=VALUES(nilai)',
        'ss',
        [$key, $value]
    );
}

function mte_ttd_generate_code(int $len = 10): string
{
    $alphabet = '23456789ABCDEFGHJKLMNPQRSTUVWXYZ';
    $max = strlen($alphabet) - 1;
    for ($attempt = 0; $attempt < 20; $attempt++) {
        $code = 'MTE';
        for ($i = 0; $i < $len; $i++) {
            $code .= $alphabet[random_int(0, $max)];
        }
        $exists = mte_portal_one('SELECT id FROM mte_ttd_dokumen WHERE kode_verifikasi=? LIMIT 1', 's', [$code]);
        if (!$exists) {
            return $code;
        }
    }
    return 'MTE' . strtoupper(bin2hex(random_bytes(6)));
}

function mte_ttd_generate_token(): string
{
    for ($attempt = 0; $attempt < 10; $attempt++) {
        $tok = bin2hex(random_bytes(20));
        $exists = mte_portal_one('SELECT id FROM mte_ttd_alur WHERE token_akses=? LIMIT 1', 's', [$tok]);
        if (!$exists) {
            return $tok;
        }
    }
    return bin2hex(random_bytes(24));
}

function mte_ttd_bootstrap(): void
{
    static $bootstrapped = false;
    if ($bootstrapped) {
        return;
    }
    $db = mte_portal_db();
    $sqlFile = __DIR__ . '/schema.sql';
    $sqlRaw = file_get_contents($sqlFile);
    if ($sqlRaw === false) {
        throw new RuntimeException('Berkas schema.sql modul kelola-ttd tidak ditemukan.');
    }
    $statements = array_filter(array_map('trim', explode(';', $sqlRaw)));
    foreach ($statements as $stmt) {
        if ($stmt !== '') {
            $db->query($stmt);
        }
    }

    // Auto-migrate is_pengelola column on mte_ttd_pejabat if upgrading from initial schema
    $colCheck = mte_portal_one("SHOW COLUMNS FROM mte_ttd_pejabat LIKE 'is_pengelola'");
    if (!$colCheck) {
        $db->query("ALTER TABLE mte_ttd_pejabat ADD COLUMN is_pengelola TINYINT(1) NOT NULL DEFAULT 0 AFTER pin_hash");
        $db->query("UPDATE mte_ttd_pejabat SET is_pengelola=1 WHERE nip='198612082015041001'");
    }

    // Seed initial officials / MTE lecturers if table is empty
    $countRow = mte_portal_one('SELECT COUNT(*) AS jml FROM mte_ttd_pejabat');
    if ((int) ($countRow['jml'] ?? 0) === 0) {
        mte_ttd_seed_default_pejabat();
    }
    $bootstrapped = true;
}

function mte_ttd_seed_default_pejabat(): int
{
    $defaults = [
        // Pimpinan & Struktural
        ['Dr. Ir. Mulki Indana Zulfa, M.T.', '198612082015041001', 'Koordinator Program Studi S2 Teknik Elektro', 'Prodi S2 Teknik Elektro', 10],
        ['Ir. Daru Tri Nugroho, S.T., M.T.', '196909232008121002', 'Ketua Jurusan Teknik Elektro', 'Jurusan Teknik Elektro', 15],
        ['Prof. Dr.Eng. Ir. Retno Supriyanti, S.T., M.T.', '197108162000032001', 'Dekan Fakultas Teknik', 'Fakultas Teknik', 20],
        // Dosen Homebase & Pengampu MTE
        ['Prof. Dr. Eng. Ir. Suroso', '197812242001121002', 'Dosen Pengampu', 'Prodi S2 Teknik Elektro', 30],
        ['Dr. Ir. Farida Asriani, M.T.', '197502012000032005', 'Dosen Pengampu', 'Prodi S2 Teknik Elektro', 31],
        ['Dr. Ir. Acep Taryana, M.T.', '197112152000031001', 'Dosen Pengampu', 'Prodi S2 Teknik Elektro', 32],
        ['Dr. Ir. Ari Fadli, M.Eng.', '198407312019031007', 'Dosen Pengampu', 'Prodi S2 Teknik Elektro', 33],
        ['Ir. Hari Siswantoro, Ph.D', '197812242005011002', 'Dosen Pengampu', 'Prodi S2 Teknik Elektro', 34],
        ['Prof. Dr. Ir. Jamrud Aminuddin', '', 'Dosen Pengampu', 'Prodi S2 Teknik Elektro', 35],
        ['Arief Sudarmaji, Ph.D', '', 'Dosen Pengampu', 'Prodi S2 Teknik Elektro', 36],
    ];

    $added = 0;
    foreach ($defaults as $d) {
        [$nama, $nip, $jabatan, $unit, $urut] = $d;
        $stId = null;
        if ($nip !== '') {
            try {
                $stRow = mte_portal_one('SELECT id FROM mte_st_personel WHERE nip=? LIMIT 1', 's', [$nip]);
                if ($stRow) {
                    $stId = (int) $stRow['id'];
                }
            } catch (Throwable $ignored) {
            }
        }
        $isPengelola = ($nip === '198612082015041001') ? 1 : 0;
        mte_portal_exec(
            'INSERT INTO mte_ttd_pejabat (personel_st_id, nama, nip, jabatan_default, unit, is_pengelola, urutan_tampil, aktif) VALUES (?, ?, ?, ?, ?, ?, ?, 1)',
            'issssii',
            [$stId, $nama, $nip, $jabatan, $unit, $isPengelola, $urut]
        );
        $added++;
    }
    return $added;
}

/**
 * Sync additional lecturers from mte_st_personel is disabled:
 * adding new dosen/emails is managed directly via the database.
 */
function mte_ttd_sync_personel_st(): int
{
    throw new RuntimeException('Penambahan penandatangan/email baru dari Kelola-ST dinonaktifkan. Kelola penambahan dosen/email sementara langsung melalui database.');
}

function mte_ttd_pejabat_list(bool $onlyActive = false): array
{
    $where = $onlyActive ? 'WHERE aktif=1' : '';
    return mte_portal_rows('SELECT * FROM mte_ttd_pejabat ' . $where . ' ORDER BY aktif DESC, urutan_tampil ASC, nama ASC, id ASC');
}

function mte_ttd_save_pejabat(array $input): int
{
    $id = mte_ttd_id($input['id'] ?? '');
    if ($id < 1) {
        throw new InvalidArgumentException('Penambahan penandatangan atau email baru dinonaktifkan di portal. Penambahan dosen/email sementara dilakukan langsung melalui database.');
    }
    $nama = mte_ttd_text($input['nama'] ?? '', 200, 'Nama lengkap & gelar', true);
    $nip = mte_ttd_text($input['nip'] ?? '', 40, 'NIP');
    if ($nip !== '' && !preg_match('/^[0-9A-Za-z .-]{5,40}$/', $nip)) {
        throw new InvalidArgumentException('Format NIP tidak valid.');
    }
    $jabatan = mte_ttd_text($input['jabatan_default'] ?? '', 200, 'Jabatan default', true);
    $unit = mte_ttd_text($input['unit'] ?? '', 160, 'Unit kerja');
    $noWa = mte_ttd_text($input['no_wa'] ?? '', 40, 'Nomor WhatsApp');
    $urut = max(1, min(9999, (int) ($input['urutan_tampil'] ?? 100)));
    $aktif = !empty($input['aktif']) ? 1 : 0;
    $isPengelola = !empty($input['is_pengelola']) ? 1 : 0;

    $newPin = trim((string) ($input['pin_baru'] ?? ''));
    $hapusPin = !empty($input['hapus_pin']);
    if ($newPin !== '' && !preg_match('/^[0-9]{4,8}$/', $newPin)) {
        throw new InvalidArgumentException('PIN penandatangan harus berupa 4 sampai 8 digit angka.');
    }

    $existing = mte_portal_one('SELECT id, pin_hash FROM mte_ttd_pejabat WHERE id=?', 'i', [$id]);
    if (!$existing) {
        throw new InvalidArgumentException('Data penandatangan tidak ditemukan.');
    }
    $pinHash = $existing['pin_hash'];
    if ($hapusPin) {
        $pinHash = null;
    } elseif ($newPin !== '') {
        $pinHash = password_hash($newPin, PASSWORD_DEFAULT);
    }
    mte_portal_exec(
        'UPDATE mte_ttd_pejabat SET nama=?, nip=?, jabatan_default=?, unit=?, no_wa=?, pin_hash=?, is_pengelola=?, urutan_tampil=?, aktif=? WHERE id=?',
        'ssssssiiii',
        [$nama, $nip, $jabatan, $unit, $noWa, $pinHash, $isPengelola, $urut, $aktif, $id]
    );
    return $id;
}

function mte_ttd_log_event(int $dokumenId, ?int $alurId, string $aktor, string $aksi, string $detail = ''): void
{
    $ip = substr((string) ($_SERVER['REMOTE_ADDR'] ?? ''), 0, 64);
    mte_portal_exec(
        'INSERT INTO mte_ttd_log (dokumen_id, alur_id, aktor, aksi, detail, ip_address) VALUES (?, ?, ?, ?, ?, ?)',
        'iissss',
        [$dokumenId, $alurId, mb_substr($aktor, 0, 200, 'UTF-8'), $aksi, $detail, $ip]
    );
}

/**
 * Validate and store uploaded PDF file into $subDir ('master' or 'final').
 *
 * @return array{asli: string, simpan: string, ukuran: int, sha256: string, halaman: int}
 */
function mte_ttd_store_uploaded_pdf(?array $file, string $subDir, string $label = 'Dokumen PDF'): array
{
    if (!$file || !isset($file['error']) || is_array($file['error'])) {
        throw new InvalidArgumentException('Pilih berkas ' . $label . ' terlebih dahulu.');
    }
    $err = (int) $file['error'];
    if ($err === UPLOAD_ERR_NO_FILE) {
        throw new InvalidArgumentException('Berkas ' . $label . ' wajib diunggah.');
    }
    if ($err === UPLOAD_ERR_INI_SIZE || $err === UPLOAD_ERR_FORM_SIZE) {
        throw new InvalidArgumentException('Ukuran ' . $label . ' melebihi batas unggah server (maksimal 15 MB).');
    }
    if ($err !== UPLOAD_ERR_OK || empty($file['tmp_name']) || !is_uploaded_file($file['tmp_name'])) {
        throw new RuntimeException('Unggahan ' . $label . ' gagal diproses.');
    }
    $size = (int) ($file['size'] ?? 0);
    if ($size < 100 || $size > 15 * 1024 * 1024) {
        throw new InvalidArgumentException('Ukuran ' . $label . ' harus antara 1 KB hingga 15 MB.');
    }

    $head = (string) file_get_contents($file['tmp_name'], false, null, 0, 8);
    if (strncmp($head, '%PDF-', 5) !== 0) {
        throw new InvalidArgumentException($label . ' harus berformat PDF asli (%PDF).');
    }
    if (class_exists('finfo')) {
        $finfo = new finfo(FILEINFO_MIME_TYPE);
        $mime = (string) $finfo->file($file['tmp_name']);
        if ($mime !== '' && !in_array($mime, ['application/pdf', 'application/x-pdf', 'application/octet-stream'], true)) {
            throw new InvalidArgumentException('Tipe MIME berkas bukan PDF (' . $mime . ').');
        }
    }

    $pages = MtePdfStamper::countPages($file['tmp_name']);
    $sha256 = hash_file('sha256', $file['tmp_name']) ?: '';
    $origName = basename((string) ($file['name'] ?? 'dokumen.pdf'));
    $origName = preg_replace('/[\x00-\x1F\x7F]+/', '', $origName) ?: 'dokumen.pdf';
    if (strtolower(substr($origName, -4)) !== '.pdf') {
        $origName .= '.pdf';
    }

    mte_ttd_ensure_dirs();
    $savedName = strtoupper($subDir) . '_' . date('YmdHis') . '_' . bin2hex(random_bytes(6)) . '.pdf';
    $dest = mte_ttd_storage_root() . '/' . $subDir . '/' . $savedName;
    if (!move_uploaded_file($file['tmp_name'], $dest)) {
        throw new RuntimeException('Gagal menyimpan berkas ' . $label . ' ke ruang penyimpanan.');
    }

    return [
        'asli' => mb_substr($origName, 0, 250, 'UTF-8'),
        'simpan' => $savedName,
        'ukuran' => $size,
        'sha256' => $sha256,
        'halaman' => $pages,
    ];
}

/**
 * Copy a local PDF file (for seeding RPS study cases) into master storage.
 *
 * @return array{asli: string, simpan: string, ukuran: int, sha256: string, halaman: int}
 */
function mte_ttd_import_local_pdf(string $sourcePath, string $origName, string $subDir = 'master'): array
{
    if (!is_file($sourcePath) || !is_readable($sourcePath)) {
        throw new InvalidArgumentException('Berkas sumber PDF tidak ditemukan.');
    }
    $pages = MtePdfStamper::countPages($sourcePath);
    $sha256 = hash_file('sha256', $sourcePath) ?: '';
    $size = (int) filesize($sourcePath);

    mte_ttd_ensure_dirs();
    $savedName = strtoupper($subDir) . '_' . date('YmdHis') . '_' . bin2hex(random_bytes(6)) . '.pdf';
    $dest = mte_ttd_storage_root() . '/' . $subDir . '/' . $savedName;
    if (!copy($sourcePath, $dest)) {
        throw new RuntimeException('Gagal menyalin berkas PDF ke ruang penyimpanan.');
    }

    return [
        'asli' => $origName,
        'simpan' => $savedName,
        'ukuran' => $size,
        'sha256' => $sha256,
        'halaman' => $pages,
    ];
}

/**
 * Normalize and validate ordered list of signers (`alur`) submitted by Prodi.
 *
 * @return array<int, array{pejabat_id: int|null, jabatan: string, nama: string, nip: string, jenis: string}>
 */
function mte_ttd_validate_alur(array $rawAlur): array
{
    if (!$rawAlur) {
        throw new InvalidArgumentException('Tentukan minimal 1 penandatangan dalam urutan persetujuan.');
    }
    if (count($rawAlur) > 15) {
        throw new InvalidArgumentException('Maksimal 15 urutan penandatangan per dokumen.');
    }

    $normalized = [];
    foreach (array_values($rawAlur) as $idx => $step) {
        if (!is_array($step)) {
            continue;
        }
        $pejabatId = mte_ttd_id($step['pejabat_id'] ?? '');
        $pejabat = $pejabatId > 0 ? mte_portal_one('SELECT * FROM mte_ttd_pejabat WHERE id=?', 'i', [$pejabatId]) : null;

        $rawJabatan = (string) ($step['jabatan'] ?? '');
        if ($rawJabatan === '__lainnya__') {
            $rawJabatan = (string) ($step['jabatan_custom'] ?? '');
        }
        $nama = mte_ttd_text($step['nama'] ?? ($pejabat['nama'] ?? ''), 200, 'Nama penandatangan urutan #' . ($idx + 1));
        $jabatan = mte_ttd_text($rawJabatan !== '' ? $rawJabatan : ($pejabat['jabatan_default'] ?? ''), 200, 'Jabatan urutan #' . ($idx + 1));
        $nip = mte_ttd_text($step['nip'] ?? ($pejabat['nip'] ?? ''), 40, 'NIP urutan #' . ($idx + 1));
        $jenis = ($step['jenis'] ?? 'Tanda Tangan') === 'Paraf' ? 'Paraf' : 'Tanda Tangan';

        if ($pejabat && $nama === '') {
            $nama = (string) $pejabat['nama'];
        }
        if ($pejabat && $jabatan === '') {
            $jabatan = (string) $pejabat['jabatan_default'];
        }
        if ($nama === '' && $jabatan === '' && !$pejabat) {
            continue;
        }
        if ($nama === '' || $jabatan === '') {
            throw new InvalidArgumentException('Urutan ke-' . ($idx + 1) . ' harus memiliki Nama lengkap dan Jabatan.');
        }

        $normalized[] = [
            'pejabat_id' => $pejabat ? (int) $pejabat['id'] : null,
            'jabatan' => $jabatan,
            'nama' => $nama,
            'nip' => $nip,
            'jenis' => $jenis,
        ];
    }

    if (!$normalized) {
        throw new InvalidArgumentException('Tentukan minimal 1 penandatangan yang valid.');
    }
    return $normalized;
}

/**
 * Create a new document or update an existing document and its signing order.
 */
function mte_ttd_save_dokumen(array $input, ?array $uploadedMaster, int $adminId, string $adminName): int
{
    $id = mte_ttd_id($input['id'] ?? '');
    $judul = mte_ttd_text($input['judul'] ?? '', 255, 'Judul dokumen', true);
    $nomor = mte_ttd_text($input['nomor_dokumen'] ?? '', 255, 'Nomor / Kode Dokumen / Keterangan');
    $kategoriMap = mte_ttd_kategori_list();
    $kategori = isset($kategoriMap[$input['kategori'] ?? '']) ? (string) $input['kategori'] : 'RPS';
    $posisiQr = 'kiri_bawah';
    $keterangan = '';
    $mulaiLangsung = ($input['mode_simpan'] ?? 'mulai') !== 'draf';

    $alurSteps = mte_ttd_validate_alur(is_array($input['alur'] ?? null) ? $input['alur'] : []);

    $hasNewMaster = $uploadedMaster && isset($uploadedMaster['error']) && (int) $uploadedMaster['error'] !== UPLOAD_ERR_NO_FILE;
    $storedMaster = null;
    if ($id === 0 || $hasNewMaster) {
        $storedMaster = mte_ttd_store_uploaded_pdf($uploadedMaster, 'master', 'Master Dokumen PDF');
    }

    $db = mte_portal_db();
    $db->begin_transaction();
    try {
        if ($id === 0) {
            $kode = mte_ttd_generate_code(10);
            $status = $mulaiLangsung ? 'menunggu' : 'draf';
            $res = mte_portal_exec(
                'INSERT INTO mte_ttd_dokumen (kode_verifikasi, nomor_dokumen, judul, kategori, keterangan, file_master_asli, file_master_simpan, ukuran_master, jumlah_halaman, sha256_master, posisi_qr, status, urutan_aktif, dibuat_oleh)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 1, ?)',
                'sssssssiisssi',
                [
                    $kode, $nomor, $judul, $kategori, $keterangan,
                    $storedMaster['asli'], $storedMaster['simpan'], $storedMaster['ukuran'],
                    $storedMaster['halaman'], $storedMaster['sha256'],
                    $posisiQr, $status, $adminId,
                ]
            );
            $docId = (int) $res['id'];

            foreach ($alurSteps as $i => $step) {
                $urut = $i + 1;
                $st = ($mulaiLangsung && $urut === 1) ? 'aktif' : 'menunggu_giliran';
                $tok = mte_ttd_generate_token();
                mte_portal_exec(
                    'INSERT INTO mte_ttd_alur (dokumen_id, pejabat_id, urutan, jabatan, nama, nip, jenis, token_akses, status, catatan)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, \'\')',
                    'iiissssss',
                    [$docId, $step['pejabat_id'], $urut, $step['jabatan'], $step['nama'], $step['nip'], $step['jenis'], $tok, $st]
                );
            }

            mte_ttd_log_event($docId, null, $adminName, 'unggah_master', 'Mengunggah master "' . $storedMaster['asli'] . '" dengan ' . count($alurSteps) . ' urutan penandatangan.');
            $db->commit();
            if ($mulaiLangsung) {
                mte_ttd_notify_active_step($docId, false);
            }
            return $docId;
        }

        // Edit existing document
        $existing = mte_portal_one('SELECT * FROM mte_ttd_dokumen WHERE id=? FOR UPDATE', 'i', [$id]);
        if (!$existing) {
            throw new InvalidArgumentException('Dokumen tidak ditemukan.');
        }

        $existingAlur = mte_portal_rows('SELECT * FROM mte_ttd_alur WHERE dokumen_id=? ORDER BY urutan ASC', 'i', [$id]);
        $approvedCount = 0;
        foreach ($existingAlur as $ea) {
            if ($ea['status'] === 'disetujui') {
                $approvedCount++;
            }
        }

        $resetAlur = !empty($input['reset_persetujuan']) || $hasNewMaster;
        if ($approvedCount > 0 && !$resetAlur && $existing['status'] === 'selesai') {
            // Update metadata & QR position only, preserve completed approvals!
            mte_portal_exec(
                'UPDATE mte_ttd_dokumen SET nomor_dokumen=?, judul=?, kategori=?, keterangan=?, posisi_qr=? WHERE id=?',
                'sssssi',
                [$nomor, $judul, $kategori, $keterangan, $posisiQr, $id]
            );
            mte_ttd_log_event($id, null, $adminName, 'ubah_meta', 'Memperbarui informasi dokumen.');
            $db->commit();
            if ($existing['sumber_final'] === 'otomatis') {
                mte_ttd_generate_final_pdf($id, $adminName);
            }
            return $id;
        }

        $oldMasterSimpan = '';
        $oldFinalSimpan = '';
        if ($storedMaster !== null) {
            $oldMasterSimpan = (string) $existing['file_master_simpan'];
            $oldFinalSimpan = (string) $existing['file_final_simpan'];
            mte_portal_exec(
                'UPDATE mte_ttd_dokumen SET nomor_dokumen=?, judul=?, kategori=?, keterangan=?, file_master_asli=?, file_master_simpan=?, ukuran_master=?, jumlah_halaman=?, sha256_master=?, file_final_asli=\'\', file_final_simpan=\'\', ukuran_final=0, sha256_final=\'\', sumber_final=\'belum\', posisi_qr=?, diselesaikan_pada=NULL WHERE id=?',
                'ssssssiissi',
                [
                    $nomor, $judul, $kategori, $keterangan,
                    $storedMaster['asli'], $storedMaster['simpan'], $storedMaster['ukuran'],
                    $storedMaster['halaman'], $storedMaster['sha256'],
                    $posisiQr, $id,
                ]
            );
        } else {
            mte_portal_exec(
                'UPDATE mte_ttd_dokumen SET nomor_dokumen=?, judul=?, kategori=?, keterangan=?, posisi_qr=? WHERE id=?',
                'sssssi',
                [$nomor, $judul, $kategori, $keterangan, $posisiQr, $id]
            );
        }

        // Rebuild / preserve steps: if not resetting, keep already-approved prefix steps intact when matching
        mte_portal_exec('DELETE FROM mte_ttd_alur WHERE dokumen_id=?', 'i', [$id]);
        $firstPendingOrder = 0;
        foreach ($alurSteps as $i => $step) {
            $urut = $i + 1;
            $prevStep = (!$resetAlur && isset($existingAlur[$i])) ? $existingAlur[$i] : null;
            $keepApproved = $prevStep
                && $prevStep['status'] === 'disetujui'
                && (int) ($prevStep['pejabat_id'] ?? 0) === (int) ($step['pejabat_id'] ?? 0)
                && $prevStep['nama'] === $step['nama']
                && $prevStep['jenis'] === $step['jenis'];

            if ($keepApproved) {
                $st = 'disetujui';
                $tok = (string) $prevStep['token_akses'];
                $cat = (string) $prevStep['catatan'];
                $ip = (string) $prevStep['ip_address'];
                $ua = (string) $prevStep['user_agent'];
                $tglSetuju = $prevStep['disetujui_pada'];
            } else {
                if ($firstPendingOrder === 0) {
                    $firstPendingOrder = $urut;
                }
                $st = ($mulaiLangsung && $firstPendingOrder === $urut) ? 'aktif' : 'menunggu_giliran';
                $tok = ($prevStep && !empty($prevStep['token_akses'])) ? (string) $prevStep['token_akses'] : mte_ttd_generate_token();
                $cat = '';
                $ip = '';
                $ua = '';
                $tglSetuju = null;
            }

            mte_portal_exec(
                'INSERT INTO mte_ttd_alur (dokumen_id, pejabat_id, urutan, jabatan, nama, nip, jenis, token_akses, status, catatan, ip_address, user_agent, disetujui_pada)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
                'iiissssssssss',
                [$id, $step['pejabat_id'], $urut, $step['jabatan'], $step['nama'], $step['nip'], $step['jenis'], $tok, $st, $cat, $ip, $ua, $tglSetuju]
            );
        }

        if ($firstPendingOrder === 0) {
            // All steps already approved!
            mte_portal_exec('UPDATE mte_ttd_dokumen SET status=\'selesai\', urutan_aktif=?, diselesaikan_pada=COALESCE(diselesaikan_pada, NOW()) WHERE id=?', 'ii', [count($alurSteps), $id]);
        } else {
            $newDocStatus = $mulaiLangsung ? 'menunggu' : 'draf';
            mte_portal_exec('UPDATE mte_ttd_dokumen SET status=?, urutan_aktif=?, diselesaikan_pada=NULL WHERE id=?', 'sii', [$newDocStatus, $firstPendingOrder, $id]);
        }

        mte_ttd_log_event($id, null, $adminName, $resetAlur ? 'reset_alur' : 'atur_alur', 'Memperbarui urutan penandatangan (' . count($alurSteps) . ' tahap).');
        $db->commit();

        if ($oldMasterSimpan !== '' && is_file(mte_ttd_master_path($oldMasterSimpan))) {
            @unlink(mte_ttd_master_path($oldMasterSimpan));
        }
        if ($oldFinalSimpan !== '' && is_file(mte_ttd_final_path($oldFinalSimpan))) {
            @unlink(mte_ttd_final_path($oldFinalSimpan));
        }
        if ($firstPendingOrder === 0) {
            mte_ttd_generate_final_pdf($id, $adminName);
        } elseif ($mulaiLangsung) {
            mte_ttd_notify_active_step($id, false);
        }

        return $id;
    } catch (Throwable $e) {
        $db->rollback();
        if ($storedMaster !== null && is_file(mte_ttd_master_path($storedMaster['simpan']))) {
            @unlink(mte_ttd_master_path($storedMaster['simpan']));
        }
        throw $e;
    }
}

function mte_ttd_get_dokumen(int $id): ?array
{
    if ($id < 1) {
        return null;
    }
    $doc = mte_portal_one('SELECT * FROM mte_ttd_dokumen WHERE id=?', 'i', [$id]);
    if (!$doc) {
        return null;
    }
    $doc['alur'] = mte_portal_rows(
        'SELECT a.*, p.email AS pejabat_email, p.no_wa AS pejabat_wa, (p.pin_hash IS NOT NULL AND p.pin_hash <> \'\') AS wajib_pin
         FROM mte_ttd_alur a
         LEFT JOIN mte_ttd_pejabat p ON p.id = a.pejabat_id
         WHERE a.dokumen_id=?
         ORDER BY a.urutan ASC',
        'i',
        [$id]
    );
    $doc['logs'] = mte_portal_rows('SELECT * FROM mte_ttd_log WHERE dokumen_id=? ORDER BY id DESC LIMIT 50', 'i', [$id]);
    return $doc;
}

function mte_ttd_get_dokumen_by_kode(string $kode): ?array
{
    $kode = trim($kode);
    if ($kode === '' || !preg_match('/^[A-Za-z0-9_-]{4,32}$/', $kode)) {
        return null;
    }
    $row = mte_portal_one('SELECT id FROM mte_ttd_dokumen WHERE kode_verifikasi=?', 's', [$kode]);
    return $row ? mte_ttd_get_dokumen((int) $row['id']) : null;
}

function mte_ttd_get_step_by_token(string $token): ?array
{
    $token = trim($token);
    if ($token === '' || !preg_match('/^[A-Fa-f0-9]{20,64}$/', $token)) {
        return null;
    }
    $alur = mte_portal_one(
        'SELECT a.*, p.pin_hash, p.email AS pejabat_email
         FROM mte_ttd_alur a
         LEFT JOIN mte_ttd_pejabat p ON p.id = a.pejabat_id
         WHERE a.token_akses=?',
        's',
        [$token]
    );
    if (!$alur) {
        return null;
    }
    $doc = mte_ttd_get_dokumen((int) $alur['dokumen_id']);
    if (!$doc) {
        return null;
    }
    return ['step' => $alur, 'dokumen' => $doc];
}

function mte_ttd_list_dokumen(array $filter = []): array
{
    $where = ['1=1'];
    $types = '';
    $params = [];

    if (!empty($filter['status']) && isset(mte_ttd_status_list()[$filter['status']])) {
        $where[] = 'd.status = ?';
        $types .= 's';
        $params[] = $filter['status'];
    }
    if (!empty($filter['kategori']) && isset(mte_ttd_kategori_list()[$filter['kategori']])) {
        $where[] = 'd.kategori = ?';
        $types .= 's';
        $params[] = $filter['kategori'];
    }
    if (!empty($filter['q'])) {
        $q = '%' . trim((string) $filter['q']) . '%';
        $where[] = '(d.judul LIKE ? OR d.nomor_dokumen LIKE ? OR d.kode_verifikasi LIKE ? OR EXISTS (SELECT 1 FROM mte_ttd_alur ax WHERE ax.dokumen_id=d.id AND ax.nama LIKE ?))';
        $types .= 'ssss';
        $params[] = $q;
        $params[] = $q;
        $params[] = $q;
        $params[] = $q;
    }

    $sql = 'SELECT d.*,
                (SELECT COUNT(*) FROM mte_ttd_alur a WHERE a.dokumen_id = d.id) AS total_alur,
                (SELECT COUNT(*) FROM mte_ttd_alur a WHERE a.dokumen_id = d.id AND a.status = \'disetujui\') AS selesai_alur,
                (SELECT CONCAT(a.jabatan, \' — \', a.nama) FROM mte_ttd_alur a WHERE a.dokumen_id = d.id AND a.status = \'aktif\' ORDER BY a.urutan ASC LIMIT 1) AS penandatangan_aktif
            FROM mte_ttd_dokumen d
            WHERE ' . implode(' AND ', $where) . '
            ORDER BY FIELD(d.status, \'revisi\', \'menunggu\', \'draf\', \'selesai\', \'dibatalkan\'), d.id DESC';

    return mte_portal_rows($sql, $types, $params);
}

function mte_ttd_stats(): array
{
    $rows = mte_portal_rows('SELECT status, COUNT(*) AS jml FROM mte_ttd_dokumen GROUP BY status');
    $stats = ['total' => 0, 'menunggu' => 0, 'selesai' => 0, 'revisi' => 0, 'draf' => 0];
    foreach ($rows as $r) {
        $st = (string) $r['status'];
        $c = (int) $r['jml'];
        $stats['total'] += $c;
        if (isset($stats[$st])) {
            $stats[$st] = $c;
        }
    }
    return $stats;
}

/**
 * Process approval or revision request on a signing step.
 */
function mte_ttd_process_decision(
    int $alurId,
    string $decision,
    string $catatan = '',
    string $pinInput = '',
    bool $adminOverride = false,
    string $overrideActor = ''
): array {
    if (!in_array($decision, ['setujui', 'tolak'], true)) {
        throw new InvalidArgumentException('Keputusan persetujuan tidak valid.');
    }
    $catatan = mte_ttd_text($catatan, 1000, 'Catatan persetujuan');
    if ($decision === 'tolak' && $catatan === '') {
        throw new InvalidArgumentException('Mohon isi alasan/catatan revisi agar prodi dapat memperbaiki dokumen.');
    }

    $db = mte_portal_db();
    $db->begin_transaction();
    try {
        $step = mte_portal_one(
            'SELECT a.*, p.pin_hash
             FROM mte_ttd_alur a
             LEFT JOIN mte_ttd_pejabat p ON p.id = a.pejabat_id
             WHERE a.id=? FOR UPDATE',
            'i',
            [$alurId]
        );
        if (!$step) {
            throw new InvalidArgumentException('Tahap penandatangan tidak ditemukan.');
        }

        $docId = (int) $step['dokumen_id'];
        $doc = mte_portal_one('SELECT * FROM mte_ttd_dokumen WHERE id=? FOR UPDATE', 'i', [$docId]);
        if (!$doc) {
            throw new InvalidArgumentException('Dokumen tidak ditemukan.');
        }
        if (in_array($doc['status'], ['dibatalkan', 'draf'], true)) {
            throw new InvalidArgumentException('Dokumen belum diaktifkan atau telah dibatalkan.');
        }
        if ($step['status'] === 'disetujui') {
            throw new InvalidArgumentException('Tahap ini sudah disetujui sebelumnya.');
        }
        if ($step['status'] !== 'aktif') {
            throw new InvalidArgumentException('Belum giliran tahap ini. Dokumen sedang menunggu persetujuan urutan ke-' . (int) $doc['urutan_aktif'] . '.');
        }

        // Check PIN if signer has PIN configured and not admin override
        if (!$adminOverride && !empty($step['pin_hash'])) {
            if ($pinInput === '' || !password_verify($pinInput, (string) $step['pin_hash'])) {
                throw new InvalidArgumentException('PIN penandatangan salah atau belum diisi.');
            }
        }

        $ip = substr((string) ($_SERVER['REMOTE_ADDR'] ?? ''), 0, 64);
        $ua = substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 250);
        $aktorLabel = $adminOverride
            ? ($step['nama'] . ' (via ' . $overrideActor . ')')
            : (string) $step['nama'];

        if ($decision === 'tolak') {
            mte_portal_exec(
                'UPDATE mte_ttd_alur SET status=\'ditolak\', catatan=?, ip_address=?, user_agent=?, disetujui_pada=NOW() WHERE id=?',
                'sssi',
                [$catatan, $ip, $ua, $alurId]
            );
            mte_portal_exec('UPDATE mte_ttd_dokumen SET status=\'revisi\' WHERE id=?', 'i', [$docId]);
            mte_ttd_log_event($docId, $alurId, $aktorLabel, 'tolak_revisi', 'Meminta revisi pada urutan #' . (int) $step['urutan'] . ': ' . $catatan);
            $db->commit();
            return ['status_dokumen' => 'revisi', 'selesai_semua' => false];
        }

        // Approved!
        mte_portal_exec(
            'UPDATE mte_ttd_alur SET status=\'disetujui\', catatan=?, ip_address=?, user_agent=?, disetujui_pada=NOW() WHERE id=?',
            'sssi',
            [$catatan, $ip, $ua, $alurId]
        );
        mte_ttd_log_event(
            $docId,
            $alurId,
            $aktorLabel,
            'setujui',
            'Menyetujui (' . $step['jenis'] . ') urutan #' . (int) $step['urutan'] . ' sebagai ' . $step['jabatan'] . ($catatan !== '' ? ' — Catatan: ' . $catatan : '')
        );

        // Find next waiting step
        $nextStep = mte_portal_one(
            'SELECT id, urutan FROM mte_ttd_alur WHERE dokumen_id=? AND urutan > ? AND status <> \'disetujui\' ORDER BY urutan ASC LIMIT 1',
            'ii',
            [$docId, (int) $step['urutan']]
        );

        if ($nextStep) {
            mte_portal_exec('UPDATE mte_ttd_alur SET status=\'aktif\' WHERE id=?', 'i', [(int) $nextStep['id']]);
            mte_portal_exec('UPDATE mte_ttd_dokumen SET status=\'menunggu\', urutan_aktif=? WHERE id=?', 'ii', [(int) $nextStep['urutan'], $docId]);
            $db->commit();
            mte_ttd_notify_active_step($docId, false);
            return ['status_dokumen' => 'menunggu', 'selesai_semua' => false, 'next_urutan' => (int) $nextStep['urutan']];
        }

        // All steps approved! Finalize document
        mte_portal_exec(
            'UPDATE mte_ttd_dokumen SET status=\'selesai\', diselesaikan_pada=NOW() WHERE id=?',
            'i',
            [$docId]
        );
        $db->commit();

        // Automatically generate final stamped PDF (bottom-left QR + Lampiran Histori page)
        mte_ttd_generate_final_pdf($docId, 'Sistem Otomatis');

        return ['status_dokumen' => 'selesai', 'selesai_semua' => true];
    } catch (Throwable $e) {
        $db->rollback();
        throw $e;
    }
}

/**
 * Generate (or regenerate) final stamped PDF with bottom-left QR on each page + Lampiran Histori Alur Persetujuan.
 */
function mte_ttd_generate_final_pdf(int $dokumenId, string $aktor = 'Sistem'): string
{
    $doc = mte_ttd_get_dokumen($dokumenId);
    if (!$doc) {
        throw new InvalidArgumentException('Dokumen tidak ditemukan.');
    }
    $masterPath = mte_ttd_master_path((string) $doc['file_master_simpan']);
    if (!is_file($masterPath)) {
        throw new RuntimeException('Berkas PDF master tidak ditemukan di penyimpanan.');
    }

    $historyRows = [];
    foreach ($doc['alur'] as $step) {
        if ($step['status'] === 'disetujui') {
            $tglLabel = mte_ttd_format_waktu_indo((string) $step['disetujui_pada'], true);
        } elseif ($step['status'] === 'ditolak') {
            $tglLabel = "Ditolak / Revisi\n" . mte_ttd_format_waktu_indo((string) $step['disetujui_pada'], false);
        } else {
            $tglLabel = 'Menunggu persetujuan';
        }
        $historyRows[] = [
            'jabatan' => (string) $step['jabatan'],
            'nama' => (string) $step['nama'],
            'jenis' => (string) $step['jenis'],
            'tanggal_label' => $tglLabel,
        ];
    }

    mte_ttd_ensure_dirs();
    $newFinalSimpan = 'FINAL_' . $doc['kode_verifikasi'] . '_' . date('YmdHis') . '_' . bin2hex(random_bytes(4)) . '.pdf';
    $outPath = mte_ttd_final_path($newFinalSimpan);
    $verifyUrl = mte_ttd_verify_url((string) $doc['kode_verifikasi']);

    MtePdfStamper::stampDocument(
        $masterPath,
        $outPath,
        $verifyUrl,
        $historyRows,
        [
            'judul' => (string) $doc['judul'],
            'nomor_dokumen' => (string) $doc['nomor_dokumen'],
            'kode_verifikasi' => (string) $doc['kode_verifikasi'],
            'posisi_qr' => (string) $doc['posisi_qr'],
        ],
        mte_ttd_logo_path()
    );

    $size = (int) filesize($outPath);
    $sha256 = hash_file('sha256', $outPath) ?: '';
    $baseOrig = pathinfo((string) $doc['file_master_asli'], PATHINFO_FILENAME);
    $finalAsli = $baseOrig . '_TTD_' . $doc['kode_verifikasi'] . '.pdf';

    $oldFinal = (string) $doc['file_final_simpan'];
    mte_portal_exec(
        'UPDATE mte_ttd_dokumen SET file_final_asli=?, file_final_simpan=?, ukuran_final=?, sha256_final=?, sumber_final=\'otomatis\' WHERE id=?',
        'ssisi',
        [$finalAsli, $newFinalSimpan, $size, $sha256, $dokumenId]
    );
    if ($oldFinal !== '' && $oldFinal !== $newFinalSimpan && is_file(mte_ttd_final_path($oldFinal))) {
        @unlink(mte_ttd_final_path($oldFinal));
    }

    mte_ttd_log_event($dokumenId, null, $aktor, 'generate_final', 'Membubuhkan QR Code verifikasi & Lampiran Histori Alur Persetujuan (' . $finalAsli . ').');
    return $newFinalSimpan;
}

/**
 * Allow Prodi admin to upload a manual replacement final PDF if needed.
 */
function mte_ttd_upload_manual_final(int $dokumenId, ?array $file, string $aktor): void
{
    $doc = mte_portal_one('SELECT * FROM mte_ttd_dokumen WHERE id=?', 'i', [$dokumenId]);
    if (!$doc) {
        throw new InvalidArgumentException('Dokumen tidak ditemukan.');
    }
    $stored = mte_ttd_store_uploaded_pdf($file, 'final', 'Dokumen PDF Final');
    $oldFinal = (string) $doc['file_final_simpan'];

    mte_portal_exec(
        'UPDATE mte_ttd_dokumen SET file_final_asli=?, file_final_simpan=?, ukuran_final=?, sha256_final=?, sumber_final=\'unggah_manual\' WHERE id=?',
        'ssisi',
        [$stored['asli'], $stored['simpan'], $stored['ukuran'], $stored['sha256'], $dokumenId]
    );
    if ($oldFinal !== '' && $oldFinal !== $stored['simpan'] && is_file(mte_ttd_final_path($oldFinal))) {
        @unlink(mte_ttd_final_path($oldFinal));
    }
    mte_ttd_log_event($dokumenId, null, $aktor, 'unggah_final_manual', 'Mengunggah berkas PDF final manual: ' . $stored['asli']);
}

function mte_ttd_activate_draf(int $dokumenId, string $aktor): void
{
    $doc = mte_ttd_get_dokumen($dokumenId);
    if (!$doc) {
        throw new InvalidArgumentException('Dokumen tidak ditemukan.');
    }
    $firstPending = null;
    foreach ($doc['alur'] as $step) {
        if ($step['status'] !== 'disetujui') {
            $firstPending = $step;
            break;
        }
    }
    if (!$firstPending) {
        mte_portal_exec('UPDATE mte_ttd_dokumen SET status=\'selesai\', diselesaikan_pada=COALESCE(diselesaikan_pada, NOW()) WHERE id=?', 'i', [$dokumenId]);
        mte_ttd_generate_final_pdf($dokumenId, $aktor);
        return;
    }
    mte_portal_exec('UPDATE mte_ttd_alur SET status=\'menunggu_giliran\' WHERE dokumen_id=? AND status <> \'disetujui\'', 'i', [$dokumenId]);
    mte_portal_exec('UPDATE mte_ttd_alur SET status=\'aktif\', catatan=\'\' WHERE id=?', 'i', [(int) $firstPending['id']]);
    mte_portal_exec('UPDATE mte_ttd_dokumen SET status=\'menunggu\', urutan_aktif=? WHERE id=?', 'ii', [(int) $firstPending['urutan'], $dokumenId]);
    mte_ttd_log_event($dokumenId, (int) $firstPending['id'], $aktor, 'mulai_alur', 'Mengaktifkan giliran penandatangan urutan #' . (int) $firstPending['urutan'] . ' (' . $firstPending['nama'] . ').');
    mte_ttd_notify_active_step($dokumenId, false);
}

function mte_ttd_delete_dokumen(int $dokumenId): void
{
    $doc = mte_portal_one('SELECT * FROM mte_ttd_dokumen WHERE id=?', 'i', [$dokumenId]);
    if (!$doc) {
        throw new InvalidArgumentException('Dokumen sudah tidak tersedia.');
    }
    mte_portal_exec('DELETE FROM mte_ttd_dokumen WHERE id=?', 'i', [$dokumenId]);
    if (!empty($doc['file_master_simpan']) && is_file(mte_ttd_master_path((string) $doc['file_master_simpan']))) {
        @unlink(mte_ttd_master_path((string) $doc['file_master_simpan']));
    }
    if (!empty($doc['file_final_simpan']) && is_file(mte_ttd_final_path((string) $doc['file_final_simpan']))) {
        @unlink(mte_ttd_final_path((string) $doc['file_final_simpan']));
    }
}

function mte_ttd_stream_pdf(string $filePath, string $downloadName, bool $inline = true): void
{
    if (!is_file($filePath) || !is_readable($filePath)) {
        http_response_code(404);
        exit('Berkas PDF tidak ditemukan.');
    }
    $disp = $inline ? 'inline' : 'attachment';
    $safeAscii = preg_replace('/[^A-Za-z0-9._-]+/', '_', $downloadName) ?: 'dokumen.pdf';
    header('Content-Type: application/pdf');
    header('X-Content-Type-Options: nosniff');
    header('Content-Disposition: ' . $disp . '; filename="' . $safeAscii . '"; filename*=UTF-8\'\'' . rawurlencode($downloadName));
    header('Content-Length: ' . filesize($filePath));
    readfile($filePath);
    exit;
}

function mte_ttd_format_bytes(int $bytes): string
{
    if ($bytes >= 1048576) {
        return number_format($bytes / 1048576, 2, ',', '.') . ' MB';
    }
    if ($bytes >= 1024) {
        return number_format($bytes / 1024, 1, ',', '.') . ' KB';
    }
    return $bytes . ' B';
}

/* ============================================================================
 * GOOGLE IDENTITY SERVICES (GMAIL / EMAIL UNSOED) & EMAIL NOTIFICATION
 * ============================================================================ */

function mte_ttd_google_client_id(): string
{
    $custom = trim(mte_ttd_get_setting('google_client_id', ''));
    if ($custom !== '') {
        return $custom;
    }
    // Default Client ID resmi Portal MTE (sama dengan https://mte.ft.unsoed.ac.id/tesis/)
    return '861149601426-c4f3ohosevp7pk7248in0jsqs9prn4e5.apps.googleusercontent.com';
}

/**
 * Parse extra pengelola admin emails from pengaturan.
 *
 * @return string[]
 */
function mte_ttd_extra_pengelola_emails(): array
{
    $raw = mte_ttd_get_setting('pengelola_emails', '');
    if ($raw === '') {
        return [];
    }
    $parts = preg_split('/[\s,;]+/', strtolower($raw)) ?: [];
    $emails = [];
    foreach ($parts as $p) {
        $p = trim($p);
        if ($p !== '' && filter_var($p, FILTER_VALIDATE_EMAIL) !== false) {
            $emails[$p] = $p;
        }
    }
    return array_values($emails);
}

/**
 * Verify Google Identity Services ID Token (`credential`) via Google OAuth2 tokeninfo over TLS.
 *
 * @return array{email: string, name: string}
 */
function mte_ttd_verify_google_credential(string $credential, string $expectedNonce = ''): array
{
    $credential = trim($credential);
    if ($credential === '' || substr_count($credential, '.') !== 2) {
        throw new InvalidArgumentException('Kredensial Google tidak valid.');
    }
    if (!function_exists('curl_init')) {
        throw new RuntimeException('Ekstensi cURL PHP belum aktif untuk memverifikasi login Google.');
    }

    $caFile = dirname(__DIR__) . '/kelola-komisi/includes/cacert.pem';
    $url = 'https://oauth2.googleapis.com/tokeninfo?id_token=' . rawurlencode($credential);
    $ch = curl_init($url);
    $opts = [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 12,
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_SSL_VERIFYHOST => 2,
    ];
    if (is_file($caFile)) {
        $opts[CURLOPT_CAINFO] = $caFile;
    }
    curl_setopt_array($ch, $opts);
    $resp = curl_exec($ch);
    $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $curlErr = curl_error($ch);
    curl_close($ch);

    if ($resp === false || $httpCode !== 200) {
        error_log('[MTE TTD OAuth] tokeninfo HTTP ' . $httpCode . ' err=' . $curlErr);
        throw new RuntimeException('Verifikasi token Google gagal atau telah kedaluwarsa. Silakan ulangi masuk dengan Google.');
    }

    $payload = json_decode((string) $resp, true);
    if (!is_array($payload)) {
        throw new RuntimeException('Respons verifikasi Google tidak dikenali.');
    }

    $clientId = mte_ttd_google_client_id();
    if (($payload['aud'] ?? '') !== $clientId) {
        throw new InvalidArgumentException('Token Google bukan untuk aplikasi Portal MTE ini.');
    }
    $iss = (string) ($payload['iss'] ?? '');
    if (!in_array($iss, ['accounts.google.com', 'https://accounts.google.com'], true)) {
        throw new InvalidArgumentException('Penerbit token Google tidak valid.');
    }
    if ((int) ($payload['exp'] ?? 0) <= time()) {
        throw new InvalidArgumentException('Sesi login Google telah kedaluwarsa. Silakan klik Masuk lagi.');
    }
    $verified = $payload['email_verified'] ?? false;
    if ($verified !== true && $verified !== 'true') {
        throw new InvalidArgumentException('Alamat email Google belum terverifikasi.');
    }
    if ($expectedNonce !== '' && isset($payload['nonce']) && !hash_equals($expectedNonce, (string) $payload['nonce'])) {
        throw new InvalidArgumentException('Sesi keamanan login berubah. Muat ulang halaman lalu coba lagi.');
    }

    $email = strtolower(trim((string) ($payload['email'] ?? '')));
    if ($email === '' || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
        throw new InvalidArgumentException('Alamat email Google tidak ditemukan.');
    }

    return [
        'email' => $email,
        'name' => trim((string) ($payload['name'] ?? $email)),
    ];
}

/**
 * Authorize a verified email strictly against Portal MTE TTD records.
 * Rejects immediately if email is not registered in active mte_ttd_pejabat or pengelola_emails!
 *
 * @return array{email: string, nama: string, pejabat_rows: array<int, array<string, mixed>>, pejabat_ids: int[], is_pengelola: bool}
 */
function mte_ttd_authorize_email(string $email): array
{
    $email = strtolower(trim($email));
    if ($email === '' || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
        throw new InvalidArgumentException('Alamat email tidak valid.');
    }

    $pejabatRows = mte_portal_rows(
        "SELECT * FROM mte_ttd_pejabat WHERE aktif=1 AND email <> '' AND LOWER(TRIM(email))=? ORDER BY urutan_tampil ASC, id ASC",
        's',
        [$email]
    );
    $extraPengelola = in_array($email, mte_ttd_extra_pengelola_emails(), true);

    if (!$pejabatRows && !$extraPengelola) {
        throw new InvalidArgumentException(
            'Akses ditolak: email ' . $email . ' tidak terdaftar di Portal TTD Digital MTE. Hubungi pengelola Prodi S2 Teknik Elektro.'
        );
    }

    $ids = [];
    $isPengelola = $extraPengelola;
    $nama = $email;
    foreach ($pejabatRows as $idx => $row) {
        $ids[] = (int) $row['id'];
        if ($idx === 0) {
            $nama = (string) $row['nama'];
        }
        if ((int) ($row['is_pengelola'] ?? 0) === 1) {
            $isPengelola = true;
        }
    }
    if (!$pejabatRows && $extraPengelola) {
        $nama = 'Pengelola TTD (' . $email . ')';
    }

    return [
        'email' => $email,
        'nama' => $nama,
        'pejabat_rows' => $pejabatRows,
        'pejabat_ids' => $ids,
        'is_pengelola' => $isPengelola,
    ];
}

/**
 * Return current Google/Email authenticated TTD user, re-validated against DB on every request.
 */
function mte_ttd_current_auth(): ?array
{
    mte_portal_session_start();
    $email = strtolower(trim((string) ($_SESSION['mte_ttd_auth_email'] ?? '')));
    if ($email === '') {
        return null;
    }
    try {
        return mte_ttd_authorize_email($email);
    } catch (Throwable $e) {
        unset($_SESSION['mte_ttd_auth_email']);
        return null;
    }
}

/**
 * Guard for /kelola-ttd/: allows either MTE Portal Admin session OR Google-authenticated Pengelola TTD.
 */
function mte_ttd_require_admin_or_google(): array
{
    $portalAdmin = mte_portal_current_user();
    if ($portalAdmin) {
        return $portalAdmin;
    }

    mte_ttd_bootstrap();
    $googleAuth = mte_ttd_current_auth();
    if ($googleAuth && $googleAuth['is_pengelola']) {
        return [
            'id' => $googleAuth['pejabat_ids'][0] ?? 1,
            'username' => $googleAuth['email'],
            'display_name' => $googleAuth['nama'],
            'password_changed_at' => date('Y-m-d H:i:s'),
            'via_ttd_google' => true,
        ];
    }

    header('Location: ' . mte_portal_url('/ttd/?lanjut=kelola-ttd'));
    exit;
}

/**
 * Send HTML email using the configured SMTP mailer in kelola-komisi/includes/mailer.php.
 *
 * @return array{0: bool, 1: string}
 */
function mte_ttd_send_email(string $toEmail, string $toName, string $subject, string $htmlBody): array
{
    $mailerPath = dirname(__DIR__) . '/kelola-komisi/includes/mailer.php';
    if (!is_file($mailerPath)) {
        return [false, 'Modul mailer SMTP belum tersedia.'];
    }
    require_once $mailerPath;
    if (!function_exists('send_smtp_mail')) {
        return [false, 'Fungsi send_smtp_mail tidak ditemukan.'];
    }
    try {
        $res = send_smtp_mail($toEmail, $toName, $subject, $htmlBody, true);
        return is_array($res) ? [(bool) ($res[0] ?? false), (string) ($res[1] ?? '')] : [(bool) $res, ''];
    } catch (Throwable $e) {
        error_log('[MTE TTD Mail] ' . $e->getMessage());
        return [false, $e->getMessage()];
    }
}

/**
 * Send turn notification email to the currently active signer of $dokumenId (if their email is filled).
 *
 * @return array{sent: bool, email: string, message: string}
 */
function mte_ttd_notify_active_step(int $dokumenId, bool $throwOnEmptyOrFail = false): array
{
    $doc = mte_ttd_get_dokumen($dokumenId);
    if (!$doc || $doc['status'] !== 'menunggu') {
        if ($throwOnEmptyOrFail) {
            throw new InvalidArgumentException('Dokumen tidak sedang dalam status menunggu TTD.');
        }
        return ['sent' => false, 'email' => '', 'message' => 'Dokumen tidak berstatus menunggu.'];
    }

    $activeStep = null;
    foreach ($doc['alur'] as $st) {
        if ($st['status'] === 'aktif') {
            $activeStep = $st;
            break;
        }
    }
    if (!$activeStep) {
        if ($throwOnEmptyOrFail) {
            throw new InvalidArgumentException('Tidak ada tahap aktif pada dokumen ini.');
        }
        return ['sent' => false, 'email' => '', 'message' => 'Tidak ada tahap aktif.'];
    }

    $toEmail = strtolower(trim((string) ($activeStep['pejabat_email'] ?? '')));
    if ($toEmail === '' || filter_var($toEmail, FILTER_VALIDATE_EMAIL) === false) {
        if ($throwOnEmptyOrFail) {
            throw new InvalidArgumentException('Alamat email untuk ' . $activeStep['nama'] . ' belum diisi di menu Master Penandatangan.');
        }
        return ['sent' => false, 'email' => '', 'message' => 'Email penandatangan belum diisi.'];
    }

    $signUrl = mte_ttd_sign_url((string) $activeStep['token_akses']);
    $portalUrl = mte_ttd_public_base_url() . '/ttd/';
    $totalSteps = count($doc['alur']);
    $urutan = (int) $activeStep['urutan'];
    $jenis = (string) $activeStep['jenis'];
    $subject = '[TTD Digital MTE] Permohonan ' . $jenis . ' (Urutan #' . $urutan . '): ' . $doc['judul'];

    $safeNama = mte_ttd_e($activeStep['nama']);
    $safeJabatan = mte_ttd_e($activeStep['jabatan']);
    $safeJudul = mte_ttd_e($doc['judul']);
    $safeKat = mte_ttd_e($doc['kategori']);
    $safeNo = $doc['nomor_dokumen'] !== '' ? mte_ttd_e($doc['nomor_dokumen']) : '—';
    $safeJenis = mte_ttd_e($jenis);
    $safeSignUrl = mte_ttd_e($signUrl);
    $safePortalUrl = mte_ttd_e($portalUrl);

    $html = "<div style=\"font-family:'Plus Jakarta Sans',Inter,'Segoe UI',Arial,sans-serif;max-width:560px;margin:0 auto;border:1px solid #d8e3ec;border-radius:14px;overflow:hidden;background:#ffffff;\">"
        . "<div style=\"background:#123e49;color:#ffffff;padding:20px 24px;\">"
        . "<div style=\"font-size:12px;color:#c5dfdf;letter-spacing:0.4px;\">UNIVERSITAS JENDERAL SOEDIRMAN · FAKULTAS TEKNIK</div>"
        . "<div style=\"font-size:18px;font-weight:700;margin-top:3px;\">Portal TTD Digital · Magister Teknik Elektro</div>"
        . "</div>"
        . "<div style=\"padding:24px;color:#12333c;line-height:1.6;font-size:14px;\">"
        . "<p style=\"margin:0 0 12px;\">Yth. <strong>{$safeNama}</strong>,</p>"
        . "<p style=\"margin:0 0 16px;\">Mohon berkenan memeriksa dan memberikan <strong>{$safeJenis}</strong> secara daring untuk dokumen Program Studi S2 Teknik Elektro berikut:</p>"
        . "<table style=\"width:100%;border-collapse:collapse;background:#f6f9fb;border:1px solid #e1ebf2;border-radius:8px;font-size:13px;margin-bottom:20px;\">"
        . "<tr><td style=\"padding:9px 12px;color:#526973;width:36%;\">Judul Dokumen</td><td style=\"padding:9px 12px;font-weight:700;color:#12333c;\">{$safeJudul}</td></tr>"
        . "<tr><td style=\"padding:9px 12px;color:#526973;border-top:1px solid #e5eef4;\">Kategori</td><td style=\"padding:9px 12px;border-top:1px solid #e5eef4;\">{$safeKat}</td></tr>"
        . "<tr><td style=\"padding:9px 12px;color:#526973;border-top:1px solid #e5eef4;\">Nomor / Keterangan</td><td style=\"padding:9px 12px;border-top:1px solid #e5eef4;\">{$safeNo}</td></tr>"
        . "<tr><td style=\"padding:9px 12px;color:#526973;border-top:1px solid #e5eef4;\">Peran &amp; Urutan</td><td style=\"padding:9px 12px;border-top:1px solid #e5eef4;\"><strong>{$safeJabatan}</strong> (Urutan ke-{$urutan} dari {$totalSteps})</td></tr>"
        . "</table>"
        . "<div style=\"margin:22px 0;text-align:center;\">"
        . "<a href=\"{$safeSignUrl}\" style=\"display:inline-block;background:#123e49;color:#ffffff;text-decoration:none;font-weight:700;font-size:14px;padding:12px 24px;border-radius:8px;\">Buka Dokumen &amp; Berikan {$safeJenis}</a>"
        . "</div>"
        . "<p style=\"margin:0 0 8px;font-size:12px;color:#526973;\">Masuk menggunakan akun Google email Unsoed Anda yang terdaftar (<code>" . mte_ttd_e($toEmail) . "</code>) melalui tombol di atas atau langsung di <a href=\"{$safePortalUrl}\" style=\"color:#123e49;\">{$safePortalUrl}</a>.</p>"
        . "</div>"
        . "</div>";

    [$ok, $msg] = mte_ttd_send_email($toEmail, (string) $activeStep['nama'], $subject, $html);
    if ($ok) {
        mte_portal_exec('UPDATE mte_ttd_alur SET notifikasi_terkirim_pada=NOW() WHERE id=?', 'i', [(int) $activeStep['id']]);
        mte_ttd_log_event($dokumenId, (int) $activeStep['id'], 'Sistem Email', 'kirim_email', 'Notifikasi giliran urutan #' . $urutan . ' dikirim ke ' . $toEmail);
        return ['sent' => true, 'email' => $toEmail, 'message' => 'Email notifikasi berhasil dikirim ke ' . $toEmail];
    }

    if ($throwOnEmptyOrFail) {
        throw new RuntimeException('Gagal mengirim email ke ' . $toEmail . ': ' . $msg);
    }
    return ['sent' => false, 'email' => $toEmail, 'message' => $msg];
}

