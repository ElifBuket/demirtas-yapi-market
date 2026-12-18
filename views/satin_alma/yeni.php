<?php if ($hata): ?><p class="hata" role="alert"><?= e($hata) ?></p><?php endif; ?>
<?php if (!empty($deger['oneri_sayisi'])): ?><p class="basari" role="status">Kritik stoktaki <?= (int)$deger['oneri_sayisi'] ?> ürün öneri olarak dolduruldu (hedef: kritik seviyenin 2 katı). Miktarları kontrol edip düzenleyin.</p>
<?php elseif (isset($deger['oneri_sayisi'])): ?><p class="not">Bu tedarikçi için kritik stokta ürün yok.</p><?php endif; ?>
<p>Sipariş vermek stok ya da cari hesaba yazmaz; mal geldiğinde "Mal kabul"te stoğa girer ve tedarikçi hesabına yazılır. Fiyat boş bırakılırsa ürün kartındaki alış fiyatı (KDV hariç) kullanılır.</p>
<form method="post" action="<?= e(url('/satin-alma/yeni')) ?>" class="form-blok genis">
  <?= csrf_field() ?><input type="hidden" name="anahtar" value="<?= e($anahtar) ?>">
  <label for="ted">Tedarikçi</label>
  <input id="ted" name="tedarikci_ara" list="ted-liste" required autocomplete="off" placeholder="Yazarak arayın: kod veya unvan" value="<?= e($deger['tedarikci_ara'] ?? '') ?>">
  <datalist id="ted-liste"><?php foreach ($tedarikciler as $t): ?><option value="<?= e($t['kod'] . ' · ' . $t['unvan']) ?>"></option><?php endforeach; ?></datalist>
  <label for="depo">Teslim alınacak depo</label>
  <select id="depo" name="depo_id"><?php foreach ($depolar as $d): ?><option value="<?= (int)$d['id'] ?>"<?= (int)($deger['depo'] ?? 1) === (int)$d['id'] ? ' selected' : '' ?>><?= e($d['ad']) ?></option><?php endforeach; ?></select>
  <label for="beklenen">Beklenen teslim tarihi (isteğe bağlı)</label>
  <input id="beklenen" name="beklenen" type="date" value="<?= e($deger['beklenen'] ?? '') ?>" min="<?= e(date('Y-m-d')) ?>">
  <label for="aciklama">Not (isteğe bağlı)</label>
  <input id="aciklama" name="aciklama" value="<?= e($deger['aciklama'] ?? '') ?>" maxlength="200">
  <datalist id="urunler"><?php foreach ($urunler as $u): ?><option value="<?= e($u['stok_kodu']) ?>"><?= e($u['ad'] . ' (' . $u['temel_birim'] . ')') ?></option><?php endforeach; ?></datalist>
  <div class="tablo-kap"><table class="cetvel">
    <thead><tr><th>#</th><th>Stok kodu</th><th>Miktar</th><th>Birim</th><th>Fiyat (KDV hariç)</th></tr></thead>
    <?php $dolu = 0; foreach ((array)($deger['kod'] ?? []) as $k => $v) if (trim((string)$v) !== '') $dolu = $k + 1; $gorunur = max(4, $dolu); ?>
    <tbody id="sas-satirlar"><?php for ($i = 0; $i < $satir_sayisi; $i++): ?>
      <tr<?= $i >= $gorunur ? ' hidden data-ek-satir' : '' ?>><td><?= $i + 1 ?></td>
        <td><input name="kod[]" list="urunler" value="<?= e($deger['kod'][$i] ?? '') ?>" maxlength="20" autocomplete="off" aria-label="Stok kodu satır <?= $i + 1 ?>"></td>
        <td><input name="miktar[]" inputmode="decimal" value="<?= e($deger['miktar'][$i] ?? '') ?>" maxlength="14" class="dar" aria-label="Miktar satır <?= $i + 1 ?>"></td>
        <td><input name="birim[]" value="<?= e($deger['birim'][$i] ?? '') ?>" maxlength="10" class="dar" placeholder="temel" aria-label="Birim satır <?= $i + 1 ?>"></td>
        <td><input name="fiyat[]" inputmode="decimal" value="<?= e($deger['fiyat'][$i] ?? '') ?>" maxlength="14" class="dar" placeholder="alış" aria-label="Fiyat satır <?= $i + 1 ?>"></td></tr>
    <?php endfor; ?></tbody>
  </table></div>
  <div class="satir"><button type="button" class="ikincil" id="satir-ekle" data-satir-ekle="sas-satirlar" hidden>+ Satır ekle</button></div>
  <div class="satir"><button class="ana-dugme" type="submit">Siparişi ver</button><a class="ikincil" href="<?= e(url('/satin-alma')) ?>">Vazgeç</a></div>
</form>
