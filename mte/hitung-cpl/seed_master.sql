-- =====================================================================
-- Seed master Hitung-CPL: pengaturan, 8 CPL, 28 MK Kurikulum 2025, pemetaan MK-CPL,
-- dan master bobot CPMK awal (berlaku 2025/2026 Genap). TANPA data mahasiswa.
-- Jalankan SETELAH schema.sql. Aman diulang (INSERT IGNORE / ON DUPLICATE KEY).
-- =====================================================================
SET NAMES utf8mb4;
START TRANSACTION;

INSERT INTO mte_cpl_pengaturan (kunci, nilai, keterangan) VALUES
('ambang_cpl','70','Nilai minimal CPL per mahasiswa (Dokumen Kurikulum Bagian 6.3)'),
('target_persen_mhs','80','CPL prodi tercapai bila persentase mahasiswa >= ambang mencapai target ini (kebijakan prodi)'),
('jumlah_mk_pilihan','3','Jumlah MK pilihan yang wajib ditempuh'),
('sks_mk_pilihan','3','SKS tiap MK pilihan'),
('cpl_mk_pilihan','CP-07','CPL yang dibebani slot MK pilihan sebelum MK dipilih'),
('nama_kurikulum','Kurikulum 2025','Nama kurikulum yang dipetakan pada master bobot')
ON DUPLICATE KEY UPDATE keterangan=VALUES(keterangan);

-- Semester awal: 2025/2026 Genap (semester 1 angkatan 2025), terbuka dan siap diunggah.
-- Semester berikutnya dibuka dari Setting prodi (semester aktif terakhir + 1).
INSERT IGNORE INTO mte_cpl_periode (kode_ta, label, tahun_awal, semester) VALUES ('202520262','2025/2026 Genap',2025,'genap');

INSERT INTO mte_cpl_cpl (kode_cpl, urutan, fokus, rumusan) VALUES
('CP-01',1,'Pengetahuan teknik elektro untuk solusi energi berkelanjutan','Lulusan mampu menunjukkan pengetahuan mendalam tentang prinsip-prinsip teknik elektro dan penerapannya dalam mengembangkan solusi energi berkelanjutan.'),
('CP-02',2,'Analisis tantangan keteknikan dan perancangan solusi inovatif','Lulusan mampu mengidentifikasi, menganalisis tantangan, dan menerapkan prinsip-prinsip teknik untuk merancang solusi inovatif.'),
('CP-03',3,'Integrasi teknologi pintar dan pengelolaan sumber daya','Lulusan memiliki keterampilan untuk mengintegrasikan teknologi pintar, serta mempromosikan manajemen sumber daya yang efektif dan efisien.'),
('CP-04',4,'Riset kesenjangan pemanfaatan teknologi elektro di masyarakat','Lulusan mampu menunjukkan kemampuan untuk melakukan penelitian yang membahas kesenjangan pemanfaatan teknologi elektro di masyarakat.'),
('CP-05',5,'Etika rekayasa, keadilan sosial, dan keberlanjutan lingkungan','Lulusan mampu memahami dan menerapkan prinsip-prinsip etika dalam praktik rekayasa yang mendukung keadilan sosial dan keberlanjutan lingkungan.'),
('CP-06',6,'Komunikasi teknis untuk keterlibatan dan kolaborasi','Lulusan mampu mengomunikasikan informasi teknis secara efektif untuk mendorong keterlibatan dan kolaborasi dalam inisiatif pembangunan.'),
('CP-07',7,'Pembelajaran sepanjang hayat dan adaptasi teknologi baru','Lulusan mampu menyadari pentingnya pembelajaran seumur hidup dan pengembangan profesional, khususnya dalam beradaptasi dengan teknologi baru.'),
('CP-08',8,'Metode modern untuk menganalisis dan merancang sistem','Lulusan mampu menunjukkan kemahiran dalam menggunakan metode dan teknik modern untuk menganalisis dan merancang sistem.')
ON DUPLICATE KEY UPDATE fokus=VALUES(fokus), rumusan=VALUES(rumusan), urutan=VALUES(urutan);

INSERT INTO mte_cpl_mk (kode_mk, nama, sks, semester_kurikulum, jenis, peminatan, bahan_kajian) VALUES
('MTE25111','Komputasi Numeris',3,1,'wajib',NULL,'BK-01'),
('MTE25112','Kecerdasan Buatan',3,1,'wajib',NULL,'BK-01'),
('MTE25113','Internet of Things',3,1,'wajib',NULL,'BK-02'),
('MTE25114','Etika Profesi',2,1,'wajib',NULL,'BK-01'),
('MTE25115','Energi Berkelanjutan',3,1,'wajib',NULL,'BK-02'),
('MTE25121','Metodologi Penelitian',3,2,'wajib',NULL,'BK-02'),
('MTE25211','Seminar Proposal',2,3,'wajib',NULL,'BK-04'),
('MTE25212','Tesis',5,3,'wajib',NULL,'BK-04'),
('MTE25221','Seminar Hasil',2,4,'wajib',NULL,'BK-04'),
('MTE25222','Ujian Akhir',1,4,'wajib',NULL,'BK-04'),
('MTE25411','Teknologi Konversi Energi Terbarukan',3,2,'pilihan','ELC','BK-03'),
('MTE25412','Jaringan Listrik Cerdas',3,2,'pilihan','ELC','BK-03'),
('MTE25413','Smart Farming',3,2,'pilihan','ELC','BK-03'),
('MTE25414','Manajemen Energi Listrik Modern',3,2,'pilihan','ELC','BK-03'),
('MTE25415','Teknologi Kendaraan Listrik',3,2,'pilihan','ELC','BK-03'),
('MTE25416','Operasi Optimal Sistem Tenaga',3,2,'pilihan','ELC','BK-03'),
('MTE25417','Instrumentasi dan Kontrol Tenaga Listrik',3,2,'pilihan','ELC','BK-03'),
('MTE25418','Kualitas dan Keandalan Tenaga Listrik',3,2,'pilihan','ELC','BK-03'),
('MTE25419','Sistem Listrik Industri',3,2,'pilihan','ELC','BK-03'),
('MTE25421','Pengolahan Citra Medis',3,2,'pilihan','TIB','BK-03'),
('MTE25422','Instrumentasi Biomedis',3,2,'pilihan','TIB','BK-03'),
('MTE25423','Optimasi Komputasi',3,2,'pilihan','TIB','BK-03'),
('MTE25424','Pengembangan Perangkat Lunak Berbasis DevOps',3,2,'pilihan','TIB','BK-03'),
('MTE25425','Teknologi Cloud Computing dan Big Data',3,2,'pilihan','TIB','BK-03'),
('MTE25426','Data Mining dan Machine Learning',3,2,'pilihan','TIB','BK-03'),
('MTE25427','Aplikasi Berbasis Blockchain',3,2,'pilihan','TIB','BK-03'),
('MTE25428','Metode Verifikasi Formal',3,2,'pilihan','TIB','BK-03'),
('MTE25429','Keamanan Jaringan dan Aplikasi',3,2,'pilihan','TIB','BK-03')
ON DUPLICATE KEY UPDATE nama=VALUES(nama), sks=VALUES(sks), semester_kurikulum=VALUES(semester_kurikulum), jenis=VALUES(jenis), peminatan=VALUES(peminatan), bahan_kajian=VALUES(bahan_kajian);

-- Pemetaan MK -> CPL kurikulum (Tabel 5.1). Revisi bobot hanya boleh memakai CPL ini.
INSERT IGNORE INTO mte_cpl_mk_cpl (kode_mk, kode_cpl) VALUES
('MTE25111','CP-01'),
('MTE25112','CP-03'),
('MTE25113','CP-03'),
('MTE25114','CP-05'),
('MTE25115','CP-01'),
('MTE25121','CP-08'),
('MTE25211','CP-04'),
('MTE25211','CP-06'),
('MTE25212','CP-02'),
('MTE25212','CP-04'),
('MTE25212','CP-05'),
('MTE25212','CP-08'),
('MTE25221','CP-04'),
('MTE25221','CP-06'),
('MTE25222','CP-02'),
('MTE25222','CP-06'),
('MTE25411','CP-07'),
('MTE25412','CP-07'),
('MTE25413','CP-07'),
('MTE25414','CP-07'),
('MTE25415','CP-07'),
('MTE25416','CP-07'),
('MTE25417','CP-07'),
('MTE25418','CP-07'),
('MTE25419','CP-07'),
('MTE25421','CP-07'),
('MTE25422','CP-07'),
('MTE25423','CP-07'),
('MTE25424','CP-07'),
('MTE25425','CP-07'),
('MTE25426','CP-07'),
('MTE25427','CP-07'),
('MTE25428','CP-07'),
('MTE25429','CP-07');

-- Versi bobot awal Kurikulum 2025 (pemetaan Tabel 5.1). IoT 6 CPMK & Etika 7 CPMK sesuai SIA final; Tesis 3/3/7/3 pertemuan.
-- Catatan: impor ulang seed menimpa rincian versi AWAL (berlaku 202520262); revisi berikutnya tidak tersentuh.
INSERT INTO mte_cpl_bobot_versi (kode_mk, berlaku_mulai, total_pertemuan, pencocokan, dasar_dokumen, alasan_revisi, dicatat_oleh) VALUES ('MTE25111','202520262',16,'nomor','Kurikulum 2025 (Dokumen Kurikulum MTE, Tabel 5.1)','Versi awal kurikulum','seed') ON DUPLICATE KEY UPDATE pencocokan=VALUES(pencocokan), dasar_dokumen=VALUES(dasar_dokumen), alasan_revisi=VALUES(alasan_revisi);
SET @v = (SELECT id FROM mte_cpl_bobot_versi WHERE kode_mk='MTE25111' AND berlaku_mulai='202520262');
DELETE FROM mte_cpl_bobot_cpmk WHERE versi_id=@v;
INSERT INTO mte_cpl_bobot_cpmk (versi_id, no_cpmk, kode_cpl, pertemuan) VALUES
  (@v,1,'CP-01',4.0),
  (@v,2,'CP-01',4.0),
  (@v,3,'CP-01',4.0),
  (@v,4,'CP-01',4.0);
INSERT INTO mte_cpl_bobot_versi (kode_mk, berlaku_mulai, total_pertemuan, pencocokan, dasar_dokumen, alasan_revisi, dicatat_oleh) VALUES ('MTE25112','202520262',16,'nomor','Kurikulum 2025 (Dokumen Kurikulum MTE, Tabel 5.1)','Versi awal kurikulum','seed') ON DUPLICATE KEY UPDATE pencocokan=VALUES(pencocokan), dasar_dokumen=VALUES(dasar_dokumen), alasan_revisi=VALUES(alasan_revisi);
SET @v = (SELECT id FROM mte_cpl_bobot_versi WHERE kode_mk='MTE25112' AND berlaku_mulai='202520262');
DELETE FROM mte_cpl_bobot_cpmk WHERE versi_id=@v;
INSERT INTO mte_cpl_bobot_cpmk (versi_id, no_cpmk, kode_cpl, pertemuan) VALUES
  (@v,1,'CP-03',4.0),
  (@v,2,'CP-03',4.0),
  (@v,3,'CP-03',4.0),
  (@v,4,'CP-03',4.0);
INSERT INTO mte_cpl_bobot_versi (kode_mk, berlaku_mulai, total_pertemuan, pencocokan, dasar_dokumen, alasan_revisi, dicatat_oleh) VALUES ('MTE25113','202520262',16,'nomor','Kurikulum 2025 + RPS/SIA 2025/2026 Genap (final, closed)','Versi awal kurikulum','seed') ON DUPLICATE KEY UPDATE pencocokan=VALUES(pencocokan), dasar_dokumen=VALUES(dasar_dokumen), alasan_revisi=VALUES(alasan_revisi);
SET @v = (SELECT id FROM mte_cpl_bobot_versi WHERE kode_mk='MTE25113' AND berlaku_mulai='202520262');
DELETE FROM mte_cpl_bobot_cpmk WHERE versi_id=@v;
INSERT INTO mte_cpl_bobot_cpmk (versi_id, no_cpmk, kode_cpl, pertemuan) VALUES
  (@v,1,'CP-03',1.0),
  (@v,2,'CP-03',1.5),
  (@v,3,'CP-03',1.0),
  (@v,4,'CP-03',1.0),
  (@v,5,'CP-03',1.0),
  (@v,6,'CP-03',1.5);
INSERT INTO mte_cpl_bobot_versi (kode_mk, berlaku_mulai, total_pertemuan, pencocokan, dasar_dokumen, alasan_revisi, dicatat_oleh) VALUES ('MTE25114','202520262',16,'urutan','Kurikulum 2025 + RPS/SIA 2025/2026 Genap (final, closed)','Versi awal kurikulum','seed') ON DUPLICATE KEY UPDATE pencocokan=VALUES(pencocokan), dasar_dokumen=VALUES(dasar_dokumen), alasan_revisi=VALUES(alasan_revisi);
SET @v = (SELECT id FROM mte_cpl_bobot_versi WHERE kode_mk='MTE25114' AND berlaku_mulai='202520262');
DELETE FROM mte_cpl_bobot_cpmk WHERE versi_id=@v;
INSERT INTO mte_cpl_bobot_cpmk (versi_id, no_cpmk, kode_cpl, pertemuan) VALUES
  (@v,1,'CP-05',4.0),
  (@v,2,'CP-05',2.4),
  (@v,3,'CP-05',2.4),
  (@v,4,'CP-05',2.4),
  (@v,5,'CP-05',1.6),
  (@v,6,'CP-05',1.6),
  (@v,7,'CP-05',1.6);
INSERT INTO mte_cpl_bobot_versi (kode_mk, berlaku_mulai, total_pertemuan, pencocokan, dasar_dokumen, alasan_revisi, dicatat_oleh) VALUES ('MTE25115','202520262',16,'nomor','Kurikulum 2025 (Dokumen Kurikulum MTE, Tabel 5.1)','Versi awal kurikulum','seed') ON DUPLICATE KEY UPDATE pencocokan=VALUES(pencocokan), dasar_dokumen=VALUES(dasar_dokumen), alasan_revisi=VALUES(alasan_revisi);
SET @v = (SELECT id FROM mte_cpl_bobot_versi WHERE kode_mk='MTE25115' AND berlaku_mulai='202520262');
DELETE FROM mte_cpl_bobot_cpmk WHERE versi_id=@v;
INSERT INTO mte_cpl_bobot_cpmk (versi_id, no_cpmk, kode_cpl, pertemuan) VALUES
  (@v,1,'CP-01',4.0),
  (@v,2,'CP-01',4.0),
  (@v,3,'CP-01',4.0),
  (@v,4,'CP-01',4.0);
INSERT INTO mte_cpl_bobot_versi (kode_mk, berlaku_mulai, total_pertemuan, pencocokan, dasar_dokumen, alasan_revisi, dicatat_oleh) VALUES ('MTE25121','202520262',16,'nomor','Kurikulum 2025 (Dokumen Kurikulum MTE, Tabel 5.1)','Versi awal kurikulum','seed') ON DUPLICATE KEY UPDATE pencocokan=VALUES(pencocokan), dasar_dokumen=VALUES(dasar_dokumen), alasan_revisi=VALUES(alasan_revisi);
SET @v = (SELECT id FROM mte_cpl_bobot_versi WHERE kode_mk='MTE25121' AND berlaku_mulai='202520262');
DELETE FROM mte_cpl_bobot_cpmk WHERE versi_id=@v;
INSERT INTO mte_cpl_bobot_cpmk (versi_id, no_cpmk, kode_cpl, pertemuan) VALUES
  (@v,1,'CP-08',4.0),
  (@v,2,'CP-08',4.0),
  (@v,3,'CP-08',4.0),
  (@v,4,'CP-08',4.0);
INSERT INTO mte_cpl_bobot_versi (kode_mk, berlaku_mulai, total_pertemuan, pencocokan, dasar_dokumen, alasan_revisi, dicatat_oleh) VALUES ('MTE25211','202520262',16,'nomor','Kurikulum 2025 (Dokumen Kurikulum MTE, Tabel 5.1)','Versi awal kurikulum; porsi CPMK-1 : CPMK-2 = 12 : 4 pertemuan (75% : 25%), keputusan prodi 4 Desember 2026','seed') ON DUPLICATE KEY UPDATE pencocokan=VALUES(pencocokan), dasar_dokumen=VALUES(dasar_dokumen), alasan_revisi=VALUES(alasan_revisi);
SET @v = (SELECT id FROM mte_cpl_bobot_versi WHERE kode_mk='MTE25211' AND berlaku_mulai='202520262');
DELETE FROM mte_cpl_bobot_cpmk WHERE versi_id=@v;
INSERT INTO mte_cpl_bobot_cpmk (versi_id, no_cpmk, kode_cpl, pertemuan) VALUES
  (@v,1,'CP-04',12.0),
  (@v,2,'CP-06',4.0);
INSERT INTO mte_cpl_bobot_versi (kode_mk, berlaku_mulai, total_pertemuan, pencocokan, dasar_dokumen, alasan_revisi, dicatat_oleh) VALUES ('MTE25212','202520262',16,'nomor','Kurikulum 2025 (Dokumen Kurikulum MTE, Tabel 5.1)','Versi awal kurikulum','seed') ON DUPLICATE KEY UPDATE pencocokan=VALUES(pencocokan), dasar_dokumen=VALUES(dasar_dokumen), alasan_revisi=VALUES(alasan_revisi);
SET @v = (SELECT id FROM mte_cpl_bobot_versi WHERE kode_mk='MTE25212' AND berlaku_mulai='202520262');
DELETE FROM mte_cpl_bobot_cpmk WHERE versi_id=@v;
INSERT INTO mte_cpl_bobot_cpmk (versi_id, no_cpmk, kode_cpl, pertemuan) VALUES
  (@v,1,'CP-02',3.0),
  (@v,2,'CP-08',3.0),
  (@v,3,'CP-04',7.0),
  (@v,4,'CP-05',3.0);
INSERT INTO mte_cpl_bobot_versi (kode_mk, berlaku_mulai, total_pertemuan, pencocokan, dasar_dokumen, alasan_revisi, dicatat_oleh) VALUES ('MTE25221','202520262',16,'nomor','Kurikulum 2025 (Dokumen Kurikulum MTE, Tabel 5.1)','Versi awal kurikulum; porsi CPMK-1 : CPMK-2 = 12 : 4 pertemuan (75% : 25%), keputusan prodi 4 Desember 2026','seed') ON DUPLICATE KEY UPDATE pencocokan=VALUES(pencocokan), dasar_dokumen=VALUES(dasar_dokumen), alasan_revisi=VALUES(alasan_revisi);
SET @v = (SELECT id FROM mte_cpl_bobot_versi WHERE kode_mk='MTE25221' AND berlaku_mulai='202520262');
DELETE FROM mte_cpl_bobot_cpmk WHERE versi_id=@v;
INSERT INTO mte_cpl_bobot_cpmk (versi_id, no_cpmk, kode_cpl, pertemuan) VALUES
  (@v,1,'CP-04',12.0),
  (@v,2,'CP-06',4.0);
INSERT INTO mte_cpl_bobot_versi (kode_mk, berlaku_mulai, total_pertemuan, pencocokan, dasar_dokumen, alasan_revisi, dicatat_oleh) VALUES ('MTE25222','202520262',16,'nomor','Kurikulum 2025 (Dokumen Kurikulum MTE, Tabel 5.1)','Versi awal kurikulum','seed') ON DUPLICATE KEY UPDATE pencocokan=VALUES(pencocokan), dasar_dokumen=VALUES(dasar_dokumen), alasan_revisi=VALUES(alasan_revisi);
SET @v = (SELECT id FROM mte_cpl_bobot_versi WHERE kode_mk='MTE25222' AND berlaku_mulai='202520262');
DELETE FROM mte_cpl_bobot_cpmk WHERE versi_id=@v;
INSERT INTO mte_cpl_bobot_cpmk (versi_id, no_cpmk, kode_cpl, pertemuan) VALUES
  (@v,1,'CP-02',8.0),
  (@v,2,'CP-06',8.0);
INSERT INTO mte_cpl_bobot_versi (kode_mk, berlaku_mulai, total_pertemuan, pencocokan, dasar_dokumen, alasan_revisi, dicatat_oleh) VALUES ('MTE25411','202520262',16,'nomor','Kurikulum 2025 (Dokumen Kurikulum MTE, Tabel 5.1)','Versi awal kurikulum','seed') ON DUPLICATE KEY UPDATE pencocokan=VALUES(pencocokan), dasar_dokumen=VALUES(dasar_dokumen), alasan_revisi=VALUES(alasan_revisi);
SET @v = (SELECT id FROM mte_cpl_bobot_versi WHERE kode_mk='MTE25411' AND berlaku_mulai='202520262');
DELETE FROM mte_cpl_bobot_cpmk WHERE versi_id=@v;
INSERT INTO mte_cpl_bobot_cpmk (versi_id, no_cpmk, kode_cpl, pertemuan) VALUES
  (@v,1,'CP-07',4.0),
  (@v,2,'CP-07',4.0),
  (@v,3,'CP-07',4.0),
  (@v,4,'CP-07',4.0);
INSERT INTO mte_cpl_bobot_versi (kode_mk, berlaku_mulai, total_pertemuan, pencocokan, dasar_dokumen, alasan_revisi, dicatat_oleh) VALUES ('MTE25412','202520262',16,'nomor','Kurikulum 2025 (Dokumen Kurikulum MTE, Tabel 5.1)','Versi awal kurikulum','seed') ON DUPLICATE KEY UPDATE pencocokan=VALUES(pencocokan), dasar_dokumen=VALUES(dasar_dokumen), alasan_revisi=VALUES(alasan_revisi);
SET @v = (SELECT id FROM mte_cpl_bobot_versi WHERE kode_mk='MTE25412' AND berlaku_mulai='202520262');
DELETE FROM mte_cpl_bobot_cpmk WHERE versi_id=@v;
INSERT INTO mte_cpl_bobot_cpmk (versi_id, no_cpmk, kode_cpl, pertemuan) VALUES
  (@v,1,'CP-07',4.0),
  (@v,2,'CP-07',4.0),
  (@v,3,'CP-07',4.0),
  (@v,4,'CP-07',4.0);
INSERT INTO mte_cpl_bobot_versi (kode_mk, berlaku_mulai, total_pertemuan, pencocokan, dasar_dokumen, alasan_revisi, dicatat_oleh) VALUES ('MTE25413','202520262',16,'nomor','Kurikulum 2025 (Dokumen Kurikulum MTE, Tabel 5.1)','Versi awal kurikulum','seed') ON DUPLICATE KEY UPDATE pencocokan=VALUES(pencocokan), dasar_dokumen=VALUES(dasar_dokumen), alasan_revisi=VALUES(alasan_revisi);
SET @v = (SELECT id FROM mte_cpl_bobot_versi WHERE kode_mk='MTE25413' AND berlaku_mulai='202520262');
DELETE FROM mte_cpl_bobot_cpmk WHERE versi_id=@v;
INSERT INTO mte_cpl_bobot_cpmk (versi_id, no_cpmk, kode_cpl, pertemuan) VALUES
  (@v,1,'CP-07',4.0),
  (@v,2,'CP-07',4.0),
  (@v,3,'CP-07',4.0),
  (@v,4,'CP-07',4.0);
INSERT INTO mte_cpl_bobot_versi (kode_mk, berlaku_mulai, total_pertemuan, pencocokan, dasar_dokumen, alasan_revisi, dicatat_oleh) VALUES ('MTE25414','202520262',16,'nomor','Kurikulum 2025 (Dokumen Kurikulum MTE, Tabel 5.1)','Versi awal kurikulum','seed') ON DUPLICATE KEY UPDATE pencocokan=VALUES(pencocokan), dasar_dokumen=VALUES(dasar_dokumen), alasan_revisi=VALUES(alasan_revisi);
SET @v = (SELECT id FROM mte_cpl_bobot_versi WHERE kode_mk='MTE25414' AND berlaku_mulai='202520262');
DELETE FROM mte_cpl_bobot_cpmk WHERE versi_id=@v;
INSERT INTO mte_cpl_bobot_cpmk (versi_id, no_cpmk, kode_cpl, pertemuan) VALUES
  (@v,1,'CP-07',4.0),
  (@v,2,'CP-07',4.0),
  (@v,3,'CP-07',4.0),
  (@v,4,'CP-07',4.0);
INSERT INTO mte_cpl_bobot_versi (kode_mk, berlaku_mulai, total_pertemuan, pencocokan, dasar_dokumen, alasan_revisi, dicatat_oleh) VALUES ('MTE25415','202520262',16,'nomor','Kurikulum 2025 (Dokumen Kurikulum MTE, Tabel 5.1)','Versi awal kurikulum','seed') ON DUPLICATE KEY UPDATE pencocokan=VALUES(pencocokan), dasar_dokumen=VALUES(dasar_dokumen), alasan_revisi=VALUES(alasan_revisi);
SET @v = (SELECT id FROM mte_cpl_bobot_versi WHERE kode_mk='MTE25415' AND berlaku_mulai='202520262');
DELETE FROM mte_cpl_bobot_cpmk WHERE versi_id=@v;
INSERT INTO mte_cpl_bobot_cpmk (versi_id, no_cpmk, kode_cpl, pertemuan) VALUES
  (@v,1,'CP-07',4.0),
  (@v,2,'CP-07',4.0),
  (@v,3,'CP-07',4.0),
  (@v,4,'CP-07',4.0);
INSERT INTO mte_cpl_bobot_versi (kode_mk, berlaku_mulai, total_pertemuan, pencocokan, dasar_dokumen, alasan_revisi, dicatat_oleh) VALUES ('MTE25416','202520262',16,'nomor','Kurikulum 2025 (Dokumen Kurikulum MTE, Tabel 5.1)','Versi awal kurikulum','seed') ON DUPLICATE KEY UPDATE pencocokan=VALUES(pencocokan), dasar_dokumen=VALUES(dasar_dokumen), alasan_revisi=VALUES(alasan_revisi);
SET @v = (SELECT id FROM mte_cpl_bobot_versi WHERE kode_mk='MTE25416' AND berlaku_mulai='202520262');
DELETE FROM mte_cpl_bobot_cpmk WHERE versi_id=@v;
INSERT INTO mte_cpl_bobot_cpmk (versi_id, no_cpmk, kode_cpl, pertemuan) VALUES
  (@v,1,'CP-07',4.0),
  (@v,2,'CP-07',4.0),
  (@v,3,'CP-07',4.0),
  (@v,4,'CP-07',4.0);
INSERT INTO mte_cpl_bobot_versi (kode_mk, berlaku_mulai, total_pertemuan, pencocokan, dasar_dokumen, alasan_revisi, dicatat_oleh) VALUES ('MTE25417','202520262',16,'nomor','Kurikulum 2025 (Dokumen Kurikulum MTE, Tabel 5.1)','Versi awal kurikulum','seed') ON DUPLICATE KEY UPDATE pencocokan=VALUES(pencocokan), dasar_dokumen=VALUES(dasar_dokumen), alasan_revisi=VALUES(alasan_revisi);
SET @v = (SELECT id FROM mte_cpl_bobot_versi WHERE kode_mk='MTE25417' AND berlaku_mulai='202520262');
DELETE FROM mte_cpl_bobot_cpmk WHERE versi_id=@v;
INSERT INTO mte_cpl_bobot_cpmk (versi_id, no_cpmk, kode_cpl, pertemuan) VALUES
  (@v,1,'CP-07',4.0),
  (@v,2,'CP-07',4.0),
  (@v,3,'CP-07',4.0),
  (@v,4,'CP-07',4.0);
INSERT INTO mte_cpl_bobot_versi (kode_mk, berlaku_mulai, total_pertemuan, pencocokan, dasar_dokumen, alasan_revisi, dicatat_oleh) VALUES ('MTE25418','202520262',16,'nomor','Kurikulum 2025 (Dokumen Kurikulum MTE, Tabel 5.1)','Versi awal kurikulum','seed') ON DUPLICATE KEY UPDATE pencocokan=VALUES(pencocokan), dasar_dokumen=VALUES(dasar_dokumen), alasan_revisi=VALUES(alasan_revisi);
SET @v = (SELECT id FROM mte_cpl_bobot_versi WHERE kode_mk='MTE25418' AND berlaku_mulai='202520262');
DELETE FROM mte_cpl_bobot_cpmk WHERE versi_id=@v;
INSERT INTO mte_cpl_bobot_cpmk (versi_id, no_cpmk, kode_cpl, pertemuan) VALUES
  (@v,1,'CP-07',4.0),
  (@v,2,'CP-07',4.0),
  (@v,3,'CP-07',4.0),
  (@v,4,'CP-07',4.0);
INSERT INTO mte_cpl_bobot_versi (kode_mk, berlaku_mulai, total_pertemuan, pencocokan, dasar_dokumen, alasan_revisi, dicatat_oleh) VALUES ('MTE25419','202520262',16,'nomor','Kurikulum 2025 (Dokumen Kurikulum MTE, Tabel 5.1)','Versi awal kurikulum','seed') ON DUPLICATE KEY UPDATE pencocokan=VALUES(pencocokan), dasar_dokumen=VALUES(dasar_dokumen), alasan_revisi=VALUES(alasan_revisi);
SET @v = (SELECT id FROM mte_cpl_bobot_versi WHERE kode_mk='MTE25419' AND berlaku_mulai='202520262');
DELETE FROM mte_cpl_bobot_cpmk WHERE versi_id=@v;
INSERT INTO mte_cpl_bobot_cpmk (versi_id, no_cpmk, kode_cpl, pertemuan) VALUES
  (@v,1,'CP-07',4.0),
  (@v,2,'CP-07',4.0),
  (@v,3,'CP-07',4.0),
  (@v,4,'CP-07',4.0);
INSERT INTO mte_cpl_bobot_versi (kode_mk, berlaku_mulai, total_pertemuan, pencocokan, dasar_dokumen, alasan_revisi, dicatat_oleh) VALUES ('MTE25421','202520262',16,'nomor','Kurikulum 2025 (Dokumen Kurikulum MTE, Tabel 5.1)','Versi awal kurikulum','seed') ON DUPLICATE KEY UPDATE pencocokan=VALUES(pencocokan), dasar_dokumen=VALUES(dasar_dokumen), alasan_revisi=VALUES(alasan_revisi);
SET @v = (SELECT id FROM mte_cpl_bobot_versi WHERE kode_mk='MTE25421' AND berlaku_mulai='202520262');
DELETE FROM mte_cpl_bobot_cpmk WHERE versi_id=@v;
INSERT INTO mte_cpl_bobot_cpmk (versi_id, no_cpmk, kode_cpl, pertemuan) VALUES
  (@v,1,'CP-07',4.0),
  (@v,2,'CP-07',4.0),
  (@v,3,'CP-07',4.0),
  (@v,4,'CP-07',4.0);
INSERT INTO mte_cpl_bobot_versi (kode_mk, berlaku_mulai, total_pertemuan, pencocokan, dasar_dokumen, alasan_revisi, dicatat_oleh) VALUES ('MTE25422','202520262',16,'nomor','Kurikulum 2025 (Dokumen Kurikulum MTE, Tabel 5.1)','Versi awal kurikulum','seed') ON DUPLICATE KEY UPDATE pencocokan=VALUES(pencocokan), dasar_dokumen=VALUES(dasar_dokumen), alasan_revisi=VALUES(alasan_revisi);
SET @v = (SELECT id FROM mte_cpl_bobot_versi WHERE kode_mk='MTE25422' AND berlaku_mulai='202520262');
DELETE FROM mte_cpl_bobot_cpmk WHERE versi_id=@v;
INSERT INTO mte_cpl_bobot_cpmk (versi_id, no_cpmk, kode_cpl, pertemuan) VALUES
  (@v,1,'CP-07',4.0),
  (@v,2,'CP-07',4.0),
  (@v,3,'CP-07',4.0),
  (@v,4,'CP-07',4.0);
INSERT INTO mte_cpl_bobot_versi (kode_mk, berlaku_mulai, total_pertemuan, pencocokan, dasar_dokumen, alasan_revisi, dicatat_oleh) VALUES ('MTE25423','202520262',16,'nomor','Kurikulum 2025 (Dokumen Kurikulum MTE, Tabel 5.1)','Versi awal kurikulum','seed') ON DUPLICATE KEY UPDATE pencocokan=VALUES(pencocokan), dasar_dokumen=VALUES(dasar_dokumen), alasan_revisi=VALUES(alasan_revisi);
SET @v = (SELECT id FROM mte_cpl_bobot_versi WHERE kode_mk='MTE25423' AND berlaku_mulai='202520262');
DELETE FROM mte_cpl_bobot_cpmk WHERE versi_id=@v;
INSERT INTO mte_cpl_bobot_cpmk (versi_id, no_cpmk, kode_cpl, pertemuan) VALUES
  (@v,1,'CP-07',4.0),
  (@v,2,'CP-07',4.0),
  (@v,3,'CP-07',4.0),
  (@v,4,'CP-07',4.0);
INSERT INTO mte_cpl_bobot_versi (kode_mk, berlaku_mulai, total_pertemuan, pencocokan, dasar_dokumen, alasan_revisi, dicatat_oleh) VALUES ('MTE25424','202520262',16,'nomor','Kurikulum 2025 (Dokumen Kurikulum MTE, Tabel 5.1)','Versi awal kurikulum','seed') ON DUPLICATE KEY UPDATE pencocokan=VALUES(pencocokan), dasar_dokumen=VALUES(dasar_dokumen), alasan_revisi=VALUES(alasan_revisi);
SET @v = (SELECT id FROM mte_cpl_bobot_versi WHERE kode_mk='MTE25424' AND berlaku_mulai='202520262');
DELETE FROM mte_cpl_bobot_cpmk WHERE versi_id=@v;
INSERT INTO mte_cpl_bobot_cpmk (versi_id, no_cpmk, kode_cpl, pertemuan) VALUES
  (@v,1,'CP-07',4.0),
  (@v,2,'CP-07',4.0),
  (@v,3,'CP-07',4.0),
  (@v,4,'CP-07',4.0);
INSERT INTO mte_cpl_bobot_versi (kode_mk, berlaku_mulai, total_pertemuan, pencocokan, dasar_dokumen, alasan_revisi, dicatat_oleh) VALUES ('MTE25425','202520262',16,'nomor','Kurikulum 2025 (Dokumen Kurikulum MTE, Tabel 5.1)','Versi awal kurikulum','seed') ON DUPLICATE KEY UPDATE pencocokan=VALUES(pencocokan), dasar_dokumen=VALUES(dasar_dokumen), alasan_revisi=VALUES(alasan_revisi);
SET @v = (SELECT id FROM mte_cpl_bobot_versi WHERE kode_mk='MTE25425' AND berlaku_mulai='202520262');
DELETE FROM mte_cpl_bobot_cpmk WHERE versi_id=@v;
INSERT INTO mte_cpl_bobot_cpmk (versi_id, no_cpmk, kode_cpl, pertemuan) VALUES
  (@v,1,'CP-07',4.0),
  (@v,2,'CP-07',4.0),
  (@v,3,'CP-07',4.0),
  (@v,4,'CP-07',4.0);
INSERT INTO mte_cpl_bobot_versi (kode_mk, berlaku_mulai, total_pertemuan, pencocokan, dasar_dokumen, alasan_revisi, dicatat_oleh) VALUES ('MTE25426','202520262',16,'nomor','Kurikulum 2025 (Dokumen Kurikulum MTE, Tabel 5.1)','Versi awal kurikulum','seed') ON DUPLICATE KEY UPDATE pencocokan=VALUES(pencocokan), dasar_dokumen=VALUES(dasar_dokumen), alasan_revisi=VALUES(alasan_revisi);
SET @v = (SELECT id FROM mte_cpl_bobot_versi WHERE kode_mk='MTE25426' AND berlaku_mulai='202520262');
DELETE FROM mte_cpl_bobot_cpmk WHERE versi_id=@v;
INSERT INTO mte_cpl_bobot_cpmk (versi_id, no_cpmk, kode_cpl, pertemuan) VALUES
  (@v,1,'CP-07',4.0),
  (@v,2,'CP-07',4.0),
  (@v,3,'CP-07',4.0),
  (@v,4,'CP-07',4.0);
INSERT INTO mte_cpl_bobot_versi (kode_mk, berlaku_mulai, total_pertemuan, pencocokan, dasar_dokumen, alasan_revisi, dicatat_oleh) VALUES ('MTE25427','202520262',16,'nomor','Kurikulum 2025 (Dokumen Kurikulum MTE, Tabel 5.1)','Versi awal kurikulum','seed') ON DUPLICATE KEY UPDATE pencocokan=VALUES(pencocokan), dasar_dokumen=VALUES(dasar_dokumen), alasan_revisi=VALUES(alasan_revisi);
SET @v = (SELECT id FROM mte_cpl_bobot_versi WHERE kode_mk='MTE25427' AND berlaku_mulai='202520262');
DELETE FROM mte_cpl_bobot_cpmk WHERE versi_id=@v;
INSERT INTO mte_cpl_bobot_cpmk (versi_id, no_cpmk, kode_cpl, pertemuan) VALUES
  (@v,1,'CP-07',4.0),
  (@v,2,'CP-07',4.0),
  (@v,3,'CP-07',4.0),
  (@v,4,'CP-07',4.0);
INSERT INTO mte_cpl_bobot_versi (kode_mk, berlaku_mulai, total_pertemuan, pencocokan, dasar_dokumen, alasan_revisi, dicatat_oleh) VALUES ('MTE25428','202520262',16,'nomor','Kurikulum 2025 (Dokumen Kurikulum MTE, Tabel 5.1)','Versi awal kurikulum','seed') ON DUPLICATE KEY UPDATE pencocokan=VALUES(pencocokan), dasar_dokumen=VALUES(dasar_dokumen), alasan_revisi=VALUES(alasan_revisi);
SET @v = (SELECT id FROM mte_cpl_bobot_versi WHERE kode_mk='MTE25428' AND berlaku_mulai='202520262');
DELETE FROM mte_cpl_bobot_cpmk WHERE versi_id=@v;
INSERT INTO mte_cpl_bobot_cpmk (versi_id, no_cpmk, kode_cpl, pertemuan) VALUES
  (@v,1,'CP-07',4.0),
  (@v,2,'CP-07',4.0),
  (@v,3,'CP-07',4.0),
  (@v,4,'CP-07',4.0);
INSERT INTO mte_cpl_bobot_versi (kode_mk, berlaku_mulai, total_pertemuan, pencocokan, dasar_dokumen, alasan_revisi, dicatat_oleh) VALUES ('MTE25429','202520262',16,'nomor','Kurikulum 2025 (Dokumen Kurikulum MTE, Tabel 5.1)','Versi awal kurikulum','seed') ON DUPLICATE KEY UPDATE pencocokan=VALUES(pencocokan), dasar_dokumen=VALUES(dasar_dokumen), alasan_revisi=VALUES(alasan_revisi);
SET @v = (SELECT id FROM mte_cpl_bobot_versi WHERE kode_mk='MTE25429' AND berlaku_mulai='202520262');
DELETE FROM mte_cpl_bobot_cpmk WHERE versi_id=@v;
INSERT INTO mte_cpl_bobot_cpmk (versi_id, no_cpmk, kode_cpl, pertemuan) VALUES
  (@v,1,'CP-07',4.0),
  (@v,2,'CP-07',4.0),
  (@v,3,'CP-07',4.0),
  (@v,4,'CP-07',4.0);

COMMIT;
