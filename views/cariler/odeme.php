<?php if ($hata): ?><p class="hata" role="alert"><?= e($hata) ?></p><?php endif; ?>
<p class="giris-metin"><?= e($c['kod']) ?> · <?= e($c['unvan']) ?> · Borcumuz: <strong><?= e(\App\Services\Hesap::goster(max(0, -$bakiye))) ?> ₺</strong></p>
<form method="post" action="<?= e(url('/cariler/odeme')) ?>" class="form-blok">
  <?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$c['id'] ?>"><input type="hidden" name="anahtar" value="<?= e($anahtar) ?>">
  <label for="tutar">Ödenen tutar (₺)</label><input id="tutar" name="tutar" value="<?= e($deger['tutar'] ?? '') ?>" inputmode="decimal" required maxlength="16" placeholder="örn. 10.000,00">
  <label for="yontem">Ödeme yöntemi</label>
  <select id="yontem" name="yontem"><?php foreach (['havale' => 'Havale/EFT', 'nakit' => 'Nakit', 'kredi_karti' => 'Kredi kartı', 'cek' => 'Çek', 'senet' => 'Senet'] as $k => $a): ?><option value="<?= $k ?>"<?= ($deger['yontem'] ?? 'havale') === $k ? ' selected' : '' ?>><?= $a ?></option><?php endforeach; ?></select>
  <?php $hesapEtiket = 'Ödemenin çıktığı hesap'; $hesapSecili = $deger['hesap'] ?? ($varsayilanHesap ?? null); include __DIR__ . '/../kasa/hesap_sec.php'; ?>
  <label for="ac">Not (isteğe bağlı)</label><input id="ac" name="aciklama" value="<?= e($deger['aciklama'] ?? '') ?>" maxlength="120">
  <div class="satir"><button class="ana-dugme" type="submit">Ödemeyi kaydet</button><a class="ikincil" href="<?= e(url('/cariler/goster?id=' . (int)$c['id'])) ?>">Vazgeç</a></div>
</form>

<h2>Son ödemeler</h2>
<?php if (!$odemeler): ?>
  <p class="bos-durum">Bu tedarikçiye henüz ödeme yapılmadı.</p>
<?php else: ?>
<div class="tablo-kap">
<table class="cetvel">
  <thead><tr><th>Tarih</th><th>Açıklama</th><th class="sayi">Tutar</th><th>Durum</th></tr></thead>
  <tbody>
  <?php foreach ($odemeler as $o): ?>
    <tr>
      <td class="kod"><?= e(date('d.m.Y', strtotime($o['tarih']))) ?></td>
      <td><?= e($o['aciklama']) ?></td>
      <td class="sayi"><?= e(tl($o['tutar'])) ?> ₺</td>
      <td>
        <?php if ($o['iptal_tarih']): ?>
          <span class="rozet engelli">İptal</span> <small><?= e(date('d.m.Y', strtotime($o['iptal_tarih']))) ?> · <?= e($o['iptal_neden']) ?></small>
        <?php elseif (can('siparis.onayla')): ?>
          <form method="post" action="<?= e(url('/cariler/odeme-iptal')) ?>" class="satir-form" data-onay="Bu ödeme iptal edilsin mi? Tedarikçi hesabına ters kayıt yazılır.">
            <?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$c['id'] ?>"><input type="hidden" name="hareket_id" value="<?= (int)$o['id'] ?>">
            <input name="neden" placeholder="İptal nedeni" required minlength="5" maxlength="200" aria-label="İptal nedeni">
            <button class="ikincil kucuk" type="submit">İptal et</button>
          </form>
        <?php else: ?>Geçerli<?php endif; ?>
      </td>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table>
</div>
<?php endif; ?>
