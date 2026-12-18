<p class="aksiyonlar">
  <?php if (can('tahsilat.gir')): ?><a class="ana-dugme kucuk" href="<?= e(url('/tedarikci-faturalari/yeni')) ?>">+ Tedarikçi faturası gir</a><?php endif; ?>
</p>
<div class="kartlar">
  <div class="kart mavi"><span class="kart-ad">Ödenmemiş fatura toplamı</span><strong><?= e(\App\Services\Hesap::goster($acik)) ?> ₺</strong></div>
</div>
<?php if (!$faturalar): ?>
  <p class="bos-durum">Henüz tedarikçi faturası girilmedi.</p>
<?php else: ?>
<div class="tablo-kap"><table class="cetvel tf-tablo">
  <thead><tr><th>Tedarikçi</th><th>Fatura no</th><th>Tarih</th><th>Vade</th><th>Sipariş</th><th class="sayi">Tutar</th><th class="sayi">Ödenen</th><th class="sayi">Kalan</th><th>Durum</th></tr></thead>
  <tbody>
  <?php foreach ($faturalar as $f):
    $gecikti = $f['kalan'] > 0 && $f['vade_tarihi'] < $bugun; ?>
    <tr>
      <td><a href="<?= e(url('/cariler/goster?id=' . (int)$f['cari_id'])) ?>"><?= e($f['unvan']) ?></a></td>
      <td class="kod"><?= e($f['belge_no']) ?></td>
      <td><?= e(date('d.m.Y', strtotime($f['tarih']))) ?></td>
      <td><?= e(date('d.m.Y', strtotime($f['vade_tarihi']))) ?></td>
      <td class="kod"><?php if ($f['siparis_id']): ?><a href="<?= e(url('/satin-alma/goster?id=' . $f['siparis_id'])) ?>"><?= e($f['siparis_no']) ?></a><?php else: ?>—<?php endif; ?></td>
      <td class="sayi"><?= e(\App\Services\Hesap::goster($f['toplam'])) ?></td>
      <td class="sayi"><?= e(\App\Services\Hesap::goster($f['odenen'])) ?></td>
      <td class="sayi"><?= e(\App\Services\Hesap::goster($f['kalan'])) ?></td>
      <td><?= $f['kalan'] <= 0 ? '<span class="rozet">Ödendi</span>' : ($gecikti ? '<span class="rozet engelli">Vadesi geçti</span>' : '<span class="rozet">Vadesi gelmedi</span>') ?></td>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table></div>
<?php endif; ?>
<p class="not">Ödemeler, vadesi en eski faturadan başlayarak mahsup sayılır. Fatura kaydı tedarikçi bakiyesini değiştirmez; borç mal kabulde zaten yazılmıştır. Fatura, bağlı siparişin mal kabulüyle karşılaştırılır.</p>
