<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Audit;

/**
 * Ürün görseli: veritabanı değişikliği gerektirmez; görsel public/uploads/urun/<urun_id>.jpg olarak durur.
 * Yüklenen dosya GD ile baştan JPEG'e çevrilir (en çok 640 px) — içindeki her türlü ek veri/betik atılır.
 */
final class UrunGorsel
{
    public const MAKS_BAYT = 2_000_000;
    public const MAKS_KENAR = 640;

    /** Web kökü: yerelde depo/public; canlıda uygulama htdocs/app altındadır ve public/ içeriği htdocs köküne konur (htdocs/uploads/urun). */
    private static function klasor(): string
    {
        $kok = dirname(__DIR__, 2);
        return (is_dir($kok . '/public') ? $kok . '/public' : dirname($kok)) . '/uploads/urun';
    }

    public static function yol(int $urunId): string { return self::klasor() . '/' . $urunId . '.jpg'; }

    public static function var(int $urunId): bool { return is_file(self::yol($urunId)); }

    /** Sayfada kullanılacak adres (önbellek için değişiklik zamanı eklenir) veya null. */
    public static function adres(int $urunId): ?string
    {
        $y = self::yol($urunId);
        return is_file($y) ? url('/uploads/urun/' . $urunId . '.jpg') . '?v=' . filemtime($y) : null;
    }

    public static function kaydet(int $urunId, string $geciciDosya, array $kul): void
    {
        if (!function_exists('imagecreatefromstring')) throw new IsHatasi('Sunucuda görsel işleme (GD) kapalı; görsel yüklenemiyor.');
        if (!is_file($geciciDosya)) throw new IsHatasi('Dosya alınamadı.');
        clearstatcache(true, $geciciDosya);
        $boyut = (int)filesize($geciciDosya);
        if ($boyut <= 0) throw new IsHatasi('Dosya boş.');
        if ($boyut > self::MAKS_BAYT) throw new IsHatasi('Görsel en çok 2 MB olabilir.');
        $bilgi = @getimagesize($geciciDosya);
        if (!$bilgi || !in_array($bilgi[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_GIF, IMAGETYPE_WEBP], true)) throw new IsHatasi('Yalnızca JPG, PNG, GIF veya WEBP görsel yüklenebilir.');
        if ($bilgi[0] * $bilgi[1] > 40_000_000) throw new IsHatasi('Görselin çözünürlüğü çok yüksek.');
        $im = @imagecreatefromstring((string)file_get_contents($geciciDosya));
        if (!$im) throw new IsHatasi('Görsel okunamadı; dosya bozuk olabilir.');
        $w = imagesx($im); $h = imagesy($im);
        $oran = min(1.0, self::MAKS_KENAR / max($w, $h));
        $nw = max(1, (int)round($w * $oran)); $nh = max(1, (int)round($h * $oran));
        $hedef = imagecreatetruecolor($nw, $nh);
        imagefill($hedef, 0, 0, (int)imagecolorallocate($hedef, 255, 255, 255));   // saydam alanlar beyaz olsun
        imagecopyresampled($hedef, $im, 0, 0, 0, 0, $nw, $nh, $w, $h);
        $k = self::klasor();
        if (!is_dir($k) && !@mkdir($k, 0755, true)) throw new IsHatasi('Görsel klasörü oluşturulamadı.');
        $gecici = $k . '/.' . $urunId . '.tmp';
        if (!@imagejpeg($hedef, $gecici, 82) || !@rename($gecici, self::yol($urunId))) { @unlink($gecici); throw new IsHatasi('Görsel kaydedilemedi (klasör yazılabilir mi?).'); }
        Audit::log('degistir', 'urunler', (string)$urunId, null, ['gorsel' => 'yüklendi'], 'Ürün görseli yüklendi', $kul);
    }

    public static function sil(int $urunId, array $kul): void
    {
        if (self::var($urunId)) { @unlink(self::yol($urunId)); Audit::log('degistir', 'urunler', (string)$urunId, null, ['gorsel' => 'silindi'], 'Ürün görseli silindi', $kul); }
    }
}
