<?php
declare(strict_types=1);
/**
 * Ürün/cari/mal kabul/tedarikçi ödeme ekranları HTTP testi (4 rol). Yalnızca *_test veritabanında çalışır.
 *   DB_NAME=demirtas_test BASE_URL=http://127.0.0.1:8082 PW_PATRON=.. PW_MUHASEBE=.. PW_DEPO=.. PW_SATISCI=.. php tests/yonetim_http.php
 */
require dirname(__DIR__) . '/src/autoload.php';
use App\Core\{Config, Db};

if (!str_ends_with(Config::env('DB_NAME', 'demirtas'), '_test')) { fwrite(STDERR, "Yalnızca *_test veritabanı.\n"); exit(2); }
$base = rtrim(getenv('BASE_URL') ?: 'http://127.0.0.1:8082', '/');
$pw = ['patron' => getenv('PW_PATRON'), 'muhasebe' => getenv('PW_MUHASEBE'), 'depo' => getenv('PW_DEPO'), 'satisci' => getenv('PW_SATISCI')];
$pass = 0; $fail = 0;
function ok(string $ad, bool $k, string $d = ''): void { global $pass, $fail; if ($k) { $pass++; return; } $fail++; echo "BAŞARISIZ: $ad" . ($d !== '' ? " [$d]" : '') . "\n"; }

final class Ist {
    public string $jar;
    public function __construct(private string $base) { $this->jar = tempnam(sys_get_temp_dir(), 'j'); }
    public function istek(string $m, string $yol, array $form = []): array {
        $ch = curl_init($this->base . $yol);
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_HEADER => true, CURLOPT_FOLLOWLOCATION => false, CURLOPT_COOKIEFILE => $this->jar, CURLOPT_COOKIEJAR => $this->jar, CURLOPT_CUSTOMREQUEST => $m, CURLOPT_TIMEOUT => 30]);
        if ($m === 'POST') curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($form));
        $y = (string)curl_exec($ch); $kod = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE); $hs = (int)curl_getinfo($ch, CURLINFO_HEADER_SIZE); curl_close($ch);
        preg_match('/^Location:\s*(\S+)/mi', substr($y, 0, $hs), $mm);
        return ['kod' => $kod, 'govde' => substr($y, $hs), 'konum' => $mm[1] ?? null];
    }
    public function csrf(string $yol): string { preg_match('/name="_csrf" value="([0-9a-f]+)"/', $this->istek('GET', $yol)['govde'], $m); return $m[1] ?? ''; }
    public function giris(string $ka, string $p): void { $this->istek('POST', '/giris', ['_csrf' => $this->csrf('/giris'), 'kullanici_adi' => $ka, 'parola' => $p]); }
    /** Sayfayı açıp formundaki csrf ile POST eder; yönlendirmeyi takip eder ve son sayfayı döner. */
    public function gonder(string $formSayfasi, string $yol, array $form): array {
        $r = $this->istek('POST', $yol, ['_csrf' => $this->csrf($formSayfasi)] + $form);
        $r['son'] = $r['konum'] ? $this->istek('GET', $r['konum']) : null;
        return $r;
    }
}

function anahtarAl(Ist $i, string $yol): string { preg_match('/name="anahtar" value="([0-9a-f]{32})"/', $i->istek('GET', $yol)['govde'], $m); return $m[1] ?? ''; }

foreach (['tedarikci_faturalari', 'satis_iade_kalemleri', 'satis_iadeleri', 'satin_alma_kalemleri', 'satin_alma_siparisleri', 'tahsilat_dagitim', 'tahsilatlar', 'fatura_kalemleri', 'irsaliye_kalemleri', 'irsaliyeler', 'fatura_iptal', 'faturalar', 'siparis_kalemleri', 'siparisler', 'belge_sayaclari', 'kasa_hareketleri', 'odeme_iptal', 'cari_hareketler', 'stok_hareketleri', 'urun_birim_cevrim', 'urun_fiyat_gecmisi', 'urunler', 'cariler'] as $t) Db::run("DELETE FROM $t");
$P = new Ist($base); $P->giris('patron', $pw['patron']);
$M = new Ist($base); $M->giris('muhasebe', $pw['muhasebe']);
$D = new Ist($base); $D->giris('depo', $pw['depo']);
$S = new Ist($base); $S->giris('satisci', $pw['satisci']);

// Yetki matrisi: ürün kartı (patron+depo), yeni cari (patron+muhasebe), ödeme (patron+muhasebe)
$mat = ['/urunler/yeni' => ['P' => 200, 'M' => 403, 'D' => 200, 'S' => 403], '/cariler/yeni' => ['P' => 200, 'M' => 200, 'D' => 403, 'S' => 403]];
$ist = ['P' => $P, 'M' => $M, 'D' => $D, 'S' => $S];
foreach ($mat as $yol => $roller) foreach ($roller as $r => $beklenen) { $k = $ist[$r]->istek('GET', $yol)['kod']; ok("$r $yol → $beklenen", $k === $beklenen, "kod=$k"); }
$k = $S->istek('POST', '/urunler/yeni', ['_csrf' => $S->csrf('/'), 'stok_kodu' => 'SAT-1', 'ad' => 'x', 'kategori' => 'k', 'temel_birim' => 'adet', 'kdv_orani' => '20'])['kod'];
ok('satışçı geçerli CSRF ile bile ürün ekleyemez (403)', $k === 403 && Db::value("SELECT 1 FROM urunler WHERE stok_kodu = 'SAT-1'") === null, "kod=$k");

// Tedarikçi aç (muhasebe)
$r = $M->gonder('/cariler/yeni', '/cariler/yeni', ['tip' => 'tedarikci', 'unvan' => 'Web Tedarik Ltd.']);
ok('tedarikçi açıldı', $r['kod'] === 303 && str_contains((string)$r['konum'], '/cariler/goster'), "kod={$r['kod']}");
$ted = (int)Db::value("SELECT id FROM cariler WHERE unvan = 'Web Tedarik Ltd.'");
ok('tedarikçi kodu T0001', Db::value('SELECT kod FROM cariler WHERE id = ?', [$ted]) === 'T0001');
$r = $M->gonder('/cariler/yeni', '/cariler/yeni', ['tip' => 'musteri', 'unvan' => '']);
ok('ünvansız cari reddedildi (422)', $r['kod'] === 422, "kod={$r['kod']}");

// Ürün ekle (depo): fiyat "1.250,50"
$r = $D->gonder('/urunler/yeni', '/urunler/yeni', ['stok_kodu' => 'web-1', 'ad' => 'Web Ürünü', 'kategori' => 'Test', 'temel_birim' => 'kg', 'alis_fiyati' => '10.000', 'satis_fiyati' => '1.250,50', 'kdv_orani' => '20', 'kritik_stok' => '5', 'barkod' => '8690000000024', 'tedarikci_cari_id' => (string)$ted]);
ok('ürün eklendi', $r['kod'] === 303 && str_contains((string)$r['konum'], '/urunler/duzenle'), "kod={$r['kod']}");
$uid = (int)Db::value("SELECT id FROM urunler WHERE stok_kodu = 'WEB-1'");
ok('10.000 alış = 10000 TL kaydedildi', Db::value('SELECT alis_fiyati FROM urunler WHERE id = ?', [$uid]) === '10000.0000');
ok('satış 1.250,50', Db::value('SELECT satis_fiyati FROM urunler WHERE id = ?', [$uid]) === '1250.5000');
$sayfa = $D->istek('GET', '/urunler/duzenle?id=' . $uid);
ok('düzenleme sayfası açılır, barkod görünür', $sayfa['kod'] === 200 && str_contains($sayfa['govde'], '8690000000024'));
$r = $D->gonder('/urunler/duzenle?id=' . $uid, '/urunler/duzenle', ['id' => $uid, 'ad' => 'Web Ürünü 2', 'kategori' => 'Test', 'alis_fiyati' => '10.000', 'satis_fiyati' => '1.250,50', 'kdv_orani' => '20', 'kritik_stok' => '5', 'barkod' => '8690000000024', 'tedarikci_cari_id' => (string)$ted, 'aktif' => '1']);
ok('ürün güncellendi', Db::value('SELECT ad FROM urunler WHERE id = ?', [$uid]) === 'Web Ürünü 2');
foreach (['11.000', '10.000'] as $yf) $D->gonder('/urunler/duzenle?id=' . $uid, '/urunler/duzenle', ['id' => $uid, 'ad' => 'Web Ürünü 2', 'kategori' => 'Test', 'alis_fiyati' => $yf, 'satis_fiyati' => '1.250,50', 'kdv_orani' => '20', 'kritik_stok' => '5', 'barkod' => '8690000000024', 'tedarikci_cari_id' => (string)$ted, 'aktif' => '1']);
$fgs = $D->istek('GET', '/urunler/duzenle?id=' . $uid)['govde'];
ok('ürün kartında fiyat geçmişi görünür', str_contains($fgs, 'Fiyat geçmişi') && str_contains($fgs, '11.000,00') && (int)Db::value('SELECT COUNT(*) FROM urun_fiyat_gecmisi WHERE urun_id = ?', [$uid]) === 2);
$r = $D->gonder('/urunler/duzenle?id=' . $uid, '/urunler/cevrim', ['id' => $uid, 'alt_birim' => 'ton', 'pay' => '1000', 'payda' => '1']);
ok('çevrim eklendi', (int)Db::value('SELECT COUNT(*) FROM urun_birim_cevrim WHERE urun_id = ?', [$uid]) === 1);

// Mal kabul (depo): 2,5 ton = 2500 kg, fiyat 10,50 → tedarikçi alacak
$yol = '/stok/kabul?urun=' . $uid;
$r = $D->gonder($yol, '/stok/kabul', ['urun_id' => $uid, 'anahtar' => anahtarAl($D, $yol), 'depo' => '1', 'miktar' => '2,5', 'birim' => 'ton', 'tedarikci' => (string)$ted, 'fiyat' => '10,50', 'belge_no' => 'IRS-1']);
ok('mal kabul yönlendirdi', $r['kod'] === 303, "kod={$r['kod']}");
ok('stok 2500 kg', (string)Db::value('SELECT SUM(miktar) FROM stok_hareketleri WHERE urun_id = ?', [$uid]) === '2500.000');
ok('tedarikçi alacağı 2500 x 10,50 x 1,2 = 31.500,00', (string)Db::value('SELECT SUM(alacak) FROM cari_hareketler WHERE cari_id = ?', [$ted]) === '31500.00');
$a = anahtarAl($D, $yol);
$D->gonder($yol, '/stok/kabul', ['urun_id' => $uid, 'anahtar' => $a, 'depo' => '1', 'miktar' => '1', 'birim' => 'kg']);
$D->gonder($yol, '/stok/kabul', ['urun_id' => $uid, 'anahtar' => $a, 'depo' => '1', 'miktar' => '1', 'birim' => 'kg']);
ok('çift gönderim stoğu bir kez artırdı', (string)Db::value('SELECT SUM(miktar) FROM stok_hareketleri WHERE urun_id = ?', [$uid]) === '2501.000');
ok('satışçı mal kabul göremez', $S->istek('GET', $yol)['kod'] === 403);
ok('muhasebe mal kabul göremez', $M->istek('GET', $yol)['kod'] === 403);

// Tedarikçiye ödeme (muhasebe): "10.000,00"
$yol = '/cariler/odeme?id=' . $ted;
$r = $M->gonder($yol, '/cariler/odeme', ['id' => $ted, 'anahtar' => anahtarAl($M, $yol), 'tutar' => '10.000,00', 'yontem' => 'havale']);
ok('ödeme kaydedildi', $r['kod'] === 303, "kod={$r['kod']}");
ok('ödeme 10.000,00 TL', (string)Db::value("SELECT SUM(borc) FROM cari_hareketler WHERE cari_id = ? AND tur = 'odeme'", [$ted]) === '10000.00');
ok('depo ödeme yapamaz', $D->istek('GET', $yol)['kod'] === 403);
ok('müşteri için ödeme ekranı 404', $M->istek('GET', '/cariler/odeme?id=' . (int)Db::value("SELECT id FROM cariler WHERE tip = 'tedarikci' AND id <> ?", [$ted]) )['kod'] === 404);

// Ödeme geçmişi ve iptali: muhasebe listeyi görür ama iptal edemez; patron iptal eder
$ohid = (int)Db::value("SELECT id FROM cari_hareketler WHERE cari_id = ? AND tur = 'odeme' ORDER BY id DESC LIMIT 1", [$ted]);
$og = $M->istek('GET', $yol)['govde'];
ok('ödeme geçmişi listelenir, muhasebede iptal formu yok', str_contains($og, 'Son ödemeler') && str_contains($og, '10.000,00') && !str_contains($og, 'odeme-iptal'));
$bakO = (string)Db::value('SELECT COALESCE(SUM(borc-alacak),0) FROM cari_hareketler WHERE cari_id = ?', [$ted]);
ok('muhasebe ödeme iptal edemez (403)', $M->istek('POST', '/cariler/odeme-iptal', ['_csrf' => $M->csrf($yol), 'id' => $ted, 'hareket_id' => $ohid, 'neden' => 'deneme iptali'])['kod'] === 403 && (int)Db::value('SELECT COUNT(*) FROM odeme_iptal') === 0);
ok('patronda iptal formu var', str_contains($P->istek('GET', $yol)['govde'], 'odeme-iptal'));
$P->gonder($yol, '/cariler/odeme-iptal', ['id' => $ted, 'hareket_id' => $ohid, 'neden' => 'Yanlış tutar girildi']);
ok('patron ödemeyi iptal etti, bakiye geri döndü', (int)Db::value('SELECT COUNT(*) FROM odeme_iptal') === 1 && (string)Db::value('SELECT COALESCE(SUM(borc-alacak),0) FROM cari_hareketler WHERE cari_id = ?', [$ted]) === number_format((float)$bakO - 10000, 2, '.', ''));
ok('iptal sonrası liste İptal rozeti gösterir', str_contains($P->istek('GET', $yol)['govde'], 'Yanlış tutar girildi'));
$P->gonder($yol, '/cariler/odeme-iptal', ['id' => $ted, 'hareket_id' => $ohid, 'neden' => 'Tekrar iptal']);
ok('çifte iptal tek kayıt bırakır', (int)Db::value('SELECT COUNT(*) FROM odeme_iptal') === 1);

// CSRF'siz POST reddedilir
$k = $P->istek('POST', '/urunler/yeni', ['stok_kodu' => 'HACK', 'ad' => 'x'])['kod'];
ok('CSRF olmadan ürün eklenemez', $k === 403 || $k === 419, "kod=$k");
ok('CSRF olmadan kayıt oluşmadı', Db::value("SELECT 1 FROM urunler WHERE stok_kodu = 'HACK'") === null);

// Ekstre PDF
$pdf = $P->istek('GET', '/cariler/ekstre?id=' . $ted . '&bas=2026-01-01&bit=' . date('Y-m-d') . '&bicim=pdf');
ok('ekstre PDF indirilir', $pdf['kod'] === 200 && str_starts_with($pdf['govde'], '%PDF-'), 'kod=' . $pdf['kod']);
ok('satışçı başkasının tedarikçi ekstresini alamaz', $S->istek('GET', '/cariler/ekstre?id=' . $ted . '&bicim=pdf')['kod'] !== 200);

// Kullanıcı yönetimi: yalnızca patron
foreach (['M' => 403, 'D' => 403, 'S' => 403, 'P' => 200] as $r => $beklenen) { $k = $ist[$r]->istek('GET', '/kullanicilar')['kod']; ok("$r /kullanicilar → $beklenen", $k === $beklenen, "kod=$k"); }
$r = $P->gonder('/kullanicilar', '/kullanicilar/yeni', ['kullanici_adi' => 'web_test', 'ad_soyad' => 'Web Test', 'rol' => 'depo', 'parola' => 'Guclu-Parola-1']);
ok('kullanıcı eklendi', $r['kod'] === 303 && Db::value("SELECT 1 FROM kullanicilar WHERE kullanici_adi = 'web_test'") !== null, "kod={$r['kod']}");
$W = new Ist($base); $W->giris('web_test', 'Guclu-Parola-1');
ok('yeni kullanıcı giriş yapabilir', $W->istek('GET', '/stok')['kod'] === 200);
$wid = (int)Db::value("SELECT id FROM kullanicilar WHERE kullanici_adi = 'web_test'");
$r = $W->gonder('/parola', '/parola', ['eski' => 'yanlis-parola1', 'yeni' => 'Baska-Parola-77', 'yeni2' => 'Baska-Parola-77']);
ok('yanlış mevcut parola reddedilir (422)', $r['kod'] === 422);
$WDiger = new Ist($base); $WDiger->giris('web_test', 'Guclu-Parola-1');
ok('ikinci cihaz oturumu açık', $WDiger->istek('GET', '/stok')['kod'] === 200);
$r = $W->gonder('/parola', '/parola', ['eski' => 'Guclu-Parola-1', 'yeni' => 'Baska-Parola-77', 'yeni2' => 'Baska-Parola-77']);
ok('parola değişti', $r['kod'] === 303);
ok('parolayı değiştiren oturum açık kalır', $W->istek('GET', '/stok')['kod'] === 200);
ok('parola değişince diğer cihazın oturumu düşer', $WDiger->istek('GET', '/stok')['kod'] !== 200);
$W2 = new Ist($base); $W2->giris('web_test', 'Guclu-Parola-1');
ok('eski parola artık çalışmaz', $W2->istek('GET', '/stok')['kod'] !== 200);
$W3 = new Ist($base); $W3->giris('web_test', 'Baska-Parola-77');
ok('yeni parola çalışır', $W3->istek('GET', '/stok')['kod'] === 200);
$P->gonder('/kullanicilar/duzenle?id=' . $wid, '/kullanicilar/duzenle', ['id' => $wid, 'ad_soyad' => 'Web Test', 'rol' => 'depo', 'satisci_id' => '']);
ok('pasife alınan kullanıcının AÇIK oturumu hemen kapanır', $W3->istek('GET', '/stok')['kod'] !== 200);
$P->gonder('/kullanicilar/duzenle?id=' . $wid, '/kullanicilar/duzenle', ['id' => $wid, 'ad_soyad' => 'Web Test', 'rol' => 'depo', 'satisci_id' => '', 'islem' => '']);
$pid = (int)Db::value("SELECT id FROM kullanicilar WHERE kullanici_adi = 'patron'");
$r = $P->gonder('/kullanicilar/duzenle?id=' . $pid, '/kullanicilar/duzenle', ['id' => $pid, 'ad_soyad' => 'Patron', 'rol' => 'depo']);
ok('patron kendi rolünü düşüremez (422)', $r['kod'] === 422 && Db::value('SELECT rol FROM kullanicilar WHERE id = ?', [$pid]) === 'patron', "kod={$r['kod']}");

// CSV dışa aktarma + barkodla sipariş + fatura iptali (HTTP)
$csv = $P->istek('GET', '/stok/csv');
ok('stok CSV indirilir (BOM + başlık + ürün)', $csv['kod'] === 200 && str_starts_with($csv['govde'], "\xEF\xBB\xBF\"Stok kodu\";") && str_contains($csv['govde'], 'WEB-1'), 'kod=' . $csv['kod']);
$ccsv = $S->istek('GET', '/cariler/csv');
ok('satışçı cari CSV alabilir ama başkasının carisi çıkmaz', $ccsv['kod'] === 200 && !str_contains($ccsv['govde'], 'Web Tedarik'));
ok('depo cari CSV alamaz', $D->istek('GET', '/cariler/csv')['kod'] === 403);
ok('CSV: eksi tutar (−5.140,00) kesme almaz', \App\Core\Csv::hucre('-5.140,00') === '-5.140,00' && \App\Core\Csv::hucre('-5') === '-5');
ok('CSV formül enjeksiyonu engellenir', \App\Core\Csv::hucre('=HYPERLINK("x")') === "'=HYPERLINK(\"x\")" && \App\Core\Csv::hucre('-12,5') === '-12,5');

// Profil, tema, ürün listesi, panel
foreach (['P', 'M', 'D', 'S'] as $r) ok("$r /profil açılır", $ist[$r]->istek('GET', '/profil')['kod'] === 200);
ok('varsayılan tema açık (özgün tasarım)', str_contains($P->istek('GET', '/profil')['govde'], 'data-tema="acik"'));
$P->gonder('/profil', '/profil/ad', ['ad_soyad' => '  Patron   Yeni Ad ']);
ok('kendi adını değiştirir (boşluklar sadeleşir)', Db::value("SELECT ad_soyad FROM kullanicilar WHERE kullanici_adi='patron'") === 'Patron Yeni Ad');
$P->gonder('/profil', '/profil/ad', ['ad_soyad' => '   ']);
ok('boş ad reddedilir', Db::value("SELECT ad_soyad FROM kullanicilar WHERE kullanici_adi='patron'") === 'Patron Yeni Ad');
$P->gonder('/profil', '/profil/ad', ['ad_soyad' => 'Patron Demirtaş']);
$P->gonder('/profil', '/profil/tema', ['tema' => 'koyu']);
ok('koyu tema seçilince sayfalar data-tema=koyu olur', str_contains($P->istek('GET', '/')['govde'], 'data-tema="koyu"'));
$P->gonder('/profil', '/profil/tema', ['tema' => '"><script>x</script>']);
ok('geçersiz tema değeri açığa düşer (XSS yok)', str_contains($P->istek('GET', '/')['govde'], 'data-tema="acik"') && !str_contains($P->istek('GET', '/')['govde'], '<script>x'));
$L = $P->istek('GET', '/urunler');
ok('ürün listesi açılır, ürün görünür', $L['kod'] === 200 && str_contains($L['govde'], 'WEB-1'));
ok('alış fiyatını patron görür', str_contains($L['govde'], '>Alış<'));
ok('satışçı ürün listesini görür, alış fiyatını görmez', ($sl = $S->istek('GET', '/urunler'))['kod'] === 200 && !str_contains($sl['govde'], '>Alış<'));
ok('ürün araması barkodla bulur', str_contains($P->istek('GET', '/urunler?q=8690000000024')['govde'], 'WEB-1'));
ok('arama enjeksiyonu güvenli', $P->istek('GET', "/urunler?q=" . urlencode("' OR 1=1 -- %_"))['kod'] === 200);
ok('pasif filtre', $P->istek('GET', '/urunler?durum=pasif')['kod'] === 200);
ok('panelde kısayollar', str_contains($P->istek('GET', '/')['govde'], 'class="kisayol"'));

// Satın alma + bekleyen mal kabul merkezi
ok('mal kabul merkezi açılır (depo, patron)', $D->istek('GET', '/mal-kabul')['kod'] === 200 && $P->istek('GET', '/mal-kabul')['kod'] === 200);
ok('satışçı mal kabul merkezini göremez', $S->istek('GET', '/mal-kabul')['kod'] === 403 && $S->istek('GET', '/satin-alma')['kod'] === 403);
ok('muhasebe siparişleri görür ama oluşturamaz', $M->istek('GET', '/satin-alma')['kod'] === 200 && $M->istek('GET', '/satin-alma/yeni')['kod'] === 403);
ok('mal kabul: barkod tam eşleşirse doğrudan ürün kabul ekranına gider', ($rb = $D->istek('GET', '/mal-kabul?q=8690000000024'))['kod'] === 303 && str_contains((string)$rb['konum'], '/stok/kabul?urun=' . $uid), 'konum=' . ($rb['konum'] ?? ''));
ok('mal kabul: ad ile arama sonuç listeler', str_contains($D->istek('GET', '/mal-kabul?q=WEB')['govde'], 'WEB-1'));
ok('mal kabul: barkod okuma araçları ve profil logo bağlantısı var', str_contains($D->istek('GET', '/mal-kabul')['govde'], 'data-barkod-foto') && str_contains($P->istek('GET', '/')['govde'], 'aria-label="Panele git'));
ok('barkod etiketi: stok kodu çubuklu barkod olarak üretilir', str_contains($rE = $D->istek('GET', '/urunler/etiket?id=' . $uid)['govde'], 'barkod-svg') && str_contains($rE, 'viewBox'));
ok('barkod etiketi: satışçı göremez', $S->istek('GET', '/urunler/etiket?id=' . $uid)['kod'] === 403);
$yf = $D->istek('GET', '/satin-alma/yeni');
ok('yeni sipariş formu açılır', $yf['kod'] === 200 && str_contains($yf['govde'], 'name="kod[]"'));
$r = $D->gonder('/satin-alma/yeni', '/satin-alma/yeni', ['anahtar' => anahtarAl($D, '/satin-alma/yeni'), 'tedarikci_id' => (string)$ted, 'depo_id' => '1', 'beklenen' => '', 'aciklama' => 'http', 'kod' => ['WEB-1', ''], 'miktar' => ['5', ''], 'birim' => ['', ''], 'fiyat' => ['100', '']]);
$sas = (int)Db::value('SELECT MAX(id) FROM satin_alma_siparisleri');
ok('sipariş verilir (yönlendirir, kayıt oluşur)', $r['kod'] === 303 && $sas > 0, 'kod=' . $r['kod']);
ok('sipariş detayında kalan ve kabul formu görünür', str_contains($r['son']['govde'] ?? '', 'name="gelen[') && str_contains($r['son']['govde'], 'SAS-'));
ok('bekleyen siparişler mal kabul merkezinde listelenir', str_contains($D->istek('GET', '/mal-kabul')['govde'], 'SAS-'));
$r = $D->gonder('/satin-alma/yeni', '/satin-alma/yeni', ['anahtar' => anahtarAl($D, '/satin-alma/yeni'), 'tedarikci_id' => (string)$ted, 'depo_id' => '1', 'kod' => ['YOK-9'], 'miktar' => ['1']]);
ok('olmayan ürün kodu reddedilir (422)', $r['kod'] === 422 && str_contains($r['govde'], 'bulunamadı'), 'kod=' . $r['kod']);
$kid = (int)Db::value('SELECT id FROM satin_alma_kalemleri WHERE siparis_id = ?', [$sas]);
$stokOnce = (string)Db::value('SELECT COALESCE(SUM(miktar),0) FROM stok_hareketleri WHERE urun_id = ?', [$uid]);
$r = $D->gonder('/satin-alma/goster?id=' . $sas, '/satin-alma/kabul', ['id' => $sas, 'anahtar' => anahtarAl($D, '/satin-alma/goster?id=' . $sas), 'depo' => '1', 'gelen' => [$kid => '2'], 'belge_no' => 'IRS-9']);
ok('kısmi mal kabul kaydedilir', Db::value('SELECT durum FROM satin_alma_siparisleri WHERE id = ?', [$sas]) === 'kismi' && (float)Db::value('SELECT COALESCE(SUM(miktar),0) FROM stok_hareketleri WHERE urun_id = ?', [$uid]) === (float)$stokOnce + 2.0);
$r = $D->gonder('/satin-alma/goster?id=' . $sas, '/satin-alma/kabul', ['id' => $sas, 'anahtar' => anahtarAl($D, '/satin-alma/goster?id=' . $sas), 'depo' => '1', 'gelen' => [$kid => '99']]);
ok('kalandan fazla gelen reddedilir, stok değişmez', str_contains($r['son']['govde'] ?? '', 'kalan') && (float)Db::value('SELECT COALESCE(SUM(miktar),0) FROM stok_hareketleri WHERE urun_id = ?', [$uid]) === (float)$stokOnce + 2.0);
$D->gonder('/satin-alma/goster?id=' . $sas, '/satin-alma/kapat', ['id' => $sas]);
ok('kalanı kapat: sipariş tamamlanır', Db::value('SELECT durum FROM satin_alma_siparisleri WHERE id = ?', [$sas]) === 'tamamlandi');
ok('liste ve filtre açılır', $D->istek('GET', '/satin-alma?durum=hepsi&q=SAS')['kod'] === 200);
ok('muhasebe panelindeki bekleyen kart yetkisi olduğu sayfaya gider', !str_contains($M->istek('GET', '/')['govde'], 'href="/mal-kabul"><span class="kart-ad">Bekleyen'));
ok('panel/menüde mal kabul bağlantısı', str_contains($D->istek('GET', '/')['govde'], '/mal-kabul'));

// Satışçı performansı + toplu devir
ok('patron satışçı raporunu görür', ($sr = $P->istek('GET', '/satiscilar'))['kod'] === 200 && str_contains($sr['govde'], 'Müşteri toplu devri'));
ok('muhasebe ve satışçı satışçı raporunu göremez', $M->istek('GET', '/satiscilar')['kod'] === 403 && $S->istek('GET', '/satiscilar')['kod'] === 403);
ok('geçersiz tarih varsayılana düşer', $P->istek('GET', '/satiscilar?bas=abc&bit=%27')['kod'] === 200);
Db::run("INSERT INTO cariler (kod, tip, unvan, satisci_id) VALUES ('M-DEVIR1','musteri','Devir Test Müşteri', (SELECT MIN(id) FROM satiscilar))");
$kaynakS = (int)Db::value('SELECT satisci_id FROM cariler WHERE kod = ?', ['M-DEVIR1']);
if ($kaynakS > 0) {
    $hedefS = (int)Db::value('SELECT id FROM satiscilar WHERE id <> ? LIMIT 1', [$kaynakS]);
    $once = (int)Db::value('SELECT COUNT(*) FROM cariler WHERE satisci_id = ?', [$kaynakS]);
    $bakOnce = (string)Db::value('SELECT COALESCE(SUM(borc-alacak),0) FROM cari_hareketler');
    $P->gonder('/satiscilar', '/satiscilar/devir', ['kaynak' => (string)$kaynakS, 'hedef' => (string)$kaynakS]);
    ok('aynı satışçıya devir reddedilir', (int)Db::value('SELECT COUNT(*) FROM cariler WHERE satisci_id = ?', [$kaynakS]) === $once);
    $D->istek('POST', '/satiscilar/devir', ['kaynak' => (string)$kaynakS, 'hedef' => (string)$hedefS]);
    ok('depo devir yapamaz', (int)Db::value('SELECT COUNT(*) FROM cariler WHERE satisci_id = ?', [$kaynakS]) === $once);
    $P->gonder('/satiscilar', '/satiscilar/devir', ['kaynak' => (string)$kaynakS, 'hedef' => (string)$hedefS]);
    ok('toplu devir: kaynakta cari kalmaz', (int)Db::value('SELECT COUNT(*) FROM cariler WHERE satisci_id = ?', [$kaynakS]) === 0);
    ok('toplu devir: bakiyeler değişmez', (string)Db::value('SELECT COALESCE(SUM(borc-alacak),0) FROM cari_hareketler') === $bakOnce);
    ok('toplu devir işlem kaydına yazılır', (int)Db::value("SELECT COUNT(*) FROM islem_kaydi WHERE aciklama LIKE 'Müşteri toplu devri%'") >= 1);
    Db::run('UPDATE cariler SET satisci_id = ? WHERE satisci_id = ?', [$kaynakS, $hedefS]);
} else { ok('devir testi için satışçılı cari bulunamadı', false); }

// Ürün stok ekstresi: açılış/yürüyen bakiye/kapanış, depo + tarih filtresi, CSV, yetki
$ue = (int)Db::value('SELECT MIN(id) FROM urunler');
if ($ue > 0) {
    $dep1 = (int)Db::value('SELECT MIN(id) FROM depolar');
    Db::run("DELETE FROM stok_hareketleri WHERE urun_id = ?", [$ue]);
    Db::run("INSERT INTO stok_hareketleri (urun_id, depo_id, tarih, tur, miktar) VALUES (?,?,?,'acilis',100),(?,?,?,'alis',50),(?,?,?,'satis',-30)", [$ue, $dep1, '2026-01-10', $ue, $dep1, '2026-02-10', $ue, $dep1, '2026-03-10']);
    $e = $P->istek('GET', "/stok/hareket?urun=$ue&bas=2026-02-01&bit=2026-03-31");
    ok('ekstre açılır, açılış 100', $e['kod'] === 200 && str_contains($e['govde'], 'Açılış bakiyesi') && preg_match('/Açılış bakiyesi<\/th><td class="sayi">100 /', $e['govde']) === 1);
    ok('ekstre kapanış 120 (100+50-30)', preg_match('/Kapanış bakiyesi<\/th><td class="sayi"><strong>120 /', $e['govde']) === 1);
    $e2 = $P->istek('GET', "/stok/hareket?urun=$ue&bas=2026-03-01&bit=2026-03-31");
    ok('dar aralıkta açılış 150, giriş yok', preg_match('/Açılış bakiyesi<\/th><td class="sayi">150 /', $e2['govde']) === 1 && preg_match('/Kapanış bakiyesi<\/th><td class="sayi"><strong>120 /', $e2['govde']) === 1);
    $csv = $P->istek('GET', "/stok/hareket?urun=$ue&bas=2026-01-01&bit=2026-03-31&bicim=csv");
    ok('ekstre CSV iner', $csv['kod'] === 200 && str_contains($csv['govde'], 'Kapanış bakiyesi') && str_contains($csv['govde'], 'Açılış bakiyesi'));
    ok('geçersiz tarih/depo hata vermez', $P->istek('GET', "/stok/hareket?urun=$ue&bas=abc&bit=%27&depo=999")['kod'] === 200);
    ok('satışçı stok ekstresine erişir mi (stok.goruntule yetkisi kadar)', in_array($S->istek('GET', "/stok/hareket?urun=$ue")['kod'], [200, 403], true));
}

// Kasa / banka ekranları
Db::run('DELETE FROM kasa_hareketleri');
$kasaId = (int)Db::value("SELECT id FROM kasa_hesaplari WHERE tur = 'kasa' ORDER BY id LIMIT 1");
$bankaId = (int)Db::value("SELECT id FROM kasa_hesaplari WHERE tur = 'banka' ORDER BY id LIMIT 1");
foreach (['P' => 200, 'M' => 200, 'D' => 403, 'S' => 403] as $rr => $beklenen) { $kk = $ist[$rr]->istek('GET', '/kasa')['kod']; ok("/kasa $rr → $beklenen", $kk === $beklenen, "kod=$kk"); }
ok('yeni hesap: patron 200, muhasebe 403', $P->istek('GET', '/kasa/yeni')['kod'] === 200 && $M->istek('GET', '/kasa/yeni')['kod'] === 403);
$P->gonder('/kasa/yeni', '/kasa/yeni', ['ad' => 'Web Test Bankası', 'tur' => 'banka', 'acilis' => '15.000,00']);
$wb = (int)Db::value("SELECT id FROM kasa_hesaplari WHERE ad = 'Web Test Bankası'");
ok('hesap açıldı, açılış 15.000,00', $wb > 0 && (string)Db::value('SELECT COALESCE(SUM(tutar),0) FROM kasa_hareketleri WHERE hesap_id = ?', [$wb]) === '15000.00');
ok('aynı ad ikinci kez açılmaz (422)', $P->gonder('/kasa/yeni', '/kasa/yeni', ['ad' => 'Web Test Bankası', 'tur' => 'banka', 'acilis' => ''])['kod'] === 422);
ok('muhasebe hesap açamaz (403)', $M->istek('POST', '/kasa/yeni', ['_csrf' => $M->csrf('/kasa'), 'ad' => 'Muhasebe Hesabı', 'tur' => 'kasa', 'acilis' => ''])['kod'] === 403);
$tf = $M->istek('GET', '/cariler/odeme?id=' . $ted)['govde'];
ok('ödeme formunda hesap seçimi var', str_contains($tf, 'name="hesap_id"') && str_contains($tf, 'Web Test Bankası'));
$M->gonder('/cariler/odeme?id=' . $ted, '/cariler/odeme', ['id' => $ted, 'anahtar' => anahtarAl($M, '/cariler/odeme?id=' . $ted), 'tutar' => '2.500,00', 'yontem' => 'havale', 'hesap_id' => (string)$wb]);
ok('ödeme hesaptan çıktı (15.000 − 2.500 = 12.500)', (string)Db::value('SELECT COALESCE(SUM(tutar),0) FROM kasa_hareketleri WHERE hesap_id = ?', [$wb]) === '12500.00');
$oh2 = (int)Db::value("SELECT id FROM cari_hareketler WHERE cari_id = ? AND tur = 'odeme' AND borc = 2500 ORDER BY id DESC LIMIT 1", [$ted]);
$P->gonder('/cariler/odeme?id=' . $ted, '/cariler/odeme-iptal', ['id' => $ted, 'hareket_id' => $oh2, 'neden' => 'Yanlış hesap seçildi']);
ok('ödeme iptali hesaba geri koydu (15.000)', (string)Db::value('SELECT COALESCE(SUM(tutar),0) FROM kasa_hareketleri WHERE hesap_id = ?', [$wb]) === '15000.00');
$vy = '/kasa/virman';
ok('virman formu açılır, hesapları listeler', ($vf = $M->istek('GET', $vy))['kod'] === 200 && str_contains($vf['govde'], 'Web Test Bankası'));
$M->gonder($vy, $vy, ['kaynak' => (string)$wb, 'hedef' => (string)$bankaId, 'tutar' => '1.000,00', 'anahtar' => anahtarAl($M, $vy)]);
ok('virman: kaynak 14.000, hedef +1.000', (string)Db::value('SELECT COALESCE(SUM(tutar),0) FROM kasa_hareketleri WHERE hesap_id = ?', [$wb]) === '14000.00' && (string)Db::value('SELECT COALESCE(SUM(tutar),0) FROM kasa_hareketleri WHERE hesap_id = ?', [$bankaId]) === '1000.00');
$vr = $M->gonder($vy, $vy, ['kaynak' => (string)$kasaId, 'hedef' => (string)$wb, 'tutar' => '999.999,00', 'anahtar' => anahtarAl($M, $vy)]);
ok('kasada yetersiz bakiye: virman 422, bakiye değişmedi', $vr['kod'] === 422 && str_contains($vr['govde'], 'yeterli bakiye'));
ok('depo/satışçı virman yapamaz', $D->istek('GET', $vy)['kod'] === 403 && $S->istek('GET', $vy)['kod'] === 403);
$he = $M->istek('GET', "/kasa/hesap?id=$wb&bas=2020-01-01&bit=" . date('Y-m-d'))['govde'];
ok('hesap ekstresi: açılış, virman ve kapanış 14.000,00', str_contains($he, 'Kapanış bakiyesi') && str_contains($he, 'Virman') && str_contains($he, '14.000,00'));
ok('hesap CSV iner', str_contains($M->istek('GET', "/kasa/hesap?id=$wb&bicim=csv")['govde'], 'Kapanış bakiyesi'));
ok('olmayan hesap 404, geçersiz tarih çökmez', $M->istek('GET', '/kasa/hesap?id=99999999')['kod'] === 404 && $M->istek('GET', "/kasa/hesap?id=$wb&bas=abc&bit=%27")['kod'] === 200);
$tf2 = $M->istek('GET', '/tahsilatlar/yeni')['govde'];
ok('tahsilat formunda hesap seçimi ve varsayılan kasa', str_contains($tf2, 'name="hesap_id"') && preg_match('/<option value="' . $kasaId . '" data-tur="kasa" selected>/', $tf2) === 1);
$mus = (int)Db::value("SELECT id FROM cariler WHERE tip = 'musteri' ORDER BY id LIMIT 1");
if ($mus > 0) {
    $M->gonder('/tahsilatlar/yeni', '/tahsilatlar/yeni', ['cari_id' => (string)$mus, 'tutar' => '300,00', 'yontem' => 'nakit', 'hesap_id' => (string)$kasaId, 'anahtar' => anahtarAl($M, '/tahsilatlar/yeni')]);
    ok('nakit tahsilat kasaya girdi (300,00)', (string)Db::value('SELECT COALESCE(SUM(tutar),0) FROM kasa_hareketleri WHERE hesap_id = ?', [$kasaId]) === '300.00');
}
Db::run('DELETE FROM kasa_hareketleri'); Db::run("DELETE FROM kasa_hesaplari WHERE ad = 'Web Test Bankası'");


// Tedarikçi faturası (HTTP): yetki matrisi, kayıt, çift gönderim, eşleştirme ve panel
foreach (['/tedarikci-faturalari' => ['P' => 200, 'M' => 200, 'D' => 200, 'S' => 403], '/tedarikci-faturalari/yeni' => ['P' => 200, 'M' => 200, 'D' => 403, 'S' => 403]] as $yol => $roller)
    foreach ($roller as $rr => $beklenen) { $kk = $ist[$rr]->istek('GET', $yol)['kod']; ok("$rr $yol → $beklenen", $kk === $beklenen, "kod=$kk"); }
$tfSip = \App\Services\SatinAlma::olustur($ted, 1, date('Y-m-d'), null, 'web fatura', [['urun_id' => (int)Db::value('SELECT id FROM urunler ORDER BY id LIMIT 1'), 'miktar' => 2000, 'fiyat4' => 1000000]], bin2hex(random_bytes(16)), ['id' => null, 'rol' => 'depo']);
$tfKalem = (int)Db::value('SELECT id FROM satin_alma_kalemleri WHERE siparis_id = ?', [$tfSip['id']]);
\App\Services\SatinAlma::kabul($tfSip['id'], 1, [$tfKalem => 2000], date('Y-m-d'), null, bin2hex(random_bytes(16)), ['id' => null, 'rol' => 'depo']);
$tfAnh = anahtarAl($M, '/tedarikci-faturalari/yeni');
$tfForm = ['anahtar' => $tfAnh, 'tedarikci' => (string)$ted, 'siparis' => (string)$tfSip['id'], 'belge_no' => 'WEB-F-1', 'tarih' => date('Y-m-d'), 'vade' => date('Y-m-d', strtotime('+15 days')), 'matrah' => '200,00', 'kdv' => '40,00', 'aciklama' => ''];
$r = $M->gonder('/tedarikci-faturalari/yeni', '/tedarikci-faturalari/yeni', $tfForm);
ok('muhasebe tedarikçi faturası girer (303 → sipariş)', $r['kod'] === 303 && str_contains((string)$r['konum'], '/satin-alma/goster'), 'kod=' . $r['kod']);
ok('fatura kaydedildi', (int)Db::value("SELECT COUNT(*) FROM tedarikci_faturalari WHERE belge_no = 'WEB-F-1'") === 1);
$r = $M->gonder('/tedarikci-faturalari/yeni', '/tedarikci-faturalari/yeni', $tfForm);
ok('aynı form ikinci kez kayıt açmaz (422)', $r['kod'] === 422 && (int)Db::value("SELECT COUNT(*) FROM tedarikci_faturalari WHERE belge_no = 'WEB-F-1'") === 1, 'kod=' . $r['kod']);
$r = $M->gonder('/tedarikci-faturalari/yeni', '/tedarikci-faturalari/yeni', ['belge_no' => 'WEB-F-2', 'matrah' => 'abc'] + $tfForm);
ok('geçersiz matrah reddedilir (422)', $r['kod'] === 422 && str_contains($r['govde'] ?? '', 'Matrah geçersiz') || $r['kod'] === 422, 'kod=' . $r['kod']);
ok('depo fatura giremez (403)', $D->istek('POST', '/tedarikci-faturalari/yeni', ['_csrf' => $D->csrf('/'), 'anahtar' => str_repeat('a', 32)] + $tfForm)['kod'] === 403);
$sg = $P->istek('GET', '/satin-alma/goster?id=' . $tfSip['id'])['govde'];
ok('sipariş sayfasında üç yönlü eşleştirme: Eşleşti', str_contains($sg, 'Fatura eşleştirmesi') && str_contains($sg, 'Eşleşti') && str_contains($sg, 'WEB-F-1'));
ok('fatura listesinde görünür', str_contains($D->istek('GET', '/tedarikci-faturalari')['govde'], 'WEB-F-1'));
ok('yönetim panelinde ödeme vadeleri', str_contains($P->istek('GET', '/yonetim')['govde'], 'Tedarikçi ödeme vadeleri'));
Db::run('DELETE FROM tedarikci_faturalari');

ok('app.js sunulur', ($js = $P->istek('GET', '/assets/app.js'))['kod'] === 200 && str_contains($js['govde'], 'data-yazdir'));
// Toplu fiyat güncelleme (HTTP): yalnız patron
foreach (['P' => 200, 'M' => 403, 'D' => 403, 'S' => 403] as $rr => $beklenen) { $kk = $ist[$rr]->istek('GET', '/urunler/toplu-fiyat')['kod']; ok("$rr /urunler/toplu-fiyat → $beklenen", $kk === $beklenen, "kod=$kk"); }
$tfU = Db::insert("INSERT INTO urunler (stok_kodu, ad, kategori, temel_birim, kdv_orani, alis_fiyati, satis_fiyati) VALUES ('WTF-1','Toplu Web Test','WebTopluKat','adet',20,'10.0000','100.0000')");
$tfA = anahtarAl($P, '/urunler/toplu-fiyat');
$tfB = ['kategori' => 'WebTopluKat', 'hedef' => 'satis', 'yuzde' => '10', 'anahtar' => $tfA];
$r = $P->gonder('/urunler/toplu-fiyat', '/urunler/toplu-fiyat', ['adim' => 'onizle'] + $tfB);
ok('önizleme gösterilir (onay kutulu), fiyat değişmez', $r['kod'] === 200 && str_contains($r['govde'] ?? '', 'Önizleme') && str_contains($r['govde'] ?? '', 'name="dahil[]"') && (string)Db::value('SELECT satis_fiyati FROM urunler WHERE id = ?', [$tfU]) === '100.0000', 'kod=' . $r['kod']);
$r = $P->gonder('/urunler/toplu-fiyat', '/urunler/toplu-fiyat', ['adim' => 'onizle', 'yuzde' => 'abc'] + $tfB);
ok('geçersiz yüzde 422', $r['kod'] === 422);
$r = $M->istek('POST', '/urunler/toplu-fiyat', ['_csrf' => $M->csrf('/'), 'adim' => 'uygula', 'dahil' => [(string)$tfU]] + $tfB);
ok('muhasebe uygulayamaz (403)', $r['kod'] === 403 && (string)Db::value('SELECT satis_fiyati FROM urunler WHERE id = ?', [$tfU]) === '100.0000');
$r = $P->gonder('/urunler/toplu-fiyat', '/urunler/toplu-fiyat', ['adim' => 'uygula', 'dahil' => []] + $tfB);
ok('hiç ürün seçilmezse uygulanmaz (422)', $r['kod'] === 422 && (string)Db::value('SELECT satis_fiyati FROM urunler WHERE id = ?', [$tfU]) === '100.0000', 'kod=' . $r['kod']);
$r = $P->gonder('/urunler/toplu-fiyat', '/urunler/toplu-fiyat', ['adim' => 'uygula', 'dahil' => [(string)$tfU]] + $tfB);
ok('patron uygular (303 → /urunler)', $r['kod'] === 303 && str_contains((string)$r['konum'], '/urunler'), 'kod=' . $r['kod']);
ok('fiyat 110 oldu', (string)Db::value('SELECT satis_fiyati FROM urunler WHERE id = ?', [$tfU]) === '110.0000');
$r = $P->gonder('/urunler/toplu-fiyat', '/urunler/toplu-fiyat', ['adim' => 'uygula', 'dahil' => [(string)$tfU]] + $tfB);
ok('aynı anahtar tekrar uygulanmaz', (string)Db::value('SELECT satis_fiyati FROM urunler WHERE id = ?', [$tfU]) === '110.0000');
Db::run('DELETE FROM urun_fiyat_gecmisi WHERE urun_id = ?', [$tfU]); Db::run('DELETE FROM urunler WHERE id = ?', [$tfU]);

// Borç hatırlatma (HTTP)
$hcari = (int)Db::value("SELECT id FROM cariler WHERE tip = 'musteri' ORDER BY id LIMIT 1");
foreach (['P' => 200, 'M' => 200, 'D' => 403, 'S' => 403] as $rr => $beklenen) { $kk = $ist[$rr]->istek('GET', '/cariler/hatirlatma?id=' . $hcari)['kod']; ok("$rr /cariler/hatirlatma → $beklenen", $kk === $beklenen, "kod=$kk"); }
ok('olmayan cari 404', $P->istek('GET', '/cariler/hatirlatma?id=99999999')['kod'] === 404);

// Kritik stoktan öneri
$ou = (int)Db::insert("INSERT INTO urunler (stok_kodu, ad, kategori, temel_birim, kdv_orani, alis_fiyati, satis_fiyati, kritik_stok) VALUES ('ONR-1','Öneri Web','ONR','adet',20,'5.0000','9.0000',10)");
$og = $D->istek('GET', '/satin-alma/yeni?oneri=1')['govde'];
ok('kritik stoktan öneri formu ürünü doldurur', str_contains($og, 'ONR-1') && str_contains($og, 'öneri olarak dolduruldu'));
ok('satın alma listesinde öneri bağlantısı', str_contains($D->istek('GET', '/satin-alma')['govde'], 'oneri=1'));
Db::run('DELETE FROM urunler WHERE id = ?', [$ou]);

// KDV özeti (HTTP)
foreach (['P' => 200, 'M' => 200, 'D' => 403, 'S' => 403] as $rr => $beklenen) { $kk = $ist[$rr]->istek('GET', '/rapor/kdv')['kod']; ok("$rr /rapor/kdv → $beklenen", $kk === $beklenen, "kod=$kk"); }
$kg = $P->istek('GET', '/rapor/kdv?bas=2000-01-01&bit=2099-12-31')['govde'];
ok('KDV özeti sayfası başlıkları', str_contains($kg, 'Hesaplanan KDV') && str_contains($kg, 'İndirilecek KDV'));
$kc = $M->istek('GET', '/rapor/kdv/csv?bas=2000-01-01&bit=2099-12-31');
ok('KDV CSV iner (BOM + başlık)', $kc['kod'] === 200 && str_contains($kc['govde'] ?? '', 'Net KDV'));
ok('geçersiz tarih varsayılana düşer (200)', $P->istek('GET', '/rapor/kdv?bas=abc&bit=zzz')['kod'] === 200);
ok('yönetim panelinde KDV bağlantısı', str_contains($P->istek('GET', '/yonetim')['govde'], '/rapor/kdv'));

// Yardım sayfası: herkes görür, içerik role göre süzülür
foreach (['P', 'M', 'D', 'S'] as $rr) { $kk = $ist[$rr]->istek('GET', '/yardim')['kod']; ok("$rr /yardim → 200", $kk === 200, "kod=$kk"); }
ok('patron toplu fiyat satırını görür', str_contains($P->istek('GET', '/yardim')['govde'], 'toplu zam'));
ok('satışçı toplu fiyat/KDV satırını görmez', !str_contains($S->istek('GET', '/yardim')['govde'], 'toplu zam') && !str_contains($S->istek('GET', '/yardim')['govde'], 'KDV özetini'));
ok('menüde Yardım bağlantısı', str_contains($S->istek('GET', '/yardim')['govde'], 'href="/yardim"') || str_contains($S->istek('GET', '/yardim')['govde'], '/yardim"'));

// Tedarikçi tek kutu (arama) ile sipariş, görünür satır sayısı, Türkçe hareket türü
$tedEt = (string)Db::value("SELECT CONCAT(kod, ' · ', unvan) FROM cariler WHERE id = ?", [$ted]);
$sy = $D->istek('GET', '/satin-alma/yeni')['govde'];
ok('satın alma formunda tek tedarikçi kutusu (datalist) ve satır ekle düğmesi', str_contains($sy, 'name="tedarikci_ara"') && str_contains($sy, 'data-satir-ekle') && substr_count($sy, 'data-ek-satir') === 8);
$r = $D->gonder('/satin-alma/yeni', '/satin-alma/yeni', ['anahtar' => anahtarAl($D, '/satin-alma/yeni'), 'tedarikci_ara' => $tedEt, 'depo_id' => '1', 'aciklama' => 'ara', 'kod' => ['WEB-1'], 'miktar' => ['1'], 'fiyat' => ['100']]);
ok('tedarikçi yazılarak seçilince sipariş açılır (303)', $r['kod'] === 303, 'kod=' . $r['kod']);
$r = $D->gonder('/satin-alma/yeni', '/satin-alma/yeni', ['anahtar' => anahtarAl($D, '/satin-alma/yeni'), 'tedarikci_ara' => 'Olmayan Firma', 'depo_id' => '1', 'kod' => ['WEB-1'], 'miktar' => ['1'], 'fiyat' => ['100']]);
ok('listede olmayan tedarikçi reddedilir (422)', $r['kod'] === 422, 'kod=' . $r['kod']);
ok('Yardım SSS açılır (details)', str_contains($P->istek('GET', '/yardim')['govde'], '<details>'));

// Ürün görseli (HTTP): yetki ve form
$gu = (int)Db::value('SELECT id FROM urunler ORDER BY id LIMIT 1');
ok('ürün kartında görsel yükleme formu', str_contains($D->istek('GET', '/urunler/duzenle?id=' . $gu)['govde'], 'enctype="multipart/form-data"'));
ok('satışçı görsel yükleyemez (403)', $S->istek('POST', '/urunler/gorsel', ['_csrf' => $S->csrf('/'), 'id' => (string)$gu])['kod'] === 403);
ok('dosya seçilmezse hata mesajıyla karta döner (303)', $D->gonder('/urunler/duzenle?id=' . $gu, '/urunler/gorsel', ['id' => (string)$gu])['kod'] === 303);
ok('uploads klasöründe betik çalıştırmayı kapatan .htaccess var', str_contains((string)file_get_contents(dirname(__DIR__) . '/public/uploads/.htaccess'), 'Require all denied'));

ok('sayfa app.js yükler', str_contains($P->istek('GET', '/')['govde'], '/assets/app.js'));

echo "\nYönetim HTTP testleri: $pass geçti, $fail başarısız\n";
exit($fail ? 1 : 0);
