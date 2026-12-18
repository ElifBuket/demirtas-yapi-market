<?php if ($hata): ?><p class="hata" role="alert"><?= e($hata) ?></p><?php endif; ?>
<form method="post" action="<?= e(url('/kasa/yeni')) ?>" class="form-blok">
  <?= csrf_field() ?>
  <label for="ad">Hesap adı</label><input id="ad" name="ad" value="<?= e($deger['ad'] ?? '') ?>" required maxlength="60" placeholder="örn. Ziraat Bankası TL">
  <label for="tur">Tür</label>
  <select id="tur" name="tur"><?php foreach (['kasa' => 'Kasa (nakit)', 'banka' => 'Banka'] as $k => $a): ?><option value="<?= $k ?>"<?= ($deger['tur'] ?? 'banka') === $k ? ' selected' : '' ?>><?= $a ?></option><?php endforeach; ?></select>
  <label for="acilis">Açılış bakiyesi (₺, isteğe bağlı)</label><input id="acilis" name="acilis" value="<?= e($deger['acilis'] ?? '') ?>" inputmode="decimal" maxlength="16" placeholder="örn. 15.000,00">
  <div class="satir"><button class="ana-dugme" type="submit">Hesabı aç</button><a class="ikincil" href="<?= e(url('/kasa')) ?>">Vazgeç</a></div>
</form>
