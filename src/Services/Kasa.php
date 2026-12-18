<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\{Audit, Db};

/**
 * Kasa / banka hesapları. Hareket tutarı işaretlidir (giriş +, çıkış −), kuruş olarak taşınır, DB'de DECIMAL(15,2).
 * Hareket silinmez; düzeltme ters kayıtla yapılır. Eski (hesapsız) tahsilat/ödemeler hesaba işlenmez.
 */
final class Kasa
{
    /** @return list<array{id:int,ad:string,tur:string,aktif:int,bakiye:string}> */
    public static function hesaplar(bool $yalnizAktif = false): array
    {
        return Db::all('SELECT h.id, h.ad, h.tur, h.aktif, COALESCE((SELECT SUM(k.tutar) FROM kasa_hareketleri k WHERE k.hesap_id = h.id), 0) AS bakiye FROM kasa_hesaplari h' . ($yalnizAktif ? ' WHERE h.aktif = 1' : '') . ' ORDER BY h.tur, h.ad');
    }

    public static function bakiye(int $hesapId): int
    {
        return Hesap::kurus((string)Db::value('SELECT COALESCE(SUM(tutar), 0) FROM kasa_hareketleri WHERE hesap_id = ?', [$hesapId]));
    }

    /** Yönteme göre varsayılan hesap: nakit → ilk kasa, diğerleri → ilk banka. */
    public static function varsayilan(string $yontem): ?int
    {
        $tur = $yontem === 'nakit' ? 'kasa' : 'banka';
        $id = Db::value('SELECT id FROM kasa_hesaplari WHERE aktif = 1 AND tur = ? ORDER BY id LIMIT 1', [$tur]);
        return $id === null ? null : (int)$id;
    }

    /** Hesap seçimini doğrular: boşsa null (hesapsız), doluysa aktif hesap id'si. */
    public static function hesapSec(mixed $ham): ?int
    {
        if ($ham === null || $ham === '' || $ham === '0' || $ham === 0) return null;
        $id = (int)$ham;
        if (Db::value('SELECT 1 FROM kasa_hesaplari WHERE id = ? AND aktif = 1', [$id]) === null) throw new IsHatasi('Seçilen kasa/banka hesabı geçersiz.');
        return $id;
    }

    public static function hesapAc(string $ad, string $tur, int $acilisKurus, string $tarih, array $kul): int
    {
        $ad = trim($ad);
        if (mb_strlen($ad) < 2 || mb_strlen($ad) > 60) throw new IsHatasi('Hesap adı 2-60 karakter olmalı.');
        if (!in_array($tur, ['kasa', 'banka'], true)) throw new IsHatasi('Hesap türü geçersiz.');
        if ($acilisKurus < 0) throw new IsHatasi('Açılış bakiyesi eksi olamaz.');
        $d = \DateTimeImmutable::createFromFormat('!Y-m-d', $tarih);
        if ($d === false || $d->format('Y-m-d') !== $tarih) throw new IsHatasi('Tarih geçersiz.');
        if (Db::value('SELECT 1 FROM kasa_hesaplari WHERE ad = ?', [$ad]) !== null) throw new IsHatasi('Bu adla bir hesap zaten var.');
        $pdo = Db::pdo();
        $pdo->beginTransaction();
        try {
            $id = Db::insert('INSERT INTO kasa_hesaplari (ad, tur) VALUES (?,?)', [$ad, $tur]);
            if ($acilisKurus > 0) Db::run("INSERT INTO kasa_hareketleri (hesap_id, tarih, tur, tutar, aciklama, kaynak_key) VALUES (?,?,'acilis',?,?,?)", [$id, $tarih, Hesap::dec($acilisKurus), 'Açılış bakiyesi', 'kasa_acilis:' . $id]);
            Audit::log('ekle', 'kasa_hesaplari', (string)$id, null, ['ad' => $ad, 'tur' => $tur, 'acilis' => Hesap::dec($acilisKurus)], 'Kasa/banka hesabı açıldı: ' . $ad, $kul);
            $pdo->commit();
            return $id;
        } catch (\Throwable $e) { if ($pdo->inTransaction()) $pdo->rollBack(); throw $e; }
    }

    /**
     * Hesaba hareket yazar. Çağıran transaction açmış olmalıdır. Kasa türünde bakiye eksiye düşemez.
     * @param int $tutarKurus işaretli (giriş +, çıkış −)
     */
    public static function hareket(int $hesapId, string $tarih, string $tur, int $tutarKurus, ?string $aciklama, ?string $kaynakKey, ?int $tahsilatId = null, ?int $cariHareketId = null): int
    {
        if ($tutarKurus === 0) throw new IsHatasi('Tutar sıfır olamaz.');
        $h = Db::one('SELECT id, ad, tur FROM kasa_hesaplari WHERE id = ? FOR UPDATE', [$hesapId]);
        if (!$h) throw new IsHatasi('Kasa/banka hesabı bulunamadı.');
        if ($tutarKurus < 0 && $h['tur'] === 'kasa' && self::bakiye($hesapId) + $tutarKurus < 0) {
            throw new IsHatasi('"' . $h['ad'] . '" kasasında yeterli bakiye yok (mevcut: ' . Hesap::goster(self::bakiye($hesapId)) . ' TL).');
        }
        return Db::insert('INSERT INTO kasa_hareketleri (hesap_id, tarih, tur, tutar, aciklama, tahsilat_id, cari_hareket_id, kaynak_key) VALUES (?,?,?,?,?,?,?,?)',
            [$hesapId, $tarih, $tur, Hesap::dec($tutarKurus), $aciklama !== null ? mb_substr($aciklama, 0, 200) : null, $tahsilatId, $cariHareketId, $kaynakKey]);
    }

    public static function virman(int $kaynak, int $hedef, int $tutarKurus, string $tarih, string $anahtar, ?string $aciklama, array $kul): void
    {
        if (!preg_match('/^[0-9a-f]{32}$/', $anahtar)) throw new IsHatasi('İşlem anahtarı geçersiz. Sayfayı yenileyip tekrar deneyin.');
        if ($kaynak === $hedef) throw new IsHatasi('Kaynak ve hedef hesap farklı olmalı.');
        if ($tutarKurus <= 0) throw new IsHatasi('Tutar sıfırdan büyük olmalı.');
        $d = \DateTimeImmutable::createFromFormat('!Y-m-d', $tarih);
        if ($d === false || $d->format('Y-m-d') !== $tarih || $tarih > date('Y-m-d')) throw new IsHatasi('Tarih geçersiz (gelecek tarih olamaz).');
        $pdo = Db::pdo();
        $pdo->beginTransaction();
        try {
            if (Db::value('SELECT 1 FROM kasa_hareketleri WHERE kaynak_key = ?', ['virman:' . $anahtar . ':c']) !== null) throw new IsHatasi('Bu virman zaten kaydedildi.');
            $a = Db::one('SELECT ad FROM kasa_hesaplari WHERE id = ? AND aktif = 1', [$kaynak]);
            $b = Db::one('SELECT ad FROM kasa_hesaplari WHERE id = ? AND aktif = 1', [$hedef]);
            if (!$a || !$b) throw new IsHatasi('Hesap bulunamadı veya pasif.');
            // Kilit sırası sabit (kimlik sırasına göre) — eşzamanlı ters virmanda kilitlenme olmasın
            $ilk = min($kaynak, $hedef); $son = max($kaynak, $hedef);
            Db::value('SELECT id FROM kasa_hesaplari WHERE id = ? FOR UPDATE', [$ilk]); Db::value('SELECT id FROM kasa_hesaplari WHERE id = ? FOR UPDATE', [$son]);
            $not = 'Virman: ' . $a['ad'] . ' → ' . $b['ad'] . ($aciklama ? ' (' . mb_substr(trim($aciklama), 0, 80) . ')' : '');
            self::hareket($kaynak, $tarih, 'virman', -$tutarKurus, $not, 'virman:' . $anahtar . ':c');
            self::hareket($hedef, $tarih, 'virman', $tutarKurus, $not, 'virman:' . $anahtar . ':g');
            Audit::log('ekle', 'kasa_hareketleri', null, null, ['kaynak' => $a['ad'], 'hedef' => $b['ad'], 'tutar' => Hesap::dec($tutarKurus)], 'Hesaplar arası virman', $kul);
            $pdo->commit();
        } catch (\Throwable $e) { if ($pdo->inTransaction()) $pdo->rollBack(); throw $e; }
    }

    /** Hesap ekstresi: açılış, satırlar (yürüyen bakiye), kapanış. */
    public static function ekstre(int $hesapId, string $bas, string $bit): array
    {
        $acilis = Hesap::kurus((string)Db::value('SELECT COALESCE(SUM(tutar),0) FROM kasa_hareketleri WHERE hesap_id = ? AND tarih < ?', [$hesapId, $bas]));
        $bak = $acilis; $giris = 0; $cikis = 0; $satirlar = [];
        foreach (Db::all('SELECT id, tarih, tur, tutar, aciklama FROM kasa_hareketleri WHERE hesap_id = ? AND tarih BETWEEN ? AND ? ORDER BY tarih, id LIMIT 2000', [$hesapId, $bas, $bit]) as $h) {
            $t = Hesap::kurus((string)$h['tutar']);
            $bak += $t; if ($t > 0) $giris += $t; else $cikis += -$t;
            $satirlar[] = $h + ['kurus' => $t, 'bakiye' => $bak];
        }
        return ['acilis' => $acilis, 'giris' => $giris, 'cikis' => $cikis, 'kapanis' => $bak, 'satirlar' => $satirlar];
    }
}
