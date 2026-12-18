<?php if ($hata): ?><p class="hata" role="alert"><?= e($hata) ?></p><?php endif; ?>
<p>Bir kategorideki (ya da tüm aktif) ürünlerin fiyatını yüzdeyle artırın veya azaltın. Önce değişecek fiyatları görürsünüz, onaylayınca uygulanır. Eski fiyatlar her ürünün fiyat geçmişinde kalır. Artış için örn. <b>8</b>, indirim için <b>-5</b> yazın.</p>
<form method="post" action="<?= e(url('/urunler/toplu-fiyat')) ?>" class="form-blok">
  <?= csrf_field() ?><input type="hidden" name="adim" value="onizle"><input type="hidden" name="anahtar" value="<?= e($anahtar) ?>">
  <label for="kategori">Kategori</label>
  <select id="kategori" name="kategori"><option value="">Tüm aktif ürünler</option><?php foreach ($kategoriler as $k): ?><option value="<?= e($k) ?>"<?= ($d['kategori'] ?? '') === $k ? ' selected' : '' ?>><?= e($k) ?></option><?php endforeach; ?></select>
  <label for="hedef">Hangi fiyat</label>
  <select id="hedef" name="hedef"><?php foreach (['satis' => 'Satış fiyatı', 'alis' => 'Alış fiyatı', 'ikisi' => 'Alış ve satış fiyatı'] as $k => $a): ?><option value="<?= $k ?>"<?= ($d['hedef'] ?? 'satis') === $k ? ' selected' : '' ?>><?= $a ?></option><?php endforeach; ?></select>
  <label for="yuzde">Yüzde (%)</label><input id="yuzde" name="yuzde" value="<?= e($d['yuzde'] ?? '') ?>" required inputmode="decimal" maxlength="7" placeholder="örn. 8 veya -5">
  <div class="satir"><button class="ana-dugme" type="submit">Önizleme göster</button><a class="ikincil" href="<?= e(url('/urunler')) ?>">Vazgeç</a></div>
</form>
<?php if ($onizleme): ?>
<h2>Önizleme: <?= e(count($onizleme)) ?> ürün değişecek</h2>
<div class="tablo-kap"><table class="cetvel">
  <thead><tr><th>Kod</th><th>Ürün</th><th class="sayi">Alış (eski → yeni)</th><th class="sayi">Satış (eski → yeni)</th></tr></thead>
  <tbody>
  <?php foreach (array_slice($onizleme, 0, 200) as $s): ?>
    <tr><td class="kod"><?= e($s['stok_kodu']) ?></td><td><?= e($s['ad']) ?></td>
      <td class="sayi"><?= $s['alis_eski'] === null ? '—' : e(fiyat_goster($s['alis_eski']) . ' → ' . fiyat_goster($s['alis_yeni'])) ?></td>
      <td class="sayi"><?= $s['satis_eski'] === null ? '—' : e(fiyat_goster($s['satis_eski']) . ' → ' . fiyat_goster($s['satis_yeni'])) ?></td></tr>
  <?php endforeach; ?>
  </tbody>
</table></div>
<?php if (count($onizleme) > 200): ?><p class="not">İlk 200 ürün gösteriliyor; onaylarsanız <?= e(count($onizleme)) ?> ürünün hepsi güncellenir.</p><?php endif; ?>
<form method="post" action="<?= e(url('/urunler/toplu-fiyat')) ?>" class="aksiyonlar" data-onay="<?= e(count($onizleme)) ?> ürünün fiyatı değişecek. Emin misiniz?">
  <?= csrf_field() ?><input type="hidden" name="adim" value="uygula"><input type="hidden" name="anahtar" value="<?= e($anahtar) ?>">
  <input type="hidden" name="kategori" value="<?= e($d['kategori']) ?>"><input type="hidden" name="hedef" value="<?= e($d['hedef']) ?>"><input type="hidden" name="yuzde" value="<?= e($d['yuzde']) ?>">
  <button class="ana-dugme" type="submit">Fiyatları güncelle</button>
</form>
<?php endif; ?>
