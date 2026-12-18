import test from 'node:test';
import assert from 'node:assert/strict';
import { barkodlaBul, urunAra, gorselAdresi } from '../src/urunbul.js';

const U = [
  { id: 1, ad: 'Çimento 50 kg', stok_kodu: 'CIM-42', barkod: '8690000000012' },
  { id: 2, ad: 'Kum (Dere)', stok_kodu: 'AGR-0001', barkod: null },
];
test('barkodla bulur', () => assert.equal(barkodlaBul(U, ' 8690000000012 ').id, 1));
test('stok koduyla bulur (harf duyarsız)', () => { assert.equal(barkodlaBul(U, 'agr-0001').id, 2); assert.equal(barkodlaBul(U, 'CIM-42').id, 1); });
test('bulunamazsa null', () => { assert.equal(barkodlaBul(U, '123'), null); assert.equal(barkodlaBul(U, ''), null); });
test('arama: Türkçe büyük/küçük ve en az 2 harf', () => {
  assert.equal(urunAra(U, 'ÇİMENTO').length, 1); assert.equal(urunAra(U, 'k').length, 0); assert.equal(urunAra(U, '869000').length, 1);
});
test('görsel adresi', () => {
  assert.equal(gorselAdresi('https://x.com/', '/uploads/urun/1.jpg?v=3'), 'https://x.com/uploads/urun/1.jpg?v=3');
  assert.equal(gorselAdresi('https://x.com', 'https://cdn/a.jpg'), 'https://cdn/a.jpg');
  assert.equal(gorselAdresi('https://x.com', null), null);
});
