-- Canlı veritabanına bir kez uygulanır (phpMyAdmin > SQL). Yeni kurulumlarda schema.sql zaten içerir.
-- Satın alma siparişi ve kalemleri; mevcut verilere dokunmaz.
CREATE TABLE IF NOT EXISTS satin_alma_siparisleri (
  id INT UNSIGNED PRIMARY KEY AUTO_INCREMENT,
  belge_no VARCHAR(20) NOT NULL UNIQUE,
  tedarikci_id INT UNSIGNED NOT NULL,
  depo_id TINYINT UNSIGNED NOT NULL,
  tarih DATE NOT NULL,
  beklenen_tarih DATE NULL,
  durum ENUM('acik','kismi','tamamlandi','iptal') NOT NULL DEFAULT 'acik',
  aciklama VARCHAR(200) NULL,
  kaynak_key VARCHAR(64) NULL UNIQUE,
  olusturan_id INT UNSIGNED NULL,
  olusturma DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY (tedarikci_id), KEY (durum),
  FOREIGN KEY (tedarikci_id) REFERENCES cariler(id), FOREIGN KEY (depo_id) REFERENCES depolar(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS satin_alma_kalemleri (
  id INT UNSIGNED PRIMARY KEY AUTO_INCREMENT,
  siparis_id INT UNSIGNED NOT NULL,
  sira SMALLINT UNSIGNED NOT NULL,
  urun_id INT UNSIGNED NOT NULL,
  miktar DECIMAL(15,3) NOT NULL,                  -- ürünün temel biriminde
  gelen DECIMAL(15,3) NOT NULL DEFAULT 0,
  fiyat DECIMAL(15,4) NOT NULL,                   -- KDV hariç, temel birim başına
  kdv_orani TINYINT UNSIGNED NOT NULL,
  UNIQUE KEY (siparis_id, sira),
  FOREIGN KEY (siparis_id) REFERENCES satin_alma_siparisleri(id), FOREIGN KEY (urun_id) REFERENCES urunler(id),
  CHECK (miktar > 0 AND gelen >= 0 AND gelen <= miktar)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
