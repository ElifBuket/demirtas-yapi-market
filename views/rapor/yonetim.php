<?php
use App\Services\Hesap;
$g = fn(int $k) => Hesap::goster($k);
$maks = max(1, ...array_column($nakit['gunler'], 'toplam'));
$W = 720; $H = 180; $n = count($nakit['gunler']); $bw = $W / $n;
?>
<section aria-labelledby="ozet-b">
  <h2 id="ozet-b">Bugün (<?= e(date('d.m.Y', strtotime($bugun))) ?>)</h2>
  <div class="kartlar">
    <div class="kart vurgu"><span class="kart-ad">Bugünkü satış</span><span class="kart-ikon" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M7 4v16M7 9l10-2M7 14l10-2"/></svg></span><strong><?= e($g($o['gunluk_satis'])) ?> ₺</strong></div>
    <div class="kart vurgu"><span class="kart-ad">Bu ayki satış</span><span class="kart-ikon" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M3 17l6-6 4 4 8-8M15 7h6v6"/></svg></span><strong><?= e($g($o['aylik_satis'])) ?> ₺</strong></div>
    <div class="kart yesil"><span class="kart-ad">Bugünkü tahsilat</span><span class="kart-ikon" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M3 17l6-6 4 4 8-8M15 7h6v6"/></svg></span><strong><?= e($g($o['gunluk_tahsilat'])) ?> ₺</strong></div>
    <div class="kart yesil"><span class="kart-ad">Bu ayki tahsilat</span><span class="kart-ikon" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M3 17l6-6 4 4 8-8M15 7h6v6"/></svg></span><strong><?= e($g($o['aylik_tahsilat'])) ?> ₺</strong></div>
    <div class="kart yesil"><span class="kart-ad">Toplam alacak (TL müşteriler)</span><span class="kart-ikon" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M7 4v16M7 9l10-2M7 14l10-2"/></svg></span><strong><?= e($g($o['alacak'])) ?> ₺</strong><?php if ($o['alacak_eur'] > 0): ?><small>+ <?= e($g($o['alacak_eur'])) ?> €<?php if ($o['alacak_genel_tl'] !== null): ?> ≈ <?= e($g($o['alacak_eur_tl'])) ?> ₺ (kur <?= e(fiyat_goster(\App\Services\Satis::fiyatDec((int)$o['eur_kur']['kur4']))) ?>, <?= e(date('d.m.Y', strtotime($o['eur_kur']['tarih']))) ?>) · genel toplam <?= e($g($o['alacak_genel_tl'])) ?> ₺<?php else: ?> (kur girilmediği için TL karşılığı gösterilemiyor)<?php endif; ?></small><?php endif; ?></div>
    <div class="kart mavi"><span class="kart-ad">Tedarikçilere borç</span><span class="kart-ikon" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M12 3v18M17 8c0-2-2.2-3-5-3s-5 1-5 3 2 3 5 4 5 2 5 4-2.2 3-5 3-5-1-5-3"/></svg></span><strong><?= e($g($o['borc'])) ?> ₺</strong></div>
    <div class="kart mavi"><span class="kart-ad">Portföydeki çek/senet</span><span class="kart-ikon" aria-hidden="true"><svg viewBox="0 0 24 24"><rect x="3" y="6" width="18" height="12" rx="2"/><path d="M3 10h18"/></svg></span><strong><?= e($g($o['portfoy_cek'])) ?> ₺</strong></div>
    <div class="kart"><span class="kart-ad">Stok değeri (alış fiyatıyla)</span><span class="kart-ikon" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M21 8l-9-5-9 5 9 5z"/><path d="M3 8v8l9 5 9-5"/></svg></span><strong><?= e($g($o['stok_degeri'])) ?> ₺</strong></div>
    <div class="kart<?= $o['kritik_stok'] > 0 ? ' uyari' : '' ?>"><span class="kart-ad">Kritik stok</span><span class="kart-ikon" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M12 3l10 18H2z"/><path d="M12 10v5M12 18v.01"/></svg></span><strong><a href="<?= e(url('/stok?kritik=1')) ?>"><?= e($o['kritik_stok']) ?> ürün</a></strong></div>
    <div class="kart<?= $o['onay_bekleyen'] > 0 ? ' uyari' : '' ?>"><span class="kart-ad">Onay bekleyen sipariş</span><span class="kart-ikon" aria-hidden="true"><svg viewBox="0 0 24 24"><circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/></svg></span><strong><a href="<?= e(url('/siparisler?durum=onay_bekliyor')) ?>"><?= e($o['onay_bekleyen']) ?></a></strong></div>
  </div>
  <?php if ($o['avans'] > 0): ?><p class="not">Alacak toplamına dahil değil: müşterilerin avans bakiyesi <?= e($g($o['avans'])) ?> ₺.</p><?php endif; ?>
</section>

<section aria-labelledby="kar-b">
  <h2 id="kar-b">Ürün bazında kârlılık (<?= e(date('d.m.Y', strtotime($ay_basi))) ?> – bugün)</h2>
  <?php if (!$karlilik): ?><p class="bos-durum">Bu dönemde faturalanmış satış yok.</p><?php else: ?>
  <div class="tablo-kap"><table class="cetvel">
    <thead><tr><th>Ürün</th><th class="sayi">Satılan</th><th class="sayi">Gelir (KDV hariç)</th><th class="sayi">Maliyet</th><th class="sayi">Kâr</th><th class="sayi">Marj</th></tr></thead>
    <tbody><?php foreach ($karlilik as $k): ?>
      <tr><td><?= e($k['stok_kodu']) ?> · <?= e($k['ad']) ?></td><td class="sayi"><?= e(miktar($k['miktar'])) ?></td><td class="sayi"><?= e($g($k['gelir'])) ?></td>
        <?php if ($k['kar'] === null): ?><td class="sayi" colspan="3"><em>Alış fiyatı tanımsız</em></td>
        <?php else: ?><td class="sayi"><?= e($g($k['maliyet'])) ?></td><td class="sayi"><?= e($g($k['kar'])) ?></td><td class="sayi"><?= $k['marj_bp'] === null ? '' : '%' . e(str_replace('.', ',', rtrim(rtrim(number_format($k['marj_bp'] / 100, 1, '.', ''), '0'), '.'))) ?></td><?php endif; ?></tr>
    <?php endforeach; ?></tbody>
  </table></div>
  <p class="not">Maliyet = satılan miktar × ürün kartındaki güncel alış fiyatı (geçmiş alış fiyatları tutulmadığı için tahmindir).</p>
  <?php endif; ?>
</section>

<section aria-labelledby="yas-b">
  <h2 id="yas-b">Fatura vade yaşlandırması</h2>
  <table class="cetvel dar">
    <thead><tr><th>Durum</th><th class="sayi">Tutar (₺)</th></tr></thead>
    <tbody>
      <tr><td>Vadesi gelmemiş</td><td class="sayi"><?= e($g($y['vadesi_gelmemis'])) ?></td></tr>
      <tr><td>0–30 gün gecikmiş</td><td class="sayi"><?= e($g($y['g0_30'])) ?></td></tr>
      <tr><td>31–60 gün gecikmiş</td><td class="sayi"><?= e($g($y['g31_60'])) ?></td></tr>
      <tr><td>61–90 gün gecikmiş</td><td class="sayi"><?= e($g($y['g61_90'])) ?></td></tr>
      <tr><td>90 günden fazla gecikmiş</td><td class="sayi"><?= e($g($y['g90_ustu'])) ?></td></tr>
    </tbody>
    <tfoot><tr><th scope="row">Açık fatura toplamı</th><td class="sayi"><?= e($g($y['fatura_toplam'])) ?></td></tr></tfoot>
  </table>
  <p class="not">Eski sistemden aktarılan devir bakiyelerinin (<?= e($g($devir)) ?> ₺ borçlu açılış) fatura/vade bilgisi olmadığı için bu tabloya katılmaz; vadesiz alacak olarak izlenir.</p>
</section>

<section aria-labelledby="odv-b">
  <h2 id="odv-b">Tedarikçi ödeme vadeleri</h2>
  <?php if ($odeme_vade['toplam'] <= 0): ?>
    <p class="bos-durum">Vadesi izlenen ödenmemiş tedarikçi faturası yok.</p>
  <?php else: ?>
  <table class="cetvel dar"><tbody>
    <tr><th scope="row">Vadesi geçmiş</th><td class="sayi"><?= e($g($odeme_vade['gecmis'])) ?></td></tr>
    <tr><th scope="row">Önümüzdeki 7 gün</th><td class="sayi"><?= e($g($odeme_vade['hafta'])) ?></td></tr>
    <tr><th scope="row">8–30 gün</th><td class="sayi"><?= e($g($odeme_vade['ay'])) ?></td></tr>
    <tr><th scope="row">Daha sonra</th><td class="sayi"><?= e($g($odeme_vade['sonra'])) ?></td></tr>
  </tbody><tfoot><tr><th scope="row">Ödenecek fatura toplamı</th><td class="sayi"><?= e($g($odeme_vade['toplam'])) ?></td></tr></tfoot></table>
  <p class="not">Yalnızca girilen tedarikçi faturaları sayılır. <a href="<?= e(url('/tedarikci-faturalari')) ?>">Faturaları gör</a></p>
  <?php endif; ?>
</section>

<section aria-labelledby="nakit-b">
  <h2 id="nakit-b">Önümüzdeki 30 gün: beklenen tahsilat</h2>
  <?php if ((int)$nakit['toplam_giris'] === 0): ?>
  <p class="bos-durum">Önümüzdeki 30 günde vadesi gelen fatura veya çek/senet yok; grafik gösterilecek bir tahsilat bulunmuyor.</p>
  <?php else: ?>
  <div class="grafik-kart"><svg viewBox="0 0 <?= $W ?> <?= $H + 24 ?>" role="img" aria-label="30 günlük beklenen tahsilat grafiği" class="grafik">
    <line x1="0" y1="<?= $H ?>" x2="<?= $W ?>" y2="<?= $H ?>" class="eksen"/>
    <?php foreach ($nakit['gunler'] as $i => $d):
      $hf = (int)round($H * $d['fatura'] / $maks); $hc = (int)round($H * $d['cek'] / $maks); $x = $i * $bw + 2; ?>
      <g>
        <title><?= e(date('d.m.Y', strtotime($d['tarih'])) . ': fatura ' . $g($d['fatura']) . ' ₺, çek/senet ' . $g($d['cek']) . ' ₺') ?></title>
        <rect x="<?= round($x, 1) ?>" y="<?= $H - $hf ?>" width="<?= round($bw - 4, 1) ?>" height="<?= $hf ?>" class="cubuk-fatura"/>
        <rect x="<?= round($x, 1) ?>" y="<?= $H - $hf - $hc ?>" width="<?= round($bw - 4, 1) ?>" height="<?= $hc ?>" class="cubuk-cek"/>
      </g>
      <?php if ($i % 5 === 0): ?><text x="<?= round($x, 1) ?>" y="<?= $H + 16 ?>" class="etiket"><?= e(date('d.m', strtotime($d['tarih']))) ?></text><?php endif; ?>
    <?php endforeach; ?>
  </svg>
  <p class="lejant"><span class="nokta fatura"></span> Fatura vadesi <span class="nokta cek"></span> Çek/senet vadesi</p></div>
  <?php endif; ?>
  <table class="cetvel dar">
    <tbody>
      <tr><th scope="row">30 günde beklenen toplam giriş</th><td class="sayi"><?= e($g($nakit['toplam_giris'])) ?> ₺</td></tr>
      <tr><th scope="row">Vadesi geçmiş, tahsil edilmemiş faturalar</th><td class="sayi"><?= e($g($nakit['gecikmis'])) ?> ₺</td></tr>
      <tr><th scope="row">30 günden sonra vadesi gelen faturalar</th><td class="sayi"><?= e($g($nakit['ufuk_disi'])) ?> ₺</td></tr>
    </tbody>
  </table>
  <p class="not">Bu tablo yalnızca beklenen tahsilatı gösterir. Tedarikçi ödeme vadeleri yukarıdaki tabloda ayrıca gösterilir (girilen tedarikçi faturalarından); bu grafik net nakit akışı değildir. Devir bakiyeleri de vadesiz olduğundan dahil değildir.</p>
  <?php if ($gecikmis_cekler): ?>
    <h3>Vadesi geçmiş çek/senetler (takip edin)</h3>
    <table class="cetvel dar"><tbody>
      <?php foreach ($gecikmis_cekler as $c): ?><tr><td class="kod"><?= e($c['belge_no']) ?> · <?= e($c['evrak_no']) ?></td><td><?= e($c['unvan']) ?></td><td><?= e(date('d.m.Y', strtotime($c['vade_tarihi']))) ?></td><td class="sayi"><?= e(tl($c['tutar'])) ?></td></tr><?php endforeach; ?>
    </tbody></table>
  <?php endif; ?>
</section>

<div class="iki-sutun">
  <section aria-labelledby="bor-b">
    <h2 id="bor-b">En çok borcu olan 5 müşteri</h2>
    <?php if (!$borclular): ?><p class="bos-durum">Borçlu müşteri yok.</p><?php else: ?>
    <div class="tablo-kap"><table class="cetvel"><tbody><?php foreach ($borclular as $b): ?><tr><td><?= e($b['unvan']) ?></td><td class="sayi"><?= e(tl($b['bakiye'])) ?></td></tr><?php endforeach; ?></tbody></table></div>
    <?php endif; ?>
  </section>
  <section aria-labelledby="al-b">
    <h2 id="al-b">Son 30 günde en çok alan 5 müşteri</h2>
    <?php if (!$alanlar): ?><p class="bos-durum">Son 30 günde fatura yok.</p><?php else: ?>
    <div class="tablo-kap"><table class="cetvel"><tbody><?php foreach ($alanlar as $b): ?><tr><td><?= e($b['unvan']) ?></td><td class="sayi"><?= e(tl($b['toplam'])) ?></td></tr><?php endforeach; ?></tbody></table></div>
    <?php endif; ?>
  </section>
</div>

<p class="aksiyonlar"><a class="ikincil kucuk" href="<?= e(url('/rapor/kdv')) ?>">KDV özeti (aylık, CSV)</a></p>
