<div class="tablo-kap"><table class="cetvel dar">
  <caption>Hesap bilgilerim</caption>
  <tbody>
    <tr><th scope="row">Kullanıcı adı</th><td><?= e($k['kullanici_adi']) ?></td></tr>
    <tr><th scope="row">Ad soyad</th><td><?= e($k['ad_soyad']) ?></td></tr>
    <tr><th scope="row">Rol</th><td><?= e($rol_adi) ?></td></tr>
    <tr><th scope="row">Son giriş</th><td><?= $k['son_giris'] ? e(date('d.m.Y H:i', strtotime($k['son_giris']))) : '—' ?></td></tr>
  </tbody>
</table></div>

<div class="iki-sutun">
<section><h2>Görünen adımı değiştir</h2>
<form method="post" action="<?= e(url('/profil/ad')) ?>" class="form-blok">
  <?= csrf_field() ?>
  <label for="ad_soyad">Ad soyad</label>
  <input id="ad_soyad" type="text" name="ad_soyad" value="<?= e($k['ad_soyad']) ?>" maxlength="80" required>
  <div class="satir"><button class="ana-dugme" type="submit">Kaydet</button><a class="ikincil" href="<?= e(url('/parola')) ?>">Parolamı değiştir</a></div>
</form></section>

<section><h2>Görünüm</h2>
<form method="post" action="<?= e(url('/profil/tema')) ?>" class="form-blok">
  <?= csrf_field() ?>
  <label id="tema-etiket">Tema</label>
  <div class="tema-secenek" role="radiogroup" aria-labelledby="tema-etiket">
    <?php foreach (['sistem' => 'Cihaz ayarını izle', 'acik' => 'Açık tema', 'koyu' => 'Koyu tema'] as $d => $a): ?>
      <label><input type="radio" name="tema" value="<?= $d ?>"<?= $tema === $d ? ' checked' : '' ?>><span><?= e($a) ?></span></label>
    <?php endforeach; ?>
  </div>
  <p class="not">Tema yalnızca bu tarayıcıda geçerlidir. Yazdırırken her zaman açık tema kullanılır.</p>
  <div class="satir"><button class="ana-dugme" type="submit">Temayı kaydet</button></div>
</form></section>
</div>
