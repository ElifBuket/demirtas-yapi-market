<?php $turAd = ['acilis' => 'Açılış', 'alis' => 'Alış', 'satis' => 'Satış', 'transfer_giris' => 'Transfer girişi', 'transfer_cikis' => 'Transfer çıkışı', 'sayim' => 'Sayım', 'duzeltme' => 'Düzeltme', 'iade' => 'Satış iadesi']; ?>
<p class="giris-metin"><?= e($urun['stok_kodu']) ?> · temel birim: <?= e($urun['temel_birim']) ?></p>
<table class="cetvel dar">
  <caption>Güncel stok</caption>
  <tbody>
  <?php foreach ($depolar as $d): ?>
    <tr><th scope="row"><?= e($d['ad']) ?></th><td class="sayi"><?= e(\App\Services\Birim::goster($seviyeler[(int)$d['id']])) ?> <?= e($urun['temel_birim']) ?></td></tr>
  <?php endforeach; ?>
  </tbody>
</table>
<?php if (can('stok.duzenle')): ?>
<p class="aksiyonlar">
  <a class="ikincil" href="<?= e(url('/stok/transfer?urun=' . (int)$urun['id'])) ?>">Depolar arası transfer</a>
  <a class="ikincil" href="<?= e(url('/stok/sayim?urun=' . (int)$urun['id'])) ?>">Stok sayımı gir</a>
</p>
<?php endif; ?>
<h2>Ürün ekstresi</h2>
<form method="get" action="<?= e(url('/stok/hareket')) ?>" class="filtre">
  <input type="hidden" name="urun" value="<?= (int)$urun['id'] ?>">
  <label>Başlangıç <input type="date" name="bas" value="<?= e($bas) ?>"></label>
  <label>Bitiş <input type="date" name="bit" value="<?= e($bit) ?>"></label>
  <label>Depo <select name="depo"><option value="0">Tüm depolar</option>
    <?php foreach ($depolar as $d): ?><option value="<?= (int)$d['id'] ?>" <?= $depoId === (int)$d['id'] ? 'selected' : '' ?>><?= e($d['ad']) ?></option><?php endforeach; ?>
  </select></label>
  <button type="submit" class="ana-dugme">Göster</button>
  <a class="ikincil" href="<?= e(url('/stok/hareket?urun=' . (int)$urun['id'] . '&bas=' . $bas . '&bit=' . $bit . '&depo=' . $depoId . '&bicim=csv')) ?>">CSV indir</a>
</form>
<table class="cetvel dar">
  <caption>Dönem özeti (<?= e(date('d.m.Y', strtotime($bas))) ?> – <?= e(date('d.m.Y', strtotime($bit))) ?>)</caption>
  <tbody>
    <tr><th scope="row">Açılış bakiyesi</th><td class="sayi"><?= e(\App\Services\Birim::goster($ozet['acilis'])) ?> <?= e($urun['temel_birim']) ?></td></tr>
    <tr><th scope="row">Toplam giriş</th><td class="sayi">+<?= e(\App\Services\Birim::goster($ozet['giris'])) ?></td></tr>
    <tr><th scope="row">Toplam çıkış</th><td class="sayi">−<?= e(\App\Services\Birim::goster($ozet['cikis'])) ?></td></tr>
    <tr><th scope="row">Kapanış bakiyesi</th><td class="sayi"><strong><?= e(\App\Services\Birim::goster($ozet['kapanis'])) ?> <?= e($urun['temel_birim']) ?></strong></td></tr>
  </tbody>
</table>
<?php if (!$satirlar): ?>
  <p class="bos-durum">Bu dönemde stok hareketi yok.</p>
<?php else: ?>
<?php if ($kesildi): ?><p class="bos-durum">İlk 2000 hareket gösteriliyor; aralığı daraltın.</p><?php endif; ?>
<div class="tablo-kap">
<table class="cetvel">
  <thead><tr><th>Tarih</th><th>Depo</th><th>Hareket</th><th class="sayi">Miktar</th><th class="sayi">Bakiye</th><th>Açıklama</th></tr></thead>
  <tbody>
  <?php foreach ($satirlar as $s): ?>
    <tr>
      <td class="kod"><?= e(date('d.m.Y', strtotime($s['tarih']))) ?></td>
      <td><?= e($s['depo']) ?></td>
      <td><?= e($turAd[$s['tur']] ?? $s['tur']) ?></td>
      <td class="sayi"><?= ($s['milli'] > 0 ? '+' : '') . e(\App\Services\Birim::goster($s['milli'])) ?></td>
      <td class="sayi"><?= e(\App\Services\Birim::goster($s['bakiye'])) ?></td>
      <td><?= e($s['aciklama']) ?></td>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table>
</div>
<?php endif; ?>
