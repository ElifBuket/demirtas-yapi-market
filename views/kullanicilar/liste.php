<?php use App\Core\Roles; ?>
<?php if ($hata): ?><p class="hata" role="alert"><?= e($hata) ?></p><?php endif; ?>
<div class="tablo-kap"><table class="cetvel">
  <thead><tr><th>Kullanıcı adı</th><th>Ad soyad</th><th>Rol</th><th>Son giriş</th><th>Durum</th><th></th></tr></thead>
  <tbody><?php foreach ($satirlar as $s): ?>
    <tr><td class="kod"><?= e($s['kullanici_adi']) ?></td><td><?= e($s['ad_soyad']) ?></td><td><?= e(Roles::LABELS[$s['rol']] ?? $s['rol']) ?><?php if ($s['satisci']): ?><br><small class="soluk">Kart: <?= e($s['satisci']) ?></small><?php endif; ?></td>
      <td><?= $s['son_giris'] ? e(date('d.m.Y H:i', strtotime($s['son_giris']))) : '—' ?></td>
      <td><?= (int)$s['aktif'] ? 'Aktif' : '<span class="rozet engelli">Pasif</span>' ?></td>
      <td class="islemler"><a href="<?= e(url('/kullanicilar/duzenle?id=' . (int)$s['id'])) ?>">Düzenle</a></td></tr>
  <?php endforeach; ?></tbody>
</table></div>
<h2>Yeni kullanıcı</h2>
<form method="post" action="<?= e(url('/kullanicilar/yeni')) ?>" class="kart-form">
  <?= csrf_field() ?>
  <div class="izgara">
    <div class="alan"><label for="ka">Kullanıcı adı</label><input id="ka" name="kullanici_adi" value="<?= e($deger['kullanici_adi'] ?? '') ?>" required maxlength="40" autocomplete="off"><small>küçük harf, rakam, . _ -</small></div>
    <div class="alan"><label for="ad">Ad soyad</label><input id="ad" name="ad_soyad" value="<?= e($deger['ad_soyad'] ?? '') ?>" required maxlength="80"></div>
    <div class="alan"><label for="rol">Rol</label>
      <select id="rol" name="rol"><?php foreach (Roles::LABELS as $k => $a): ?><option value="<?= e($k) ?>"<?= ($deger['rol'] ?? '') === $k ? ' selected' : '' ?>><?= e($a) ?></option><?php endforeach; ?></select></div>
    <div class="alan"><label for="sat">Satışçı kartı</label>
      <select id="sat" name="satisci_id"><option value="">—</option><?php foreach ($satiscilar as $x): ?><option value="<?= (int)$x['id'] ?>"<?= (int)($deger['satisci_id'] ?? 0) === (int)$x['id'] ? ' selected' : '' ?>><?= e($x['ad']) ?></option><?php endforeach; ?></select><small>yalnızca Satışçı rolü için</small></div>
    <div class="alan"><label for="parola">Başlangıç parolası</label><input id="parola" name="parola" type="password" required minlength="10" maxlength="128" autocomplete="new-password"><small>en az 10 karakter, harf + rakam</small></div>
  </div>
  <div class="satir"><button class="ana-dugme" type="submit">Kullanıcıyı ekle</button></div>
</form>
