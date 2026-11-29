-- phpMyAdmin SQL Dump
-- version 5.0.4
-- https://www.phpmyadmin.net/
--
-- Host: 127.0.0.1
-- Generation Time: Nov 28, 2026 at 04:15 PM
-- Server version: 10.4.16-MariaDB
-- PHP Version: 7.3.24

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+00:00";


/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;

--
-- Database: `portal_tesis_v2`
--
-- Integrated into mte_portal
CREATE DATABASE IF NOT EXISTS `mte_portal` DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE `mte_portal`;

-- --------------------------------------------------------

--
-- Table structure for table `mte_tesis_form_templates`
--

CREATE TABLE `mte_tesis_form_templates` (
  `id` int(11) NOT NULL,
  `kategori` varchar(120) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'Pengajuan Awal / FNT-1',
  `judul` varchar(180) COLLATE utf8mb4_unicode_ci NOT NULL,
  `keterangan` text COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `file_path` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `nama_file_asli` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `diunggah_oleh` int(11) NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `mte_tesis_form_templates`
--

INSERT INTO `mte_tesis_form_templates` (`id`, `kategori`, `judul`, `keterangan`, `file_path`, `nama_file_asli`, `diunggah_oleh`, `created_at`) VALUES
(1, 'Pengajuan Awal (FNT-1)', 'FNT-1', 'untuk praproposal', 'templates/TPL_20261128161222_221efb.docx', 'miz_FNT-1_Praproposal Tesis.docx', 2, '2026-11-28 15:12:22'),
(2, 'Seminar Proposal (FTS-1A)', 'FTS-1A', 'untuk usul semprop', 'templates/TPL_20261128161248_a99490.docx', 'miz_FTS-1A_Persetujuan_Pendaftaran_Seminar_Proposal.docx', 2, '2026-11-28 15:12:48'),
(3, 'Seminar Hasil (FTS-2A)', 'FTS-2A', 'untuk usul semhas', 'templates/TPL_20261128161309_61bf83.docx', 'miz_FTS-2A_Persetujuan_Pendaftaran_Seminar_Hasil.docx', 2, '2026-11-28 15:13:09'),
(4, 'Ujian Akhir (FTS-3A)', 'FTS-3A', 'untuk usul ujian akhir', 'templates/TPL_20261128161332_760372.docx', 'miz_FTS-3A_Persetujuan_Pendaftaran_Ujian_Akhir.docx', 2, '2026-11-28 15:13:32'),
(5, 'Pernyataan Integritas Deklarasi AI (FTS-5)', 'FTS-5', 'pernyataan integritas akademik', 'templates/TPL_20261128161354_836e95.docx', 'miz_FTS-5_Pernyataan_Integritas_Deklarasi_AI.docx', 2, '2026-11-28 15:13:54');

-- --------------------------------------------------------

--
-- Table structure for table `mte_tesis_kategori_dokumen`
--

CREATE TABLE `mte_tesis_kategori_dokumen` (
  `id` int(11) NOT NULL,
  `nama_kategori` varchar(120) COLLATE utf8mb4_unicode_ci NOT NULL,
  `urutan` int(11) NOT NULL DEFAULT 1,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `mte_tesis_kategori_dokumen`
--

INSERT INTO `mte_tesis_kategori_dokumen` (`id`, `nama_kategori`, `urutan`, `created_at`) VALUES
(1, 'Pengajuan Awal (FNT-1)', 1, '2026-11-28 15:08:32'),
(2, 'Seminar Proposal (FTS-1A)', 2, '2026-11-28 15:08:32'),
(3, 'Seminar Hasil (FTS-2A)', 3, '2026-11-28 15:08:32'),
(4, 'Ujian Akhir (FTS-3A)', 4, '2026-11-28 15:08:32'),
(5, 'Pernyataan Integritas Deklarasi AI (FTS-5)', 5, '2026-11-28 15:08:32');

-- --------------------------------------------------------

--
-- Table structure for table `mte_tesis_pengajuan`
--

CREATE TABLE `mte_tesis_pengajuan` (
  `id` int(11) NOT NULL,
  `kode_pengajuan` varchar(30) COLLATE utf8mb4_unicode_ci NOT NULL,
  `mahasiswa_id` int(11) NOT NULL,
  `nama` varchar(150) COLLATE utf8mb4_unicode_ci NOT NULL,
  `nim` varchar(30) COLLATE utf8mb4_unicode_ci NOT NULL,
  `email_unsoed` varchar(150) COLLATE utf8mb4_unicode_ci NOT NULL,
  `no_hp` varchar(30) COLLATE utf8mb4_unicode_ci NOT NULL,
  `semester` tinyint(3) UNSIGNED NOT NULL,
  `judul_tesis` text COLLATE utf8mb4_unicode_ci NOT NULL,
  `usulan_pembimbing_utama` varchar(150) COLLATE utf8mb4_unicode_ci NOT NULL,
  `usulan_pembimbing_pendamping` varchar(150) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `file_fnt1` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `file_bukti_aktif` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `status` enum('Menunggu Verifikasi Bapendik','Revisi Berkas','Menunggu SPK Bapendik','SPK Terbit') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'Menunggu Verifikasi Bapendik',
  `catatan_bapendik` text COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `pembimbing_utama_tetap` varchar(150) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `pembimbing_pendamping_tetap` varchar(150) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `pembimbing_eksternal_tetap` varchar(150) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `nomor_spk` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `tanggal_spk` date DEFAULT NULL,
  `lama_tesis` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `mte_tesis_pengajuan`
--

INSERT INTO `mte_tesis_pengajuan` (`id`, `kode_pengajuan`, `mahasiswa_id`, `nama`, `nim`, `email_unsoed`, `no_hp`, `semester`, `judul_tesis`, `usulan_pembimbing_utama`, `usulan_pembimbing_pendamping`, `file_fnt1`, `file_bukti_aktif`, `status`, `catatan_bapendik`, `pembimbing_utama_tetap`, `pembimbing_pendamping_tetap`, `pembimbing_eksternal_tetap`, `nomor_spk`, `tanggal_spk`, `lama_tesis`, `created_at`, `updated_at`) VALUES
(1, 'TS-202509-A1B2', 1, 'Andi Pratama', 'H2A025001', 'mhs.tesis@mhs.unsoed.ac.id', '081234567890', 2, 'Optimasi Penjadwalan Beban Microgrid Berbasis Deep Reinforcement Learning pada Jaringan Distribusi', 'Dr. Eng. Ahmad Fauzi, S.T., M.T.', 'Dr. Ir. Sari Wulandari, M.Eng.', 'mahasiswa/H2A025001/FNT1_H2A025001_demo.pdf', 'mahasiswa/H2A025001/BUKTI_H2A025001_demo.pdf', 'SPK Terbit', 'Berkas pengajuan awal lengkap dan SPK telah diterbitkan.', 'Dr. Eng. Ahmad Fauzi, S.T., M.T.', 'Dr. Ir. Sari Wulandari, M.Eng.', NULL, '045/UN23.14/HK.02/2025', '2025-09-01', NULL, '2026-11-28 15:00:51', '2026-11-28 15:00:51');

-- --------------------------------------------------------

--
-- Table structure for table `mte_tesis_semhas`
--

CREATE TABLE `mte_tesis_semhas` (
  `id` int(11) NOT NULL,
  `pengajuan_id` int(11) NOT NULL,
  `judul_tesis_akhir` text COLLATE utf8mb4_unicode_ci NOT NULL,
  `file_naskah` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `file_form_persetujuan` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `file_sertifikat_step` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `file_artikel_fnt3` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `file_bukti_publikasi` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `file_fts5` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `status` enum('Menunggu Verifikasi Bapendik','Revisi Berkas','BA Terbit - Siap Semhas','BA Diunggah - Menunggu Nilai Bapendik','Selesai') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'Menunggu Verifikasi Bapendik',
  `tanggal_seminar` date DEFAULT NULL,
  `waktu_seminar` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `ruang_seminar` varchar(150) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `penguji_1` varchar(150) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `penguji_2` varchar(150) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `nomor_ba` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `file_ba_ttd` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `hasil_seminar` enum('Layak','Layak dengan Revisi','Mengulang') COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `nilai_akhir` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `catatan_bapendik` text COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `mte_tesis_semhas`
--

INSERT INTO `mte_tesis_semhas` (`id`, `pengajuan_id`, `judul_tesis_akhir`, `file_naskah`, `file_form_persetujuan`, `file_fts5`, `status`, `tanggal_seminar`, `waktu_seminar`, `ruang_seminar`, `penguji_1`, `penguji_2`, `nomor_ba`, `file_ba_ttd`, `hasil_seminar`, `nilai_akhir`, `catatan_bapendik`, `created_at`, `updated_at`) VALUES
(1, 1, 'Optimasi Penjadwalan Beban Microgrid Berbasis Deep Reinforcement Learning pada Jaringan Distribusi', 'mahasiswa/H2A025001/SEMHAS_NASKAH_H2A025001_demo.pdf', 'mahasiswa/H2A025001/SEMHAS_FORM_H2A025001_demo.pdf', 'mahasiswa/H2A025001/FTS5_INTEGRITAS_H2A025001_demo.pdf', 'Selesai', '2026-07-20', '13.00 - 14.30 WIB', 'Ruang Sidang MTE Lt. 2', 'Hendro Prasetyo, S.T., M.T.', 'Dr. Ratna Dewi, S.T., M.Sc.', 'BA-SH/008/MTE/2026', 'mahasiswa/H2A025001/BA_SEMHAS_TTD_H2A025001_demo.pdf', 'Layak', '88.75', 'Hasil simulasi valid dan siap dilanjutkan ke Ujian Akhir.', '2026-11-28 15:00:51', '2026-11-28 15:00:51');

-- --------------------------------------------------------

--
-- Table structure for table `mte_tesis_semprop`
--

CREATE TABLE `mte_tesis_semprop` (
  `id` int(11) NOT NULL,
  `pengajuan_id` int(11) NOT NULL,
  `judul_proposal` text COLLATE utf8mb4_unicode_ci NOT NULL,
  `file_naskah` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `file_form_persetujuan` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `file_sertifikat_step` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `file_artikel_fnt3` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `file_bukti_publikasi` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `status` enum('Menunggu Verifikasi Bapendik','Revisi Berkas','BA Terbit - Siap Semprop','BA Diunggah - Menunggu Nilai Bapendik','Selesai') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'Menunggu Verifikasi Bapendik',
  `tanggal_seminar` date DEFAULT NULL,
  `waktu_seminar` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `ruang_seminar` varchar(150) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `penguji_1` varchar(150) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `penguji_2` varchar(150) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `nomor_ba` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `file_ba_ttd` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `hasil_seminar` enum('Layak','Layak dengan Revisi','Mengulang') COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `nilai_akhir` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `catatan_bapendik` text COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `mte_tesis_semprop`
--

INSERT INTO `mte_tesis_semprop` (`id`, `pengajuan_id`, `judul_proposal`, `file_naskah`, `file_form_persetujuan`, `status`, `tanggal_seminar`, `waktu_seminar`, `ruang_seminar`, `penguji_1`, `penguji_2`, `nomor_ba`, `file_ba_ttd`, `hasil_seminar`, `nilai_akhir`, `catatan_bapendik`, `created_at`, `updated_at`) VALUES
(1, 1, 'Optimasi Penjadwalan Beban Microgrid Berbasis Deep Reinforcement Learning pada Jaringan Distribusi', 'mahasiswa/H2A025001/SEMPROP_NASKAH_H2A025001_demo.pdf', 'mahasiswa/H2A025001/SEMPROP_FORM_H2A025001_demo.pdf', 'Selesai', '2025-12-15', '09.00 - 10.30 WIB', 'Ruang Sidang MTE Lt. 2', 'Hendro Prasetyo, S.T., M.T.', 'Dr. Ratna Dewi, S.T., M.Sc.', 'BA-SP/012/MTE/2025', 'mahasiswa/H2A025001/BA_TTD_H2A025001_demo.pdf', 'Layak dengan Revisi', '86.50', 'Perjelas batasan skenario beban puncak pada bab metodologi.', '2026-11-28 15:00:51', '2026-11-28 15:00:51');

-- --------------------------------------------------------

--
-- Table structure for table `mte_tesis_ujian_akhir`
--

CREATE TABLE `mte_tesis_ujian_akhir` (
  `id` int(11) NOT NULL,
  `pengajuan_id` int(11) NOT NULL,
  `judul_tesis_final` text COLLATE utf8mb4_unicode_ci NOT NULL,
  `file_naskah` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `file_form_persetujuan` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `file_sertifikat_step` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `file_artikel_fnt3` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `file_bukti_publikasi` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `status` enum('Menunggu Verifikasi Bapendik','Revisi Berkas','BA Terbit - Siap Ujian Akhir','BA Diunggah - Menunggu Nilai Bapendik','Selesai') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'Menunggu Verifikasi Bapendik',
  `tanggal_ujian` date DEFAULT NULL,
  `waktu_ujian` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `ruang_ujian` varchar(150) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `penguji_1` varchar(150) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `penguji_2` varchar(150) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `nomor_ba` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `file_ba_ttd` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `hasil_ujian` enum('Lulus','Lulus dengan Revisi','Tidak Lulus') COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `nilai_akhir` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `catatan_bapendik` text COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `mte_tesis_ujian_akhir`
--

INSERT INTO `mte_tesis_ujian_akhir` (`id`, `pengajuan_id`, `judul_tesis_final`, `file_naskah`, `file_form_persetujuan`, `status`, `tanggal_ujian`, `waktu_ujian`, `ruang_ujian`, `penguji_1`, `penguji_2`, `nomor_ba`, `file_ba_ttd`, `hasil_ujian`, `nilai_akhir`, `catatan_bapendik`, `created_at`, `updated_at`) VALUES
(1, 1, 'Optimasi Penjadwalan Beban Microgrid Berbasis Deep Reinforcement Learning pada Jaringan Distribusi', 'mahasiswa/H2A025001/UJIAN_NASKAH_H2A025001_demo.pdf', 'mahasiswa/H2A025001/UJIAN_FORM_H2A025001_demo.pdf', 'Selesai', '2026-11-10', '10.00 - 12.00 WIB', 'Ruang Ujian Tesis FT Unsoed', 'Hendro Prasetyo, S.T., M.T.', 'Dr. Ratna Dewi, S.T., M.Sc.', 'BA-UA/004/MTE/2026', 'mahasiswa/H2A025001/BA_UJIAN_TTD_H2A025001_demo.pdf', 'Lulus', '90.25', 'Lulus dengan predikat sangat baik.', '2026-11-28 15:00:51', '2026-11-28 15:00:51');

-- --------------------------------------------------------

--
-- Table structure for table `mte_tesis_users`
--

CREATE TABLE `mte_tesis_users` (
  `id` int(11) NOT NULL,
  `nama` varchar(150) COLLATE utf8mb4_unicode_ci NOT NULL,
  `email` varchar(150) COLLATE utf8mb4_unicode_ci NOT NULL,
  `password_hash` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `role` enum('mahasiswa','bapendik') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'mahasiswa',
  `nim` varchar(30) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `no_hp` varchar(30) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `mte_tesis_mahasiswa` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `user_id` int(11) DEFAULT NULL,
  `external_id` int(11) DEFAULT NULL,
  `firstname` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL,
  `lastname` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `nama_lengkap` varchar(150) COLLATE utf8mb4_unicode_ci NOT NULL,
  `email` varchar(150) COLLATE utf8mb4_unicode_ci NOT NULL,
  `nim` varchar(30) COLLATE utf8mb4_unicode_ci NOT NULL,
  `no_hp` varchar(30) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_mte_tesis_mhs_nim` (`nim`),
  UNIQUE KEY `uk_mte_tesis_mhs_email` (`email`),
  UNIQUE KEY `uk_mte_tesis_mhs_user_id` (`user_id`),
  CONSTRAINT `fk_mte_tesis_mhs_user` FOREIGN KEY (`user_id`) REFERENCES `mte_tesis_users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `mte_tesis_users`
--

INSERT INTO `mte_tesis_users` (`id`, `nama`, `email`, `password_hash`, `role`, `nim`, `no_hp`, `created_at`) VALUES
(1, 'Andi Pratama', 'aa@mhs', '$2y$10$HbbeaF1X5muqwldlZHmKgumeGBo.ZDQzTziwAiL6I3wH0Vw25w/Xe', 'mahasiswa', 'H2A025001', '081234567890', '2026-11-28 15:00:51'),
(2, 'Admin Bapendik FT', 'bb@unsoed', '$2y$10$HbbeaF1X5muqwldlZHmKgumeGBo.ZDQzTziwAiL6I3wH0Vw25w/Xe', 'bapendik', NULL, '081100001111', '2026-11-28 15:00:51');

--
-- Indexes for dumped tables
--

--
-- Indexes for table `mte_tesis_form_templates`
--
ALTER TABLE `mte_tesis_form_templates`
  ADD PRIMARY KEY (`id`),
  ADD KEY `fk_tpl_user` (`diunggah_oleh`);

--
-- Indexes for table `mte_tesis_kategori_dokumen`
--
ALTER TABLE `mte_tesis_kategori_dokumen`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `nama_kategori` (`nama_kategori`);

--
-- Indexes for table `mte_tesis_pengajuan`
--
ALTER TABLE `mte_tesis_pengajuan`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `kode_pengajuan` (`kode_pengajuan`),
  ADD KEY `fk_pt_mhs` (`mahasiswa_id`);

--
-- Indexes for table `mte_tesis_semhas`
--
ALTER TABLE `mte_tesis_semhas`
  ADD PRIMARY KEY (`id`),
  ADD KEY `fk_sh_pt` (`pengajuan_id`);

--
-- Indexes for table `mte_tesis_semprop`
--
ALTER TABLE `mte_tesis_semprop`
  ADD PRIMARY KEY (`id`),
  ADD KEY `fk_sp_pt` (`pengajuan_id`);

--
-- Indexes for table `mte_tesis_ujian_akhir`
--
ALTER TABLE `mte_tesis_ujian_akhir`
  ADD PRIMARY KEY (`id`),
  ADD KEY `fk_ua_pt` (`pengajuan_id`);

--
-- Indexes for table `mte_tesis_users`
--
ALTER TABLE `mte_tesis_users`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `email` (`email`);

--
-- AUTO_INCREMENT for dumped tables
--

--
-- AUTO_INCREMENT for table `mte_tesis_form_templates`
--
ALTER TABLE `mte_tesis_form_templates`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=6;

--
-- AUTO_INCREMENT for table `mte_tesis_kategori_dokumen`
--
ALTER TABLE `mte_tesis_kategori_dokumen`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=6;

--
-- AUTO_INCREMENT for table `mte_tesis_pengajuan`
--
ALTER TABLE `mte_tesis_pengajuan`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- AUTO_INCREMENT for table `mte_tesis_semhas`
--
ALTER TABLE `mte_tesis_semhas`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- AUTO_INCREMENT for table `mte_tesis_semprop`
--
ALTER TABLE `mte_tesis_semprop`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- AUTO_INCREMENT for table `mte_tesis_ujian_akhir`
--
ALTER TABLE `mte_tesis_ujian_akhir`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- AUTO_INCREMENT for table `mte_tesis_users`
--
ALTER TABLE `mte_tesis_users`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=3;

--
-- Constraints for dumped tables
--

--
-- Constraints for table `mte_tesis_form_templates`
--
ALTER TABLE `mte_tesis_form_templates`
  ADD CONSTRAINT `fk_tpl_user` FOREIGN KEY (`diunggah_oleh`) REFERENCES `mte_tesis_users` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `mte_tesis_pengajuan`
--
ALTER TABLE `mte_tesis_pengajuan`
  ADD CONSTRAINT `fk_pt_mhs` FOREIGN KEY (`mahasiswa_id`) REFERENCES `mte_tesis_users` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `mte_tesis_semhas`
--
ALTER TABLE `mte_tesis_semhas`
  ADD CONSTRAINT `fk_sh_pt` FOREIGN KEY (`pengajuan_id`) REFERENCES `mte_tesis_pengajuan` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `mte_tesis_semprop`
--
ALTER TABLE `mte_tesis_semprop`
  ADD CONSTRAINT `fk_sp_pt` FOREIGN KEY (`pengajuan_id`) REFERENCES `mte_tesis_pengajuan` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `mte_tesis_ujian_akhir`
--
ALTER TABLE `mte_tesis_ujian_akhir`
  ADD CONSTRAINT `fk_ua_pt` FOREIGN KEY (`pengajuan_id`) REFERENCES `mte_tesis_pengajuan` (`id`) ON DELETE CASCADE;
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
