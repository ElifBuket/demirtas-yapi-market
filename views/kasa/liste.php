<p class="aksiyonlar">
  <a class="ana-dugme kucuk" href="<?= e(url('/kasa/virman')) ?>">Hesaplar arası virman</a>
  <?php if (can('siparis.onayla')): ?><a class="ikincil kucuk" href="<?= e(url('/kasa/yeni')) ?>">+ Yeni hesap</a><?php endif; ?>
</p>
<div class="kartlar">
  <div class="kart"><span class="kart-ad">Toplam (aktif hesaplar)</span><strong><?= e(\App\Services\Hesap::goster($toplam)) ?> ₺</strong></div>
</div>
<?php if (!$hesaplar): ?>
  <p class="bos-durum">Henüz kasa/banka hesabı yok.</p>
<?php else: ?>
<div class="tablo-kap"><table class="cetvel">
  <thead><tr><th>Hesap</th><th>Tür</th><th>Durum</th><th class="sayi">Bakiye</th></tr></thead>
  <tbody>
  <?php foreach ($hesaplar as $h): ?>
    <tr>
      <td><a href="<?= e(url('/kasa/hesap?id=' . (int)$h['id'])) ?>"><?= e($h['ad']) ?></a></td>
      <td><?= $h['tur'] === 'kasa' ? 'Kasa' : 'Banka' ?></td>
      <td><?= (int)$h['aktif'] ? 'Aktif' : '<span class="rozet engelli">Pasif</span>' ?></td>
      <td class="sayi"><?= e(tl($h['bakiye'])) ?> ₺</td>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table></div>
<?php endif; ?>
<p class="not">Hesap bakiyeleri yalnızca bu ekran kullanıma alındıktan sonra, hesap seçilerek girilen tahsilat ve ödemelerden oluşur. Eski kayıtlar hesaba işlenmez. Çek/senet, tahsil edildiğinde hesaba girer.</p>
