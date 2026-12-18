<p class="yazdirma-gizle"><button class="ikincil kucuk" type="button" data-yazdir>Yazdır</button></p>
<h2 class="yazdirma-baslik"><?= e(\App\Core\Config::env('FIRMA_UNVAN', 'Demirtaş Yapı Market')) ?></h2>
<?php if (!empty($iptal)): ?><p class="hata" role="status"><strong>İPTAL EDİLDİ</strong> (<?= e(date('d.m.Y', strtotime($iptal['tarih']))) ?>): <?= e($iptal['neden']) ?></p><?php endif; ?>
<p class="giris-metin"><?= e($f['cari_kod']) ?> · <?= e($f['unvan']) ?><?= $f['vkn'] ? ' · VKN ' . e($f['vkn']) : '' ?> · Sipariş <a href="<?= e(url('/siparisler/goster?id=' . (int)$f['siparis_id'])) ?>"><?= e($f['siparis_no']) ?></a></p>
<p>Tarih: <?= e(date('d.m.Y', strtotime($f['tarih']))) ?> · Vade: <?= e(date('d.m.Y', strtotime($f['vade_tarihi']))) ?> · ETTN: <span class="kod"><?= e($f['ettn']) ?></span></p>
<div class="tablo-kap"><table class="cetvel">
  <thead><tr><th>#</th><th>Ürün</th><th class="sayi">Miktar</th><th class="sayi">Fiyat</th><th class="sayi">Brüt</th><th class="sayi">İskonto</th><th class="sayi">Genel isk.</th><th class="sayi">KDV %</th><th class="sayi">Matrah</th></tr></thead>
  <tbody>
  <?php foreach ($kalemler as $k): ?>
    <tr>
      <td><?= (int)$k['sira'] ?></td><td><span class="kod"><?= e($k['stok_kodu']) ?></span> <?= e($k['ad']) ?></td>
      <td class="sayi"><?= e(miktar($k['miktar'])) ?> <?= e($k['temel_birim']) ?></td><td class="sayi"><?= e(fiyat_goster($k['fiyat'])) ?></td>
      <td class="sayi"><?= e(tl($k['brut'])) ?></td><td class="sayi"><?= e(tl($k['iskonto'])) ?></td><td class="sayi"><?= e(tl($k['genel_iskonto'])) ?></td>
      <td class="sayi"><?= (int)$k['kdv_orani'] ?></td><td class="sayi"><?= e(tl($k['matrah'])) ?></td>
    </tr>
  <?php endforeach; ?>
  </tbody>
  <tfoot>
    <tr><th colspan="8" scope="row">Matrah</th><td class="sayi"><?= e(tl($f['matrah'])) ?></td></tr>
    <?php foreach ($gruplar as $g): ?><tr><th colspan="8" scope="row">KDV %<?= (int)$g['kdv_orani'] ?> (matrah <?= e(tl($g['matrah'])) ?>)</th><td class="sayi"><?= e(tl($g['kdv'])) ?></td></tr><?php endforeach; ?>
    <tr><th colspan="8" scope="row">Genel toplam (<?= e($f['para_birimi']) ?>)</th><td class="sayi"><strong><?= e(tl($f['toplam'])) ?></strong></td></tr>
    <tr><th colspan="8" scope="row">Kalan borç</th><td class="sayi"><strong><?= e(\App\Services\Hesap::goster($kalan)) ?></strong></td></tr>
  </tfoot>
</table></div>
<h2>Ödemeler</h2>
<?php if (!$odemeler): ?><p class="bos-durum">Bu faturaya henüz ödeme mahsup edilmedi.</p><?php else: ?>
<table class="cetvel dar"><thead><tr><th>Tahsilat</th><th>Tarih</th><th>Yöntem</th><th class="sayi">Tutar</th></tr></thead><tbody>
<?php foreach ($odemeler as $o): ?><tr><td class="kod"><?= e($o['belge_no']) ?></td><td><?= e(date('d.m.Y', strtotime($o['tarih']))) ?></td><td><?= e($o['yontem']) ?></td><td class="sayi"><?= e(tl($o['tutar'])) ?></td></tr><?php endforeach; ?>
</tbody></table>
<?php endif; ?>
<?php if (empty($iptal)): ?><p class="aksiyonlar"><a class="ikincil" href="<?= e(url('/faturalar/xml?id=' . (int)$f['id'])) ?>">e-Fatura XML indir (UBL-TR 1.2)</a></p><?php else: ?><p class="not">İptal edilen faturadan e-Fatura XML üretilmez.</p><?php endif; ?>
<?php if (can('tahsilat.gir') && $kalan > 0): ?><p class="aksiyonlar"><a class="ikincil" href="<?= e(url('/tahsilatlar/yeni?cari=' . (int)$f['cari_id'])) ?>">Tahsilat gir</a></p><?php endif; ?>

<?php if ($iadeler): ?>
<h2>Satış iadeleri</h2>
<div class="tablo-kap"><table class="cetvel dar"><thead><tr><th>İade no</th><th>Tarih</th><th>Neden</th><th class="sayi">Tutar</th><th>e-İade</th></tr></thead><tbody>
<?php foreach ($iadeler as $i): ?><tr><td class="kod"><?= e($i['belge_no']) ?></td><td><?= e(date('d.m.Y', strtotime($i['tarih']))) ?></td><td><?= e($i['neden']) ?></td><td class="sayi"><?= e(tl($i['toplam'])) ?></td><td><a href="<?= e(url('/iadeler/xml?id=' . (int)$i['id'])) ?>">XML indir</a></td></tr><?php endforeach; ?>
</tbody></table></div>
<?php endif; ?>
<?php $iadeAcik = array_sum($iade_kalan) > 0; if (empty($iptal) && can('siparis.onayla') && $iadeAcik): ?>
<h2>Satış iadesi (alacak dekontu)</h2>
<p class="giris-metin">Müşteri malı iade ettiyse iade edilen miktarı yazın. Mal seçilen depoya geri girer, müşteri carisine alacak yazılır ve faturanın kalan borcu düşer. Ödenmiş tutar varsa fazlası müşterinin avansına döner.</p>
<form method="post" action="<?= e(url('/faturalar/iade')) ?>" class="form-blok genis" data-onay="Satış iadesi kaydedilecek. Emin misiniz?">
  <?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$f['id'] ?>"><input type="hidden" name="anahtar" value="<?= e($iade_anahtar) ?>">
  <div class="tablo-kap"><table class="cetvel"><thead><tr><th>Ürün</th><th class="sayi">Satılan</th><th class="sayi">İade edilebilir</th><th>İade miktarı</th></tr></thead><tbody>
  <?php foreach ($kalemler as $k): $ik = $iade_kalan[(int)$k['id']] ?? 0; ?>
    <tr><td><?= e($k['stok_kodu']) ?> <?= e($k['ad']) ?></td><td class="sayi"><?= e(\App\Services\Birim::goster(\App\Services\Birim::fromDecimal((string)$k['miktar']))) ?> <?= e($k['temel_birim']) ?></td><td class="sayi"><?= e(\App\Services\Birim::goster($ik)) ?></td>
      <td><?php if ($ik > 0): ?><input name="miktar[<?= (int)$k['id'] ?>]" inputmode="decimal" maxlength="14" class="dar" placeholder="0" aria-label="<?= e($k['stok_kodu']) ?> iade miktarı"><?php else: ?><span class="soluk">tamamı iade</span><?php endif; ?></td></tr>
  <?php endforeach; ?></tbody></table></div>
  <label for="iade-depo">Mal hangi depoya girsin?</label>
  <select id="iade-depo" name="depo"><?php foreach ($depolar as $d): ?><option value="<?= (int)$d['id'] ?>"><?= e($d['ad']) ?></option><?php endforeach; ?></select>
  <label for="iade-neden">İade nedeni</label><input id="iade-neden" name="neden" required minlength="5" maxlength="200" placeholder="örn. hasarlı ürün, yanlış sipariş">
  <div class="satir"><button class="ana-dugme" type="submit">İadeyi kaydet</button></div>
</form>
<?php endif; ?>

<?php if (empty($iptal) && can('siparis.onayla') && !$iadeler): ?>
<h2>Faturayı iptal et</h2>
<p class="giris-metin">Fatura silinmez. Cari hesaba ters kayıt yazılır, irsaliyeler yeniden faturalanabilir. İptal nedeni işlem kaydına yazılır.<?php if ($odemeler): ?> Bu faturaya mahsup edilmiş tahsilat varsa mahsup geri alınır ve tutar müşterinin avansına döner.<?php endif; ?></p>
<form method="post" action="<?= e(url('/faturalar/iptal')) ?>" class="form-blok genis" data-onay="Bu fatura iptal edilecek. Emin misiniz?">
  <?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$f['id'] ?>">
  <label for="neden">İptal nedeni</label><input id="neden" name="neden" required minlength="5" maxlength="200">
  <div class="satir"><button class="ana-dugme" type="submit">Faturayı iptal et</button></div>
</form>
<?php endif; ?>
