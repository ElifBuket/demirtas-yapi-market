<p class="giris-metin"><?= e($urun['stok_kodu']) ?> · <?= e($urun['ad']) ?></p>
<p>Tedarikçiden gelen malı depoya alır. Tedarikçi ve birim fiyat girerseniz tutar (KDV dahil) tedarikçi hesabına borç olarak yazılır; girmezseniz yalnızca stok artar.</p>
<?php if ($hata): ?><p class="hata" role="alert"><?= e($hata) ?></p><?php endif; ?>
<form method="post" action="<?= e(url('/stok/kabul')) ?>" class="form-blok">
  <?= csrf_field() ?><input type="hidden" name="urun_id" value="<?= (int)$urun['id'] ?>"><input type="hidden" name="anahtar" value="<?= e($anahtar) ?>">
  <label for="depo">Giriş yapılacak depo</label>
  <select id="depo" name="depo" required><?php foreach ($depolar as $d): ?><option value="<?= (int)$d['id'] ?>"<?= (int)($deger['depo'] ?? 1) === (int)$d['id'] ? ' selected' : '' ?>><?= e($d['ad']) ?> (mevcut: <?= e(\App\Services\Birim::goster($seviyeler[(int)$d['id']])) ?> <?= e($urun['temel_birim']) ?>)</option><?php endforeach; ?></select>
  <label for="miktar">Gelen miktar</label>
  <div class="satir"><input id="miktar" name="miktar" value="<?= e($deger['miktar'] ?? '') ?>" inputmode="decimal" required maxlength="14" autocomplete="off">
    <select name="birim" aria-label="Birim"><?php foreach ($birimler as $b): ?><option value="<?= e($b) ?>"<?= ($deger['birim'] ?? $urun['temel_birim']) === $b ? ' selected' : '' ?>><?= e($b) ?></option><?php endforeach; ?></select></div>
  <label for="ted">Tedarikçi (isteğe bağlı)</label>
  <select id="ted" name="tedarikci" data-ara><option value="">Seçilmedi</option><?php foreach ($tedarikciler as $t): ?><option value="<?= (int)$t['id'] ?>"<?= (int)($deger['tedarikci'] ?? $urun['tedarikci_cari_id'] ?? 0) === (int)$t['id'] ? ' selected' : '' ?>><?= e($t['unvan']) ?></option><?php endforeach; ?></select>
  <label for="fiyat">Birim alış fiyatı (KDV hariç, ₺ / <?= e($urun['temel_birim']) ?>)</label>
  <input id="fiyat" name="fiyat" value="<?= e($deger['fiyat'] ?? '') ?>" inputmode="decimal" maxlength="16" placeholder="Fiyat girilirse tedarikçi zorunlu">
  <label for="belge">Tedarikçi irsaliye/fatura no (isteğe bağlı)</label><input id="belge" name="belge_no" value="<?= e($deger['belge_no'] ?? '') ?>" maxlength="40">
  <div class="satir"><button class="ana-dugme" type="submit">Mal kabulü kaydet</button><a class="ikincil" href="<?= e(url('/stok')) ?>">Vazgeç</a></div>
</form>
