<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Db;
use App\Core\Http;
use App\Core\HttpException;
use App\Core\View;
use App\Services\{Alis, CariKart, EkstrePdf, Hesap, IsHatasi, Kur, Satis};

final class CariController
{
    private const PER_PAGE = 25;

    public static function index(): void
    {
        $q = trim((string)($_GET['q'] ?? ''));
        $q = mb_substr($q, 0, 60);
        $tip = in_array($_GET['tip'] ?? '', ['musteri', 'tedarikci'], true) ? $_GET['tip'] : '';
        $sayfa = max(1, (int)($_GET['sayfa'] ?? 1));

        $where = ['1=1'];
        $params = [];
        if ($q !== '') {
            // LIKE joker karakterleri kullanıcı girdisinden kaçırılır; değer yine parametre olarak gider.
            $like = '%' . strtr($q, ['\\' => '\\\\', '%' => '\\%', '_' => '\\_']) . '%';
            $where[] = '(c.unvan LIKE ? OR c.kod LIKE ? OR c.vkn LIKE ?)';
            array_push($params, $like, $like, $like);
        }
        if ($tip !== '') {
            $where[] = 'c.tip = ?';
            $params[] = $tip;
        }
        // Satışçı yalnızca kendi müşterilerini görür (sunucu tarafı kısıt)
        $kisit = Auth::satisciKisiti();
        if ($kisit !== null) {
            $where[] = 'c.satisci_id = ?';
            $params[] = $kisit;
        }
        $w = implode(' AND ', $where);

        $toplam = (int)Db::value("SELECT COUNT(*) FROM cariler c WHERE $w", $params);
        $sayfaSayisi = max(1, (int)ceil($toplam / self::PER_PAGE));
        $sayfa = min($sayfa, $sayfaSayisi);
        $offset = ($sayfa - 1) * self::PER_PAGE;

        $satirlar = Db::all(
            "SELECT c.id, c.kod, c.unvan, c.tip, c.il, c.para_birimi, c.durum, c.uyari_notu, c.risk_limiti, c.risk_limitsiz,
                    s.ad AS satisci,
                    COALESCE((SELECT SUM(h.borc) - SUM(h.alacak) FROM cari_hareketler h WHERE h.cari_id = c.id), 0) AS bakiye
             FROM cariler c LEFT JOIN satiscilar s ON s.id = c.satisci_id
             WHERE $w ORDER BY c.kod LIMIT " . self::PER_PAGE . " OFFSET " . (int)$offset,
            $params
        );

        View::render('cariler/liste', [
            'baslik' => 'Cari hesaplar', 'satirlar' => $satirlar, 'q' => $q, 'tip' => $tip,
            'sayfa' => $sayfa, 'sayfa_sayisi' => $sayfaSayisi, 'toplam' => $toplam,
        ]);
    }

    /** Cari listesini (bakiyeleriyle) CSV indirir. Satışçı yalnızca kendi müşterilerini alır. */
    public static function csv(): void
    {
        $w = '1=1'; $p = [];
        if (($k = Auth::satisciKisiti()) !== null) { $w = 'c.satisci_id = ?'; $p[] = $k; }
        $satirlar = (function () use ($w, $p) {
            foreach (Db::all("SELECT c.kod, c.unvan, c.tip, c.vkn, c.telefon, c.eposta, c.il, c.para_birimi, c.durum, s.ad AS satisci,
                    COALESCE((SELECT SUM(h.borc) - SUM(h.alacak) FROM cari_hareketler h WHERE h.cari_id = c.id), 0) AS bakiye
                    FROM cariler c LEFT JOIN satiscilar s ON s.id = c.satisci_id WHERE $w ORDER BY c.kod", $p) as $r) {
                yield [$r['kod'], $r['unvan'], $r['tip'] === 'musteri' ? 'Müşteri' : 'Tedarikçi', $r['vkn'], $r['telefon'], $r['eposta'], $r['il'], $r['satisci'], $r['durum'], $r['para_birimi'], str_replace('.', ',', (string)$r['bakiye'])];
            }
        })();
        \App\Core\Csv::gonder('cariler-' . date('Y-m-d') . '.csv', ['Kod', 'Ünvan', 'Tür', 'VKN', 'Telefon', 'E-posta', 'İl', 'Satışçı', 'Durum', 'Para birimi', 'Bakiye'], $satirlar);
    }

    // ---------- Cari kartı ----------
    private static function bul(int $id): array
    {
        $c = Db::one('SELECT c.*, s.ad AS satisci FROM cariler c LEFT JOIN satiscilar s ON s.id = c.satisci_id WHERE c.id = ?', [$id]);
        if (!$c) throw new HttpException(404);
        $k = Auth::satisciKisiti();
        if ($k !== null && (int)$c['satisci_id'] !== $k) throw new HttpException(404); // varlığı bile sızmasın
        return $c;
    }

    public static function goster(): void
    {
        $c = self::bul((int)($_GET['id'] ?? 0));
        $id = (int)$c['id']; $bugun = date('Y-m-d');
        $bakiye = Satis::bakiye($id);
        $acik = Satis::acikSiparis($id);
        $kur = $c['para_birimi'] !== 'TRY' ? Kur::son($c['para_birimi']) : null;
        View::render('cariler/kart', [
            'baslik' => $c['unvan'], 'c' => $c, 'bakiye' => $bakiye, 'acik_siparis' => $acik,
            'kur' => $kur, 'tl_karsiligi' => $kur ? Kur::tlKarsiligi($bakiye, $kur['kur4']) : null,
            'yas' => CariKart::yaslandirma($id, $bugun),
            'hareketler' => Db::all('SELECT tarih, tur, borc, alacak, aciklama FROM cari_hareketler WHERE cari_id = ? ORDER BY tarih DESC, id DESC LIMIT 10', [$id]),
            'siparisler' => Db::all('SELECT id, belge_no, tarih, durum, toplam FROM siparisler WHERE cari_id = ? ORDER BY id DESC LIMIT 5', [$id]),
        ]);
    }

    // ---------- Borç hatırlatma (metin hazırlar; gönderim yapmaz) ----------
    public static function hatirlatma(): void
    {
        $c = self::bul((int)($_GET['id'] ?? 0));
        $liste = CariKart::vadesiGecenler((int)$c['id'], date('Y-m-d'));
        $tel = preg_replace('/\D+/', '', (string)$c['telefon']);
        if (str_starts_with($tel, '0')) $tel = '90' . substr($tel, 1);
        elseif (strlen($tel) === 10) $tel = '90' . $tel;
        $metin = CariKart::hatirlatmaMetni($c['unvan'], $liste);
        View::render('cariler/hatirlatma', [
            'baslik' => 'Borç hatırlatma', 'c' => $c, 'liste' => $liste, 'metin' => $metin,
            'wa' => ($metin !== '' && strlen($tel) >= 11 && strlen($tel) <= 15) ? 'https://wa.me/' . $tel . '?text=' . rawurlencode($metin) : null,
        ]);
    }

    // ---------- Yeni cari ----------
    public static function yeniForm(): void { self::yeniCiz(); }

    public static function yeni(): void
    {
        $g = [];
        foreach (['tip', 'unvan', 'vkn', 'vergi_dairesi', 'telefon', 'eposta', 'il', 'ilce', 'satisci_id', 'uyari_notu'] as $a) $g[$a] = (string)($_POST[$a] ?? '');
        try { $c = CariKart::olustur($g, Auth::user()); }
        catch (IsHatasi $e) { self::yeniCiz($e->getMessage(), $g); return; }
        flash_koy('basari', 'Cari kartı açıldı: ' . $c['kod'] . '.');
        Http::redirect('/cariler/goster?id=' . $c['id']);
    }

    private static function yeniCiz(?string $hata = null, array $deger = []): void
    {
        View::render('cariler/yeni', ['baslik' => 'Yeni cari', 'hata' => $hata, 'deger' => $deger,
            'satiscilar' => Db::all('SELECT id, ad FROM satiscilar ORDER BY ad')], $hata ? 422 : 200);
    }

    // ---------- Tedarikçiye ödeme ----------
    private static function tedarikci(int $id): array
    {
        $c = Db::one("SELECT * FROM cariler WHERE id = ? AND tip = 'tedarikci'", [$id]);
        if (!$c) throw new HttpException(404);
        return $c;
    }

    public static function odemeForm(): void { self::odemeCiz(self::tedarikci((int)($_GET['id'] ?? 0))); }

    public static function odeme(): void
    {
        $c = self::tedarikci((int)($_POST['id'] ?? 0));
        $deger = ['tutar' => trim((string)($_POST['tutar'] ?? '')), 'yontem' => (string)($_POST['yontem'] ?? ''), 'aciklama' => trim((string)($_POST['aciklama'] ?? '')), 'hesap' => (string)($_POST['hesap_id'] ?? '')];
        try {
            $hesapId = \App\Services\Kasa::hesapSec($deger['hesap']);
            $k = Hesap::kurusParse($deger['tutar']) ?? throw new IsHatasi('Tutar geçersiz. Örnek: 1.250,75 (en çok 2 ondalık).');
            Alis::odeme((int)$c['id'], $k, $deger['yontem'], date('Y-m-d'), (string)($_POST['anahtar'] ?? ''), $deger['aciklama'] ?: null, Auth::user(), $hesapId);
        } catch (IsHatasi $e) { self::odemeCiz($c, $e->getMessage(), $deger); return; }
        flash_koy('basari', 'Ödeme kaydedildi: ' . Hesap::goster($k) . ' TL.');
        Http::redirect('/cariler/goster?id=' . $c['id']);
    }

    public static function odemeIptal(): void
    {
        $c = self::tedarikci((int)($_POST['id'] ?? 0));
        try {
            Alis::odemeIptal((int)($_POST['hareket_id'] ?? 0), (string)($_POST['neden'] ?? ''), date('Y-m-d'), Auth::user());
            flash_koy('basari', 'Ödeme iptal edildi; tedarikçi hesabına ters kayıt yazıldı.');
        } catch (IsHatasi $e) { flash_koy('hata', $e->getMessage()); }
        Http::redirect('/cariler/odeme?id=' . $c['id']);
    }

    private static function odemeCiz(array $c, ?string $hata = null, array $deger = []): void
    {
        View::render('cariler/odeme', ['baslik' => 'Tedarikçiye ödeme', 'c' => $c, 'odemeler' => Alis::odemeler((int)$c['id']), 'hesaplar' => \App\Services\Kasa::hesaplar(true), 'varsayilanHesap' => \App\Services\Kasa::varsayilan('havale'), 'bakiye' => Satis::bakiye((int)$c['id']), 'hata' => $hata,
            'deger' => $deger, 'anahtar' => bin2hex(random_bytes(16))], $hata ? 422 : 200);
    }

    public static function duzenleForm(): void
    {
        self::formuCiz(self::bul((int)($_GET['id'] ?? 0)));
    }

    private static function formuCiz(array $c, ?string $hata = null, array $deger = []): void
    {
        View::render('cariler/duzenle', [
            'baslik' => 'Cari kartını düzenle', 'c' => $c, 'hata' => $hata, 'deger' => $deger ?: $c,
            'satiscilar' => Db::all('SELECT id, ad FROM satiscilar ORDER BY ad'), 'patron' => (Auth::user()['rol'] ?? '') === 'patron',
        ], $hata ? 422 : 200);
    }

    public static function duzenle(): void
    {
        $c = self::bul((int)($_POST['id'] ?? 0));
        $g = [];
        foreach (['unvan', 'vkn', 'vergi_dairesi', 'telefon', 'eposta', 'il', 'ilce', 'satisci_id', 'durum', 'uyari_notu', 'risk_mod', 'risk_limiti'] as $a) $g[$a] = (string)($_POST[$a] ?? '');
        try { $degisen = CariKart::guncelle((int)$c['id'], $g, Auth::user()); }
        catch (IsHatasi $e) { self::formuCiz($c, $e->getMessage(), $g); return; }
        flash_koy('basari', $degisen ? 'Cari kartı güncellendi (' . count($degisen) . ' alan).' : 'Değişiklik yok.');
        Http::redirect('/cariler/goster?id=' . $c['id']);
    }

    // ---------- Ekstre ----------
    public static function ekstre(): void
    {
        $c = self::bul((int)($_GET['id'] ?? 0));
        $tarih = function (string $s, string $varsayilan): string {
            $d = \DateTimeImmutable::createFromFormat('!Y-m-d', $s);
            return ($d && $d->format('Y-m-d') === $s) ? $s : $varsayilan;
        };
        $bit = $tarih((string)($_GET['bit'] ?? ''), date('Y-m-d'));
        $bas = $tarih((string)($_GET['bas'] ?? ''), date('Y-01-01'));
        if ($bas > $bit) [$bas, $bit] = [$bit, $bas];
        $e = CariKart::ekstre((int)$c['id'], $bas, $bit);
        if (($_GET['bicim'] ?? '') === 'pdf') {
            $pdf = EkstrePdf::uret($c, $bas, $bit, $e);
            header('Content-Type: application/pdf');
            header('Content-Disposition: attachment; filename="ekstre-' . preg_replace('/[^A-Za-z0-9_-]/', '', (string)$c['kod']) . '-' . $bit . '.pdf"');
            header('Content-Length: ' . strlen($pdf));
            header('Cache-Control: private, no-store');
            echo $pdf;
            return;
        }
        View::render('cariler/ekstre', ['baslik' => 'Cari ekstre', 'c' => $c, 'bas' => $bas, 'bit' => $bit, 'e' => $e]);
    }

    // ---------- Döviz kuru ----------
    public static function kurGuncelle(): void
    {
        $donus = '/cariler/goster?id=' . (int)($_POST['id'] ?? 0);
        try { $t = Kur::tcmbGuncelle(Auth::user()); flash_koy('basari', 'TCMB kuru güncellendi (' . date('d.m.Y', strtotime($t)) . ').'); }
        catch (IsHatasi $e) { flash_koy('hata', $e->getMessage()); }
        Http::redirect($donus);
    }

    public static function kurElle(): void
    {
        $donus = '/cariler/goster?id=' . (int)($_POST['id'] ?? 0);
        try {
            $kod = (string)($_POST['kod'] ?? 'EUR');
            $k = Hesap::fiyatParse(trim((string)($_POST['kur'] ?? ''))) ?? throw new IsHatasi('Kur geçersiz. Örnek: 36,6789');
            Kur::kaydet(date('Y-m-d'), $kod, $k, 'elle', Auth::user());
            flash_koy('basari', 'Kur elle kaydedildi.');
        } catch (IsHatasi $e) { flash_koy('hata', $e->getMessage()); }
        Http::redirect($donus);
    }
}
