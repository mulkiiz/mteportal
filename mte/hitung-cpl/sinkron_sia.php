<?php
// Hitung-CPL · sinkronisasi nilai komponen dari SIA Unsoed (jalankan via CLI / cron).
//
//   php hitung-cpl/sinkron_sia.php --file=nilai.json            impor berkas JSON
//   php hitung-cpl/sinkron_sia.php --ta=202520262               tarik dari API SIA
//   php hitung-cpl/sinkron_sia.php --ta=202520262 --dry-run     cek tanpa menyimpan
//
// Konfigurasi API di berkas konfigurasi privat portal (mte-private/config.php):
//   'sia_api_url'   => 'https://.../nilai-komponen',   // endpoint resmi (menunggu spesifikasi SIA)
//   'sia_api_token' => '...',                            // token Bearer
//   'sia_prodi'     => 'H2A',                            // kode prodi MTE di SIA (bila diperlukan)
//
// Data diterima dalam salah satu bentuk:
//  (a) format modul: {"kode_ta":"...","mahasiswa":[{"nim","nama","komponen":[...]}]}
//  (b) baris datar seperti layar "Daftar Komponen Nilai":
//      [{"nim","nama","kode_ta","kode_mk","nama_mk","pengampu","komponen","nilai","prosentase"}, ...]
//  Sesuaikan mte_cpl_peta_sia() bila nama field API berbeda.
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require_once __DIR__ . '/cpl_lib.php';

function mte_cpl_peta_sia(array $raw, string $kodeTa): array
{
    if (isset($raw['mahasiswa']) && is_array($raw['mahasiswa'])) {
        if ($kodeTa !== '' && empty($raw['kode_ta'])) {
            $raw['kode_ta'] = $kodeTa;
        }
        return $raw;
    }
    $rows = isset($raw['data']) && is_array($raw['data']) ? $raw['data'] : $raw;
    $byNim = [];
    foreach ($rows as $r) {
        if (!is_array($r)) {
            continue;
        }
        $nim = (string) ($r['nim'] ?? $r['NIM'] ?? '');
        if ($nim === '') {
            continue;
        }
        if (!isset($byNim[$nim])) {
            $byNim[$nim] = ['nim' => $nim, 'nama' => (string) ($r['nama'] ?? $r['nama_mahasiswa'] ?? ''), 'komponen' => []];
        }
        $byNim[$nim]['komponen'][] = [
            'kode_ta' => (string) ($r['kode_ta'] ?? $r['tahun_akademik'] ?? $kodeTa),
            'kode_mk' => (string) ($r['kode_mk'] ?? $r['kode_mata_kuliah'] ?? ''),
            'nama_mk' => (string) ($r['nama_mk'] ?? $r['nama_mata_kuliah'] ?? ''),
            'pengampu' => (string) ($r['pengampu'] ?? ''),
            'komponen' => (string) ($r['komponen'] ?? ''),
            'nilai' => $r['nilai'] ?? null,
            'prosentase' => isset($r['prosentase']) ? (float) str_replace(['%', ','], ['', '.'], (string) $r['prosentase']) : null,
            'sia_ref' => isset($r['id']) ? (string) $r['id'] : null,
        ];
    }
    return ['kode_ta' => $kodeTa, 'mahasiswa' => array_values($byNim)];
}

function mte_cpl_tarik_api(string $kodeTa): array
{
    $cfg = mte_config();
    $url = (string) ($cfg['sia_api_url'] ?? '');
    if ($url === '') {
        throw new RuntimeException('sia_api_url belum diatur di konfigurasi privat.');
    }
    $query = ['kode_ta' => $kodeTa];
    if (!empty($cfg['sia_prodi'])) {
        $query['prodi'] = $cfg['sia_prodi'];
    }
    $ch = curl_init($url . (strpos($url, '?') === false ? '?' : '&') . http_build_query($query));
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 60,
        CURLOPT_HTTPHEADER => array_filter(['Accept: application/json', !empty($cfg['sia_api_token']) ? 'Authorization: Bearer ' . $cfg['sia_api_token'] : null]),
    ]);
    $body = curl_exec($ch);
    $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $err = curl_error($ch);
    curl_close($ch);
    if ($body === false || $code !== 200) {
        throw new RuntimeException('API SIA gagal (HTTP ' . $code . ') ' . $err);
    }
    $json = json_decode((string) $body, true);
    if (!is_array($json)) {
        throw new RuntimeException('Respons API SIA bukan JSON.');
    }
    return $json;
}

$opt = getopt('', ['file:', 'ta:', 'dry-run']);
$kodeTa = isset($opt['ta']) ? (string) $opt['ta'] : '';
try {
    if (!mte_cpl_tables_ready()) {
        throw new RuntimeException('Tabel mte_cpl_* belum terpasang. Impor schema.sql terlebih dahulu.');
    }
    if (!empty($opt['file'])) {
        $raw = json_decode((string) file_get_contents((string) $opt['file']), true);
        if (!is_array($raw)) {
            throw new RuntimeException('Berkas bukan JSON yang valid.');
        }
        $sumber = 'impor-json-cli';
    } elseif ($kodeTa !== '') {
        $raw = mte_cpl_tarik_api($kodeTa);
        $sumber = 'sia-api';
    } else {
        fwrite(STDERR, "Pakai --file=berkas.json atau --ta=KODE_TA\n");
        exit(2);
    }
    $payload = mte_cpl_peta_sia($raw, $kodeTa);
    $jumlah = count($payload['mahasiswa'] ?? []);
    if (isset($opt['dry-run'])) {
        echo "Dry run: $jumlah mahasiswa siap diimpor.\n";
        exit(0);
    }
    $res = mte_cpl_ingest($payload, $sumber, 'cli');
    echo 'Sinkron #' . $res['sinkron_id'] . ': ' . $res['mahasiswa'] . ' mahasiswa, ' . $res['baris'] . ' komponen. CPL final dikunci: ' . $res['dikunci']['dikunci'] . ($res['dikunci']['dilewati_temuan'] ? ' (ditunda karena temuan: ' . $res['dikunci']['dilewati_temuan'] . ')' : '') . ".\n";
    foreach ($res['peringatan'] as $w) {
        echo ' - ' . $w . "\n";
    }
    exit($res['peringatan'] ? 1 : 0);
} catch (Throwable $e) {
    fwrite(STDERR, 'Gagal: ' . $e->getMessage() . "\n");
    exit(3);
}
