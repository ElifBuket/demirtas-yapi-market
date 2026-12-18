<p><a href="<?= e(url('/cariler/goster?id=' . (int)$c['id'])) ?>">← <?= e($c['unvan']) ?> kartına dön</a></p>
<?php if (!$liste): ?>
  <p class="bos-durum">Bu müşterinin vadesi geçmiş açık faturası yok; hatırlatma gerekmiyor.</p>
<?php else: ?>
<p>Aşağıdaki metin vadesi geçmiş faturalardan otomatik hazırlandı. Sistem mesaj <b>göndermez</b>: metni kopyalayıp WhatsApp, e-posta veya SMS ile siz iletirsiniz.</p>
<div class="tablo-kap"><table class="cetvel">
  <thead><tr><th>Fatura</th><th>Vade</th><th class="sayi">Geciken gün</th><th class="sayi">Kalan</th></tr></thead>
  <tbody><?php foreach ($liste as $g): ?>
    <tr><td class="kod"><?= e($g['belge_no']) ?></td><td><?= e(date('d.m.Y', strtotime($g['vade']))) ?></td><td class="sayi"><?= e($g['gun']) ?></td><td class="sayi"><?= e(\App\Services\Hesap::goster($g['kalan'])) ?></td></tr>
  <?php endforeach; ?></tbody>
</table></div>
<div class="hatirlatma-kutu">
  <label for="metin">Hazır mesaj</label>
  <textarea id="metin" class="hatirlatma-metin" rows="12" readonly><?= e($metin) ?></textarea>
</div>
<div class="satir">
  <button type="button" class="ana-dugme" data-kopyala="metin">Metni kopyala</button>
  <?php if ($wa): ?><a class="ikincil" href="<?= e($wa) ?>" target="_blank" rel="noopener noreferrer">WhatsApp'ta aç</a><?php else: ?><span class="not">Telefon numarası geçerli değil; WhatsApp bağlantısı yok.</span><?php endif; ?>
  <button type="button" class="ikincil" data-yazdir>Yazdır</button>
</div>
<?php endif; ?>
