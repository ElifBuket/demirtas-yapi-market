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
<h2>Önizleme: <?= e(count($onizleme)) ?> ürün değişebilir</h2>
<p class="not">Güncellemek <b>istemediklerinizin</b> işaretini kaldırın. Arama kutusu listeyi süzer; “Görünenleri seç / kaldır” yalnızca ekrandaki satırlara uygulanır.</p>
<form method="post" action="<?= e(url('/urunler/toplu-fiyat')) ?>" class="tf-sec" data-onay-sayi="1">
  <?= csrf_field() ?><input type="hidden" name="adim" value="uygula"><input type="hidden" name="anahtar" value="<?= e($anahtar) ?>">
  <input type="hidden" name="kategori" value="<?= e($d['kategori']) ?>"><input type="hidden" name="hedef" value="<?= e($d['hedef']) ?>"><input type="hidden" name="yuzde" value="<?= e($d['yuzde']) ?>">
  <div class="tf-arac">
    <input type="search" data-satir-ara="tf-govde" placeholder="Ürün adı veya koda göre ara…" aria-label="Önizlemede ara" autocomplete="off">
    <button type="button" class="ikincil kucuk" data-sec-gorunen="1">Görünenleri seç</button>
    <button type="button" class="ikincil kucuk" data-sec-gorunen="0">Görünenleri kaldır</button>
    <span class="not" id="tf-sayac" aria-live="polite"></span>
  </div>
  <div class="tablo-kap tf-liste"><table class="cetvel">
    <thead><tr><th>Güncelle</th><th>Kod</th><th>Ürün</th><th class="sayi">Alış (eski → yeni)</th><th class="sayi">Satış (eski → yeni)</th></tr></thead>
    <tbody id="tf-govde">
    <?php foreach ($onizleme as $s): ?>
      <tr><td><input type="checkbox" name="dahil[]" value="<?= (int)$s['id'] ?>" checked aria-label="<?= e($s['stok_kodu']) ?> güncellensin"></td><td class="kod"><?= e($s['stok_kodu']) ?></td><td><?= e($s['ad']) ?></td>
        <td class="sayi"><?= $s['alis_eski'] === null ? '—' : e(fiyat_goster($s['alis_eski']) . ' → ' . fiyat_goster($s['alis_yeni'])) ?></td>
        <td class="sayi"><?= $s['satis_eski'] === null ? '—' : e(fiyat_goster($s['satis_eski']) . ' → ' . fiyat_goster($s['satis_yeni'])) ?></td></tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
  <div class="satir"><button class="ana-dugme" type="submit" data-onay-secili="Seçili ürünlerin fiyatı değişecek. Emin misiniz?">Seçili ürünlerin fiyatını güncelle</button></div>
</form>
<?php endif; ?>
