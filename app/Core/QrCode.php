<?php
declare(strict_types=1);

namespace App\Core;

/**
 * Pure-PHP ISO/IEC 18004 QR Code Generator (Byte Mode, Error Correction Level M).
 * Generates self-contained SVG / data-URI QR codes locally without external API calls,
 * keeping TOTP 2FA secrets strictly on the origin server.
 */
class QrCode {
    /**
     * Error Correction Level M specs for QR versions 1..20:
     * [totalDataCodewords, ecCodewordsPerBlock, group1Blocks, group1DataLen, group2Blocks]
     * (group2DataLen is always group1DataLen + 1).
     *
     * @var array<int, array{0:int, 1:int, 2:int, 3:int, 4:int}>
     */
    private const EC_LEVEL_M = [
        1  => [16,  10, 1,  16, 0],
        2  => [28,  16, 1,  28, 0],
        3  => [44,  26, 1,  44, 0],
        4  => [64,  18, 2,  32, 0],
        5  => [86,  24, 2,  43, 0],
        6  => [108, 16, 4,  27, 0],
        7  => [124, 18, 4,  31, 0],
        8  => [154, 22, 2,  38, 2],
        9  => [182, 22, 3,  36, 2],
        10 => [216, 26, 4,  43, 1],
        11 => [254, 30, 1,  50, 4],
        12 => [290, 22, 6,  36, 2],
        13 => [334, 22, 8,  37, 1],
        14 => [365, 24, 4,  40, 5],
        15 => [415, 24, 5,  41, 5],
        16 => [453, 28, 7,  45, 3],
        17 => [507, 28, 10, 46, 1],
        18 => [563, 26, 9,  43, 4],
        19 => [627, 26, 3,  44, 11],
        20 => [669, 26, 3,  41, 13],
    ];

    /**
     * ISO/IEC 18004 Table E.1 Alignment Pattern center coordinates for versions 1..20.
     *
     * @var array<int, list<int>>
     */
    private const ALIGNMENT_PATTERNS = [
        1  => [],
        2  => [6, 18],
        3  => [6, 22],
        4  => [6, 26],
        5  => [6, 30],
        6  => [6, 34],
        7  => [6, 22, 38],
        8  => [6, 24, 42],
        9  => [6, 26, 46],
        10 => [6, 28, 50],
        11 => [6, 30, 54],
        12 => [6, 32, 58],
        13 => [6, 34, 62],
        14 => [6, 26, 46, 66],
        15 => [6, 26, 48, 70],
        16 => [6, 26, 50, 74],
        17 => [6, 30, 54, 78],
        18 => [6, 30, 56, 82],
        19 => [6, 30, 58, 86],
        20 => [6, 34, 62, 90],
    ];

    /** @var list<int> */
    private static array $gfExp = [];

    /** @var list<int> */
    private static array $gfLog = [];

    /**
     * Render a crisp monochrome SVG QR code for the given payload string.
     */
    public static function svg(string $payload, int $size = 188, int $quietZone = 4): string {
        $matrix = self::encodeMatrix($payload);
        $dim = count($matrix);
        $total = $dim + ($quietZone * 2);

        $pathParts = [];
        for ($y = 0; $y < $dim; $y++) {
            $x = 0;
            while ($x < $dim) {
                if (!$matrix[$y][$x]) {
                    $x++;
                    continue;
                }
                $run = 1;
                while ($x + $run < $dim && $matrix[$y][$x + $run]) {
                    $run++;
                }
                $px = $x + $quietZone;
                $py = $y + $quietZone;
                $pathParts[] = "M{$px} {$py}h{$run}v1h-{$run}z";
                $x += $run;
            }
        }

        $d = implode('', $pathParts);
        return '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 ' . $total . ' ' . $total
            . '" width="' . $size . '" height="' . $size
            . '" shape-rendering="crispEdges" role="img" aria-label="2FA QR Code">'
            . '<rect width="100%" height="100%" fill="#ffffff"/>'
            . '<path d="' . $d . '" fill="#0f172a"/>'
            . '</svg>';
    }

    /**
     * Render the QR code as a base64-encoded SVG data URI for CSP-safe <img> rendering.
     */
    public static function svgDataUri(string $payload, int $size = 188, int $quietZone = 4): string {
        return 'data:image/svg+xml;base64,' . base64_encode(self::svg($payload, $size, $quietZone));
    }

    /**
     * Encode UTF-8/ASCII payload bytes into the lowest-penalty masked QR boolean matrix.
     *
     * @return array<int, array<int, bool>>
     */
    public static function encodeMatrix(string $payload): array {
        $bytes = array_values(unpack('C*', $payload) ?: []);
        $byteLen = count($bytes);
        $version = self::selectVersion($byteLen);
        $spec = self::EC_LEVEL_M[$version];

        $codewords = self::buildFinalCodewords($bytes, $version, $spec);
        $size = 17 + (4 * $version);

        $base = array_fill(0, $size, array_fill(0, $size, false));
        $isFunc = array_fill(0, $size, array_fill(0, $size, false));

        self::drawFunctionPatterns($base, $isFunc, $version, $size);
        self::placeCodewords($base, $isFunc, $codewords, $size);

        $bestScore = PHP_INT_MAX;
        $bestGrid = $base;

        for ($mask = 0; $mask < 8; $mask++) {
            $candidate = self::applyMask($base, $isFunc, $mask, $size);
            self::drawFormatBits($candidate, $mask, $size);
            if ($version >= 7) {
                self::drawVersionBits($candidate, $version, $size);
            }
            $score = self::computePenalty($candidate, $size);
            if ($score < $bestScore) {
                $bestScore = $score;
                $bestGrid = $candidate;
            }
        }

        return $bestGrid;
    }

    /**
     * Pick the minimum QR version (1..20) whose EC Level M Byte capacity fits $byteLen.
     */
    private static function selectVersion(int $byteLen): int {
        for ($v = 1; $v <= 20; $v++) {
            $capBytes = self::EC_LEVEL_M[$v][0];
            $headerBits = ($v <= 9) ? 12 : 20; // 4-bit mode + 8/16-bit byte count
            $availableBytes = intdiv(($capBytes * 8) - $headerBits, 8);
            if ($byteLen <= $availableBytes) {
                return $v;
            }
        }
        throw new \InvalidArgumentException('QR payload exceeds maximum Byte capacity (version 20, level M).');
    }

    /**
     * Encode byte stream, pad to capacity, split into RS blocks, compute EC, and interleave.
     *
     * @param list<int> $bytes
     * @param array{0:int, 1:int, 2:int, 3:int, 4:int} $spec
     * @return list<int>
     */
    private static function buildFinalCodewords(array $bytes, int $version, array $spec): array {
        [$dataCap, $ecLen, $g1Blocks, $g1DataLen, $g2Blocks] = $spec;

        $bits = [];
        $pushBits = static function (int $val, int $len) use (&$bits): void {
            for ($i = $len - 1; $i >= 0; $i--) {
                $bits[] = ($val >> $i) & 1;
            }
        };

        $pushBits(0b0100, 4); // Byte mode indicator
        $pushBits(count($bytes), ($version <= 9) ? 8 : 16);
        foreach ($bytes as $b) {
            $pushBits($b, 8);
        }

        $capBits = $dataCap * 8;
        $termLen = min(4, $capBits - count($bits));
        for ($i = 0; $i < $termLen; $i++) {
            $bits[] = 0;
        }
        while (count($bits) % 8 !== 0) {
            $bits[] = 0;
        }

        $dataBytes = [];
        for ($i = 0, $n = count($bits); $i < $n; $i += 8) {
            $val = 0;
            for ($j = 0; $j < 8; $j++) {
                $val = ($val << 1) | $bits[$i + $j];
            }
            $dataBytes[] = $val;
        }

        $padCycle = [0xEC, 0x11];
        $padIdx = 0;
        while (count($dataBytes) < $dataCap) {
            $dataBytes[] = $padCycle[$padIdx];
            $padIdx ^= 1;
        }

        $rsGen = self::rsGenerator($ecLen);
        $blocksData = [];
        $blocksEc = [];
        $offset = 0;
        $totalBlocks = $g1Blocks + $g2Blocks;

        for ($b = 0; $b < $totalBlocks; $b++) {
            $len = ($b < $g1Blocks) ? $g1DataLen : ($g1DataLen + 1);
            $chunk = array_slice($dataBytes, $offset, $len);
            $offset += $len;
            $blocksData[] = $chunk;
            $blocksEc[] = self::rsRemainder($chunk, $rsGen);
        }

        $result = [];
        $maxDataLen = $g1DataLen + ($g2Blocks > 0 ? 1 : 0);
        for ($i = 0; $i < $maxDataLen; $i++) {
            for ($b = 0; $b < $totalBlocks; $b++) {
                if (isset($blocksData[$b][$i])) {
                    $result[] = $blocksData[$b][$i];
                }
            }
        }
        for ($i = 0; $i < $ecLen; $i++) {
            for ($b = 0; $b < $totalBlocks; $b++) {
                $result[] = $blocksEc[$b][$i];
            }
        }

        return $result;
    }

    /**
     * Draw finder patterns, separators, timing patterns, alignment patterns, dark module,
     * and reserve format/version info strips.
     *
     * @param array<int, array<int, bool>> $grid
     * @param array<int, array<int, bool>> $isFunc
     */
    private static function drawFunctionPatterns(array &$grid, array &$isFunc, int $version, int $size): void {
        $setFunc = static function (int $x, int $y, bool $dark) use (&$grid, &$isFunc, $size): void {
            if ($x >= 0 && $y >= 0 && $x < $size && $y < $size) {
                $grid[$y][$x] = $dark;
                $isFunc[$y][$x] = true;
            }
        };

        // 3 Finder patterns + 1-module white separators
        $finders = [[0, 0], [$size - 7, 0], [0, $size - 7]];
        foreach ($finders as [$fx, $fy]) {
            for ($dy = -1; $dy <= 7; $dy++) {
                for ($dx = -1; $dx <= 7; $dx++) {
                    $dist = max(abs($dx - 3), abs($dy - 3));
                    $dark = ($dx >= 0 && $dx <= 6 && $dy >= 0 && $dy <= 6) && ($dist !== 2);
                    $setFunc($fx + $dx, $fy + $dy, $dark);
                }
            }
        }

        // Timing patterns along row 6 and col 6
        for ($i = 8; $i < $size - 8; $i++) {
            $dark = ($i % 2 === 0);
            $setFunc($i, 6, $dark);
            $setFunc(6, $i, $dark);
        }

        // Alignment patterns (skipping centers inside the 3 finder patterns)
        $coords = self::ALIGNMENT_PATTERNS[$version];
        foreach ($coords as $cy) {
            foreach ($coords as $cx) {
                $inTopLeft = ($cx <= 8 && $cy <= 8);
                $inTopRight = ($cx >= $size - 9 && $cy <= 8);
                $inBottomLeft = ($cx <= 8 && $cy >= $size - 9);
                if ($inTopLeft || $inTopRight || $inBottomLeft) {
                    continue;
                }
                for ($dy = -2; $dy <= 2; $dy++) {
                    for ($dx = -2; $dx <= 2; $dx++) {
                        $dist = max(abs($dx), abs($dy));
                        $setFunc($cx + $dx, $cy + $dy, $dist !== 1);
                    }
                }
            }
        }

        // Fixed dark module + Reserve format strips
        $setFunc(8, $size - 8, true);
        for ($i = 0; $i < 9; $i++) {
            if ($i !== 6) {
                $isFunc[8][$i] = true;
                $isFunc[$i][8] = true;
            }
        }
        for ($i = 0; $i < 8; $i++) {
            $isFunc[8][$size - 1 - $i] = true;
            $isFunc[$size - 1 - $i][8] = true;
        }

        // Reserve 6x3 / 3x6 version information blocks for versions >= 7
        if ($version >= 7) {
            for ($i = 0; $i < 6; $i++) {
                for ($j = 0; $j < 3; $j++) {
                    $isFunc[$size - 11 + $j][$i] = true;
                    $isFunc[$i][$size - 11 + $j] = true;
                }
            }
        }
    }

    /**
     * Write data + EC codewords into unreserved matrix modules in standard upward/downward zigzag.
     *
     * @param array<int, array<int, bool>> $grid
     * @param array<int, array<int, bool>> $isFunc
     * @param list<int> $codewords
     */
    private static function placeCodewords(array &$grid, array $isFunc, array $codewords, int $size): void {
        $totalBits = count($codewords) * 8;
        $bitIdx = 0;
        $upward = true;

        for ($right = $size - 1; $right >= 1; $right -= 2) {
            if ($right === 6) {
                $right = 5;
            }
            for ($vert = 0; $vert < $size; $vert++) {
                $y = $upward ? ($size - 1 - $vert) : $vert;
                for ($j = 0; $j < 2; $j++) {
                    $x = $right - $j;
                    if (!$isFunc[$y][$x]) {
                        $bit = false;
                        if ($bitIdx < $totalBits) {
                            $byte = $codewords[intdiv($bitIdx, 8)];
                            $bit = (($byte >> (7 - ($bitIdx % 8))) & 1) === 1;
                            $bitIdx++;
                        }
                        $grid[$y][$x] = $bit;
                    }
                }
            }
            $upward = !$upward;
        }
    }

    /**
     * Apply one of the 8 ISO/IEC 18004 data masks cleanly to non-function modules only.
     *
     * @param array<int, array<int, bool>> $base
     * @param array<int, array<int, bool>> $isFunc
     * @return array<int, array<int, bool>>
     */
    private static function applyMask(array $base, array $isFunc, int $mask, int $size): array {
        $out = $base;
        for ($y = 0; $y < $size; $y++) {
            for ($x = 0; $x < $size; $x++) {
                if ($isFunc[$y][$x]) {
                    continue;
                }
                $invert = match ($mask) {
                    0 => (($y + $x) % 2) === 0,
                    1 => ($y % 2) === 0,
                    2 => ($x % 3) === 0,
                    3 => (($y + $x) % 3) === 0,
                    4 => ((intdiv($y, 2) + intdiv($x, 3)) % 2) === 0,
                    5 => ((($y * $x) % 2) + (($y * $x) % 3)) === 0,
                    6 => (((($y * $x) % 2) + (($y * $x) % 3)) % 2) === 0,
                    default => (((($y + $x) % 2) + (($y * $x) % 3)) % 2) === 0,
                };
                if ($invert) {
                    $out[$y][$x] = !$out[$y][$x];
                }
            }
        }
        return $out;
    }

    /**
     * Compute BCH(15,5) format bits for Error Correction Level M (00) + mask (0..7) and place both copies.
     *
     * @param array<int, array<int, bool>> $grid
     */
    private static function drawFormatBits(array &$grid, int $mask, int $size): void {
        $data = (0b00 << 3) | $mask; // EC level M = 00
        $rem = $data << 10;
        for ($i = 4; $i >= 0; $i--) {
            if (($rem & (1 << ($i + 10))) !== 0) {
                $rem ^= (0x537 << $i);
            }
        }
        $bits = (($data << 10) | $rem) ^ 0x5412;

        // Top-left copy (LSB bit 0 at (8,0) .. MSB bit 14 at (0,8))
        for ($i = 0; $i <= 5; $i++) {
            $grid[8][$i] = (($bits >> (14 - $i)) & 1) === 1;
        }
        $grid[8][7] = (($bits >> 8) & 1) === 1;
        $grid[8][8] = (($bits >> 7) & 1) === 1;
        $grid[7][8] = (($bits >> 6) & 1) === 1;
        for ($i = 9; $i < 15; $i++) {
            $grid[14 - $i][8] = (($bits >> (14 - $i)) & 1) === 1;
        }

        // Split copy: bottom-left (bits 14..8) and top-right (bits 7..0)
        for ($i = 0; $i < 7; $i++) {
            $grid[$size - 1 - $i][8] = (($bits >> (14 - $i)) & 1) === 1;
        }
        for ($i = 0; $i < 8; $i++) {
            $grid[8][$size - 8 + $i] = (($bits >> (7 - $i)) & 1) === 1;
        }
    }

    /**
     * Compute BCH(18,6) version info bits and draw them for QR versions >= 7.
     *
     * @param array<int, array<int, bool>> $grid
     */
    private static function drawVersionBits(array &$grid, int $version, int $size): void {
        $rem = $version << 12;
        for ($i = 5; $i >= 0; $i--) {
            if (($rem & (1 << ($i + 12))) !== 0) {
                $rem ^= (0x1F25 << $i);
            }
        }
        $bits = ($version << 12) | $rem;

        for ($i = 0; $i < 18; $i++) {
            $bit = (($bits >> $i) & 1) === 1;
            $a = $size - 11 + ($i % 3);
            $b = intdiv($i, 3);
            $grid[$a][$b] = $bit;
            $grid[$b][$a] = $bit;
        }
    }

    /**
     * Evaluate ISO/IEC 18004 penalty score (Rules N1..N4) for mask selection.
     *
     * @param array<int, array<int, bool>> $grid
     */
    private static function computePenalty(array $grid, int $size): int {
        $penalty = 0;

        // Rule N1 & N3: horizontal and vertical runs + 1:1:3:1:1 finder-like patterns
        for ($y = 0; $y < $size; $y++) {
            $rowRun = 1;
            $colRun = 1;

            for ($x = 0; $x < $size; $x++) {
                if ($x > 0) {
                    if ($grid[$y][$x] === $grid[$y][$x - 1]) {
                        $rowRun++;
                    } else {
                        if ($rowRun >= 5) {
                            $penalty += 3 + ($rowRun - 5);
                        }
                        $rowRun = 1;
                    }
                    if ($grid[$x][$y] === $grid[$x - 1][$y]) {
                        $colRun++;
                    } else {
                        if ($colRun >= 5) {
                            $penalty += 3 + ($colRun - 5);
                        }
                        $colRun = 1;
                    }
                }
            }
            if ($rowRun >= 5) {
                $penalty += 3 + ($rowRun - 5);
            }
            if ($colRun >= 5) {
                $penalty += 3 + ($colRun - 5);
            }

            // Horizontal & Vertical N3 exact 11-module finder pattern check
            for ($start = 0; $start <= $size - 11; $start++) {
                if (self::matchesFinderPenalty($grid, $y, $start, false)) {
                    $penalty += 40;
                }
                if (self::matchesFinderPenalty($grid, $y, $start, true)) {
                    $penalty += 40;
                }
            }
        }

        // Rule N2: 2x2 identical blocks
        for ($y = 0; $y < $size - 1; $y++) {
            for ($x = 0; $x < $size - 1; $x++) {
                $c = $grid[$y][$x];
                if ($c === $grid[$y][$x + 1] && $c === $grid[$y + 1][$x] && $c === $grid[$y + 1][$x + 1]) {
                    $penalty += 3;
                }
            }
        }

        // Rule N4: balance of dark modules vs 50%
        $dark = 0;
        for ($y = 0; $y < $size; $y++) {
            for ($x = 0; $x < $size; $x++) {
                if ($grid[$y][$x]) {
                    $dark++;
                }
            }
        }
        $total = $size * $size;
        $k = intdiv(abs(($dark * 20) - ($total * 10)), $total);
        $penalty += $k * 10;

        return $penalty;
    }

    /**
     * Check 11-module N3 penalty pattern [1,0,1,1,1,0,1] preceded or followed by 4 light modules.
     *
     * @param array<int, array<int, bool>> $grid
     */
    private static function matchesFinderPenalty(array $grid, int $fixed, int $start, bool $vertical): bool {
        $at = static fn(int $offset): bool => $vertical
            ? $grid[$start + $offset][$fixed]
            : $grid[$fixed][$start + $offset];

        $core = $at(4) && !$at(5) && $at(6) && $at(7) && $at(8) && !$at(9) && $at(10);
        if ($core && !$at(0) && !$at(1) && !$at(2) && !$at(3)) {
            return true;
        }
        $coreLead = $at(0) && !$at(1) && $at(2) && $at(3) && $at(4) && !$at(5) && $at(6);
        return $coreLead && !$at(7) && !$at(8) && !$at(9) && !$at(10);
    }

    /**
     * Build/cache GF(256) exp and log lookup tables for primitive polynomial 0x11D.
     */
    private static function initGalois(): void {
        if (self::$gfExp !== []) {
            return;
        }
        $exp = array_fill(0, 512, 0);
        $log = array_fill(0, 256, 0);
        $val = 1;
        for ($i = 0; $i < 255; $i++) {
            $exp[$i] = $val;
            $exp[$i + 255] = $val;
            $log[$val] = $i;
            $val <<= 1;
            if (($val & 0x100) !== 0) {
                $val ^= 0x11D;
            }
        }
        self::$gfExp = $exp;
        self::$gfLog = $log;
    }

    /**
     * Multiply two elements in GF(256).
     */
    private static function gfMul(int $a, int $b): int {
        if ($a === 0 || $b === 0) {
            return 0;
        }
        return self::$gfExp[self::$gfLog[$a] + self::$gfLog[$b]];
    }

    /**
     * Compute Reed-Solomon generator polynomial coefficients of degree $ecLen (monic, leading 1 omitted).
     *
     * @return list<int>
     */
    private static function rsGenerator(int $ecLen): array {
        self::initGalois();
        $result = array_fill(0, $ecLen, 0);
        $result[$ecLen - 1] = 1;
        $root = 1;

        for ($i = 0; $i < $ecLen; $i++) {
            for ($j = 0; $j < $ecLen; $j++) {
                $result[$j] = self::gfMul($result[$j], $root);
                if ($j + 1 < $ecLen) {
                    $result[$j] ^= $result[$j + 1];
                }
            }
            $root = self::gfMul($root, 0x02);
        }

        return $result;
    }

    /**
     * Compute Reed-Solomon error-correction remainder bytes for $data against generator $gen.
     *
     * @param list<int> $data
     * @param list<int> $gen
     * @return list<int>
     */
    private static function rsRemainder(array $data, array $gen): array {
        $ecLen = count($gen);
        $rem = array_fill(0, $ecLen, 0);

        foreach ($data as $byte) {
            $factor = $byte ^ $rem[0];
            array_shift($rem);
            $rem[] = 0;
            for ($i = 0; $i < $ecLen; $i++) {
                $rem[$i] ^= self::gfMul($gen[$i], $factor);
            }
        }

        return $rem;
    }
}
