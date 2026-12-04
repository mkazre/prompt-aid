<?php

namespace App\Support\Pdf;

/**
 * A small PDF writer (A4, Helvetica, text / lines / boxes) with optional password protection
 * (PDF Standard Security Handler, revision 3, 128-bit RC4) — enough for payslips and certificates
 * without a third-party library. Coordinates are in points from the TOP-left corner.
 */
class SimplePdf
{
    public const WIDTH = 595.28;

    public const HEIGHT = 841.89;

    private const PAD = "\x28\xBF\x4E\x5E\x4E\x75\x8A\x41\x64\x00\x4E\x56\xFF\xFA\x01\x08\x2E\x2E\x00\xB6\xD0\x68\x3E\x80\x2F\x0C\xA9\xFE\x64\x53\x69\x7A";

    private const PERMISSIONS = -1852; // print + high-quality print; no editing or copying

    /** @var array<int, string> content stream per page */
    private array $pages = [];

    private const W_REGULAR = [278, 278, 355, 556, 556, 889, 667, 191, 333, 333, 389, 584, 278, 333, 278, 278, 556, 556, 556, 556, 556, 556, 556, 556, 556, 556,
        278, 278, 584, 584, 584, 556, 1015, 667, 667, 722, 722, 667, 611, 778, 722, 278, 500, 667, 556, 833, 722, 778, 667, 778, 722, 667, 611, 722, 667, 944,
        667, 667, 611, 278, 278, 278, 469, 556, 333, 556, 556, 500, 556, 556, 278, 556, 556, 222, 222, 500, 222, 833, 556, 556, 556, 556, 333, 500, 278, 556,
        500, 722, 500, 500, 500, 334, 260, 334, 584];

    private const W_BOLD = [278, 333, 474, 556, 556, 889, 722, 238, 333, 333, 389, 584, 278, 333, 278, 278, 556, 556, 556, 556, 556, 556, 556, 556, 556, 556,
        333, 333, 584, 584, 584, 611, 975, 722, 722, 722, 722, 667, 611, 778, 722, 278, 556, 722, 611, 833, 722, 778, 667, 778, 722, 667, 611, 722, 667, 944,
        667, 667, 611, 333, 278, 333, 584, 556, 333, 556, 611, 556, 611, 556, 333, 611, 611, 278, 278, 556, 278, 889, 611, 611, 611, 611, 389, 556, 333, 611,
        556, 778, 556, 556, 500, 389, 280, 389, 584];

    public function addPage(): static
    {
        $this->pages[] = '';

        return $this;
    }

    private function add(string $ops): void
    {
        if (! $this->pages) {
            $this->addPage();
        }
        $this->pages[count($this->pages) - 1] .= $ops."\n";
    }

    private static function enc(string $s): string
    {
        $s = @iconv('UTF-8', 'Windows-1252//TRANSLIT', $s) ?: preg_replace('/[^\x20-\x7E]/', '?', $s);

        return $s;
    }

    public static function textWidth(string $s, float $size, bool $bold = false): float
    {
        $w = 0;
        $table = $bold ? self::W_BOLD : self::W_REGULAR;
        foreach (str_split(self::enc($s)) as $ch) {
            $o = ord($ch);
            $w += ($o >= 32 && $o <= 126) ? $table[$o - 32] : 556;
        }

        return $w * $size / 1000;
    }

    /** @param  array{0:float,1:float,2:float}  $rgb  0–1 */
    public function text(float $x, float $y, string $s, float $size = 10, bool $bold = false, array $rgb = [0.06, 0.06, 0.07], string $align = 'left'): static
    {
        if ($align !== 'left') {
            $w = self::textWidth($s, $size, $bold);
            $x -= $align === 'right' ? $w : $w / 2;
        }
        $str = str_replace(['\\', '(', ')', "\r", "\n"], ['\\\\', '\\(', '\\)', '', ' '], self::enc($s));
        $this->add(sprintf('BT %.3F %.3F %.3F rg /%s %.2F Tf %.2F %.2F Td (%s) Tj ET', $rgb[0], $rgb[1], $rgb[2], $bold ? 'F2' : 'F1', $size, $x, self::HEIGHT - $y, $str));

        return $this;
    }

    /** Text that wraps at $width; returns the y below the last line. */
    public function paragraph(float $x, float $y, float $width, string $s, float $size = 9, bool $bold = false, array $rgb = [0.3, 0.3, 0.3], float $leading = 1.35): float
    {
        foreach (preg_split('/\R/', $s) as $para) {
            $line = '';
            foreach (preg_split('/\s+/', trim($para)) as $word) {
                $try = $line === '' ? $word : $line.' '.$word;
                if ($line !== '' && self::textWidth($try, $size, $bold) > $width) {
                    $this->text($x, $y, $line, $size, $bold, $rgb);
                    $y += $size * $leading;
                    $line = $word;
                } else {
                    $line = $try;
                }
            }
            if ($line !== '') {
                $this->text($x, $y, $line, $size, $bold, $rgb);
                $y += $size * $leading;
            }
        }

        return $y;
    }

    public function line(float $x1, float $y1, float $x2, float $y2, float $width = 0.5, array $rgb = [0.85, 0.85, 0.85]): static
    {
        $this->add(sprintf('%.3F %.3F %.3F RG %.2F w %.2F %.2F m %.2F %.2F l S', $rgb[0], $rgb[1], $rgb[2], $width, $x1, self::HEIGHT - $y1, $x2, self::HEIGHT - $y2));

        return $this;
    }

    public function rect(float $x, float $y, float $w, float $h, array $fill = [0.96, 0.96, 0.96], ?array $stroke = null): static
    {
        $op = sprintf('%.3F %.3F %.3F rg', $fill[0], $fill[1], $fill[2]);
        if ($stroke) {
            $op .= sprintf(' %.3F %.3F %.3F RG 0.5 w', $stroke[0], $stroke[1], $stroke[2]);
        }
        $this->add($op.sprintf(' %.2F %.2F %.2F %.2F re %s', $x, self::HEIGHT - $y - $h, $w, $h, $stroke ? 'B' : 'f'));

        return $this;
    }

    /** The PDF bytes; with a password the file only opens when it is entered. */
    public function output(?string $password = null, string $title = 'Document'): string
    {
        if (! $this->pages) {
            $this->addPage();
        }
        $fileId = md5(uniqid('', true).$title, true);
        $key = null;
        $encryptDict = null;
        if ($password !== null && $password !== '') {
            [$key, $o, $u] = $this->securityValues($password, bin2hex(random_bytes(16)), $fileId);
            $encryptDict = '<< /Filter /Standard /V 2 /R 3 /Length 128 /O <'.bin2hex($o).'> /U <'.bin2hex($u).'> /P '.self::PERMISSIONS.' >>';
        }

        $objects = [];
        $n = count($this->pages);
        // 1 catalog, 2 pages, 3 font regular, 4 font bold, then page+content pairs, then info, then encrypt
        $kids = [];
        for ($i = 0; $i < $n; $i++) {
            $kids[] = (5 + $i * 2).' 0 R';
        }
        $objects[1] = '<< /Type /Catalog /Pages 2 0 R >>';
        $objects[2] = '<< /Type /Pages /Kids ['.implode(' ', $kids).'] /Count '.$n.' >>';
        $objects[3] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>';
        $objects[4] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>';
        foreach ($this->pages as $i => $content) {
            $pageNo = 5 + $i * 2;
            $contentNo = $pageNo + 1;
            $objects[$pageNo] = '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 '.self::WIDTH.' '.self::HEIGHT.'] /Resources << /Font << /F1 3 0 R /F2 4 0 R >> >> /Contents '.$contentNo.' 0 R >>';
            $stream = $key ? $this->rc4($this->objectKey($key, $contentNo), $content) : $content;
            $objects[$contentNo] = '<< /Length '.strlen($stream).' >>'."\nstream\n".$stream."\nendstream";
        }
        $infoNo = 5 + $n * 2;
        $titleBytes = $key ? $this->rc4($this->objectKey($key, $infoNo), self::enc($title)) : self::enc($title);
        $objects[$infoNo] = '<< /Title <'.bin2hex($titleBytes).'> /Producer <'.bin2hex($key ? $this->rc4($this->objectKey($key, $infoNo), 'Prompt Aid') : 'Prompt Aid').'> >>';
        $encNo = null;
        if ($encryptDict) {
            $encNo = $infoNo + 1;
            $objects[$encNo] = $encryptDict;
        }

        $pdf = "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n";
        $offsets = [];
        foreach ($objects as $num => $body) {
            $offsets[$num] = strlen($pdf);
            $pdf .= $num." 0 obj\n".$body."\nendobj\n";
        }
        $xref = strlen($pdf);
        $max = max(array_keys($objects));
        $pdf .= "xref\n0 ".($max + 1)."\n0000000000 65535 f \n";
        for ($i = 1; $i <= $max; $i++) {
            $pdf .= sprintf("%010d 00000 n \n", $offsets[$i] ?? 0);
        }
        $id = bin2hex($fileId);
        $pdf .= 'trailer << /Size '.($max + 1).' /Root 1 0 R /Info '.$infoNo.' 0 R'.($encNo ? ' /Encrypt '.$encNo.' 0 R' : '').' /ID [<'.$id.'> <'.$id.'>] >>'
            ."\nstartxref\n".$xref."\n%%EOF\n";

        return $pdf;
    }

    /** @return array{0:string,1:string,2:string} [file key, O, U] — PDF 1.4 algorithms 2, 3 and 5 (revision 3, 128-bit). */
    private function securityValues(string $userPassword, string $ownerPassword, string $fileId): array
    {
        $pad = fn (string $p) => substr(substr(self::enc($p), 0, 32).self::PAD, 0, 32);
        // O entry
        $h = md5($pad($ownerPassword), true);
        for ($i = 0; $i < 50; $i++) {
            $h = md5($h, true);
        }
        $o = $this->rc4($h, $pad($userPassword));
        for ($i = 1; $i <= 19; $i++) {
            $o = $this->rc4($this->xorKey($h, $i), $o);
        }
        // File key
        $key = md5($pad($userPassword).$o.pack('V', self::PERMISSIONS & 0xFFFFFFFF).$fileId, true);
        for ($i = 0; $i < 50; $i++) {
            $key = md5($key, true);
        }
        // U entry
        $u = $this->rc4($key, md5(self::PAD.$fileId, true));
        for ($i = 1; $i <= 19; $i++) {
            $u = $this->rc4($this->xorKey($key, $i), $u);
        }

        return [$key, $o, $u.str_repeat("\0", 16)];
    }

    private function xorKey(string $key, int $i): string
    {
        $out = '';
        foreach (str_split($key) as $c) {
            $out .= chr(ord($c) ^ $i);
        }

        return $out;
    }

    private function objectKey(string $key, int $num, int $gen = 0): string
    {
        return substr(md5($key.substr(pack('V', $num), 0, 3).substr(pack('V', $gen), 0, 2), true), 0, 16);
    }

    private function rc4(string $key, string $data): string
    {
        $s = range(0, 255);
        $j = 0;
        $kl = strlen($key);
        for ($i = 0; $i < 256; $i++) {
            $j = ($j + $s[$i] + ord($key[$i % $kl])) & 255;
            [$s[$i], $s[$j]] = [$s[$j], $s[$i]];
        }
        $i = $j = 0;
        $out = '';
        $len = strlen($data);
        for ($k = 0; $k < $len; $k++) {
            $i = ($i + 1) & 255;
            $j = ($j + $s[$i]) & 255;
            [$s[$i], $s[$j]] = [$s[$j], $s[$i]];
            $out .= chr(ord($data[$k]) ^ $s[($s[$i] + $s[$j]) & 255]);
        }

        return $out;
    }
}
