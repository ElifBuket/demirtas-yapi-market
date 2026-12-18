<?php if ($hata): ?><p class="hata" role="alert"><?= e($hata) ?></p><?php endif; ?>
<p>Bir hesaptan diğerine para aktarır (örn. kasadaki nakdi bankaya yatırma). Kasada yeterli bakiye yoksa virman yapılamaz.</p>
<form method="post" action="<?= e(url('/kasa/virman')) ?>" class="form-blok">
  <?= csrf_field() ?><input type="hidden" name="anahtar" value="<?= e($anahtar) ?>">
  <label for="kaynak">Çıkış hesabı</label>
  <select id="kaynak" name="kaynak" required><option value="">Seçin…</option><?php foreach ($hesaplar as $h): ?><option value="<?= (int)$h['id'] ?>"<?= (int)($deger['kaynak'] ?? 0) === (int)$h['id'] ? ' selected' : '' ?>><?= e($h['ad']) ?> (<?= e(tl($h['bakiye'])) ?> ₺)</option><?php endforeach; ?></select>
  <label for="hedef">Giriş hesabı</label>
  <select id="hedef" name="hedef" required><option value="">Seçin…</option><?php foreach ($hesaplar as $h): ?><option value="<?= (int)$h['id'] ?>"<?= (int)($deger['hedef'] ?? 0) === (int)$h['id'] ? ' selected' : '' ?>><?= e($h['ad']) ?></option><?php endforeach; ?></select>
  <label for="tutar">Tutar (₺)</label><input id="tutar" name="tutar" value="<?= e($deger['tutar'] ?? '') ?>" inputmode="decimal" required maxlength="16" placeholder="örn. 5.000,00">
  <label for="ac">Not (isteğe bağlı)</label><input id="ac" name="aciklama" value="<?= e($deger['aciklama'] ?? '') ?>" maxlength="80">
  <div class="satir"><button class="ana-dugme" type="submit">Virmanı kaydet</button><a class="ikincil" href="<?= e(url('/kasa')) ?>">Vazgeç</a></div>
</form>
