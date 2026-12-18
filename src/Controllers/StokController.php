<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Db;
use App\Core\Http;
use App\Core\HttpException;
use App\Core\View;
use App\Services\{Alis, Hesap, IsHatasi};
use App\Services\Birim;
use App\Services\Stok;
use App\Services\StokHatasi;

final class StokController
{
    private const PER_PAGE = 25;

    public static function index(): void
    {
        $q = mb_substr(trim((string)($_GET['q'] ?? '')), 0, 60);
        $kritik = ($_GET['kritik'] ?? '') === '1';
        $kategori = mb_substr(trim((string)($_GET['kategori'] ?? '')), 0, 40);
        $tarih = self::tarihOku((string)($_GET['tarih'] ?? ''));
        $sayfa = max(1, (int)($_GET['sayfa'] ?? 1));
        $depolar = Db::all('SELECT id, kod, ad FROM depolar ORDER BY id');

        $where = ['u.aktif = 1'];
        $params = [$tarih ?? date('Y-m-d')];
        if ($q !== '') {
            $like = '%' . strtr($q, ['\\' => '\\\\', '%' => '\\%', '_' => '\\_']) . '%';
            $where[] = '(u.ad LIKE ? OR u.stok_kodu LIKE ? OR u.barkod LIKE ?)';
            array_push($params, $like, $like, $like);
        }
        if ($kategori !== '') { $where[] = 'u.kategori = ?'; $params[] = $kategori; }
        $w = implode(' AND ', $where);

        $depoKolon = '';
        foreach ($depolar as $d) {
            $depoKolon .= ', COALESCE(SUM(CASE WHEN h.depo_id = ' . (int)$d['id'] . ' THEN h.miktar END), 0) AS d' . (int)$d['id'];
        }
        $inner = "SELECT u.id, u.stok_kodu, u.ad, u.kategori, u.temel_birim, u.kritik_stok $depoKolon,
                         COALESCE(SUM(h.miktar), 0) AS toplam
                  FROM urunler u LEFT JOIN stok_hareketleri h ON h.urun_id = u.id AND h.tarih <= ?
                  WHERE $w GROUP BY u.id";
        $filtre = $kritik ? ' WHERE t.kritik_stok IS NOT NULL AND t.toplam <= t.kritik_stok' : '';

        $toplam = (int)Db::value("SELECT COUNT(*) FROM ($inner) t $filtre", $params);
        $sayfaSayisi = max(1, (int)ceil($toplam / self::PER_PAGE));
        $sayfa = min($sayfa, $sayfaSayisi);
        $satirlar = Db::all("SELECT t.* FROM ($inner) t $filtre ORDER BY t.stok_kodu LIMIT " . self::PER_PAGE . ' OFFSET ' . (($sayfa - 1) * self::PER_PAGE), $params);
        $kategoriler = array_column(Db::all('SELECT DISTINCT kategori FROM urunler WHERE aktif = 1 ORDER BY kategori'), 'kategori');

        View::render('stok/liste', [
            'baslik' => 'Stok', 'satirlar' => $satirlar, 'depolar' => $depolar, 'q' => $q, 'kritik' => $kritik, 'kategori' => $kategori,
            'kategoriler' => $kategoriler, 'tarih' => $tarih, 'sayfa' => $sayfa, 'sayfa_sayisi' => $sayfaSayisi, 'toplam' => $toplam,
        ]);
    }

    /** Tüm aktif ürünlerin depo bazında stok durumunu CSV indirir. */
    public static function csv(): void
    {
        $depolar = Db::all('SELECT id, ad FROM depolar ORDER BY id');
        $satirlar = (function () use ($depolar) {
            foreach (Db::all('SELECT u.id, u.stok_kodu, u.ad, u.kategori, u.temel_birim, u.barkod, u.kritik_stok FROM urunler u WHERE u.aktif = 1 ORDER BY u.stok_kodu') as $u) {
                $satir = [$u['stok_kodu'], $u['ad'], $u['kategori'], $u['temel_birim'], $u['barkod']];
                $top = 0;
                foreach ($depolar as $d) { $m = Stok::seviye((int)$u['id'], (int)$d['id']); $top += $m; $satir[] = Birim::goster($m); }
                $satir[] = Birim::goster($top);
                $satir[] = $u['kritik_stok'] === null ? '' : miktar((string)$u['kritik_stok']);
                yield $satir;
            }
        })();
        \App\Core\Csv::gonder('stok-' . date('Y-m-d') . '.csv', array_merge(['Stok kodu', 'Ürün', 'Kategori', 'Birim', 'Barkod'], array_column($depolar, 'ad'), ['Toplam', 'Kritik seviye']), $satirlar);
    }

    public static function hareket(): void
    {
        $urun = self::urunBul((int)($_GET['urun'] ?? 0));
        $depolar = Db::all('SELECT id, kod, ad FROM depolar ORDER BY id');
        $seviyeler = [];
        foreach ($depolar as $d) $seviyeler[(int)$d['id']] = Stok::seviye($urun['id'], (int)$d['id']);

        // Ürün ekstresi: tarih aralığı + depo; açılış bakiyesi, yürüyen bakiye, kapanış
        $bit = self::tarihOku((string)($_GET['bit'] ?? '')) ?? date('Y-m-d');
        $bas = self::tarihOku((string)($_GET['bas'] ?? '')) ?? date('Y-m-d', strtotime($bit . ' -90 days'));
        if ($bas > $bit) [$bas, $bit] = [$bit, $bas];
        $depoId = (int)($_GET['depo'] ?? 0);
        if ($depoId !== 0 && !in_array($depoId, array_map('intval', array_column($depolar, 'id')), true)) $depoId = 0;
        $dw = $depoId ? ' AND h.depo_id = ' . $depoId : '';

        $acilis = Birim::fromDecimal((string)Db::value("SELECT COALESCE(SUM(h.miktar),0) FROM stok_hareketleri h WHERE h.urun_id = ? AND h.tarih < ?$dw", [$urun['id'], $bas]));
        $ham = Db::all(
            "SELECT h.id, h.tarih, d.ad AS depo, h.tur, h.miktar, h.aciklama FROM stok_hareketleri h JOIN depolar d ON d.id = h.depo_id
             WHERE h.urun_id = ? AND h.tarih BETWEEN ? AND ?$dw ORDER BY h.tarih, h.id LIMIT 2001", [$urun['id'], $bas, $bit]);
        $kesildi = count($ham) > 2000;
        if ($kesildi) array_pop($ham);
        $bakiye = $acilis; $giris = 0; $cikis = 0; $satirlar = [];
        foreach ($ham as $h) {
            $m = Birim::fromDecimal((string)$h['miktar']);
            $bakiye += $m;
            if ($m > 0) $giris += $m; else $cikis += -$m;
            $satirlar[] = $h + ['milli' => $m, 'bakiye' => $bakiye];
        }
        $ozet = ['acilis' => $acilis, 'giris' => $giris, 'cikis' => $cikis, 'kapanis' => $bakiye];

        if (($_GET['bicim'] ?? '') === 'csv') {
            $csv = (function () use ($satirlar, $urun, $ozet) {
                yield ['', '', 'Açılış bakiyesi', '', Birim::goster($ozet['acilis']), ''];
                foreach ($satirlar as $s) yield [date('d.m.Y', strtotime($s['tarih'])), $s['depo'], $s['tur'], Birim::goster($s['milli']), Birim::goster($s['bakiye']), $s['aciklama']];
                yield ['', '', 'Kapanış bakiyesi', '', Birim::goster($ozet['kapanis']), ''];
            })();
            \App\Core\Csv::gonder('stok-ekstre-' . $urun['stok_kodu'] . '-' . $bas . '_' . $bit . '.csv', ['Tarih', 'Depo', 'Hareket', 'Miktar (' . $urun['temel_birim'] . ')', 'Bakiye', 'Açıklama'], $csv);
            return;
        }
        View::render('stok/hareket', ['baslik' => $urun['ad'], 'urun' => $urun, 'depolar' => $depolar, 'seviyeler' => $seviyeler, 'satirlar' => $satirlar,
            'bas' => $bas, 'bit' => $bit, 'depoId' => $depoId, 'ozet' => $ozet, 'kesildi' => $kesildi]);
    }

    public static function transferForm(): void
    {
        self::formuCiz('transfer', self::urunBul((int)($_GET['urun'] ?? 0)));
    }

    public static function transfer(): void
    {
        $urun = self::urunBul((int)($_POST['urun_id'] ?? 0));
        $kaynak = (int)($_POST['kaynak_depo'] ?? 0);
        $hedef = (int)($_POST['hedef_depo'] ?? 0);
        $birim = (string)($_POST['birim'] ?? '');
        $miktarMetin = (string)($_POST['miktar'] ?? '');
        $aciklama = mb_substr(trim((string)($_POST['aciklama'] ?? '')), 0, 150);
        try {
            $milli = Stok::miktarTemele($urun, $miktarMetin, $birim);
            Stok::transfer($urun['id'], $kaynak, $hedef, $milli, (string)($_POST['anahtar'] ?? ''), date('Y-m-d'), $aciklama, Auth::user());
        } catch (StokHatasi $e) {
            self::formuCiz('transfer', $urun, $e->getMessage(), ['kaynak_depo' => $kaynak, 'hedef_depo' => $hedef, 'birim' => $birim, 'miktar' => $miktarMetin, 'aciklama' => $aciklama]);
            return;
        }
        flash_koy('basari', 'Transfer kaydedildi: ' . $miktarMetin . ' ' . $birim . ' ' . $urun['stok_kodu'] . '.');
        Http::redirect('/stok/hareket?urun=' . $urun['id']);
    }

    public static function kabulForm(): void { self::kabulCiz(self::urunBul((int)($_GET['urun'] ?? 0))); }

    public static function kabul(): void
    {
        $urun = self::urunBul((int)($_POST['urun_id'] ?? 0));
        $deger = ['depo' => (int)($_POST['depo'] ?? 0), 'birim' => (string)($_POST['birim'] ?? ''), 'miktar' => (string)($_POST['miktar'] ?? ''),
            'tedarikci' => (int)($_POST['tedarikci'] ?? 0), 'fiyat' => trim((string)($_POST['fiyat'] ?? '')), 'belge_no' => trim((string)($_POST['belge_no'] ?? ''))];
        try {
            $milli = Stok::miktarTemele($urun, $deger['miktar'], $deger['birim']);
            $f4 = null;
            if ($deger['fiyat'] !== '') $f4 = Hesap::fiyatParse($deger['fiyat']) ?? throw new IsHatasi('Fiyat geçersiz. Örnek: 180,50');
            $r = Alis::malKabul($urun['id'], $deger['depo'], $milli, $deger['tedarikci'] ?: null, $f4, date('Y-m-d'), (string)($_POST['anahtar'] ?? ''), $deger['belge_no'] ?: null, Auth::user());
        } catch (StokHatasi | IsHatasi $e) { self::kabulCiz($urun, $e->getMessage(), $deger); return; }
        flash_koy('basari', 'Mal kabul kaydedildi: ' . $deger['miktar'] . ' ' . $deger['birim'] . ' ' . $urun['stok_kodu'] . ($r['tutar'] > 0 ? '. Tedarikçi hesabına yazılan (KDV dahil): ' . Hesap::goster($r['tutar']) . ' TL.' : '.'));
        Http::redirect('/stok/hareket?urun=' . $urun['id']);
    }

    private static function kabulCiz(array $urun, ?string $hata = null, array $deger = []): void
    {
        $depolar = Db::all('SELECT id, kod, ad FROM depolar ORDER BY id');
        $seviyeler = [];
        foreach ($depolar as $d) $seviyeler[(int)$d['id']] = Stok::seviye($urun['id'], (int)$d['id']);
        $urun['tedarikci_cari_id'] = Db::value('SELECT tedarikci_cari_id FROM urunler WHERE id = ?', [$urun['id']]);
        View::render('stok/kabul', ['baslik' => 'Mal kabul', 'urun' => $urun, 'depolar' => $depolar, 'seviyeler' => $seviyeler,
            'birimler' => array_keys(Stok::birimler($urun)), 'hata' => $hata, 'deger' => $deger, 'anahtar' => bin2hex(random_bytes(16)),
            'tedarikciler' => Db::all("SELECT id, unvan FROM cariler WHERE tip = 'tedarikci' ORDER BY unvan")], $hata ? 422 : 200);
    }

    public static function sayimForm(): void
    {
        self::formuCiz('sayim', self::urunBul((int)($_GET['urun'] ?? 0)));
    }

    public static function sayim(): void
    {
        $urun = self::urunBul((int)($_POST['urun_id'] ?? 0));
        $depo = (int)($_POST['depo'] ?? 0);
        $birim = (string)($_POST['birim'] ?? '');
        $miktarMetin = (string)($_POST['miktar'] ?? '');
        $aciklama = mb_substr(trim((string)($_POST['aciklama'] ?? '')), 0, 150);
        try {
            $milli = Stok::miktarTemele($urun, $miktarMetin, $birim, true);
            $fark = Stok::sayim($urun['id'], $depo, $milli, (string)($_POST['anahtar'] ?? ''), date('Y-m-d'), $aciklama, Auth::user());
        } catch (StokHatasi $e) {
            self::formuCiz('sayim', $urun, $e->getMessage(), ['depo' => $depo, 'birim' => $birim, 'miktar' => $miktarMetin, 'aciklama' => $aciklama]);
            return;
        }
        flash_koy('basari', $fark === 0 ? 'Sayım sistemdeki stokla aynı, kayıt eklenmedi.' : 'Sayım kaydedildi. Fark: ' . ($fark > 0 ? '+' : '') . Birim::goster($fark) . ' ' . $urun['temel_birim'] . '.');
        Http::redirect('/stok/hareket?urun=' . $urun['id']);
    }

    // ---------- yardımcılar ----------

    private static function urunBul(int $id): array
    {
        $u = $id > 0 ? Stok::urun($id) : null;
        if ($u === null) throw new HttpException(404);
        return $u;
    }

    private static function tarihOku(string $s): ?string
    {
        $d = \DateTimeImmutable::createFromFormat('!Y-m-d', $s);
        if ($d === false || $d->format('Y-m-d') !== $s) return null;
        return $d->format('Y-m-d') > date('Y-m-d') ? date('Y-m-d') : $d->format('Y-m-d');
    }

    private static function formuCiz(string $tur, array $urun, ?string $hata = null, array $deger = []): void
    {
        $depolar = Db::all('SELECT id, kod, ad FROM depolar ORDER BY id');
        $seviyeler = [];
        foreach ($depolar as $d) $seviyeler[(int)$d['id']] = Stok::seviye($urun['id'], (int)$d['id']);
        View::render('stok/' . $tur, [
            'baslik' => $tur === 'transfer' ? 'Depo transferi' : 'Stok sayımı', 'urun' => $urun, 'depolar' => $depolar, 'seviyeler' => $seviyeler,
            'birimler' => array_keys(Stok::birimler($urun)), 'hata' => $hata, 'deger' => $deger, 'anahtar' => bin2hex(random_bytes(16)),
        ], $hata ? 422 : 200);
    }
}
