// Çevrimdışı stok işlem kuyruğu — saf mantık (depolama/ağ bağımlılığı yok, node --test ile test edilir).
// İşlemler SIRAYLA gönderilir (önce mal kabul, sonra transfer gibi sıra önemlidir). Her işlemin istemci_anahtar'ı
// girdi oluşturulurken bir kez üretilir ve yeniden denemelerde değişmez; sunucu aynı anahtarı ikinci kez kaydetmez.

export function girdiOlustur({ tur, govde, urunAd, ozet, birim, simdi }) {
  if (!tur || !govde || !govde.istemci_anahtar) throw new Error('tür ve anahtarlı gövde gerekli');
  return {
    istemci_anahtar: govde.istemci_anahtar, tur, govde, urun_ad: urunAd, ozet: ozet || '', birim: birim || '',
    durum: 'bekliyor', deneme: 0, olusturma: simdi, mesaj: null,
  };
}

export const beklenenler = (kuyruk) => kuyruk.filter((g) => g.durum === 'bekliyor');
export const temizle = (kuyruk) => kuyruk.filter((g) => g.durum !== 'gonderildi');
export const hatayiYenidenKuyrugaAl = (kuyruk, anahtar) =>
  kuyruk.map((g) => (g.istemci_anahtar === anahtar && g.durum === 'hata' ? { ...g, durum: 'bekliyor', mesaj: null } : g));
export const hatayiSil = (kuyruk, anahtar) => kuyruk.filter((g) => !(g.istemci_anahtar === anahtar && g.durum === 'hata'));
/** Kullanıcı onayıyla tek bir girdiyi (durumu ne olursa olsun) kuyruktan çıkarır; bekleyen bir işlem de böylece tıkanmayı çözer. */
export const kaldir = (kuyruk, anahtar) => kuyruk.filter((g) => g.istemci_anahtar !== anahtar);
/** Kullanıcı onayıyla tüm kuyruğu boşaltır. */
export const hepsiniSil = () => [];

/** Sunucu "bu istek asla kabul edilmez" diyorsa kalıcı (4xx; 401/408/429 hariç). Ağ yok / sunucu hatası geçicidir. */
export function kaliciHataMi(kod) { return kod >= 400 && kod < 500 && kod !== 401 && kod !== 408 && kod !== 429; }

/**
 * Bekleyenleri sırayla gönderir. gonder(tur, govde) → sunucu yanıtı | ApiHatasi benzeri (kod, message) fırlatır.
 * kaydet(kuyruk) her adımdan sonra çağrılır (uygulama kapanırsa ilerleme kaybolmaz).
 * Geçici hatada durur (sıra bozulmasın); kalıcı hatada o girdiyi 'hata' yapıp devam eder.
 */
export async function isle(kuyruk, gonder, kaydet) {
  let k = kuyruk.map((g) => ({ ...g }));
  let gonderilen = 0, hatali = 0;
  for (let i = 0; i < k.length; i++) {
    if (k[i].durum !== 'bekliyor') continue;
    try {
      const y = await gonder(k[i].tur, k[i].govde);
      k[i] = { ...k[i], durum: 'gonderildi', mesaj: (y && y.mesaj) || null, toplam: (y && y.toplam) || null, zaten_var: !!(y && y.zaten_var) };
      gonderilen++;
    } catch (e) {
      const kod = e && typeof e.kod === 'number' ? e.kod : 0;
      if (kod === 401) { await kaydet(k); return { kuyruk: k, gonderilen, hatali, oturumGecersiz: true }; }
      if (kaliciHataMi(kod)) { k[i] = { ...k[i], durum: 'hata', mesaj: (e && e.message) || 'Reddedildi.' }; hatali++; }
      else { k[i] = { ...k[i], deneme: k[i].deneme + 1, mesaj: (e && e.message) || 'Sunucuya ulaşılamadı.' }; await kaydet(k); return { kuyruk: k, gonderilen, hatali, cevrimdisi: true }; }
    }
    await kaydet(k);
  }
  return { kuyruk: k, gonderilen, hatali };
}
