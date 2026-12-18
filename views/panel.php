<?php
$ikon = fn(string $d) => '<span class="kart-ikon" aria-hidden="true"><svg viewBox="0 0 24 24">' . $d . '</svg></span>';
$kisayol = [
    ['/siparisler/yeni', 'Yeni sipariş', 'Müşteri siparişi gir', 'siparis.olustur', '<path d="M12 5v14M5 12h14"/>'],
    ['/cariler', 'Cari hesaplar', 'Bakiye ve ekstre', 'cari.goruntule', '<circle cx="9" cy="8" r="3.5"/><path d="M2.5 20c0-3.6 2.9-6 6.5-6s6.5 2.4 6.5 6"/>'],
    ['/stok', 'Stok durumu', 'Depo bazlı miktarlar', 'stok.goruntule', '<path d="M21 8l-9-5-9 5 9 5z"/><path d="M3 8v8l9 5 9-5"/>'],
    ['/faturalar', 'Faturalar', 'Vade ve tahsilat', 'fatura.goruntule', '<path d="M6 3h12v18l-3-2-3 2-3-2-3 2z"/><path d="M9 8h6M9 12h6"/>'],
    ['/mal-kabul', 'Mal kabul', 'Barkod ve bekleyen siparişler', 'stok.duzenle', '<path d="M3 7h11v9H3z"/><path d="M14 10h4l3 3v3h-7"/><circle cx="7" cy="18" r="1.6"/><circle cx="17" cy="18" r="1.6"/>'],
    ['/yonetim', 'Yönetim paneli', 'Özet ve yaşlandırma', 'rapor.goruntule', '<path d="M4 20V10M10 20V4M16 20v-7M22 20H2"/>'],
    ['/asistan', 'Asistan', 'Soru sor, bilgi al', 'asistan.kullan', '<path d="M21 12a8 8 0 01-11.6 7.1L4 20l1-4.6A8 8 0 1121 12z"/>'],
];
?>
<section class="karsilama">
  <div>
    <h2>Merhaba, <?= e(explode(' ', trim($u['ad_soyad']))[0]) ?></h2>
    <p>Rolünüz: <?= e($rol_adi) ?>. Aşağıdan sık kullanılan ekranlara geçebilirsiniz.</p>
  </div>
</section>

<div class="kisayollar">
  <?php foreach ($kisayol as [$h, $ad, $alt, $y, $d]) { if (!can($y)) continue; ?>
    <a class="kisayol" href="<?= e(url($h)) ?>"><?= $ikon($d) ?><span><?= e($ad) ?><small><?= e($alt) ?></small></span></a>
  <?php } ?>
</div>

<div class="kartlar">
  <div class="kart mavi"><span class="kart-ad">Cari hesap</span><?= $ikon('<circle cx="9" cy="8" r="3.5"/><path d="M2.5 20c0-3.6 2.9-6 6.5-6s6.5 2.4 6.5 6"/>') ?><strong><?= e($sayilar['cari']) ?></strong></div>
  <div class="kart<?= (int)$sayilar['engelli'] > 0 ? ' uyari' : '' ?>"><span class="kart-ad">Sipariş girilemeyen (engelli) cari</span><?= $ikon('<circle cx="12" cy="12" r="9"/><path d="M5.6 5.6l12.8 12.8"/>') ?><strong><?= e($sayilar['engelli']) ?></strong></div>
  <?php if (can('stok.goruntule')): ?>
  <div class="kart"><span class="kart-ad">Ürün</span><?= $ikon('<path d="M21 8l-9-5-9 5 9 5z"/><path d="M3 8v8l9 5 9-5"/>') ?><strong><?= e($sayilar['urun']) ?></strong></div>
  <div class="kart<?= (int)$sayilar['kritik'] > 0 ? ' uyari' : '' ?>"><span class="kart-ad">Kritik stok seviyesinde ürün</span><?= $ikon('<path d="M12 3l10 18H2z"/><path d="M12 10v5M12 18v.01"/>') ?><strong><a href="<?= e(url('/stok?kritik=1')) ?>"><?= e($sayilar['kritik']) ?></a></strong></div>
  <?php endif; ?>
  <?php if (can('satinalma.goruntule')): ?>
  <a class="kart<?= (int)$bekleyen_mal_kabul > 0 ? ' vurgu' : '' ?>" href="<?= e(url(can('stok.duzenle') ? '/mal-kabul' : '/satin-alma')) ?>"><span class="kart-ad">Bekleyen mal kabul (sipariş)</span><?= $ikon('<path d="M3 7h11v9H3z"/><path d="M14 10h4l3 3v3h-7"/>') ?><strong><?= (int)$bekleyen_mal_kabul ?></strong></a>
  <?php endif; ?>
  <?php if (can('cari.duzenle')): ?>
  <div class="kart vurgu"><span class="kart-ad">Karar bekleyen aktarım satırı</span><?= $ikon('<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>') ?><strong><?= e($sayilar['bekleyen']) ?></strong></div>
  <?php endif; ?>
</div>

<?php if ($bekleyen_siparis > 0): ?>
<p class="asistan-not"><strong><?= (int)$bekleyen_siparis ?> sipariş onayınızı bekliyor.</strong> <a href="<?= e(url('/siparisler?durum=onay_bekliyor')) ?>">Siparişlere git</a></p>
<?php endif; ?>
<?php if ($kritik_liste): ?>
<h2>Kritik stok uyarıları</h2>
<div class="tablo-kap"><table class="cetvel">
  <thead><tr><th>Ürün</th><th class="sayi">Mevcut</th><th class="sayi">Kritik seviye</th><?php if (can('stok.duzenle')): ?><th></th><?php endif; ?></tr></thead>
  <tbody><?php foreach ($kritik_liste as $k): ?>
    <tr><td><?= e($k['stok_kodu']) ?> · <?= e($k['ad']) ?></td><td class="sayi"><?= e(\App\Services\Birim::goster(\App\Services\Birim::fromDecimal((string)$k['stok']))) ?> <?= e($k['temel_birim']) ?></td><td class="sayi"><?= e(\App\Services\Birim::goster(\App\Services\Birim::fromDecimal((string)$k['kritik_stok']))) ?></td>
      <?php if (can('stok.duzenle')): ?><td class="islemler"><a href="<?= e(url('/stok/kabul?urun=' . (int)$k['id'])) ?>">Mal kabul</a></td><?php endif; ?></tr>
  <?php endforeach; ?></tbody>
</table></div>
<?php endif; ?>

