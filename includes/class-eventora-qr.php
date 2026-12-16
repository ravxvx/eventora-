<?php
/**
 * Small QR code encoder (byte mode, error correction level M, versions 1–10)
 * used for tickets. Outputs SVG markup or a PNG (GD).
 *
 * @package Eventora
 */

if (!defined('ABSPATH')) {
    exit;
}

class Eventora_QR
{
    /**
     * Level M blocks per version: [ec codewords per block, [[blocks, data codewords], ...]].
     *
     * @var array
     */
    private static $blocks = [
        1  => [10, [[1, 16]]],
        2  => [16, [[1, 28]]],
        3  => [26, [[1, 44]]],
        4  => [18, [[2, 32]]],
        5  => [24, [[2, 43]]],
        6  => [16, [[4, 27]]],
        7  => [18, [[4, 31]]],
        8  => [22, [[2, 38], [2, 39]]],
        9  => [22, [[3, 36], [2, 37]]],
        10 => [26, [[4, 43], [1, 44]]],
    ];

    /**
     * Alignment pattern centres per version.
     *
     * @var array
     */
    private static $align = [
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
    ];

    /** @var array */
    private static $exp = [];

    /** @var array */
    private static $log = [];

    /** @var int */
    private $size = 0;

    /** @var array */
    private $modules = [];

    /** @var array */
    private $function = [];

    /**
     * Encode text into a module matrix (true = dark).
     *
     * @param string $text Text (up to 213 bytes).
     * @return array|null Rows of booleans, or null when the text is too long.
     */
    public static function matrix($text)
    {
        $qr = new self();
        return $qr->encode((string) $text);
    }

    /**
     * SVG markup for a QR code.
     *
     * @param string $text  Text.
     * @param int    $px    Rendered size in pixels.
     * @param string $label Accessible label.
     * @return string
     */
    public static function svg($text, $px = 200, $label = '')
    {
        $m = self::matrix($text);
        if (!$m) {
            return '';
        }
        $n    = count($m);
        $full = $n + 8;
        $path = '';
        foreach ($m as $y => $row) {
            foreach ($row as $x => $dark) {
                if ($dark) {
                    $path .= 'M' . ($x + 4) . ' ' . ($y + 4) . 'h1v1h-1z';
                }
            }
        }
        $label = '' !== $label ? $label : __('QR code', 'eventora');
        return '<svg class="eventora-qr" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 ' . (int) $full . ' ' . (int) $full . '" width="' . (int) $px . '" height="' . (int) $px . '" role="img" aria-label="' . esc_attr($label) . '" shape-rendering="crispEdges"><rect width="100%" height="100%" fill="#fff"/><path fill="#000" d="' . esc_attr($path) . '"/></svg>';
    }

    /**
     * PNG image data (needs the GD extension).
     *
     * @param string $text  Text.
     * @param int    $scale Pixels per module.
     * @return string Binary PNG, or '' when GD is missing.
     */
    public static function png($text, $scale = 6)
    {
        if (!function_exists('imagecreate') || !function_exists('imagepng')) {
            return '';
        }
        $m = self::matrix($text);
        if (!$m) {
            return '';
        }
        $n     = count($m);
        $full  = ($n + 8) * $scale;
        $img   = imagecreate($full, $full);
        $white = imagecolorallocate($img, 255, 255, 255);
        $black = imagecolorallocate($img, 0, 0, 0);
        imagefill($img, 0, 0, $white);
        foreach ($m as $y => $row) {
            foreach ($row as $x => $dark) {
                if ($dark) {
                    imagefilledrectangle($img, ($x + 4) * $scale, ($y + 4) * $scale, ($x + 5) * $scale - 1, ($y + 5) * $scale - 1, $black);
                }
            }
        }
        ob_start();
        imagepng($img);
        $data = (string) ob_get_clean();
        imagedestroy($img);
        return $data;
    }

    /**
     * Build the symbol.
     *
     * @param string $text Text.
     * @return array|null
     */
    private function encode($text)
    {
        $bytes   = array_values(unpack('C*', $text) ?: []);
        $version = 0;
        $data_cw = 0;
        foreach (self::$blocks as $v => $info) {
            $cap = 0;
            foreach ($info[1] as $group) {
                $cap += $group[0] * $group[1];
            }
            $count_bits = $v < 10 ? 8 : 16;
            if (4 + $count_bits + 8 * count($bytes) <= $cap * 8) {
                $version = $v;
                $data_cw = $cap;
                break;
            }
        }
        if (!$version) {
            return null;
        }

        // Bit stream.
        $bits = [];
        $this->append($bits, 4, 4);
        $this->append($bits, count($bytes), $version < 10 ? 8 : 16);
        foreach ($bytes as $b) {
            $this->append($bits, $b, 8);
        }
        $cap_bits = $data_cw * 8;
        $this->append($bits, 0, min(4, $cap_bits - count($bits)));
        while (count($bits) % 8) {
            $bits[] = 0;
        }
        $codewords = [];
        for ($i = 0, $len = count($bits); $i < $len; $i += 8) {
            $byte = 0;
            for ($j = 0; $j < 8; $j++) {
                $byte = ($byte << 1) | $bits[$i + $j];
            }
            $codewords[] = $byte;
        }
        for ($pad = 0xEC; count($codewords) < $data_cw; $pad ^= 0xEC ^ 0x11) {
            $codewords[] = $pad;
        }

        // Blocks and error correction.
        self::tables();
        $ec_len  = self::$blocks[$version][0];
        $divisor = self::divisor($ec_len);
        $data_bl = [];
        $ec_bl   = [];
        $offset  = 0;
        foreach (self::$blocks[$version][1] as $group) {
            for ($b = 0; $b < $group[0]; $b++) {
                $block     = array_slice($codewords, $offset, $group[1]);
                $offset   += $group[1];
                $data_bl[] = $block;
                $ec_bl[]   = self::remainder($block, $divisor);
            }
        }
        $final = [];
        $max   = 0;
        foreach ($data_bl as $block) {
            $max = max($max, count($block));
        }
        for ($i = 0; $i < $max; $i++) {
            foreach ($data_bl as $block) {
                if ($i < count($block)) {
                    $final[] = $block[$i];
                }
            }
        }
        for ($i = 0; $i < $ec_len; $i++) {
            foreach ($ec_bl as $block) {
                $final[] = $block[$i];
            }
        }

        // Matrix.
        $this->size     = 17 + 4 * $version;
        $this->modules  = array_fill(0, $this->size, array_fill(0, $this->size, false));
        $this->function = $this->modules;
        $this->function_patterns($version);
        $this->place($final);

        $best       = 0;
        $best_score = PHP_INT_MAX;
        for ($mask = 0; $mask < 8; $mask++) {
            $this->mask($mask);
            $this->format_bits($mask);
            $score = $this->penalty();
            if ($score < $best_score) {
                $best       = $mask;
                $best_score = $score;
            }
            $this->mask($mask); // Undo (XOR).
        }
        $this->mask($best);
        $this->format_bits($best);
        return $this->modules;
    }

    /**
     * Append bits.
     *
     * @param array $bits  Bit list.
     * @param int   $value Value.
     * @param int   $len   Number of bits.
     * @return void
     */
    private function append(&$bits, $value, $len)
    {
        for ($i = $len - 1; $i >= 0; $i--) {
            $bits[] = ($value >> $i) & 1;
        }
    }

    /**
     * GF(256) tables.
     *
     * @return void
     */
    private static function tables()
    {
        if (self::$exp) {
            return;
        }
        $x = 1;
        for ($i = 0; $i < 255; $i++) {
            self::$exp[$i] = $x;
            self::$log[$x] = $i;
            $x <<= 1;
            if ($x & 0x100) {
                $x ^= 0x11D;
            }
        }
        for ($i = 255; $i < 512; $i++) {
            self::$exp[$i] = self::$exp[$i - 255];
        }
    }

    /**
     * Multiply in GF(256).
     *
     * @param int $a A.
     * @param int $b B.
     * @return int
     */
    private static function mul($a, $b)
    {
        if (0 === $a || 0 === $b) {
            return 0;
        }
        return self::$exp[self::$log[$a] + self::$log[$b]];
    }

    /**
     * Reed–Solomon generator polynomial (without the leading 1).
     *
     * @param int $degree Degree.
     * @return array
     */
    private static function divisor($degree)
    {
        $result   = array_fill(0, $degree, 0);
        $result[$degree - 1] = 1;
        $root = 1;
        for ($i = 0; $i < $degree; $i++) {
            for ($j = 0; $j < $degree; $j++) {
                $result[$j] = self::mul($result[$j], $root);
                if ($j + 1 < $degree) {
                    $result[$j] ^= $result[$j + 1];
                }
            }
            $root = self::mul($root, 0x02);
        }
        return $result;
    }

    /**
     * Error correction codewords of a block.
     *
     * @param array $data    Data codewords.
     * @param array $divisor Generator.
     * @return array
     */
    private static function remainder($data, $divisor)
    {
        $n      = count($divisor);
        $result = array_fill(0, $n, 0);
        foreach ($data as $b) {
            $factor = $b ^ array_shift($result);
            $result[] = 0;
            for ($i = 0; $i < $n; $i++) {
                $result[$i] ^= self::mul($divisor[$i], $factor);
            }
        }
        return $result;
    }

    /**
     * Set a function module.
     *
     * @param int  $x    Column.
     * @param int  $y    Row.
     * @param bool $dark Dark.
     * @return void
     */
    private function set($x, $y, $dark)
    {
        $this->modules[$y][$x]  = (bool) $dark;
        $this->function[$y][$x] = true;
    }

    /**
     * Finder, timing and alignment patterns, reserved areas.
     *
     * @param int $version Version.
     * @return void
     */
    private function function_patterns($version)
    {
        $s = $this->size;
        for ($i = 0; $i < $s; $i++) {
            $this->set(6, $i, 0 === $i % 2);
            $this->set($i, 6, 0 === $i % 2);
        }
        foreach ([[3, 3], [$s - 4, 3], [3, $s - 4]] as $c) {
            for ($dy = -4; $dy <= 4; $dy++) {
                for ($dx = -4; $dx <= 4; $dx++) {
                    $x = $c[0] + $dx;
                    $y = $c[1] + $dy;
                    if ($x >= 0 && $x < $s && $y >= 0 && $y < $s) {
                        $dist = max(abs($dx), abs($dy));
                        $this->set($x, $y, 2 !== $dist && 4 !== $dist);
                    }
                }
            }
        }
        $pos = self::$align[$version];
        $num = count($pos);
        for ($i = 0; $i < $num; $i++) {
            for ($j = 0; $j < $num; $j++) {
                if ((0 === $i && 0 === $j) || (0 === $i && $num - 1 === $j) || ($num - 1 === $i && 0 === $j)) {
                    continue;
                }
                for ($dy = -2; $dy <= 2; $dy++) {
                    for ($dx = -2; $dx <= 2; $dx++) {
                        $this->set($pos[$i] + $dx, $pos[$j] + $dy, 1 !== max(abs($dx), abs($dy)));
                    }
                }
            }
        }
        $this->format_bits(0);
        if ($version >= 7) {
            $rem = $version;
            for ($i = 0; $i < 12; $i++) {
                $rem = ($rem << 1) ^ (($rem >> 11) * 0x1F25);
            }
            $bits = ($version << 12) | $rem;
            for ($i = 0; $i < 18; $i++) {
                $bit = ($bits >> $i) & 1;
                $a   = $s - 11 + $i % 3;
                $b   = intdiv($i, 3);
                $this->set($a, $b, $bit);
                $this->set($b, $a, $bit);
            }
        }
    }

    /**
     * Format information (level M).
     *
     * @param int $mask Mask.
     * @return void
     */
    private function format_bits($mask)
    {
        $data = (0 << 3) | $mask;
        $rem  = $data;
        for ($i = 0; $i < 10; $i++) {
            $rem = ($rem << 1) ^ (($rem >> 9) * 0x537);
        }
        $bits = (($data << 10) | $rem) ^ 0x5412;
        $s    = $this->size;
        for ($i = 0; $i <= 5; $i++) {
            $this->set(8, $i, ($bits >> $i) & 1);
        }
        $this->set(8, 7, ($bits >> 6) & 1);
        $this->set(8, 8, ($bits >> 7) & 1);
        $this->set(7, 8, ($bits >> 8) & 1);
        for ($i = 9; $i < 15; $i++) {
            $this->set(14 - $i, 8, ($bits >> $i) & 1);
        }
        for ($i = 0; $i < 8; $i++) {
            $this->set($s - 1 - $i, 8, ($bits >> $i) & 1);
        }
        for ($i = 8; $i < 15; $i++) {
            $this->set(8, $s - 15 + $i, ($bits >> $i) & 1);
        }
        $this->set(8, $s - 8, true);
    }

    /**
     * Place the codewords in the zigzag pattern.
     *
     * @param array $data Codewords.
     * @return void
     */
    private function place($data)
    {
        $s     = $this->size;
        $i     = 0;
        $total = count($data) * 8;
        for ($right = $s - 1; $right >= 1; $right -= 2) {
            if (6 === $right) {
                $right = 5;
            }
            for ($vert = 0; $vert < $s; $vert++) {
                for ($j = 0; $j < 2; $j++) {
                    $x      = $right - $j;
                    $upward = 0 === (($right + 1) & 2);
                    $y      = $upward ? $s - 1 - $vert : $vert;
                    if (!$this->function[$y][$x] && $i < $total) {
                        $this->modules[$y][$x] = (bool) (($data[$i >> 3] >> (7 - ($i & 7))) & 1);
                        $i++;
                    }
                }
            }
        }
    }

    /**
     * XOR a mask over the data modules.
     *
     * @param int $mask Mask 0–7.
     * @return void
     */
    private function mask($mask)
    {
        $s = $this->size;
        for ($y = 0; $y < $s; $y++) {
            for ($x = 0; $x < $s; $x++) {
                if ($this->function[$y][$x]) {
                    continue;
                }
                switch ($mask) {
                    case 0:
                        $inv = 0 === ($x + $y) % 2;
                        break;
                    case 1:
                        $inv = 0 === $y % 2;
                        break;
                    case 2:
                        $inv = 0 === $x % 3;
                        break;
                    case 3:
                        $inv = 0 === ($x + $y) % 3;
                        break;
                    case 4:
                        $inv = 0 === (intdiv($x, 3) + intdiv($y, 2)) % 2;
                        break;
                    case 5:
                        $inv = 0 === ($x * $y % 2 + $x * $y % 3);
                        break;
                    case 6:
                        $inv = 0 === ($x * $y % 2 + $x * $y % 3) % 2;
                        break;
                    default:
                        $inv = 0 === (($x + $y) % 2 + $x * $y % 3) % 2;
                }
                if ($inv) {
                    $this->modules[$y][$x] = !$this->modules[$y][$x];
                }
            }
        }
    }

    /**
     * Penalty score used to pick the mask.
     *
     * @return int
     */
    private function penalty()
    {
        $s     = $this->size;
        $m     = $this->modules;
        $score = 0;
        $dark  = 0;
        $lines = [];
        for ($y = 0; $y < $s; $y++) {
            $row = '';
            $col = '';
            for ($x = 0; $x < $s; $x++) {
                $row .= $m[$y][$x] ? '1' : '0';
                $col .= $m[$x][$y] ? '1' : '0';
                if ($m[$y][$x]) {
                    $dark++;
                }
                if ($x < $s - 1 && $y < $s - 1) {
                    $c = $m[$y][$x];
                    if ($c === $m[$y][$x + 1] && $c === $m[$y + 1][$x] && $c === $m[$y + 1][$x + 1]) {
                        $score += 3;
                    }
                }
            }
            $lines[] = $row;
            $lines[] = $col;
        }
        foreach ($lines as $line) {
            if (preg_match_all('/0{5,}|1{5,}/', $line, $runs)) {
                foreach ($runs[0] as $run) {
                    $score += 3 + strlen($run) - 5;
                }
            }
            $score += 40 * (substr_count($line, '10111010000') + substr_count($line, '00001011101'));
        }
        $total  = $s * $s;
        $k      = (int) ceil(abs($dark * 20 - $total * 10) / $total) - 1;
        $score += max(0, $k) * 10;
        return $score;
    }
}
