-- Satış iadesi (alacak dekontu): faturadan kısmi/tam iade, stoğa geri giriş, cari hesaba alacak.
ALTER TABLE stok_hareketleri MODIFY tur ENUM('acilis','alis','satis','transfer_giris','transfer_cikis','sayim','duzeltme','iade') NOT NULL;
ALTER TABLE cari_hareketler MODIFY tur ENUM('acilis','fatura','tahsilat','odeme','duzeltme','iade') NOT NULL;

CREATE TABLE IF NOT EXISTS satis_iadeleri (
  id INT UNSIGNED PRIMARY KEY AUTO_INCREMENT,
  belge_no VARCHAR(20) NOT NULL UNIQUE,
  fatura_id INT UNSIGNED NOT NULL,
  cari_id INT UNSIGNED NOT NULL,
  depo_id TINYINT UNSIGNED NOT NULL,
  tarih DATE NOT NULL,
  neden VARCHAR(200) NOT NULL,
  matrah DECIMAL(15,2) NOT NULL, kdv DECIMAL(15,2) NOT NULL, toplam DECIMAL(15,2) NOT NULL,
  kaynak_key VARCHAR(64) NULL UNIQUE,
  olusturan_id INT UNSIGNED NULL,
  olusturma DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY (fatura_id), KEY (cari_id),
  FOREIGN KEY (fatura_id) REFERENCES faturalar(id), FOREIGN KEY (cari_id) REFERENCES cariler(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS satis_iade_kalemleri (
  id INT UNSIGNED PRIMARY KEY AUTO_INCREMENT,
  iade_id INT UNSIGNED NOT NULL,
  fatura_kalem_id INT UNSIGNED NOT NULL,
  urun_id INT UNSIGNED NOT NULL,
  miktar DECIMAL(15,3) NOT NULL,
  matrah DECIMAL(15,2) NOT NULL,
  kdv_orani TINYINT UNSIGNED NOT NULL,
  KEY (fatura_kalem_id),
  FOREIGN KEY (iade_id) REFERENCES satis_iadeleri(id), FOREIGN KEY (fatura_kalem_id) REFERENCES fatura_kalemleri(id),
  FOREIGN KEY (urun_id) REFERENCES urunler(id),
  CHECK (miktar > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
