<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\{Auth, Db, Http, View};
use App\Services\{IsHatasi, SatisciRapor};

/** Satışçı performans özeti ve müşteri toplu devri (patron). */
final class SatisciController
{
    private static function tarih(string $t, string $varsayilan): string
    {
        $d = \DateTimeImmutable::createFromFormat('!Y-m-d', $t);
        return ($d !== false && $d->format('Y-m-d') === $t) ? $t : $varsayilan;
    }

    public static function index(): void
    {
        $bas = self::tarih((string)($_GET['bas'] ?? ''), date('Y-m-01'));
        $bit = self::tarih((string)($_GET['bit'] ?? ''), date('Y-m-d'));
        if ($bit < $bas) [$bas, $bit] = [$bit, $bas];
        $satiscilar = Db::all('SELECT s.id, s.ad, (SELECT COUNT(*) FROM cariler c WHERE c.satisci_id = s.id) AS cari FROM satiscilar s ORDER BY s.ad');
        View::render('satiscilar/index', [
            'baslik' => 'Satışçılar', 'bas' => $bas, 'bit' => $bit, 'satirlar' => SatisciRapor::performans($bas, $bit),
            'satiscilar' => $satiscilar, 'atanmamis' => (int)Db::value('SELECT COUNT(*) FROM cariler WHERE satisci_id IS NULL'),
        ]);
    }

    public static function devir(): void
    {
        try {
            $n = SatisciRapor::devir((int)($_POST['kaynak'] ?? -1), (int)($_POST['hedef'] ?? 0), Auth::user());
            flash_koy('basari', "$n cari hesap yeni satışçıya aktarıldı. Bakiye, sipariş ve faturalar değişmedi.");
        } catch (IsHatasi $e) { flash_koy('hata', $e->getMessage()); }
        Http::redirect('/satiscilar');
    }
}
