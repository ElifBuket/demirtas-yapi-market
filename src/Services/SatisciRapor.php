<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\{Audit, Db};

/** Satışçı performans özeti ve müşteri toplu devri (yalnızca patron). */
final class SatisciRapor
{
    /** @return array<int,array<string,mixed>> Her satışçı için müşteri, sipariş, fatura (TL, iptaller hariç) ve tahsilat özeti. */
    public static function performans(string $bas, string $bit): array
    {
        $out = [];
        foreach (Db::all('SELECT id, ad FROM satiscilar ORDER BY ad') as $s) {
            $id = (int)$s['id'];
            $out[] = [
                'id' => $id, 'ad' => $s['ad'],
                'musteri' => (int)Db::value("SELECT COUNT(*) FROM cariler WHERE satisci_id = ? AND tip = 'musteri'", [$id]),
                'siparis_adet' => (int)Db::value("SELECT COUNT(*) FROM siparisler o JOIN cariler c ON c.id = o.cari_id WHERE c.satisci_id = ? AND o.durum <> 'iptal' AND o.tarih BETWEEN ? AND ?", [$id, $bas, $bit]),
                'siparis_tutar' => Hesap::kurus((string)Db::value("SELECT COALESCE(SUM(o.toplam),0) FROM siparisler o JOIN cariler c ON c.id = o.cari_id WHERE c.satisci_id = ? AND o.durum <> 'iptal' AND o.tarih BETWEEN ? AND ?", [$id, $bas, $bit])),
                'fatura_tutar' => Hesap::kurus((string)Db::value("SELECT COALESCE(SUM(f.toplam),0) FROM faturalar f JOIN cariler c ON c.id = f.cari_id WHERE c.satisci_id = ? AND f.para_birimi = 'TRY' AND f.tarih BETWEEN ? AND ? AND NOT EXISTS (SELECT 1 FROM fatura_iptal i WHERE i.fatura_id = f.id)", [$id, $bas, $bit])),
                'tahsilat_tutar' => Hesap::kurus((string)Db::value("SELECT COALESCE(SUM(t.tutar),0) FROM tahsilatlar t JOIN cariler c ON c.id = t.cari_id WHERE c.satisci_id = ? AND t.durum <> 'karsiliksiz' AND t.tarih BETWEEN ? AND ?", [$id, $bas, $bit])),
                'acik_bakiye' => Hesap::kurus((string)Db::value("SELECT COALESCE(SUM(h.borc - h.alacak),0) FROM cari_hareketler h JOIN cariler c ON c.id = h.cari_id WHERE c.satisci_id = ? AND c.tip = 'musteri'", [$id])),
            ];
        }
        return $out;
    }

    /**
     * Bir satışçının tüm cari kartlarını başka bir satışçıya aktarır. $kaynak 0 = satışçısı atanmamış cariler.
     * Yalnızca satışçı kartı değişir; bakiye, sipariş ve fatura aynı kalır. @return int aktarılan cari sayısı
     */
    public static function devir(int $kaynak, int $hedef, array $kul): int
    {
        if ($kaynak === $hedef) throw new IsHatasi('Kaynak ve hedef satışçı aynı olamaz.');
        if ($hedef <= 0 || Db::value('SELECT 1 FROM satiscilar WHERE id = ?', [$hedef]) === null) throw new IsHatasi('Hedef satışçı bulunamadı.');
        if ($kaynak > 0 && Db::value('SELECT 1 FROM satiscilar WHERE id = ?', [$kaynak]) === null) throw new IsHatasi('Kaynak satışçı bulunamadı.');
        $pdo = Db::pdo();
        $pdo->beginTransaction();
        try {
            $n = $kaynak > 0
                ? Db::run('UPDATE cariler SET satisci_id = ? WHERE satisci_id = ?', [$hedef, $kaynak])
                : Db::run('UPDATE cariler SET satisci_id = ? WHERE satisci_id IS NULL', [$hedef]);
            if ($n === 0) throw new IsHatasi('Aktarılacak cari bulunamadı.');
            Audit::log('degistir', 'cariler', null, ['satisci_id' => $kaynak ?: null], ['satisci_id' => $hedef, 'adet' => $n], "Müşteri toplu devri: $n cari", $kul);
            $pdo->commit();
            return $n;
        } catch (\Throwable $e) { if ($pdo->inTransaction()) $pdo->rollBack(); throw $e; }
    }
}
