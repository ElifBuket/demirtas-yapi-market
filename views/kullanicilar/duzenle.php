<?php use App\Core\Roles; ?>
<?php if ($hata): ?><p class="hata" role="alert"><?= e($hata) ?></p><?php endif; ?>
<?php if ($kendi): ?><p class="giris-metin">Bu sizin hesabınız: kendi rolünüzü ve durumunuzu değiştiremezsiniz. Parolanız için "Parolamı değiştir" sayfasını kullanın.</p><?php endif; ?>
<form method="post" action="<?= e(url('/kullanicilar/duzenle')) ?>" class="form-blok">
  <?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$u['id'] ?>">
  <label>Kullanıcı adı</label><input value="<?= e($u['kullanici_adi']) ?>" disabled>
  <label for="ad">Ad soyad</label><input id="ad" name="ad_soyad" value="<?= e($u['ad_soyad']) ?>" required maxlength="80">
  <label for="rol">Rol</label>
  <select id="rol" name="rol"><?php foreach (Roles::LABELS as $k => $a): ?><option value="<?= e($k) ?>"<?= $u['rol'] === $k ? ' selected' : '' ?>><?= e($a) ?></option><?php endforeach; ?></select>
  <label for="sat">Satışçı kartı</label>
  <select id="sat" name="satisci_id"><option value="">—</option><?php foreach ($satiscilar as $x): ?><option value="<?= (int)$x['id'] ?>"<?= (int)$u['satisci_id'] === (int)$x['id'] ? ' selected' : '' ?>><?= e($x['ad']) ?></option><?php endforeach; ?></select>
  <label class="onay"><input type="checkbox" name="aktif" value="1"<?= (int)$u['aktif'] ? ' checked' : '' ?>> Aktif (pasif kullanıcı giriş yapamaz; açık oturumu da bir sonraki istekte kapanır)</label>
  <div class="satir"><button class="ana-dugme" type="submit">Kaydet</button><a class="ikincil" href="<?= e(url('/kullanicilar')) ?>">Vazgeç</a></div>
</form>
<?php if (!$kendi): ?>
<h2>Parolayı sıfırla</h2>
<form method="post" action="<?= e(url('/kullanicilar/duzenle')) ?>" class="form-blok">
  <?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$u['id'] ?>"><input type="hidden" name="islem" value="parola">
  <label for="yp">Yeni parola (en az 10 karakter, harf + rakam)</label><input id="yp" name="yeni_parola" type="password" required minlength="10" maxlength="128" autocomplete="new-password">
  <div class="satir"><button class="ana-dugme" type="submit">Parolayı değiştir</button></div>
</form>
<?php endif; ?>
