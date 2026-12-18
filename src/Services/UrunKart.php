<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\{Audit, Db};

/** Ürün kartı: ekleme, düzenleme, pasife alma, birim çevrimi. Stok miktarı buradan DEĞİŞMEZ (stok yalnızca hareketle değişir). */
final class UrunKart
{
    public const BIRIMLER = ['adet', 'kg', 'ton', 'm', 'm2', 'torba', 'kutu', 'paket', 'litre', 'rulo', 'palet'];

    /** @return array{id:int, stok_kodu:string} */
    public static function olustur(array $g, array $kul): array
    {
        $kod = strtoupper(trim((string)($g['stok_kodu'] ?? '')));
        if (!preg_match('/^[A-Z0-9][A-Z0-9._-]{1,19}$/', $kod)) throw new IsHatasi('Stok kodu 2-20 karakter olmalı (harf, rakam, . _ -).');
        if (Db::value('SELECT 1 FROM urunler WHERE stok_kodu = ?', [$kod]) !== null) throw new IsHatasi('Bu stok kodu zaten kullanılıyor: ' . $kod);
        $birim = (string)($g['temel_birim'] ?? '');
        if (!in_array($birim, self::BIRIMLER, true)) throw new IsHatasi('Temel birim geçersiz.');
        $alan = self::dogrula($g, null);
        $pdo = Db::pdo();
        $pdo->beginTransaction();
        try {
            $id = Db::insert('INSERT INTO urunler (stok_kodu, ad, kategori, temel_birim, alis_fiyati, satis_fiyati, kdv_orani, kritik_stok, barkod, tedarikci_cari_id, aktif) VALUES (?,?,?,?,?,?,?,?,?,?,1)',
                [$kod, $alan['ad'], $alan['kategori'], $birim, $alan['alis_fiyati'], $alan['satis_fiyati'], $alan['kdv_orani'], $alan['kritik_stok'], $alan['barkod'], $alan['tedarikci_cari_id']]);
            Audit::log('ekle', 'urunler', (string)$id, null, ['stok_kodu' => $kod] + $alan + ['temel_birim' => $birim], 'Ürün eklendi: ' . $kod, $kul);
            $pdo->commit();
            return ['id' => $id, 'stok_kodu' => $kod];
        } catch (\Throwable $e) { if ($pdo->inTransaction()) $pdo->rollBack(); throw $e; }
    }

    /** @return list<string> değişen alanlar */
    public static function guncelle(int $id, array $g, array $kul): array
    {
        $pdo = Db::pdo();
        $pdo->beginTransaction();
        try {
            $u = Db::one('SELECT * FROM urunler WHERE id = ? FOR UPDATE', [$id]);
            if (!$u) throw new IsHatasi('Ürün bulunamadı.');
            $yeni = self::dogrula($g, $id);
            $yeni['aktif'] = !empty($g['aktif']) ? 1 : 0;
            $eski = []; $fark = [];
            foreach ($yeni as $a => $d) {
                $m = $u[$a];
                if (in_array($a, ['alis_fiyati', 'satis_fiyati'], true) && $m !== null) $m = Satis::fiyatDec(Hesap::fiyatDb((string)$m));
                if ($a === 'kritik_stok' && $m !== null) $m = Birim::fmt(Birim::fromDecimal((string)$m));
                if (in_array($a, ['kdv_orani', 'aktif'], true)) $m = (int)$m;
                if ($a === 'tedarikci_cari_id' && $m !== null) $m = (int)$m;
                if ($m !== $d) { $eski[$a] = $m; $fark[$a] = $d; }
            }
            if ($fark) {
                $set = implode(', ', array_map(fn($a) => "$a = ?", array_keys($fark)));
                Db::run("UPDATE urunler SET $set WHERE id = ?", array_merge(array_values($fark), [$id]));
                if (array_key_exists('alis_fiyati', $fark) || array_key_exists('satis_fiyati', $fark)) {
                    Db::run('INSERT INTO urun_fiyat_gecmisi (urun_id, alis_eski, alis_yeni, satis_eski, satis_yeni, kullanici_adi) VALUES (?,?,?,?,?,?)',
                        [$id, $eski['alis_fiyati'] ?? $yeni['alis_fiyati'], $yeni['alis_fiyati'], $eski['satis_fiyati'] ?? $yeni['satis_fiyati'], $yeni['satis_fiyati'], $kul['kullanici_adi'] ?? null]);
                }
                Audit::log('degistir', 'urunler', (string)$id, $eski, $fark, 'Ürün kartı güncellendi: ' . $u['stok_kodu'], $kul);
            }
            $pdo->commit();
            return array_keys($fark);
        } catch (\Throwable $e) { if ($pdo->inTransaction()) $pdo->rollBack(); throw $e; }
    }

    /** Ürünün fiyat değişiklikleri, en yeni önce. */
    public static function fiyatGecmisi(int $urunId, int $limit = 50): array
    {
        return Db::all('SELECT zaman, alis_eski, alis_yeni, satis_eski, satis_yeni, kullanici_adi FROM urun_fiyat_gecmisi WHERE urun_id = ? ORDER BY id DESC LIMIT ' . max(1, min(200, $limit)), [$urunId]);
    }

    /** Alt birim ekler: 1 alt_birim = pay/payda temel birim (ör. 1 torba = 25 kg → pay 25, payda 1). */
    public static function cevrimEkle(int $urunId, string $altBirim, int $pay, int $payda, array $kul): void
    {
        $u = Db::one('SELECT stok_kodu, temel_birim FROM urunler WHERE id = ?', [$urunId]);
        if (!$u) throw new IsHatasi('Ürün bulunamadı.');
        if (!in_array($altBirim, self::BIRIMLER, true) || $altBirim === $u['temel_birim']) throw new IsHatasi('Alt birim geçersiz.');
        if ($pay < 1 || $payda < 1 || $pay > 1000000 || $payda > 1000000) throw new IsHatasi('Katsayı geçersiz.');
        Db::run('INSERT INTO urun_birim_cevrim (urun_id, alt_birim, pay, payda) VALUES (?,?,?,?) ON DUPLICATE KEY UPDATE pay = VALUES(pay), payda = VALUES(payda)', [$urunId, $altBirim, $pay, $payda]);
        Audit::log('degistir', 'urun_birim_cevrim', $urunId . ':' . $altBirim, null, ['pay' => $pay, 'payda' => $payda], 'Birim çevrimi: 1 ' . $altBirim . ' = ' . $pay . '/' . $payda . ' ' . $u['temel_birim'], $kul);
    }

    /** Ortak alan doğrulaması (ad, kategori, fiyatlar, KDV, kritik stok, barkod, tedarikçi). */
    private static function dogrula(array $g, ?int $idHaric): array
    {
        $ad = trim((string)($g['ad'] ?? ''));
        if ($ad === '' || mb_strlen($ad) > 200) throw new IsHatasi('Ürün adı zorunlu (en çok 200 karakter).');
        $kat = trim((string)($g['kategori'] ?? ''));
        if ($kat === '' || mb_strlen($kat) > 40) throw new IsHatasi('Kategori zorunlu (en çok 40 karakter).');
        $fiyat = function (string $alan, string $etiket): ?string {
            $s = trim((string)($alan));
            if ($s === '') return null;
            $f = Hesap::fiyatParse($s);
            if ($f === null || $f <= 0) throw new IsHatasi($etiket . ' geçersiz. Örnek: 1.250,50 veya 1250,5');
            return Satis::fiyatDec($f);
        };
        $alis = $fiyat((string)($g['alis_fiyati'] ?? ''), 'Alış fiyatı');
        $satis = $fiyat((string)($g['satis_fiyati'] ?? ''), 'Satış fiyatı');
        $kdv = (int)($g['kdv_orani'] ?? -1);
        if (!in_array($kdv, Hesap::KDV_ORANLARI, true)) throw new IsHatasi('KDV oranı %0, %1, %10 veya %20 olmalı.');
        $kritik = null;
        $ks = trim((string)($g['kritik_stok'] ?? ''));
        if ($ks !== '') {
            $k = Birim::parse($ks);
            if ($k === null || $k < 0) throw new IsHatasi('Kritik stok geçersiz.');
            $kritik = Birim::fmt($k);
        }
        $barkod = trim((string)($g['barkod'] ?? ''));
        if ($barkod === '') $barkod = null;
        else {
            if (!preg_match('/^\d{8,14}$/', $barkod)) throw new IsHatasi('Barkod 8-14 haneli rakam olmalı.');
            if (Db::value('SELECT 1 FROM urunler WHERE barkod = ? AND id <> ?', [$barkod, $idHaric ?? 0]) !== null) throw new IsHatasi('Bu barkod başka bir üründe kayıtlı.');
        }
        $ted = (int)($g['tedarikci_cari_id'] ?? 0);
        if ($ted > 0 && Db::value("SELECT 1 FROM cariler WHERE id = ? AND tip = 'tedarikci'", [$ted]) === null) throw new IsHatasi('Tedarikçi bulunamadı.');
        return ['ad' => $ad, 'kategori' => $kat, 'alis_fiyati' => $alis, 'satis_fiyati' => $satis, 'kdv_orani' => $kdv,
                'kritik_stok' => $kritik, 'barkod' => $barkod, 'tedarikci_cari_id' => $ted > 0 ? $ted : null];
    }
}
