<p class="giris-metin"><?= $h['tur'] === 'kasa' ? 'Kasa' : 'Banka hesabı' ?> · <?= (int)$h['aktif'] ? 'Aktif' : 'Pasif' ?></p>
<form method="get" action="<?= e(url('/kasa/hesap')) ?>" class="filtre">
  <input type="hidden" name="id" value="<?= (int)$h['id'] ?>">
  <label for="bas">Başlangıç</label><input id="bas" name="bas" type="date" value="<?= e($bas) ?>">
  <label for="bit">Bitiş</label><input id="bit" name="bit" type="date" value="<?= e($bit) ?>">
  <button class="ana-dugme kucuk" type="submit">Göster</button>
  <a class="ikincil kucuk" href="<?= e(url('/kasa/hesap?id=' . (int)$h['id'] . '&bas=' . $bas . '&bit=' . $bit . '&bicim=csv')) ?>">CSV indir</a>
</form>
<table class="cetvel dar">
  <caption>Dönem özeti (<?= e(date('d.m.Y', strtotime($bas))) ?> – <?= e(date('d.m.Y', strtotime($bit))) ?>)</caption>
  <tbody>
    <tr><th scope="row">Açılış bakiyesi</th><td class="sayi"><?= e(\App\Services\Hesap::goster($e['acilis'])) ?> ₺</td></tr>
    <tr><th scope="row">Toplam giriş</th><td class="sayi">+<?= e(\App\Services\Hesap::goster($e['giris'])) ?> ₺</td></tr>
    <tr><th scope="row">Toplam çıkış</th><td class="sayi">−<?= e(\App\Services\Hesap::goster($e['cikis'])) ?> ₺</td></tr>
    <tr><th scope="row">Kapanış bakiyesi</th><td class="sayi"><strong><?= e(\App\Services\Hesap::goster($e['kapanis'])) ?> ₺</strong></td></tr>
  </tbody>
</table>
<?php $turAd = ['acilis' => 'Açılış', 'tahsilat' => 'Tahsilat', 'odeme' => 'Ödeme', 'virman' => 'Virman', 'duzeltme' => 'Düzeltme']; ?>
<?php if (!$e['satirlar']): ?>
  <p class="bos-durum">Bu dönemde hareket yok.</p>
<?php else: ?>
<div class="tablo-kap"><table class="cetvel">
  <thead><tr><th>Tarih</th><th>Tür</th><th>Açıklama</th><th class="sayi">Tutar</th><th class="sayi">Bakiye</th></tr></thead>
  <tbody>
  <?php foreach ($e['satirlar'] as $s): ?>
    <tr>
      <td class="kod"><?= e(date('d.m.Y', strtotime($s['tarih']))) ?></td>
      <td><?= e($turAd[$s['tur']] ?? $s['tur']) ?></td>
      <td><?= e($s['aciklama']) ?></td>
      <td class="sayi"><?= ($s['kurus'] > 0 ? '+' : '') . e(\App\Services\Hesap::goster($s['kurus'])) ?></td>
      <td class="sayi"><?= e(\App\Services\Hesap::goster($s['bakiye'])) ?></td>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table></div>
<?php endif; ?>
