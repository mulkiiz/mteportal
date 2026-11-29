<?php
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/helpers.php';

$user = require_login();
$id = (int)($_GET['id'] ?? 0);
$stmt = getDB()->prepare('SELECT * FROM mte_tesis_pengajuan WHERE id = ?');
$stmt->execute([$id]);
$p = $stmt->fetch();
if (!$p) die('Data SPK tidak ditemukan.');

if ($user['role'] === 'mahasiswa') {
    if ((int)$p['mahasiswa_id'] !== (int)$user['id'] || $p['status'] !== 'SPK Terbit') {
        http_response_code(403);
        die('SPK belum tersedia atau akses ditolak.');
    }
}

$tahunAkad = $p['tanggal_spk'] ? date('Y', strtotime($p['tanggal_spk'])) : date('Y');
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <title>FTS-4A SPK &amp; FTS-4B Logbook - <?= e($p['nim']) ?></title>
  <style>
    @page { size: A4; margin: 14mm 18mm; }
    * { box-sizing: border-box; }
    body {
      font-family: "Liberation Serif", "Times New Roman", Times, serif;
      font-size: 10.5pt;
      color: #111;
      margin: 0;
      padding: 0;
      background: #e9ecef;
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
    .page-break { page-break-before: always; }

    /* Kop Surat */
    .kop-wrap {
      display: flex;
      align-items: center;
      gap: 14px;
      padding-bottom: 8px;
    }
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

    .doc-title {
      text-align: center;
      color: #0b2e59;
      font-weight: 700;
      font-size: 12pt;
      line-height: 1.45;
      margin-bottom: 4px;
    }
    .doc-nomor {
      text-align: center;
      font-size: 10pt;
      margin-bottom: 14px;
    }
    .doc-nomor span {
      display: inline-block;
      min-width: 240px;
      border-bottom: 1px solid #444;
      padding: 0 8px;
      font-weight: 600;
    }
    .sec-title {
      color: #0b2e59;
      font-weight: 700;
      font-size: 10.5pt;
      margin: 12px 0 6px 0;
    }

    /* Tabel Identitas dengan garis titik-titik */
    .id-table { width: 100%; border-collapse: collapse; margin-bottom: 10px; }
    .id-table td {
      padding: 4px 2px;
      vertical-align: top;
      border-bottom: 1px dotted #9aa5b1;
      font-size: 10pt;
    }
    .id-table td.lbl { width: 175px; }
    .id-table td.sep { width: 14px; text-align: center; }

    /* Tabel Pembimbing & Logbook */
    .grid-table { width: 100%; border-collapse: collapse; margin-top: 4px; }
    .grid-table th {
      background: #0b2e59;
      color: #fff;
      font-weight: 700;
      font-size: 9.5pt;
      padding: 6px 8px;
      border: 1px solid #6b7b8c;
      text-align: center;
    }
    .grid-table td {
      border: 1px solid #8a99a8;
      padding: 7px 8px;
      font-size: 10pt;
      vertical-align: middle;
    }
    .grid-table.logbook td {
      height: 46px;
      padding: 6px;
      font-size: 9.5pt;
    }

    .ttd-wrap {
      margin-top: 26px;
      width: 260px;
      margin-left: auto;
      text-align: center;
      font-size: 10pt;
      line-height: 1.5;
    }
    .ttd-space { height: 58px; }

    @media print {
      body { background: #fff; }
      .no-print { display: none; }
      .page {
        width: auto;
        min-height: auto;
        margin: 0;
        padding: 0;
        box-shadow: none;
      }
    }
  </style>
</head>
<body>

<div class="no-print">
  <span>Pratinjau Cetak Resmi: <strong>FTS-4A (SPK) + FTS-4B (Logbook)</strong> &mdash; <?= e($p['nama']) ?> (<?= e($p['nim']) ?>)</span>
  <button onclick="window.print()">Cetak SPK &amp; Logbook (2 Halaman)</button>
</div>

<!-- ==================== HALAMAN 1: FTS-4A (SPK) ==================== -->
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
  <div class="form-code-wrap"><span class="form-code">FTS-4A</span></div>

  <div class="doc-title">
    SURAT PERINTAH KERJA (SPK)<br>
    PEMBIMBING TESIS
  </div>
  <div class="doc-nomor">Nomor: <span><?= e($p['nomor_spk'] ?: '') ?></span></div>

  <p style="text-align:justify; line-height:1.45; margin-bottom:10px;">
    Ketua Jurusan Teknik Elektro, Fakultas Teknik, Universitas Jenderal Soedirman, berdasarkan pertimbangan Komisi Study Akhir, menetapkan tim pembimbing tesis sebagai berikut.
  </p>

  <div class="sec-title">A. Identitas Mahasiswa</div>
  <table class="id-table">
    <tr><td class="lbl">Nama Lengkap</td><td class="sep">:</td><td><?= e($p['nama']) ?></td></tr>
    <tr><td class="lbl">NIM</td><td class="sep">:</td><td><?= e($p['nim']) ?></td></tr>
    <tr><td class="lbl">Program Studi</td><td class="sep">:</td><td>Magister Teknik Elektro</td></tr>
    <tr><td class="lbl">Judul Tesis</td><td class="sep">:</td><td><?= e($p['judul_tesis']) ?></td></tr>
  </table>

  <div class="sec-title">B. Susunan Tim Pembimbing yang Ditetapkan</div>
  <table class="grid-table">
    <thead>
      <tr>
        <th style="width:45px;">No.</th>
        <th style="width:230px;">Kedudukan</th>
        <th>Nama</th>
      </tr>
    </thead>
    <tbody>
      <tr>
        <td style="text-align:center;">1</td>
        <td>Pembimbing Utama</td>
        <td><?= e($p['pembimbing_utama_tetap'] ?: '') ?></td>
      </tr>
      <tr>
        <td style="text-align:center;">2</td>
        <td>Pembimbing Pendamping</td>
        <td><?= e($p['pembimbing_pendamping_tetap'] ?: '') ?></td>
      </tr>
      <tr>
        <td style="text-align:center;">3</td>
        <td>Pembimbing Eksternal (bila ada)</td>
        <td><?= e($p['pembimbing_eksternal_tetap'] ?: '') ?></td>
      </tr>
    </tbody>
  </table>

  <div class="sec-title">C. Ketentuan</div>
  <p style="margin-top:4px; margin-bottom:2px;">Penetapan ini berlaku 1 tahun, sejak tanggal ditetapkan.</p>
  <?php
    $spkMulai = !empty($p['tanggal_spk']) ? tgl_indo($p['tanggal_spk']) : '....................';
    $spkAkhir = !empty($p['tanggal_spk']) ? tgl_indo(date('Y-m-d', strtotime($p['tanggal_spk'] . ' +1 year'))) : '....................';
  ?>
  <p style="margin-top:0;">SPK mulai: <?= e($spkMulai) ?> sd akhir: <?= e($spkAkhir) ?></p>

  <div class="ttd-wrap">
    Ditetapkan di Purbalingga<br>
    Pada tanggal <?= $p['tanggal_spk'] ? e(tgl_indo($p['tanggal_spk'])) : '........................................, ............' ?><br>
    Ketua Jurusan Teknik Elektro,
    <div class="ttd-space"></div>
    ( .................................................... )
  </div>
</div>

<!-- ==================== HALAMAN 2: FTS-4B (LOGBOOK) ==================== -->
<div class="page page-break">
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
  <div class="form-code-wrap"><span class="form-code">FTS-4B</span></div>

  <div class="doc-title" style="margin-bottom:10px;">
    LEMBAR BIMBINGAN TESIS (LOGBOOK)
  </div>

  <div class="sec-title">A. Identitas Mahasiswa</div>
  <table class="id-table">
    <tr><td class="lbl">Nama Lengkap</td><td class="sep">:</td><td><?= e($p['nama']) ?></td></tr>
    <tr><td class="lbl">NIM</td><td class="sep">:</td><td><?= e($p['nim']) ?></td></tr>
    <tr><td class="lbl">Program Studi</td><td class="sep">:</td><td>Magister Teknik Elektro</td></tr>
    <tr><td class="lbl">Semester / Tahun Akademik</td><td class="sep">:</td><td>Semester <?= (int)$p['semester'] ?> / <?= e($tahunAkad) ?></td></tr>
    <tr><td class="lbl">Nomor HP</td><td class="sep">:</td><td><?= e($p['no_hp']) ?></td></tr>
    <tr><td class="lbl">Pembimbing Utama</td><td class="sep">:</td><td><?= e($p['pembimbing_utama_tetap'] ?: '') ?></td></tr>
    <tr><td class="lbl">Pembimbing Pendamping</td><td class="sep">:</td><td><?= e($p['pembimbing_pendamping_tetap'] ?: '') ?></td></tr>
    <tr><td class="lbl">Judul Tesis</td><td class="sep">:</td><td><?= e($p['judul_tesis']) ?></td></tr>
  </table>

  <div class="sec-title">B. Catatan Kegiatan Bimbingan</div>

  <table class="grid-table logbook">
    <thead>
      <tr>
        <th style="width:34px;">No.</th>
        <th style="width:105px;">Hari / Tanggal</th>
        <th>Materi Bimbingan</th>
        <th style="width:155px;">Catatan Pembimbing</th>
        <th style="width:62px;">Paraf</th>
      </tr>
    </thead>
    <tbody>
      <?php for ($i = 1; $i <= 10; $i++): ?>
        <tr>
          <td style="text-align:center;"><?= $i ?></td>
          <td></td>
          <td></td>
          <td></td>
          <td></td>
        </tr>
      <?php endfor; ?>
    </tbody>
  </table>
</div>

</body>
</html>
