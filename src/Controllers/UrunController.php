<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\{Auth, Db, Http, HttpException, View};
use App\Services\{IsHatasi, Stok, UrunKart};

/** Ürün kartı ekranları: ekle, düzenle, pasife al, birim çevrimi. */
final class UrunController
{
    private const PER_PAGE = 25;

    /** Ürün listesi: arama (ad, kod, barkod), kategori, durum; fiyat ve stok. Alış fiyatını yalnızca yönetim yetkisi olanlar görür. */
    public static function liste(): void
    {
        $q = mb_substr(trim((string)($_GET['q'] ?? '')), 0, 60);
        $kategori = mb_substr(trim((string)($_GET['kategori'] ?? '')), 0, 40);
        $durum = in_array($_GET['durum'] ?? '', ['pasif', 'hepsi'], true) ? (string)$_GET['durum'] : 'aktif';
        $sayfa = max(1, (int)($_GET['sayfa'] ?? 1));
        $where = ['1=1']; $p = [];
        if ($durum !== 'hepsi') { $where[] = 'u.aktif = ?'; $p[] = $durum === 'aktif' ? 1 : 0; }
        if ($q !== '') {
            $like = '%' . strtr($q, ['\\' => '\\\\', '%' => '\\%', '_' => '\\_']) . '%';
            $where[] = '(u.ad LIKE ? OR u.stok_kodu LIKE ? OR u.barkod LIKE ?)'; array_push($p, $like, $like, $like);
        }
        if ($kategori !== '') { $where[] = 'u.kategori = ?'; $p[] = $kategori; }
        $w = implode(' AND ', $where);
        $toplam = (int)Db::value("SELECT COUNT(*) FROM urunler u WHERE $w", $p);
        $sayfaSayisi = max(1, (int)ceil($toplam / self::PER_PAGE));
        $sayfa = min($sayfa, $sayfaSayisi);
        $satirlar = Db::all("SELECT u.id, u.stok_kodu, u.ad, u.kategori, u.temel_birim, u.barkod, u.alis_fiyati, u.satis_fiyati, u.kdv_orani, u.kritik_stok, u.aktif,
                COALESCE((SELECT SUM(h.miktar) FROM stok_hareketleri h WHERE h.urun_id = u.id), 0) AS stok
            FROM urunler u WHERE $w ORDER BY u.stok_kodu LIMIT " . self::PER_PAGE . ' OFFSET ' . (($sayfa - 1) * self::PER_PAGE), $p);
        View::render('urunler/liste', [
            'baslik' => 'Ürünler', 'satirlar' => $satirlar, 'q' => $q, 'kategori' => $kategori, 'durum' => $durum,
            'sayfa' => $sayfa, 'sayfa_sayisi' => $sayfaSayisi, 'toplam' => $toplam,
            'kategoriler' => array_column(Db::all('SELECT DISTINCT kategori FROM urunler ORDER BY kategori'), 'kategori'),
        ]);
    }

    public static function yeniForm(): void { self::form(null); }

    public static function yeni(): void
    {
        $g = self::girdi();
        try { $u = UrunKart::olustur($g, Auth::user()); }
        catch (IsHatasi $e) { self::form(null, $e->getMessage(), $g); return; }
        flash_koy('basari', 'Ürün eklendi: ' . $u['stok_kodu'] . '. Stoğa girmek için "Mal kabul" kullanın.');
        Http::redirect('/urunler/duzenle?id=' . $u['id']);
    }

    public static function duzenleForm(): void { self::form(self::bul((int)($_GET['id'] ?? 0))); }

    public static function etiket(): void
    {
        $u = self::bul((int)($_GET['id'] ?? 0));
        View::render('urunler/etiket', ['baslik' => 'Barkod etiketi: ' . $u['stok_kodu'], 'u' => $u]);
    }

    public static function duzenle(): void
    {
        $u = self::bul((int)($_POST['id'] ?? 0));
        $g = self::girdi();
        try { $d = UrunKart::guncelle((int)$u['id'], $g, Auth::user()); }
        catch (IsHatasi $e) { self::form($u, $e->getMessage(), $g); return; }
        flash_koy('basari', $d ? 'Ürün kartı güncellendi (' . count($d) . ' alan).' : 'Değişiklik yok.');
        Http::redirect('/urunler/duzenle?id=' . $u['id']);
    }

    public static function cevrim(): void
    {
        $u = self::bul((int)($_POST['id'] ?? 0));
        try {
            UrunKart::cevrimEkle((int)$u['id'], (string)($_POST['alt_birim'] ?? ''), (int)($_POST['pay'] ?? 0), (int)($_POST['payda'] ?? 0), Auth::user());
            flash_koy('basari', 'Birim çevrimi kaydedildi.');
        } catch (IsHatasi $e) { flash_koy('hata', $e->getMessage()); }
        Http::redirect('/urunler/duzenle?id=' . $u['id']);
    }

    private static function girdi(): array
    {
        $g = [];
        foreach (['stok_kodu', 'ad', 'kategori', 'temel_birim', 'alis_fiyati', 'satis_fiyati', 'kdv_orani', 'kritik_stok', 'barkod', 'tedarikci_cari_id', 'aktif'] as $a) $g[$a] = (string)($_POST[$a] ?? '');
        return $g;
    }

    private static function bul(int $id): array
    {
        $u = Db::one('SELECT * FROM urunler WHERE id = ?', [$id]);
        if (!$u) throw new HttpException(404);
        return $u;
    }

    private static function form(?array $u, ?string $hata = null, array $deger = []): void
    {
        if ($u && !$deger) {
            $deger = $u;
            foreach (['alis_fiyati', 'satis_fiyati'] as $a) if ($u[$a] !== null) $deger[$a] = rtrim(rtrim(str_replace('.', ',', (string)$u[$a]), '0'), ',');
            if ($u['kritik_stok'] !== null) $deger['kritik_stok'] = miktar((string)$u['kritik_stok']);
        }
        View::render('urunler/form', [
            'baslik' => $u ? 'Ürün kartı: ' . $u['stok_kodu'] : 'Yeni ürün', 'u' => $u, 'hata' => $hata, 'deger' => $deger,
            'birimler' => UrunKart::BIRIMLER,
            'tedarikciler' => Db::all("SELECT id, kod, unvan FROM cariler WHERE tip = 'tedarikci' ORDER BY unvan"),
            'fiyatGecmisi' => $u ? UrunKart::fiyatGecmisi((int)$u['id']) : [],
            'cevrimler' => $u ? Db::all('SELECT alt_birim, pay, payda FROM urun_birim_cevrim WHERE urun_id = ? ORDER BY alt_birim', [$u['id']]) : [],
        ], $hata ? 422 : 200);
    }

    // ---- Toplu fiyat güncelleme (yalnız patron) ----
    private static function topluCiz(?string $hata = null, array $d = [], ?array $onizleme = null): void
    {
        View::render('urunler/toplu_fiyat', [
            'baslik' => 'Toplu fiyat güncelleme', 'hata' => $hata, 'd' => $d, 'onizleme' => $onizleme,
            'kategoriler' => array_column(Db::all('SELECT DISTINCT kategori FROM urunler WHERE aktif = 1 ORDER BY kategori'), 'kategori'),
            'anahtar' => $d['anahtar'] ?? bin2hex(random_bytes(16)),
        ], $hata ? 422 : 200);
    }

    public static function topluFiyatForm(): void { self::topluCiz(); }

    public static function topluFiyat(): void
    {
        $d = ['kategori' => trim((string)($_POST['kategori'] ?? '')), 'hedef' => (string)($_POST['hedef'] ?? ''), 'yuzde' => trim((string)($_POST['yuzde'] ?? '')),
            'adim' => (string)($_POST['adim'] ?? 'onizle'), 'anahtar' => (string)($_POST['anahtar'] ?? '')];
        try {
            $bp = \App\Services\TopluFiyat::yuzdeParse($d['yuzde']);
            if ($d['adim'] === 'uygula') {
                $n = \App\Services\TopluFiyat::uygula($d['kategori'], $d['hedef'], $bp, $d['anahtar'], Auth::user(), array_map('intval', (array)($_POST['dahil'] ?? [])));
                flash_koy('basari', $n . ' ürünün fiyatı güncellendi (' . ($d['kategori'] ?: 'tüm kategoriler') . ', %' . $d['yuzde'] . '). Eski fiyatlar her ürünün fiyat geçmişinde durur.');
                Http::redirect('/urunler');
            }
            $on = \App\Services\TopluFiyat::onizle($d['kategori'], $d['hedef'], $bp);
            if (!$on) throw new IsHatasi('Bu seçimde değişecek ürün yok.');
        } catch (IsHatasi $e) { self::topluCiz($e->getMessage(), $d); return; }
        self::topluCiz(null, $d, $on);
    }

    public static function gorsel(): void
    {
        $u = self::bul((int)($_POST['id'] ?? 0));
        try {
            $f = $_FILES['dosya'] ?? null;
            if (!$f || ($f['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) throw new IsHatasi('Bir görsel dosyası seçin.');
            if ($f['error'] === UPLOAD_ERR_INI_SIZE || $f['error'] === UPLOAD_ERR_FORM_SIZE) throw new IsHatasi('Görsel en çok 2 MB olabilir.');
            if ($f['error'] !== UPLOAD_ERR_OK || !is_uploaded_file((string)$f['tmp_name'])) throw new IsHatasi('Dosya yüklenemedi, tekrar deneyin.');
            \App\Services\UrunGorsel::kaydet((int)$u['id'], (string)$f['tmp_name'], Auth::user());
            flash_koy('basari', 'Ürün görseli kaydedildi.');
        } catch (IsHatasi $e) { flash_koy('hata', $e->getMessage()); }
        Http::redirect('/urunler/duzenle?id=' . $u['id']);
    }

    public static function gorselSil(): void
    {
        $u = self::bul((int)($_POST['id'] ?? 0));
        \App\Services\UrunGorsel::sil((int)$u['id'], Auth::user());
        flash_koy('basari', 'Ürün görseli silindi.');
        Http::redirect('/urunler/duzenle?id=' . $u['id']);
    }
}
