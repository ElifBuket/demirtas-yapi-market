<p>Mal kabulü buradan başlatın: barkodu okutun ya da kod/ad yazın; ürün tek ise doğrudan mal kabul ekranı açılır. Tedarikçiye verilmiş siparişlerin teslimi aşağıdaki listedendir (sipariş numarasına tıklayın).</p>
<form class="filtre" method="get" action="<?= e(url('/mal-kabul')) ?>">
  <label for="q">Ürün ara</label>
  <input id="q" name="q" value="<?= e($q) ?>" placeholder="Barkod, stok kodu veya ürün adı" maxlength="60" autofocus autocomplete="off">
  <button class="ana-dugme kucuk" type="submit">Ara</button>
</form>
<div class="barkod-arac">
  <label class="ikincil kucuk dugme-dosya">Barkod fotoğrafı yükle<input type="file" accept="image/*" hidden data-barkod-foto></label>
  <button type="button" class="ikincil kucuk" data-barkod-kamera>Kamerayla oku</button>
  <span class="not" id="barkod-durum" role="status" aria-live="polite">Barkodlu bir fotoğraf yükleyin ya da kamerayı barkoda tutun; okunan numara aramaya yazılır.</span>
</div>
<div class="kamera-kutu" id="kamera-kutu" hidden>
  <video id="kamera-video" playsinline muted></video>
  <button type="button" class="ikincil kucuk" data-barkod-kamera-kapat>Kamerayı kapat</button>
</div>
<script src="<?= e(url('/assets/zxing.min.js')) ?>" defer></script>
<?php if ($q !== ''): ?>
  <?php if (!$bulunan): ?><p class="bos-durum">"<?= e($q) ?>" ile eşleşen aktif ürün yok.</p>
  <?php else: ?>
  <div class="tablo-kap"><table class="cetvel">
    <thead><tr><th>Stok kodu</th><th>Ürün</th><th>Barkod</th><th></th></tr></thead>
    <tbody><?php foreach ($bulunan as $u): ?>
      <tr><td class="kod"><?= e($u['stok_kodu']) ?></td><td><?= e($u['ad']) ?> <small class="soluk">(<?= e($u['temel_birim']) ?>)</small></td><td class="kod"><?= e($u['barkod'] ?? '') ?></td>
        <td class="islemler"><a href="<?= e(url('/stok/kabul?urun=' . (int)$u['id'])) ?>">Mal kabul</a></td></tr>
    <?php endforeach; ?></tbody>
  </table></div>
  <?php endif; ?>
<?php endif; ?>

<h2>Bekleyen siparişler <small class="soluk">(<?= count($bekleyen) ?>)</small></h2>
<?php if (!$bekleyen): ?><p class="bos-durum">Teslim bekleyen satın alma siparişi yok.</p><?php else: ?>
<div class="tablo-kap"><table class="cetvel">
  <thead><tr><th>Sipariş no</th><th>Tedarikçi</th><th>Beklenen</th><th>Bekleyen</th></tr></thead>
  <tbody><?php foreach ($bekleyen as $b): $gecikti = $b['beklenen_tarih'] && $b['beklenen_tarih'] < $bugun; ?>
    <tr><td class="kod"><a href="<?= e(url('/satin-alma/goster?id=' . (int)$b['id'])) ?>"><?= e($b['belge_no']) ?></a></td><td><?= e($b['unvan']) ?></td>
      <td><?= $b['beklenen_tarih'] ? e(date('d.m.Y', strtotime($b['beklenen_tarih']))) . ($gecikti ? ' <span class="rozet engelli">Gecikti</span>' : '') : '—' ?></td>
      <td><?= (int)$b['bekleyen_kalem'] ?> kalem<?= $b['durum'] === 'kismi' ? ' <small class="soluk">(kısmen)</small>' : '' ?></td>
    </tr>
  <?php endforeach; ?></tbody>
</table></div>
<?php endif; ?>

<p class="aksiyonlar">
  <?php if (can('satinalma.yonet')): ?><a class="ana-dugme kucuk" href="<?= e(url('/satin-alma/yeni')) ?>">+ Yeni satın alma siparişi</a>
  <?php if ($kritik > 0): ?><a class="ikincil kucuk" href="<?= e(url('/satin-alma/yeni?oneri=1')) ?>">Kritik stoktan sipariş öner (<?= (int)$kritik ?> ürün)</a><?php endif; ?><?php endif; ?>
  <a class="ikincil kucuk" href="<?= e(url('/satin-alma')) ?>">Tüm siparişler</a>
</p>
