// Ürün arama/barkod eşleştirme — saf mantık (node --test ile test edilir).
const kucuk = (m) => String(m ?? '').toLocaleLowerCase('tr');

/** Okunan barkod/kod ile ürün bulur: önce barkod, sonra stok kodu (büyük/küçük harf fark etmez). */
export function barkodlaBul(urunler, okunan) {
  const k = String(okunan ?? '').trim();
  if (!k) return null;
  const kk = kucuk(k);
  return urunler.find((u) => u.barkod && String(u.barkod) === k)
    || urunler.find((u) => kucuk(u.stok_kodu) === kk)
    || null;
}

/** Ad, stok kodu ya da barkodda arar (en az 2 karakter). */
export function urunAra(urunler, metin, en_cok = 30) {
  const a = kucuk(metin).trim();
  if (a.length < 2) return [];
  return urunler.filter((u) => kucuk(u.ad + ' ' + u.stok_kodu + ' ' + (u.barkod || '')).includes(a)).slice(0, en_cok);
}

/** Sunucu adresi + görsel yolu → tam adres (zaten tam adres ise olduğu gibi). */
export function gorselAdresi(sunucu, yol) {
  if (!yol) return null;
  if (/^https?:\/\//i.test(yol)) return yol;
  return String(sunucu || '').replace(/\/+$/, '') + (yol.startsWith('/') ? yol : '/' + yol);
}
