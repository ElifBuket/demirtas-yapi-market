<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\{Auth, Db, Http, HttpException, View};
use App\Services\{Hesap, IsHatasi, Kasa};

final class KasaController
{
    private static function tarihOku(string $s): ?string
    {
        $d = \DateTimeImmutable::createFromFormat('!Y-m-d', $s);
        return ($d !== false && $d->format('Y-m-d') === $s) ? $s : null;
    }

    public static function index(): void
    {
        $h = Kasa::hesaplar();
        $toplam = 0; foreach ($h as $x) if ((int)$x['aktif'] === 1) $toplam += Hesap::kurus((string)$x['bakiye']);
        View::render('kasa/liste', ['baslik' => 'Kasa ve banka', 'hesaplar' => $h, 'toplam' => $toplam]);
    }

    public static function hesap(): void
    {
        $h = Db::one('SELECT id, ad, tur, aktif FROM kasa_hesaplari WHERE id = ?', [(int)($_GET['id'] ?? 0)]);
        if (!$h) throw new HttpException(404);
        $bit = self::tarihOku((string)($_GET['bit'] ?? '')) ?? date('Y-m-d');
        $bas = self::tarihOku((string)($_GET['bas'] ?? '')) ?? date('Y-m-d', strtotime($bit . ' -90 days'));
        if ($bas > $bit) [$bas, $bit] = [$bit, $bas];
        $e = Kasa::ekstre((int)$h['id'], $bas, $bit);
        if (($_GET['bicim'] ?? '') === 'csv') {
            $csv = (function () use ($e) {
                yield ['', '', 'Açılış bakiyesi', '', Hesap::goster($e['acilis']), ''];
                foreach ($e['satirlar'] as $s) yield [date('d.m.Y', strtotime($s['tarih'])), $s['tur'], $s['aciklama'], Hesap::goster($s['kurus']), Hesap::goster($s['bakiye']), ''];
                yield ['', '', 'Kapanış bakiyesi', '', Hesap::goster($e['kapanis']), ''];
            })();
            \App\Core\Csv::gonder('kasa-' . $h['id'] . '-' . $bas . '_' . $bit . '.csv', ['Tarih', 'Tür', 'Açıklama', 'Tutar (TL)', 'Bakiye (TL)', ''], $csv);
            return;
        }
        View::render('kasa/hesap', ['baslik' => $h['ad'], 'h' => $h, 'e' => $e, 'bas' => $bas, 'bit' => $bit]);
    }

    public static function yeniForm(): void { self::yeniCiz(); }

    private static function yeniCiz(?string $hata = null, array $deger = []): void
    {
        View::render('kasa/yeni', ['baslik' => 'Yeni kasa / banka hesabı', 'hata' => $hata, 'deger' => $deger], $hata ? 422 : 200);
    }

    public static function yeni(): void
    {
        $d = ['ad' => trim((string)($_POST['ad'] ?? '')), 'tur' => (string)($_POST['tur'] ?? ''), 'acilis' => trim((string)($_POST['acilis'] ?? ''))];
        try {
            $acilis = $d['acilis'] === '' ? 0 : (Hesap::kurusParse($d['acilis']) ?? throw new IsHatasi('Açılış bakiyesi geçersiz. Örnek: 15.000,00'));
            $id = Kasa::hesapAc($d['ad'], $d['tur'], $acilis, date('Y-m-d'), Auth::user());
        } catch (IsHatasi $e) { self::yeniCiz($e->getMessage(), $d); return; }
        flash_koy('basari', 'Hesap açıldı: ' . $d['ad']);
        Http::redirect('/kasa/hesap?id=' . $id);
    }

    public static function virmanForm(): void { self::virmanCiz(); }

    private static function virmanCiz(?string $hata = null, array $deger = []): void
    {
        View::render('kasa/virman', ['baslik' => 'Hesaplar arası virman', 'hata' => $hata, 'deger' => $deger, 'hesaplar' => Kasa::hesaplar(true),
            'anahtar' => $deger['anahtar'] ?? bin2hex(random_bytes(16))], $hata ? 422 : 200);
    }

    public static function virman(): void
    {
        $d = ['kaynak' => (int)($_POST['kaynak'] ?? 0), 'hedef' => (int)($_POST['hedef'] ?? 0), 'tutar' => trim((string)($_POST['tutar'] ?? '')),
            'aciklama' => trim((string)($_POST['aciklama'] ?? '')), 'anahtar' => (string)($_POST['anahtar'] ?? '')];
        try {
            $k = Hesap::kurusParse($d['tutar']) ?? throw new IsHatasi('Tutar geçersiz. Örnek: 5.000,00');
            Kasa::virman($d['kaynak'], $d['hedef'], $k, date('Y-m-d'), $d['anahtar'], $d['aciklama'] ?: null, Auth::user());
        } catch (IsHatasi $e) { self::virmanCiz($e->getMessage(), $d); return; }
        flash_koy('basari', 'Virman kaydedildi: ' . Hesap::goster($k) . ' TL.');
        Http::redirect('/kasa');
    }
}
