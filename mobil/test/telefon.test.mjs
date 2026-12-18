import test from 'node:test';
import assert from 'node:assert/strict';
import { ulusalNumara, aramaAdresi, whatsappAdresi } from '../src/telefon.js';

test('Türkiye numaraları tek biçime gelir', () => {
  assert.equal(ulusalNumara('0532 123 45 67'), '905321234567');
  assert.equal(ulusalNumara('532-123-4567'), '905321234567');
  assert.equal(ulusalNumara('+90 (532) 123 45 67'), '905321234567');
  assert.equal(ulusalNumara('00905321234567'), '905321234567');
});
test('geçersiz ve boş numara null döner', () => {
  assert.equal(ulusalNumara(''), null);
  assert.equal(ulusalNumara(null), null);
  assert.equal(ulusalNumara('12345'), null);
});
test('adresler', () => {
  assert.equal(aramaAdresi('0532 123 45 67'), 'tel:+905321234567');
  assert.equal(whatsappAdresi('0532 123 45 67'), 'https://wa.me/905321234567');
  assert.equal(whatsappAdresi('abc'), null);
});
