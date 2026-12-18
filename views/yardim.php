<?php
// Rol bazlı "hangi iş için nereye basılır" kılavuzu: kullanıcının yetkisi olmayan işler listelenmez.
$is = [
  ['Yeni müşteri/tedarikçi açmak', '/cariler/yeni', 'Cari hesaplar → + Yeni cari', 'cari.duzenle', 'Ünvan ve türü yazın; VKN girerseniz sistem geçerliliğini kontrol eder. Kod kendiliğinden verilir.'],
  ['Sipariş almak', '/siparisler', 'Siparişler → + Yeni sipariş', 'siparis.olustur', 'Müşteriyi seçin, ürünleri ekleyin. Risk limiti aşılırsa patron onayı gerekir.'],
  ['Siparişi onaylamak', '/siparisler', 'Siparişler → onay bekleyen', 'siparis.onayla', 'Yalnız patron onaylar ve gerekçe yazar.'],
  ['İrsaliye ve fatura kesmek', '/siparisler', 'Sipariş sayfası → İrsaliye kes, sonra İşaretli irsaliyeleri faturala', 'fatura.kes', 'Sevk edilen malın irsaliyesi kesilir; fatura irsaliyelerden oluşur. Fatura sayfasından e-Fatura XML indirilir.'],
  ['Tahsilat girmek', '/tahsilatlar', 'Tahsilatlar → + Tahsilat', 'tahsilat.gir', 'Nakit, havale veya çek. Tutar en eski faturadan başlayarak otomatik dağıtılır; kasa/banka hesabı seçmeyi unutmayın.'],
  ['Müşteriye borç hatırlatması göndermek', '/cariler', 'Cari kartı → Borç hatırlatma mesajı hazırla', 'tahsilat.gir', 'Vadesi geçmiş faturalardan nazik bir mesaj hazırlanır; kopyalayıp WhatsApp/e-posta ile siz gönderirsiniz.'],
  ['İade almak', '/iadeler', 'Faturalar → fatura sayfasında Satış iadesi', 'siparis.onayla', 'Yalnız patron yapar. İade faturaya bağlıdır; stok ve cari hesap kendiliğinden düzelir. e-İade XML’i indirilebilir.'],
  ['Mal kabul etmek', '/mal-kabul', 'Mal kabul → sipariş veya serbest kabul', 'stok.duzenle', 'Gelen malın miktarı girilir; stok artar. Tedarikçi siparişi varsa ona bağlanır.'],
  ['Kritik stoktaki ürünleri sipariş etmek', '/satin-alma/yeni?oneri=1', 'Satın alma → Kritik stoktan sipariş öner', 'satinalma.yonet', 'Kritik seviyenin altındaki ürünler miktarlarıyla hazır gelir; kontrol edip siparişi verin.'],
  ['Tedarikçi faturasını girmek', '/tedarikci-faturalari/yeni', 'Tedarikçi faturaları → + Fatura gir', 'tahsilat.gir', 'Sipariş, mal kabul ve fatura tutarı yan yana karşılaştırılır; vade yönetim panelinde izlenir.'],
  ['Ürün fiyatını değiştirmek', '/urunler', 'Ürünler → Kart', 'urun.yonet', 'Eski fiyatlar ürün kartındaki fiyat geçmişinde kalır.'],
  ['Bir kategoriye toplu zam/indirim yapmak', '/urunler/toplu-fiyat', 'Ürünler → Toplu fiyat güncelle', 'siparis.onayla', 'Kategori ve yüzde seçin, önizlemeyi kontrol edip onaylayın. Her ürünün fiyat geçmişi tutulur.'],
  ['Stok durumuna bakmak', '/stok', 'Stok', 'stok.goruntule', 'Depo bazında miktar; kritik ürünler işaretlidir. Excel/CSV indirilebilir.'],
  ['Kasa ve banka hareketlerine bakmak', '/kasa', 'Kasa ve banka', 'tahsilat.gir', 'Hesap bakiyeleri ve hareketler; hesaplar arası virman da buradadır.'],
  ['Şirketin genel durumuna bakmak', '/yonetim', 'Yönetim paneli', 'rapor.goruntule', 'Alacaklar, yaşlandırma, nakit akışı, kârlılık ve tedarikçi ödeme vadeleri.'],
  ['Ay sonu KDV özetini almak', '/rapor/kdv', 'Yönetim paneli → KDV özeti', 'rapor.goruntule', 'Dönemi seçin; oran bazında satış KDV’si, indirilecek KDV ve fark çıkar. CSV muhasebeciye gönderilebilir.'],
  ['Asistana soru sormak', '/asistan', 'Asistan', 'asistan.kullan', 'Örn. “Kritik stokta ne var?”, “Geciken faturalar hangileri?”, “Bugünkü satış ne kadar?”. Kural tabanlıdır, rakamları veritabanından okur.'],
  ['Kullanıcı eklemek ya da yetki vermek', '/kullanicilar', 'Kullanıcılar', 'kullanici.yonet', 'Rol seçilir (patron, muhasebe, depo, satışçı). Parola ilk girişte değiştirilir.'],
  ['Kim ne yaptı diye bakmak', '/denetim', 'İşlem kaydı', 'denetim.goruntule', 'Her ekleme/değişiklik kim, ne zaman, eski ve yeni değeriyle kaydedilir; kayıtlar zincirlidir, sonradan değiştirilemez.'],
];
$gorunen = array_filter($is, fn($s) => can($s[3]));
?>
<p>Bu sayfa, <b>sizin yetkinizle yapabildiğiniz</b> işleri “nereye basılır” şeklinde özetler. Takıldığınız yerde sol menüden ilgili bölüme gidin; her sayfada hata olursa nedeni kırmızı kutuda yazar.</p>
<div class="tablo-kap"><table class="cetvel yardim-tablo">
  <thead><tr><th>İş</th><th>Nereden</th><th>Nasıl</th></tr></thead>
  <tbody><?php foreach ($gorunen as $s): ?>
    <tr><td><a href="<?= e(url($s[1])) ?>"><?= e($s[0]) ?></a></td><td><?= e($s[2]) ?></td><td><?= e($s[4]) ?></td></tr>
  <?php endforeach; ?></tbody>
</table></div>
<h2>Sık sorulanlar</h2>
<div class="yardim-sss">
  <details><summary>Yanlış girdiğim bir kaydı nasıl düzeltirim?</summary><p>Silinmez; fatura için iptal, ödeme için iptal, iade için iade belgesi kullanılır. Böylece geçmiş izlenebilir kalır. Yetkiniz yoksa patrona söyleyin.</p></details>
  <details><summary>“Bu işlem zaten kaydedildi” uyarısı ne demek?</summary><p>Aynı formu iki kez göndermişsiniz demektir; ikinci kayıt açılmaz. İlk kaydı listeden kontrol edin.</p></details>
  <details><summary>Yabancı para birimli müşterinin TL karşılığı nerede?</summary><p>Müşterinin cari kartında kur satırı vardır; TCMB’den alınır ya da elle girilir. Yönetim panelinde toplam alacağa TL karşılığı eklenir.</p></details>
  <details><summary>Parolamı nasıl değiştiririm?</summary><p>Sağ üstteki adınıza tıklayarak Profil sayfasına girin.</p></details>
</div>
