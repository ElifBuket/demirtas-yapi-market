<?php use App\Services\Barkod128; ?>
<p class="yazdirma-gizle">Ürün rafına ya da kutusuna yapıştırmak için yazdırın. Çubuklu barkod, Mal kabul ekranındaki "Barkod fotoğrafı yükle" ile (ya da barkod okuyucu cihazla) okunur.</p>
<div class="aksiyonlar yazdirma-gizle">
  <button type="button" class="ana-dugme" onclick="window.print()">Yazdır</button>
  <a class="ikincil" href="<?= e(url('/urunler/duzenle?id=' . (int)$u['id'])) ?>">Ürün kartına dön</a>
</div>
<div class="etiket-liste">
  <?php if (Barkod128::uygun((string)$u['stok_kodu'])): ?>
  <figure class="etiket">
    <figcaption class="etiket-ad"><?= e($u['ad']) ?></figcaption>
    <?= Barkod128::svg((string)$u['stok_kodu']) ?>
    <div class="etiket-kod"><?= e($u['stok_kodu']) ?></div>
    <div class="etiket-not">Stok kodu</div>
  </figure>
  <?php endif; ?>
  <?php if (!empty($u['barkod']) && Barkod128::uygun((string)$u['barkod'])): ?>
  <figure class="etiket">
    <figcaption class="etiket-ad"><?= e($u['ad']) ?></figcaption>
    <?= Barkod128::svg((string)$u['barkod']) ?>
    <div class="etiket-kod"><?= e($u['barkod']) ?></div>
    <div class="etiket-not">Barkod numarası</div>
  </figure>
  <?php endif; ?>
</div>
