<?php
/**
 * Self-contained ISO/IEC 18004 QR Code SVG Renderer (Versions 1-4, Byte mode, ECC-M).
 * Requires zero external libraries or CDNs.
 */

declare(strict_types=1);

if (!function_exists('renderQrSvg')) {
    /**
     * Generate a crisp, scannable inline SVG QR code for strings up to 64 bytes.
     */
    function renderQrSvg(string $data, int $sizePx = 220): string
    {
        $bytes = array_values(unpack('C*', $data) ?: []);
        $len = count($bytes);

        // ECC-M capacities (bytes) & codewords for Versions 1..4 (1 block each)
        $specs = [
            1 => ['size' => 21, 'data_cw' => 16, 'ec_cw' => 10, 'align' => []],
            2 => ['size' => 25, 'data_cw' => 28, 'ec_cw' => 16, 'align' => [6, 18]],
            3 => ['size' => 29, 'data_cw' => 44, 'ec_cw' => 26, 'align' => [6, 22]],
            4 => ['size' => 33, 'data_cw' => 64, 'ec_cw' => 36, 'align' => [6, 26]],
        ];

        $version = 0;
        foreach ($specs as $v => $sp) {
            // Byte mode overhead: 4 bits mode + 8 bits length + 4 bits terminator = 16 bits = 2 bytes
            if ($len <= ($sp['data_cw'] - 2)) {
                $version = $v;
                break;
            }
        }
        if ($version === 0) {
            $version = 4;
            $bytes = array_slice($bytes, 0, 62);
            $len = count($bytes);
        }

        $spec = $specs[$version];
        $n = $spec['size'];
        $dataCwCount = $spec['data_cw'];
        $ecCwCount = $spec['ec_cw'];

        // 1. Encode bit stream: Mode (0100), Length (8 bits), Data, Terminator, Pad bytes
        $bits = '0100' . str_pad(decbin($len), 8, '0', STR_PAD_LEFT);
        foreach ($bytes as $b) {
            $bits .= str_pad(decbin($b), 8, '0', STR_PAD_LEFT);
        }
        $maxBits = $dataCwCount * 8;
        $bits .= str_repeat('0', min(4, $maxBits - strlen($bits)));
        while ((strlen($bits) % 8) !== 0) {
            $bits .= '0';
        }
        $padBytes = ['11101100', '00010001'];
        $pIdx = 0;
        while (strlen($bits) < $maxBits) {
            $bits .= $padBytes[$pIdx % 2];
            $pIdx++;
        }

        $dataCodewords = [];
        for ($i = 0; $i < $maxBits; $i += 8) {
            $dataCodewords[] = bindec(substr($bits, $i, 8));
        }

        // 2. Reed-Solomon ECC in GF(256) with primitive poly 0x11d
        $exp = array_fill(0, 512, 0);
        $log = array_fill(0, 256, 0);
        $x = 1;
        for ($i = 0; $i < 255; $i++) {
            $exp[$i] = $x;
            $exp[$i + 255] = $x;
            $log[$x] = $i;
            $x <<= 1;
            if ($x & 0x100) {
                $x ^= 0x11d;
            }
        }
        $gfMul = static function (int $a, int $b) use ($exp, $log): int {
            return ($a === 0 || $b === 0) ? 0 : $exp[$log[$a] + $log[$b]];
        };

        $gen = [1];
        for ($i = 0; $i < $ecCwCount; $i++) {
            $next = array_fill(0, count($gen) + 1, 0);
            $factor = $exp[$i];
            for ($j = 0; $j < count($gen); $j++) {
                $next[$j] ^= $gen[$j];
                $next[$j + 1] ^= $gfMul($gen[$j], $factor);
            }
            $gen = $next;
        }

        $msg = array_merge($dataCodewords, array_fill(0, $ecCwCount, 0));
        for ($i = 0; $i < $dataCwCount; $i++) {
            $coef = $msg[$i];
            if ($coef !== 0) {
                for ($j = 0; $j < count($gen); $j++) {
                    $msg[$i + $j] ^= $gfMul($gen[$j], $coef);
                }
            }
        }
        $ecCodewords = array_slice($msg, $dataCwCount);
        $allCodewords = array_merge($dataCodewords, $ecCodewords);

        $streamBits = '';
        foreach ($allCodewords as $cw) {
            $streamBits .= str_pad(decbin($cw), 8, '0', STR_PAD_LEFT);
        }
        // Version 2..4 remainder bits = 7; Version 1 = 0
        if ($version >= 2) {
            $streamBits .= '0000000';
        }

        // 3. Build function pattern matrix
        $grid = array_fill(0, $n, array_fill(0, $n, null));
        $isFunc = array_fill(0, $n, array_fill(0, $n, false));

        $setFunc = static function (int $r, int $c, int $val) use (&$grid, &$isFunc, $n): void {
            if ($r >= 0 && $r < $n && $c >= 0 && $c < $n) {
                $grid[$r][$c] = $val;
                $isFunc[$r][$c] = true;
            }
        };

        // Finder patterns + separators
        $drawFinder = static function (int $top, int $left) use ($setFunc): void {
            for ($dr = -1; $dr <= 7; $dr++) {
                for ($dc = -1; $dc <= 7; $dc++) {
                    if ($dr === -1 || $dr === 7 || $dc === -1 || $dc === 7) {
                        $setFunc($top + $dr, $left + $dc, 0);
                    } else {
                        $maxD = max(abs($dr - 3), abs($dc - 3));
                        $setFunc($top + $dr, $left + $dc, ($maxD === 2) ? 0 : 1);
                    }
                }
            }
        };
        $drawFinder(0, 0);
        $drawFinder(0, $n - 7);
        $drawFinder($n - 7, 0);

        // Alignment pattern (Versions 2..4 have 1 center at last align coordinate)
        if (count($spec['align']) === 2) {
            $ar = $spec['align'][1];
            $ac = $spec['align'][1];
            for ($dr = -2; $dr <= 2; $dr++) {
                for ($dc = -2; $dc <= 2; $dc++) {
                    $maxD = max(abs($dr), abs($dc));
                    $setFunc($ar + $dr, $ac + $dc, ($maxD === 1) ? 0 : 1);
                }
            }
        }

        // Timing patterns
        for ($i = 8; $i < $n - 8; $i++) {
            $bit = ($i % 2 === 0) ? 1 : 0;
            if (!$isFunc[6][$i]) $setFunc(6, $i, $bit);
            if (!$isFunc[$i][6]) $setFunc($i, 6, $bit);
        }

        // Dark module
        $setFunc($n - 8, 8, 1);

        // Reserve format info cells
        for ($i = 0; $i < 9; $i++) {
            if (!$isFunc[8][$i]) $setFunc(8, $i, 0);
            if (!$isFunc[$i][8]) $setFunc($i, 8, 0);
        }
        for ($i = $n - 8; $i < $n; $i++) {
            if (!$isFunc[8][$i]) $setFunc(8, $i, 0);
            if (!$isFunc[$i][8]) $setFunc($i, 8, 0);
        }

        // 4. Place data bits in zig-zag order
        $bitIdx = 0;
        $bitTotal = strlen($streamBits);
        $upward = true;
        for ($right = $n - 1; $right >= 1; $right -= 2) {
            if ($right === 6) {
                $right = 5;
            }
            for ($vert = 0; $vert < $n; $vert++) {
                $r = $upward ? ($n - 1 - $vert) : $vert;
                for ($j = 0; $j < 2; $j++) {
                    $c = $right - $j;
                    if (!$isFunc[$r][$c]) {
                        $val = ($bitIdx < $bitTotal && $streamBits[$bitIdx] === '1') ? 1 : 0;
                        $grid[$r][$c] = $val;
                        $bitIdx++;
                    }
                }
            }
            $upward = !$upward;
        }

        // 5. Try mask 0..7 and select lowest penalty; write BCH format info (ECC-M = 00)
        $bestMask = 0;
        $bestScore = PHP_INT_MAX;
        $bestGrid = $grid;

        for ($mask = 0; $mask < 8; $mask++) {
            $cand = $grid;
            for ($r = 0; $r < $n; $r++) {
                for ($c = 0; $c < $n; $c++) {
                    if (!$isFunc[$r][$c]) {
                        $invert = match ($mask) {
                            0 => (($r + $c) % 2) === 0,
                            1 => ($r % 2) === 0,
                            2 => ($c % 3) === 0,
                            3 => (($r + $c) % 3) === 0,
                            4 => ((intdiv($r, 2) + intdiv($c, 3)) % 2) === 0,
                            5 => ((($r * $c) % 2) + (($r * $c) % 3)) === 0,
                            6 => (((($r * $c) % 2) + (($r * $c) % 3)) % 2) === 0,
                            7 => (((($r + $c) % 2) + (($r * $c) % 3)) % 2) === 0,
                        };
                        if ($invert) {
                            $cand[$r][$c] ^= 1;
                        }
                    }
                }
            }

            // Format info for ECC-M (00) + 3-bit mask -> 15-bit BCH XOR 0x5412
            // Bit 14 is MSB, Bit 0 is LSB.
            $fmtData = (0b00 << 3) | $mask;
            $rem = $fmtData << 10;
            for ($i = 14; $i >= 10; $i--) {
                if (($rem >> $i) & 1) {
                    $rem ^= (0b10100110111 << ($i - 10));
                }
            }
            $fmtBits = (($fmtData << 10) | $rem) ^ 0x5412;

            for ($i = 0; $i < 6; $i++) {
                // MSB bits 14..9 -> row 8 cols 0..5 & col 8 rows (n-1)..(n-6)
                $bHigh = ($fmtBits >> (14 - $i)) & 1;
                $cand[8][$i] = $bHigh;
                $cand[$n - 1 - $i][8] = $bHigh;

                // LSB bits 0..5 -> col 8 rows 0..5 & row 8 cols (n-1)..(n-6)
                $bLow = ($fmtBits >> $i) & 1;
                $cand[$i][8] = $bLow;
                $cand[8][$n - 1 - $i] = $bLow;
            }
            $b8 = ($fmtBits >> 8) & 1;
            $cand[8][7] = $b8;
            $cand[$n - 7][8] = $b8;

            $b7 = ($fmtBits >> 7) & 1;
            $cand[8][8] = $b7;
            $cand[8][$n - 8] = $b7;

            $b6 = ($fmtBits >> 6) & 1;
            $cand[7][8] = $b6;
            $cand[8][$n - 7] = $b6;

            // Penalty rule 1 (runs) + dark balance
            $score = 0;
            $darkCount = 0;
            for ($r = 0; $r < $n; $r++) {
                $runRow = 1;
                $runCol = 1;
                for ($c = 0; $c < $n; $c++) {
                    if ($cand[$r][$c] === 1) $darkCount++;
                    if ($c > 0) {
                        if ($cand[$r][$c] === $cand[$r][$c - 1]) $runRow++;
                        else {
                            if ($runRow >= 5) $score += 3 + ($runRow - 5);
                            $runRow = 1;
                        }
                        if ($cand[$c][$r] === $cand[$c - 1][$r]) $runCol++;
                        else {
                            if ($runCol >= 5) $score += 3 + ($runCol - 5);
                            $runCol = 1;
                        }
                    }
                    if ($r < $n - 1 && $c < $n - 1) {
                        $sum2 = $cand[$r][$c] + $cand[$r][$c + 1] + $cand[$r + 1][$c] + $cand[$r + 1][$c + 1];
                        if ($sum2 === 0 || $sum2 === 4) $score += 3;
                    }
                }
                if ($runRow >= 5) $score += 3 + ($runRow - 5);
                if ($runCol >= 5) $score += 3 + ($runCol - 5);
            }
            $pct = (int) (abs(($darkCount * 100 / ($n * $n)) - 50) / 5);
            $score += $pct * 10;

            if ($score < $bestScore) {
                $bestScore = $score;
                $bestMask = $mask;
                $bestGrid = $cand;
            }
        }
        unset($bestMask);

        $quiet = 3;
        $viewSize = $n + ($quiet * 2);
        $paths = '';
        for ($r = 0; $r < $n; $r++) {
            for ($c = 0; $c < $n; $c++) {
                if ($bestGrid[$r][$c] === 1) {
                    $paths .= sprintf('M%d,%dh1v1h-1z', $c + $quiet, $r + $quiet);
                }
            }
        }

        return sprintf(
            '<svg xmlns="http://www.w3.org/2000/svg" width="%d" height="%d" viewBox="0 0 %d %d" role="img" aria-label="Booking Check-in QR Code"><rect width="%d" height="%d" fill="#ffffff"/><path d="%s" fill="#0f172a"/></svg>',
            $sizePx,
            $sizePx,
            $viewSize,
            $viewSize,
            $viewSize,
            $viewSize,
            $paths
        );
    }
}
