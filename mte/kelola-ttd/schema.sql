CREATE TABLE IF NOT EXISTS mte_ttd_pengaturan (
    kunci VARCHAR(80) NOT NULL PRIMARY KEY,
    nilai TEXT NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS mte_ttd_pejabat (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    personel_st_id INT UNSIGNED NULL,
    nama VARCHAR(200) NOT NULL,
    nip VARCHAR(40) NOT NULL DEFAULT '',
    jabatan_default VARCHAR(200) NOT NULL DEFAULT 'Dosen Pengampu',
    unit VARCHAR(160) NOT NULL DEFAULT 'Prodi S2 Teknik Elektro',
    email VARCHAR(160) NOT NULL DEFAULT '',
    no_wa VARCHAR(40) NOT NULL DEFAULT '',
    password_hash VARCHAR(255) NULL DEFAULT NULL,
    pin_hash VARCHAR(255) NULL,
    is_pengelola TINYINT(1) NOT NULL DEFAULT 0,
    urutan_tampil INT UNSIGNED NOT NULL DEFAULT 100,
    aktif TINYINT(1) NOT NULL DEFAULT 1,
    dibuat_pada TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    diperbarui_pada TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_mte_ttd_pejabat_aktif (aktif, urutan_tampil, nama),
    INDEX idx_mte_ttd_pejabat_nip (nip)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS mte_ttd_dokumen (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    kode_verifikasi VARCHAR(32) NOT NULL UNIQUE,
    nomor_dokumen VARCHAR(255) NOT NULL DEFAULT '',
    judul VARCHAR(255) NOT NULL,
    kategori VARCHAR(60) NOT NULL DEFAULT 'RPS',
    keterangan TEXT NOT NULL,
    file_master_asli VARCHAR(255) NOT NULL,
    file_master_simpan VARCHAR(120) NOT NULL,
    ukuran_master INT UNSIGNED NOT NULL DEFAULT 0,
    jumlah_halaman SMALLINT UNSIGNED NOT NULL DEFAULT 1,
    sha256_master CHAR(64) NOT NULL DEFAULT '',
    file_final_asli VARCHAR(255) NOT NULL DEFAULT '',
    file_final_simpan VARCHAR(120) NOT NULL DEFAULT '',
    ukuran_final INT UNSIGNED NOT NULL DEFAULT 0,
    sha256_final CHAR(64) NOT NULL DEFAULT '',
    sumber_final ENUM('belum','otomatis','unggah_manual') NOT NULL DEFAULT 'belum',
    posisi_qr ENUM('kiri_bawah','kanan_bawah','tanpa_qr_halaman') NOT NULL DEFAULT 'kiri_bawah',
    status ENUM('draf','menunggu','revisi','selesai','dibatalkan') NOT NULL DEFAULT 'menunggu',
    urutan_aktif SMALLINT UNSIGNED NOT NULL DEFAULT 1,
    diselesaikan_pada DATETIME NULL,
    dibuat_oleh INT UNSIGNED NULL,
    dibuat_pada TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    diperbarui_pada TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_mte_ttd_dokumen_status (status, dibuat_pada),
    INDEX idx_mte_ttd_dokumen_kategori (kategori)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS mte_ttd_alur (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    dokumen_id INT UNSIGNED NOT NULL,
    pejabat_id INT UNSIGNED NULL,
    urutan SMALLINT UNSIGNED NOT NULL,
    jabatan VARCHAR(200) NOT NULL,
    nama VARCHAR(200) NOT NULL,
    nip VARCHAR(40) NOT NULL DEFAULT '',
    jenis ENUM('Paraf','Tanda Tangan') NOT NULL DEFAULT 'Tanda Tangan',
    token_akses VARCHAR(64) NOT NULL UNIQUE,
    status ENUM('menunggu_giliran','aktif','disetujui','ditolak') NOT NULL DEFAULT 'menunggu_giliran',
    catatan TEXT NOT NULL,
    ip_address VARCHAR(64) NOT NULL DEFAULT '',
    user_agent VARCHAR(255) NOT NULL DEFAULT '',
    disetujui_pada DATETIME NULL,
    notifikasi_terkirim_pada DATETIME NULL,
    UNIQUE KEY uq_mte_ttd_alur_urutan (dokumen_id, urutan),
    INDEX idx_mte_ttd_alur_pejabat (pejabat_id, status),
    CONSTRAINT fk_mte_ttd_alur_dokumen FOREIGN KEY (dokumen_id) REFERENCES mte_ttd_dokumen(id) ON DELETE CASCADE,
    CONSTRAINT fk_mte_ttd_alur_pejabat FOREIGN KEY (pejabat_id) REFERENCES mte_ttd_pejabat(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS mte_ttd_log (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    dokumen_id INT UNSIGNED NOT NULL,
    alur_id INT UNSIGNED NULL,
    aktor VARCHAR(200) NOT NULL,
    aksi VARCHAR(60) NOT NULL,
    detail TEXT NOT NULL,
    ip_address VARCHAR(64) NOT NULL DEFAULT '',
    dibuat_pada TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_mte_ttd_log_dokumen (dokumen_id, id),
    CONSTRAINT fk_mte_ttd_log_dokumen FOREIGN KEY (dokumen_id) REFERENCES mte_ttd_dokumen(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
