-- =====================================================================
-- RESET modul Hitung-CPL · Portal MTE Unsoed
-- Menghapus SEMUA tabel mte_cpl_* beserta isinya (mahasiswa CPL, nilai komponen,
-- master bobot, kunci CPL, rekap, log). Tabel portal lain TIDAK disentuh.
--
-- Urutan pakai di phpMyAdmin (login root, pilih database portal):
--   1. reset_hitung_cpl.sql   (berkas ini)
--   2. schema.sql
--   3. seed_202520262.sql
-- =====================================================================
SET FOREIGN_KEY_CHECKS = 0;

DROP TABLE IF EXISTS mte_cpl_kunci_log;
DROP TABLE IF EXISTS mte_cpl_kunci;
DROP TABLE IF EXISTS mte_cpl_rekap_prodi;
DROP TABLE IF EXISTS mte_cpl_rekap_mhs;
DROP TABLE IF EXISTS mte_cpl_rekap;
DROP TABLE IF EXISTS mte_cpl_nilai_komponen;
DROP TABLE IF EXISTS mte_cpl_sinkron;
DROP TABLE IF EXISTS mte_cpl_bobot_cpmk;
DROP TABLE IF EXISTS mte_cpl_bobot_versi;
DROP TABLE IF EXISTS mte_cpl_mahasiswa;
DROP TABLE IF EXISTS mte_cpl_mk_cpl;
DROP TABLE IF EXISTS mte_cpl_mk;
DROP TABLE IF EXISTS mte_cpl_cpl;
DROP TABLE IF EXISTS mte_cpl_periode;
DROP TABLE IF EXISTS mte_cpl_pengaturan;

SET FOREIGN_KEY_CHECKS = 1;