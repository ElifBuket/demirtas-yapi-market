<?php
declare(strict_types=1);
/**
 * Satın alma siparişi ve siparişe karşı mal kabul testleri (yalnızca *_test veritabanı).
 *   DB_NAME=demirtas_test php tests/satinalma_test.php
 */
require dirname(__DIR__) . '/src/autoload.php';

use App\Core\{Config, Db, Roles};
use App\Services\{Alis, Hesap, IsHatasi, SatinAlma, TedarikciFatura};

if (!str_ends_with(Config::env('DB_NAME', 'demirtas'), '_test')) { fwrite(STDERR, "Güvenlik: yalnızca ..._test veritabanı.\n"); exit(2); }
$pass = 0; $fail = 0;
function ok(string $ad, bool $k, string $d = ''): void { global $pass, $fail; if ($k) { $pass++; return; } $fail++; echo "BAŞARISIZ: $ad" . ($d !== '' ? " [$d]" : '') . "\n"; }
function esit(string $ad, mixed $a, mixed $b): void { ok($ad, $a === $b, var_export($a, true) . ' != ' . var_export($b, true)); }
function hata(string $ad, callable $f, string $parca = ''): void {
    try { $f(); ok($ad, false, 'hata beklendi'); } catch (IsHatasi $e) { ok($ad, $parca === '' || str_contains($e->getMessage(), $parca), $e->getMessage()); }
}
function anh(): string { return bin2hex(random_bytes(16)); }

foreach (['tedarikci_faturalari', 'satis_iade_kalemleri', 'satis_iadeleri', 'satin_alma_kalemleri', 'satin_alma_siparisleri', 'tahsilat_dagitim', 'fatura_iptal', 'odeme_dagitim', 'stok_hareketleri', 'kasa_hareketleri', 'odeme_iptal', 'cari_hareketler', 'urun_birim_cevrim', 'urun_fiyat_gecmisi', 'urunler', 'cariler'] as $t) {
    try { Db::run("DELETE FROM $t"); } catch (\Throwable $e) { /* tablo yoksa geç */ }
}
Db::run('DELETE FROM belge_sayaclari');
$kul = ['id' => null, 'kullanici_adi' => 'test', 'rol' => 'depo'];
$ted = Db::insert("INSERT INTO cariler (kod, tip, unvan) VALUES ('T-SAS1','tedarikci','SAS Tedarik A.Ş.')");
$mus = Db::insert("INSERT INTO cariler (kod, tip, unvan) VALUES ('M-SAS1','musteri','Müşteri')");
$u1 = Db::insert("INSERT INTO urunler (stok_kodu, ad, kategori, temel_birim, kdv_orani, alis_fiyati, kritik_stok) VALUES ('SAS-1','Çimento','Test','adet',20,100,10)");
$u2 = Db::insert("INSERT INTO urunler (stok_kodu, ad, kategori, temel_birim, kdv_orani, alis_fiyati) VALUES ('SAS-2','Tuğla','Test','adet',10,5)");
$bugun = date('Y-m-d');
function stok(int $u): string { return (string)Db::value("SELECT COALESCE(SUM(miktar),0) FROM stok_hareketleri WHERE urun_id = ?", [$u]); }
function bakiye(int $c): string { return (string)Db::value("SELECT COALESCE(SUM(alacak - borc),0) FROM cari_hareketler WHERE cari_id = ?", [$c]); }

// yetkiler
ok('depo satın alma yönetir', Roles::can('depo', 'satinalma.yonet'));
ok('muhasebe satın almayı yalnız görür', Roles::can('muhasebe', 'satinalma.goruntule') && !Roles::can('muhasebe', 'satinalma.yonet'));
ok('satışçı satın alma göremez', !Roles::can('satis', 'satinalma.goruntule'));

// sipariş ver
$a = anh();
$r = SatinAlma::olustur($ted, 1, $bugun, null, 'deneme', [['urun_id' => $u1, 'miktar' => 10000, 'fiyat4' => 1000000], ['urun_id' => $u2, 'miktar' => 100000, 'fiyat4' => 50000]], $a, $kul);
ok('belge no biçimi', (bool)preg_match('/^SAS-\d{4}-000001$/', $r['belge_no']), $r['belge_no']);
esit('sipariş stok yazmaz', stok($u1), '0.000');
esit('sipariş cari yazmaz', bakiye($ted), '0.00');
hata('aynı anahtar ikinci kez', fn() => SatinAlma::olustur($ted, 1, $bugun, null, null, [['urun_id' => $u1, 'miktar' => 1000, 'fiyat4' => 10000]], $a, $kul), 'zaten kaydedildi');
hata('boş sipariş', fn() => SatinAlma::olustur($ted, 1, $bugun, null, null, [], anh(), $kul), 'En az bir');
hata('müşteriye sipariş verilmez', fn() => SatinAlma::olustur($mus, 1, $bugun, null, null, [['urun_id' => $u1, 'miktar' => 1000, 'fiyat4' => 10000]], anh(), $kul), 'Tedarikçi');
hata('sıfır miktar', fn() => SatinAlma::olustur($ted, 1, $bugun, null, null, [['urun_id' => $u1, 'miktar' => 0, 'fiyat4' => 10000]], anh(), $kul), 'miktar');
hata('beklenen tarih geçmişte', fn() => SatinAlma::olustur($ted, 1, $bugun, '2000-01-01', null, [['urun_id' => $u1, 'miktar' => 1000, 'fiyat4' => 10000]], anh(), $kul), 'Beklenen');
$id = $r['id'];
$k = Db::all('SELECT id, urun_id FROM satin_alma_kalemleri WHERE siparis_id = ? ORDER BY sira', [$id]);
esit('iki kalem', count($k), 2);

// kısmi mal kabul: 4 adet çimento (100 TL + %20) = 480
$m1 = SatinAlma::kabul($id, 1, [(int)$k[0]['id'] => 4000], $bugun, 'IRS-1', anh(), $kul);
esit('kabul tutarı kuruş (4×100×1,2)', $m1['tutar'], 48000);
ok('henüz tamam değil', $m1['tamam'] === false);
esit('stok 4', stok($u1), '4.000');
esit('tedarikçi alacağı 480', bakiye($ted), '480.00');
esit('durum kısmi', Db::value('SELECT durum FROM satin_alma_siparisleri WHERE id = ?', [$id]), 'kismi');
hata('kalandan fazla', fn() => SatinAlma::kabul($id, 1, [(int)$k[0]['id'] => 7000], $bugun, null, anh(), $kul), 'kalan');
esit('hatalı kabul stok değiştirmez', stok($u1), '4.000');
hata('hiç miktar yok', fn() => SatinAlma::kabul($id, 1, [], $bugun, null, anh(), $kul), 'Gelen miktar');
hata('yabancı kalem', fn() => SatinAlma::kabul($id, 1, [999999 => 1000], $bugun, null, anh(), $kul), 'ait değil');
hata('kısmi siparişte iptal yok', fn() => SatinAlma::iptal($id, $kul), 'hiç mal gelmemiş');
$ak = anh();
SatinAlma::kabul($id, 1, [(int)$k[0]['id'] => 6000], $bugun, null, $ak, $kul);
hata('aynı mal kabul tekrar', fn() => SatinAlma::kabul($id, 1, [(int)$k[1]['id'] => 1000], $bugun, null, $ak, $kul), 'zaten kaydedildi');
esit('çimento tamam', stok($u1), '10.000');
esit('durum hâlâ kısmi (tuğla bekliyor)', Db::value('SELECT durum FROM satin_alma_siparisleri WHERE id = ?', [$id]), 'kismi');
$m3 = SatinAlma::kabul($id, 1, [(int)$k[1]['id'] => 100000], $bugun, null, anh(), $kul);
ok('sipariş tamamlandı', $m3['tamam'] === true);
esit('toplam alacak 1200+550', bakiye($ted), '1750.00');
hata('tamamlanan siparişe kabul', fn() => SatinAlma::kabul($id, 1, [(int)$k[1]['id'] => 1000], $bugun, null, anh(), $kul), 'açık değil');

// iptal ve kalanı kapat
$r2 = SatinAlma::olustur($ted, 1, $bugun, null, null, [['urun_id' => $u1, 'miktar' => 5000, 'fiyat4' => 1000000]], anh(), $kul);
SatinAlma::iptal($r2['id'], $kul);
esit('iptal durumu', Db::value('SELECT durum FROM satin_alma_siparisleri WHERE id = ?', [$r2['id']]), 'iptal');
hata('iptal edilene kabul', fn() => SatinAlma::kabul($r2['id'], 1, [1 => 1000], $bugun, null, anh(), $kul), 'açık değil');
$r3 = SatinAlma::olustur($ted, 1, $bugun, null, null, [['urun_id' => $u1, 'miktar' => 5000, 'fiyat4' => 1000000]], anh(), $kul);
$k3 = Db::value('SELECT id FROM satin_alma_kalemleri WHERE siparis_id = ?', [$r3['id']]);
hata('hiç gelmemiş siparişte kalanı kapat yok', fn() => SatinAlma::kalaniKapat($r3['id'], $kul), 'kısmen');
SatinAlma::kabul($r3['id'], 1, [(int)$k3 => 2000], $bugun, null, anh(), $kul);
SatinAlma::kalaniKapat($r3['id'], $kul);
esit('kalan kapatıldı', Db::value('SELECT durum FROM satin_alma_siparisleri WHERE id = ?', [$r3['id']]), 'tamamlandi');
esit('ardışık belge no', Db::value('SELECT belge_no FROM satin_alma_siparisleri WHERE id = ?', [$r3['id']]), sprintf('SAS-%d-000003', (int)date('Y')));
esit('toplam bakiye 1750+240', bakiye($ted), '1990.00');
esit('stok 12', stok($u1), '12.000');

// ---- Tedarikçi faturası: üç yönlü eşleştirme ve ödeme vadesi ----
$r4 = SatinAlma::olustur($ted, 1, $bugun, null, 'fatura eşleştirme', [['urun_id' => $u1, 'miktar' => 10000, 'fiyat4' => 1000000]], anh(), $kul);
$k4 = (int)Db::value('SELECT id FROM satin_alma_kalemleri WHERE siparis_id = ?', [$r4['id']]);
SatinAlma::kabul($r4['id'], 1, [$k4 => 6000], $bugun, null, anh(), $kul);
$e0 = TedarikciFatura::eslestir($r4['id']);
esit('eşleştirme: sipariş 10 x 100 + KDV', $e0['siparis'], 120000); esit('eşleştirme: kabul 6 adet', $e0['kabul'], 72000); esit('fatura yokken durum', $e0['durum'], 'fatura_yok');
$bak0 = bakiye($ted);
$gun = fn(int $n) => date('Y-m-d', strtotime(($n >= 0 ? '+' : '') . $n . ' days'));
$a1 = anh();
$f1 = TedarikciFatura::kaydet($ted, $r4['id'], 'F-001', $bugun, $gun(10), 60000, 12000, null, $a1, $kul);
esit('fatura cariye borç yazmaz', bakiye($ted), $bak0);
$e1 = TedarikciFatura::eslestir($r4['id']);
esit('fatura = kabul → eşleşti', [$e1['durum'], $e1['fark']], ['eslesti', 0]);
TedarikciFatura::kaydet($ted, $r4['id'], 'F-002', $bugun, $gun(20), 10000, 2000, null, anh(), $kul);
$e2 = TedarikciFatura::eslestir($r4['id']);
esit('fatura fazla', [$e2['durum'], $e2['fark']], ['fatura_fazla', 12000]);
$e3 = TedarikciFatura::eslestir($r3['id']);
esit('faturasız sipariş: fatura yok', $e3['durum'], 'fatura_yok');
$f3 = TedarikciFatura::kaydet($ted, null, 'F-003', $gun(-40), $gun(-10), 10000, 0, 'siparişsiz', anh(), $kul);
esit('siparişsiz fatura kaydedildi', (bool)$f3, true);
hata('aynı anahtar', fn() => TedarikciFatura::kaydet($ted, $r4['id'], 'F-900', $bugun, $gun(5), 1000, 0, null, $a1, $kul), 'zaten kaydedildi');
hata('aynı fatura no', fn() => TedarikciFatura::kaydet($ted, null, 'F-001', $bugun, $gun(5), 1000, 0, null, anh(), $kul), 'zaten kayıtlı');
hata('vade tarihten önce', fn() => TedarikciFatura::kaydet($ted, null, 'F-901', $bugun, $gun(-1), 1000, 0, null, anh(), $kul), 'Vade');
hata('gelecek tarihli fatura', fn() => TedarikciFatura::kaydet($ted, null, 'F-902', $gun(3), $gun(10), 1000, 0, null, anh(), $kul), 'gelecekte');
hata('KDV matrahtan büyük', fn() => TedarikciFatura::kaydet($ted, null, 'F-903', $bugun, $gun(5), 1000, 2000, null, anh(), $kul), 'KDV');
hata('sıfır matrah', fn() => TedarikciFatura::kaydet($ted, null, 'F-904', $bugun, $gun(5), 0, 0, null, anh(), $kul), 'Matrah');
hata('müşteriye fatura girilmez', fn() => TedarikciFatura::kaydet($mus, null, 'F-905', $bugun, $gun(5), 1000, 0, null, anh(), $kul), 'Tedarikçi bulunamadı');
hata('iptal siparişe bağlanamaz', fn() => TedarikciFatura::kaydet($ted, $r2['id'], 'F-906', $bugun, $gun(5), 1000, 0, null, anh(), $kul), 'İptal');
hata('başka tedarikçinin siparişi', function () use ($bugun, $gun, $kul, $r4) {
    $t2 = Db::insert("INSERT INTO cariler (kod, tip, unvan) VALUES ('T-SAS2','tedarikci','Başka Tedarikçi')");
    TedarikciFatura::kaydet($t2, $r4['id'], 'F-907', $bugun, $gun(5), 1000, 0, null, bin2hex(random_bytes(16)), $kul);
}, 'ait değil');
hata('çok büyük tutar', fn() => TedarikciFatura::kaydet($ted, null, 'F-908', $bugun, $gun(5), 3000000001, 0, null, anh(), $kul), 'çok büyük');

// Ödeme vadesi: vadesi en eski faturadan başlayarak mahsup
$o1 = Alis::odeme($ted, 5000, 'nakit', $bugun, anh(), null, $kul);
$v = TedarikciFatura::vadeOzeti($bugun);
esit('vadesi geçmiş (F-003 kalan 50 TL)', $v['gecmis'], 5000);
esit('8-30 gün (F-001 720 + F-002 120)', $v['ay'], 72000 + 12000);
esit('toplam ödenecek', $v['toplam'], 89000);
$o2 = Alis::odeme($ted, 10000, 'havale', $bugun, anh(), null, $kul);
$v = TedarikciFatura::vadeOzeti($bugun);
esit('F-003 kapandı, F-001\'e 50 TL mahsup', [$v['gecmis'], $v['ay'], $v['toplam']], [0, 67000 + 12000, 79000]);
Alis::odemeIptal($o2, 'Yanlış tutar girildi', $bugun, $kul);
$v = TedarikciFatura::vadeOzeti($bugun);
esit('iptal edilen ödeme mahsup sayılmaz', [$v['gecmis'], $v['toplam']], [5000, 89000]);
$l = TedarikciFatura::liste($ted);
esit('liste en yeni önce', $l[0]['belge_no'], 'F-003');
$yedek = $l[array_search('F-001', array_column($l, 'belge_no'), true)];
esit('F-001 henüz ödenmedi', [$yedek['odenen'], $yedek['kalan']], [0, 72000]);
$tek = TedarikciFatura::liste($mus); esit('başka cari listesi boş', $tek, []);
ok('depo ve muhasebe faturaları görür', Roles::can('depo', 'satinalma.goruntule') && Roles::can('muhasebe', 'satinalma.goruntule'));
ok('fatura girişi muhasebe/patron', Roles::can('muhasebe', 'tahsilat.gir') && Roles::can('patron', 'tahsilat.gir') && !Roles::can('depo', 'tahsilat.gir'));

echo "\n$pass geçti, $fail başarısız\n";
exit($fail ? 1 : 0);
