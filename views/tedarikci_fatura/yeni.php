<?php if ($hata): ?><p class="hata" role="alert"><?= e($hata) ?></p><?php endif; ?>
<p>Tedarikçiden gelen faturayı girin. Bir siparişe bağlarsanız fatura, o siparişte kabul edilen malla karşılaştırılır (üç yönlü eşleştirme). Tutarlar faturadaki gibi, KDV hariç matrah ve KDV tutarı ayrı yazılır.</p>
<form method="post" action="<?= e(url('/tedarikci-faturalari/yeni')) ?>" class="form-blok">
  <?= csrf_field() ?><input type="hidden" name="anahtar" value="<?= e($anahtar) ?>">
  <label for="tedarikci">Tedarikçi</label>
  <select id="tedarikci" name="tedarikci" required><option value="">Seçin</option><?php foreach ($tedarikciler as $t): ?><option value="<?= (int)$t['id'] ?>"<?= (string)($deger['tedarikci'] ?? '') === (string)$t['id'] ? ' selected' : '' ?>><?= e($t['unvan']) ?> (<?= e($t['kod']) ?>)</option><?php endforeach; ?></select>
  <label for="siparis">Bağlı sipariş (isteğe bağlı)</label>
  <select id="siparis" name="siparis"><option value="">Siparişe bağlama</option><?php foreach ($siparisler as $s): ?><option value="<?= (int)$s['id'] ?>"<?= (string)($deger['siparis'] ?? '') === (string)$s['id'] ? ' selected' : '' ?>><?= e($s['belge_no']) ?> · <?= e(date('d.m.Y', strtotime($s['tarih']))) ?></option><?php endforeach; ?></select>
  <label for="belge_no">Fatura numarası</label><input id="belge_no" name="belge_no" value="<?= e($deger['belge_no'] ?? '') ?>" required maxlength="40">
  <label for="tarih">Fatura tarihi</label><input id="tarih" name="tarih" type="date" value="<?= e($deger['tarih'] ?? date('Y-m-d')) ?>" required>
  <label for="vade">Vade tarihi</label><input id="vade" name="vade" type="date" value="<?= e($deger['vade'] ?? date('Y-m-d', strtotime('+30 days'))) ?>" required>
  <label for="matrah">Matrah (KDV hariç, ₺)</label><input id="matrah" name="matrah" value="<?= e($deger['matrah'] ?? '') ?>" required inputmode="decimal" maxlength="16" placeholder="örn. 12.500,00">
  <label for="kdv">KDV tutarı (₺)</label><input id="kdv" name="kdv" value="<?= e($deger['kdv'] ?? '') ?>" inputmode="decimal" maxlength="16" placeholder="örn. 2.500,00">
  <label for="aciklama">Not (isteğe bağlı)</label><input id="aciklama" name="aciklama" value="<?= e($deger['aciklama'] ?? '') ?>" maxlength="200">
  <div class="satir"><button class="ana-dugme" type="submit">Faturayı kaydet</button><a class="ikincil" href="<?= e(url('/tedarikci-faturalari')) ?>">Vazgeç</a></div>
</form>
