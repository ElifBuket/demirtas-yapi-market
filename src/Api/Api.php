<?php
declare(strict_types=1);

namespace App\Api;

use App\Core\{Audit, Auth, Db, Http, Roles};
use App\Services\{Birim, Hesap, IsHatasi, Satis, Stok, StokHatasi};

/**
 * Mobil uygulama API'si (/api/v1). Çerez/oturum yok: "Authorization: Bearer <jeton>" ile kimlik doğrulanır.
 * CSRF jetonu gerekmez çünkü tarayıcı jetonu kendiliğinden eklemez (CSRF yalnızca çerez kimliği için geçerli bir saldırıdır).
 * Yetki ve satışçı kısıtı web ile aynı kurallarla SUNUCUDA denetlenir; istemciye güvenilmez.
 */
final class Api
{
    private const JETON_GUN = 30;
    private const TOPLU_LIMIT = 50;

    public static function calistir(): void
    {
        Http::securityHeaders();
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        try {
            $yontem = $_SERVER['REQUEST_METHOD'] ?? 'GET';
            $yol = Http::path();
            $rota = $yontem . ' ' . $yol;
            if ($rota === 'POST /api/v1/giris') { self::giris(); return; }
            $kul = self::kimlik();
            switch ($rota) {
                case 'POST /api/v1/cikis': self::cikis($kul); return;
                case 'GET /api/v1/senkron': self::senkron($kul); return;
                case 'GET /api/v1/panel': self::panel($kul); return;
                case 'GET /api/v1/siparisler': self::siparisler($kul); return;
                case 'POST /api/v1/siparisler': self::siparisGonder($kul); return;
                case 'GET /api/v1/siparis': self::siparisDetay($kul); return;
                case 'POST /api/v1/siparisler/onayla': self::siparisOnayla($kul); return;
                case 'POST /api/v1/siparisler/iptal': self::siparisIptal($kul); return;
                case 'GET /api/v1/musteri': self::musteri($kul); return;
                case 'POST /api/v1/tahsilat': self::tahsilat($kul); return;
                case 'GET /api/v1/depolar': self::depolar($kul); return;
                case 'GET /api/v1/stok': self::stokDurumu($kul); return;
                case 'POST /api/v1/stok/kabul': self::stokIslem($kul, 'kabul'); return;
                case 'POST /api/v1/stok/transfer': self::stokIslem($kul, 'transfer'); return;
                case 'POST /api/v1/stok/sayim': self::stokIslem($kul, 'sayim'); return;
            }
            self::cikti(['hata' => 'Bulunamadı.'], 404);
        } catch (\Throwable $e) {
            error_log('[demirtas-api] ' . $e::class . ': ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine());
            self::cikti(['hata' => 'Beklenmeyen bir hata oluştu.'], 500);
        }
    }

    private static function cikti(array $veri, int $kod = 200): never
    {
        http_response_code($kod);
        echo json_encode($veri, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }

    private static function govde(): array
    {
        $ham = file_get_contents('php://input', false, null, 0, 1048577);
        if ($ham === false || strlen($ham) > 1048576) self::cikti(['hata' => 'İstek çok büyük.'], 413);
        $j = json_decode($ham, true);
        if (!is_array($j)) self::cikti(['hata' => 'Geçerli JSON gönderin.'], 400);
        return $j;
    }

    // ---------- kimlik ----------
    private static function giris(): void
    {
        $g = self::govde();
        $r = Auth::apiDogrula((string)($g['kullanici_adi'] ?? ''), (string)($g['parola'] ?? ''));
        if (isset($r['hata'])) self::cikti(['hata' => $r['hata']], str_contains($r['hata'], 'Çok fazla') ? 429 : 401);
        $u = $r['user'];
        if (!self::mobilRol($u['rol'])) self::cikti(['hata' => 'Bu rol mobil uygulamayı kullanamaz.'], 403);
        $jeton = 'dym_' . bin2hex(random_bytes(32));
        $bitis = (new \DateTimeImmutable())->modify('+' . self::JETON_GUN . ' days')->format('Y-m-d H:i:s');
        Db::run('INSERT INTO api_tokenlari (kullanici_id, token_hash, cihaz, bitis) VALUES (?,?,?,?)', [$u['id'], hash('sha256', $jeton), mb_substr((string)($g['cihaz'] ?? ''), 0, 60) ?: null, $bitis]);
        Db::run('UPDATE kullanicilar SET son_giris = NOW() WHERE id = ?', [$u['id']]);
        Audit::log('giris', 'kullanicilar', $u['id'], null, ['kanal' => 'mobil'], 'Mobil giriş', $u);
        self::cikti(['token' => $jeton, 'bitis' => $bitis, 'kullanici' => ['ad_soyad' => $u['ad_soyad'], 'rol' => $u['rol']]]);
    }

    /** @return array{id:int,kullanici_adi:string,rol:string,satisci_id:?int,token_id:int} */
    private static function kimlik(): array
    {
        $h = $_SERVER['HTTP_AUTHORIZATION'] ?? ($_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '');
        if (!preg_match('/^Bearer (dym_[0-9a-f]{64})$/', (string)$h, $m)) self::cikti(['hata' => 'Giriş gerekli.'], 401);
        // Kullanıcı pasife alındıysa jeton anında geçersizdir (her istekte veritabanından okunur).
        $r = Db::one('SELECT t.id AS token_id, u.id, u.kullanici_adi, u.ad_soyad, u.rol, u.satisci_id FROM api_tokenlari t JOIN kullanicilar u ON u.id = t.kullanici_id WHERE t.token_hash = ? AND t.iptal = 0 AND t.bitis > NOW() AND u.aktif = 1', [hash('sha256', $m[1])]);
        if (!$r) self::cikti(['hata' => 'Oturum geçersiz veya süresi dolmuş. Yeniden giriş yapın.'], 401);
        if (!self::mobilRol($r['rol'])) self::cikti(['hata' => 'Yetkiniz yok.'], 403);
        Db::run('UPDATE api_tokenlari SET son_kullanim = NOW() WHERE id = ?', [$r['token_id']]);
        $r['id'] = (int)$r['id']; $r['token_id'] = (int)$r['token_id']; $r['satisci_id'] = $r['satisci_id'] === null ? null : (int)$r['satisci_id'];
        return $r;
    }

    /** Mobil uygulamayı kullanabilen roller: sipariş alan (satışçı, patron), stok işleyen (depo), tahsilat giren (muhasebe). */
    private static function mobilRol(string $rol): bool
    {
        return Roles::can($rol, 'siparis.olustur') || Roles::can($rol, 'stok.duzenle') || Roles::can($rol, 'tahsilat.gir');
    }

    private static function cikis(array $kul): void
    {
        Db::run('UPDATE api_tokenlari SET iptal = 1 WHERE id = ?', [$kul['token_id']]);
        Audit::log('cikis', 'kullanicilar', $kul['id'], null, ['kanal' => 'mobil'], 'Mobil çıkış', $kul);
        self::cikti(['tamam' => true]);
    }

    private static function satisciKisiti(array $kul): ?int
    {
        return $kul['rol'] === Roles::SATISCI ? (int)($kul['satisci_id'] ?? 0) : null;
    }

    // ---------- veri ----------
    /** Çevrimdışı çalışmak için telefona indirilen önbellek: müşteriler + ürünler. */
    private static function senkron(array $kul): void
    {
        if (!Roles::can($kul['rol'], 'stok.goruntule')) self::cikti(['hata' => 'Yetkiniz yok.'], 403);
        $k = self::satisciKisiti($kul);
        $w = "c.tip = 'musteri'"; $p = [];
        if ($k !== null) { $w .= ' AND c.satisci_id = ?'; $p[] = $k; }
        $musteriler = array_map(fn($c) => [
            'id' => (int)$c['id'], 'kod' => $c['kod'], 'unvan' => $c['unvan'], 'il' => $c['il'], 'telefon' => $c['telefon'], 'para_birimi' => $c['para_birimi'], 'durum' => $c['durum'],
            'uyari_notu' => $c['uyari_notu'], 'bakiye' => Hesap::dec(Hesap::kurus((string)$c['bakiye'])),
            'risk' => (int)$c['risk_limitsiz'] ? 'limitsiz' : ($c['risk_limiti'] === null ? 'tanimsiz' : Hesap::dec(Hesap::kurus((string)$c['risk_limiti']))),
        ], Db::all("SELECT c.id, c.kod, c.unvan, c.il, c.telefon, c.para_birimi, c.durum, c.uyari_notu, c.risk_limiti, c.risk_limitsiz, COALESCE((SELECT SUM(h.borc)-SUM(h.alacak) FROM cari_hareketler h WHERE h.cari_id = c.id),0) AS bakiye FROM cariler c WHERE $w ORDER BY c.unvan", $p));
        $cevrim = [];
        foreach (Db::all('SELECT urun_id, alt_birim, pay, payda FROM urun_birim_cevrim') as $b) $cevrim[(int)$b['urun_id']][] = ['birim' => $b['alt_birim'], 'pay' => (int)$b['pay'], 'payda' => (int)$b['payda']];
        $urunler = array_map(fn($u) => [
            'id' => (int)$u['id'], 'stok_kodu' => $u['stok_kodu'], 'ad' => $u['ad'], 'birim' => $u['temel_birim'], 'kdv' => (int)$u['kdv_orani'],
            'fiyat' => $u['satis_fiyati'] === null ? null : (string)$u['satis_fiyati'], 'stok' => Birim::goster(Birim::fromDecimal((string)$u['stok'])),
            'ondalikli' => in_array($u['temel_birim'], Birim::ONDALIKLI, true), 'alt_birimler' => $cevrim[(int)$u['id']] ?? [],
            'barkod' => $u['barkod'] ?? null, 'gorsel' => \App\Services\UrunGorsel::adres((int)$u['id']),
        ], Db::all('SELECT u.id, u.stok_kodu, u.barkod, u.ad, u.temel_birim, u.kdv_orani, u.satis_fiyati, COALESCE((SELECT SUM(h.miktar) FROM stok_hareketleri h WHERE h.urun_id = u.id),0) AS stok FROM urunler u WHERE u.aktif = 1 AND u.satis_fiyati IS NOT NULL ORDER BY u.stok_kodu'));
        self::cikti(['sunucu_zamani' => date('c'), 'musteriler' => Roles::can($kul['rol'], 'cari.goruntule') ? $musteriler : [], 'urunler' => $urunler]);
    }

    /** Patron için günün özeti (mobil "Panel" sekmesi). Yalnızca raporları görme yetkisi olan roller. */
    private static function panel(array $kul): void
    {
        if (!Roles::can($kul['rol'], 'rapor.goruntule')) self::cikti(['hata' => 'Bu rol paneli göremez.'], 403);
        $bugun = date('Y-m-d');
        $o = \App\Services\Rapor::ozet($bugun);
        $d = fn(int $k) => Hesap::dec($k);
        $son = Db::all("SELECT s.belge_no, s.tarih, s.durum, s.toplam, c.unvan FROM siparisler s JOIN cariler c ON c.id = s.cari_id ORDER BY s.id DESC LIMIT 6");
        $kritik = Db::all("SELECT u.stok_kodu, u.ad, u.temel_birim, u.kritik_stok, COALESCE((SELECT SUM(h.miktar) FROM stok_hareketleri h WHERE h.urun_id = u.id), 0) AS stok
            FROM urunler u WHERE u.aktif = 1 AND u.kritik_stok IS NOT NULL HAVING stok <= u.kritik_stok ORDER BY (stok / NULLIF(u.kritik_stok, 0)) ASC, u.stok_kodu LIMIT 60");
        $onay = Db::all("SELECT s.belge_no, s.tarih, s.toplam, c.unvan FROM siparisler s JOIN cariler c ON c.id = s.cari_id WHERE s.durum = 'onay_bekliyor' ORDER BY s.id DESC LIMIT 30");
        $hafta = [];
        for ($i = 6; $i >= 0; $i--) $hafta[date('Y-m-d', strtotime("-$i day"))] = 0;
        foreach (Db::all("SELECT f.tarih, SUM(f.toplam) AS t FROM faturalar f WHERE f.tarih >= ? AND f.para_birimi = 'TRY' AND NOT EXISTS (SELECT 1 FROM fatura_iptal x WHERE x.fatura_id = f.id) GROUP BY f.tarih", [array_key_first($hafta)]) as $g)
            if (isset($hafta[$g['tarih']])) $hafta[$g['tarih']] = Hesap::kurus((string)$g['t']);
        self::cikti([
            'tarih' => $bugun,
            'gunluk_satis' => $d($o['gunluk_satis']), 'aylik_satis' => $d($o['aylik_satis']),
            'gunluk_tahsilat' => $d($o['gunluk_tahsilat']), 'aylik_tahsilat' => $d($o['aylik_tahsilat']),
            'alacak' => $d($o['alacak']), 'borc' => $d($o['borc']), 'portfoy_cek' => $d($o['portfoy_cek']),
            'kritik_stok' => (int)$o['kritik_stok'], 'onay_bekleyen' => (int)$o['onay_bekleyen'],
            'bugun_siparis' => (int)Db::value('SELECT COUNT(*) FROM siparisler WHERE tarih = ?', [$bugun]),
            'en_borclular' => array_map(fn($b) => ['id' => (int)$b['id'], 'unvan' => $b['unvan'], 'bakiye' => Hesap::dec(Hesap::kurus((string)$b['bakiye']))], \App\Services\Rapor::enBorclular(5)),
            'son_siparisler' => array_map(fn($s) => ['belge_no' => $s['belge_no'], 'tarih' => $s['tarih'], 'durum' => $s['durum'], 'toplam' => (string)$s['toplam'], 'musteri' => $s['unvan']], $son),
            'kritik_liste' => array_map(fn($u) => ['stok_kodu' => $u['stok_kodu'], 'ad' => $u['ad'], 'stok' => Birim::goster(Birim::fromDecimal((string)$u['stok'])), 'birim' => $u['temel_birim'], 'kritik' => Birim::goster(Birim::fromDecimal((string)$u['kritik_stok']))], $kritik),
            'onay_liste' => array_map(fn($x) => ['belge_no' => $x['belge_no'], 'tarih' => $x['tarih'], 'toplam' => (string)$x['toplam'], 'musteri' => $x['unvan']], $onay),
            'hafta' => array_map(fn($t, $k) => ['tarih' => $t, 'satis' => Hesap::dec($k)], array_keys($hafta), array_values($hafta)),
        ]);
    }

    private static function siparisler(array $kul): void
    {
        // Satışçı yalnızca kendi oluşturduğu siparişleri görür; patron/muhasebe/depo hepsini (web ile aynı kural).
        $w = []; $p = [];
        if ($kul['rol'] === Roles::SATISCI) { $w[] = 's.olusturan_id = ?'; $p[] = $kul['id']; }
        elseif (!Roles::can($kul['rol'], 'siparis.goruntule')) self::cikti(['hata' => 'Yetkiniz yok.'], 403);
        $d = (string)($_GET['durum'] ?? '');
        if ($d !== '') {
            if (!in_array($d, ['onay_bekliyor', 'onayli', 'kismi_sevk', 'sevk_edildi', 'faturalandi', 'iptal'], true)) self::cikti(['hata' => 'Durum geçersiz.'], 422);
            $w[] = 's.durum = ?'; $p[] = $d;
        }
        $r = Db::all('SELECT s.id, s.cari_id, s.belge_no, s.tarih, s.durum, s.toplam, s.risk_notu, c.unvan, (SELECT COUNT(*) FROM siparis_kalemleri k WHERE k.siparis_id = s.id) AS kalem FROM siparisler s JOIN cariler c ON c.id = s.cari_id'
            . ($w ? ' WHERE ' . implode(' AND ', $w) : '') . ' ORDER BY s.id DESC LIMIT 40', $p);
        self::cikti(['siparisler' => array_map(fn($s) => ['id' => (int)$s['id'], 'cari_id' => (int)$s['cari_id'], 'belge_no' => $s['belge_no'], 'tarih' => $s['tarih'], 'durum' => $s['durum'], 'toplam' => (string)$s['toplam'], 'musteri' => $s['unvan'], 'kalem' => (int)$s['kalem'], 'risk_notu' => $s['risk_notu']], $r)]);
    }

    /** Sipariş: satışçı yalnızca kendi müşterisinin siparişine erişir. */
    private static function siparisBul(int $id, array $kul): array
    {
        $s = Db::one('SELECT s.*, c.unvan, c.kod AS cari_kod, c.satisci_id FROM siparisler s JOIN cariler c ON c.id = s.cari_id WHERE s.id = ?', [$id]);
        $k = self::satisciKisiti($kul);
        if (!$s || ($k !== null && (int)$s['olusturan_id'] !== (int)$kul['id'] && (int)$s['satisci_id'] !== $k)) self::cikti(['hata' => 'Sipariş bulunamadı.'], 404);
        return $s;
    }

    private static function siparisDetay(array $kul): void
    {
        if (!Roles::can($kul['rol'], 'siparis.goruntule')) self::cikti(['hata' => 'Yetkiniz yok.'], 403);
        $s = self::siparisBul((int)($_GET['id'] ?? 0), $kul);
        $kalemler = Db::all('SELECT k.urun_id, k.miktar, k.fiyat, k.iskonto_bp, k.kdv_orani, u.stok_kodu, u.ad, u.temel_birim FROM siparis_kalemleri k JOIN urunler u ON u.id = k.urun_id WHERE k.siparis_id = ? ORDER BY k.sira', [$s['id']]);
        $acik = in_array($s['durum'], ['onay_bekliyor', 'onayli'], true);
        self::cikti(['siparis' => [
            'id' => (int)$s['id'], 'belge_no' => $s['belge_no'], 'tarih' => $s['tarih'], 'durum' => $s['durum'], 'cari_id' => (int)$s['cari_id'], 'musteri' => $s['unvan'],
            'matrah' => (string)$s['matrah'], 'kdv' => (string)$s['kdv'], 'toplam' => (string)$s['toplam'], 'risk_notu' => $s['risk_notu'],
            'not' => $s['aciklama'] ?? null, 'teslim_tarihi' => $s['teslim_tarihi'] ?? null,
            'onaylanabilir' => $s['durum'] === 'onay_bekliyor' && $kul['rol'] === Roles::PATRON,
            'iptal_edilebilir' => $acik && Roles::can($kul['rol'], 'siparis.olustur'),
            'kalemler' => array_map(fn($k) => ['urun_id' => (int)$k['urun_id'], 'stok_kodu' => $k['stok_kodu'], 'ad' => $k['ad'], 'miktar' => Birim::goster(Birim::fromDecimal((string)$k['miktar'])), 'miktar_ham' => rtrim(rtrim((string)$k['miktar'], '0'), '.'), 'birim' => $k['temel_birim'], 'fiyat' => (string)$k['fiyat'], 'kdv' => (int)$k['kdv_orani']], $kalemler),
        ]]);
    }

    private static function siparisOnayla(array $kul): void
    {
        if (!Roles::can($kul['rol'], 'siparis.onayla')) self::cikti(['hata' => 'Siparişi onaylama yetkiniz yok.'], 403);
        $s = self::siparisBul((int)(self::govde()['id'] ?? 0), $kul);
        try { Satis::siparisOnayla((int)$s['id'], $kul); }
        catch (IsHatasi $e) { self::cikti(['hata' => $e->getMessage()], 422); }
        self::cikti(['tamam' => true, 'belge_no' => $s['belge_no'], 'durum' => 'onayli']);
    }

    private static function siparisIptal(array $kul): void
    {
        if (!Roles::can($kul['rol'], 'siparis.olustur')) self::cikti(['hata' => 'Siparişi iptal etme yetkiniz yok.'], 403);
        $s = self::siparisBul((int)(self::govde()['id'] ?? 0), $kul);
        // Satışçı yalnızca kendi oluşturduğu siparişi iptal edebilir.
        if ($kul['rol'] === Roles::SATISCI && (int)$s['olusturan_id'] !== (int)$kul['id']) self::cikti(['hata' => 'Yalnızca kendi siparişinizi iptal edebilirsiniz.'], 403);
        try { Satis::siparisIptal((int)$s['id'], $kul); }
        catch (IsHatasi $e) { self::cikti(['hata' => $e->getMessage()], 422); }
        self::cikti(['tamam' => true, 'belge_no' => $s['belge_no'], 'durum' => 'iptal']);
    }

    // ---------- müşteri ekstresi ve tahsilat ----------
    private static function musteriBul(int $id, array $kul): array
    {
        if (!Roles::can($kul['rol'], 'cari.goruntule')) self::cikti(['hata' => 'Yetkiniz yok.'], 403);
        $c = Db::one("SELECT id, kod, unvan, telefon, il, durum, para_birimi FROM cariler WHERE id = ? AND tip = 'musteri'" . (($k = self::satisciKisiti($kul)) !== null ? ' AND satisci_id = ' . (int)$k : ''), [$id]);
        if (!$c) self::cikti(['hata' => 'Müşteri bulunamadı veya size atanmamış.'], 404);
        return $c;
    }

    private static function musteri(array $kul): void
    {
        $c = self::musteriBul((int)($_GET['id'] ?? 0), $kul);
        $gun = max(7, min(365, (int)($_GET['gun'] ?? 90)));
        $bit = date('Y-m-d'); $bas = date('Y-m-d', strtotime("-$gun day"));
        $e = \App\Services\CariKart::ekstre((int)$c['id'], $bas, $bit);
        $satirlar = array_reverse(array_map(fn($x) => ['tarih' => $x['tarih'], 'tur' => $x['tur'], 'aciklama' => $x['aciklama'], 'borc' => Hesap::dec($x['borc']), 'alacak' => Hesap::dec($x['alacak']), 'bakiye' => Hesap::dec($x['bakiye'])], $e['satirlar']));
        $tahsilat = Roles::can($kul['rol'], 'tahsilat.gir');
        $hesaplar = $tahsilat ? Db::all('SELECT id, ad, tur FROM kasa_hesaplari WHERE aktif = 1 ORDER BY ad') : [];
        self::cikti([
            'musteri' => ['id' => (int)$c['id'], 'kod' => $c['kod'], 'unvan' => $c['unvan'], 'telefon' => $c['telefon'], 'il' => $c['il'], 'durum' => $c['durum']],
            'gun' => $gun, 'acilis' => Hesap::dec($e['acilis']), 'kapanis' => Hesap::dec($e['kapanis']), 'borc' => Hesap::dec($e['borc']), 'alacak' => Hesap::dec($e['alacak']),
            'hareketler' => array_slice($satirlar, 0, 150),
            'tahsilat_yetkisi' => $tahsilat,
            'hesaplar' => array_map(fn($h) => ['id' => (int)$h['id'], 'ad' => $h['ad'], 'tur' => $h['tur']], $hesaplar),
        ]);
    }

    private static function tahsilat(array $kul): void
    {
        if (!Roles::can($kul['rol'], 'tahsilat.gir')) self::cikti(['hata' => 'Tahsilat girme yetkiniz yok.'], 403);
        $g = self::govde();
        $c = self::musteriBul((int)($g['cari_id'] ?? 0), $kul);
        $tutar = trim((string)($g['tutar'] ?? ''));
        // API sözleşmesi: tutar nokta-ondalıklı metin ("1250.75"); en çok 2 ondalık.
        if (!preg_match('/^\d{1,12}(\.\d{1,2})?$/', $tutar) || (float)$tutar <= 0) self::cikti(['hata' => 'Tutar geçersiz (örnek: 1250.75).'], 422);
        $yontem = (string)($g['yontem'] ?? '');
        // Çek/senet vade ve evrak no ister; mobilde yalnızca anında alınan yöntemler.
        if (!in_array($yontem, ['nakit', 'havale', 'kredi_karti'], true)) self::cikti(['hata' => 'Mobilde yalnızca nakit, havale ve kredi kartı tahsilatı girilebilir.'], 422);
        $anahtar = (string)($g['istemci_anahtar'] ?? '');
        if (!preg_match('/^[0-9a-f]{32}$/', $anahtar)) self::cikti(['hata' => 'İstemci anahtarı geçersiz.'], 422);
        try {
            $hesap = \App\Services\Kasa::hesapSec($g['hesap_id'] ?? null);
            $r = Satis::tahsilatGir((int)$c['id'], Hesap::kurus($tutar), $yontem, date('Y-m-d'), null, null, trim((string)($g['aciklama'] ?? '')) ?: 'Mobil tahsilat', $anahtar, $kul, $hesap);
        } catch (IsHatasi $e) {
            // Aynı anahtar tekrar gelirse (ağ kopması sonrası yeniden deneme) kaydı yinelemeden mevcut sonucu bildir.
            $var = Db::one('SELECT belge_no, tutar FROM tahsilatlar WHERE kaynak_key = ?', ['tahsilat:' . $anahtar]);
            if ($var) self::cikti(['tamam' => true, 'zaten_var' => true, 'belge_no' => $var['belge_no'], 'tutar' => (string)$var['tutar']]);
            self::cikti(['hata' => $e->getMessage()], 422);
        }
        self::cikti(['tamam' => true, 'belge_no' => $r['belge_no'], 'mahsup' => Hesap::dec($r['mahsup']), 'avans' => Hesap::dec($r['avans']), 'bakiye' => Hesap::dec(Satis::bakiye((int)$c['id']))]);
    }

    // ---------- depo: stok durumu ve stok işlemleri (mal kabul / transfer / sayım) ----------
    private static function depolar(array $kul): void
    {
        if (!Roles::can($kul['rol'], 'stok.goruntule')) self::cikti(['hata' => 'Yetkiniz yok.'], 403);
        self::cikti(['depolar' => array_map(fn($d) => ['id' => (int)$d['id'], 'kod' => $d['kod'], 'ad' => $d['ad']], Db::all('SELECT id, kod, ad FROM depolar ORDER BY id'))]);
    }

    /** Bir ürünün depo bazlı güncel stoğu. */
    private static function stokDurumu(array $kul): void
    {
        if (!Roles::can($kul['rol'], 'stok.goruntule')) self::cikti(['hata' => 'Yetkiniz yok.'], 403);
        $u = Stok::urun((int)($_GET['urun_id'] ?? 0));
        if (!$u) self::cikti(['hata' => 'Ürün bulunamadı.'], 404);
        $depolar = [];
        $top = 0;
        foreach (Db::all('SELECT id, kod, ad FROM depolar ORDER BY id') as $d) {
            $m = Stok::seviye((int)$u['id'], (int)$d['id']);
            $top += $m;
            $depolar[] = ['id' => (int)$d['id'], 'kod' => $d['kod'], 'ad' => $d['ad'], 'miktar' => Birim::goster($m)];
        }
        self::cikti(['urun' => ['id' => (int)$u['id'], 'stok_kodu' => $u['stok_kodu'], 'ad' => $u['ad'], 'birim' => $u['temel_birim']], 'depolar' => $depolar, 'toplam' => Birim::goster($top),
            'birimler' => array_keys(Stok::birimler($u))]);
    }

    /** Stok işlemi: kabul | transfer | sayim. Web ile aynı servisler; aynı istemci anahtarı ikinci kez gelirse kayıt çoğalmaz. */
    private static function stokIslem(array $kul, string $tur): void
    {
        if (!Roles::can($kul['rol'], 'stok.duzenle')) self::cikti(['hata' => 'Stok işlemi yapma yetkiniz yok.'], 403);
        $g = self::govde();
        $u = Stok::urun((int)($g['urun_id'] ?? 0));
        if (!$u) self::cikti(['hata' => 'Ürün bulunamadı.'], 404);
        $birim = (string)($g['birim'] ?? $u['temel_birim']);
        $miktar = trim((string)($g['miktar'] ?? ''));
        // API sözleşmesi: miktar nokta-ondalıklı metin; web formundaki virgüllü girişle aynı çözümleyiciden geçer.
        if (!preg_match('/^\d{1,9}([.,]\d{1,3})?$/', $miktar)) self::cikti(['hata' => 'Miktar geçersiz (örnek: 12 veya 2.5).'], 422);
        $miktar = str_replace(',', '.', $miktar);
        $anahtar = (string)($g['istemci_anahtar'] ?? '');
        if (!preg_match('/^[0-9a-f]{32}$/', $anahtar)) self::cikti(['hata' => 'İstemci anahtarı geçersiz.'], 422);
        $aciklama = mb_substr(trim((string)($g['aciklama'] ?? '')), 0, 150);
        try {
            $milli = Stok::miktarTemele($u, $miktar, $birim, $tur === 'sayim');
            if ($tur === 'kabul') {
                $depo = (int)($g['depo_id'] ?? 0);
                $belge = mb_substr(trim((string)($g['belge_no'] ?? '')), 0, 40) ?: null;
                \App\Services\Alis::malKabul((int)$u['id'], $depo, $milli, null, null, date('Y-m-d'), $anahtar, $belge, $kul);
                $mesaj = 'Mal kabul kaydedildi.';
            } elseif ($tur === 'transfer') {
                Stok::transfer((int)$u['id'], (int)($g['kaynak_depo_id'] ?? 0), (int)($g['hedef_depo_id'] ?? 0), $milli, $anahtar, date('Y-m-d'), $aciklama, $kul);
                $mesaj = 'Transfer kaydedildi.';
            } else {
                $fark = Stok::sayim((int)$u['id'], (int)($g['depo_id'] ?? 0), $milli, $anahtar, date('Y-m-d'), $aciklama, $kul);
                $mesaj = $fark === 0 ? 'Sayım sistemdeki stokla aynı, kayıt eklenmedi.' : 'Sayım kaydedildi. Fark: ' . ($fark > 0 ? '+' : '') . Birim::goster($fark) . ' ' . $u['temel_birim'] . '.';
            }
        } catch (StokHatasi | IsHatasi $e) {
            // Aynı anahtarla tekrar gelen istek (ağ kopması sonrası yeniden deneme) hata değil, "zaten kaydedildi" sayılır.
            if (str_contains($e->getMessage(), 'zaten kaydedildi')) self::cikti(['tamam' => true, 'zaten_var' => true, 'mesaj' => 'Bu işlem zaten kaydedilmişti.']);
            self::cikti(['hata' => $e->getMessage()], 422);
        }
        $toplam = 0;
        foreach (Db::all('SELECT id FROM depolar') as $d) $toplam += Stok::seviye((int)$u['id'], (int)$d['id']);
        self::cikti(['tamam' => true, 'mesaj' => $mesaj, 'toplam' => Birim::goster($toplam)]);
    }

    // ---------- sipariş gönderimi (çevrimdışı kuyruktan) ----------
    private static function siparisGonder(array $kul): void
    {
        if (!Roles::can($kul['rol'], 'siparis.olustur')) self::cikti(['hata' => 'Sipariş oluşturma yetkiniz yok.'], 403);
        $g = self::govde();
        $liste = $g['siparisler'] ?? null;
        if (!is_array($liste) || !$liste || !array_is_list($liste)) self::cikti(['hata' => 'siparisler listesi gerekli.'], 422);
        if (count($liste) > self::TOPLU_LIMIT) self::cikti(['hata' => 'Tek seferde en çok ' . self::TOPLU_LIMIT . ' sipariş gönderilebilir.'], 422);
        $sonuclar = [];
        foreach ($liste as $s) $sonuclar[] = self::tekSiparis(is_array($s) ? $s : [], $kul);
        self::cikti(['sonuclar' => $sonuclar]);
    }

    private static function tekSiparis(array $s, array $kul): array
    {
        $anahtar = (string)($s['istemci_anahtar'] ?? '');
        $r = fn(string $durum, array $ek = []) => ['istemci_anahtar' => $anahtar, 'durum' => $durum] + $ek;
        if (!preg_match('/^[0-9a-f]{32}$/', $anahtar)) return $r('hata', ['mesaj' => 'İstemci anahtarı geçersiz (32 haneli onaltılık olmalı).', 'kalici' => true]);
        // Aynı anahtar daha önce işlendiyse: ikinci sipariş oluşturulmaz, mevcut sonuç aynen döner (idempotent).
        $var = self::mevcut($anahtar, $kul);
        if ($var !== null) return $var;
        try {
            $cariId = (int)($s['cari_id'] ?? 0);
            $k = self::satisciKisiti($kul);
            $cari = Db::one('SELECT id, satisci_id FROM cariler WHERE id = ?', [$cariId]);
            if (!$cari || ($k !== null && (int)$cari['satisci_id'] !== $k)) throw new IsHatasi('Müşteri bulunamadı veya size atanmamış.');
            $kalemler = $s['kalemler'] ?? null;
            if (!is_array($kalemler) || !$kalemler || count($kalemler) > 50) throw new IsHatasi('Siparişte 1-50 kalem olmalı.');
            $satirlar = []; $gorulen = [];
            foreach ($kalemler as $i => $kl) {
                $n = $i + 1; $kl = is_array($kl) ? $kl : [];
                $u = Db::one('SELECT id, stok_kodu, ad, temel_birim, satis_fiyati FROM urunler WHERE id = ? AND aktif = 1', [(int)($kl['urun_id'] ?? 0)]);
                if (!$u) throw new IsHatasi("Kalem $n: ürün bulunamadı veya pasif.");
                if ($u['satis_fiyati'] === null) throw new IsHatasi("Kalem $n: {$u['stok_kodu']} için satış fiyatı tanımlı değil.");
                $ud = ['id' => (int)$u['id'], 'stok_kodu' => $u['stok_kodu'], 'ad' => $u['ad'], 'temel_birim' => $u['temel_birim']];
                // API sözleşmesi: miktar nokta-ondalıklıdır (mobil uygulama virgülü noktaya çevirir); bu yüzden "1.500" = 1,5. Binlik ayracı yok.
                try { $milli = Stok::miktarTemele($ud, str_replace('.', ',', trim((string)($kl['miktar'] ?? ''))), trim((string)($kl['birim'] ?? '')) ?: $u['temel_birim']); }
                catch (StokHatasi $e) { throw new IsHatasi("Kalem $n: " . $e->getMessage()); }
                if (isset($gorulen[$u['id']])) { $satirlar[$gorulen[$u['id']]]['miktar'] += $milli; continue; } // aynı ürün iki kez eklenmişse birleştir
                $gorulen[$u['id']] = count($satirlar);
                // Fiyat DAİMA sunucudaki güncel liste fiyatıdır; istemcinin gönderdiği fiyat dikkate alınmaz (manipülasyon yok).
                $satirlar[] = ['urun_id' => (int)$u['id'], 'miktar' => $milli, 'fiyat4' => Hesap::fiyatDb((string)$u['satis_fiyati']), 'iskonto_bp' => 0];
            }
            $tarih = self::tarih((string)($s['tarih'] ?? ''));
            $depo = (int)Db::value('SELECT MIN(id) FROM depolar');
            $y = Satis::siparisOlustur($cariId, $depo, $tarih, $satirlar, 0, $anahtar, $kul);
            self::siparisEk((int)$y['id'], $s);
            $t = Db::value('SELECT toplam FROM siparisler WHERE id = ?', [$y['id']]);
            return $r('olustu', ['belge_no' => $y['belge_no'], 'siparis_durum' => $y['durum'], 'toplam' => (string)$t, 'mesaj' => $y['risk_notu']]);
        } catch (IsHatasi $e) {
            // Yarış: aynı anahtarla eşzamanlı ikinci istek kilit sırasında "zaten kaydedildi" görür → mevcut sonucu döndür.
            $var = self::mevcut($anahtar, $kul);
            if ($var !== null) return $var;
            return $r('hata', ['mesaj' => $e->getMessage(), 'kalici' => true]);
        } catch (\Throwable $e) {
            error_log('[demirtas-api] sipariş: ' . $e->getMessage());
            return $r('hata', ['mesaj' => 'Sunucu hatası; daha sonra tekrar denenecek.', 'kalici' => false]);
        }
    }

    /** Sipariş notu ve teslim tarihi. Sütunlar migrations/2026-12-siparis-notu.sql ile gelir; henüz uygulanmadıysa sipariş yine kaydedilir, ek alanlar atlanır. */
    private static function siparisEk(int $id, array $s): void
    {
        $not = trim(preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/u', '', (string)($s['not'] ?? '')) ?? '');
        $teslim = (string)($s['teslim_tarihi'] ?? '');
        if ($not === '' && $teslim === '') return;
        try {
            if (Db::value("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'siparisler' AND COLUMN_NAME IN ('aciklama','teslim_tarihi')") < 2) {
                error_log('[demirtas-api] siparisler.aciklama/teslim_tarihi yok; migrations/2026-12-siparis-notu.sql uygulanmalı.');
                return;
            }
            $d = \DateTimeImmutable::createFromFormat('!Y-m-d', $teslim);
            $teslimDb = ($d !== false && $d->format('Y-m-d') === $teslim) ? max($teslim, date('Y-m-d')) : null;
            if ($teslimDb !== null && $teslimDb > date('Y-m-d', strtotime('+365 days'))) $teslimDb = null;
            Db::run('UPDATE siparisler SET aciklama = ?, teslim_tarihi = ? WHERE id = ?', [$not === '' ? null : mb_substr($not, 0, 200), $teslimDb, $id]);
        } catch (\Throwable $e) { error_log('[demirtas-api] sipariş notu: ' . $e->getMessage()); }
    }

    private static function mevcut(string $anahtar, array $kul): ?array
    {
        $x = Db::one('SELECT belge_no, durum, toplam, olusturan_id FROM siparisler WHERE kaynak_key = ?', ['siparis:' . $anahtar]);
        if (!$x) return null;
        if ((int)$x['olusturan_id'] !== $kul['id']) return ['istemci_anahtar' => $anahtar, 'durum' => 'hata', 'mesaj' => 'Anahtar çakışması.', 'kalici' => true];
        return ['istemci_anahtar' => $anahtar, 'durum' => 'zaten_var', 'belge_no' => $x['belge_no'], 'siparis_durum' => $x['durum'], 'toplam' => (string)$x['toplam']];
    }

    /** Telefondaki sipariş tarihi: gelecekte olamaz, 60 günden eski olamaz; aksi halde bugünün tarihi kullanılır. */
    private static function tarih(string $t): string
    {
        $d = \DateTimeImmutable::createFromFormat('!Y-m-d', $t);
        $bugun = date('Y-m-d');
        if ($d === false || $d->format('Y-m-d') !== $t || $t > $bugun || $t < date('Y-m-d', strtotime('-60 days'))) return $bugun;
        return $t;
    }
}
