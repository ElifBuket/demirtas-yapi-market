<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\{Auth, Db, Http, HttpException, Roles, View};
use App\Services\{IsHatasi, Kullanici};

final class KullaniciController
{
    public static function index(): void
    {
        View::render('kullanicilar/liste', [
            'baslik' => 'Kullanıcılar',
            'satirlar' => Db::all('SELECT k.id, k.kullanici_adi, k.ad_soyad, k.rol, k.aktif, k.son_giris, s.ad AS satisci FROM kullanicilar k LEFT JOIN satiscilar s ON s.id = k.satisci_id ORDER BY k.aktif DESC, k.kullanici_adi'),
            'satiscilar' => Db::all('SELECT id, ad FROM satiscilar ORDER BY ad'), 'hata' => null, 'deger' => [],
        ]);
    }

    public static function yeni(): void
    {
        $d = ['kullanici_adi' => (string)($_POST['kullanici_adi'] ?? ''), 'ad_soyad' => (string)($_POST['ad_soyad'] ?? ''), 'rol' => (string)($_POST['rol'] ?? ''), 'satisci_id' => (int)($_POST['satisci_id'] ?? 0)];
        try { Kullanici::olustur($d['kullanici_adi'], $d['ad_soyad'], $d['rol'], $d['satisci_id'] ?: null, (string)($_POST['parola'] ?? ''), Auth::user()); }
        catch (IsHatasi $e) {
            View::render('kullanicilar/liste', ['baslik' => 'Kullanıcılar', 'hata' => $e->getMessage(), 'deger' => $d,
                'satirlar' => Db::all('SELECT k.id, k.kullanici_adi, k.ad_soyad, k.rol, k.aktif, k.son_giris, s.ad AS satisci FROM kullanicilar k LEFT JOIN satiscilar s ON s.id = k.satisci_id ORDER BY k.aktif DESC, k.kullanici_adi'),
                'satiscilar' => Db::all('SELECT id, ad FROM satiscilar ORDER BY ad')], 422);
            return;
        }
        flash_koy('basari', 'Kullanıcı eklendi. Parolayı kişiye güvenli bir kanaldan iletin; ilk girişte değiştirmesini isteyin.');
        Http::redirect('/kullanicilar');
    }

    public static function duzenleForm(): void
    {
        self::cizDuzenle(self::bul((int)($_GET['id'] ?? 0)));
    }

    public static function duzenle(): void
    {
        $u = self::bul((int)($_POST['id'] ?? 0));
        try {
            if (($_POST['islem'] ?? '') === 'parola') {
                Kullanici::parolaSifirla((int)$u['id'], (string)($_POST['yeni_parola'] ?? ''), Auth::user());
                flash_koy('basari', 'Parola değiştirildi. Yeni parolayı kişiye güvenli bir kanaldan iletin.');
            } else {
                Kullanici::guncelle((int)$u['id'], (string)($_POST['ad_soyad'] ?? ''), (string)($_POST['rol'] ?? ''), ((int)($_POST['satisci_id'] ?? 0)) ?: null, !empty($_POST['aktif']), Auth::user());
                flash_koy('basari', 'Kullanıcı güncellendi.');
            }
        } catch (IsHatasi $e) { self::cizDuzenle($u, $e->getMessage()); return; }
        Http::redirect('/kullanicilar');
    }

    public static function parolaForm(): void { self::cizParola(); }

    public static function parola(): void
    {
        try {
            Kullanici::parolaDegistir((int)Auth::user()['id'], (string)($_POST['eski'] ?? ''), (string)($_POST['yeni'] ?? ''), (string)($_POST['yeni2'] ?? ''), Auth::user());
        } catch (IsHatasi $e) { self::cizParola($e->getMessage()); return; }
        Auth::oturumImzasiYenile((int)$_SESSION['kullanici_id']);
        flash_koy('basari', 'Parolanız değiştirildi. Diğer cihazlardaki oturumlarınız kapatıldı.');
        Http::redirect('/');
    }

    private static function bul(int $id): array
    {
        $u = Db::one('SELECT id, kullanici_adi, ad_soyad, rol, satisci_id, aktif FROM kullanicilar WHERE id = ?', [$id]);
        if (!$u) throw new HttpException(404);
        return $u;
    }

    private static function cizDuzenle(array $u, ?string $hata = null): void
    {
        View::render('kullanicilar/duzenle', ['baslik' => 'Kullanıcı: ' . $u['kullanici_adi'], 'u' => $u, 'hata' => $hata,
            'kendi' => (int)Auth::user()['id'] === (int)$u['id'], 'satiscilar' => Db::all('SELECT id, ad FROM satiscilar ORDER BY ad')], $hata ? 422 : 200);
    }

    private static function cizParola(?string $hata = null): void
    {
        View::render('kullanicilar/parola', ['baslik' => 'Parolamı değiştir', 'hata' => $hata], $hata ? 422 : 200);
    }
}
