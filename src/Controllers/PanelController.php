<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Db;
use App\Core\Roles;
use App\Core\View;

final class PanelController
{
    public static function index(): void
    {
        $u = Auth::user();
        $satisci = Auth::satisciKisiti();
        $filtre = $satisci !== null ? ' AND satisci_id = ' . (int)$satisci : '';
        $sayilar = [
            'cari' => (int)Db::value("SELECT COUNT(*) FROM cariler WHERE 1=1" . $filtre),
            'engelli' => (int)Db::value("SELECT COUNT(*) FROM cariler WHERE durum = 'engelli'" . $filtre),
            'urun' => (int)Db::value('SELECT COUNT(*) FROM urunler'),
            'kritik' => Auth::can('stok.goruntule') ? \App\Services\Stok::kritikSayisi() : 0,
            'bekleyen' => (int)Db::value("SELECT COUNT(DISTINCT satir) FROM aktarim_rapor WHERE durum = 'karar_bekliyor' AND calisma_id = (SELECT MAX(id) FROM aktarim_calismalari)"),
        ];
        $kritikListe = Auth::can('stok.goruntule') ? Db::all("SELECT u.id, u.stok_kodu, u.ad, u.temel_birim, u.kritik_stok, COALESCE((SELECT SUM(h.miktar) FROM stok_hareketleri h WHERE h.urun_id = u.id), 0) AS stok
            FROM urunler u WHERE u.aktif = 1 AND u.kritik_stok IS NOT NULL HAVING stok <= u.kritik_stok ORDER BY (stok / NULLIF(u.kritik_stok, 0)) ASC, u.stok_kodu LIMIT 8") : [];
        $bekleyenSiparis = Auth::can('siparis.onayla') ? (int)Db::value("SELECT COUNT(*) FROM siparisler WHERE durum = 'onay_bekliyor'") : 0;
        $bekleyenMalKabul = Auth::can('satinalma.goruntule') ? (int)Db::value("SELECT COUNT(*) FROM satin_alma_siparisleri WHERE durum IN ('acik','kismi')") : 0;
        View::render('panel', ['bekleyen_mal_kabul' => $bekleyenMalKabul, 'kritik_liste' => $kritikListe, 'bekleyen_siparis' => $bekleyenSiparis,'baslik' => 'Panel', 'u' => $u, 'rol_adi' => Roles::LABELS[$u['rol']], 'sayilar' => $sayilar, 'yetkiler' => Roles::permissions($u['rol'])]);
    }

    public static function yardim(): void
    {
        View::render('yardim', ['baslik' => 'Kullanım kılavuzu']);
    }
}
