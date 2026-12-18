-- Canlı veritabanına bir kez uygulanır (phpMyAdmin > İçe aktar). Yeni kurulumlarda schema.sql zaten içerir.
-- Tedarikçi ödemesi iptali: ödeme satırı silinmez, ters kayıt yazılır; bu tablo hangi ödemenin neden iptal edildiğini tutar.
CREATE TABLE IF NOT EXISTS odeme_iptal (
  hareket_id BIGINT UNSIGNED PRIMARY KEY,
  tarih DATE NOT NULL,
  neden VARCHAR(200) NOT NULL,
  kullanici_id INT UNSIGNED NULL,
  olusturma DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (hareket_id) REFERENCES cari_hareketler(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
