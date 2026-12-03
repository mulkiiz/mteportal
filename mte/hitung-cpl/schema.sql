-- =====================================================================
-- Modul Hitung-CPL · Portal MTE Unsoed
-- Skema tabel (MariaDB 10.4+ / MySQL 5.7+), awalan mte_cpl_
-- 12 tabel. Jalankan sebagai root lewat phpMyAdmin pada database portal (mte_portal),
-- lalu jalankan seed_202520262.sql untuk master kurikulum + 7 mahasiswa.
-- Aman dijalankan ulang (CREATE TABLE IF NOT EXISTS).
-- =====================================================================

-- Pengaturan modul (ambang CPL, target prodi, dsb.)
CREATE TABLE IF NOT EXISTS mte_cpl_pengaturan (
    kunci VARCHAR(60) NOT NULL PRIMARY KEY,
    nilai VARCHAR(255) NOT NULL,
    keterangan VARCHAR(255) NOT NULL DEFAULT '',
    diperbarui_pada TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Periode akademik dengan kode SIA, mis. 202520261 (2025/2026 Ganjil), 202520262 (Genap).
-- status 'ditutup' = nilai periode itu sudah final di SIA: sinkron tidak mengubahnya dan bobot yang berlaku tidak dapat direvisi.
CREATE TABLE IF NOT EXISTS mte_cpl_periode (
    kode_ta CHAR(9) NOT NULL PRIMARY KEY,
    label VARCHAR(40) NOT NULL,
    tahun_awal SMALLINT UNSIGNED NOT NULL,
    semester ENUM('ganjil','genap','antara') NOT NULL,
    status ENUM('terbuka','ditutup') NOT NULL DEFAULT 'terbuka',
    jadwal_tutup DATE NULL,
    ditutup_pada DATETIME NULL,
    ditutup_oleh VARCHAR(80) NULL,
    catatan VARCHAR(500) NULL,
    dibuat_pada TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Master CPL prodi
CREATE TABLE IF NOT EXISTS mte_cpl_cpl (
    kode_cpl VARCHAR(10) NOT NULL PRIMARY KEY,
    urutan TINYINT UNSIGNED NOT NULL,
    fokus VARCHAR(160) NOT NULL,
    rumusan TEXT NOT NULL,
    aktif TINYINT(1) NOT NULL DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Master mata kuliah kurikulum
CREATE TABLE IF NOT EXISTS mte_cpl_mk (
    kode_mk VARCHAR(20) NOT NULL PRIMARY KEY,
    nama VARCHAR(160) NOT NULL,
    sks TINYINT UNSIGNED NOT NULL,
    semester_kurikulum TINYINT UNSIGNED NOT NULL,
    jenis ENUM('wajib','pilihan') NOT NULL DEFAULT 'wajib',
    peminatan VARCHAR(10) NULL,
    bahan_kajian VARCHAR(10) NOT NULL DEFAULT '',
    aktif TINYINT(1) NOT NULL DEFAULT 1,
    diperbarui_pada TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Pemetaan MK → CPL kurikulum (Tabel 5.1). Revisi bobot hanya mengubah porsi/jumlah CPMK,
-- CPL setiap CPMK harus salah satu CPL milik MK tersebut.
CREATE TABLE IF NOT EXISTS mte_cpl_mk_cpl (
    kode_mk VARCHAR(20) NOT NULL,
    kode_cpl VARCHAR(10) NOT NULL,
    PRIMARY KEY (kode_mk, kode_cpl),
    CONSTRAINT fk_mte_cpl_mkcpl_mk FOREIGN KEY (kode_mk) REFERENCES mte_cpl_mk (kode_mk) ON UPDATE CASCADE ON DELETE CASCADE,
    CONSTRAINT fk_mte_cpl_mkcpl_cpl FOREIGN KEY (kode_cpl) REFERENCES mte_cpl_cpl (kode_cpl) ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Master bobot CPMK→CPL, berversi per periode.
-- pencocokan: 'nomor' = komponen SIA dicocokkan dengan nomor CPMK di labelnya (CPMK/Sub CPMK 02 → CPMK-2);
--             'urutan' = komponen ke-i di SIA = CPMK-i (dipakai bila label SIA tidak memuat nomor unik, mis. Etika 7 CPMK).
-- Satu versi berlaku sejak "berlaku_mulai" sampai ada versi lebih baru untuk MK yang sama.
-- Revisi tidak menimpa versi lama: nilai periode lama tetap dihitung dengan bobot periodenya.
CREATE TABLE IF NOT EXISTS mte_cpl_bobot_versi (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    kode_mk VARCHAR(20) NOT NULL,
    berlaku_mulai CHAR(9) NOT NULL,
    total_pertemuan DECIMAL(5,2) NOT NULL DEFAULT 16.00,
    pencocokan ENUM('nomor','urutan') NOT NULL DEFAULT 'nomor',
    dasar_dokumen VARCHAR(255) NOT NULL DEFAULT '',
    alasan_revisi VARCHAR(500) NOT NULL DEFAULT '',
    dicatat_oleh VARCHAR(80) NOT NULL DEFAULT '',
    dicatat_pada TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uk_mte_cpl_versi (kode_mk, berlaku_mulai),
    CONSTRAINT fk_mte_cpl_versi_mk FOREIGN KEY (kode_mk) REFERENCES mte_cpl_mk (kode_mk) ON UPDATE CASCADE,
    CONSTRAINT fk_mte_cpl_versi_ta FOREIGN KEY (berlaku_mulai) REFERENCES mte_cpl_periode (kode_ta) ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Rincian bobot per CPMK dalam satu versi. Bobot = pertemuan / Σ pertemuan versi.
CREATE TABLE IF NOT EXISTS mte_cpl_bobot_cpmk (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    versi_id INT UNSIGNED NOT NULL,
    no_cpmk TINYINT UNSIGNED NOT NULL,
    kode_cpl VARCHAR(10) NOT NULL,
    pertemuan DECIMAL(6,3) NOT NULL,
    UNIQUE KEY uk_mte_cpl_bobot (versi_id, no_cpmk),
    CONSTRAINT fk_mte_cpl_bobot_versi FOREIGN KEY (versi_id) REFERENCES mte_cpl_bobot_versi (id) ON DELETE CASCADE,
    CONSTRAINT fk_mte_cpl_bobot_cpl FOREIGN KEY (kode_cpl) REFERENCES mte_cpl_cpl (kode_cpl) ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Mahasiswa (diisi API SIA; NIM sebagai kunci sinkronisasi)
CREATE TABLE IF NOT EXISTS mte_cpl_mahasiswa (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    nim VARCHAR(20) NOT NULL,
    nama VARCHAR(150) NOT NULL,
    angkatan SMALLINT UNSIGNED NULL,
    ta_masuk CHAR(9) NULL,
    peminatan VARCHAR(10) NULL,
    status ENUM('aktif','cuti','lulus','keluar') NOT NULL DEFAULT 'aktif',
    tanggal_lulus DATE NULL,
    email VARCHAR(150) NULL,
    nim_sementara TINYINT(1) NOT NULL DEFAULT 0,
    sumber ENUM('sia','manual') NOT NULL DEFAULT 'sia',
    sinkron_terakhir DATETIME NULL,
    dibuat_pada TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    diperbarui_pada TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uk_mte_cpl_nim (nim),
    KEY idx_mte_cpl_mhs_angkatan (angkatan)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Log setiap sinkronisasi / impor
CREATE TABLE IF NOT EXISTS mte_cpl_sinkron (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    sumber VARCHAR(40) NOT NULL,
    kode_ta CHAR(9) NULL,
    mulai DATETIME NOT NULL,
    selesai DATETIME NULL,
    status ENUM('berjalan','berhasil','sebagian','gagal') NOT NULL DEFAULT 'berjalan',
    jumlah_mhs INT UNSIGNED NOT NULL DEFAULT 0,
    jumlah_baris INT UNSIGNED NOT NULL DEFAULT 0,
    catatan TEXT NULL,
    dijalankan_oleh VARCHAR(80) NOT NULL DEFAULT ''
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Nilai komponen persis seperti di SIA (Kartu Studi Mahasiswa → Daftar Komponen Nilai).
-- Satu CPMK boleh punya beberapa komponen (mis. Etika Profesi); nilai CPMK = rerata
-- komponen berbobot prosentase SIA. Bobot ke CPL tetap dari master bobot.
CREATE TABLE IF NOT EXISTS mte_cpl_nilai_komponen (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    mahasiswa_id INT UNSIGNED NOT NULL,
    kode_ta CHAR(9) NOT NULL,
    kode_mk VARCHAR(20) NOT NULL,
    nama_mk VARCHAR(160) NOT NULL DEFAULT '',
    pengampu VARCHAR(150) NOT NULL DEFAULT '',
    urutan SMALLINT UNSIGNED NOT NULL,
    komponen VARCHAR(120) NOT NULL,
    no_cpmk TINYINT UNSIGNED NULL,
    nilai DECIMAL(6,2) NULL,
    prosentase DECIMAL(7,3) NULL,
    sia_ref VARCHAR(64) NULL,
    sinkron_id INT UNSIGNED NULL,
    nilai_awal DECIMAL(6,2) NULL,
    remedial_pada DATETIME NULL,
    remedial_oleh VARCHAR(80) NULL,
    remedial_alasan VARCHAR(500) NULL,
    diperbarui_pada TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uk_mte_cpl_komponen (mahasiswa_id, kode_ta, kode_mk, urutan),
    KEY idx_mte_cpl_komponen_ta (kode_ta),
    KEY idx_mte_cpl_komponen_mk (kode_mk),
    CONSTRAINT fk_mte_cpl_komponen_mhs FOREIGN KEY (mahasiswa_id) REFERENCES mte_cpl_mahasiswa (id) ON DELETE CASCADE,
    CONSTRAINT fk_mte_cpl_komponen_ta FOREIGN KEY (kode_ta) REFERENCES mte_cpl_periode (kode_ta) ON UPDATE CASCADE,
    CONSTRAINT fk_mte_cpl_komponen_sinkron FOREIGN KEY (sinkron_id) REFERENCES mte_cpl_sinkron (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Peningkatan dari skema versi awal (aman dijalankan ulang, MariaDB 10.0.2+)
ALTER TABLE mte_cpl_periode
    ADD COLUMN IF NOT EXISTS status ENUM('terbuka','ditutup') NOT NULL DEFAULT 'terbuka' AFTER semester,
    ADD COLUMN IF NOT EXISTS jadwal_tutup DATE NULL AFTER status,
    ADD COLUMN IF NOT EXISTS ditutup_pada DATETIME NULL AFTER jadwal_tutup,
    ADD COLUMN IF NOT EXISTS ditutup_oleh VARCHAR(80) NULL AFTER ditutup_pada,
    ADD COLUMN IF NOT EXISTS catatan VARCHAR(500) NULL AFTER ditutup_oleh;
ALTER TABLE mte_cpl_bobot_versi
    ADD COLUMN IF NOT EXISTS pencocokan ENUM('nomor','urutan') NOT NULL DEFAULT 'nomor' AFTER total_pertemuan;
ALTER TABLE mte_cpl_nilai_komponen
    ADD COLUMN IF NOT EXISTS nilai_awal DECIMAL(6,2) NULL AFTER sinkron_id,
    ADD COLUMN IF NOT EXISTS remedial_pada DATETIME NULL AFTER nilai_awal,
    ADD COLUMN IF NOT EXISTS remedial_oleh VARCHAR(80) NULL AFTER remedial_pada,
    ADD COLUMN IF NOT EXISTS remedial_alasan VARCHAR(500) NULL AFTER remedial_oleh;

-- Kunci CPL final per mahasiswa. Nilai terkunci tidak berubah oleh revisi bobot,
-- sinkron ulang SIA, atau perubahan ambang; perubahan data hanya ditandai.
-- Perubahan nilai CPL terkunci hanya lewat remedial (sebelum yudisium), tercatat di mte_cpl_kunci_log.
CREATE TABLE IF NOT EXISTS mte_cpl_kunci (
    mahasiswa_id INT UNSIGNED NOT NULL,
    kode_cpl VARCHAR(10) NOT NULL,
    kondisi ENUM('terkunci','dibuka') NOT NULL DEFAULT 'terkunci',
    nilai DECIMAL(8,4) NOT NULL,
    cakupan_persen DECIMAL(6,2) NOT NULL,
    status ENUM('tercapai','belum') NOT NULL,
    ambang DECIMAL(5,2) NOT NULL,
    basis TEXT NOT NULL,
    basis_hash CHAR(40) NOT NULL,
    cara ENUM('otomatis','manual','lulus','remedial') NOT NULL DEFAULT 'otomatis',
    dikunci_oleh VARCHAR(80) NOT NULL DEFAULT '',
    dikunci_pada DATETIME NOT NULL,
    dibuka_oleh VARCHAR(80) NULL,
    dibuka_pada DATETIME NULL,
    alasan_buka VARCHAR(500) NULL,
    PRIMARY KEY (mahasiswa_id, kode_cpl),
    CONSTRAINT fk_mte_cpl_kunci_mhs FOREIGN KEY (mahasiswa_id) REFERENCES mte_cpl_mahasiswa (id) ON DELETE CASCADE,
    CONSTRAINT fk_mte_cpl_kunci_cpl FOREIGN KEY (kode_cpl) REFERENCES mte_cpl_cpl (kode_cpl) ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS mte_cpl_kunci_log (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    mahasiswa_id INT UNSIGNED NOT NULL,
    kode_cpl VARCHAR(10) NOT NULL,
    aksi ENUM('kunci','buka','kunci_ulang','remedial') NOT NULL,
    nilai DECIMAL(8,4) NULL,
    alasan VARCHAR(500) NULL,
    oleh VARCHAR(80) NOT NULL DEFAULT '',
    waktu TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_mte_cpl_kuncilog_mhs (mahasiswa_id),
    CONSTRAINT fk_mte_cpl_kuncilog_mhs FOREIGN KEY (mahasiswa_id) REFERENCES mte_cpl_mahasiswa (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE mte_cpl_kunci MODIFY cara ENUM('otomatis','manual','lulus','remedial') NOT NULL DEFAULT 'otomatis';
ALTER TABLE mte_cpl_kunci_log MODIFY aksi ENUM('kunci','buka','kunci_ulang','remedial') NOT NULL;

-- Penanda versi struktur tabel (dibaca modul; mencegah pembaruan otomatis berulang setelah impor manual).
INSERT INTO mte_cpl_pengaturan (kunci, nilai, keterangan) VALUES ('versi_skema', '3', 'Versi struktur tabel modul (diisi otomatis)')
    ON DUPLICATE KEY UPDATE nilai = VALUES(nilai);

-- Fitur rekap beku sudah dihapus: buang tabel lamanya bila masih ada.
SET FOREIGN_KEY_CHECKS = 0;
DROP TABLE IF EXISTS mte_cpl_rekap_prodi;
DROP TABLE IF EXISTS mte_cpl_rekap_mhs;
DROP TABLE IF EXISTS mte_cpl_rekap;
SET FOREIGN_KEY_CHECKS = 1;

-- ---------------------------------------------------------------------
-- Hosting produksi (cPanel): akun aplikasi tidak punya hak DDL.
-- Setelah tabel dibuat oleh root, beri hak DML ke akun aplikasi:
-- (sesuaikan nama database & akun, lalu hapus tanda komentar)
-- GRANT SELECT, INSERT, UPDATE, DELETE ON mte_portal.mte_cpl_pengaturan     TO 'mte_portal_app'@'localhost';
-- GRANT SELECT, INSERT, UPDATE, DELETE ON mte_portal.mte_cpl_periode        TO 'mte_portal_app'@'localhost';
-- GRANT SELECT, INSERT, UPDATE, DELETE ON mte_portal.mte_cpl_cpl            TO 'mte_portal_app'@'localhost';
-- GRANT SELECT, INSERT, UPDATE, DELETE ON mte_portal.mte_cpl_mk             TO 'mte_portal_app'@'localhost';
-- GRANT SELECT, INSERT, UPDATE, DELETE ON mte_portal.mte_cpl_mk_cpl         TO 'mte_portal_app'@'localhost';
-- GRANT SELECT, INSERT, UPDATE, DELETE ON mte_portal.mte_cpl_bobot_versi    TO 'mte_portal_app'@'localhost';
-- GRANT SELECT, INSERT, UPDATE, DELETE ON mte_portal.mte_cpl_bobot_cpmk     TO 'mte_portal_app'@'localhost';
-- GRANT SELECT, INSERT, UPDATE, DELETE ON mte_portal.mte_cpl_mahasiswa      TO 'mte_portal_app'@'localhost';
-- GRANT SELECT, INSERT, UPDATE, DELETE ON mte_portal.mte_cpl_sinkron        TO 'mte_portal_app'@'localhost';
-- GRANT SELECT, INSERT, UPDATE, DELETE ON mte_portal.mte_cpl_nilai_komponen TO 'mte_portal_app'@'localhost';
-- GRANT SELECT, INSERT, UPDATE, DELETE ON mte_portal.mte_cpl_kunci          TO 'mte_portal_app'@'localhost';
-- GRANT SELECT, INSERT, UPDATE, DELETE ON mte_portal.mte_cpl_kunci_log      TO 'mte_portal_app'@'localhost';
