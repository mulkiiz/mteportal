<?php
// Hitung-CPL · tampilan (di-include oleh index.php; tidak dapat dibuka langsung)
if (!defined('MTE_PORTAL_ROUTED') || !isset($views)) {
    http_response_code(404);
    exit;
}

/** Geser kode periode SIA sejumlah $n semester reguler. */
function mte_cpl_geser_ta(string $ta, int $n): string
{
    for ($i = 0; $i < $n; $i++) {
        $ta = mte_cpl_ta_berikut($ta);
    }
    return $ta;
}
/** Urutan semester ke-berapa $ta dihitung dari $mulai (1 = semester pertama). */
function mte_cpl_semester_ke(string $mulai, string $ta): ?int
{
    if (!preg_match('/^(\d{4})\d{4}([12])$/', $mulai, $a) || !preg_match('/^(\d{4})\d{4}([12])$/', $ta, $b)) {
        return null;
    }
    return ((int) $b[1] * 2 + (int) $b[2]) - ((int) $a[1] * 2 + (int) $a[2]) + 1;
}

/** Warna kategori angkatan (urutan tetap, tidak diputar ulang). */
function mte_cpl_warna_seri(): array
{
    return ['#257de0', '#f47230', '#00b894', '#f2a600', '#ee7fac', '#008a17', '#6a4ce2', '#ec4647'];
}

/**
 * Seri diagram: ['label'=>, 'warna'=>, 'nilai'=>[kode_cpl => ['v'=>?float,'final'=>bool,'tip'=>string]]]
 */
function mte_cpl_seri_angkatan(array $agKohort): array
{
    $warna = mte_cpl_warna_seri();
    $out = [];
    $i = 0;
    foreach ($agKohort as $ang => $ag) {
        $nilai = [];
        foreach ($ag as $kode => $p) {
            $final = $p['jumlah_mhs'] > 0 && $p['jumlah_final'] === $p['jumlah_mhs'];
            $nilai[$kode] = ['v' => $p['rerata'], 'final' => $final,
                'tip' => $kode . ' · Angkatan ' . $ang . ': ' . ($p['rerata'] === null ? 'belum ada nilai' : 'rerata ' . mte_cpl_num($p['rerata']) . ' · ' . ($final ? 'final' : 'berjalan, ' . $p['jumlah_final'] . '/' . $p['jumlah_mhs'] . ' mahasiswa final') . ' · ' . $p['lulus_ambang'] . '/' . $p['jumlah_data'] . ' ≥ ambang')];
        }
        $out[] = ['label' => 'Angkatan ' . $ang, 'warna' => $warna[$i++ % count($warna)], 'nilai' => $nilai];
    }
    return $out;
}

/** Diagram batang (berkelompok bila >1 seri). $ref = penanda rerata pembanding per CPL (opsional). SVG statis, aman untuk CSP. */
function mte_cpl_svg_batang(array $kodeCpl, array $seri, float $ambang, string $id, ?array $ref = null, bool $label = false, ?array $href = null): string
{
    $nG = count($kodeCpl);
    $nS = count($seri);
    $W = 760; $H = 400; $L = 40; $R = 80; $T = 24; $B = 40;
    $pw = $W - $L - $R; $ph = $H - $T - $B; $base = $T + $ph;
    $gw = $pw / max(1, $nG);
    $bw = min($nS === 1 ? 44.0 : 26.0, ($gw * 0.72 - ($nS - 1) * 2) / max(1, $nS));
    $grp = $nS * $bw + ($nS - 1) * 2;
    $y = function ($v) use ($T, $ph) { return $T + $ph * (1 - max(0, min(100, $v)) / 100); };
    $f = function ($v) { return number_format($v, 1, '.', ''); };
    $o = '<svg class="cpl-chart-svg" viewBox="0 0 ' . $W . ' ' . $H . '" role="img" aria-label="Diagram batang nilai CPL"><defs>';
    foreach ($seri as $si => $s) {
        $o .= '<pattern id="' . $id . '-h' . $si . '" width="6" height="6" patternUnits="userSpaceOnUse" patternTransform="rotate(45)"><rect width="6" height="6" fill="' . $s['warna'] . '" fill-opacity=".28"/><rect width="2.5" height="6" fill="' . $s['warna'] . '"/></pattern>';
    }
    $o .= '</defs>';
    foreach ([0, 25, 50, 75, 100] as $g) {
        $gy = $f($y($g));
        $o .= '<line class="cpl-ch-grid" x1="' . $L . '" x2="' . ($W - $R) . '" y1="' . $gy . '" y2="' . $gy . '"/><text class="cpl-ch-tick" x="' . ($L - 8) . '" y="' . $f($y($g) + 4) . '" text-anchor="end">' . $g . '</text>';
    }
    foreach ($kodeCpl as $gi => $kode) {
        $x0 = $L + $gi * $gw + ($gw - $grp) / 2;
        foreach ($seri as $si => $s) {
            $d0 = $s['nilai'][$kode] ?? ['v' => null, 'final' => false, 'tip' => $kode];
            $x = $x0 + $si * ($bw + 2);
            $tag = isset($href[$kode]) ? 'a' : 'g';
            $o .= '<' . $tag . ' class="cpl-ch-bar"' . ($tag === 'a' ? ' href="' . mte_cpl_e($href[$kode]) . '"' : '') . '><title>' . mte_cpl_e($d0['tip']) . '</title><rect class="cpl-ch-hit" x="' . $f($x) . '" y="' . $T . '" width="' . $f($bw) . '" height="' . $ph . '"/>';
            if ($d0['v'] === null) {
                $o .= '<line class="cpl-ch-none" x1="' . $f($x + 2) . '" x2="' . $f($x + $bw - 2) . '" y1="' . $f($base - 1.5) . '" y2="' . $f($base - 1.5) . '"/></' . $tag . '>';
                continue;
            }
            $top = $y($d0['v']);
            $h = $base - $top;
            $r = min(4, $bw / 2, $h);
            $d = 'M' . $f($x) . ' ' . $f($base) . 'V' . $f($top + $r) . 'Q' . $f($x) . ' ' . $f($top) . ' ' . $f($x + $r) . ' ' . $f($top) . 'H' . $f($x + $bw - $r) . 'Q' . $f($x + $bw) . ' ' . $f($top) . ' ' . $f($x + $bw) . ' ' . $f($top + $r) . 'V' . $f($base) . 'Z';
            $o .= '<path d="' . $d . '" fill="' . ($d0['final'] ? $s['warna'] : 'url(#' . $id . '-h' . $si . ')') . '"/>';
            if ($label) {
                $ly = $top;
                if ($ref !== null && isset($ref[$kode]) && $ref[$kode] !== null) {
                    $ly = min($ly, $y($ref[$kode]));
                }
                $o .= '<text class="cpl-ch-val" x="' . $f($x + $bw / 2) . '" y="' . $f($ly - 7) . '" text-anchor="middle">' . mte_cpl_num($d0['v'], 1) . '</text>';
            }
            $o .= '</' . $tag . '>';
        }
        if ($ref !== null && isset($ref[$kode]) && $ref[$kode] !== null) {
            $ry = $f($y($ref[$kode]));
            $o .= '<line class="cpl-ch-ref" x1="' . $f($x0 - 8) . '" x2="' . $f($x0 + $grp + 8) . '" y1="' . $ry . '" y2="' . $ry . '"><title>' . mte_cpl_e($kode . ' · rerata angkatan ' . mte_cpl_num($ref[$kode])) . '</title></line>';
        }
        $o .= '<text class="cpl-ch-x" x="' . $f($L + $gi * $gw + $gw / 2) . '" y="' . ($base + 22) . '" text-anchor="middle">' . mte_cpl_e($kode) . '</text>';
    }
    $ay = $f($y($ambang));
    $o .= '<line class="cpl-ch-base" x1="' . $L . '" x2="' . ($W - $R) . '" y1="' . $base . '" y2="' . $base . '"/>';
    $o .= '<line class="cpl-ch-ambang" x1="' . $L . '" x2="' . ($W - $R) . '" y1="' . $ay . '" y2="' . $ay . '"/><text class="cpl-ch-amb" x="' . ($W - $R + 6) . '" y="' . $f($y($ambang) + 4) . '">ambang ' . mte_cpl_num($ambang, 0) . '</text>';
    return $o . '</svg>';
}

/**
 * Diagram laba-laba (radar) 0–100. Seri lengkap (semua CPL berdata) digambar sebagai poligon berisi;
 * seri belum lengkap hanya garis antar-CPL berdata yang bersebelahan + titik, tanpa menganggap kosong = 0.
 * Titik penuh = final, titik berlubang = berjalan/sementara. $seri[i]['putus'] = true untuk garis pembanding putus-putus.
 */
function mte_cpl_svg_radar(array $kodeCpl, array $seri, float $ambang): string
{
    $n = count($kodeCpl);
    $W = 500; $H = 440; $cx = 250; $cy = 222; $R = 158;
    $f = function ($v) { return number_format($v, 1, '.', ''); };
    $pt = function ($i, $v) use ($n, $cx, $cy, $R) {
        $a = -M_PI / 2 + 2 * M_PI * $i / max(1, $n);
        $r = $R * max(0, min(100, $v)) / 100;
        return [$cx + $r * cos($a), $cy + $r * sin($a)];
    };
    $poly = function (float $v) use ($n, $pt, $f) {
        $p = [];
        for ($i = 0; $i < $n; $i++) {
            list($x, $y) = $pt($i, $v);
            $p[] = $f($x) . ',' . $f($y);
        }
        return implode(' ', $p);
    };
    $o = '<svg class="cpl-radar-svg" viewBox="0 0 ' . $W . ' ' . $H . '" role="img" aria-label="Diagram laba-laba nilai CPL">';
    foreach ([25, 50, 75, 100] as $g) {
        $o .= '<polygon class="cpl-rd-grid" points="' . $poly($g) . '"/>';
        list($tx, $ty) = $pt(0.5, $g * cos(M_PI / $n));
        $o .= '<text class="cpl-rd-tick" x="' . $f($tx) . '" y="' . $f($ty + 4) . '" text-anchor="middle">' . $g . '</text>';
    }
    $o .= '<polygon class="cpl-rd-ambang" points="' . $poly($ambang) . '"/>';
    foreach ($kodeCpl as $i => $kode) {
        list($x, $y) = $pt($i, 100);
        $o .= '<line class="cpl-rd-axis" x1="' . $cx . '" y1="' . $cy . '" x2="' . $f($x) . '" y2="' . $f($y) . '"/>';
        list($lx, $ly) = $pt($i, 109);
        $dx = $lx - $cx;
        $anchor = abs($dx) < 8 ? 'middle' : ($dx > 0 ? 'start' : 'end');
        $dy = abs($dx) < 8 ? ($ly < $cy ? -4 : 14) : 5;
        $o .= '<text class="cpl-ch-x" x="' . $f($lx) . '" y="' . $f($ly + $dy) . '" text-anchor="' . $anchor . '">' . mte_cpl_e($kode) . '</text>';
    }
    foreach ($seri as $s) {
        $c = $s['warna'];
        $vals = [];
        foreach ($kodeCpl as $i => $kode) {
            $vals[$i] = $s['nilai'][$kode] ?? ['v' => null, 'final' => false, 'tip' => $kode];
        }
        $dash = !empty($s['putus']) ? ' stroke-dasharray="6 4"' : '';
        $lengkap = !in_array(null, array_column($vals, 'v'), true);
        if ($lengkap) {
            $p = [];
            foreach ($vals as $i => $d0) {
                list($x, $y) = $pt($i, $d0['v']);
                $p[] = $f($x) . ',' . $f($y);
            }
            $o .= '<polygon points="' . implode(' ', $p) . '" fill="' . $c . '" fill-opacity="' . (!empty($s['putus']) ? '0' : '.14') . '" stroke="' . $c . '" stroke-width="2"' . $dash . ' stroke-linejoin="round"/>';
        } else {
            // garis hanya antar-CPL bersebelahan yang sama-sama berdata
            $ada = array_keys(array_filter($vals, function ($d0) { return $d0['v'] !== null; }));
            $m = count($ada);
            for ($k = 0; $m > 1 && $k < $m; $k++) {
                if ($m === 2 && $k === 1) {
                    break;
                }
                $i = $ada[$k];
                $j = $ada[($k + 1) % $m];
                list($x1, $y1) = $pt($i, $vals[$i]['v']);
                list($x2, $y2) = $pt($j, $vals[$j]['v']);
                if (($i + 1) % $n !== $j) {
                    continue; // CPL di antaranya belum ada nilai: tidak disambung
                }
                $o .= '<line x1="' . $f($x1) . '" y1="' . $f($y1) . '" x2="' . $f($x2) . '" y2="' . $f($y2) . '" stroke="' . $c . '" stroke-width="2"' . $dash . ' stroke-linecap="round"/>';
            }
        }
        if (!empty($s['putus'])) {
            foreach ($vals as $i => $d0) {
                if ($d0['v'] !== null) {
                    list($x, $y) = $pt($i, $d0['v']);
                    $o .= '<g class="cpl-rd-pt"><title>' . mte_cpl_e($d0['tip'] . ' ' . mte_cpl_num($d0['v'])) . '</title><rect x="' . $f($x - 3.5) . '" y="' . $f($y - 3.5) . '" width="7" height="7" transform="rotate(45 ' . $f($x) . ' ' . $f($y) . ')" fill="' . $c . '"/></g>';
                }
            }
        } else {
            foreach ($vals as $i => $d0) {
                if ($d0['v'] === null) {
                    continue;
                }
                list($x, $y) = $pt($i, $d0['v']);
                $o .= '<g class="cpl-rd-pt"><title>' . mte_cpl_e($d0['tip']) . '</title><circle cx="' . $f($x) . '" cy="' . $f($y) . '" r="10" class="cpl-ch-hit"/><circle cx="' . $f($x) . '" cy="' . $f($y) . '" r="4.5" fill="' . ($d0['final'] ? $c : '#fff') . '" stroke="' . ($d0['final'] ? '#fff' : $c) . '" stroke-width="2"/></g>';
            }
        }
    }
    return $o . '</svg>';
}

/** Legenda HTML (teks memakai tinta teks, warna hanya pada penanda). */
function mte_cpl_legenda(array $seri, string $id, bool $status = true): string
{
    $o = '<div class="cpl-legend-row">';
    foreach ($seri as $s) {
        $o .= '<span class="cpl-leg"><svg width="16" height="14" aria-hidden="true">' . (!empty($s['putus']) ? '<line x1="0" y1="7" x2="16" y2="7" stroke="' . $s['warna'] . '" stroke-width="2.5" stroke-dasharray="4 3"/>' : '<rect width="14" height="14" rx="3" fill="' . $s['warna'] . '"/>') . '</svg>' . mte_cpl_e($s['label']) . '</span>';
    }
    if ($status) {
        $o .= '<span class="cpl-leg cpl-leg-sep"><svg width="14" height="14" aria-hidden="true"><rect width="14" height="14" rx="3" fill="#8a96a8"/></svg>final</span>'
            . '<span class="cpl-leg"><svg width="14" height="14" aria-hidden="true"><defs><pattern id="' . $id . '-leg" width="4" height="4" patternUnits="userSpaceOnUse" patternTransform="rotate(45)"><rect width="4" height="4" fill="#dde2ea"/><rect width="2" height="4" fill="#8a96a8"/></pattern></defs><rect width="14" height="14" rx="3" fill="url(#' . $id . '-leg)"/></svg>berjalan / sementara</span>'
            . '<span class="cpl-leg"><svg width="16" height="14" aria-hidden="true"><line x1="0" y1="7" x2="16" y2="7" stroke="#c99a3b" stroke-width="1.5" stroke-dasharray="4 3"/></svg>ambang</span>';
    }
    return $o . '</div>';
}

$langkah = isset($_GET['langkah']) && in_array($_GET['langkah'], ['1', '2', '3', '4'], true) ? (int) $_GET['langkah'] : 1;
if ($taWizard === null && $langkah > 1 && $langkah < 4) {
    $langkah = 1;
}
?><!doctype html>
<html lang="id">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="color-scheme" content="light">
<title>Hitung-CPL · MTE UNSOED</title>
<link rel="icon" type="image/svg+xml" href="<?= mte_cpl_e($assetPath) ?>/unsoed-favicon.svg?v=1">
<link rel="stylesheet" href="<?= mte_cpl_e($assetPath) ?>/st-base.css?v=1">
<link rel="stylesheet" href="<?= mte_cpl_e($assetPath) ?>/portal-admin.css?v=16">
<link rel="stylesheet" href="<?= mte_cpl_e($assetPath) ?>/portal-brand.css?v=2">
<link rel="stylesheet" href="cpl.css?v=3">
<script src="cpl.js?v=3" defer></script>
</head>
<body class="st-app admin-page cpl-app">
<svg class="cpl-defs" aria-hidden="true" focusable="false"><defs><pattern id="cpl-hatch" width="4" height="4" patternUnits="userSpaceOnUse" patternTransform="rotate(45)"><rect width="4" height="4" fill="#9db8f5"/><rect width="2" height="4" fill="#5b86e8"/></pattern></defs></svg>
<header class="admin-header no-print">
  <a class="admin-brand" href="<?= mte_cpl_e(mte_cpl_link()) ?>"><?php mteAdminBrand('Hitung capaian CPL'); ?></a>
  <nav class="admin-header-actions" aria-label="Pengelolaan MTE">
    <a class="admin-button admin-button-quiet cpl-dashboard-link" href="<?= mte_cpl_e(mte_portal_url('/admin/')) ?>"><?php mteIcon($assetPath, 'arrow'); ?> Dashboard MTE</a>
    <form method="post" action="<?= mte_cpl_e(mte_portal_url('/admin/')) ?>"><?= mte_cpl_csrf() ?><input type="hidden" name="action" value="logout"><button class="admin-button admin-button-quiet" type="submit"><?php mteIcon($assetPath, 'keluar'); ?> Keluar</button></form>
  </nav>
</header>
<main class="container st-main cpl-main">
<div class="page-head">
  <div class="admin-title">
    <span class="admin-title-icon no-print"><?php mteIcon($assetPath, 'cpl'); ?></span>
    <div><h1>Hitung-CPL</h1><p class="muted">Capaian CPL per mahasiswa dan per angkatan dari nilai CPMK SIA<?= $ctx ? ' · ' . mte_cpl_e($ctx['set']['nama_kurikulum']) : '' ?>.</p></div>
  </div>
  <?php if ($ready && $ctx && in_array($view, ['prodi', 'mahasiswa'], true) && !$mhsDetail): ?>
  <form method="get" class="cpl-filter no-print" data-autosubmit>
    <input type="hidden" name="view" value="<?= mte_cpl_e($view) ?>">
    <label>Angkatan<select name="angkatan"><option value="">Semua</option><?php foreach ($angkatanList as $a): ?><option value="<?= mte_cpl_e($a) ?>"<?= $filter['angkatan'] === $a ? ' selected' : '' ?>><?= mte_cpl_e($a) ?></option><?php endforeach; ?></select></label>
    <label>Status<select name="status"><?php foreach (['semua' => 'Semua', 'aktif' => 'Aktif', 'lulus' => 'Lulus', 'cuti' => 'Cuti', 'keluar' => 'Keluar'] as $k => $l): ?><option value="<?= $k ?>"<?= $filter['status'] === $k ? ' selected' : '' ?>><?= $l ?></option><?php endforeach; ?></select></label>
    <button class="btn" type="submit">Terapkan</button>
  </form>
  <?php endif; ?>
</div>
<nav class="st-tabs no-print" aria-label="Bagian Hitung-CPL">
  <?php foreach ($views as $key => $v): ?>
    <a href="<?= mte_cpl_e(mte_cpl_link(['view' => $key] + (in_array($key, ['prodi', 'mahasiswa'], true) ? $filterParams : []))) ?>"<?= $view === $key ? ' class="active" aria-current="page"' : '' ?>><span class="admin-nav-icon"><?php mteIcon($assetPath, $v[1]); ?></span><?= mte_cpl_e($v[0]) ?></a>
  <?php endforeach; ?>
</nav>
<?php if ($autoKunci): ?><div class="alert st-success" role="status"><?= (int) $autoKunci ?> CPL final dari semester yang sudah ditutup dikunci otomatis.</div><?php endif; ?>
<?php if ($flash): ?><div class="alert <?= $flash[0] === 'warn' ? 'cpl-warn' : 'st-success' ?>" role="status"><?= mte_cpl_e($flash[1]) ?></div><?php endif; ?>
<?php if ($error !== ''): ?><div class="alert alert-error" role="alert"><?= mte_cpl_e($error) ?></div><?php endif; ?>

<?php if ($fatal !== ''): ?>
<div class="alert alert-error" role="alert"><?= mte_cpl_e($fatal) ?></div>
<?php elseif (!$ready): ?>
<section class="card cpl-install">
  <h2>Tabel modul Hitung-CPL belum terpasang</h2>
  <p>Klik tombol di bawah untuk membuat 12 tabel <code>mte_cpl_*</code> beserta master CPL, 28 MK Kurikulum 2025, pemetaan MK–CPL, dan master bobot CPMK. Tidak perlu impor SQL di phpMyAdmin.</p>
  <div class="cpl-install-actions">
    <form method="post"><?= mte_cpl_csrf() ?><input type="hidden" name="action" value="pasang"><input type="hidden" name="mode" value="master"><button class="btn btn-primary" type="submit">Pasang tabel &amp; master kurikulum</button><small>untuk server: tanpa data mahasiswa</small></form>
    <?php if (mte_cpl_ada_contoh()): ?><form method="post"><?= mte_cpl_csrf() ?><input type="hidden" name="action" value="pasang"><input type="hidden" name="mode" value="contoh"><button class="btn" type="submit">Pasang dengan data contoh</button><small>8 mahasiswa angkatan 2025, untuk latihan</small></form><?php endif; ?>
  </div>
  <p class="muted">Di hosting yang akun aplikasinya tidak boleh membuat tabel, impor <code>schema.sql</code> lalu <code>seed_master.sql</code> sekali lewat phpMyAdmin.</p>
</section>

<?php elseif ($view === 'prodi'): ?>
<?php
// kelompokkan per angkatan
$kohort = [];
foreach ($hitung['mahasiswa'] as $id => $h) {
    $a = $h['mhs']['angkatan'] !== null ? (string) $h['mhs']['angkatan'] : '—';
    $kohort[$a][$id] = $h;
}
ksort($kohort);
$semFinal = mte_cpl_semester_final($ctx);
$tutupList = array_values(array_filter($periode, function ($p) { return $p['status'] === 'ditutup'; }));
$terakhir = $tutupList ? end($tutupList) : null;
$agKohort = [];
?>
<div class="st-stats cpl-stats-5">
  <div><span>Angkatan</span><strong><?= count($kohort) ?></strong></div>
  <div><span>Jumlah mahasiswa</span><strong><?= count($hitung['mahasiswa']) ?></strong></div>
  <div><span>Sinkron semester terakhir</span><strong class="cpl-stat-sm"><?= $terakhir ? mte_cpl_e(mte_cpl_label_ta($terakhir['kode_ta'])) : '—' ?></strong></div>
  <div><span>Nilai minimum CPL lulus</span><strong><?= mte_cpl_num($ambang, 0) ?></strong></div>
  <div><span>Target % mahasiswa (CPL prodi)</span><strong><?= mte_cpl_num($target, 0) ?>%</strong></div>
</div>
<?php if (!$kohort): ?><p class="admin-empty">Belum ada mahasiswa. Jalankan <a href="<?= mte_cpl_e(mte_cpl_link(['view' => 'sinkron'])) ?>">Sinkron akhir semester</a>.</p><?php endif; ?>
<?php foreach ($kohort as $ang => $anggota):
    $ag = mte_cpl_agregat_prodi($ctx, $anggota);
    $agKohort[$ang] = $ag;
    $mulai = null;
    $maxTa = null;
    $nStatus = [];
    foreach ($anggota as $h) {
        $tm = $h['mhs']['ta_masuk'] ?? null;
        foreach ($h['mk'] as $mk) {
            $maxTa = $maxTa === null || strcmp($mk['kode_ta'], $maxTa) > 0 ? $mk['kode_ta'] : $maxTa;
            $tm = $tm ?: $mk['kode_ta'];
            $tm = strcmp($mk['kode_ta'], $tm) < 0 ? $mk['kode_ta'] : $tm;
        }
        if ($tm && ($mulai === null || strcmp($tm, $mulai) < 0)) {
            $mulai = $tm;
        }
        $nStatus[$h['mhs']['status']] = ($nStatus[$h['mhs']['status']] ?? 0) + 1;
    }
    $smtKe = $mulai && $maxTa ? mte_cpl_semester_ke($mulai, $maxTa) : null;
    $nFinalCpl = count(array_filter($ag, function ($p) { return $p['jumlah_mhs'] > 0 && $p['jumlah_final'] === $p['jumlah_mhs']; }));
?>
<section class="table-wrap cpl-card" id="angkatan-<?= mte_cpl_e($ang) ?>">
  <div class="cpl-card-head"><div><span class="st-eyebrow">ANGKATAN <?= mte_cpl_e($ang) ?></span><h2><?= count($anggota) ?> mahasiswa · <?= $nFinalCpl ?> dari <?= count($ag) ?> CPL final</h2>
    <p class="muted"><?= $mulai ? 'Masuk ' . mte_cpl_e(mte_cpl_label_ta($mulai)) . ' · ' : '' ?><?= $maxTa ? 'nilai s.d. ' . mte_cpl_e(mte_cpl_label_ta($maxTa)) . ($smtKe ? ' (semester ' . $smtKe . ')' : '') : 'belum ada nilai' ?> · <?= mte_cpl_e(implode(', ', array_map(function ($k, $v) { return $v . ' ' . $k; }, array_keys($nStatus), $nStatus))) ?></p></div>
    <a class="btn no-print" href="<?= mte_cpl_e(mte_cpl_link(['export' => 'prodi', 'angkatan' => $ang !== '—' ? $ang : ''])) ?>">Unduh CSV</a></div>
  <table class="table cpl-prodi-table">
    <thead><tr><th>CPL</th><th>Fokus kompetensi</th><th class="num">Rerata</th><th class="num">≥ ambang</th><th class="num">Cakupan</th><th>Status angkatan</th></tr></thead>
    <tbody>
    <?php foreach ($ag as $kode => $p):
        $final = $p['jumlah_mhs'] > 0 && $p['jumlah_final'] === $p['jumlah_mhs'];
        $kosong = !$p['jumlah_data'];
        $n = $semFinal[$kode] ?? null;
        $taFinal = $n && $mulai ? mte_cpl_geser_ta($mulai, $n - 1) : null;
    ?>
      <tr class="is-<?= mte_cpl_e($p['status']) ?>">
        <td><b class="cpl-code"><?= mte_cpl_e($kode) ?></b></td>
        <td><span class="cpl-fokus" title="<?= mte_cpl_e($p['rumusan']) ?>"><?= mte_cpl_e($p['fokus']) ?></span><?= mte_cpl_bar($p['rerata'], $ambang, $p['status']) ?></td>
        <td class="num cpl-big"><?= mte_cpl_num($p['rerata']) ?></td>
        <td class="num"><?= $p['jumlah_data'] ? $p['lulus_ambang'] . '/' . $p['jumlah_data'] . '<small>' . mte_cpl_num($p['persen_tercapai'], 1) . '%</small>' : '—' ?></td>
        <td class="num"><span class="cpl-cov<?= $p['cakupan_rerata'] < 1 - MTE_CPL_TOL ? ' partial' : '' ?>"><?= mte_cpl_num($p['cakupan_rerata'] * 100, 1) ?>%</span></td>
        <td><?php if ($final): ?><span class="cpl-pill lock">Final</span><?= mte_cpl_status_pill($p['status']) ?><small class="muted">terkunci <?= (int) $p['jumlah_kunci'] ?>/<?= (int) $p['jumlah_mhs'] ?> mahasiswa</small>
          <?php else: ?><?= $kosong ? '<span class="cpl-pill none">– Belum ada</span>' : '<span class="cpl-pill prov">◔ Berjalan</span>' ?><?= $p['jumlah_kunci'] ? '<small class="muted">terkunci ' . (int) $p['jumlah_kunci'] . '/' . (int) $p['jumlah_mhs'] . '</small>' : '' ?><small class="muted"><?php if ($n && $taFinal && $maxTa && strcmp($taFinal, $maxTa) <= 0): ?>jadwal final <?= mte_cpl_e(mte_cpl_label_ta($taFinal)) ?> sudah lewat; <?= (int) ($p['jumlah_mhs'] - $p['jumlah_kunci']) ?> mahasiswa menunggu nilai CPMK lengkap (cek Per mahasiswa)<?php else: ?><?= $n ? 'final paling cepat setelah semester ' . $n . ($taFinal ? ' (' . mte_cpl_e(mte_cpl_label_ta($taFinal)) . ')' : '') : 'belum ada MK pemetaan' ?><?php endif; ?></small><?php endif; ?></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
</section>
<?php endforeach; ?>
<?php if ($agKohort): $seriAng = mte_cpl_seri_angkatan($agKohort); $kodeCpl = array_keys($ctx['cpl']); ?>
<section class="table-wrap cpl-card">
  <div class="cpl-card-head"><div><h2><?= count($agKohort) > 1 ? 'Perbandingan antar angkatan' : 'Profil CPL ' . mte_cpl_e($seriAng[0]['label']) ?></h2><p class="muted">Rerata nilai CPL per angkatan. Batang penuh / titik penuh = final; batang berarsir / titik berlubang = masih berjalan; tanpa batang atau titik = belum ada nilai (tidak dianggap 0, sehingga garis laba-laba hanya menyambung CPL bersebelahan yang sudah bernilai). Garis putus-putus = ambang <?= mte_cpl_num($ambang, 0) ?>. Arahkan kursor ke batang atau titik untuk detailnya.</p></div></div>
  <?= mte_cpl_legenda($seriAng, 'lg-ang') ?>
  <div class="cpl-charts">
    <figure class="cpl-chart"><figcaption>Diagram batang</figcaption><?= mte_cpl_svg_batang($kodeCpl, $seriAng, $ambang, 'ch-ang') ?></figure>
    <figure class="cpl-chart cpl-chart-radar"><figcaption>Diagram laba-laba</figcaption><?= mte_cpl_svg_radar($kodeCpl, $seriAng, $ambang) ?></figure>
  </div>
  <details class="cpl-chart-table"><summary>Lihat sebagai tabel</summary>
  <div class="cpl-scroll"><table class="table cpl-matrix">
    <thead><tr><th>CPL</th><?php foreach ($agKohort as $ang => $ag): ?><th class="num">Angkatan <?= mte_cpl_e($ang) ?></th><?php endforeach; ?></tr></thead>
    <tbody><?php foreach ($ctx['cpl'] as $kode => $c): ?><tr><td><b class="cpl-code"><?= mte_cpl_e($kode) ?></b><small class="muted"><?= mte_cpl_e($c['fokus']) ?></small></td>
      <?php foreach ($agKohort as $ang => $ag): $p = $ag[$kode]; $final = $p['jumlah_mhs'] > 0 && $p['jumlah_final'] === $p['jumlah_mhs']; ?><td class="num cpl-cell is-<?= mte_cpl_e($p['status']) ?><?= $final ? ' is-locked' : '' ?>"><?= $p['rerata'] === null ? '·' : mte_cpl_num($p['rerata'], 1) ?><small><?= $final ? 'final' : ($p['rerata'] === null ? 'belum ada' : 'berjalan') ?></small></td><?php endforeach; ?></tr><?php endforeach; ?></tbody>
  </table></div>
  </details>
</section>
<?php endif; ?>

<?php elseif ($view === 'mahasiswa' && $mhsDetail): ?>
<?php
$m = $mhsDetail['mhs'];
$sudahLulus = $m['status'] === 'lulus';
$selCpl = isset($_GET['cpl']) && is_string($_GET['cpl']) && isset($ctx['cpl'][$_GET['cpl']]) ? $_GET['cpl'] : null;
$linkCpl = function ($k) use ($m) { return mte_cpl_link(['view' => 'mahasiswa', 'id' => (int) $m['id'], 'cpl' => $k]); };
?>
<p class="cpl-back no-print"><?php if ($selCpl): ?><a href="<?= mte_cpl_e(mte_cpl_link(['view' => 'mahasiswa', 'id' => (int) $m['id']])) ?>">← Profil <?= mte_cpl_e($m['nama']) ?></a><?php else: ?><a href="<?= mte_cpl_e(mte_cpl_link(['view' => 'mahasiswa'] + $filterParams)) ?>">← Semua mahasiswa</a><?php endif; ?></p>
<section class="cpl-student card">
  <div><span class="st-eyebrow">MAHASISWA</span><h2><?= mte_cpl_e($m['nama']) ?></h2>
  <p class="muted">NIM <b><?= mte_cpl_e($m['nim']) ?></b> · Angkatan <?= mte_cpl_e($m['angkatan'] ?? '—') ?> · Status <?= mte_cpl_e($m['status']) ?><?= $m['peminatan'] ? ' · Peminatan ' . mte_cpl_e($m['peminatan']) : '' ?></p></div>
  <?php if ($sudahLulus): ?><span class="cpl-pill lock">Sudah yudisium · nilai tidak dapat diubah</span><?php endif; ?>
</section>

<?php if (!$selCpl): ?>
<section class="table-wrap cpl-card">
  <div class="cpl-card-head"><div><h2>Capaian <?= count($ctx['cpl']) ?> CPL</h2><p class="muted">Klik CPL untuk melihat dari CPMK mata kuliah mana saja nilainya berasal. CPL terkunci hanya berubah lewat remedial sebelum yudisium.</p></div></div>
  <table class="table cpl-prodi-table cpl-rowlink">
    <thead><tr><th>CPL</th><th>Fokus kompetensi</th><th class="num">Nilai</th><th class="num">Cakupan</th><th>Status</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($ctx['cpl'] as $k => $c): $r = $mhsDetail['cpl'][$k]; $nMk = count(array_unique(array_column($r['items'], 'mk'))); ?>
      <tr class="is-<?= mte_cpl_e($r['status']) ?>">
        <td><a class="cpl-code" href="<?= mte_cpl_e($linkCpl($k)) ?>"><?= mte_cpl_e($k) ?></a></td>
        <td><a class="cpl-fokus" href="<?= mte_cpl_e($linkCpl($k)) ?>" title="<?= mte_cpl_e($c['rumusan']) ?>"><?= mte_cpl_e($c['fokus']) ?></a><?= mte_cpl_bar($r['nilai'], $ambang, $r['status']) ?>
          <small class="muted"><?= $nMk ? 'dari ' . $nMk . ' mata kuliah' : 'belum ada mata kuliah yang dinilai' ?><?= $r['kunci'] ? ' · dikunci ' . mte_cpl_e(date('d-m-Y', strtotime($r['kunci']['dikunci_pada']))) . ($r['kunci']['cara'] === 'remedial' ? ' (remedial)' : '') : '' ?></small></td>
        <td class="num cpl-big"><?= mte_cpl_num($r['nilai']) ?></td>
        <td class="num"><span class="cpl-cov<?= !$r['final'] ? ' partial' : '' ?>"><?= mte_cpl_num($r['cakupan'] * 100, 1) ?>%</span></td>
        <td><?= mte_cpl_status_pill($r['status']) ?><?= mte_cpl_lock_badge($r) ?></td>
        <td class="num"><a class="cpl-more" href="<?= mte_cpl_e($linkCpl($k)) ?>">Rincian →</a></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
</section>
<?php
$kodeCpl = array_keys($ctx['cpl']);
$refAng = [];
if ($m['angkatan'] !== null) {
    $hAng = mte_cpl_hitung_semua($ctx, ['angkatan' => (string) $m['angkatan'], 'status' => 'semua']);
    foreach (mte_cpl_agregat_prodi($ctx, $hAng['mahasiswa']) as $k => $p) {
        $refAng[$k] = $p['rerata'];
    }
}
$nilaiMhs = [];
$hrefMhs = [];
foreach ($kodeCpl as $k) {
    $r = $mhsDetail['cpl'][$k];
    $hrefMhs[$k] = $linkCpl($k);
    $nilaiMhs[$k] = ['v' => $r['nilai'], 'final' => (bool) $r['final'] && $r['status'] !== 'sementara', 'tip' => $k . ': ' . ($r['nilai'] === null ? 'belum ada nilai' : mte_cpl_num($r['nilai']) . ' · ' . ($r['kunci'] ? 'final, terkunci' : ($r['final'] ? 'final' : 'sementara, cakupan ' . mte_cpl_num($r['cakupan'] * 100, 1) . '%')) . (isset($refAng[$k]) && $refAng[$k] !== null ? ' · rerata angkatan ' . mte_cpl_num($refAng[$k]) : '')) . ' · klik untuk rincian'];
}
$seriMhs = [['label' => $m['nama'], 'warna' => '#257de0', 'nilai' => $nilaiMhs]];
$seriRadar = $seriMhs;
if ($refAng && count(array_filter($refAng, function ($v) { return $v !== null; }))) {
    $nilaiRef = [];
    foreach ($kodeCpl as $k) {
        $nilaiRef[$k] = ['v' => $refAng[$k] ?? null, 'final' => true, 'tip' => $k . ' · rerata angkatan'];
    }
    $seriRadar[] = ['label' => 'Rerata angkatan ' . $m['angkatan'], 'warna' => '#6b778a', 'nilai' => $nilaiRef, 'putus' => true];
}
?>
<section class="table-wrap cpl-card">
  <div class="cpl-card-head"><div><h2>Profil capaian CPL</h2><p class="muted">Nilai CPL <?= mte_cpl_e($m['nama']) ?> dibanding rerata angkatan <?= mte_cpl_e($m['angkatan'] ?? '—') ?>. Batang/titik penuh = final; berarsir/berlubang = sementara; tanpa batang = belum ada nilai. Klik batang untuk rincian CPL.</p></div></div>
  <?= mte_cpl_legenda($seriRadar, 'lg-mhs') ?>
  <div class="cpl-charts">
    <figure class="cpl-chart"><figcaption>Diagram batang <span class="muted">· garis abu-abu = rerata angkatan</span></figcaption><?= mte_cpl_svg_batang($kodeCpl, $seriMhs, $ambang, 'ch-mhs', $refAng ?: null, true, $hrefMhs) ?></figure>
    <figure class="cpl-chart cpl-chart-radar"><figcaption>Diagram laba-laba</figcaption><?= mte_cpl_svg_radar($kodeCpl, $seriRadar, $ambang) ?></figure>
  </div>
</section>

<?php else:
    $r = $mhsDetail['cpl'][$selCpl];
    $c = $ctx['cpl'][$selCpl];
    $perMk = [];
    foreach ($r['items'] as $it) {
        $perMk[$it['mk']][] = $it;
    }
    $sumW = 0.0;
    $sumWN = 0.0;
    $belum = array_values(array_filter($r['kosong'], function ($x) { return !preg_match('/^\S+ CPMK-\d+$/', $x); }));
    $issues = array_values(array_filter($mhsDetail['issues'], function ($is) use ($perMk, $selCpl) { return $is['tingkat'] !== 'info' && (isset($perMk[$is['mk']]) || $is['mk'] === $selCpl); }));
?>
<nav class="cpl-cplnav no-print" aria-label="CPL lain"><?php foreach ($ctx['cpl'] as $k => $cc): $rr = $mhsDetail['cpl'][$k]; ?><a href="<?= mte_cpl_e($linkCpl($k)) ?>" class="is-<?= mte_cpl_e($rr['status']) ?><?= $k === $selCpl ? ' active' : '' ?>"<?= $k === $selCpl ? ' aria-current="page"' : '' ?>><b><?= mte_cpl_e($k) ?></b><small><?= mte_cpl_num($rr['nilai'], 1) ?></small></a><?php endforeach; ?></nav>
<section class="table-wrap cpl-card">
  <div class="cpl-card-head"><div><span class="st-eyebrow"><?= mte_cpl_e($selCpl) ?> · <?= mte_cpl_e(strtoupper($ctx['set']['nama_kurikulum'])) ?></span><h2><?= mte_cpl_e($c['fokus']) ?></h2><p class="muted"><?= mte_cpl_e($c['rumusan']) ?></p>
    <?php if ($r['kunci']): ?><p class="cpl-lockline">Dikunci <?= mte_cpl_e($r['kunci']['dikunci_pada']) ?> (<?= mte_cpl_e($r['kunci']['cara']) ?>, <?= mte_cpl_e($r['kunci']['dikunci_oleh']) ?>) · ambang saat dikunci <?= mte_cpl_num($r['kunci']['ambang'], 0) ?><?= $r['berubah'] ? ' · <b>hitung ulang saat ini ' . mte_cpl_num($r['nilai_hitung']) . '</b> (tidak dipakai)' : '' ?></p><?php endif; ?></div>
    <div class="cpl-mkval"><b><?= mte_cpl_num($r['nilai']) ?></b><small>cakupan <?= mte_cpl_num($r['cakupan'] * 100, 1) ?>%</small><div><?= mte_cpl_status_pill($r['status']) ?><?= mte_cpl_lock_badge($r) ?></div></div></div>
  <?php if (!$perMk): ?><p class="admin-empty cpl-pad">Belum ada mata kuliah penyumbang <?= mte_cpl_e($selCpl) ?> yang dinilai.</p><?php else: ?>
  <table class="table cpl-detail-table cpl-sumber">
    <thead><tr><th>Mata kuliah</th><th>CPMK</th><th>Komponen SIA (nilai × prosentase)</th><th class="num">Nilai CPMK</th><th class="num">Bobot dalam MK</th><th class="num">w = SKS × bobot</th><th class="num">w × nilai</th></tr></thead>
    <tbody>
    <?php foreach ($perMk as $kodeMk => $its): $mkRes = $mhsDetail['mk'][$kodeMk] ?? null; $first = true; foreach ($its as $it):
        $cp = $mkRes['cpmk'][$it['no']] ?? ['komponen' => [], 'porsi_sia' => null];
        if ($it['nilai'] !== null) { $sumW += $it['w']; $sumWN += $it['w'] * $it['nilai']; } ?>
      <tr<?= $it['nilai'] === null ? ' class="missing"' : '' ?><?= $first ? ' data-first' : '' ?>>
        <?php if ($first): ?><td rowspan="<?= count($its) ?>" class="cpl-mkcell"><span class="cpl-code"><?= mte_cpl_e($kodeMk) ?></span> <?= mte_cpl_e($mkRes['nama'] ?? '') ?><small class="muted"><?= (int) ($mkRes['sks'] ?? 0) ?> SKS · <?= mte_cpl_e(mte_cpl_label_ta($it['ta'])) ?><?= isset($tutupSet[$it['ta']]) ? ' · dikunci' : '' ?></small></td><?php endif; ?>
        <td>CPMK-<?= (int) $it['no'] ?></td>
        <td><?php if ($cp['komponen']): foreach ($cp['komponen'] as $kp): ?><span class="cpl-chip<?= $kp['nilai_awal'] !== null ? ' is-remedial' : '' ?>"<?= $kp['nilai_awal'] !== null ? ' title="Remedial: nilai awal ' . mte_cpl_num($kp['nilai_awal']) . '"' : '' ?>><?= $kp['nilai_awal'] !== null ? '<s>' . mte_cpl_num($kp['nilai_awal']) . '</s> ' : '' ?><?= mte_cpl_num($kp['nilai']) ?> × <?= mte_cpl_num($kp['prosentase']) ?>%</span><?php endforeach; else: ?><em>belum diunggah</em><?php endif; ?></td>
        <td class="num"><b><?= mte_cpl_num($it['nilai']) ?></b></td>
        <td class="num"><?= mte_cpl_num($it['bobot'] * 100) ?>%</td>
        <td class="num"><?= $it['nilai'] === null ? '<s>' . mte_cpl_num($it['w'], 4) . '</s>' : mte_cpl_num($it['w'], 4) ?></td>
        <td class="num"><?= $it['nilai'] === null ? '—' : mte_cpl_num($it['w'] * $it['nilai'], 4) ?></td>
      </tr>
    <?php $first = false; endforeach; endforeach; ?>
    </tbody>
    <tfoot><tr><th colspan="5">Nilai <?= mte_cpl_e($selCpl) ?> = Σ(w × nilai) / Σw = <?= mte_cpl_num($sumWN, 4) ?> / <?= mte_cpl_num($sumW, 4) ?></th><th class="num"><?= mte_cpl_num($sumW, 4) ?></th><th class="num"><b><?= $sumW > 0 ? mte_cpl_num($sumWN / $sumW) : '—' ?></b></th></tr></tfoot>
  </table>
  <?php endif; ?>
  <p class="cpl-foot muted">Cakupan = Σw yang sudah bernilai (<?= mte_cpl_num($r['den'], 3) ?>) ÷ Σw seluruh kurikulum untuk <?= mte_cpl_e($selCpl) ?> (<?= mte_cpl_num($r['den_master'], 3) ?>).<?= $belum ? ' Belum ada nilai: ' . mte_cpl_e(implode(', ', $belum)) . '.' : '' ?></p>
</section>
<?php if ($issues): ?><div class="alert cpl-warn"><b>Catatan data:</b><ul><?php foreach ($issues as $is): ?><li><b><?= mte_cpl_e($is['mk']) ?></b> · <?= mte_cpl_e(mte_cpl_issue_label($is['jenis'])) ?>: <?= mte_cpl_e($is['pesan']) ?></li><?php endforeach; ?></ul></div><?php endif; ?>
<?php
$remMk = [];
foreach ($perMk as $kodeMk => $its) {
    if (isset($tutupSet[$its[0]['ta']]) && !$sudahLulus && isset($mhsDetail['mk'][$kodeMk])) {
        $remMk[$kodeMk] = $its;
    }
}
?>
<?php if ($remMk): ?>
<section class="table-wrap cpl-card no-print">
  <div class="cpl-card-head"><div><h3>Remedial sebelum yudisium</h3><p class="muted">Hanya untuk remedial resmi. Pemetaan CPMK → CPL tidak berubah; yang diperbarui hanya nilai komponen <?= mte_cpl_e($selCpl) ?>. Nilai awal tetap tercatat dan CPL terkunci dikunci ulang.</p></div></div>
  <?php foreach ($remMk as $kodeMk => $its): $mkRes = $mhsDetail['mk'][$kodeMk]; ?>
  <details class="cpl-remedial"<?= isset($_GET['remedial']) && $_GET['remedial'] === $kodeMk ? ' open' : '' ?>>
    <summary><span class="cpl-code"><?= mte_cpl_e($kodeMk) ?></span> <?= mte_cpl_e($mkRes['nama']) ?> · <?= mte_cpl_e(mte_cpl_label_ta($its[0]['ta'])) ?></summary>
    <form method="post" data-confirm="Simpan nilai remedial <?= mte_cpl_e($kodeMk) ?> untuk <?= mte_cpl_e($m['nama']) ?>?">
      <?= mte_cpl_csrf() ?><input type="hidden" name="action" value="remedial"><input type="hidden" name="mahasiswa_id" value="<?= (int) $m['id'] ?>"><input type="hidden" name="kode_mk" value="<?= mte_cpl_e($kodeMk) ?>"><input type="hidden" name="kode_ta" value="<?= mte_cpl_e($its[0]['ta']) ?>"><input type="hidden" name="cpl" value="<?= mte_cpl_e($selCpl) ?>">
      <div class="cpl-remedial-grid">
      <?php foreach ($its as $it): foreach ($mkRes['cpmk'][$it['no']]['komponen'] ?? [] as $kp): ?>
        <label><span>CPMK-<?= (int) $it['no'] ?> · <?= mte_cpl_e($kp['label']) ?></span><small>sekarang <?= mte_cpl_num($kp['nilai']) ?><?= $kp['nilai_awal'] !== null ? ' (awal ' . mte_cpl_num($kp['nilai_awal']) . ')' : '' ?></small><input name="nilai[<?= (int) $kp['urutan'] ?>]" inputmode="decimal" placeholder="nilai baru"></label>
      <?php endforeach; endforeach; ?>
      </div>
      <label class="cpl-wide">Dasar remedial (wajib, tercatat)<input name="alasan" required minlength="10" maxlength="500" placeholder="mis. BA remedial No. …, tgl …"></label>
      <button class="btn btn-primary" type="submit">Simpan nilai remedial</button>
    </form>
  </details>
  <?php endforeach; ?>
</section>
<?php endif; ?>
<?php endif; ?>

<?php elseif ($view === 'mahasiswa'): ?>
<?php
$allIssues = [];
foreach ($hitung['mahasiswa'] as $h) {
    foreach ($h['issues'] as $is) {
        if ($is['tingkat'] !== 'info') {
            $key = $is['jenis'] . '|' . $is['mk'] . '|' . $is['pesan'];
            $allIssues[$key] = ($allIssues[$key] ?? $is + ['mhs' => []]);
            $allIssues[$key]['mhs'][] = $h['mhs']['nama'];
        }
    }
}
?>
<section class="table-wrap cpl-card">
  <div class="cpl-card-head"><div><h2>Capaian CPL per mahasiswa</h2><p class="muted">Sel berarsir = sementara (bukti belum lengkap); garis biru = terkunci. Klik nama untuk rincian per MK, CPMK, dan input remedial.</p></div>
    <a class="btn no-print" href="<?= mte_cpl_e(mte_cpl_link(['export' => 'matriks'] + $filterParams)) ?>">Unduh CSV</a></div>
  <div class="cpl-scroll"><table class="table cpl-matrix">
    <thead><tr><th>Mahasiswa</th><th class="num">Angkatan</th><?php foreach ($ctx['cpl'] as $k => $c): ?><th class="num" title="<?= mte_cpl_e($c['fokus']) ?>"><?= mte_cpl_e($k) ?></th><?php endforeach; ?></tr></thead>
    <tbody>
    <?php if (!$hitung['mahasiswa']): ?><tr><td colspan="<?= count($ctx['cpl']) + 2 ?>" class="st-empty">Tidak ada mahasiswa pada filter ini.</td></tr><?php endif; ?>
    <?php foreach ($hitung['mahasiswa'] as $id => $h): ?>
      <tr>
        <td><a class="st-title" href="<?= mte_cpl_e(mte_cpl_link(['view' => 'mahasiswa', 'id' => $id] + $filterParams)) ?>"><?= mte_cpl_e($h['mhs']['nama']) ?></a><small class="muted"><?= mte_cpl_e($h['mhs']['nim']) ?><?= $h['mhs']['status'] !== 'aktif' ? ' · ' . mte_cpl_e($h['mhs']['status']) : '' ?></small></td>
        <td class="num"><?= mte_cpl_e($h['mhs']['angkatan'] ?? '—') ?></td>
        <?php foreach ($ctx['cpl'] as $k => $c): $r = $h['cpl'][$k]; ?>
          <td class="num cpl-cell is-<?= mte_cpl_e($r['status']) ?><?= $r['kunci'] ? ' is-locked' : '' ?><?= $r['berubah'] ? ' is-drift' : '' ?>" title="<?= mte_cpl_e($k . ' · cakupan ' . mte_cpl_num($r['cakupan'] * 100, 1) . '%' . ($r['kunci'] ? ' · terkunci' : '') . ($r['berubah'] ? ' · data berubah setelah dikunci' : '')) ?>"><?= $r['nilai'] === null ? '·' : mte_cpl_num($r['nilai'], 1) ?><small><?= mte_cpl_num($r['cakupan'] * 100, 0) ?>%</small></td>
        <?php endforeach; ?>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
  <p class="cpl-foot muted"><span class="cpl-legend is-tercapai">Tercapai (final)</span> <span class="cpl-legend is-belum">Belum tercapai (final)</span> <span class="cpl-legend is-sementara">Sementara</span> <span class="cpl-legend is-kosong">Belum ada bukti</span> <span class="cpl-legend is-locked">Terkunci</span> · angka kecil = cakupan bukti.</p>
</section>
<?php if ($allIssues): ?>
<details class="cpl-card cpl-details">
  <summary><b>Catatan kualitas data (<?= count($allIssues) ?>)</b> <span class="muted">· ketidaksesuaian nilai SIA dengan master bobot</span></summary>
  <table class="table"><thead><tr><th>Jenis</th><th>MK</th><th>Uraian</th><th>Mahasiswa</th></tr></thead><tbody>
  <?php foreach ($allIssues as $g): ?><tr><td><span class="cpl-pill <?= $g['tingkat'] === 'galat' ? 'fail' : 'prov' ?>"><?= mte_cpl_e(mte_cpl_issue_label($g['jenis'])) ?></span></td><td><?= mte_cpl_e($g['mk']) ?></td><td><?= mte_cpl_e($g['pesan']) ?></td><td><?= count($g['mhs']) ?> <small class="muted"><?= mte_cpl_e(implode(', ', array_slice($g['mhs'], 0, 4)) . (count($g['mhs']) > 4 ? ', …' : '')) ?></small></td></tr><?php endforeach; ?>
  </tbody></table>
</details>
<?php endif; ?>

<?php elseif ($view === 'sinkron'): ?>
<?php
$stepNames = [1 => 'Pilih semester', 2 => 'Master bobot', 3 => 'Unggah nilai', 4 => 'Selesai'];
$selOpt = $taWizard ? $pilihanSemester[$taWizard] : null;
$terkunci = $selOpt && $selOpt['status'] === 'ditutup';
$susulan = $terkunci && isset($_GET['susulan']);
$hidSusulan = $susulan ? '<input type="hidden" name="susulan" value="1">' : '';
?>
<ol class="cpl-steps" aria-label="Tahapan sinkron">
  <?php foreach ($stepNames as $i => $nm): ?><li class="<?= $i === $langkah ? 'is-current' : ($i < $langkah ? 'is-done' : '') ?>"<?= $i === $langkah ? ' aria-current="step"' : '' ?>><span><?= $i < $langkah ? '✓' : $i ?></span><?= mte_cpl_e($nm) ?></li><?php endforeach; ?>
</ol>
<?php if ($selOpt && $langkah > 1): ?><p class="cpl-context">Semester: <b><?= mte_cpl_e($selOpt['label']) ?></b> <span class="muted">· kode SIA <?= mte_cpl_e($selOpt['kode']) ?></span><?= $langkah < 4 ? ' · <a href="' . mte_cpl_e(mte_cpl_link(['view' => 'sinkron'])) . '">ganti</a>' : '' ?></p><?php endif; ?>

<?php if ($langkah === 1): ?>
<form method="get" class="card cpl-step">
  <input type="hidden" name="view" value="sinkron"><input type="hidden" name="langkah" value="2">
  <h2>1 · Sinkron CPL untuk semester berapa?</h2>
  <p class="muted">Jalankan setelah semua dosen selesai menginput nilai di SIA. Semester yang sudah dikunci tidak dapat diunggah ulang; perubahan nilainya hanya lewat remedial per mahasiswa.</p>
  <div class="cpl-options">
  <?php $pertama = true; foreach ($pilihanSemester as $opt): $dis = $opt['status'] === 'ditutup'; $cek = !$dis && $pertama; if ($cek) { $pertama = false; } ?>
    <label class="cpl-option<?= $dis ? ' is-disabled' : '' ?>"><input type="radio" name="ta" value="<?= mte_cpl_e($opt['kode']) ?>"<?= $dis ? ' disabled' : '' ?><?= $cek ? ' checked' : '' ?>>
      <span><b><?= mte_cpl_e($opt['label']) ?></b><small>kode SIA <?= mte_cpl_e($opt['kode']) ?><?= $opt['berjalan'] ? ' · semester berjalan' : '' ?></small></span>
      <?= $dis ? '<span class="cpl-pill lock">Sudah dikunci</span>' : '<span class="cpl-pill prov">Terbuka · siap disinkron</span>' ?></label>
  <?php endforeach; ?>
  </div>
  <?php if ($pertama): ?><div class="alert cpl-warn">Belum ada semester yang terbuka. Buka semester baru di tab <a href="<?= mte_cpl_e(mte_cpl_link(['view' => 'setting'])) ?>#semester">Setting prodi</a>.</div><?php endif; ?>
  <div class="form-actions"><button class="btn btn-primary" type="submit"<?= $pertama ? ' disabled' : '' ?>>Lanjut →</button></div>
</form>

<?php elseif ($terkunci && $langkah < 4 && !($susulan && $langkah === 3)): ?>
<div class="alert cpl-warn"><?= mte_cpl_e($selOpt['label']) ?> sudah ditutup dan nilai CPL-nya terkunci. Pilih semester lain, atau gunakan remedial pada halaman mahasiswa.</div>

<?php elseif ($langkah === 2): ?>
<?php
$ubah = isset($_GET['ubah']);
$selMk = isset($_GET['mk']) && is_string($_GET['mk']) && isset($ctx['mk'][$_GET['mk']]) ? $_GET['mk'] : null;
$diubahSmtIni = [];
foreach ($ctx['versi'] as $kode => $list) {
    foreach ($list as $v) {
        if ($v['berlaku_mulai'] === $taWizard) {
            $diubahSmtIni[$kode] = $v;
        }
    }
}
?>
<?php if (!$ubah): ?>
<section class="card cpl-step">
  <h2>2 · Ada perubahan master bobot CPMK → CPL untuk semester ini?</h2>
  <p class="muted">Contoh: rapat prodi mengubah jumlah CPMK sebuah MK atau porsi pertemuannya di SIOBE. Bobot baru hanya berlaku mulai <?= mte_cpl_e(mte_cpl_label_ta($taWizard)) ?>; nilai CPL yang sudah terkunci tidak berubah.</p>
  <?php if ($diubahSmtIni): ?><p class="cpl-guard">Sudah ada <?= count($diubahSmtIni) ?> MK dengan bobot khusus semester ini: <?= mte_cpl_e(implode(', ', array_keys($diubahSmtIni))) ?>.</p><?php endif; ?>
  <div class="cpl-choice">
    <a class="cpl-choice-btn" href="<?= mte_cpl_e(mte_cpl_link(['view' => 'sinkron', 'ta' => $taWizard, 'langkah' => '3'])) ?>"><b>Tidak ada perubahan</b><small>Pakai master bobot yang berlaku, lanjut unggah nilai</small></a>
    <a class="cpl-choice-btn" href="<?= mte_cpl_e(mte_cpl_link(['view' => 'sinkron', 'ta' => $taWizard, 'langkah' => '2', 'ubah' => '1'])) ?>"><b>Ada, ubah bobot dulu</b><small>Pilih MK, atur CPMK dan porsi pertemuannya</small></a>
  </div>
</section>
<?php else: ?>
<?php if ($selMk):
    $info = $ctx['mk'][$selMk];
    $izinCpl = $ctx['mk_cpl'][$selMk] ?? [];
    $cur = mte_cpl_resolve_versi($ctx['versi'], $selMk, $taWizard);
    $multi = count($izinCpl) > 1;
    $lockByCpl = [];
    if ($izinCpl) {
        foreach (mte_portal_rows("SELECT kode_cpl, COUNT(*) n FROM mte_cpl_kunci WHERE kondisi='terkunci' AND kode_cpl IN (" . implode(',', array_fill(0, count($izinCpl), '?')) . ') GROUP BY kode_cpl', str_repeat('s', count($izinCpl)), $izinCpl) as $r) {
            $lockByCpl[$r['kode_cpl']] = (int) $r['n'];
        }
    }
?>
<form method="post" class="form-grid cpl-revisi" id="editor" data-confirm="Simpan bobot <?= mte_cpl_e($selMk) ?> yang berlaku mulai <?= mte_cpl_e(mte_cpl_label_ta($taWizard)) ?>?">
  <?= mte_cpl_csrf() ?><input type="hidden" name="action" value="simpan_versi"><input type="hidden" name="kode_mk" value="<?= mte_cpl_e($selMk) ?>"><input type="hidden" name="ta" value="<?= mte_cpl_e($taWizard) ?>">
  <fieldset><legend><span class="cpl-code"><?= mte_cpl_e($selMk) ?></span> <?= mte_cpl_e($info['nama']) ?> · <?= (int) $info['sks'] ?> SKS</legend>
    <p class="cpl-guard"><b>Porsi pertemuan harus sama dengan SIOBE Unsoed.</b> Berlaku mulai <b><?= mte_cpl_e(mte_cpl_label_semester($taWizard)) ?></b>; versi sebelumnya<?= $cur ? ' (berlaku mulai ' . mte_cpl_e(mte_cpl_label_ta($cur['berlaku_mulai'])) . ', ' . count($cur['cpmk']) . ' CPMK)' : '' ?> tetap dipakai untuk nilai semester sebelumnya.</p>
    <?php if ($multi): ?>
    <div class="cpl-guard cpl-guard-warn" role="alert"><b>⚠ MK ini dipetakan ke <?= count($izinCpl) ?> CPL (<?= mte_cpl_e(implode(', ', $izinCpl)) ?>).</b> Mengubah CPL tujuan sebuah CPMK akan menggeser bobot antar-CPL untuk mahasiswa yang mengambil MK ini mulai semester ini. Pilihan CPL dibatasi pada pemetaan kurikulum.<?php if ($lockByCpl): ?> Nilai yang sudah terkunci tidak ikut berubah: <?= mte_cpl_e(implode(', ', array_map(function ($k, $n) { return $k . ' (' . $n . ' mahasiswa)'; }, array_keys($lockByCpl), $lockByCpl))) ?>.<?php endif; ?>
      <label class="cpl-checkline"><input type="checkbox" data-cpl-unlock> Buka opsi ubah CPL per CPMK</label></div>
    <?php else: ?>
    <p class="cpl-guard cpl-guard-lock">MK ini hanya dipetakan ke <b><?= mte_cpl_e($izinCpl[0] ?? '—') ?></b>, sehingga CPL tidak dapat diubah. Yang bisa diatur: jumlah CPMK dan porsi pertemuannya.</p>
    <?php endif; ?>
    <?php
    $rowsInit = $cur ? $cur['cpmk'] : [1 => ['cpl' => $izinCpl[0] ?? '', 'bobot' => 1.0]];
    $porsiInit = mte_cpl_porsi_bulat(array_map(function ($c) { return $c['bobot']; }, $rowsInit));
    $cocokInit = $cur && $cur['berlaku_mulai'] === $taWizard ? $cur['pencocokan'] : 'nomor';
    ?>
    <table class="table cpl-rev-table" data-rev-table><thead><tr><th>CPMK</th><th>CPL</th><th class="num">Porsi pertemuan</th><th class="num">Bobot</th></tr></thead><tbody>
    <?php $j = 0; foreach ($rowsInit as $no => $c): $j++; ?>
      <tr data-rev-row><td>CPMK-<span data-rev-no><?= $j ?></span></td>
        <td><?php if (!$multi): ?><span class="cpl-code"><?= mte_cpl_e($izinCpl[0] ?? '—') ?></span><input type="hidden" name="cpl[]" value="<?= mte_cpl_e($izinCpl[0] ?? '') ?>"><?php else: ?><select name="cpl[]" data-cpl-select><?php foreach ($izinCpl as $k): ?><option value="<?= mte_cpl_e($k) ?>"<?= $k === $c['cpl'] ? ' selected' : '' ?>><?= mte_cpl_e($k) ?></option><?php endforeach; ?></select><?php endif; ?></td>
        <td class="num"><input type="number" name="pertemuan[]" min="1" max="16" step="1" required value="<?= (int) $porsiInit[$no] ?>" data-rev-input></td><td class="num" data-rev-pct>—</td></tr>
    <?php endforeach; ?>
    </tbody><tfoot>
      <tr><th colspan="2"><button class="btn btn-sm" type="button" data-rev-add>+ Tambah CPMK</button> <button class="btn btn-sm" type="button" data-rev-del>− Hapus baris terakhir</button> <button class="btn btn-sm" type="button" data-rev-even>Bagi rata 16 pertemuan</button></th><th class="num" data-rev-sum>—</th><th class="num" data-rev-total>100%</th></tr>
      <tr><td colspan="4" class="cpl-rev-note" data-rev-note>Porsi diisi bilangan bulat jumlah pertemuan (total 16). Bobot = porsi ÷ jumlah porsi, sehingga kolom bobot selalu 100%. Saat jumlah CPMK ditambah/dikurangi, porsi dibagi rata otomatis; sesuaikan bila SIOBE berbeda.</td></tr>
    </tfoot></table>
    <label>Pencocokan komponen SIA<select name="pencocokan"><option value="nomor"<?= $cocokInit === 'nomor' ? ' selected' : '' ?>>Menurut nomor CPMK di label SIA, mis. "CPMK/Sub CPMK 02" (disarankan)</option><option value="urutan"<?= $cocokInit === 'urutan' ? ' selected' : '' ?>>Menurut urutan komponen di SIA</option></select></label>
    <label>Dasar / alasan perubahan (wajib)<textarea name="alasan_revisi" rows="2" minlength="10" maxlength="500" required placeholder="mis. Rapat prodi 2 Des 2026: CPMK Etika Profesi disederhanakan dari 7 menjadi 4 (RPS di SIOBE)"></textarea></label>
  </fieldset>
  <div class="form-actions"><button class="btn btn-primary" type="submit">Simpan bobot <?= mte_cpl_e($selMk) ?></button><a class="btn" href="<?= mte_cpl_e(mte_cpl_link(['view' => 'sinkron', 'ta' => $taWizard, 'langkah' => '2', 'ubah' => '1'])) ?>">Batal</a></div>
</form>
<?php endif; ?>
<section class="table-wrap cpl-card">
  <div class="cpl-card-head"><div><h2>2 · Pilih MK yang bobotnya berubah</h2><p class="muted">MK dengan satu CPL: hanya jumlah CPMK dan porsi pertemuan yang dapat diubah. MK dengan beberapa CPL: CPL tujuan CPMK dapat dipilih dengan peringatan.</p></div>
    <a class="btn btn-primary" href="<?= mte_cpl_e(mte_cpl_link(['view' => 'sinkron', 'ta' => $taWizard, 'langkah' => '3'])) ?>">Selesai atur bobot → unggah nilai</a></div>
  <table class="table"><thead><tr><th>Mata kuliah</th><th class="num">Smt</th><th>Pemetaan CPL</th><th>Bobot berlaku untuk semester ini</th><th></th></tr></thead><tbody>
  <?php foreach ($ctx['mk'] as $kode => $info): if ((int) $info['aktif'] !== 1) { continue; } $izin = $ctx['mk_cpl'][$kode] ?? []; $v = mte_cpl_resolve_versi($ctx['versi'], $kode, $taWizard); ?>
    <tr<?= $selMk === $kode ? ' class="is-selected"' : '' ?>><td><span class="cpl-code"><?= mte_cpl_e($kode) ?></span> <?= mte_cpl_e($info['nama']) ?><small class="muted"><?= (int) $info['sks'] ?> SKS · <?= mte_cpl_e($info['jenis']) ?></small></td><td class="num"><?= (int) $info['semester_kurikulum'] ?></td>
      <td><?= count($izin) > 1 ? '<span class="cpl-pill prov">' . count($izin) . ' CPL</span> ' : '<span class="cpl-pill none">1 CPL</span> ' ?><?= mte_cpl_e(implode(', ', $izin)) ?></td>
      <td><?php if ($v): foreach ($v['cpmk'] as $no => $c): ?><span class="cpl-chip"><?= (int) $no ?>→<?= mte_cpl_e($c['cpl']) ?> <?= mte_cpl_num($c['bobot'] * 100, 1) ?>%</span><?php endforeach; ?><?= isset($diubahSmtIni[$kode]) ? '<span class="cpl-pill ok">diubah untuk semester ini</span>' : '' ?><?php else: ?><em>belum ada</em><?php endif; ?></td>
      <td><a href="<?= mte_cpl_e(mte_cpl_link(['view' => 'sinkron', 'ta' => $taWizard, 'langkah' => '2', 'ubah' => '1', 'mk' => $kode])) ?>#editor">Ubah</a></td></tr>
  <?php endforeach; ?>
  </tbody></table>
</section>
<?php endif; ?>

<?php elseif ($langkah === 3): ?>
<?php
$u = $_SESSION['mte_cpl_unggah'] ?? null;
$u = $u && $u['ta'] === $taWizard && !empty($u['susulan']) === $susulan ? $u : null;
$val = $u ? mte_cpl_validasi($ctx, $u['payload'], $taWizard, $susulan) : null;
$nLewat = $val ? array_sum(array_map(function ($x) { return count($x['lewat']); }, $val['mk'])) : 0;
?>
<?php if (!$u): ?>
<form method="post" enctype="multipart/form-data" class="card cpl-step">
  <?= mte_cpl_csrf() ?><input type="hidden" name="action" value="pratinjau"><input type="hidden" name="ta" value="<?= mte_cpl_e($taWizard) ?>"><?= $hidSusulan ?><input type="hidden" name="MAX_FILE_SIZE" value="5242880">
  <h2><?= $susulan ? 'Unggah susulan ke semester yang sudah dikunci' : '3 · Unggah nilai CPMK dari SIA' ?></h2>
  <?php if ($susulan): ?><p class="cpl-guard">Untuk nilai yang <b>tertinggal</b> (mis. satu mahasiswa belum ikut terunggah). Hanya mahasiswa/MK yang <b>belum punya nilai</b> di <?= mte_cpl_e(mte_cpl_label_semester($taWizard)) ?> yang disimpan; nilai yang sudah ada dan CPL terkunci tidak berubah. Perubahan nilai yang sudah ada tetap lewat remedial.</p><?php endif; ?>
  <p class="muted">Satu baris per komponen nilai (mahasiswa × MK × CPMK). Kolom wajib: <code>nim</code>, <code>kode_mk</code>, <code>komponen</code>, <code>nilai</code>; disarankan juga <code>nama</code>, <code>angkatan</code>, <code>prosentase</code>. Mahasiswa angkatan baru otomatis ditambahkan dari NIM dan nama.</p>
  <div class="cpl-templates">
    <a class="btn" href="<?= mte_cpl_e(mte_cpl_link(['unduh' => 'template_csv'])) ?>">Unduh template CSV</a>
    <a class="btn" href="<?= mte_cpl_e(mte_cpl_link(['unduh' => 'template_json'])) ?>">Unduh template JSON</a>
  </div>
  <label class="cpl-file">Berkas CSV (pemisah ; atau ,) atau JSON<input type="file" name="berkas" accept=".csv,.json,text/csv,application/json" required></label>
  <p class="muted">Berkas belum disimpan. Langkah berikutnya menampilkan pencocokan CPMK dengan master bobot lebih dahulu.</p>
  <div class="form-actions"><a class="btn" href="<?= mte_cpl_e($susulan ? mte_cpl_link(['view' => 'setting']) . '#semester' : mte_cpl_link(['view' => 'sinkron', 'ta' => $taWizard, 'langkah' => '2'])) ?>">← Kembali</a><button class="btn btn-primary" type="submit">Baca &amp; cocokkan</button></div>
</form>
<?php else: ?>
<section class="table-wrap cpl-card">
  <div class="cpl-card-head"><div><h2><?= $susulan ? 'Pratinjau susulan' : '3 · Pratinjau pencocokan' ?>: <?= mte_cpl_e($u['nama']) ?></h2><p class="muted">Dibaca <?= mte_cpl_e($u['waktu']) ?> WIB. Belum ada yang disimpan.</p></div>
    <span class="cpl-pill <?= $val['jumlah_masalah'] ? 'prov' : 'ok' ?>"><?= $val['jumlah_masalah'] ? $val['jumlah_masalah'] . ' ketidaksesuaian' : 'Semua cocok' ?></span></div>
  <div class="st-stats cpl-lockstats">
    <div><span>Mahasiswa</span><strong><?= $val['mhs_baru'] + $val['mhs_lama'] ?></strong></div>
    <div><span>…mahasiswa baru</span><strong><?= $val['mhs_baru'] ?></strong></div>
    <div><span>Mata kuliah</span><strong><?= count($val['mk']) ?></strong></div>
    <div><span>Baris komponen</span><strong><?= $val['baris'] ?></strong></div>
  </div>
  <?php if ($nLewat): ?><div class="alert cpl-warn"><b><?= $nLewat ?> kombinasi mahasiswa–MK dilewati</b> karena sudah punya nilai di semester ini (nilai terkunci tidak diubah): <?= mte_cpl_e(implode(', ', array_unique(array_merge(...array_values(array_map(function ($x) { return $x['lewat']; }, $val['mk'])))))) ?>.</div><?php endif; ?>
  <?php if ($val['galat']): ?><div class="alert alert-error"><b>Baris dilewati:</b><ul><?php foreach ($val['galat'] as $g): ?><li><?= mte_cpl_e($g) ?></li><?php endforeach; ?></ul></div><?php endif; ?>
  <?php if ($val['jumlah_masalah']): ?><div class="alert cpl-warn" role="alert"><b>⚠ Mapping CPMK dari SIA tidak sesuai master bobot pada <?= count(array_filter($val['mk'], function ($x) { return (bool) $x['masalah']; })) ?> MK.</b> Pilihan: (a) kembali ke langkah 2 bila master bobot memang berubah, (b) minta dosen memperbaiki di SIA lalu unggah ulang, atau (c) tetap simpan. Perhitungan selalu memakai master; CPMK yang tidak dikirim tidak dihitung dan CPL terkait tetap sementara.</div><?php endif; ?>
  <table class="table cpl-preview"><thead><tr><th>Mata kuliah</th><th class="num">Mhs<?= $susulan ? ' baru' : '' ?></th><th>Master bobot (berlaku <?= mte_cpl_e(mte_cpl_label_ta($taWizard)) ?>)</th><th>CPMK dari SIA</th><th>Pencocokan</th></tr></thead><tbody>
  <?php foreach ($val['mk'] as $x): ?>
    <tr class="<?= $x['masalah'] ? 'is-warn' : 'is-ok' ?>"><td><span class="cpl-code"><?= mte_cpl_e($x['kode']) ?></span> <?= mte_cpl_e($x['nama']) ?></td><td class="num"><?= (int) $x['mhs'] ?></td>
      <td><?php if ($x['versi']): ?><?php foreach ($x['versi']['cpmk'] as $no => $c): ?><span class="cpl-chip"><?= (int) $no ?>→<?= mte_cpl_e($c['cpl']) ?> <?= mte_cpl_num($c['bobot'] * 100, 1) ?>%</span><?php endforeach; ?><small class="muted"><?= count($x['versi']['cpmk']) ?> CPMK · versi <?= mte_cpl_e(mte_cpl_label_ta($x['versi']['berlaku_mulai'])) ?></small><?php else: ?><em>—</em><?php endif; ?></td>
      <td><?php foreach ($x['pola'] as $pola => $n): ?><span class="cpl-chip">CPMK <?= mte_cpl_e($pola) ?><?= count($x['pola']) > 1 ? ' · ' . (int) $n . ' mhs' : '' ?></span><?php endforeach; ?></td>
      <td><?php if ($x['perubahan']): ?><span class="cpl-pill lock">✎ <?= mte_cpl_e($x['perubahan']) ?></span><?php endif; ?><?php if (!$x['masalah']): ?><span class="cpl-pill ok">✓ Cocok</span><?php else: foreach ($x['masalah'] as $msg): ?><small class="cpl-warnline">⚠ <?= mte_cpl_e($msg) ?></small><?php endforeach; if ($x['dikenal'] && array_intersect(array_keys($x['masalah']), ['porsi', 'kurang', 'lebih', 'versi'])): ?><a class="cpl-fixlink" href="<?= mte_cpl_e(mte_cpl_link(['view' => 'sinkron', 'ta' => $taWizard, 'langkah' => '2', 'ubah' => '1', 'mk' => $x['kode']])) ?>#editor">Cek ulang bobot <?= mte_cpl_e($x['kode']) ?></a><?php endif; endif; ?></td></tr>
  <?php endforeach; ?>
  </tbody></table>
</section>
<div class="cpl-actions no-print">
  <?php if (!$susulan): ?><a class="btn" href="<?= mte_cpl_e(mte_cpl_link(['view' => 'sinkron', 'ta' => $taWizard, 'langkah' => '2', 'ubah' => '1'])) ?>">← Ubah master bobot</a><?php endif; ?>
  <form method="post"><?= mte_cpl_csrf() ?><input type="hidden" name="action" value="batal_unggah"><input type="hidden" name="ta" value="<?= mte_cpl_e($taWizard) ?>"><?= $hidSusulan ?><button class="btn" type="submit">Ganti berkas</button></form>
  <form method="post" class="cpl-final-form" data-confirm="<?= $susulan ? 'Simpan nilai susulan ke ' . mte_cpl_e(mte_cpl_label_ta($taWizard)) . '? Hanya mahasiswa/MK yang belum punya nilai yang disimpan, lalu CPL finalnya dikunci.' : 'Simpan nilai dan kunci ' . mte_cpl_e(mte_cpl_label_ta($taWizard)) . '? Setelah ini semester ditutup: unggah ulang tidak mungkin, perubahan nilai hanya lewat remedial.' ?>">
    <?= mte_cpl_csrf() ?><input type="hidden" name="action" value="simpan_unggah"><input type="hidden" name="ta" value="<?= mte_cpl_e($taWizard) ?>"><?= $hidSusulan ?>
    <?php if ($val['jumlah_masalah']): ?><label class="cpl-checkline"><input type="checkbox" required> Saya sudah memeriksa ketidaksesuaian di atas dan tetap menyimpan</label><?php endif; ?>
    <button class="btn btn-primary" type="submit"><?= $susulan ? 'Simpan nilai susulan' : 'Simpan &amp; kunci semester' ?></button>
  </form>
</div>
<?php endif; ?>

<?php elseif ($langkah === 4): ?>
<?php $hs = $_SESSION['mte_cpl_hasil'] ?? null; ?>
<section class="card cpl-step cpl-done">
  <h2>4 · Selesai</h2>
  <?php if ($hs): ?>
  <p><b><?= mte_cpl_e(mte_cpl_label_semester($hs['ta'])) ?></b> <?= !empty($hs['susulan']) ? 'menerima nilai susulan.' : 'ditutup.' ?> <?= (int) $hs['res']['mahasiswa'] ?> mahasiswa dan <?= (int) $hs['res']['baris'] ?> komponen nilai dari <i><?= mte_cpl_e($hs['berkas']) ?></i> tersimpan; <b><?= (int) $hs['res']['dikunci'] ?> nilai CPL</b> yang menjadi final dikunci.</p>
  <?php if ($hs['res']['peringatan']): ?><div class="alert cpl-warn"><ul><?php foreach ($hs['res']['peringatan'] as $w): ?><li><?= mte_cpl_e($w) ?></li><?php endforeach; ?></ul></div><?php endif; ?>
  <?php else: ?><p class="muted">Ringkasan sinkron terakhir tidak tersedia. Lihat riwayat di bawah.</p><?php endif; ?>
  <p class="muted">CPL yang terkunci tidak dapat diubah pemetaannya. Bila ada remedial sebelum yudisium, buka halaman mahasiswa → klik CPL → <i>Remedial sebelum yudisium</i>.</p>
  <div class="form-actions"><a class="btn btn-primary" href="<?= mte_cpl_e(mte_cpl_link(['view' => 'prodi'])) ?>">Lihat capaian prodi</a><a class="btn" href="<?= mte_cpl_e(mte_cpl_link(['view' => 'mahasiswa'])) ?>">Per mahasiswa</a><a class="btn" href="<?= mte_cpl_e(mte_cpl_link(['view' => 'setting'])) ?>#semester">+ Buka semester berikutnya</a></div>
</section>
<?php endif; ?>

<?php
$logs = mte_portal_rows('SELECT id, sumber, kode_ta, mulai, status, jumlah_mhs, jumlah_baris, catatan, dijalankan_oleh FROM mte_cpl_sinkron ORDER BY id DESC LIMIT 10');
$lockLogs = mte_portal_rows('SELECT l.waktu, l.aksi, l.kode_cpl, l.nilai, l.alasan, l.oleh, m.nama, m.id mid FROM mte_cpl_kunci_log l JOIN mte_cpl_mahasiswa m ON m.id=l.mahasiswa_id ORDER BY l.id DESC LIMIT 30');
$nPer = [];
foreach (mte_portal_rows('SELECT kode_ta, COUNT(*) n, COUNT(DISTINCT mahasiswa_id) m FROM mte_cpl_nilai_komponen GROUP BY kode_ta') as $r) {
    $nPer[$r['kode_ta']] = $r;
}
?>
<h2 class="cpl-section">Riwayat</h2>
<section class="table-wrap cpl-card">
  <table class="table"><thead><tr><th>Semester</th><th>Kode SIA</th><th>Status</th><th class="num">Mahasiswa</th><th class="num">Komponen nilai</th><th>Catatan</th></tr></thead><tbody>
  <?php if (!$periode): ?><tr><td colspan="6" class="st-empty">Belum ada semester.</td></tr><?php endif; ?>
  <?php foreach (array_reverse($periode) as $pp): $t = $pp['status'] === 'ditutup'; ?>
    <tr><td><b><?= mte_cpl_e($pp['label']) ?></b></td><td><?= mte_cpl_e($pp['kode_ta']) ?></td><td><?= $t ? '<span class="cpl-pill lock">Dikunci</span><small class="muted">' . mte_cpl_e((string) $pp['ditutup_pada']) . ' · ' . mte_cpl_e((string) $pp['ditutup_oleh']) . '</small>' : '<span class="cpl-pill prov">Terbuka</span>' ?></td>
      <td class="num"><?= (int) ($nPer[$pp['kode_ta']]['m'] ?? 0) ?></td><td class="num"><?= (int) ($nPer[$pp['kode_ta']]['n'] ?? 0) ?></td><td class="cpl-note"><?= mte_cpl_e((string) $pp['catatan']) ?></td></tr>
  <?php endforeach; ?>
  </tbody></table>
</section>
<details class="cpl-card cpl-details"><summary><b>Log unggah/sinkron (<?= count($logs) ?>)</b></summary>
  <table class="table"><thead><tr><th>#</th><th>Sumber</th><th>Semester</th><th>Waktu</th><th>Status</th><th class="num">Mhs</th><th class="num">Baris</th><th>Catatan</th></tr></thead><tbody>
  <?php foreach ($logs as $l): ?><tr><td><?= (int) $l['id'] ?></td><td><?= mte_cpl_e($l['sumber']) ?><small class="muted"><?= mte_cpl_e($l['dijalankan_oleh']) ?></small></td><td><?= mte_cpl_e($l['kode_ta'] ?? '—') ?></td><td><?= mte_cpl_e($l['mulai']) ?></td><td><span class="cpl-pill <?= $l['status'] === 'berhasil' ? 'ok' : ($l['status'] === 'gagal' ? 'fail' : 'prov') ?>"><?= mte_cpl_e($l['status']) ?></span></td><td class="num"><?= (int) $l['jumlah_mhs'] ?></td><td class="num"><?= (int) $l['jumlah_baris'] ?></td><td class="cpl-note"><?= nl2br(mte_cpl_e((string) $l['catatan'])) ?></td></tr><?php endforeach; ?>
  </tbody></table>
</details>
<details class="cpl-card cpl-details"><summary><b>Log penguncian &amp; remedial (<?= count($lockLogs) ?> terbaru)</b></summary>
  <table class="table"><thead><tr><th>Waktu</th><th>Aksi</th><th>Mahasiswa</th><th>CPL</th><th class="num">Nilai</th><th>Alasan</th><th>Oleh</th></tr></thead><tbody>
  <?php foreach ($lockLogs as $l): ?><tr><td><?= mte_cpl_e($l['waktu']) ?></td><td><span class="cpl-pill <?= $l['aksi'] === 'remedial' ? 'prov' : 'lock' ?>"><?= mte_cpl_e(str_replace('_', ' ', $l['aksi'])) ?></span></td><td><a href="<?= mte_cpl_e(mte_cpl_link(['view' => 'mahasiswa', 'id' => (int) $l['mid']])) ?>"><?= mte_cpl_e($l['nama']) ?></a></td><td><?= mte_cpl_e($l['kode_cpl']) ?></td><td class="num"><?= mte_cpl_num($l['nilai']) ?></td><td class="cpl-note"><?= mte_cpl_e((string) $l['alasan']) ?></td><td><?= mte_cpl_e($l['oleh']) ?></td></tr><?php endforeach; ?>
  </tbody></table>
</details>

<?php elseif ($view === 'bobot'): ?>
<?php $selMk = isset($_GET['mk']) && is_string($_GET['mk']) && isset($ctx['mk'][$_GET['mk']]) ? $_GET['mk'] : null; ?>
<?php if ($selMk): $info = $ctx['mk'][$selMk]; $hist = $ctx['versi'][$selMk] ?? []; ?>
<p class="cpl-back no-print"><a href="<?= mte_cpl_e(mte_cpl_link(['view' => 'bobot'])) ?>">← Semua mata kuliah</a></p>
<section class="card cpl-student"><div><span class="st-eyebrow">MASTER BOBOT CPMK → CPL · <?= mte_cpl_e(strtoupper($ctx['set']['nama_kurikulum'])) ?></span><h2><span class="cpl-code"><?= mte_cpl_e($selMk) ?></span> <?= mte_cpl_e($info['nama']) ?></h2><p class="muted"><?= (int) $info['sks'] ?> SKS · <?= mte_cpl_e($info['jenis']) ?><?= $info['peminatan'] ? ' · ' . mte_cpl_e($info['peminatan']) : '' ?> · <?= mte_cpl_e($info['bahan_kajian']) ?> · semester <?= (int) $info['semester_kurikulum'] ?> · CPL kurikulum: <?= mte_cpl_e(implode(', ', $ctx['mk_cpl'][$selMk] ?? [])) ?></p></div></section>
<h2 class="cpl-section">Riwayat versi (<?= count($hist) ?>)</h2>
<?php foreach (array_reverse($hist) as $i => $v): ?>
<section class="table-wrap cpl-card">
  <div class="cpl-card-head"><div><h3>Berlaku mulai <?= mte_cpl_e(mte_cpl_label_semester($v['berlaku_mulai'])) ?><?= $i === 0 ? ' <span class="cpl-pill ok">terbaru</span>' : '' ?><?= $v['pencocokan'] === 'urutan' ? ' <span class="cpl-pill none">cocok menurut urutan</span>' : '' ?></h3>
    <p class="muted"><?= mte_cpl_e(trim($v['alasan_revisi'] . ($v['dasar_dokumen'] !== '' && $v['dasar_dokumen'] !== null ? ' · ' . $v['dasar_dokumen'] : ''), ' ·')) ?></p><p class="cpl-stamp">Disimpan <?= mte_cpl_e(date('d-m-Y H:i', strtotime($v['dicatat_pada']))) ?> WIB oleh <?= mte_cpl_e($v['dicatat_oleh']) ?> · <?= count($v['cpmk']) ?> CPMK · pencocokan SIA <?= mte_cpl_e($v['pencocokan']) ?></p></div></div>
  <table class="table"><thead><tr><th>CPMK</th><th>CPL</th><th class="num">Porsi pertemuan</th><th class="num">Bobot dalam MK</th><th class="num">w = SKS × bobot</th></tr></thead><tbody>
  <?php foreach ($v['cpmk'] as $no => $c): ?><tr><td>CPMK-<?= (int) $no ?></td><td><?= mte_cpl_e($c['cpl']) ?></td><td class="num"><?= mte_cpl_num($c['pertemuan'], 3) ?></td><td class="num"><?= mte_cpl_num($c['bobot'] * 100) ?>%</td><td class="num"><?= mte_cpl_num($info['sks'] * $c['bobot'], 4) ?></td></tr><?php endforeach; ?>
  </tbody></table>
</section>
<?php endforeach; ?>
<?php else: ?>
<section class="table-wrap cpl-card">
  <div class="cpl-card-head"><div><span class="st-eyebrow">MASTER BOBOT CPMK → CPL</span><h2><?= mte_cpl_e($ctx['set']['nama_kurikulum']) ?></h2><p class="muted">Versi terbaru tiap MK beserta riwayatnya. Bobot diubah dari <a href="<?= mte_cpl_e(mte_cpl_link(['view' => 'sinkron'])) ?>">Sinkron akhir semester</a> langkah 2, sehingga selalu berlaku mulai semester yang akan diunggah dan tidak mengubah nilai yang sudah terkunci.</p><p class="cpl-guard"><b>Porsi pertemuan harus sama dengan SIOBE Unsoed.</b> CPL setiap MK mengikuti pemetaan kurikulum.</p></div></div>
  <table class="table"><thead><tr><th>Mata kuliah</th><th class="num">SKS</th><th>Jenis</th><th>Pemetaan CPL</th><th>CPMK → CPL (bobot)</th><th>Berlaku mulai</th><th class="num">Versi</th></tr></thead><tbody>
  <?php foreach ($ctx['mk'] as $kode => $info): $hist = $ctx['versi'][$kode] ?? []; $v = $hist ? end($hist) : null; $izin = $ctx['mk_cpl'][$kode] ?? []; ?>
    <tr><td><a class="st-title" href="<?= mte_cpl_e(mte_cpl_link(['view' => 'bobot', 'mk' => $kode])) ?>"><span class="cpl-code"><?= mte_cpl_e($kode) ?></span> <?= mte_cpl_e($info['nama']) ?></a></td><td class="num"><?= (int) $info['sks'] ?></td><td><?= mte_cpl_e($info['jenis'] . ($info['peminatan'] ? ' · ' . $info['peminatan'] : '')) ?></td>
      <td><?= mte_cpl_e(implode(', ', $izin)) ?><?= count($izin) > 1 ? ' <span class="cpl-pill prov">' . count($izin) . ' CPL</span>' : '' ?></td>
      <td><?php if ($v): foreach ($v['cpmk'] as $no => $c): ?><span class="cpl-chip"><?= (int) $no ?>→<?= mte_cpl_e($c['cpl']) ?> <?= mte_cpl_num($c['bobot'] * 100, 2) ?>%</span><?php endforeach; else: ?><em>belum ada</em><?php endif; ?></td>
      <td><?= $v ? mte_cpl_e(mte_cpl_label_ta($v['berlaku_mulai'])) . '<small class="muted">disimpan ' . mte_cpl_e(date('d-m-Y H:i', strtotime($v['dicatat_pada']))) . '</small>' : '—' ?></td><td class="num"><?= count($hist) ?></td></tr>
  <?php endforeach; ?>
  </tbody></table>
</section>
<?php endif; ?>

<?php elseif ($view === 'setting'): ?>
<?php
$semBaru = mte_cpl_semester_baru();
$nPer = [];
foreach (mte_portal_rows('SELECT kode_ta, COUNT(*) n, COUNT(DISTINCT mahasiswa_id) m FROM mte_cpl_nilai_komponen GROUP BY kode_ta') as $r) {
    $nPer[$r['kode_ta']] = $r;
}
$nVer = [];
foreach (mte_portal_rows('SELECT berlaku_mulai, COUNT(*) n FROM mte_cpl_bobot_versi GROUP BY berlaku_mulai') as $r) {
    $nVer[$r['berlaku_mulai']] = (int) $r['n'];
}
?>
<div class="cpl-setting">
<form method="post" class="card cpl-revisi">
  <?= mte_cpl_csrf() ?><input type="hidden" name="action" value="simpan_pengaturan">
  <span class="st-eyebrow">1 · PENGATURAN</span><h2>Ambang &amp; target</h2>
  <div class="row-2"><label>Nilai minimum CPL lulus (ambang)<input name="ambang_cpl" type="number" min="0" max="100" step="0.01" value="<?= mte_cpl_e($ctx['set']['ambang_cpl']) ?>"></label><label>Target % mahasiswa (CPL prodi)<input name="target_persen_mhs" type="number" min="0" max="100" step="0.01" value="<?= mte_cpl_e($ctx['set']['target_persen_mhs']) ?>"></label></div>
  <p class="muted">CPL mahasiswa tercapai bila nilainya ≥ ambang. CPL prodi tercapai untuk satu angkatan bila ≥ target % mahasiswanya mencapai ambang. Ambang baru tidak mengubah CPL yang sudah terkunci.</p>
  <div class="form-actions"><button class="btn btn-primary" type="submit">Simpan pengaturan</button></div>
</form>

<section class="table-wrap cpl-card" id="semester">
  <div class="cpl-card-head"><div><span class="st-eyebrow">2 · SEMESTER</span><h2>Daftar semester &amp; buka sinkron semester baru</h2><p class="muted">Semester baru yang dapat dibuka selalu semester aktif terakhir + 1, sudah disediakan agar tidak salah ketik. Setelah dibuka, semester muncul di tab Sinkron akhir semester.</p></div></div>
  <table class="table"><thead><tr><th>Semester</th><th>Kode SIA</th><th>Status</th><th class="num">Mahasiswa</th><th class="num">Komponen nilai</th><th>Catatan</th><th></th></tr></thead><tbody>
  <?php if (!$periode): ?><tr><td colspan="7" class="st-empty">Belum ada semester.</td></tr><?php endif; ?>
  <?php foreach (array_reverse($periode) as $pp): $t = $pp['status'] === 'ditutup'; $kosong = empty($nPer[$pp['kode_ta']]) && empty($nVer[$pp['kode_ta']]); ?>
    <tr><td><b><?= mte_cpl_e(mte_cpl_label_semester($pp['kode_ta'])) ?></b></td><td><?= mte_cpl_e($pp['kode_ta']) ?></td>
      <td><?= $t ? '<span class="cpl-pill lock">Dikunci</span><small class="muted">' . mte_cpl_e((string) $pp['ditutup_pada']) . '</small>' : '<span class="cpl-pill prov">Terbuka · siap disinkron</span>' ?></td>
      <td class="num"><?= (int) ($nPer[$pp['kode_ta']]['m'] ?? 0) ?></td><td class="num"><?= (int) ($nPer[$pp['kode_ta']]['n'] ?? 0) ?></td><td class="cpl-note"><?= mte_cpl_e((string) $pp['catatan']) ?></td>
      <td class="cpl-actions-cell"><?php if ($t): ?><a class="btn btn-sm" href="<?= mte_cpl_e(mte_cpl_link(['view' => 'sinkron', 'ta' => $pp['kode_ta'], 'langkah' => '3', 'susulan' => '1'])) ?>">Unggah susulan</a><?php endif; ?><?php if (!$t): ?><a class="btn btn-sm btn-primary" href="<?= mte_cpl_e(mte_cpl_link(['view' => 'sinkron', 'ta' => $pp['kode_ta'], 'langkah' => '2'])) ?>">Sinkron →</a><?php if ($kosong): ?><form method="post" data-confirm="Hapus <?= mte_cpl_e(mte_cpl_label_semester($pp['kode_ta'])) ?> dari daftar?"><?= mte_cpl_csrf() ?><input type="hidden" name="action" value="hapus_semester"><input type="hidden" name="kode_ta" value="<?= mte_cpl_e($pp['kode_ta']) ?>"><button class="btn btn-sm btn-danger" type="submit">Hapus</button></form><?php endif; ?><?php endif; ?></td></tr>
  <?php endforeach; ?>
  </tbody></table>
  <form method="post" class="cpl-open-sem" data-confirm="Buka <?= mte_cpl_e(mte_cpl_label_semester($semBaru)) ?> untuk sinkron?">
    <?= mte_cpl_csrf() ?><input type="hidden" name="action" value="buka_semester">
    <label>Buka semester baru<select name="kode_ta"><option value="<?= mte_cpl_e($semBaru) ?>"><?= mte_cpl_e(mte_cpl_label_semester($semBaru)) ?> · kode SIA <?= mte_cpl_e($semBaru) ?></option></select></label>
    <button class="btn btn-primary" type="submit">Buka semester</button>
  </form>
</section>

<?php $rk = mte_cpl_ringkas_data(); ?>
<form method="post" class="card cpl-revisi cpl-danger-zone" data-confirm="Hapus seluruh data mahasiswa dan nilainya? Master bobot dan pengaturan tetap.">
  <?= mte_cpl_csrf() ?><input type="hidden" name="action" value="kosongkan_mhs">
  <span class="st-eyebrow">3 · PEMELIHARAAN</span><h2>Kosongkan data mahasiswa</h2>
  <div class="cpl-reset-grid">
    <div><b>Dihapus</b><ul><li><?= $rk['mhs'] ?> mahasiswa (nama, NIM, angkatan)</li><li><?= $rk['nilai'] ?> komponen nilai CPMK, termasuk remedial</li><li><?= $rk['kunci'] ?> kunci CPL beserta log kunci/remedial</li><li>Log unggah/sinkron</li></ul></div>
    <div><b>Dipertahankan</b><ul><li><?= $rk['cpl'] ?> CPL, <?= $rk['mk'] ?> MK, pemetaan MK–CPL</li><li><?= $rk['versi'] ?> versi master bobot CPMK (termasuk revisi)</li><li>Ambang &amp; target</li><li>Semester yang dipakai master bobot, dibuka kembali agar nilainya bisa diunggah ulang</li></ul></div>
  </div>
  <p class="muted">Pakai sebelum uji coba dengan data asli di server, atau setelah latihan.</p>
  <label><span>Ketik <b>RESET</b> untuk konfirmasi</span><input name="konfirmasi" required pattern="RESET" autocomplete="off"></label>
  <div class="form-actions"><button class="btn btn-danger" type="submit">Kosongkan data mahasiswa</button></div>
</form>
</div>

<?php elseif ($view === 'metode'): ?>
<div class="cpl-method">
<section class="card"><span class="st-eyebrow">ALUR · TIAP AKHIR SEMESTER</span><h2>Sinkron akhir semester</h2>
<ol><li>Dosen menginput seluruh nilai CPMK di SIA.</li><li>Pengelola membuka semester baru di <b>Setting prodi</b> (selalu semester aktif terakhir + 1).</li><li>Di <b>Sinkron akhir semester</b>, pilih semester tersebut.</li><li>Bila rapat prodi mengubah CPMK/porsi pertemuan, master bobot diatur dulu; berlaku mulai semester itu.</li><li>Unggah CSV/JSON SIA, periksa pencocokan CPMK dengan master.</li><li>Simpan: nilai tersimpan, semester ditutup, CPL yang final dikunci.</li></ol></section>
<section class="card"><span class="st-eyebrow">LANGKAH 1 · NILAI CPMK DARI SIA</span><h2>Komponen → nilai CPMK</h2>
<p>SIA mengirim komponen nilai per MK (mis. <i>CPMK/Sub CPMK 02</i>, nilai, prosentase). Satu CPMK boleh punya beberapa komponen. Nilai CPMK adalah rerata komponennya yang dibobot prosentase SIA:</p>
<p class="cpl-formula">nilai CPMK<sub>k</sub> = Σ(nilai × prosentase) / Σ prosentase</p></section>
<section class="card"><span class="st-eyebrow">LANGKAH 2 · BOBOT MASTER</span><h2>CPMK → CPL memakai master berversi</h2>
<p>b = porsi pertemuan CPMK / Σ porsi MK (versi yang berlaku pada semester nilai). Bobot efektif <b>w = SKS × b</b>. Porsi di SIA hanya dibandingkan.</p>
<p class="cpl-formula">CPL<sub>j</sub> = Σ(w × nilai CPMK) / Σw</p></section>
<section class="card"><span class="st-eyebrow">LANGKAH 3 · KELENGKAPAN &amp; FINAL</span><h2>Cakupan, final, dan kunci</h2>
<ul><li><b>Cakupan</b> = Σw yang sudah ada nilainya / Σw kurikulum (MK wajib + <?= (int) $ctx['set']['jumlah_mk_pilihan'] ?> MK pilihan × <?= (int) $ctx['set']['sks_mk_pilihan'] ?> SKS ke <?= mte_cpl_e($ctx['set']['cpl_mk_pilihan']) ?>).</li>
<li>Cakupan 100% → <b>final</b> dan langsung <b>dikunci</b> saat semester ditutup. Di bawah 100% → <b>sementara</b>.</li>
<li>CPL terkunci tidak berubah oleh revisi bobot atau pemetaan. Satu-satunya perubahan: <b>remedial</b> sebelum yudisium, tercatat dengan nilai awal dan dasar remedialnya.</li></ul></section>
<section class="card"><span class="st-eyebrow">LANGKAH 4 · CAPAIAN PRODI PER ANGKATAN</span><h2>Final per angkatan</h2>
<p>Per CPL dan per angkatan: rerata, rentang, dan % mahasiswa ≥ ambang. CPL berstatus <b>Final</b> untuk angkatan itu setelah terkunci pada seluruh mahasiswanya; tercapai bila ≥ target. Angkatan baru dihitung terpisah dan tidak mengubah angkatan yang sudah final.</p></section>
</div>
<?php endif; ?>
<p class="footer cpl-footer">Hitung-CPL · MTE Unsoed · ambang <?= mte_cpl_num($ambang, 0) ?> · target prodi <?= mte_cpl_num($target, 0) ?>%</p>
</main>
</body>
</html>
