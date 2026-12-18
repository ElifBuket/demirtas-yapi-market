<?php
declare(strict_types=1);

// PHP'nin yerleşik sunucusunda (php -S) var olan statik dosyalar doğrudan verilsin.
if (PHP_SAPI === 'cli-server') {
    $p = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
    if ($p !== '/' && is_file(__DIR__ . $p)) return false;
}

require dirname(__DIR__) . '/src/autoload.php';

// Mobil API: çerez/oturum/CSRF kullanmaz, kendi kimlik doğrulaması vardır.
if (str_starts_with(\App\Core\Http::path(), '/api/')) { \App\Api\Api::calistir(); exit; }

use App\Controllers\SatinAlmaController;
use App\Controllers\SatisciController;
use App\Controllers\{AuthController, CariController, DenetimController, AsistanController, PanelController, RaporController, SatisController, StokController, UrunController, KullaniciController, ProfilController, KasaController, TedarikciFaturaController};
use App\Core\Router;

$r = new Router();
$r->get('/giris', [AuthController::class, 'showLogin'], null, true);
$r->post('/giris', [AuthController::class, 'login'], null, true);
$r->post('/cikis', [AuthController::class, 'logout']);
$r->get('/profil', [ProfilController::class, 'goster']);
$r->post('/profil/ad', [ProfilController::class, 'ad']);
$r->post('/profil/tema', [ProfilController::class, 'tema']);
$r->get('/urunler', [UrunController::class, 'liste'], 'stok.goruntule');
$r->get('/parola', [KullaniciController::class, 'parolaForm']);
$r->post('/parola', [KullaniciController::class, 'parola']);
$r->get('/satiscilar', [SatisciController::class, 'index'], 'kullanici.yonet');
$r->post('/satiscilar/devir', [SatisciController::class, 'devir'], 'kullanici.yonet');
$r->get('/kullanicilar', [KullaniciController::class, 'index'], 'kullanici.yonet');
$r->post('/kullanicilar/yeni', [KullaniciController::class, 'yeni'], 'kullanici.yonet');
$r->get('/kullanicilar/duzenle', [KullaniciController::class, 'duzenleForm'], 'kullanici.yonet');
$r->post('/kullanicilar/duzenle', [KullaniciController::class, 'duzenle'], 'kullanici.yonet');

$r->get('/', [PanelController::class, 'index'], 'panel.goruntule');
$r->get('/yardim', [PanelController::class, 'yardim'], 'panel.goruntule');
$r->get('/cariler', [CariController::class, 'index'], 'cari.goruntule');
$r->get('/cariler/csv', [CariController::class, 'csv'], 'cari.goruntule');
$r->get('/cariler/goster', [CariController::class, 'goster'], 'cari.goruntule');
$r->get('/cariler/duzenle', [CariController::class, 'duzenleForm'], 'cari.duzenle');
$r->post('/cariler/duzenle', [CariController::class, 'duzenle'], 'cari.duzenle');
$r->get('/cariler/yeni', [CariController::class, 'yeniForm'], 'cari.duzenle');
$r->post('/cariler/yeni', [CariController::class, 'yeni'], 'cari.duzenle');
$r->get('/cariler/odeme', [CariController::class, 'odemeForm'], 'tahsilat.gir');
$r->post('/cariler/odeme', [CariController::class, 'odeme'], 'tahsilat.gir');
$r->post('/cariler/odeme-iptal', [CariController::class, 'odemeIptal'], 'siparis.onayla');
$r->get('/cariler/hatirlatma', [CariController::class, 'hatirlatma'], 'tahsilat.gir');
$r->get('/cariler/ekstre', [CariController::class, 'ekstre'], 'cari.goruntule');
$r->post('/kur/guncelle', [CariController::class, 'kurGuncelle'], 'cari.duzenle');
$r->post('/kur/elle', [CariController::class, 'kurElle'], 'cari.duzenle');
$r->get('/stok', [StokController::class, 'index'], 'stok.goruntule');
$r->get('/stok/csv', [StokController::class, 'csv'], 'stok.goruntule');
$r->get('/stok/hareket', [StokController::class, 'hareket'], 'stok.goruntule');
$r->get('/mal-kabul', [SatinAlmaController::class, 'malKabul'], 'stok.duzenle');
$r->get('/satin-alma', [SatinAlmaController::class, 'liste'], 'satinalma.goruntule');
$r->get('/tedarikci-faturalari', [TedarikciFaturaController::class, 'liste'], 'satinalma.goruntule');
$r->get('/tedarikci-faturalari/yeni', [TedarikciFaturaController::class, 'yeniForm'], 'tahsilat.gir');
$r->post('/tedarikci-faturalari/yeni', [TedarikciFaturaController::class, 'yeni'], 'tahsilat.gir');
$r->get('/satin-alma/yeni', [SatinAlmaController::class, 'yeniForm'], 'satinalma.yonet');
$r->post('/satin-alma/yeni', [SatinAlmaController::class, 'yeni'], 'satinalma.yonet');
$r->get('/satin-alma/goster', [SatinAlmaController::class, 'goster'], 'satinalma.goruntule');
$r->post('/satin-alma/kabul', [SatinAlmaController::class, 'kabul'], 'satinalma.yonet');
$r->post('/satin-alma/iptal', [SatinAlmaController::class, 'iptal'], 'satinalma.yonet');
$r->post('/satin-alma/kapat', [SatinAlmaController::class, 'kapat'], 'satinalma.yonet');
$r->get('/stok/kabul', [StokController::class, 'kabulForm'], 'stok.duzenle');
$r->post('/stok/kabul', [StokController::class, 'kabul'], 'stok.duzenle');
$r->get('/urunler/yeni', [UrunController::class, 'yeniForm'], 'urun.yonet');
$r->post('/urunler/yeni', [UrunController::class, 'yeni'], 'urun.yonet');
$r->get('/urunler/duzenle', [UrunController::class, 'duzenleForm'], 'urun.yonet');
$r->get('/urunler/etiket', [UrunController::class, 'etiket'], 'urun.yonet');
$r->post('/urunler/duzenle', [UrunController::class, 'duzenle'], 'urun.yonet');
$r->post('/urunler/gorsel', [UrunController::class, 'gorsel'], 'urun.yonet');
$r->post('/urunler/gorsel-sil', [UrunController::class, 'gorselSil'], 'urun.yonet');
$r->post('/urunler/cevrim', [UrunController::class, 'cevrim'], 'urun.yonet');
$r->get('/urunler/toplu-fiyat', [UrunController::class, 'topluFiyatForm'], 'siparis.onayla');
$r->post('/urunler/toplu-fiyat', [UrunController::class, 'topluFiyat'], 'siparis.onayla');
$r->get('/stok/transfer', [StokController::class, 'transferForm'], 'stok.duzenle');
$r->post('/stok/transfer', [StokController::class, 'transfer'], 'stok.duzenle');
$r->get('/stok/sayim', [StokController::class, 'sayimForm'], 'stok.duzenle');
$r->post('/stok/sayim', [StokController::class, 'sayim'], 'stok.duzenle');
$r->get('/siparisler', [SatisController::class, 'siparisler'], 'siparis.goruntule');
$r->get('/siparisler/yeni', [SatisController::class, 'siparisYeniForm'], 'siparis.olustur');
$r->post('/siparisler/yeni', [SatisController::class, 'siparisYeni'], 'siparis.olustur');
$r->get('/siparisler/goster', [SatisController::class, 'siparisGoster'], 'siparis.goruntule');
$r->post('/siparisler/onayla', [SatisController::class, 'siparisOnayla'], 'siparis.onayla');
$r->post('/siparisler/iptal', [SatisController::class, 'siparisIptal'], 'siparis.olustur');
$r->post('/siparisler/sevk', [SatisController::class, 'sevk'], 'stok.duzenle');
$r->get('/faturalar', [SatisController::class, 'faturalar'], 'fatura.goruntule');
$r->get('/kasa', [KasaController::class, 'index'], 'tahsilat.gir');
$r->get('/kasa/hesap', [KasaController::class, 'hesap'], 'tahsilat.gir');
$r->get('/kasa/yeni', [KasaController::class, 'yeniForm'], 'siparis.onayla');
$r->post('/kasa/yeni', [KasaController::class, 'yeni'], 'siparis.onayla');
$r->get('/kasa/virman', [KasaController::class, 'virmanForm'], 'tahsilat.gir');
$r->post('/kasa/virman', [KasaController::class, 'virman'], 'tahsilat.gir');
$r->get('/iadeler', [SatisController::class, 'iadeler'], 'fatura.goruntule');
$r->get('/iadeler/xml', [SatisController::class, 'iadeXml'], 'fatura.goruntule');
$r->get('/faturalar/goster', [SatisController::class, 'faturaGoster'], 'fatura.goruntule');
$r->get('/faturalar/xml', [SatisController::class, 'faturaXml'], 'fatura.goruntule');
$r->post('/faturalar/iade', [SatisController::class, 'faturaIade'], 'siparis.onayla');
$r->post('/faturalar/iptal', [SatisController::class, 'faturaIptal'], 'siparis.onayla');
$r->post('/faturalar/kes', [SatisController::class, 'faturaKes'], 'fatura.kes');
$r->get('/tahsilatlar', [SatisController::class, 'tahsilatlar'], 'tahsilat.gir');
$r->get('/tahsilatlar/yeni', [SatisController::class, 'tahsilatForm'], 'tahsilat.gir');
$r->post('/tahsilatlar/yeni', [SatisController::class, 'tahsilatYeni'], 'tahsilat.gir');
$r->post('/tahsilatlar/tahsil', [SatisController::class, 'cekTahsil'], 'tahsilat.gir');
$r->post('/tahsilatlar/karsiliksiz', [SatisController::class, 'cekKarsiliksiz'], 'tahsilat.gir');
$r->get('/yonetim', [RaporController::class, 'yonetim'], 'rapor.goruntule');
$r->get('/rapor/kdv', [RaporController::class, 'kdv'], 'rapor.goruntule');
$r->get('/rapor/kdv/csv', [RaporController::class, 'kdvCsv'], 'rapor.goruntule');
$r->get('/asistan', [AsistanController::class, 'index'], 'asistan.kullan');
$r->post('/asistan', [AsistanController::class, 'sor'], 'asistan.kullan');
$r->get('/denetim', [DenetimController::class, 'index'], 'denetim.goruntule');

$r->dispatch();
