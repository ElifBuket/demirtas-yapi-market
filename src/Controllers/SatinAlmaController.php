<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\{Auth, Db, Http, HttpException, View};
use App\Services\{Birim, Hesap, IsHatasi, SatinAlma, Stok, StokHatasi};

/** Satın alma siparişleri, bekleyen mal kabul merkezi ve siparişe karşı (kısmi) mal kabul. */
final class SatinAlmaController
{
    private const PER_PAGE = 25;
    private const SATIR = 12;

    public static function liste(): void
    {
        $q = mb_substr(trim((string)($_GET['q'] ?? '')), 0, 60);
        $durum = in_array($_GET['durum'] ?? '', ['hepsi', 'tamamlandi', 'iptal'], true) ? (string)$_GET['durum'] : 'bekleyen';
        $sayfa = max(1, (int)($_GET['sayfa'] ?? 1));
        $w = ['1=1']; $p = [];
        if ($durum === 'bekleyen') $w[] = "s.durum IN ('acik','kismi')";
        elseif ($durum !== 'hepsi') { $w[] = 's.durum = ?'; $p[] = $durum; }
        if ($q !== '') {
            $like = '%' . strtr($q, ['\\' => '\\\\', '%' => '\\%', '_' => '\\_']) . '%';
            $w[] = '(s.belge_no LIKE ? OR c.unvan LIKE ?)'; array_push($p, $like, $like);
        }
        $ws = implode(' AND ', $w);
        $toplam = (int)Db::value("SELECT COUNT(*) FROM satin_alma_siparisleri s JOIN cariler c ON c.id = s.tedarikci_id WHERE $ws", $p);
        $sn = max(1, (int)ceil($toplam / self::PER_PAGE)); $sayfa = min($sayfa, $sn);
        $satirlar = Db::all("SELECT s.id, s.belge_no, s.tarih, s.beklenen_tarih, s.durum, c.unvan,
                (SELECT COUNT(*) FROM satin_alma_kalemleri k WHERE k.siparis_id = s.id) AS kalem,
                (SELECT COUNT(*) FROM satin_alma_kalemleri k WHERE k.siparis_id = s.id AND k.gelen < k.miktar) AS bekleyen_kalem,
                (SELECT COALESCE(SUM(k.miktar * k.fiyat * (1 + k.kdv_orani / 100)), 0) FROM satin_alma_kalemleri k WHERE k.siparis_id = s.id) AS toplam
            FROM satin_alma_siparisleri s JOIN cariler c ON c.id = s.tedarikci_id WHERE $ws ORDER BY s.id DESC LIMIT " . self::PER_PAGE . ' OFFSET ' . (($sayfa - 1) * self::PER_PAGE), $p);
        View::render('satin_alma/liste', ['baslik' => 'Satın alma siparişleri', 'satirlar' => $satirlar, 'q' => $q, 'durum' => $durum, 'sayfa' => $sayfa, 'sayfa_sayisi' => $sn, 'toplam' => $toplam]);
    }

    /** Bekleyen mal kabul merkezi: ürün/barkod arama ve bekleyen siparişler tek ekranda. */
    public static function malKabul(): void
    {
        $q = mb_substr(trim((string)($_GET['q'] ?? '')), 0, 60);
        $bulunan = [];
        if ($q !== '') {
            $tam = Db::all('SELECT id FROM urunler WHERE aktif = 1 AND (stok_kodu = ? OR barkod = ?)', [$q, $q]);
            if (count($tam) === 1) Http::redirect('/stok/kabul?urun=' . (int)$tam[0]['id']);
            $like = '%' . strtr($q, ['\\' => '\\\\', '%' => '\\%', '_' => '\\_']) . '%';
            $bulunan = Db::all('SELECT id, stok_kodu, ad, temel_birim, barkod FROM urunler WHERE aktif = 1 AND (ad LIKE ? OR stok_kodu LIKE ? OR barkod LIKE ?) ORDER BY stok_kodu LIMIT 20', [$like, $like, $like]);
        }
        $bekleyen = Db::all("SELECT s.id, s.belge_no, s.tarih, s.beklenen_tarih, s.durum, c.unvan,
                (SELECT COUNT(*) FROM satin_alma_kalemleri k WHERE k.siparis_id = s.id AND k.gelen < k.miktar) AS bekleyen_kalem
            FROM satin_alma_siparisleri s JOIN cariler c ON c.id = s.tedarikci_id WHERE s.durum IN ('acik','kismi')
            ORDER BY (s.beklenen_tarih IS NULL), s.beklenen_tarih, s.id");
        $kritik = (int)Db::value("SELECT COUNT(*) FROM urunler u WHERE u.aktif = 1 AND u.kritik_stok > 0 AND COALESCE((SELECT SUM(h.miktar) FROM stok_hareketleri h WHERE h.urun_id = u.id), 0) <= u.kritik_stok");
        View::render('satin_alma/mal_kabul', ['baslik' => 'Mal kabul', 'q' => $q, 'bulunan' => $bulunan, 'bekleyen' => $bekleyen, 'kritik' => $kritik, 'bugun' => date('Y-m-d')]);
    }

    public static function yeniForm(): void
    {
        $deger = [];
        if (($_GET['oneri'] ?? '') === '1') {
            $ted = (int)($_GET['ted'] ?? 0);
            $deger['tedarikci'] = $ted;
            if ($ted > 0) $deger['tedarikci_ara'] = (string)Db::value("SELECT CONCAT(kod, ' · ', unvan) FROM cariler WHERE id = ? AND tip = 'tedarikci'", [$ted]);
            $w = ['u.aktif = 1', 'u.kritik_stok > 0']; $p = [];
            if ($ted > 0) { $w[] = 'u.tedarikci_cari_id = ?'; $p[] = $ted; }
            $onerilen = Db::all('SELECT u.stok_kodu, u.temel_birim, u.kritik_stok, COALESCE((SELECT SUM(h.miktar) FROM stok_hareketleri h WHERE h.urun_id = u.id), 0) AS stok FROM urunler u WHERE ' . implode(' AND ', $w) . ' ORDER BY u.stok_kodu', $p);
            $i = 0;
            foreach ($onerilen as $o) {
                if ((float)$o['stok'] > (float)$o['kritik_stok'] || $i >= self::SATIR) continue;
                $eksik = max(1.0, 2 * (float)$o['kritik_stok'] - (float)$o['stok']);
                $deger['kod'][$i] = $o['stok_kodu'];
                $deger['miktar'][$i] = rtrim(rtrim(number_format($eksik, 3, ',', ''), '0'), ',');
                $i++;
            }
            $deger['oneri_sayisi'] = $i;
        }
        self::form(null, $deger);
    }

    private static function form(?string $hata, array $deger = []): void
    {
        View::render('satin_alma/yeni', [
            'baslik' => 'Yeni satın alma siparişi', 'hata' => $hata, 'deger' => $deger, 'satir_sayisi' => self::SATIR,
            'tedarikciler' => Db::all("SELECT id, kod, unvan FROM cariler WHERE tip = 'tedarikci' AND durum = 'aktif' ORDER BY unvan"),
            'depolar' => Db::all('SELECT id, ad FROM depolar ORDER BY id'),
            'urunler' => Db::all('SELECT stok_kodu, ad, temel_birim FROM urunler WHERE aktif = 1 ORDER BY stok_kodu'),
            'anahtar' => $deger['anahtar'] ?? bin2hex(random_bytes(16)),
        ], $hata ? 422 : 200);
    }

    public static function yeni(): void
    {
        $tedAra = trim((string)($_POST['tedarikci_ara'] ?? ''));
        $tedId = (int)($_POST['tedarikci_id'] ?? 0);
        if ($tedId === 0 && $tedAra !== '') $tedId = (int)Db::value("SELECT id FROM cariler WHERE tip = 'tedarikci' AND durum = 'aktif' AND CONCAT(kod, ' · ', unvan) = ? LIMIT 1", [$tedAra]);
        $deger = ['tedarikci' => $tedId, 'tedarikci_ara' => $tedAra, 'depo' => (int)($_POST['depo_id'] ?? 1), 'beklenen' => trim((string)($_POST['beklenen'] ?? '')),
            'aciklama' => trim((string)($_POST['aciklama'] ?? '')), 'anahtar' => (string)($_POST['anahtar'] ?? ''),
            'kod' => (array)($_POST['kod'] ?? []), 'miktar' => (array)($_POST['miktar'] ?? []), 'birim' => (array)($_POST['birim'] ?? []), 'fiyat' => (array)($_POST['fiyat'] ?? [])];
        try {
            $satirlar = [];
            for ($i = 0; $i < self::SATIR; $i++) {
                $kod = trim((string)($deger['kod'][$i] ?? ''));
                if ($kod === '') continue;
                $n = $i + 1;
                $u = Db::one('SELECT id, stok_kodu, ad, temel_birim, alis_fiyati FROM urunler WHERE (stok_kodu = ? OR barkod = ?) AND aktif = 1', [$kod, $kod]) ?? throw new IsHatasi("Satır $n: \"$kod\" kodlu ürün bulunamadı.");
                $birim = trim((string)($deger['birim'][$i] ?? '')) ?: $u['temel_birim'];
                try { $milli = Stok::miktarTemele(['id' => (int)$u['id'], 'stok_kodu' => $u['stok_kodu'], 'ad' => $u['ad'], 'temel_birim' => $u['temel_birim']], trim((string)($deger['miktar'][$i] ?? '')), $birim); }
                catch (StokHatasi $e) { throw new IsHatasi("Satır $n: " . $e->getMessage()); }
                $fs = trim((string)($deger['fiyat'][$i] ?? ''));
                if ($fs === '') {
                    if ($u['alis_fiyati'] === null) throw new IsHatasi("Satır $n: {$u['stok_kodu']} için alış fiyatı kayıtlı değil, fiyat girin.");
                    $f4 = Hesap::fiyatDb((string)$u['alis_fiyati']);
                } else {
                    $f4 = Hesap::fiyatParse($fs) ?? throw new IsHatasi("Satır $n: fiyat geçersiz (örnek 180,50).");
                }
                $satirlar[] = ['urun_id' => (int)$u['id'], 'miktar' => $milli, 'fiyat4' => $f4];
            }
            $r = SatinAlma::olustur($deger['tedarikci'], $deger['depo'], date('Y-m-d'), $deger['beklenen'] ?: null, $deger['aciklama'] ?: null, $satirlar, $deger['anahtar'], Auth::user());
        } catch (IsHatasi $e) { self::form($e->getMessage(), $deger); return; }
        flash_koy('basari', $r['belge_no'] . ' numaralı satın alma siparişi verildi.');
        Http::redirect('/satin-alma/goster?id=' . $r['id']);
    }

    private static function bul(int $id): array
    {
        $s = Db::one('SELECT s.*, c.unvan, c.kod AS tedarikci_kod FROM satin_alma_siparisleri s JOIN cariler c ON c.id = s.tedarikci_id WHERE s.id = ?', [$id]);
        if (!$s) throw new HttpException(404);
        return $s;
    }

    public static function goster(): void
    {
        $s = self::bul((int)($_GET['id'] ?? 0));
        $kalemler = Db::all('SELECT k.*, u.stok_kodu, u.ad, u.temel_birim FROM satin_alma_kalemleri k JOIN urunler u ON u.id = k.urun_id WHERE k.siparis_id = ? ORDER BY k.sira', [$s['id']]);
        $toplam = 0;
        foreach ($kalemler as $k) $toplam += Hesap::belge([['miktar' => Birim::fromDecimal((string)$k['miktar']), 'fiyat4' => Hesap::fiyatDb((string)$k['fiyat']), 'iskonto_bp' => 0, 'kdv' => (int)$k['kdv_orani']]])['toplam'];
        $hareketler = Db::all("SELECT tarih, aciklama, alacak FROM cari_hareketler WHERE cari_id = ? AND kaynak_key LIKE 'sas:%' AND aciklama LIKE ? ORDER BY id", [$s['tedarikci_id'], 'Mal kabul ' . $s['belge_no'] . '%']);
        View::render('satin_alma/goster', ['baslik' => $s['belge_no'], 's' => $s, 'kalemler' => $kalemler, 'toplam' => $toplam, 'hareketler' => $hareketler, 'eslesme' => \App\Services\TedarikciFatura::eslestir((int)$s['id']),
            'depolar' => Db::all('SELECT id, ad FROM depolar ORDER BY id'), 'anahtar' => bin2hex(random_bytes(16))]);
    }

    public static function kabul(): void
    {
        $id = (int)($_POST['id'] ?? 0);
        $s = self::bul($id);
        try {
            $gelen = [];
            foreach ((array)($_POST['gelen'] ?? []) as $kid => $m) {
                $m = trim((string)$m);
                if ($m === '') continue;
                $k = Db::one('SELECT k.id, k.urun_id, u.stok_kodu, u.ad, u.temel_birim FROM satin_alma_kalemleri k JOIN urunler u ON u.id = k.urun_id WHERE k.id = ? AND k.siparis_id = ?', [(int)$kid, $id]);
                if (!$k) throw new IsHatasi('Kalem bu siparişe ait değil.');
                $birim = trim((string)(((array)($_POST['birim'] ?? []))[$kid] ?? '')) ?: $k['temel_birim'];
                try { $gelen[(int)$kid] = Stok::miktarTemele(['id' => (int)$k['urun_id'], 'stok_kodu' => $k['stok_kodu'], 'ad' => $k['ad'], 'temel_birim' => $k['temel_birim']], $m, $birim, true); }
                catch (StokHatasi $e) { throw new IsHatasi($k['stok_kodu'] . ': ' . $e->getMessage()); }
            }
            $r = SatinAlma::kabul($id, (int)($_POST['depo'] ?? $s['depo_id']), $gelen, date('Y-m-d'), trim((string)($_POST['belge_no'] ?? '')) ?: null, (string)($_POST['anahtar'] ?? ''), Auth::user());
        } catch (IsHatasi $e) { flash_koy('hata', $e->getMessage()); Http::redirect('/satin-alma/goster?id=' . $id); }
        flash_koy('basari', $r['kalem'] . ' kalem mal kabul edildi' . ($r['tutar'] > 0 ? '; tedarikçi hesabına (KDV dahil) ' . Hesap::goster($r['tutar']) . ' TL yazıldı' : '') . ($r['tamam'] ? '. Sipariş tamamlandı.' : '. Sipariş kısmen teslim alındı.'));
        Http::redirect('/satin-alma/goster?id=' . $id);
    }

    public static function iptal(): void
    {
        $id = (int)($_POST['id'] ?? 0); self::bul($id);
        try { SatinAlma::iptal($id, Auth::user()); flash_koy('basari', 'Sipariş iptal edildi.'); }
        catch (IsHatasi $e) { flash_koy('hata', $e->getMessage()); }
        Http::redirect('/satin-alma/goster?id=' . $id);
    }

    public static function kapat(): void
    {
        $id = (int)($_POST['id'] ?? 0); self::bul($id);
        try { SatinAlma::kalaniKapat($id, Auth::user()); flash_koy('basari', 'Siparişin kalanı kapatıldı.'); }
        catch (IsHatasi $e) { flash_koy('hata', $e->getMessage()); }
        Http::redirect('/satin-alma/goster?id=' . $id);
    }
}
