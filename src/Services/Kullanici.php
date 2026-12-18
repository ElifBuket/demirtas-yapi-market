<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\{Audit, Auth, Db, Roles};

/** Kullanıcı yönetimi: ekleme, rol/durum değiştirme, parola sıfırlama (patron) ve kendi parolasını değiştirme. Düz parola ve hash hiçbir yere (denetim kaydı dahil) yazılmaz. */
final class Kullanici
{
    public static function parolaKontrol(string $p, string $kullaniciAdi = ''): void
    {
        if (mb_strlen($p) < 10) throw new IsHatasi('Parola en az 10 karakter olmalı.');
        if (mb_strlen($p) > 128) throw new IsHatasi('Parola en çok 128 karakter olabilir.');
        if (!preg_match('/\pL/u', $p) || !preg_match('/\d/', $p)) throw new IsHatasi('Parola en az bir harf ve bir rakam içermeli.');
        if ($kullaniciAdi !== '' && str_contains(mb_strtolower($p), mb_strtolower($kullaniciAdi))) throw new IsHatasi('Parola kullanıcı adını içeremez.');
    }

    public static function olustur(string $ka, string $adSoyad, string $rol, ?int $satisciId, string $parola, array $kul): int
    {
        $ka = strtolower(trim($ka));
        if (!preg_match('/^[a-z0-9._-]{3,40}$/', $ka)) throw new IsHatasi('Kullanıcı adı 3-40 karakter olmalı (küçük harf, rakam, . _ -).');
        $adSoyad = trim($adSoyad);
        if ($adSoyad === '' || mb_strlen($adSoyad) > 80) throw new IsHatasi('Ad soyad zorunlu (en çok 80 karakter).');
        if (!Roles::valid($rol)) throw new IsHatasi('Rol geçersiz.');
        if ($rol === Roles::SATISCI) {
            if (!$satisciId || Db::value('SELECT 1 FROM satiscilar WHERE id = ?', [$satisciId]) === null) throw new IsHatasi('Satışçı rolü için satışçı kartı seçilmeli.');
        } else $satisciId = null;
        self::parolaKontrol($parola, $ka);
        if (Db::value('SELECT 1 FROM kullanicilar WHERE kullanici_adi = ?', [$ka]) !== null) throw new IsHatasi('Bu kullanıcı adı zaten var.');
        $id = Db::insert('INSERT INTO kullanicilar (kullanici_adi, ad_soyad, rol, satisci_id, parola_hash) VALUES (?,?,?,?,?)', [$ka, $adSoyad, $rol, $satisciId, Auth::hashPassword($parola)]);
        Audit::log('ekle', 'kullanicilar', (string)$id, null, ['kullanici_adi' => $ka, 'rol' => $rol], 'Kullanıcı eklendi: ' . $ka, $kul);
        return $id;
    }

    /** Rol / ad / satışçı kartı / aktiflik değiştirir. Son aktif patron kapatılamaz ve rolü düşürülemez; kimse kendi rolünü/durumunu değiştiremez. */
    public static function guncelle(int $id, string $adSoyad, string $rol, ?int $satisciId, bool $aktif, array $kul): void
    {
        $pdo = Db::pdo();
        $pdo->beginTransaction();
        try {
            $u = Db::one('SELECT * FROM kullanicilar WHERE id = ? FOR UPDATE', [$id]);
            if (!$u) throw new IsHatasi('Kullanıcı bulunamadı.');
            $adSoyad = trim($adSoyad);
            if ($adSoyad === '' || mb_strlen($adSoyad) > 80) throw new IsHatasi('Ad soyad zorunlu (en çok 80 karakter).');
            if (!Roles::valid($rol)) throw new IsHatasi('Rol geçersiz.');
            if ($rol === Roles::SATISCI) {
                if (!$satisciId || Db::value('SELECT 1 FROM satiscilar WHERE id = ?', [$satisciId]) === null) throw new IsHatasi('Satışçı rolü için satışçı kartı seçilmeli.');
            } else $satisciId = null;
            $kendi = (int)($kul['id'] ?? 0) === $id;
            if ($kendi && ($rol !== $u['rol'] || !$aktif)) throw new IsHatasi('Kendi rolünüzü veya durumunuzu değiştiremezsiniz.');
            if ($u['rol'] === Roles::PATRON && (int)$u['aktif'] === 1 && ($rol !== Roles::PATRON || !$aktif)) {
                $digerleri = (int)Db::value("SELECT COUNT(*) FROM kullanicilar WHERE rol = 'patron' AND aktif = 1 AND id <> ?", [$id]);
                if ($digerleri < 1) throw new IsHatasi('Sistemde en az bir aktif patron kalmalı.');
            }
            $yeni = ['ad_soyad' => $adSoyad, 'rol' => $rol, 'satisci_id' => $satisciId, 'aktif' => $aktif ? 1 : 0];
            $eski = ['ad_soyad' => $u['ad_soyad'], 'rol' => $u['rol'], 'satisci_id' => $u['satisci_id'] === null ? null : (int)$u['satisci_id'], 'aktif' => (int)$u['aktif']];
            if ($yeni !== $eski) {
                Db::run('UPDATE kullanicilar SET ad_soyad = ?, rol = ?, satisci_id = ?, aktif = ? WHERE id = ?', [$adSoyad, $rol, $satisciId, $aktif ? 1 : 0, $id]);
                Audit::log('degistir', 'kullanicilar', (string)$id, $eski, $yeni, 'Kullanıcı güncellendi: ' . $u['kullanici_adi'], $kul);
            }
            $pdo->commit();
        } catch (\Throwable $e) { if ($pdo->inTransaction()) $pdo->rollBack(); throw $e; }
    }

    /** Patron, başkasının parolasını yeni bir parolayla değiştirir (kendi parolası için parolaDegistir). */
    public static function parolaSifirla(int $id, string $yeniParola, array $kul): void
    {
        $u = Db::one('SELECT kullanici_adi FROM kullanicilar WHERE id = ?', [$id]);
        if (!$u) throw new IsHatasi('Kullanıcı bulunamadı.');
        self::parolaKontrol($yeniParola, $u['kullanici_adi']);
        Db::run('UPDATE kullanicilar SET parola_hash = ? WHERE id = ?', [Auth::hashPassword($yeniParola), $id]);
        Audit::log('degistir', 'kullanicilar', (string)$id, null, null, 'Parola sıfırlandı: ' . $u['kullanici_adi'], $kul);
    }

    /** Kullanıcı yalnızca kendi görünen adını değiştirir (kullanıcı adı, rol ve yetki değişmez). */
    public static function adGuncelleKendi(int $id, string $adSoyad, array $kul): void
    {
        $adSoyad = trim(preg_replace('/\s+/u', ' ', $adSoyad) ?? '');
        if ($adSoyad === '' || mb_strlen($adSoyad) > 80) throw new IsHatasi('Ad soyad zorunlu (en çok 80 karakter).');
        $u = Db::one('SELECT kullanici_adi, ad_soyad FROM kullanicilar WHERE id = ? AND aktif = 1', [$id]);
        if (!$u) throw new IsHatasi('Kullanıcı bulunamadı.');
        if ($u['ad_soyad'] === $adSoyad) return;
        Db::run('UPDATE kullanicilar SET ad_soyad = ? WHERE id = ?', [$adSoyad, $id]);
        Audit::log('degistir', 'kullanicilar', (string)$id, ['ad_soyad' => $u['ad_soyad']], ['ad_soyad' => $adSoyad], 'Kullanıcı kendi adını güncelledi: ' . $u['kullanici_adi'], $kul);
    }

    public static function parolaDegistir(int $id, string $eski, string $yeni, string $yeni2, array $kul): void
    {
        $u = Db::one('SELECT kullanici_adi, parola_hash FROM kullanicilar WHERE id = ? AND aktif = 1', [$id]);
        if (!$u) throw new IsHatasi('Kullanıcı bulunamadı.');
        if (!password_verify($eski, $u['parola_hash'])) {
            Audit::log('giris_basarisiz', 'kullanicilar', (string)$id, null, null, 'Parola değiştirmede mevcut parola hatalı', $kul);
            throw new IsHatasi('Mevcut parola hatalı.');
        }
        if ($yeni !== $yeni2) throw new IsHatasi('Yeni parola ve tekrarı aynı değil.');
        if ($yeni === $eski) throw new IsHatasi('Yeni parola eskisinden farklı olmalı.');
        self::parolaKontrol($yeni, $u['kullanici_adi']);
        Db::run('UPDATE kullanicilar SET parola_hash = ? WHERE id = ?', [Auth::hashPassword($yeni), $id]);
        Audit::log('degistir', 'kullanicilar', (string)$id, null, null, 'Kullanıcı kendi parolasını değiştirdi', $kul);
    }
}
