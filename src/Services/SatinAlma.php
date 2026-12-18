<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\{Audit, Db};

/**
 * Satın alma siparişi: tedarikçiye çok kalemli sipariş, bekleyen mal kabul ve siparişe karşı (kısmi) mal kabul.
 * Sipariş vermek stok ya da cari hareketi yazmaz; yalnızca mal kabulde stoğa 'alis' hareketi girer ve tedarikçi hesabına
 * (KDV dahil) alacak yazılır. Tedarikçi hesabında alacak > borç "biz tedarikçiye borçluyuz" demektir (bkz. Alis).
 */
final class SatinAlma
{
    private static function anahtar(string $a): void
    {
        if (!preg_match('/^[0-9a-f]{32}$/', $a)) throw new IsHatasi('İşlem anahtarı geçersiz. Sayfayı yenileyip tekrar deneyin.');
    }

    private static function tarih(string $t, bool $gelecekOlabilir = false): void
    {
        $d = \DateTimeImmutable::createFromFormat('!Y-m-d', $t);
        if ($d === false || $d->format('Y-m-d') !== $t) throw new IsHatasi('Tarih geçersiz.');
        if (!$gelecekOlabilir && $t > date('Y-m-d')) throw new IsHatasi('Tarih geçersiz (gelecek tarih olamaz).');
    }

    private static function belgeNo(string $tarih): string
    {
        $yil = (int)substr($tarih, 0, 4);
        Db::run('INSERT INTO belge_sayaclari (tur, yil, son_no) VALUES (?,?,0) ON DUPLICATE KEY UPDATE son_no = son_no', ['satinalma', $yil]);
        Db::value('SELECT son_no FROM belge_sayaclari WHERE tur = ? AND yil = ? FOR UPDATE', ['satinalma', $yil]);
        Db::run('UPDATE belge_sayaclari SET son_no = son_no + 1 WHERE tur = ? AND yil = ?', ['satinalma', $yil]);
        $no = (int)Db::value('SELECT son_no FROM belge_sayaclari WHERE tur = ? AND yil = ?', ['satinalma', $yil]);
        return sprintf('SAS-%d-%06d', $yil, $no);
    }

    private static function islem(callable $f): mixed
    {
        $pdo = Db::pdo();
        $pdo->beginTransaction();
        try { $r = $f(); $pdo->commit(); return $r; }
        catch (\Throwable $e) { if ($pdo->inTransaction()) $pdo->rollBack(); throw $e; }
    }

    /**
     * @param array<int,array{urun_id:int, miktar:int, fiyat4:int}> $satirlar miktar milli (temel birim ×1000), fiyat KDV hariç ×10000
     * @return array{id:int, belge_no:string}
     */
    public static function olustur(int $tedarikciId, int $depoId, string $tarih, ?string $beklenen, ?string $aciklama, array $satirlar, string $anahtar, array $kul): array
    {
        self::anahtar($anahtar); self::tarih($tarih);
        if ($beklenen !== null && $beklenen !== '') {
            self::tarih($beklenen, true);
            if ($beklenen < $tarih) throw new IsHatasi('Beklenen teslim tarihi sipariş tarihinden önce olamaz.');
        } else { $beklenen = null; }
        if (!$satirlar) throw new IsHatasi('En az bir ürün satırı girin.');
        if (count($satirlar) > 100) throw new IsHatasi('Bir siparişte en çok 100 satır olabilir.');
        return self::islem(function () use ($tedarikciId, $depoId, $tarih, $beklenen, $aciklama, $satirlar, $anahtar, $kul) {
            if (Db::value('SELECT id FROM satin_alma_siparisleri WHERE kaynak_key = ?', ['sas:' . $anahtar]) !== null) throw new IsHatasi('Bu sipariş zaten kaydedildi.');
            if (Db::value("SELECT 1 FROM cariler WHERE id = ? AND tip = 'tedarikci' AND durum = 'aktif' FOR UPDATE", [$tedarikciId]) === null) throw new IsHatasi('Tedarikçi bulunamadı veya engelli.');
            if (Db::value('SELECT 1 FROM depolar WHERE id = ?', [$depoId]) === null) throw new IsHatasi('Depo bulunamadı.');
            $no = self::belgeNo($tarih);
            $id = Db::insert('INSERT INTO satin_alma_siparisleri (belge_no, tedarikci_id, depo_id, tarih, beklenen_tarih, durum, aciklama, kaynak_key, olusturan_id) VALUES (?,?,?,?,?,?,?,?,?)',
                [$no, $tedarikciId, $depoId, $tarih, $beklenen, 'acik', $aciklama !== null && trim($aciklama) !== '' ? mb_substr(trim($aciklama), 0, 200) : null, 'sas:' . $anahtar, $kul['id'] ?? null]);
            $sira = 0; $toplam = 0;
            foreach ($satirlar as $s) {
                $u = Db::one('SELECT id, stok_kodu, kdv_orani, aktif FROM urunler WHERE id = ? FOR UPDATE', [(int)$s['urun_id']]);
                if (!$u || !(int)$u['aktif']) throw new IsHatasi('Ürün bulunamadı veya pasif.');
                if ((int)$s['miktar'] <= 0) throw new IsHatasi($u['stok_kodu'] . ': miktar sıfırdan büyük olmalı.');
                if ((int)$s['fiyat4'] < 0) throw new IsHatasi($u['stok_kodu'] . ': fiyat geçersiz.');
                $sira++;
                Db::run('INSERT INTO satin_alma_kalemleri (siparis_id, sira, urun_id, miktar, fiyat, kdv_orani) VALUES (?,?,?,?,?,?)',
                    [$id, $sira, (int)$s['urun_id'], Birim::fmt((int)$s['miktar']), Satis::fiyatDec((int)$s['fiyat4']), (int)$u['kdv_orani']]);
                $toplam += Hesap::belge([['miktar' => (int)$s['miktar'], 'fiyat4' => (int)$s['fiyat4'], 'iskonto_bp' => 0, 'kdv' => (int)$u['kdv_orani']]])['toplam'];
            }
            Audit::log('ekle', 'satin_alma_siparisleri', (string)$id, null, ['belge_no' => $no, 'kalem' => $sira, 'toplam' => Hesap::dec($toplam)], 'Satın alma siparişi verildi: ' . $no, $kul);
            return ['id' => $id, 'belge_no' => $no];
        });
    }

    /**
     * Siparişe karşı mal kabul. $gelen: kalem id => milli miktar (0 ya da eksik kalemler atlanır). Tek işlemdir; biri hatalıysa hiçbiri yazılmaz.
     * Tedarikçi hesabına tüm kalemlerin toplamı (KDV dahil) tek alacak satırı olarak yazılır.
     * @return array{tutar:int, kalem:int, tamam:bool}
     */
    public static function kabul(int $siparisId, int $depoId, array $gelen, string $tarih, ?string $belgeNo, string $anahtar, array $kul): array
    {
        self::anahtar($anahtar); self::tarih($tarih);
        return self::islem(function () use ($siparisId, $depoId, $gelen, $tarih, $belgeNo, $anahtar, $kul) {
            $s = Db::one('SELECT * FROM satin_alma_siparisleri WHERE id = ? FOR UPDATE', [$siparisId]);
            if (!$s) throw new IsHatasi('Sipariş bulunamadı.');
            if (!in_array($s['durum'], ['acik', 'kismi'], true)) throw new IsHatasi('Bu sipariş artık mal kabule açık değil (durum: ' . $s['durum'] . ').');
            if (Db::value('SELECT 1 FROM depolar WHERE id = ?', [$depoId]) === null) throw new IsHatasi('Depo bulunamadı.');
            if (Db::value('SELECT 1 FROM cari_hareketler WHERE kaynak_key = ?', ['sas:' . $anahtar]) !== null) throw new IsHatasi('Bu mal kabul zaten kaydedildi.');
            Db::value("SELECT id FROM cariler WHERE id = ? FOR UPDATE", [$s['tedarikci_id']]);
            $kalemler = [];
            foreach (Db::all('SELECT k.*, u.stok_kodu, u.temel_birim FROM satin_alma_kalemleri k JOIN urunler u ON u.id = k.urun_id WHERE k.siparis_id = ? ORDER BY k.sira FOR UPDATE', [$siparisId]) as $k) $kalemler[(int)$k['id']] = $k;
            $not = 'Mal kabul ' . $s['belge_no'] . ($belgeNo ? ' (' . mb_substr(trim($belgeNo), 0, 40) . ')' : '');
            $toplam = 0; $adet = 0; $satirOzet = [];
            foreach ($gelen as $kid => $milli) {
                $milli = (int)$milli;
                if ($milli === 0) continue;
                if (!isset($kalemler[(int)$kid])) throw new IsHatasi('Kalem bu siparişe ait değil.');
                $k = $kalemler[(int)$kid];
                if ($milli < 0) throw new IsHatasi($k['stok_kodu'] . ': miktar negatif olamaz.');
                $kalan = Birim::fromDecimal((string)$k['miktar']) - Birim::fromDecimal((string)$k['gelen']);
                if ($milli > $kalan) throw new IsHatasi($k['stok_kodu'] . ': gelen miktar kalan miktardan fazla olamaz (kalan ' . Birim::goster($kalan) . ' ' . $k['temel_birim'] . '). Fazla gelen mal için siparişsiz mal kabul kullanın.');
                Db::run('INSERT INTO stok_hareketleri (urun_id, depo_id, tarih, tur, miktar, aciklama, kaynak_key) VALUES (?,?,?,?,?,?,?)',
                    [$k['urun_id'], $depoId, $tarih, 'alis', Birim::fmt($milli), $not, 'sas:' . $anahtar . ':' . $kid]);
                Db::run('UPDATE satin_alma_kalemleri SET gelen = gelen + ? WHERE id = ?', [Birim::fmt($milli), $kid]);
                $toplam += Hesap::belge([['miktar' => $milli, 'fiyat4' => Hesap::fiyatDb((string)$k['fiyat']), 'iskonto_bp' => 0, 'kdv' => (int)$k['kdv_orani']]])['toplam'];
                $adet++; $satirOzet[] = $k['stok_kodu'] . ' ' . Birim::goster($milli);
            }
            if ($adet === 0) throw new IsHatasi('Gelen miktar girilmedi. En az bir kaleme miktar yazın.');
            if ($toplam > 0) {
                Db::run('INSERT INTO cari_hareketler (cari_id, tarih, tur, borc, alacak, aciklama, kaynak_key) VALUES (?,?,?,0,?,?,?)',
                    [$s['tedarikci_id'], $tarih, 'fatura', Hesap::dec($toplam), $not . ': ' . mb_substr(implode(', ', $satirOzet), 0, 120), 'sas:' . $anahtar]);
            }
            $acik = (int)Db::value('SELECT COUNT(*) FROM satin_alma_kalemleri WHERE siparis_id = ? AND gelen < miktar', [$siparisId]);
            $durum = $acik === 0 ? 'tamamlandi' : 'kismi';
            Db::run('UPDATE satin_alma_siparisleri SET durum = ? WHERE id = ?', [$durum, $siparisId]);
            Audit::log('degistir', 'satin_alma_siparisleri', (string)$siparisId, ['durum' => $s['durum']], ['durum' => $durum, 'tutar' => Hesap::dec($toplam)], 'Mal kabul: ' . $s['belge_no'], $kul);
            return ['tutar' => $toplam, 'kalem' => $adet, 'tamam' => $acik === 0];
        });
    }

    /** Hiç mal gelmemiş siparişi iptal eder. Kısmen teslim alınmış siparişin kalanı için "kalanı kapat" kullanılır. */
    public static function iptal(int $siparisId, array $kul): void
    {
        self::islem(function () use ($siparisId, $kul) {
            $s = Db::one('SELECT * FROM satin_alma_siparisleri WHERE id = ? FOR UPDATE', [$siparisId]);
            if (!$s) throw new IsHatasi('Sipariş bulunamadı.');
            if ($s['durum'] !== 'acik') throw new IsHatasi('Yalnızca hiç mal gelmemiş açık sipariş iptal edilebilir. Kısmen gelmiş siparişin kalanı için "Kalanı kapat" kullanın.');
            Db::run("UPDATE satin_alma_siparisleri SET durum = 'iptal' WHERE id = ?", [$siparisId]);
            Audit::log('degistir', 'satin_alma_siparisleri', (string)$siparisId, ['durum' => 'acik'], ['durum' => 'iptal'], 'Satın alma siparişi iptal: ' . $s['belge_no'], $kul);
        });
    }

    /** Kısmen gelmiş siparişin gelmeyen kalanından vazgeçer; sipariş kapanır (tamamlandı). Sipariş miktarları, stok ve cari değişmez. */
    public static function kalaniKapat(int $siparisId, array $kul): void
    {
        self::islem(function () use ($siparisId, $kul) {
            $s = Db::one('SELECT * FROM satin_alma_siparisleri WHERE id = ? FOR UPDATE', [$siparisId]);
            if (!$s) throw new IsHatasi('Sipariş bulunamadı.');
            if ($s['durum'] !== 'kismi') throw new IsHatasi('Yalnızca kısmen teslim alınmış sipariş kapatılabilir.');
            Db::run("UPDATE satin_alma_siparisleri SET durum = 'tamamlandi' WHERE id = ?", [$siparisId]);
            Audit::log('degistir', 'satin_alma_siparisleri', (string)$siparisId, ['durum' => 'kismi'], ['durum' => 'tamamlandi'], 'Siparişin kalanı kapatıldı: ' . $s['belge_no'], $kul);
        });
    }

    /** Kalem başına bekleyen (kalan) miktar. */
    public static function kalan(array $kalem): int
    {
        return Birim::fromDecimal((string)$kalem['miktar']) - Birim::fromDecimal((string)$kalem['gelen']);
    }
}
