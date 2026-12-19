<?php $yonet = can('urun.yonet'); $alis = can('rapor.goruntule'); ?>
<?php if ($yonet): ?><p><a class="ana-dugme kucuk" href="<?= e(url('/urunler/yeni')) ?>">+ Yeni ürün</a> <a class="ikincil kucuk" href="<?= e(url('/stok/csv')) ?>">Excel/CSV indir</a><?php if (can('siparis.onayla')): ?> <a class="ikincil kucuk" href="<?= e(url('/urunler/toplu-fiyat')) ?>">Toplu fiyat güncelle</a><?php endif; ?></p><?php endif; ?>
<form method="get" action="<?= e(url('/urunler')) ?>" class="filtre" role="search">
  <label for="q">Ara</label>
  <input id="q" name="q" type="search" value="<?= e($q) ?>" placeholder="Ürün adı, stok kodu veya barkod" maxlength="60">
  <label for="kat">Kategori</label>
  <select id="kat" name="kategori"><option value="">Tümü</option><?php foreach ($kategoriler as $k): ?><option value="<?= e($k) ?>"<?= $kategori === $k ? ' selected' : '' ?>><?= e($k) ?></option><?php endforeach; ?></select>
  <label for="durum">Durum</label>
  <select id="durum" name="durum"><?php foreach (['aktif' => 'Aktif', 'pasif' => 'Pasif', 'hepsi' => 'Hepsi'] as $d => $a): ?><option value="<?= $d ?>"<?= $durum === $d ? ' selected' : '' ?>><?= $a ?></option><?php endforeach; ?></select>
  <button class="ana-dugme kucuk" type="submit">Filtrele</button>
</form>
<p class="sonuc-ozet"><?= e($toplam) ?> ürün, sayfa <?= e($sayfa) ?> / <?= e($sayfa_sayisi) ?></p>
<?php if (!$satirlar): ?><p class="bos-durum">Bu ölçüte uyan ürün yok.</p><?php else: ?>
<div class="tablo-kap"><table class="cetvel">
  <thead><tr><th>Kod</th><th>Ürün</th><th>Kategori</th><th>Birim</th><?php if ($alis): ?><th class="sayi">Alış</th><?php endif; ?><th class="sayi">Satış</th><th class="sayi">KDV</th><th class="sayi">Stok</th><th></th></tr></thead>
  <tbody><?php foreach ($satirlar as $s):
    $stok = \App\Services\Birim::fromDecimal((string)$s['stok']);
    $kritik = $s['kritik_stok'] !== null && $stok <= \App\Services\Birim::fromDecimal((string)$s['kritik_stok']); ?>
    <tr><td class="kod"><?= e($s['stok_kodu']) ?></td>
      <td><?php if ($gk = \App\Services\UrunGorsel::adres((int)$s['id'])): ?><img src="<?= e($gk) ?>" alt="" class="urun-kucuk" loading="lazy"><?php endif; ?><?= e($s['ad']) ?><?php if (!(int)$s['aktif']): ?> <span class="rozet engelli">Pasif</span><?php endif; ?><?php if ($s['barkod']): ?><span class="not"><?= e($s['barkod']) ?></span><?php endif; ?></td>
      <td><?= e($s['kategori']) ?></td><td><?= e($s['temel_birim']) ?></td>
      <?php if ($alis): ?><td class="sayi"><?= $s['alis_fiyati'] === null ? '—' : e(\App\Services\Hesap::goster(\App\Services\Hesap::kurus((string)$s['alis_fiyati']))) ?></td><?php endif; ?>
      <td class="sayi"><?= $s['satis_fiyati'] === null ? '—' : e(\App\Services\Hesap::goster(\App\Services\Hesap::kurus((string)$s['satis_fiyati']))) ?></td>
      <td class="sayi">%<?= (int)$s['kdv_orani'] ?></td>
      <td class="sayi"><?= e(\App\Services\Birim::goster($stok)) ?><?= $kritik ? ' <span class="rozet engelli">Kritik</span>' : '' ?></td>
      <td class="islemler sarar"><a href="<?= e(url('/stok/hareket?urun=' . (int)$s['id'])) ?>">Hareketler</a>
        <?php if (can('stok.duzenle')): ?><a href="<?= e(url('/stok/kabul?urun=' . (int)$s['id'])) ?>">Mal kabul</a><?php endif; ?>
        <?php if ($yonet): ?><a href="<?= e(url('/urunler/etiket?id=' . (int)$s['id'])) ?>">Barkod etiketi</a>
        <a href="<?= e(url('/urunler/duzenle?id=' . (int)$s['id'])) ?>">Kart</a><?php endif; ?></td></tr>
  <?php endforeach; ?></tbody>
</table></div>
<?php if ($sayfa_sayisi > 1):
  $kur = fn(int $n) => url('/urunler') . '?' . http_build_query(array_filter(['q' => $q, 'kategori' => $kategori, 'durum' => $durum === 'aktif' ? '' : $durum, 'sayfa' => $n], fn($v) => $v !== '' && $v !== null)); ?>
<nav class="sayfalar" aria-label="Sayfalar">
  <?php if ($sayfa > 1): ?><a href="<?= e($kur($sayfa - 1)) ?>">Önceki</a><?php endif; ?>
  <span>Sayfa <?= e($sayfa) ?></span>
  <?php if ($sayfa < $sayfa_sayisi): ?><a href="<?= e($kur($sayfa + 1)) ?>">Sonraki</a><?php endif; ?>
</nav><?php endif; ?>
<?php endif; ?>
