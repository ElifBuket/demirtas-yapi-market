import test from 'node:test';
import assert from 'node:assert/strict';
import * as S from '../src/stokkuyruk.js';

const g = (n, tur = 'kabul') => S.girdiOlustur({ tur, govde: { istemci_anahtar: 'a'.repeat(31) + n, urun_id: 1, miktar: '1' }, urunAd: 'Kum', ozet: 'Merkez', birim: 'ton', simdi: 1000 + Number(n) });
const hata = (kod, mesaj = 'x') => Object.assign(new Error(mesaj), { kod });

test('girdi anahtarsız oluşturulamaz', () => {
  assert.throws(() => S.girdiOlustur({ tur: 'kabul', govde: {} }));
  assert.equal(g(1).durum, 'bekliyor');
});

test('kalıcı/geçici hata sınıflandırması', () => {
  for (const k of [400, 403, 404, 422]) assert.equal(S.kaliciHataMi(k), true, String(k));
  for (const k of [0, 401, 408, 429, 500, 502, 503, 200]) assert.equal(S.kaliciHataMi(k), false, String(k));
});

test('hepsi başarılı: sırayla gönderilir ve her adım kaydedilir', async () => {
  const sira = [], kayit = [];
  const r = await S.isle([g(1), g(2, 'transfer')], async (tur, govde) => { sira.push(tur + ':' + govde.istemci_anahtar.slice(-1)); return { tamam: true, mesaj: 'ok' }; }, async (k) => { kayit.push(k.map((x) => x.durum).join()); });
  assert.deepEqual(sira, ['kabul:1', 'transfer:2']);
  assert.deepEqual(kayit, ['gonderildi,bekliyor', 'gonderildi,gonderildi']);
  assert.equal(r.gonderilen, 2); assert.equal(S.temizle(r.kuyruk).length, 0);
});

test('ağ yok: durur, girdiler bekliyor kalır, sıra bozulmaz', async () => {
  let cagri = 0;
  const r = await S.isle([g(1), g(2)], async () => { cagri++; throw hata(0, 'Sunucuya ulaşılamadı.'); }, async () => {});
  assert.equal(cagri, 1); assert.equal(r.cevrimdisi, true);
  assert.deepEqual(r.kuyruk.map((x) => x.durum), ['bekliyor', 'bekliyor']);
  assert.equal(r.kuyruk[0].deneme, 1); assert.equal(r.kuyruk[1].deneme, 0);
});

test('kalıcı red: o girdi hata olur, sonrakiler gönderilmeye devam eder', async () => {
  const r = await S.isle([g(1), g(2)], async (_t, govde) => { if (govde.istemci_anahtar.endsWith('1')) throw hata(422, 'Yetersiz stok'); return { mesaj: 'ok' }; }, async () => {});
  assert.deepEqual(r.kuyruk.map((x) => x.durum), ['hata', 'gonderildi']);
  assert.equal(r.kuyruk[0].mesaj, 'Yetersiz stok'); assert.equal(r.hatali, 1); assert.equal(r.gonderilen, 1);
});

test('401: oturum geçersiz bildirilir, kuyruk korunur', async () => {
  const r = await S.isle([g(1)], async () => { throw hata(401); }, async () => {});
  assert.equal(r.oturumGecersiz, true); assert.equal(r.kuyruk[0].durum, 'bekliyor');
});

test('zaten_var yanıtı başarı sayılır (çift kayıt yok)', async () => {
  const r = await S.isle([g(1)], async () => ({ tamam: true, zaten_var: true }), async () => {});
  assert.equal(r.kuyruk[0].durum, 'gonderildi'); assert.equal(r.kuyruk[0].zaten_var, true);
});

test('aynı anahtar yeniden denemede değişmez; hata yeniden kuyruğa alınabilir/silinebilir', async () => {
  const a = g(1); const r = await S.isle([a], async () => { throw hata(422, 'red'); }, async () => {});
  assert.equal(r.kuyruk[0].istemci_anahtar, a.istemci_anahtar);
  const yeniden = S.hatayiYenidenKuyrugaAl(r.kuyruk, a.istemci_anahtar);
  assert.equal(yeniden[0].durum, 'bekliyor');
  assert.equal(S.hatayiSil(r.kuyruk, a.istemci_anahtar).length, 0);
  assert.equal(S.hatayiSil(yeniden, a.istemci_anahtar).length, 1); // bekleyen silinemez
});

test('giriş kuyruğu girdisini değiştirmez (saf)', async () => {
  const k = [g(1)]; await S.isle(k, async () => ({}), async () => {});
  assert.equal(k[0].durum, 'bekliyor');
});

test('bekleyen işlem kullanıcı onayıyla tek tek kaldırılabilir (tıkanma çözülür); diğerleri kalır', async () => {
  const a = g(1), b = g(2), c = g(3);
  const k = S.kaldir([a, b, c], b.istemci_anahtar);
  assert.deepEqual(k.map((x) => x.istemci_anahtar), [a.istemci_anahtar, c.istemci_anahtar]);
  assert.equal(S.kaldir([a], 'yok').length, 1);
  assert.equal(S.kaldir([a], a.istemci_anahtar).length, 0);
});

test('hepsiniSil kuyruğu boşaltır ve girdiyi değiştirmez', () => {
  const k = [g(1), g(2)];
  assert.deepEqual(S.hepsiniSil(k), []); assert.equal(k.length, 2);
});

test('geçici hatada tıkanan kuyruk, ilk işlem kaldırılınca sıradakiyle devam eder', async () => {
  const a = g(1), b = g(2); let gidenler = [];
  const r1 = await S.isle([a, b], async () => { throw hata(0); }, async () => {});
  assert.equal(r1.cevrimdisi, true);
  const k = S.kaldir(r1.kuyruk, a.istemci_anahtar);
  const r2 = await S.isle(k, async (tur, govde) => { gidenler.push(govde.istemci_anahtar); return {}; }, async () => {});
  assert.deepEqual(gidenler, [b.istemci_anahtar]); assert.equal(r2.kuyruk[0].durum, 'gonderildi');
});
