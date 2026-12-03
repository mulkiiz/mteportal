# Hitung-CPL · Portal MTE Unsoed

Modul admin untuk menghitung capaian CPL per mahasiswa dan per angkatan dari nilai komponen CPMK di SIA.
URL: `/mte/hitung-cpl/` (tombol **Hitung-CPL** di header Dashboard Pengelola). Wajib login admin portal.

## Pemasangan & pembaruan (tanpa impor SQL manual)
- **Pertama kali:** buka Hitung-CPL → **Pasang tabel & master kurikulum** (server; tanpa data mahasiswa) atau **Pasang dengan data contoh** (7 mahasiswa angkatan 2025, untuk latihan). Modul menjalankan `schema.sql` + `seed_master.sql` (+ `seed_contoh_202520262.sql` bila ada) sendiri.
- **Setelah modul diperbarui:** struktur tabel diperbarui otomatis saat halaman dibuka (penanda `versi_skema` di `mte_cpl_pengaturan`).
- **Kosongkan data mahasiswa:** Setting prodi → *Kosongkan data mahasiswa* (ketik `RESET`). Menghapus mahasiswa, nilai, kunci, log; **master bobot (termasuk revisi) dan pengaturan dipertahankan**; semester yang dipakai master bobot dibuka kembali.
- Hosting yang akun aplikasinya tidak boleh membuat tabel: impor `schema.sql` lalu `seed_master.sql` sekali lewat phpMyAdmin, dan jalankan baris GRANT di akhir `schema.sql`.
- `seed_contoh_202520262.sql` berisi nama, NIM, dan nilai 7 mahasiswa asli: **hanya untuk latihan lokal, tidak ikut repositori** (di-`.gitignore`).

## Menu
| Tab | Isi |
|---|---|
| Capaian prodi | Ringkasan (angkatan, jumlah mahasiswa, sinkron semester terakhir, ambang, target), capaian CPL **per angkatan**, diagram batang + laba-laba antar angkatan, unduh CSV |
| Per mahasiswa | Matriks CPL; rincian per MK/CPMK dan **input nilai remedial** |
| Sinkron akhir semester | Alur 4 langkah (di bawah) + riwayat semester, log unggah, log kunci/remedial |
| Master bobot | Baca saja: versi terbaru dan riwayat versi tiap MK |
| Setting prodi | Ambang & target; daftar semester dan **buka semester baru** (selalu semester aktif terakhir + 1, dipilih dari daftar); kosongkan data mahasiswa |
| Metode | Rumus dan aturan kunci |

## Alur tiap akhir semester
Dijalankan setelah semua dosen menginput nilai di SIA.
0. **Setting prodi → Buka semester baru** (semester aktif terakhir + 1).
1. **Pilih semester** — semester yang sudah dibuka. Semester yang sudah dikunci tidak dapat dipilih.
2. **Master bobot berubah?** — *Tidak*: lanjut. *Ada*: pilih MK lalu atur CPMK & porsi pertemuan (harus sama dengan SIOBE Unsoed). Versi baru berlaku mulai semester terpilih.
   - Porsi = **bilangan bulat** jumlah pertemuan (Σ ≤ 16); bobot = porsi ÷ Σ porsi sehingga selalu 100%. Menambah/menghapus CPMK membagi rata 16 pertemuan otomatis; tombol *Bagi rata 16 pertemuan* tersedia.
   - Satu isian wajib: *Dasar / alasan perubahan*.
   - Di pratinjau unggah, MK yang bobotnya diubah untuk semester itu diberi keterangan, mis. *✎ Berubah dari 7 CPMK menjadi 4 CPMK*.
   - MK dengan **1 CPL**: CPL dikunci, hanya jumlah CPMK/porsi yang diubah.
   - MK dengan **beberapa CPL** (Sempro, Tesis, Semhas, Ujian Akhir): muncul peringatan; pilihan CPL dibuka lewat centang *Buka opsi ubah CPL*, dibatasi pemetaan kurikulum.
3. **Unggah nilai** — template CSV (`;`) atau JSON; pratinjau mencocokkan CPMK dari SIA dengan master bobot: CPMK kurang/lebih, porsi berbeda, label tanpa nomor, MK tak dikenal, mahasiswa baru. Belum ada yang tersimpan sampai tombol *Simpan & kunci semester*.
4. **Selesai** — nilai tersimpan, mahasiswa angkatan baru ditambahkan, semester **ditutup**, CPL yang final dikunci.

Kolom CSV: `nim;nama;angkatan;status;kode_mk;nama_mk;pengampu;komponen;nilai;prosentase` (wajib: nim, kode_mk, komponen, nilai). Angka boleh `87,5` atau `87.5`.

## Aturan hitung
1. Nilai CPMK = Σ(nilai × prosentase) / Σ prosentase komponen bernomor CPMK yang sama.
2. Bobot CPMK dari master versi yang berlaku pada semester nilai: b = porsi / Σ porsi; w = SKS × b.
3. CPL = Σ(w × nilai CPMK) / Σw. CPMK yang belum ada nilainya tidak dihitung dan bobotnya tidak dialihkan.
4. Cakupan = Σw tersedia / Σw kurikulum (MK wajib + 3 MK pilihan → CP-07). Final bila 100%, selain itu **sementara**.
5. Capaian prodi per angkatan: rerata, rentang, % mahasiswa ≥ ambang. CPL **Final** untuk angkatan itu bila terkunci pada seluruh mahasiswanya; tercapai bila % ≥ target.

## Kunci & remedial
- CPL final dikunci saat semesternya ditutup (nilai, status, ambang saat dikunci, sidik jari data).
- CPL terkunci tidak berubah oleh revisi bobot/pemetaan, unggah ulang, atau perubahan ambang.
- Satu-satunya perubahan: **remedial sebelum yudisium** (Per mahasiswa → rincian MK pada semester terkunci → *Input nilai remedial*). Dasar remedial wajib; nilai awal disimpan (`nilai_awal`), CPL terdampak dikunci ulang dengan aksi `remedial` di `mte_cpl_kunci_log`.
- Mahasiswa berstatus **lulus** (sudah yudisium) tidak dapat diremedial.

## Tabel
| Tabel | Isi |
|---|---|
| `mte_cpl_pengaturan` | ambang CPL (70), target % mahasiswa (80), slot MK pilihan, nama kurikulum |
| `mte_cpl_periode` | semester SIA (`202520262` = 2025/2026 Genap), status terbuka/ditutup |
| `mte_cpl_cpl` | master CPL CP-01…CP-08 |
| `mte_cpl_mk` | master MK Kurikulum 2025 |
| `mte_cpl_mk_cpl` | pemetaan MK → CPL kurikulum |
| `mte_cpl_bobot_versi` | master bobot berversi: `berlaku_mulai`, `pencocokan`, `dasar_dokumen`, `alasan_revisi`, `dicatat_oleh`, `dicatat_pada` |
| `mte_cpl_bobot_cpmk` | rincian versi: CPMK → CPL + porsi pertemuan |
| `mte_cpl_mahasiswa` | mahasiswa (kunci: NIM), angkatan, `ta_masuk`, status |
| `mte_cpl_nilai_komponen` | komponen nilai SIA + kolom remedial (`nilai_awal`, `remedial_pada/oleh/alasan`) |
| `mte_cpl_sinkron` | log setiap unggah/sinkron |
| `mte_cpl_kunci` | CPL terkunci per mahasiswa |
| `mte_cpl_kunci_log` | riwayat kunci dan remedial |

## Sinkronisasi SIA lewat CLI (nanti, bila API resmi tersedia)
```
php hitung-cpl/sinkron_sia.php --file=nilai.json
php hitung-cpl/sinkron_sia.php --ta=202620271 --dry-run
```
Semester yang sudah ditutup diabaikan. Sesuaikan `mte_cpl_peta_sia()` setelah spesifikasi API resmi tersedia.

## Catatan data awal
- Semester simulasi hanya 2025/2026 Genap (semester 1 angkatan 2025), berstatus ditutup.
- IoT (6 CPMK, porsi 1 : 1,5 : 1 : 1 : 1 : 1,5) dan Etika Profesi (7 CPMK, 25/15/15/15/10/10/10 %) mengikuti nilai SIA semester tersebut. Etika versi awal memakai pencocokan **menurut urutan** karena label SIA mengulang nomor.
