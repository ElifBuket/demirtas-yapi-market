-- Canlı veritabanına bir kez uygulanır (phpMyAdmin > İçe aktar). Yeni kurulumlarda schema.sql zaten içerir.
-- Ürün alış/satış fiyatı her değiştiğinde eski ve yeni fiyat burada saklanır.
CREATE TABLE IF NOT EXISTS urun_fiyat_gecmisi (
  id INT UNSIGNED PRIMARY KEY AUTO_INCREMENT,
  urun_id INT UNSIGNED NOT NULL,
  zaman DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  alis_eski DECIMAL(15,4) NULL,
  alis_yeni DECIMAL(15,4) NULL,
  satis_eski DECIMAL(15,4) NULL,
  satis_yeni DECIMAL(15,4) NULL,
  kullanici_adi VARCHAR(60) NULL,
  INDEX (urun_id, id),
  FOREIGN KEY (urun_id) REFERENCES urunler(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
