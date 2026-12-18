<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\{Audit, Db};

/**
 * Toplu fiyat güncelleme: kategori (ya da tüm aktif ürünler) için alış ve/veya satış fiyatına yüzde zam/indirim.
 * Önce önizleme gösterilir, onayda uygulanır. Her değişen ürün için fiyat geçmişi ve işlem kaydı yazılır.
 * Tutarlar tam sayıdır: yüzde "baz puan" (1 bp = %0,01), yeni fiyat kuruşa yarım yukarı yuvarlanır.
 */
final class TopluFiyat
{
    public const MIN_BP = -9000;   // en çok %90 indirim
    public const MAX_BP = 20000;   // en çok %200 zam

    /** "8", "8,5", "-5", "+12,25" → baz puan; geçersizse IsHatasi. */
    public static function yuzdeParse(string $s): int
    {
        $s = trim(str_replace('%', '', $s));
        if (!preg_match('/^([+-]?)(\d{1,3})(?:,(\d{1,2}))?$/', $s, $m)) throw new IsHatasi('Yüzde geçersiz. Örnek: 8 veya 8,5 veya -5');
        $bp = (int)$m[2] * 100 + (int)str_pad($m[3] ?? '0', 2, '0');
        if ($m[1] === '-') $bp = -$bp;
        if ($bp === 0) throw new IsHatasi('Yüzde sıfır olamaz.');
        if ($bp < self::MIN_BP || $bp > self::MAX_BP) throw new IsHatasi('Yüzde %-90 ile %+200 arasında olmalı.');
        return $bp;
    }

    /** Fiyatı (DECIMAL metin) yüzdeyle değiştirir; kuruşa yuvarlanmış yeni fiyat metni. */
    public static function yeniFiyat(string $dec, int $bp): string
    {
        $f4 = Hesap::fiyatDb($dec);
        $n4 = Hesap::bolRound($f4 * (10000 + $bp), 10000);
        $n4 = Hesap::bolRound($n4, 100) * 100;
        return Satis::fiyatDec($n4);
    }

    private static function dogrula(string $kategori, string $hedef, int $bp): void
    {
        if (!in_array($hedef, ['satis', 'alis', 'ikisi'], true)) throw new IsHatasi('Hangi fiyatın değişeceğini seçin.');
        if ($bp < self::MIN_BP || $bp > self::MAX_BP || $bp === 0) throw new IsHatasi('Yüzde geçersiz.');
        if ($kategori !== '' && Db::value('SELECT 1 FROM urunler WHERE kategori = ? LIMIT 1', [$kategori]) === null) throw new IsHatasi('Kategori bulunamadı.');
    }

    /**
     * Değişecek ürünleri hesaplar (yazmaz).
     * @return list<array{id:int, stok_kodu:string, ad:string, alis_eski:?string, alis_yeni:?string, satis_eski:?string, satis_yeni:?string}>
     */
    public static function onizle(string $kategori, string $hedef, int $bp, bool $kilit = false): array
    {
        self::dogrula($kategori, $hedef, $bp);
        $w = 'aktif = 1'; $p = [];
        if ($kategori !== '') { $w .= ' AND kategori = ?'; $p[] = $kategori; }
        $out = [];
        foreach (Db::all("SELECT id, stok_kodu, ad, alis_fiyati, satis_fiyati FROM urunler WHERE $w ORDER BY stok_kodu" . ($kilit ? ' FOR UPDATE' : ''), $p) as $u) {
            $satir = ['id' => (int)$u['id'], 'stok_kodu' => $u['stok_kodu'], 'ad' => $u['ad'], 'alis_eski' => null, 'alis_yeni' => null, 'satis_eski' => null, 'satis_yeni' => null];
            $degisti = false;
            foreach (['alis' => 'alis_fiyati', 'satis' => 'satis_fiyati'] as $k => $kol) {
                if ($u[$kol] === null || !in_array($hedef, [$k, 'ikisi'], true)) continue;
                $eski = Satis::fiyatDec(Hesap::fiyatDb((string)$u[$kol]));
                $yeni = self::yeniFiyat((string)$u[$kol], $bp);
                $satir[$k . '_eski'] = $eski; $satir[$k . '_yeni'] = $yeni;
                if ($eski !== $yeni) $degisti = true;
            }
            if ($degisti) $out[] = $satir;
        }
        return $out;
    }

    /** @return int güncellenen ürün sayısı */
    /** @param list<int>|null $dahil null = hepsi; verilirse yalnız bu ürün id'leri güncellenir */
    public static function uygula(string $kategori, string $hedef, int $bp, string $anahtar, array $kul, ?array $dahil = null): int
    {
        if (!preg_match('/^[0-9a-f]{32}$/', $anahtar)) throw new IsHatasi('İşlem anahtarı geçersiz. Sayfayı yenileyip tekrar deneyin.');
        $pdo = Db::pdo();
        $pdo->beginTransaction();
        try {
            if (Db::value("SELECT 1 FROM islem_kaydi WHERE tablo = 'urunler' AND kayit_id = ? LIMIT 1", ['toplu:' . substr($anahtar, 0, 16)]) !== null) throw new IsHatasi('Bu toplu güncelleme zaten uygulandı.');
            $satirlar = self::onizle($kategori, $hedef, $bp, true);
            if ($dahil !== null) { $ok = array_flip(array_map('intval', $dahil)); $satirlar = array_values(array_filter($satirlar, fn($x) => isset($ok[$x['id']]))); }
            if (!$satirlar) throw new IsHatasi($dahil !== null ? 'Güncellenecek ürün seçilmedi.' : 'Değişecek ürün bulunamadı.');
            foreach ($satirlar as $s) {
                $set = []; $par = [];
                if ($s['alis_yeni'] !== null && $s['alis_yeni'] !== $s['alis_eski']) { $set[] = 'alis_fiyati = ?'; $par[] = $s['alis_yeni']; }
                if ($s['satis_yeni'] !== null && $s['satis_yeni'] !== $s['satis_eski']) { $set[] = 'satis_fiyati = ?'; $par[] = $s['satis_yeni']; }
                if (!$set) continue;
                $par[] = $s['id'];
                Db::run('UPDATE urunler SET ' . implode(', ', $set) . ' WHERE id = ?', $par);
                Db::run('INSERT INTO urun_fiyat_gecmisi (urun_id, alis_eski, alis_yeni, satis_eski, satis_yeni, kullanici_adi) VALUES (?,?,?,?,?,?)',
                    [$s['id'], $s['alis_eski'], $s['alis_yeni'] ?? $s['alis_eski'], $s['satis_eski'], $s['satis_yeni'] ?? $s['satis_eski'], $kul['kullanici_adi'] ?? null]);
            }
            $yuzde = ($bp > 0 ? '+' : '') . str_replace('.', ',', rtrim(rtrim(number_format($bp / 100, 2, '.', ''), '0'), '.'));
            Audit::log('degistir', 'urunler', 'toplu:' . substr($anahtar, 0, 16), null, ['kategori' => $kategori ?: 'tümü', 'hedef' => $hedef, 'yuzde' => $yuzde, 'urun_sayisi' => count($satirlar)], 'Toplu fiyat güncelleme: %' . $yuzde . ' (' . count($satirlar) . ' ürün)', $kul);
            $pdo->commit();
            return count($satirlar);
        } catch (\Throwable $e) { if ($pdo->inTransaction()) $pdo->rollBack(); throw $e; }
    }
}
