<form class="filtre" method="get" action="<?= e(url('/satiscilar')) ?>">
  <label for="bas">Başlangıç</label><input id="bas" type="date" name="bas" value="<?= e($bas) ?>">
  <label for="bit">Bitiş</label><input id="bit" type="date" name="bit" value="<?= e($bit) ?>">
  <button class="ana-dugme kucuk" type="submit">Göster</button>
</form>
<p class="not">Dönem: <?= e(date('d.m.Y', strtotime($bas))) ?> – <?= e(date('d.m.Y', strtotime($bit))) ?>. Sipariş ve fatura tutarları KDV dahildir; iptal edilen faturalar, iptal siparişler ve karşılıksız çıkan tahsilatlar sayılmaz. Faturada yalnızca TL belgeler toplanır. Açık bakiye dönemden bağımsız, bugünkü durumdur.</p>
<div class="tablo-kap"><table class="cetvel">
  <thead><tr><th>Satışçı</th><th class="sayi">Müşteri</th><th class="sayi">Sipariş (adet)</th><th class="sayi">Sipariş tutarı</th><th class="sayi">Fatura</th><th class="sayi">Tahsilat</th><th class="sayi">Açık bakiye</th></tr></thead>
  <tbody><?php foreach ($satirlar as $r): ?>
    <tr><td><?= e($r['ad']) ?></td><td class="sayi"><?= (int)$r['musteri'] ?></td><td class="sayi"><?= (int)$r['siparis_adet'] ?></td>
      <td class="sayi"><?= e(\App\Services\Hesap::goster($r['siparis_tutar'])) ?></td><td class="sayi"><?= e(\App\Services\Hesap::goster($r['fatura_tutar'])) ?></td>
      <td class="sayi"><?= e(\App\Services\Hesap::goster($r['tahsilat_tutar'])) ?></td><td class="sayi"><?= e(\App\Services\Hesap::goster($r['acik_bakiye'])) ?></td></tr>
  <?php endforeach; ?></tbody>
</table></div>

<h2>Müşteri toplu devri</h2>
<p>Bir satışçının tüm cari kartlarını (örneğin işten ayrılan ya da bölge değiştiren) başka bir satışçıya tek işlemle aktarır. Yalnızca "satışçı" bilgisi değişir; bakiye, sipariş ve faturalar aynı kalır. İşlem, işlem kaydına yazılır.</p>
<form method="post" action="<?= e(url('/satiscilar/devir')) ?>" class="kart-form" data-onay="Seçilen satışçının tüm cari kartları hedef satışçıya aktarılacak. Emin misiniz?">
  <?= csrf_field() ?>
  <div class="izgara">
    <div class="alan"><label for="kaynak">Kimden</label>
      <select id="kaynak" name="kaynak" required>
        <option value="">Seçin…</option>
        <?php if ($atanmamis > 0): ?><option value="0">Satışçısı atanmamış (<?= (int)$atanmamis ?> cari)</option><?php endif; ?>
        <?php foreach ($satiscilar as $s): ?><option value="<?= (int)$s['id'] ?>"><?= e($s['ad']) ?> (<?= (int)$s['cari'] ?> cari)</option><?php endforeach; ?>
      </select></div>
    <div class="alan"><label for="hedef">Kime</label>
      <select id="hedef" name="hedef" required><option value="">Seçin…</option>
        <?php foreach ($satiscilar as $s): ?><option value="<?= (int)$s['id'] ?>"><?= e($s['ad']) ?></option><?php endforeach; ?></select></div>
  </div>
  <div class="satir"><button class="ana-dugme" type="submit">Carileri aktar</button></div>
</form>
