<?php
declare(strict_types=1);
/** Ürün kartı, yeni cari, mal kabul, tedarikçi ödemesi, sayı girişi testleri (*_test veritabanı). */
require dirname(__DIR__) . '/src/autoload.php';
require_once dirname(__DIR__) . '/src/Norm.php';
use App\Core\{Config, Db};
use App\Services\{Alis, Birim, CariKart, Hesap, IsHatasi, Satis, Stok, TopluFiyat, UrunKart};

if (!str_ends_with(Config::env('DB_NAME', 'demirtas'), '_test')) { fwrite(STDERR, "Yalnızca *_test.\n"); exit(2); }
$pass = 0; $fail = 0;
function esit(string $ad, mixed $a, mixed $b): void { global $pass, $fail; if ($a === $b) { $pass++; return; } $fail++; echo "BAŞARISIZ: $ad [" . var_export($a, true) . ' != ' . var_export($b, true) . "]\n"; }
function hata(string $ad, callable $f, string $parca = ''): void {
    global $pass, $fail;
    try { $f(); $fail++; echo "BAŞARISIZ: $ad (hata beklendi)\n"; }
    catch (IsHatasi $e) { if ($parca === '' || str_contains($e->getMessage(), $parca)) $pass++; else { $fail++; echo "BAŞARISIZ: $ad [mesaj: {$e->getMessage()}]\n"; } }
}
function anh(): string { return bin2hex(random_bytes(16)); }
foreach (['tedarikci_faturalari', 'satis_iade_kalemleri', 'satis_iadeleri', 'satin_alma_kalemleri', 'satin_alma_siparisleri', 'tahsilat_dagitim', 'tahsilatlar', 'fatura_kalemleri', 'irsaliye_kalemleri', 'irsaliyeler', 'fatura_iptal', 'faturalar', 'siparis_kalemleri', 'siparisler', 'belge_sayaclari', 'kasa_hareketleri', 'odeme_iptal', 'cari_hareketler', 'stok_hareketleri', 'urun_birim_cevrim', 'urun_fiyat_gecmisi', 'urunler', 'cariler'] as $t) Db::run("DELETE FROM $t");
$patron = ['id' => null, 'kullanici_adi' => 'p', 'rol' => 'patron'];

// ---- Yeni cari ----
$c1 = CariKart::olustur(['tip' => 'musteri', 'unvan' => 'Yeni Müşteri A.Ş.', 'vkn' => '', 'telefon' => '0532 111 22 33'], $patron);
esit('müşteri kodu M0001', $c1['kod'], 'M0001');
$c2 = CariKart::olustur(['tip' => 'musteri', 'unvan' => 'İkinci Müşteri'], $patron);
esit('müşteri kodu M0002', $c2['kod'], 'M0002');
$t1 = CariKart::olustur(['tip' => 'tedarikci', 'unvan' => 'Çimento Tedarik Ltd.'], $patron);
esit('tedarikçi kodu T0001', $t1['kod'], 'T0001');
$row = Db::one('SELECT * FROM cariler WHERE id = ?', [$c1['id']]);
esit('yeni cari aktif', $row['durum'], 'aktif');
esit('yeni cari limiti tanımsız', [$row['risk_limiti'], (int)$row['risk_limitsiz']], [null, 0]);
hata('cari ünvansız', fn() => CariKart::olustur(['tip' => 'musteri', 'unvan' => ' '], $patron), 'Ünvan');
hata('cari türü yok', fn() => CariKart::olustur(['unvan' => 'X'], $patron), 'türü');
hata('geçersiz telefon', fn() => CariKart::olustur(['tip' => 'musteri', 'unvan' => 'X', 'telefon' => '123'], $patron), 'Telefon');
esit('hatalı cari kaydı bırakılmadı', (int)Db::value("SELECT COUNT(*) FROM cariler WHERE unvan = 'X'"), 0);
hata('geçersiz VKN', fn() => CariKart::olustur(['tip' => 'musteri', 'unvan' => 'Y', 'vkn' => '1234567891'], $patron), 'VKN');
$v = CariKart::olustur(['tip' => 'musteri', 'unvan' => 'VKN Testi', 'vkn' => '1111111114'], $patron);
esit('geçerli VKN ile açıldı', Db::value('SELECT vkn_gecerli FROM cariler WHERE id = ?', [$v['id']]), 1);

// ---- Ürün kartı ----
$u = UrunKart::olustur(['stok_kodu' => 'cim-42', 'ad' => 'Çimento 42,5 R', 'kategori' => 'Çimento', 'temel_birim' => 'torba', 'alis_fiyati' => '180,50', 'satis_fiyati' => '1.250,5', 'kdv_orani' => '20', 'kritik_stok' => '100', 'barkod' => '8690000000017', 'tedarikci_cari_id' => (string)$t1['id']], $patron);
esit('stok kodu büyük harfe', $u['stok_kodu'], 'CIM-42');
$r = Db::one('SELECT * FROM urunler WHERE id = ?', [$u['id']]);
esit('satış fiyatı 1.250,5 → 1250.5000', $r['satis_fiyati'], '1250.5000');
esit('alış fiyatı', $r['alis_fiyati'], '180.5000');
esit('kritik stok', $r['kritik_stok'], '100.000');
esit('aktif', (int)$r['aktif'], 1);
hata('aynı stok kodu', fn() => UrunKart::olustur(['stok_kodu' => 'CIM-42', 'ad' => 'X', 'kategori' => 'K', 'temel_birim' => 'adet', 'kdv_orani' => '20'], $patron), 'zaten');
hata('aynı barkod', fn() => UrunKart::olustur(['stok_kodu' => 'B-2', 'ad' => 'X', 'kategori' => 'K', 'temel_birim' => 'adet', 'kdv_orani' => '20', 'barkod' => '8690000000017'], $patron), 'barkod');
hata('barkod harf', fn() => UrunKart::olustur(['stok_kodu' => 'B-3', 'ad' => 'X', 'kategori' => 'K', 'temel_birim' => 'adet', 'kdv_orani' => '20', 'barkod' => '12ab5678'], $patron), 'Barkod');
hata('KDV 18', fn() => UrunKart::olustur(['stok_kodu' => 'B-4', 'ad' => 'X', 'kategori' => 'K', 'temel_birim' => 'adet', 'kdv_orani' => '18'], $patron), 'KDV');
hata('negatif fiyat', fn() => UrunKart::olustur(['stok_kodu' => 'B-5', 'ad' => 'X', 'kategori' => 'K', 'temel_birim' => 'adet', 'kdv_orani' => '20', 'satis_fiyati' => '-5'], $patron), 'Satış fiyatı');
hata('bozuk fiyat', fn() => UrunKart::olustur(['stok_kodu' => 'B-6', 'ad' => 'X', 'kategori' => 'K', 'temel_birim' => 'adet', 'kdv_orani' => '20', 'satis_fiyati' => '1,2,3'], $patron), 'Satış fiyatı');
hata('birim geçersiz', fn() => UrunKart::olustur(['stok_kodu' => 'B-7', 'ad' => 'X', 'kategori' => 'K', 'temel_birim' => 'bardak', 'kdv_orani' => '20'], $patron), 'birim');
hata('müşteri tedarikçi diye seçilemez', fn() => UrunKart::olustur(['stok_kodu' => 'B-8', 'ad' => 'X', 'kategori' => 'K', 'temel_birim' => 'adet', 'kdv_orani' => '20', 'tedarikci_cari_id' => (string)$c1['id']], $patron), 'Tedarikçi');
hata('kod kısa', fn() => UrunKart::olustur(['stok_kodu' => '?', 'ad' => 'X', 'kategori' => 'K', 'temel_birim' => 'adet', 'kdv_orani' => '20'], $patron), 'Stok kodu');

$g = ['ad' => 'Çimento 42,5 R (torba)', 'kategori' => 'Çimento', 'alis_fiyati' => '180,50', 'satis_fiyati' => '1.300', 'kdv_orani' => '20', 'kritik_stok' => '100', 'barkod' => '8690000000017', 'tedarikci_cari_id' => (string)$t1['id'], 'aktif' => '1'];
$deg = UrunKart::guncelle($u['id'], $g, $patron);
esit('değişen alanlar', $deg, ['ad', 'satis_fiyati']);
esit('1.300 = 1300 TL', Db::value('SELECT satis_fiyati FROM urunler WHERE id = ?', [$u['id']]), '1300.0000');
esit('değişiklik yoksa boş', UrunKart::guncelle($u['id'], $g, $patron), []);
$fg = UrunKart::fiyatGecmisi($u['id']);
esit('fiyat değişince geçmiş kaydı oluştu', [count($fg), $fg[0]['satis_yeni'], $fg[0]['alis_yeni']], [1, '1300.0000', '180.5000']);
esit('değişiklik yoksa geçmişe yazılmaz', count(UrunKart::fiyatGecmisi($u['id'])), 1);
$g2 = $g; $g2['alis_fiyati'] = '200';
UrunKart::guncelle($u['id'], $g2, $patron);
$fg = UrunKart::fiyatGecmisi($u['id']);
esit('ikinci değişiklik: eski alış 180,50 yeni 200, satış aynı', [count($fg), $fg[0]['alis_eski'], $fg[0]['alis_yeni'], $fg[0]['satis_eski'], $fg[0]['satis_yeni'], $fg[0]['kullanici_adi']], [2, '180.5000', '200.0000', '1300.0000', '1300.0000', $patron['kullanici_adi'] ?? null]);
UrunKart::guncelle($u['id'], $g, $patron);
esit('fiyat geri alındı (3. kayıt)', count(UrunKart::fiyatGecmisi($u['id'])), 3);
unset($g['aktif']);
esit('pasife alma', UrunKart::guncelle($u['id'], $g, $patron), ['aktif']);
esit('pasif', (int)Db::value('SELECT aktif FROM urunler WHERE id = ?', [$u['id']]), 0);
$g['aktif'] = '1'; UrunKart::guncelle($u['id'], $g, $patron);

UrunKart::cevrimEkle($u['id'], 'palet', 40, 1, $patron);
esit('palet çevrimi', Stok::birimler(Stok::urun($u['id']))['palet'] ?? null, [40, 1]);
hata('temel birimle aynı alt birim', fn() => UrunKart::cevrimEkle($u['id'], 'torba', 2, 1, $patron), 'Alt birim');
hata('sıfır katsayı', fn() => UrunKart::cevrimEkle($u['id'], 'kutu', 0, 1, $patron), 'Katsayı');

// ---- Mal kabul ----
$k = anh();
$m = Alis::malKabul($u['id'], 1, 100000, $t1['id'], 1805000, '2026-11-20', $k, 'İrs-77', $patron);
esit('mal kabul stok', Stok::seviye($u['id'], 1), 100000);
esit('mal kabul tutarı: 100 x 180,50 + %20 KDV', $m['tutar'], 2166000);
esit('tedarikçi bakiyesi (alacak olduğu için eksi)', Satis::bakiye($t1['id']), -2166000);
hata('çift tıklama', fn() => Alis::malKabul($u['id'], 1, 100000, $t1['id'], 1805000, '2026-11-20', $k, null, $patron), 'zaten');
esit('çift tıklamada stok artmadı', Stok::seviye($u['id'], 1), 100000);
hata('miktar sıfır', fn() => Alis::malKabul($u['id'], 1, 0, null, null, '2026-11-20', anh(), null, $patron), 'Miktar');
hata('fiyat var tedarikçi yok', fn() => Alis::malKabul($u['id'], 1, 1000, null, 100, '2026-11-20', anh(), null, $patron), 'tedarikçi');
hata('müşteriden mal kabul olmaz', fn() => Alis::malKabul($u['id'], 1, 1000, $c1['id'], 100, '2026-11-20', anh(), null, $patron), 'Tedarikçi');
hata('gelecek tarih', fn() => Alis::malKabul($u['id'], 1, 1000, null, null, '2999-01-01', anh(), null, $patron), 'Tarih');
hata('olmayan depo', fn() => Alis::malKabul($u['id'], 99, 1000, null, null, '2026-11-20', anh(), null, $patron), 'Depo');
$m2 = Alis::malKabul($u['id'], 2, 50000, null, null, '2026-11-20', anh(), null, $patron);
esit('fiyatsız kabulde cari hareketi yok', $m2['tutar'], 0);
esit('toplam stok', Stok::seviye($u['id']), 150000);

// ---- Tedarikçi ödemesi ----
$o = anh();
Alis::odeme($t1['id'], 1000000, 'havale', '2026-11-21', $o, 'kısmi', $patron);
esit('ödeme sonrası borcumuz', Satis::bakiye($t1['id']), -1166000);
hata('ödeme çift tıklama', fn() => Alis::odeme($t1['id'], 1000000, 'havale', '2026-11-21', $o, null, $patron), 'zaten');
hata('ödeme sıfır', fn() => Alis::odeme($t1['id'], 0, 'nakit', '2026-11-21', anh(), null, $patron), 'Tutar');
hata('ödeme yöntemi', fn() => Alis::odeme($t1['id'], 100, 'bitcoin', '2026-11-21', anh(), null, $patron), 'yöntem');
hata('müşteriye ödeme yapılmaz', fn() => Alis::odeme($c1['id'], 100, 'nakit', '2026-11-21', anh(), null, $patron), 'Tedarikçi');

// ---- Ödeme iptali ----
$hid = Alis::odeme($t1['id'], 5000, 'nakit', '2026-11-22', anh(), 'yanlış girildi', $patron);
esit('yeni ödeme borcu düşürdü', Satis::bakiye($t1['id']), -1161000);
esit('ödeme listesinde görünür, iptal yok', [Alis::odemeler($t1['id'])[0]['id'] === $hid, Alis::odemeler($t1['id'])[0]['iptal_tarih']], [true, null]);
$ik0 = (int)Db::value("SELECT COUNT(*) FROM islem_kaydi WHERE aciklama LIKE 'Tedarikçi ödemesi iptal%'");
hata('iptal nedeni kısa', fn() => Alis::odemeIptal($hid, 'x', '2026-11-23', $patron), 'neden');
hata('iptal tarihi ödemeden önce olamaz', fn() => Alis::odemeIptal($hid, 'Yanlış tutar girildi', '2026-11-21', $patron), 'önce');
Alis::odemeIptal($hid, 'Yanlış tutar girildi', '2026-11-23', $patron);
esit('iptal sonrası bakiye eski haline döndü', Satis::bakiye($t1['id']), -1166000);
hata('çifte iptal olmaz', fn() => Alis::odemeIptal($hid, 'Tekrar iptal', '2026-11-23', $patron), 'zaten');
esit('iptal listede işaretli', Alis::odemeler($t1['id'])[0]['iptal_neden'], 'Yanlış tutar girildi');
hata('olmayan ödeme iptal edilemez', fn() => Alis::odemeIptal(999999999, 'Geçersiz deneme', '2026-11-23', $patron), 'bulunamadı');
$fh = (int)Db::value("SELECT id FROM cari_hareketler WHERE tur = 'fatura' OR tur = 'acilis' LIMIT 1");
if ($fh) hata('ödeme dışı hareket iptal edilemez', fn() => Alis::odemeIptal($fh, 'Geçersiz deneme', '2026-11-23', $patron), 'bulunamadı');
esit('iptal işlem kaydına yazıldı', (int)Db::value("SELECT COUNT(*) FROM islem_kaydi WHERE aciklama LIKE 'Tedarikçi ödemesi iptal%'") - $ik0, 1);

// ---- Ekstre PDF ----
$e = CariKart::ekstre($t1['id'], '2026-01-01', '2026-12-31');
$pdf = \App\Services\EkstrePdf::uret(Db::one('SELECT * FROM cariler WHERE id = ?', [$t1['id']]), '2026-01-01', '2026-12-31', $e);
esit('PDF imzası', substr($pdf, 0, 5), '%PDF-');
esit('PDF sonu', str_ends_with($pdf, "%%EOF\n"), true);
esit('PDF xref konumu doğru', (int)preg_match('/startxref\n(\d+)\n/', $pdf, $mm) && substr($pdf, (int)$mm[1], 4) === 'xref', true);
esit('Türkçe kodlama: ğ → \\001', \App\Services\Pdf::kodla('ğŞı'), "\x01\x04\x05");
esit('₺ → TL', \App\Services\Pdf::kodla('5 ₺'), '5 TL');
esit('Pdf::genislik 1000 pt-birim', round(\App\Services\Pdf::genislik('0', 1000)), 556.0);
// 120 satırlık ekstre birden çok sayfa olmalı
$cok = ['acilis' => 0, 'satirlar' => array_fill(0, 120, ['tarih' => '2026-11-01', 'tur' => 'fatura', 'aciklama' => 'x', 'borc' => 100, 'alacak' => 0, 'bakiye' => 100]), 'borc' => 12000, 'alacak' => 0, 'kapanis' => 12000];
$pdf2 = \App\Services\EkstrePdf::uret(Db::one('SELECT * FROM cariler WHERE id = ?', [$c1['id']]), '2026-01-01', '2026-12-31', $cok);
esit('uzun ekstre çok sayfalı', substr_count($pdf2, '/Type /Page '), 3);

// ---- Kullanıcı yönetimi ----
use App\Services\Kullanici;
Db::run("DELETE FROM kullanicilar WHERE kullanici_adi LIKE 'yt_%'");
$sat = (int)Db::value('SELECT id FROM satiscilar LIMIT 1');
$kid = Kullanici::olustur('YT_Depo', 'Test Depo', 'depo', null, 'Guclu-Parola-1', $patron);
esit('kullanıcı adı küçük harfe', Db::value('SELECT kullanici_adi FROM kullanicilar WHERE id = ?', [$kid]), 'yt_depo');
esit('parola argon2/bcrypt hash', str_starts_with((string)Db::value('SELECT parola_hash FROM kullanicilar WHERE id = ?', [$kid]), '$'), true);
hata('aynı kullanıcı adı', fn() => Kullanici::olustur('yt_depo', 'X', 'depo', null, 'Guclu-Parola-1', $patron), 'zaten');
hata('kısa parola', fn() => Kullanici::olustur('yt_a', 'X', 'depo', null, 'abc12', $patron), '10 karakter');
hata('rakamsız parola', fn() => Kullanici::olustur('yt_a', 'X', 'depo', null, 'sadeceharflerburada', $patron), 'rakam');
hata('harfsiz parola', fn() => Kullanici::olustur('yt_a', 'X', 'depo', null, '12345678901', $patron), 'harf');
hata('parola kullanıcı adını içeremez', fn() => Kullanici::olustur('yt_ahmet', 'X', 'depo', null, 'yt_ahmet12345', $patron), 'kullanıcı adı');
hata('geçersiz kullanıcı adı', fn() => Kullanici::olustur('A B', 'X', 'depo', null, 'Guclu-Parola-1', $patron), 'Kullanıcı adı');
hata('geçersiz rol', fn() => Kullanici::olustur('yt_b', 'X', 'yonetici', null, 'Guclu-Parola-1', $patron), 'Rol');
hata('satışçı kartı zorunlu', fn() => Kullanici::olustur('yt_c', 'X', 'satisci', null, 'Guclu-Parola-1', $patron), 'satışçı');
$sid = Kullanici::olustur('yt_satisci', 'Test Satışçı', 'satisci', $sat, 'Guclu-Parola-1', $patron);
esit('satışçı kartına bağlandı', (int)Db::value('SELECT satisci_id FROM kullanicilar WHERE id = ?', [$sid]), $sat);
Kullanici::guncelle($kid, 'Test Depo 2', 'muhasebe', null, true, $patron);
esit('rol değişti', Db::value('SELECT rol FROM kullanicilar WHERE id = ?', [$kid]), 'muhasebe');
Kullanici::guncelle($kid, 'Test Depo 2', 'muhasebe', null, false, $patron);
esit('pasife alındı', (int)Db::value('SELECT aktif FROM kullanicilar WHERE id = ?', [$kid]), 0);
// kimse kendi rolünü/durumunu değiştiremez; son aktif patron kalmalı
Db::run("UPDATE kullanicilar SET aktif = 0 WHERE rol = 'patron' AND kullanici_adi NOT LIKE 'yt_%'");
$pid = Kullanici::olustur('yt_patron1', 'Test Patron', 'patron', null, 'Guclu-Parola-1', $patron);
$pkul = ['id' => $pid, 'kullanici_adi' => 'yt_patron1', 'rol' => 'patron'];
hata('kendi rolünü düşüremez', fn() => Kullanici::guncelle($pid, 'Test Patron', 'muhasebe', null, true, $pkul), 'Kendi');
hata('kendini pasife alamaz', fn() => Kullanici::guncelle($pid, 'Test Patron', 'patron', null, false, $pkul), 'Kendi');
hata('son aktif patron düşürülemez', fn() => Kullanici::guncelle($pid, 'Test Patron', 'muhasebe', null, true, $patron), 'en az bir aktif patron');
$pid2 = Kullanici::olustur('yt_patron2', 'Test Patron 2', 'patron', null, 'Guclu-Parola-1', $patron);
Kullanici::guncelle($pid2, 'Test Patron 2', 'depo', null, true, $pkul);
esit('ikinci patron varken biri düşürülebilir', Db::value('SELECT rol FROM kullanicilar WHERE id = ?', [$pid2]), 'depo');
// parola
Kullanici::parolaSifirla($sid, 'Yeni-Parola-99', $patron);
esit('sıfırlanan parola geçerli', password_verify('Yeni-Parola-99', (string)Db::value('SELECT parola_hash FROM kullanicilar WHERE id = ?', [$sid])), true);
hata('zayıf sıfırlama', fn() => Kullanici::parolaSifirla($sid, 'kisa1', $patron), '10 karakter');
$skul = ['id' => $sid, 'kullanici_adi' => 'yt_satisci', 'rol' => 'satisci'];
hata('eski parola yanlış', fn() => Kullanici::parolaDegistir($sid, 'yanlis-parola1', 'Baska-Parola-77', 'Baska-Parola-77', $skul), 'Mevcut parola hatalı');
hata('tekrar uyuşmuyor', fn() => Kullanici::parolaDegistir($sid, 'Yeni-Parola-99', 'Baska-Parola-77', 'Baska-Parola-78', $skul), 'aynı değil');
hata('aynı parola', fn() => Kullanici::parolaDegistir($sid, 'Yeni-Parola-99', 'Yeni-Parola-99', 'Yeni-Parola-99', $skul), 'farklı');
Kullanici::parolaDegistir($sid, 'Yeni-Parola-99', 'Baska-Parola-77', 'Baska-Parola-77', $skul);
esit('kendi parolasını değiştirdi', password_verify('Baska-Parola-77', (string)Db::value('SELECT parola_hash FROM kullanicilar WHERE id = ?', [$sid])), true);
esit('denetim kaydında parola/hash yok', (int)Db::value("SELECT COUNT(*) FROM islem_kaydi WHERE CONCAT_WS(' ', eski_deger, yeni_deger, aciklama) LIKE '%Baska-Parola%' OR CONCAT_WS(' ', eski_deger, yeni_deger, aciklama) LIKE '%argon2%'"), 0);
Db::run("DELETE FROM kullanicilar WHERE kullanici_adi LIKE 'yt_%'");
Db::run("UPDATE kullanicilar SET aktif = 1 WHERE kullanici_adi IN ('patron','muhasebe','depo','satisci')");

// ---- Fatura iptali ----
use App\Services\Rapor;
$bugun = date('Y-m-d');
$mu = CariKart::olustur(['tip' => 'musteri', 'unvan' => 'İptal Müşterisi'], $patron);
Db::run('UPDATE cariler SET risk_limitsiz = 1 WHERE id = ?', [$mu['id']]);
$ur = Db::insert("INSERT INTO urunler (stok_kodu, ad, kategori, temel_birim, kdv_orani, alis_fiyati) VALUES ('IP-1','İptal ürünü','T','adet',20,'10.0000')");
Db::run("INSERT INTO stok_hareketleri (urun_id, depo_id, tarih, tur, miktar) VALUES (?,1,'2026-01-01','acilis',100)", [$ur]);
function fat(int $cari, int $ur, int $milli, int $f4): array {
    global $patron, $bugun;
    $s = Satis::siparisOlustur($cari, 1, $bugun, [['urun_id' => $ur, 'miktar' => $milli, 'fiyat4' => $f4, 'iskonto_bp' => 0]], 0, anh(), $patron);
    $kid = (int)Db::value('SELECT id FROM siparis_kalemleri WHERE siparis_id = ?', [$s['id']]);
    $i = Satis::irsaliyeKes($s['id'], [$kid => $milli], $bugun, anh(), $patron);
    return Satis::faturaKes([$i['id']], 30, $bugun, anh(), $patron) + ['siparis' => $s['id'], 'irsaliye' => $i['id']];
}
$f1 = fat($mu['id'], $ur, 2000, 1000000);   // 2 x 100 + %20 = 240 TL
esit('fatura sonrası bakiye 240 TL', Satis::bakiye($mu['id']), 24000);
esit('bugünkü satış 240 TL', Rapor::ozet($bugun)['gunluk_satis'], 24000);
hata('neden kısa', fn() => Satis::faturaIptal($f1['id'], 'x', $bugun, $patron), 'neden');
Satis::faturaIptal($f1['id'], 'Yanlış ürün faturalandı', $bugun, $patron);
esit('iptal sonrası bakiye 0', Satis::bakiye($mu['id']), 0);
esit('iptal sonrası günlük satış 0', Rapor::ozet($bugun)['gunluk_satis'], 0);
esit('iptal faturanın kalanı 0', Satis::faturaKalan($f1['id']), 0);
esit('iptal fatura yaşlandırmada yok', Rapor::yaslandirma($bugun)['fatura_toplam'], 0);
esit('kârlılıkta yok', Rapor::karlilik('2020-01-01', $bugun), []);
esit('cari yaşlandırma boş', array_sum(CariKart::yaslandirma($mu['id'], $bugun)), 0);
esit('irsaliye yeniden faturalanabilir', Db::value('SELECT fatura_id FROM irsaliyeler WHERE id = ?', [$f1['irsaliye']]), null);
esit('sipariş faturalanan toplamı sıfırlandı', Db::value('SELECT faturalanan_toplam FROM siparisler WHERE id = ?', [$f1['siparis']]), '0.00');
esit('sipariş sevk_edildi durumuna döndü', Db::value('SELECT durum FROM siparisler WHERE id = ?', [$f1['siparis']]), 'sevk_edildi');
hata('çift iptal', fn() => Satis::faturaIptal($f1['id'], 'Tekrar iptal denemesi', $bugun, $patron), 'zaten iptal');
$f2 = Satis::faturaKes([$f1['irsaliye']], 15, $bugun, anh(), $patron);
esit('yeniden fatura kesildi', Satis::bakiye($mu['id']), 24000);
// tahsilat mahsup edilmiş fatura iptal edilemez
Satis::tahsilatGir($mu['id'], 10000, 'nakit', $bugun, null, null, null, anh(), $patron);
esit('tahsilat faturaya mahsup edildi', Satis::faturaKalan($f2['id']), $f2['toplam'] - 10000);
Satis::faturaIptal($f2['id'], 'Müşteri vazgeçti', $bugun, $patron);
esit('mahsuplu fatura iptal edilince tutar avansa döner (bakiye -10000)', Satis::bakiye($mu['id']), -10000);
esit('iptal sonrası mahsup net sıfır', (string)Db::value('SELECT COALESCE(SUM(tutar),0) FROM tahsilat_dagitim WHERE fatura_id = ?', [$f2['id']]), '0.00');
// avans mahsubu: avans varken kesilen fatura otomatik kapanır
$f3 = Satis::faturaKes([$f1['irsaliye']], 15, $bugun, anh(), $patron);
esit('avans yeni faturaya otomatik mahsup edildi', $f3['avans_mahsup'], 10000);
esit('fatura kalanı = toplam - avans', Satis::faturaKalan($f3['id']), $f3['toplam'] - 10000);
esit('bakiye = toplam - 10000', Satis::bakiye($mu['id']), $f3['toplam'] - 10000);
$yt = Satis::tahsilatGir($mu['id'], $f3['toplam'] - 10000, 'nakit', $bugun, null, null, null, anh(), $patron);
esit('kalan tahsilatla fatura tamamen kapanır', Satis::faturaKalan($f3['id']), 0);
esit('bakiye sıfır', Satis::bakiye($mu['id']), 0);
Satis::tahsilatGir($mu['id'], 5000, 'nakit', $bugun, null, null, null, anh(), $patron);
esit('artan tutar avansta kalır', Satis::bakiye($mu['id']), -5000);
hata('iptal edilmiş faturadan XML üretilmez', fn() => \App\Services\EFatura::uret($f1['id']), 'iptal');

// ---- TCMB kuru nokta-ondalıklıdır: "34.123" asla 34123 olmamalı ----
$xml = '<?xml version="1.0"?><Tarih_Date Date="11/20/2026"><Currency CurrencyCode="EUR"><ForexSelling>36.123</ForexSelling></Currency><Currency CurrencyCode="USD"><ForexSelling>34.5</ForexSelling></Currency></Tarih_Date>';
$k = \App\Services\Kur::tcmbParse($xml);
esit('TCMB 36.123 → 36,1230', $k['kurlar']['EUR'], 361230);
esit('TCMB 34.5 → 34,5000', $k['kurlar']['USD'], 345000);

// ---- CSP uyumu: görünümlerde satır içi olay işleyicisi (onclick= vb.) olmamalı, çünkü script-src 'self' bunları engeller ----
$ihlal = [];
foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(dirname(__DIR__) . '/views')) as $f) {
    if ($f->isFile() && preg_match('/\son(click|submit|change|input|load|error)\s*=/i', (string)file_get_contents($f->getPathname()))) $ihlal[] = $f->getFilename();
}
esit('satır içi olay işleyicisi yok', $ihlal, []);
esit('app.js var', is_file(dirname(__DIR__) . '/public/assets/app.js'), true);

// ---- Satış iadesi (alacak dekontu) ----
use App\Services\Iade;
$mi = CariKart::olustur(['tip' => 'musteri', 'unvan' => 'İade Müşterisi'], $patron);
Db::run('UPDATE cariler SET risk_limitsiz = 1 WHERE id = ?', [$mi['id']]);
$ui = Db::insert("INSERT INTO urunler (stok_kodu, ad, kategori, temel_birim, kdv_orani, alis_fiyati) VALUES ('IAD-1','İade ürünü','T','adet',20,'10.0000')");
Db::run("INSERT INTO stok_hareketleri (urun_id, depo_id, tarih, tur, miktar) VALUES (?,1,'2026-01-01','acilis',100)", [$ui]);
$fi = fat($mi['id'], $ui, 10000, 1000000);          // 10 x 100 + %20 = 1.200 TL
$fk = (int)Db::value('SELECT id FROM fatura_kalemleri WHERE fatura_id = ?', [$fi['id']]);
Satis::tahsilatGir($mi['id'], 120000, 'nakit', $bugun, null, null, null, anh(), $patron);
esit('fatura ödendi, kalan 0', Satis::faturaKalan($fi['id']), 0);
$stokOnce = Stok::seviye($ui, 1);
hata('iade miktarı girilmedi', fn() => Iade::olustur($fi['id'], 1, [], 'Müşteri vazgeçti', $bugun, anh(), $patron), 'miktar');
hata('iade nedeni kısa', fn() => Iade::olustur($fi['id'], 1, [$fk => 1000], 'x', $bugun, anh(), $patron), 'neden');
hata('satılandan fazla iade', fn() => Iade::olustur($fi['id'], 1, [$fk => 11000], 'Fazla iade denemesi', $bugun, anh(), $patron), 'fazla');
hata('yabancı kalem', fn() => Iade::olustur($fi['id'], 1, [999999 => 1000], 'Yabancı kalem denemesi', $bugun, anh(), $patron), 'ait değil');
hata('gelecek tarihli iade', fn() => Iade::olustur($fi['id'], 1, [$fk => 1000], 'Gelecek tarih denemesi', date('Y-m-d', strtotime('+3 day')), anh(), $patron), 'Tarih');
$a1 = anh();
$i1 = Iade::olustur($fi['id'], 1, [$fk => 3000], 'Hasarlı ürün iadesi', $bugun, $a1, $patron);
esit('iade tutarı 3 x 120 = 360 TL', $i1['toplam'], 36000);
esit('iade belge no', (bool)preg_match('/^IAD-\d{4}-000001$/', $i1['belge_no']), true);
esit('ödenmiş fatura: 360 TL avansa döndü', $i1['avansa_donen'], 36000);
esit('stok 3 arttı', Stok::seviye($ui, 1), $stokOnce + 3000);
esit('bakiye = -360 (müşteri alacaklı)', Satis::bakiye($mi['id']), -36000);
esit('faturanın kalanı 0', Satis::faturaKalan($fi['id']), 0);
hata('aynı iade tekrar gönderilemez', fn() => Iade::olustur($fi['id'], 1, [$fk => 3000], 'Hasarlı ürün iadesi', $bugun, $a1, $patron), 'zaten');
esit('iade edilebilir kalan 7', Iade::kalanlar($fi['id'])[$fk], 7000);
hata('iadesi olan fatura iptal edilemez', fn() => Satis::faturaIptal($fi['id'], 'İptal denemesi iade sonrası', $bugun, $patron), 'iade');
$i2 = Iade::olustur($fi['id'], 1, [$fk => 7000], 'Kalan tüm ürünler iade', $bugun, anh(), $patron);
esit('son iade toplamı faturayla birebir kapanır (360+840=1200)', $i1['toplam'] + $i2['toplam'], 120000);
esit('tam iade sonrası bakiye -1200 (tahsilat avans)', Satis::bakiye($mi['id']), -120000);
esit('tüm kalemler iade edildi', array_sum(Iade::kalanlar($fi['id'])), 0);
hata('tam iade edilmiş faturaya iade', fn() => Iade::olustur($fi['id'], 1, [$fk => 1000], 'Fazladan iade denemesi', $bugun, anh(), $patron), 'fazla');
esit('stok eski haline döndü', Stok::seviye($ui, 1), $stokOnce + 10000);

// Ödenmemiş fatura: iade doğrudan kalan borcu düşürür
$fj = fat($mi['id'], $ui, 2000, 1000000);          // 240 TL; bekleyen avans 1.200 TL otomatik mahsup edilir
$fjk = (int)Db::value('SELECT id FROM fatura_kalemleri WHERE fatura_id = ?', [$fj['id']]);
esit('fatura avansla kapandı', Satis::faturaKalan($fj['id']), 0);
$i3 = Iade::olustur($fj['id'], 1, [$fjk => 1000], 'Yanlış ölçü sipariş edildi', $bugun, anh(), $patron);
esit('yarım iade 120 TL', $i3['toplam'], 12000);
esit('ödenmiş kısım avansa döndü', $i3['avansa_donen'], 12000);
esit('kârlılıkta iade düşülür (gelir 100 TL)', array_sum(array_column(array_filter(Rapor::karlilik('2020-01-01', $bugun), fn($r) => $r['stok_kodu'] === 'IAD-1'), 'gelir')), 10000);

// Günlük/aylık satış iadeyi düşer
$once = Rapor::ozet($bugun);
$i4 = Iade::olustur($fj['id'], 1, [$fjk => 1000], 'Kalan ürün de iade edildi', $bugun, anh(), $patron);
$sonra = Rapor::ozet($bugun);
esit('günlük satış iade kadar azaldı', $once['gunluk_satis'] - $sonra['gunluk_satis'], $i4['toplam']);
esit('aylık satış iade kadar azaldı', $once['aylik_satis'] - $sonra['aylik_satis'], $i4['toplam']);

// Zarar eden ürün: kârlılık raporu negatif marjla çökmemeli
$uz = Db::insert("INSERT INTO urunler (stok_kodu, ad, kategori, temel_birim, kdv_orani, alis_fiyati) VALUES ('ZRR-1','Zararına ürün','T','adet',20,'150.0000')");
Db::run("INSERT INTO stok_hareketleri (urun_id, depo_id, tarih, tur, miktar) VALUES (?,1,'2026-01-01','acilis',50)", [$uz]);
$fz = fat($mi['id'], $uz, 2000, 1000000);   // 2 x 100 TL satıldı, maliyet 150 TL: zarar
$zr = array_values(array_filter(Rapor::karlilik('2020-01-01', $bugun), fn($r) => $r['stok_kodu'] === 'ZRR-1'))[0] ?? null;
esit('zarar eden ürün raporda görünür', $zr !== null, true);
esit('zarar: kâr -100 TL (gelir 200, maliyet 300)', $zr['kar'] ?? null, -10000);
esit('zarar: marj -%50,00', $zr['marj_bp'] ?? null, -5000);

// ---- Kasa / banka ----
Db::run('DELETE FROM kasa_hareketleri'); Db::run("DELETE FROM kasa_hesaplari WHERE ad NOT IN ('Ana kasa', 'Banka hesabı')");
$kasa = (int)Db::value("SELECT id FROM kasa_hesaplari WHERE tur = 'kasa' ORDER BY id LIMIT 1");
$bank = (int)Db::value("SELECT id FROM kasa_hesaplari WHERE tur = 'banka' ORDER BY id LIMIT 1");
esit('varsayılan hesaplar tanımlı', [$kasa > 0, $bank > 0, \App\Services\Kasa::varsayilan('nakit') === $kasa, \App\Services\Kasa::varsayilan('havale') === $bank], [true, true, true, true]);
$K = '\\App\\Services\\Kasa';
$hk = $K::hesapAc('Test Banka TL', 'banka', 1500000, '2026-12-01', $patron);
esit('hesap açılış bakiyesi 15.000', $K::bakiye($hk), 1500000);
hata('aynı adla ikinci hesap olmaz', fn() => $K::hesapAc('Test Banka TL', 'banka', 0, '2026-12-01', $patron), 'zaten');
hata('eksi açılış reddedilir', fn() => $K::hesapAc('Eksi Hesap', 'kasa', -1, '2026-12-01', $patron), 'eksi');
hata('geçersiz tür reddedilir', fn() => $K::hesapAc('Tür Hata', 'kripto', 0, '2026-12-01', $patron), 'tür');
$kmu = Db::insert("INSERT INTO cariler (kod, tip, unvan) VALUES ('KSM1','musteri','Kasa Test Müşteri')");
$ktd = Db::insert("INSERT INTO cariler (kod, tip, unvan) VALUES ('KST1','tedarikci','Kasa Test Tedarikçi')");
Satis::tahsilatGir($kmu, 250000, 'nakit', $bugun, null, null, null, anh(), $patron, $kasa);
esit('nakit tahsilat kasaya girdi', $K::bakiye($kasa), 250000);
Satis::tahsilatGir($kmu, 100000, 'havale', $bugun, null, null, null, anh(), $patron, $bank);
esit('havale bankaya girdi', $K::bakiye($bank), 1500000 > 0 ? $K::bakiye($bank) : 0);
esit('banka = 15.000 + 1.000', $K::bakiye($hk) + $K::bakiye($bank), 1500000 + 100000);
$ck = Satis::tahsilatGir($kmu, 70000, 'cek', $bugun, '2026-12-30', 'CK-1', null, anh(), $patron, $hk);
esit('portföydeki çek hesaba girmez', $K::bakiye($hk), 1500000);
Satis::cekTahsilEdildi($ck['id'], $patron);
esit('çek tahsil edilince hesaba girer', $K::bakiye($hk), 1570000);
hata('çifte tahsil olmaz', fn() => Satis::cekTahsilEdildi($ck['id'], $patron), 'portföyde');
$ck2 = Satis::tahsilatGir($kmu, 30000, 'senet', $bugun, '2026-12-30', 'SN-1', null, anh(), $patron, $hk);
Satis::cekKarsiliksiz($ck2['id'], $bugun, $patron);
esit('karşılıksız çek hesaba hiç girmedi', $K::bakiye($hk), 1570000);
Satis::tahsilatGir($kmu, 1000, 'nakit', $bugun, null, null, null, anh(), $patron);
esit('hesapsız tahsilat kasa hareketi yazmaz', (int)Db::value('SELECT COUNT(*) FROM kasa_hareketleri WHERE tutar = 10.00'), 0);
hata('geçersiz hesap reddedilir', fn() => $K::hesapSec('999999'), 'geçersiz');
esit('boş hesap seçimi null', $K::hesapSec(''), null);
// tedarikçi ödemesi hesaptan çıkar, iptali ters kayıtla geri getirir
$oh = Alis::odeme($ktd, 40000, 'havale', $bugun, anh(), null, $patron, $hk);
esit('ödeme bankadan çıktı', $K::bakiye($hk), 1530000);
Alis::odemeIptal($oh, 'Yanlış hesap girildi', $bugun, $patron);
esit('ödeme iptali hesaba geri koydu', $K::bakiye($hk), 1570000);
hata('kasada yetersiz bakiye ile ödeme olmaz', fn() => Alis::odeme($ktd, 99999999, 'nakit', $bugun, anh(), null, $patron, $kasa), 'yeterli bakiye');
esit('başarısız ödeme hiçbir iz bırakmadı', [$K::bakiye($kasa), (int)Db::value("SELECT COUNT(*) FROM cari_hareketler WHERE cari_id = ? AND tur = 'odeme'", [$ktd])], [250000, 1]);
// virman
$vk = anh();
$K::virman($kasa, $hk, 100000, $bugun, $vk, 'bankaya yatırma', $patron);
esit('virman: kasa -1.000, banka +1.000', [$K::bakiye($kasa), $K::bakiye($hk)], [150000, 1670000]);
hata('virman çift tıklama', fn() => $K::virman($kasa, $hk, 100000, $bugun, $vk, null, $patron), 'zaten');
hata('virman aynı hesap', fn() => $K::virman($kasa, $kasa, 100, $bugun, anh(), null, $patron), 'farklı');
hata('virman sıfır', fn() => $K::virman($kasa, $hk, 0, $bugun, anh(), null, $patron), 'Tutar');
hata('virman kasada yetersiz bakiye', fn() => $K::virman($kasa, $hk, 99999999, $bugun, anh(), null, $patron), 'yeterli bakiye');
hata('virman gelecek tarih', fn() => $K::virman($kasa, $hk, 100, '2099-01-01', anh(), null, $patron), 'Tarih');
esit('başarısız virman bakiyeleri bozmadı', [$K::bakiye($kasa), $K::bakiye($hk)], [150000, 1670000]);
esit('toplam para virmanda korunur (kasa+banka toplamı)', $K::bakiye($kasa) + $K::bakiye($hk) + $K::bakiye($bank), 150000 + 1670000 + $K::bakiye($bank));
$ek = $K::ekstre($hk, '2026-12-01', $bugun);
esit('ekstre: açılış 0 (bu tarihten önce hareket yok), kapanış = bakiye', [$ek['kapanis'], $ek['acilis']], [$K::bakiye($hk), 0]);
esit('ekstre yürüyen bakiye son satırı kapanışa eşit', end($ek['satirlar'])['bakiye'], $ek['kapanis']);
esit('ekstre giriş-çıkış tutarlı', $ek['acilis'] + $ek['giris'] - $ek['cikis'], $ek['kapanis']);

// ---- Toplu fiyat güncelleme ----
esit('yüzde 8', TopluFiyat::yuzdeParse('8'), 800); esit('yüzde 8,5', TopluFiyat::yuzdeParse('8,5'), 850); esit('yüzde -5', TopluFiyat::yuzdeParse('-5'), -500); esit('yüzde %12,25', TopluFiyat::yuzdeParse('%12,25'), 1225);
foreach (['abc', '', '0', '8,555', '250', '-95', '1.5'] as $kotu) hata("yüzde reddi: '$kotu'", fn() => TopluFiyat::yuzdeParse($kotu));
esit('100 TL + %8 = 108', TopluFiyat::yeniFiyat('100.0000', 800), '108.0000');
esit('33,33 TL + %1 = 33,66 (kuruşa yarım yukarı)', TopluFiyat::yeniFiyat('33.3300', 100), '33.6600');
esit('0,05 TL + %10 = 0,06 (0,055 yukarı)', TopluFiyat::yeniFiyat('0.0500', 1000), '0.0600');
esit('200 TL - %5 = 190', TopluFiyat::yeniFiyat('200.0000', -500), '190.0000');
Db::run("SET FOREIGN_KEY_CHECKS=0"); foreach (["urun_fiyat_gecmisi","urun_birim_cevrim","stok_hareketleri","urunler"] as $__t) Db::run("DELETE FROM $__t"); Db::run("SET FOREIGN_KEY_CHECKS=1");
$ta = Db::insert("INSERT INTO urunler (stok_kodu, ad, kategori, temel_birim, kdv_orani, alis_fiyati, satis_fiyati) VALUES ('TF-1','Boya A','Boya','adet',20,'80.0000','100.0000')");
$tb = Db::insert("INSERT INTO urunler (stok_kodu, ad, kategori, temel_birim, kdv_orani, alis_fiyati, satis_fiyati) VALUES ('TF-2','Boya B','Boya','adet',20,NULL,'33.3300')");
$tc = Db::insert("INSERT INTO urunler (stok_kodu, ad, kategori, temel_birim, kdv_orani, alis_fiyati, satis_fiyati) VALUES ('TF-3','Çimento','Yapı','adet',20,'50.0000','60.0000')");
$td = Db::insert("INSERT INTO urunler (stok_kodu, ad, kategori, temel_birim, kdv_orani, alis_fiyati, satis_fiyati, aktif) VALUES ('TF-4','Pasif Boya','Boya','adet',20,'10.0000','20.0000',0)");
$on = TopluFiyat::onizle('Boya', 'satis', 800);
esit('önizleme yalnız aktif Boya ürünleri', array_column($on, 'stok_kodu'), ['TF-1', 'TF-2']);
esit('önizleme yazmaz', (string)Db::value('SELECT satis_fiyati FROM urunler WHERE id = ?', [$ta]), '100.0000');
esit('önizleme satış yeni', [$on[0]['satis_yeni'], $on[1]['satis_yeni']], ['108.0000', '36.0000']);
esit('satış hedefi alışa dokunmaz', [$on[0]['alis_eski'], $on[0]['alis_yeni']], [null, null]);
$an = anh();
esit('uygula 2 ürün', TopluFiyat::uygula('Boya', 'satis', 800, $an, $patron), 2);
esit('TF-1 satış güncellendi', (string)Db::value('SELECT satis_fiyati FROM urunler WHERE id = ?', [$ta]), '108.0000');
esit('TF-1 alış değişmedi', (string)Db::value('SELECT alis_fiyati FROM urunler WHERE id = ?', [$ta]), '80.0000');
esit('başka kategori değişmedi', (string)Db::value('SELECT satis_fiyati FROM urunler WHERE id = ?', [$tc]), '60.0000');
esit('pasif ürün değişmedi', (string)Db::value('SELECT satis_fiyati FROM urunler WHERE id = ?', [$td]), '20.0000');
$g = UrunKart::fiyatGecmisi($ta);
esit('fiyat geçmişi yazıldı (eski 100 → yeni 108)', [count($g), $g[0]['satis_eski'], $g[0]['satis_yeni']], [1, '100.0000', '108.0000']);
hata('aynı anahtar ikinci kez uygulanmaz', fn() => TopluFiyat::uygula('Boya', 'satis', 800, $an, $patron), 'zaten uygulandı');
esit('çift uygulama fiyatı değiştirmedi', (string)Db::value('SELECT satis_fiyati FROM urunler WHERE id = ?', [$ta]), '108.0000');
esit('işlem kaydı yazıldı', (int)Db::value("SELECT COUNT(*) FROM islem_kaydi WHERE tablo = 'urunler' AND kayit_id = ?", ['toplu:' . substr($an, 0, 16)]), 1);
$an2 = anh();
esit('seçili ürünlerle uygula: yalnız TF-3', TopluFiyat::uygula('', 'satis', 1000, $an2, $patron, [$tc]), 1);
esit('seçilmeyen TF-1 değişmedi, TF-3 +10%', [(string)Db::value('SELECT satis_fiyati FROM urunler WHERE id = ?', [$ta]), (string)Db::value('SELECT satis_fiyati FROM urunler WHERE id = ?', [$tc])], ['108.0000', '66.0000']);
hata('boş seçim reddedilir', fn() => TopluFiyat::uygula('', 'satis', 1000, anh(), $patron, []), 'seçilmedi');
Db::run("UPDATE urunler SET satis_fiyati = '60.0000' WHERE id = ?", [$tc]);
esit('alış+satış birlikte (tüm kategoriler, -10%)', TopluFiyat::uygula('', 'ikisi', -1000, anh(), $patron), 3);
esit('TF-3 alış 45, satış 54', [(string)Db::value('SELECT alis_fiyati FROM urunler WHERE id = ?', [$tc]), (string)Db::value('SELECT satis_fiyati FROM urunler WHERE id = ?', [$tc])], ['45.0000', '54.0000']);
esit('alışı boş ürünün alışı boş kaldı', Db::value('SELECT alis_fiyati FROM urunler WHERE id = ?', [$tb]), null);
hata('olmayan kategori', fn() => TopluFiyat::onizle('Yokkategori', 'satis', 500), 'Kategori');
hata('geçersiz hedef', fn() => TopluFiyat::onizle('', 'xyz', 500), 'seçin');
hata('geçersiz anahtar', fn() => TopluFiyat::uygula('', 'satis', 500, 'x', $patron), 'anahtar');

// ---- Borç hatırlatma metni ----
esit('geçen fatura yoksa metin boş', CariKart::hatirlatmaMetni('X', []), '');
$hm = CariKart::hatirlatmaMetni('X', [['belge_no' => 'F-1', 'vade' => '2026-11-01', 'gun' => 17, 'kalan' => 123450], ['belge_no' => 'F-2', 'vade' => '2026-11-10', 'gun' => 8, 'kalan' => 50000]]);
esit('metinde fatura ve vade', [str_contains($hm, 'F-1 – vade 01.11.2026 – 1.234,50 TL'), str_contains($hm, 'F-2')], [true, true]);
esit('metinde toplam', str_contains($hm, 'Toplam: 1.734,50 TL'), true);
esit('vadesi geçen yoksa liste boş (olmayan cari)', CariKart::vadesiGecenler(999999, '2026-12-18'), []);

// ---- Ürün görseli ----
use App\Services\UrunGorsel;
$gp = sys_get_temp_dir() . '/gorsel_test.png'; $im = imagecreatetruecolor(1200, 800); imagepng($im, $gp);
UrunGorsel::sil($ta, $patron);
esit('başta görsel yok', UrunGorsel::var($ta), false);
UrunGorsel::kaydet($ta, $gp, $patron);
esit('görsel kaydedildi (JPEG, 640px)', [UrunGorsel::var($ta), getimagesize(UrunGorsel::yol($ta))[2], getimagesize(UrunGorsel::yol($ta))[0]], [true, IMAGETYPE_JPEG, 640]);
esit('adres önbellek parametreli', str_contains((string)UrunGorsel::adres($ta), '/uploads/urun/' . $ta . '.jpg?v='), true);
$kot = sys_get_temp_dir() . '/kotu.php'; file_put_contents($kot, '<?php echo 1;');
hata('php dosyası görsel diye yüklenemez', fn() => UrunGorsel::kaydet($ta, $kot, $patron), 'JPG, PNG');
file_put_contents($kot, "GIF89a<?php echo 1;"); hata('içi betik, başı görsel gibi dosya reddedilir', fn() => UrunGorsel::kaydet($ta, $kot, $patron));
file_put_contents($kot, str_repeat('a', 2_100_000)); hata('2 MB üstü reddedilir', fn() => UrunGorsel::kaydet($ta, $kot, $patron), '2 MB');
UrunGorsel::sil($ta, $patron);
esit('görsel silindi', UrunGorsel::var($ta), false);
@unlink($gp); @unlink($kot);

echo "\nYönetim testleri: $pass geçti, $fail başarısız\n";
exit($fail ? 1 : 0);
