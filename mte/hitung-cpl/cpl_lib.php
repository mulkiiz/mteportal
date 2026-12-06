<?php
// Hitung-CPL · pustaka data dan perhitungan.
// Memakai koneksi & helper portal (includes/portal_lib.php). Kompatibel PHP 7.3.
if (!defined('MTE_PORTAL_ROUTED') && PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require_once __DIR__ . '/../includes/portal_lib.php';

const MTE_CPL_TOL = 0.0001;

function mte_cpl_e($value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function mte_cpl_num($value, int $dec = 2): string
{
    if ($value === null || $value === '' || !is_numeric($value)) {
        return '—';
    }
    return number_format((float) $value, $dec, ',', '.');
}

function mte_cpl_tables_ready(): bool
{
    $row = mte_portal_one("SELECT COUNT(*) n FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name IN ('mte_cpl_pengaturan','mte_cpl_periode','mte_cpl_cpl','mte_cpl_mk','mte_cpl_bobot_versi','mte_cpl_bobot_cpmk','mte_cpl_mahasiswa','mte_cpl_sinkron','mte_cpl_nilai_komponen','mte_cpl_kunci','mte_cpl_kunci_log','mte_cpl_mk_cpl')");
    return $row && (int) $row['n'] === 12;
}

/* ------------------------------------------------------------------ master */

function mte_cpl_settings(): array
{
    static $cache = null;
    if ($cache === null) {
        $cache = [
            'ambang_cpl' => '70',
            'target_persen_mhs' => '80',
            'jumlah_mk_pilihan' => '3',
            'sks_mk_pilihan' => '3',
            'cpl_mk_pilihan' => 'CP-07',
            'nama_kurikulum' => 'Kurikulum 2025',
        ];
        foreach (mte_portal_rows('SELECT kunci, nilai FROM mte_cpl_pengaturan') as $row) {
            $cache[$row['kunci']] = $row['nilai'];
        }
    }
    return $cache;
}

function mte_cpl_setting_float(string $key): float
{
    $settings = mte_cpl_settings();
    return (float) ($settings[$key] ?? 0);
}

function mte_cpl_label_ta(string $kode): string
{
    if (!preg_match('/^(\d{4})(\d{4})([123])$/', $kode, $m)) {
        return $kode;
    }
    $sem = ['1' => 'Ganjil', '2' => 'Genap', '3' => 'Antara'][$m[3]];
    return $m[1] . '/' . $m[2] . ' ' . $sem;
}

/** Kode periode SIA untuk suatu tanggal: Februari–Juli = genap, Agustus–Januari = ganjil. */
function mte_cpl_ta_dari_tanggal(?string $tanggal = null): string
{
    $ts = $tanggal !== null ? strtotime($tanggal) : time();
    $y = (int) date('Y', $ts);
    $m = (int) date('n', $ts);
    if ($m >= 2 && $m <= 7) {
        return ($y - 1) . $y . '2';
    }
    if ($m === 1) {
        return ($y - 1) . $y . '1';
    }
    return $y . ($y + 1) . '1';
}

/** "Semester Ganjil Tahun Akademik 2026/2027" */
function mte_cpl_label_semester(string $kode): string
{
    if (!preg_match('/^(\d{4})(\d{4})([123])$/', $kode, $m)) {
        return $kode;
    }
    $sem = ['1' => 'Ganjil', '2' => 'Genap', '3' => 'Antara'][$m[3]];
    return 'Semester ' . $sem . ' Tahun Akademik ' . $m[1] . '/' . $m[2];
}

function mte_cpl_mk_cpl_map(): array
{
    $out = [];
    foreach (mte_portal_rows('SELECT kode_mk, kode_cpl FROM mte_cpl_mk_cpl ORDER BY kode_mk, kode_cpl') as $r) {
        $out[$r['kode_mk']][] = $r['kode_cpl'];
    }
    return $out;
}

function mte_cpl_periode_all(): array
{
    return mte_portal_rows('SELECT kode_ta, label, tahun_awal, semester, status, jadwal_tutup, ditutup_pada, ditutup_oleh, catatan FROM mte_cpl_periode ORDER BY kode_ta');
}

function mte_cpl_periode_ditutup(): array
{
    $out = [];
    foreach (mte_portal_rows("SELECT kode_ta FROM mte_cpl_periode WHERE status='ditutup'") as $r) {
        $out[$r['kode_ta']] = true;
    }
    return $out;
}

function mte_cpl_tutup_periode(string $kode, string $catatan, string $oleh): void
{
    $p = mte_portal_one('SELECT status FROM mte_cpl_periode WHERE kode_ta=?', 's', [$kode]);
    if (!$p) {
        throw new InvalidArgumentException('Periode tidak ditemukan.');
    }
    if ($p['status'] === 'ditutup') {
        throw new InvalidArgumentException('Periode sudah ditutup.');
    }
    mte_portal_exec("UPDATE mte_cpl_periode SET status='ditutup', ditutup_pada=NOW(), ditutup_oleh=?, catatan=? WHERE kode_ta=?", 'sss', [$oleh, substr(trim($catatan) !== '' ? trim($catatan) : 'Nilai final (closed) di SIA', 0, 500), $kode]);
}

function mte_cpl_buka_periode(string $kode, string $alasan, string $oleh): void
{
    $alasan = trim($alasan);
    if (mb_strlen($alasan, 'UTF-8') < 10) {
        throw new InvalidArgumentException('Alasan membuka kembali periode wajib diisi (minimal 10 karakter).');
    }
    mte_portal_exec("UPDATE mte_cpl_periode SET status='terbuka', catatan=? WHERE kode_ta=? AND status='ditutup'", 'ss', [substr('Dibuka kembali ' . date('Y-m-d H:i') . ' oleh ' . $oleh . ': ' . $alasan, 0, 500), $kode]);
}

function mte_cpl_jadwal_tutup(string $kode, string $tanggal): void
{
    $tanggal = trim($tanggal);
    if ($tanggal !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $tanggal)) {
        throw new InvalidArgumentException('Tanggal jadwal tutup tidak valid.');
    }
    mte_portal_exec('UPDATE mte_cpl_periode SET jadwal_tutup=? WHERE kode_ta=?', 'ss', [$tanggal !== '' ? $tanggal : null, $kode]);
}

function mte_cpl_ensure_periode(string $kode): void
{
    if (!preg_match('/^(\d{4})(\d{4})([123])$/', $kode, $m) || (int) $m[2] !== (int) $m[1] + 1) {
        throw new InvalidArgumentException('Kode periode harus berformat SIA, mis. 202520262 (2025/2026 Genap).');
    }
    $sem = ['1' => 'ganjil', '2' => 'genap', '3' => 'antara'][$m[3]];
    mte_portal_exec('INSERT IGNORE INTO mte_cpl_periode (kode_ta, label, tahun_awal, semester) VALUES (?,?,?,?)', 'ssis', [$kode, mte_cpl_label_ta($kode), (int) $m[1], $sem]);
}

function mte_cpl_cpl_all(): array
{
    $out = [];
    foreach (mte_portal_rows('SELECT kode_cpl, urutan, fokus, rumusan FROM mte_cpl_cpl WHERE aktif=1 ORDER BY urutan') as $row) {
        $out[$row['kode_cpl']] = $row;
    }
    return $out;
}

function mte_cpl_mk_all(): array
{
    $out = [];
    foreach (mte_portal_rows('SELECT kode_mk, nama, sks, semester_kurikulum, jenis, peminatan, bahan_kajian, aktif FROM mte_cpl_mk ORDER BY semester_kurikulum, jenis DESC, kode_mk') as $row) {
        $row['sks'] = (int) $row['sks'];
        $out[$row['kode_mk']] = $row;
    }
    return $out;
}

/** Semua versi bobot: [kode_mk => [versi..., urut berlaku_mulai naik]] */
function mte_cpl_versions(): array
{
    $versions = [];
    $byId = [];
    foreach (mte_portal_rows('SELECT id, kode_mk, berlaku_mulai, total_pertemuan, pencocokan, dasar_dokumen, alasan_revisi, dicatat_oleh, dicatat_pada FROM mte_cpl_bobot_versi ORDER BY kode_mk, berlaku_mulai') as $row) {
        $row['id'] = (int) $row['id'];
        $row['cpmk'] = [];
        $row['jumlah_pertemuan'] = 0.0;
        $versions[$row['kode_mk']][] = $row;
        $byId[$row['id']] = [$row['kode_mk'], count($versions[$row['kode_mk']]) - 1];
    }
    foreach (mte_portal_rows('SELECT versi_id, no_cpmk, kode_cpl, pertemuan FROM mte_cpl_bobot_cpmk ORDER BY versi_id, no_cpmk') as $row) {
        $id = (int) $row['versi_id'];
        if (!isset($byId[$id])) {
            continue;
        }
        list($mk, $i) = $byId[$id];
        $versions[$mk][$i]['cpmk'][(int) $row['no_cpmk']] = ['cpl' => $row['kode_cpl'], 'pertemuan' => (float) $row['pertemuan']];
        $versions[$mk][$i]['jumlah_pertemuan'] += (float) $row['pertemuan'];
    }
    foreach ($versions as $mk => $list) {
        foreach ($list as $i => $v) {
            $sum = $v['jumlah_pertemuan'];
            foreach ($v['cpmk'] as $no => $c) {
                $versions[$mk][$i]['cpmk'][$no]['bobot'] = $sum > 0 ? $c['pertemuan'] / $sum : 0.0;
            }
        }
    }
    return $versions;
}

/** Versi yang berlaku untuk MK pada periode tertentu (null = versi terbaru). */
function mte_cpl_resolve_versi(array $versions, string $kodeMk, ?string $kodeTa): ?array
{
    if (empty($versions[$kodeMk])) {
        return null;
    }
    $chosen = null;
    foreach ($versions[$kodeMk] as $v) {
        if ($kodeTa === null || strcmp($v['berlaku_mulai'], $kodeTa) <= 0) {
            $chosen = $v;
        }
    }
    return $chosen;
}

function mte_cpl_parse_no_cpmk(string $label): ?int
{
    if (preg_match('/CPMK\D*?(\d{1,2})\D*$/i', $label, $m)) {
        return (int) $m[1];
    }
    return null;
}

function mte_cpl_context(): array
{
    return [
        'cpl' => mte_cpl_cpl_all(),
        'mk' => mte_cpl_mk_all(),
        'versi' => mte_cpl_versions(),
        'set' => mte_cpl_settings(),
        'mk_cpl' => mte_cpl_mk_cpl_map(),
    ];
}

/* ------------------------------------------------------------ perhitungan */

/**
 * Hitung capaian CPL satu mahasiswa.
 * Aturan: bobot CPMK selalu dari master (versi sesuai periode nilai); CPMK yang belum
 * diunggah tidak dihitung dan bobotnya tidak dialihkan; cakupan = Σw tersedia / Σw kurikulum.
 */
function mte_cpl_hitung_mhs(array $ctx, array $rows, ?string $sampaiTa): array
{
    $issues = [];
    $cplAcc = [];
    foreach ($ctx['cpl'] as $kode => $c) {
        $cplAcc[$kode] = ['num' => 0.0, 'den' => 0.0, 'den_master' => 0.0, 'items' => [], 'kosong' => []];
    }
    // kelompokkan per MK, ambil periode terakhir (MK diulang memakai nilai terbaru)
    $byMk = [];
    foreach ($rows as $r) {
        if ($sampaiTa !== null && strcmp($r['kode_ta'], $sampaiTa) > 0) {
            continue;
        }
        $byMk[$r['kode_mk']][$r['kode_ta']][] = $r;
    }
    $mkResults = [];
    $takenPilihan = 0;
    $takenVersi = [];
    foreach ($byMk as $kodeMk => $perTa) {
        ksort($perTa);
        $periods = array_keys($perTa);
        $ta = end($periods);
        $komps = $perTa[$ta];
        usort($komps, function ($a, $b) { return (int) $a['urutan'] <=> (int) $b['urutan']; });
        $info = $ctx['mk'][$kodeMk] ?? null;
        if (count($periods) > 1) {
            $issues[] = ['jenis' => 'mk_diulang', 'tingkat' => 'info', 'mk' => $kodeMk, 'pesan' => 'Nilai beberapa periode (' . implode(', ', $periods) . '); dipakai ' . $ta . '.'];
        }
        if (!$info) {
            $issues[] = ['jenis' => 'mk_tidak_dikenal', 'tingkat' => 'galat', 'mk' => $kodeMk, 'pesan' => 'Kode MK tidak ada di master kurikulum; nilai tidak dihitung.'];
            continue;
        }
        $versi = mte_cpl_resolve_versi($ctx['versi'], $kodeMk, $ta);
        if (!$versi) {
            $issues[] = ['jenis' => 'bobot_belum_ada', 'tingkat' => 'galat', 'mk' => $kodeMk, 'pesan' => 'Belum ada master bobot yang berlaku untuk periode ' . $ta . '.'];
            continue;
        }
        $takenVersi[$kodeMk] = $versi;
        if ($info['jenis'] === 'pilihan') {
            $takenPilihan++;
        }
        // agregasi komponen per nomor CPMK
        $agg = [];
        $totalP = 0.0;
        $pengampu = '';
        $byUrutan = ($versi['pencocokan'] ?? 'nomor') === 'urutan';
        $pos = 0;
        foreach ($komps as $k) {
            $pengampu = $pengampu !== '' ? $pengampu : (string) $k['pengampu'];
            $pos++;
            $no = $byUrutan ? $pos : ($k['no_cpmk'] !== null ? (int) $k['no_cpmk'] : mte_cpl_parse_no_cpmk((string) $k['komponen']));
            $p = $k['prosentase'] !== null ? (float) $k['prosentase'] : null;
            $n = $k['nilai'] !== null ? (float) $k['nilai'] : null;
            if ($no === null) {
                $issues[] = ['jenis' => 'komponen_tak_terbaca', 'tingkat' => 'galat', 'mk' => $kodeMk, 'pesan' => 'Komponen "' . $k['komponen'] . '" tidak memuat nomor CPMK.'];
                continue;
            }
            if (!isset($agg[$no])) {
                $agg[$no] = ['np' => 0.0, 'p' => 0.0, 'sum' => 0.0, 'n' => 0, 'komponen' => []];
            }
            $agg[$no]['komponen'][] = ['nilai' => $n, 'prosentase' => $p, 'label' => $k['komponen'], 'urutan' => (int) $k['urutan'], 'nilai_awal' => isset($k['nilai_awal']) && $k['nilai_awal'] !== null ? (float) $k['nilai_awal'] : null];
            if ($n === null) {
                continue;
            }
            $agg[$no]['sum'] += $n;
            $agg[$no]['n']++;
            if ($p !== null && $p > 0) {
                $agg[$no]['np'] += $n * $p;
                $agg[$no]['p'] += $p;
                $totalP += $p;
            }
        }
        $cpmkOut = [];
        $mkNum = 0.0;
        $mkDen = 0.0;
        $missing = [];
        $mismatch = [];
        foreach ($versi['cpmk'] as $no => $m) {
            if (!isset($cplAcc[$m['cpl']])) {
                continue;
            }
            $a = $agg[$no] ?? null;
            $nilai = null;
            if ($a && $a['n'] > 0) {
                $nilai = $a['p'] > 0 ? $a['np'] / $a['p'] : $a['sum'] / $a['n'];
            }
            $w = $info['sks'] * $m['bobot'];
            $cplAcc[$m['cpl']]['items'][] = ['mk' => $kodeMk, 'no' => $no, 'w' => $w, 'nilai' => $nilai, 'bobot' => $m['bobot'], 'ta' => $ta, 'versi' => $versi['id']];
            if ($nilai === null) {
                $missing[] = $no;
                $cplAcc[$m['cpl']]['kosong'][] = $kodeMk . ' CPMK-' . $no;
            } else {
                $cplAcc[$m['cpl']]['num'] += $w * $nilai;
                $cplAcc[$m['cpl']]['den'] += $w;
                $mkNum += $m['bobot'] * $nilai;
                $mkDen += $m['bobot'];
            }
            $siaPorsi = $a ? $a['p'] : null;
            if ($a && $a['p'] > 0 && abs($a['p'] - $m['bobot'] * 100) > 0.5) {
                $mismatch[] = 'CPMK-' . $no . ' master ' . mte_cpl_num($m['bobot'] * 100) . '% / SIA ' . mte_cpl_num($a['p']) . '%';
            }
            $cpmkOut[$no] = ['no' => $no, 'cpl' => $m['cpl'], 'bobot' => $m['bobot'], 'pertemuan' => $m['pertemuan'], 'nilai' => $nilai, 'porsi_sia' => $siaPorsi, 'w' => $w, 'komponen' => $a ? $a['komponen'] : []];
        }
        $extra = array_diff(array_keys($agg), array_keys($versi['cpmk']));
        if ($missing) {
            $issues[] = ['jenis' => 'cpmk_belum_diunggah', 'tingkat' => 'galat', 'mk' => $kodeMk, 'pesan' => 'CPMK-' . implode(', CPMK-', $missing) . ' belum ada nilainya (master ' . count($versi['cpmk']) . ' CPMK).'];
        }
        if ($extra) {
            $issues[] = ['jenis' => 'cpmk_di_luar_master', 'tingkat' => 'peringatan', 'mk' => $kodeMk, 'pesan' => 'Komponen CPMK-' . implode(', CPMK-', $extra) . ' tidak ada di master; diabaikan.'];
        }
        if ($totalP > 0 && abs($totalP - 100) > 0.5) {
            $issues[] = ['jenis' => 'total_prosentase', 'tingkat' => 'peringatan', 'mk' => $kodeMk, 'pesan' => 'Jumlah prosentase komponen di SIA ' . mte_cpl_num($totalP) . '%, bukan 100%.'];
        }
        if ($mismatch) {
            $issues[] = ['jenis' => 'bobot_sia_beda', 'tingkat' => 'peringatan', 'mk' => $kodeMk, 'pesan' => 'Porsi CPMK di SIA berbeda dari master: ' . implode('; ', $mismatch) . '. Perhitungan CPL memakai master.'];
        }
        $mkResults[$kodeMk] = [
            'kode_mk' => $kodeMk, 'nama' => $info['nama'], 'sks' => $info['sks'], 'jenis' => $info['jenis'], 'kode_ta' => $ta,
            'pengampu' => $pengampu, 'versi' => $versi, 'cpmk' => $cpmkOut, 'nilai_mk' => $mkDen > 0 ? $mkNum / $mkDen : null,
            'lengkap' => !$missing, 'missing' => $missing, 'total_prosentase' => $totalP, 'pencocokan' => $byUrutan ? 'urutan' : 'nomor',
        ];
    }
    // penyebut: struktur kurikulum lengkap (MK wajib + slot MK pilihan)
    $pilihanCpl = (string) $ctx['set']['cpl_mk_pilihan'];
    foreach ($ctx['mk'] as $kodeMk => $info) {
        if ((int) $info['aktif'] !== 1 && !isset($takenVersi[$kodeMk])) {
            continue;
        }
        if ($info['jenis'] === 'pilihan' && !isset($takenVersi[$kodeMk])) {
            continue;
        }
        $versi = $takenVersi[$kodeMk] ?? mte_cpl_resolve_versi($ctx['versi'], $kodeMk, $sampaiTa);
        if (!$versi) {
            $versi = mte_cpl_resolve_versi($ctx['versi'], $kodeMk, null);
        }
        if (!$versi) {
            continue;
        }
        foreach ($versi['cpmk'] as $m) {
            if (!isset($cplAcc[$m['cpl']])) {
                continue;
            }
            $cplAcc[$m['cpl']]['den_master'] += $info['sks'] * $m['bobot'];
            if (!isset($takenVersi[$kodeMk])) {
                $label = $info['nama'] . ' (belum ditempuh)';
                if (!in_array($label, $cplAcc[$m['cpl']]['kosong'], true)) {
                    $cplAcc[$m['cpl']]['kosong'][] = $label;
                }
            }
        }
    }
    $sisaPilihan = max(0, (int) $ctx['set']['jumlah_mk_pilihan'] - $takenPilihan);
    if ($sisaPilihan > 0 && isset($cplAcc[$pilihanCpl])) {
        $cplAcc[$pilihanCpl]['den_master'] += $sisaPilihan * (float) $ctx['set']['sks_mk_pilihan'];
        $cplAcc[$pilihanCpl]['kosong'][] = $sisaPilihan . ' MK pilihan (belum ditempuh)';
    }
    $ambang = (float) $ctx['set']['ambang_cpl'];
    // temuan data per CPL (dari MK penyumbangnya)
    $temuanCpl = [];
    foreach ($issues as $is) {
        if ($is['tingkat'] === 'info' || !isset($takenVersi[$is['mk']])) {
            continue;
        }
        foreach ($takenVersi[$is['mk']]['cpmk'] as $m) {
            $temuanCpl[$m['cpl']][$is['mk'] . ':' . $is['jenis']] = $is['mk'] . ' · ' . $is['jenis'];
        }
    }
    $cplOut = [];
    foreach ($cplAcc as $kode => $a) {
        $val = $a['den'] > MTE_CPL_TOL ? $a['num'] / $a['den'] : null;
        $cov = $a['den_master'] > MTE_CPL_TOL ? min(1.0, $a['den'] / $a['den_master']) : 0.0;
        $final = $a['den_master'] > MTE_CPL_TOL && $cov >= 1 - MTE_CPL_TOL;
        if ($val === null) {
            $status = 'kosong';
        } elseif (!$final) {
            $status = 'sementara';
        } else {
            $status = $val >= $ambang ? 'tercapai' : 'belum';
        }
        $basis = [];
        foreach ($a['items'] as $it) {
            $basis[] = $it['mk'] . '@' . $it['ta'] . '#v' . $it['versi'] . ':' . $it['no'] . '=' . ($it['nilai'] === null ? '-' : number_format($it['nilai'], 4, '.', ''));
        }
        sort($basis);
        $basisText = implode(';', $basis) . '|den=' . number_format($a['den_master'], 4, '.', '');
        $cplOut[$kode] = ['kode' => $kode, 'nilai' => $val, 'den' => $a['den'], 'den_master' => $a['den_master'], 'num' => $a['num'], 'cakupan' => $cov, 'final' => $final, 'status' => $status, 'items' => $a['items'], 'kosong' => $a['kosong'],
            'basis' => $basisText, 'hash' => sha1($basisText), 'temuan' => array_values($temuanCpl[$kode] ?? []), 'kunci' => null, 'dibuka' => null, 'nilai_hitung' => $val, 'status_hitung' => $status, 'berubah' => false];
    }
    return ['cpl' => $cplOut, 'mk' => $mkResults, 'issues' => $issues];
}

function mte_cpl_mahasiswa_list(array $filter): array
{
    $where = ['1=1'];
    $types = '';
    $params = [];
    if (!empty($filter['angkatan'])) {
        $where[] = 'angkatan = ?';
        $types .= 'i';
        $params[] = (int) $filter['angkatan'];
    }
    if (!empty($filter['status']) && $filter['status'] !== 'semua') {
        $where[] = 'status = ?';
        $types .= 's';
        $params[] = (string) $filter['status'];
    }
    return mte_portal_rows('SELECT id, nim, nama, angkatan, ta_masuk, peminatan, status, tanggal_lulus, email, nim_sementara, sumber, sinkron_terakhir FROM mte_cpl_mahasiswa WHERE ' . implode(' AND ', $where) . ' ORDER BY nim_sementara, nim', $types, $params);
}

/** Hitung semua mahasiswa dalam filter + agregat prodi. */
function mte_cpl_hitung_semua(array $ctx, array $filter): array
{
    $students = mte_cpl_mahasiswa_list($filter);
    $rowsBy = [];
    if ($students) {
        $ids = array_map(function ($s) { return (int) $s['id']; }, $students);
        $place = implode(',', array_fill(0, count($ids), '?'));
        $rows = mte_portal_rows('SELECT mahasiswa_id, kode_ta, kode_mk, nama_mk, pengampu, urutan, komponen, no_cpmk, nilai, prosentase, nilai_awal, remedial_pada FROM mte_cpl_nilai_komponen WHERE mahasiswa_id IN (' . $place . ')', str_repeat('i', count($ids)), $ids);
        foreach ($rows as $r) {
            $rowsBy[(int) $r['mahasiswa_id']][] = $r;
        }
    }
    $sampai = !empty($filter['sampai_ta']) ? (string) $filter['sampai_ta'] : null;
    $locks = $students ? mte_cpl_kunci_untuk(array_map(function ($s) { return (int) $s['id']; }, $students)) : [];
    $hasil = [];
    foreach ($students as $s) {
        $res = mte_cpl_hitung_mhs($ctx, $rowsBy[(int) $s['id']] ?? [], $sampai);
        $res['mhs'] = $s;
        mte_cpl_terapkan_kunci($res, $locks[(int) $s['id']] ?? []);
        $res['jumlah_komponen'] = count($rowsBy[(int) $s['id']] ?? []);
        $hasil[(int) $s['id']] = $res;
    }
    return ['mahasiswa' => $hasil, 'prodi' => mte_cpl_agregat_prodi($ctx, $hasil)];
}

function mte_cpl_agregat_prodi(array $ctx, array $hasil): array
{
    $ambang = (float) $ctx['set']['ambang_cpl'];
    $target = (float) $ctx['set']['target_persen_mhs'];
    $out = [];
    $nMhs = count($hasil);
    foreach ($ctx['cpl'] as $kode => $c) {
        $vals = [];
        $finals = 0;
        $pass = 0;
        $passFinal = 0;
        $locked = 0;
        $covSum = 0.0;
        foreach ($hasil as $h) {
            $r = $h['cpl'][$kode];
            $covSum += $r['cakupan'];
            if ($r['nilai'] === null) {
                continue;
            }
            $vals[] = $r['nilai'];
            $lulus = $r['kunci'] ? $r['status'] === 'tercapai' : $r['nilai'] >= $ambang;
            if ($lulus) {
                $pass++;
            }
            if ($r['final']) {
                $finals++;
                if ($lulus) {
                    $passFinal++;
                }
            }
            if ($r['kunci']) {
                $locked++;
            }
        }
        $n = count($vals);
        $mean = $n ? array_sum($vals) / $n : null;
        $pct = $n ? 100 * $pass / $n : null;
        $allFinal = $nMhs > 0 && $finals === $nMhs;
        if (!$n) {
            $status = 'kosong';
        } elseif (!$allFinal) {
            $status = 'sementara';
        } else {
            $status = (100 * $passFinal / $finals) >= $target - MTE_CPL_TOL ? 'tercapai' : 'belum';
        }
        $out[$kode] = [
            'kode' => $kode, 'fokus' => $c['fokus'], 'rumusan' => $c['rumusan'], 'jumlah_data' => $n, 'jumlah_mhs' => $nMhs,
            'jumlah_final' => $finals, 'rerata' => $mean, 'min' => $n ? min($vals) : null, 'max' => $n ? max($vals) : null,
            'lulus_ambang' => $pass, 'persen_tercapai' => $pct, 'jumlah_kunci' => $locked, 'cakupan_rerata' => $nMhs ? $covSum / $nMhs : 0.0, 'status' => $status,
        ];
    }
    return $out;
}

/* ---------------------------------------------------------------- penulisan */

/**
 * Masukkan data dari API SIA / impor JSON.
 * Format: {"kode_ta":"202520262","mahasiswa":[{"nim":"...","nama":"...","angkatan":2025,
 *          "komponen":[{"kode_mk":"MTE25111","nama_mk":"...","pengampu":"...","komponen":"CPMK/Sub CPMK 01","nilai":90,"prosentase":25,"kode_ta":"(opsional)","sia_ref":"(opsional)"}]}]}
 * Komponen satu (mahasiswa, periode, MK) diganti seluruhnya setiap sinkron.
 */
function mte_cpl_ingest(array $payload, string $sumber, string $oleh, bool $susulan = false): array
{
    $warn = [];
    $defaultTa = isset($payload['kode_ta']) ? trim((string) $payload['kode_ta']) : '';
    $list = $payload['mahasiswa'] ?? null;
    if (!is_array($list) || !$list) {
        throw new InvalidArgumentException('Data tidak memuat daftar "mahasiswa".');
    }
    $db = mte_portal_db();
    $sinkron = mte_portal_exec("INSERT INTO mte_cpl_sinkron (sumber, kode_ta, mulai, status, dijalankan_oleh) VALUES (?,?,NOW(),'berjalan',?)", 'sss', [$sumber, $defaultTa !== '' ? $defaultTa : null, $oleh])['id'];
    $nMhs = 0;
    $nRows = 0;
    $db->begin_transaction();
    try {
        $knownTa = [];
        $ditutup = mte_cpl_periode_ditutup();
        $diabaikan = [];
        foreach ($list as $idx => $m) {
            if (!is_array($m)) {
                $warn[] = 'Entri mahasiswa #' . ($idx + 1) . ' tidak valid.';
                continue;
            }
            $nim = strtoupper(trim((string) ($m['nim'] ?? '')));
            $nama = trim((string) ($m['nama'] ?? ''));
            if (!preg_match('/^[A-Z0-9.\-]{3,20}$/', $nim)) {
                $warn[] = 'NIM "' . $nim . '" tidak valid; entri dilewati.';
                continue;
            }
            $angkatan = isset($m['angkatan']) && is_numeric($m['angkatan']) ? (int) $m['angkatan'] : null;
            if ($angkatan === null && preg_match('/^[A-Z]\d[A-Z](\d{3})/', $nim, $mm)) {
                $angkatan = 2000 + (int) substr($mm[1], 1);
            }
            $existing = mte_portal_one('SELECT id, nama FROM mte_cpl_mahasiswa WHERE nim=?', 's', [$nim]);
            if ($existing) {
                $mhsId = (int) $existing['id'];
                mte_portal_exec('UPDATE mte_cpl_mahasiswa SET nama=IF(?<>\'\',?,nama), angkatan=COALESCE(?,angkatan), sinkron_terakhir=NOW() WHERE id=?', 'ssii', [$nama, $nama, $angkatan, $mhsId]);
                $stSia = strtolower(trim((string) ($m['status'] ?? '')));
                if (in_array($stSia, ['aktif', 'cuti', 'lulus', 'keluar'], true)) {
                    mte_portal_exec('UPDATE mte_cpl_mahasiswa SET status=? WHERE id=?', 'si', [$stSia, $mhsId]);
                }
            } else {
                if ($nama === '') {
                    $warn[] = 'Mahasiswa baru ' . $nim . ' tanpa nama; dilewati.';
                    continue;
                }
                $mhsId = mte_portal_exec("INSERT INTO mte_cpl_mahasiswa (nim, nama, angkatan, ta_masuk, nim_sementara, sumber, sinkron_terakhir) VALUES (?,?,?,?,?, 'sia', NOW())", 'ssisi', [$nim, $nama, $angkatan, $defaultTa !== '' ? $defaultTa : null, strpos($nim, 'TMP-') === 0 ? 1 : 0])['id'];
            }
            $nMhs += $susulan ? 0 : 1;
            $simpanMhs = false;
            $groups = [];
            foreach ((array) ($m['komponen'] ?? []) as $k) {
                if (!is_array($k)) {
                    continue;
                }
                $ta = trim((string) ($k['kode_ta'] ?? $defaultTa));
                $mk = strtoupper(trim((string) ($k['kode_mk'] ?? '')));
                if ($ta === '' || $mk === '') {
                    $warn[] = $nim . ': komponen tanpa kode_ta atau kode_mk dilewati.';
                    continue;
                }
                $groups[$ta . '|' . $mk][] = $k;
            }
            foreach ($groups as $key => $komps) {
                list($ta, $mk) = explode('|', $key, 2);
                if (isset($ditutup[$ta])) {
                    // Susulan: semester terkunci hanya menerima MK yang belum punya nilai untuk mahasiswa itu.
                    $ada = $susulan ? mte_portal_one('SELECT COUNT(*) n FROM mte_cpl_nilai_komponen WHERE mahasiswa_id=? AND kode_ta=? AND kode_mk=?', 'iss', [$mhsId, $ta, $mk]) : null;
                    if (!$susulan || (int) $ada['n'] > 0) {
                        $diabaikan[$ta] = ($diabaikan[$ta] ?? 0) + count($komps);
                        continue;
                    }
                }
                if (!isset($knownTa[$ta])) {
                    mte_cpl_ensure_periode($ta);
                    $knownTa[$ta] = true;
                }
                mte_portal_exec('DELETE FROM mte_cpl_nilai_komponen WHERE mahasiswa_id=? AND kode_ta=? AND kode_mk=?', 'iss', [$mhsId, $ta, $mk]);
                if ($susulan && !$simpanMhs) {
                    $simpanMhs = true;
                    $nMhs++;
                }
                foreach (array_values($komps) as $i => $k) {
                    $label = trim((string) ($k['komponen'] ?? ''));
                    $nilai = isset($k['nilai']) && is_numeric($k['nilai']) ? max(0.0, min(100.0, (float) $k['nilai'])) : null;
                    $pros = isset($k['prosentase']) && is_numeric($k['prosentase']) ? (float) $k['prosentase'] : null;
                    $no = isset($k['no_cpmk']) && is_numeric($k['no_cpmk']) ? (int) $k['no_cpmk'] : mte_cpl_parse_no_cpmk($label);
                    $ref = isset($k['sia_ref']) ? substr((string) $k['sia_ref'], 0, 64) : null;
                    mte_portal_exec('INSERT INTO mte_cpl_nilai_komponen (mahasiswa_id, kode_ta, kode_mk, nama_mk, pengampu, urutan, komponen, no_cpmk, nilai, prosentase, sia_ref, sinkron_id) VALUES (?,?,?,?,?,?,?,?,?,?,?,?)',
                        'issssisiddsi', [$mhsId, $ta, $mk, substr(trim((string) ($k['nama_mk'] ?? '')), 0, 160), substr(trim((string) ($k['pengampu'] ?? '')), 0, 150), $i + 1, $label !== '' ? substr($label, 0, 120) : 'CPMK ' . $no, $no, $nilai, $pros, $ref, $sinkron]);
                    $nRows++;
                }
            }
        }
        foreach ($diabaikan as $ta => $jml) {
            $warn[] = 'Periode ' . mte_cpl_label_ta($ta) . ' sudah ditutup: ' . $jml . ' komponen nilai diabaikan karena ' . ($susulan ? 'mahasiswa tersebut sudah punya nilai MK itu' : 'data final tidak diubah') . '.';
        }
        $db->commit();
    } catch (Throwable $e) {
        $db->rollback();
        mte_portal_exec("UPDATE mte_cpl_sinkron SET selesai=NOW(), status='gagal', catatan=? WHERE id=?", 'si', [substr($e->getMessage(), 0, 2000), $sinkron]);
        throw $e;
    }
    $status = $warn ? 'sebagian' : 'berhasil';
    mte_portal_exec('UPDATE mte_cpl_sinkron SET selesai=NOW(), status=?, jumlah_mhs=?, jumlah_baris=?, catatan=? WHERE id=?', 'siisi', [$status, $nMhs, $nRows, $warn ? substr(implode("\n", $warn), 0, 5000) : null, $sinkron]);
    $dikunci = mte_cpl_kunci_final(mte_cpl_context(), $oleh, 'otomatis', null, false);
    return ['sinkron_id' => $sinkron, 'mahasiswa' => $nMhs, 'baris' => $nRows, 'peringatan' => $warn, 'dikunci' => $dikunci];
}

function mte_cpl_simpan_versi(string $kodeMk, string $berlaku, array $rows, string $dasar, string $alasan, string $oleh, bool $mundur = false, string $pencocokan = 'nomor'): int
{
    $mk = mte_portal_one('SELECT kode_mk FROM mte_cpl_mk WHERE kode_mk=?', 's', [$kodeMk]);
    if (!$mk) {
        throw new InvalidArgumentException('Mata kuliah tidak ditemukan.');
    }
    mte_cpl_ensure_periode($berlaku);
    $alasan = trim($alasan);
    if (mb_strlen($alasan, 'UTF-8') < 10) {
        throw new InvalidArgumentException('Tuliskan alasan revisi (minimal 10 karakter) agar riwayat bobot dapat ditelusuri.');
    }
    $cpl = mte_cpl_cpl_all();
    $izin = mte_cpl_mk_cpl_map()[$kodeMk] ?? [];
    if (!$izin) {
        throw new InvalidArgumentException('Pemetaan MK–CPL kurikulum untuk ' . $kodeMk . ' belum ada.');
    }
    $clean = [];
    $no = 0;
    foreach ($rows as $r) {
        $pert = str_replace(',', '.', trim((string) ($r['pertemuan'] ?? '')));
        $kode = count($izin) === 1 ? $izin[0] : (string) ($r['cpl'] ?? '');
        if ($pert === '' && count($izin) === 1) {
            continue;
        }
        if ($pert === '' && $kode === '') {
            continue;
        }
        if (!ctype_digit($pert) || (int) $pert < 1 || (int) $pert > 16) {
            throw new InvalidArgumentException('Porsi pertemuan setiap CPMK harus bilangan bulat 1–16 (jumlah pertemuan menurut SIOBE).');
        }
        if (!isset($cpl[$kode]) || !in_array($kode, $izin, true)) {
            throw new InvalidArgumentException('CPL setiap CPMK harus salah satu CPL kurikulum untuk ' . $kodeMk . ' (' . implode(', ', $izin) . ').');
        }
        $no++;
        $clean[] = [$no, $kode, (float) (int) $pert];
    }
    if (!$clean) {
        throw new InvalidArgumentException('Isi minimal satu CPMK.');
    }
    $jumlahPertemuan = array_sum(array_map(function ($c) { return $c[2]; }, $clean));
    if ($jumlahPertemuan > 16) {
        throw new InvalidArgumentException('Jumlah porsi pertemuan ' . (int) $jumlahPertemuan . ' melebihi 16 pertemuan.');
    }
    // Revisi hanya ke depan: periode yang sudah punya nilai tidak boleh berubah diam-diam.
    $dampak = mte_cpl_dampak_versi($kodeMk, $berlaku, array_map(function ($c) { return $c[1]; }, $clean));
    if ($dampak['tutup_ta'] !== null) {
        throw new InvalidArgumentException('Ditolak: nilai ' . $kodeMk . ' pada periode ' . mte_cpl_label_ta($dampak['tutup_ta']) . ' sudah ditutup (final). Bobot hanya dapat direvisi mulai ' . mte_cpl_label_ta(mte_cpl_ta_berikut($dampak['max_tutup'])) . ' atau sesudahnya, kecuali periode tersebut dibuka kembali.');
    }
    $pencocokan = in_array($pencocokan, ['nomor', 'urutan'], true) ? $pencocokan : 'nomor';
    if ($dampak['max_ta'] !== null && strcmp($berlaku, $dampak['max_ta']) <= 0) {
        if (!$mundur) {
            throw new InvalidArgumentException('Nilai ' . $kodeMk . ' sudah ada sampai ' . mte_cpl_label_ta($dampak['max_ta']) . '. Revisi normal berlaku mulai ' . mte_cpl_label_ta(mte_cpl_ta_berikut($dampak['max_ta'])) . ' atau sesudahnya. Untuk mengoreksi periode yang sudah berjalan, centang "Koreksi mundur".');
        }
        if ($dampak['terkunci']) {
            throw new InvalidArgumentException('Koreksi mundur ditolak: ' . count($dampak['terkunci']) . ' CPL terkunci ikut terdampak (' . implode(', ', array_slice($dampak['terkunci'], 0, 5)) . (count($dampak['terkunci']) > 5 ? ', …' : '') . '). Buka kunci CPL tersebut lebih dahulu dengan alasan tertulis.');
        }
    }
    $db = mte_portal_db();
    $db->begin_transaction();
    try {
        $existing = mte_portal_one('SELECT id FROM mte_cpl_bobot_versi WHERE kode_mk=? AND berlaku_mulai=?', 'ss', [$kodeMk, $berlaku]);
        $total = array_sum(array_map(function ($c) { return $c[2]; }, $clean));
        if ($existing) {
            $id = (int) $existing['id'];
            mte_portal_exec('UPDATE mte_cpl_bobot_versi SET total_pertemuan=?, pencocokan=?, dasar_dokumen=?, alasan_revisi=?, dicatat_oleh=?, dicatat_pada=? WHERE id=?', 'dsssssi', [$total, $pencocokan, substr(trim($dasar), 0, 255), substr($alasan, 0, 500), $oleh, date('Y-m-d H:i:s'), $id]);
            mte_portal_exec('DELETE FROM mte_cpl_bobot_cpmk WHERE versi_id=?', 'i', [$id]);
        } else {
            $id = mte_portal_exec('INSERT INTO mte_cpl_bobot_versi (kode_mk, berlaku_mulai, total_pertemuan, pencocokan, dasar_dokumen, alasan_revisi, dicatat_oleh, dicatat_pada) VALUES (?,?,?,?,?,?,?,?)', 'ssdsssss', [$kodeMk, $berlaku, $total, $pencocokan, substr(trim($dasar), 0, 255), substr($alasan, 0, 500), $oleh, date('Y-m-d H:i:s')])['id'];
        }
        foreach ($clean as $c) {
            mte_portal_exec('INSERT INTO mte_cpl_bobot_cpmk (versi_id, no_cpmk, kode_cpl, pertemuan) VALUES (?,?,?,?)', 'iisd', [$id, $c[0], $c[1], $c[2]]);
        }
        $db->commit();
    } catch (Throwable $e) {
        $db->rollback();
        throw $e;
    }
    return $dampak['max_ta'] !== null && strcmp($berlaku, $dampak['max_ta']) <= 0 ? count($dampak['mahasiswa']) : 0;
}

function mte_cpl_hapus_versi(int $id): void
{
    $v = mte_portal_one('SELECT kode_mk, berlaku_mulai FROM mte_cpl_bobot_versi WHERE id=?', 'i', [$id]);
    if (!$v) {
        throw new InvalidArgumentException('Versi bobot tidak ditemukan.');
    }
    $dampak = mte_cpl_dampak_versi($v['kode_mk'], $v['berlaku_mulai'], []);
    if ($dampak['tutup_ta'] !== null) {
        throw new InvalidArgumentException('Versi ini dipakai nilai periode ' . mte_cpl_label_ta($dampak['tutup_ta']) . ' yang sudah ditutup; tidak dapat dihapus.');
    }
    if ($dampak['terkunci']) {
        throw new InvalidArgumentException('Versi ini dipakai oleh ' . count($dampak['terkunci']) . ' CPL terkunci (' . implode(', ', array_slice($dampak['terkunci'], 0, 5)) . (count($dampak['terkunci']) > 5 ? ', …' : '') . ') dan tidak dapat dihapus.');
    }
    $n = mte_portal_one('SELECT COUNT(*) n FROM mte_cpl_bobot_versi WHERE kode_mk=?', 's', [$v['kode_mk']]);
    if ((int) $n['n'] < 2) {
        throw new InvalidArgumentException('Versi satu-satunya tidak dapat dihapus; buat revisi baru jika bobot berubah.');
    }
    mte_portal_exec('DELETE FROM mte_cpl_bobot_versi WHERE id=?', 'i', [$id]);
}

function mte_cpl_simpan_mhs(int $id, array $in): void
{
    $nim = strtoupper(trim((string) ($in['nim'] ?? '')));
    $nama = trim((string) ($in['nama'] ?? ''));
    if (!preg_match('/^[A-Z0-9.\-]{3,20}$/', $nim)) {
        throw new InvalidArgumentException('NIM hanya huruf, angka, titik, atau tanda hubung (3–20 karakter).');
    }
    if ($nama === '' || mb_strlen($nama, 'UTF-8') > 150) {
        throw new InvalidArgumentException('Nama wajib diisi (maksimal 150 karakter).');
    }
    $angkatan = trim((string) ($in['angkatan'] ?? ''));
    $angkatan = $angkatan === '' ? null : (int) $angkatan;
    if ($angkatan !== null && ($angkatan < 2000 || $angkatan > 2100)) {
        throw new InvalidArgumentException('Angkatan tidak valid.');
    }
    $pem = (string) ($in['peminatan'] ?? '');
    $pem = in_array($pem, ['ELC', 'TIB'], true) ? $pem : null;
    $status = (string) ($in['status'] ?? 'aktif');
    if (!in_array($status, ['aktif', 'cuti', 'lulus', 'keluar'], true)) {
        $status = 'aktif';
    }
    $lulus = trim((string) ($in['tanggal_lulus'] ?? ''));
    $lulus = preg_match('/^\d{4}-\d{2}-\d{2}$/', $lulus) ? $lulus : null;
    $email = trim((string) ($in['email'] ?? ''));
    if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        throw new InvalidArgumentException('Format email tidak valid.');
    }
    $dup = mte_portal_one('SELECT id FROM mte_cpl_mahasiswa WHERE nim=? AND id<>?', 'si', [$nim, $id]);
    if ($dup) {
        throw new InvalidArgumentException('NIM ' . $nim . ' sudah dipakai mahasiswa lain.');
    }
    $tmp = strpos($nim, 'TMP-') === 0 ? 1 : 0;
    if ($id > 0) {
        mte_portal_exec('UPDATE mte_cpl_mahasiswa SET nim=?, nama=?, angkatan=?, peminatan=?, status=?, tanggal_lulus=?, email=?, nim_sementara=? WHERE id=?', 'ssissssii', [$nim, $nama, $angkatan, $pem, $status, $lulus, $email !== '' ? $email : null, $tmp, $id]);
    } else {
        mte_portal_exec("INSERT INTO mte_cpl_mahasiswa (nim, nama, angkatan, peminatan, status, tanggal_lulus, email, nim_sementara, sumber) VALUES (?,?,?,?,?,?,?,?,'manual')", 'ssissssi', [$nim, $nama, $angkatan, $pem, $status, $lulus, $email !== '' ? $email : null, $tmp]);
    }
}

function mte_cpl_simpan_pengaturan(array $in): void
{
    $ambang = str_replace(',', '.', (string) ($in['ambang_cpl'] ?? ''));
    $target = str_replace(',', '.', (string) ($in['target_persen_mhs'] ?? ''));
    if (!is_numeric($ambang) || (float) $ambang < 0 || (float) $ambang > 100 || !is_numeric($target) || (float) $target < 0 || (float) $target > 100) {
        throw new InvalidArgumentException('Ambang dan target harus angka 0–100.');
    }
    mte_portal_exec("UPDATE mte_cpl_pengaturan SET nilai=? WHERE kunci='ambang_cpl'", 's', [(string) (float) $ambang]);
    mte_portal_exec("UPDATE mte_cpl_pengaturan SET nilai=? WHERE kunci='target_persen_mhs'", 's', [(string) (float) $target]);
}


/* ---------------------------------------------------------------- penguncian */

function mte_cpl_ta_berikut(string $kode): string
{
    if (!preg_match('/^(\d{4})(\d{4})([123])$/', $kode, $m)) {
        return $kode;
    }
    if ($m[3] === '1') {
        return $m[1] . $m[2] . '2';
    }
    return ((int) $m[1] + 1) . ((int) $m[2] + 1) . '1';
}

/** Kunci CPL per mahasiswa: [mahasiswa_id => [kode_cpl => row]] */
function mte_cpl_kunci_untuk(array $ids): array
{
    if (!$ids) {
        return [];
    }
    $out = [];
    $rows = mte_portal_rows('SELECT mahasiswa_id, kode_cpl, kondisi, nilai, cakupan_persen, status, ambang, basis_hash, cara, dikunci_oleh, dikunci_pada, dibuka_oleh, dibuka_pada, alasan_buka FROM mte_cpl_kunci WHERE mahasiswa_id IN (' . implode(',', array_fill(0, count($ids), '?')) . ')', str_repeat('i', count($ids)), $ids);
    foreach ($rows as $r) {
        $out[(int) $r['mahasiswa_id']][$r['kode_cpl']] = $r;
    }
    return $out;
}

/** Nilai terkunci menggantikan hasil hitung; hasil hitung ulang tetap disimpan untuk deteksi perubahan. */
function mte_cpl_terapkan_kunci(array &$res, array $locks): void
{
    foreach ($res['cpl'] as $kode => $r) {
        $lock = $locks[$kode] ?? null;
        if (!$lock) {
            continue;
        }
        if ($lock['kondisi'] === 'dibuka') {
            $res['cpl'][$kode]['dibuka'] = $lock;
            continue;
        }
        $berubah = $lock['basis_hash'] !== $r['hash'] || $r['nilai'] === null || abs((float) $lock['nilai'] - (float) $r['nilai']) > 0.005;
        $res['cpl'][$kode] = array_merge($r, [
            'nilai' => (float) $lock['nilai'], 'status' => $lock['status'], 'final' => true, 'cakupan' => (float) $lock['cakupan_persen'] / 100,
            'kunci' => $lock, 'nilai_hitung' => $r['nilai'], 'status_hitung' => $r['status'], 'berubah' => $berubah,
        ]);
        if ($berubah) {
            $res['issues'][] = ['jenis' => 'berubah_setelah_kunci', 'tingkat' => 'peringatan', 'mk' => $kode, 'pesan' => 'Data/bobot berubah setelah dikunci. Nilai terkunci ' . mte_cpl_num($lock['nilai']) . ' tetap dipakai; hitung ulang saat ini ' . mte_cpl_num($r['nilai']) . '.'];
        }
    }
}

/**
 * Kunci semua CPL yang sudah final dan belum pernah dikunci.
 * CPL yang MK penyumbangnya masih punya temuan data dilewati kecuali $termasukTemuan.
 * CPL berkondisi "dibuka" tidak dikunci otomatis (gunakan kunci ulang).
 */
function mte_cpl_kunci_final(array $ctx, string $oleh, string $cara, ?array $mhsIds, bool $termasukTemuan, bool $hanyaTertutup = false): array
{
    $h = mte_cpl_hitung_semua($ctx, ['status' => 'semua']);
    $tutup = $hanyaTertutup ? mte_cpl_periode_ditutup() : [];
    $n = 0;
    $lewat = 0;
    foreach ($h['mahasiswa'] as $mid => $res) {
        if ($mhsIds !== null && !in_array((int) $mid, $mhsIds, true)) {
            continue;
        }
        foreach ($res['cpl'] as $kode => $r) {
            if ($r['kunci'] || $r['dibuka'] || !$r['final'] || $r['nilai'] === null) {
                continue;
            }
            if ($hanyaTertutup) {
                $semuaTutup = true;
                foreach ($r['items'] as $it) {
                    if ($it['nilai'] !== null && !isset($tutup[$it['ta']])) {
                        $semuaTutup = false;
                    }
                }
                if (!$semuaTutup) {
                    continue;
                }
            }
            if ($r['temuan'] && !$termasukTemuan) {
                $lewat++;
                continue;
            }
            mte_cpl_tulis_kunci((int) $mid, $kode, $r, (float) $ctx['set']['ambang_cpl'], $cara, $oleh, 'kunci', null);
            $n++;
        }
    }
    return ['dikunci' => $n, 'dilewati_temuan' => $lewat];
}

function mte_cpl_tulis_kunci(int $mid, string $kode, array $r, float $ambang, string $cara, string $oleh, string $aksi, ?string $alasan): void
{
    mte_portal_exec("INSERT INTO mte_cpl_kunci (mahasiswa_id, kode_cpl, kondisi, nilai, cakupan_persen, status, ambang, basis, basis_hash, cara, dikunci_oleh, dikunci_pada) VALUES (?,?, 'terkunci', ?,?,?,?,?,?,?,?, NOW())
        ON DUPLICATE KEY UPDATE kondisi='terkunci', nilai=VALUES(nilai), cakupan_persen=VALUES(cakupan_persen), status=VALUES(status), ambang=VALUES(ambang), basis=VALUES(basis), basis_hash=VALUES(basis_hash), cara=VALUES(cara), dikunci_oleh=VALUES(dikunci_oleh), dikunci_pada=NOW()",
        'isddsdssss', [$mid, $kode, round((float) $r['nilai_hitung'], 4), round($r['cakupan'] * 100, 2), $r['status_hitung'], $ambang, $r['basis'], $r['hash'], $cara, $oleh]);
    mte_portal_exec('INSERT INTO mte_cpl_kunci_log (mahasiswa_id, kode_cpl, aksi, nilai, alasan, oleh) VALUES (?,?,?,?,?,?)', 'issdss', [$mid, $kode, $aksi, round((float) $r['nilai_hitung'], 4), $alasan, $oleh]);
}

function mte_cpl_buka_kunci(int $mid, array $cpls, string $alasan, string $oleh): int
{
    $alasan = trim($alasan);
    if (mb_strlen($alasan, 'UTF-8') < 10) {
        throw new InvalidArgumentException('Alasan buka kunci wajib diisi (minimal 10 karakter), mis. koreksi nilai remedial yang sah.');
    }
    $n = 0;
    foreach ($cpls as $kode) {
        $lock = mte_portal_one("SELECT nilai FROM mte_cpl_kunci WHERE mahasiswa_id=? AND kode_cpl=? AND kondisi='terkunci'", 'is', [$mid, (string) $kode]);
        if (!$lock) {
            continue;
        }
        mte_portal_exec("UPDATE mte_cpl_kunci SET kondisi='dibuka', dibuka_oleh=?, dibuka_pada=NOW(), alasan_buka=? WHERE mahasiswa_id=? AND kode_cpl=?", 'ssis', [$oleh, substr($alasan, 0, 500), $mid, (string) $kode]);
        mte_portal_exec("INSERT INTO mte_cpl_kunci_log (mahasiswa_id, kode_cpl, aksi, nilai, alasan, oleh) VALUES (?,?,'buka',?,?,?)", 'isdss', [$mid, (string) $kode, (float) $lock['nilai'], substr($alasan, 0, 500), $oleh]);
        $n++;
    }
    if (!$n) {
        throw new InvalidArgumentException('Pilih minimal satu CPL terkunci.');
    }
    return $n;
}

/** Kunci kembali CPL yang dibuka (memakai hasil hitung terbaru); yang belum final tetap dibuka. */
function mte_cpl_kunci_ulang(array $ctx, int $mid, string $oleh): array
{
    $h = mte_cpl_hitung_semua($ctx, ['status' => 'semua']);
    $res = $h['mahasiswa'][$mid] ?? null;
    if (!$res) {
        throw new InvalidArgumentException('Mahasiswa tidak ditemukan.');
    }
    $n = 0;
    $tertunda = [];
    foreach ($res['cpl'] as $kode => $r) {
        if (!$r['dibuka']) {
            continue;
        }
        if (!$r['final'] || $r['nilai'] === null) {
            $tertunda[] = $kode;
            continue;
        }
        mte_cpl_tulis_kunci($mid, $kode, $r, (float) $ctx['set']['ambang_cpl'], 'manual', $oleh, 'kunci_ulang', $r['dibuka']['alasan_buka']);
        $n++;
    }
    return ['dikunci' => $n, 'tertunda' => $tertunda];
}

/** Dampak revisi/penghapusan versi bobot berlaku mulai $berlaku pada nilai yang sudah ada. */
function mte_cpl_dampak_versi(string $kodeMk, string $berlaku, array $cplBaru): array
{
    $max = mte_portal_one('SELECT MAX(kode_ta) ta FROM mte_cpl_nilai_komponen WHERE kode_mk=?', 's', [$kodeMk]);
    $maxTa = $max && $max['ta'] ? (string) $max['ta'] : null;
    $next = mte_portal_one('SELECT MIN(berlaku_mulai) b FROM mte_cpl_bobot_versi WHERE kode_mk=? AND berlaku_mulai>?', 'ss', [$kodeMk, $berlaku]);
    $sql = 'SELECT DISTINCT mahasiswa_id FROM mte_cpl_nilai_komponen WHERE kode_mk=? AND kode_ta>=?';
    $types = 'ss';
    $params = [$kodeMk, $berlaku];
    if ($next && $next['b']) {
        $sql .= ' AND kode_ta<?';
        $types .= 's';
        $params[] = $next['b'];
    }
    $mhs = array_map(function ($r) { return (int) $r['mahasiswa_id']; }, mte_portal_rows($sql, $types, $params));
    $cpls = $cplBaru;
    foreach (mte_portal_rows('SELECT DISTINCT b.kode_cpl FROM mte_cpl_bobot_cpmk b JOIN mte_cpl_bobot_versi v ON v.id=b.versi_id WHERE v.kode_mk=?', 's', [$kodeMk]) as $r) {
        $cpls[] = $r['kode_cpl'];
    }
    $cpls = array_values(array_unique($cpls));
    $terkunci = [];
    if ($mhs && $cpls) {
        $rows = mte_portal_rows("SELECT m.nama, k.kode_cpl FROM mte_cpl_kunci k JOIN mte_cpl_mahasiswa m ON m.id=k.mahasiswa_id WHERE k.kondisi='terkunci' AND k.mahasiswa_id IN (" . implode(',', array_fill(0, count($mhs), '?')) . ') AND k.kode_cpl IN (' . implode(',', array_fill(0, count($cpls), '?')) . ') ORDER BY m.nama, k.kode_cpl',
            str_repeat('i', count($mhs)) . str_repeat('s', count($cpls)), array_merge($mhs, $cpls));
        foreach ($rows as $r) {
            $terkunci[] = $r['nama'] . ' ' . $r['kode_cpl'];
        }
    }
    $sqlT = "SELECT MIN(n.kode_ta) mn FROM mte_cpl_nilai_komponen n JOIN mte_cpl_periode p ON p.kode_ta=n.kode_ta WHERE p.status='ditutup' AND n.kode_mk=? AND n.kode_ta>=?";
    $tT = 'ss';
    $pT = [$kodeMk, $berlaku];
    if ($next && $next['b']) {
        $sqlT .= ' AND n.kode_ta<?';
        $tT .= 's';
        $pT[] = $next['b'];
    }
    $tut = mte_portal_one($sqlT, $tT, $pT);
    $mxT = mte_portal_one("SELECT MAX(n.kode_ta) mx FROM mte_cpl_nilai_komponen n JOIN mte_cpl_periode p ON p.kode_ta=n.kode_ta WHERE p.status='ditutup' AND n.kode_mk=?", 's', [$kodeMk]);
    return ['max_ta' => $maxTa, 'mahasiswa' => $mhs, 'terkunci' => $terkunci, 'tutup_ta' => $tut && $tut['mn'] ? (string) $tut['mn'] : null, 'max_tutup' => $mxT && $mxT['mx'] ? (string) $mxT['mx'] : null];
}

/** CPL final yang seluruh nilainya berasal dari periode tertutup dikunci otomatis (dipanggil saat halaman dibuka). */
function mte_cpl_kunci_periode_tertutup(array $ctx, string $oleh): int
{
    $tutup = mte_cpl_periode_ditutup();
    if (!$tutup) {
        return 0;
    }
    $k = mte_cpl_kunci_final($ctx, $oleh, 'otomatis', null, false, true);
    return (int) $k['dikunci'];
}

/* ------------------------------------------------- alur akhir semester */

/** Semester yang terdaftar (dibuka di Setting prodi), urut naik. Dipakai wizard sinkron. */
function mte_cpl_pilihan_semester(): array
{
    $kini = mte_cpl_ta_dari_tanggal();
    $out = [];
    foreach (mte_portal_rows('SELECT kode_ta, status FROM mte_cpl_periode ORDER BY kode_ta') as $r) {
        $k = $r['kode_ta'];
        $out[$k] = ['kode' => $k, 'label' => mte_cpl_label_semester($k), 'status' => $r['status'], 'berjalan' => $k === $kini,
            'posisi' => $k === $kini ? 'berjalan' : (strcmp($k, $kini) < 0 ? 'lalu' : 'berikutnya')];
    }
    return $out;
}

/** Semester yang boleh dibuka: selalu semester aktif terakhir + 1 (tanpa ketik manual). */
function mte_cpl_semester_baru(): string
{
    $mx = mte_portal_one('SELECT MAX(kode_ta) k FROM mte_cpl_periode');
    return $mx && $mx['k'] ? mte_cpl_ta_berikut((string) $mx['k']) : mte_cpl_ta_dari_tanggal();
}

function mte_cpl_buka_semester(string $kode, string $oleh): void
{
    if ($kode !== mte_cpl_semester_baru()) {
        throw new InvalidArgumentException('Semester baru yang dapat dibuka hanya ' . mte_cpl_label_semester(mte_cpl_semester_baru()) . '.');
    }
    mte_cpl_ensure_periode($kode);
    mte_portal_exec("UPDATE mte_cpl_periode SET status='terbuka', catatan=? WHERE kode_ta=?", 'ss', ['Dibuka untuk sinkron oleh ' . $oleh . ' (' . date('d-m-Y H:i') . ' WIB)', $kode]);
}

/** Hapus semester terbuka yang belum punya nilai maupun versi bobot (mis. salah buka). */
function mte_cpl_hapus_semester(string $kode): void
{
    $p = mte_portal_one('SELECT status FROM mte_cpl_periode WHERE kode_ta=?', 's', [$kode]);
    if (!$p) {
        throw new InvalidArgumentException('Semester tidak ditemukan.');
    }
    if ($p['status'] === 'ditutup') {
        throw new InvalidArgumentException('Semester yang sudah dikunci tidak dapat dihapus.');
    }
    $n = mte_portal_one('SELECT (SELECT COUNT(*) FROM mte_cpl_nilai_komponen WHERE kode_ta=?) + (SELECT COUNT(*) FROM mte_cpl_bobot_versi WHERE berlaku_mulai=?) n', 'ss', [$kode, $kode]);
    if ((int) $n['n'] > 0) {
        throw new InvalidArgumentException('Semester ini sudah dipakai (nilai atau versi bobot), tidak dapat dihapus.');
    }
    mte_portal_exec('DELETE FROM mte_cpl_periode WHERE kode_ta=?', 's', [$kode]);
}

function mte_cpl_angka(string $v): ?float
{
    $v = trim(str_replace(['%', ' '], '', $v));
    if ($v === '') {
        return null;
    }
    if (strpos($v, ',') !== false && strpos($v, '.') !== false) {
        $v = str_replace('.', '', $v);
    }
    $v = str_replace(',', '.', $v);
    return is_numeric($v) ? (float) $v : null;
}

/** CSV template: nim;nama;angkatan;status;kode_mk;nama_mk;pengampu;komponen;nilai;prosentase */
function mte_cpl_parse_csv(string $text): array
{
    $text = preg_replace('/^\xEF\xBB\xBF/', '', $text);
    $lines = preg_split('/\r\n|\n|\r/', trim($text));
    if (!$lines || count($lines) < 2) {
        throw new InvalidArgumentException('CSV kosong atau hanya berisi judul kolom.');
    }
    $delim = substr_count($lines[0], ';') >= substr_count($lines[0], ',') ? ';' : ',';
    $head = array_map(function ($h) { return strtolower(trim($h, " \t\"'")); }, str_getcsv($lines[0], $delim));
    foreach (['nim', 'kode_mk', 'komponen', 'nilai'] as $need) {
        if (!in_array($need, $head, true)) {
            throw new InvalidArgumentException('Kolom "' . $need . '" tidak ada. Gunakan template CSV.');
        }
    }
    $byNim = [];
    foreach (array_slice($lines, 1) as $line) {
        if (trim($line) === '') {
            continue;
        }
        $cells = str_getcsv($line, $delim);
        $r = [];
        foreach ($head as $i => $h) {
            $r[$h] = isset($cells[$i]) ? trim($cells[$i]) : '';
        }
        $nim = strtoupper($r['nim']);
        if ($nim === '') {
            continue;
        }
        if (!isset($byNim[$nim])) {
            $byNim[$nim] = ['nim' => $nim, 'nama' => $r['nama'] ?? '', 'angkatan' => $r['angkatan'] ?? '', 'status' => $r['status'] ?? '', 'komponen' => []];
        }
        $byNim[$nim]['komponen'][] = ['kode_mk' => strtoupper($r['kode_mk']), 'nama_mk' => $r['nama_mk'] ?? '', 'pengampu' => $r['pengampu'] ?? '', 'komponen' => $r['komponen'], 'nilai' => mte_cpl_angka($r['nilai']), 'prosentase' => mte_cpl_angka($r['prosentase'] ?? '')];
    }
    return ['mahasiswa' => array_values($byNim)];
}

/** Pratinjau unggahan: cocokkan komponen SIA dengan master bobot yang berlaku pada semester $ta. */
function mte_cpl_validasi(array $ctx, array $payload, string $ta, bool $susulan = false): array
{
    $mk = [];
    $nBaru = 0;
    $nLama = 0;
    $nBaris = 0;
    $galat = [];
    foreach ((array) ($payload['mahasiswa'] ?? []) as $m) {
        $nim = strtoupper(trim((string) ($m['nim'] ?? '')));
        if (!preg_match('/^[A-Z0-9.\-]{3,20}$/', $nim)) {
            $galat[] = 'NIM "' . $nim . '" tidak valid.';
            continue;
        }
        $lama = mte_portal_one('SELECT id FROM mte_cpl_mahasiswa WHERE nim=?', 's', [$nim]);
        $lama ? $nLama++ : $nBaru++;
        $per = [];
        foreach ((array) ($m['komponen'] ?? []) as $k) {
            $kode = strtoupper(trim((string) ($k['kode_mk'] ?? '')));
            $per[$kode][] = $k;
            $nBaris++;
        }
        foreach ($per as $kode => $komps) {
            if (!isset($mk[$kode])) {
                $info = $ctx['mk'][$kode] ?? null;
                $versi = $info ? mte_cpl_resolve_versi($ctx['versi'], $kode, $ta) : null;
                $mk[$kode] = ['kode' => $kode, 'nama' => $info['nama'] ?? (string) ($komps[0]['nama_mk'] ?? ''), 'dikenal' => (bool) $info, 'versi' => $versi, 'mhs' => 0, 'lewat' => [], 'pola' => [], 'masalah' => [], 'perubahan' => $versi ? mte_cpl_uraian_perubahan($ctx['versi'], $kode, $versi, $ta) : null];
            }
            if ($susulan && $lama && (int) mte_portal_one('SELECT COUNT(*) n FROM mte_cpl_nilai_komponen WHERE mahasiswa_id=? AND kode_ta=? AND kode_mk=?', 'iss', [(int) $lama['id'], $ta, $kode])['n'] > 0) {
                $mk[$kode]['lewat'][] = $nim;
                continue;
            }
            $mk[$kode]['mhs']++;
            $v = $mk[$kode]['versi'];
            $byUrutan = $v && ($v['pencocokan'] ?? 'nomor') === 'urutan';
            $nos = [];
            $porsi = [];
            foreach (array_values($komps) as $i => $k) {
                $no = $byUrutan ? $i + 1 : (isset($k['no_cpmk']) && is_numeric($k['no_cpmk']) ? (int) $k['no_cpmk'] : mte_cpl_parse_no_cpmk((string) ($k['komponen'] ?? '')));
                $nos[] = $no === null ? '?' : $no;
                if ($no !== null && isset($k['prosentase']) && is_numeric($k['prosentase'])) {
                    $porsi[$no] = ($porsi[$no] ?? 0) + (float) $k['prosentase'];
                }
                if (!isset($k['nilai']) || !is_numeric($k['nilai'])) {
                    $mk[$kode]['masalah']['nilai_kosong'] = 'Ada komponen tanpa nilai.';
                }
            }
            $pola = implode(',', $nos);
            $mk[$kode]['pola'][$pola] = ($mk[$kode]['pola'][$pola] ?? 0) + 1;
            if (!$v) {
                continue;
            }
            $master = array_keys($v['cpmk']);
            $ada = array_values(array_unique(array_filter($nos, 'is_int')));
            $kurang = array_diff($master, $ada);
            $lebih = array_diff($ada, $master);
            if (in_array('?', $nos, true)) {
                $mk[$kode]['masalah']['tak_terbaca'] = 'Label komponen tanpa nomor CPMK.';
            }
            if ($kurang) {
                $mk[$kode]['masalah']['kurang'] = 'Master ' . count($master) . ' CPMK, SIA tidak mengirim CPMK-' . implode(', CPMK-', $kurang) . '.';
            }
            if ($lebih) {
                $mk[$kode]['masalah']['lebih'] = 'SIA mengirim CPMK-' . implode(', CPMK-', $lebih) . ' yang tidak ada di master (' . count($master) . ' CPMK); akan diabaikan.';
            }
            // MK yang bobotnya sengaja diubah untuk semester ini cukup diberi keterangan perubahan, tanpa peringatan porsi.
            foreach ($mk[$kode]['perubahan'] ? [] : $v['cpmk'] as $no => $c) {
                if (isset($porsi[$no]) && abs($porsi[$no] - $c['bobot'] * 100) > 0.5) {
                    $mk[$kode]['masalah']['porsi'] = 'Porsi CPMK di SIA berbeda dari master (mis. CPMK-' . $no . ': SIA ' . mte_cpl_num($porsi[$no]) . '%, master ' . mte_cpl_num($c['bobot'] * 100) . '%).';
                    break;
                }
            }
        }
    }
    foreach ($mk as $kode => $x) {
        if (!$x['dikenal']) {
            $mk[$kode]['masalah']['mk'] = 'Kode MK tidak ada di master kurikulum; nilainya tidak akan dihitung.';
        } elseif (!$x['versi']) {
            $mk[$kode]['masalah']['versi'] = 'Belum ada master bobot yang berlaku untuk semester ini.';
        }
    }
    ksort($mk);
    return ['mhs_baru' => $nBaru, 'mhs_lama' => $nLama, 'baris' => $nBaris, 'mk' => $mk, 'galat' => $galat, 'jumlah_masalah' => array_sum(array_map(function ($x) { return count($x['masalah']); }, $mk))];
}

/** Simpan unggahan semester, tutup semesternya, lalu kunci CPL yang menjadi final. */
function mte_cpl_selesai_semester(array $payload, string $ta, string $oleh): array
{
    mte_cpl_ensure_periode($ta);
    $p = mte_portal_one('SELECT status FROM mte_cpl_periode WHERE kode_ta=?', 's', [$ta]);
    if ($p && $p['status'] === 'ditutup') {
        throw new InvalidArgumentException(mte_cpl_label_semester($ta) . ' sudah ditutup dan dikunci. Perubahan nilai hanya lewat remedial.');
    }
    $payload['kode_ta'] = $ta;
    foreach ($payload['mahasiswa'] as $i => $m) {
        foreach ((array) ($m['komponen'] ?? []) as $j => $k) {
            $payload['mahasiswa'][$i]['komponen'][$j]['kode_ta'] = $ta;
        }
    }
    $res = mte_cpl_ingest($payload, 'unggah-semester', $oleh);
    mte_cpl_tutup_periode($ta, 'Ditutup setelah unggah nilai akhir semester', $oleh);
    $k = mte_cpl_kunci_final(mte_cpl_context(), $oleh, 'otomatis', null, true);
    $res['dikunci_final'] = (int) $res['dikunci']['dikunci'] + (int) $k['dikunci'];
    return $res;
}

/** Unggah susulan ke semester yang sudah dikunci: hanya mahasiswa/MK yang belum punya nilai; nilai lama dan CPL terkunci tidak berubah. */
function mte_cpl_susulan(array $payload, string $ta, string $oleh): array
{
    $p = mte_portal_one('SELECT status FROM mte_cpl_periode WHERE kode_ta=?', 's', [$ta]);
    if (!$p || $p['status'] !== 'ditutup') {
        throw new InvalidArgumentException('Unggah susulan hanya untuk semester yang sudah dikunci; gunakan Sinkron akhir semester biasa.');
    }
    $payload['kode_ta'] = $ta;
    foreach ($payload['mahasiswa'] as $i => $m) {
        foreach ((array) ($m['komponen'] ?? []) as $j => $k) {
            $payload['mahasiswa'][$i]['komponen'][$j]['kode_ta'] = $ta;
        }
    }
    $res = mte_cpl_ingest($payload, 'unggah-susulan', $oleh, true);
    $k = mte_cpl_kunci_final(mte_cpl_context(), $oleh, 'otomatis', null, true);
    $res['dikunci_final'] = (int) $res['dikunci']['dikunci'] + (int) $k['dikunci'];
    return $res;
}

/** Remedial sebelum yudisium: ubah nilai komponen pada semester yang sudah dikunci, lalu kunci ulang CPL terkait. */
function mte_cpl_remedial(int $mid, string $kodeMk, string $ta, array $nilaiBaru, string $alasan, string $oleh): array
{
    $alasan = trim($alasan);
    if (mb_strlen($alasan, 'UTF-8') < 10) {
        throw new InvalidArgumentException('Alasan remedial wajib diisi (minimal 10 karakter), mis. nomor BA remedial.');
    }
    $mhs = mte_portal_one('SELECT status, nama FROM mte_cpl_mahasiswa WHERE id=?', 'i', [$mid]);
    if (!$mhs) {
        throw new InvalidArgumentException('Mahasiswa tidak ditemukan.');
    }
    if ($mhs['status'] === 'lulus') {
        throw new InvalidArgumentException($mhs['nama'] . ' sudah yudisium (status lulus); nilai CPL tidak dapat diubah lagi.');
    }
    $ubah = 0;
    $db = mte_portal_db();
    $db->begin_transaction();
    try {
        foreach ($nilaiBaru as $urutan => $v) {
            $v = is_string($v) ? mte_cpl_angka($v) : $v;
            if ($v === null) {
                continue;
            }
            if ($v < 0 || $v > 100) {
                throw new InvalidArgumentException('Nilai remedial harus 0–100.');
            }
            $row = mte_portal_one('SELECT id, nilai FROM mte_cpl_nilai_komponen WHERE mahasiswa_id=? AND kode_mk=? AND kode_ta=? AND urutan=?', 'issi', [$mid, $kodeMk, $ta, (int) $urutan]);
            if (!$row || abs((float) $row['nilai'] - $v) < 0.005) {
                continue;
            }
            mte_portal_exec('UPDATE mte_cpl_nilai_komponen SET nilai_awal=COALESCE(nilai_awal, nilai), nilai=?, remedial_pada=?, remedial_oleh=?, remedial_alasan=? WHERE id=?', 'dsssi', [$v, date('Y-m-d H:i:s'), $oleh, substr($alasan, 0, 500), (int) $row['id']]);
            $ubah++;
        }
        $db->commit();
    } catch (Throwable $e) {
        $db->rollback();
        throw $e;
    }
    if (!$ubah) {
        throw new InvalidArgumentException('Tidak ada nilai yang berubah.');
    }
    $ctx = mte_cpl_context();
    $h = mte_cpl_hitung_semua($ctx, ['status' => 'semua']);
    $res = $h['mahasiswa'][$mid];
    $relock = [];
    foreach ($res['cpl'] as $kode => $r) {
        if ($r['kunci'] && $r['berubah'] && $r['nilai_hitung'] !== null) {
            $r['status_hitung'] = $r['status_hitung'] === 'sementara' ? ($r['nilai_hitung'] >= (float) $ctx['set']['ambang_cpl'] ? 'tercapai' : 'belum') : $r['status_hitung'];
            mte_cpl_tulis_kunci($mid, $kode, $r, (float) $ctx['set']['ambang_cpl'], 'remedial', $oleh, 'remedial', $alasan);
            $relock[] = $kode . ' ' . mte_cpl_num($r['nilai']) . ' → ' . mte_cpl_num($r['nilai_hitung']);
        }
    }
    return ['komponen' => $ubah, 'cpl' => $relock];
}

/** Semester kurikulum paling akhir yang menyumbang tiap CPL (kapan CPL bisa final). */
function mte_cpl_semester_final(array $ctx): array
{
    $out = [];
    foreach ($ctx['mk'] as $kode => $info) {
        if ((int) $info['aktif'] !== 1) {
            continue;
        }
        foreach ($ctx['mk_cpl'][$kode] ?? [] as $cpl) {
            $out[$cpl] = max($out[$cpl] ?? 0, (int) $info['semester_kurikulum']);
        }
    }
    return $out;
}

/** Uraian singkat bila versi bobot MK diubah tepat untuk semester $ta, mis. "Berubah dari 7 CPMK menjadi 4 CPMK". */
function mte_cpl_uraian_perubahan(array $versions, string $kodeMk, array $versi, string $ta): ?string
{
    if ($versi['berlaku_mulai'] !== $ta) {
        return null;
    }
    $lama = null;
    foreach ($versions[$kodeMk] ?? [] as $v) {
        if (strcmp($v['berlaku_mulai'], $ta) < 0) {
            $lama = $v;
        }
    }
    if (!$lama) {
        return null; // versi awal kurikulum, bukan perubahan
    }
    $nLama = count($lama['cpmk']);
    $nBaru = count($versi['cpmk']);
    if ($nLama !== $nBaru) {
        return 'Berubah dari ' . $nLama . ' CPMK menjadi ' . $nBaru . ' CPMK.';
    }
    $cplBeda = false;
    foreach ($versi['cpmk'] as $no => $c) {
        if (($lama['cpmk'][$no]['cpl'] ?? null) !== $c['cpl']) {
            $cplBeda = true;
        }
    }
    return $cplBeda ? 'CPL tujuan CPMK diubah untuk semester ini (' . $nBaru . ' CPMK).' : 'Porsi pertemuan diubah untuk semester ini (' . $nBaru . ' CPMK).';
}

/** Porsi pertemuan bulat (jumlah $total) dari bobot pecahan, metode sisa terbesar. */
function mte_cpl_porsi_bulat(array $bobot, int $total = 16): array
{
    $sum = array_sum($bobot);
    if ($sum <= 0 || !$bobot) {
        return array_map(function () { return 1; }, $bobot);
    }
    $raw = [];
    foreach ($bobot as $k => $b) {
        $raw[$k] = $b / $sum * $total;
    }
    $out = array_map(function ($x) { return max(1, (int) floor($x + 1e-9)); }, $raw);
    $sisa = $total - array_sum($out);
    if ($sisa > 0) {
        $frac = [];
        foreach ($raw as $k => $x) {
            $frac[$k] = $x - floor($x + 1e-9);
        }
        arsort($frac);
        foreach (array_keys($frac) as $k) {
            if ($sisa-- <= 0) {
                break;
            }
            $out[$k]++;
        }
    }
    return $out;
}

/* ------------------------------------------------- pemasangan otomatis */

const MTE_CPL_VERSI_SKEMA = '3';

function mte_cpl_jalankan_sql(string $file): void
{
    $sql = @file_get_contents(__DIR__ . '/' . $file);
    if ($sql === false) {
        throw new RuntimeException('Berkas ' . $file . ' tidak ditemukan.');
    }
    $db = mte_portal_db();
    try {
        $db->multi_query($sql);
        do {
            if ($r = $db->store_result()) {
                $r->free();
            }
        } while ($db->more_results() && $db->next_result());
    } catch (mysqli_sql_exception $e) {
        while ($db->more_results() && @$db->next_result()) {
        }
        throw new RuntimeException($file . ': ' . $e->getMessage());
    }
    if ($db->errno) {
        throw new RuntimeException($file . ': ' . $db->error);
    }
}

function mte_cpl_tandai_skema(): void
{
    mte_portal_exec("INSERT INTO mte_cpl_pengaturan (kunci, nilai, keterangan) VALUES ('versi_skema', ?, 'Versi struktur tabel modul (diisi otomatis)') ON DUPLICATE KEY UPDATE nilai=VALUES(nilai)", 's', [MTE_CPL_VERSI_SKEMA]);
}

/** Perbarui struktur tabel lama secara otomatis (idempoten). true bila ada pembaruan. */
function mte_cpl_migrasi(): bool
{
    $v = mte_portal_one("SELECT nilai FROM mte_cpl_pengaturan WHERE kunci='versi_skema'");
    if ($v && $v['nilai'] === MTE_CPL_VERSI_SKEMA) {
        return false;
    }
    mte_cpl_jalankan_sql('schema.sql');
    mte_cpl_tandai_skema();
    return true;
}

const MTE_CPL_SEED_CONTOH = 'seed_contoh_202520262.sql';

/** Data contoh berisi data pribadi mahasiswa, tidak ikut repositori; tombolnya hanya muncul bila berkas ada. */
function mte_cpl_ada_contoh(): bool
{
    return is_file(__DIR__ . '/' . MTE_CPL_SEED_CONTOH);
}

/** Pasang tabel + master kurikulum (tanpa mahasiswa); $contoh=true menambahkan data contoh bila tersedia. */
function mte_cpl_pasang(bool $contoh): void
{
    mte_cpl_jalankan_sql('schema.sql');
    mte_cpl_jalankan_sql('seed_master.sql');
    mte_cpl_tandai_skema();
    if ($contoh && mte_cpl_ada_contoh()) {
        mte_cpl_jalankan_sql(MTE_CPL_SEED_CONTOH);
    }
}

/** Ringkasan isi data mahasiswa (untuk konfirmasi pengosongan). */
function mte_cpl_ringkas_data(): array
{
    $r = mte_portal_one('SELECT (SELECT COUNT(*) FROM mte_cpl_mahasiswa) mhs, (SELECT COUNT(*) FROM mte_cpl_nilai_komponen) nilai, (SELECT COUNT(*) FROM mte_cpl_kunci) kunci,
        (SELECT COUNT(*) FROM mte_cpl_bobot_versi) versi, (SELECT COUNT(*) FROM mte_cpl_mk) mk, (SELECT COUNT(*) FROM mte_cpl_cpl) cpl');
    return array_map('intval', $r ?: []);
}

/**
 * Kosongkan data mahasiswa: nama, nilai komponen, kunci CPL, log kunci/remedial, log sinkron.
 * Master dipertahankan: CPL, MK, pemetaan MK–CPL, seluruh versi master bobot, pengaturan.
 * Semester yang dipakai versi bobot tetap ada tetapi dibuka kembali (siap diunggah ulang); semester lain dihapus.
 */
function mte_cpl_kosongkan_mahasiswa(): array
{
    $sebelum = mte_cpl_ringkas_data();
    $db = mte_portal_db();
    $db->begin_transaction();
    try {
        foreach (['mte_cpl_kunci_log', 'mte_cpl_kunci', 'mte_cpl_nilai_komponen', 'mte_cpl_sinkron', 'mte_cpl_mahasiswa'] as $t) {
            $db->query('DELETE FROM ' . $t);
        }
        $db->query('DELETE FROM mte_cpl_periode WHERE kode_ta NOT IN (SELECT berlaku_mulai FROM mte_cpl_bobot_versi)');
        $db->query("UPDATE mte_cpl_periode SET status='terbuka', jadwal_tutup=NULL, ditutup_pada=NULL, ditutup_oleh=NULL, catatan='Siap diunggah (data mahasiswa dikosongkan)'");
        $db->commit();
    } catch (Throwable $e) {
        $db->rollback();
        throw $e;
    }
    foreach (['mte_cpl_kunci_log', 'mte_cpl_nilai_komponen', 'mte_cpl_sinkron', 'mte_cpl_mahasiswa'] as $t) {
        try {
            $db->query('ALTER TABLE ' . $t . ' AUTO_INCREMENT = 1');
        } catch (Throwable $e) {
            // tidak wajib (akun tanpa hak ALTER)
        }
    }
    return $sebelum;
}

/* ------------------------------------------------- patch data (DML saja, tanpa hak DDL) */

/**
 * Koreksi data master yang diputuskan prodi setelah modul terpasang. Setiap patch berjalan sekali,
 * ditandai kunci 'patch:<nama>' di mte_cpl_pengaturan. Mengembalikan pesan untuk ditampilkan.
 */
function mte_cpl_patch_data(): array
{
    $patches = [
        // Rapat prodi 4 Des 2026: Seminar Proposal & Seminar Hasil CPMK-1 (CP-04) 75%, CPMK-2 (CP-06) 25%.
        'sempro_semhas_75_25' => function (): string {
            $pesan = [];
            foreach (['MTE25211' => 'Seminar Proposal', 'MTE25221' => 'Seminar Hasil'] as $mk => $nama) {
                $n = (int) mte_portal_one('SELECT COUNT(*) n FROM mte_cpl_nilai_komponen WHERE kode_mk=?', 's', [$mk])['n'];
                if ($n > 0) {
                    $pesan[] = $nama . ' sudah memiliki nilai, porsi tidak diubah otomatis (ubah lewat Sinkron langkah 2)';
                    continue;
                }
                foreach (mte_portal_rows('SELECT id FROM mte_cpl_bobot_versi WHERE kode_mk=?', 's', [$mk]) as $v) {
                    $rows = mte_portal_rows('SELECT no_cpmk, kode_cpl, pertemuan FROM mte_cpl_bobot_cpmk WHERE versi_id=? ORDER BY no_cpmk', 'i', [(int) $v['id']]);
                    $pola = implode('|', array_map(function ($r) { return $r['no_cpmk'] . ':' . $r['kode_cpl'] . ':' . (float) $r['pertemuan']; }, $rows));
                    if ($pola !== '1:CP-04:8|2:CP-06:8') {
                        continue;
                    }
                    mte_portal_exec('UPDATE mte_cpl_bobot_cpmk SET pertemuan=CASE no_cpmk WHEN 1 THEN 12 ELSE 4 END WHERE versi_id=?', 'i', [(int) $v['id']]);
                    mte_portal_exec("UPDATE mte_cpl_bobot_versi SET alasan_revisi=LEFT(CONCAT(alasan_revisi, '; porsi CPMK-1 : CPMK-2 = 12 : 4 pertemuan (75% : 25%), keputusan prodi 4 Desember 2026'), 500) WHERE id=?", 'i', [(int) $v['id']]);
                    $pesan[] = $nama . ' 75% : 25%';
                }
            }
            return implode('; ', $pesan);
        },
    ];
    $hasil = [];
    foreach ($patches as $nama => $fn) {
        $kunci = 'patch:' . $nama;
        if (mte_portal_one('SELECT kunci FROM mte_cpl_pengaturan WHERE kunci=?', 's', [$kunci])) {
            continue;
        }
        $db = mte_portal_db();
        $db->begin_transaction();
        try {
            $msg = $fn();
            mte_portal_exec('INSERT INTO mte_cpl_pengaturan (kunci, nilai, keterangan) VALUES (?, ?, ?)', 'sss', [$kunci, date('Y-m-d H:i'), mb_substr('Patch data: ' . ($msg !== '' ? $msg : 'tidak ada perubahan'), 0, 255)]);
            $db->commit();
            if ($msg !== '') {
                $hasil[] = $msg;
            }
        } catch (Throwable $e) {
            $db->rollback();
            throw $e;
        }
    }
    return $hasil;
}
