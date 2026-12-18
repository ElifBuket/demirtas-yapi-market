<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\{Auth, Db, Http, Roles, View};
use App\Services\{IsHatasi, Kullanici};

/** Profil sayfası ve görünüm teması (sistem / açık / koyu). Tema tarayıcıda çerezde tutulur; yetkiyle ilgisi yoktur. */
final class ProfilController
{
    public static function goster(): void
    {
        $u = Auth::user();
        $k = Db::one('SELECT kullanici_adi, ad_soyad, rol, son_giris FROM kullanicilar WHERE id = ?', [$u['id']]);
        $tema = in_array($_COOKIE['tema'] ?? '', ['sistem', 'koyu'], true) ? $_COOKIE['tema'] : 'acik';
        View::render('profil/goster', ['baslik' => 'Profilim', 'k' => $k, 'rol_adi' => Roles::LABELS[$k['rol']] ?? $k['rol'], 'tema' => $tema]);
    }

    public static function ad(): void
    {
        try {
            Kullanici::adGuncelleKendi((int)Auth::user()['id'], (string)($_POST['ad_soyad'] ?? ''), Auth::user());
        } catch (IsHatasi $e) { flash_koy('hata', $e->getMessage()); Http::redirect('/profil'); return; }
        flash_koy('basari', 'Ad soyad güncellendi.');
        Http::redirect('/profil');
    }

    public static function tema(): void
    {
        $t = (string)($_POST['tema'] ?? '');
        if (!in_array($t, ['sistem', 'acik', 'koyu'], true)) $t = 'acik';
        setcookie('tema', $t, ['expires' => time() + 365 * 86400, 'path' => '/', 'secure' => !empty($_SERVER['HTTPS']), 'httponly' => true, 'samesite' => 'Lax']);
        flash_koy('basari', 'Tema kaydedildi.');
        Http::redirect('/profil');
    }
}
