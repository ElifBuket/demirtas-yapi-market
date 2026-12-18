<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Config;

/** Cari ekstreyi PDF'e döker (CariKart::ekstre çıktısından). */
final class EkstrePdf
{
    private const TUR = ['acilis' => 'Açılış', 'fatura' => 'Fatura', 'tahsilat' => 'Tahsilat', 'odeme' => 'Ödeme', 'duzeltme' => 'Düzeltme', 'iade' => 'İade'];

    public static function uret(array $c, string $bas, string $bit, array $e): string
    {
        $pdf = new Pdf('Cari ekstre ' . $c['kod']);
        $g = fn(int $k) => Hesap::goster($k);
        $d = fn(string $t) => date('d.m.Y', strtotime($t));
        $sol = 40.0; $sag = Pdf::W - 40;
        $sayfa = 0;
        $baslik = function () use ($pdf, &$sayfa, $c, $bas, $bit, $d, $sol, $sag): float {
            $sayfa++;
            $y = Pdf::H - 50;
            $pdf->metin($sol, $y, Config::env('FIRMA_UNVAN', 'Demirtaş Yapı Market'), 14, true);
            $pdf->metin($sag, $y, 'CARİ EKSTRE', 14, true, 'sag');
            $pdf->metin($sol, $y - 16, $c['kod'] . ' · ' . $c['unvan'], 11, true, 'sol', $sag - $sol);
            $pdf->metin($sol, $y - 30, ($c['vkn'] ? 'VKN/TCKN: ' . $c['vkn'] . ' · ' : '') . 'Para birimi: ' . $c['para_birimi'] . ' · Dönem: ' . $d($bas) . ' - ' . $d($bit), 9);
            $pdf->metin($sag, 30, 'Sayfa ' . $sayfa, 8, false, 'sag');
            $pdf->metin($sol, 30, 'Düzenlenme: ' . date('d.m.Y H:i'), 8);
            $y -= 52;
            $pdf->cizgi($sol, $y + 12, $sag, $y + 12, 0.8);
            $pdf->metin($sol, $y, 'Tarih', 9, true); $pdf->metin($sol + 58, $y, 'Tür', 9, true); $pdf->metin($sol + 108, $y, 'Açıklama', 9, true);
            $pdf->metin($sag - 150, $y, 'Borç', 9, true, 'sag'); $pdf->metin($sag - 75, $y, 'Alacak', 9, true, 'sag'); $pdf->metin($sag, $y, 'Bakiye', 9, true, 'sag');
            $pdf->cizgi($sol, $y - 5, $sag, $y - 5, 0.8);
            return $y - 18;
        };
        $y = $baslik();
        $satir = function (string $t, string $tur, string $ac, ?int $b, ?int $a, ?int $bak, bool $kalin = false) use ($pdf, $g, $sol, $sag, &$y): void {
            $pdf->metin($sol, $y, $t, 9, $kalin); $pdf->metin($sol + 58, $y, $tur, 9, $kalin, 'sol', 46);
            $pdf->metin($sol + 108, $y, $ac, 9, $kalin, 'sol', $sag - 210 - ($sol + 108));
            if ($b) $pdf->metin($sag - 150, $y, $g($b), 9, $kalin, 'sag');
            if ($a) $pdf->metin($sag - 75, $y, $g($a), 9, $kalin, 'sag');
            if ($bak !== null) $pdf->metin($sag, $y, $g($bak), 9, $kalin, 'sag');
            $y -= 14;
        };
        $satir('', '', 'Devreden bakiye (' . $d($bas) . ' öncesi)', null, null, $e['acilis'], true);
        foreach ($e['satirlar'] as $s) {
            if ($y < 70) { $pdf->yeniSayfa(); $y = $baslik(); }
            $satir($d($s['tarih']), self::TUR[$s['tur']] ?? $s['tur'], (string)$s['aciklama'], $s['borc'], $s['alacak'], $s['bakiye']);
        }
        if ($y < 90) { $pdf->yeniSayfa(); $y = $baslik(); }
        $pdf->cizgi($sol, $y + 8, $sag, $y + 8, 0.8);
        $satir('', '', 'Dönem toplamı', $e['borc'], $e['alacak'], null, true);
        $satir('', '', 'Kapanış bakiyesi (' . ($e['kapanis'] >= 0 ? ($c['tip'] === 'musteri' ? 'müşteri borçlu' : 'borçlu') : ($c['tip'] === 'musteri' ? 'alacaklı' : 'biz borçluyuz')) . ')', null, null, $e['kapanis'], true);
        return $pdf->cikti();
    }
}
