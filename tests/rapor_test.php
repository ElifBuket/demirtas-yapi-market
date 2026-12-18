<?php
declare(strict_types=1);
/** Yönetim paneli hesap testleri (*_test veritabanı). */
require dirname(__DIR__) . '/src/autoload.php';
use App\Core\{Config, Db};
use App\Services\{Hesap, Rapor, Satis};

if (!str_ends_with(Config::env('DB_NAME', 'demirtas'), '_test')) { fwrite(STDERR, "Yalnızca *_test.\n"); exit(2); }
$pass = 0; $fail = 0;
function esit(string $ad, mixed $a, mixed $b): void { global $pass, $fail; if ($a === $b) { $pass++; return; } $fail++; echo "BAŞARISIZ: $ad [" . var_export($a, true) . ' != ' . var_export($b, true) . "]\n"; }
foreach (['tedarikci_faturalari', 'satis_iade_kalemleri', 'satis_iadeleri', 'satin_alma_kalemleri', 'satin_alma_siparisleri', 'tahsilat_dagitim', 'tahsilatlar', 'fatura_kalemleri', 'irsaliye_kalemleri', 'irsaliyeler', 'fatura_iptal', 'faturalar', 'siparis_kalemleri', 'siparisler', 'belge_sayaclari', 'kasa_hareketleri', 'odeme_iptal', 'cari_hareketler', 'stok_hareketleri', 'urun_birim_cevrim', 'urun_fiyat_gecmisi', 'urunler', 'cariler'] as $t) Db::run("DELETE FROM $t");
$bugun = '2026-06-15';
$c1 = Db::insert("INSERT INTO cariler (kod, unvan, tip, risk_limitsiz) VALUES ('R1','Müşteri 1','musteri',1)");
$c2 = Db::insert("INSERT INTO cariler (kod, unvan, tip, risk_limitsiz) VALUES ('R2','Müşteri 2','musteri',1)");
$ce = Db::insert("INSERT INTO cariler (kod, unvan, tip, para_birimi) VALUES ('RE','Euro Müşteri','musteri','EUR')");
$ct = Db::insert("INSERT INTO cariler (kod, unvan, tip) VALUES ('RT','Tedarikçi','tedarikci')");
$u = Db::insert("INSERT INTO urunler (stok_kodu, ad, kategori, temel_birim, kdv_orani, alis_fiyati, kritik_stok) VALUES ('R-U','U','T','adet',20,'10.0000','5')");
Db::run("INSERT INTO stok_hareketleri (urun_id, depo_id, tarih, tur, miktar) VALUES (?,1,'2026-01-01','acilis',100)", [$u]);
// Devir bakiyeleri
Db::run("INSERT INTO cari_hareketler (cari_id, tarih, tur, borc, alacak) VALUES (?, '2025-12-31','acilis',500,0)", [$c1]);
Db::run("INSERT INTO cari_hareketler (cari_id, tarih, tur, borc, alacak) VALUES (?, '2025-12-31','acilis',200,0)", [$ce]);
Db::run("INSERT INTO cari_hareketler (cari_id, tarih, tur, borc, alacak) VALUES (?, '2025-12-31','acilis',0,300)", [$ct]);
$kul = ['id' => null, 'rol' => 'patron'];
function fatura(int $cari, string $tarih, int $vadeGun, int $milli, int $f4): array {
    global $kul, $u;
    $k = bin2hex(random_bytes(16));
    $s = Satis::siparisOlustur($cari, 1, $tarih, [['urun_id' => $u, 'miktar' => $milli, 'fiyat4' => $f4, 'iskonto_bp' => 0]], 0, $k, $kul);
    $kid = (int)Db::value('SELECT id FROM siparis_kalemleri WHERE siparis_id = ?', [$s['id']]);
    $i = Satis::irsaliyeKes($s['id'], [$kid => $milli], $tarih, bin2hex(random_bytes(16)), $kul);
    return Satis::faturaKes([$i['id']], $vadeGun, $tarih, bin2hex(random_bytes(16)), $kul);
}
// Faturalar: 1 adet x 100 TL + %20 = 120 TL
$fBugun = fatura($c1, $bugun, 30, 1000, 1000000);          // vade 15.07 → gelmemiş
$fGec20 = fatura($c1, '2026-05-01', 25, 1000, 1000000);    // vade 26.05 → 20 gün gecikmiş
$fGec45 = fatura($c2, '2026-04-01', 30, 1000, 1000000);    // vade 01.05 → 45 gün
$fGec120 = fatura($c2, '2026-01-10', 10, 1000, 1000000);   // vade 20.01 → 146 gün
$fYakin = fatura($c2, $bugun, 5, 2000, 1000000);           // 240 TL, vade 20.06
// Çek: c2 fatura Gec120'yi (120 TL) çekle öde; vade 25.06
Satis::tahsilatGir($c2, 12000, 'cek', $bugun, '2026-06-25', 'CK', null, bin2hex(random_bytes(16)), $kul);
// (FIFO: en eski vade → Gec120 kapanır)

$o = Rapor::ozet($bugun);
esit('günlük satış = bugünkü 2 fatura (120 + 240)', $o['gunluk_satis'], 36000);
esit('aylık satış (haziran)', $o['aylik_satis'], 36000);
// c1: 500 devir + 120 + 120 = 740 TL ; c2: 120 + 120 + 240 − 120 = 360 TL → 1100 TL = 110000 kuruş
esit('TRY alacak toplamı', $o['alacak'], 110000);
esit('EUR alacak ayrı', $o['alacak_eur'], 20000);
esit('kur yokken EUR TL karşılığı verilmez', $o['alacak_eur_tl'], null);
\App\Services\Kur::kaydet($bugun, 'EUR', 361234, 'elle', $kul);
$o2 = Rapor::ozet($bugun);
esit('EUR alacak TL karşılığı (200 € x 36,1234)', $o2['alacak_eur_tl'], 722468);
esit('genel alacak = TL + EUR karşılığı', $o2['alacak_genel_tl'], 110000 + 722468);
esit('TL alacak EUR kurundan etkilenmez', $o2['alacak'], 110000);
esit('tedarikçi borcu', $o['borc'], 30000);
esit('portföy çek', $o['portfoy_cek'], 12000);
$y = Rapor::yaslandirma($bugun);
esit('vadesi gelmemiş (120 + 240)', $y['vadesi_gelmemis'], 36000);
esit('0-30 gün gecikmiş', $y['g0_30'], 12000);
esit('31-60 gün', $y['g31_60'], 12000);
esit('61-90 gün', $y['g61_90'], 0);
esit('90+ gün (çekle kapandı → 0)', $y['g90_ustu'], 0);
esit('fatura toplamı = kovaların toplamı', $y['fatura_toplam'], 36000 + 12000 + 12000);
esit('en borçlu 1.', (int)Rapor::enBorclular(1)[0]['id'], $c1);
esit('en borçlu tutarı', Rapor::enBorclular(1)[0]['bakiye'], '740.00');
esit('en çok alan', (int)Rapor::enCokAlanlar($bugun, 30, 1)[0]['id'], $c2);
$n = Rapor::nakitAkisi($bugun, 30);
esit('30 gün', count($n['gunler']), 30);
esit('gecikmiş açık faturalar', $n['gecikmis'], 24000);
$gun = array_column($n['gunler'], null, 'tarih');
esit('20.06 vade: 240 TL fatura', $gun['2026-06-20']['fatura'], 24000);
esit('25.06 vade: 120 TL çek', $gun['2026-06-25']['cek'], 12000);
esit('15.07 vade 30 gün ufkunun dışında → ufuk_disi', $n['ufuk_disi'], 12000);
esit('toplam giriş = 240 + 120', $n['toplam_giris'], 36000);
esit('gecikmiş çek yok', count(Rapor::gecikmisCekler($bugun)), 0);
esit('ileri tarihte gecikmiş çek var', count(Rapor::gecikmisCekler('2026-07-01')), 1);
// Tutarlılık: açık fatura kalanı = gecikmiş + ufuk içi fatura + ufuk dışı
$fatGiris = array_sum(array_column($n['gunler'], 'fatura'));
esit('faturalar: gecikmiş + 30 gün + sonrası = yaşlandırma toplamı', $n['gecikmis'] + $fatGiris + $n['ufuk_disi'], $y['fatura_toplam']);
esit('stok değeri: 100 - 6 satılan = 94 adet x 10 TL', $o['stok_degeri'], 94 * 1000);

// Ürün bazında kârlılık: 6 adet x 100 TL = 600 TL gelir; maliyet 6 x 10 = 60 TL; kâr 540 TL; marj %90
$kl = Rapor::karlilik('2020-01-01', $bugun);
esit('kârlılık: tek ürün', count($kl), 1);
esit('kârlılık gelir', $kl[0]['gelir'], 60000);
esit('kârlılık maliyet', $kl[0]['maliyet'], 6000);
esit('kârlılık kâr', $kl[0]['kar'], 54000);
esit('kârlılık marj (baz puan)', $kl[0]['marj_bp'], 9000);
esit('dönem dışı → boş', Rapor::karlilik('2019-01-01', '2019-12-31'), []);
Db::run("UPDATE urunler SET alis_fiyati = NULL WHERE id = ?", [$u]);
$kl = Rapor::karlilik('2020-01-01', $bugun);
esit('alış fiyatı yoksa kâr hesaplanmaz', [$kl[0]['kar'], $kl[0]['maliyet']], [null, null]);
Db::run("UPDATE urunler SET alis_fiyati = '10.0000' WHERE id = ?", [$u]);
// Tahsilat özeti: bugün 120 TL çek (portföyde) alınmıştı
esit('bugünkü tahsilat', Rapor::ozet($bugun)['gunluk_tahsilat'], 12000);

// KDV özeti: 5 fatura (1+1+1+1 adet ×100 TL, 2 adet ×100 TL), hepsi %20 → matrah 600 TL, KDV 120 TL (60.000 / 12.000 kuruş), bugün dönemi
$kd = Rapor::kdvOzet('2026-01-01', $bugun);
esit('KDV özeti satış matrahı', [$kd['oranlar'][20]['matrah'], $kd['oranlar'][20]['kdv']], [60000, 12000]);
esit('KDV özeti diğer oranlar sıfır', [$kd['oranlar'][0]['matrah'], $kd['oranlar'][10]['matrah'], $kd['oranlar'][1]['kdv']], [0, 0, 0]);
esit('KDV özeti toplamı faturalar toplamıyla tutarlı', $kd['satis_matrah'] + $kd['satis_kdv'], (int)Hesap::kurus((string)Db::value('SELECT SUM(toplam) FROM faturalar')));
esit('KDV özeti fatura sayısı', $kd['fatura_sayisi'], 5);
esit('KDV özeti dönem dışı boş', Rapor::kdvOzet('2019-01-01', '2019-12-31')['satis_kdv'], 0);
esit('KDV özeti dar dönem (yalnız bugün: 2 fatura)', Rapor::kdvOzet($bugun, $bugun)['fatura_sayisi'], 2);
Db::run("INSERT INTO tedarikci_faturalari (cari_id, belge_no, tarih, vade_tarihi, matrah, kdv, toplam, kaynak_key) VALUES (?, 'KDV-A1', ?, ?, 200.00, 40.00, 240.00, 'kdvtest1')", [$ct, $bugun, $bugun]);
$kd = Rapor::kdvOzet('2026-01-01', $bugun);
esit('KDV özeti alış KDV + ödenecek', [$kd['alis_kdv'], $kd['odenecek']], [4000, 8000]);
Db::run("DELETE FROM tedarikci_faturalari WHERE belge_no = 'KDV-A1'");

echo "\nRapor testleri: $pass geçti, $fail başarısız\n";
exit($fail ? 1 : 0);
