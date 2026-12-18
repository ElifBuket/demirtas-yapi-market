<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\{Audit, Db};

/**
 * Tedarikçi faturası: üç yönlü eşleştirme (sipariş – mal kabul – fatura) ve ödeme vadesi takibi.
 * Tedarikçi borcu mal kabulde cariye yazılır; fatura kaydı cariye İKİNCİ KEZ borç yazmaz. Fatura yalnızca
 * (1) kabul edilen mal tutarıyla karşılaştırılır, (2) vade tarihiyle ödeme takibine girer.
 * Ödemeler, vadesi en eski faturadan başlayarak mahsup sayılır (FIFO); iptal edilen ödemeler sayılmaz.
 */
final class TedarikciFatura
{
    /** Fatura ile kabul edilen mal toplamı arasındaki fark bu tutara (kuruş) kadar "eşleşti" sayılır (yuvarlama payı). */
    public const TOLERANS = 100;

    public static function kaydet(int $tedarikciId, ?int $siparisId, string $belgeNo, string $tarih, string $vade, int $matrah, int $kdv, ?string $aciklama, string $anahtar, array $kul): int
    {
        if (!preg_match('/^[0-9a-f]{32}$/', $anahtar)) throw new IsHatasi('İşlem anahtarı geçersiz. Sayfayı yenileyip tekrar deneyin.');
        $belgeNo = trim($belgeNo);
        if ($belgeNo === '' || mb_strlen($belgeNo) > 40) throw new IsHatasi('Fatura numarasını yazın (en çok 40 karakter).');
        $t = \DateTimeImmutable::createFromFormat('!Y-m-d', $tarih); $v = \DateTimeImmutable::createFromFormat('!Y-m-d', $vade);
        if ($t === false || $t->format('Y-m-d') !== $tarih) throw new IsHatasi('Fatura tarihi geçersiz.');
        if ($tarih > date('Y-m-d')) throw new IsHatasi('Fatura tarihi gelecekte olamaz.');
        if ($v === false || $v->format('Y-m-d') !== $vade) throw new IsHatasi('Vade tarihi geçersiz.');
        if ($vade < $tarih) throw new IsHatasi('Vade tarihi fatura tarihinden önce olamaz.');
        if ($vade > $t->modify('+2 years')->format('Y-m-d')) throw new IsHatasi('Vade, fatura tarihinden en çok 2 yıl sonra olabilir.');
        if ($matrah <= 0) throw new IsHatasi('Matrah sıfırdan büyük olmalı.');
        if ($kdv < 0) throw new IsHatasi('KDV negatif olamaz.');
        if ($kdv > $matrah) throw new IsHatasi('KDV tutarı matrahtan büyük olamaz; tutarları kontrol edin.');
        if ($matrah + $kdv > Hesap::BELGE_ENFAZLA) throw new IsHatasi('Fatura tutarı çok büyük (en çok 30.000.000 TL).');
        $aciklama = $aciklama !== null ? mb_substr(trim($aciklama), 0, 200) : null;
        $pdo = Db::pdo();
        $pdo->beginTransaction();
        try {
            $c = Db::one("SELECT id, kod, para_birimi FROM cariler WHERE id = ? AND tip = 'tedarikci' FOR UPDATE", [$tedarikciId]);
            if (!$c) throw new IsHatasi('Tedarikçi bulunamadı.');
            if ($c['para_birimi'] !== 'TRY') throw new IsHatasi('Tedarikçi faturası şimdilik yalnızca TL tedarikçiler için kaydedilir.');
            if ($siparisId !== null) {
                $s = Db::one('SELECT tedarikci_id, durum FROM satin_alma_siparisleri WHERE id = ?', [$siparisId]);
                if (!$s || (int)$s['tedarikci_id'] !== $tedarikciId) throw new IsHatasi('Seçilen sipariş bu tedarikçiye ait değil.');
                if ($s['durum'] === 'iptal') throw new IsHatasi('İptal edilmiş siparişe fatura bağlanamaz.');
            }
            if (Db::value('SELECT 1 FROM tedarikci_faturalari WHERE kaynak_key = ?', ['tfatura:' . $anahtar]) !== null) throw new IsHatasi('Bu fatura zaten kaydedildi.');
            if (Db::value('SELECT 1 FROM tedarikci_faturalari WHERE cari_id = ? AND belge_no = ?', [$tedarikciId, $belgeNo]) !== null) throw new IsHatasi('Bu tedarikçi için ' . $belgeNo . ' numaralı fatura zaten kayıtlı.');
            $id = Db::insert('INSERT INTO tedarikci_faturalari (cari_id, siparis_id, belge_no, tarih, vade_tarihi, matrah, kdv, toplam, aciklama, kaynak_key, olusturan_id) VALUES (?,?,?,?,?,?,?,?,?,?,?)',
                [$tedarikciId, $siparisId, $belgeNo, $tarih, $vade, Hesap::dec($matrah), Hesap::dec($kdv), Hesap::dec($matrah + $kdv), $aciklama ?: null, 'tfatura:' . $anahtar, $kul['id'] ?? null]);
            Audit::log('ekle', 'tedarikci_faturalari', (string)$id, null, ['tedarikci' => $c['kod'], 'belge_no' => $belgeNo, 'toplam' => Hesap::dec($matrah + $kdv), 'vade' => $vade, 'siparis' => $siparisId], 'Tedarikçi faturası kaydedildi: ' . $belgeNo, $kul);
            $pdo->commit();
            return $id;
        } catch (\Throwable $e) { if ($pdo->inTransaction()) $pdo->rollBack(); throw $e; }
    }

    /**
     * Bir siparişin üç yönlü eşleştirmesi (hepsi kuruş).
     * @return array{siparis:int, kabul:int, fatura:int, fark:int, durum:string, faturalar:list<array>} (faturalar[].toplam kuruş)
     * durum: fatura_yok | eslesti | fatura_fazla (faturalanan > kabul edilen mal) | fatura_eksik (faturalanan < kabul edilen mal)
     */
    public static function eslestir(int $siparisId): array
    {
        $siparis = 0; $kabul = 0;
        foreach (Db::all('SELECT miktar, gelen, fiyat, kdv_orani FROM satin_alma_kalemleri WHERE siparis_id = ?', [$siparisId]) as $k) {
            $fiyat4 = Hesap::fiyatDb((string)$k['fiyat']);
            $siparis += Hesap::belge([['miktar' => Birim::fromDecimal((string)$k['miktar']), 'fiyat4' => $fiyat4, 'iskonto_bp' => 0, 'kdv' => (int)$k['kdv_orani']]])['toplam'];
            $g = Birim::fromDecimal((string)$k['gelen']);
            if ($g > 0) $kabul += Hesap::belge([['miktar' => $g, 'fiyat4' => $fiyat4, 'iskonto_bp' => 0, 'kdv' => (int)$k['kdv_orani']]])['toplam'];
        }
        $faturalar = Db::all('SELECT id, belge_no, tarih, vade_tarihi, toplam FROM tedarikci_faturalari WHERE siparis_id = ? ORDER BY tarih, id', [$siparisId]);
        $fatura = 0;
        foreach ($faturalar as &$f) { $f['toplam'] = Hesap::kurus((string)$f['toplam']); $fatura += $f['toplam']; }
        unset($f);
        $fark = $fatura - $kabul;
        $durum = !$faturalar ? 'fatura_yok' : (abs($fark) <= self::TOLERANS ? 'eslesti' : ($fark > 0 ? 'fatura_fazla' : 'fatura_eksik'));
        return ['siparis' => $siparis, 'kabul' => $kabul, 'fatura' => $fatura, 'fark' => $fark, 'durum' => $durum, 'faturalar' => $faturalar];
    }

    public const DURUM_YAZI = [
        'fatura_yok' => 'Fatura bekleniyor',
        'eslesti' => 'Eşleşti',
        'fatura_fazla' => 'Fatura, kabul edilen maldan fazla',
        'fatura_eksik' => 'Fatura, kabul edilen maldan az',
    ];

    /** İptal edilmemiş tüm ödemelerin toplamı (kuruş). */
    public static function netOdeme(int $tedarikciId): int
    {
        return Hesap::kurus((string)Db::value("SELECT COALESCE(SUM(h.borc),0) FROM cari_hareketler h LEFT JOIN odeme_iptal x ON x.hareket_id = h.id WHERE h.cari_id = ? AND h.tur = 'odeme' AND x.hareket_id IS NULL", [$tedarikciId]));
    }

    /**
     * Faturaları listeler; ödemeler vadesi en eski faturadan başlayarak mahsup edilir.
     * @return list<array{id:int, cari_id:int, kod:string, unvan:string, belge_no:string, tarih:string, vade_tarihi:string, toplam:int, odenen:int, kalan:int, siparis_id:?int, siparis_no:?string}>
     */
    public static function liste(?int $tedarikciId = null): array
    {
        $w = $tedarikciId !== null ? 'WHERE f.cari_id = ' . (int)$tedarikciId : '';
        $rows = Db::all("SELECT f.id, f.cari_id, c.kod, c.unvan, f.belge_no, f.tarih, f.vade_tarihi, f.toplam, f.siparis_id, s.belge_no AS siparis_no
                         FROM tedarikci_faturalari f JOIN cariler c ON c.id = f.cari_id LEFT JOIN satin_alma_siparisleri s ON s.id = f.siparis_id $w
                         ORDER BY f.cari_id, f.vade_tarihi, f.id");
        $odeme = []; $out = [];
        foreach ($rows as $r) {
            $cid = (int)$r['cari_id'];
            $odeme[$cid] ??= self::netOdeme($cid);
            $toplam = Hesap::kurus((string)$r['toplam']);
            $x = min($odeme[$cid], $toplam); $odeme[$cid] -= $x;
            $out[] = ['id' => (int)$r['id'], 'cari_id' => $cid, 'kod' => $r['kod'], 'unvan' => $r['unvan'], 'belge_no' => $r['belge_no'], 'tarih' => $r['tarih'], 'vade_tarihi' => $r['vade_tarihi'],
                'toplam' => $toplam, 'odenen' => $x, 'kalan' => $toplam - $x, 'siparis_id' => $r['siparis_id'] !== null ? (int)$r['siparis_id'] : null, 'siparis_no' => $r['siparis_no']];
        }
        usort($out, fn($a, $b) => [$b['id']] <=> [$a['id']]);
        return $out;
    }

    /**
     * Ödeme vadesi özeti: ödenmemiş kalan, vadeye göre gruplanır.
     * @return array{gecmis:int, hafta:int, ay:int, sonra:int, toplam:int, kalemler:list<array>}
     */
    public static function vadeOzeti(string $bugun): array
    {
        $hafta = (new \DateTimeImmutable($bugun))->modify('+7 days')->format('Y-m-d');
        $ay = (new \DateTimeImmutable($bugun))->modify('+30 days')->format('Y-m-d');
        $o = ['gecmis' => 0, 'hafta' => 0, 'ay' => 0, 'sonra' => 0, 'toplam' => 0, 'kalemler' => []];
        foreach (self::liste() as $f) {
            if ($f['kalan'] <= 0) continue;
            $k = $f['vade_tarihi'] < $bugun ? 'gecmis' : ($f['vade_tarihi'] <= $hafta ? 'hafta' : ($f['vade_tarihi'] <= $ay ? 'ay' : 'sonra'));
            $o[$k] += $f['kalan']; $o['toplam'] += $f['kalan']; $o['kalemler'][] = $f + ['grup' => $k];
        }
        usort($o['kalemler'], fn($a, $b) => [$a['vade_tarihi'], $a['id']] <=> [$b['vade_tarihi'], $b['id']]);
        return $o;
    }
}
