<?php if ($hata): ?><p class="hata" role="alert"><?= e($hata) ?></p><?php endif; ?>
<?php $v = fn(string $a) => e($deger[$a] ?? ''); ?>
<p class="giris-metin">Cari kodu otomatik verilir. Risk limiti başta "tanımsız" olur; ilk sipariş patron onayına düşer, limiti yalnızca patron tanımlar.</p>
<form method="post" action="<?= e(url('/cariler/yeni')) ?>" class="form-blok">
  <?= csrf_field() ?>
  <label for="tip">Tür</label>
  <select id="tip" name="tip" required>
    <option value="musteri"<?= ($deger['tip'] ?? 'musteri') === 'musteri' ? ' selected' : '' ?>>Müşteri</option>
    <option value="tedarikci"<?= ($deger['tip'] ?? '') === 'tedarikci' ? ' selected' : '' ?>>Tedarikçi</option>
  </select>
  <label for="unvan">Ünvan</label><input id="unvan" name="unvan" value="<?= $v('unvan') ?>" required maxlength="200">
  <label for="vkn">VKN / TCKN</label><input id="vkn" name="vkn" value="<?= $v('vkn') ?>" maxlength="11" inputmode="numeric">
  <label for="vd">Vergi dairesi</label><input id="vd" name="vergi_dairesi" value="<?= $v('vergi_dairesi') ?>" maxlength="80">
  <label for="tel">Telefon</label><input id="tel" name="telefon" value="<?= $v('telefon') ?>" maxlength="20">
  <label for="ep">E-posta</label><input id="ep" name="eposta" type="email" value="<?= $v('eposta') ?>" maxlength="150">
  <label for="il">İl</label><input id="il" name="il" value="<?= $v('il') ?>" maxlength="40">
  <label for="ilce">İlçe</label><input id="ilce" name="ilce" value="<?= $v('ilce') ?>" maxlength="60">
  <label for="satisci">Satışçı</label>
  <select id="satisci" name="satisci_id"><option value="">Atanmamış</option>
    <?php foreach ($satiscilar as $s): ?><option value="<?= (int)$s['id'] ?>"<?= (int)($deger['satisci_id'] ?? 0) === (int)$s['id'] ? ' selected' : '' ?>><?= e($s['ad']) ?></option><?php endforeach; ?>
  </select>
  <label for="uyari">Uyarı notu (sipariş ekranında gösterilir)</label><input id="uyari" name="uyari_notu" value="<?= $v('uyari_notu') ?>" maxlength="255">
  <div class="satir"><button class="ana-dugme" type="submit">Cariyi aç</button><a class="ikincil" href="<?= e(url('/cariler')) ?>">Vazgeç</a></div>
</form>
