# Kelola Tesis & Komisi (Portal Tesis v2) — Magister Teknik Elektro FT Unsoed

Addon administrasi tesis pada **Portal MTE** berbasis **PHP 7.3+ & MySQL/MariaDB (PDO)** dengan **2 peran login** (**Mahasiswa** dan **Bapendik FT / Komisi**), terintegrasi penuh dengan database **`mte_portal`** (`mte_tesis_*`) serta tema antarmuka Portal MTE.

## Struktur Folder `public/`

Seluruh halaman role dipisahkan rapi di dalam `public/`:

- `public/index.php` — Halaman masuk (login 2 lapis + OTP email untuk mahasiswa, login langsung untuk Bapendik) & logout (`?logout=1`).
- `public/assets/` — Aset statis (`logo_unsoed.png`).
- `public/mahasiswa/` — Halaman khusus role **Mahasiswa**:
  - `dashboard.php` — Beranda & unduh template form resmi.
  - `pengajuan.php` — Pengajuan topik/praproposal & cetak SPK.
  - `semprop.php` — Pengajuan Seminar Proposal & unggah BA bertanda tangan.
  - `semhas.php` — Pengajuan Seminar Hasil (`FNT-2`, `FTS-2A`, `FTS-5`) & unggah BA bertanda tangan.
  - `ujian_akhir.php` — Pengajuan Ujian Akhir (`FTS-3A`, Sertifikat STEP, Artikel FNT-3, Bukti Publikasi) & unggah BA bertanda tangan.
  - `lama_tesis.php` — Rekap Berita Acara & durasi penyelesaian tesis.
  - `ubah_sandi.php` — Ubah kata sandi akun mahasiswa (tersedia di menu header).
  - `register.php` — Pendaftaran akun mahasiswa baru.
  - `download.php` — Handler unduhan berkas mahasiswa.
- `public/bapendik/` — Halaman khusus role **Bapendik FT / Komisi**:
  - `dashboard.php` — **Menu Komisi: Plot Dosen** (verifikasi berkas & penetapan pembimbing tanpa input SPK).
  - `spk.php` — **Menu Bapendik: SPK** (input Nomor SPK, Tanggal SPK, & terbitkan SPK).
  - `templates.php` — Manajemen kategori & unggah template form (`PDF`, `DOC`, `DOCX`, `DOTX`, `XLS`, `XLSX`).
  - `semprop.php`, `semhas.php`, `ujian_akhir.php` — Verifikasi, penjadwalan, Nomor BA, & input nilai akhir.
  - `lama_tesis.php` — Rekap seluruh Berita Acara & durasi tesis mahasiswa.
  - `cetak_spk.php`, `cetak_ba_semprop.php`, `cetak_ba_semhas.php`, `cetak_ba_ujian_akhir.php` — Cetak dokumen resmi A4.
  - `download.php` — Handler unduhan berkas Bapendik.

## Fitur & Alur Kerja Utama

1. **Autentikasi 2 Lapis Mahasiswa & Aktivasi Bertahap**
   - Data induk mahasiswa tersimpan di `mte_tesis_mahasiswa` dan terhubung ke `mte_tesis_users` melalui `user_id`.
   - Login mahasiswa menggunakan **kata sandi** (bawaan `'12345678'`, dapat diubah di `mahasiswa/ubah_sandi.php`) dan **kode OTP 6 digit** yang dikirim ke email Unsoed terdaftar melalui SMTP SSL (`config/smtp.php`, `includes/mailer.php`, `includes/cacert.pem`).
   - Akun pada `mte_tesis_users` hanya dibuat/diaktifkan saat mahasiswa benar-benar melakukan login dan verifikasi OTP.
2. **Manajemen Kategori & Template Form (`bapendik/templates.php`, `mahasiswa/dashboard.php`)**
   - Bapendik mengelola kategori pada `mte_tesis_kategori_dokumen` dan mengunggah template resmi (`FNT-1`, `FTS-1A`, `FTS-2A`, `FTS-3A`, `FTS-5`) termasuk format `.dotx`.
3. **Pengajuan Awal, Plot Dosen Komisi, & Penerbitan SPK**
   - Mahasiswa mengisi usulan pembimbing (dimuat dari `mte_portal_content` `section = 'dosen'`) serta mengunggah **Berkas FNT-1 / Praproposal (PDF)** dan **transkrip+KRS terakhir (digabung, PDF)**.
   - **Menu Komisi (`bapendik/dashboard.php`)**: memverifikasi berkas dan menetapkan susunan pembimbing (`Menunggu SPK Bapendik`).
   - **Menu Bapendik (`bapendik/spk.php`)**: menginput **Nomor SPK & Tanggal SPK** hingga berstatus `SPK Terbit` serta menyinkronkan kolom `lama_tesis`.
   - **FTS-4A (SPK)** (termasuk masa berlaku `SPK mulai ... sd akhir ...`) dan **FTS-4B (Logbook 10 baris)** dapat dicetak langsung dari `bapendik/cetak_spk.php`.
4. **Seminar Proposal (`mahasiswa/semprop.php`, `bapendik/semprop.php`, `bapendik/cetak_ba_semprop.php`)**
   - Mahasiswa mengunggah **Proposal sesuai template FNT-2 (PDF)** dan **Usul proposal FTS-1A sudah ttd (PDF)**; Bapendik menjadwalkan & menerbitkan Nomor BA; Mahasiswa mencetak **FTS-1B** dan mengunggah BA bertanda tangan; Bapendik menginput nilai akhir.
5. **Seminar Hasil (`mahasiswa/semhas.php`, `bapendik/semhas.php`, `bapendik/cetak_ba_semhas.php`)**
   - Mahasiswa mengunggah **Laporan sesuai template FNT-2 (PDF)**, **Usul semhas FTS-2A sudah ttd (PDF)**, dan **FTS-5 Pernyataan Integritas & Deklarasi AI (PDF)**; Bapendik menjadwalkan, menerbitkan Nomor BA, dan menginput nilai akhir.
6. **Ujian Akhir (`mahasiswa/ujian_akhir.php`, `bapendik/ujian_akhir.php`, `bapendik/cetak_ba_ujian_akhir.php`)**
   - Mahasiswa mengunggah 4 syarat PDF wajib: **Usul ujian akhir sudah ttd FTS-3A (PDF)**, **Sertifikat STEP (PDF)**, **Artikel ilmiah sesuai FNT-3 (PDF)**, dan **Bukti semua publikasi terbit (PDF)**.
   - Bapendik menjadwalkan, menerbitkan Nomor BA, dan menginput nilai serta kelulusan akhir (sekaligus menyinkronkan `lama_tesis`).
7. **Lama Tesis & Rekap Berita Acara (`lama_tesis.php`)**
   - Menampilkan identitas mahasiswa, tombol cetak/unduh SPK dan Berita Acara (`SPK & Logbook`, `BA Semprop`, `BA Semhas`, `BA Ujian Akhir`), serta durasi penyelesaian tesis yang tersimpan di kolom `mte_tesis_pengajuan.lama_tesis`.

## Struktur Basis Data (`mte_portal`)

File `database/schema.sql` memuat 8 tabel utama:
- `mte_tesis_users` — Akun login aktif (`mahasiswa`, `bapendik`)
- `mte_tesis_mahasiswa` — Data master mahasiswa (terhubung ke `mte_tesis_users.id` via `user_id`)
- `mte_tesis_kategori_dokumen` — Master kategori/tahap dokumen
- `mte_tesis_form_templates` — Daftar file template resmi dari Bapendik
- `mte_tesis_pengajuan` — Pengajuan awal, pembimbing, Nomor/Tanggal SPK, dan `lama_tesis`
- `mte_tesis_semprop` — Data Seminar Proposal dan Nomor BA
- `mte_tesis_semhas` — Data Seminar Hasil, berkas `FTS-5`, dan Nomor BA
- `mte_tesis_ujian_akhir` — Data Ujian Akhir (FTS-3A, STEP, Artikel FNT-3, Bukti Publikasi) dan Nomor BA

*(Juga membaca daftar dosen aktif dari tabel `mte_portal_content` dengan `section = 'dosen'`.)*

## Cara Instalasi

1. Letakkan folder addon di `C:\xampp\htdocs\mte\kelola-komisi\`.
2. Pastikan folder `uploads/` memiliki izin tulis (*writable*).
3. Impor `database/schema.sql` ke database `mte_portal` melalui phpMyAdmin/MySQL.
4. Sesuaikan kredensial database pada `config/database.php` dan kredensial SMTP pada `config/smtp.php`.
5. Buka `http://localhost/mte/kelola-komisi/` (otomatis diarahkan ke `public/index.php`).

## Akun Demo (sesuai `schema.sql`)

| Peran | Email | Keterangan |
| :--- | :--- | :--- |
| Mahasiswa | `aa@mhs` | Andi Pratama (`H2A025001`) |
| Bapendik FT / Komisi | `bb@unsoed` | Komisi MTE / Bapendik FT |
