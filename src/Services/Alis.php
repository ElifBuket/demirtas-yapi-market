<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\{Audit, Db};

/**
 * Satın alma tarafı: mal kabul (stok girişi) ve tedarikçi ödemesi.
 * Tedarikçi hesabında alacak > borç demek "biz tedarikçiye borçluyuz" demektir (Rapor::ozet bu işarete göre toplar).
 */
final class Alis
{
    /**
     * Malı depoya alır (stoğa 'alis' hareketi). Tedarikçi ve birim fiyat verilirse tutar (KDV dahil) tedarikçi hesabına alacak yazılır.
     * @return array{hareket_id:int, tutar:int}
     */
    public static function malKabul(int $urunId, int $depoId, int $milliTemel, ?int $tedarikciId, ?int $fiyat4, string $tarih, string $anahtar, ?string $belgeNo, array $kul): array
    {
        if (!preg_match('/^[0-9a-f]{32}$/', $anahtar)) throw new IsHatasi('İşlem anahtarı geçersiz. Sayfayı yenileyip tekrar deneyin.');
        if ($milliTemel <= 0) throw new IsHatasi('Miktar sıfırdan büyük olmalı.');
        $d = \DateTimeImmutable::createFromFormat('!Y-m-d', $tarih);
        if ($d === false || $d->format('Y-m-d') !== $tarih || $tarih > date('Y-m-d')) throw new IsHatasi('Tarih geçersiz (gelecek tarih olamaz).');
        if ($fiyat4 !== null && $tedarikciId === null) throw new IsHatasi('Fiyat girildiyse tedarikçi de seçilmelidir.');
        $pdo = Db::pdo();
        $pdo->beginTransaction();
        try {
            $u = Db::one('SELECT id, stok_kodu, ad, temel_birim, kdv_orani, aktif FROM urunler WHERE id = ? FOR UPDATE', [$urunId]);
            if (!$u || !(int)$u['aktif']) throw new IsHatasi('Ürün bulunamadı veya pasif.');
            if (Db::value('SELECT 1 FROM depolar WHERE id = ?', [$depoId]) === null) throw new IsHatasi('Depo bulunamadı.');
            if (Db::value('SELECT 1 FROM stok_hareketleri WHERE kaynak_key = ?', ['alis:' . $anahtar]) !== null) throw new IsHatasi('Bu mal kabul zaten kaydedildi.');
            $tutar = 0;
            if ($tedarikciId !== null) {
                if (Db::value("SELECT 1 FROM cariler WHERE id = ? AND tip = 'tedarikci' FOR UPDATE", [$tedarikciId]) === null) throw new IsHatasi('Tedarikçi bulunamadı.');
            }
            $not = 'Mal kabul' . ($belgeNo ? ' (' . mb_substr(trim($belgeNo), 0, 40) . ')' : '');
            $hid = Db::insert('INSERT INTO stok_hareketleri (urun_id, depo_id, tarih, tur, miktar, aciklama, kaynak_key) VALUES (?,?,?,?,?,?,?)',
                [$urunId, $depoId, $tarih, 'alis', Birim::fmt($milliTemel), $not, 'alis:' . $anahtar]);
            if ($tedarikciId !== null && $fiyat4 !== null) {
                $b = Hesap::belge([['miktar' => $milliTemel, 'fiyat4' => $fiyat4, 'iskonto_bp' => 0, 'kdv' => (int)$u['kdv_orani']]]);
                $tutar = $b['toplam'];
                Db::run('INSERT INTO cari_hareketler (cari_id, tarih, tur, borc, alacak, aciklama, kaynak_key) VALUES (?,?,?,0,?,?,?)',
                    [$tedarikciId, $tarih, 'fatura', Hesap::dec($tutar), $not . ': ' . $u['stok_kodu'] . ' ' . Birim::goster($milliTemel) . ' ' . $u['temel_birim'], 'alis:' . $hid]);
            }
            Audit::log('ekle', 'stok_hareketleri', (string)$hid, null, ['urun' => $u['stok_kodu'], 'miktar' => Birim::fmt($milliTemel), 'tutar' => Hesap::dec($tutar)], 'Mal kabul: ' . $u['stok_kodu'], $kul);
            $pdo->commit();
            return ['hareket_id' => $hid, 'tutar' => $tutar];
        } catch (\Throwable $e) { if ($pdo->inTransaction()) $pdo->rollBack(); throw $e; }
    }

    /** Tedarikçiye ödeme yapar (tedarikçi hesabına borç yazar). @return int cari_hareketler.id */
    public static function odeme(int $tedarikciId, int $tutarKurus, string $yontem, string $tarih, string $anahtar, ?string $aciklama, array $kul, ?int $hesapId = null): int
    {
        if (!preg_match('/^[0-9a-f]{32}$/', $anahtar)) throw new IsHatasi('İşlem anahtarı geçersiz. Sayfayı yenileyip tekrar deneyin.');
        if ($tutarKurus <= 0) throw new IsHatasi('Tutar sıfırdan büyük olmalı.');
        if (!in_array($yontem, ['nakit', 'havale', 'kredi_karti', 'cek', 'senet'], true)) throw new IsHatasi('Ödeme yöntemi geçersiz.');
        $d = \DateTimeImmutable::createFromFormat('!Y-m-d', $tarih);
        if ($d === false || $d->format('Y-m-d') !== $tarih || $tarih > date('Y-m-d')) throw new IsHatasi('Tarih geçersiz (gelecek tarih olamaz).');
        $pdo = Db::pdo();
        $pdo->beginTransaction();
        try {
            $c = Db::one("SELECT id, kod FROM cariler WHERE id = ? AND tip = 'tedarikci' FOR UPDATE", [$tedarikciId]);
            if (!$c) throw new IsHatasi('Tedarikçi bulunamadı.');
            if (Db::value('SELECT 1 FROM cari_hareketler WHERE kaynak_key = ?', ['odeme:' . $anahtar]) !== null) throw new IsHatasi('Bu ödeme zaten kaydedildi.');
            $id = Db::insert('INSERT INTO cari_hareketler (cari_id, tarih, tur, borc, alacak, aciklama, kaynak_key) VALUES (?,?,?,?,0,?,?)',
                [$tedarikciId, $tarih, 'odeme', Hesap::dec($tutarKurus), 'Ödeme (' . $yontem . ')' . ($aciklama ? ': ' . mb_substr(trim($aciklama), 0, 120) : ''), 'odeme:' . $anahtar]);
            if ($hesapId !== null) Kasa::hareket($hesapId, $tarih, 'odeme', -$tutarKurus, 'Tedarikçi ödemesi ' . $c['kod'] . ' (' . $yontem . ')', 'kasa_odeme:' . $id, null, $id);
            Audit::log('ekle', 'cari_hareketler', (string)$id, null, ['cari' => $c['kod'], 'tutar' => Hesap::dec($tutarKurus), 'yontem' => $yontem], 'Tedarikçi ödemesi', $kul);
            $pdo->commit();
            return $id;
        } catch (\Throwable $e) { if ($pdo->inTransaction()) $pdo->rollBack(); throw $e; }
    }

    /** Tedarikçi ödemelerini (iptal bilgisiyle) listeler, en yeni önce. */
    public static function odemeler(int $tedarikciId, int $limit = 30): array
    {
        return Db::all("SELECT h.id, h.tarih, h.borc AS tutar, h.aciklama, x.tarih AS iptal_tarih, x.neden AS iptal_neden
                        FROM cari_hareketler h LEFT JOIN odeme_iptal x ON x.hareket_id = h.id
                        WHERE h.cari_id = ? AND h.tur = 'odeme' ORDER BY h.id DESC LIMIT " . max(1, min(200, $limit)), [$tedarikciId]);
    }

    /** Hatalı ödemeyi iptal eder: satır silinmez, tedarikçi hesabına ters kayıt yazılır (borç düşer). */
    public static function odemeIptal(int $hareketId, string $neden, string $tarih, array $kul): void
    {
        $neden = trim($neden);
        if (mb_strlen($neden) < 5 || mb_strlen($neden) > 200) throw new IsHatasi('İptal nedeni yazın (5-200 karakter).');
        $d = \DateTimeImmutable::createFromFormat('!Y-m-d', $tarih);
        if ($d === false || $d->format('Y-m-d') !== $tarih || $tarih > date('Y-m-d')) throw new IsHatasi('Tarih geçersiz.');
        $pdo = Db::pdo();
        $pdo->beginTransaction();
        try {
            $h = Db::one("SELECT h.id, h.cari_id, h.borc, h.tarih, c.kod FROM cari_hareketler h JOIN cariler c ON c.id = h.cari_id WHERE h.id = ? AND h.tur = 'odeme' AND c.tip = 'tedarikci' FOR UPDATE", [$hareketId]);
            if (!$h) throw new IsHatasi('Ödeme bulunamadı.');
            if (Db::value('SELECT 1 FROM odeme_iptal WHERE hareket_id = ?', [$hareketId]) !== null) throw new IsHatasi('Bu ödeme zaten iptal edilmiş.');
            if ($tarih < $h['tarih']) throw new IsHatasi('İptal tarihi ödeme tarihinden önce olamaz.');
            Db::run('INSERT INTO odeme_iptal (hareket_id, tarih, neden, kullanici_id) VALUES (?,?,?,?)', [$hareketId, $tarih, $neden, $kul['id'] ?? null]);
            Db::run("INSERT INTO cari_hareketler (cari_id, tarih, tur, borc, alacak, aciklama, kaynak_key) VALUES (?,?,'duzeltme',0,?,?,?)",
                [$h['cari_id'], $tarih, $h['borc'], 'Ödeme iptali: ' . mb_substr($neden, 0, 100), 'odeme_iptal:' . $hareketId]);
            $kh = Db::one('SELECT hesap_id, tutar FROM kasa_hareketleri WHERE cari_hareket_id = ? AND tur = ? FOR UPDATE', [$hareketId, 'odeme']);
            if ($kh) Kasa::hareket((int)$kh['hesap_id'], $tarih, 'duzeltme', -Hesap::kurus((string)$kh['tutar']), 'Ödeme iptali (ters kayıt)', 'kasa_odeme_iptal:' . $hareketId, null, $hareketId);
            Audit::log('degistir', 'cari_hareketler', (string)$hareketId, ['durum' => 'gecerli'], ['durum' => 'iptal', 'neden' => $neden], 'Tedarikçi ödemesi iptal edildi: ' . $h['kod'] . ' ' . Hesap::dec((int)Hesap::kurus((string)$h['borc'])), $kul);
            $pdo->commit();
        } catch (\Throwable $e) { if ($pdo->inTransaction()) $pdo->rollBack(); throw $e; }
    }
}
