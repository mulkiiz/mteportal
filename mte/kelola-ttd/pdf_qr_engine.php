<?php
declare(strict_types=1);

$reqPath = parse_url((string) ($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_PATH);
if (is_string($reqPath) && basename($reqPath) === 'pdf_qr_engine.php') {
    http_response_code(404);
    exit;
}

/**
 * Pure-PHP 7.3 ISO/IEC 18004 QR Code Encoder (Versions 1-10, Byte mode, EC Level M & H)
 * Zero external dependencies. Supports SVG, PNG (with optional center emblem), and PDF vector streams.
 */
final class MteQrCode
{
    private const ALIGN_POS = [
        1 => [],
        2 => [6, 18],
        3 => [6, 22],
        4 => [6, 26],
        5 => [6, 30],
        6 => [6, 34],
        7 => [6, 22, 38],
        8 => [6, 24, 42],
        9 => [6, 26, 46],
        10 => [6, 28, 50],
    ];

    // [totalCw, ecCwPerBlock, g1Blocks, g1DataCw, g2Blocks, g2DataCw]
    private const RS_SPECS = [
        'M' => [
            1 => [26, 10, 1, 16, 0, 0],
            2 => [44, 16, 1, 28, 0, 0],
            3 => [70, 26, 1, 44, 0, 0],
            4 => [100, 18, 2, 32, 0, 0],
            5 => [134, 24, 2, 43, 0, 0],
            6 => [172, 16, 4, 27, 0, 0],
            7 => [196, 18, 4, 31, 0, 0],
            8 => [242, 22, 2, 38, 2, 39],
            9 => [292, 22, 3, 36, 2, 37],
            10 => [346, 26, 4, 43, 1, 44],
        ],
        'H' => [
            1 => [26, 17, 1, 9, 0, 0],
            2 => [44, 28, 1, 16, 0, 0],
            3 => [70, 22, 2, 13, 0, 0],
            4 => [100, 16, 4, 9, 0, 0],
            5 => [134, 22, 2, 11, 2, 12],
            6 => [172, 28, 4, 15, 0, 0],
            7 => [196, 26, 4, 13, 1, 14],
            8 => [242, 26, 4, 14, 2, 15],
            9 => [292, 24, 4, 12, 4, 13],
            10 => [346, 28, 6, 15, 2, 16],
        ],
    ];

    /**
     * Encode string into boolean 2D matrix ($matrix[$row][$col] = true for dark module).
     *
     * @return array<int, array<int, bool>>
     */
    public static function encode(string $text, string $level = 'M'): array
    {
        $level = strtoupper($level) === 'H' ? 'H' : 'M';
        $bytes = array_values(unpack('C*', $text) ?: []);
        $len = count($bytes);

        $version = 0;
        foreach (self::RS_SPECS[$level] as $v => $spec) {
            $dataCap = $spec[2] * $spec[3] + $spec[4] * $spec[5];
            $lenBits = $v <= 9 ? 8 : 16;
            $neededBits = 4 + $lenBits + ($len * 8);
            if ($neededBits <= $dataCap * 8) {
                $version = $v;
                break;
            }
        }
        if ($version === 0) {
            throw new InvalidArgumentException('Teks QR Code terlalu panjang untuk dienkode.');
        }

        $spec = self::RS_SPECS[$level][$version];
        [$totalCw, $ecCw, $g1Blocks, $g1Data, $g2Blocks, $g2Data] = $spec;
        $totalDataCw = $g1Blocks * $g1Data + $g2Blocks * $g2Data;

        // Build bit stream: Byte mode (0100) + char count + payload + terminator + byte pad + 0xEC/0x11
        $bits = [0, 1, 0, 0];
        $countBits = $version <= 9 ? 8 : 16;
        for ($i = $countBits - 1; $i >= 0; $i--) {
            $bits[] = ($len >> $i) & 1;
        }
        foreach ($bytes as $b) {
            for ($i = 7; $i >= 0; $i--) {
                $bits[] = ($b >> $i) & 1;
            }
        }
        $maxBits = $totalDataCw * 8;
        $term = min(4, $maxBits - count($bits));
        for ($i = 0; $i < $term; $i++) {
            $bits[] = 0;
        }
        while ((count($bits) % 8) !== 0) {
            $bits[] = 0;
        }
        $dataCw = [];
        for ($i = 0, $n = count($bits); $i < $n; $i += 8) {
            $val = 0;
            for ($b = 0; $b < 8; $b++) {
                $val = ($val << 1) | $bits[$i + $b];
            }
            $dataCw[] = $val;
        }
        $pads = [0xEC, 0x11];
        $padIdx = 0;
        while (count($dataCw) < $totalDataCw) {
            $dataCw[] = $pads[$padIdx % 2];
            $padIdx++;
        }

        // Split into RS blocks & compute EC codewords
        $gen = self::rsGeneratorPoly($ecCw);
        $blocksData = [];
        $blocksEc = [];
        $offset = 0;
        for ($i = 0; $i < $g1Blocks; $i++) {
            $blk = array_slice($dataCw, $offset, $g1Data);
            $offset += $g1Data;
            $blocksData[] = $blk;
            $blocksEc[] = self::rsComputeRemainder($blk, $gen);
        }
        for ($i = 0; $i < $g2Blocks; $i++) {
            $blk = array_slice($dataCw, $offset, $g2Data);
            $offset += $g2Data;
            $blocksData[] = $blk;
            $blocksEc[] = self::rsComputeRemainder($blk, $gen);
        }

        // Interleave data codewords, then EC codewords
        $finalCw = [];
        $maxDataLen = max($g1Data, $g2Data);
        for ($col = 0; $col < $maxDataLen; $col++) {
            foreach ($blocksData as $blk) {
                if (isset($blk[$col])) {
                    $finalCw[] = $blk[$col];
                }
            }
        }
        for ($col = 0; $col < $ecCw; $col++) {
            foreach ($blocksEc as $ecBlk) {
                $finalCw[] = $ecBlk[$col];
            }
        }
        if (count($finalCw) !== $totalCw) {
            throw new RuntimeException('Jumlah codeword QR tidak sesuai spesifikasi.');
        }

        $streamBits = [];
        foreach ($finalCw as $cw) {
            for ($i = 7; $i >= 0; $i--) {
                $streamBits[] = ($cw >> $i) & 1;
            }
        }

        // Construct base grid + function patterns
        $size = 17 + 4 * $version;
        $grid = array_fill(0, $size, array_fill(0, $size, false));
        $isFunc = array_fill(0, $size, array_fill(0, $size, false));

        // Finder patterns + separators
        self::placeFinder($grid, $isFunc, 0, 0, $size);
        self::placeFinder($grid, $isFunc, 0, $size - 7, $size);
        self::placeFinder($grid, $isFunc, $size - 7, 0, $size);

        // Timing patterns
        for ($i = 8; $i < $size - 8; $i++) {
            $dark = ($i % 2) === 0;
            if (!$isFunc[6][$i]) {
                $grid[6][$i] = $dark;
                $isFunc[6][$i] = true;
            }
            if (!$isFunc[$i][6]) {
                $grid[$i][6] = $dark;
                $isFunc[$i][6] = true;
            }
        }

        // Alignment patterns
        $align = self::ALIGN_POS[$version];
        $ac = count($align);
        for ($i = 0; $i < $ac; $i++) {
            for ($j = 0; $j < $ac; $j++) {
                if (($i === 0 && $j === 0) || ($i === 0 && $j === $ac - 1) || ($i === $ac - 1 && $j === 0)) {
                    continue;
                }
                self::placeAlignment($grid, $isFunc, $align[$i], $align[$j]);
            }
        }

        // Reserve format info modules + dark module
        for ($i = 0; $i <= 8; $i++) {
            if ($i !== 6) {
                $isFunc[8][$i] = true;
                $isFunc[$i][8] = true;
            }
        }
        for ($i = 0; $i < 8; $i++) {
            $isFunc[8][$size - 1 - $i] = true;
        }
        for ($i = 0; $i < 7; $i++) {
            $isFunc[$size - 1 - $i][8] = true;
        }
        $grid[$size - 8][8] = true;
        $isFunc[$size - 8][8] = true;

        // Version info for V >= 7
        if ($version >= 7) {
            $vRem = $version;
            for ($i = 0; $i < 12; $i++) {
                $vRem = ($vRem << 1) ^ ((($vRem >> 11) & 1) * 0x1F25);
            }
            $vBits = ($version << 12) | ($vRem & 0xFFF);
            for ($i = 0; $i < 18; $i++) {
                $bit = (($vBits >> $i) & 1) === 1;
                $a = intdiv($i, 3);
                $b = $size - 11 + ($i % 3);
                $grid[$a][$b] = $bit;
                $isFunc[$a][$b] = true;
                $grid[$b][$a] = $bit;
                $isFunc[$b][$a] = true;
            }
        }

        // Place data bits in zigzag
        $bitIdx = 0;
        $bitTotal = count($streamBits);
        $upward = true;
        for ($right = $size - 1; $right >= 1; $right -= 2) {
            if ($right === 6) {
                $right = 5;
            }
            for ($vert = 0; $vert < $size; $vert++) {
                $r = $upward ? ($size - 1 - $vert) : $vert;
                for ($j = 0; $j < 2; $j++) {
                    $c = $right - $j;
                    if (!$isFunc[$r][$c]) {
                        $grid[$r][$c] = $bitIdx < $bitTotal ? ($streamBits[$bitIdx] === 1) : false;
                        $bitIdx++;
                    }
                }
            }
            $upward = !$upward;
        }

        // Try all 8 masks and pick lowest penalty score
        $ecIndicator = $level === 'H' ? 2 : 0; // M = 00 (0), H = 10 (2)
        $bestGrid = null;
        $bestPenalty = PHP_INT_MAX;
        for ($mask = 0; $mask < 8; $mask++) {
            $candidate = $grid;
            for ($r = 0; $r < $size; $r++) {
                for ($c = 0; $c < $size; $c++) {
                    if (!$isFunc[$r][$c] && self::maskBit($mask, $r, $c)) {
                        $candidate[$r][$c] = !$candidate[$r][$c];
                    }
                }
            }
            self::writeFormatBits($candidate, $size, $ecIndicator, $mask);
            $penalty = self::computePenalty($candidate, $size);
            if ($penalty < $bestPenalty) {
                $bestPenalty = $penalty;
                $bestGrid = $candidate;
            }
        }

        return $bestGrid;
    }

    public static function toSvg(string $text, int $quietZone = 2, string $level = 'M'): string
    {
        $matrix = self::encode($text, $level);
        $n = count($matrix);
        $total = $n + 2 * $quietZone;
        $path = '';
        for ($r = 0; $r < $n; $r++) {
            for ($c = 0; $c < $n; $c++) {
                if ($matrix[$r][$c]) {
                    $x = $c + $quietZone;
                    $y = $r + $quietZone;
                    $path .= 'M' . $x . ' ' . $y . 'h1v1h-1z';
                }
            }
        }
        return '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 ' . $total . ' ' . $total . '" shape-rendering="crispEdges" role="img" aria-label="QR Code Verifikasi">'
            . '<rect width="' . $total . '" height="' . $total . '" fill="#ffffff"/>'
            . '<path d="' . $path . '" fill="#000000"/>'
            . '</svg>';
    }

    /**
     * Render PNG binary string using GD, optionally compositing a logo (e.g., Unsoed crest) in the center.
     */
    public static function toPngBinary(string $text, int $scale = 8, int $quietZone = 2, ?string $logoPath = null): string
    {
        $level = ($logoPath !== null && is_file($logoPath)) ? 'H' : 'M';
        $matrix = self::encode($text, $level);
        $n = count($matrix);
        $dim = ($n + 2 * $quietZone) * $scale;

        $img = imagecreatetruecolor($dim, $dim);
        $white = imagecolorallocate($img, 255, 255, 255);
        $black = imagecolorallocate($img, 0, 0, 0);
        imagefilledrectangle($img, 0, 0, $dim - 1, $dim - 1, $white);

        for ($r = 0; $r < $n; $r++) {
            for ($c = 0; $c < $n; $c++) {
                if ($matrix[$r][$c]) {
                    $x1 = ($c + $quietZone) * $scale;
                    $y1 = ($r + $quietZone) * $scale;
                    imagefilledrectangle($img, $x1, $y1, $x1 + $scale - 1, $y1 + $scale - 1, $black);
                }
            }
        }

        if ($logoPath !== null && is_file($logoPath)) {
            $logoRaw = @file_get_contents($logoPath);
            $logoImg = $logoRaw !== false ? @imagecreatefromstring($logoRaw) : false;
            if ($logoImg !== false) {
                $lw = imagesx($logoImg);
                $lh = imagesy($logoImg);
                $badgeSize = (int) round($n * $scale * 0.22);
                $pad = max(3, (int) round($scale * 0.7));
                $bx = (int) round(($dim - $badgeSize) / 2);
                $by = (int) round(($dim - $badgeSize) / 2);
                imagefilledellipse($img, (int) round($dim / 2), (int) round($dim / 2), $badgeSize + $pad * 2, $badgeSize + $pad * 2, $white);
                imagealphablending($img, true);
                imagecopyresampled($img, $logoImg, $bx, $by, 0, 0, $badgeSize, $badgeSize, $lw, $lh);
                imagedestroy($logoImg);
            }
        }

        ob_start();
        imagepng($img, null, 6);
        $png = (string) ob_get_clean();
        imagedestroy($img);
        return $png;
    }

    /**
     * Generate crisp PDF vector path commands drawing a QR code at bottom-left ($x, $y) of size $sizePt.
     */
    public static function toPdfCommands(array $matrix, float $x, float $y, float $sizePt, int $quietModules = 1): string
    {
        $n = count($matrix);
        $totalModules = $n + 2 * $quietModules;
        $cell = $sizePt / $totalModules;

        $cmd = sprintf("q\n1 1 1 rg\n%.3f %.3f %.3f %.3f re f\n0 0 0 rg\n", $x, $y, $sizePt, $sizePt);
        for ($r = 0; $r < $n; $r++) {
            // Run-length merge horizontally adjacent dark modules to keep PDF stream tiny & sharp
            $c = 0;
            while ($c < $n) {
                if (!$matrix[$r][$c]) {
                    $c++;
                    continue;
                }
                $startC = $c;
                while ($c < $n && $matrix[$r][$c]) {
                    $c++;
                }
                $runLen = $c - $startC;
                $rx = $x + ($startC + $quietModules) * $cell;
                // PDF Y goes bottom-up; row 0 is top of QR
                $ry = $y + ($totalModules - 1 - ($r + $quietModules)) * $cell;
                $rw = $runLen * $cell;
                $cmd .= sprintf("%.3f %.3f %.3f %.3f re\n", $rx, $ry, $rw + 0.02, $cell + 0.02);
            }
        }
        $cmd .= "f\nQ\n";
        return $cmd;
    }

    private static function placeFinder(array &$grid, array &$isFunc, int $top, int $left, int $size): void
    {
        for ($dr = -1; $dr <= 7; $dr++) {
            for ($dc = -1; $dc <= 7; $dc++) {
                $r = $top + $dr;
                $c = $left + $dc;
                if ($r < 0 || $r >= $size || $c < 0 || $c >= $size) {
                    continue;
                }
                $inOuter = ($dr >= 0 && $dr <= 6 && $dc >= 0 && $dc <= 6);
                $onBorder = ($dr === 0 || $dr === 6 || $dc === 0 || $dc === 6);
                $inCenter = ($dr >= 2 && $dr <= 4 && $dc >= 2 && $dc <= 4);
                $grid[$r][$c] = $inOuter && ($onBorder || $inCenter);
                $isFunc[$r][$c] = true;
            }
        }
    }

    private static function placeAlignment(array &$grid, array &$isFunc, int $centerR, int $centerC): void
    {
        for ($dr = -2; $dr <= 2; $dr++) {
            for ($dc = -2; $dc <= 2; $dc++) {
                $r = $centerR + $dr;
                $c = $centerC + $dc;
                $dist = max(abs($dr), abs($dc));
                $grid[$r][$c] = ($dist !== 1);
                $isFunc[$r][$c] = true;
            }
        }
    }

    private static function maskBit(int $mask, int $r, int $c): bool
    {
        switch ($mask) {
            case 0: return (($r + $c) % 2) === 0;
            case 1: return ($r % 2) === 0;
            case 2: return ($c % 3) === 0;
            case 3: return (($r + $c) % 3) === 0;
            case 4: return ((intdiv($r, 2) + intdiv($c, 3)) % 2) === 0;
            case 5: return ((($r * $c) % 2) + (($r * $c) % 3)) === 0;
            case 6: return (((($r * $c) % 2) + (($r * $c) % 3)) % 2) === 0;
            case 7: return (((($r + $c) % 2) + (($r * $c) % 3)) % 2) === 0;
        }
        return false;
    }

    private static function writeFormatBits(array &$grid, int $size, int $ecIndicator, int $mask): void
    {
        $data = ($ecIndicator << 3) | $mask;
        $rem = $data;
        for ($i = 0; $i < 10; $i++) {
            $rem = ($rem << 1) ^ ((($rem >> 9) & 1) * 0x537);
        }
        $bits = (($data << 10) | ($rem & 0x3FF)) ^ 0x5412;

        // First copy around top-left
        $tlCoords = [
            0 => [0, 8], 1 => [1, 8], 2 => [2, 8], 3 => [3, 8],
            4 => [4, 8], 5 => [5, 8], 6 => [7, 8], 7 => [8, 8],
            8 => [8, 7], 9 => [8, 5], 10 => [8, 4], 11 => [8, 3],
            12 => [8, 2], 13 => [8, 1], 14 => [8, 0],
        ];
        foreach ($tlCoords as $bitPos => $rc) {
            $grid[$rc[0]][$rc[1]] = (($bits >> $bitPos) & 1) === 1;
        }

        // Second copy
        for ($i = 0; $i <= 7; $i++) {
            $grid[8][$size - 1 - $i] = (($bits >> $i) & 1) === 1;
        }
        for ($i = 8; $i <= 14; $i++) {
            $grid[$size - 15 + $i][8] = (($bits >> $i) & 1) === 1;
        }
    }

    private static function computePenalty(array $grid, int $size): int
    {
        $penalty = 0;
        // Rule 1: runs of >= 5 same color in rows and cols
        for ($i = 0; $i < $size; $i++) {
            $runR = 1;
            $runC = 1;
            for ($j = 1; $j < $size; $j++) {
                if ($grid[$i][$j] === $grid[$i][$j - 1]) {
                    $runR++;
                } else {
                    if ($runR >= 5) {
                        $penalty += 3 + ($runR - 5);
                    }
                    $runR = 1;
                }
                if ($grid[$j][$i] === $grid[$j - 1][$i]) {
                    $runC++;
                } else {
                    if ($runC >= 5) {
                        $penalty += 3 + ($runC - 5);
                    }
                    $runC = 1;
                }
            }
            if ($runR >= 5) {
                $penalty += 3 + ($runR - 5);
            }
            if ($runC >= 5) {
                $penalty += 3 + ($runC - 5);
            }
        }
        // Rule 2: 2x2 blocks
        for ($r = 0; $r < $size - 1; $r++) {
            for ($c = 0; $c < $size - 1; $c++) {
                $v = $grid[$r][$c];
                if ($v === $grid[$r][$c + 1] && $v === $grid[$r + 1][$c] && $v === $grid[$r + 1][$c + 1]) {
                    $penalty += 3;
                }
            }
        }
        // Rule 4: dark ratio
        $dark = 0;
        for ($r = 0; $r < $size; $r++) {
            for ($c = 0; $c < $size; $c++) {
                if ($grid[$r][$c]) {
                    $dark++;
                }
            }
        }
        $total = $size * $size;
        $k = (int) floor(abs($dark * 20 - $total * 10) / $total);
        $penalty += $k * 10;
        return $penalty;
    }

    private static function gfMul(int $x, int $y): int
    {
        $res = 0;
        for ($i = 7; $i >= 0; $i--) {
            $res = ($res << 1) ^ ((($res >> 7) & 1) * 0x11D);
            if ((($y >> $i) & 1) !== 0) {
                $res ^= $x;
            }
        }
        return $res & 0xFF;
    }

    private static function rsGeneratorPoly(int $degree): array
    {
        $poly = [1];
        $root = 1;
        for ($i = 0; $i < $degree; $i++) {
            $next = array_fill(0, count($poly) + 1, 0);
            foreach ($poly as $idx => $coef) {
                $next[$idx] ^= $coef;
                $next[$idx + 1] ^= self::gfMul($coef, $root);
            }
            $poly = $next;
            $root = self::gfMul($root, 0x02);
        }
        // Drop leading 1 (x^degree term)
        array_shift($poly);
        return $poly;
    }

    private static function rsComputeRemainder(array $data, array $gen): array
    {
        $deg = count($gen);
        $rem = array_fill(0, $deg, 0);
        foreach ($data as $byte) {
            $factor = $byte ^ array_shift($rem);
            $rem[] = 0;
            if ($factor !== 0) {
                for ($i = 0; $i < $deg; $i++) {
                    $rem[$i] ^= self::gfMul($gen[$i], $factor);
                }
            }
        }
        return $rem;
    }
}

/**
 * Lossless Pure-PHP PDF Parser & Incremental Stamper (PDF 1.3 - 1.7)
 * Preserves 100% of original vector graphics, fonts, embedded images, and layout.
 * - Stamps bottom-left QR verification badge + clickable link on every original page (or optional position)
 * - Appends "Lampiran: Histori alur persetujuan" page at the end of the document
 */
final class MtePdfStamper
{
    // Approximate character widths (1/1000 em) for Helvetica to calculate clean line wrapping
    public static function estimateTextWidth(string $text, float $fontSize): float
    {
        $len = strlen($text);
        $units = 0;
        for ($i = 0; $i < $len; $i++) {
            $ch = $text[$i];
            if (strpos('ilI.,:;|! ', $ch) !== false) {
                $units += 285;
            } elseif (strpos('MW@%', $ch) !== false) {
                $units += 860;
            } elseif ($ch >= 'A' && $ch <= 'Z') {
                $units += 670;
            } else {
                $units += 535;
            }
        }
        return ($units / 1000.0) * $fontSize;
    }

    /**
     * Wrap UTF-8 text into WinAnsi-safe lines fitting $maxWidthPt.
     *
     * @return string[]
     */
    public static function wrapLines(string $text, float $fontSize, float $maxWidthPt): array
    {
        $clean = self::toPdfWinAnsi($text);
        $paragraphs = preg_split('/\r?\n/', trim($clean)) ?: [''];
        $lines = [];
        foreach ($paragraphs as $para) {
            $words = preg_split('/\s+/', trim($para)) ?: [];
            if (!$words) {
                $lines[] = '';
                continue;
            }
            $current = $words[0];
            $count = count($words);
            for ($i = 1; $i < $count; $i++) {
                $candidate = $current . ' ' . $words[$i];
                if (self::estimateTextWidth($candidate, $fontSize) <= $maxWidthPt) {
                    $current = $candidate;
                } else {
                    $lines[] = $current;
                    $current = $words[$i];
                }
            }
            $lines[] = $current;
        }
        return $lines ?: [''];
    }

    public static function toPdfWinAnsi(string $utf8): string
    {
        // Replace common typographic dashes/quotes before iconv
        $utf8 = str_replace(
            ["\xE2\x80\x93", "\xE2\x80\x94", "\xE2\x80\x98", "\xE2\x80\x99", "\xE2\x80\x9C", "\xE2\x80\x9D", "\xE2\x80\xA2", "\xC2\xB7"],
            ['-', '-', "'", "'", '"', '"', '-', '-'],
            $utf8
        );
        if (function_exists('iconv')) {
            $conv = @iconv('UTF-8', 'Windows-1252//TRANSLIT//IGNORE', $utf8);
            if ($conv !== false) {
                return $conv;
            }
        }
        return preg_replace('/[^\x20-\x7E\xA0-\xFF]/', '', $utf8) ?? $utf8;
    }

    public static function pdfString(string $winAnsi): string
    {
        return '(' . strtr($winAnsi, [
            '\\' => '\\\\',
            '(' => '\\(',
            ')' => '\\)',
            "\r" => '\\r',
            "\n" => '\\n',
        ]) . ')';
    }

    /**
     * Count total pages of a PDF file safely.
     */
    public static function countPages(string $pdfPath): int
    {
        $raw = @file_get_contents($pdfPath);
        if ($raw === false || strncmp($raw, '%PDF-', 5) !== 0) {
            throw new InvalidArgumentException('Berkas bukan dokumen PDF yang valid.');
        }
        try {
            $parsed = self::parsePdf($raw);
            return max(1, count($parsed['pages']));
        } catch (Throwable $e) {
            if (preg_match_all('/\/Type\s*\/Page\b(?!s)/', $raw, $m)) {
                return max(1, count($m[0]));
            }
            return 1;
        }
    }

    /**
     * Generate final stamped PDF (bottom-left QR on every page + appended Lampiran Histori Alur Persetujuan page).
     *
     * @param array<int, array<string, mixed>> $historyRows Each: ['jabatan'=>..., 'nama'=>..., 'jenis'=>..., 'tanggal_label'=>...]
     * @param array<string, mixed> $docMeta ['judul'=>..., 'nomor_dokumen'=>..., 'kode_verifikasi'=>..., 'posisi_qr'=>...]
     */
    public static function stampDocument(
        string $masterPdfPath,
        string $outputPdfPath,
        string $verifyUrl,
        array $historyRows,
        array $docMeta = [],
        ?string $logoPath = null
    ): void {
        $raw = @file_get_contents($masterPdfPath);
        if ($raw === false || strncmp($raw, '%PDF-', 5) !== 0) {
            throw new RuntimeException('Berkas PDF master tidak dapat dibaca.');
        }
        if (strpos($raw, '/Encrypt') !== false) {
            throw new InvalidArgumentException('PDF master terproteksi password/enkripsi. Unggah PDF tanpa proteksi agar QR & lampiran dapat dibubuhkan.');
        }

        $parsed = self::parsePdf($raw);
        if (empty($parsed['pages'])) {
            throw new RuntimeException('Struktur halaman PDF master tidak dikenali.');
        }

        $nextId = $parsed['max_obj'] + 1;
        $newObjects = [];
        $alloc = static function (string $body) use (&$nextId, &$newObjects): int {
            $id = $nextId++;
            $newObjects[$id] = $body;
            return $id;
        };
        $setObj = static function (int $id, string $body) use (&$newObjects): void {
            $newObjects[$id] = $body;
        };

        // Standard Type1 PDF fonts (built into every PDF viewer)
        $fontRegId = $alloc('<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>');
        $fontBoldId = $alloc('<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>');
        $fontItalicId = $alloc('<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Oblique /Encoding /WinAnsiEncoding >>');

        // Optional JPEG XObject for Unsoed logo in the center of the Lampiran QR box
        $logoXObjId = null;
        if ($logoPath !== null && is_file($logoPath)) {
            $jpegData = self::makeLogoBadgeJpeg($logoPath, 120);
            if ($jpegData !== null) {
                $logoXObjId = $alloc(
                    '<< /Type /XObject /Subtype /Image /Width ' . $jpegData['w']
                    . ' /Height ' . $jpegData['h']
                    . ' /ColorSpace /DeviceRGB /BitsPerComponent 8 /Filter /DCTDecode /Length ' . strlen($jpegData['bytes']) . " >>\nstream\n"
                    . $jpegData['bytes'] . "\nendstream"
                );
            }
        }

        // Precompute QR matrices: M for compact page corner, H for Lampiran box with logo
        $qrMatrixSmall = MteQrCode::encode($verifyUrl, 'M');
        $qrMatrixLarge = MteQrCode::encode($verifyUrl, $logoXObjId !== null ? 'H' : 'M');

        $posisiQr = (string) ($docMeta['posisi_qr'] ?? 'kiri_bawah');
        $kodeVerif = (string) ($docMeta['kode_verifikasi'] ?? '');

        // Shared tiny 'q\n' stream to isolate original page graphics state
        $qSaveStreamId = $alloc(self::streamObject("q\n"));

        // 1. Stamp QR verification marker at bottom-left of every original page (1..N)
        if ($posisiQr !== 'tanpa_qr_halaman') {
            $totalOrigPages = count($parsed['pages']);
            foreach ($parsed['pages'] as $idx => $pageInfo) {
                $pageObjId = $pageInfo['id'];
                $pageDict = $pageInfo['dict'];
                $box = $pageInfo['media_box']; // [x0, y0, x1, y1]
                $pw = max(200.0, (float) ($box[2] - $box[0]));
                $x0 = (float) $box[0];
                $y0 = (float) $box[1];

                // Compact badge dimensions: fits cleanly inside <= 17mm bottom margin (y = 9pt .. 45pt)
                // Verified against RPS 3-TTD Page 3 lowest table border (53.55 pt) with zero overlap!
                $qrSize = 35.0;
                $qrY = $y0 + 9.5;
                $qrX = ($posisiQr === 'kanan_bawah')
                    ? ($x0 + $pw - 36.0 - $qrSize)
                    : ($x0 + 36.0);

                $overlay = "\nQ\nq\n1 0 0 1 0 0 cm\n0 w 0 J 0 j [] 0 d\n";
                // Subtle pill border around QR + verification label
                $pillW = 228.0;
                $pillH = $qrSize + 3.0;
                $pillX = ($posisiQr === 'kanan_bawah') ? ($qrX - $pillW + $qrSize + 1.5) : ($qrX - 1.5);
                $pillY = $qrY - 1.5;

                $overlay .= sprintf("1 1 1 rg 0.78 0.83 0.90 RG 0.45 w\n%.2f %.2f %.2f %.2f re B\n", $pillX, $pillY, $pillW, $pillH);
                $overlay .= MteQrCode::toPdfCommands($qrMatrixSmall, $qrX, $qrY, $qrSize, 1);

                $txtX = ($posisiQr === 'kanan_bawah') ? ($pillX + 6.0) : ($qrX + $qrSize + 5.5);
                $line1 = 'Dokumen terverifikasi secara elektronik - Prodi MTE Unsoed';
                $line2 = 'Scan QR Code untuk cek alur persetujuan (' . ($kodeVerif !== '' ? $kodeVerif : ('Hal. ' . ($idx + 1) . '/' . $totalOrigPages)) . ')';
                $overlay .= sprintf(
                    "BT\n0.16 0.23 0.33 rg\n/F_MTE_B 6.2 Tf\n%.2f %.2f Td\n%s Tj\n0.32 0.40 0.48 rg\n/F_MTE_I 5.8 Tf\n0 -8.2 Td\n%s Tj\n0 -7.6 Td\n%s Tj\nET\nQ\n",
                    $txtX,
                    $qrY + $qrSize - 9.5,
                    self::pdfString(self::toPdfWinAnsi($line1)),
                    self::pdfString(self::toPdfWinAnsi($line2)),
                    self::pdfString(self::toPdfWinAnsi($verifyUrl))
                );

                $overlayStreamId = $alloc(self::streamObject($overlay));

                // Clickable link annotation over the QR pill
                $annotRect = sprintf('[%.2f %.2f %.2f %.2f]', $pillX, $pillY, $pillX + $pillW, $pillY + $pillH);
                $linkAnnotId = $alloc(
                    '<< /Type /Annot /Subtype /Link /Rect ' . $annotRect
                    . ' /Border [0 0 0] /A << /Type /Action /S /URI /URI ' . self::pdfString(self::toPdfWinAnsi($verifyUrl)) . ' >> >>'
                );

                $updatedPageDict = self::injectPageOverlay(
                    $pageDict,
                    $pageInfo['resources_dict'],
                    $qSaveStreamId,
                    $overlayStreamId,
                    $linkAnnotId,
                    ['F_MTE_B' => $fontBoldId, 'F_MTE_I' => $fontItalicId],
                    $parsed['objects'],
                    $raw
                );
                $setObj($pageObjId, $updatedPageDict);
            }
        }

        // 2. Build appended final page: "Lampiran: Histori alur persetujuan"
        $firstBox = $parsed['pages'][0]['media_box'];
        $pageW = max(400.0, (float) ($firstBox[2] - $firstBox[0]));
        $pageH = max(500.0, (float) ($firstBox[3] - $firstBox[1]));

        $lampiranPagesStreams = self::buildLampiranPageStreams(
            $pageW,
            $pageH,
            $historyRows,
            $docMeta,
            $verifyUrl,
            $qrMatrixLarge,
            $logoXObjId !== null
        );

        $rootPagesId = $parsed['root_pages_id'];
        $rootPagesDict = $parsed['root_pages_dict'];
        $addedPageIds = [];

        foreach ($lampiranPagesStreams as $lampiranData) {
            $streamId = $alloc(self::streamObject($lampiranData['stream']));
            $lampAnnotIds = [];
            if (!empty($lampiranData['qr_rect'])) {
                $r = $lampiranData['qr_rect'];
                $lampAnnotIds[] = $alloc(
                    sprintf(
                        '<< /Type /Annot /Subtype /Link /Rect [%.2f %.2f %.2f %.2f] /Border [0 0 0] /A << /Type /Action /S /URI /URI %s >> >>',
                        $r[0],
                        $r[1],
                        $r[2],
                        $r[3],
                        self::pdfString(self::toPdfWinAnsi($verifyUrl))
                    )
                );
            }
            $xObjPart = $logoXObjId !== null ? (' /XObject << /ImLogo ' . $logoXObjId . ' 0 R >>') : '';
            $annotPart = $lampAnnotIds ? (' /Annots [' . implode(' ', array_map(static function (int $aid): string {
                return $aid . ' 0 R';
            }, $lampAnnotIds)) . ']') : '';

            $newPageId = $alloc(
                sprintf(
                    '<< /Type /Page /Parent %d 0 R /MediaBox [0 0 %.2f %.2f] /Resources << /Font << /F1 %d 0 R /F2 %d 0 R /F3 %d 0 R >>%s >> /Contents %d 0 R%s >>',
                    $rootPagesId,
                    $pageW,
                    $pageH,
                    $fontRegId,
                    $fontBoldId,
                    $fontItalicId,
                    $xObjPart,
                    $streamId,
                    $annotPart
                )
            );
            $addedPageIds[] = $newPageId;
        }

        // Append new Page reference(s) to root /Pages /Kids and increment /Count
        $updatedRootPagesDict = self::appendPagesToRootPages($rootPagesDict, $addedPageIds, count($parsed['pages']));
        $setObj($rootPagesId, $updatedRootPagesDict);

        // 3. Serialize incremental PDF update matching original xref mode (classic xref vs XRef stream)
        $out = $raw;
        if (substr($out, -1) !== "\n" && substr($out, -1) !== "\r") {
            $out .= "\n";
        }

        ksort($newObjects);
        $offsets = [];
        foreach ($newObjects as $objNum => $body) {
            $offsets[$objNum] = strlen($out);
            $out .= $objNum . " 0 obj\n" . $body . "\nendobj\n";
        }

        $totalSize = $nextId;
        if ($parsed['is_xref_stream']) {
            // Write PDF 1.5+ /Type /XRef stream for compatibility with XRef-stream PDFs (e.g. MS Word)
            $xrefObjId = $nextId++;
            $offsets[$xrefObjId] = strlen($out);
            $totalSize = $nextId;

            // Build /Index subsections and binary entries [type(1), offset(4), gen(1)]
            $objNums = array_keys($offsets);
            sort($objNums);
            $indexArr = [];
            $bin = '';
            $i = 0;
            $cnt = count($objNums);
            while ($i < $cnt) {
                $start = $objNums[$i];
                $run = 1;
                while (($i + $run) < $cnt && $objNums[$i + $run] === ($start + $run)) {
                    $run++;
                }
                $indexArr[] = $start . ' ' . $run;
                for ($k = 0; $k < $run; $k++) {
                    $off = $offsets[$start + $k];
                    $bin .= "\x01" . pack('N', $off) . "\x00";
                }
                $i += $run;
            }
            $comp = gzcompress($bin, 6);
            $infoPart = $parsed['info_ref'] !== '' ? (' /Info ' . $parsed['info_ref']) : '';
            $idPart = $parsed['id_array'] !== '' ? (' /ID ' . $parsed['id_array']) : '';
            $xrefStreamObj = $xrefObjId . " 0 obj\n<< /Type /XRef /Size " . $totalSize
                . ' /Root ' . $parsed['root_ref']
                . $infoPart . $idPart
                . ' /Prev ' . $parsed['startxref']
                . ' /W [1 4 1] /Index [' . implode(' ', $indexArr) . ']'
                . ' /Filter /FlateDecode /Length ' . strlen($comp) . " >>\nstream\n"
                . $comp . "\nendstream\nendobj\n";
            $xrefPos = $offsets[$xrefObjId];
            $out .= $xrefStreamObj . "startxref\n" . $xrefPos . "\n%%EOF\n";
        } else {
            // Classic xref subsections + trailer
            $xrefPos = strlen($out);
            $out .= "xref\n";
            $objNums = array_keys($offsets);
            sort($objNums);
            $i = 0;
            $cnt = count($objNums);
            while ($i < $cnt) {
                $start = $objNums[$i];
                $run = 1;
                while (($i + $run) < $cnt && $objNums[$i + $run] === ($start + $run)) {
                    $run++;
                }
                $out .= $start . ' ' . $run . "\n";
                for ($k = 0; $k < $run; $k++) {
                    $out .= sprintf("%010d 00000 n \n", $offsets[$start + $k]);
                }
                $i += $run;
            }
            $infoPart = $parsed['info_ref'] !== '' ? (' /Info ' . $parsed['info_ref']) : '';
            $idPart = $parsed['id_array'] !== '' ? (' /ID ' . $parsed['id_array']) : '';
            $out .= "trailer\n<< /Size " . $totalSize
                . ' /Root ' . $parsed['root_ref']
                . $infoPart . $idPart
                . ' /Prev ' . $parsed['startxref']
                . " >>\nstartxref\n" . $xrefPos . "\n%%EOF\n";
        }

        $dir = dirname($outputPdfPath);
        if (!is_dir($dir) && !mkdir($dir, 0755, true) && !is_dir($dir)) {
            throw new RuntimeException('Folder penyimpanan PDF final tidak dapat dibuat.');
        }
        if (file_put_contents($outputPdfPath, $out, LOCK_EX) === false) {
            throw new RuntimeException('Gagal menulis berkas PDF final.');
        }
    }

    /**
     * Build one or more Lampiran pages matching the reference screenshot ("Lampiran: Histori alur persetujuan").
     *
     * @param array<int, array<string, mixed>> $historyRows
     * @param array<string, mixed> $docMeta
     * @return array<int, array{stream: string, qr_rect: array<int, float>|null}>
     */
    private static function buildLampiranPageStreams(
        float $pageW,
        float $pageH,
        array $historyRows,
        array $docMeta,
        string $verifyUrl,
        array $qrMatrixLarge,
        bool $hasLogoXObj
    ): array {
        $marginX = 42.0;
        $usableW = $pageW - 2 * $marginX;

        // 5 columns matching screenshot: No | Jabatan | Nama | Jenis | Tanggal Disetujui
        $colRatios = [0.060, 0.280, 0.265, 0.160, 0.235];
        $colW = [];
        foreach ($colRatios as $ratio) {
            $colW[] = $usableW * $ratio;
        }
        $colX = [$marginX];
        for ($i = 0; $i < 4; $i++) {
            $colX[$i + 1] = $colX[$i] + $colW[$i];
        }

        // Pre-wrap rows and compute heights
        $preparedRows = [];
        foreach (array_values($historyRows) as $idx => $row) {
            $cells = [
                [(string) ($idx + 1)],
                self::wrapLines((string) ($row['jabatan'] ?? '-'), 9.5, $colW[1] - 12.0),
                self::wrapLines((string) ($row['nama'] ?? '-'), 9.5, $colW[2] - 12.0),
                self::wrapLines((string) ($row['jenis'] ?? 'Tanda Tangan'), 9.5, $colW[3] - 12.0),
                self::wrapLines((string) ($row['tanggal_label'] ?? '-'), 9.5, $colW[4] - 12.0),
            ];
            $maxLines = 1;
            foreach ($cells as $cl) {
                if (count($cl) > $maxLines) {
                    $maxLines = count($cl);
                }
            }
            $rowH = max(28.0, $maxLines * 12.5 + 12.0);
            $preparedRows[] = ['cells' => $cells, 'height' => $rowH];
        }
        if (!$preparedRows) {
            $preparedRows[] = [
                'cells' => [['-'], ['Belum ada persetujuan tercatat'], ['-'], ['-'], ['-']],
                'height' => 28.0,
            ];
        }

        $pages = [];
        $rowIndex = 0;
        $totalRows = count($preparedRows);
        $pageNum = 0;

        while ($rowIndex < $totalRows) {
            $pageNum++;
            $s = "q\n0 0 0 rg 0 0 0 RG 0.85 w\n";
            $curY = $pageH - 54.0;

            // Title: "Lampiran: Histori alur persetujuan"
            $title = $pageNum === 1
                ? 'Lampiran: Histori alur persetujuan'
                : 'Lampiran: Histori alur persetujuan (lanjutan)';
            $s .= sprintf("BT /F2 16 Tf %.2f %.2f Td %s Tj ET\n", $marginX, $curY, self::pdfString(self::toPdfWinAnsi($title)));
            $curY -= 16.0;

            // Document reference subtitle for tamper-evident binding
            $judul = trim((string) ($docMeta['judul'] ?? ''));
            $nomor = trim((string) ($docMeta['nomor_dokumen'] ?? ''));
            $kode = trim((string) ($docMeta['kode_verifikasi'] ?? ''));
            $subParts = [];
            if ($judul !== '') {
                $subParts[] = 'Dokumen: ' . $judul;
            }
            if ($nomor !== '') {
                $subParts[] = 'No: ' . $nomor;
            }
            if ($kode !== '') {
                $subParts[] = 'Kode Verifikasi: ' . $kode;
            }
            if ($subParts) {
                $subLines = self::wrapLines(implode('  |  ', $subParts), 8.5, $usableW);
                $s .= "0.28 0.34 0.41 rg\n";
                foreach ($subLines as $sl) {
                    $s .= sprintf("BT /F1 8.5 Tf %.2f %.2f Td %s Tj ET\n", $marginX, $curY, self::pdfString($sl));
                    $curY -= 11.5;
                }
                $s .= "0 0 0 rg\n";
                $curY -= 6.0;
            } else {
                $curY -= 10.0;
            }

            // Table header row
            $headerH = 26.0;
            $headers = ['No', 'Jabatan', 'Nama', 'Jenis', 'Tanggal Disetujui'];
            $s .= sprintf("0.97 0.98 0.99 rg 0 0 0 RG 0.8 w\n%.2f %.2f %.2f %.2f re B\n0 0 0 rg\n", $marginX, $curY - $headerH, $usableW, $headerH);
            for ($c = 1; $c < 5; $c++) {
                $s .= sprintf("%.2f %.2f m %.2f %.2f l S\n", $colX[$c], $curY, $colX[$c], $curY - $headerH);
            }
            for ($c = 0; $c < 5; $c++) {
                $hw = self::estimateTextWidth($headers[$c], 9.5);
                $hx = $colX[$c] + max(4.0, ($colW[$c] - $hw) / 2.0);
                $hy = $curY - 16.5;
                $s .= sprintf("BT /F2 9.5 Tf %.2f %.2f Td %s Tj ET\n", $hx, $hy, self::pdfString($headers[$c]));
            }
            $curY -= $headerH;

            // Reserve space at bottom for QR verification box (118pt) on the last Lampiran page
            $minBottomY = 172.0;
            while ($rowIndex < $totalRows) {
                $rData = $preparedRows[$rowIndex];
                $rh = $rData['height'];
                if (($curY - $rh) < $minBottomY && $rowIndex > 0) {
                    break;
                }
                $rowBottom = $curY - $rh;
                $s .= sprintf("0 0 0 RG 0.8 w\n%.2f %.2f %.2f %.2f re S\n", $marginX, $rowBottom, $usableW, $rh);
                for ($c = 1; $c < 5; $c++) {
                    $s .= sprintf("%.2f %.2f m %.2f %.2f l S\n", $colX[$c], $curY, $colX[$c], $rowBottom);
                }

                for ($c = 0; $c < 5; $c++) {
                    $lines = $rData['cells'][$c];
                    $lineCount = count($lines);
                    $blockH = $lineCount * 12.0;
                    $startBaselineY = $curY - (($rh - $blockH) / 2.0) - 9.2;
                    foreach ($lines as $li => $lineText) {
                        if ($c === 0) {
                            $lw = self::estimateTextWidth($lineText, 9.5);
                            $tx = $colX[0] + max(3.0, ($colW[0] - $lw) / 2.0);
                        } else {
                            $tx = $colX[$c] + 6.0;
                        }
                        $ty = $startBaselineY - ($li * 12.0);
                        $s .= sprintf("BT /F1 9.5 Tf %.2f %.2f Td %s Tj ET\n", $tx, $ty, self::pdfString($lineText));
                    }
                }

                $curY = $rowBottom;
                $rowIndex++;
            }

            // On the final Lampiran page, draw the bordered QR Code + italic statement box right below the table!
            $qrRect = null;
            if ($rowIndex >= $totalRows) {
                $boxGap = 18.0;
                $boxH = 92.0;
                $boxTop = $curY - $boxGap;
                $boxBottom = $boxTop - $boxH;

                $s .= sprintf("0 0 0 RG 0.85 w\n%.2f %.2f %.2f %.2f re S\n", $marginX, $boxBottom, $usableW, $boxH);

                $qrSize = 76.0;
                $qrX = $marginX + 8.0;
                $qrY = $boxBottom + ($boxH - $qrSize) / 2.0;
                $s .= MteQrCode::toPdfCommands($qrMatrixLarge, $qrX, $qrY, $qrSize, 1);

                if ($hasLogoXObj) {
                    $logoSize = 16.5;
                    $lx = $qrX + ($qrSize - $logoSize) / 2.0;
                    $ly = $qrY + ($qrSize - $logoSize) / 2.0;
                    $s .= sprintf("q 1 1 1 rg %.2f %.2f %.2f %.2f re f Q\n", $lx - 1.4, $ly - 1.4, $logoSize + 2.8, $logoSize + 2.8);
                    $s .= sprintf("q %.2f 0 0 %.2f %.2f %.2f cm /ImLogo Do Q\n", $logoSize, $logoSize, $lx, $ly);
                }

                $txtX = $qrX + $qrSize + 16.0;
                $stmt1 = 'Dokumen ini telah melalui proses approval secara daring sebelum QR Code dibubuhkan.';
                $stmt2 = 'Scan QR Code yang ada di setiap halaman dokumen ini untuk verifikasi.';
                $stmt3 = 'Tautan verifikasi: ' . $verifyUrl;

                $s .= sprintf(
                    "BT\n0 0 0 rg\n/F3 9.8 Tf\n%.2f %.2f Td\n%s Tj\n0 -14.5 Td\n%s Tj\n0.28 0.35 0.44 rg\n/F1 8.0 Tf\n0 -15.5 Td\n%s Tj\nET\n",
                    $txtX,
                    $boxBottom + 60.0,
                    self::pdfString(self::toPdfWinAnsi($stmt1)),
                    self::pdfString(self::toPdfWinAnsi($stmt2)),
                    self::pdfString(self::toPdfWinAnsi($stmt3))
                );

                $qrRect = [$marginX, $boxBottom, $marginX + $usableW, $boxTop];
            }

            $s .= "Q\n";
            $pages[] = ['stream' => $s, 'qr_rect' => $qrRect];
        }

        return $pages;
    }

    private static function streamObject(string $content): string
    {
        $comp = gzcompress($content, 6);
        return '<< /Filter /FlateDecode /Length ' . strlen($comp) . " >>\nstream\n" . $comp . "\nendstream";
    }

    /**
     * Create a square RGB JPEG badge from PNG logo for embedding in PDF XObject.
     *
     * @return array{bytes: string, w: int, h: int}|null
     */
    private static function makeLogoBadgeJpeg(string $logoPath, int $dim = 120): ?array
    {
        if (!function_exists('imagecreatetruecolor')) {
            return null;
        }
        $raw = @file_get_contents($logoPath);
        if ($raw === false) {
            return null;
        }
        $src = @imagecreatefromstring($raw);
        if ($src === false) {
            return null;
        }
        $dst = imagecreatetruecolor($dim, $dim);
        $white = imagecolorallocate($dst, 255, 255, 255);
        imagefilledrectangle($dst, 0, 0, $dim - 1, $dim - 1, $white);
        imagealphablending($dst, true);
        imagecopyresampled($dst, $src, 6, 6, 0, 0, $dim - 12, $dim - 12, imagesx($src), imagesy($src));
        imagedestroy($src);
        ob_start();
        imagejpeg($dst, null, 92);
        $jpeg = (string) ob_get_clean();
        imagedestroy($dst);
        return $jpeg !== '' ? ['bytes' => $jpeg, 'w' => $dim, 'h' => $dim] : null;
    }

    /**
     * Parse PDF cross-reference chain (both classic xref & PDF 1.5+ XRef/ObjStm streams) and page tree.
     *
     * @return array<string, mixed>
     */
    private static function parsePdf(string $raw): array
    {
        $tail = substr($raw, max(0, strlen($raw) - 2048));
        if (!preg_match_all('/startxref\s+(\d+)/', $tail, $sxMatches)) {
            throw new RuntimeException('Penanda startxref tidak ditemukan pada berkas PDF.');
        }
        $startxref = (int) end($sxMatches[1]);

        $xrefChain = [];
        $visited = [];
        $curXref = $startxref;
        $isXrefStream = false;
        $rootRef = '';
        $infoRef = '';
        $idArray = '';
        $maxObj = 0;

        while ($curXref > 0 && !isset($visited[$curXref])) {
            $visited[$curXref] = true;
            $chunk = ltrim(substr($raw, $curXref));
            if (strncmp($chunk, 'xref', 4) === 0) {
                $parsedSec = self::parseClassicXrefAt($raw, $curXref);
                $xrefChain[] = $parsedSec['entries'];
                if ($rootRef === '' && $parsedSec['root_ref'] !== '') {
                    $rootRef = $parsedSec['root_ref'];
                }
                if ($infoRef === '' && $parsedSec['info_ref'] !== '') {
                    $infoRef = $parsedSec['info_ref'];
                }
                if ($idArray === '' && $parsedSec['id_array'] !== '') {
                    $idArray = $parsedSec['id_array'];
                }
                if ($parsedSec['size'] - 1 > $maxObj) {
                    $maxObj = $parsedSec['size'] - 1;
                }
                $curXref = $parsedSec['prev'];
            } else {
                $isXrefStream = true;
                $parsedSec = self::parseXrefStreamAt($raw, $curXref);
                $xrefChain[] = $parsedSec['entries'];
                if ($rootRef === '' && $parsedSec['root_ref'] !== '') {
                    $rootRef = $parsedSec['root_ref'];
                }
                if ($infoRef === '' && $parsedSec['info_ref'] !== '') {
                    $infoRef = $parsedSec['info_ref'];
                }
                if ($idArray === '' && $parsedSec['id_array'] !== '') {
                    $idArray = $parsedSec['id_array'];
                }
                if ($parsedSec['size'] - 1 > $maxObj) {
                    $maxObj = $parsedSec['size'] - 1;
                }
                $curXref = $parsedSec['prev'];
            }
        }

        // Merge oldest -> newest so newer incremental revisions override older ones
        $objects = [];
        for ($i = count($xrefChain) - 1; $i >= 0; $i--) {
            foreach ($xrefChain[$i] as $objNum => $entry) {
                $objects[$objNum] = $entry;
                if ($objNum > $maxObj) {
                    $maxObj = $objNum;
                }
            }
        }

        if ($rootRef === '' || !preg_match('/^(\d+)\s+\d+\s+R$/', trim($rootRef), $rm)) {
            throw new RuntimeException('Objek Root Catalog PDF tidak ditemukan.');
        }
        $rootId = (int) $rm[1];
        $catalogDict = self::readObjectDict($raw, $objects, $rootId);
        if (!preg_match('/\/Pages\s+(\d+)\s+\d+\s+R/', $catalogDict, $pm)) {
            throw new RuntimeException('Pohon halaman (/Pages) PDF tidak ditemukan.');
        }
        $rootPagesId = (int) $pm[1];
        $rootPagesDict = self::readObjectDict($raw, $objects, $rootPagesId);

        $pages = [];
        self::collectPages($raw, $objects, $rootPagesId, [0.0, 0.0, 612.0, 792.0], '', $pages);

        return [
            'startxref' => $startxref,
            'is_xref_stream' => $isXrefStream,
            'root_ref' => trim($rootRef),
            'info_ref' => trim($infoRef),
            'id_array' => trim($idArray),
            'max_obj' => $maxObj,
            'objects' => $objects,
            'root_pages_id' => $rootPagesId,
            'root_pages_dict' => $rootPagesDict,
            'pages' => $pages,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private static function parseClassicXrefAt(string $raw, int $pos): array
    {
        $trailerPos = strpos($raw, 'trailer', $pos);
        if ($trailerPos === false) {
            throw new RuntimeException('Bagian trailer PDF tidak ditemukan.');
        }
        $xrefText = substr($raw, $pos, $trailerPos - $pos);
        $lines = preg_split('/\r\n|\r|\n/', trim($xrefText)) ?: [];
        array_shift($lines); // 'xref'

        $entries = [];
        $curObj = 0;
        foreach ($lines as $line) {
            $line = trim($line);
            if ($line === '') {
                continue;
            }
            if (preg_match('/^(\d+)\s+(\d+)$/', $line, $m)) {
                $curObj = (int) $m[1];
            } elseif (preg_match('/^(\d{10})\s+(\d{5})\s+([nf])$/', $line, $m)) {
                if ($m[3] === 'n' && (int) $m[1] > 0) {
                    $entries[$curObj] = ['type' => 1, 'offset' => (int) $m[1], 'gen' => (int) $m[2]];
                }
                $curObj++;
            }
        }

        $afterTrailer = substr($raw, $trailerPos + 7, 4096);
        $dict = self::extractFirstDict($afterTrailer);

        return [
            'entries' => $entries,
            'size' => preg_match('/\/Size\s+(\d+)/', $dict, $sm) ? (int) $sm[1] : 0,
            'prev' => preg_match('/\/Prev\s+(\d+)/', $dict, $pm) ? (int) $pm[1] : 0,
            'root_ref' => preg_match('/\/Root\s+(\d+\s+\d+\s+R)/', $dict, $rm) ? $rm[1] : '',
            'info_ref' => preg_match('/\/Info\s+(\d+\s+\d+\s+R)/', $dict, $im) ? $im[1] : '',
            'id_array' => preg_match('/\/ID\s*(\[\s*<[^>]*>\s*<[^>]*>\s*\])/', $dict, $idm) ? $idm[1] : '',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private static function parseXrefStreamAt(string $raw, int $pos): array
    {
        $obj = self::readDirectObjectAt($raw, $pos);
        $dict = $obj['dict'];
        $stream = self::decodeFlateStream($dict, $obj['stream']);

        if (!preg_match('/\/W\s*\[\s*(\d+)\s+(\d+)\s+(\d+)\s*\]/', $dict, $wm)) {
            throw new RuntimeException('Format /W pada XRef stream tidak dikenali.');
        }
        $w1 = (int) $wm[1];
        $w2 = (int) $wm[2];
        $w3 = (int) $wm[3];
        $stride = $w1 + $w2 + $w3;
        $size = preg_match('/\/Size\s+(\d+)/', $dict, $sm) ? (int) $sm[1] : 0;

        $ranges = [[0, $size]];
        if (preg_match('/\/Index\s*\[([^\]]+)\]/', $dict, $im)) {
            $nums = preg_split('/\s+/', trim($im[1])) ?: [];
            $ranges = [];
            for ($i = 0; $i + 1 < count($nums); $i += 2) {
                $ranges[] = [(int) $nums[$i], (int) $nums[$i + 1]];
            }
        }

        $entries = [];
        $ptr = 0;
        $sLen = strlen($stream);
        foreach ($ranges as $rg) {
            [$first, $count] = $rg;
            for ($k = 0; $k < $count; $k++) {
                if ($ptr + $stride > $sLen) {
                    break;
                }
                $type = $w1 > 0 ? self::readBigEndian($stream, $ptr, $w1) : 1;
                $f2 = $w2 > 0 ? self::readBigEndian($stream, $ptr + $w1, $w2) : 0;
                $f3 = $w3 > 0 ? self::readBigEndian($stream, $ptr + $w1 + $w2, $w3) : 0;
                $ptr += $stride;
                $objNum = $first + $k;
                if ($type === 1 && $f2 > 0) {
                    $entries[$objNum] = ['type' => 1, 'offset' => $f2, 'gen' => $f3];
                } elseif ($type === 2 && $f2 > 0) {
                    $entries[$objNum] = ['type' => 2, 'objstm' => $f2, 'index' => $f3];
                }
            }
        }

        return [
            'entries' => $entries,
            'size' => $size,
            'prev' => preg_match('/\/Prev\s+(\d+)/', $dict, $pm) ? (int) $pm[1] : 0,
            'root_ref' => preg_match('/\/Root\s+(\d+\s+\d+\s+R)/', $dict, $rm) ? $rm[1] : '',
            'info_ref' => preg_match('/\/Info\s+(\d+\s+\d+\s+R)/', $dict, $im2) ? $im2[1] : '',
            'id_array' => preg_match('/\/ID\s*(\[\s*<[^>]*>\s*<[^>]*>\s*\])/', $dict, $idm) ? $idm[1] : '',
        ];
    }

    private static function readBigEndian(string $bytes, int $offset, int $len): int
    {
        $val = 0;
        for ($i = 0; $i < $len; $i++) {
            $val = ($val << 8) | ord($bytes[$offset + $i]);
        }
        return $val;
    }

    private static function decodeFlateStream(string $dict, string $data): string
    {
        if (strpos($dict, '/FlateDecode') !== false) {
            $dec = @gzuncompress($data);
            if ($dec === false) {
                $dec = @gzinflate(substr($data, 2));
            }
            if ($dec === false) {
                throw new RuntimeException('Gagal mendekode kompresi stream PDF.');
            }
            $data = $dec;
        }
        // Apply PNG predictor if /Predictor >= 10
        if (preg_match('/\/Predictor\s+(\d+)/', $dict, $pm) && (int) $pm[1] >= 10) {
            $cols = preg_match('/\/Columns\s+(\d+)/', $dict, $cm) ? (int) $cm[1] : 1;
            $rowSize = $cols + 1;
            $out = '';
            $prevRow = str_repeat("\x00", $cols);
            $total = strlen($data);
            for ($pos = 0; $pos + $rowSize <= $total; $pos += $rowSize) {
                $filter = ord($data[$pos]);
                $curRow = substr($data, $pos + 1, $cols);
                if ($filter === 2) { // PNG Up
                    for ($c = 0; $c < $cols; $c++) {
                        $curRow[$c] = chr((ord($curRow[$c]) + ord($prevRow[$c])) & 0xFF);
                    }
                } elseif ($filter === 1) { // PNG Sub
                    for ($c = 1; $c < $cols; $c++) {
                        $curRow[$c] = chr((ord($curRow[$c]) + ord($curRow[$c - 1])) & 0xFF);
                    }
                }
                $out .= $curRow;
                $prevRow = $curRow;
            }
            $data = $out;
        }
        return $data;
    }

    /**
     * @param array<int, array<string, mixed>>|null $objects
     * @return array{dict: string, stream: string}
     */
    private static function readDirectObjectAt(string $raw, int $offset, ?array $objects = null): array
    {
        if (!preg_match('/\d+\s+\d+\s+obj\b/A', $raw, $m, 0, $offset)) {
            $sub = substr($raw, $offset, 64);
            if (!preg_match('/\d+\s+\d+\s+obj\b/', $sub, $m2, PREG_OFFSET_CAPTURE)) {
                throw new RuntimeException('Header objek PDF tidak ditemukan pada offset ' . $offset);
            }
            $bodyPos = $offset + $m2[0][1] + strlen($m2[0][0]);
        } else {
            $bodyPos = $offset + strlen($m[0]);
        }
        $dict = self::extractFirstDict(substr($raw, $bodyPos, 65536), $dictEndRel);
        $stream = '';
        $afterDict = ltrim(substr($raw, $bodyPos + $dictEndRel, 32));
        if (strncmp($afterDict, 'stream', 6) === 0) {
            $streamKeywordPos = strpos($raw, 'stream', $bodyPos + $dictEndRel);
            if ($streamKeywordPos !== false) {
                $sStart = $streamKeywordPos + 6;
                if (isset($raw[$sStart]) && $raw[$sStart] === "\r") {
                    $sStart++;
                }
                if (isset($raw[$sStart]) && $raw[$sStart] === "\n") {
                    $sStart++;
                }
                $len = 0;
                if (preg_match('/\/Length\s+(\d++)\s+\d++\s+R\b/', $dict, $lmRef)) {
                    $lenObjId = (int) $lmRef[1];
                    if ($objects !== null && isset($objects[$lenObjId]) && $objects[$lenObjId]['type'] === 1) {
                        $lenChunk = substr($raw, (int) $objects[$lenObjId]['offset'], 128);
                        if (preg_match('/\d+\s+\d+\s+obj\s+(\d++)\s+endobj/', $lenChunk, $valM)) {
                            $len = (int) $valM[1];
                        }
                    }
                } elseif (preg_match('/\/Length\s+(\d++)\b(?!\s+\d+\s+R)/', $dict, $lm)) {
                    $len = (int) $lm[1];
                }
                if ($len > 0) {
                    $stream = substr($raw, $sStart, $len);
                } else {
                    $sEnd = strpos($raw, 'endstream', $sStart);
                    if ($sEnd !== false) {
                        $stream = rtrim(substr($raw, $sStart, $sEnd - $sStart), "\r\n");
                    }
                }
            }
        }
        return ['dict' => $dict, 'stream' => $stream];
    }

    /**
     * @param array<int, array<string, mixed>> $objects
     */
    private static function readObjectDict(string $raw, array $objects, int $objId): string
    {
        static $objStmCache = [];
        if (!isset($objects[$objId])) {
            throw new RuntimeException('Objek PDF #' . $objId . ' tidak ditemukan.');
        }
        $entry = $objects[$objId];
        if ($entry['type'] === 1) {
            $direct = self::readDirectObjectAt($raw, $entry['offset'], $objects);
            return $direct['dict'];
        }
        // Type 2: compressed inside /ObjStm
        $stmId = (int) $entry['objstm'];
        $cacheKey = md5($raw) . ':' . $stmId;
        if (!isset($objStmCache[$cacheKey])) {
            if (!isset($objects[$stmId]) || $objects[$stmId]['type'] !== 1) {
                throw new RuntimeException('ObjStm #' . $stmId . ' tidak ditemukan.');
            }
            $stmObj = self::readDirectObjectAt($raw, $objects[$stmId]['offset'], $objects);
            $dec = self::decodeFlateStream($stmObj['dict'], $stmObj['stream']);
            $n = preg_match('/\/N\s+(\d+)/', $stmObj['dict'], $nm) ? (int) $nm[1] : 0;
            $first = preg_match('/\/First\s+(\d+)/', $stmObj['dict'], $fm) ? (int) $fm[1] : 0;
            $headerNums = preg_split('/\s+/', trim(substr($dec, 0, $first))) ?: [];
            $parsedMap = [];
            for ($i = 0; $i < $n; $i++) {
                $oid = (int) ($headerNums[$i * 2] ?? 0);
                $relOff = (int) ($headerNums[$i * 2 + 1] ?? 0);
                $nextRelOff = ($i + 1 < $n) ? (int) ($headerNums[($i + 1) * 2 + 1] ?? strlen($dec) - $first) : (strlen($dec) - $first);
                $parsedMap[$i] = trim(substr($dec, $first + $relOff, $nextRelOff - $relOff));
                $parsedMap['id_' . $oid] = $parsedMap[$i];
            }
            $objStmCache[$cacheKey] = $parsedMap;
        }
        $idx = (int) $entry['index'];
        return $objStmCache[$cacheKey][$idx] ?? ($objStmCache[$cacheKey]['id_' . $objId] ?? '');
    }

    private static function extractFirstDict(string $s, ?int &$endPos = null): string
    {
        $start = strpos($s, '<<');
        if ($start === false) {
            $endPos = 0;
            return '';
        }
        $len = strlen($s);
        $depth = 0;
        $inStr = false;
        for ($i = $start; $i < $len; $i++) {
            $ch = $s[$i];
            if ($inStr) {
                if ($ch === '\\') {
                    $i++;
                } elseif ($ch === ')') {
                    $inStr = false;
                }
                continue;
            }
            if ($ch === '(') {
                $inStr = true;
            } elseif ($ch === '<' && ($i + 1 < $len) && $s[$i + 1] === '<') {
                $depth++;
                $i++;
            } elseif ($ch === '>' && ($i + 1 < $len) && $s[$i + 1] === '>') {
                $depth--;
                $i++;
                if ($depth === 0) {
                    $endPos = $i + 1;
                    return substr($s, $start, $endPos - $start);
                }
            }
        }
        $endPos = $len;
        return substr($s, $start);
    }

    private static function extractBalancedBracket(string $s, int $openPos): ?array
    {
        $len = strlen($s);
        $openChar = $s[$openPos];
        $closeChar = $openChar === '[' ? ']' : '>';
        $depth = 0;
        $inStr = false;
        for ($i = $openPos; $i < $len; $i++) {
            $ch = $s[$i];
            if ($inStr) {
                if ($ch === '\\') {
                    $i++;
                } elseif ($ch === ')') {
                    $inStr = false;
                }
                continue;
            }
            if ($ch === '(') {
                $inStr = true;
            } elseif ($openChar === '<') {
                if ($ch === '<' && ($i + 1 < $len) && $s[$i + 1] === '<') {
                    $depth++;
                    $i++;
                } elseif ($ch === '>' && ($i + 1 < $len) && $s[$i + 1] === '>') {
                    $depth--;
                    $i++;
                    if ($depth === 0) {
                        return [$openPos, $i + 1, substr($s, $openPos, $i + 1 - $openPos)];
                    }
                }
            } else {
                if ($ch === '[') {
                    $depth++;
                } elseif ($ch === $closeChar) {
                    $depth--;
                    if ($depth === 0) {
                        return [$openPos, $i + 1, substr($s, $openPos, $i + 1 - $openPos)];
                    }
                }
            }
        }
        return null;
    }

    /**
     * Find top-level key `/Key` inside a PDF dictionary `<< ... >>` (ignoring nested `<< ... >>`).
     *
     * @return array{key_pos: int, val_pos: int, val_end: int, val: string}|null
     */
    private static function findTopLevelEntry(string $dict, string $key): ?array
    {
        $len = strlen($dict);
        $depth = 0;
        $bracketDepth = 0;
        $inStr = false;
        $kLen = strlen($key);

        for ($i = 0; $i < $len; $i++) {
            $ch = $dict[$i];
            if ($inStr) {
                if ($ch === '\\') {
                    $i++;
                } elseif ($ch === ')') {
                    $inStr = false;
                }
                continue;
            }
            if ($ch === '(') {
                $inStr = true;
                continue;
            }
            if ($ch === '<' && ($i + 1 < $len) && $dict[$i + 1] === '<') {
                $depth++;
                $i++;
                continue;
            }
            if ($ch === '>' && ($i + 1 < $len) && $dict[$i + 1] === '>') {
                $depth--;
                $i++;
                continue;
            }
            if ($ch === '[') {
                $bracketDepth++;
                continue;
            }
            if ($ch === ']') {
                $bracketDepth--;
                continue;
            }
            if ($depth === 1 && $bracketDepth === 0 && $ch === '/' && substr($dict, $i, $kLen) === $key) {
                $nextChar = $dict[$i + $kLen] ?? '';
                if ($nextChar !== '' && preg_match('/[A-Za-z0-9_]/', $nextChar)) {
                    continue;
                }
                $vp = $i + $kLen;
                while ($vp < $len && ctype_space($dict[$vp])) {
                    $vp++;
                }
                if ($vp >= $len) {
                    return null;
                }
                if ($dict[$vp] === '<' && ($vp + 1 < $len) && $dict[$vp + 1] === '<') {
                    $b = self::extractBalancedBracket($dict, $vp);
                    if ($b) {
                        return ['key_pos' => $i, 'val_pos' => $vp, 'val_end' => $b[1], 'val' => $b[2]];
                    }
                } elseif ($dict[$vp] === '[') {
                    $b = self::extractBalancedBracket($dict, $vp);
                    if ($b) {
                        return ['key_pos' => $i, 'val_pos' => $vp, 'val_end' => $b[1], 'val' => $b[2]];
                    }
                } else {
                    // Indirect ref `12 0 R`, name `/Foo`, or number
                    if (preg_match('/^(\d+\s+\d+\s+R|\/[^\s\/<>\[\]()]+|[^\s\/<>\[\]()]+)/', substr($dict, $vp), $vm)) {
                        return [
                            'key_pos' => $i,
                            'val_pos' => $vp,
                            'val_end' => $vp + strlen($vm[1]),
                            'val' => $vm[1],
                        ];
                    }
                }
            }
        }
        return null;
    }

    private static function setTopLevelEntry(string $dict, string $key, string $newValue): string
    {
        $found = self::findTopLevelEntry($dict, $key);
        if ($found !== null) {
            return substr($dict, 0, $found['key_pos']) . $key . ' ' . $newValue . substr($dict, $found['val_end']);
        }
        $closePos = strrpos($dict, '>>');
        if ($closePos === false) {
            return $dict;
        }
        return substr($dict, 0, $closePos) . ' ' . $key . ' ' . $newValue . ' >>';
    }

    /**
     * Traverse `/Pages` tree in order, resolving inherited `/MediaBox` and `/Resources`.
     *
     * @param array<int, array<string, mixed>> $objects
     * @param float[] $inheritedBox
     * @param array<int, array<string, mixed>> $outPages
     */
    private static function collectPages(
        string $raw,
        array $objects,
        int $nodeId,
        array $inheritedBox,
        string $inheritedResDict,
        array &$outPages
    ): void {
        $dict = self::readObjectDict($raw, $objects, $nodeId);
        $box = $inheritedBox;
        $mbEntry = self::findTopLevelEntry($dict, '/MediaBox');
        if ($mbEntry !== null) {
            $mbVal = $mbEntry['val'];
            if (preg_match('/^(\d+)\s+\d+\s+R$/', trim($mbVal), $rm)) {
                $mbVal = self::readObjectDict($raw, $objects, (int) $rm[1]);
            }
            if (preg_match('/\[\s*([-\d.]+)\s+([-\d.]+)\s+([-\d.]+)\s+([-\d.]+)\s*\]/', $mbVal, $bm)) {
                $box = [(float) $bm[1], (float) $bm[2], (float) $bm[3], (float) $bm[4]];
            }
        }

        $resDict = $inheritedResDict;
        $resEntry = self::findTopLevelEntry($dict, '/Resources');
        if ($resEntry !== null) {
            $rv = trim($resEntry['val']);
            if (preg_match('/^(\d+)\s+\d+\s+R$/', $rv, $rm)) {
                $resDict = self::readObjectDict($raw, $objects, (int) $rm[1]);
            } else {
                $resDict = $rv;
            }
        }

        $typeEntry = self::findTopLevelEntry($dict, '/Type');
        $isPagesNode = ($typeEntry !== null && trim($typeEntry['val']) === '/Pages') || self::findTopLevelEntry($dict, '/Kids') !== null;

        if ($isPagesNode) {
            $kidsEntry = self::findTopLevelEntry($dict, '/Kids');
            if ($kidsEntry !== null) {
                $kidsVal = trim($kidsEntry['val']);
                if (preg_match('/^(\d+)\s+\d+\s+R$/', $kidsVal, $rm)) {
                    $kidsVal = self::readObjectDict($raw, $objects, (int) $rm[1]);
                }
                if (preg_match_all('/(\d+)\s+\d+\s+R/', $kidsVal, $km)) {
                    foreach ($km[1] as $childId) {
                        self::collectPages($raw, $objects, (int) $childId, $box, $resDict, $outPages);
                    }
                }
            }
        } else {
            $outPages[] = [
                'id' => $nodeId,
                'dict' => $dict,
                'media_box' => $box,
                'resources_dict' => $resDict !== '' ? $resDict : '<< >>',
            ];
        }
    }

    /**
     * Inject overlay stream, safe `q` wrapper, font entries, and clickable link annotation into an existing Page dict.
     *
     * @param array<string, int> $fontMap
     * @param array<int, array<string, mixed>> $objects
     */
    private static function injectPageOverlay(
        string $pageDict,
        string $resolvedResDict,
        int $qSaveStreamId,
        int $overlayStreamId,
        int $linkAnnotId,
        array $fontMap,
        array $objects,
        string $raw
    ): string {
        // 1. Wrap /Contents
        $contentsEntry = self::findTopLevelEntry($pageDict, '/Contents');
        $existingRefs = [];
        if ($contentsEntry !== null) {
            $cv = trim($contentsEntry['val']);
            if ($cv !== '' && $cv[0] !== '[') {
                // Could be indirect ref to a stream OR indirect ref to an array of streams!
                if (preg_match('/^(\d+)\s+\d+\s+R$/', $cv, $rm)) {
                    $refId = (int) $rm[1];
                    if (isset($objects[$refId]) && $objects[$refId]['type'] === 1) {
                        $sub = ltrim(substr($raw, $objects[$refId]['offset'], 128));
                        if (preg_match('/^\d+\s+\d+\s+obj\s*(\[[^\]]*\])/s', $sub, $am)) {
                            if (preg_match_all('/\d+\s+\d+\s+R/', $am[1], $allR)) {
                                $existingRefs = $allR[0];
                            }
                        }
                    }
                    if (!$existingRefs) {
                        $existingRefs = [$cv];
                    }
                }
            } elseif (preg_match_all('/\d+\s+\d+\s+R/', $cv, $allR)) {
                $existingRefs = $allR[0];
            }
        }
        $newContentsArr = '[' . $qSaveStreamId . ' 0 R ' . implode(' ', $existingRefs) . ' ' . $overlayStreamId . ' 0 R]';
        $pageDict = self::setTopLevelEntry($pageDict, '/Contents', $newContentsArr);

        // 2. Clone /Resources inline and add our font entries without altering shared resource objects
        $resDict = trim($resolvedResDict) !== '' ? $resolvedResDict : '<< >>';
        $fontEntry = self::findTopLevelEntry($resDict, '/Font');
        $fontPairs = '';
        foreach ($fontMap as $alias => $fid) {
            $fontPairs .= ' /' . $alias . ' ' . $fid . ' 0 R';
        }
        if ($fontEntry !== null) {
            $fVal = trim($fontEntry['val']);
            if (preg_match('/^(\d+)\s+\d+\s+R$/', $fVal, $rm)) {
                $fVal = self::readObjectDict($raw, $objects, (int) $rm[1]);
            }
            $newFontDict = self::setTopLevelEntry($fVal !== '' ? $fVal : '<< >>', '/' . key($fontMap), current($fontMap) . ' 0 R');
            foreach ($fontMap as $alias => $fid) {
                $newFontDict = self::setTopLevelEntry($newFontDict, '/' . $alias, $fid . ' 0 R');
            }
            $resDict = self::setTopLevelEntry($resDict, '/Font', $newFontDict);
        } else {
            $resDict = self::setTopLevelEntry($resDict, '/Font', '<<' . $fontPairs . ' >>');
        }
        $pageDict = self::setTopLevelEntry($pageDict, '/Resources', $resDict);

        // 3. Append clickable QR link annotation to /Annots
        $annotsEntry = self::findTopLevelEntry($pageDict, '/Annots');
        $annotRefs = [];
        if ($annotsEntry !== null) {
            $av = trim($annotsEntry['val']);
            if (preg_match('/^(\d+)\s+\d+\s+R$/', $av, $rm)) {
                $av = self::readObjectDict($raw, $objects, (int) $rm[1]);
            }
            if (preg_match_all('/\d+\s+\d+\s+R/', $av, $am)) {
                $annotRefs = $am[0];
            }
        }
        $annotRefs[] = $linkAnnotId . ' 0 R';
        $pageDict = self::setTopLevelEntry($pageDict, '/Annots', '[' . implode(' ', $annotRefs) . ']');

        return $pageDict;
    }

    /**
     * Append new Page object IDs to root `/Pages` `/Kids` and update `/Count`.
     *
     * @param int[] $addedPageIds
     */
    private static function appendPagesToRootPages(string $rootPagesDict, array $addedPageIds, int $origCount): string
    {
        $kidsEntry = self::findTopLevelEntry($rootPagesDict, '/Kids');
        $existingKids = [];
        if ($kidsEntry !== null && preg_match_all('/\d+\s+\d+\s+R/', $kidsEntry['val'], $km)) {
            $existingKids = $km[0];
        }
        foreach ($addedPageIds as $pid) {
            $existingKids[] = $pid . ' 0 R';
        }
        $newCount = $origCount + count($addedPageIds);
        $rootPagesDict = self::setTopLevelEntry($rootPagesDict, '/Kids', '[' . implode(' ', $existingKids) . ']');
        $rootPagesDict = self::setTopLevelEntry($rootPagesDict, '/Count', (string) $newCount);
        return $rootPagesDict;
    }
}
