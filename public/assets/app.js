/* Sayfa açılırken ve aşağı kaydırdıkça öğeleri sırayla, yumuşakça gösterir.
   Yalnızca görsel iyileştirme: JS yoksa ya da hata olursa 2,5 sn sonra her şey kendiliğinden görünür. */
(function () {
  'use strict';
  var kok = document.documentElement;
  var azHareket = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
  if (azHareket || !('IntersectionObserver' in window)) return;

  kok.classList.add('js');                                   // CSS bu sınıfla öğeleri gizler
  setTimeout(function () { if (!kok.classList.contains('js-hazir')) kok.classList.add('js-yedek'); }, 2500); // betik yarıda kalırsa hepsini göster

  var SECICI = ".karsilama,.kisayol,.kart,.filtre,.tablo-kap,table.cetvel.dar,.grafik-kart,.form-blok,.sohbet-kayit,.asistan-not,.ana > section > h2,.ana > p.not,.sonuc-ozet,.lp-etiket,.lp-metin h1,.lp-metin > p,.lp-tikler li,.lp .giris-fis,.lp-gorsel .pencere,.lp-gorsel .telefon,.lp-kart,.lp-adimlar li,.lp-roller article,.lp-bolum h2,.lp-bolum > .lp-alt,.lp-cta > *";

  function baslat() {
    kok.classList.add('js-hazir');
    var ogeler = Array.prototype.slice.call(document.querySelectorAll(SECICI));
    var gozcu = new IntersectionObserver(function (kayitlar) {
      kayitlar.forEach(function (k) {
        if (k.isIntersecting) { k.target.classList.add('gorundu'); gozcu.unobserve(k.target); }
      });
    }, { threshold: 0, rootMargin: '0px 0px -8% 0px' });

    var sayac = new Map();
    ogeler.forEach(function (el) {
      var ata = el.parentElement, n = sayac.get(ata) || 0;
      sayac.set(ata, n + 1);
      el.style.setProperty('--gecikme', Math.min(n, 8) * 90 + 'ms');   // kardeşler arası sıralı gelişi
      gozcu.observe(el);
    });
  }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', baslat); else baslat();
})();
document.addEventListener('click', function (e) {
  var b = e.target.closest('[data-yazdir]');
  if (b) { e.preventDefault(); window.print(); }
  var k = e.target.closest('[data-kopyala]');
  if (k) {
    e.preventDefault();
    var hedef = document.getElementById(k.getAttribute('data-kopyala'));
    if (!hedef) return;
    hedef.select();
    var tamam = function () { k.textContent = 'Kopyalandı ✓'; };
    if (navigator.clipboard && navigator.clipboard.writeText) navigator.clipboard.writeText(hedef.value).then(tamam, function () { document.execCommand('copy'); tamam(); });
    else { document.execCommand('copy'); tamam(); }
  }
});
document.addEventListener('submit', function (e) {
  var m = e.target.getAttribute('data-onay');
  if (m && !window.confirm(m)) e.preventDefault();
});
/* Uzun açılır listelerde (müşteri, tedarikçi) yazarak arama: <select data-ara> */
(function () {
  function norm(s) {
    return String(s).toLocaleLowerCase('tr').replace(/ı/g, 'i').normalize('NFD').replace(/[\u0300-\u036f]/g, '');
  }
  function kur(sel) {
    var tum = Array.prototype.map.call(sel.options, function (o) { return { v: o.value, t: o.text, n: norm(o.text), s: o.selected }; });
    var kutu = document.createElement('input');
    kutu.type = 'search'; kutu.className = 'liste-ara'; kutu.autocomplete = 'off';
    kutu.placeholder = 'Yazarak ara (unvan veya kod)…';
    kutu.setAttribute('aria-label', 'Listede ara');
    var bilgi = document.createElement('div'); bilgi.className = 'liste-ara-bilgi'; bilgi.setAttribute('aria-live', 'polite');
    var kap = document.createElement('span'); kap.className = 'liste-ara-kap';
    sel.parentNode.insertBefore(kap, sel);
    kap.appendChild(kutu); kap.appendChild(sel); kap.appendChild(bilgi);
    kutu.addEventListener('keydown', function (e) { if (e.key === 'Enter') e.preventDefault(); });
    kutu.addEventListener('input', function () {
      var q = norm(kutu.value.trim()), secili = sel.value, n = 0, son = null;
      var kelimeler = q.split(/\s+/).filter(Boolean);
      sel.innerHTML = '';
      tum.forEach(function (o, i) {
        var eslesir = i === 0 || o.v === secili || kelimeler.every(function (k) { return o.n.indexOf(k) !== -1; });
        if (!eslesir) return;
        var op = document.createElement('option'); op.value = o.v; op.text = o.t; if (o.v === secili) op.selected = true;
        sel.appendChild(op);
        if (i > 0) { n++; son = op; }
      });
      if (q && n === 1 && son && !secili) son.selected = true;
      bilgi.textContent = q ? (n + ' sonuç') : '';
    });
  }
  function baslat() { Array.prototype.forEach.call(document.querySelectorAll('select[data-ara]'), kur); }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', baslat); else baslat();
})();

/* Ödeme/tahsilat yöntemi değişince uygun hesabı seç: nakit → kasa, diğerleri → banka (kullanıcı sonradan değiştirebilir) */
document.addEventListener('change', function (e) {
  if (!e.target || e.target.id !== 'yontem') return;
  var hesap = document.getElementById('hesap');
  if (!hesap) return;
  var tur = e.target.value === 'nakit' ? 'kasa' : 'banka';
  for (var i = 0; i < hesap.options.length; i++) {
    if (hesap.options[i].getAttribute('data-tur') === tur) { hesap.selectedIndex = i; break; }
  }
});

/* Toplu fiyat önizlemesi: satır arama, görünenleri seç/kaldır, seçili sayısı, onay */
(function () {
  var form = document.querySelector('form.tf-sec');
  if (!form) return;
  var govde = document.getElementById('tf-govde'), sayac = document.getElementById('tf-sayac');
  var ara = form.querySelector('[data-satir-ara]');
  function norm(s) { return String(s).toLocaleLowerCase('tr').replace(/ı/g, 'i').normalize('NFD').replace(/[\u0300-\u036f]/g, ''); }
  var satirlar = Array.prototype.slice.call(govde.rows);
  var metin = satirlar.map(function (r) { return norm(r.cells[1].textContent + ' ' + r.cells[2].textContent); });
  function guncelle() {
    var secili = govde.querySelectorAll('input[type=checkbox]:checked').length;
    sayac.textContent = secili + ' / ' + satirlar.length + ' ürün seçili';
    return secili;
  }
  ara.addEventListener('keydown', function (e) { if (e.key === 'Enter') e.preventDefault(); });
  ara.addEventListener('input', function () {
    var k = norm(ara.value.trim()).split(/\s+/).filter(Boolean);
    satirlar.forEach(function (r, i) { r.hidden = !k.every(function (w) { return metin[i].indexOf(w) !== -1; }); });
  });
  form.addEventListener('click', function (e) {
    var b = e.target.closest('[data-sec-gorunen]');
    if (!b) return;
    var v = b.getAttribute('data-sec-gorunen') === '1';
    satirlar.forEach(function (r) { if (!r.hidden) r.querySelector('input').checked = v; });
    guncelle();
  });
  govde.addEventListener('change', guncelle);
  form.addEventListener('submit', function (e) {
    var n = guncelle();
    if (n === 0) { e.preventDefault(); window.alert('Güncellenecek ürün seçilmedi.'); return; }
    if (!window.confirm(n + ' ürünün fiyatı değişecek. Emin misiniz?')) e.preventDefault();
  });
  guncelle();
})();

/* Satın alma formu: önce birkaç satır görünür, "+ Satır ekle" ile devamı açılır */
(function () {
  var d = document.querySelector('[data-satir-ekle]');
  if (!d) return;
  var govde = document.getElementById(d.getAttribute('data-satir-ekle'));
  function kalan() { return govde.querySelectorAll('tr[data-ek-satir][hidden]'); }
  function durum() { d.hidden = kalan().length === 0; }
  d.addEventListener('click', function () {
    var k = kalan();
    for (var i = 0; i < Math.min(4, k.length); i++) k[i].hidden = false;
    durum();
    var son = govde.querySelectorAll('tr:not([hidden]) input[name="kod[]"]'); if (son.length) son[son.length - 1].focus();
  });
  durum();
})();

/* Barkod okuma (Mal kabul): fotoğraftan ya da kameradan; tarayıcıda çalışır, görüntü sunucuya gönderilmez */
(function () {
  function basla() {
  var foto = document.querySelector('[data-barkod-foto]');
  if (!foto) return;
  var kutu = document.getElementById('q'), durum = document.getElementById('barkod-durum');
  var kamBtn = document.querySelector('[data-barkod-kamera]'), kapat = document.querySelector('[data-barkod-kamera-kapat]');
  var kamKutu = document.getElementById('kamera-kutu'), video = document.getElementById('kamera-video');
  var okuyucu = null;
  function say(m) { durum.textContent = m; }
  function yeni() {
    if (!window.ZXing) { say('Barkod okuyucu yüklenemedi; numarayı elle yazın.'); return null; }
    var Z = window.ZXing, h = new Map();
    h.set(Z.DecodeHintType.POSSIBLE_FORMATS, [Z.BarcodeFormat.EAN_13, Z.BarcodeFormat.EAN_8, Z.BarcodeFormat.UPC_A, Z.BarcodeFormat.UPC_E, Z.BarcodeFormat.CODE_128, Z.BarcodeFormat.CODE_39, Z.BarcodeFormat.ITF]);
    h.set(Z.DecodeHintType.TRY_HARDER, true);
    return new Z.BrowserMultiFormatReader(h);
  }
  function bulundu(metin) {
    var sayi = String(metin).replace(/\s+/g, '');
    kutu.value = sayi; say('Okundu: ' + sayi + ' — aranıyor…');
    kutu.form.submit();
  }
  foto.addEventListener('change', function () {
    var f = foto.files && foto.files[0]; if (!f) return;
    var r = yeni(); if (!r) return;
    say('Fotoğraf okunuyor…');
    var fr = new FileReader();
    fr.onload = function () {
      r.decodeFromImageUrl(fr.result).then(function (s) { bulundu(s.getText()); })
        .catch(function () { say('Barkod okunamadı. Barkod net ve düz görünen daha yakın bir fotoğraf deneyin ya da numarayı elle yazın.'); });
    };
    fr.onerror = function () { say('Dosya okunamadı.'); };
    fr.readAsDataURL(f);
    foto.value = '';
  });
  function durdur() { if (okuyucu) { okuyucu.reset(); okuyucu = null; } kamKutu.hidden = true; }
  kamBtn.addEventListener('click', function () {
    if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) { say('Bu tarayıcı/adres kamerayı desteklemiyor (kamera için https gerekir). Fotoğraf yüklemeyi deneyin.'); return; }
    okuyucu = yeni(); if (!okuyucu) return;
    kamKutu.hidden = false; say('Kamera açılıyor… barkodu kameraya tutun.');
    okuyucu.decodeFromVideoDevice(null, video, function (s) { if (s) { var m = s.getText(); durdur(); bulundu(m); } })
      .catch(function () { durdur(); say('Kameraya erişilemedi. Tarayıcıda kamera iznini kontrol edin ya da fotoğraf yükleyin.'); });
  });
  kapat.addEventListener('click', function () { durdur(); say('Kamera kapatıldı.'); });
  }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', basla); else basla();
})();
