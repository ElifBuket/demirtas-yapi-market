<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\{Auth, Db, Http, View};
use App\Services\{Hesap, IsHatasi, TedarikciFatura};

final class TedarikciFaturaController
{
    public static function liste(): void
    {
        $f = TedarikciFatura::liste();
        $acik = 0; foreach ($f as $x) $acik += $x['kalan'];
        View::render('tedarikci_fatura/liste', ['baslik' => 'Tedarikçi faturaları', 'faturalar' => $f, 'acik' => $acik, 'bugun' => date('Y-m-d')]);
    }

    private static function formCiz(?string $hata = null, array $deger = []): void
    {
        View::render('tedarikci_fatura/yeni', [
            'baslik' => 'Tedarikçi faturası gir', 'hata' => $hata, 'deger' => $deger,
            'tedarikciler' => Db::all("SELECT id, kod, unvan FROM cariler WHERE tip = 'tedarikci' AND para_birimi = 'TRY' AND durum = 'aktif' ORDER BY unvan"),
            'siparisler' => Db::all("SELECT s.id, s.belge_no, s.tedarikci_id, s.durum, s.tarih FROM satin_alma_siparisleri s WHERE s.durum <> 'iptal' ORDER BY s.id DESC LIMIT 200"),
            'anahtar' => $deger['anahtar'] ?? bin2hex(random_bytes(16)),
        ], $hata ? 422 : 200);
    }

    public static function yeniForm(): void
    {
        $d = [];
        if (($s = (int)($_GET['siparis'] ?? 0)) > 0 && ($r = Db::one('SELECT id, tedarikci_id FROM satin_alma_siparisleri WHERE id = ?', [$s]))) { $d['siparis'] = (string)$r['id']; $d['tedarikci'] = (string)$r['tedarikci_id']; }
        self::formCiz(null, $d);
    }

    public static function yeni(): void
    {
        $d = ['tedarikci' => (string)($_POST['tedarikci'] ?? ''), 'siparis' => (string)($_POST['siparis'] ?? ''), 'belge_no' => trim((string)($_POST['belge_no'] ?? '')),
            'tarih' => (string)($_POST['tarih'] ?? ''), 'vade' => (string)($_POST['vade'] ?? ''), 'matrah' => trim((string)($_POST['matrah'] ?? '')), 'kdv' => trim((string)($_POST['kdv'] ?? '')),
            'aciklama' => trim((string)($_POST['aciklama'] ?? '')), 'anahtar' => (string)($_POST['anahtar'] ?? '')];
        try {
            $m = Hesap::kurusParse($d['matrah']) ?? throw new IsHatasi('Matrah geçersiz. Örnek: 12.500,00');
            $k = $d['kdv'] === '' ? 0 : (Hesap::kurusParse($d['kdv']) ?? throw new IsHatasi('KDV tutarı geçersiz. Örnek: 2.500,00'));
            $id = TedarikciFatura::kaydet((int)$d['tedarikci'], $d['siparis'] !== '' ? (int)$d['siparis'] : null, $d['belge_no'], $d['tarih'], $d['vade'], $m, $k, $d['aciklama'] ?: null, $d['anahtar'], Auth::user());
        } catch (IsHatasi $e) { self::formCiz($e->getMessage(), $d); return; }
        flash_koy('basari', 'Tedarikçi faturası kaydedildi: ' . $d['belge_no'] . ' (vade ' . date('d.m.Y', strtotime($d['vade'])) . '). Tedarikçi bakiyesi değişmedi; borç mal kabulde zaten yazılmıştı.');
        Http::redirect($d['siparis'] !== '' ? '/satin-alma/goster?id=' . (int)$d['siparis'] : '/tedarikci-faturalari');
    }
}
