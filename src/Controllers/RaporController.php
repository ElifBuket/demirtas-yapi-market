<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\View;
use App\Services\Rapor;

final class RaporController
{
    public static function yonetim(): void
    {
        $bugun = date('Y-m-d');
        View::render('rapor/yonetim', [
            'baslik' => 'Yönetim paneli', 'bugun' => $bugun,
            'o' => Rapor::ozet($bugun), 'y' => Rapor::yaslandirma($bugun), 'devir' => Rapor::devirAlacak(),
            'borclular' => Rapor::enBorclular(5), 'alanlar' => Rapor::enCokAlanlar($bugun, 30, 5),
            'karlilik' => Rapor::karlilik(date('Y-m-01'), $bugun), 'ay_basi' => date('Y-m-01'),
            'odeme_vade' => \App\Services\TedarikciFatura::vadeOzeti($bugun), 'nakit' => Rapor::nakitAkisi($bugun, 30), 'gecikmis_cekler' => Rapor::gecikmisCekler($bugun),
        ]);
    }

    /** @return array{0:string,1:string} geçerli dönem (varsayılan: bu ay) */
    private static function donem(): array
    {
        $gecerli = fn(string $t) => (bool)preg_match('/^\d{4}-\d{2}-\d{2}$/', $t) && date('Y-m-d', (int)strtotime($t)) === $t;
        $bas = (string)($_GET['bas'] ?? ''); $bit = (string)($_GET['bit'] ?? '');
        if (!$gecerli($bas)) $bas = date('Y-m-01');
        if (!$gecerli($bit)) $bit = date('Y-m-d');
        if ($bit < $bas) [$bas, $bit] = [$bit, $bas];
        return [$bas, $bit];
    }

    public static function kdv(): void
    {
        [$bas, $bit] = self::donem();
        View::render('rapor/kdv', ['baslik' => 'KDV özeti', 'bas' => $bas, 'bit' => $bit, 'k' => Rapor::kdvOzet($bas, $bit)]);
    }

    public static function kdvCsv(): void
    {
        [$bas, $bit] = self::donem();
        $k = Rapor::kdvOzet($bas, $bit);
        $g = fn(int $v) => \App\Services\Hesap::goster($v);
        $satirlar = [];
        foreach ($k['oranlar'] as $o => $v) $satirlar[] = ['Satış', '%' . $o, $g($v['matrah']), $g($v['kdv']), $g($v['iade_matrah']), $g($v['iade_kdv']), $g($v['net_matrah']), $g($v['net_kdv'])];
        $satirlar[] = ['Satış toplam (net)', '', '', '', '', '', $g($k['satis_matrah']), $g($k['satis_kdv'])];
        $satirlar[] = ['Alış (tedarikçi faturaları)', '', $g($k['alis_matrah']), $g($k['alis_kdv']), '', '', $g($k['alis_matrah']), $g($k['alis_kdv'])];
        $satirlar[] = ['Ödenecek KDV (satış − alış)', '', '', '', '', '', '', $g($k['odenecek'])];
        \App\Core\Csv::gonder("kdv-ozeti-$bas-$bit.csv", ['Kalem', 'Oran', 'Matrah', 'KDV', 'İade matrah', 'İade KDV', 'Net matrah', 'Net KDV'], $satirlar);
    }
}
