<?php
use App\Core\Auth;
use App\Core\Http;
use App\Core\Roles;

$u = Auth::user();
$tema = in_array($_COOKIE['tema'] ?? '', ['sistem', 'koyu'], true) ? $_COOKIE['tema'] : 'acik';
$yol = Http::path();
$ikonlar = [
    '/'            => '<path d="M3 11l9-8 9 8"/><path d="M5 10v10h14V10"/>',
    '/cariler'     => '<circle cx="9" cy="8" r="3.5"/><path d="M2.5 20c0-3.6 2.9-6 6.5-6s6.5 2.4 6.5 6"/><path d="M16 4.6a3.5 3.5 0 010 6.8M18 14.3c2.2.6 3.5 2.6 3.5 5.7"/>',
    '/yonetim'     => '<path d="M4 20V10M10 20V4M16 20v-7M22 20H2"/>',
    '/siparisler'  => '<path d="M6 3h12l2 4v13H4V7z"/><path d="M4 7h16M9 11h6"/>',
    '/iadeler'     => '<path d="M9 14 4 9l5-5"/><path d="M4 9h11a5 5 0 0 1 0 10h-3"/>',
    '/kasa'        => '<rect x="3" y="6" width="18" height="12" rx="2"/><circle cx="12" cy="12" r="2.5"/>',
    '/faturalar'   => '<path d="M6 3h12v18l-3-2-3 2-3-2-3 2z"/><path d="M9 8h6M9 12h6"/>',
    '/tahsilatlar' => '<rect x="3" y="6" width="18" height="12" rx="2"/><circle cx="12" cy="12" r="2.5"/>',
    '/urunler'     => '<path d="M20 7l-8-4-8 4 8 4z"/><path d="M4 7v10l8 4 8-4V7M12 11v10"/>',
    '/satiscilar'  => '<path d="M4 20V10M10 20V4M16 20v-7M22 20H2"/>',
    '/kullanicilar' => '<circle cx="12" cy="8" r="3.5"/><path d="M5 20c0-3.6 3-6 7-6s7 2.4 7 6"/>',
    '/mal-kabul'   => '<path d="M3 7h11v9H3z"/><path d="M14 10h4l3 3v3h-7"/><circle cx="7" cy="18" r="1.6"/><circle cx="17" cy="18" r="1.6"/>',
    '/tedarikci-faturalari' => '<path d="M6 3h9l4 4v14H6z"/><path d="M14 3v5h5M9 13h7M9 17h5"/>',
    '/satin-alma'  => '<path d="M6 6h15l-2 8H8z"/><path d="M6 6L5 3H2"/><circle cx="9" cy="19" r="1.5"/><circle cx="17" cy="19" r="1.5"/>',
    '/stok'        => '<path d="M21 8l-9-5-9 5 9 5z"/><path d="M3 8v8l9 5 9-5V8M12 13v8"/>',
    '/asistan'     => '<path d="M21 12a8 8 0 01-11.6 7.1L4 20l1-4.6A8 8 0 1121 12z"/>',
    '/yardim'      => '<circle cx="12" cy="12" r="9"/><path d="M9.5 9.5a2.5 2.5 0 114 2c-.9.6-1.5 1.1-1.5 2.2M12 17h.01"/>',
    '/denetim'     => '<path d="M12 3l8 3v6c0 4.5-3.2 8-8 9-4.8-1-8-4.5-8-9V6z"/><path d="M9 12l2 2 4-4"/>',
];
$menu = [
    ['/',        'Panel',       'panel.goruntule'],
    ['/cariler', 'Cari hesaplar', 'cari.goruntule'],
    ['/yonetim', 'Yönetim paneli', 'rapor.goruntule'],
    ['/siparisler', 'Siparişler', 'siparis.goruntule'],
    ['/faturalar', 'Faturalar', 'fatura.goruntule'],
    ['/iadeler', 'Satış iadeleri', 'fatura.goruntule'],
    ['/tahsilatlar', 'Tahsilatlar', 'tahsilat.gir'],
    ['/kasa', 'Kasa ve banka', 'tahsilat.gir'],
    ['/urunler', 'Ürünler', 'stok.goruntule'],
    ['/stok',    'Stok',        'stok.goruntule'],
    ['/mal-kabul', 'Mal kabul', 'stok.duzenle'],
    ['/satin-alma', 'Satın alma', 'satinalma.goruntule'],
    ['/tedarikci-faturalari', 'Tedarikçi faturaları', 'satinalma.goruntule'],
    ['/asistan', 'Asistan', 'asistan.kullan'],
    ['/satiscilar', 'Satışçılar', 'kullanici.yonet'],
    ['/kullanicilar', 'Kullanıcılar', 'kullanici.yonet'],
    ['/denetim', 'İşlem kaydı', 'denetim.goruntule'],
    ['/yardim', 'Yardım', 'panel.goruntule'],
];
$aylar = ['', 'Ocak', 'Şubat', 'Mart', 'Nisan', 'Mayıs', 'Haziran', 'Temmuz', 'Ağustos', 'Eylül', 'Ekim', 'Kasım', 'Aralık'];
$gunler = ['Pazar', 'Pazartesi', 'Salı', 'Çarşamba', 'Perşembe', 'Cuma', 'Cumartesi'];
$tarihYazi = $gunler[(int)date('w')] . ', ' . (int)date('j') . ' ' . $aylar[(int)date('n')] . ' ' . date('Y');
$bas = '';
foreach (preg_split('/\s+/', trim($u['ad_soyad'])) as $parca) { $bas .= mb_strtoupper(mb_substr($parca, 0, 1, 'UTF-8'), 'UTF-8'); }
$bas = mb_substr($bas, 0, 2, 'UTF-8');
?>
<!doctype html>
<html lang="tr" data-tema="<?= e($tema) ?>">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="color-scheme" content="<?= $tema === "koyu" ? "dark" : ($tema === "sistem" ? "light dark" : "light") ?>">
<title><?= e($baslik) ?> · Demirtaş Yapı Market</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Barlow+Condensed:wght@600;700&family=Inter:wght@400;500;600;700&display=swap">
<link rel="stylesheet" href="<?= e(url('/assets/app.css') . '?v=20261220') ?>">
<link rel="icon" href="data:image/svg+xml,%3Csvg xmlns=%27http://www.w3.org/2000/svg%27 viewBox=%270 0 64 64%27%3E%3Crect width=%2764%27 height=%2764%27 rx=%2714%27 fill=%27%23f2b705%27/%3E%3Cpath d=%27M14 50V26l18-12 18 12v24M26 50V36h12v14%27 fill=%27none%27 stroke=%27%230f1b2d%27 stroke-width=%275%27 stroke-linecap=%27round%27 stroke-linejoin=%27round%27/%3E%3C/svg%3E">
<meta name="theme-color" content="#0f1b2d">
<script src="<?= e(url('/assets/app.js') . '?v=20261220') ?>"></script>
</head>
<body>
<a class="atla" href="#icerik">İçeriğe geç</a>
<input type="checkbox" id="menu-ac" class="menu-ac" aria-label="Menüyü aç veya kapat">
<div class="kabuk">
  <nav class="menu" aria-label="Ana menü">
    <a class="marka-blok" href="<?= e(url('/')) ?>" aria-label="Panele git (ana sayfa)" title="Panele git">
      <span class="marka-isaret" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 21V9l9-6 9 6v12"/><path d="M9 21v-7h6v7"/></svg></span>
      <div class="marka">Demirtaş Yapı Market<small>Ofis sistemi</small></div>
    </a>
    <div class="menu-baslik">Menü</div>
    <ul>
      <?php foreach ($menu as [$href, $ad, $yetki]): if (!can($yetki)) continue; $aktif = $href === '/' ? $yol === '/' : str_starts_with($yol, $href); ?>
        <li><a href="<?= e(url($href)) ?>"<?= $aktif ? ' class="aktif" aria-current="page"' : '' ?>><svg viewBox="0 0 24 24" aria-hidden="true"><?= $ikonlar[$href] ?></svg><?= e($ad) ?></a></li>
      <?php endforeach; ?>
    </ul>
    <div class="menu-alt">Cari · Stok · Sipariş · Fatura</div>
  </nav>
  <label for="menu-ac" class="menu-ortu" aria-hidden="true"></label>
  <div class="icerik-kap">
    <header class="ust-cubuk">
      <label for="menu-ac" class="hamburger" aria-hidden="true"><span></span><span></span><span></span></label>
      <a class="ust-marka" href="<?= e(url('/')) ?>" title="Panele git">Demirtaş Yapı Market</a>
      <span class="ust-tarih"><?= e($tarihYazi) ?></span>
      <div class="ust-sag">
        <a class="kullanici-chip" href="<?= e(url('/profil')) ?>" title="Profilim ve tema">
          <span class="avatar" aria-hidden="true"><?= e($bas) ?></span>
          <div><div class="kullanici-ad"><?= e($u['ad_soyad']) ?></div><div class="kullanici-rol"><?= e(Roles::LABELS[$u['rol']] ?? $u['rol']) ?></div></div>
        </a>
        <form method="post" action="<?= e(url('/cikis')) ?>">
          <?= csrf_field() ?>
          <button class="duz" type="submit">Çıkış yap</button>
        </form>
      </div>
    </header>
    <main id="icerik" class="ana">
      <h1 class="sayfa-baslik"><?= e($baslik) ?></h1>
      <?php if ($f = flash_al()): ?><p class="<?= $f['tur'] === 'hata' ? 'hata' : 'basari' ?>" role="status"><?= e($f['mesaj']) ?></p><?php endif; ?>
      <?= $content ?>
    </main>
  </div>
</div>
</body>
</html>
