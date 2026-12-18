-- Canlı veritabanına bir kez uygulanır (phpMyAdmin > SQL). Yeni kurulumlarda schema.sql zaten içerir.
-- Fatura iptali için gerekli tek tablo; mevcut verilere dokunmaz.
CREATE TABLE IF NOT EXISTS fatura_iptal (
  fatura_id INT UNSIGNED PRIMARY KEY,
  tarih DATE NOT NULL,
  neden VARCHAR(200) NOT NULL,
  kullanici_id INT UNSIGNED NULL,
  olusturma DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (fatura_id) REFERENCES faturalar(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
