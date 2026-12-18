<?php if ($hata): ?><p class="hata" role="alert"><?= e($hata) ?></p><?php endif; ?>
<?php $v = fn(string $a) => e($deger[$a] ?? ''); $yeni = $u === null; ?>
<div class="urun-sayfa<?= $yeni ? ' yeni' : '' ?>">
<form method="post" action="<?= e(url($yeni ? '/urunler/yeni' : '/urunler/duzenle')) ?>" class="form-blok">
  <?= csrf_field() ?>
  <?php if (!$yeni): ?><input type="hidden" name="id" value="<?= (int)$u['id'] ?>"><?php endif; ?>
  <label for="kod">Stok kodu</label>
  <?php if ($yeni): ?><input id="kod" name="stok_kodu" value="<?= $v('stok_kodu') ?>" required maxlength="20" autocomplete="off">
  <?php else: ?><input id="kod" value="<?= e($u['stok_kodu']) ?>" disabled><?php endif; ?>
  <label for="ad">Ürün adı</label><input id="ad" name="ad" value="<?= $v('ad') ?>" required maxlength="200">
  <label for="kat">Kategori</label><input id="kat" name="kategori" value="<?= $v('kategori') ?>" required maxlength="40" list="kat-liste">
  <datalist id="kat-liste"><?php foreach (array_column(\App\Core\Db::all('SELECT DISTINCT kategori FROM urunler ORDER BY kategori'), 'kategori') as $k): ?><option value="<?= e($k) ?>"><?php endforeach; ?></datalist>
  <label for="birim">Temel birim (stok bu birimde tutulur)</label>
  <?php if ($yeni): ?>
    <select id="birim" name="temel_birim" required><?php foreach ($birimler as $b): ?><option value="<?= e($b) ?>"<?= ($deger['temel_birim'] ?? 'adet') === $b ? ' selected' : '' ?>><?= e($b) ?></option><?php endforeach; ?></select>
  <?php else: ?><input id="birim" value="<?= e($u['temel_birim']) ?>" disabled><?php endif; ?>
  <label for="alis">Alış fiyatı (KDV hariç, ₺)</label><input id="alis" name="alis_fiyati" value="<?= $v('alis_fiyati') ?>" inputmode="decimal" maxlength="16" placeholder="örn. 180,50">
  <label for="satis">Satış fiyatı (KDV hariç, ₺)</label><input id="satis" name="satis_fiyati" value="<?= $v('satis_fiyati') ?>" inputmode="decimal" maxlength="16" placeholder="örn. 1.250,50">
  <label for="kdv">KDV oranı</label>
  <select id="kdv" name="kdv_orani"><?php foreach ([20, 10, 1, 0] as $k): ?><option value="<?= $k ?>"<?= (int)($deger['kdv_orani'] ?? 20) === $k ? ' selected' : '' ?>>%<?= $k ?></option><?php endforeach; ?></select>
  <label for="kritik">Kritik stok seviyesi (temel birimde)</label><input id="kritik" name="kritik_stok" value="<?= $v('kritik_stok') ?>" inputmode="decimal" maxlength="14">
  <label for="barkod">Barkod (8-14 rakam)</label><input id="barkod" name="barkod" value="<?= $v('barkod') ?>" inputmode="numeric" maxlength="14" autocomplete="off">
  <label for="ted">Ana tedarikçi</label>
  <select id="ted" name="tedarikci_cari_id" data-ara><option value="">Seçilmedi</option>
    <?php foreach ($tedarikciler as $t): ?><option value="<?= (int)$t['id'] ?>"<?= (int)($deger['tedarikci_cari_id'] ?? 0) === (int)$t['id'] ? ' selected' : '' ?>><?= e($t['unvan']) ?> (<?= e($t['kod']) ?>)</option><?php endforeach; ?></select>
  <?php if (!$yeni): ?>
    <label class="onay"><input type="checkbox" name="aktif" value="1"<?= (int)($deger['aktif'] ?? 1) ? ' checked' : '' ?>> Aktif (kapatırsanız ürün listelerde ve sipariş ekranında görünmez; geçmiş kayıtlar silinmez)</label>
  <?php endif; ?>
  <div class="satir"><button class="ana-dugme" type="submit">Kaydet</button><a class="ikincil" href="<?= e(url('/stok')) ?>">Vazgeç</a></div>
</form>
<?php if (!$yeni): ?>
<div class="urun-yan">
<?php endif; ?>

<?php if (!$yeni): $gorsel = \App\Services\UrunGorsel::adres((int)$u['id']); ?>
<p><a class="ikincil" href="<?= e(url('/urunler/etiket?id=' . (int)$u['id'])) ?>">Barkod etiketi yazdır</a></p>
<h2>Ürün görseli</h2>
<div class="urun-gorsel-kutu">
  <?php if ($gorsel): ?><img src="<?= e($gorsel) ?>" alt="<?= e($u['ad']) ?>" class="urun-gorsel"><?php else: ?><div class="urun-gorsel bos" aria-hidden="true">Görsel yok</div><?php endif; ?>
  <div>
    <form method="post" action="<?= e(url('/urunler/gorsel')) ?>" enctype="multipart/form-data" class="gorsel-form">
      <?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$u['id'] ?>">
      <label for="dosya">Görsel seçin (JPG, PNG, GIF, WEBP · en çok 2 MB)</label>
      <input id="dosya" name="dosya" type="file" accept="image/jpeg,image/png,image/gif,image/webp" required>
      <button class="ikincil" type="submit"><?= $gorsel ? 'Görseli değiştir' : 'Görseli yükle' ?></button>
    </form>
    <?php if ($gorsel): ?><form method="post" action="<?= e(url('/urunler/gorsel-sil')) ?>" data-onay="Ürün görseli silinsin mi?"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$u['id'] ?>"><button class="ikincil kucuk" type="submit">Görseli sil</button></form><?php endif; ?>
    <p class="not">Görsel küçültülüp JPEG olarak saklanır.</p>
  </div>
</div>

<h2>Alt birimler</h2>
<p class="giris-metin">Örnek: 1 palet = 40 torba. Satış ve stok ekranlarında bu birimlerle de miktar girilebilir.</p>
<?php if ($cevrimler): ?><ul><?php foreach ($cevrimler as $c): ?><li>1 <?= e($c['alt_birim']) ?> = <?= e($c['pay']) ?><?= (int)$c['payda'] !== 1 ? '/' . e($c['payda']) : '' ?> <?= e($u['temel_birim']) ?></li><?php endforeach; ?></ul><?php endif; ?>
<form method="post" action="<?= e(url('/urunler/cevrim')) ?>" class="form-blok">
  <?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$u['id'] ?>">
  <label for="ab">Alt birim</label>
  <select id="ab" name="alt_birim"><?php foreach ($birimler as $b): if ($b === $u['temel_birim']) continue; ?><option value="<?= e($b) ?>"><?= e($b) ?></option><?php endforeach; ?></select>
  <label for="pay">1 alt birim = (pay / payda) × <?= e($u['temel_birim']) ?></label>
  <div class="satir"><input id="pay" name="pay" type="number" min="1" value="1" class="dar" aria-label="Pay"> / <input name="payda" type="number" min="1" value="1" class="dar" aria-label="Payda"></div>
  <div class="satir"><button class="ana-dugme" type="submit">Çevrim ekle</button></div>
</form>
<?php endif; ?>
<?php if (!$yeni): ?>
<h2>Fiyat geçmişi</h2>
<?php if (!$fiyatGecmisi): ?>
  <p class="bos-durum">Bu üründe henüz fiyat değişikliği yapılmadı.</p>
<?php else: ?>
<div class="tablo-kap"><table class="cetvel">
  <thead><tr><th>Tarih</th><th class="sayi">Alış (eski → yeni)</th><th class="sayi">Satış (eski → yeni)</th><th>Değiştiren</th></tr></thead>
  <tbody>
  <?php foreach ($fiyatGecmisi as $g): $f = fn($v) => $v === null ? "—" : fiyat_goster((string)$v); ?>
    <tr>
      <td><?= e(date('d.m.Y H:i', strtotime($g['zaman']))) ?></td>
      <td class="sayi"><?= e($f($g['alis_eski'])) ?> → <?= e($f($g['alis_yeni'])) ?></td>
      <td class="sayi"><?= e($f($g['satis_eski'])) ?> → <?= e($f($g['satis_yeni'])) ?></td>
      <td><?= e($g['kullanici_adi'] ?? '') ?></td>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table></div>
<?php endif; ?>
</div>
<?php endif; ?>
</div>
