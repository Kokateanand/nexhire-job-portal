<?php
namespace Tests\Unit;

require_once dirname(__DIR__) . '/TestCase.php';

use Tests\TestCase;
use App\Core\QrCode;
use TwoFactorService;

class QrCodeTest extends TestCase {

    public function testTwoFactorServiceWrappersProduceLocalCspSafeSvgAndDataUri(): void {
        $uri = TwoFactorService::getOtpAuthUri('NexHire Admin', 'audit_admin@example.test', 'JBSWY3DPEHPK3PXP');
        $svg = TwoFactorService::getQrCodeSvg($uri, 176);
        $dataUri = TwoFactorService::getQrCodeDataUri($uri, 176);

        $this->assertStringStartsWith('<svg ', $svg);
        $this->assertStringContainsString('</svg>', $svg);
        $this->assertStringNotContainsString('<script', strtolower($svg));
        $this->assertStringNotContainsString('https://', strtolower($svg));
        $this->assertStringNotContainsString('audit_admin', strtolower($svg));
        $this->assertStringNotContainsString('qrserver', strtolower($svg));
        $this->assertSame(1, substr_count(strtolower($svg), 'http://')); // Only XML namespace xmlns="http://www.w3.org/2000/svg"

        $this->assertStringStartsWith('data:image/svg+xml;base64,', $dataUri);
        $decoded = base64_decode(substr($dataUri, strlen('data:image/svg+xml;base64,')), true);
        $this->assertSame($svg, $decoded);

        $this->assertSame('', TwoFactorService::getQrCodeSvg(''));
        $this->assertSame('', TwoFactorService::getQrCodeDataUri(''));
    }

    public function testSvgRoundTripDecodesExactPayloadsAndZeroReedSolomonSyndromesAcrossVersions(): void {
        $payloads = [
            'HI', // Version 1 (21x21)
            'https://nexhire.test/login?next=/admin', // Version 3 (29x29)
            'otpauth://totp/NexHire%20Admin:audit_admin%40example.test?secret=JBSWY3DPEHPK3PXP&issuer=NexHire%20Admin&algorithm=SHA1&digits=6&period=30', // Version 7 (45x45, with version info)
            'otpauth://totp/NexHire%20Enterprise:very.long.admin.email.address%2Baudit2026%40subdomain.company.example.test?secret=MFRGGZDFMZTWQ2LKNNWG23TPOBYXA43U&issuer=NexHire%20Enterprise&algorithm=SHA1&digits=6&period=30', // Version 10+ (16-bit byte length)
            str_repeat('NexHire2FA#2026!', 22), // 352 bytes -> Version 14+ (multi-group RS blocks + 3 remainder bits)
        ];

        foreach ($payloads as $payload) {
            $svg = QrCode::svg($payload, 176, 4);
            $decoded = $this->decodeSvgQrPayload($svg);
            $this->assertSame($payload, $decoded, 'Decoded SVG QR payload must match input exactly for length ' . strlen($payload));
        }
    }

    public function testPayloadExceedingMaxCapacityThrowsInvalidArgumentException(): void {
        $this->expectException(\InvalidArgumentException::class);
        QrCode::encodeMatrix(str_repeat('X', 700));
    }

    /**
     * Independent ISO/IEC 18004 verifier: parses the SVG viewBox & path rects, extracts format/version info,
     * validates both format copies & dark module & finder patterns, unmasks, checks RS syndromes, and decodes bytes.
     */
    private function decodeSvgQrPayload(string $svg): string {
        $quiet = 4;
        $this->assertSame(1, preg_match('/viewBox="0 0 (\d+) (\d+)"/', $svg, $vb));
        $total = (int)$vb[1];
        $dim = $total - ($quiet * 2);
        $this->assertSame(0, ($dim - 17) % 4);
        $version = intdiv($dim - 17, 4);

        $grid = array_fill(0, $dim, array_fill(0, $dim, false));
        $this->assertSame(1, preg_match('/<path d="([^"]+)"/', $svg, $pm));
        $matched = preg_match_all('/M(\d+) (\d+)h(\d+)v1h-\d+z/', $pm[1], $rects, PREG_SET_ORDER);
        $this->assertGreaterThan(0, $matched);
        foreach ($rects as $r) {
            $rx = (int)$r[1] - $quiet;
            $ry = (int)$r[2] - $quiet;
            $rw = (int)$r[3];
            for ($k = 0; $k < $rw; $k++) {
                $grid[$ry][$rx + $k] = true;
            }
        }

        // 1. Verify fixed dark module & timing patterns
        $this->assertTrue($grid[$dim - 8][8], 'Dark module at (8, N-8) must be set');
        for ($i = 8; $i < $dim - 8; $i++) {
            $expected = ($i % 2) === 0;
            $this->assertSame($expected, $grid[6][$i]);
            $this->assertSame($expected, $grid[$i][6]);
        }

        // 2. Extract and cross-check both copies of 15-bit Format Info
        $fmtA = 0;
        $tlCoords = [
            [8, 0], [8, 1], [8, 2], [8, 3], [8, 4], [8, 5], [8, 7], [8, 8],
            [7, 8], [5, 8], [4, 8], [3, 8], [2, 8], [1, 8], [0, 8],
        ];
        foreach ($tlCoords as $idx => [$y, $x]) {
            $fmtA = ($fmtA << 1) | ($grid[$y][$x] ? 1 : 0);
        }

        $fmtB = 0;
        for ($i = 0; $i < 7; $i++) {
            $fmtB = ($fmtB << 1) | ($grid[$dim - 1 - $i][8] ? 1 : 0);
        }
        for ($i = 0; $i < 8; $i++) {
            $fmtB = ($fmtB << 1) | ($grid[8][$dim - 8 + $i] ? 1 : 0);
        }
        $this->assertSame($fmtA, $fmtB, 'Both format information copies must match identically');

        $expectedFmtMap = [
            0 => 0x5412, 1 => 0x5125, 2 => 0x5E7C, 3 => 0x5B4B,
            4 => 0x45F9, 5 => 0x40CE, 6 => 0x4F97, 7 => 0x4AA0,
        ];
        $maskId = array_search($fmtA, $expectedFmtMap, true);
        $this->assertNotFalse($maskId, 'Format string must be valid EC Level M BCH(15,5) code');

        // 3. Reconstruct function map via reflection (to avoid copying coordinates) & check version bits if v>=7
        $ref = new \ReflectionClass(QrCode::class);
        $draw = $ref->getMethod('drawFunctionPatterns');
        $draw->setAccessible(true);
        $fg = array_fill(0, $dim, array_fill(0, $dim, false));
        $isFunc = array_fill(0, $dim, array_fill(0, $dim, false));
        $draw->invokeArgs(null, [&$fg, &$isFunc, $version, $dim]);

        if ($version >= 7) {
            $verA = 0;
            $verB = 0;
            for ($i = 17; $i >= 0; $i--) {
                $a = $dim - 11 + ($i % 3);
                $b = intdiv($i, 3);
                $verA = ($verA << 1) | ($grid[$a][$b] ? 1 : 0);
                $verB = ($verB << 1) | ($grid[$b][$a] ? 1 : 0);
            }
            $this->assertSame($verA, $verB, 'Both version info blocks must match');
            $this->assertSame($version, ($verA >> 12) & 0x3F);
        }

        // 4. Unmask and read zigzag bitstream
        $bits = [];
        $upward = true;
        for ($right = $dim - 1; $right >= 1; $right -= 2) {
            if ($right === 6) {
                $right = 5;
            }
            for ($vert = 0; $vert < $dim; $vert++) {
                $y = $upward ? ($dim - 1 - $vert) : $vert;
                for ($j = 0; $j < 2; $j++) {
                    $x = $right - $j;
                    if (!$isFunc[$y][$x]) {
                        $invert = match ($maskId) {
                            0 => (($y + $x) % 2) === 0,
                            1 => ($y % 2) === 0,
                            2 => ($x % 3) === 0,
                            3 => (($y + $x) % 3) === 0,
                            4 => ((intdiv($y, 2) + intdiv($x, 3)) % 2) === 0,
                            5 => ((($y * $x) % 2) + (($y * $x) % 3)) === 0,
                            6 => (((($y * $x) % 2) + (($y * $x) % 3)) % 2) === 0,
                            default => (((($y + $x) % 2) + (($y * $x) % 3)) % 2) === 0,
                        };
                        $bits[] = ($grid[$y][$x] !== $invert) ? 1 : 0;
                    }
                }
            }
            $upward = !$upward;
        }

        // 5. Pack codewords and de-interleave into blocks, checking RS syndromes == 0
        $specs = $ref->getConstant('EC_LEVEL_M');
        [$dataCap, $ecLen, $g1Blocks, $g1DataLen, $g2Blocks] = $specs[$version];
        $totalCw = $dataCap + $ecLen * ($g1Blocks + $g2Blocks);
        $codewords = [];
        for ($i = 0; $i < $totalCw; $i++) {
            $b = 0;
            for ($k = 0; $k < 8; $k++) {
                $b = ($b << 1) | $bits[($i * 8) + $k];
            }
            $codewords[] = $b;
        }

        $totalBlocks = $g1Blocks + $g2Blocks;
        $blocksData = array_fill(0, $totalBlocks, []);
        $blocksEc = array_fill(0, $totalBlocks, []);
        $idx = 0;
        $maxDataLen = $g1DataLen + ($g2Blocks > 0 ? 1 : 0);
        for ($i = 0; $i < $maxDataLen; $i++) {
            for ($b = 0; $b < $totalBlocks; $b++) {
                $len = ($b < $g1Blocks) ? $g1DataLen : ($g1DataLen + 1);
                if ($i < $len) {
                    $blocksData[$b][] = $codewords[$idx++];
                }
            }
        }
        for ($i = 0; $i < $ecLen; $i++) {
            for ($b = 0; $b < $totalBlocks; $b++) {
                $blocksEc[$b][] = $codewords[$idx++];
            }
        }

        $rsGenMethod = $ref->getMethod('rsGenerator');
        $rsGenMethod->setAccessible(true);
        $rsRemMethod = $ref->getMethod('rsRemainder');
        $rsRemMethod->setAccessible(true);
        $rsGen = $rsGenMethod->invoke(null, $ecLen);
        $zeroSyndrome = array_fill(0, $ecLen, 0);

        $rawDataBytes = [];
        for ($b = 0; $b < $totalBlocks; $b++) {
            $fullBlock = array_merge($blocksData[$b], $blocksEc[$b]);
            $rem = $rsRemMethod->invoke(null, $fullBlock, $rsGen);
            $this->assertSame($zeroSyndrome, $rem, "RS syndrome must be zero for block {$b} of version {$version}");
            foreach ($blocksData[$b] as $byte) {
                $rawDataBytes[] = $byte;
            }
        }

        // 6. Decode Byte-mode payload
        $dataBits = [];
        foreach ($rawDataBytes as $byte) {
            for ($k = 7; $k >= 0; $k--) {
                $dataBits[] = ($byte >> $k) & 1;
            }
        }
        $readBits = static function (int $len, int &$pos) use ($dataBits): int {
            $v = 0;
            for ($i = 0; $i < $len; $i++) {
                $v = ($v << 1) | $dataBits[$pos++];
            }
            return $v;
        };

        $pos = 0;
        $mode = $readBits(4, $pos);
        $this->assertSame(0b0100, $mode, 'Expected Byte mode indicator 0100');
        $countLen = ($version <= 9) ? 8 : 16;
        $byteLen = $readBits($countLen, $pos);
        $out = '';
        for ($i = 0; $i < $byteLen; $i++) {
            $out .= chr($readBits(8, $pos));
        }
        return $out;
    }
}
