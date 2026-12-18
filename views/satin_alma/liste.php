<?php $durumlar = ['acik' => 'Açık', 'kismi' => 'Kısmen geldi', 'tamamlandi' => 'Tamamlandı', 'iptal' => 'İptal']; $bugun = date('Y-m-d'); ?>
<p class="aksiyonlar"><?php if (can('satinalma.yonet')): ?><a class="ana-dugme kucuk" href="<?= e(url('/satin-alma/yeni')) ?>">+ Yeni sipariş</a> <a class="ikincil kucuk" href="<?= e(url('/mal-kabul')) ?>">Mal kabul merkezi</a> <a class="ikincil kucuk" href="<?= e(url('/satin-alma/yeni?oneri=1')) ?>">Kritik stoktan sipariş öner</a><?php endif; ?></p>
<form class="filtre" method="get" action="<?= e(url('/satin-alma')) ?>">
  <label for="q">Ara</label><input id="q" name="q" value="<?= e($q) ?>" placeholder="Sipariş no veya tedarikçi" maxlength="60">
  <label for="durum">Durum</label>
  <select id="durum" name="durum"><?php foreach (['bekleyen' => 'Bekleyen', 'tamamlandi' => 'Tamamlandı', 'iptal' => 'İptal', 'hepsi' => 'Hepsi'] as $k => $a): ?><option value="<?= e($k) ?>"<?= $durum === $k ? ' selected' : '' ?>><?= e($a) ?></option><?php endforeach; ?></select>
  <button class="ana-dugme kucuk" type="submit">Filtrele</button>
</form>
<p class="not"><?= (int)$toplam ?> sipariş, sayfa <?= (int)$sayfa ?> / <?= (int)$sayfa_sayisi ?></p>
<?php if (!$satirlar): ?><p class="bos-durum">Bu görünümde satın alma siparişi yok.</p><?php else: ?>
<div class="tablo-kap"><table class="cetvel">
  <thead><tr><th>Sipariş no</th><th>Tarih</th><th>Tedarikçi</th><th>Beklenen</th><th class="sayi">Tutar (KDV dahil)</th><th>Kalem</th><th>Durum</th></tr></thead>
  <tbody><?php foreach ($satirlar as $s): $gecikti = in_array($s['durum'], ['acik', 'kismi'], true) && $s['beklenen_tarih'] && $s['beklenen_tarih'] < $bugun; ?>
    <tr><td class="kod"><a href="<?= e(url('/satin-alma/goster?id=' . (int)$s['id'])) ?>"><?= e($s['belge_no']) ?></a></td>
      <td><?= e(date('d.m.Y', strtotime($s['tarih']))) ?></td><td><?= e($s['unvan']) ?></td>
      <td><?= $s['beklenen_tarih'] ? e(date('d.m.Y', strtotime($s['beklenen_tarih']))) . ($gecikti ? ' <span class="rozet engelli">Gecikti</span>' : '') : '—' ?></td>
      <td class="sayi"><?= e(tl(number_format((float)$s['toplam'], 2, '.', ''))) ?></td>
      <td><?= (int)$s['kalem'] ?><?= (int)$s['bekleyen_kalem'] > 0 && in_array($s['durum'], ['acik', 'kismi'], true) ? ' <small class="soluk">(' . (int)$s['bekleyen_kalem'] . ' bekliyor)</small>' : '' ?></td>
      <td><span class="rozet"><?= e($durumlar[$s['durum']] ?? $s['durum']) ?></span></td></tr>
  <?php endforeach; ?></tbody>
</table></div>
<?php endif; ?>
<?php if ($sayfa_sayisi > 1): ?><nav class="sayfalar" aria-label="Sayfalar"><?php for ($i = 1; $i <= $sayfa_sayisi; $i++): ?><a<?= $i === $sayfa ? ' aria-current="page"' : '' ?> href="<?= e(url('/satin-alma?q=' . urlencode($q) . '&durum=' . urlencode($durum) . '&sayfa=' . $i)) ?>"><?= $i ?></a> <?php endfor; ?></nav><?php endif; ?>
