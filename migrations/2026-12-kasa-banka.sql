-- Canlı veritabanına bir kez uygulanır (phpMyAdmin > İçe aktar, veritabanı seçiliyken). Yeni kurulumlarda schema.sql zaten içerir.
-- Kasa / banka hesapları ve hesap hareketleri. Mevcut tahsilat ve ödemelere dokunmaz (eski kayıtlar hesaba işlenmez).
CREATE TABLE IF NOT EXISTS kasa_hesaplari (
  id INT UNSIGNED PRIMARY KEY AUTO_INCREMENT,
  ad VARCHAR(60) NOT NULL UNIQUE,
  tur ENUM('kasa','banka') NOT NULL,
  aktif TINYINT(1) NOT NULL DEFAULT 1,
  olusturma DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- tutar işaretlidir: giriş (+), çıkış (−). Silinmez; düzeltme ters kayıtla yapılır.
CREATE TABLE IF NOT EXISTS kasa_hareketleri (
  id BIGINT UNSIGNED PRIMARY KEY AUTO_INCREMENT,
  hesap_id INT UNSIGNED NOT NULL,
  tarih DATE NOT NULL,
  tur ENUM('acilis','tahsilat','odeme','virman','duzeltme') NOT NULL,
  tutar DECIMAL(15,2) NOT NULL,
  aciklama VARCHAR(200) NULL,
  tahsilat_id INT UNSIGNED NULL,
  cari_hareket_id BIGINT UNSIGNED NULL,
  kaynak_key VARCHAR(190) NULL UNIQUE,
  olusturma DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY (hesap_id, tarih),
  KEY (cari_hareket_id),
  FOREIGN KEY (hesap_id) REFERENCES kasa_hesaplari(id),
  CHECK (tutar <> 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

ALTER TABLE tahsilatlar ADD COLUMN IF NOT EXISTS hesap_id INT UNSIGNED NULL;

INSERT INTO kasa_hesaplari (ad, tur) SELECT 'Ana kasa', 'kasa' FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM kasa_hesaplari WHERE ad = 'Ana kasa');
INSERT INTO kasa_hesaplari (ad, tur) SELECT 'Banka hesabı', 'banka' FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM kasa_hesaplari WHERE ad = 'Banka hesabı');
