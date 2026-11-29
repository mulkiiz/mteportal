<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/auth.php';

$user = require_login();
$pdo = getDB();
$type = $_GET['type'] ?? '';
$id = (int)($_GET['id'] ?? 0);

$relPath = null;
$downloadName = null;

if ($type === 'template') {
    $stmt = $pdo->prepare('SELECT * FROM mte_tesis_form_templates WHERE id = ?');
    $stmt->execute([$id]);
    $row = $stmt->fetch();
    if ($row) {
        $relPath = $row['file_path'];
        $downloadName = $row['nama_file_asli'];
    }
} elseif (in_array($type, ['fnt1', 'bukti'], true)) {
    $stmt = $pdo->prepare('SELECT * FROM mte_tesis_pengajuan WHERE id = ?');
    $stmt->execute([$id]);
    $row = $stmt->fetch();
    if ($row) {
        if ($user['role'] === 'mahasiswa' && (int)$row['mahasiswa_id'] !== (int)$user['id']) {
            http_response_code(403);
            die('Akses ditolak.');
        }
        $relPath = $type === 'fnt1' ? $row['file_fnt1'] : $row['file_bukti_aktif'];
    }
} elseif (in_array($type, ['naskah_semprop', 'form_semprop', 'ba_ttd'], true)) {
    $stmt = $pdo->prepare('SELECT s.*, p.mahasiswa_id FROM mte_tesis_semprop s JOIN mte_tesis_pengajuan p ON p.id = s.pengajuan_id WHERE s.id = ?');
    $stmt->execute([$id]);
    $row = $stmt->fetch();
    if ($row) {
        if ($user['role'] === 'mahasiswa' && (int)$row['mahasiswa_id'] !== (int)$user['id']) {
            http_response_code(403);
            die('Akses ditolak.');
        }
        if ($type === 'naskah_semprop') $relPath = $row['file_naskah'];
        elseif ($type === 'form_semprop') $relPath = $row['file_form_persetujuan'];
        else $relPath = $row['file_ba_ttd'];
    }
} elseif (in_array($type, ['naskah_semhas', 'form_semhas', 'fts5_semhas', 'ba_ttd_semhas'], true)) {
    $stmt = $pdo->prepare('SELECT s.*, p.mahasiswa_id FROM mte_tesis_semhas s JOIN mte_tesis_pengajuan p ON p.id = s.pengajuan_id WHERE s.id = ?');
    $stmt->execute([$id]);
    $row = $stmt->fetch();
    if ($row) {
        if ($user['role'] === 'mahasiswa' && (int)$row['mahasiswa_id'] !== (int)$user['id']) {
            http_response_code(403);
            die('Akses ditolak.');
        }
        if ($type === 'naskah_semhas') $relPath = $row['file_naskah'];
        elseif ($type === 'form_semhas') $relPath = $row['file_form_persetujuan'];
        elseif ($type === 'fts5_semhas') $relPath = $row['file_fts5'];
        else $relPath = $row['file_ba_ttd'];
    }
} elseif (in_array($type, ['naskah_ujian', 'form_ujian', 'step_ujian', 'artikel_ujian', 'publikasi_ujian', 'ba_ttd_ujian'], true)) {
    $stmt = $pdo->prepare('SELECT u.*, p.mahasiswa_id FROM mte_tesis_ujian_akhir u JOIN mte_tesis_pengajuan p ON p.id = u.pengajuan_id WHERE u.id = ?');
    $stmt->execute([$id]);
    $row = $stmt->fetch();
    if ($row) {
        if ($user['role'] === 'mahasiswa' && (int)$row['mahasiswa_id'] !== (int)$user['id']) {
            http_response_code(403);
            die('Akses ditolak.');
        }
        if ($type === 'naskah_ujian') $relPath = $row['file_naskah'];
        elseif ($type === 'form_ujian') $relPath = $row['file_form_persetujuan'];
        elseif ($type === 'step_ujian') $relPath = $row['file_sertifikat_step'];
        elseif ($type === 'artikel_ujian') $relPath = $row['file_artikel_fnt3'];
        elseif ($type === 'publikasi_ujian') $relPath = $row['file_bukti_publikasi'];
        else $relPath = $row['file_ba_ttd'];
    }
}

if (!$relPath) {
    http_response_code(404);
    die('Berkas tidak ditemukan.');
}

$abs = realpath(UPLOAD_BASE_DIR . '/' . $relPath);
$base = realpath(UPLOAD_BASE_DIR);
if (!$abs || !$base || strpos($abs, $base) !== 0 || !is_file($abs)) {
    http_response_code(404);
    die('File tidak ditemukan di server.');
}

$mime = mime_content_type($abs) ?: 'application/octet-stream';
header('Content-Type: ' . $mime);
header('Content-Disposition: inline; filename="' . ($downloadName ?: basename($abs)) . '"');
header('Content-Length: ' . filesize($abs));
readfile($abs);
exit;
