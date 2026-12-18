<?php if ($hata): ?><p class="hata" role="alert"><?= e($hata) ?></p><?php endif; ?>
<form method="post" action="<?= e(url('/parola')) ?>" class="form-blok">
  <?= csrf_field() ?>
  <label for="eski">Mevcut parola</label><input id="eski" name="eski" type="password" required maxlength="128" autocomplete="current-password">
  <label for="yeni">Yeni parola (en az 10 karakter, harf + rakam)</label><input id="yeni" name="yeni" type="password" required minlength="10" maxlength="128" autocomplete="new-password">
  <label for="yeni2">Yeni parola (tekrar)</label><input id="yeni2" name="yeni2" type="password" required minlength="10" maxlength="128" autocomplete="new-password">
  <div class="satir"><button class="ana-dugme" type="submit">Parolamı değiştir</button><a class="ikincil" href="<?= e(url('/')) ?>">Vazgeç</a></div>
</form>
