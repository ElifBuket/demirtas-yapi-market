<?php
declare(strict_types=1);

namespace App\Services;

/**
 * Bağımlılıksız küçük PDF yazıcı (A4, Helvetica, yalnızca metin ve çizgi). Hosting'e kütüphane kurmadan ekstre PDF'i üretmek için.
 * Türkçe harfler (ğ ş ı İ Ğ Ş) standart fontun /Differences kodlamasıyla gösterilir; ₺ yerine "TL" yazılır.
 */
final class Pdf
{
    public const W = 595.28, H = 841.89;
    /** Helvetica genişlikleri (1000 birim), ASCII 32..126 */
    private const GEN = [278,278,355,556,556,889,667,191,333,333,389,584,278,333,278,278,556,556,556,556,556,556,556,556,556,556,278,278,584,584,584,556,1015,667,667,722,722,667,611,778,722,278,500,667,556,833,722,778,667,778,722,667,611,722,667,944,667,667,611,278,278,278,469,556,333,556,556,500,556,556,278,556,556,222,222,500,222,833,556,556,556,556,333,500,278,556,500,722,500,500,500,334,260,334,584];
    private const TR = ['ğ' => "\x01", 'Ğ' => "\x02", 'ş' => "\x03", 'Ş' => "\x04", 'ı' => "\x05", 'İ' => "\x06"];
    private const TR_TABAN = ["\x01" => 556, "\x02" => 778, "\x03" => 500, "\x04" => 667, "\x05" => 222, "\x06" => 278];

    /** @var list<string> */
    private array $sayfalar = [];
    private string $akis = '';

    public function __construct(private string $baslik = '') { $this->yeniSayfa(); }

    public function yeniSayfa(): void
    {
        if ($this->akis !== '') $this->sayfalar[] = $this->akis;
        $this->akis = '';
    }

    /** UTF-8 → PDF tek bayt kodlaması (Latin-1 + 6 Türkçe harf). */
    public static function kodla(string $s): string
    {
        $s = strtr($s, self::TR);
        $s = str_replace(['₺', '€', '–', '—', '’', '‘', '“', '”', '·', '…'], ['TL', 'EUR', '-', '-', "'", "'", '"', '"', "\xB7", '...'], $s);
        $o = '';
        foreach (preg_split('//u', $s, -1, PREG_SPLIT_NO_EMPTY) ?: [] as $ch) {
            $n = mb_ord($ch, 'UTF-8');
            $o .= $n < 256 ? chr($n) : '?';
        }
        return $o;
    }

    public static function genislik(string $kodlu, float $punto): float
    {
        $w = 0;
        for ($i = 0, $n = strlen($kodlu); $i < $n; $i++) {
            $c = $kodlu[$i]; $b = ord($c);
            if ($b >= 32 && $b <= 126) $w += self::GEN[$b - 32];
            elseif (isset(self::TR_TABAN[$c])) $w += self::TR_TABAN[$c];
            elseif (str_contains("çÇöÖüÜâîû", mb_convert_encoding($c, 'UTF-8', 'ISO-8859-1'))) $w += 600;
            else $w += 556;
        }
        return $w * $punto / 1000;
    }

    /** Metin yazar. $hiza: 'sol' | 'sag' ($x sağ kenar). Sığmazsa sonu "..." ile kısaltılır ($maks pt). */
    public function metin(float $x, float $y, string $s, float $punto = 10, bool $kalin = false, string $hiza = 'sol', ?float $maks = null): void
    {
        $k = self::kodla($s);
        if ($maks !== null && self::genislik($k, $punto) > $maks) {
            while ($k !== '' && self::genislik($k . '...', $punto) > $maks) $k = substr($k, 0, -1);
            $k .= '...';
        }
        if ($hiza === 'sag') $x -= self::genislik($k, $punto);
        $esc = strtr($k, ['\\' => '\\\\', '(' => '\\(', ')' => '\\)', "\r" => '', "\n" => ' ']);
        $this->akis .= sprintf("BT /%s %.2F Tf %.2F %.2F Td (%s) Tj ET\n", $kalin ? 'F2' : 'F1', $punto, $x, $y, $esc);
    }

    public function cizgi(float $x1, float $y1, float $x2, float $y2, float $kalinlik = 0.5): void
    {
        $this->akis .= sprintf("%.2F w %.2F %.2F m %.2F %.2F l S\n", $kalinlik, $x1, $y1, $x2, $y2);
    }

    public function cikti(): string
    {
        $this->yeniSayfa();
        $n = count($this->sayfalar);
        $obj = [];
        $obj[1] = '<< /Type /Catalog /Pages 2 0 R >>';
        $kids = [];
        for ($i = 0; $i < $n; $i++) $kids[] = (5 + $i * 2) . ' 0 R';
        $obj[2] = '<< /Type /Pages /Kids [' . implode(' ', $kids) . '] /Count ' . $n . ' >>';
        $enc = '<< /Type /Encoding /BaseEncoding /WinAnsiEncoding /Differences [1 /gbreve /Gbreve /scedilla /Scedilla /dotlessi /Idotaccent] >>';
        $obj[3] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding ' . $enc . ' >>';
        $obj[4] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding ' . $enc . ' >>';
        foreach ($this->sayfalar as $i => $akis) {
            $p = 5 + $i * 2;
            $obj[$p] = '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 ' . self::W . ' ' . self::H . '] /Resources << /Font << /F1 3 0 R /F2 4 0 R >> >> /Contents ' . ($p + 1) . ' 0 R >>';
            $obj[$p + 1] = '<< /Length ' . strlen($akis) . " >>\nstream\n" . $akis . 'endstream';
        }
        $info = count($obj) + 1;
        $obj[$info] = '<< /Title (' . strtr(self::kodla($this->baslik), ['\\' => '\\\\', '(' => '\\(', ')' => '\\)']) . ') /Producer (Demirtas Yapi Market) >>';
        $pdf = "%PDF-1.4\n"; $konum = [];
        foreach ($obj as $no => $govde) { $konum[$no] = strlen($pdf); $pdf .= $no . " 0 obj\n" . $govde . "\nendobj\n"; }
        $xref = strlen($pdf);
        $pdf .= "xref\n0 " . ($info + 1) . "\n0000000000 65535 f \n";
        for ($i = 1; $i <= $info; $i++) $pdf .= sprintf("%010d 00000 n \n", $konum[$i]);
        return $pdf . "trailer\n<< /Size " . ($info + 1) . ' /Root 1 0 R /Info ' . $info . " 0 R >>\nstartxref\n" . $xref . "\n%%EOF\n";
    }
}
