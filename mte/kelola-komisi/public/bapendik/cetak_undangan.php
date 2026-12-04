<?php
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/helpers.php';

$user = require_login();
$tahap = $_GET['tahap'] ?? '';
$id = (int)($_GET['id'] ?? 0);

$configs = [
    'semprop' => [
        'table'        => 'mte_tesis_semprop',
        'form_code'    => 'FTS-1C',
        'judul_acara'  => 'Seminar Proposal Tesis',
        'judul_col'    => 'judul_proposal',
        'tgl_col'      => 'tanggal_seminar',
        'waktu_col'    => 'waktu_seminar',
        'ruang_col'    => 'ruang_seminar',
        'allowed'      => ['BA Terbit - Siap Semprop', 'BA Diunggah - Menunggu Nilai Bapendik', 'Selesai'],
    ],
    'semhas' => [
        'table'        => 'mte_tesis_semhas',
        'form_code'    => 'FTS-2C',
        'judul_acara'  => 'Seminar Hasil Tesis',
        'judul_col'    => 'judul_tesis_akhir',
        'tgl_col'      => 'tanggal_seminar',
        'waktu_col'    => 'waktu_seminar',
        'ruang_col'    => 'ruang_seminar',
        'allowed'      => ['BA Terbit - Siap Semhas', 'BA Diunggah - Menunggu Nilai Bapendik', 'Selesai'],
    ],
    'ujian_akhir' => [
        'table'        => 'mte_tesis_ujian_akhir',
        'form_code'    => 'FTS-3C',
        'judul_acara'  => 'Ujian Akhir (Sidang Tesis)',
        'judul_col'    => 'judul_tesis_final',
        'tgl_col'      => 'tanggal_ujian',
        'waktu_col'    => 'waktu_ujian',
        'ruang_col'    => 'ruang_ujian',
        'allowed'      => ['BA Terbit - Siap Ujian Akhir', 'BA Diunggah - Menunggu Nilai Bapendik', 'Selesai'],
    ],
];

if (!isset($configs[$tahap])) {
    http_response_code(400);
    die('Tahap undangan tidak valid.');
}

$cfg = $configs[$tahap];
$sql = "
    SELECT t.*, p.mahasiswa_id, p.nama, p.nim, p.semester, p.no_hp, p.nomor_spk,
           p.pembimbing_utama_tetap, p.pembimbing_pendamping_tetap, p.pembimbing_eksternal_tetap
    FROM {$cfg['table']} t
    JOIN mte_tesis_pengajuan p ON p.id = t.pengajuan_id
    WHERE t.id = ?
";
$stmt = getDB()->prepare($sql);
$stmt->execute([$id]);
$row = $stmt->fetch();
if (!$row) {
    die('Data undangan tidak ditemukan.');
}

if ($user['role'] === 'mahasiswa') {
    if ((int)$row['mahasiswa_id'] !== (int)$user['id'] || !in_array($row['status'], $cfg['allowed'], true)) {
        http_response_code(403);
        die('Surat undangan belum diterbitkan atau akses ditolak.');
    }
}

$tglAcara = $row[$cfg['tgl_col']] ?? '';
$hariIndo = '';
if ($tglAcara) {
    $hariMap = ['Sunday'=>'Minggu','Monday'=>'Senin','Tuesday'=>'Selasa','Wednesday'=>'Rabu','Thursday'=>'Kamis','Friday'=>'Jumat','Saturday'=>'Sabtu'];
    $hariIndo = $hariMap[date('l', strtotime($tglAcara))] ?? '';
}
$tanggalTampil = ($hariIndo ? $hariIndo . ', ' : '') . tgl_indo($tglAcara);
$waktuTampil   = $row[$cfg['waktu_col']] ?: '-';
$ruangTampil   = $row[$cfg['ruang_col']] ?: '-';
$judulTesis    = $row[$cfg['judul_col']] ?: '-';
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <title><?= e($cfg['form_code']) ?> Surat Undangan <?= e($cfg['judul_acara']) ?> - <?= e($row['nim']) ?></title>
  <style>
    @page { size: A4; margin: 14mm 18mm; }
    * { box-sizing: border-box; }
    body {
      font-family: "Liberation Serif", "Times New Roman", Times, serif;
      font-size: 11pt;
      color: #111;
      margin: 0;
      padding: 0;
      background: #e9ecef;
      line-height: 1.45;
    }
    .no-print {
      max-width: 210mm;
      margin: 12px auto;
      padding: 10px 14px;
      background: #fff;
      border-radius: 6px;
      box-shadow: 0 1px 4px rgba(0,0,0,0.1);
      font-family: sans-serif;
      font-size: 13px;
      display: flex;
      justify-content: space-between;
      align-items: center;
    }
    .no-print button {
      background: #0b2e59;
      color: #fff;
      border: none;
      padding: 8px 16px;
      border-radius: 4px;
      cursor: pointer;
      font-weight: 600;
    }
    .page {
      width: 210mm;
      min-height: 297mm;
      margin: 0 auto 18px auto;
      padding: 14mm 18mm;
      background: #fff;
      box-shadow: 0 2px 10px rgba(0,0,0,0.08);
    }
    .kop-wrap { display: flex; align-items: center; gap: 14px; padding-bottom: 8px; }
    .kop-logo { width: 72px; height: auto; flex-shrink: 0; }
    .kop-text { flex: 1; text-align: center; line-height: 1.25; }
    .kop-text .l1 { font-size: 10.5pt; font-weight: 700; }
    .kop-text .l2 { font-size: 13pt; font-weight: 700; }
    .kop-text .l3 { font-size: 10.5pt; font-weight: 700; }
    .kop-text .l4 { font-size: 10pt; font-weight: 700; }
    .kop-text .l5 { font-size: 8.5pt; font-family: Arial, Helvetica, sans-serif; margin-top: 2px; }

    .double-rule {
      border-top: 2px solid #0b2e59;
      border-bottom: 1px solid #0b2e59;
      height: 4px;
      margin-bottom: 6px;
    }
    .form-code-wrap { text-align: right; margin-bottom: 6px; }
    .form-code {
      display: inline-block;
      border: 1px solid #0b2e59;
      color: #0b2e59;
      font-family: Arial, Helvetica, sans-serif;
      font-weight: 700;
      font-size: 9pt;
      padding: 1px 6px;
    }

    .meta-table { width: 100%; border-collapse: collapse; margin-bottom: 14px; font-size: 10.5pt; }
    .meta-table td { padding: 2px 0; vertical-align: top; }
    .meta-table td.lbl { width: 95px; }
    .meta-table td.sep { width: 14px; text-align: center; }

    .yth-box { margin-bottom: 14px; font-size: 10.5pt; }
    .yth-list { margin: 4px 0 0 18px; padding: 0; }
    .yth-list li { margin-bottom: 2px; }

    .sec-title {
      color: #0b2e59;
      font-weight: 700;
      font-size: 10.5pt;
      margin: 12px 0 6px 0;
    }
    .id-table { width: 100%; border-collapse: collapse; margin: 10px 0 14px 0; }
    .id-table td {
      padding: 5px 4px;
      vertical-align: top;
      border-bottom: 1px dotted #9aa5b1;
      font-size: 10.5pt;
    }
    .id-table td.lbl { width: 165px; font-weight: 600; }
    .id-table td.sep { width: 14px; text-align: center; }

    .ttd-wrap {
      margin-top: 32px;
      width: 280px;
      margin-left: auto;
      text-align: left;
      font-size: 10.5pt;
      line-height: 1.5;
    }
    .ttd-space { height: 62px; }

    @media print {
      body { background: #fff; }
      .no-print { display: none; }
      .page { margin: 0; padding: 0; box-shadow: none; width: auto; min-height: auto; }
    }
  </style>
</head>
<body>

<div class="no-print">
  <span>Pratinjau Cetak Resmi: <strong><?= e($cfg['form_code']) ?> Surat Undangan <?= e($cfg['judul_acara']) ?></strong> &mdash; <?= e($row['nama']) ?></span>
  <button onclick="window.print()">Cetak Surat Undangan (<?= e($cfg['form_code']) ?>)</button>
</div>

<div class="page">
  <div class="kop-wrap">
    <img src="../assets/logo_unsoed.png" alt="Logo Unsoed" class="kop-logo">
    <div class="kop-text">
      <div class="l1">KEMENTERIAN PENDIDIKAN TINGGI, SAINS, DAN TEKNOLOGI</div>
      <div class="l2">UNIVERSITAS JENDERAL SOEDIRMAN</div>
      <div class="l3">FAKULTAS TEKNIK</div>
      <div class="l4">PROGRAM STUDI MAGISTER TEKNIK ELEKTRO</div>
      <div class="l5">FT Unsoed, Jalan Mayor Jenderal Sungkono Km. 05, Kalimanah, Purbalingga, Jawa Tengah 53371<br>Laman: mte.ft.unsoed.ac.id &bull; Email: mte@unsoed.ac.id</div>
    </div>
  </div>
  <div class="double-rule"></div>
  <div class="form-code-wrap"><span class="form-code"><?= e($cfg['form_code']) ?></span></div>

  <table class="meta-table">
    <tr>
      <td class="lbl">Nomor</td>
      <td class="sep">:</td>
      <td><?= e($row['nomor_ba'] ?: '........................................') ?></td>
      <td style="text-align:right;"><?= e(tgl_indo(date('Y-m-d'))) ?></td>
    </tr>
    <tr>
      <td class="lbl">Lampiran</td>
      <td class="sep">:</td>
      <td colspan="2">1 (satu) berkas</td>
    </tr>
    <tr>
      <td class="lbl">Hal</td>
      <td class="sep">:</td>
      <td colspan="2"><strong>Undangan <?= e($cfg['judul_acara']) ?></strong></td>
    </tr>
  </table>

  <div class="yth-box">
    <div>Yth. Tim Penguji <?= e($cfg['judul_acara']) ?>:</div>
    <ol class="yth-list">
      <li><?= e($row['pembimbing_utama_tetap'] ?: '-') ?> (Pembimbing Utama / Ketua)</li>
      <?php if (!empty($row['pembimbing_pendamping_tetap'])): ?>
        <li><?= e($row['pembimbing_pendamping_tetap']) ?> (Pembimbing Pendamping / Anggota)</li>
      <?php endif; ?>
      <?php if (!empty($row['pembimbing_eksternal_tetap'])): ?>
        <li><?= e($row['pembimbing_eksternal_tetap']) ?> (Pembimbing Eksternal / Anggota)</li>
      <?php endif; ?>
      <?php if (!empty($row['penguji_1'])): ?>
        <li><?= e($row['penguji_1']) ?> (Penguji I / Anggota)</li>
      <?php endif; ?>
      <?php if (!empty($row['penguji_2'])): ?>
        <li><?= e($row['penguji_2']) ?> (Penguji II / Anggota)</li>
      <?php endif; ?>
    </ol>
    <div style="margin-top:4px;">di Tempat</div>
  </div>

  <p style="margin:0 0 8px 0; text-align:justify;">
    Dengan hormat,<br>
    Mengharap kehadiran Bapak/Ibu Dosen pada pelaksanaan <strong><?= e($cfg['judul_acara']) ?></strong> mahasiswa Program Studi Magister Teknik Elektro Fakultas Teknik Universitas Jenderal Soedirman yang akan diselenggarakan pada:
  </p>

  <table class="id-table">
    <tr><td class="lbl">Hari / Tanggal</td><td class="sep">:</td><td><?= e($tanggalTampil) ?></td></tr>
    <tr><td class="lbl">Waktu</td><td class="sep">:</td><td><?= e($waktuTampil) ?></td></tr>
    <tr><td class="lbl">Tempat / Ruang</td><td class="sep">:</td><td><?= e($ruangTampil) ?></td></tr>
    <tr><td class="lbl">Nama Mahasiswa</td><td class="sep">:</td><td><?= e($row['nama']) ?> (NIM. <?= e($row['nim']) ?>)</td></tr>
    <tr><td class="lbl">Judul Tesis</td><td class="sep">:</td><td><?= e($judulTesis) ?></td></tr>
  </table>

  <p style="margin:0 0 8px 0; text-align:justify;">
    Demikian undangan ini kami sampaikan. Atas perhatian dan kehadiran Bapak/Ibu, kami ucapkan terima kasih.
  </p>

  <div class="ttd-wrap">
    Purbalingga, <?= e(tgl_indo(date('Y-m-d'))) ?><br>
    Ketua Program Studi Magister Teknik Elektro,
    <div class="ttd-space"></div>
    ( .................................................... )
  </div>
</div>

</body>
</html>
