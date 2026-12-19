import test from 'node:test';
import assert from 'node:assert/strict';
import { miktarNormalle, miktarGecerli, govdeKur } from '../src/stokislem.js';

const A = 'a'.repeat(32);

test('miktarNormalle: virgül/nokta, sınırlar', () => {
  assert.equal(miktarNormalle('12'), '12');
  assert.equal(miktarNormalle(' 2,5 '), '2.5');
  assert.equal(miktarNormalle('0.125'), '0.125');
  assert.equal(miktarNormalle('1.2345'), null);
  assert.equal(miktarNormalle('abc'), null);
  assert.equal(miktarNormalle(''), null);
  assert.equal(miktarNormalle('-3'), null);
  assert.equal(miktarNormalle('1234567890'), null);
  assert.equal(miktarNormalle(null), null);
});

test('miktarGecerli: sıfır yalnızca sayımda geçerli', () => {
  assert.equal(miktarGecerli('kabul', '0'), false);
  assert.equal(miktarGecerli('transfer', '0,0'), false);
  assert.equal(miktarGecerli('sayim', '0'), true);
  assert.equal(miktarGecerli('kabul', '3'), true);
});

test('govdeKur: mal kabul', () => {
  const r = govdeKur({ tur: 'kabul', urunId: 5, depo: 1, miktar: '10,5', birim: 'ton', belgeNo: ' IRS-1 ', aciklama: 'yok sayılır', anahtar: A });
  assert.deepEqual(r.govde, { urun_id: 5, miktar: '10.5', birim: 'ton', istemci_anahtar: A, depo_id: 1, belge_no: 'IRS-1' });
});

test('govdeKur: transfer kaynak/hedef', () => {
  const r = govdeKur({ tur: 'transfer', urunId: 5, depo: 1, hedef: 2, miktar: '4', birim: 'adet', aciklama: 'raf değişimi', anahtar: A });
  assert.deepEqual(r.govde, { urun_id: 5, miktar: '4', birim: 'adet', istemci_anahtar: A, kaynak_depo_id: 1, hedef_depo_id: 2, aciklama: 'raf değişimi' });
  assert.match(govdeKur({ tur: 'transfer', urunId: 5, depo: 1, hedef: 1, miktar: '4', birim: 'adet', anahtar: A }).hata, /aynı/);
  assert.match(govdeKur({ tur: 'transfer', urunId: 5, depo: 1, hedef: null, miktar: '4', birim: 'adet', anahtar: A }).hata, /Hedef/);
});

test('govdeKur: sayım sıfır olabilir, kabul olamaz', () => {
  assert.ok(govdeKur({ tur: 'sayim', urunId: 5, depo: 2, miktar: '0', birim: 'adet', anahtar: A }).govde);
  assert.match(govdeKur({ tur: 'kabul', urunId: 5, depo: 2, miktar: '0', birim: 'adet', anahtar: A }).hata, /sıfırdan/);
});

test('govdeKur: eksik alanlar', () => {
  assert.match(govdeKur({ tur: 'kabul', urunId: null, depo: 1, miktar: '1', anahtar: A }).hata, /ürün/);
  assert.match(govdeKur({ tur: 'kabul', urunId: 5, depo: null, miktar: '1', anahtar: A }).hata, /Depo/);
  assert.match(govdeKur({ tur: 'kabul', urunId: 5, depo: 1, miktar: 'x', anahtar: A }).hata, /Miktar/);
});

test('govdeKur: uzun açıklama kırpılır', () => {
  const r = govdeKur({ tur: 'sayim', urunId: 5, depo: 1, miktar: '1', birim: 'adet', aciklama: 'x'.repeat(400), anahtar: A });
  assert.equal(r.govde.aciklama.length, 150);
});
