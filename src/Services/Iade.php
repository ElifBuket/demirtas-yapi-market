<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\{Audit, Db};

/**
 * Satış iadesi (alacak dekontu): kesilmiş faturadan kısmi ya da tam iade.
 * Stoğa 'iade' hareketi girer, müşteri carisine alacak (iade) yazılır, faturanın kalan borcu düşer.
 * Faturaya ödeme/avans mahsup edilmişse ve iade sonrası ödenen tutar fatura net tutarını aşarsa, fazlası NEGATİF dağıtım satırıyla
 * serbest bırakılır; tutar müşterinin avansına döner (ve açık diğer faturalara otomatik mahsup edilir).
 */
final class Iade
{
    /** Faturanın kalem bazında iade edilebilir kalan miktarları: [fatura_kalem_id => milli]. */
    public static function kalanlar(int $faturaId): array
    {
        $out = [];
        foreach (Db::all('SELECT k.id, k.miktar, COALESCE((SELECT SUM(i.miktar) FROM satis_iade_kalemleri i WHERE i.fatura_kalem_id = k.id), 0) AS iade FROM fatura_kalemleri k WHERE k.fatura_id = ?', [$faturaId]) as $r) {
            $out[(int)$r['id']] = Birim::fromDecimal((string)$r['miktar']) - Birim::fromDecimal((string)$r['iade']);
        }
        return $out;
    }

    /**
     * @param array<int,int> $miktarlar fatura_kalem_id => iade edilen miktar (milli, temel birim)
     * @return array{id:int, belge_no:string, toplam:int, avansa_donen:int}
     */
    public static function olustur(int $faturaId, int $depoId, array $miktarlar, string $neden, string $tarih, string $anahtar, array $kul): array
    {
        if (!preg_match('/^[0-9a-f]{32}$/', $anahtar)) throw new IsHatasi('İşlem anahtarı geçersiz. Sayfayı yenileyip tekrar deneyin.');
        $d = \DateTimeImmutable::createFromFormat('!Y-m-d', $tarih);
        if ($d === false || $d->format('Y-m-d') !== $tarih) throw new IsHatasi('Tarih geçersiz.');
        $neden = trim($neden);
        if (mb_strlen($neden) < 5 || mb_strlen($neden) > 200) throw new IsHatasi('İade nedeni yazın (5-200 karakter).');
        $miktarlar = array_filter($miktarlar, fn($m) => (int)$m !== 0);
        if (!$miktarlar) throw new IsHatasi('İade edilecek miktar girilmedi.');

        $pdo = Db::pdo();
        $pdo->beginTransaction();
        try {
            $f = Db::one('SELECT * FROM faturalar WHERE id = ? FOR UPDATE', [$faturaId]);
            if (!$f) throw new IsHatasi('Fatura bulunamadı.');
            if (Satis::iptalMi($faturaId)) throw new IsHatasi('İptal edilmiş faturadan iade yapılamaz.');
            if (Db::value('SELECT id FROM satis_iadeleri WHERE kaynak_key = ?', ['iade:' . $anahtar]) !== null) throw new IsHatasi('Bu iade zaten kaydedildi.');
            if ($tarih < $f['tarih']) throw new IsHatasi('İade tarihi fatura tarihinden önce olamaz.');
            if ($tarih > date('Y-m-d')) throw new IsHatasi('Tarih geçersiz (gelecek tarih olamaz).');
            if (Db::value('SELECT 1 FROM depolar WHERE id = ?', [$depoId]) === null) throw new IsHatasi('Depo bulunamadı.');
            Db::value('SELECT id FROM cariler WHERE id = ? FOR UPDATE', [$f['cari_id']]);

            $kalem = []; foreach (Db::all('SELECT k.*, u.stok_kodu, u.temel_birim FROM fatura_kalemleri k JOIN urunler u ON u.id = k.urun_id WHERE k.fatura_id = ? ORDER BY k.sira FOR UPDATE', [$faturaId]) as $k) $kalem[(int)$k['id']] = $k;
            $kalan = self::kalanlar($faturaId);
            $satirlar = []; $gruplar = []; $matrahT = 0;
            foreach ($miktarlar as $kid => $m) {
                $kid = (int)$kid; $m = (int)$m;
                if (!isset($kalem[$kid])) throw new IsHatasi('Kalem bu faturaya ait değil.');
                $k = $kalem[$kid];
                if ($m < 0) throw new IsHatasi($k['stok_kodu'] . ': miktar negatif olamaz.');
                if ($m > $kalan[$kid]) throw new IsHatasi($k['stok_kodu'] . ': iade miktarı iade edilebilir kalan miktardan fazla olamaz (kalan ' . Birim::goster($kalan[$kid]) . ' ' . $k['temel_birim'] . ').');
                $tamMiktar = Birim::fromDecimal((string)$k['miktar']);
                // Satırın iskonto ve genel iskonto sonrası matrahı, iade edilen miktar oranında; son iadede kalan kuruş tamamlanır (toplamlar faturayla birebir kapanır).
                $oncekiMatrah = Hesap::kurus((string)Db::value('SELECT COALESCE(SUM(matrah),0) FROM satis_iade_kalemleri WHERE fatura_kalem_id = ?', [$kid]));
                $satirMatrah = Hesap::kurus((string)$k['matrah']);
                $tam = ($m === $kalan[$kid]);
                $mat = $tam ? $satirMatrah - $oncekiMatrah : Hesap::bolRound($satirMatrah * $m, $tamMiktar);
                $satirlar[] = ['kid' => $kid, 'urun_id' => (int)$k['urun_id'], 'miktar' => $m, 'matrah' => $mat, 'kdv' => (int)$k['kdv_orani'], 'kod' => $k['stok_kodu']];
                $gruplar[(int)$k['kdv_orani']] = ($gruplar[(int)$k['kdv_orani']] ?? 0) + $mat;
                $matrahT += $mat;
            }
            $kdvT = 0; foreach ($gruplar as $oran => $g) $kdvT += Hesap::bolRound($g * $oran, 100);
            $toplam = $matrahT + $kdvT;
            // Tüm kalemler iade edilmişse toplam faturayla birebir eşitlenir (grup yuvarlama farkı kapanır).
            $oncekiToplam = Hesap::kurus((string)Db::value('SELECT COALESCE(SUM(toplam),0) FROM satis_iadeleri WHERE fatura_id = ?', [$faturaId]));
            $hepsi = true; foreach ($kalan as $kid => $k) { if ($k - (int)($miktarlar[$kid] ?? 0) !== 0) { $hepsi = false; break; } }
            if ($hepsi) { $toplam = Hesap::kurus((string)$f['toplam']) - $oncekiToplam; $kdvT = $toplam - $matrahT; }
            if ($toplam <= 0) throw new IsHatasi('İade tutarı sıfırdan büyük olmalı.');
            if ($oncekiToplam + $toplam > Hesap::kurus((string)$f['toplam'])) throw new IsHatasi('Toplam iade fatura tutarını aşamaz.');

            $no = Satis::belgeNo('iade', 'IAD', $tarih);
            $iid = Db::insert('INSERT INTO satis_iadeleri (belge_no, fatura_id, cari_id, depo_id, tarih, neden, matrah, kdv, toplam, kaynak_key, olusturan_id) VALUES (?,?,?,?,?,?,?,?,?,?,?)',
                [$no, $faturaId, $f['cari_id'], $depoId, $tarih, mb_substr($neden, 0, 200), Hesap::dec($matrahT), Hesap::dec($kdvT), Hesap::dec($toplam), 'iade:' . $anahtar, $kul['id'] ?? null]);
            foreach ($satirlar as $s) {
                Db::run('INSERT INTO satis_iade_kalemleri (iade_id, fatura_kalem_id, urun_id, miktar, matrah, kdv_orani) VALUES (?,?,?,?,?,?)', [$iid, $s['kid'], $s['urun_id'], Birim::fmt($s['miktar']), Hesap::dec($s['matrah']), $s['kdv']]);
                Db::run('INSERT INTO stok_hareketleri (urun_id, depo_id, tarih, tur, miktar, aciklama, kaynak_key) VALUES (?,?,?,?,?,?,?)',
                    [$s['urun_id'], $depoId, $tarih, 'iade', Birim::fmt($s['miktar']), 'Satış iadesi: ' . $no . ' / ' . $f['belge_no'], 'iade:' . $iid . ':' . $s['kid']]);
            }
            Db::run('INSERT INTO cari_hareketler (cari_id, tarih, tur, borc, alacak, aciklama, kaynak_key) VALUES (?,?,?,0,?,?,?)',
                [$f['cari_id'], $tarih, 'iade', Hesap::dec($toplam), 'Satış iadesi ' . $no . ' (' . $f['belge_no'] . '): ' . mb_substr($neden, 0, 80), 'iade:' . $iid]);

            // Ödenen tutar artık net fatura tutarını aşıyorsa fazlayı serbest bırak (en son mahsup edilen tahsilattan başlayarak).
            $net = Hesap::kurus((string)$f['toplam']) - $oncekiToplam - $toplam;
            $odenen = Hesap::kurus((string)Db::value('SELECT COALESCE(SUM(tutar),0) FROM tahsilat_dagitim WHERE fatura_id = ?', [$faturaId]));
            $serbest = max(0, $odenen - $net);
            $kalanSerbest = $serbest;
            if ($serbest > 0) {
                foreach (Db::all('SELECT tahsilat_id, SUM(tutar) AS t FROM tahsilat_dagitim WHERE fatura_id = ? GROUP BY tahsilat_id HAVING SUM(tutar) > 0 ORDER BY MAX(id) DESC', [$faturaId]) as $r) {
                    if ($kalanSerbest <= 0) break;
                    $x = min($kalanSerbest, Hesap::kurus((string)$r['t']));
                    Db::run('INSERT INTO tahsilat_dagitim (tahsilat_id, fatura_id, tutar) VALUES (?,?,?)', [$r['tahsilat_id'], $faturaId, '-' . Hesap::dec($x)]);
                    $kalanSerbest -= $x;
                }
                Satis::avansMahsup((int)$f['cari_id'], $kul);
            }
            Audit::log('ekle', 'satis_iadeleri', (string)$iid, null, ['belge_no' => $no, 'fatura' => $f['belge_no'], 'toplam' => Hesap::dec($toplam), 'avansa_donen' => Hesap::dec($serbest)], 'Satış iadesi: ' . $no, $kul);
            $pdo->commit();
            return ['id' => $iid, 'belge_no' => $no, 'toplam' => $toplam, 'avansa_donen' => $serbest];
        } catch (\Throwable $e) { if ($pdo->inTransaction()) $pdo->rollBack(); throw $e; }
    }
}
