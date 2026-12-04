-- =====================================================================
-- Data contoh Hitung-CPL: nilai SIA 2025/2026 Genap, 8 mahasiswa angkatan 2025,
-- 5 MK semester 1, 200 komponen nilai (dari tangkapan layar SIA).
-- BERISI DATA PRIBADI MAHASISWA: jangan di-commit ke repositori publik.
-- Jalankan SETELAH schema.sql dan seed_master.sql. Aman diulang.
-- =====================================================================
SET NAMES utf8mb4;
START TRANSACTION;

UPDATE mte_cpl_periode SET status='ditutup', ditutup_pada=NOW(), ditutup_oleh='seed', catatan='Nilai semester 1 angkatan 2025 final (closed) di SIA' WHERE kode_ta='202520262' AND status='terbuka';

INSERT INTO mte_cpl_sinkron (sumber, kode_ta, mulai, selesai, status, jumlah_mhs, jumlah_baris, catatan, dijalankan_oleh)
SELECT 'seed-tangkapan-layar','202520262',NOW(),NOW(),'berhasil',8,200,'Transkripsi manual 8 tangkapan layar SIA (Kartu Studi Mahasiswa) semester 1 angkatan 2025.','seed' FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM mte_cpl_sinkron WHERE sumber='seed-tangkapan-layar' AND kode_ta='202520262');
SET @s = (SELECT MIN(id) FROM mte_cpl_sinkron WHERE sumber='seed-tangkapan-layar' AND kode_ta='202520262');

INSERT INTO mte_cpl_mahasiswa (nim, nama, angkatan, ta_masuk, nim_sementara, sumber, sinkron_terakhir) VALUES ('H2A025001','SUPARYO',2025,'202520262',0,'sia',NOW()) ON DUPLICATE KEY UPDATE nama=VALUES(nama);
SET @m = (SELECT id FROM mte_cpl_mahasiswa WHERE nim='H2A025001');
INSERT INTO mte_cpl_nilai_komponen (mahasiswa_id, kode_ta, kode_mk, nama_mk, pengampu, urutan, komponen, no_cpmk, nilai, prosentase, sinkron_id) VALUES
  (@m,'202520262','MTE25111','Komputasi Numeris','RETNO SUPRIYANTI',1,'CPMK/Sub CPMK 01',1,87.0,25.0,@s),
  (@m,'202520262','MTE25111','Komputasi Numeris','RETNO SUPRIYANTI',2,'CPMK/Sub CPMK 02',2,90.0,25.0,@s),
  (@m,'202520262','MTE25111','Komputasi Numeris','RETNO SUPRIYANTI',3,'CPMK/Sub CPMK 03',3,90.0,25.0,@s),
  (@m,'202520262','MTE25111','Komputasi Numeris','RETNO SUPRIYANTI',4,'CPMK/Sub CPMK 04',4,90.0,25.0,@s),
  (@m,'202520262','MTE25112','Kecerdasan Buatan','MULKI INDANA ZULFA',1,'CPMK/Sub CPMK 01',1,87.75,25.0,@s),
  (@m,'202520262','MTE25112','Kecerdasan Buatan','MULKI INDANA ZULFA',2,'CPMK/Sub CPMK 02',2,86.25,25.0,@s),
  (@m,'202520262','MTE25112','Kecerdasan Buatan','MULKI INDANA ZULFA',3,'CPMK/Sub CPMK 03',3,80.8,25.0,@s),
  (@m,'202520262','MTE25112','Kecerdasan Buatan','MULKI INDANA ZULFA',4,'CPMK/Sub CPMK 04',4,84.65,25.0,@s),
  (@m,'202520262','MTE25113','Internet of Things','HARI SISWANTORO',1,'CPMK/Sub CPMK 01',1,91.0,14.28,@s),
  (@m,'202520262','MTE25113','Internet of Things','HARI SISWANTORO',2,'CPMK/Sub CPMK 02',2,84.0,21.44,@s),
  (@m,'202520262','MTE25113','Internet of Things','HARI SISWANTORO',3,'CPMK/Sub CPMK 03',3,89.0,14.28,@s),
  (@m,'202520262','MTE25113','Internet of Things','HARI SISWANTORO',4,'CPMK/Sub CPMK 04',4,80.0,14.28,@s),
  (@m,'202520262','MTE25113','Internet of Things','HARI SISWANTORO',5,'CPMK/Sub CPMK 05',5,90.0,14.28,@s),
  (@m,'202520262','MTE25113','Internet of Things','HARI SISWANTORO',6,'CPMK/Sub CPMK 06',6,85.0,21.44,@s),
  (@m,'202520262','MTE25114','Etika Profesi','ARIEF SUDARMAJI',1,'CPMK/Sub CPMK 01',1,90.0,25.0,@s),
  (@m,'202520262','MTE25114','Etika Profesi','ARIEF SUDARMAJI',2,'CPMK/Sub CPMK 04',4,84.0,15.0,@s),
  (@m,'202520262','MTE25114','Etika Profesi','ARIEF SUDARMAJI',3,'CPMK/Sub CPMK 02',2,96.0,15.0,@s),
  (@m,'202520262','MTE25114','Etika Profesi','ARIEF SUDARMAJI',4,'CPMK/Sub CPMK 03',3,100.0,15.0,@s),
  (@m,'202520262','MTE25114','Etika Profesi','ARIEF SUDARMAJI',5,'CPMK/Sub CPMK 02',2,84.0,10.0,@s),
  (@m,'202520262','MTE25114','Etika Profesi','ARIEF SUDARMAJI',6,'CPMK/Sub CPMK 04',4,100.0,10.0,@s),
  (@m,'202520262','MTE25114','Etika Profesi','ARIEF SUDARMAJI',7,'CPMK/Sub CPMK 03',3,96.0,10.0,@s),
  (@m,'202520262','MTE25115','Energi Berkelanjutan','SUROSO',1,'CPMK/Sub CPMK 01',1,88.0,25.0,@s),
  (@m,'202520262','MTE25115','Energi Berkelanjutan','SUROSO',2,'CPMK/Sub CPMK 02',2,90.0,25.0,@s),
  (@m,'202520262','MTE25115','Energi Berkelanjutan','SUROSO',3,'CPMK/Sub CPMK 03',3,90.0,25.0,@s),
  (@m,'202520262','MTE25115','Energi Berkelanjutan','SUROSO',4,'CPMK/Sub CPMK 04',4,90.0,25.0,@s)
ON DUPLICATE KEY UPDATE komponen=VALUES(komponen), no_cpmk=VALUES(no_cpmk), nilai=VALUES(nilai), prosentase=VALUES(prosentase), pengampu=VALUES(pengampu);

INSERT INTO mte_cpl_mahasiswa (nim, nama, angkatan, ta_masuk, nim_sementara, sumber, sinkron_terakhir) VALUES ('H2A025003','ABI TAUFIQ',2025,'202520262',0,'sia',NOW()) ON DUPLICATE KEY UPDATE nama=VALUES(nama);
SET @m = (SELECT id FROM mte_cpl_mahasiswa WHERE nim='H2A025003');
INSERT INTO mte_cpl_nilai_komponen (mahasiswa_id, kode_ta, kode_mk, nama_mk, pengampu, urutan, komponen, no_cpmk, nilai, prosentase, sinkron_id) VALUES
  (@m,'202520262','MTE25111','Komputasi Numeris','RETNO SUPRIYANTI',1,'CPMK/Sub CPMK 01',1,87.0,25.0,@s),
  (@m,'202520262','MTE25111','Komputasi Numeris','RETNO SUPRIYANTI',2,'CPMK/Sub CPMK 02',2,90.0,25.0,@s),
  (@m,'202520262','MTE25111','Komputasi Numeris','RETNO SUPRIYANTI',3,'CPMK/Sub CPMK 03',3,90.0,25.0,@s),
  (@m,'202520262','MTE25111','Komputasi Numeris','RETNO SUPRIYANTI',4,'CPMK/Sub CPMK 04',4,90.0,25.0,@s),
  (@m,'202520262','MTE25112','Kecerdasan Buatan','MULKI INDANA ZULFA',1,'CPMK/Sub CPMK 01',1,79.35,25.0,@s),
  (@m,'202520262','MTE25112','Kecerdasan Buatan','MULKI INDANA ZULFA',2,'CPMK/Sub CPMK 02',2,84.3,25.0,@s),
  (@m,'202520262','MTE25112','Kecerdasan Buatan','MULKI INDANA ZULFA',3,'CPMK/Sub CPMK 03',3,82.8,25.0,@s),
  (@m,'202520262','MTE25112','Kecerdasan Buatan','MULKI INDANA ZULFA',4,'CPMK/Sub CPMK 04',4,87.5,25.0,@s),
  (@m,'202520262','MTE25113','Internet of Things','HARI SISWANTORO',1,'CPMK/Sub CPMK 01',1,87.5,14.28,@s),
  (@m,'202520262','MTE25113','Internet of Things','HARI SISWANTORO',2,'CPMK/Sub CPMK 02',2,86.0,21.44,@s),
  (@m,'202520262','MTE25113','Internet of Things','HARI SISWANTORO',3,'CPMK/Sub CPMK 03',3,83.5,14.28,@s),
  (@m,'202520262','MTE25113','Internet of Things','HARI SISWANTORO',4,'CPMK/Sub CPMK 04',4,88.0,14.28,@s),
  (@m,'202520262','MTE25113','Internet of Things','HARI SISWANTORO',5,'CPMK/Sub CPMK 05',5,90.5,14.28,@s),
  (@m,'202520262','MTE25113','Internet of Things','HARI SISWANTORO',6,'CPMK/Sub CPMK 06',6,85.0,21.44,@s),
  (@m,'202520262','MTE25114','Etika Profesi','ARIEF SUDARMAJI',1,'CPMK/Sub CPMK 01',1,85.0,25.0,@s),
  (@m,'202520262','MTE25114','Etika Profesi','ARIEF SUDARMAJI',2,'CPMK/Sub CPMK 04',4,84.0,15.0,@s),
  (@m,'202520262','MTE25114','Etika Profesi','ARIEF SUDARMAJI',3,'CPMK/Sub CPMK 02',2,94.0,15.0,@s),
  (@m,'202520262','MTE25114','Etika Profesi','ARIEF SUDARMAJI',4,'CPMK/Sub CPMK 03',3,97.0,15.0,@s),
  (@m,'202520262','MTE25114','Etika Profesi','ARIEF SUDARMAJI',5,'CPMK/Sub CPMK 02',2,84.0,10.0,@s),
  (@m,'202520262','MTE25114','Etika Profesi','ARIEF SUDARMAJI',6,'CPMK/Sub CPMK 04',4,97.0,10.0,@s),
  (@m,'202520262','MTE25114','Etika Profesi','ARIEF SUDARMAJI',7,'CPMK/Sub CPMK 03',3,94.0,10.0,@s),
  (@m,'202520262','MTE25115','Energi Berkelanjutan','SUROSO',1,'CPMK/Sub CPMK 01',1,85.0,25.0,@s),
  (@m,'202520262','MTE25115','Energi Berkelanjutan','SUROSO',2,'CPMK/Sub CPMK 02',2,90.0,25.0,@s),
  (@m,'202520262','MTE25115','Energi Berkelanjutan','SUROSO',3,'CPMK/Sub CPMK 03',3,90.0,25.0,@s),
  (@m,'202520262','MTE25115','Energi Berkelanjutan','SUROSO',4,'CPMK/Sub CPMK 04',4,90.0,25.0,@s)
ON DUPLICATE KEY UPDATE komponen=VALUES(komponen), no_cpmk=VALUES(no_cpmk), nilai=VALUES(nilai), prosentase=VALUES(prosentase), pengampu=VALUES(pengampu);

INSERT INTO mte_cpl_mahasiswa (nim, nama, angkatan, ta_masuk, nim_sementara, sumber, sinkron_terakhir) VALUES ('H2A025004','INDRA SAPUTRA ANGGANDANU',2025,'202520262',0,'sia',NOW()) ON DUPLICATE KEY UPDATE nama=VALUES(nama);
SET @m = (SELECT id FROM mte_cpl_mahasiswa WHERE nim='H2A025004');
INSERT INTO mte_cpl_nilai_komponen (mahasiswa_id, kode_ta, kode_mk, nama_mk, pengampu, urutan, komponen, no_cpmk, nilai, prosentase, sinkron_id) VALUES
  (@m,'202520262','MTE25111','Komputasi Numeris','RETNO SUPRIYANTI',1,'CPMK/Sub CPMK 01',1,90.0,25.0,@s),
  (@m,'202520262','MTE25111','Komputasi Numeris','RETNO SUPRIYANTI',2,'CPMK/Sub CPMK 02',2,90.0,25.0,@s),
  (@m,'202520262','MTE25111','Komputasi Numeris','RETNO SUPRIYANTI',3,'CPMK/Sub CPMK 03',3,90.0,25.0,@s),
  (@m,'202520262','MTE25111','Komputasi Numeris','RETNO SUPRIYANTI',4,'CPMK/Sub CPMK 04',4,90.0,25.0,@s),
  (@m,'202520262','MTE25112','Kecerdasan Buatan','MULKI INDANA ZULFA',1,'CPMK/Sub CPMK 01',1,83.55,25.0,@s),
  (@m,'202520262','MTE25112','Kecerdasan Buatan','MULKI INDANA ZULFA',2,'CPMK/Sub CPMK 02',2,86.1,25.0,@s),
  (@m,'202520262','MTE25112','Kecerdasan Buatan','MULKI INDANA ZULFA',3,'CPMK/Sub CPMK 03',3,83.2,25.0,@s),
  (@m,'202520262','MTE25112','Kecerdasan Buatan','MULKI INDANA ZULFA',4,'CPMK/Sub CPMK 04',4,86.5,25.0,@s),
  (@m,'202520262','MTE25113','Internet of Things','HARI SISWANTORO',1,'CPMK/Sub CPMK 01',1,91.0,14.28,@s),
  (@m,'202520262','MTE25113','Internet of Things','HARI SISWANTORO',2,'CPMK/Sub CPMK 02',2,90.0,21.44,@s),
  (@m,'202520262','MTE25113','Internet of Things','HARI SISWANTORO',3,'CPMK/Sub CPMK 03',3,89.5,14.28,@s),
  (@m,'202520262','MTE25113','Internet of Things','HARI SISWANTORO',4,'CPMK/Sub CPMK 04',4,90.0,14.28,@s),
  (@m,'202520262','MTE25113','Internet of Things','HARI SISWANTORO',5,'CPMK/Sub CPMK 05',5,90.0,14.28,@s),
  (@m,'202520262','MTE25113','Internet of Things','HARI SISWANTORO',6,'CPMK/Sub CPMK 06',6,85.0,21.44,@s),
  (@m,'202520262','MTE25114','Etika Profesi','ARIEF SUDARMAJI',1,'CPMK/Sub CPMK 01',1,85.0,25.0,@s),
  (@m,'202520262','MTE25114','Etika Profesi','ARIEF SUDARMAJI',2,'CPMK/Sub CPMK 04',4,90.0,15.0,@s),
  (@m,'202520262','MTE25114','Etika Profesi','ARIEF SUDARMAJI',3,'CPMK/Sub CPMK 02',2,94.0,15.0,@s),
  (@m,'202520262','MTE25114','Etika Profesi','ARIEF SUDARMAJI',4,'CPMK/Sub CPMK 03',3,100.0,15.0,@s),
  (@m,'202520262','MTE25114','Etika Profesi','ARIEF SUDARMAJI',5,'CPMK/Sub CPMK 02',2,90.0,10.0,@s),
  (@m,'202520262','MTE25114','Etika Profesi','ARIEF SUDARMAJI',6,'CPMK/Sub CPMK 04',4,100.0,10.0,@s),
  (@m,'202520262','MTE25114','Etika Profesi','ARIEF SUDARMAJI',7,'CPMK/Sub CPMK 03',3,94.0,10.0,@s),
  (@m,'202520262','MTE25115','Energi Berkelanjutan','SUROSO',1,'CPMK/Sub CPMK 01',1,86.0,25.0,@s),
  (@m,'202520262','MTE25115','Energi Berkelanjutan','SUROSO',2,'CPMK/Sub CPMK 02',2,90.0,25.0,@s),
  (@m,'202520262','MTE25115','Energi Berkelanjutan','SUROSO',3,'CPMK/Sub CPMK 03',3,90.0,25.0,@s),
  (@m,'202520262','MTE25115','Energi Berkelanjutan','SUROSO',4,'CPMK/Sub CPMK 04',4,90.0,25.0,@s)
ON DUPLICATE KEY UPDATE komponen=VALUES(komponen), no_cpmk=VALUES(no_cpmk), nilai=VALUES(nilai), prosentase=VALUES(prosentase), pengampu=VALUES(pengampu);

INSERT INTO mte_cpl_mahasiswa (nim, nama, angkatan, ta_masuk, nim_sementara, sumber, sinkron_terakhir) VALUES ('H2A025007','RASYID HIDAYAT MATONDANG',2025,'202520262',0,'sia',NOW()) ON DUPLICATE KEY UPDATE nama=VALUES(nama);
SET @m = (SELECT id FROM mte_cpl_mahasiswa WHERE nim='H2A025007');
INSERT INTO mte_cpl_nilai_komponen (mahasiswa_id, kode_ta, kode_mk, nama_mk, pengampu, urutan, komponen, no_cpmk, nilai, prosentase, sinkron_id) VALUES
  (@m,'202520262','MTE25111','Komputasi Numeris','RETNO SUPRIYANTI',1,'CPMK/Sub CPMK 01',1,85.0,25.0,@s),
  (@m,'202520262','MTE25111','Komputasi Numeris','RETNO SUPRIYANTI',2,'CPMK/Sub CPMK 02',2,90.0,25.0,@s),
  (@m,'202520262','MTE25111','Komputasi Numeris','RETNO SUPRIYANTI',3,'CPMK/Sub CPMK 03',3,90.0,25.0,@s),
  (@m,'202520262','MTE25111','Komputasi Numeris','RETNO SUPRIYANTI',4,'CPMK/Sub CPMK 04',4,90.0,25.0,@s),
  (@m,'202520262','MTE25112','Kecerdasan Buatan','MULKI INDANA ZULFA',1,'CPMK/Sub CPMK 01',1,78.75,25.0,@s),
  (@m,'202520262','MTE25112','Kecerdasan Buatan','MULKI INDANA ZULFA',2,'CPMK/Sub CPMK 02',2,79.05,25.0,@s),
  (@m,'202520262','MTE25112','Kecerdasan Buatan','MULKI INDANA ZULFA',3,'CPMK/Sub CPMK 03',3,80.5,25.0,@s),
  (@m,'202520262','MTE25112','Kecerdasan Buatan','MULKI INDANA ZULFA',4,'CPMK/Sub CPMK 04',4,81.9,25.0,@s),
  (@m,'202520262','MTE25113','Internet of Things','HARI SISWANTORO',1,'CPMK/Sub CPMK 01',1,86.5,14.28,@s),
  (@m,'202520262','MTE25113','Internet of Things','HARI SISWANTORO',2,'CPMK/Sub CPMK 02',2,82.67,21.44,@s),
  (@m,'202520262','MTE25113','Internet of Things','HARI SISWANTORO',3,'CPMK/Sub CPMK 03',3,89.5,14.28,@s),
  (@m,'202520262','MTE25113','Internet of Things','HARI SISWANTORO',4,'CPMK/Sub CPMK 04',4,78.0,14.28,@s),
  (@m,'202520262','MTE25113','Internet of Things','HARI SISWANTORO',5,'CPMK/Sub CPMK 05',5,84.5,14.28,@s),
  (@m,'202520262','MTE25113','Internet of Things','HARI SISWANTORO',6,'CPMK/Sub CPMK 06',6,79.0,21.44,@s),
  (@m,'202520262','MTE25114','Etika Profesi','ARIEF SUDARMAJI',1,'CPMK/Sub CPMK 01',1,85.0,25.0,@s),
  (@m,'202520262','MTE25114','Etika Profesi','ARIEF SUDARMAJI',2,'CPMK/Sub CPMK 04',4,82.0,15.0,@s),
  (@m,'202520262','MTE25114','Etika Profesi','ARIEF SUDARMAJI',3,'CPMK/Sub CPMK 02',2,94.0,15.0,@s),
  (@m,'202520262','MTE25114','Etika Profesi','ARIEF SUDARMAJI',4,'CPMK/Sub CPMK 03',3,100.0,15.0,@s),
  (@m,'202520262','MTE25114','Etika Profesi','ARIEF SUDARMAJI',5,'CPMK/Sub CPMK 02',2,82.0,10.0,@s),
  (@m,'202520262','MTE25114','Etika Profesi','ARIEF SUDARMAJI',6,'CPMK/Sub CPMK 04',4,100.0,10.0,@s),
  (@m,'202520262','MTE25114','Etika Profesi','ARIEF SUDARMAJI',7,'CPMK/Sub CPMK 03',3,94.0,10.0,@s),
  (@m,'202520262','MTE25115','Energi Berkelanjutan','SUROSO',1,'CPMK/Sub CPMK 01',1,83.0,25.0,@s),
  (@m,'202520262','MTE25115','Energi Berkelanjutan','SUROSO',2,'CPMK/Sub CPMK 02',2,86.0,25.0,@s),
  (@m,'202520262','MTE25115','Energi Berkelanjutan','SUROSO',3,'CPMK/Sub CPMK 03',3,90.0,25.0,@s),
  (@m,'202520262','MTE25115','Energi Berkelanjutan','SUROSO',4,'CPMK/Sub CPMK 04',4,90.0,25.0,@s)
ON DUPLICATE KEY UPDATE komponen=VALUES(komponen), no_cpmk=VALUES(no_cpmk), nilai=VALUES(nilai), prosentase=VALUES(prosentase), pengampu=VALUES(pengampu);

INSERT INTO mte_cpl_mahasiswa (nim, nama, angkatan, ta_masuk, nim_sementara, sumber, sinkron_terakhir) VALUES ('H2A025008','RIO FERIANTO',2025,'202520262',0,'sia',NOW()) ON DUPLICATE KEY UPDATE nama=VALUES(nama);
SET @m = (SELECT id FROM mte_cpl_mahasiswa WHERE nim='H2A025008');
INSERT INTO mte_cpl_nilai_komponen (mahasiswa_id, kode_ta, kode_mk, nama_mk, pengampu, urutan, komponen, no_cpmk, nilai, prosentase, sinkron_id) VALUES
  (@m,'202520262','MTE25111','Komputasi Numeris','RETNO SUPRIYANTI',1,'CPMK/Sub CPMK 01',1,87.0,25.0,@s),
  (@m,'202520262','MTE25111','Komputasi Numeris','RETNO SUPRIYANTI',2,'CPMK/Sub CPMK 02',2,90.0,25.0,@s),
  (@m,'202520262','MTE25111','Komputasi Numeris','RETNO SUPRIYANTI',3,'CPMK/Sub CPMK 03',3,90.0,25.0,@s),
  (@m,'202520262','MTE25111','Komputasi Numeris','RETNO SUPRIYANTI',4,'CPMK/Sub CPMK 04',4,90.0,25.0,@s),
  (@m,'202520262','MTE25112','Kecerdasan Buatan','MULKI INDANA ZULFA',1,'CPMK/Sub CPMK 01',1,79.35,25.0,@s),
  (@m,'202520262','MTE25112','Kecerdasan Buatan','MULKI INDANA ZULFA',2,'CPMK/Sub CPMK 02',2,81.0,25.0,@s),
  (@m,'202520262','MTE25112','Kecerdasan Buatan','MULKI INDANA ZULFA',3,'CPMK/Sub CPMK 03',3,83.2,25.0,@s),
  (@m,'202520262','MTE25112','Kecerdasan Buatan','MULKI INDANA ZULFA',4,'CPMK/Sub CPMK 04',4,76.5,25.0,@s),
  (@m,'202520262','MTE25113','Internet of Things','HARI SISWANTORO',1,'CPMK/Sub CPMK 01',1,89.0,14.28,@s),
  (@m,'202520262','MTE25113','Internet of Things','HARI SISWANTORO',2,'CPMK/Sub CPMK 02',2,88.33,21.44,@s),
  (@m,'202520262','MTE25113','Internet of Things','HARI SISWANTORO',3,'CPMK/Sub CPMK 03',3,89.0,14.28,@s),
  (@m,'202520262','MTE25113','Internet of Things','HARI SISWANTORO',4,'CPMK/Sub CPMK 04',4,78.0,14.28,@s),
  (@m,'202520262','MTE25113','Internet of Things','HARI SISWANTORO',5,'CPMK/Sub CPMK 05',5,89.5,14.28,@s),
  (@m,'202520262','MTE25113','Internet of Things','HARI SISWANTORO',6,'CPMK/Sub CPMK 06',6,79.0,21.44,@s),
  (@m,'202520262','MTE25114','Etika Profesi','ARIEF SUDARMAJI',1,'CPMK/Sub CPMK 01',1,85.0,25.0,@s),
  (@m,'202520262','MTE25114','Etika Profesi','ARIEF SUDARMAJI',2,'CPMK/Sub CPMK 04',4,82.0,15.0,@s),
  (@m,'202520262','MTE25114','Etika Profesi','ARIEF SUDARMAJI',3,'CPMK/Sub CPMK 02',2,94.0,15.0,@s),
  (@m,'202520262','MTE25114','Etika Profesi','ARIEF SUDARMAJI',4,'CPMK/Sub CPMK 03',3,100.0,15.0,@s),
  (@m,'202520262','MTE25114','Etika Profesi','ARIEF SUDARMAJI',5,'CPMK/Sub CPMK 02',2,82.0,10.0,@s),
  (@m,'202520262','MTE25114','Etika Profesi','ARIEF SUDARMAJI',6,'CPMK/Sub CPMK 04',4,100.0,10.0,@s),
  (@m,'202520262','MTE25114','Etika Profesi','ARIEF SUDARMAJI',7,'CPMK/Sub CPMK 03',3,94.0,10.0,@s),
  (@m,'202520262','MTE25115','Energi Berkelanjutan','SUROSO',1,'CPMK/Sub CPMK 01',1,86.0,25.0,@s),
  (@m,'202520262','MTE25115','Energi Berkelanjutan','SUROSO',2,'CPMK/Sub CPMK 02',2,90.0,25.0,@s),
  (@m,'202520262','MTE25115','Energi Berkelanjutan','SUROSO',3,'CPMK/Sub CPMK 03',3,90.0,25.0,@s),
  (@m,'202520262','MTE25115','Energi Berkelanjutan','SUROSO',4,'CPMK/Sub CPMK 04',4,86.0,25.0,@s)
ON DUPLICATE KEY UPDATE komponen=VALUES(komponen), no_cpmk=VALUES(no_cpmk), nilai=VALUES(nilai), prosentase=VALUES(prosentase), pengampu=VALUES(pengampu);

INSERT INTO mte_cpl_mahasiswa (nim, nama, angkatan, ta_masuk, nim_sementara, sumber, sinkron_terakhir) VALUES ('H2A025002','RIYADI',2025,'202520262',0,'sia',NOW()) ON DUPLICATE KEY UPDATE nama=VALUES(nama);
SET @m = (SELECT id FROM mte_cpl_mahasiswa WHERE nim='H2A025002');
INSERT INTO mte_cpl_nilai_komponen (mahasiswa_id, kode_ta, kode_mk, nama_mk, pengampu, urutan, komponen, no_cpmk, nilai, prosentase, sinkron_id) VALUES
  (@m,'202520262','MTE25111','Komputasi Numeris','RETNO SUPRIYANTI',1,'CPMK/Sub CPMK 01',1,90.0,25.0,@s),
  (@m,'202520262','MTE25111','Komputasi Numeris','RETNO SUPRIYANTI',2,'CPMK/Sub CPMK 02',2,90.0,25.0,@s),
  (@m,'202520262','MTE25111','Komputasi Numeris','RETNO SUPRIYANTI',3,'CPMK/Sub CPMK 03',3,90.0,25.0,@s),
  (@m,'202520262','MTE25111','Komputasi Numeris','RETNO SUPRIYANTI',4,'CPMK/Sub CPMK 04',4,90.0,25.0,@s),
  (@m,'202520262','MTE25112','Kecerdasan Buatan','MULKI INDANA ZULFA',1,'CPMK/Sub CPMK 01',1,87.75,25.0,@s),
  (@m,'202520262','MTE25112','Kecerdasan Buatan','MULKI INDANA ZULFA',2,'CPMK/Sub CPMK 02',2,86.55,25.0,@s),
  (@m,'202520262','MTE25112','Kecerdasan Buatan','MULKI INDANA ZULFA',3,'CPMK/Sub CPMK 03',3,88.7,25.0,@s),
  (@m,'202520262','MTE25112','Kecerdasan Buatan','MULKI INDANA ZULFA',4,'CPMK/Sub CPMK 04',4,88.57,25.0,@s),
  (@m,'202520262','MTE25113','Internet of Things','HARI SISWANTORO',1,'CPMK/Sub CPMK 01',1,91.0,14.28,@s),
  (@m,'202520262','MTE25113','Internet of Things','HARI SISWANTORO',2,'CPMK/Sub CPMK 02',2,91.0,21.44,@s),
  (@m,'202520262','MTE25113','Internet of Things','HARI SISWANTORO',3,'CPMK/Sub CPMK 03',3,92.0,14.28,@s),
  (@m,'202520262','MTE25113','Internet of Things','HARI SISWANTORO',4,'CPMK/Sub CPMK 04',4,90.0,14.28,@s),
  (@m,'202520262','MTE25113','Internet of Things','HARI SISWANTORO',5,'CPMK/Sub CPMK 05',5,91.5,14.28,@s),
  (@m,'202520262','MTE25113','Internet of Things','HARI SISWANTORO',6,'CPMK/Sub CPMK 06',6,88.0,21.44,@s),
  (@m,'202520262','MTE25114','Etika Profesi','ARIEF SUDARMAJI',1,'CPMK/Sub CPMK 01',1,90.0,25.0,@s),
  (@m,'202520262','MTE25114','Etika Profesi','ARIEF SUDARMAJI',2,'CPMK/Sub CPMK 04',4,93.0,15.0,@s),
  (@m,'202520262','MTE25114','Etika Profesi','ARIEF SUDARMAJI',3,'CPMK/Sub CPMK 02',2,96.0,15.0,@s),
  (@m,'202520262','MTE25114','Etika Profesi','ARIEF SUDARMAJI',4,'CPMK/Sub CPMK 03',3,100.0,15.0,@s),
  (@m,'202520262','MTE25114','Etika Profesi','ARIEF SUDARMAJI',5,'CPMK/Sub CPMK 02',2,93.0,10.0,@s),
  (@m,'202520262','MTE25114','Etika Profesi','ARIEF SUDARMAJI',6,'CPMK/Sub CPMK 04',4,100.0,10.0,@s),
  (@m,'202520262','MTE25114','Etika Profesi','ARIEF SUDARMAJI',7,'CPMK/Sub CPMK 03',3,96.0,10.0,@s),
  (@m,'202520262','MTE25115','Energi Berkelanjutan','SUROSO',1,'CPMK/Sub CPMK 01',1,90.0,25.0,@s),
  (@m,'202520262','MTE25115','Energi Berkelanjutan','SUROSO',2,'CPMK/Sub CPMK 02',2,90.0,25.0,@s),
  (@m,'202520262','MTE25115','Energi Berkelanjutan','SUROSO',3,'CPMK/Sub CPMK 03',3,90.0,25.0,@s),
  (@m,'202520262','MTE25115','Energi Berkelanjutan','SUROSO',4,'CPMK/Sub CPMK 04',4,90.0,25.0,@s)
ON DUPLICATE KEY UPDATE komponen=VALUES(komponen), no_cpmk=VALUES(no_cpmk), nilai=VALUES(nilai), prosentase=VALUES(prosentase), pengampu=VALUES(pengampu);

INSERT INTO mte_cpl_mahasiswa (nim, nama, angkatan, ta_masuk, nim_sementara, sumber, sinkron_terakhir) VALUES ('H2A025005','ALAIN',2025,'202520262',0,'sia',NOW()) ON DUPLICATE KEY UPDATE nama=VALUES(nama);
SET @m = (SELECT id FROM mte_cpl_mahasiswa WHERE nim='H2A025005');
INSERT INTO mte_cpl_nilai_komponen (mahasiswa_id, kode_ta, kode_mk, nama_mk, pengampu, urutan, komponen, no_cpmk, nilai, prosentase, sinkron_id) VALUES
  (@m,'202520262','MTE25111','Komputasi Numeris','RETNO SUPRIYANTI',1,'CPMK/Sub CPMK 01',1,88.0,25.0,@s),
  (@m,'202520262','MTE25111','Komputasi Numeris','RETNO SUPRIYANTI',2,'CPMK/Sub CPMK 02',2,90.0,25.0,@s),
  (@m,'202520262','MTE25111','Komputasi Numeris','RETNO SUPRIYANTI',3,'CPMK/Sub CPMK 03',3,90.0,25.0,@s),
  (@m,'202520262','MTE25111','Komputasi Numeris','RETNO SUPRIYANTI',4,'CPMK/Sub CPMK 04',4,90.0,25.0,@s),
  (@m,'202520262','MTE25112','Kecerdasan Buatan','MULKI INDANA ZULFA',1,'CPMK/Sub CPMK 01',1,84.15,25.0,@s),
  (@m,'202520262','MTE25112','Kecerdasan Buatan','MULKI INDANA ZULFA',2,'CPMK/Sub CPMK 02',2,82.5,25.0,@s),
  (@m,'202520262','MTE25112','Kecerdasan Buatan','MULKI INDANA ZULFA',3,'CPMK/Sub CPMK 03',3,86.2,25.0,@s),
  (@m,'202520262','MTE25112','Kecerdasan Buatan','MULKI INDANA ZULFA',4,'CPMK/Sub CPMK 04',4,88.65,25.0,@s),
  (@m,'202520262','MTE25113','Internet of Things','HARI SISWANTORO',1,'CPMK/Sub CPMK 01',1,90.0,14.28,@s),
  (@m,'202520262','MTE25113','Internet of Things','HARI SISWANTORO',2,'CPMK/Sub CPMK 02',2,90.67,21.44,@s),
  (@m,'202520262','MTE25113','Internet of Things','HARI SISWANTORO',3,'CPMK/Sub CPMK 03',3,90.0,14.28,@s),
  (@m,'202520262','MTE25113','Internet of Things','HARI SISWANTORO',4,'CPMK/Sub CPMK 04',4,79.0,14.28,@s),
  (@m,'202520262','MTE25113','Internet of Things','HARI SISWANTORO',5,'CPMK/Sub CPMK 05',5,88.5,14.28,@s),
  (@m,'202520262','MTE25113','Internet of Things','HARI SISWANTORO',6,'CPMK/Sub CPMK 06',6,81.0,21.44,@s),
  (@m,'202520262','MTE25114','Etika Profesi','ARIEF SUDARMAJI',1,'CPMK/Sub CPMK 01',1,85.0,25.0,@s),
  (@m,'202520262','MTE25114','Etika Profesi','ARIEF SUDARMAJI',2,'CPMK/Sub CPMK 04',4,82.0,15.0,@s),
  (@m,'202520262','MTE25114','Etika Profesi','ARIEF SUDARMAJI',3,'CPMK/Sub CPMK 02',2,94.0,15.0,@s),
  (@m,'202520262','MTE25114','Etika Profesi','ARIEF SUDARMAJI',4,'CPMK/Sub CPMK 03',3,100.0,15.0,@s),
  (@m,'202520262','MTE25114','Etika Profesi','ARIEF SUDARMAJI',5,'CPMK/Sub CPMK 02',2,82.0,10.0,@s),
  (@m,'202520262','MTE25114','Etika Profesi','ARIEF SUDARMAJI',6,'CPMK/Sub CPMK 04',4,100.0,10.0,@s),
  (@m,'202520262','MTE25114','Etika Profesi','ARIEF SUDARMAJI',7,'CPMK/Sub CPMK 03',3,94.0,10.0,@s),
  (@m,'202520262','MTE25115','Energi Berkelanjutan','SUROSO',1,'CPMK/Sub CPMK 01',1,86.0,25.0,@s),
  (@m,'202520262','MTE25115','Energi Berkelanjutan','SUROSO',2,'CPMK/Sub CPMK 02',2,86.0,25.0,@s),
  (@m,'202520262','MTE25115','Energi Berkelanjutan','SUROSO',3,'CPMK/Sub CPMK 03',3,90.0,25.0,@s),
  (@m,'202520262','MTE25115','Energi Berkelanjutan','SUROSO',4,'CPMK/Sub CPMK 04',4,88.0,25.0,@s)
ON DUPLICATE KEY UPDATE komponen=VALUES(komponen), no_cpmk=VALUES(no_cpmk), nilai=VALUES(nilai), prosentase=VALUES(prosentase), pengampu=VALUES(pengampu);

INSERT INTO mte_cpl_mahasiswa (nim, nama, angkatan, ta_masuk, nim_sementara, sumber, sinkron_terakhir) VALUES ('H2A025006','RAFIF',2025,'202520262',0,'sia',NOW()) ON DUPLICATE KEY UPDATE nama=VALUES(nama);
SET @m = (SELECT id FROM mte_cpl_mahasiswa WHERE nim='H2A025006');
INSERT INTO mte_cpl_nilai_komponen (mahasiswa_id, kode_ta, kode_mk, nama_mk, pengampu, urutan, komponen, no_cpmk, nilai, prosentase, sinkron_id) VALUES
  (@m,'202520262','MTE25111','Komputasi Numeris','RETNO SUPRIYANTI',1,'CPMK/Sub CPMK 01',1,80.0,25.0,@s),
  (@m,'202520262','MTE25111','Komputasi Numeris','RETNO SUPRIYANTI',2,'CPMK/Sub CPMK 02',2,90.0,25.0,@s),
  (@m,'202520262','MTE25111','Komputasi Numeris','RETNO SUPRIYANTI',3,'CPMK/Sub CPMK 03',3,87.0,25.0,@s),
  (@m,'202520262','MTE25111','Komputasi Numeris','RETNO SUPRIYANTI',4,'CPMK/Sub CPMK 04',4,85.0,25.0,@s),
  (@m,'202520262','MTE25112','Kecerdasan Buatan','MULKI INDANA ZULFA',1,'CPMK/Sub CPMK 01',1,73.5,25.0,@s),
  (@m,'202520262','MTE25112','Kecerdasan Buatan','MULKI INDANA ZULFA',2,'CPMK/Sub CPMK 02',2,77.1,25.0,@s),
  (@m,'202520262','MTE25112','Kecerdasan Buatan','MULKI INDANA ZULFA',3,'CPMK/Sub CPMK 03',3,70.0,25.0,@s),
  (@m,'202520262','MTE25112','Kecerdasan Buatan','MULKI INDANA ZULFA',4,'CPMK/Sub CPMK 04',4,70.0,25.0,@s),
  (@m,'202520262','MTE25113','Internet of Things','HARI SISWANTORO',1,'CPMK/Sub CPMK 01',1,78.0,14.28,@s),
  (@m,'202520262','MTE25113','Internet of Things','HARI SISWANTORO',2,'CPMK/Sub CPMK 02',2,78.67,21.44,@s),
  (@m,'202520262','MTE25113','Internet of Things','HARI SISWANTORO',3,'CPMK/Sub CPMK 03',3,78.0,14.28,@s),
  (@m,'202520262','MTE25113','Internet of Things','HARI SISWANTORO',4,'CPMK/Sub CPMK 04',4,78.0,14.28,@s),
  (@m,'202520262','MTE25113','Internet of Things','HARI SISWANTORO',5,'CPMK/Sub CPMK 05',5,76.0,14.28,@s),
  (@m,'202520262','MTE25113','Internet of Things','HARI SISWANTORO',6,'CPMK/Sub CPMK 06',6,80.0,21.44,@s),
  (@m,'202520262','MTE25114','Etika Profesi','ARIEF SUDARMAJI',1,'CPMK/Sub CPMK 01',1,80.0,25.0,@s),
  (@m,'202520262','MTE25114','Etika Profesi','ARIEF SUDARMAJI',2,'CPMK/Sub CPMK 04',4,82.0,15.0,@s),
  (@m,'202520262','MTE25114','Etika Profesi','ARIEF SUDARMAJI',3,'CPMK/Sub CPMK 02',2,90.0,15.0,@s),
  (@m,'202520262','MTE25114','Etika Profesi','ARIEF SUDARMAJI',4,'CPMK/Sub CPMK 03',3,100.0,15.0,@s),
  (@m,'202520262','MTE25114','Etika Profesi','ARIEF SUDARMAJI',5,'CPMK/Sub CPMK 02',2,82.0,10.0,@s),
  (@m,'202520262','MTE25114','Etika Profesi','ARIEF SUDARMAJI',6,'CPMK/Sub CPMK 04',4,100.0,10.0,@s),
  (@m,'202520262','MTE25114','Etika Profesi','ARIEF SUDARMAJI',7,'CPMK/Sub CPMK 03',3,90.0,10.0,@s),
  (@m,'202520262','MTE25115','Energi Berkelanjutan','SUROSO',1,'CPMK/Sub CPMK 01',1,72.0,25.0,@s),
  (@m,'202520262','MTE25115','Energi Berkelanjutan','SUROSO',2,'CPMK/Sub CPMK 02',2,76.0,25.0,@s),
  (@m,'202520262','MTE25115','Energi Berkelanjutan','SUROSO',3,'CPMK/Sub CPMK 03',3,87.0,25.0,@s),
  (@m,'202520262','MTE25115','Energi Berkelanjutan','SUROSO',4,'CPMK/Sub CPMK 04',4,85.0,25.0,@s)
ON DUPLICATE KEY UPDATE komponen=VALUES(komponen), no_cpmk=VALUES(no_cpmk), nilai=VALUES(nilai), prosentase=VALUES(prosentase), pengampu=VALUES(pengampu);

COMMIT;
