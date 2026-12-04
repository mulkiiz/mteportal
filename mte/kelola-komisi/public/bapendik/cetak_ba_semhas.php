<?php
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/helpers.php';

$user = require_login();
$id = (int)($_GET['id'] ?? 0);
$stmt = getDB()->prepare('
    SELECT s.*, p.mahasiswa_id, p.nama, p.nim, p.semester, p.no_hp, p.nomor_spk,
           p.pembimbing_utama_tetap, p.pembimbing_pendamping_tetap
    FROM mte_tesis_semhas s
    JOIN mte_tesis_pengajuan p ON p.id = s.pengajuan_id
    WHERE s.id = ?
');
$stmt->execute([$id]);
$s = $stmt->fetch();
if (!$s) die('Data BA Semhas tidak ditemukan.');

if ($user['role'] === 'mahasiswa') {
    $allowed = ['BA Terbit - Siap Semhas', 'BA Diunggah - Menunggu Nilai Bapendik', 'Selesai'];
    if ((int)$s['mahasiswa_id'] !== (int)$user['id'] || !in_array($s['status'], $allowed, true)) {
        http_response_code(403);
        die('BA Semhas belum diterbitkan atau akses ditolak.');
    }
}

$tahunAkad = $s['tanggal_seminar'] ? date('Y', strtotime($s['tanggal_seminar'])) : date('Y');
$pengujiNonPemb = trim(($s['penguji_1'] ?: '') . (!empty($s['penguji_2']) ? ' / ' . $s['penguji_2'] : ''));

$lembarIndividu = [
    ['kedudukan' => 'Pembimbing Utama', 'nama' => $s['pembimbing_utama_tetap'] ?: ''],
    ['kedudukan' => 'Pembimbing Pendamping', 'nama' => $s['pembimbing_pendamping_tetap'] ?: ''],
    ['kedudukan' => 'Dosen Penguji Nonpembimbing', 'nama' => $pengujiNonPemb],
];
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <title>FTS-2B BA Semhas - <?= e($s['nim']) ?></title>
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
    .form-code-wrap { text-align: right; margin-bottom: 4px; }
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
      margin-bottom: 3px;
    }
    .doc-subtitle {
      text-align: center;
      color: #334155;
      font-size: 10pt;
      margin-bottom: 12px;
    }
    .doc-nomor { text-align: center; font-size: 10pt; margin-bottom: 12px; }
    .doc-nomor span {
      display: inline-block;
      min-width: 240px;
      border-bottom: 1px solid #444;
      padding: 0 8px;
      font-weight: 600;
    }

    .sec-title { color: #0b2e59; font-weight: 700; font-size: 10.5pt; margin: 12px 0 4px 0; }
    .id-table { width: 100%; border-collapse: collapse; margin-bottom: 8px; }
    .id-table td {
      padding: 3.5px 2px;
      vertical-align: top;
      border-bottom: 1px dotted #9aa5b1;
      font-size: 10pt;
    }
    .id-table td.lbl { width: 175px; }
    .id-table td.sep { width: 14px; text-align: center; }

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

    .kep-list { list-style: none; padding-left: 4px; margin: 6px 0 0 0; line-height: 1.7; font-size: 10pt; }
    .cb { display: inline-block; width: 12px; height: 12px; border: 1.2px solid #222; margin-right: 8px; vertical-align: middle; }

    .ttd-wrap {
      margin-top: 22px;
      width: 270px;
      margin-left: auto;
      text-align: center;
      font-size: 10pt;
      line-height: 1.5;
    }
    .ttd-space { height: 55px; }

    @media print {
      body { background: #fff; }
      .no-print { display: none; }
      .page { width: auto; min-height: auto; margin: 0; padding: 0; box-shadow: none; }
    }
  </style>
</head>
<body>

<div class="no-print">
  <span>Pratinjau Cetak Resmi: <strong>FTS-2B Berita Acara Seminar Hasil (4 Halaman)</strong> &mdash; <?= e($s['nama']) ?></span>
  <button onclick="window.print()">Cetak BA Semhas (4 Halaman)</button>
</div>

<!-- ==================== HALAMAN 1: LEMBAR GABUNGAN ==================== -->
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
  <div class="form-code-wrap"><span class="form-code">FTS-2B</span></div>

  <div class="doc-title">BERITA ACARA SEMINAR HASIL TESIS</div>
  <div class="doc-nomor">Nomor: <span><?= e($s['nomor_ba'] ?: '') ?></span></div>

  <div class="sec-title" style="margin-top:4px;">LEMBAR GABUNGAN</div>
  <table class="id-table">
    <tr><td class="lbl">Hari / Tanggal</td><td class="sep">:</td><td><?= e(tgl_indo($s['tanggal_seminar'])) ?></td></tr>
    <tr><td class="lbl">Waktu / Tempat</td><td class="sep">:</td><td><?= e($s['waktu_seminar'] ?: '-') ?> / <?= e($s['ruang_seminar'] ?: '-') ?></td></tr>
  </table>

  <div class="sec-title">A. Identitas Mahasiswa</div>
  <table class="id-table">
    <tr><td class="lbl">Nama Lengkap</td><td class="sep">:</td><td><?= e($s['nama']) ?></td></tr>
    <tr><td class="lbl">NIM</td><td class="sep">:</td><td><?= e($s['nim']) ?></td></tr>
    <tr><td class="lbl">Program Studi</td><td class="sep">:</td><td>Magister Teknik Elektro, Fakultas Teknik, Unsoed</td></tr>
    <tr><td class="lbl">Semester / Tahun Akademik</td><td class="sep">:</td><td>Semester <?= (int)$s['semester'] ?> / <?= e($tahunAkad) ?></td></tr>
    <tr><td class="lbl">Nomor HP</td><td class="sep">:</td><td><?= e($s['no_hp']) ?></td></tr>
    <tr><td class="lbl">Judul Tesis</td><td class="sep">:</td><td><?= e($s['judul_tesis_akhir']) ?></td></tr>
  </table>

  <div class="sec-title" style="margin-bottom:2px;">B. Tim Penguji dan Rekapitulasi Penilaian</div>
  <div style="font-style:italic; font-size:9pt; margin-bottom:5px;">
    Nilai akhir tiap penguji disalin dari Lembar Penilaian masing-masing. Nilai akhir seminar/ujian = rata-rata nilai Tim Penguji.
  </div>
  <table class="grid-table">
    <thead>
      <tr>
        <th style="width:38px;">No.</th>
        <th style="width:200px;">Kedudukan</th>
        <th>Nama</th>
        <th style="width:80px;">CPMK-1</th>
        <th style="width:80px;">CPMK-2</th>
      </tr>
    </thead>
    <tbody>
      <tr>
        <td style="text-align:center;">1</td>
        <td>Pembimbing Utama (Ketua)</td>
        <td><?= e($s['pembimbing_utama_tetap'] ?: '') ?></td>
        <td style="text-align:center;"></td>
        <td style="text-align:center;"></td>
      </tr>
      <tr>
        <td style="text-align:center;">2</td>
        <td>Pembimbing Pendamping (Anggota)</td>
        <td><?= e($s['pembimbing_pendamping_tetap'] ?: '') ?></td>
        <td style="text-align:center;"></td>
        <td style="text-align:center;"></td>
      </tr>
      <tr>
        <td style="text-align:center;">3</td>
        <td>Dosen Penguji Nonpembimbing (Anggota)</td>
        <td><?= e($pengujiNonPemb) ?></td>
        <td style="text-align:center;"></td>
        <td style="text-align:center;"></td>
      </tr>
      <tr>
        <td colspan="3" style="text-align:right; font-weight:700;">Nilai Rata-rata</td>
        <td style="text-align:center; font-weight:700;"></td>
        <td style="text-align:center; font-weight:700;"></td>
      </tr>
    </tbody>
  </table>

  <div class="sec-title">C. Keputusan</div>
  <ul class="kep-list">
    <li><span class="cb"></span> Lulus tanpa revisi.</li>
    <li><span class="cb"></span> Lulus dengan revisi minor, diselesaikan paling lambat 2 (dua) minggu.</li>
    <li><span class="cb"></span> Lulus dengan revisi mayor, diselesaikan paling lambat 3 (tiga) minggu.</li>
    <li><span class="cb"></span> Belum lulus (mengikuti seminar ulang).</li>
  </ul>

  <div class="ttd-wrap">
    Purbalingga, <?= $s['tanggal_seminar'] ? e(tgl_indo($s['tanggal_seminar'])) : '............................ 20....' ?><br>
    Ketua Tim Penguji / Pembimbing Utama,
    <div class="ttd-space"></div>
    ( <?= !empty($s['pembimbing_utama_tetap']) ? e($s['pembimbing_utama_tetap']) : '................................................' ?> )
  </div>
</div>

<!-- ==================== HALAMAN 2: LEMBAR PENILAIAN INDIVIDU — PEMBIMBING UTAMA ==================== -->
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
  <div class="form-code-wrap"><span class="form-code">FTS-2B</span></div>

  <div class="doc-title">BERITA ACARA SEMINAR HASIL TESIS</div>
  <div class="doc-subtitle">Lembar Penilaian Individu &mdash; Pembimbing Utama</div>

  <table class="id-table" style="margin-bottom:14px;">
    <tr><td class="lbl">Nama Mahasiswa</td><td class="sep">:</td><td><?= e($s['nama']) ?></td></tr>
    <tr><td class="lbl">NIM</td><td class="sep">:</td><td><?= e($s['nim']) ?></td></tr>
    <tr><td class="lbl">Judul Tesis</td><td class="sep">:</td><td><?= e($s['judul_tesis_akhir']) ?></td></tr>
    <tr><td class="lbl" style="padding-top:10px;">Nama Penguji</td><td class="sep" style="padding-top:10px;">:</td><td style="padding-top:10px;"><?= e($s['pembimbing_utama_tetap'] ?: '') ?></td></tr>
    <tr><td class="lbl">Kedudukan</td><td class="sep">:</td><td>Pembimbing Utama</td></tr>
  </table>

  <div style="font-style:italic; font-size:9.5pt; margin-bottom:4px;">
    CPL-04: Mampu merancang dan melakukan penelitian ilmiah dengan menganalisis kesenjangan pemanfaatan teknologi elektro di masyarakat.
  </div>
  <div style="font-style:italic; font-size:9.5pt; margin-bottom:6px;">
    CPL-06: Mampu mengkomunikasikan informasi teknis secara efektif, untuk mendorong keterlibatan dan kolaborasi dalam inisiatif pembangunan.
  </div>

  <table class="grid-table">
    <thead>
      <tr>
        <th style="width:36px;">No.</th>
        <th>Kriteria Penilaian</th>
        <th style="width:55px;">Bobot</th>
        <th style="width:85px;">Nilai (0&ndash;100)</th>
        <th style="width:95px;">Nilai Akhir CPMK</th>
        <th style="width:95px;">Nilai Akhir CPMK</th>
      </tr>
    </thead>
    <tbody>
      <tr>
        <td style="text-align:center;">1</td>
        <td>Kualitas Penulisan Naskah (CPL-04, CPMK-1)</td>
        <td style="text-align:center;">35%</td>
        <td></td>
        <td></td>
        <td></td>
      </tr>
      <tr>
        <td style="text-align:center;">2</td>
        <td>Penyajian Data dan Interpretasi (CPL-04, CPMK-1)</td>
        <td style="text-align:center;">45%</td>
        <td></td>
        <td></td>
        <td></td>
      </tr>
      <tr>
        <td style="text-align:center;">3</td>
        <td>Pemaparan Lisan dan Media Visual (CPL-04, CPMK-1)</td>
        <td style="text-align:center;">20%</td>
        <td></td>
        <td></td>
        <td></td>
      </tr>
      <tr>
        <td style="text-align:center;">4</td>
        <td>Argumentasi Ilmiah (CPL-06, CPMK-2)</td>
        <td style="text-align:center;">100%</td>
        <td></td>
        <td></td>
        <td></td>
      </tr>
      <tr>
        <td colspan="4" style="text-align:center; font-weight:700;">Nilai rata-rata CPMK</td>
        <td></td>
        <td></td>
      </tr>
    </tbody>
  </table>

  <div style="font-style:italic; font-size:9pt; margin-top:6px;">
    Rentang: Sangat Baik (80&ndash;100), Baik (70&ndash;79), Cukup/Kurang (&lt;70).
  </div>

  <div class="ttd-wrap">
    Purbalingga, <?= $s['tanggal_seminar'] ? e(tgl_indo($s['tanggal_seminar'])) : '............................ 20....' ?><br>
    Penguji,
    <div class="ttd-space"></div>
    ( <?= !empty($s['pembimbing_utama_tetap']) ? e($s['pembimbing_utama_tetap']) : '................................................' ?> )
  </div>
</div>

<!-- ==================== HALAMAN 3–4: LEMBAR PENILAIAN INDIVIDU — PEMBIMBING PENDAMPING & PENGUJI ==================== -->
<?php
$lembarSisa = [
    ['kedudukan' => 'Pembimbing Pendamping', 'nama' => $s['pembimbing_pendamping_tetap'] ?: ''],
    ['kedudukan' => 'Dosen Penguji Nonpembimbing', 'nama' => $pengujiNonPemb],
];
foreach ($lembarSisa as $lembar): ?>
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
  <div class="form-code-wrap"><span class="form-code">FTS-2B</span></div>

  <div class="doc-title">BERITA ACARA SEMINAR HASIL TESIS</div>
  <div class="doc-subtitle">Lembar Penilaian Individu &mdash; <?= e($lembar['kedudukan']) ?></div>

  <table class="id-table" style="margin-bottom:14px;">
    <tr><td class="lbl">Nama Mahasiswa</td><td class="sep">:</td><td><?= e($s['nama']) ?></td></tr>
    <tr><td class="lbl">NIM</td><td class="sep">:</td><td><?= e($s['nim']) ?></td></tr>
    <tr><td class="lbl">Judul Tesis</td><td class="sep">:</td><td><?= e($s['judul_tesis_akhir']) ?></td></tr>
    <tr><td class="lbl" style="padding-top:10px;">Nama Penguji</td><td class="sep" style="padding-top:10px;">:</td><td style="padding-top:10px;"><?= e($lembar['nama']) ?></td></tr>
    <tr><td class="lbl">Kedudukan</td><td class="sep">:</td><td><?= e($lembar['kedudukan']) ?></td></tr>
  </table>

  <div style="font-style:italic; font-size:9.5pt; margin-bottom:6px;">
    CPL-06: Mampu mengomunikasikan ide, hasil pemikiran, dan informasi teknis secara efektif melalui forum ilmiah.
  </div>

  <table class="grid-table">
    <thead>
      <tr>
        <th style="width:36px;">No.</th>
        <th>Kriteria Penilaian</th>
        <th style="width:65px;">Bobot</th>
        <th style="width:95px;">Nilai (0&ndash;100)</th>
        <th style="width:105px;">Nilai &times; Bobot</th>
      </tr>
    </thead>
    <tbody>
      <tr>
        <td style="text-align:center;">1</td>
        <td>Kualitas Penulisan Naskah</td>
        <td style="text-align:center;">35%</td>
        <td></td>
        <td></td>
      </tr>
      <tr>
        <td style="text-align:center;">2</td>
        <td>Visualisasi Data dan Interpretasi</td>
        <td style="text-align:center;">30%</td>
        <td></td>
        <td></td>
      </tr>
      <tr>
        <td style="text-align:center;">3</td>
        <td>Penyajian Lisan dan Media Visual</td>
        <td style="text-align:center;">20%</td>
        <td></td>
        <td></td>
      </tr>
      <tr>
        <td style="text-align:center;">4</td>
        <td>Argumentasi Ilmiah</td>
        <td style="text-align:center;">15%</td>
        <td></td>
        <td></td>
      </tr>
      <tr>
        <td colspan="2" style="text-align:center; font-weight:700;">Nilai Akhir</td>
        <td style="text-align:center; font-weight:700;">100%</td>
        <td></td>
        <td></td>
      </tr>
    </tbody>
  </table>

  <div style="font-style:italic; font-size:9pt; margin-top:6px;">
    Rentang: Sangat Baik (80&ndash;100), Baik (70&ndash;79), Cukup/Kurang (&lt;70).
  </div>

  <div class="ttd-wrap">
    Purbalingga, <?= $s['tanggal_seminar'] ? e(tgl_indo($s['tanggal_seminar'])) : '............................ 20....' ?><br>
    Penguji,
    <div class="ttd-space"></div>
    ( <?= !empty($lembar['nama']) ? e($lembar['nama']) : '................................................' ?> )
  </div>
</div>
<?php endforeach; ?>

</body>
</html>
