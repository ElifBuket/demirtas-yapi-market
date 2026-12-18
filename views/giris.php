<?php
$tik = '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M5 12l4 4 10-10"/></svg>';
$ozellikler = [
  ['Cari hesap takibi', 'Müşteri ve tedarikçi bakiyesi, ekstre ve vade bilgisi tek kartta. Riskli carilere sipariş girişi otomatik engellenir.', '<circle cx="9" cy="8" r="3.5"/><path d="M2.5 20c0-3.6 2.9-6 6.5-6s6.5 2.4 6.5 6"/><path d="M16 4.6a3.5 3.5 0 010 6.8M18 14.3c2.2.6 3.5 2.6 3.5 5.7"/>'],
  ['Sipariş, fatura, tahsilat', 'Siparişi onaylayın, sevk edin, faturalayın. Nakit, havale, çek ve senet tahsilatı cariye otomatik işlenir.', '<path d="M6 3h12v18l-3-2-3 2-3-2-3 2z"/><path d="M9 8h6M9 12h6"/>'],
  ['Depo bazlı stok', 'Her depodaki miktar ayrı görünür. Kritik seviyeye inen ürünler panelde uyarı olarak çıkar; depolar arası transfer yapılır.', '<path d="M21 8l-9-5-9 5 9 5z"/><path d="M3 8v8l9 5 9-5M12 13v8"/>'],
  ['Yönetim özeti', 'Günlük ve aylık satış, toplam alacak, vade yaşlandırması ve 30 günlük beklenen tahsilat tek ekranda.', '<path d="M4 20V10M10 20V4M16 20v-7M22 20H2"/>'],
  ['Rol bazlı yetki', 'Patron, muhasebe, depo ve satışçı yalnızca kendi işine ait ekranları görür.', '<rect x="4" y="10" width="16" height="11" rx="2"/><path d="M8 10V7a4 4 0 018 0v3"/>'],
  ['Değiştirilemez işlem kaydı', 'Kim, ne zaman, neyi değiştirdi kaydedilir. Kayıtlar zincirleme doğrulanır; sonradan oynama fark edilir.', '<path d="M12 3l8 3v6c0 4.5-3.2 8-8 9-4.8-1-8-4.5-8-9V6z"/><path d="M9 12l2 2 4-4"/>'],
];
$roller = [
  ['Patron', 'Tüm tabloyu görür: satış, alacak, borç, stok değeri, onay bekleyen siparişler.'],
  ['Muhasebe', 'Fatura, tahsilat ve cari ekstreleriyle çalışır; vade takibini yapar.'],
  ['Depo', 'Stok girişi, sayım, transfer ve kritik stok uyarılarıyla ilgilenir.'],
  ['Satışçı', 'Kendi müşterileri için sipariş girer; telefondan da kullanabilir.'],
];
$adimlar = [
  ['1', 'Sipariş girilir', 'Satışçı müşteriyi seçer, ürünleri ekler. Limit veya engel varsa sistem uyarır.'],
  ['2', 'Onaylanır ve sevk edilir', 'Yetkili onaylar, depo stoktan düşer.'],
  ['3', 'Faturalanır', 'Fatura vadesiyle birlikte cari hesaba işlenir.'],
  ['4', 'Tahsil edilir', 'Ödeme gelince bakiye ve yaşlandırma güncellenir.'],
];
?>
<header class="lp-ust">
  <a class="lp-marka" href="#ust"><span class="marka-isaret" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 21V9l9-6 9 6v12"/><path d="M9 21v-7h6v7"/></svg></span><span>Demirtaş Yapı Market</span></a>
  <nav class="lp-nav" aria-label="Sayfa bölümleri"><a href="#ozellikler">Özellikler</a><a href="#akis">Nasıl çalışır</a><a href="#roller">Kimler kullanır</a><a class="lp-btn" href="#giris-formu">Giriş yap</a></nav>
</header>

<main id="ust" class="lp">
  <section class="lp-hero">
    <div class="lp-metin">
      <span class="lp-etiket">Yapı market için ofis sistemi</span>
      <h1>Cari, stok ve siparişleriniz <em>tek ekranda</em>, derli toplu.</h1>
      <p>Kimin ne kadar borcu var, hangi üründen kaç adet kaldı, hangi sipariş onay bekliyor? Defter ve tablolar arasında kaybolmadan, günün özetini birkaç saniyede görün.</p>
      <ul class="lp-tikler">
        <li><?= $tik ?>Eski kayıtlarınız içe aktarılır, bakiyeler korunur</li>
        <li><?= $tik ?>Telefon uygulamasıyla sipariş girişi, çevrimdışı kayıt desteği</li>
        <li><?= $tik ?>Her işlem kaydedilir, kimse iz bırakmadan değiştiremez</li>
      </ul>
    </div>

    <section class="giris-fis" id="giris-formu" aria-labelledby="gb">
      <form method="post" action="<?= e(url('/giris')) ?>" class="giris-form" autocomplete="on">
        <h2 id="gb">Hoş geldiniz</h2>
        <p class="giris-alt">Devam etmek için hesabınızla giriş yapın.</p>
        <?php if ($hata): ?><p class="hata" role="alert"><?= e($hata) ?></p><?php endif; ?>
        <?= csrf_field() ?>
        <label for="ka">Kullanıcı adı</label>
        <input id="ka" name="kullanici_adi" type="text" value="<?= e($kullanici_adi) ?>" autocomplete="username" autocapitalize="none" spellcheck="false" required maxlength="40">
        <label for="pa">Parola</label>
        <input id="pa" name="parola" type="password" autocomplete="current-password" required maxlength="200">
        <button class="ana-dugme" type="submit">Giriş yap</button>
        <p class="giris-not">Hesabınız yoksa yöneticinizden kullanıcı oluşturmasını isteyin.</p>
      </form>
    </section>
  </section>

  <section class="lp-gorsel" aria-label="Yönetim panelinden bir görünüm (örnek çizim)">
    <div class="pencere" role="img" aria-label="Yönetim paneli örnek görünümü">
      <div class="pencere-bar"><i></i><i></i><i></i><span>Yönetim paneli</span></div>
      <div class="pencere-ic">
        <div class="mini-menu"><b></b><b class="a"></b><b></b><b></b><b></b></div>
        <div class="mini-ana">
          <div class="mini-kartlar">
            <div><small>Bugünkü satış</small><strong>1.705 ₺</strong></div>
            <div><small>Toplam alacak</small><strong>26,9 M ₺</strong></div>
            <div class="kr"><small>Kritik stok</small><strong>14 ürün</strong></div>
          </div>
          <svg viewBox="0 0 320 110" class="mini-grafik" aria-hidden="true">
            <line x1="0" y1="100" x2="320" y2="100" stroke="#dfe5ee"/>
            <?php foreach ([40,62,48,80,55,90,70,100,64,84,58,76] as $i => $h): ?>
              <rect x="<?= 8 + $i * 26 ?>" y="<?= 100 - $h ?>" width="16" height="<?= $h ?>" rx="3" fill="<?= $i % 4 === 3 ? '#f2b705' : '#1b3a63' ?>"/>
            <?php endforeach; ?>
          </svg>
          <div class="mini-satirlar"><span></span><span></span><span></span></div>
        </div>
      </div>
    </div>
    <div class="telefon" role="img" aria-label="Telefonda sipariş ekranı örneği">
      <div class="tel-ust">Yeni sipariş</div>
      <div class="tel-kart"><small>Müşteri</small><b>Kocabaş Mimarlık</b></div>
      <div class="tel-kart"><small>Ürün</small><b>Çimento 50 kg × 40</b></div>
      <div class="tel-kart"><small>Çevrimdışı kayıt</small><b class="ok-y">Bağlantı gelince gönderilir</b></div>
      <div class="tel-dugme">Kaydet</div>
    </div>
  </section>

  <section id="ozellikler" class="lp-bolum">
    <h2>İşinizin gündelik yükünü hafifleten altı şey</h2>
    <p class="lp-alt">Sade ekranlar, az tıklama. Her bölümde yaptığınız iş açıkça yazıyor.</p>
    <div class="lp-kartlar">
      <?php foreach ($ozellikler as [$b, $a, $i]): ?>
      <article class="lp-kart"><span class="kart-ikon" aria-hidden="true"><svg viewBox="0 0 24 24"><?= $i ?></svg></span><h3><?= e($b) ?></h3><p><?= e($a) ?></p></article>
      <?php endforeach; ?>
    </div>
  </section>

  <section id="akis" class="lp-bolum lp-zemin">
    <h2>Bir siparişin yolculuğu</h2>
    <p class="lp-alt">Dört adımda sipariş tahsilata ulaşır; her adım bir öncekinin üzerine kurulur.</p>
    <ol class="lp-adimlar">
      <?php foreach ($adimlar as [$n, $b, $a]): ?>
      <li><span class="adim-no"><?= e($n) ?></span><h3><?= e($b) ?></h3><p><?= e($a) ?></p></li>
      <?php endforeach; ?>
    </ol>
  </section>

  <section id="roller" class="lp-bolum">
    <h2>Herkes kendi işini görür</h2>
    <p class="lp-alt">Kullanıcıya yalnızca yetkisi olan ekranlar gösterilir; böylece kimse yanlış yere basmaz.</p>
    <div class="lp-roller">
      <?php foreach ($roller as [$b, $a]): ?>
      <article><span class="avatar" aria-hidden="true"><?= e(mb_substr($b, 0, 1, 'UTF-8')) ?></span><h3><?= e($b) ?></h3><p><?= e($a) ?></p></article>
      <?php endforeach; ?>
    </div>
  </section>

  <section class="lp-cta">
    <h2>Hazırsanız içeri geçin</h2>
    <p>Kullanıcı adı ve parolanızla giriş yaparak panelinizi görün.</p>
    <a class="lp-btn buyuk" href="#giris-formu">Giriş yap</a>
  </section>
</main>
<footer class="lp-alt-bilgi">
  <span>© <?= e(date('Y')) ?> Demirtaş Yapı Market · Ofis sistemi</span>
  <span>Aday projesi olarak hazırlanmıştır.</span>
</footer>
