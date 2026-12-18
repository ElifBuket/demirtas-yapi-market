<?php
$durumlar = ['acik' => 'Açık', 'kismi' => 'Kısmen geldi', 'tamamlandi' => 'Tamamlandı', 'iptal' => 'İptal'];
$kabulAcik = in_array($s['durum'], ['acik', 'kismi'], true);
$gecikti = $kabulAcik && $s['beklenen_tarih'] && $s['beklenen_tarih'] < date('Y-m-d');
use App\Services\{Birim, SatinAlma};
?>
<p class="giris-metin"><?= e($s['tedarikci_kod']) ?> · <?= e($s['unvan']) ?> · <?= e(date('d.m.Y', strtotime($s['tarih']))) ?> · <span class="rozet"><?= e($durumlar[$s['durum']] ?? $s['durum']) ?></span>
  <?php if ($s['beklenen_tarih']): ?> · Beklenen: <?= e(date('d.m.Y', strtotime($s['beklenen_tarih']))) ?><?= $gecikti ? ' <span class="rozet engelli">Gecikti</span>' : '' ?><?php endif; ?></p>
<?php if ($s['aciklama']): ?><p class="not">Not: <?= e($s['aciklama']) ?></p><?php endif; ?>
<?php $kabulForm = $kabulAcik && can('satinalma.yonet'); ?>
<?php if ($kabulForm): ?>
<form method="post" action="<?= e(url('/satin-alma/kabul')) ?>" id="kabul-formu">
  <?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$s['id'] ?>"><input type="hidden" name="anahtar" value="<?= e($anahtar) ?>">
<?php endif; ?>
<div class="tablo-kap"><table class="cetvel">
  <thead><tr><th>#</th><th>Ürün</th><th class="sayi">Sipariş</th><th class="sayi">Gelen</th><th class="sayi">Kalan</th><th class="sayi">Fiyat (KDV hariç)</th><?php if ($kabulForm): ?><th>Şimdi gelen</th><?php endif; ?></tr></thead>
  <tbody><?php foreach ($kalemler as $k): $kalan = SatinAlma::kalan($k); ?>
    <tr><td><?= (int)$k['sira'] ?></td><td><?= e($k['stok_kodu']) ?> <?= e($k['ad']) ?></td>
      <td class="sayi"><?= e(Birim::goster(Birim::fromDecimal((string)$k['miktar']))) ?> <?= e($k['temel_birim']) ?></td>
      <td class="sayi"><?= e(Birim::goster(Birim::fromDecimal((string)$k['gelen']))) ?></td>
      <td class="sayi"><strong><?= e(Birim::goster($kalan)) ?></strong></td>
      <td class="sayi"><?= e(fiyat_goster((string)$k['fiyat'])) ?></td>
      <?php if ($kabulForm): ?><td><?php if ($kalan > 0): ?><input name="gelen[<?= (int)$k['id'] ?>]" inputmode="decimal" maxlength="14" class="dar" placeholder="0" aria-label="<?= e($k['stok_kodu']) ?> gelen miktar"><?php else: ?><span class="soluk">tamam</span><?php endif; ?></td><?php endif; ?></tr>
  <?php endforeach; ?>
    <tr><th colspan="5" scope="row">Genel toplam (KDV dahil)</th><td class="sayi"><strong><?= e(tl(\App\Services\Hesap::dec($toplam))) ?></strong></td><?php if ($kabulForm): ?><td></td><?php endif; ?></tr>
  </tbody>
</table></div>
<?php if ($kabulForm): ?>
  <div class="kabul-alt">
    <label for="depo">Depo</label>
    <select id="depo" name="depo"><?php foreach ($depolar as $d): ?><option value="<?= (int)$d['id'] ?>"<?= (int)$d['id'] === (int)$s['depo_id'] ? ' selected' : '' ?>><?= e($d['ad']) ?></option><?php endforeach; ?></select>
    <label for="belge">Tedarikçi irsaliye/fatura no</label>
    <input id="belge" name="belge_no" maxlength="40" placeholder="isteğe bağlı">
    <button class="ana-dugme" type="submit">Mal kabulü kaydet</button>
  </div>
</form>
<?php endif; ?>

<?php if ($hareketler): ?>
<h2>Mal kabul kayıtları</h2>
<div class="tablo-kap"><table class="cetvel dar"><thead><tr><th>Tarih</th><th>Açıklama</th><th class="sayi">Tedarikçiye yazılan</th></tr></thead>
  <tbody><?php foreach ($hareketler as $h): ?><tr><td><?= e(date('d.m.Y', strtotime($h['tarih']))) ?></td><td><?= e($h['aciklama']) ?></td><td class="sayi"><?= e(tl($h['alacak'])) ?></td></tr><?php endforeach; ?></tbody></table></div>
<?php endif; ?>

<h2>Fatura eşleştirmesi (sipariş – mal kabul – fatura)</h2>
<div class="tablo-kap"><table class="cetvel dar"><tbody>
  <tr><th scope="row">Sipariş tutarı (KDV dahil)</th><td class="sayi"><?= e(\App\Services\Hesap::goster($eslesme['siparis'])) ?></td></tr>
  <tr><th scope="row">Kabul edilen mal tutarı</th><td class="sayi"><?= e(\App\Services\Hesap::goster($eslesme['kabul'])) ?></td></tr>
  <tr><th scope="row">Faturalanan tutar</th><td class="sayi"><?= e(\App\Services\Hesap::goster($eslesme['fatura'])) ?></td></tr>
  <tr><th scope="row">Fark (fatura − kabul)</th><td class="sayi"><?= e(\App\Services\Hesap::goster($eslesme['fark'])) ?></td></tr>
  <tr><th scope="row">Durum</th><td class="sayi"><?= e(\App\Services\TedarikciFatura::DURUM_YAZI[$eslesme['durum']]) ?></td></tr>
</tbody></table></div>
<?php if ($eslesme['faturalar']): ?>
<div class="tablo-kap"><table class="cetvel dar"><thead><tr><th>Fatura no</th><th>Tarih</th><th>Vade</th><th class="sayi">Tutar</th></tr></thead><tbody>
<?php foreach ($eslesme['faturalar'] as $tf): ?><tr><td class="kod"><?= e($tf['belge_no']) ?></td><td><?= e(date('d.m.Y', strtotime($tf['tarih']))) ?></td><td><?= e(date('d.m.Y', strtotime($tf['vade_tarihi']))) ?></td><td class="sayi"><?= e(\App\Services\Hesap::goster($tf['toplam'])) ?></td></tr><?php endforeach; ?>
</tbody></table></div>
<?php endif; ?>
<?php if ($s['durum'] !== 'iptal' && can('tahsilat.gir')): ?><p class="aksiyonlar"><a class="ikincil kucuk" href="<?= e(url('/tedarikci-faturalari/yeni?siparis=' . (int)$s['id'])) ?>">+ Tedarikçi faturası gir</a></p><?php endif; ?>

<?php if (can('satinalma.yonet') && in_array($s['durum'], ['acik', 'kismi'], true)): ?>
<div class="aksiyonlar">
  <?php if ($s['durum'] === 'acik'): ?>
    <form method="post" action="<?= e(url('/satin-alma/iptal')) ?>" data-onay="Sipariş iptal edilecek. Emin misiniz?"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$s['id'] ?>"><button class="ikincil" type="submit">Siparişi iptal et</button></form>
  <?php else: ?>
    <form method="post" action="<?= e(url('/satin-alma/kapat')) ?>" data-onay="Gelmeyen kalan miktardan vazgeçilecek ve sipariş kapanacak. Emin misiniz?"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$s['id'] ?>"><button class="ikincil" type="submit">Kalanı kapat (gelmeyecek)</button></form>
  <?php endif; ?>
  <a class="ikincil dugme-baglanti" href="<?= e(url('/satin-alma')) ?>">← Siparişlere dön</a>
</div>
<?php else: ?>
<div class="aksiyonlar"><a class="ikincil dugme-baglanti" href="<?= e(url('/satin-alma')) ?>">← Siparişlere dön</a></div>
<?php endif; ?>
