-- Tedarikçi faturası (3'lü eşleştirme: sipariş – mal kabul – fatura) ve ödeme vadesi.
-- Not: Tedarikçi borcu mal kabulde zaten cariye yazılır; bu tablo cariye ikinci kez borç YAZMAZ,
-- yalnızca gelen fatura ile mal kabulü karşılaştırır ve ödeme vadesini izler. Tekrar çalıştırılabilir.
CREATE TABLE IF NOT EXISTS tedarikci_faturalari (
  id INT UNSIGNED PRIMARY KEY AUTO_INCREMENT,
  cari_id INT UNSIGNED NOT NULL,
  siparis_id INT UNSIGNED NULL,
  belge_no VARCHAR(40) NOT NULL,
  tarih DATE NOT NULL,
  vade_tarihi DATE NOT NULL,
  matrah DECIMAL(15,2) NOT NULL, kdv DECIMAL(15,2) NOT NULL, toplam DECIMAL(15,2) NOT NULL,
  aciklama VARCHAR(200) NULL,
  kaynak_key VARCHAR(64) NULL UNIQUE,
  olusturan_id INT UNSIGNED NULL,
  olusturma DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY (cari_id, belge_no),
  KEY (siparis_id), KEY (vade_tarihi),
  FOREIGN KEY (cari_id) REFERENCES cariler(id), FOREIGN KEY (siparis_id) REFERENCES satin_alma_siparisleri(id),
  CHECK (toplam > 0 AND matrah > 0 AND kdv >= 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
