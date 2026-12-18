<?php /** Kasa/banka hesabı seçimi. Beklenen: $hesaplar (aktif hesaplar), $hesapSecili (id|null), $hesapEtiket */ ?>
<?php if (!empty($hesaplar)): ?>
  <label for="hesap"><?= e($hesapEtiket ?? 'Kasa / banka hesabı') ?></label>
  <select id="hesap" name="hesap_id">
    <option value="">Hesaba işleme (kayıt tutma)</option>
    <?php foreach ($hesaplar as $h): ?><option value="<?= (int)$h['id'] ?>" data-tur="<?= e($h['tur']) ?>"<?= (int)($hesapSecili ?? 0) === (int)$h['id'] ? ' selected' : '' ?>><?= e($h['ad']) ?> (<?= $h['tur'] === 'kasa' ? 'kasa' : 'banka' ?>)</option><?php endforeach; ?>
  </select>
<?php endif; ?>
