<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Db;

/**
 * Yönetim paneli hesapları. Tutarlar kuruş (int). Yalnızca TRY toplanır; EUR ayrı gösterilir (kur uydurmayız).
 * Vade yaşlandırması yalnızca FATURALAR üzerindendir: aktarılan açılış bakiyelerinin (devir) vade bilgisi yoktur,
 * bu yüzden ayrı "vade bilgisi yok" kalemi olarak gösterilir, yaşlandırmaya karıştırılmaz.
 */
final class Rapor
{
    private static function k(mixed $v): int { return Hesap::kurus((string)($v ?? '0')); }

    public static function ozet(string $bugun): array
    {
        $ay = substr($bugun, 0, 7);
        $r = [];
        // Satış = kesilen (iptal olmayan) TRY faturalar − aynı gün yapılan satış iadeleri (alacak dekontları)
        $iade = fn(string $kosul) => "COALESCE((SELECT SUM(i.toplam) FROM satis_iadeleri i JOIN faturalar fi ON fi.id = i.fatura_id WHERE fi.para_birimi = 'TRY' AND $kosul), 0)";
        $r['gunluk_satis'] = self::k(Db::value("SELECT COALESCE(SUM(f.toplam),0) - " . $iade('i.tarih = ?') . " FROM faturalar f WHERE f.tarih = ? AND f.para_birimi = 'TRY' AND NOT EXISTS (SELECT 1 FROM fatura_iptal x WHERE x.fatura_id = f.id)", [$bugun, $bugun]));
        $r['aylik_satis'] = self::k(Db::value("SELECT COALESCE(SUM(f.toplam),0) - " . $iade('i.tarih LIKE ?') . " FROM faturalar f WHERE f.tarih LIKE ? AND f.para_birimi = 'TRY' AND NOT EXISTS (SELECT 1 FROM fatura_iptal x WHERE x.fatura_id = f.id)", [$ay . '-%', $ay . '-%']));
        // Alacak: TRY müşteri bakiyeleri (yalnızca borçlu olanlar toplanır; alacaklı müşteri avans demektir, netlenmez)
        $r['gunluk_tahsilat'] = self::k(Db::value("SELECT COALESCE(SUM(tutar),0) FROM tahsilatlar WHERE tarih = ? AND durum <> 'karsiliksiz'", [$bugun]));
        $r['aylik_tahsilat'] = self::k(Db::value("SELECT COALESCE(SUM(tutar),0) FROM tahsilatlar WHERE tarih LIKE ? AND durum <> 'karsiliksiz'", [$ay . '-%']));
        $r['alacak'] = self::k(Db::value("SELECT COALESCE(SUM(b),0) FROM (SELECT SUM(h.borc)-SUM(h.alacak) AS b FROM cari_hareketler h JOIN cariler c ON c.id = h.cari_id WHERE c.tip='musteri' AND c.para_birimi='TRY' GROUP BY h.cari_id HAVING b > 0) t"));
        $r['alacak_eur'] = self::k(Db::value("SELECT COALESCE(SUM(b),0) FROM (SELECT SUM(h.borc)-SUM(h.alacak) AS b FROM cari_hareketler h JOIN cariler c ON c.id = h.cari_id WHERE c.tip='musteri' AND c.para_birimi='EUR' GROUP BY h.cari_id HAVING b > 0) t"));
        // EUR bakiyelerin TL karşılığı: yalnızca sistemde kayıtlı son kurla (TCMB ya da elle girilen) hesaplanır; kur yoksa TL karşılığı verilmez.
        $kurEur = Kur::son('EUR', $bugun);
        $r['eur_kur'] = $kurEur;
        $r['alacak_eur_tl'] = $kurEur ? Kur::tlKarsiligi($r['alacak_eur'], $kurEur['kur4']) : null;
        $r['alacak_genel_tl'] = $kurEur ? $r['alacak'] + $r['alacak_eur_tl'] : null;
        $r['avans'] = -self::k(Db::value("SELECT COALESCE(SUM(b),0) FROM (SELECT SUM(h.borc)-SUM(h.alacak) AS b FROM cari_hareketler h JOIN cariler c ON c.id = h.cari_id WHERE c.tip='musteri' AND c.para_birimi='TRY' GROUP BY h.cari_id HAVING b < 0) t"));
        // Tedarikçiye borcumuz (tedarikçi hesabında alacak > borç)
        $r['borc'] = self::k(Db::value("SELECT COALESCE(SUM(-b),0) FROM (SELECT SUM(h.borc)-SUM(h.alacak) AS b FROM cari_hareketler h JOIN cariler c ON c.id = h.cari_id WHERE c.tip='tedarikci' AND c.para_birimi='TRY' GROUP BY h.cari_id HAVING b < 0) t"));
        $r['kritik_stok'] = Stok::kritikSayisi();
        $r['stok_degeri'] = self::k(Db::value("SELECT COALESCE(SUM(s.t * u.alis_fiyati),0) FROM (SELECT urun_id, SUM(miktar) t FROM stok_hareketleri GROUP BY urun_id) s JOIN urunler u ON u.id = s.urun_id WHERE u.alis_fiyati IS NOT NULL AND s.t > 0"));
        $r['onay_bekleyen'] = (int)Db::value("SELECT COUNT(*) FROM siparisler WHERE durum = 'onay_bekliyor'");
        $r['portfoy_cek'] = self::k(Db::value("SELECT COALESCE(SUM(tutar),0) FROM tahsilatlar WHERE durum = 'portfoyde'"));
        return $r;
    }

    /**
     * Ürün bazında kârlılık (TRY faturalar, [bas, bit] fatura tarihi). Gelir = kalem matrahı (iskontolar düşülmüş, KDV hariç);
     * maliyet = satılan miktar × ürün kartındaki GÜNCEL alış fiyatı (geçmiş alış fiyatı tutulmadığı için bu bir tahmindir).
     * Alış fiyatı tanımsız ürünlerde kâr hesaplanmaz (maliyet_var = false).
     * @return list<array{urun_id:int, stok_kodu:string, ad:string, miktar:string, gelir:int, maliyet:?int, kar:?int, marj_bp:?int}>
     */
    public static function karlilik(string $bas, string $bit, int $limit = 20): array
    {
        $rows = Db::all("SELECT u.id, u.stok_kodu, u.ad, u.alis_fiyati, SUM(k.miktar - COALESCE((SELECT SUM(i.miktar) FROM satis_iade_kalemleri i WHERE i.fatura_kalem_id = k.id), 0)) AS miktar, SUM(k.matrah - COALESCE((SELECT SUM(i.matrah) FROM satis_iade_kalemleri i WHERE i.fatura_kalem_id = k.id), 0)) AS gelir
            FROM fatura_kalemleri k JOIN faturalar f ON f.id = k.fatura_id JOIN urunler u ON u.id = k.urun_id
            WHERE f.para_birimi = 'TRY' AND NOT EXISTS (SELECT 1 FROM fatura_iptal x WHERE x.fatura_id = f.id) AND f.tarih BETWEEN ? AND ? GROUP BY u.id, u.stok_kodu, u.ad, u.alis_fiyati", [$bas, $bit]);
        $out = [];
        foreach ($rows as $r) {
            $gelir = self::k($r['gelir']);
            $maliyet = null; $kar = null; $marj = null;
            if ($r['alis_fiyati'] !== null) {
                $maliyet = Hesap::bolRound(Birim::fromDecimal((string)$r['miktar']) * Hesap::fiyatDb((string)$r['alis_fiyati']), 100000);
                $kar = $gelir - $maliyet;
                $marj = $gelir > 0 ? ($kar < 0 ? -Hesap::bolRound(-$kar * 10000, $gelir) : Hesap::bolRound($kar * 10000, $gelir)) : null;
            }
            $out[] = ['urun_id' => (int)$r['id'], 'stok_kodu' => $r['stok_kodu'], 'ad' => $r['ad'], 'miktar' => (string)$r['miktar'], 'gelir' => $gelir, 'maliyet' => $maliyet, 'kar' => $kar, 'marj_bp' => $marj];
        }
        usort($out, fn($a, $b) => ($b['kar'] ?? PHP_INT_MIN) <=> ($a['kar'] ?? PHP_INT_MIN) ?: strcmp($a['stok_kodu'], $b['stok_kodu']));
        return array_slice($out, 0, $limit);
    }

    /**
     * KDV özeti (TL faturalar): satış KDV'si (iadeler düşülmüş, iptal edilen faturalar hariç) ve tedarikçi faturalarından indirilecek KDV.
     * Oran bazında KDV, faturanın o orandaki matrah toplamı üzerinden hesaplanır (fatura kesilirken kullanılan grup yuvarlamasıyla aynı).
     * @return array{oranlar:array<int,array{matrah:int,kdv:int,iade_matrah:int,iade_kdv:int,net_matrah:int,net_kdv:int}>, satis_matrah:int, satis_kdv:int, alis_matrah:int, alis_kdv:int, odenecek:int, fatura_sayisi:int, tedarikci_fatura_sayisi:int}
     */
    public static function kdvOzet(string $bas, string $bit): array
    {
        $oranlar = [];
        foreach (Hesap::KDV_ORANLARI as $o) $oranlar[$o] = ['matrah' => 0, 'kdv' => 0, 'iade_matrah' => 0, 'iade_kdv' => 0, 'net_matrah' => 0, 'net_kdv' => 0];
        $sayi = [];
        foreach (Db::all("SELECT k.fatura_id, k.kdv_orani, SUM(k.matrah) AS m FROM fatura_kalemleri k JOIN faturalar f ON f.id = k.fatura_id
                WHERE f.para_birimi = 'TRY' AND NOT EXISTS (SELECT 1 FROM fatura_iptal x WHERE x.fatura_id = f.id) AND f.tarih BETWEEN ? AND ? GROUP BY k.fatura_id, k.kdv_orani", [$bas, $bit]) as $r) {
            $o = (int)$r['kdv_orani']; $m = self::k($r['m']);
            $oranlar[$o]['matrah'] += $m; $oranlar[$o]['kdv'] += Hesap::bolRound($m * $o, 100); $sayi[$r['fatura_id']] = 1;
        }
        foreach (Db::all("SELECT k.iade_id, k.kdv_orani, SUM(k.matrah) AS m FROM satis_iade_kalemleri k JOIN satis_iadeleri i ON i.id = k.iade_id JOIN faturalar f ON f.id = i.fatura_id
                WHERE f.para_birimi = 'TRY' AND NOT EXISTS (SELECT 1 FROM fatura_iptal x WHERE x.fatura_id = f.id) AND i.tarih BETWEEN ? AND ? GROUP BY k.iade_id, k.kdv_orani", [$bas, $bit]) as $r) {
            $o = (int)$r['kdv_orani']; $m = self::k($r['m']);
            $oranlar[$o]['iade_matrah'] += $m; $oranlar[$o]['iade_kdv'] += Hesap::bolRound($m * $o, 100);
        }
        $sm = 0; $sk = 0;
        foreach ($oranlar as $o => &$v) {
            $v['net_matrah'] = $v['matrah'] - $v['iade_matrah']; $v['net_kdv'] = $v['kdv'] - $v['iade_kdv'];
            $sm += $v['net_matrah']; $sk += $v['net_kdv'];
        }
        unset($v);
        $a = Db::one('SELECT COALESCE(SUM(matrah),0) AS m, COALESCE(SUM(kdv),0) AS k, COUNT(*) AS n FROM tedarikci_faturalari WHERE tarih BETWEEN ? AND ?', [$bas, $bit]);
        $am = self::k($a['m']); $ak = self::k($a['k']);
        return ['oranlar' => $oranlar, 'satis_matrah' => $sm, 'satis_kdv' => $sk, 'alis_matrah' => $am, 'alis_kdv' => $ak, 'odenecek' => $sk - $ak,
            'fatura_sayisi' => count($sayi), 'tedarikci_fatura_sayisi' => (int)$a['n']];
    }

    /** Açık fatura kalanlarının vade yaşlandırması (bugüne göre gecikme günü). */
    public static function yaslandirma(string $bugun): array
    {
        $kovalar = ['vadesi_gelmemis' => 0, 'g0_30' => 0, 'g31_60' => 0, 'g61_90' => 0, 'g90_ustu' => 0];
        $faturalar = Db::all("SELECT f.id, f.vade_tarihi, f.toplam - COALESCE((SELECT SUM(i.toplam) FROM satis_iadeleri i WHERE i.fatura_id = f.id), 0) - COALESCE((SELECT SUM(d.tutar) FROM tahsilat_dagitim d WHERE d.fatura_id = f.id),0) AS kalan FROM faturalar f WHERE f.para_birimi = 'TRY' AND NOT EXISTS (SELECT 1 FROM fatura_iptal x WHERE x.fatura_id = f.id)");
        foreach ($faturalar as $f) {
            $kalan = self::k($f['kalan']);
            if ($kalan <= 0) continue;
            $gec = (int)((strtotime($bugun) - strtotime($f['vade_tarihi'])) / 86400);
            $kova = $gec <= 0 ? 'vadesi_gelmemis' : ($gec <= 30 ? 'g0_30' : ($gec <= 60 ? 'g31_60' : ($gec <= 90 ? 'g61_90' : 'g90_ustu')));
            $kovalar[$kova] += $kalan;
        }
        $fatKalan = array_sum($kovalar);
        $kovalar['fatura_toplam'] = $fatKalan;
        return $kovalar;
    }

    /** Devir (açılış) bakiyesi: faturaya bağlı olmayan, vade bilgisi bulunmayan alacak. Müşteri bazında net bakiye − açık fatura kalanı. */
    public static function devirAlacak(): int
    {
        $bak = self::k(Db::value("SELECT COALESCE(SUM(b),0) FROM (SELECT SUM(h.borc)-SUM(h.alacak) AS b FROM cari_hareketler h JOIN cariler c ON c.id = h.cari_id WHERE c.tip='musteri' AND c.para_birimi='TRY' AND h.tur = 'acilis' GROUP BY h.cari_id HAVING b > 0) t"));
        return $bak;
    }

    /** En çok borçlu müşteriler (TRY). */
    public static function enBorclular(int $n = 5): array
    {
        $n = max(1, min(20, $n));
        return Db::all("SELECT c.id, c.kod, c.unvan, SUM(h.borc)-SUM(h.alacak) AS bakiye FROM cari_hareketler h JOIN cariler c ON c.id = h.cari_id WHERE c.tip='musteri' AND c.para_birimi='TRY' GROUP BY c.id, c.kod, c.unvan HAVING bakiye > 0 ORDER BY bakiye DESC LIMIT $n");
    }

    public static function enCokAlanlar(string $bugun, int $gun = 30, int $n = 5): array
    {
        $bas = (new \DateTimeImmutable($bugun))->modify('-' . max(1, $gun) . ' days')->format('Y-m-d');
        return Db::all("SELECT c.id, c.kod, c.unvan, SUM(f.toplam) AS toplam FROM faturalar f JOIN cariler c ON c.id = f.cari_id WHERE f.tarih > ? AND f.tarih <= ? AND f.para_birimi = 'TRY' AND NOT EXISTS (SELECT 1 FROM fatura_iptal x WHERE x.fatura_id = f.id) GROUP BY c.id, c.kod, c.unvan ORDER BY toplam DESC LIMIT " . max(1, min(20, $n)), [$bas, $bugun]);
    }

    /**
     * 30 günlük BEKLENEN tahsilat akışı: açık faturaların vade günü + portföydeki çek/senet vadeleri.
     * Vadesi geçmiş açık faturalar "gecikmiş" olarak ayrı tutulur (gerçekleşme tarihi belirsiz). Ödemeler (çıkış) bu akışta modellenmez;
     * tedarikçi ödeme vadeleri TedarikciFatura::vadeOzeti ile ayrıca gösterilir.
     * @return array{gunler:list<array{tarih:string,fatura:int,cek:int,toplam:int}>, gecikmis:int, toplam_giris:int, ufuk_disi:int}
     */
    public static function nakitAkisi(string $bugun, int $gun = 30): array
    {
        $gun = max(1, min(90, $gun));
        $gunler = [];
        for ($i = 0; $i < $gun; $i++) {
            $t = (new \DateTimeImmutable($bugun))->modify("+$i days")->format('Y-m-d');
            $gunler[$t] = ['tarih' => $t, 'fatura' => 0, 'cek' => 0, 'toplam' => 0];
        }
        $son = array_key_last($gunler);
        $gecikmis = 0; $disi = 0;
        foreach (Db::all("SELECT f.vade_tarihi, f.toplam - COALESCE((SELECT SUM(i.toplam) FROM satis_iadeleri i WHERE i.fatura_id = f.id), 0) - COALESCE((SELECT SUM(d.tutar) FROM tahsilat_dagitim d WHERE d.fatura_id = f.id),0) AS kalan FROM faturalar f WHERE f.para_birimi = 'TRY' AND NOT EXISTS (SELECT 1 FROM fatura_iptal x WHERE x.fatura_id = f.id)") as $f) {
            $kalan = self::k($f['kalan']);
            if ($kalan <= 0) continue;
            if ($f['vade_tarihi'] < $bugun) $gecikmis += $kalan;
            elseif ($f['vade_tarihi'] > $son) $disi += $kalan;
            else $gunler[$f['vade_tarihi']]['fatura'] += $kalan;
        }
        foreach (Db::all("SELECT t.vade_tarihi, t.tutar FROM tahsilatlar t JOIN cariler c ON c.id = t.cari_id WHERE t.durum = 'portfoyde' AND c.para_birimi = 'TRY'") as $c) {
            $tt = self::k($c['tutar']);
            // Vadesi geçmiş çekler gecikmisCekler() ile ayrıca takip edilir; ufuk dışındakiler bu grafiğe girmez.
            if ($c['vade_tarihi'] >= $bugun && $c['vade_tarihi'] <= $son) $gunler[$c['vade_tarihi']]['cek'] += $tt;
        }
        $girisToplam = 0;
        foreach ($gunler as &$g) { $g['toplam'] = $g['fatura'] + $g['cek']; $girisToplam += $g['toplam']; }
        unset($g);
        return ['gunler' => array_values($gunler), 'gecikmis' => $gecikmis, 'toplam_giris' => $girisToplam, 'ufuk_disi' => $disi];
    }

    /** Vadesi geçmiş ama hâlâ portföyde olan çek/senetler (takip gerekir). */
    public static function gecikmisCekler(string $bugun): array
    {
        return Db::all("SELECT t.id, t.belge_no, t.evrak_no, t.vade_tarihi, t.tutar, c.unvan FROM tahsilatlar t JOIN cariler c ON c.id = t.cari_id WHERE t.durum = 'portfoyde' AND t.vade_tarihi < ? ORDER BY t.vade_tarihi", [$bugun]);
    }
}
