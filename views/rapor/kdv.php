<?php $g = fn(int $v) => \App\Services\Hesap::goster($v); ?>
<form method="get" action="<?= e(url('/rapor/kdv')) ?>" class="filtre">
  <label for="bas">Başlangıç</label><input id="bas" type="date" name="bas" value="<?= e($bas) ?>">
  <label for="bit">Bitiş</label><input id="bit" type="date" name="bit" value="<?= e($bit) ?>">
  <button class="ana-dugme kucuk" type="submit">Göster</button>
  <a class="ikincil kucuk" href="<?= e(url('/rapor/kdv/csv?bas=' . $bas . '&bit=' . $bit)) ?>">Excel/CSV indir</a>
</form>
<p class="sonuc-ozet"><?= e(date('d.m.Y', strtotime($bas))) ?> – <?= e(date('d.m.Y', strtotime($bit))) ?> · <?= e($k['fatura_sayisi']) ?> satış faturası, <?= e($k['tedarikci_fatura_sayisi']) ?> tedarikçi faturası</p>
<h2>Satış KDV'si (oran bazında)</h2>
<div class="tablo-kap"><table class="cetvel">
  <thead><tr><th>Oran</th><th class="sayi">Matrah</th><th class="sayi">KDV</th><th class="sayi">İade matrah</th><th class="sayi">İade KDV</th><th class="sayi">Net matrah</th><th class="sayi">Net KDV</th></tr></thead>
  <tbody><?php foreach ($k['oranlar'] as $o => $v): ?>
    <tr><td>%<?= (int)$o ?></td><td class="sayi"><?= e($g($v['matrah'])) ?></td><td class="sayi"><?= e($g($v['kdv'])) ?></td><td class="sayi"><?= e($g($v['iade_matrah'])) ?></td><td class="sayi"><?= e($g($v['iade_kdv'])) ?></td><td class="sayi"><?= e($g($v['net_matrah'])) ?></td><td class="sayi"><?= e($g($v['net_kdv'])) ?></td></tr>
  <?php endforeach; ?></tbody>
  <tfoot><tr><th>Toplam</th><td></td><td></td><td></td><td></td><th class="sayi"><?= e($g($k['satis_matrah'])) ?></th><th class="sayi"><?= e($g($k['satis_kdv'])) ?></th></tr></tfoot>
</table></div>
<h2>Özet</h2>
<table class="cetvel dar"><tbody>
  <tr><td>Hesaplanan KDV (satış, iadeler düşülmüş)</td><td class="sayi"><?= e($g($k['satis_kdv'])) ?></td></tr>
  <tr><td>İndirilecek KDV (tedarikçi faturaları)</td><td class="sayi"><?= e($g($k['alis_kdv'])) ?></td></tr>
  <tr><th scope="row"><?= $k['odenecek'] >= 0 ? 'Ödenecek KDV (tahmini)' : 'Devreden KDV (tahmini)' ?></th><th class="sayi"><?= e($g(abs($k['odenecek']))) ?></th></tr>
</tbody></table>
<p class="not">Yalnızca TL faturalar ve iptal edilmemiş belgeler. Alış tarafı sistemde girilen tedarikçi faturalarını kapsar; girilmeyen alışlar dahil değildir. Bu tablo muhasebeci için hazırlık özetidir, resmî KDV beyannamesinin yerine geçmez.</p>
