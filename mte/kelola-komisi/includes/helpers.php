<?php
function e(?string $str): string {
    return htmlspecialchars((string)$str, ENT_QUOTES, 'UTF-8');
}

function set_flash(string $type, string $message): void {
    $_SESSION['flash'] = ['type' => $type, 'message' => $message];
}

function get_flash(): ?array {
    if (!empty($_SESSION['flash'])) {
        $f = $_SESSION['flash'];
        unset($_SESSION['flash']);
        return $f;
    }
    return null;
}

function badge_status(string $status): string {
    switch ($status) {
        case 'Menunggu Verifikasi Bapendik':
            return 'bg-warning text-dark';
        case 'Revisi Berkas':
            return 'bg-danger';
        case 'BA Terbit - Siap Semprop':
        case 'BA Terbit - Siap Semhas':
        case 'BA Terbit - Siap Ujian Akhir':
            return 'bg-primary';
        case 'BA Diunggah - Menunggu Nilai Bapendik':
        case 'Menunggu SPK Bapendik':
            return 'bg-info text-dark';
        case 'SPK Terbit':
        case 'Selesai':
            return 'bg-success';
        default:
            return 'bg-secondary';
    }
}

function ensure_dir(string $relPath): string {
    $abs = UPLOAD_BASE_DIR . '/' . $relPath;
    if (!is_dir($abs)) {
        mkdir($abs, 0755, true);
    }
    return $relPath;
}

function upload_file(array $file, string $relFolder, string $prefix, array $allowedExt, int $maxMB = 15): array {
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        return ['ok' => false, 'error' => 'Gagal mengunggah berkas.'];
    }
    if ($file['size'] > $maxMB * 1024 * 1024) {
        return ['ok' => false, 'error' => "Ukuran berkas maksimal {$maxMB} MB."];
    }
    $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
    if (!in_array($ext, $allowedExt, true)) {
        return ['ok' => false, 'error' => 'Format harus: ' . implode(', ', $allowedExt)];
    }
    ensure_dir($relFolder);
    $filename = $prefix . '_' . date('YmdHis') . '_' . bin2hex(random_bytes(3)) . '.' . $ext;
    $dest = UPLOAD_BASE_DIR . '/' . $relFolder . '/' . $filename;
    if (!move_uploaded_file($file['tmp_name'], $dest)) {
        return ['ok' => false, 'error' => 'Gagal menyimpan file ke server.'];
    }
    return ['ok' => true, 'path' => $relFolder . '/' . $filename, 'orig_name' => $file['name']];
}

function tgl_indo(?string $dateStr): string {
    if (!$dateStr) return '-';
    $bulan = [1=>'Januari','Februari','Maret','April','Mei','Juni','Juli','Agustus','September','Oktober','November','Desember'];
    $ts = strtotime($dateStr);
    if (!$ts) return $dateStr;
    return date('j', $ts) . ' ' . $bulan[(int)date('n', $ts)] . ' ' . date('Y', $ts);
}

function hitung_lama_tesis(?string $tglSpk, ?string $tglUjian, ?string $uaStatus): array {
    if (!$tglSpk) {
        return ['label' => 'Belum ada tanggal SPK', 'selesai' => false, 'db_value' => null];
    }
    $start = new DateTime($tglSpk);
    $selesai = ($uaStatus === 'Selesai' && !empty($tglUjian));
    $end = $selesai ? new DateTime($tglUjian) : new DateTime();
    if ($end < $start) {
        return ['label' => '0 tahun 0 bulan', 'selesai' => $selesai, 'db_value' => '0 tahun 0 bulan'];
    }
    $diff = $start->diff($end);
    $label = $diff->y . ' tahun ' . $diff->m . ' bulan';
    return [
        'label' => $label,
        'selesai' => $selesai,
        'db_value' => $label,
    ];
}

function sync_lama_tesis(PDO $pdo, int $pengajuanId): ?string {
    $stmt = $pdo->prepare("
        SELECT p.tanggal_spk, ua.tanggal_ujian, ua.status AS ua_status
        FROM mte_tesis_pengajuan p
        LEFT JOIN mte_tesis_ujian_akhir ua ON ua.id = (
            SELECT id FROM mte_tesis_ujian_akhir WHERE pengajuan_id = p.id ORDER BY id DESC LIMIT 1
        )
        WHERE p.id = ?
        LIMIT 1
    ");
    $stmt->execute([$pengajuanId]);
    $row = $stmt->fetch();
    if (!$row) {
        return null;
    }
    $durasi = hitung_lama_tesis($row['tanggal_spk'], $row['tanggal_ujian'], $row['ua_status']);
    $pdo->prepare('UPDATE mte_tesis_pengajuan SET lama_tesis = ? WHERE id = ?')
        ->execute([$durasi['db_value'], $pengajuanId]);
    return $durasi['db_value'];
}
