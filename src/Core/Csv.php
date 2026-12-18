<?php
declare(strict_types=1);

namespace App\Core;

/** Excel'in Türkçe sürümünde doğrudan açılan CSV (UTF-8 BOM, ; ayracı). Formül enjeksiyonuna karşı = + - @ ile başlayan metinlerin başına ' konur. */
final class Csv
{
    public static function hucre(mixed $v): string
    {
        $s = (string)$v;
        if ($s !== '' && in_array($s[0], ['=', '+', '-', '@', "\t", "\r"], true) && !preg_match('/^-?(\d{1,3}(\.\d{3})+|\d+)([.,]\d+)?$/', $s)) $s = "'" . $s;
        return $s;
    }

    /** @param list<string> $baslik @param iterable<list<mixed>> $satirlar */
    public static function gonder(string $dosyaAdi, array $baslik, iterable $satirlar): void
    {
        header('Content-Type: text/csv; charset=UTF-8');
        header('Content-Disposition: attachment; filename="' . preg_replace('/[^A-Za-z0-9_.-]/', '', $dosyaAdi) . '"');
        header('Cache-Control: private, no-store');
        echo self::uret($baslik, $satirlar);
    }

    public static function uret(array $baslik, iterable $satirlar): string
    {
        $fh = fopen('php://temp', 'w+');
        fwrite($fh, "\xEF\xBB\xBF");
        fputcsv($fh, array_map([self::class, 'hucre'], $baslik), ';');
        foreach ($satirlar as $s) fputcsv($fh, array_map([self::class, 'hucre'], $s), ';');
        rewind($fh);
        $o = (string)stream_get_contents($fh);
        fclose($fh);
        return $o;
    }
}
