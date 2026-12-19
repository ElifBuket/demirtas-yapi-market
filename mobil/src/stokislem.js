// Stok işlemi (mal kabul / sayım / transfer) form mantığı — saf fonksiyonlar (node --test ile test edilir).
export const ISLEMLER = [['kabul', 'Mal kabul'], ['sayim', 'Sayım'], ['transfer', 'Transfer']];

/** "12,5" / "12.5" → "12.5"; geçersizse null. En çok 9 tam, 3 ondalık hane (sunucu kuralıyla aynı). */
export function miktarNormalle(metin) {
  const m = String(metin ?? '').trim().replace(/\s/g, '').replace(',', '.');
  return /^\d{1,9}(\.\d{1,3})?$/.test(m) ? m : null;
}

/** Sayım hariç miktar sıfırdan büyük olmalı; sayımda 0 geçerlidir (raf boş). */
export function miktarGecerli(tur, metin) {
  const m = miktarNormalle(metin);
  if (m === null) return false;
  return tur === 'sayim' ? true : parseFloat(m) > 0;
}

/** Sunucuya gidecek gövdeyi kurar; eksik/hatalı alan varsa { hata } döner. */
export function govdeKur({ tur, urunId, depo, hedef, miktar, birim, aciklama, belgeNo, anahtar }) {
  if (!urunId) return { hata: 'Önce ürün seçin.' };
  if (!depo) return { hata: tur === 'transfer' ? 'Kaynak depoyu seçin.' : 'Depoyu seçin.' };
  if (tur === 'transfer') {
    if (!hedef) return { hata: 'Hedef depoyu seçin.' };
    if (hedef === depo) return { hata: 'Kaynak ve hedef depo aynı olamaz.' };
  }
  const m = miktarNormalle(miktar);
  if (m === null) return { hata: 'Miktar geçersiz. Örnek: 12 veya 2,5' };
  if (!miktarGecerli(tur, miktar)) return { hata: 'Miktar sıfırdan büyük olmalı.' };
  const g = { urun_id: urunId, miktar: m, birim, istemci_anahtar: anahtar };
  if (tur === 'transfer') { g.kaynak_depo_id = depo; g.hedef_depo_id = hedef; }
  else g.depo_id = depo;
  const ac = String(aciklama ?? '').trim();
  if (ac && tur !== 'kabul') g.aciklama = ac.slice(0, 150);
  const b = String(belgeNo ?? '').trim();
  if (b && tur === 'kabul') g.belge_no = b.slice(0, 40);
  return { govde: g };
}
