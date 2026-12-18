<form method="get" action="<?= e(url('/iadeler')) ?>" class="filtre" role="search">
  <label for="q">Ara</label>
  <input id="q" name="q" type="search" value="<?= e($q) ?>" placeholder="İade no, fatura no veya müşteri" maxlength="60">
  <label for="bas">Başlangıç</label>
  <input id="bas" name="bas" type="date" value="<?= e($bas) ?>">
  <label for="bit">Bitiş</label>
  <input id="bit" name="bit" type="date" value="<?= e($bit) ?>">
  <button class="ana-dugme kucuk" type="submit">Filtrele</button>
</form>
<p class="sonuc-ozet"><?= e($toplam) ?> iade, toplam <?= e(tl($tutar)) ?> TL (yalnız TL faturalar), sayfa <?= e($sayfa) ?> / <?= e($sayfa_sayisi) ?></p>
<?php if (!$satirlar): ?><p class="bos-durum">Satış iadesi bulunamadı.</p><?php else: ?>
<div class="tablo-kap"><table class="cetvel">
  <thead><tr><th>İade no</th><th>Tarih</th><th>Fatura</th><th>Müşteri</th><th>Neden</th><th class="sayi">Tutar</th><th>e-İade</th></tr></thead>
  <tbody>
  <?php foreach ($satirlar as $i): ?>
    <tr>
      <td class="kod"><?= e($i['belge_no']) ?></td>
      <td><?= e(date('d.m.Y', strtotime($i['tarih']))) ?></td>
      <td class="kod"><a href="<?= e(url('/faturalar/goster?id=' . (int)$i['fatura_id'])) ?>"><?= e($i['fatura_no']) ?></a></td>
      <td><?= e($i['unvan']) ?></td>
      <td><?= e($i['neden']) ?></td>
      <td class="sayi"><?= e(tl($i['toplam'])) ?> <?= e($i['para_birimi']) ?></td>
      <td><a href="<?= e(url('/iadeler/xml?id=' . (int)$i['id'])) ?>">XML indir</a></td>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table></div>
<?php endif; ?>
<?php if ($sayfa_sayisi > 1):
  $kur = fn(int $n) => url('/iadeler') . '?' . http_build_query(array_filter(['q' => $q, 'bas' => $bas, 'bit' => $bit, 'sayfa' => $n], fn($v) => $v !== '' && $v !== null)); ?>
<nav class="sayfalar" aria-label="Sayfalar">
  <?php if ($sayfa > 1): ?><a href="<?= e($kur($sayfa - 1)) ?>">Önceki</a><?php endif; ?>
  <span>Sayfa <?= e($sayfa) ?></span>
  <?php if ($sayfa < $sayfa_sayisi): ?><a href="<?= e($kur($sayfa + 1)) ?>">Sonraki</a><?php endif; ?>
</nav>
<?php endif; ?>
