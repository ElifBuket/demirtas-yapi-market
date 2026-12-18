// Telefon numarasını arama (tel:) ve WhatsApp (wa.me) için temizler. Türkiye varsayılır.
export function rakamlar(metin) { return String(metin || '').replace(/\D+/g, ''); }

/** Uluslararası biçim (905xxxxxxxxx) ya da geçersizse null. */
export function ulusalNumara(metin) {
  let r = rakamlar(metin);
  if (r.startsWith('00')) r = r.slice(2);
  if (r.startsWith('90') && r.length === 12) return r;
  if (r.startsWith('0') && r.length === 11) return '90' + r.slice(1);
  if (r.length === 10) return '90' + r;
  if (r.length >= 11 && r.length <= 15 && !r.startsWith('0')) return r; // yabancı numara
  return null;
}
export const aramaAdresi = (metin) => { const n = ulusalNumara(metin); return n ? `tel:+${n}` : null; };
export const whatsappAdresi = (metin) => { const n = ulusalNumara(metin); return n ? `https://wa.me/${n}` : null; };
