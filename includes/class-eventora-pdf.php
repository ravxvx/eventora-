<?php
/**
 * A small PDF writer for tickets and certificates: text in an embedded
 * Unicode TrueType font, rectangles (also rounded), lines, QR codes and
 * JPEG/PNG images. No external library.
 *
 * Coordinates are in points (1/72 inch) from the top-left corner.
 *
 * @package Eventora
 */

if (!defined('ABSPATH')) {
    exit;
}

class Eventora_PDF
{
    /** @var float */
    private $w;

    /** @var float */
    private $h;

    /** @var string[] Page content streams. */
    private $pages = [];

    /** @var array Fonts: key => parsed font + used glyphs. */
    private $fonts = [];

    /** @var array Images: key => data. */
    private $images = [];

    /** @var array Document info. */
    private $info = [];

    /**
     * New document.
     *
     * @param float $w Page width (pt). A4 portrait is 595 x 842.
     * @param float $h Page height (pt).
     */
    public function __construct($w = 595.28, $h = 841.89)
    {
        $this->w = (float) $w;
        $this->h = (float) $h;
        $this->font('regular', EVENTORA_DIR . 'assets/fonts/eventora-sans.ttf');
        $this->font('bold', EVENTORA_DIR . 'assets/fonts/eventora-sans-bold.ttf');
    }

    /**
     * Title and author.
     *
     * @param string $title  Title.
     * @param string $author Author.
     * @return void
     */
    public function set_info($title, $author = '')
    {
        $this->info = [
            'title'  => $title,
            'author' => $author,
        ];
    }

    /**
     * Start a page.
     *
     * @return void
     */
    public function add_page()
    {
        $this->pages[] = '';
    }

    /**
     * Page width.
     *
     * @return float
     */
    public function width()
    {
        return $this->w;
    }

    /**
     * Page height.
     *
     * @return float
     */
    public function height()
    {
        return $this->h;
    }

    /**
     * Append drawing operators to the current page.
     *
     * @param string $ops Operators.
     * @return void
     */
    private function out($ops)
    {
        if (!$this->pages) {
            $this->add_page();
        }
        $this->pages[count($this->pages) - 1] .= $ops . "\n";
    }

    /**
     * Number for the content stream.
     *
     * @param float $n Number.
     * @return string
     */
    private static function n($n)
    {
        $s = number_format((float) $n, 3, '.', '');
        return rtrim(rtrim($s, '0'), '.');
    }

    /**
     * "#rrggbb" to PDF colour components.
     *
     * @param string $hex Colour.
     * @return string
     */
    private static function rgb($hex)
    {
        $hex = ltrim((string) $hex, '#');
        if (3 === strlen($hex)) {
            $hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
        }
        if (!preg_match('/^[0-9a-f]{6}$/i', $hex)) {
            $hex = '000000';
        }
        return self::n(hexdec(substr($hex, 0, 2)) / 255) . ' ' . self::n(hexdec(substr($hex, 2, 2)) / 255) . ' ' . self::n(hexdec(substr($hex, 4, 2)) / 255);
    }

    /* ------------------------------------------------------------------
     * Shapes
     * ------------------------------------------------------------------ */

    /**
     * Rectangle, optionally with rounded corners.
     *
     * @param float       $x      Left.
     * @param float       $y      Top.
     * @param float       $w      Width.
     * @param float       $h      Height.
     * @param string|null $fill   Fill colour.
     * @param string|null $stroke Line colour.
     * @param float       $r      Corner radius.
     * @param float       $lw     Line width.
     * @return void
     */
    public function rect($x, $y, $w, $h, $fill = null, $stroke = null, $r = 0, $lw = 1)
    {
        $ops = 'q ';
        if ($fill) {
            $ops .= self::rgb($fill) . ' rg ';
        }
        if ($stroke) {
            $ops .= self::rgb($stroke) . ' RG ' . self::n($lw) . ' w ';
        }
        $y0 = $this->h - $y - $h;
        $r  = min((float) $r, $w / 2, $h / 2);
        if ($r <= 0) {
            $ops .= self::n($x) . ' ' . self::n($y0) . ' ' . self::n($w) . ' ' . self::n($h) . ' re ';
        } else {
            $k   = 0.5523 * $r;
            $x1  = $x + $w;
            $y1  = $y0 + $h;
            $ops .= self::n($x + $r) . ' ' . self::n($y0) . ' m '
                . self::n($x1 - $r) . ' ' . self::n($y0) . ' l '
                . self::n($x1 - $r + $k) . ' ' . self::n($y0) . ' ' . self::n($x1) . ' ' . self::n($y0 + $r - $k) . ' ' . self::n($x1) . ' ' . self::n($y0 + $r) . ' c '
                . self::n($x1) . ' ' . self::n($y1 - $r) . ' l '
                . self::n($x1) . ' ' . self::n($y1 - $r + $k) . ' ' . self::n($x1 - $r + $k) . ' ' . self::n($y1) . ' ' . self::n($x1 - $r) . ' ' . self::n($y1) . ' c '
                . self::n($x + $r) . ' ' . self::n($y1) . ' l '
                . self::n($x + $r - $k) . ' ' . self::n($y1) . ' ' . self::n($x) . ' ' . self::n($y1 - $r + $k) . ' ' . self::n($x) . ' ' . self::n($y1 - $r) . ' c '
                . self::n($x) . ' ' . self::n($y0 + $r) . ' l '
                . self::n($x) . ' ' . self::n($y0 + $r - $k) . ' ' . self::n($x + $r - $k) . ' ' . self::n($y0) . ' ' . self::n($x + $r) . ' ' . self::n($y0) . ' c h ';
        }
        $ops .= ($fill && $stroke) ? 'B' : ($fill ? 'f' : 'S');
        $this->out($ops . ' Q');
    }

    /**
     * Straight line.
     *
     * @param float  $x1    From x.
     * @param float  $y1    From y.
     * @param float  $x2    To x.
     * @param float  $y2    To y.
     * @param string $color Colour.
     * @param float  $lw    Width.
     * @param bool   $dash  Dashed.
     * @return void
     */
    public function line($x1, $y1, $x2, $y2, $color = '#cccccc', $lw = 1, $dash = false)
    {
        $this->out('q ' . self::rgb($color) . ' RG ' . self::n($lw) . ' w ' . ($dash ? '[4 3] 0 d ' : '') . self::n($x1) . ' ' . self::n($this->h - $y1) . ' m ' . self::n($x2) . ' ' . self::n($this->h - $y2) . ' l S Q');
    }

    /**
     * Circle.
     *
     * @param float  $cx   Centre x.
     * @param float  $cy   Centre y.
     * @param float  $r    Radius.
     * @param string $fill Colour.
     * @return void
     */
    public function circle($cx, $cy, $r, $fill)
    {
        $this->rect($cx - $r, $cy - $r, 2 * $r, 2 * $r, $fill, null, $r);
    }

    /**
     * QR code from Eventora_QR::matrix().
     *
     * @param string $text  Encoded text.
     * @param float  $x     Left.
     * @param float  $y     Top.
     * @param float  $size  Size including the quiet zone.
     * @param string $color Colour.
     * @return void
     */
    public function qr($text, $x, $y, $size, $color = '#000000')
    {
        $m = Eventora_QR::matrix($text);
        if (!$m) {
            return;
        }
        $count = count($m);
        $cell  = $size / ($count + 8);
        $ops   = 'q ' . self::rgb($color) . ' rg ';
        foreach ($m as $r => $row) {
            foreach ($row as $c => $on) {
                if ($on) {
                    $ops .= self::n($x + (4 + $c) * $cell) . ' ' . self::n($this->h - $y - (5 + $r) * $cell) . ' ' . self::n($cell + 0.02) . ' ' . self::n($cell + 0.02) . ' re ';
                }
            }
        }
        $this->out($ops . 'f Q');
    }

    /**
     * Image from a file (JPEG or PNG without transparency is best).
     *
     * @param string $file Path.
     * @param float  $x    Left.
     * @param float  $y    Top.
     * @param float  $w    Width.
     * @param float  $h    Height (0 keeps the ratio).
     * @return bool
     */
    public function image($file, $x, $y, $w, $h = 0)
    {
        $data = $this->load_image($file);
        if (!$data) {
            return false;
        }
        $key = 'Im' . (count($this->images) + 1);
        $this->images[$key] = $data;
        if ($h <= 0) {
            $h = $w * $data['h'] / max(1, $data['w']);
        }
        $this->out('q ' . self::n($w) . ' 0 0 ' . self::n($h) . ' ' . self::n($x) . ' ' . self::n($this->h - $y - $h) . ' cm /' . $key . ' Do Q');
        return true;
    }

    /**
     * Read an image as JPEG bytes (PNG and others are converted with GD).
     *
     * @param string $file Path.
     * @return array|null w, h, data, gray.
     */
    private function load_image($file)
    {
        if (!is_readable($file)) {
            return null;
        }
        $info = @getimagesize($file); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- broken files are skipped.
        if (!$info) {
            return null;
        }
        if (IMAGETYPE_JPEG === $info[2] && (!isset($info['channels']) || 3 === (int) $info['channels'])) {
            return [
                'w'    => (int) $info[0],
                'h'    => (int) $info[1],
                'data' => (string) file_get_contents($file), // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local file.
            ];
        }
        if (!function_exists('imagecreatefromstring')) {
            return null;
        }
        $src = @imagecreatefromstring((string) file_get_contents($file)); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local file.
        if (!$src) {
            return null;
        }
        $w   = imagesx($src);
        $h   = imagesy($src);
        $dst = imagecreatetruecolor($w, $h);
        imagefill($dst, 0, 0, imagecolorallocate($dst, 255, 255, 255));
        imagecopy($dst, $src, 0, 0, 0, 0, $w, $h);
        ob_start();
        imagejpeg($dst, null, 88);
        $jpg = (string) ob_get_clean();
        return [
            'w'    => $w,
            'h'    => $h,
            'data' => $jpg,
        ];
    }

    /* ------------------------------------------------------------------
     * Text
     * ------------------------------------------------------------------ */

    /**
     * Text width.
     *
     * @param string $text Text.
     * @param float  $size Size.
     * @param bool   $bold Bold.
     * @return float
     */
    public function text_width($text, $size, $bold = false)
    {
        $f = $this->fonts[$bold ? 'bold' : 'regular'];
        $w = 0;
        foreach (self::chars($text) as $cp) {
            $gid = $f['cmap'][$cp] ?? 0;
            $w  += $f['widths'][$gid] ?? $f['widths'][0];
        }
        return $w * $size / $f['upem'];
    }

    /**
     * Draw one line of text.
     *
     * @param string $text  Text.
     * @param float  $x     X (left, centre or right edge by $align).
     * @param float  $y     Baseline from the top.
     * @param float  $size  Size.
     * @param bool   $bold  Bold.
     * @param string $color Colour.
     * @param string $align left|center|right.
     * @param float  $spacing Letter spacing.
     * @return void
     */
    public function text($text, $x, $y, $size = 11, $bold = false, $color = '#111111', $align = 'left', $spacing = 0)
    {
        $text = (string) $text;
        if ('' === $text) {
            return;
        }
        $key = $bold ? 'bold' : 'regular';
        $w   = $this->text_width($text, $size, $bold) + $spacing * max(0, self::len($text) - 1);
        if ('center' === $align) {
            $x -= $w / 2;
        } elseif ('right' === $align) {
            $x -= $w;
        }
        $hex = '';
        foreach (self::chars($text) as $cp) {
            $gid = $this->fonts[$key]['cmap'][$cp] ?? 0;
            $this->fonts[$key]['used'][$gid] = $cp;
            $hex .= sprintf('%04X', $gid);
        }
        $font = 'bold' === $key ? 'F2' : 'F1';
        $this->out('BT ' . self::rgb($color) . ' rg /' . $font . ' ' . self::n($size) . ' Tf ' . ($spacing ? self::n($spacing) . ' Tc ' : '') . self::n($x) . ' ' . self::n($this->h - $y) . ' Td <' . $hex . '> Tj ET');
    }

    /**
     * Wrap text into lines that fit a width.
     *
     * @param string $text  Text.
     * @param float  $width Width.
     * @param float  $size  Size.
     * @param bool   $bold  Bold.
     * @return string[]
     */
    public function wrap($text, $width, $size, $bold = false)
    {
        $lines = [];
        foreach (preg_split('/\r\n|\r|\n/', (string) $text) as $para) {
            $line = '';
            foreach (preg_split('/\s+/u', trim($para)) as $word) {
                $try = '' === $line ? $word : $line . ' ' . $word;
                if ('' !== $line && $this->text_width($try, $size, $bold) > $width) {
                    $lines[] = $line;
                    $line    = $word;
                } else {
                    $line = $try;
                }
            }
            $lines[] = $line;
        }
        return $lines;
    }

    /**
     * Draw wrapped text; returns the y after the last line.
     *
     * @param string $text   Text.
     * @param float  $x      X.
     * @param float  $y      First baseline.
     * @param float  $width  Width.
     * @param float  $size   Size.
     * @param bool   $bold   Bold.
     * @param string $color  Colour.
     * @param string $align  Alignment.
     * @param float  $lh     Line height factor.
     * @param int    $max    Most lines (0 = all).
     * @return float
     */
    public function paragraph($text, $x, $y, $width, $size = 11, $bold = false, $color = '#111111', $align = 'left', $lh = 1.35, $max = 0)
    {
        $lines = $this->wrap($text, $width, $size, $bold);
        if ($max > 0 && count($lines) > $max) {
            $lines = array_slice($lines, 0, $max);
            $last  = $lines[$max - 1];
            while ('' !== $last && $this->text_width($last . '…', $size, $bold) > $width) {
                $last = self::substr($last, 0, self::len($last) - 1);
            }
            $lines[$max - 1] = rtrim($last) . '…';
        }
        $ax = 'center' === $align ? $x + $width / 2 : ('right' === $align ? $x + $width : $x);
        foreach ($lines as $line) {
            $this->text($line, $ax, $y, $size, $bold, $color, $align);
            $y += $size * $lh;
        }
        return $y;
    }

    /**
     * Unicode code points of a UTF-8 string.
     *
     * @param string $text Text.
     * @return int[]
     */
    private static function chars($text)
    {
        $out = [];
        $len = strlen($text);
        for ($i = 0; $i < $len; $i++) {
            $c = ord($text[$i]);
            if ($c < 0x80) {
                $out[] = $c;
            } elseif (($c & 0xE0) === 0xC0 && $i + 1 < $len) {
                $out[] = (($c & 0x1F) << 6) | (ord($text[++$i]) & 0x3F);
            } elseif (($c & 0xF0) === 0xE0 && $i + 2 < $len) {
                $out[] = (($c & 0x0F) << 12) | ((ord($text[++$i]) & 0x3F) << 6) | (ord($text[++$i]) & 0x3F);
            } elseif (($c & 0xF8) === 0xF0 && $i + 3 < $len) {
                $out[] = (($c & 0x07) << 18) | ((ord($text[++$i]) & 0x3F) << 12) | ((ord($text[++$i]) & 0x3F) << 6) | (ord($text[++$i]) & 0x3F);
            }
        }
        return $out;
    }

    /**
     * Length in characters.
     *
     * @param string $text Text.
     * @return int
     */
    private static function len($text)
    {
        return count(self::chars($text));
    }

    /**
     * Characters $start..$start+$len.
     *
     * @param string $text  Text.
     * @param int    $start Start.
     * @param int    $len   Length.
     * @return string
     */
    private static function substr($text, $start, $len)
    {
        return function_exists('mb_substr') ? mb_substr($text, $start, $len, 'UTF-8') : substr($text, $start, $len);
    }

    /* ------------------------------------------------------------------
     * TrueType
     * ------------------------------------------------------------------ */

    /**
     * Load a TrueType font (cmap format 4, metrics).
     *
     * @param string $key  Key.
     * @param string $file Path.
     * @return void
     */
    private function font($key, $file)
    {
        $data = (string) file_get_contents($file); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- bundled font.
        $u16  = static function ($o) use ($data) {
            return unpack('n', substr($data, $o, 2))[1];
        };
        $s16  = static function ($o) use ($u16) {
            $v = $u16($o);
            return $v >= 0x8000 ? $v - 0x10000 : $v;
        };
        $u32  = static function ($o) use ($data) {
            return unpack('N', substr($data, $o, 4))[1];
        };
        $tables = [];
        $num    = $u16(4);
        for ($i = 0; $i < $num; $i++) {
            $o = 12 + 16 * $i;
            $tables[substr($data, $o, 4)] = $u32($o + 8);
        }
        $head  = $tables['head'];
        $upem  = $u16($head + 18);
        $bbox  = [$s16($head + 36), $s16($head + 38), $s16($head + 40), $s16($head + 42)];
        $hhea  = $tables['hhea'];
        $asc   = $s16($hhea + 4);
        $desc  = $s16($hhea + 6);
        $nhm   = $u16($hhea + 34);
        $glyphs = $u16($tables['maxp'] + 4);
        $widths = [];
        $last   = 0;
        for ($g = 0; $g < $glyphs; $g++) {
            if ($g < $nhm) {
                $last = $u16($tables['hmtx'] + 4 * $g);
            }
            $widths[$g] = $last;
        }
        // cmap: Windows Unicode BMP, format 4.
        $cmap  = [];
        $cbase = $tables['cmap'];
        $count = $u16($cbase + 2);
        for ($i = 0; $i < $count; $i++) {
            $pid = $u16($cbase + 4 + 8 * $i);
            $eid = $u16($cbase + 6 + 8 * $i);
            $off = $cbase + $u32($cbase + 8 + 8 * $i);
            if (3 !== $pid || 1 !== $eid || 4 !== $u16($off)) {
                continue;
            }
            $segx2  = $u16($off + 6);
            $ends   = $off + 14;
            $starts = $ends + $segx2 + 2;
            $deltas = $starts + $segx2;
            $ranges = $deltas + $segx2;
            for ($s = 0; $s < $segx2 / 2; $s++) {
                $end   = $u16($ends + 2 * $s);
                $start = $u16($starts + 2 * $s);
                $delta = $u16($deltas + 2 * $s);
                $range = $u16($ranges + 2 * $s);
                for ($c = $start; $c <= $end && 0xFFFF !== $c; $c++) {
                    if (0 === $range) {
                        $gid = ($c + $delta) & 0xFFFF;
                    } else {
                        $gid = $u16($ranges + 2 * $s + $range + 2 * ($c - $start));
                        if (0 !== $gid) {
                            $gid = ($gid + $delta) & 0xFFFF;
                        }
                    }
                    if ($gid) {
                        $cmap[$c] = $gid;
                    }
                }
            }
            break;
        }
        $this->fonts[$key] = [
            'data'   => $data,
            'upem'   => $upem,
            'bbox'   => $bbox,
            'asc'    => $asc,
            'desc'   => $desc,
            'widths' => $widths,
            'cmap'   => $cmap,
            'used'   => [0 => 0],
            'name'   => 'bold' === $key ? 'EventoraSans-Bold' : 'EventoraSans',
        ];
    }

    /* ------------------------------------------------------------------
     * Output
     * ------------------------------------------------------------------ */

    /**
     * PDF string escape.
     *
     * @param string $s Text.
     * @return string
     */
    private static function pdf_string($s)
    {
        // UTF-16BE with BOM, as hex.
        $hex = 'FEFF';
        foreach (self::chars($s) as $cp) {
            if ($cp > 0xFFFF) {
                $cp  -= 0x10000;
                $hex .= sprintf('%04X%04X', 0xD800 | ($cp >> 10), 0xDC00 | ($cp & 0x3FF));
            } else {
                $hex .= sprintf('%04X', $cp);
            }
        }
        return '<' . $hex . '>';
    }

    /**
     * The finished PDF.
     *
     * @return string
     */
    public function output()
    {
        if (!$this->pages) {
            $this->add_page();
        }
        $objs = [];
        $add  = static function ($body) use (&$objs) {
            $objs[] = $body;
            return count($objs);
        };
        $catalog = $add(''); // Filled in later.
        $pages   = $add('');

        // Fonts.
        $font_refs = [];
        foreach (['regular' => 'F1', 'bold' => 'F2'] as $key => $res) {
            $f      = $this->fonts[$key];
            $scale  = 1000 / $f['upem'];
            $stream = gzcompress($f['data']);
            $file   = $add('<< /Length ' . strlen($stream) . ' /Length1 ' . strlen($f['data']) . " /Filter /FlateDecode >>\nstream\n" . $stream . "\nendstream");
            $desc   = $add('<< /Type /FontDescriptor /FontName /' . $f['name'] . ' /Flags 32 /FontBBox [' . implode(' ', array_map(static function ($v) use ($scale) { return (int) round($v * $scale); }, $f['bbox'])) . '] /ItalicAngle 0 /Ascent ' . (int) round($f['asc'] * $scale) . ' /Descent ' . (int) round($f['desc'] * $scale) . ' /CapHeight ' . (int) round($f['asc'] * $scale * 0.7) . ' /StemV 80 /FontFile2 ' . $file . ' 0 R >>');
            ksort($f['used']);
            $w = '';
            foreach ($f['used'] as $gid => $cp) {
                $w .= $gid . ' [' . (int) round($f['widths'][$gid] * $scale) . '] ';
            }
            $cid = $add('<< /Type /Font /Subtype /CIDFontType2 /BaseFont /' . $f['name'] . ' /CIDSystemInfo << /Registry (Adobe) /Ordering (Identity) /Supplement 0 >> /FontDescriptor ' . $desc . ' 0 R /DW ' . (int) round($f['widths'][0] * $scale) . ' /W [' . $w . '] /CIDToGIDMap /Identity >>');
            // ToUnicode, so text can be copied and searched.
            $map = '';
            $n   = 0;
            $chunks = [];
            foreach ($f['used'] as $gid => $cp) {
                if (!$gid) {
                    continue;
                }
                $map .= sprintf("<%04X> <%04X>\n", $gid, $cp);
                if (++$n >= 100) {
                    $chunks[] = $n . " beginbfchar\n" . $map . 'endbfchar';
                    $map = '';
                    $n   = 0;
                }
            }
            if ($n) {
                $chunks[] = $n . " beginbfchar\n" . $map . 'endbfchar';
            }
            $cmap = "/CIDInit /ProcSet findresource begin\n12 dict begin\nbegincmap\n/CIDSystemInfo << /Registry (Adobe) /Ordering (UCS) /Supplement 0 >> def\n/CMapName /Adobe-Identity-UCS def\n/CMapType 2 def\n1 begincodespacerange\n<0000> <FFFF>\nendcodespacerange\n" . implode("\n", $chunks) . "\nendcmap\nCMapName currentdict /CMap defineresource pop\nend\nend";
            $tu   = $add('<< /Length ' . strlen($cmap) . " >>\nstream\n" . $cmap . "\nendstream");
            $font_refs[$res] = $add('<< /Type /Font /Subtype /Type0 /BaseFont /' . $f['name'] . ' /Encoding /Identity-H /DescendantFonts [' . $cid . ' 0 R] /ToUnicode ' . $tu . ' 0 R >>');
        }
        $img_refs = [];
        foreach ($this->images as $key => $img) {
            $img_refs[$key] = $add('<< /Type /XObject /Subtype /Image /Width ' . $img['w'] . ' /Height ' . $img['h'] . ' /ColorSpace /DeviceRGB /BitsPerComponent 8 /Filter /DCTDecode /Length ' . strlen($img['data']) . " >>\nstream\n" . $img['data'] . "\nendstream");
        }
        $res = '<< /Font << ';
        foreach ($font_refs as $name => $ref) {
            $res .= '/' . $name . ' ' . $ref . ' 0 R ';
        }
        $res .= '>>';
        if ($img_refs) {
            $res .= ' /XObject << ';
            foreach ($img_refs as $name => $ref) {
                $res .= '/' . $name . ' ' . $ref . ' 0 R ';
            }
            $res .= '>>';
        }
        $res .= ' >>';
        $kids = [];
        foreach ($this->pages as $content) {
            $stream  = gzcompress($content);
            $c       = $add('<< /Length ' . strlen($stream) . " /Filter /FlateDecode >>\nstream\n" . $stream . "\nendstream");
            $kids[]  = $add('<< /Type /Page /Parent ' . $pages . ' 0 R /MediaBox [0 0 ' . self::n($this->w) . ' ' . self::n($this->h) . '] /Resources ' . $res . ' /Contents ' . $c . ' 0 R >>');
        }
        $objs[$pages - 1]   = '<< /Type /Pages /Kids [' . implode(' ', array_map(static function ($k) { return $k . ' 0 R'; }, $kids)) . '] /Count ' . count($kids) . ' >>';
        $objs[$catalog - 1] = '<< /Type /Catalog /Pages ' . $pages . ' 0 R >>';
        $info = $add('<< /Producer (Eventora) /CreationDate (D:' . gmdate('YmdHis') . 'Z)' . (!empty($this->info['title']) ? ' /Title ' . self::pdf_string($this->info['title']) : '') . (!empty($this->info['author']) ? ' /Author ' . self::pdf_string($this->info['author']) : '') . ' >>');

        $pdf     = "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n";
        $offsets = [];
        foreach ($objs as $i => $body) {
            $offsets[$i + 1] = strlen($pdf);
            $pdf .= ($i + 1) . " 0 obj\n" . $body . "\nendobj\n";
        }
        $xref = strlen($pdf);
        $pdf .= 'xref' . "\n0 " . (count($objs) + 1) . "\n0000000000 65535 f \n";
        foreach ($offsets as $o) {
            $pdf .= sprintf("%010d 00000 n \n", $o);
        }
        $pdf .= "trailer\n<< /Size " . (count($objs) + 1) . ' /Root ' . $catalog . ' 0 R /Info ' . $info . " 0 R >>\nstartxref\n" . $xref . "\n%%EOF\n";
        return $pdf;
    }
}
