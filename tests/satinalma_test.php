<?php
declare(strict_types=1);
/**
 * Satın alma siparişi ve siparişe karşı mal kabul testleri (yalnızca *_test veritabanı).
 *   DB_NAME=demirtas_test php tests/satinalma_test.php
 */
require dirname(__DIR__) . '/src/autoload.php';

use App\Core\{Config, Db, Roles};
use App\Services\{Hesap, IsHatasi, SatinAlma};

if (!str_ends_with(Config::env('DB_NAME', 'demirtas'), '_test')) { fwrite(STDERR, "Güvenlik: yalnızca ..._test veritabanı.\n"); exit(2); }
$pass = 0; $fail = 0;
function ok(string $ad, bool $k, string $d = ''): void { global $pass, $fail; if ($k) { $pass++; return; } $fail++; echo "BAŞARISIZ: $ad" . ($d !== '' ? " [$d]" : '') . "\n"; }
function esit(string $ad, mixed $a, mixed $b): void { ok($ad, $a === $b, var_export($a, true) . ' != ' . var_export($b, true)); }
function hata(string $ad, callable $f, string $parca = ''): void {
    try { $f(); ok($ad, false, 'hata beklendi'); } catch (IsHatasi $e) { ok($ad, $parca === '' || str_contains($e->getMessage(), $parca), $e->getMessage()); }
}
function anh(): string { return bin2hex(random_bytes(16)); }

foreach (['satis_iade_kalemleri', 'satis_iadeleri', 'satin_alma_kalemleri', 'satin_alma_siparisleri', 'tahsilat_dagitim', 'fatura_iptal', 'odeme_dagitim', 'stok_hareketleri', 'kasa_hareketleri', 'odeme_iptal', 'cari_hareketler', 'urun_birim_cevrim', 'urun_fiyat_gecmisi', 'urunler', 'cariler'] as $t) {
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

echo "\n$pass geçti, $fail başarısız\n";
exit($fail ? 1 : 0);
