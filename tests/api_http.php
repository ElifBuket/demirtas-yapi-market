<?php
declare(strict_types=1);
/**
 * Mobil API uçtan uca testi. Yalnızca *_test veritabanı.
 *   DB_NAME=demirtas_test BASE_URL=http://127.0.0.1:8082 PW_PATRON=.. PW_DEPO=.. PW_SATISCI=.. php tests/api_http.php
 */
require dirname(__DIR__) . '/src/autoload.php';
use App\Core\{Config, Db};

if (!str_ends_with(Config::env('DB_NAME', 'demirtas'), '_test')) { fwrite(STDERR, "Yalnızca *_test veritabanı.\n"); exit(2); }
$base = rtrim(getenv('BASE_URL') ?: 'http://127.0.0.1:8082', '/');
$pass = 0; $fail = 0;
function ok(string $ad, bool $k, string $d = ''): void { global $pass, $fail; if ($k) { $pass++; return; } $fail++; echo "BAŞARISIZ: $ad" . ($d !== '' ? " [$d]" : '') . "\n"; }
function api(string $m, string $yol, ?array $govde = null, ?string $jeton = null): array {
    global $base;
    $ch = curl_init($base . $yol);
    $h = ['Content-Type: application/json']; if ($jeton) $h[] = "Authorization: Bearer $jeton";
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_CUSTOMREQUEST => $m, CURLOPT_HTTPHEADER => $h, CURLOPT_TIMEOUT => 30]);
    if ($govde !== null) curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($govde));
    $y = (string)curl_exec($ch); $k = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE); curl_close($ch);
    return ['kod' => $k, 'j' => json_decode($y, true) ?? [], 'ham' => $y];
}
function anahtar(): string { return bin2hex(random_bytes(16)); }

foreach (['tedarikci_faturalari', 'satis_iade_kalemleri', 'satis_iadeleri', 'satin_alma_kalemleri', 'satin_alma_siparisleri', 'tahsilat_dagitim', 'tahsilatlar', 'fatura_kalemleri', 'irsaliye_kalemleri', 'irsaliyeler', 'fatura_iptal', 'faturalar', 'siparis_kalemleri', 'siparisler', 'belge_sayaclari', 'kasa_hareketleri', 'odeme_iptal', 'cari_hareketler', 'stok_hareketleri', 'urun_birim_cevrim', 'urun_fiyat_gecmisi', 'urunler', 'cariler'] as $t) Db::run("DELETE FROM $t");
Db::run('DELETE FROM api_tokenlari'); Db::run('DELETE FROM giris_denemeleri');
$sk = (int)Db::value("SELECT satisci_id FROM kullanicilar WHERE kullanici_adi = 'satisci'");
$bk = (int)Db::value('SELECT id FROM satiscilar WHERE id <> ? LIMIT 1', [$sk]);
$c1 = Db::insert("INSERT INTO cariler (kod, unvan, tip, risk_limiti, satisci_id) VALUES ('A1','Benim Müşterim','musteri','100000.00',?)", [$sk]);
$c2 = Db::insert("INSERT INTO cariler (kod, unvan, tip, risk_limitsiz, satisci_id) VALUES ('A2','Başkasının','musteri',1,?)", [$bk]);
$u1 = Db::insert("INSERT INTO urunler (stok_kodu, ad, kategori, temel_birim, kdv_orani, satis_fiyati) VALUES ('M-1','Mobil Ürün','T','adet',20,'100.0000')");
$u2 = Db::insert("INSERT INTO urunler (stok_kodu, ad, kategori, temel_birim, kdv_orani, satis_fiyati) VALUES ('M-2','Fiyatsız','T','adet',20,NULL)");

// kimlik
ok('jetonsuz senkron 401', api('GET', '/api/v1/senkron')['kod'] === 401);
ok('yanlış parola 401', api('POST', '/api/v1/giris', ['kullanici_adi' => 'satisci', 'parola' => 'yanlis'])['kod'] === 401);
ok('bozuk JSON 400', api('POST', '/api/v1/giris', null)['kod'] === 400);
$g = api('POST', '/api/v1/giris', ['kullanici_adi' => 'satisci', 'parola' => getenv('PW_SATISCI'), 'cihaz' => 'test']);
ok('satışçı girişi 200 + jeton', $g['kod'] === 200 && preg_match('/^dym_[0-9a-f]{64}$/', $g['j']['token'] ?? '') === 1, $g['ham']);
$T = $g['j']['token'] ?? '';
ok('jeton düz metin saklanmaz', (int)Db::value('SELECT COUNT(*) FROM api_tokenlari WHERE token_hash = ?', [$T]) === 0 && (int)Db::value('SELECT COUNT(*) FROM api_tokenlari WHERE token_hash = ?', [hash('sha256', $T)]) === 1);
$d = api('POST', '/api/v1/giris', ['kullanici_adi' => 'depo', 'parola' => getenv('PW_DEPO')]);
ok('depo rolü mobilde giriş yapabilir (200)', $d['kod'] === 200, $d['ham']);
ok('rastgele jeton 401', api('GET', '/api/v1/senkron', null, 'dym_' . str_repeat('a', 64))['kod'] === 401);

// senkron: yalnızca kendi müşterileri, fiyatsız ürün yok
$s = api('GET', '/api/v1/senkron', null, $T);
$ids = array_column($s['j']['musteriler'] ?? [], 'id');
ok('senkron 200', $s['kod'] === 200);
ok('satışçı yalnızca kendi müşterisini görür', $ids === [$c1], json_encode($ids));
ok('senkron ürünlerinde barkod ve gorsel alanı var', array_key_exists('barkod', ($s['j']['urunler'][0] ?? [])) && array_key_exists('gorsel', ($s['j']['urunler'][0] ?? [])));
ok('fiyatsız ürün listede yok', array_column($s['j']['urunler'] ?? [], 'id') === [$u1]);

// panel: satışçı göremez
ok('satışçı mobil paneli göremez (403)', api('GET', '/api/v1/panel', null, $T)['kod'] === 403);
ok('jetonsuz panel 401', api('GET', '/api/v1/panel')['kod'] === 401);

// sipariş: oluşturma, fiyatı sunucu belirler
$k1 = anahtar();
$p = api('POST', '/api/v1/siparisler', ['siparisler' => [['istemci_anahtar' => $k1, 'cari_id' => $c1, 'tarih' => date('Y-m-d'), 'kalemler' => [['urun_id' => $u1, 'miktar' => '3', 'fiyat' => '1']]]]], $T);
$r = $p['j']['sonuclar'][0] ?? [];
ok('sipariş oluştu', ($r['durum'] ?? '') === 'olustu', $p['ham']);
ok('fiyat sunucudan (3x100+KDV=360,00), istemci fiyatı yok sayıldı', ($r['toplam'] ?? '') === '360.00', json_encode($r));
// tekrar gönder (ağ kesintisi senaryosu)
$p2 = api('POST', '/api/v1/siparisler', ['siparisler' => [['istemci_anahtar' => $k1, 'cari_id' => $c1, 'kalemler' => [['urun_id' => $u1, 'miktar' => '3']]]]], $T);
ok('aynı anahtar → zaten_var, aynı belge no', ($p2['j']['sonuclar'][0]['durum'] ?? '') === 'zaten_var' && ($p2['j']['sonuclar'][0]['belge_no'] ?? '') === ($r['belge_no'] ?? 'x'));
ok('yinelenen sipariş oluşmadı', (int)Db::value('SELECT COUNT(*) FROM siparisler WHERE cari_id = ?', [$c1]) === 1);

// paralel aynı anahtar
$k2 = anahtar();
$mh = curl_multi_init(); $hs = [];
for ($i = 0; $i < 6; $i++) {
    $ch = curl_init($base . '/api/v1/siparisler');
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_POST => true, CURLOPT_HTTPHEADER => ['Content-Type: application/json', "Authorization: Bearer $T"],
        CURLOPT_POSTFIELDS => json_encode(['siparisler' => [['istemci_anahtar' => $k2, 'cari_id' => $c1, 'kalemler' => [['urun_id' => $u1, 'miktar' => '1']]]]])]);
    curl_multi_add_handle($mh, $ch); $hs[] = $ch;
}
do { curl_multi_exec($mh, $run); curl_multi_select($mh, 0.2); } while ($run > 0);
$durumlar = []; foreach ($hs as $ch) { $j = json_decode((string)curl_multi_getcontent($ch), true); $durumlar[] = $j['sonuclar'][0]['durum'] ?? 'yok'; }
ok('paralel 6 istek → tek sipariş', (int)Db::value('SELECT COUNT(*) FROM siparisler WHERE kaynak_key = ?', ['siparis:' . $k2]) === 1, json_encode($durumlar));
ok('paralelde hiçbiri hata dönmedi', !in_array('hata', $durumlar, true) && !in_array('yok', $durumlar, true), json_encode($durumlar));
ok('tam olarak bir "olustu"', count(array_keys($durumlar, 'olustu', true)) === 1, json_encode($durumlar));

// toplu: kısmi hata
$toplu = api('POST', '/api/v1/siparisler', ['siparisler' => [
    ['istemci_anahtar' => anahtar(), 'cari_id' => $c1, 'kalemler' => [['urun_id' => $u1, 'miktar' => '2']]],
    ['istemci_anahtar' => anahtar(), 'cari_id' => $c2, 'kalemler' => [['urun_id' => $u1, 'miktar' => '2']]],   // başkasının müşterisi
    ['istemci_anahtar' => anahtar(), 'cari_id' => $c1, 'kalemler' => [['urun_id' => $u2, 'miktar' => '2']]],   // fiyatsız
    ['istemci_anahtar' => anahtar(), 'cari_id' => $c1, 'kalemler' => [['urun_id' => $u1, 'miktar' => '-5']]],  // negatif
    ['istemci_anahtar' => 'kotu', 'cari_id' => $c1, 'kalemler' => [['urun_id' => $u1, 'miktar' => '1']]],
    ['istemci_anahtar' => anahtar(), 'cari_id' => $c1, 'kalemler' => []],
], 'x' => 1], $T);
$d = array_column($toplu['j']['sonuclar'] ?? [], 'durum');
ok('toplu: 1 başarılı, 5 hata (kısmi başarısızlık diğerlerini bozmaz)', $d === ['olustu', 'hata', 'hata', 'hata', 'hata', 'hata'], json_encode($d));
ok('başkasının müşterisine sipariş oluşmadı', (int)Db::value('SELECT COUNT(*) FROM siparisler WHERE cari_id = ?', [$c2]) === 0);
ok('hata kalıcı işaretli', ($toplu['j']['sonuclar'][1]['kalici'] ?? false) === true);
ok('51 sipariş reddedilir (422)', api('POST', '/api/v1/siparisler', ['siparisler' => array_fill(0, 51, ['istemci_anahtar' => anahtar()])], $T)['kod'] === 422);

// geçmiş tarih / gelecek tarih bugüne çekilir
$kg = anahtar();
api('POST', '/api/v1/siparisler', ['siparisler' => [['istemci_anahtar' => $kg, 'cari_id' => $c1, 'tarih' => '2099-01-01', 'kalemler' => [['urun_id' => $u1, 'miktar' => '1']]]]], $T);
ok('gelecek tarih bugüne çekildi', Db::value('SELECT tarih FROM siparisler WHERE kaynak_key = ?', ['siparis:' . $kg]) === date('Y-m-d'));

$l = api('GET', '/api/v1/siparisler', null, $T);
ok('sipariş listesi', $l['kod'] === 200 && count($l['j']['siparisler'] ?? []) >= 3);

// başka kullanıcının anahtarı
$pg = api('POST', '/api/v1/giris', ['kullanici_adi' => 'patron', 'parola' => getenv('PW_PATRON')]);
$PT = $pg['j']['token'] ?? '';
$pp = api('POST', '/api/v1/siparisler', ['siparisler' => [['istemci_anahtar' => $k1, 'cari_id' => $c1, 'kalemler' => [['urun_id' => $u1, 'miktar' => '1']]]]], $PT);
ok('başkasının anahtarı yeniden kullanılamaz', ($pp['j']['sonuclar'][0]['durum'] ?? '') === 'hata');
$pn = api('GET', '/api/v1/panel', null, $PT);
ok('patron mobil panel: 200 ve alanlar var', $pn['kod'] === 200 && isset($pn['j']['gunluk_satis'], $pn['j']['alacak'], $pn['j']['son_siparisler'], $pn['j']['kritik_liste']), substr($pn['ham'], 0, 200));
ok('patron tüm müşterileri görür', count(api('GET', '/api/v1/senkron', null, $PT)['j']['musteriler'] ?? []) === 2);

// ---- mobil: not/teslim, geçmiş, detay, onay, iptal, ekstre, tahsilat ----
$kn = anahtar();
$yarin = date('Y-m-d', strtotime('+1 day'));
$rn = api('POST', '/api/v1/siparisler', ['siparisler' => [['istemci_anahtar' => $kn, 'cari_id' => $c1, 'tarih' => date('Y-m-d'), 'not' => "Sabah teslim\nlütfen", 'teslim_tarihi' => $yarin, 'kalemler' => [['urun_id' => $u1, 'miktar' => '2']]]]], $T);
ok('notlu sipariş oluştu', ($rn['j']['sonuclar'][0]['durum'] ?? '') === 'olustu', $rn['ham']);
$notId = (int)Db::value('SELECT id FROM siparisler WHERE kaynak_key = ?', ['siparis:' . $kn]);
$notSatir = Db::one('SELECT aciklama, teslim_tarihi FROM siparisler WHERE id = ?', [$notId]);
ok('not ve teslim tarihi kaydedildi', ($notSatir['teslim_tarihi'] ?? '') === $yarin && str_contains((string)$notSatir['aciklama'], 'Sabah teslim'), json_encode($notSatir));
$kg = anahtar();
api('POST', '/api/v1/siparisler', ['siparisler' => [['istemci_anahtar' => $kg, 'cari_id' => $c1, 'teslim_tarihi' => '2000-01-01', 'not' => str_repeat('x', 500), 'kalemler' => [['urun_id' => $u1, 'miktar' => '1']]]]], $T);
$gs = Db::one('SELECT aciklama, teslim_tarihi FROM siparisler WHERE kaynak_key = ?', ['siparis:' . $kg]);
ok('geçmiş teslim tarihi bugüne çekilir, uzun not kısaltılır', ($gs['teslim_tarihi'] ?? '') === date('Y-m-d') && mb_strlen((string)$gs['aciklama']) === 200);
$gl = api('GET', '/api/v1/siparisler', null, $T);
ok('geçmiş listesi id, kalem ve cari_id içerir', ($gl['j']['siparisler'][0]['id'] ?? 0) > 0 && isset($gl['j']['siparisler'][0]['kalem'], $gl['j']['siparisler'][0]['cari_id']), substr($gl['ham'], 0, 200));
$dt = api('GET', '/api/v1/siparis?id=' . $notId, null, $T);
ok('sipariş detayı: kalem, not, teslim, iptal edilebilir', $dt['kod'] === 200 && count($dt['j']['siparis']['kalemler'] ?? []) === 1 && ($dt['j']['siparis']['teslim_tarihi'] ?? '') === $yarin && ($dt['j']['siparis']['iptal_edilebilir'] ?? false) === true && ($dt['j']['siparis']['kalemler'][0]['urun_id'] ?? 0) === $u1 && ($dt['j']['siparis']['onaylanabilir'] ?? true) === false, substr($dt['ham'], 0, 300));
// başkasının siparişi satışçıdan gizli
$basSip = Db::insert("INSERT INTO siparisler (belge_no, cari_id, depo_id, tarih, durum, matrah, kdv, toplam) VALUES ('S-X-1', ?, (SELECT MIN(id) FROM depolar), CURDATE(), 'onay_bekliyor', 100, 20, 120)", [$c2]);
ok('satışçı başka satışçının siparişini göremez (404)', api('GET', '/api/v1/siparis?id=' . $basSip, null, $T)['kod'] === 404);
ok('satışçı onaylayamaz (403)', api('POST', '/api/v1/siparisler/onayla', ['id' => $notId], $T)['kod'] === 403);
ok('satışçı başkasının siparişini iptal edemez (404)', api('POST', '/api/v1/siparisler/iptal', ['id' => $basSip], $T)['kod'] === 404);
ok('jetonsuz onay 401', api('POST', '/api/v1/siparisler/onayla', ['id' => $basSip])['kod'] === 401);
// satışçı kendi siparişini iptal eder
$ik = api('POST', '/api/v1/siparisler/iptal', ['id' => $notId], $T);
ok('satışçı kendi siparişini iptal eder', $ik['kod'] === 200 && Db::value('SELECT durum FROM siparisler WHERE id = ?', [$notId]) === 'iptal', $ik['ham']);
ok('iptal edilmişi tekrar iptal 422', api('POST', '/api/v1/siparisler/iptal', ['id' => $notId], $T)['kod'] === 422);
// patron: tüm geçmiş, onay bekleyenler, onay
$pg2 = api('POST', '/api/v1/giris', ['kullanici_adi' => 'patron', 'parola' => getenv('PW_PATRON')]);
$PT2 = $pg2['j']['token'] ?? '';
$pl = api('GET', '/api/v1/siparisler', null, $PT2);
ok('patron tüm siparişleri görür', count($pl['j']['siparisler'] ?? []) >= 3, substr($pl['ham'], 0, 200));
$bk2 = api('GET', '/api/v1/siparisler?durum=onay_bekliyor', null, $PT2);
ok('patron onay bekleyenleri süzer', count($bk2['j']['siparisler'] ?? []) === 1 && ($bk2['j']['siparisler'][0]['id'] ?? 0) === $basSip, $bk2['ham']);
ok('geçersiz durum 422', api('GET', '/api/v1/siparisler?durum=xx', null, $PT2)['kod'] === 422);
$on = api('POST', '/api/v1/siparisler/onayla', ['id' => $basSip], $PT2);
ok('patron onaylar', $on['kod'] === 200 && Db::value('SELECT durum FROM siparisler WHERE id = ?', [$basSip]) === 'onayli', $on['ham']);
ok('onaylanmışı tekrar onaylama 422', api('POST', '/api/v1/siparisler/onayla', ['id' => $basSip], $PT2)['kod'] === 422);
ok('olmayan sipariş 404', api('POST', '/api/v1/siparisler/onayla', ['id' => 99999999], $PT2)['kod'] === 404);
// ekstre
$em = api('GET', '/api/v1/musteri?id=' . $c1, null, $T);
ok('satışçı kendi müşterisinin ekstresini görür, tahsilat yetkisi yok', $em['kod'] === 200 && ($em['j']['tahsilat_yetkisi'] ?? true) === false && ($em['j']['musteri']['kod'] ?? '') === 'A1', substr($em['ham'], 0, 300));
ok('satışçı başkasının müşterisini göremez (404)', api('GET', '/api/v1/musteri?id=' . $c2, null, $T)['kod'] === 404);
ok('satışçı tahsilat giremez (403)', api('POST', '/api/v1/tahsilat', ['istemci_anahtar' => anahtar(), 'cari_id' => $c1, 'tutar' => '10.00', 'yontem' => 'nakit'], $T)['kod'] === 403);
// tahsilat (patron)
$bakOnce = \App\Services\Satis::bakiye($c1);
$ta = anahtar();
$th = api('POST', '/api/v1/tahsilat', ['istemci_anahtar' => $ta, 'cari_id' => $c1, 'tutar' => '1250.75', 'yontem' => 'nakit'], $PT2);
ok('patron tahsilat girer', $th['kod'] === 200 && ($th['j']['tamam'] ?? false) === true && str_starts_with((string)($th['j']['belge_no'] ?? ''), 'THS-'), $th['ham']);
ok('bakiye 1250,75 TL düştü', \App\Services\Satis::bakiye($c1) === $bakOnce - 125075, (string)\App\Services\Satis::bakiye($c1));
$th2 = api('POST', '/api/v1/tahsilat', ['istemci_anahtar' => $ta, 'cari_id' => $c1, 'tutar' => '1250.75', 'yontem' => 'nakit'], $PT2);
ok('aynı anahtarla tekrar: yinelenmez', $th2['kod'] === 200 && ($th2['j']['zaten_var'] ?? false) === true && (int)Db::value('SELECT COUNT(*) FROM tahsilatlar WHERE kaynak_key = ?', ['tahsilat:' . $ta]) === 1, $th2['ham']);
ok('çek/senet mobilde reddedilir (422)', api('POST', '/api/v1/tahsilat', ['istemci_anahtar' => anahtar(), 'cari_id' => $c1, 'tutar' => '10', 'yontem' => 'cek'], $PT2)['kod'] === 422);
ok('geçersiz tutar 422', api('POST', '/api/v1/tahsilat', ['istemci_anahtar' => anahtar(), 'cari_id' => $c1, 'tutar' => '-5', 'yontem' => 'nakit'], $PT2)['kod'] === 422);
ok('3 ondalıklı tutar 422', api('POST', '/api/v1/tahsilat', ['istemci_anahtar' => anahtar(), 'cari_id' => $c1, 'tutar' => '1.005', 'yontem' => 'nakit'], $PT2)['kod'] === 422);
ok('geçersiz anahtar 422', api('POST', '/api/v1/tahsilat', ['istemci_anahtar' => 'abc', 'cari_id' => $c1, 'tutar' => '10', 'yontem' => 'nakit'], $PT2)['kod'] === 422);
$pe = api('GET', '/api/v1/musteri?id=' . $c1 . '&gun=30', null, $PT2);
ok('patron ekstresinde tahsilat hareketi ve yetki var', ($pe['j']['tahsilat_yetkisi'] ?? false) === true && count($pe['j']['hareketler'] ?? []) >= 1 && ($pe['j']['hareketler'][0]['tur'] ?? '') === 'tahsilat', substr($pe['ham'], 0, 300));

// pasif kullanıcı → jeton anında geçersiz
Db::run("UPDATE kullanicilar SET aktif = 0 WHERE kullanici_adi = 'satisci'");
ok('pasif kullanıcının jetonu 401', api('GET', '/api/v1/senkron', null, $T)['kod'] === 401);
Db::run("UPDATE kullanicilar SET aktif = 1 WHERE kullanici_adi = 'satisci'");
ok('aktif edilince jeton yine çalışır', api('GET', '/api/v1/senkron', null, $T)['kod'] === 200);
// süre dolumu
Db::run('UPDATE api_tokenlari SET bitis = NOW() - INTERVAL 1 MINUTE WHERE token_hash = ?', [hash('sha256', $T)]);
ok('süresi dolan jeton 401', api('GET', '/api/v1/senkron', null, $T)['kod'] === 401);
// çıkış
ok('çıkış 200', api('POST', '/api/v1/cikis', [], $PT)['kod'] === 200);
ok('çıkıştan sonra jeton 401', api('GET', '/api/v1/senkron', null, $PT)['kod'] === 401);
ok('bilinmeyen yol 404', api('GET', '/api/v1/yok', null, api('POST', '/api/v1/giris', ['kullanici_adi' => 'patron', 'parola' => getenv('PW_PATRON')])['j']['token'] ?? '')['kod'] === 404);


// ---------- rol bazlı mobil: depo ve muhasebe ----------
Db::run('DELETE FROM giris_denemeleri');
$dg = api('POST', '/api/v1/giris', ['kullanici_adi' => 'depo', 'parola' => getenv('PW_DEPO')]);
$DT = $dg['j']['token'] ?? '';
ok('depo girişi jeton verir', preg_match('/^dym_[0-9a-f]{64}$/', $DT) === 1, $dg['ham']);
$ds = api('GET', '/api/v1/senkron', null, $DT);
ok('depo senkron 200, müşteri listesi boş', $ds['kod'] === 200 && ($ds['j']['musteriler'] ?? null) === [] && count($ds['j']['urunler'] ?? []) >= 1, $ds['ham']);
ok('depo paneli göremez (403)', api('GET', '/api/v1/panel', null, $DT)['kod'] === 403);
ok('depo sipariş gönderemez (403)', api('POST', '/api/v1/siparisler', ['siparisler' => [['istemci_anahtar' => anahtar(), 'cari_id' => $c1, 'kalemler' => [['urun_id' => $u1, 'miktar' => '1']]]]], $DT)['kod'] === 403);
ok('depo müşteri ekstresi göremez (403)', api('GET', '/api/v1/musteri?id=' . $c1, null, $DT)['kod'] === 403);
ok('depo tahsilat giremez (403)', api('POST', '/api/v1/tahsilat', ['istemci_anahtar' => anahtar(), 'cari_id' => $c1, 'tutar' => '10.00', 'yontem' => 'nakit'], $DT)['kod'] === 403);
$dp = api('GET', '/api/v1/depolar', null, $DT);
ok('depolar listesi', $dp['kod'] === 200 && count($dp['j']['depolar'] ?? []) >= 2, $dp['ham']);
$D1 = (int)($dp['j']['depolar'][0]['id'] ?? 0); $D2 = (int)($dp['j']['depolar'][1]['id'] ?? 0);
$seviye = function (int $depo) use ($DT, $u1): string {
    foreach ((api('GET', '/api/v1/stok?urun_id=' . $u1, null, $DT)['j']['depolar'] ?? []) as $x) if ((int)$x['id'] === $depo) return (string)$x['miktar'];
    return '?';
};
$sd = api('GET', '/api/v1/stok?urun_id=' . $u1, null, $DT);
ok('stok durumu: depo bazlı + toplam + birimler', $sd['kod'] === 200 && count($sd['j']['depolar'] ?? []) >= 2 && isset($sd['j']['toplam']) && !empty($sd['j']['birimler']), $sd['ham']);
ok('olmayan ürünün stoğu 404', api('GET', '/api/v1/stok?urun_id=999999', null, $DT)['kod'] === 404);
$once = (int)$seviye($D1);
$k1 = anahtar();
$kb = api('POST', '/api/v1/stok/kabul', ['urun_id' => $u1, 'depo_id' => $D1, 'miktar' => '10', 'birim' => 'adet', 'belge_no' => 'IRS-9', 'istemci_anahtar' => $k1], $DT);
ok('mal kabul 200', $kb['kod'] === 200 && ($kb['j']['tamam'] ?? false) === true, $kb['ham']);
ok('mal kabul stoğu artırdı', (int)$seviye($D1) === $once + 10, $seviye($D1) . ' / önce ' . $once);
$kb2 = api('POST', '/api/v1/stok/kabul', ['urun_id' => $u1, 'depo_id' => $D1, 'miktar' => '10', 'birim' => 'adet', 'istemci_anahtar' => $k1], $DT);
ok('aynı anahtarla mal kabul çoğalmaz', $kb2['kod'] === 200 && ($kb2['j']['zaten_var'] ?? false) === true && (int)$seviye($D1) === $once + 10, $kb2['ham']);
ok('mal kabul geçersiz miktar 422', api('POST', '/api/v1/stok/kabul', ['urun_id' => $u1, 'depo_id' => $D1, 'miktar' => 'abc', 'istemci_anahtar' => anahtar()], $DT)['kod'] === 422);
ok('mal kabul sıfır miktar 422', api('POST', '/api/v1/stok/kabul', ['urun_id' => $u1, 'depo_id' => $D1, 'miktar' => '0', 'istemci_anahtar' => anahtar()], $DT)['kod'] === 422);
ok('mal kabul geçersiz anahtar 422', api('POST', '/api/v1/stok/kabul', ['urun_id' => $u1, 'depo_id' => $D1, 'miktar' => '1', 'istemci_anahtar' => 'x'], $DT)['kod'] === 422);
ok('mal kabul olmayan depo 422', api('POST', '/api/v1/stok/kabul', ['urun_id' => $u1, 'depo_id' => 999999, 'miktar' => '1', 'istemci_anahtar' => anahtar()], $DT)['kod'] === 422);
ok('mal kabul olmayan ürün 404', api('POST', '/api/v1/stok/kabul', ['urun_id' => 999999, 'depo_id' => $D1, 'miktar' => '1', 'istemci_anahtar' => anahtar()], $DT)['kod'] === 404);
$d1 = (int)$seviye($D1); $d2 = (int)$seviye($D2);
$tr = api('POST', '/api/v1/stok/transfer', ['urun_id' => $u1, 'kaynak_depo_id' => $D1, 'hedef_depo_id' => $D2, 'miktar' => '4', 'birim' => 'adet', 'istemci_anahtar' => anahtar()], $DT);
ok('transfer 200', $tr['kod'] === 200, $tr['ham']);
ok('transfer iki depoyu doğru günceller', (int)$seviye($D1) === $d1 - 4 && (int)$seviye($D2) === $d2 + 4);
ok('yetersiz stokla transfer 422 ve değişiklik yok', api('POST', '/api/v1/stok/transfer', ['urun_id' => $u1, 'kaynak_depo_id' => $D1, 'hedef_depo_id' => $D2, 'miktar' => '99999', 'istemci_anahtar' => anahtar()], $DT)['kod'] === 422 && (int)$seviye($D1) === $d1 - 4);
ok('aynı depoya transfer 422', api('POST', '/api/v1/stok/transfer', ['urun_id' => $u1, 'kaynak_depo_id' => $D1, 'hedef_depo_id' => $D1, 'miktar' => '1', 'istemci_anahtar' => anahtar()], $DT)['kod'] === 422);
$mevcut = (int)$seviye($D1);
$sy = api('POST', '/api/v1/stok/sayim', ['urun_id' => $u1, 'depo_id' => $D1, 'miktar' => (string)($mevcut - 1), 'birim' => 'adet', 'istemci_anahtar' => anahtar()], $DT);
ok('sayım 200 ve fark yazar', $sy['kod'] === 200 && (int)$seviye($D1) === $mevcut - 1 && str_contains((string)($sy['j']['mesaj'] ?? ''), 'Fark'), $sy['ham']);
$sy2 = api('POST', '/api/v1/stok/sayim', ['urun_id' => $u1, 'depo_id' => $D1, 'miktar' => (string)($mevcut - 1), 'istemci_anahtar' => anahtar()], $DT);
ok('sayım aynıysa kayıt eklenmez', $sy2['kod'] === 200 && str_contains((string)($sy2['j']['mesaj'] ?? ''), 'aynı') && (int)$seviye($D1) === $mevcut - 1, $sy2['ham']);
ok('sayım eksi miktar 422', api('POST', '/api/v1/stok/sayim', ['urun_id' => $u1, 'depo_id' => $D1, 'miktar' => '-3', 'istemci_anahtar' => anahtar()], $DT)['kod'] === 422);
ok('satışçı stok işlemi yapamaz (403)', api('POST', '/api/v1/stok/kabul', ['urun_id' => $u1, 'depo_id' => $D1, 'miktar' => '1', 'istemci_anahtar' => anahtar()], api('POST', '/api/v1/giris', ['kullanici_adi' => 'satisci', 'parola' => getenv('PW_SATISCI')])['j']['token'] ?? '')['kod'] === 403);
ok('stok işlemi jetonsuz 401', api('POST', '/api/v1/stok/kabul', ['urun_id' => $u1, 'depo_id' => $D1, 'miktar' => '1', 'istemci_anahtar' => anahtar()])['kod'] === 401);

Db::run('DELETE FROM giris_denemeleri');
$mg = api('POST', '/api/v1/giris', ['kullanici_adi' => 'muhasebe', 'parola' => getenv('PW_MUHASEBE')]);
$MT = $mg['j']['token'] ?? '';
ok('muhasebe girişi jeton verir', preg_match('/^dym_[0-9a-f]{64}$/', $MT) === 1, $mg['ham']);
$ms = api('GET', '/api/v1/senkron', null, $MT);
$mid = array_map(fn($m) => (int)$m['id'], $ms['j']['musteriler'] ?? []);
ok('muhasebe tüm müşterileri görür', $ms['kod'] === 200 && in_array($c1, $mid, true) && in_array($c2, $mid, true), $ms['ham']);
ok('muhasebe paneli görür (200)', api('GET', '/api/v1/panel', null, $MT)['kod'] === 200);
ok('muhasebe başkasının müşterisinin ekstresini görür', api('GET', '/api/v1/musteri?id=' . $c2, null, $MT)['kod'] === 200);
$mt = api('POST', '/api/v1/tahsilat', ['istemci_anahtar' => anahtar(), 'cari_id' => $c2, 'tutar' => '25.50', 'yontem' => 'nakit'], $MT);
ok('muhasebe tahsilat girebilir', $mt['kod'] === 200 && ($mt['j']['tamam'] ?? false) === true, $mt['ham']);
ok('muhasebe sipariş gönderemez (403)', api('POST', '/api/v1/siparisler', ['siparisler' => [['istemci_anahtar' => anahtar(), 'cari_id' => $c1, 'kalemler' => [['urun_id' => $u1, 'miktar' => '1']]]]], $MT)['kod'] === 403);
ok('muhasebe stok işlemi yapamaz (403)', api('POST', '/api/v1/stok/kabul', ['urun_id' => $u1, 'depo_id' => $D1, 'miktar' => '1', 'istemci_anahtar' => anahtar()], $MT)['kod'] === 403);
ok('muhasebe siparişi onaylayamaz (403)', api('POST', '/api/v1/siparisler/onayla', ['id' => 1], $MT)['kod'] === 403);
ok('muhasebe depoları/stoğu görebilir (salt okunur)', api('GET', '/api/v1/depolar', null, $MT)['kod'] === 200 && api('GET', '/api/v1/stok?urun_id=' . $u1, null, $MT)['kod'] === 200);

echo "API testleri: $pass geçti, $fail başarısız\n";
exit($fail ? 1 : 0);
